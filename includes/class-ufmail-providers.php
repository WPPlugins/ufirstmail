<?php
/**
 * The sending services UfirstMail can use, and how to reach each one.
 *
 * A provider is either an SMTP server (a preset that fills in the host, port and encryption), a sending API
 * (Mailgun, SendGrid, Postmark, Brevo, SparkPost, Elastic Email, SMTP2GO, Resend, Amazon SES) or the server's own
 * mail function. UfirstMail only ever contacts the service the site owner chooses and sets up, and only to send
 * the emails the owner asks it to send.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ufmail_Providers {

	/* --------------------------------------------------------------- catalog */

	/** One field of a provider's form. */
	private static function field( $key, $label, array $more = array() ) {
		return array_merge( array( 'key' => $key, 'label' => $label, 'secret' => false, 'required' => false, 'placeholder' => '', 'options' => array(), 'default' => '', 'help' => '' ), $more );
	}

	private static function api_key_field( $label = '' ) {
		return self::field( 'api_key', '' !== $label ? $label : __( 'API key', 'ufirstmail' ), array( 'secret' => true, 'required' => true ) );
	}

	private static function region_field( $options, $default ) {
		return self::field( 'region', __( 'Region', 'ufirstmail' ), array( 'options' => $options, 'default' => $default ) );
	}

	/**
	 * Every provider, keyed by slug. Add-ons add their own with the ufmail_providers filter.
	 *
	 * Keys: label, group (smtp|api|mail), type (smtp|api|mail), fields, preset (smtp only), help, webhook (the bounce
	 * webhook format UfirstMail understands), signup (a plain address, shown as a link).
	 *
	 * @return array<string,array>
	 */
	public static function all() {
		$us_eu = array( 'us' => __( 'United States', 'ufirstmail' ), 'eu' => __( 'Europe', 'ufirstmail' ) );
		$list  = array(
			'smtp'        => array(
				'label'  => __( 'Other SMTP', 'ufirstmail' ),
				'type'   => 'smtp',
				'help'   => __( 'Any email service or mail server that gives you an SMTP host, a username and a password.', 'ufirstmail' ),
				'fields' => array(
					self::field( 'host', __( 'Host', 'ufirstmail' ), array( 'required' => true, 'placeholder' => 'smtp.example.com' ) ),
					self::field( 'port', __( 'Port', 'ufirstmail' ), array( 'default' => '587', 'help' => __( '587 (TLS), 465 (SSL), 25', 'ufirstmail' ) ) ),
					self::field( 'encryption', __( 'Encryption', 'ufirstmail' ), array( 'options' => array( 'tls' => __( 'TLS (STARTTLS), usually port 587', 'ufirstmail' ), 'ssl' => __( 'SSL, usually port 465', 'ufirstmail' ), 'none' => __( 'None', 'ufirstmail' ) ), 'default' => 'tls' ) ),
					self::field( 'auth', __( 'My server needs a username and password', 'ufirstmail' ), array( 'options' => array( '1' => __( 'Yes', 'ufirstmail' ), '0' => __( 'No', 'ufirstmail' ) ), 'default' => '1' ) ),
					self::field( 'user', __( 'Username', 'ufirstmail' ) ),
					self::field( 'pass', __( 'Password', 'ufirstmail' ), array( 'secret' => true ) ),
				),
			),
			'ses_api'     => array(
				'label'   => __( 'Amazon SES (API)', 'ufirstmail' ),
				'type'    => 'api',
				'webhook' => 'ses',
				'help'    => __( 'Sends through the Amazon SES API with an access key. Create an IAM user that is allowed to send email with SES, and verify your sending domain or address in the same region.', 'ufirstmail' ),
				'fields'  => array(
					self::field( 'access_key', __( 'Access key ID', 'ufirstmail' ), array( 'required' => true ) ),
					self::field( 'secret_key', __( 'Secret access key', 'ufirstmail' ), array( 'secret' => true, 'required' => true ) ),
					self::field( 'region', __( 'AWS region', 'ufirstmail' ), array( 'default' => 'us-east-1', 'placeholder' => 'us-east-1', 'required' => true ) ),
					self::field( 'config_set', __( 'Configuration set (optional)', 'ufirstmail' ) ),
					self::field( 'rate', __( 'Send rate limit (emails per second, 0 = no limit)', 'ufirstmail' ), array( 'default' => '0' ) ),
				),
			),
			'ses_smtp'    => array(
				'label'   => __( 'Amazon SES (SMTP)', 'ufirstmail' ),
				'type'    => 'smtp',
				'webhook' => 'ses',
				'help'    => __( 'Uses the SES SMTP credentials from the SES console (not your AWS login).', 'ufirstmail' ),
				'fields'  => array(
					self::field( 'region', __( 'AWS region', 'ufirstmail' ), array( 'default' => 'us-east-1', 'placeholder' => 'us-east-1', 'required' => true ) ),
					self::field( 'user', __( 'SMTP username', 'ufirstmail' ), array( 'required' => true ) ),
					self::field( 'pass', __( 'SMTP password', 'ufirstmail' ), array( 'secret' => true, 'required' => true ) ),
					self::field( 'config_set', __( 'Configuration set (optional)', 'ufirstmail' ) ),
					self::field( 'rate', __( 'Send rate limit (emails per second, 0 = no limit)', 'ufirstmail' ), array( 'default' => '0' ) ),
				),
			),
			'mailgun'     => array(
				'label'   => 'Mailgun',
				'type'    => 'api',
				'webhook' => 'mailgun',
				'help'    => __( 'Use a private API key and a sending domain you have verified in Mailgun.', 'ufirstmail' ),
				'fields'  => array(
					self::api_key_field(),
					self::field( 'domain', __( 'Sending domain', 'ufirstmail' ), array( 'required' => true, 'placeholder' => 'mg.example.com' ) ),
					self::region_field( $us_eu, 'us' ),
				),
			),
			'sendgrid'    => array(
				'label'   => 'SendGrid',
				'type'    => 'api',
				'webhook' => 'sendgrid',
				'help'    => __( 'Create an API key with "Mail Send" permission and verify your sender.', 'ufirstmail' ),
				'fields'  => array( self::api_key_field() ),
			),
			'brevo'       => array(
				'label'   => 'Brevo',
				'type'    => 'api',
				'webhook' => 'brevo',
				'help'    => __( 'Use an API key (v3) and a sender you have verified in Brevo.', 'ufirstmail' ),
				'fields'  => array( self::api_key_field() ),
			),
			'postmark'    => array(
				'label'   => 'Postmark',
				'type'    => 'api',
				'webhook' => 'postmark',
				'help'    => __( 'Use the Server API token. Choose the message stream (the default "outbound" is for transactional email, "broadcast" for newsletters).', 'ufirstmail' ),
				'fields'  => array(
					self::api_key_field( __( 'Server API token', 'ufirstmail' ) ),
					self::field( 'stream', __( 'Message stream', 'ufirstmail' ), array( 'default' => 'outbound', 'placeholder' => 'broadcast' ) ),
				),
			),
			'sparkpost'   => array(
				'label'   => 'SparkPost',
				'type'    => 'api',
				'webhook' => 'sparkpost',
				'help'    => __( 'Use an API key with "Transmissions: Read/Write" permission and a verified sending domain.', 'ufirstmail' ),
				'fields'  => array( self::api_key_field(), self::region_field( $us_eu, 'us' ) ),
			),
			'elasticemail' => array(
				'label'  => 'Elastic Email',
				'type'   => 'api',
				'help'   => __( 'Use an API key with "Send Email" access and a verified sender.', 'ufirstmail' ),
				'fields' => array( self::api_key_field() ),
			),
			'smtp2go'     => array(
				'label'   => 'SMTP2GO',
				'type'    => 'api',
				'webhook' => 'smtp2go',
				'help'    => __( 'Use an API key with the "Email/Send" permission and a verified sender.', 'ufirstmail' ),
				'fields'  => array( self::api_key_field() ),
			),
			'resend'      => array(
				'label'   => 'Resend',
				'type'    => 'api',
				'webhook' => 'resend',
				'help'    => __( 'Use an API key with sending access and a domain verified in Resend.', 'ufirstmail' ),
				'fields'  => array( self::api_key_field() ),
			),
			'gmail'       => array(
				'label'  => __( 'Gmail / Google Workspace', 'ufirstmail' ),
				'type'   => 'smtp',
				'preset' => array( 'host' => 'smtp.gmail.com', 'port' => '587', 'encryption' => 'tls', 'auth' => '1' ),
				'help'   => __( 'Use your full email address and an app password (turn on 2-step verification, then create an app password). Gmail limits how many emails you can send each day, so it suits small lists only.', 'ufirstmail' ),
				'fields' => array(
					self::field( 'user', __( 'Email address', 'ufirstmail' ), array( 'required' => true ) ),
					self::field( 'pass', __( 'App password', 'ufirstmail' ), array( 'secret' => true, 'required' => true ) ),
				),
			),
			'microsoft'   => array(
				'label'  => __( 'Microsoft 365 / Outlook', 'ufirstmail' ),
				'type'   => 'smtp',
				'preset' => array( 'host' => 'smtp.office365.com', 'port' => '587', 'encryption' => 'tls', 'auth' => '1' ),
				'help'   => __( 'Use the mailbox address and its password. The mailbox must have "Authenticated SMTP" switched on in Microsoft 365.', 'ufirstmail' ),
				'fields' => array(
					self::field( 'user', __( 'Email address', 'ufirstmail' ), array( 'required' => true ) ),
					self::field( 'pass', __( 'Password', 'ufirstmail' ), array( 'secret' => true, 'required' => true ) ),
				),
			),
			'phpmail'     => array(
				'label'  => __( 'WordPress default mail', 'ufirstmail' ),
				'type'   => 'mail',
				'help'   => __( 'Uses this server\'s own mail function. Many hosts restrict it, so a sending service is strongly recommended.', 'ufirstmail' ),
				'fields' => array(),
			),
		);
		/**
		 * The sending services in the picker. An add-on can add one: slug => array( label, type (smtp|api|mail), fields, preset, help ).
		 * An API provider also needs a ufmail_send_via_{slug} filter that sends the email and returns array( bool $ok, string $error ).
		 *
		 * @param array $list Providers.
		 */
		return (array) apply_filters( 'ufmail_providers', $list );
	}

	public static function get( $slug ) {
		$all = self::all();
		return $all[ $slug ] ?? null;
	}

	/** The URL parts of a provider's bounce webhook, or '' when it has none. */
	public static function webhook_format( $slug ) {
		$p = self::get( $slug );
		return $p ? (string) ( $p['webhook'] ?? '' ) : '';
	}

	/* ------------------------------------------------------------------ send */

	/**
	 * Send one email through an API connection.
	 *
	 * @param array $conn A connection from Ufmail_Connections::get(): provider and cfg (secrets already decrypted).
	 * @param array $m    The message: to, to_name, subject, html, text, from_email, from_name, reply_to, headers.
	 * @return array{0:bool,1:string}
	 */
	public static function send( array $conn, array $m ) {
		$provider = (string) $conn['provider'];
		$cfg      = (array) $conn['cfg'];
		$msg      = array(
			'from_email' => (string) ( $m['from_email'] ?? '' ),
			'from_name'  => wp_specialchars_decode( (string) ( $m['from_name'] ?? '' ), ENT_QUOTES ),
			'to'         => (string) $m['to'],
			'to_name'    => wp_specialchars_decode( (string) ( $m['to_name'] ?? '' ), ENT_QUOTES ),
			'subject'    => wp_specialchars_decode( (string) $m['subject'], ENT_QUOTES ),
			'html'       => (string) $m['html'],
			'text'       => isset( $m['text'] ) ? (string) $m['text'] : Ufmail_Util::html_to_text( (string) $m['html'] ),
			'reply_to'   => ! empty( $m['reply_to'] ) && is_email( $m['reply_to'] ) ? (string) $m['reply_to'] : '',
			'headers'    => array_filter( (array) ( $m['headers'] ?? array() ), function ( $v, $k ) {
				return is_string( $k ) && '' !== $k && is_scalar( $v ) && ! preg_match( '/[\r\n]/', $k . $v );
			}, ARRAY_FILTER_USE_BOTH ),
		);
		if ( ! is_email( $msg['from_email'] ) || ! is_email( $msg['to'] ) ) {
			return array( false, __( 'The From or To address is not valid.', 'ufirstmail' ) );
		}
		$method = 'send_' . $provider;
		if ( method_exists( __CLASS__, $method ) ) {
			return self::$method( $cfg, $msg );
		}
		/**
		 * Send through a provider an add-on added. Return array( bool $ok, string $error ).
		 *
		 * @param array|null $result Null.
		 * @param array      $msg    The message.
		 * @param array      $cfg    The connection's settings.
		 */
		$res = apply_filters( 'ufmail_send_via_' . $provider, null, $msg, $cfg );
		return is_array( $res ) ? array( ! empty( $res[0] ), (string) ( $res[1] ?? '' ) ) : array( false, __( 'This sending service is not available.', 'ufirstmail' ) );
	}

	private static function named( $email, $name ) {
		$name = trim( str_replace( array( '"', "\r", "\n", '<', '>' ), '', (string) $name ) );
		return '' !== $name ? $name . ' <' . $email . '>' : $email;
	}

	/** One request. Returns array( int status, string body, string transport_error ). */
	private static function request( $url, array $args ) {
		$args = array_merge( array( 'method' => 'POST', 'timeout' => 20, 'redirection' => 0, 'user-agent' => 'UfirstMail/' . UFMAIL_VERSION ), $args );
		$res  = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return array( 0, '', $res->get_error_message() );
		}
		return array( (int) wp_remote_retrieve_response_code( $res ), (string) wp_remote_retrieve_body( $res ), '' );
	}

	/** Turn a failed response into one short sentence. Never includes a key. */
	private static function fail( $name, $status, $body, $transport, $keys = array( 'message', 'Message', 'error', 'Error', 'detail' ) ) {
		if ( '' !== $transport ) {
			/* translators: 1: the sending service, 2: the connection error. */
			return sprintf( __( 'Could not reach %1$s: %2$s', 'ufirstmail' ), $name, $transport );
		}
		$text = '';
		$json = json_decode( $body, true );
		if ( is_array( $json ) ) {
			$stack = array( $json );
			while ( $stack && '' === $text ) {
				$node = array_pop( $stack );
				foreach ( (array) $node as $k => $v ) {
					if ( is_string( $v ) && in_array( (string) $k, $keys, true ) && '' !== $v ) {
						$text = $v;
						break;
					}
					if ( is_array( $v ) ) {
						$stack[] = $v;
					}
				}
			}
		}
		if ( '' === $text ) {
			$text = trim( wp_strip_all_tags( substr( $body, 0, 160 ) ) );
		}
		/* translators: 1: the sending service, 2: HTTP status number, 3: what the service said. */
		return sprintf( __( '%1$s refused the email (%2$d): %3$s', 'ufirstmail' ), $name, $status, '' !== $text ? $text : __( 'no details given', 'ufirstmail' ) );
	}

	private static function json_args( array $headers, array $body ) {
		return array( 'headers' => array_merge( array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ), $headers ), 'body' => wp_json_encode( $body ) );
	}

	private static function send_mailgun( array $c, array $msg ) {
		$domain = trim( (string) ( $c['domain'] ?? '' ) );
		if ( '' === (string) ( $c['api_key'] ?? '' ) || '' === $domain || ! preg_match( '/^[A-Za-z0-9.-]+$/', $domain ) ) {
			return array( false, __( 'Mailgun needs an API key and a sending domain.', 'ufirstmail' ) );
		}
		$host = 'eu' === ( $c['region'] ?? 'us' ) ? 'api.eu.mailgun.net' : 'api.mailgun.net';
		$body = array(
			'from'    => self::named( $msg['from_email'], $msg['from_name'] ),
			'to'      => self::named( $msg['to'], $msg['to_name'] ),
			'subject' => $msg['subject'],
			'html'    => $msg['html'],
			'text'    => $msg['text'],
		);
		if ( '' !== $msg['reply_to'] ) {
			$body['h:Reply-To'] = $msg['reply_to'];
		}
		foreach ( $msg['headers'] as $k => $v ) {
			$body[ 'h:' . $k ] = (string) $v;
		}
		list( $code, $out, $err ) = self::request( 'https://' . $host . '/v3/' . rawurlencode( $domain ) . '/messages', array( 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( 'api:' . $c['api_key'] ) ), 'body' => $body ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication header.
		return 200 === $code ? array( true, '' ) : array( false, self::fail( 'Mailgun', $code, $out, $err ) );
	}

	private static function send_sendgrid( array $c, array $msg ) {
		if ( '' === (string) ( $c['api_key'] ?? '' ) ) {
			return array( false, __( 'SendGrid needs an API key.', 'ufirstmail' ) );
		}
		$to   = array( 'email' => $msg['to'] );
		if ( '' !== $msg['to_name'] ) {
			$to['name'] = $msg['to_name'];
		}
		$from = array( 'email' => $msg['from_email'] );
		if ( '' !== $msg['from_name'] ) {
			$from['name'] = $msg['from_name'];
		}
		$body = array(
			'personalizations' => array( array( 'to' => array( $to ) ) ),
			'from'             => $from,
			'subject'          => $msg['subject'],
			'content'          => array( array( 'type' => 'text/plain', 'value' => $msg['text'] ), array( 'type' => 'text/html', 'value' => $msg['html'] ) ),
		);
		if ( '' !== $msg['reply_to'] ) {
			$body['reply_to'] = array( 'email' => $msg['reply_to'] );
		}
		if ( $msg['headers'] ) {
			$body['headers'] = array_map( 'strval', $msg['headers'] );
		}
		list( $code, $out, $err ) = self::request( 'https://api.sendgrid.com/v3/mail/send', self::json_args( array( 'Authorization' => 'Bearer ' . $c['api_key'] ), $body ) );
		return ( $code >= 200 && $code < 300 ) ? array( true, '' ) : array( false, self::fail( 'SendGrid', $code, $out, $err ) );
	}

	private static function send_brevo( array $c, array $msg ) {
		if ( '' === (string) ( $c['api_key'] ?? '' ) ) {
			return array( false, __( 'Brevo needs an API key.', 'ufirstmail' ) );
		}
		$body = array(
			'sender'      => array_filter( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ), 'strlen' ),
			'to'          => array( array_filter( array( 'email' => $msg['to'], 'name' => $msg['to_name'] ), 'strlen' ) ),
			'subject'     => $msg['subject'],
			'htmlContent' => $msg['html'],
			'textContent' => $msg['text'],
		);
		if ( '' !== $msg['reply_to'] ) {
			$body['replyTo'] = array( 'email' => $msg['reply_to'] );
		}
		if ( $msg['headers'] ) {
			$body['headers'] = array_map( 'strval', $msg['headers'] );
		}
		list( $code, $out, $err ) = self::request( 'https://api.brevo.com/v3/smtp/email', self::json_args( array( 'api-key' => $c['api_key'] ), $body ) );
		return ( $code >= 200 && $code < 300 ) ? array( true, '' ) : array( false, self::fail( 'Brevo', $code, $out, $err ) );
	}

	private static function send_postmark( array $c, array $msg ) {
		if ( '' === (string) ( $c['api_key'] ?? '' ) ) {
			return array( false, __( 'Postmark needs a Server API token.', 'ufirstmail' ) );
		}
		$headers = array();
		foreach ( $msg['headers'] as $k => $v ) {
			$headers[] = array( 'Name' => (string) $k, 'Value' => (string) $v );
		}
		$body = array(
			'From'     => self::named( $msg['from_email'], $msg['from_name'] ),
			'To'       => self::named( $msg['to'], $msg['to_name'] ),
			'Subject'  => $msg['subject'],
			'HtmlBody' => $msg['html'],
			'TextBody' => $msg['text'],
			'Headers'  => $headers,
		);
		if ( '' !== $msg['reply_to'] ) {
			$body['ReplyTo'] = $msg['reply_to'];
		}
		$stream = trim( (string) ( $c['stream'] ?? '' ) );
		if ( '' !== $stream ) {
			$body['MessageStream'] = $stream;
		}
		list( $code, $out, $err ) = self::request( 'https://api.postmarkapp.com/email', self::json_args( array( 'X-Postmark-Server-Token' => $c['api_key'] ), $body ) );
		$json = json_decode( $out, true );
		$ok   = 200 === $code && ( ! is_array( $json ) || 0 === (int) ( $json['ErrorCode'] ?? 0 ) );
		return $ok ? array( true, '' ) : array( false, self::fail( 'Postmark', $code, $out, $err ) );
	}

	private static function send_sparkpost( array $c, array $msg ) {
		if ( '' === (string) ( $c['api_key'] ?? '' ) ) {
			return array( false, __( 'SparkPost needs an API key.', 'ufirstmail' ) );
		}
		$content = array(
			'from'    => array_filter( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ), 'strlen' ),
			'subject' => $msg['subject'],
			'html'    => $msg['html'],
			'text'    => $msg['text'],
		);
		if ( '' !== $msg['reply_to'] ) {
			$content['reply_to'] = $msg['reply_to'];
		}
		if ( $msg['headers'] ) {
			$content['headers'] = array_map( 'strval', $msg['headers'] );
		}
		$body = array(
			'recipients' => array( array( 'address' => array_filter( array( 'email' => $msg['to'], 'name' => $msg['to_name'] ), 'strlen' ) ) ),
			'content'    => $content,
		);
		$host = 'eu' === ( $c['region'] ?? 'us' ) ? 'api.eu.sparkpost.com' : 'api.sparkpost.com';
		list( $code, $out, $err ) = self::request( 'https://' . $host . '/api/v1/transmissions', self::json_args( array( 'Authorization' => $c['api_key'] ), $body ) );
		$json = json_decode( $out, true );
		$ok   = 200 === $code && is_array( $json ) && (int) ( $json['results']['total_accepted_recipients'] ?? 0 ) > 0;
		return $ok ? array( true, '' ) : array( false, self::fail( 'SparkPost', $code, $out, $err ) );
	}

	private static function send_elasticemail( array $c, array $msg ) {
		if ( '' === (string) ( $c['api_key'] ?? '' ) ) {
			return array( false, __( 'Elastic Email needs an API key.', 'ufirstmail' ) );
		}
		$content = array(
			'From'    => self::named( $msg['from_email'], $msg['from_name'] ),
			'Subject' => $msg['subject'],
			'Body'    => array(
				array( 'ContentType' => 'HTML', 'Content' => $msg['html'], 'Charset' => 'utf-8' ),
				array( 'ContentType' => 'PlainText', 'Content' => $msg['text'], 'Charset' => 'utf-8' ),
			),
		);
		if ( '' !== $msg['reply_to'] ) {
			$content['ReplyTo'] = $msg['reply_to'];
		}
		if ( $msg['headers'] ) {
			$content['Headers'] = array_map( 'strval', $msg['headers'] );
		}
		$body = array( 'Recipients' => array( 'To' => array( self::named( $msg['to'], $msg['to_name'] ) ) ), 'Content' => $content );
		list( $code, $out, $err ) = self::request( 'https://api.elasticemail.com/v4/emails/transactional', self::json_args( array( 'X-ElasticEmail-ApiKey' => $c['api_key'] ), $body ) );
		return ( $code >= 200 && $code < 300 ) ? array( true, '' ) : array( false, self::fail( 'Elastic Email', $code, $out, $err ) );
	}

	private static function send_smtp2go( array $c, array $msg ) {
		if ( '' === (string) ( $c['api_key'] ?? '' ) ) {
			return array( false, __( 'SMTP2GO needs an API key.', 'ufirstmail' ) );
		}
		$custom = array();
		foreach ( $msg['headers'] as $k => $v ) {
			$custom[] = array( 'header' => (string) $k, 'value' => (string) $v );
		}
		if ( '' !== $msg['reply_to'] ) {
			$custom[] = array( 'header' => 'Reply-To', 'value' => $msg['reply_to'] );
		}
		$body = array(
			'api_key'        => $c['api_key'],
			'to'             => array( self::named( $msg['to'], $msg['to_name'] ) ),
			'sender'         => self::named( $msg['from_email'], $msg['from_name'] ),
			'subject'        => $msg['subject'],
			'html_body'      => $msg['html'],
			'text_body'      => $msg['text'],
			'custom_headers' => $custom,
		);
		list( $code, $out, $err ) = self::request( 'https://api.smtp2go.com/v3/email/send', self::json_args( array(), $body ) );
		$json = json_decode( $out, true );
		$ok   = 200 === $code && is_array( $json ) && (int) ( $json['data']['succeeded'] ?? 0 ) > 0;
		return $ok ? array( true, '' ) : array( false, self::fail( 'SMTP2GO', $code, $out, $err, array( 'error', 'error_code', 'message' ) ) );
	}

	private static function send_resend( array $c, array $msg ) {
		if ( '' === (string) ( $c['api_key'] ?? '' ) ) {
			return array( false, __( 'Resend needs an API key.', 'ufirstmail' ) );
		}
		$body = array(
			'from'    => self::named( $msg['from_email'], $msg['from_name'] ),
			'to'      => array( self::named( $msg['to'], $msg['to_name'] ) ),
			'subject' => $msg['subject'],
			'html'    => $msg['html'],
			'text'    => $msg['text'],
		);
		if ( '' !== $msg['reply_to'] ) {
			$body['reply_to'] = $msg['reply_to'];
		}
		if ( $msg['headers'] ) {
			$body['headers'] = array_map( 'strval', $msg['headers'] );
		}
		list( $code, $out, $err ) = self::request( 'https://api.resend.com/emails', self::json_args( array( 'Authorization' => 'Bearer ' . $c['api_key'] ), $body ) );
		return ( $code >= 200 && $code < 300 ) ? array( true, '' ) : array( false, self::fail( 'Resend', $code, $out, $err ) );
	}

	private static function send_ses_api( array $c, array $msg ) {
		$region = strtolower( trim( (string) ( $c['region'] ?? '' ) ) );
		if ( '' === (string) ( $c['access_key'] ?? '' ) || '' === (string) ( $c['secret_key'] ?? '' ) || ! preg_match( '/^[a-z]{2}(-[a-z]+)+-\d$/', $region ) ) {
			return array( false, __( 'Amazon SES needs an access key, a secret key and a region.', 'ufirstmail' ) );
		}
		$headers = array();
		foreach ( $msg['headers'] as $k => $v ) {
			$headers[] = array( 'Name' => (string) $k, 'Value' => (string) $v );
		}
		$simple = array(
			'Subject' => array( 'Data' => $msg['subject'], 'Charset' => 'UTF-8' ),
			'Body'    => array( 'Html' => array( 'Data' => $msg['html'], 'Charset' => 'UTF-8' ), 'Text' => array( 'Data' => $msg['text'], 'Charset' => 'UTF-8' ) ),
		);
		if ( $headers ) {
			$simple['Headers'] = $headers;
		}
		$body = array(
			'FromEmailAddress' => self::named( $msg['from_email'], $msg['from_name'] ),
			'Destination'      => array( 'ToAddresses' => array( self::named( $msg['to'], $msg['to_name'] ) ) ),
			'Content'          => array( 'Simple' => $simple ),
		);
		if ( '' !== $msg['reply_to'] ) {
			$body['ReplyToAddresses'] = array( $msg['reply_to'] );
		}
		$set = trim( (string) ( $c['config_set'] ?? '' ) );
		if ( '' !== $set ) {
			$body['ConfigurationSetName'] = $set;
		}
		$json = wp_json_encode( $body );
		$host = 'email.' . $region . '.amazonaws.com';  // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- the Amazon SES API address, not a downloaded asset.
		$sign = self::sigv4( 'POST', $host, '/v2/email/outbound-emails', '', array( 'content-type' => 'application/json' ), $json, $region, 'ses', (string) $c['access_key'], (string) $c['secret_key'], gmdate( 'Ymd\THis\Z' ) );
		list( $code, $out, $err ) = self::request( 'https://' . $host . '/v2/email/outbound-emails', array( 'headers' => $sign, 'body' => $json ) );
		return 200 === $code ? array( true, '' ) : array( false, self::fail( 'Amazon SES', $code, $out, $err ) );
	}

	/**
	 * AWS Signature Version 4 for one request. Returns the headers to send (including Authorization).
	 *
	 * @param string $method  HTTP method.
	 * @param string $host    Host name.
	 * @param string $path    Path (already URI-encoded), starting with /.
	 * @param string $query   Canonical query string ('' for none).
	 * @param array  $headers Extra headers to sign, lower-case name => value.
	 * @param string $body    The request body.
	 * @param string $region  AWS region.
	 * @param string $service AWS service name.
	 * @param string $key     Access key id.
	 * @param string $secret  Secret access key.
	 * @param string $amzdate Time as YYYYMMDDTHHMMSSZ.
	 */
	public static function sigv4( $method, $host, $path, $query, array $headers, $body, $region, $service, $key, $secret, $amzdate ) {
		$day     = substr( $amzdate, 0, 8 );
		$headers = array_change_key_case( $headers, CASE_LOWER );
		$headers['host']       = $host;
		$headers['x-amz-date'] = $amzdate;
		ksort( $headers );
		$canon_headers = '';
		foreach ( $headers as $k => $v ) {
			$canon_headers .= $k . ':' . trim( preg_replace( '/\s+/', ' ', (string) $v ) ) . "\n";
		}
		$signed  = implode( ';', array_keys( $headers ) );
		$payload = hash( 'sha256', (string) $body );
		$canon   = implode( "\n", array( strtoupper( $method ), $path, $query, $canon_headers, $signed, $payload ) );
		$scope   = $day . '/' . $region . '/' . $service . '/aws4_request';
		$string  = implode( "\n", array( 'AWS4-HMAC-SHA256', $amzdate, $scope, hash( 'sha256', $canon ) ) );
		$k       = hash_hmac( 'sha256', 'aws4_request', hash_hmac( 'sha256', $service, hash_hmac( 'sha256', $region, hash_hmac( 'sha256', $day, 'AWS4' . $secret, true ), true ), true ), true );
		$sig     = hash_hmac( 'sha256', $string, $k );
		$out     = $headers;
		unset( $out['host'] );
		$out['Authorization'] = 'AWS4-HMAC-SHA256 Credential=' . $key . '/' . $scope . ', SignedHeaders=' . $signed . ', Signature=' . $sig;
		return $out;
	}

	/* ------------------------------------------------- bounce and complaint webhooks */

	/**
	 * Read a provider's bounce webhook and say what it reports.
	 *
	 * @param string $format One of the formats in the catalog (mailgun, sendgrid, postmark, brevo, sparkpost, smtp2go, resend).
	 * @param mixed  $data   The decoded JSON body.
	 * @return array<int,array{0:string,1:string}> List of array( email, 'hard'|'soft'|'complaint' ).
	 */
	public static function parse_events( $format, $data ) {
		$out  = array();
		$data = is_array( $data ) ? $data : array();
		$add  = function ( $email, $type ) use ( &$out ) {
			$email = Ufmail_Util::normalize_email( (string) $email );
			if ( '' !== $email ) {
				$out[] = array( $email, $type );
			}
		};
		switch ( $format ) {
			case 'mailgun':
				$e = (array) ( $data['event-data'] ?? array() );
				if ( 'failed' === ( $e['event'] ?? '' ) ) {
					$perm = isset( $e['severity'] ) && 'permanent' === $e['severity'];
					$add( $e['recipient'] ?? '', $perm ? 'hard' : 'soft' );
				} elseif ( 'complained' === ( $e['event'] ?? '' ) ) {
					$add( $e['recipient'] ?? '', 'complaint' );
				}
				break;
			case 'sendgrid':
				foreach ( isset( $data[0] ) ? $data : array( $data ) as $e ) {
					$e = (array) $e;
					if ( 'bounce' === ( $e['event'] ?? '' ) ) {
						$blocked = isset( $e['type'] ) && 'blocked' === $e['type'];
						$add( $e['email'] ?? '', $blocked ? 'soft' : 'hard' );
					} elseif ( 'spamreport' === ( $e['event'] ?? '' ) ) {
						$add( $e['email'] ?? '', 'complaint' );
					}
				}
				break;
			case 'postmark':
				if ( 'Bounce' === ( $data['RecordType'] ?? '' ) ) {
					$add( $data['Email'] ?? '', in_array( $data['Type'] ?? '', array( 'HardBounce', 'BadEmailAddress', 'ManuallyDeactivated', 'Blocked' ), true ) ? 'hard' : 'soft' );
				} elseif ( 'SpamComplaint' === ( $data['RecordType'] ?? '' ) ) {
					$add( $data['Email'] ?? '', 'complaint' );
				}
				break;
			case 'brevo':
				$ev = (string) ( $data['event'] ?? '' );
				if ( 'hard_bounce' === $ev || 'invalid_email' === $ev || 'blocked' === $ev ) {
					$add( $data['email'] ?? '', 'hard' );
				} elseif ( 'soft_bounce' === $ev ) {
					$add( $data['email'] ?? '', 'soft' );
				} elseif ( 'spam' === $ev || 'complaint' === $ev ) {
					$add( $data['email'] ?? '', 'complaint' );
				}
				break;
			case 'sparkpost':
				foreach ( isset( $data[0] ) ? $data : array( $data ) as $row ) {
					$msys = (array) ( ( (array) $row )['msys'] ?? array() );
					$me   = (array) ( $msys['message_event'] ?? array() );
					if ( 'bounce' === ( $me['type'] ?? '' ) ) {
						$add( $me['rcpt_to'] ?? '', in_array( (string) ( $me['bounce_class'] ?? '' ), array( '10', '30' ), true ) ? 'hard' : 'soft' );
					}
					$se = (array) ( $msys['spam_event'] ?? array() );
					if ( ! empty( $se['rcpt_to'] ) ) {
						$add( $se['rcpt_to'], 'complaint' );
					}
				}
				break;
			case 'smtp2go':
				if ( 'bounce' === ( $data['event'] ?? '' ) ) {
					$add( $data['email'] ?? ( $data['rcpt'] ?? '' ), 'soft' === ( $data['bounce'] ?? 'hard' ) ? 'soft' : 'hard' );
				} elseif ( 'spam' === ( $data['event'] ?? '' ) ) {
					$add( $data['email'] ?? ( $data['rcpt'] ?? '' ), 'complaint' );
				}
				break;
			case 'resend':
				$to = (array) ( $data['data']['to'] ?? array() );
				if ( 'email.bounced' === ( $data['type'] ?? '' ) ) {
					foreach ( $to as $addr ) {
						$perm = ! isset( $data['data']['bounce']['type'] ) || 'Permanent' === $data['data']['bounce']['type'];
						$add( preg_match( '/<([^>]+)>/', (string) $addr, $m ) ? $m[1] : $addr, $perm ? 'hard' : 'soft' );
					}
				} elseif ( 'email.complained' === ( $data['type'] ?? '' ) ) {
					foreach ( $to as $addr ) {
						$add( preg_match( '/<([^>]+)>/', (string) $addr, $m ) ? $m[1] : $addr, 'complaint' );
					}
				}
				break;
		}
		return $out;
	}
}
