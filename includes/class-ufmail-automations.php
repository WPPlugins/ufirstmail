<?php
/**
 * Sequences (automations): a series of emails that starts when something happens to a person.
 *
 * Triggers
 *   subscribed        someone becomes a subscriber (any list)
 *   list_subscribed   someone joins a given list (after confirming, if double opt-in)
 *   tag_added         someone gets a given tag
 *   manual            people you add yourself ("Add people now") or through the API
 *
 * Each step is stored as a hidden campaign (type "step") so tracking and reports
 * work exactly as they do for a normal campaign. A step's settings live in its
 * audience JSON:
 *   delay_minutes  wait before it, counted from the previous step (or from entry for the first)
 *   send_time      optional "HH:MM" (site time): go out at the next such time on or after the delay
 *   weekdays       true = never on a Saturday or Sunday (moves to Monday)
 *   cond           optional { ref: "any"|<earlier step position>, when: opened|not_opened|clicked|not_clicked,
 *                             else: skip|stop } - only send if the person did that with an earlier email
 *
 * A sequence's own settings (automations.settings JSON) say when people leave early:
 *   exit_tag, exit_list, exit_click
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Automations {

	const BUILTIN_TRIGGERS = array( 'subscribed', 'list_subscribed', 'tag_added', 'manual' );

	public static function init() {
		add_action( 'ufmail_contact_subscribed', array( __CLASS__, 'on_subscribed' ) );
		add_action( 'ufmail_list_subscribed', array( __CLASS__, 'on_list' ), 10, 2 );
		add_action( 'ufmail_tag_added', array( __CLASS__, 'on_tag' ), 10, 2 );
		add_action( 'ufmail_contact_status_changed', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'ufmail_automation_event', array( __CLASS__, 'on_event' ), 10, 5 );
	}

	public static function triggers() {
		$t = array(
			'subscribed'      => __( 'Someone subscribes', 'ufirstmail' ),
			'list_subscribed' => __( 'Someone joins a list', 'ufirstmail' ),
			'tag_added'       => __( 'Someone gets a tag', 'ufirstmail' ),
			'manual'          => __( 'I add people myself (or the API does)', 'ufirstmail' ),
		);
		// Other plugins add triggers (key => label) and fire them with
		// do_action( 'ufmail_automation_event', $key, $contact_id, $ref_id ).
		return (array) apply_filters( 'ufmail_automation_triggers', $t );
	}

	/**
	 * Triggers added by other plugins, each with the options (id => label) for its "which one" picker.
	 *
	 * @return array<string,array{label:string,choices:array}>
	 */
	public static function external_triggers() {
		$out = array();
		foreach ( array_diff_key( self::triggers(), array_flip( self::BUILTIN_TRIGGERS ) ) as $key => $label ) {
			$out[ $key ] = array( 'label' => $label, 'choices' => (array) apply_filters( 'ufmail_automation_trigger_choices', array(), $key ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------- data */

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Ufmail_Install::table( 'automations' ), $id ) );
	}

	public static function all() {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', Ufmail_Install::table( 'automations' ) ) );
	}

	/** A sequence's own settings, with every key present. */
	public static function settings_of( $automation ) {
		$raw = $automation && ! empty( $automation->settings ) ? json_decode( $automation->settings, true ) : array();
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'exit_tag'      => (int) ( $raw['exit_tag'] ?? 0 ),
			'exit_list'     => (int) ( $raw['exit_list'] ?? 0 ),
			'exit_click'    => ! empty( $raw['exit_click'] ),
			// Settings an add-on keeps for this sequence (trigger rules, re-entry...). Saved and returned as they are.
			'ext'           => isset( $raw['ext'] ) && is_array( $raw['ext'] ) ? $raw['ext'] : array(),
		);
	}

	public static function save( array $d, $id = 0 ) {
		global $wpdb;
		$current  = $id ? self::get( (int) $id ) : null;
		// A trigger an add-on provided stays as it is while that add-on is switched off, so saving never quietly turns
		// "when an order is completed" into "when someone subscribes".
		$type     = array_key_exists( $d['trigger_type'] ?? '', self::triggers() ) ? $d['trigger_type'] : ( $current && ( $d['trigger_type'] ?? '' ) === $current->trigger_type ? $current->trigger_type : 'subscribed' );
		$settings = array(
			'exit_tag'      => (int) ( $d['exit_tag'] ?? 0 ),
			'exit_list'     => (int) ( $d['exit_list'] ?? 0 ),
			'exit_click'    => empty( $d['exit_click'] ) ? 0 : 1,
			'ext'           => self::settings_of( $id ? self::get( (int) $id ) : null )['ext'],
		);
		/**
		 * Change the settings saved with a sequence. Keep an add-on's own settings under the 'ext' key, for example
		 * $settings['ext']['my_addon'] = array( ... ). Read the posted form from $d (the 'a' fields).
		 *
		 * @param array $settings The settings about to be saved.
		 * @param array $d        The posted sequence fields.
		 * @param int   $id       The sequence ID, or 0 for a new one.
		 */
		$settings = (array) apply_filters( 'ufmail_automation_settings', $settings, Ufmail_Util::clean_deep( $d ), (int) $id );
		$row      = array(
			'name'         => sanitize_text_field( $d['name'] ?? '' ) ?: __( 'Untitled sequence', 'ufirstmail' ),
			'trigger_type' => $type,
			'trigger_id'   => ( in_array( $type, array( 'list_subscribed', 'tag_added' ), true ) || ! empty( apply_filters( 'ufmail_automation_trigger_choices', array(), $type ) ) ) ? (int) ( $d['trigger_id'] ?? 0 ) : 0,
			'settings'     => wp_json_encode( $settings ),
		);
		if ( $id ) {
			$wpdb->update( Ufmail_Install::table( 'automations' ), $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$wpdb->insert( Ufmail_Install::table( 'automations' ), array_merge( $row, array( 'status' => 'paused', 'created_at' => Ufmail_Util::now() ) ) );
		return (int) $wpdb->insert_id;
	}

	public static function set_status( $id, $status ) {
		global $wpdb;
		$wpdb->update( Ufmail_Install::table( 'automations' ), array( 'status' => 'active' === $status ? 'active' : 'paused' ), array( 'id' => (int) $id ) );
	}

	public static function delete( $id ) {
		global $wpdb;
		foreach ( self::steps( $id ) as $step ) {
			Ufmail_Campaigns::delete( $step->id );
		}
		$wpdb->delete( Ufmail_Install::table( 'runs' ), array( 'automation_id' => (int) $id ) );
		$wpdb->delete( Ufmail_Install::table( 'automations' ), array( 'id' => (int) $id ) );
	}

	/** Steps in order. Each has ->delay (minutes), ->send_time, ->weekdays and ->cond (array or null). */
	public static function steps( $automation_id ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE type = 'step' AND parent_id = %d ORDER BY position ASC, id ASC", Ufmail_Install::table( 'campaigns' ), $automation_id ) );
		foreach ( $rows as $i => $row ) {
			$cfg             = $row->audience ? json_decode( $row->audience, true ) : array();
			$cfg             = is_array( $cfg ) ? $cfg : array();
			$row->delay      = (int) ( $cfg['delay_minutes'] ?? 0 );
			$row->send_time  = preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) ( $cfg['send_time'] ?? '' ) ) ? $cfg['send_time'] : '';
			$row->weekdays   = ! empty( $cfg['weekdays'] );
			$cond            = is_array( $cfg['cond'] ?? null ) ? $cfg['cond'] : null;
			$row->cond       = $cond && in_array( $cond['when'] ?? '', array_keys( self::condition_options() ), true ) ? $cond : null;
			$row->index      = $i;
		}
		return $rows;
	}

	/** What a step can be made to depend on. */
	public static function condition_options() {
		/**
		 * What a sequence email can depend on: key => label. Add-ons add their own and decide them on ufmail_automation_condition_met.
		 *
		 * @param array $options Key => label.
		 */
		return (array) apply_filters( 'ufmail_automation_condition_options', array(
			'opened'      => 'opened',
			'not_opened'  => __( 'did not open', 'ufirstmail' ),
			'clicked'     => __( 'clicked a link in', 'ufirstmail' ),
			'not_clicked' => __( 'did not click a link in', 'ufirstmail' ),
		) );
	}

	/**
	 * Replace a sequence's steps with the submitted ones. Steps that keep their ID keep
	 * their statistics; removed steps (and their stats) are deleted.
	 *
	 * @param array $steps Each: id, delay_value, delay_unit (minutes|hours|days), subject, preheader, content, template,
	 *                     send_time, weekdays, cond_when, cond_ref ("any" or the number of an earlier email, counting from 1), cond_else.
	 */
	public static function save_steps( $automation_id, array $steps ) {
		global $wpdb;
		$s     = Ufmail_Settings::all();
		$keep  = array();
		$table = Ufmail_Install::table( 'campaigns' );

		// Work out which submitted rows are real, so "Email 3" in a condition still points at the right row.
		$real = array(); // submitted ordinal (1-based) => final position (0-based)
		foreach ( $steps as $n => $st ) {
			$subject = sanitize_text_field( $st['subject'] ?? '' );
			$content = (string) ( $st['content'] ?? '' );
			if ( '' === $subject && '' === trim( wp_strip_all_tags( $content ) ) ) {
				continue; // An empty row.
			}
			$real[ $n + 1 ] = count( $real );
		}

		$pos = 0;
		foreach ( $steps as $n => $st ) {
			if ( ! isset( $real[ $n + 1 ] ) ) {
				continue;
			}
			$subject = sanitize_text_field( $st['subject'] ?? '' );
			$content = (string) ( $st['content'] ?? '' );
			$unit    = in_array( $st['delay_unit'] ?? 'days', array( 'minutes', 'hours', 'days' ), true ) ? ( $st['delay_unit'] ?? 'days' ) : 'days';
			$mult    = array( 'minutes' => 1, 'hours' => 60, 'days' => 1440 );
			$delay   = max( 0, (int) ( $st['delay_value'] ?? 0 ) ) * $mult[ $unit ];
			$cfg     = array( 'delay_minutes' => $delay );
			$time    = (string) ( $st['send_time'] ?? '' );
			if ( preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
				$cfg['send_time'] = $time;
			}
			if ( ! empty( $st['weekdays'] ) ) {
				$cfg['weekdays'] = true;
			}
			$when = (string) ( $st['cond_when'] ?? '' );
			if ( $pos > 0 && array_key_exists( $when, self::condition_options() ) ) {
				$ref = $st['cond_ref'] ?? 'any';
				if ( 'any' !== $ref ) {
					$ref = isset( $real[ (int) $ref ] ) ? $real[ (int) $ref ] : 'any';
					if ( 'any' !== $ref && $ref >= $pos ) {
						$ref = 'any'; // Only an earlier email makes sense.
					}
				}
				$cfg['cond'] = array( 'ref' => $ref, 'when' => $when, 'else' => 'stop' === ( $st['cond_else'] ?? 'skip' ) ? 'stop' : 'skip' );
			}
			/**
			 * The settings saved for one sequence email (delay, time, condition...). Add-ons add their own keys.
			 *
			 * @param array $cfg The settings.
			 * @param array $st  What was posted for this email.
			 * @param int   $pos Position of the email.
			 */
			$cfg = (array) apply_filters( 'ufmail_automation_step_settings', $cfg, Ufmail_Util::clean_deep( $st, array( 'content' ) ), $pos );
			$row = array(
				'type'         => 'step',
				'parent_id'    => (int) $automation_id,
				'position'     => $pos++,
				'name'         => /* translators: %d: position of the email in the sequence. */ sprintf( __( 'Step %d', 'ufirstmail' ), $pos ),
				'subject'      => $subject,
				'preheader'    => sanitize_text_field( $st['preheader'] ?? '' ),
				'from_name'    => $s['from_name'],
				'from_email'   => $s['from_email'],
				'template'     => array_key_exists( $st['template'] ?? '', Ufmail_Templates::choices() ) ? $st['template'] : 'builtin:newsletter',
				'content'      => wp_kses_post( $content ),
				'audience'     => wp_json_encode( $cfg ),
				'compiled'     => null,
				'status'       => 'active',
				'track_opens'  => (int) $s['track_opens'],
				'track_clicks' => (int) $s['track_clicks'],
				'updated_at'   => Ufmail_Util::now(),
			);
			$id = (int) ( $st['id'] ?? 0 );
			if ( $id && (int) $wpdb->get_var( $wpdb->prepare( "SELECT parent_id FROM %i WHERE id = %d AND type = 'step'", $table, $id ) ) === (int) $automation_id ) {
				$wpdb->update( $table, $row, array( 'id' => $id ) );
			} else {
				$row['created_at'] = Ufmail_Util::now();
				$row['created_by'] = get_current_user_id();
				$wpdb->insert( $table, $row );
				$id = (int) $wpdb->insert_id;
			}
			$keep[] = $id;
		}
		foreach ( self::steps( $automation_id ) as $old ) {
			if ( ! in_array( (int) $old->id, $keep, true ) ) {
				Ufmail_Campaigns::delete( $old->id );
			}
		}
	}

	/** Totals across a sequence's steps. */
	public static function stats( $automation_id ) {
		global $wpdb;
		$ids = array_map( 'intval', wp_list_pluck( self::steps( $automation_id ), 'id' ) );
		$out = array( 'sent' => 0, 'opens' => 0, 'clicks' => 0, 'active' => 0, 'completed' => 0, 'exited' => 0, 'cancelled' => 0 );
		if ( $ids ) {
			$marks = Ufmail_Util::placeholders( $ids );
			$row   = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(status = 'sent') sent, SUM(status = 'sent' AND opens > 0) opens, SUM(status = 'sent' AND clicks > 0) clicks FROM %i WHERE campaign_id IN ($marks)", array_merge( array( Ufmail_Install::table( 'recipients' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders, one per id.
			$out['sent']   = (int) $row->sent;
			$out['opens']  = (int) $row->opens;
			$out['clicks'] = (int) $row->clicks;
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) n FROM %i WHERE automation_id = %d GROUP BY status', Ufmail_Install::table( 'runs' ), $automation_id ) ) as $row ) {
			if ( isset( $out[ $row->status ] ) ) {
				$out[ $row->status ] = (int) $row->n;
			}
		}
		return $out;
	}

	/** Per email: how many were sent, opened, clicked, and how many people are waiting to get it. */
	public static function step_stats( $automation_id ) {
		global $wpdb;
		$r   = Ufmail_Install::table( 'recipients' );
		$out = array();
		foreach ( self::steps( $automation_id ) as $step ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(status = 'sent') sent, SUM(status = 'sent' AND opens > 0) opens, SUM(status = 'sent' AND clicks > 0) clicks, SUM(unsubscribed = 1) unsubs FROM %i WHERE campaign_id = %d", $r, $step->id ) );
			$out[ (int) $step->id ] = array(
				'sent'    => (int) $row->sent,
				'opens'   => (int) $row->opens,
				'clicks'  => (int) $row->clicks,
				'unsubs'  => (int) $row->unsubs,
				'waiting' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE automation_id = %d AND status = 'active' AND step = %d", Ufmail_Install::table( 'runs' ), $automation_id, $step->index ) ),
			);
		}
		return $out;
	}

	/** People in a sequence. @return array{rows:object[],total:int} */
	public static function people( $automation_id, $status = '', $per = 20, $paged = 1 ) {
		global $wpdb;
		$t      = Ufmail_Install::table( 'runs' );
		// The status filter is a value: an empty one matches every status, so the query itself never changes.
		$status = in_array( $status, array( 'active', 'completed', 'exited', 'cancelled' ), true ) ? $status : '';
		$per    = max( 1, (int) $per );
		$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i r WHERE r.automation_id = %d AND (%s = '' OR r.status = %s)", $t, (int) $automation_id, $status, $status ) );
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT r.*, c.email FROM %i r LEFT JOIN %i c ON c.id = r.contact_id WHERE r.automation_id = %d AND (%s = '' OR r.status = %s) ORDER BY r.id DESC LIMIT %d OFFSET %d", $t, Ufmail_Install::table( 'contacts' ), (int) $automation_id, $status, $status, $per, max( 0, ( (int) $paged - 1 ) * $per ) ) );
		return array( 'rows' => $rows, 'total' => $total );
	}

	/** Stop one person's run, or bring the next email forward. */
	public static function run_action( $run_id, $do ) {
		global $wpdb;
		$t = Ufmail_Install::table( 'runs' );
		if ( 'stop' === $do ) {
			return false !== $wpdb->update( $t, array( 'status' => 'cancelled', 'exit_reason' => __( 'Stopped by you', 'ufirstmail' ) ), array( 'id' => (int) $run_id, 'status' => 'active' ) );
		}
		if ( 'now' === $do ) {
			return false !== $wpdb->update( $t, array( 'next_run_at' => Ufmail_Util::now() ), array( 'id' => (int) $run_id, 'status' => 'active' ) );
		}
		return false;
	}

	/* ---------------------------------------------------------------- triggers */

	private static function active( $type, $trigger_id = null ) {
		global $wpdb;
		if ( null === $trigger_id ) {
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'active' AND trigger_type = %s", Ufmail_Install::table( 'automations' ), $type ) );
		}
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'active' AND trigger_type = %s AND (trigger_id = %d OR trigger_id = 0)", Ufmail_Install::table( 'automations' ), $type, (int) $trigger_id ) );
	}

	public static function on_subscribed( $contact_id ) {
		foreach ( self::active( 'subscribed' ) as $a ) {
			self::enroll( $a, $contact_id, array( 'type' => 'subscribed' ) );
		}
	}

	public static function on_list( $contact_id, $list_id ) {
		foreach ( self::active( 'list_subscribed', $list_id ) as $a ) {
			self::enroll( $a, $contact_id, array( 'type' => 'list_subscribed' ) );
		}
	}

	public static function on_tag( $contact_id, $tag_id ) {
		foreach ( self::active( 'tag_added', $tag_id ) as $a ) {
			self::enroll( $a, $contact_id, array( 'type' => 'tag_added' ) );
		}
	}

	/**
	 * A trigger fired by another plugin. Only triggers it registered are honoured.
	 *
	 * @param string $type      The trigger key.
	 * @param int    $contact_id The person.
	 * @param int    $ref_id    The "which one" choice (0 for any).
	 * @param array  $context   Facts about the event (order total, items...). Kept with the person's run, usable in the emails
	 *                          as {{tags}} and in rules. The key 'event_time' (a Unix time) says when it happened.
	 * @param string $event_key Identifies this very event (for example an order number), so it is handled once.
	 */
	public static function on_event( $type, $contact_id, $ref_id = 0, $context = array(), $event_key = '' ) {
		if ( ! array_key_exists( $type, self::external_triggers() ) ) {
			return;
		}
		$context = is_array( $context ) ? $context : array();
		foreach ( self::active( $type, (int) $ref_id ) as $a ) {
			/**
			 * What happens when the same person triggers a sequence again: 'once' (the default: they go through it once),
			 * 'finished' (again, but only after their last run has ended) or 'every' (every time, each event its own run).
			 *
			 * @param string $mode       'once', 'finished' or 'every'.
			 * @param object $automation The sequence.
			 * @param string $type       The trigger key.
			 */
			$mode = (string) apply_filters( 'ufmail_automation_reentry_mode', 'once', $a, $type );
			/**
			 * Where the first email's delay is counted from: 'enrol' (from now, the default) or 'event' (from when the event
			 * happened, so "3 days after the order was completed" is right even for a late or imported event).
			 *
			 * @param string $anchor     'enrol' or 'event'.
			 * @param object $automation The sequence.
			 * @param string $type       The trigger key.
			 */
			$anchor = (string) apply_filters( 'ufmail_automation_delay_anchor', 'enrol', $a, $type );
			self::enroll(
				$a,
				$contact_id,
				array(
					'type'     => $type,
					'ref'      => (string) $event_key,
					'mode'     => $mode,
					'context'  => $context,
					'event_at' => (int) ( $context['event_time'] ?? 0 ),
					'anchor'   => $anchor,
				)
			);
		}
	}

	/** A person who unsubscribes (or bounces) stops getting any series. */
	public static function on_status( $contact_id, $old, $new ) {
		global $wpdb;
		if ( in_array( $new, Ufmail_Contacts::SUPPRESSED, true ) ) {
			$wpdb->update( Ufmail_Install::table( 'runs' ), array( 'status' => 'cancelled', 'exit_reason' => __( 'Unsubscribed or bounced', 'ufirstmail' ) ), array( 'contact_id' => (int) $contact_id, 'status' => 'active' ) );
		}
	}

	/* ----------------------------------------------------------------- timing */

	/**
	 * When a step should go out, given when it would be due without any clock rules.
	 * With a send time it waits for the next such time (site timezone); with "weekdays only"
	 * a weekend moves to Monday at the same time of day.
	 */
	public static function due_time( $step, $earliest ) {
		$tz = wp_timezone();
		$d  = ( new DateTime( '@' . (int) $earliest ) )->setTimezone( $tz );
		if ( ! empty( $step->send_time ) ) {
			list( $h, $m ) = array_map( 'intval', explode( ':', $step->send_time ) );
			$d->setTime( $h, $m, 0 );
			if ( $d->getTimestamp() < (int) $earliest ) {
				$d->modify( '+1 day' );
			}
		}
		if ( ! empty( $step->weekdays ) ) {
			for ( $i = 0; $i < 3 && (int) $d->format( 'N' ) >= 6; $i++ ) {
				$d->modify( '+1 day' );
			}
		}
		return $d->getTimestamp();
	}

	/**
	 * Put someone into a series. By default they go through each series once.
	 *
	 * @param object $automation The sequence.
	 * @param int    $contact_id The person.
	 * @param array  $args {
	 *     @type string $type     What started it ('manual', 'subscribed', an add-on's trigger key...).
	 *     @type string $mode     'once' (default), 'finished' (again after the last run ended) or 'every' (every event).
	 *     @type string $ref      Identifies this run (for example an order number). The same ref is only ever run once.
	 *     @type array  $context  Facts about the event; kept with the run and usable as {{tags}} in its emails.
	 *     @type int    $event_at When the event happened (Unix time).
	 *     @type string $anchor   'enrol' (delay counted from now) or 'event' (counted from $event_at).
	 * }
	 * @return bool True when they were added.
	 */
	public static function enroll( $automation, $contact_id, array $args = array() ) {
		global $wpdb;
		$args  = array_merge( array( 'type' => 'manual', 'mode' => 'once', 'ref' => '', 'context' => array(), 'event_at' => 0, 'anchor' => 'enrol' ), $args );
		$steps = self::steps( $automation->id );
		if ( ! $steps ) {
			return false;
		}
		/**
		 * Decide whether this person may start this sequence now. This is where rules such as "only for orders over
		 * 50" belong. Return false to keep them out.
		 *
		 * @param bool   $allowed    True.
		 * @param object $automation The sequence.
		 * @param int    $contact_id The person.
		 * @param array  $args       What started it: type, ref, mode, context, event_at, anchor.
		 */
		if ( ! apply_filters( 'ufmail_automation_enroll_allowed', true, $automation, (int) $contact_id, $args ) ) {
			return false;
		}
		$t    = Ufmail_Install::table( 'runs' );
		$mode = in_array( $args['mode'], array( 'once', 'finished', 'every' ), true ) ? $args['mode'] : 'once';
		$ref  = substr( (string) $args['ref'], 0, 64 );
		$have = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT status, ref FROM %i WHERE automation_id = %d AND contact_id = %d', $t, $automation->id, $contact_id ) );
		if ( $have ) {
			if ( 'once' === $mode ) {
				return false;
			}
			foreach ( $have as $r ) {
				if ( '' !== $ref && $r->ref === $ref ) {
					return false; // This very event was already handled.
				}
				if ( 'finished' === $mode && 'active' === $r->status ) {
					return false; // Still going through it.
				}
			}
			if ( '' === $ref ) {
				$ref = 'r' . Ufmail_Util::token( 12 );
			}
		}
		$event_at = (int) $args['event_at'];
		$base     = ( 'event' === $args['anchor'] && $event_at > 0 ) ? $event_at : time();
		$context  = is_array( $args['context'] ) && $args['context'] ? wp_json_encode( $args['context'] ) : '';
		if ( strlen( (string) $context ) > 60000 ) {
			$context = ''; // Far more than any email needs.
		}
		$added = $wpdb->insert(
			$t,
			array(
				'automation_id' => (int) $automation->id,
				'contact_id'    => (int) $contact_id,
				'step'          => 0,
				'next_run_at'   => gmdate( 'Y-m-d H:i:s', self::due_time( $steps[0], $base + $steps[0]->delay * 60 ) ),
				'status'        => 'active',
				'created_at'    => Ufmail_Util::now(),
				'ref'           => $ref,
				'context'       => '' === $context ? null : $context,
				'event_at'      => $event_at > 0 ? gmdate( 'Y-m-d H:i:s', $event_at ) : null,
			)
		);
		if ( ! $added ) {
			return false; // Someone else added them a moment ago.
		}
		/**
		 * Someone was put into a sequence.
		 *
		 * @param object $automation The sequence.
		 * @param int    $contact_id The person.
		 * @param int    $run_id     Their new run.
		 * @param array  $args       What started it.
		 */
		do_action( 'ufmail_automation_enrolled', $automation, (int) $contact_id, (int) $wpdb->insert_id, $args );
		return true;
	}

	/**
	 * The facts an event left with a run (order total, items...). Empty when there are none.
	 *
	 * @param int $run_id The run.
	 * @return array
	 */
	public static function run_context( $run_id ) {
		global $wpdb;
		static $cache = array();
		$run_id = (int) $run_id;
		if ( $run_id <= 0 ) {
			return array();
		}
		if ( ! isset( $cache[ $run_id ] ) ) {
			$raw              = $wpdb->get_var( $wpdb->prepare( 'SELECT context FROM %i WHERE id = %d', Ufmail_Install::table( 'runs' ), $run_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$data             = $raw ? json_decode( (string) $raw, true ) : array();
			$cache[ $run_id ] = is_array( $data ) ? $data : array();
			if ( count( $cache ) > 200 ) {
				$cache = array( $run_id => $cache[ $run_id ] );
			}
		}
		return $cache[ $run_id ];
	}

	/**
	 * Stop a person's runs that are still going (for example when they have ordered, so the "you left something behind"
	 * emails should stop).
	 *
	 * @param int   $contact_id The person.
	 * @param array $match {
	 *     @type int[]  $automation_ids Only these sequences (default: any).
	 *     @type string $ref            Only the run with this ref.
	 * }
	 * @param string $reason Why, shown on the run (up to 40 characters).
	 * @return int How many runs were stopped.
	 */
	public static function cancel_runs( $contact_id, array $match = array(), $reason = '' ) {
		global $wpdb;
		$why   = '' === $reason ? __( 'Stopped', 'ufirstmail' ) : substr( (string) $reason, 0, 40 );
		$where = "contact_id = %d AND status = 'active'";
		$args  = array( Ufmail_Install::table( 'runs' ), $why, (int) $contact_id );
		$ids   = array_values( array_filter( array_map( 'intval', (array) ( $match['automation_ids'] ?? array() ) ) ) );
		if ( $ids ) {
			$where .= ' AND automation_id IN (' . Ufmail_Util::placeholders( $ids ) . ')'; // One %d per id.
			$args   = array_merge( $args, $ids );
		}
		if ( isset( $match['ref'] ) ) {
			$where .= ' AND ref = %s';
			$args[] = (string) $match['ref'];
		}
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'exited', exit_reason = %s WHERE " . $where, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- fixed fragments; every value is a placeholder.
		$n = (int) $wpdb->rows_affected;
		if ( $n ) {
			/**
			 * Runs were stopped from outside the sequence screens.
			 *
			 * @param int   $contact_id The person.
			 * @param array $match      Which runs were asked for.
			 * @param int   $count      How many were stopped.
			 */
			do_action( 'ufmail_automation_runs_cancelled', (int) $contact_id, $match, $n );
		}
		return $n;
	}

	/**
	 * Put everyone in an audience into a sequence (people already in it are left alone).
	 *
	 * @param object $automation
	 * @param array  $audience   Same shape as a campaign audience: lists, tags, segment, rules, exclusions.
	 * @return int People added.
	 */
	public static function enroll_audience( $automation, $audience ) {
		global $wpdb;
		$steps = self::steps( $automation->id );
		if ( ! $steps ) {
			return 0;
		}
		$due    = gmdate( 'Y-m-d H:i:s', self::due_time( $steps[0], time() + $steps[0]->delay * 60 ) );
		$t      = Ufmail_Install::table( 'runs' );
		// Every table is a %i and every value a placeholder; $params is filled in the order the placeholders appear.
		$params = array( $t, (int) $automation->id, $due, Ufmail_Util::now(), Ufmail_Install::table( 'contacts' ) );
		$where  = Ufmail_Segments::audience_where( $audience, $params );
		$sql    = "INSERT IGNORE INTO %i (automation_id, contact_id, step, next_run_at, status, created_at) SELECT %d, c.id, 0, %s, 'active', %s FROM %i c WHERE " . $where . ' AND NOT EXISTS (SELECT 1 FROM %i x WHERE x.automation_id = %d AND x.contact_id = c.id)';
		$params[] = $t;
		$params[] = (int) $automation->id;
		$wpdb->query( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from fixed fragments; every table is %i and every value a placeholder.
		return (int) $wpdb->rows_affected;
	}

	/** Enroll one existing contact by ID or email, whatever the sequence's trigger. */
	public static function enroll_contact( $automation_id, $who ) {
		$automation = self::get( (int) $automation_id );
		$contact    = is_numeric( $who ) ? Ufmail_Contacts::get( (int) $who ) : Ufmail_Contacts::get_by_email( (string) $who );
		if ( ! $automation || ! $contact || 'subscribed' !== $contact->status ) {
			return false;
		}
		return self::enroll( $automation, $contact->id );
	}

	/* --------------------------------------------------------------- conditions */

	/**
	 * Did this person do what the step's condition asks, with the earlier emails they actually got?
	 * A condition about an email they never received is not met.
	 */
	private static function condition_met( $cond, array $steps, $step_index, $contact_id, $run = null ) {
		global $wpdb;
		$run_id  = $run && ! empty( $run->id ) ? (int) $run->id : 0; // 0 = not tied to one run: every run counts.
		/**
		 * Decide a condition an add-on added. Return true or false; null leaves it to UfirstMail.
		 *
		 * @param bool|null $met        Null.
		 * @param array     $cond       The condition (ref, when, else).
		 * @param int       $contact_id The person.
		 * @param array     $steps      The sequence's emails.
		 * @param int       $step_index Position of the email being decided.
		 * @param object|null $run      Their run (its context says what started it), when known.
		 */
		$custom = apply_filters( 'ufmail_automation_condition_met', null, $cond, $contact_id, $steps, $step_index, $run );
		if ( null !== $custom ) {
			return (bool) $custom;
		}
		$ids = array();
		if ( 'any' === $cond['ref'] ) {
			foreach ( $steps as $s ) {
				if ( $s->index < $step_index ) {
					$ids[] = (int) $s->id;
				}
			}
		} elseif ( isset( $steps[ (int) $cond['ref'] ] ) && (int) $cond['ref'] < $step_index ) {
			$ids[] = (int) $steps[ (int) $cond['ref'] ]->id;
		}
		if ( ! $ids ) {
			return false;
		}
		$marks = Ufmail_Util::placeholders( $ids );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT opens, clicks FROM %i WHERE contact_id = %d AND status = 'sent' AND (%d = 0 OR run_id IN (0, %d)) AND campaign_id IN ($marks)", array_merge( array( Ufmail_Install::table( 'recipients' ), (int) $contact_id, $run_id, $run_id ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders, one per id.
		if ( ! $rows ) {
			return false;
		}
		$opened  = false;
		$clicked = false;
		foreach ( $rows as $r ) {
			$opened  = $opened || (int) $r->opens > 0 || (int) $r->clicks > 0;
			$clicked = $clicked || (int) $r->clicks > 0;
		}
		switch ( $cond['when'] ) {
			case 'opened':
				return $opened;
			case 'not_opened':
				return ! $opened;
			case 'clicked':
				return $clicked;
			case 'not_clicked':
				return ! $clicked;
		}
		return true;
	}

	/** Has this person met a sequence's "stop when" rule? Returns the reason, or ''. */
	private static function exit_reason( $settings, array $steps, $contact, $run = null ) {
		global $wpdb;
		$run_id  = $run && ! empty( $run->id ) ? (int) $run->id : 0; // 0 = not tied to one run: every run counts.
		if ( $settings['exit_tag'] && $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE tag_id = %d AND contact_id = %d', Ufmail_Install::table( 'tag_contact' ), $settings['exit_tag'], $contact->id ) ) ) {
			return __( 'Got the tag', 'ufirstmail' );
		}
		if ( $settings['exit_list'] && $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE list_id = %d AND contact_id = %d AND status = 'subscribed'", Ufmail_Install::table( 'list_contact' ), $settings['exit_list'], $contact->id ) ) ) {
			return __( 'Joined the list', 'ufirstmail' );
		}
		if ( $settings['exit_click'] && $steps ) {
			$ids   = array_map( 'intval', wp_list_pluck( $steps, 'id' ) );
			$marks = Ufmail_Util::placeholders( $ids );
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE contact_id = %d AND clicks > 0 AND (%d = 0 OR run_id IN (0, %d)) AND campaign_id IN ($marks) LIMIT 1", array_merge( array( Ufmail_Install::table( 'recipients' ), (int) $contact->id, $run_id, $run_id ), $ids ) ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders, one per id.
				return __( 'Clicked a link', 'ufirstmail' );
			}
		}
		/**
		 * An extra reason for a person to leave a sequence. Return a short reason, or an empty string to keep them in.
		 *
		 * @param string $reason   Empty.
		 * @param array  $settings The sequence's "stop when" settings.
		 * @param array  $steps    The sequence's emails.
		 * @param object $contact  The person.
		 * @param object|null $run The run being checked, when known.
		 */
		return (string) apply_filters( 'ufmail_automation_exit_reason', '', $settings, $steps, $contact, $run );
	}

	/* --------------------------------------------------------------- processing */

	/** Send every step that is due. Called by the one-minute cron. */
	public static function process( $limit = 0 ) {
		global $wpdb;
		$limit = $limit ?: max( 100, (int) Ufmail_Settings::get( 'batch_size' ) );
		$runs  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'active' AND next_run_at <= %s ORDER BY next_run_at ASC LIMIT %d", Ufmail_Install::table( 'runs' ), Ufmail_Util::now(), $limit ) );
		if ( ! $runs ) {
			return 0;
		}
		$sent   = 0;
		$cap    = (int) Ufmail_Settings::get( 'hourly_limit' );
		$mailer = Ufmail_SMTP::new_mailer( true );
		$cache  = array(); // automation id => array( automation, steps, settings )
		$t      = Ufmail_Install::table( 'runs' );
		foreach ( $runs as $run ) {
			if ( $cap > 0 && Ufmail_SMTP::sent_last_hour() >= $cap ) {
				break; // Try again next minute.
			}
			if ( ! isset( $cache[ $run->automation_id ] ) ) {
				$a                              = self::get( $run->automation_id );
				$cache[ $run->automation_id ] = $a ? array( $a, self::steps( $a->id ), self::settings_of( $a ) ) : null;
			}
			if ( ! $cache[ $run->automation_id ] || 'active' !== $cache[ $run->automation_id ][0]->status ) {
				continue; // Paused: leave the run waiting.
			}
			list( , $steps, $settings ) = $cache[ $run->automation_id ];

			$contact = Ufmail_Contacts::get( $run->contact_id );
			if ( ! $contact || 'subscribed' !== $contact->status ) {
				$wpdb->update( $t, array( 'status' => 'cancelled', 'exit_reason' => __( 'No longer subscribed', 'ufirstmail' ) ), array( 'id' => (int) $run->id ) );
				continue;
			}
			$step = $steps[ (int) $run->step ] ?? null;
			if ( ! $step ) {
				$wpdb->update( $t, array( 'status' => 'completed' ), array( 'id' => (int) $run->id ) );
				continue;
			}
			// Left early?
			$why = self::exit_reason( $settings, $steps, $contact, $run );
			if ( '' !== $why ) {
				$wpdb->update( $t, array( 'status' => 'exited', 'exit_reason' => $why ), array( 'id' => (int) $run->id ) );
				continue;
			}
			// Only send if they did what this email asks?
			$send = true;
			if ( $step->cond && ! self::condition_met( $step->cond, $steps, (int) $run->step, (int) $contact->id, $run ) ) {
				if ( 'stop' === $step->cond['else'] ) {
					$wpdb->update( $t, array( 'status' => 'exited', 'exit_reason' => /* translators: %d: position of the email in the sequence. */ sprintf( __( 'Did not meet the condition for email %d', 'ufirstmail' ), (int) $run->step + 1 ) ), array( 'id' => (int) $run->id ) );
					continue;
				}
				$send = false; // Skip this email and carry on with the next.
			}
			if ( $send && self::send_step( $step, $contact, $mailer, $run ) ) {
				++$sent;
				/**
				 * A sequence email was sent to someone.
				 *
				 * @param object $step    The email (a hidden campaign row).
				 * @param object $contact The person.
				 * @param object $run     Their place in the sequence.
				 */
				do_action( 'ufmail_sequence_step_sent', $step, $contact, $run );
			}
			$next = $steps[ (int) $run->step + 1 ] ?? null;
			if ( $next ) {
				$wpdb->update( $t, array( 'step' => (int) $run->step + 1, 'next_run_at' => gmdate( 'Y-m-d H:i:s', self::due_time( $next, time() + $next->delay * 60 ) ) ), array( 'id' => (int) $run->id ) );
			} else {
				$wpdb->update( $t, array( 'status' => 'completed' ), array( 'id' => (int) $run->id ) );
			}
		}
		try {
			$mailer->smtpClose();
		} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
			// Best effort.
		}
		return $sent;
	}

	/** Send one step to one person. */
	public static function send_step( $step, $contact, $mailer, $run = null ) {
		global $wpdb;
		$rec_table = Ufmail_Install::table( 'recipients' );
		$token     = Ufmail_Util::token( 20 );
		$added  = $wpdb->insert( $rec_table, array( 'campaign_id' => (int) $step->id, 'contact_id' => (int) $contact->id, 'email' => $contact->email, 'status' => 'queued', 'variant' => 'A', 'token' => $token, 'run_id' => $run && ! empty( $run->id ) ? (int) $run->id : 0 ) );
		$rec_id = $added ? (int) $wpdb->insert_id : 0;
		if ( ! $rec_id ) {
			return false; // This person already got this email.
		}
		$rec      = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $rec_table, $rec_id ) );
		$compiled = $step->compiled ?: Ufmail_Merge::compile( $step );
		list( $ok, $error ) = Ufmail_Sender::deliver_to( $step, $compiled, $rec, $contact, $mailer, 'automation' );
		if ( $ok ) {
			$wpdb->update( $rec_table, array( 'status' => 'sent', 'sent_at' => Ufmail_Util::now(), 'attempts' => 1 ), array( 'id' => $rec_id ) );
		} else {
			$hard = Ufmail_Sender::is_hard_bounce( $error );
			$wpdb->update( $rec_table, array( 'status' => 'failed', 'attempts' => 1, 'bounced' => $hard ? 1 : 0, 'error' => substr( $error, 0, 255 ) ), array( 'id' => $rec_id ) );
			if ( $hard ) {
				Ufmail_Contacts::set_status( $contact->id, 'bounced' );
			}
		}
		Ufmail_Campaigns::refresh_counts( $step->id );
		return $ok;
	}
}

/**
 * Add a subscribed contact (ID or email) to a sequence, whatever starts it.
 *
 * @param int        $sequence_id Sequence (automation) ID.
 * @param int|string $who         Contact ID or email address.
 * @return bool True if they were added; false if they are not a subscriber, are already in it, or it has no emails.
 */
function ufmail_enroll( $sequence_id, $who ) {
	return Ufmail_Automations::enroll_contact( $sequence_id, $who );
}
