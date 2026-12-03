<?php
/**
 * Small helpers shared across the plugin.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ufmail_Util {

	/** Is the Pro add-on installed (even if not licensed)? Only the add-on can say so. */
	public static function pro_installed() {
		return (bool) apply_filters( 'ufmail_pro_installed', false );
	}

	/**
	 * A readable name for where a contact came from, for display only. The stored value never changes.
	 *
	 * @param string $source The contact's source, such as "acquisitionsuite" or "form:3".
	 */
	public static function source_label( $source ) {
		$known = array( 'acquisitionsuite' => 'AcquisitionSuite' );
		$label = isset( $known[ $source ] ) ? $known[ $source ] : $source;
		/**
		 * The name shown for a contact source.
		 *
		 * @param string $label  Shown name.
		 * @param string $source Stored source.
		 */
		return (string) apply_filters( 'ufmail_source_label', $label, $source );
	}

	/** The web page about UfirstMail Pro. Change it with the ufmail_pro_url filter. */
	public static function pro_url() {
		return (string) apply_filters( 'ufmail_pro_url', 'https://ufirstmail.ufirstdev.com/pricing/' );
	}

	/** True when an add-on says it is active. Use it for wording only, never to change what UfirstMail itself does. */
	public static function is_pro() {
		return (bool) apply_filters( 'ufmail_pro_active', false );
	}

	/** The HTTP method of the current request, upper case, or an empty string. */
	public static function request_method() {
		return isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	}

	/**
	 * A comma-separated list of placeholders for $wpdb->prepare(), one per value, for an IN ( ... ) list.
	 *
	 * @param array  $values The values the placeholders will be filled with.
	 * @param string $type   The placeholder: %d (default), %s or %f.
	 * @return string For example "%d,%d,%d". Never empty: an empty list gives one placeholder.
	 */
	public static function placeholders( array $values, $type = '%d' ) {
		$type = in_array( $type, array( '%d', '%s', '%f' ), true ) ? $type : '%d';
		return implode( ',', array_fill( 0, max( 1, count( $values ) ), $type ) );
	}

	/** Current UTC time as a MySQL datetime. All stored times are UTC. */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/** A random hex token of $length characters. */
	public static function token( $length = 20 ) {
		return substr( bin2hex( random_bytes( (int) ceil( $length / 2 ) ) ), 0, $length );
	}

	/** Signed value for links that need to be tamper-proof (confirmation, webhook). */
	public static function sign( $data ) {
		return substr( hash_hmac( 'sha256', (string) $data, wp_salt( 'auth' ) ), 0, 32 );
	}

	public static function verify( $data, $signature ) {
		return hash_equals( self::sign( $data ), (string) $signature );
	}

	/** A UTC MySQL datetime shown in the site's timezone. */
	public static function local( $utc, $format = 'j M Y, H:i' ) {
		if ( ! $utc || '0000-00-00 00:00:00' === $utc ) {
			return '';
		}
		return wp_date( $format, strtotime( $utc . ' UTC' ) );
	}

	/** "5 minutes ago" for a UTC MySQL datetime. */
	public static function ago( $utc ) {
		if ( ! $utc || '0000-00-00 00:00:00' === $utc ) {
			return '';
		}
		$ts = strtotime( $utc . ' UTC' );
		return $ts > time() ? /* translators: %s: a time span such as "5 minutes". */ sprintf( __( 'in %s', 'ufirstmail' ), human_time_diff( time(), $ts ) ) : /* translators: %s: a time span such as "5 minutes". */ sprintf( __( '%s ago', 'ufirstmail' ), human_time_diff( $ts, time() ) );
	}

	/** A percentage with one decimal, safe for zero. */
	public static function pct( $part, $whole ) {
		return $whole > 0 ? round( ( $part / $whole ) * 100, 1 ) : 0.0;
	}

	/**
	 * Sanitize posted data before it is handed to an extension hook: every text value is cleaned, and the keys named in
	 * $html_keys are run through wp_kses_post() instead, because they are meant to hold HTML.
	 *
	 * @param mixed    $value       A value or an array of values.
	 * @param string[] $html_keys   Keys whose values may hold post-style HTML.
	 * @param string[] $secret_keys Keys whose values are passwords or API keys: only control characters and surrounding spaces are removed, so the secret itself is not changed.
	 * @return mixed
	 */
	public static function clean_deep( $value, array $html_keys = array(), array $secret_keys = array() ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$key = is_int( $k ) ? $k : sanitize_text_field( (string) $k );
				if ( is_string( $k ) && is_string( $v ) && in_array( $k, $html_keys, true ) ) {
					$out[ $key ] = wp_kses_post( $v );
				} elseif ( is_string( $k ) && is_string( $v ) && in_array( $k, $secret_keys, true ) ) {
					$out[ $key ] = self::clean_secret( $v );
				} else {
					$out[ $key ] = self::clean_deep( $v, $html_keys, $secret_keys );
				}
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}
		return sanitize_textarea_field( (string) $value );
	}

	/** A password or API key: control characters and surrounding spaces removed, nothing else changed. */
	public static function clean_secret( $value ) {
		return trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $value ) );
	}

	/** Every value in an array (any depth) treated as a secret: see clean_secret(). */
	public static function clean_secrets( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ is_int( $k ) ? $k : sanitize_text_field( (string) $k ) ] = self::clean_secrets( $v );
			}
			return $out;
		}
		return self::clean_secret( $value );
	}

	public static function normalize_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		return ( strlen( $email ) <= 190 && is_email( $email ) ) ? $email : '';
	}

	/** Public tracking / action URL: /?ufmail=action&... Works without rewrite rules. */
	public static function url( $action, array $args = array() ) {
		return add_query_arg( array_merge( array( 'ufmail' => $action ), $args ), home_url( '/' ) );
	}

	/** Hide credentials in SMTP debug transcripts. */
	public static function redact( $text ) {
		$text = preg_replace( '/(CLIENT -> SERVER: )[A-Za-z0-9+\/=]{12,}/', '$1[hidden]', (string) $text );
		return preg_replace( '/(AUTH PLAIN )[A-Za-z0-9+\/=]+/', '$1[hidden]', $text );
	}

	/** Coarse device label from a user agent. */
	public static function device( $ua ) {
		$ua = strtolower( (string) $ua );
		if ( '' === $ua ) {
			return 'unknown';
		}
		if ( false !== strpos( $ua, 'googleimageproxy' ) || false !== strpos( $ua, 'yahoomailproxy' ) ) {
			return 'webmail';
		}
		if ( preg_match( '/iphone|ipad|ipod/', $ua ) ) {
			return 'ios';
		}
		if ( false !== strpos( $ua, 'android' ) ) {
			return 'android';
		}
		if ( preg_match( '/windows|macintosh|linux|x11/', $ua ) ) {
			return 'desktop';
		}
		return 'other';
	}

	/** Strip tags but keep readable breaks, for the plain-text part of an email. */
	public static function html_to_text( $html ) {
		$html = preg_replace( '#<(style|script|head)[^>]*>.*?</\1>#is', '', (string) $html );
		$html = preg_replace( '#<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '$2 ($1)', $html );
		$html = preg_replace( '#<(br|/p|/div|/tr|/h[1-6]|/li)\s*/?>#i', "\n", $html );
		$html = preg_replace( '#<li[^>]*>#i', '- ', $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( "/\n{3,}/", "\n\n", preg_replace( '/[ \t]+/', ' ', $text ) ) );
	}
}
