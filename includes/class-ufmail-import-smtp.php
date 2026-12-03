<?php
/**
 * Import sending settings from another SMTP plugin: WP Mail SMTP, Easy WP SMTP, FluentSMTP, Post SMTP, WP SMTP (now
 * Solid Mail) and Gmail SMTP.
 *
 * The other plugin's settings are only read, never changed or deleted, so it keeps working until you switch it off.
 * Passwords and API keys are read the way that plugin itself reads them. When one cannot be read (for example it was
 * encrypted with a key this site no longer has), the import asks you to type it.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ufmail_Import_SMTP {

	/**
	 * Sending setups found in other plugins that UfirstMail can import, keyed by a short id.
	 *
	 * Each entry: source (plugin name), provider (UfirstMail provider slug), name (for the new connection),
	 * fields (provider field key => value, secrets included; never print these), missing (secret field keys that
	 * could not be read), summary (a line without secrets), from_email, from_name, active (the plugin is running),
	 * and optionally note (why a secret must be typed, when it is not simply unreadable).
	 *
	 * @return array<string, array>
	 */
	public static function found() {
		$out = array();
		foreach ( array( 'wpms', 'ewps', 'ewps1', 'fluent', 'postsmtp', 'solid', 'wpsmtp1', 'gmailsmtp' ) as $source ) {
			foreach ( self::read( $source ) as $key => $item ) {
				if ( empty( $item['skip'] ) ) {
					$out[ $key ] = $item;
				}
			}
		}
		return $out;
	}

	/**
	 * Setups found that cannot be imported, with the reason (for example Gmail sign-in through Google, which needs
	 * its own app approval and cannot be copied).
	 *
	 * @return array<int, array{source:string, reason:string}>
	 */
	public static function skipped() {
		$out = array();
		foreach ( array( 'wpms', 'ewps', 'ewps1', 'fluent', 'postsmtp', 'solid', 'wpsmtp1', 'gmailsmtp' ) as $source ) {
			foreach ( self::read( $source ) as $item ) {
				if ( ! empty( $item['skip'] ) ) {
					$out[] = array( 'source' => $item['source'], 'reason' => $item['skip'] );
				}
			}
		}
		return $out;
	}

	/**
	 * Create a UfirstMail connection from one found setup.
	 *
	 * @param string $key      Id from found().
	 * @param array  $typed    Secrets typed by the user for the ones that could not be read: field key => value.
	 * @param bool   $use_from Also copy the other plugin's From name and address into UfirstMail's settings.
	 * @return string|WP_Error The new connection id.
	 */
	public static function import( $key, array $typed = array(), $use_from = false ) {
		$all = self::found();
		if ( ! isset( $all[ $key ] ) ) {
			return new WP_Error( 'ufmail_import_smtp', __( 'Those settings are no longer there. Reload the page and try again.', 'ufirstmail' ) );
		}
		$item   = $all[ $key ];
		$fields = $item['fields'];
		$p      = Ufmail_Providers::get( $item['provider'] );
		foreach ( $item['missing'] as $k ) {
			if ( isset( $typed[ $k ] ) && '' !== trim( (string) $typed[ $k ] ) ) {
				$fields[ $k ] = trim( (string) $typed[ $k ] );
				continue;
			}
			$label = $k;
			foreach ( $p['fields'] as $f ) {
				$label = $k === $f['key'] ? $f['label'] : $label;
			}
			if ( ! empty( $item['note'] ) ) {
				return new WP_Error( 'ufmail_import_smtp', $item['note'] );
			}
			/* translators: 1: a field such as "Password", 2: a plugin name such as "WP Mail SMTP". */
			return new WP_Error( 'ufmail_import_smtp', sprintf( __( 'UfirstMail could not read the %1$s saved in %2$s. Type it in and import again.', 'ufirstmail' ), $label, $item['source'] ) );
		}
		// Leave out empty values so the service's defaults apply (for example Postmark's "outbound" stream).
		$fields = array_filter(
			$fields,
			function ( $value ) {
				return '' !== (string) $value;
			}
		);
		$id = Ufmail_Connections::save(
			array(
				'provider' => $item['provider'],
				'name'     => $item['name'],
				'fields'   => $fields,
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( $use_from ) {
			$from = array();
			if ( is_email( $item['from_email'] ) ) {
				$from['from_email'] = sanitize_email( $item['from_email'] );
			}
			if ( '' !== $item['from_name'] ) {
				$from['from_name'] = sanitize_text_field( $item['from_name'] );
			}
			if ( $from ) {
				Ufmail_Settings::save( $from );
			}
		}
		return $id;
	}

	/**
	 * Whether a connection with the same service and the same non-secret details (host, username, domain...) is
	 * already saved in UfirstMail.
	 *
	 * @param array $item An entry from found().
	 * @return bool
	 */
	public static function already_added( array $item ) {
		$p = Ufmail_Providers::get( $item['provider'] );
		if ( ! $p ) {
			return false;
		}
		foreach ( array_keys( Ufmail_Connections::all() ) as $cid ) {
			$c = Ufmail_Connections::get( (string) $cid );
			if ( ! $c || $c['provider'] !== $item['provider'] ) {
				continue;
			}
			$same = true;
			foreach ( $p['fields'] as $f ) {
				if ( $f['secret'] ) {
					continue;
				}
				$theirs = (string) ( $item['fields'][ $f['key'] ] ?? $f['default'] );
				$ours   = (string) ( $c['cfg'][ $f['key'] ] ?? $f['default'] );
				if ( strtolower( $theirs ) !== strtolower( $ours ) ) {
					$same = false;
					break;
				}
			}
			if ( $same ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Read one source plugin's settings.
	 *
	 * @param string $source wpms | ewps | ewps1 | fluent | postsmtp | solid | wpsmtp1 | gmailsmtp.
	 * @return array<string, array>
	 */
	private static function read( $source ) {
		switch ( $source ) {
			case 'wpms':
				return self::read_wpms_style( 'wp_mail_smtp', 'wp_mail_smtp_mail_key', 'WPMS_', 'WP Mail SMTP', function_exists( 'wp_mail_smtp' ), 'wpms' );
			case 'ewps':
				return self::read_wpms_style( 'easy_wp_smtp', 'easy_wp_smtp_mail_key', 'EASY_WP_SMTP_', 'Easy WP SMTP', function_exists( 'easy_wp_smtp' ), 'ewps' );
			case 'ewps1':
				return self::read_ewps1();
			case 'fluent':
				return self::read_fluent();
			case 'postsmtp':
				return self::read_postsmtp();
			case 'solid':
				return self::read_solid();
			case 'wpsmtp1':
				return self::read_wpsmtp1();
			case 'gmailsmtp':
				return self::read_gmailsmtp();
		}
		return array();
	}

	/**
	 * WP Mail SMTP and Easy WP SMTP 2.x store their settings the same way: one option with groups (mail, smtp,
	 * mailgun...), the SMTP password encrypted with libsodium, and constants in wp-config.php that win when the
	 * "..._ON" constant is true.
	 *
	 * @param string $option     Option name.
	 * @param string $key_option Option holding the encryption key.
	 * @param string $prefix     Constant prefix, e.g. WPMS_.
	 * @param string $label      Plugin name.
	 * @param bool   $active     Whether the plugin is running.
	 * @param string $id         Id for found().
	 * @return array<string, array>
	 */
	private static function read_wpms_style( $option, $key_option, $prefix, $label, $active, $id ) {
		$o = get_option( $option );
		if ( ! is_array( $o ) || empty( $o['mail'] ) ) {
			return array();
		}
		$consts = defined( $prefix . 'ON' ) && true === constant( $prefix . 'ON' );
		$get    = function ( $group, $key ) use ( $o, $consts, $prefix ) {
			$map  = array( 'mail.mailer' => 'MAILER', 'mail.from_email' => 'MAIL_FROM', 'mail.from_name' => 'MAIL_FROM_NAME', 'smtp.encryption' => 'SSL' );
			$name = $prefix . ( $map[ $group . '.' . $key ] ?? strtoupper( $group . '_' . $key ) );
			if ( $consts && defined( $name ) ) {
				return array( constant( $name ), true );
			}
			return array( $o[ $group ][ $key ] ?? '', false );
		};
		$val    = function ( $group, $key ) use ( $get ) {
			$v = $get( $group, $key );
			return is_scalar( $v[0] ) ? trim( (string) $v[0] ) : '';
		};

		$mailer = $val( 'mail', 'mailer' );
		$base   = array(
			'source'     => $label,
			'active'     => $active,
			'from_email' => $val( 'mail', 'from_email' ),
			'from_name'  => $val( 'mail', 'from_name' ),
		);
		$item   = null;

		switch ( $mailer ) {
			case 'smtp':
				$pass = $get( 'smtp', 'pass' );
				$pass = $pass[1] ? (string) $pass[0] : self::sodium_open( (string) $pass[0], $prefix . 'CRYPTO_KEY', $key_option );
				$auth = $get( 'smtp', 'auth' );
				$item = self::smtp_item( $val( 'smtp', 'host' ), $val( 'smtp', 'port' ), $val( 'smtp', 'encryption' ), (bool) $auth[0], $val( 'smtp', 'user' ), $pass );
				break;
			case 'mailgun':
				$item = self::api_item( 'mailgun', array( 'api_key' => $val( 'mailgun', 'api_key' ), 'domain' => $val( 'mailgun', 'domain' ), 'region' => 'eu' === strtolower( $val( 'mailgun', 'region' ) ) ? 'eu' : 'us' ) );
				break;
			case 'sendgrid':
				$item = self::api_item( 'sendgrid', array( 'api_key' => $val( 'sendgrid', 'api_key' ) ) );
				break;
			case 'sendinblue':
			case 'brevo':
				$item = self::api_item( 'brevo', array( 'api_key' => $val( 'sendinblue', 'api_key' ) ) );
				break;
			case 'postmark':
				$item = self::api_item( 'postmark', array( 'api_key' => $val( 'postmark', 'server_api_token' ), 'stream' => $val( 'postmark', 'message_stream' ) ) );
				break;
			case 'sparkpost':
				$item = self::api_item( 'sparkpost', array( 'api_key' => $val( 'sparkpost', 'api_key' ), 'region' => 'eu' === strtolower( $val( 'sparkpost', 'region' ) ) ? 'eu' : 'us' ) );
				break;
			case 'smtp2go':
			case 'elasticemail':
			case 'resend':
				$item = self::api_item( $mailer, array( 'api_key' => $val( $mailer, 'api_key' ) ) );
				break;
			case 'amazonses':
				$item = self::api_item( 'ses_api', array( 'access_key' => $val( 'amazonses', 'client_id' ), 'secret_key' => $val( 'amazonses', 'client_secret' ), 'region' => $val( 'amazonses', 'region' ) ) );
				break;
			default:
				$item = self::skip_reason( $mailer );
		}
		return null === $item ? array() : array( $id => array_merge( $base, $item ) );
	}

	/** Easy WP SMTP 1.x, used only when the 2.x settings are not there (2.x converts them on update). */
	private static function read_ewps1() {
		if ( is_array( get_option( 'easy_wp_smtp' ) ) ) {
			return array();
		}
		$o = get_option( 'swpsmtp_options' );
		if ( ! is_array( $o ) || empty( $o['smtp_settings']['host'] ) ) {
			return array();
		}
		$s    = $o['smtp_settings'];
		$pass = (string) ( $s['password'] ?? '' );
		// Older versions stored the password base64-encoded; versions that encrypted it are not supported.
		$pass = get_option( 'swpsmtp_pass_encrypted' ) ? '' : self::from_base64( $pass, true );
		$item = self::smtp_item( (string) $s['host'], (string) ( $s['port'] ?? '' ), (string) ( $s['type_encryption'] ?? '' ), 'yes' === ( $s['autentication'] ?? 'yes' ), (string) ( $s['username'] ?? '' ), $pass );
		return array(
			'ewps1' => array_merge(
				array(
					'source'     => 'Easy WP SMTP',
					'active'     => function_exists( 'swpsmtp_init_smtp' ),
					'from_email' => (string) ( $o['from_email_field'] ?? '' ),
					'from_name'  => (string) ( $o['from_name_field'] ?? '' ),
				),
				$item
			),
		);
	}

	/** FluentSMTP: every saved connection, the default one first. */
	private static function read_fluent() {
		$active = function_exists( 'fluentMailGetSettings' );
		$o      = $active ? fluentMailGetSettings( array(), false ) : get_option( 'fluentmail-settings' );
		if ( ! is_array( $o ) || empty( $o['connections'] ) || ! is_array( $o['connections'] ) ) {
			return array();
		}
		// fluentMailGetSettings() has already decrypted the secrets. Read straight from the option, they may still be encrypted.
		$encrypted = ! $active && ! empty( $o['use_encrypt'] );
		$secret    = function ( $value ) use ( $encrypted ) {
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' === $value ) {
				return '';
			}
			$plain = self::fluent_decrypt( $value );
			if ( '' !== $plain ) {
				return $plain;
			}
			return $encrypted ? '' : $value;
		};
		$default   = (string) ( $o['misc']['default_connection'] ?? '' );
		$conns     = $o['connections'];
		if ( isset( $conns[ $default ] ) ) {
			$conns = array( $default => $conns[ $default ] ) + $conns;
		}
		$out = array();
		foreach ( $conns as $ckey => $c ) {
			$s = isset( $c['provider_settings'] ) && is_array( $c['provider_settings'] ) ? $c['provider_settings'] : array();
			$v = function ( $k ) use ( $s ) {
				return isset( $s[ $k ] ) && is_scalar( $s[ $k ] ) ? trim( (string) $s[ $k ] ) : '';
			};
			switch ( $v( 'provider' ) ) {
				case 'smtp':
					$user = $v( 'username' );
					$pass = $secret( $s['password'] ?? '' );
					if ( 'wp_config' === $v( 'key_store' ) ) {
						$user = defined( 'FLUENTMAIL_SMTP_USERNAME' ) ? (string) FLUENTMAIL_SMTP_USERNAME : '';
						$pass = defined( 'FLUENTMAIL_SMTP_PASSWORD' ) ? (string) FLUENTMAIL_SMTP_PASSWORD : '';
					}
					$item = self::smtp_item( $v( 'host' ), $v( 'port' ), $v( 'encryption' ), 'yes' === $v( 'auth' ), $user, $pass );
					break;
				case 'ses':
					$item = self::api_item( 'ses_api', array( 'access_key' => $v( 'access_key' ), 'secret_key' => $secret( $s['secret_key'] ?? '' ), 'region' => $v( 'region' ) ) );
					break;
				case 'mailgun':
					$item = self::api_item( 'mailgun', array( 'api_key' => $secret( $s['api_key'] ?? '' ), 'domain' => $v( 'domain_name' ), 'region' => 'eu' === strtolower( $v( 'region' ) ) ? 'eu' : 'us' ) );
					break;
				case 'sendgrid':
				case 'sparkpost':
				case 'smtp2go':
					$item = self::api_item( $v( 'provider' ), array( 'api_key' => $secret( $s['api_key'] ?? '' ) ) );
					break;
				case 'sendinblue':
					$item = self::api_item( 'brevo', array( 'api_key' => $secret( $s['api_key'] ?? '' ) ) );
					break;
				case 'elasticmail':
					$item = self::api_item( 'elasticemail', array( 'api_key' => $secret( $s['api_key'] ?? '' ) ) );
					break;
				case 'postmark':
					$item = self::api_item( 'postmark', array( 'api_key' => $secret( $s['api_key'] ?? '' ), 'stream' => $v( 'message_stream' ) ) );
					break;
				default:
					$item = self::skip_reason( $v( 'provider' ) );
			}
			if ( null === $item ) {
				continue;
			}
			$out[ 'fluent-' . sanitize_key( (string) $ckey ) ] = array_merge(
				array(
					'source'     => 'FluentSMTP',
					'active'     => $active,
					'from_email' => $v( 'sender_email' ),
					'from_name'  => $v( 'sender_name' ),
				),
				$item
			);
		}
		return $out;
	}

	/** Post SMTP: one transport. Its passwords and API keys are stored base64-encoded. */
	private static function read_postsmtp() {
		$o = get_option( 'postman_options' );
		if ( ! is_array( $o ) || empty( $o['transport_type'] ) ) {
			return array();
		}
		$v   = function ( $k ) use ( $o ) {
			return isset( $o[ $k ] ) && is_scalar( $o[ $k ] ) ? trim( (string) $o[ $k ] ) : '';
		};
		$key = function ( $k ) use ( $v ) {
			return defined( 'POST_SMTP_API_KEY' ) ? (string) POST_SMTP_API_KEY : self::from_base64( $v( $k ), false );
		};
		$t   = $v( 'transport_type' );
		$api = array(
			'sendgrid_api'     => 'sendgrid',
			'sendinblue_api'   => 'brevo',
			'postmark_api'     => 'postmark',
			'sparkpost_api'    => 'sparkpost',
			'elasticemail_api' => 'elasticemail',
			'resend_api'       => 'resend',
			'smtp2go_api'      => 'smtp2go',
		);
		if ( 'smtp' === $t ) {
			$pass = defined( 'POST_SMTP_AUTH_PASSWORD' ) ? (string) POST_SMTP_AUTH_PASSWORD : self::from_base64( $v( 'basic_auth_password' ), true );
			$auth = $v( 'auth_type' );
			if ( 'oauth2' === $auth ) {
				$item = self::skip_reason( 'gmail' );
			} else {
				$item = self::smtp_item( $v( 'hostname' ), $v( 'port' ), $v( 'enc_type' ), 'none' !== $auth, $v( 'basic_auth_username' ), $pass );
			}
		} elseif ( 'mailgun_api' === $t ) {
			$region = strtolower( $v( 'mailgun_region' ) );
			$item   = self::api_item( 'mailgun', array( 'api_key' => $key( 'mailgun_api_key' ), 'domain' => $v( 'mailgun_domain_name' ), 'region' => ( 'eu' === $region || '1' === $region || 'on' === $region ) ? 'eu' : 'us' ) );
		} elseif ( isset( $api[ $t ] ) ) {
			$item = self::api_item( $api[ $t ], array( 'api_key' => $key( str_replace( '_api', '', $t ) . '_api_key' ) ) );
		} else {
			$item = self::skip_reason( 'gmail_api' === $t ? 'gmail' : $t );
		}
		if ( null === $item ) {
			return array();
		}
		return array(
			'postsmtp' => array_merge(
				array(
					'source'     => 'Post SMTP',
					'active'     => class_exists( 'PostmanOptions' ),
					'from_email' => $v( 'sender_email' ),
					'from_name'  => $v( 'sender_name' ),
				),
				$item
			),
		);
	}

	/**
	 * WP SMTP 2.x and 3.x (renamed Solid Mail): every saved connection, the default one first. Each one is stored as
	 * SMTP details in plain text; SendGrid and Postmark carry their API key in those fields, so they become API
	 * connections here, and Amazon SES becomes an SES SMTP connection in the same region.
	 */
	private static function read_solid() {
		$o = get_option( 'solid_smtp_providers' );
		if ( ! is_array( $o ) || ! $o ) {
			return array();
		}
		uasort(
			$o,
			function ( $a, $b ) {
				return (int) ! empty( $b['is_default'] ) - (int) ! empty( $a['is_default'] );
			}
		);
		$hosts = array( 'mailgun' => 'smtp.mailgun.org', 'brevo' => 'smtp-relay.brevo.com', 'sendgrid' => 'smtp.sendgrid.net' );
		$out   = array();
		foreach ( $o as $pid => $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$v    = function ( $k ) use ( $s ) {
				return isset( $s[ $k ] ) && is_scalar( $s[ $k ] ) ? trim( (string) $s[ $k ] ) : '';
			};
			$type = $v( 'name' );
			$host = '' !== $v( 'smtp_host' ) ? $v( 'smtp_host' ) : ( $hosts[ $type ] ?? '' );
			if ( 'sendgrid' === $type ) {
				$item = self::api_item( 'sendgrid', array( 'api_key' => $v( 'smtp_password' ) ) );
			} elseif ( 'postmark' === $type ) {
				$item = self::api_item( 'postmark', array( 'api_key' => $v( 'smtp_username' ) ) );
			} elseif ( 'amazon_ses' === $type && preg_match( '/^email-smtp\.([a-z]{2}(?:-[a-z]+)+-\d)\.amazonaws\.com$/', strtolower( $host ), $m ) ) {
				$item = self::finish( 'ses_smtp', array( 'region' => $m[1], 'user' => $v( 'smtp_username' ), 'pass' => $v( 'smtp_password' ) ), $host . ', ' . $v( 'smtp_username' ) );
			} elseif ( in_array( $type, array( 'other', 'mailgun', 'brevo', 'amazon_ses' ), true ) ) {
				$item = self::smtp_item( $host, $v( 'smtp_port' ), $v( 'smtp_secure' ), 'other' !== $type || 'yes' === $v( 'smtp_auth' ), $v( 'smtp_username' ), $v( 'smtp_password' ) );
			} else {
				$item = self::skip_reason( $type );
			}
			if ( null === $item ) {
				continue;
			}
			$out[ 'solid-' . sanitize_key( (string) $pid ) ] = array_merge(
				array(
					'source'     => 'WP SMTP (Solid Mail)',
					'active'     => defined( 'WPSMTP_VERSION' ),
					'from_email' => $v( 'from_email' ),
					'from_name'  => $v( 'from_name' ),
				),
				$item
			);
		}
		return $out;
	}

	/** WP SMTP 1.x, used only when the newer settings are not there (2.x converts them on update). Username and password may be base64-encoded. */
	private static function read_wpsmtp1() {
		if ( is_array( get_option( 'solid_smtp_providers' ) ) && get_option( 'solid_smtp_providers' ) ) {
			return array();
		}
		$o = get_option( 'wp_smtp_options' );
		if ( ! is_array( $o ) || empty( $o['host'] ) || ! is_scalar( $o['host'] ) ) {
			return array();
		}
		$v    = function ( $k ) use ( $o ) {
			return isset( $o[ $k ] ) && is_scalar( $o[ $k ] ) ? trim( (string) $o[ $k ] ) : '';
		};
		$user = $v( 'username' );
		$user = is_email( $user ) || false !== strpos( $user, '@' ) ? $user : self::from_base64( $user, true );
		$item = self::smtp_item( $v( 'host' ), $v( 'port' ), $v( 'smtpsecure' ), 'yes' === $v( 'smtpauth' ), $user, self::from_base64( $v( 'password' ), true ) );
		return array(
			'wpsmtp1' => array_merge(
				array(
					'source'     => 'WP SMTP',
					'active'     => defined( 'WPSMTP_VERSION' ) || class_exists( 'WP_SMTP' ),
					'from_email' => $v( 'from' ),
					'from_name'  => $v( 'fromname' ),
				),
				$item
			),
		);
	}

	/**
	 * Gmail SMTP: it signs in to Gmail through Google (OAuth), which cannot be copied. UfirstMail sends through Gmail
	 * with an app password instead, so the import fills in the Gmail address and asks for an app password.
	 */
	private static function read_gmailsmtp() {
		$o = get_option( 'gmail_smtp_options' );
		if ( ! is_array( $o ) ) {
			return array();
		}
		$v    = function ( $k ) use ( $o ) {
			return isset( $o[ $k ] ) && is_scalar( $o[ $k ] ) ? trim( (string) $o[ $k ] ) : '';
		};
		$user = is_email( $v( 'oauth_user_email' ) ) ? $v( 'oauth_user_email' ) : $v( 'from_email' );
		if ( ! is_email( $user ) ) {
			return array();
		}
		$item         = self::finish( 'gmail', array( 'user' => $user, 'pass' => '' ), $user );
		$item['note'] = __( 'Gmail SMTP signs in through Google, which cannot be copied. Create an app password in your Google account (Security, then App passwords) and type it here.', 'ufirstmail' );
		return array(
			'gmailsmtp' => array_merge(
				array(
					'source'     => 'Gmail SMTP',
					'active'     => class_exists( 'GMAIL_SMTP' ),
					'from_email' => $v( 'from_email' ),
					'from_name'  => $v( 'from_name' ),
				),
				$item
			),
		);
	}

	/**
	 * An SMTP setup. Gmail and Microsoft 365 hosts become UfirstMail's Gmail and Microsoft connections.
	 *
	 * @return array
	 */
	private static function smtp_item( $host, $port, $encryption, $auth, $user, $pass ) {
		$host = strtolower( trim( $host ) );
		if ( '' === $host ) {
			return array( 'skip' => __( 'No SMTP host is saved.', 'ufirstmail' ) );
		}
		$enc   = strtolower( trim( $encryption ) );
		$enc   = in_array( $enc, array( 'tls', 'ssl' ), true ) ? $enc : 'none';
		$port  = (string) ( (int) $port > 0 ? (int) $port : ( 'ssl' === $enc ? 465 : 587 ) );
		$label = $host . ':' . $port . ( 'none' !== $enc ? ' (' . strtoupper( $enc ) . ')' : '' ) . ( $auth && '' !== $user ? ', ' . $user : '' );
		if ( $auth && in_array( $host, array( 'smtp.gmail.com', 'smtp.googlemail.com', 'smtp.office365.com', 'smtp-mail.outlook.com' ), true ) ) {
			$provider = in_array( $host, array( 'smtp.gmail.com', 'smtp.googlemail.com' ), true ) ? 'gmail' : 'microsoft';
			return self::finish( $provider, array( 'user' => $user, 'pass' => $pass ), $label );
		}
		return self::finish(
			'smtp',
			array(
				'host'       => $host,
				'port'       => $port,
				'encryption' => $enc,
				'auth'       => $auth ? '1' : '0',
				'user'       => $auth ? $user : '',
				'pass'       => $auth ? $pass : '',
			),
			$label,
			! $auth
		);
	}

	/** An API setup: the summary shows the service and its domain or region, never the key. */
	private static function api_item( $provider, array $fields ) {
		$bits = array_filter( array( $fields['domain'] ?? '', isset( $fields['region'] ) ? strtoupper( $fields['region'] ) : '' ) );
		return self::finish( $provider, $fields, implode( ', ', $bits ) );
	}

	/**
	 * The common part of an entry: the provider's name, and which of its secret fields are still empty.
	 *
	 * @param bool $no_secrets The setup needs no password (SMTP without sign-in).
	 */
	private static function finish( $provider, array $fields, $summary, $no_secrets = false ) {
		$p = Ufmail_Providers::get( $provider );
		if ( ! $p ) {
			return array( 'skip' => __( 'UfirstMail does not support this service.', 'ufirstmail' ) );
		}
		$missing = array();
		foreach ( $p['fields'] as $f ) {
			if ( $f['secret'] && ! $no_secrets && '' === (string) ( $fields[ $f['key'] ] ?? '' ) ) {
				$missing[] = $f['key'];
			}
		}
		return array(
			'provider' => $provider,
			/* translators: 1: an email service, such as SendGrid. */
			'name'     => sprintf( __( '%s (imported)', 'ufirstmail' ), wp_strip_all_tags( $p['label'] ) ),
			'label'    => wp_strip_all_tags( $p['label'] ),
			'fields'   => $fields,
			'missing'  => $missing,
			'summary'  => $summary,
		);
	}

	/**
	 * Why a setup cannot be imported, or null when there is nothing to import (the plugin sends with PHP mail).
	 *
	 * @param string $mailer The other plugin's name for the service.
	 * @return array|null
	 */
	private static function skip_reason( $mailer ) {
		if ( '' === $mailer || 'mail' === $mailer || 'default' === $mailer ) {
			return null;
		}
		if ( in_array( $mailer, array( 'gmail', 'outlook', 'zoho' ), true ) ) {
			return array( 'skip' => __( 'It signs in through Google, Microsoft or Zoho, which cannot be copied. Add a Gmail or Microsoft 365 connection with an app password instead, or use an email sending service.', 'ufirstmail' ) );
		}
		/* translators: %s: the internal name of an email service in another plugin, such as "mailjet". */
		return array( 'skip' => sprintf( __( 'It uses a service UfirstMail does not support yet (%s).', 'ufirstmail' ), $mailer ) );
	}

	/**
	 * Open a value WP Mail SMTP or Easy WP SMTP encrypted: base64 of nonce + libsodium secretbox, with a key from a
	 * wp-config.php constant or a base64-encoded option. Empty when it cannot be opened.
	 *
	 * @param string $value      The stored value.
	 * @param string $const      Constant that holds the key.
	 * @param string $key_option Option that holds the base64-encoded key.
	 * @return string
	 */
	private static function sodium_open( $value, $const, $key_option ) {
		if ( '' === $value || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return '';
		}
		if ( defined( $const ) ) {
			$key = (string) constant( $const );
		} else {
			$stored = get_option( $key_option );
			$key    = is_string( $stored ) ? self::from_base64( $stored, false, false ) : '';
		}
		$raw = self::from_base64( $value, false, false );
		if ( SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== strlen( $key ) || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return '';
		}
		try {
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $key );
		} catch ( Exception $e ) {
			return '';
		}
		return false === $plain ? '' : (string) $plain;
	}

	/**
	 * Open a value FluentSMTP encrypted: base64 of IV + aes-256-ctr output, the plain text ending with a salt. The key
	 * and salt come from FLUENTMAIL_ENCRYPT_KEY / FLUENTMAIL_ENCRYPT_SALT or the site's LOGGED_IN_KEY / LOGGED_IN_SALT.
	 * Empty when the value was not encrypted this way (the salt check fails).
	 *
	 * @param string $value The stored value.
	 * @return string
	 */
	private static function fluent_decrypt( $value ) {
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$salt = defined( 'FLUENTMAIL_ENCRYPT_SALT' ) ? (string) FLUENTMAIL_ENCRYPT_SALT : ( defined( 'LOGGED_IN_SALT' ) && '' !== LOGGED_IN_SALT ? LOGGED_IN_SALT : 'this-is-a-fallback-salt-but-not-secure' );
		$key  = defined( 'FLUENTMAIL_ENCRYPT_KEY' ) ? (string) FLUENTMAIL_ENCRYPT_KEY : ( defined( 'LOGGED_IN_KEY' ) && '' !== LOGGED_IN_KEY ? LOGGED_IN_KEY : 'this-is-a-fallback-key-but-not-secure' );
		$raw  = self::from_base64( $value, false, false );
		$len  = (int) openssl_cipher_iv_length( 'aes-256-ctr' );
		if ( strlen( $raw ) <= $len ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, $len ), 'aes-256-ctr', $key, 0, substr( $raw, 0, $len ) );
		if ( ! is_string( $plain ) || strlen( $plain ) <= strlen( $salt ) || substr( $plain, -strlen( $salt ) ) !== $salt ) {
			return '';
		}
		return substr( $plain, 0, -strlen( $salt ) );
	}

	/**
	 * Decode base64 text stored by another plugin.
	 *
	 * @param string $value       The stored text.
	 * @param bool   $plain_if_not Return the text unchanged when it is not valid base64 (the plugin may have stored it as is).
	 * @param bool   $printable   Only accept a result made of printable characters (a password or key, not binary data).
	 * @return string
	 */
	private static function from_base64( $value, $plain_if_not, $printable = true ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$out = '';
		if ( function_exists( 'sodium_base642bin' ) && preg_match( '#^[A-Za-z0-9+/]+={0,2}$#', $value ) && 0 === strlen( $value ) % 4 ) {
			try {
				$out = sodium_base642bin( $value, SODIUM_BASE64_VARIANT_ORIGINAL );
			} catch ( Exception $e ) {
				$out = '';
			}
		}
		if ( '' !== $out && $printable && preg_match( '/[^\x20-\x7E\x80-\xFF]/', $out ) ) {
			$out = '';
		}
		if ( '' === $out ) {
			return $plain_if_not ? $value : '';
		}
		return $out;
	}
}
