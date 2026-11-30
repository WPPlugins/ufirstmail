<?php
/**
 * Amazon SES: bounce and complaint notifications.
 *
 * Amazon SES sends email over ordinary SMTP (see Ufmail_SMTP), but it tells you
 * about bounces and spam complaints afterwards, through an Amazon SNS topic.
 * This class is the web address SNS posts to. It checks every message really
 * came from Amazon (the signature is verified against Amazon's own certificate),
 * confirms the subscription, and turns bounces and complaints into contact
 * status changes, the same as the generic bounce webhook.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ufmail_SES {

	/** Where SNS certificates and confirmation links may live. Anything else is refused. */
	const SNS_HOST = '/^sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/';

	/** The address to give Amazon SNS as an HTTPS subscription endpoint. */
	public static function endpoint_url() {
		return Ufmail_Util::url( 'ses', array( 'key' => Ufmail_Settings::get( 'bounce_key' ) ) );
	}

	/** What we last heard from Amazon, for the settings screen: array( time, text ) or null. */
	public static function last_event() {
		$e = get_option( 'ufmail_ses_last' );
		return is_array( $e ) && ! empty( $e['time'] ) ? $e : null;
	}

	private static function remember( $text ) {
		update_option( 'ufmail_ses_last', array( 'time' => time(), 'text' => $text ), false );
	}

	/* ------------------------------------------------------------- endpoint */

	public static function handle_sns() {
		header( 'Content-Type: application/json' );
		nocache_headers();
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'POST' !== Ufmail_Util::request_method() || ! hash_equals( (string) Ufmail_Settings::get( 'bounce_key' ), $key ) ) {
			self::respond( 403, array( 'ok' => false, 'error' => 'forbidden' ) );
		}
		$raw = (string) file_get_contents( 'php://input' );
		if ( '' === $raw || strlen( $raw ) > 262144 ) {
			self::respond( 400, array( 'ok' => false, 'error' => 'bad body' ) );
		}
		$result = self::process( $raw );
		self::respond( $result['status'], $result['body'] );
	}

	private static function respond( $status, array $body ) {
		status_header( $status );
		echo wp_json_encode( $body );
		exit;
	}

	/**
	 * Work out what one SNS message says and act on it.
	 *
	 * @param string $raw The raw request body.
	 * @return array{status:int,body:array}
	 */
	public static function process( $raw ) {
		$msg = json_decode( $raw, true );
		if ( ! is_array( $msg ) || empty( $msg['Type'] ) ) {
			return array( 'status' => 400, 'body' => array( 'ok' => false, 'error' => 'not an SNS message' ) );
		}
		$topic = trim( (string) Ufmail_Settings::get( 'ses_topic_arn' ) );
		if ( '' !== $topic && ( $msg['TopicArn'] ?? '' ) !== $topic ) {
			return array( 'status' => 403, 'body' => array( 'ok' => false, 'error' => 'wrong topic' ) );
		}
		if ( ! self::verify( $msg ) ) {
			return array( 'status' => 403, 'body' => array( 'ok' => false, 'error' => 'signature check failed' ) );
		}
		switch ( $msg['Type'] ) {
			case 'SubscriptionConfirmation':
				$url = (string) ( $msg['SubscribeURL'] ?? '' );
				if ( ! self::is_sns_url( $url ) ) {
					return array( 'status' => 400, 'body' => array( 'ok' => false, 'error' => 'bad confirmation address' ) );
				}
				$res = wp_remote_get( $url, array( 'timeout' => 10 ) );
				if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) >= 300 ) {
					return array( 'status' => 502, 'body' => array( 'ok' => false, 'error' => 'could not confirm' ) );
				}
				self::remember( __( 'Amazon confirmed the connection', 'ufirstmail' ) );
				return array( 'status' => 200, 'body' => array( 'ok' => true, 'confirmed' => true ) );
			case 'Notification':
				$applied = self::notification( (string) ( $msg['Message'] ?? '' ) );
				return array( 'status' => 200, 'body' => array( 'ok' => true, 'applied' => $applied ) );
		}
		return array( 'status' => 200, 'body' => array( 'ok' => true ) );
	}

	/**
	 * Apply a bounce or complaint notification (the "Message" inside the SNS envelope).
	 *
	 * @return int How many addresses were updated.
	 */
	public static function notification( $message ) {
		$p = json_decode( $message, true );
		if ( ! is_array( $p ) ) {
			return 0;
		}
		$kind    = (string) ( $p['notificationType'] ?? $p['eventType'] ?? '' );
		$applied = 0;
		if ( 'Bounce' === $kind && ! empty( $p['bounce'] ) ) {
			$type = 'Permanent' === ( $p['bounce']['bounceType'] ?? '' ) ? 'hard' : 'soft';
			foreach ( (array) ( $p['bounce']['bouncedRecipients'] ?? array() ) as $r ) {
				$applied += Ufmail_Tracking::apply_bounce( (string) ( $r['emailAddress'] ?? '' ), $type ) ? 1 : 0;
			}
			self::remember( /* translators: %s: kind of notice, such as "a bounce". */ sprintf( __( 'Last notice: %s', 'ufirstmail' ), 'hard' === $type ? __( 'a bounce', 'ufirstmail' ) : __( 'a temporary bounce', 'ufirstmail' ) ) );
		} elseif ( 'Complaint' === $kind && ! empty( $p['complaint'] ) ) {
			foreach ( (array) ( $p['complaint']['complainedRecipients'] ?? array() ) as $r ) {
				$applied += Ufmail_Tracking::apply_bounce( (string) ( $r['emailAddress'] ?? '' ), 'complaint' ) ? 1 : 0;
			}
			self::remember( __( 'Last notice: a spam complaint', 'ufirstmail' ) );
		}
		return $applied;
	}

	/* ------------------------------------------------------------ signature */

	/**
	 * True only for a plain https address on an Amazon SNS host. The address is cleaned first and must come out unchanged,
	 * and it may not carry credentials, a port or a fragment.
	 *
	 * @param string $url Address from an SNS message.
	 * @return bool
	 */
	private static function is_sns_url( $url ) {
		$url = (string) $url;
		if ( '' === $url || esc_url_raw( $url, array( 'https' ) ) !== $url ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		return ! empty( $parts['scheme'] ) && 'https' === $parts['scheme'] && ! empty( $parts['host'] ) && preg_match( self::SNS_HOST, $parts['host'] ) && empty( $parts['user'] ) && empty( $parts['pass'] ) && empty( $parts['port'] ) && empty( $parts['fragment'] );
	}

	/** The exact text Amazon signed, per Amazon's documented field order. */
	public static function string_to_sign( array $m ) {
		$fields = 'Notification' === ( $m['Type'] ?? '' )
			? array( 'Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type' )
			: array( 'Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type' );
		$out = '';
		foreach ( $fields as $f ) {
			if ( isset( $m[ $f ] ) ) {
				$out .= $f . "\n" . $m[ $f ] . "\n";
			}
		}
		return $out;
	}

	private static function certificate( $url ) {
		// A signing certificate is a plain .pem file: no query string, and a path made only of safe characters.
		if ( ! self::is_sns_url( $url ) || null !== wp_parse_url( $url, PHP_URL_QUERY ) || ! preg_match( '#^/[A-Za-z0-9._-]+\.pem$#', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) {
			return '';
		}
		$pem = apply_filters( 'ufmail_sns_certificate', null, $url ); // Lets tests supply a certificate without the network.
		if ( is_string( $pem ) && '' !== $pem ) {
			return $pem;
		}
		$key = 'ufmail_sns_cert_' . md5( $url );
		$pem = get_transient( $key );
		if ( ! $pem ) {
			$res = wp_remote_get( $url, array( 'timeout' => 8 ) );
			$pem = is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
			if ( false === strpos( $pem, 'BEGIN CERTIFICATE' ) ) {
				return '';
			}
			set_transient( $key, $pem, DAY_IN_SECONDS );
		}
		return (string) $pem;
	}

	/** True only if the message was signed by Amazon SNS. */
	public static function verify( array $m ) {
		if ( ! function_exists( 'openssl_verify' ) || empty( $m['Signature'] ) || empty( $m['SigningCertURL'] ) ) {
			return false;
		}
		$algo = '2' === (string) ( $m['SignatureVersion'] ?? '' ) ? OPENSSL_ALGO_SHA256 : ( '1' === (string) ( $m['SignatureVersion'] ?? '' ) ? OPENSSL_ALGO_SHA1 : 0 );
		$pem  = self::certificate( (string) $m['SigningCertURL'] );
		$sig  = base64_decode( (string) $m['Signature'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decodes the Amazon SNS signature for verification.
		if ( ! $algo || '' === $pem || false === $sig ) {
			return false;
		}
		return 1 === openssl_verify( self::string_to_sign( $m ), $sig, $pem, $algo );
	}
}
