<?php
/**
 * REST API and embeddable forms, so other websites can use this one's lists.
 *
 * Base address:  /wp-json/ufirstmail/v1/
 *
 * Every call carries an API key:  Authorization: Bearer ufmk_...
 * UfirstMail's own keys are "subscribe" keys: they can only add subscribers (and read list
 * names). They are safe to use in a browser on another site, especially when locked to that
 * site's address. Add-ons can add other kinds of key (UfirstMail Pro adds a server-side
 * "full access" key) with the ufmail_api_scopes filter.
 *
 * Keys are stored hashed, so the plain key is shown once when it is created.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_API {

	const NS      = 'ufirstmail/v1';
	const OPTION  = 'ufmail_api_keys';
	const PER_MIN = 120; // Requests per key per minute.
	const SUB_IP  = 20;  // Signup attempts per visitor address per minute.

	/** The key that authenticated the current request. */
	private static $key = null;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/* ------------------------------------------------------------------ keys */

	/**
	 * The kinds of key that can be made: scope => label. UfirstMail has one. Add-ons add more.
	 *
	 * @param array $scopes Scope => label.
	 */
	public static function scopes() {
		return (array) apply_filters( 'ufmail_api_scopes', array( 'subscribe' => __( 'Subscribe only (safe to use in a web page)', 'ufirstmail' ) ) );
	}

	/** The words for a key's scope. A key whose add-on is off is shown as inactive, and can only add subscribers. */
	public static function scope_label( $scope ) {
		$scopes = self::scopes();
		if ( isset( $scopes[ $scope ] ) ) {
			return $scopes[ $scope ];
		}
		/* translators: %s: the kind of key, for example "full". */
		return sprintf( __( '%s (inactive: it can only add subscribers now)', 'ufirstmail' ), $scope );
	}

	/**
	 * Is the current key a trusted, server-side key? Only an add-on says yes. A trusted key gets fuller
	 * answers and may set more when subscribing; a plain key never learns whether an address was already known.
	 */
	private static function trusted() {
		return (bool) apply_filters( 'ufmail_api_trusted_key', false, self::$key );
	}

	/** The key that authenticated the current request (inside a route callback). */
	public static function current_key() {
		return self::$key;
	}

	/** @return array<string,array> Stored keys by ID. */
	public static function keys() {
		return (array) get_option( self::OPTION, array() );
	}

	/**
	 * Make a key. The plain text is returned once and never stored.
	 *
	 * @param string   $name    What it is for ("Docs site").
	 * @param string   $scope   A key of Ufmail_API::scopes() ("subscribe" unless an add-on adds more).
	 * @param string[] $origins Web addresses allowed to use it from a browser, e.g. https://docs.example.com.
	 * @param int[]    $lists   Lists it may add people to (empty means any).
	 * @return array{id:string,key:string}
	 */
	public static function create_key( $name, $scope = 'subscribe', array $origins = array(), array $lists = array() ) {
		$keys  = self::keys();
		$id    = Ufmail_Util::token( 8 );
		$plain = 'ufmk_' . Ufmail_Util::token( 40 );
		$keys[ $id ] = array(
			'id'        => $id,
			'name'      => sanitize_text_field( $name ) ?: __( 'API key', 'ufirstmail' ),
			'scope'     => array_key_exists( $scope, self::scopes() ) ? $scope : 'subscribe',
			'origins'   => self::clean_origins( $origins ),
			'lists'     => array_values( array_filter( array_map( 'intval', $lists ) ) ),
			'prefix'    => substr( $plain, 0, 9 ),
			'hash'      => hash( 'sha256', $plain ),
			'created'   => time(),
			'last_used' => 0,
		);
		update_option( self::OPTION, $keys, false );
		return array( 'id' => $id, 'key' => $plain );
	}

	public static function delete_key( $id ) {
		$keys = self::keys();
		unset( $keys[ $id ] );
		update_option( self::OPTION, $keys, false );
	}

	public static function clean_origins( array $origins ) {
		$out = array();
		foreach ( $origins as $o ) {
			$o = strtolower( rtrim( trim( (string) $o ), '/' ) );
			if ( preg_match( '#^https?://[a-z0-9.-]+(:\d+)?$#', $o ) ) {
				$out[] = $o;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Find the key a request is using, or an error. */
	private static function authenticate( WP_REST_Request $req ) {
		$h = (string) $req->get_header( 'authorization' );
		if ( '' === $h && ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$h = sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) );
		}
		$plain = 0 === stripos( $h, 'Bearer ' ) ? trim( substr( $h, 7 ) ) : trim( (string) $req->get_header( 'x_ufmail_key' ) );
		if ( '' === $plain ) {
			return new WP_Error( 'ufmail_no_key', __( 'Send your API key as "Authorization: Bearer <key>".', 'ufirstmail' ), array( 'status' => 401 ) );
		}
		$hash = hash( 'sha256', $plain );
		foreach ( self::keys() as $key ) {
			if ( hash_equals( (string) $key['hash'], $hash ) ) {
				return $key;
			}
		}
		return new WP_Error( 'ufmail_bad_key', __( 'That API key is not valid.', 'ufirstmail' ), array( 'status' => 401 ) );
	}

	/**
	 * permission_callback for every route.
	 *
	 * @param string $need subscribe (any key will do) or full.
	 */
	private static function guard( WP_REST_Request $req, $need ) {
		$key = self::authenticate( $req );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		if ( 'full' === $need && 'full' !== $key['scope'] ) {
			return new WP_Error( 'ufmail_scope', __( 'This key can only add subscribers. Use a full-access key for this.', 'ufirstmail' ), array( 'status' => 403 ) );
		}
		$origin = strtolower( rtrim( (string) $req->get_header( 'origin' ), '/' ) );
		if ( '' !== $origin && ! empty( $key['origins'] ) && ! in_array( $origin, $key['origins'], true ) ) {
			return new WP_Error( 'ufmail_origin', /* translators: %s: website address. */ sprintf( __( 'This key is not allowed from %s.', 'ufirstmail' ), $origin ), array( 'status' => 403 ) );
		}
		$rl = 'ufmail_rl_k_' . $key['id'];
		$n  = (int) get_transient( $rl );
		if ( $n >= self::PER_MIN ) {
			return new WP_Error( 'ufmail_rate', __( 'Too many requests. Try again in a minute.', 'ufirstmail' ), array( 'status' => 429 ) );
		}
		set_transient( $rl, $n + 1, MINUTE_IN_SECONDS );
		if ( time() - (int) $key['last_used'] > MINUTE_IN_SECONDS ) {
			$keys                          = self::keys();
			$keys[ $key['id'] ]['last_used'] = time();
			update_option( self::OPTION, $keys, false );
		}
		self::$key = $key;
		return true;
	}

	/* ---------------------------------------------------------------- routes */

	public static function routes() {
		$any  = function ( $req ) {
			return self::guard( $req, 'subscribe' );
		};
		register_rest_route( self::NS, '/ping', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'ping' ), 'permission_callback' => $any ) );
		register_rest_route( self::NS, '/lists', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'lists' ), 'permission_callback' => $any ) );
		register_rest_route( self::NS, '/subscribe', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'subscribe' ), 'permission_callback' => $any ) );
		/**
		 * Add-ons register their own routes here. Use Ufmail_API::NS as the namespace and
		 * Ufmail_API::permit_subscribe() or Ufmail_API::permit_full() as the permission callback.
		 *
		 * @param string $namespace The REST namespace.
		 */
		do_action( 'ufmail_rest_routes', self::NS );
	}

	/** Permission callback: any valid API key. */
	public static function permit_subscribe( $req ) {
		return self::guard( $req, 'subscribe' );
	}

	/** Permission callback: a full-access API key. */
	public static function permit_full( $req ) {
		return self::guard( $req, 'full' );
	}

	/* -------------------------------------------------------------- handlers */

	public static function ping() {
		return rest_ensure_response( array( 'ok' => true, 'site' => get_bloginfo( 'name' ), 'plugin' => 'ufirstmail', 'version' => UFMAIL_VERSION, 'scope' => self::$key['scope'], 'key' => self::$key['name'] ) );
	}

	/** Lists this key may use. */
	private static function visible_lists() {
		$allowed = (array) self::$key['lists'];
		$out     = array();
		foreach ( Ufmail_Lists::all() as $l ) {
			if ( $allowed && ! in_array( (int) $l->id, $allowed, true ) ) {
				continue;
			}
			$row = array( 'id' => (int) $l->id, 'name' => $l->name, 'slug' => $l->slug, 'description' => (string) $l->description );
			/**
			 * One list as the API shows it. Add-ons add fields for trusted keys.
			 *
			 * @param array  $row The list (id, name, slug, description).
			 * @param object $l   The list.
			 * @param array  $key The API key.
			 */
			$row = (array) apply_filters( 'ufmail_api_list_row', $row, $l, self::$key );
			$out[] = $row;
		}
		return $out;
	}

	public static function lists() {
		return rest_ensure_response( array( 'lists' => self::visible_lists() ) );
	}

	/** Turn ids or slugs into list IDs this key may use. @return int[]|WP_Error */
	public static function resolve_lists( $given ) {
		$allowed = (array) self::$key['lists'];
		$ids     = array();
		foreach ( (array) $given as $item ) {
			$list = is_numeric( $item ) ? Ufmail_Lists::get( (int) $item ) : Ufmail_Lists::by_slug( sanitize_title( (string) $item ) );
			if ( ! $list || ( $allowed && ! in_array( (int) $list->id, $allowed, true ) ) ) {
				return new WP_Error( 'ufmail_list', /* translators: %s: list name or ID. */ sprintf( __( 'Unknown list: %s', 'ufirstmail' ), sanitize_text_field( (string) $item ) ), array( 'status' => 400 ) );
			}
			$ids[] = (int) $list->id;
		}
		if ( ! $ids ) {
			$ids = $allowed ? array( (int) $allowed[0] ) : array( (int) Ufmail_Integrations::default_list_id() );
		}
		return array_values( array_unique( $ids ) );
	}

	public static function subscribe( WP_REST_Request $req ) {
		$trusted = self::trusted();
		$email   = Ufmail_Util::normalize_email( (string) $req->get_param( 'email' ) );
		if ( '' === $email ) {
			return new WP_Error( 'ufmail_email', __( 'A valid email address is required.', 'ufirstmail' ), array( 'status' => 400 ) );
		}
		$ip  = Ufmail_Tracking::ip();
		$rl  = 'ufmail_rl_ip_' . md5( $ip );
		$cnt = (int) get_transient( $rl );
		if ( $cnt >= self::SUB_IP ) {
			return new WP_Error( 'ufmail_rate', __( 'Too many sign-ups from this address. Try again in a minute.', 'ufirstmail' ), array( 'status' => 429 ) );
		}
		set_transient( $rl, $cnt + 1, MINUTE_IN_SECONDS );

		$lists = self::resolve_lists( $req->get_param( 'lists' ) );
		if ( is_wp_error( $lists ) ) {
			return $lists;
		}
		$tags = array();
		foreach ( array_slice( (array) $req->get_param( 'tags' ), 0, 10 ) as $t ) {
			$t = trim( sanitize_text_field( (string) $t ) );
			if ( '' !== $t ) {
				$tags[] = substr( $t, 0, 40 );
			}
		}
		$args = array(
			'first_name'   => sanitize_text_field( (string) $req->get_param( 'first_name' ) ),
			'last_name'    => sanitize_text_field( (string) $req->get_param( 'last_name' ) ),
			'lists'        => $lists,
			'tags'         => $tags,
			'source'       => 'api:' . sanitize_title( self::$key['name'] ),
			'ip'           => $ip,
			'consent_text' => substr( sanitize_text_field( (string) $req->get_param( 'consent_text' ) ), 0, 300 ),
			'double_optin' => 'inherit',
		);
		/**
		 * What is passed to Ufmail_Forms::subscribe() for an API sign-up. Add-ons change it for trusted keys (for example to
		 * forward a visitor's address or choose double opt-in).
		 *
		 * @param array           $args The arguments.
		 * @param WP_REST_Request $req  The request.
		 * @param array           $key  The API key.
		 */
		$args = (array) apply_filters( 'ufmail_api_subscribe_args', $args, $req, self::$key );
		$res = Ufmail_Forms::subscribe( $email, $args );
		if ( empty( $res['contact_id'] ) ) {
			return new WP_Error( 'ufmail_failed', __( 'Could not add this address.', 'ufirstmail' ), array( 'status' => 400 ) );
		}
		/**
		 * Someone was subscribed through the API.
		 *
		 * @param string          $email      Address.
		 * @param int             $contact_id The contact.
		 * @param array           $key        The API key.
		 * @param WP_REST_Request $req        The request (add-ons read their own parameters from it).
		 */
		do_action( 'ufmail_api_subscribed', $email, (int) $res['contact_id'], self::$key, $req );

		// A browser-safe key must not reveal whether an address was already known, so its answer
		// depends only on the settings, never on the contact.
		if ( $trusted ) {
			$body = array( 'ok' => true, 'status' => $res['pending'] ? 'pending' : 'subscribed', 'contact_id' => (int) $res['contact_id'] );
		} else {
			$double = 'inherit' === $args['double_optin'] ? (bool) Ufmail_Settings::get( 'double_optin' ) : (bool) $args['double_optin'];
			$body   = array( 'ok' => true, 'status' => $double ? 'pending' : 'subscribed' );
		}
		$body['message'] = 'pending' === $body['status'] ? __( 'Check your inbox to confirm your subscription.', 'ufirstmail' ) : __( 'You are subscribed.', 'ufirstmail' );
		return rest_ensure_response( $body );
	}

	/* ---------------------------------------------------------------- embed */

	/** A bare page holding one subscribe form, for use in an iframe on another site. */
	public static function embed_page() {
		$id   = isset( $_GET['form'] ) ? absint( wp_unslash( $_GET['form'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$form = $id ? Ufmail_Forms::get( $id ) : null;
		header_remove( 'X-Frame-Options' );
		header( 'Content-Security-Policy: frame-ancestors *' );
		nocache_headers();
		if ( ! $form ) {
			status_header( 404 );
			exit;
		}
		// Render the form first: it enqueues the public script and style and localizes the Ajax address.
		$form_html = Ufmail_Forms::render( $id );
		wp_add_inline_style( 'ufmail-public', 'html,body{margin:0;padding:0;background:transparent;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif}body{padding:2px}' );
		wp_add_inline_script(
			'ufmail-public',
			'(function(){var id=' . (int) $id . ';function send(){try{parent.postMessage({ufmail:"height",form:id,h:document.documentElement.scrollHeight},"*");}catch(e){}}'
			. 'send();window.addEventListener("load",send);if(window.ResizeObserver){new ResizeObserver(send).observe(document.body);}else{setInterval(send,500);}})();'
		);
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( get_bloginfo( 'name' ) ) . '</title>';
		wp_print_styles( 'ufmail-public' );
		echo '</head><body>';
		echo wp_kses( (string) $form_html, Ufmail_UI::allowed_html() );
		wp_print_scripts( 'ufmail-public' );
		echo '</body></html>';
		exit;
	}

	/** The snippet that puts a form on any web page. */
	public static function embed_code( $form_id ) {
		return '<script src="' . esc_url( UFMAIL_URL . 'assets/embed.js' ) . '" data-site="' . esc_url( home_url( '/' ) ) . '" data-form="' . (int) $form_id . '" async></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- a snippet shown to the site owner to paste into another website, not output on this site.
	}

	public static function base_url() {
		return rest_url( self::NS . '/' );
	}
}
