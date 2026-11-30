<?php
/**
 * SMTP delivery and the email log.
 *
 * One place configures PHPMailer, so campaigns, confirmation emails, test
 * emails and (optionally) every other email WordPress sends all go through the
 * same server.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

use PHPMailer\PHPMailer\PHPMailer;

class Ufmail_SMTP {

	public static function init() {
		add_action( 'phpmailer_init', array( __CLASS__, 'on_phpmailer_init' ) );
		add_filter( 'wp_mail_from', array( __CLASS__, 'filter_from' ), 99 );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'filter_from_name' ), 99 );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'maybe_send_wp_mail_by_api' ), 10, 2 );
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'log_wp_success' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'log_wp_failure' ) );
	}

	/* -------------------------------------------------------------- mailer */

	private static function load_phpmailer() {
		if ( ! class_exists( 'PHPMailer\PHPMailer\PHPMailer', false ) ) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		}
	}

	/** True when Amazon SES is the chosen provider. */
	public static function is_ses() {
		return 'ses' === Ufmail_Settings::get( 'smtp_provider' );
	}

	/** The server we connect to: Amazon's regional endpoint for SES, otherwise whatever was typed in. */
	public static function host() {
		$host = self::is_ses() ? 'email-smtp.' . Ufmail_Settings::get( 'ses_region' ) . '.amazonaws.com' : trim( (string) Ufmail_Settings::get( 'smtp_host' ) ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- the SES SMTP hostname, not a downloaded asset.
		return (string) apply_filters( 'ufmail_smtp_host', $host );
	}

	/** Sending services in the Provider list. Add-ons add their own with this filter (slug => label). */
	public static function providers() {
		return (array) apply_filters(
			'ufmail_delivery_providers',
			array(
				'custom' => __( 'Another SMTP server (Brevo, Postmark, Mailgun, your host...)', 'ufirstmail' ),
				'ses'    => __( 'Amazon SES', 'ufirstmail' ),
			)
		);
	}

	/** True when the SMTP settings are filled in and switched on. */
	public static function is_smtp() {
		$ready = (bool) Ufmail_Settings::get( 'smtp_enabled' ) && '' !== self::host();
		/**
		 * Whether sending is set up. An add-on that sends in another way (an email API) can return true.
		 *
		 * @param bool $ready True when SMTP is switched on and has a host.
		 */
		return (bool) apply_filters( 'ufmail_smtp_ready', $ready );
	}

	/** True when email will go out through a sending service: SMTP is on, or the default connection is an API. */
	public static function is_ready() {
		return self::is_smtp() || Ufmail_Connections::default_is_api();
	}

	/** Headers Amazon SES reads (it strips them before delivery). */
	public static function provider_headers() {
		$headers = array();
		$set     = trim( (string) Ufmail_Settings::get( 'ses_config_set' ) );
		if ( self::is_smtp() && self::is_ses() && '' !== $set ) {
			$headers['X-SES-CONFIGURATION-SET'] = $set;
		}
		return $headers;
	}

	/** Milliseconds to wait between emails: the larger of the pause setting and what Amazon SES's send rate needs. */
	public static function delay_ms() {
		$delay = (int) Ufmail_Settings::get( 'send_delay_ms' );
		$rate  = (int) Ufmail_Settings::get( 'ses_rate' );
		if ( self::is_ses() && $rate > 0 ) {
			$delay = max( $delay, (int) ceil( 1000 / $rate ) );
		}
		return max( $delay, Ufmail_Connections::rate_delay_ms() );
	}

	/** Point a PHPMailer at the configured server. */
	public static function configure( $mailer, $conn = null ) {
		$s = Ufmail_Settings::all();
		if ( is_array( $conn ) && 'smtp' === $conn['type'] ) {
			// A saved connection other than the default: use its own details.
			$x                   = Ufmail_Connections::smtp_params( $conn );
			$mailer->isSMTP();
			$mailer->Host        = $x['host'];
			$mailer->Port        = (int) $x['port'];
			$mailer->SMTPAuth    = (bool) $x['auth'];
			$mailer->SMTPSecure  = 'ssl' === $x['encryption'] ? PHPMailer::ENCRYPTION_SMTPS : ( 'tls' === $x['encryption'] ? PHPMailer::ENCRYPTION_STARTTLS : '' );
			$mailer->SMTPAutoTLS = 'none' !== $x['encryption'];
			$mailer->Timeout     = 20;
			if ( $mailer->SMTPAuth ) {
				$mailer->Username = $x['user'];
				$mailer->Password = $x['pass'];
			}
		} elseif ( is_array( $conn ) && 'mail' === $conn['type'] ) {
			$mailer->isMail();
		} elseif ( self::is_smtp() ) {
			$mailer->isSMTP();
			$mailer->Host        = self::host();
			$mailer->Port        = (int) $s['smtp_port'];
			$mailer->SMTPAuth    = self::is_ses() || (bool) $s['smtp_auth']; // Amazon SES always needs its SMTP credentials.
			$mailer->SMTPSecure  = 'ssl' === $s['smtp_encryption'] ? PHPMailer::ENCRYPTION_SMTPS : ( 'tls' === $s['smtp_encryption'] ? PHPMailer::ENCRYPTION_STARTTLS : '' );
			$mailer->SMTPAutoTLS = 'none' !== $s['smtp_encryption'];
			$mailer->Timeout     = 20;
			if ( $mailer->SMTPAuth ) {
				$mailer->Username = $s['smtp_user'];
				$mailer->Password = Ufmail_Settings::smtp_password();
			}
		} else {
			$mailer->isMail();
		}
		/**
		 * The PHPMailer object has been set up from the settings. Add-ons can adjust it.
		 *
		 * @param PHPMailer $mailer   The mailer.
		 * @param array     $settings UfirstMail settings.
		 */
		do_action( 'ufmail_mailer_configured', $mailer, $s );
	}

	/** Most SMTP servers refuse WordPress's default sender (wordpress@yoursite), so use the configured one. */
	private static function forcing_from() {
		return self::is_smtp() && Ufmail_Settings::get( 'smtp_all_mail' ) && Ufmail_Settings::get( 'smtp_force_from' ) && is_email( Ufmail_Settings::get( 'from_email' ) );
	}

	public static function filter_from( $from ) {
		return self::forcing_from() ? Ufmail_Settings::get( 'from_email' ) : $from;
	}

	public static function filter_from_name( $name ) {
		return ( self::forcing_from() && '' !== (string) Ufmail_Settings::get( 'from_name' ) ) ? Ufmail_Settings::get( 'from_name' ) : $name;
	}

	/** Route wp_mail() through SMTP too, when that is switched on. */
	public static function on_phpmailer_init( $phpmailer ) {
		if ( ! self::is_smtp() || ! Ufmail_Settings::get( 'smtp_all_mail' ) ) {
			return;
		}
		self::configure( $phpmailer );
		foreach ( self::provider_headers() as $hname => $hvalue ) {
			$phpmailer->addCustomHeader( $hname, $hvalue );
		}
		if ( Ufmail_Settings::get( 'smtp_force_from' ) && is_email( Ufmail_Settings::get( 'from_email' ) ) ) {
			try {
				$phpmailer->setFrom( Ufmail_Settings::get( 'from_email' ), (string) Ufmail_Settings::get( 'from_name' ), false );
			} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
				// Keep the original From if the configured one is rejected.
			}
		}
	}

	/** A fresh PHPMailer (exceptions on). Reuse one across a batch with $keepalive. */
	public static function new_mailer( $keepalive = false, $conn = null ) {
		self::load_phpmailer();
		$mailer            = new PHPMailer( true );
		$mailer->CharSet   = 'UTF-8';
		$mailer->XMailer   = 'UfirstMail';
		$mailer->SMTPKeepAlive = (bool) $keepalive;
		self::configure( $mailer, $conn );
		return $mailer;
	}

	/**
	 * Send one message.
	 *
	 * @param array $m {to, subject, html, text?, from_email?, from_name?, reply_to?, headers?, context?, campaign_id?, mailer?, log?}
	 * @return array{0:bool,1:string} Whether it was accepted, and the error if not.
	 */
	public static function deliver( array $m ) {
		/**
		 * Last chance to change an email before it is sent, or to stop it (return false).
		 *
		 * @param array $m The message: to, to_name, subject, html, from_email, from_name, reply_to, headers, context, campaign_id.
		 */
		$m = apply_filters( 'ufmail_before_send', $m );
		if ( ! is_array( $m ) ) {
			return array( false, __( 'Sending was cancelled.', 'ufirstmail' ) );
		}
		$s       = Ufmail_Settings::all();
		$from    = $m['from_email'] ?? $s['from_email'];
		$name    = $m['from_name'] ?? $s['from_name'];
		$m['from_email'] = $from;
		$m['from_name']  = $name;
		$context = $m['context'] ?? 'system';
		$error   = '';
		$conn    = Ufmail_Connections::resolve( (string) ( $m['connection'] ?? '' ) );
		/**
		 * Deliver the email some other way (an email API). Return array( bool $ok, string $error ) to take over, or null to use SMTP.
		 *
		 * @param array|null $result Null.
		 * @param array      $m      The message.
		 */
		$pre = apply_filters( 'ufmail_pre_deliver', null, $m );
		if ( is_array( $pre ) ) {
			$error = ! empty( $pre[0] ) ? '' : ( (string) ( $pre[1] ?? '' ) ?: __( 'Delivery failed.', 'ufirstmail' ) );
		} else {
			$error = self::attempt( $m, $conn );
			$spare = '' !== $error ? Ufmail_Connections::fallback_for( $conn ) : null;
			if ( $spare && self::worth_retrying( $error ) && '' === self::attempt( $m, $spare ) ) {
				$error      = '';
				$m['sent_by_fallback'] = (string) $spare['id'];
			}
		}
		$ok = '' === $error;
		if ( ! isset( $m['log'] ) || $m['log'] ) {
			self::log( $m['to'], (string) $m['subject'], $ok ? 'sent' : 'failed', $error, $context, (int) ( $m['campaign_id'] ?? 0 ) );
		}
		/**
		 * An email has been handed to the mail server (or failed).
		 *
		 * @param array  $m     The message.
		 * @param bool   $ok    True when it was accepted.
		 * @param string $error The error, if any.
		 */
		do_action( 'ufmail_after_send', $m, $ok, $error );
		return array( $ok, $error );
	}

	/**
	 * One try at sending a message through one connection (null means the settings as they are).
	 *
	 * @return string The error, or '' when it was accepted.
	 */
	private static function attempt( array $m, $conn ) {
		if ( is_array( $conn ) && 'api' === $conn['type'] ) {
			list( $ok, $err ) = Ufmail_Providers::send( $conn, $m );
			return $ok ? '' : ( $err ?: __( 'Delivery failed.', 'ufirstmail' ) );
		}
		// The batch's own mailer is set up for the default connection, so another connection gets its own.
		$own    = is_array( $conn ) && empty( $conn['is_default'] );
		$given  = isset( $m['mailer'] ) && ( ! $own || ( (string) ( $m['mailer_conn'] ?? '' ) === (string) $conn['id'] ) );
		$mailer = $given ? $m['mailer'] : self::new_mailer( false, $own ? $conn : null );
		try {
			$mailer->clearAllRecipients();
			$mailer->clearReplyTos();
			$mailer->clearCustomHeaders();
			$mailer->clearAttachments();
			$mailer->setFrom( $m['from_email'], wp_specialchars_decode( (string) $m['from_name'], ENT_QUOTES ), false );
			if ( ! empty( $m['reply_to'] ) && is_email( $m['reply_to'] ) ) {
				$mailer->addReplyTo( $m['reply_to'] );
			}
			$mailer->addAddress( $m['to'], (string) ( $m['to_name'] ?? '' ) );
			$mailer->isHTML( true );
			$mailer->Subject = wp_specialchars_decode( (string) $m['subject'], ENT_QUOTES );
			$mailer->Body    = (string) $m['html'];
			$mailer->AltBody = isset( $m['text'] ) ? (string) $m['text'] : Ufmail_Util::html_to_text( $m['html'] );
			$domain          = wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'localhost';
			$mailer->MessageID = '<' . Ufmail_Util::token( 24 ) . '@' . $domain . '>';
			foreach ( array_merge( self::provider_headers(), (array) ( $m['headers'] ?? array() ) ) as $hname => $hvalue ) {
				$mailer->addCustomHeader( $hname, $hvalue );
			}
			$mailer->send();
		} catch ( \Exception $e ) {
			return $mailer->ErrorInfo ?: $e->getMessage();
		}
		return '';
	}

	/** A problem with the sending service (sign-in, outage, limits) is worth trying the spare connection for. A bad address or a "slow down" is not. */
	private static function worth_retrying( $error ) {
		return ! Ufmail_Sender::is_hard_bounce( $error ) && ! Ufmail_Sender::is_throttle( $error );
	}

	/** wp_mail() through an API connection (the default one), when "use it for all WordPress email" is on. */
	public static function maybe_send_wp_mail_by_api( $pre, $atts ) {
		if ( null !== $pre || ! Ufmail_Settings::get( 'smtp_all_mail' ) || ! Ufmail_Connections::default_is_api() ) {
			return $pre;
		}
		$atts    = (array) $atts;
		$headers = is_array( $atts['headers'] ?? null ) ? $atts['headers'] : preg_split( '/\r\n|\r|\n/', (string) ( $atts['headers'] ?? '' ) );
		$html    = false;
		$from    = '';
		$fname   = '';
		$reply   = '';
		foreach ( (array) $headers as $line ) {
			if ( ! is_string( $line ) || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $k, $v ) = array_map( 'trim', explode( ':', $line, 2 ) );
			switch ( strtolower( $k ) ) {
				case 'content-type':
					$html = false !== stripos( $v, 'text/html' );
					break;
				case 'from':
					if ( preg_match( '/^(.*?)<([^>]+)>$/', $v, $mm ) ) {
						$fname = trim( $mm[1], " \"'" );
						$from  = trim( $mm[2] );
					} else {
						$from = $v;
					}
					break;
				case 'reply-to':
					$reply = preg_match( '/<([^>]+)>/', $v, $mm ) ? $mm[1] : $v;
					break;
				case 'cc':
				case 'bcc':
					return null; // Not something the sending APIs do the same way: let WordPress handle it.
			}
		}
		if ( ! empty( $atts['attachments'] ) ) {
			return null;
		}
		// These are WordPress's own wp_mail filters, applied here because this replaces wp_mail()'s sending.
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$from  = apply_filters( 'wp_mail_from', is_email( $from ) ? $from : (string) Ufmail_Settings::get( 'from_email' ) );
		$fname = (string) apply_filters( 'wp_mail_from_name', '' !== $fname ? $fname : (string) Ufmail_Settings::get( 'from_name' ) );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$body  = (string) ( $atts['message'] ?? '' );
		$ok    = true;
		foreach ( (array) ( $atts['to'] ?? array() ) as $to ) {
			foreach ( is_array( $to ) ? $to : explode( ',', (string) $to ) as $one ) {
				$one = preg_match( '/<([^>]+)>/', (string) $one, $mm ) ? $mm[1] : trim( (string) $one );
				if ( ! is_email( $one ) ) {
					continue;
				}
				list( $sent, $err ) = Ufmail_Providers::send(
					Ufmail_Connections::default_connection(),
					array( 'to' => $one, 'subject' => (string) ( $atts['subject'] ?? '' ), 'html' => $html ? $body : nl2br( esc_html( $body ) ), 'text' => $html ? Ufmail_Util::html_to_text( $body ) : $body, 'from_email' => $from, 'from_name' => $fname, 'reply_to' => $reply )
				);
				$ok = $ok && $sent;
				if ( Ufmail_Settings::get( 'log_all_mail' ) ) {
					self::log( $one, (string) ( $atts['subject'] ?? '' ), $sent ? 'sent' : 'failed', $err, 'wp' );
				}
			}
		}
		return $ok;
	}
	/* ----------------------------------------------------------------- tests */

	/**
	 * Connect and log in without sending anything.
	 *
	 * @return array{ok:bool,message:string,debug:string}
	 */
	public static function test_connection( $conn_id = '' ) {
		$conn = '' !== (string) $conn_id ? Ufmail_Connections::get( $conn_id ) : null;
		if ( $conn && 'smtp' !== $conn['type'] ) {
			return array( 'ok' => false, 'message' => __( 'This sending service has no separate connection test. Send a test email instead.', 'ufirstmail' ), 'debug' => '' );
		}
		$use = $conn && empty( $conn['is_default'] ) ? $conn : null;
		if ( ! $conn && ! self::is_smtp() ) {
			return array( 'ok' => false, 'message' => __( 'SMTP is switched off, so email goes out through this server\'s own mail function.', 'ufirstmail' ), 'debug' => '' );
		}
		$debug  = '';
		$mailer = self::new_mailer( false, $use );
		$mailer->SMTPDebug   = 2;
		$mailer->Debugoutput = function ( $str ) use ( &$debug ) {
			$debug .= $str;
		};
		try {
			$ok = $mailer->smtpConnect();
			$mailer->smtpClose();
			$message = $ok ? /* translators: %s: server address. */ sprintf( __( 'Connected and signed in to %s successfully.', 'ufirstmail' ), $mailer->Host ) : __( 'Could not connect.', 'ufirstmail' );
		} catch ( \Exception $e ) {
			$ok      = false;
			$message = $mailer->ErrorInfo ?: $e->getMessage();
		}
		return array( 'ok' => (bool) $ok, 'message' => $message, 'debug' => Ufmail_Util::redact( $debug ) );
	}

	/**
	 * Send a real test message and report what the server said.
	 *
	 * @return array{ok:bool,message:string,debug:string}
	 */
	public static function send_test( $to, $conn_id = '' ) {
		$to = Ufmail_Util::normalize_email( $to );
		if ( '' === $to ) {
			return array( 'ok' => false, 'message' => __( 'Enter a valid email address.', 'ufirstmail' ), 'debug' => '' );
		}
		$debug  = '';
		$conn   = Ufmail_Connections::resolve( $conn_id );
		$use    = $conn && empty( $conn['is_default'] ) ? $conn : null;
		$mailer = self::new_mailer( false, $use );
		$mailer->SMTPDebug   = 2;
		$mailer->Debugoutput = function ( $str ) use ( &$debug ) {
			$debug .= $str;
		};
		$html = Ufmail_Templates::wrap_simple(
			'<h2 style="margin:0 0 12px;">' . esc_html__( 'It works', 'ufirstmail' ) . '</h2><p>' . esc_html__( 'This is a test email from UfirstMail. If you can read it, your sending setup is working.', 'ufirstmail' ) . '</p><p style="color:#64748b;font-size:13px;">' . esc_html( /* translators: 1: date and time, 2: the sending method. */ sprintf( __( 'Sent %1$s using %2$s.', 'ufirstmail' ), wp_date( 'j M Y, H:i' ), $conn ? $conn['name'] : ( self::is_smtp() ? ( self::is_ses() ? /* translators: %s: server address. */ sprintf( __( 'Amazon SES (%s)', 'ufirstmail' ), self::host() ) : /* translators: %s: server address. */ sprintf( __( 'SMTP (%s)', 'ufirstmail' ), self::host() ) ) : __( 'the server mail function', 'ufirstmail' ) ) ) ) . '</p>'
		);
		list( $ok, $error ) = self::deliver( array( 'to' => $to, 'subject' => __( 'UfirstMail test email', 'ufirstmail' ), 'html' => $html, 'mailer' => $mailer, 'mailer_conn' => $conn ? $conn['id'] : '', 'connection' => $conn ? $conn['id'] : '', 'context' => 'test' ) );
		return array( 'ok' => $ok, 'message' => $ok ? /* translators: %s: email address. */ sprintf( __( 'Test email accepted for %s. Check the inbox (and spam).', 'ufirstmail' ), $to ) : $error, 'debug' => Ufmail_Util::redact( $debug ) );
	}

	/* ------------------------------------------------------------------- log */

	public static function log( $to, $subject, $status, $error, $context, $campaign_id = 0 ) {
		global $wpdb;
		$wpdb->insert(
			Ufmail_Install::table( 'log' ),
			array(
				'to_email'    => substr( (string) $to, 0, 190 ),
				'subject'     => substr( (string) $subject, 0, 300 ),
				'status'      => $status,
				'error'       => substr( (string) $error, 0, 1000 ),
				'context'     => $context,
				'campaign_id' => (int) $campaign_id,
				'created_at'  => Ufmail_Util::now(),
			)
		);
	}

	public static function log_wp_success( $mail_data ) {
		if ( ! Ufmail_Settings::get( 'log_all_mail' ) ) {
			return;
		}
		foreach ( (array) ( $mail_data['to'] ?? array() ) as $to ) {
			self::log( $to, (string) ( $mail_data['subject'] ?? '' ), 'sent', '', 'wp' );
		}
	}

	public static function log_wp_failure( $error ) {
		if ( ! Ufmail_Settings::get( 'log_all_mail' ) || ! is_wp_error( $error ) ) {
			return;
		}
		$data = (array) $error->get_error_data();
		foreach ( (array) ( $data['to'] ?? array( '' ) ) as $to ) {
			self::log( $to, (string) ( $data['subject'] ?? '' ), 'failed', $error->get_error_message(), 'wp' );
		}
	}

	/** Messages sent by campaigns and automations in the last hour (for the hourly limit). */
	public static function sent_last_hour() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'sent' AND context IN ('campaign','automation') AND created_at >= %s", Ufmail_Install::table( 'log' ), gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
	}
}
