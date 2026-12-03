<?php
/**
 * Sending connections: any number of saved email services, one of them the default.
 *
 * A connection is a provider (see Ufmail_Providers) plus its settings. Passwords and API keys are stored
 * encrypted and never shown again. The default connection is mirrored into the plain SMTP settings, so
 * everything that already reads those settings (WordPress email, the log, other plugins) keeps working.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ufmail_Connections {

	const OPTION = 'ufmail_connections';

	/** Hooks. */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_migrate' ), 1 );
	}

	/* --------------------------------------------------------------- storage */

	private static function raw() {
		$all = get_option( self::OPTION, null );
		$all = is_array( $all ) ? $all : array();
		return array(
			'default'  => (string) ( $all['default'] ?? '' ),
			'fallback' => (string) ( $all['fallback'] ?? '' ),
			'items'    => is_array( $all['items'] ?? null ) ? $all['items'] : array(),
		);
	}

	private static function store( array $raw ) {
		if ( ! isset( $raw['items'][ $raw['default'] ] ) ) {
			$raw['default'] = (string) ( array_key_first( $raw['items'] ) ?? '' );
		}
		if ( ! isset( $raw['items'][ $raw['fallback'] ] ) || $raw['fallback'] === $raw['default'] ) {
			$raw['fallback'] = '';
		}
		update_option( self::OPTION, $raw, false );
		self::mirror();
	}

	/** Are there saved connections yet? */
	public static function any() {
		return (bool) self::raw()['items'];
	}

	/** The saved connections, without secrets: id => array( id, name, provider, type, label, default, fallback, tested ). */
	public static function all() {
		$raw = self::raw();
		$out = array();
		foreach ( $raw['items'] as $id => $c ) {
			$p = Ufmail_Providers::get( (string) ( $c['provider'] ?? '' ) );
			if ( ! $p ) {
				continue;
			}
			$out[ (string) $id ] = array(
				'id'       => (string) $id,
				'name'     => (string) ( $c['name'] ?? $p['label'] ),
				'provider' => (string) $c['provider'],
				'type'     => (string) $p['type'],
				'label'    => (string) $p['label'],
				'default'  => (string) $id === $raw['default'],
				'fallback' => (string) $id === $raw['fallback'],
				'tested'   => is_array( $c['tested'] ?? null ) ? $c['tested'] : array(),
			);
		}
		return $out;
	}

	/** One connection with its secrets decrypted ("cfg"), or null. Never put this in a page. */
	public static function get( $id ) {
		$raw = self::raw();
		$c   = $raw['items'][ (string) $id ] ?? null;
		$p   = $c ? Ufmail_Providers::get( (string) ( $c['provider'] ?? '' ) ) : null;
		if ( ! $c || ! $p ) {
			return null;
		}
		$cfg = array();
		foreach ( $p['fields'] as $f ) {
			$v                = (string) ( $c['cfg'][ $f['key'] ] ?? $f['default'] );
			$cfg[ $f['key'] ] = $f['secret'] ? Ufmail_Settings::decrypt( $v ) : $v;
		}
		return array(
			'id'         => (string) $id,
			'name'       => (string) ( $c['name'] ?? $p['label'] ),
			'provider'   => (string) $c['provider'],
			'type'       => (string) $p['type'],
			'cfg'        => $cfg,
			'is_default' => (string) $id === $raw['default'],
		);
	}

	public static function default_id() {
		return self::raw()['default'];
	}

	public static function default_connection() {
		$id = self::raw()['default'];
		return '' !== $id ? self::get( $id ) : null;
	}

	public static function fallback_id() {
		return self::raw()['fallback'];
	}

	/** The connection to use for a message: the one asked for, else the default, else null. */
	public static function resolve( $id = '' ) {
		if ( '' !== (string) $id && is_array( self::get( $id ) ) ) {
			return self::get( $id );
		}
		return self::default_connection();
	}

	/** The connection to try when the first one fails, or null. */
	public static function fallback_for( $conn ) {
		$fb = self::raw()['fallback'];
		if ( '' === $fb || ! is_array( $conn ) || (string) $conn['id'] === $fb ) {
			return null;
		}
		return self::get( $fb );
	}

	/** True when the default connection sends through an API (not SMTP). */
	public static function default_is_api() {
		$c = self::default_connection();
		return $c && 'api' === $c['type'];
	}

	/** Milliseconds between emails that the default connection's send-rate limit needs (Amazon SES API). */
	public static function rate_delay_ms() {
		$c = self::default_connection();
		if ( $c && 'ses_api' === $c['provider'] ) {
			$rate = (int) ( $c['cfg']['rate'] ?? 0 );
			return $rate > 0 ? (int) ceil( 1000 / $rate ) : 0;
		}
		return 0;
	}

	/* ---------------------------------------------------------------- changes */

	/**
	 * Save a connection (a new one when $id is empty).
	 *
	 * @param array  $in { provider, name, fields: key => value }, already unslashed. A blank secret keeps the saved one.
	 * @param string $id Existing id, or ''.
	 * @return string|WP_Error The id.
	 */
	public static function save( array $in, $id = '' ) {
		$raw      = self::raw();
		$existing = '' !== $id ? ( $raw['items'][ $id ] ?? null ) : null;
		$provider = $existing ? (string) $existing['provider'] : sanitize_key( (string) ( $in['provider'] ?? '' ) );
		$p        = Ufmail_Providers::get( $provider );
		if ( ! $p ) {
			return new WP_Error( 'ufmail_provider', __( 'Choose a sending service.', 'ufirstmail' ) );
		}
		$name = trim( sanitize_text_field( (string) ( $in['name'] ?? '' ) ) );
		$name = '' !== $name ? substr( $name, 0, 60 ) : $p['label'];
		$cfg  = array();
		foreach ( $p['fields'] as $f ) {
			$k   = $f['key'];
			$new = isset( $in['fields'][ $k ] ) ? trim( (string) $in['fields'][ $k ] ) : null; // Already unslashed by the caller: a second wp_unslash() would strip backslashes from passwords.
			if ( $f['secret'] ) {
				if ( null !== $new && '' !== $new ) {
					$cfg[ $k ] = Ufmail_Settings::encrypt( $new );
				} else {
					$cfg[ $k ] = (string) ( $existing['cfg'][ $k ] ?? '' );
				}
				if ( $f['required'] && '' === $cfg[ $k ] ) {
					/* translators: %s: the name of a field. */
					return new WP_Error( 'ufmail_required', sprintf( __( '%s is required.', 'ufirstmail' ), $f['label'] ) );
				}
				continue;
			}
			$val = null === $new ? (string) ( $existing['cfg'][ $k ] ?? $f['default'] ) : sanitize_text_field( $new );
			if ( $f['options'] ) {
				$val = array_key_exists( $val, $f['options'] ) ? $val : (string) $f['default'];
			} elseif ( 'port' === $k ) {
				$val = (string) max( 1, min( 65535, (int) ( '' !== $val ? $val : 587 ) ) );
			} elseif ( 'rate' === $k ) {
				$val = (string) max( 0, min( 1000, (int) $val ) );
			} elseif ( 'region' === $k && 0 === strpos( $provider, 'ses' ) ) {
				$val = strtolower( $val );
				$val = preg_match( '/^[a-z]{2}(-[a-z]+)+-\d$/', $val ) ? $val : '';
			} elseif ( 'host' === $k ) {
				$val = preg_replace( '/[^A-Za-z0-9.\-]/', '', $val );
			}
			if ( $f['required'] && '' === $val ) {
				/* translators: %s: the name of a field. */
				return new WP_Error( 'ufmail_required', sprintf( __( '%s is required.', 'ufirstmail' ), $f['label'] ) );
			}
			$cfg[ $k ] = $val;
		}
		if ( ! $existing ) {
			$id = 'c' . substr( wp_generate_password( 10, false, false ), 0, 10 );
		}
		$raw['items'][ $id ] = array(
			'id'       => $id,
			'name'     => $name,
			'provider' => $provider,
			'cfg'      => $cfg,
			'tested'   => $existing['tested'] ?? array(),
			'created'  => $existing['created'] ?? time(),
		);
		if ( '' === $raw['default'] ) {
			$raw['default'] = $id; // The first one is the default.
		}
		self::store( $raw );
		return $id;
	}

	public static function delete( $id ) {
		$raw = self::raw();
		if ( ! isset( $raw['items'][ $id ] ) ) {
			return false;
		}
		unset( $raw['items'][ $id ] );
		if ( $raw['default'] === $id ) {
			$raw['default'] = '';
		}
		if ( $raw['fallback'] === $id ) {
			$raw['fallback'] = '';
		}
		self::store( $raw );
		return true;
	}

	public static function set_default( $id ) {
		$raw = self::raw();
		if ( ! isset( $raw['items'][ $id ] ) ) {
			return false;
		}
		$raw['default'] = $id;
		self::store( $raw );
		return true;
	}

	/** The connection to fall back to ('' for none). */
	public static function set_fallback( $id ) {
		$raw = self::raw();
		if ( '' !== $id && ! isset( $raw['items'][ $id ] ) ) {
			return false;
		}
		$raw['fallback'] = (string) $id;
		self::store( $raw );
		return true;
	}

	/** Remember the result of a test, to show on the list. */
	public static function remember_test( $id, $ok, $message ) {
		$raw = self::raw();
		if ( isset( $raw['items'][ $id ] ) ) {
			$raw['items'][ $id ]['tested'] = array( 'ok' => (bool) $ok, 'at' => time(), 'message' => substr( wp_strip_all_tags( (string) $message ), 0, 200 ) );
			update_option( self::OPTION, $raw, false );
		}
	}

	/* ---------------------------------------------------------- SMTP details */

	/** Host, port, encryption, auth, user and password of an SMTP connection. */
	public static function smtp_params( array $conn ) {
		$cfg = (array) $conn['cfg'];
		$p   = (array) ( Ufmail_Providers::get( $conn['provider'] )['preset'] ?? array() );
		if ( 'ses_smtp' === $conn['provider'] ) {
			return array( 'host' => 'email-smtp.' . ( $cfg['region'] ?: 'us-east-1' ) . '.amazonaws.com', 'port' => 587, 'encryption' => 'tls', 'auth' => 1, 'user' => (string) $cfg['user'], 'pass' => (string) $cfg['pass'] ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- the SES SMTP hostname, not a downloaded asset.
		}
		return array(
			'host'       => (string) ( $p['host'] ?? $cfg['host'] ?? '' ),
			'port'       => (int) ( $p['port'] ?? $cfg['port'] ?? 587 ),
			'encryption' => (string) ( $p['encryption'] ?? $cfg['encryption'] ?? 'tls' ),
			'auth'       => (int) ( $p['auth'] ?? $cfg['auth'] ?? 1 ),
			'user'       => (string) ( $cfg['user'] ?? '' ),
			'pass'       => (string) ( $cfg['pass'] ?? '' ),
		);
	}

	/**
	 * Copy the default connection into the plain SMTP settings, which the rest of UfirstMail reads.
	 * With no connections the settings are left as they are (a site upgrading keeps what it had).
	 */
	public static function mirror() {
		$raw = self::raw();
		$c   = '' !== $raw['default'] ? self::get( $raw['default'] ) : null;
		if ( ! $c ) {
			if ( ! $raw['items'] ) {
				Ufmail_Settings::save( array( 'smtp_enabled' => 0 ) ); // Every connection was removed: back to the server's own mail.
			}
			return;
		}
		if ( 'smtp' !== $c['type'] ) {
			Ufmail_Settings::save( array( 'smtp_enabled' => 0 ) );
			return;
		}
		$x     = self::smtp_params( $c );
		$stored = (string) ( $raw['items'][ $c['id'] ]['cfg']['pass'] ?? '' );
		$save  = array(
			'smtp_enabled'    => 1,
			'smtp_provider'   => 'ses_smtp' === $c['provider'] ? 'ses' : 'custom',
			'smtp_host'       => 'ses_smtp' === $c['provider'] ? '' : $x['host'],
			'smtp_port'       => $x['port'],
			'smtp_encryption' => $x['encryption'],
			'smtp_auth'       => $x['auth'],
			'smtp_user'       => $x['user'],
			'smtp_pass'       => $stored,
			'ses_region'      => 'ses_smtp' === $c['provider'] ? ( $c['cfg']['region'] ?: 'us-east-1' ) : 'us-east-1',
			'ses_config_set'  => 'ses_smtp' === $c['provider'] ? (string) $c['cfg']['config_set'] : '',
			'ses_rate'        => 'ses_smtp' === $c['provider'] ? (int) $c['cfg']['rate'] : 0,
		);
		Ufmail_Settings::save( $save );
		// The settings sanitiser re-encrypts a plain password, so write the stored (already encrypted) one directly.
		$all             = (array) get_option( Ufmail_Settings::OPTION, array() );
		$all['smtp_pass'] = $stored;
		update_option( Ufmail_Settings::OPTION, $all );
	}

	/** A site that set up SMTP before connections existed gets that setup as its first connection. */
	public static function maybe_migrate() {
		if ( false !== get_option( self::OPTION, false ) ) {
			return;
		}
		$s = Ufmail_Settings::all();
		if ( empty( $s['smtp_enabled'] ) || '' === trim( (string) $s['smtp_host'] ) && 'ses' !== $s['smtp_provider'] ) {
			update_option( self::OPTION, array( 'default' => '', 'fallback' => '', 'items' => array() ), false );
			return;
		}
		$ses   = 'ses' === $s['smtp_provider'];
		$id    = 'c' . substr( wp_generate_password( 10, false, false ), 0, 10 );
		$cfg   = $ses
			? array( 'region' => (string) $s['ses_region'], 'user' => (string) $s['smtp_user'], 'pass' => (string) $s['smtp_pass'], 'config_set' => (string) $s['ses_config_set'], 'rate' => (string) (int) $s['ses_rate'] )
			: array( 'host' => (string) $s['smtp_host'], 'port' => (string) (int) $s['smtp_port'], 'encryption' => (string) $s['smtp_encryption'], 'auth' => (string) (int) $s['smtp_auth'], 'user' => (string) $s['smtp_user'], 'pass' => (string) $s['smtp_pass'] );
		update_option(
			self::OPTION,
			array(
				'default'  => $id,
				'fallback' => '',
				'items'    => array( $id => array( 'id' => $id, 'name' => $ses ? 'Amazon SES' : ( '' !== $s['smtp_host'] ? (string) $s['smtp_host'] : 'SMTP' ), 'provider' => $ses ? 'ses_smtp' : 'smtp', 'cfg' => $cfg, 'tested' => array(), 'created' => time() ) ),
			),
			false
		);
	}

	/** "Mailgun is set up", for the dashboard health check. */
	public static function setup_label() {
		$c = self::default_connection();
		if ( $c && 'api' === $c['type'] ) {
			/* translators: %s: the name of a sending service. */
			return sprintf( __( '%s is set up', 'ufirstmail' ), (string) Ufmail_Providers::get( $c['provider'] )['label'] );
		}
		return Ufmail_SMTP::is_ses() ? __( 'Amazon SES is set up', 'ufirstmail' ) : __( 'SMTP is set up', 'ufirstmail' );
	}

	public static function setup_detail() {
		$c = self::default_connection();
		if ( $c && 'api' === $c['type'] ) {
			/* translators: %s: the name of a connection. */
			return sprintf( __( 'Sending through the "%s" connection.', 'ufirstmail' ), $c['name'] );
		}
		/* translators: %s: server address. */
		return sprintf( __( 'Sending through %s.', 'ufirstmail' ), Ufmail_SMTP::host() );
	}
	/** The result for the Settings and Dashboard screens. */
	public static function summary() {
		$c = self::default_connection();
		if ( $c ) {
			$p = Ufmail_Providers::get( $c['provider'] );
			return array( 'ready' => 'mail' !== $c['type'], 'label' => (string) $p['label'], 'name' => $c['name'], 'type' => $c['type'] );
		}
		return array( 'ready' => Ufmail_SMTP::is_smtp(), 'label' => Ufmail_SMTP::is_ses() ? 'Amazon SES' : 'SMTP', 'name' => '', 'type' => Ufmail_SMTP::is_smtp() ? 'smtp' : 'mail' );
	}
}
