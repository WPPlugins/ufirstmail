<?php
/**
 * The sending engine.
 *
 * WP-Cron calls process() every minute. Each run:
 *   1. starts scheduled campaigns that are due (builds their recipient list),
 *   2. sends a batch for each campaign that is sending,
 *   3. runs due automation steps.
 * The admin "sending" screen also drives process_campaign() so a campaign keeps
 * moving while someone watches it, even on a site with little traffic.
 *
 * Throttling: a batch size per run and an hourly cap (both in Settings).
 * Failures: a hard bounce (no such mailbox) marks the contact bounced; a soft
 * failure is retried; a run of failures in a row pauses the campaign (the server
 * is probably down) instead of burning through everyone's retries.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Sender {

	const PAUSE_AFTER_FAILURES = 5;

	public static function init() {
		add_action( Ufmail_Install::CRON_HOOK, array( __CLASS__, 'process' ) );
	}

	/* ------------------------------------------------------------------- cron */

	public static function process() {
		/**
		 * An add-on that runs its own sending worker returns true so the built-in queue stands down.
		 *
		 * @param bool $handled False.
		 */
		if ( apply_filters( 'ufmail_cron_scheduling_handled', false ) ) {
			return;
		}
		if ( get_transient( 'ufmail_cron_lock' ) ) {
			return;
		}
		set_transient( 'ufmail_cron_lock', 1, 55 );
		update_option( 'ufmail_last_run', time(), false );
		global $wpdb;
		$c = Ufmail_Install::table( 'campaigns' );

		// 1. Start campaigns that are due.
		$due = (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE type = 'campaign' AND status = 'scheduled' AND scheduled_at <= %s ORDER BY scheduled_at ASC", $c, Ufmail_Util::now() ) );
		foreach ( $due as $id ) {
			self::start( (int) $id );
		}
		// 2. Send a batch for each campaign that is sending.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE type = 'campaign' AND status = 'sending' ORDER BY started_at ASC", $c ) ) as $id ) {
			self::process_campaign( (int) $id );
		}
		// 3. Automations.
		Ufmail_Automations::process();
		self::housekeeping();
		delete_transient( 'ufmail_cron_lock' );
	}

	/** Move a scheduled campaign to sending: queue everyone and compile the email once. */
	public static function start( $id ) {
		global $wpdb;
		$campaign = Ufmail_Campaigns::get( $id );
		if ( ! $campaign || 'scheduled' !== $campaign->status ) {
			return false;
		}
		// Only one request may start a campaign. add_option() is atomic (option names are unique), so a second
		// request arriving at the same moment backs off instead of building the queue again or finishing early.
		$lock = 'ufmail_starting_' . (int) $id;
		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			if ( (int) get_option( $lock ) > time() - 300 ) {
				return false;
			}
			update_option( $lock, time(), false ); // A start that died long ago: take over.
		}
		$started = false;
		$fresh   = Ufmail_Campaigns::get( $id );
		if ( $fresh && 'scheduled' === $fresh->status ) {
			Ufmail_Campaigns::build_queue( $id );
			Ufmail_Merge::compile( Ufmail_Campaigns::get( $id ) );
			$wpdb->update( Ufmail_Install::table( 'campaigns' ), array( 'status' => 'sending', 'started_at' => Ufmail_Util::now() ), array( 'id' => (int) $id ) );
			$started = true;
		}
		delete_option( $lock );
		return $started;
	}

	private static function housekeeping() {
		if ( get_transient( 'ufmail_housekeeping' ) ) {
			return;
		}
		set_transient( 'ufmail_housekeeping', 1, DAY_IN_SECONDS );
		global $wpdb;
		$days = (int) Ufmail_Settings::get( 'log_retention_days' );
		if ( $days > 0 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Ufmail_Install::table( 'log' ), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		}
	}

	/* ------------------------------------------------------------------ batch */

	/**
	 * Send one batch for a campaign that is in the "sending" state.
	 *
	 * @param int      $id    Campaign ID.
	 * @param int|null $limit Max emails in this batch (default: the batch-size setting).
	 * @return array{status:string,sent:int,failed:int,remaining:int,throttled:bool,message:string}
	 */
	public static function process_campaign( $id, $limit = null ) {
		global $wpdb;
		$result = array( 'status' => '', 'sent' => 0, 'failed' => 0, 'remaining' => 0, 'throttled' => false, 'message' => '' );
		$c      = Ufmail_Campaigns::get( $id );
		if ( ! $c ) {
			return $result;
		}
		$result['status'] = $c->status;
		if ( 'scheduled' === $c->status && strtotime( $c->scheduled_at . ' UTC' ) <= time() ) {
			self::start( $id );
			$c = Ufmail_Campaigns::get( $id );
			$result['status'] = $c->status;
		}
		if ( 'sending' !== $c->status ) {
			return $result;
		}
		$lock = 'ufmail_lock_' . (int) $id;
		if ( get_transient( $lock ) ) {
			$result['message'] = __( 'Another batch is already running.', 'ufirstmail' );
			$result['remaining'] = self::remaining( $id );
			return $result;
		}
		set_transient( $lock, 1, 120 );

		$s     = Ufmail_Settings::all();
		$limit = max( 1, min( 500, (int) ( $limit ?: $s['batch_size'] ) ) );
		$cap   = (int) $s['hourly_limit'];
		if ( $cap > 0 ) {
			$room = $cap - Ufmail_SMTP::sent_last_hour();
			if ( $room <= 0 ) {
				$result['throttled']  = true;
				$result['message']    = __( 'Hourly sending limit reached. Sending resumes automatically.', 'ufirstmail' );
				$result['remaining']  = self::remaining( $id );
				delete_transient( $lock );
				return $result;
			}
			$limit = min( $limit, $room );
		}

		$compiled = $c->compiled ?: Ufmail_Merge::compile( $c );
		$rows     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE campaign_id = %d AND status = 'queued' ORDER BY id ASC LIMIT %d", Ufmail_Install::table( 'recipients' ), $id, $limit ) );
		$mailer   = Ufmail_SMTP::new_mailer( true );
		$streak   = 0;

		foreach ( $rows as $row ) {
			$contact = Ufmail_Contacts::get( $row->contact_id );
			if ( ! $contact || 'subscribed' !== $contact->status ) {
				$wpdb->update( Ufmail_Install::table( 'recipients' ), array( 'status' => 'skipped' ), array( 'id' => (int) $row->id ) );
				continue;
			}
			list( $ok, $error ) = self::deliver_to( $c, $compiled, $row, $contact, $mailer, 'campaign' );
			if ( $ok ) {
				$wpdb->update( Ufmail_Install::table( 'recipients' ), array( 'status' => 'sent', 'sent_at' => Ufmail_Util::now(), 'attempts' => (int) $row->attempts + 1, 'error' => '' ), array( 'id' => (int) $row->id ) );
				++$result['sent'];
				$streak = 0;
			} else {
				$attempts = (int) $row->attempts + 1;
				if ( self::is_throttle( $error ) ) {
					// The provider said "slow down" or "you are out of quota": nothing is wrong with this
					// address, so leave it queued without using up a try, and resume on the next run.
					$result['throttled'] = true;
					$result['message']   = __( 'The email provider is limiting how fast we can send. Sending resumes automatically.', 'ufirstmail' );
					if ( preg_match( '/quota exceeded/i', $error ) ) {
						update_option( 'ufmail_notice', array( 'type' => 'warn', 'text' => /* translators: %s: the error from the email provider. */ sprintf( __( 'Your email provider says the sending quota is used up (%s). Sending will continue when it resets.', 'ufirstmail' ), $error ), 'time' => time() ), false );
					}
					break;
				}
				if ( self::is_hard_bounce( $error ) ) {
					$wpdb->update( Ufmail_Install::table( 'recipients' ), array( 'status' => 'failed', 'bounced' => 1, 'attempts' => $attempts, 'error' => substr( $error, 0, 255 ) ), array( 'id' => (int) $row->id ) );
					Ufmail_Contacts::set_status( $contact->id, 'bounced' );
					Ufmail_Tracking::record( 'bounce', $id, $contact->id, $row->id, 0, '' );
					++$result['failed'];
					$streak = 0; // The server answered, the address is just bad.
				} else {
					$final = $attempts >= (int) $s['max_attempts'];
					$wpdb->update( Ufmail_Install::table( 'recipients' ), array( 'status' => $final ? 'failed' : 'queued', 'attempts' => $attempts, 'error' => substr( $error, 0, 255 ) ), array( 'id' => (int) $row->id ) );
					$final ? ++$result['failed'] : null;
					if ( ++$streak >= self::PAUSE_AFTER_FAILURES ) {
						$wpdb->update( Ufmail_Install::table( 'campaigns' ), array( 'status' => 'paused' ), array( 'id' => (int) $id ) );
						/* translators: %s: the error. */
						$result['message'] = sprintf( __( 'Paused after repeated delivery errors: %s', 'ufirstmail' ), $error );
						update_option( 'ufmail_notice', array( 'type' => 'error', 'text' => /* translators: 1: campaign name, 2: the error. */ sprintf( __( 'Campaign "%1$s" was paused after repeated delivery errors: %2$s', 'ufirstmail' ), $c->name, $error ), 'time' => time() ), false );
						break;
					}
				}
			}
			if ( Ufmail_SMTP::delay_ms() > 0 ) {
				usleep( Ufmail_SMTP::delay_ms() * 1000 );
			}
		}
		try {
			$mailer->smtpClose();
		} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
			// Closing is best effort.
		}

		Ufmail_Campaigns::refresh_counts( $id );
		$result['remaining'] = self::remaining( $id );
		$fresh               = Ufmail_Campaigns::get( $id );
		if ( 'sending' === $fresh->status && 0 === $result['remaining'] ) {
			$wpdb->update( Ufmail_Install::table( 'campaigns' ), array( 'status' => 'sent', 'completed_at' => Ufmail_Util::now() ), array( 'id' => (int) $id ) );
			do_action( 'ufmail_campaign_sent', (int) $id );
			$fresh = Ufmail_Campaigns::get( $id );
		}
		$result['status'] = $fresh->status;
		delete_transient( $lock );
		return $result;
	}

	public static function remaining( $id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE campaign_id = %d AND status = 'queued'", Ufmail_Install::table( 'recipients' ), $id ) );
	}

	/**
	 * Personalise and send one email.
	 *
	 * @return array{0:bool,1:string}
	 */
	public static function deliver_to( $campaign, $compiled, $recipient, $contact, $mailer, $context ) {
		$html    = Ufmail_Merge::personalize( $compiled, $campaign, $contact, $recipient );
		$unsub   = Ufmail_Util::url( 'u', array( 'c' => $contact->secret, 'r' => $recipient->token ) );
		$from    = $campaign->from_email ?: Ufmail_Settings::get( 'from_email' );
		$headers = array(
			'List-Unsubscribe'      => '<' . $unsub . '>, <mailto:' . $from . '?subject=unsubscribe>',
			'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
			'Precedence'            => 'bulk',
			'X-Auto-Response-Suppress' => 'OOF, AutoReply',
		);
		/**
		 * Headers added to a campaign or sequence email.
		 *
		 * @param array  $headers   Header name => value.
		 * @param object $campaign  The campaign or sequence step.
		 * @param object $contact   The recipient.
		 * @param object $recipient The recipient row (token, variant).
		 */
		$headers = (array) apply_filters( 'ufmail_email_headers', $headers, $campaign, $contact, $recipient );
		return Ufmail_SMTP::deliver(
			array(
				'to'          => $contact->email,
				'to_name'     => Ufmail_Contacts::full_name( $contact ),
				'subject'     => Ufmail_Merge::subject( $campaign, $contact, $recipient ),
				'html'        => $html,
				'from_email'  => $from,
				'from_name'   => $campaign->from_name ?: Ufmail_Settings::get( 'from_name' ),
				'reply_to'    => $campaign->reply_to,
				'headers'     => $headers,
				'mailer'      => $mailer,
				'context'     => $context,
				'campaign_id' => (int) $campaign->id,
				'connection'  => (string) ( Ufmail_Campaigns::meta( $campaign )['connection'] ?? '' ),
			)
		);
	}

	/** Provider-side rate or quota limit (Amazon SES: "454 Throttling failure: ..."), not a problem with the recipient. */
	public static function is_throttle( $error ) {
		return (bool) preg_match( '/throttling failure|maximum sending rate exceeded|daily message quota exceeded|rate limit|too many (messages|requests|emails)/i', (string) $error );
	}

	/** Server said the mailbox does not exist (as opposed to "try again later"). */
	public static function is_hard_bounce( $error ) {
		return (bool) preg_match( '/\b(550|551|553)\b|user unknown|no such user|mailbox (not found|unavailable)|does not exist|invalid recipient|recipient address rejected/i', (string) $error );
	}

	/* ------------------------------------------------------------- test send */

	/** Send the current campaign to one address, with sample merge data. */
	public static function send_test( $campaign, $to, array $context = array() ) {
		$to = Ufmail_Util::normalize_email( $to );
		if ( '' === $to ) {
			return array( false, __( 'Enter a valid email address.', 'ufirstmail' ) );
		}
		$contact            = (object) array( 'id' => 0, 'email' => $to, 'first_name' => 'Alex', 'last_name' => 'Sample', 'secret' => str_repeat( '0', 32 ), 'meta' => '' );
		$rec                = (object) array( 'id' => 0, 'token' => str_repeat( '0', 20 ), 'variant' => 'A', 'campaign_id' => (int) $campaign->id, 'context' => $context );
		$compiled           = Ufmail_Merge::compile( $campaign ); // Always fresh, so edits show up.
		list( $ok, $error ) = self::deliver_to( $campaign, $compiled, $rec, $contact, Ufmail_SMTP::new_mailer(), 'test' );
		return array( $ok, $error );
	}
}
