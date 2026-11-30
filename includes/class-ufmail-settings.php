<?php
/**
 * Plugin settings. The SMTP password is encrypted at rest and never printed.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ufmail_Settings {

	const OPTION = 'ufmail_settings';

	public static function defaults() {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return array(
			// Sender and brand.
			'from_name'      => $site,
			'from_email'     => get_option( 'admin_email' ),
			'reply_to'       => '',
			'company_name'   => $site,
			'address'        => '',
			'brand_color'    => '#ff6b1a',
			'logo_url'       => '',
			'footer_text'    => '',
			// SMTP.
			'smtp_enabled'   => 0,
			'smtp_provider'  => 'custom',
			'ses_region'     => 'us-east-1',
			'ses_config_set' => '',
			'ses_rate'       => 0,
			'ses_topic_arn'  => '',
			'smtp_host'      => '',
			'smtp_port'      => 587,
			'smtp_encryption' => 'tls',
			'smtp_auth'      => 1,
			'smtp_user'      => '',
			'smtp_pass'      => '',
			'smtp_force_from' => 1,
			'smtp_all_mail'  => 1,
			'log_all_mail'   => 1,
			// Sending.
			'batch_size'     => 25,
			'hourly_limit'   => 500,
			'send_delay_ms'  => 0,
			'max_attempts'   => 2,
			'frequency_hours' => 0,
			// Subscribing.
			'double_optin'   => 1,
			'confirm_subject' => __( 'Please confirm your subscription', 'ufirstmail' ),
			'confirm_message' => __( 'Thanks for signing up! Please confirm your email address to start receiving our emails.', 'ufirstmail' ),
			// Tracking.
			'track_opens'    => 1,
			'track_clicks'   => 1,
			'default_list'   => 0,
			// Housekeeping.
			'bounce_key'     => '',
			'log_retention_days' => 90,
			'delete_on_uninstall' => 0,
		);
	}

	public static function all() {
		$saved = (array) get_option( self::OPTION, array() );
		$all   = wp_parse_args( $saved, self::defaults() );
		if ( '' === $all['bounce_key'] ) {
			$all['bounce_key'] = Ufmail_Util::token( 32 );
			$saved['bounce_key'] = $all['bounce_key'];
			update_option( self::OPTION, $saved, false );
		}
		return $all;
	}

	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/** Merge new values into the stored settings. */
	public static function save( array $values ) {
		$current = self::all();
		update_option( self::OPTION, array_merge( $current, $values ), false );
	}

	/**
	 * Clean the values from the settings form. Only keys that were submitted are
	 * touched, so each tab can save on its own. Checkboxes use hidden "0" fields.
	 *
	 * @param array $raw Unslashed POST data.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$out = array();
		$text = array( 'from_name', 'company_name', 'smtp_host', 'smtp_user', 'confirm_subject', 'ses_config_set', 'ses_topic_arn' );
		foreach ( $text as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( $raw[ $key ] );
			}
		}
		foreach ( array( 'from_email', 'reply_to' ) as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$mail        = sanitize_email( $raw[ $key ] );
				$out[ $key ] = ( '' === $mail || is_email( $mail ) ) ? $mail : '';
			}
		}
		foreach ( array( 'address', 'footer_text', 'confirm_message' ) as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$out[ $key ] = sanitize_textarea_field( $raw[ $key ] );
			}
		}
		if ( isset( $raw['brand_color'] ) ) {
			$out['brand_color'] = sanitize_hex_color( $raw['brand_color'] ) ?: '#ff6b1a';
		}
		if ( isset( $raw['logo_url'] ) ) {
			$out['logo_url'] = esc_url_raw( $raw['logo_url'] );
		}
		if ( isset( $raw['smtp_provider'] ) ) {
			$out['smtp_provider'] = array_key_exists( $raw['smtp_provider'], Ufmail_SMTP::providers() ) ? $raw['smtp_provider'] : 'custom';
		}
		if ( isset( $raw['ses_region'] ) ) {
			$region = strtolower( trim( (string) $raw['ses_region'] ) );
			$out['ses_region'] = preg_match( '/^[a-z]{2}(-[a-z]+)+-\d$/', $region ) ? $region : 'us-east-1';
		}
		if ( isset( $raw['smtp_encryption'] ) ) {
			$out['smtp_encryption'] = in_array( $raw['smtp_encryption'], array( 'tls', 'ssl', 'none' ), true ) ? $raw['smtp_encryption'] : 'tls';
		}
		$ints = array(
			'smtp_port'     => array( 1, 65535 ),
			'batch_size'    => array( 1, 500 ),
			'hourly_limit'  => array( 0, 100000 ),
			'send_delay_ms' => array( 0, 5000 ),
			'max_attempts'  => array( 1, 5 ),
			'ses_rate'      => array( 0, 1000 ),
			'frequency_hours' => array( 0, 720 ),
			'log_retention_days' => array( 0, 3650 ),
			'default_list'  => array( 0, 99999999 ),
		);
		foreach ( $ints as $key => $range ) {
			if ( isset( $raw[ $key ] ) ) {
				$out[ $key ] = max( $range[0], min( $range[1], (int) $raw[ $key ] ) );
			}
		}
		foreach ( array( 'smtp_enabled', 'smtp_auth', 'smtp_force_from', 'smtp_all_mail', 'log_all_mail', 'double_optin', 'track_opens', 'track_clicks', 'delete_on_uninstall' ) as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$out[ $key ] = empty( $raw[ $key ] ) ? 0 : 1;
			}
		}
		// The password field is blank when unchanged ("saved" placeholder), so only a new value replaces it.
		if ( isset( $raw['smtp_pass'] ) && '' !== $raw['smtp_pass'] ) {
			$out['smtp_pass'] = self::encrypt( (string) $raw['smtp_pass'] );
		}
		if ( ! empty( $raw['smtp_pass_clear'] ) ) {
			$out['smtp_pass'] = '';
		}
		return $out;
	}

	/* ------------------------------------------------------------ secrets */

	private static function key() {
		return hash( 'sha256', wp_salt( 'secure_auth' ), true );
	}

	public static function encrypt( $plain ) {
		if ( '' === $plain || ! function_exists( 'openssl_encrypt' ) ) {
			return $plain;
		}
		$iv     = random_bytes( 16 );
		$cipher = openssl_encrypt( $plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
		return false === $cipher ? $plain : 'enc:' . base64_encode( $iv . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- stores the encrypted SMTP password as text.
	}

	public static function decrypt( $stored ) {
		if ( 0 !== strpos( (string) $stored, 'enc:' ) ) {
			return (string) $stored;
		}
		$raw = base64_decode( substr( $stored, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reads back the encrypted SMTP password.
		if ( false === $raw || strlen( $raw ) < 17 || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
		return false === $plain ? '' : $plain;
	}

	public static function smtp_password() {
		return self::decrypt( (string) self::get( 'smtp_pass' ) );
	}

	public static function has_smtp_password() {
		return '' !== (string) self::get( 'smtp_pass' );
	}
}
