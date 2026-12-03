<?php
/**
 * The admin: menus, form handlers and AJAX endpoints. The screens themselves are
 * in admin/views/.
 *
 * Every handler checks a nonce and the capability (manage_options by default;
 * change it with the "ufmail_capability" filter).
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Admin {

	const ACTIONS = array(
		'settings_save', 'contact_save', 'contact_bulk', 'contact_action', 'contacts_export', 'import_upload', 'import_run', 'import_users',
		'list_save', 'list_delete', 'tag_save', 'tag_delete', 'segment_save', 'segment_delete',
		'campaign_save', 'campaign_action', 'form_save', 'form_delete', 'automation_save', 'automation_action', 'sequence_enroll', 'sequence_run',
		'template_save', 'template_delete', 'logs_clear', 'dismiss_notice', 'api_key_create', 'api_key_delete', 'promo', 'tip_close',
		'conn_save', 'conn_delete', 'conn_default', 'conn_fallback', 'conn_test', 'conn_import',
	);

	const AJAX = array( 'run_batch', 'audience_count', 'preview', 'send_test', 'step_test', 'smtp_test', 'smtp_send_test' );

	public static function cap() {
		return apply_filters( 'ufmail_capability', 'manage_options' );
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'menu_style' ) );
		add_action( 'admin_enqueue_scripts', array( 'Ufmail_Family', 'assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_ufmail_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
		foreach ( self::AJAX as $action ) {
			add_action( 'wp_ajax_ufmail_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
	}

	/* ------------------------------------------------------------------ menu */

	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the admin menu icon must be a data URI.
			 '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><path fill="#a7aaad" d="M21 26.5a4.5 4.5 0 0 1 9 0V54a20 20 0 0 0 40 0V26.5a4.5 4.5 0 0 1 9 0V54a29 29 0 0 1-58 0z"/><path fill="#a7aaad" d="M26.4 22.9a4.5 4.5 0 0 1 6.3-.9L50 34.9 67.3 22a4.5 4.5 0 0 1 5.4 7.2L50 46.1 27.3 29.2a4.5 4.5 0 0 1-.9-6.3z"/></svg>' );
		add_menu_page( 'UfirstMail', 'UfirstMail', self::cap(), 'ufmail', array( __CLASS__, 'page_dashboard' ), $icon, 27 );
		foreach ( Ufmail_UI::tabs() as $slug => $label ) {
			$method = 'ufmail' === $slug ? 'page_dashboard' : 'page_' . str_replace( 'ufmail-', '', $slug );
			$cb     = method_exists( __CLASS__, $method ) ? array( __CLASS__, $method ) : static function () use ( $slug ) {
				Ufmail_Admin::render_extension_page( $slug );
			};
			$menu_title = in_array( $slug, array( 'ufmail-gopro', 'ufmail-pro' ), true ) ? '<span class="ufmail-more">' . esc_html( $label ) . '</span>' : $label;
			/* translators: %s: the name of a UfirstMail screen. */
			add_submenu_page( 'ufmail', sprintf( __( '%s - UfirstMail', 'ufirstmail' ), $label ), $menu_title, self::cap(), $slug, $cb );
		}
	}

	/** A screen added by an add-on: the add-on draws it on the ufmail_render_page_{slug} action. */
	public static function render_extension_page( $slug ) {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'ufirstmail' ), 403 );
		}
		echo '<div class="wrap ufmail-wrap">';
		do_action( 'ufmail_render_page_' . sanitize_key( $slug ) );
		echo '</div>';
	}

	public static function is_our_screen() {
		return isset( $_GET['page'] ) && 0 === strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'ufmail' ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	public static function body_class( $classes ) {
		return self::is_our_screen() ? $classes . ' ufmail-admin' : $classes;
	}

	/** A touch of colour for the "More" entry in the WordPress sidebar. Needed on every admin screen, so it is tiny and inline. */
	public static function menu_style() {
		wp_register_style( 'ufmail-menu', false, array(), UFMAIL_VERSION );
		wp_enqueue_style( 'ufmail-menu' );
		wp_add_inline_style( 'ufmail-menu', '#adminmenu .wp-submenu .ufmail-more{color:#ff8a4c;font-weight:700}#adminmenu .wp-submenu .ufmail-more::before{content:"\2726";margin-right:5px;font-size:11px}#adminmenu .wp-submenu li.current .ufmail-more,#adminmenu .wp-submenu a:hover .ufmail-more{color:#fff}' );
	}

	public static function assets() {
		if ( ! self::is_our_screen() ) {
			return;
		}
		wp_enqueue_style( 'ufmail-admin', UFMAIL_URL . 'assets/admin.css', array(), UFMAIL_VERSION . '.' . filemtime( UFMAIL_DIR . 'assets/admin.css' ) );
		wp_enqueue_script( 'ufmail-admin', UFMAIL_URL . 'assets/admin.js', array(), UFMAIL_VERSION . '.' . filemtime( UFMAIL_DIR . 'assets/admin.js' ), array( 'in_footer' => true ) );
		$types   = array();
		foreach ( Ufmail_Segments::condition_types() as $key => $t ) {
			$types[ $key ] = array( 'label' => $t[0], 'kind' => $t[1], 'ops' => $t[2] );
		}
		wp_localize_script(
			'ufmail-admin',
			'UFMAIL_ADMIN',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ufmail_ajax' ),
				'types'   => $types,
				'choices' => self::choices(),
				'i18n'    => array(
					'copied'               => __( 'Copied', 'ufirstmail' ),
					/* translators: %d: number of selected contacts. */
					'selected'             => __( '%d selected', 'ufirstmail' ),
					'choose_first'         => __( 'Choose some contacts and an action first.', 'ufirstmail' ),
					/* translators: %d: number of contacts. */
					'confirm_delete'       => __( 'Delete %d contact(s)? This cannot be undone.', 'ufirstmail' ),
					/* translators: %d: number of contacts. */
					'confirm_unsub'        => __( 'Unsubscribe %d contact(s) from all email?', 'ufirstmail' ),
					'selected_links'       => __( 'Selected links', 'ufirstmail' ),
					'current_choice'       => __( 'Current choice', 'ufirstmail' ),
					'days'                 => __( 'days', 'ufirstmail' ),
					'value'                => __( 'value', 'ufirstmail' ),
					'remove'               => __( 'Remove', 'ufirstmail' ),
					/* translators: %s: example email addresses. */
					'eg'                   => __( 'e.g. %s', 'ufirstmail' ),
					/* translators: 1: number of people, 2: number of hours. */
					'held'                 => __( '%1$s of them got another campaign in the last %2$d hours and will be skipped (your frequency limit).', 'ufirstmail' ),
					'sending'              => __( 'Sending…', 'ufirstmail' ),
					'could_not_send'       => __( 'Could not send.', 'ufirstmail' ),
					/* translators: %s: the reason. */
					'could_not_continue'   => __( 'Could not continue: %s', 'ufirstmail' ),
					'unknown_error'        => __( 'unknown error', 'ufirstmail' ),
					/* translators: 1: emails sent so far, 2: total emails. */
					'run_count'            => __( '%1$s of %2$s sent', 'ufirstmail' ),
					/* translators: %d: number of emails. */
					'run_failed'           => __( '%d failed', 'ufirstmail' ),
					'connecting'           => __( 'Connecting…', 'ufirstmail' ),
					'done'                 => __( 'Done', 'ufirstmail' ),
					'after_enter'          => __( 'after they enter', 'ufirstmail' ),
					'after_previous'       => __( 'after the previous email', 'ufirstmail' ),
					'confirm_remove_step'  => __( 'Remove this email from the sequence?', 'ufirstmail' ),
				),
			)
		);
	}

	/** Options for the value pickers in the rule builder: kind => list of [value, label]. */
	public static function choices() {
		return (array) apply_filters( 'ufmail_admin_choices', array(
			'list'     => array_map( function ( $l ) { return array( (int) $l->id, $l->name ); }, Ufmail_Lists::all() ),
			'tag'      => array_map( function ( $t ) { return array( (int) $t->id, $t->name ); }, Ufmail_Lists::tags() ),
			'status'   => array_map( function ( $st ) { return array( $st, ucfirst( $st ) ); }, Ufmail_Contacts::STATUSES ),
		) );
	}

	/* --------------------------------------------------------------- helpers */

	private static function guard( $action ) {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ufirstmail' ), 403 );
		}
		check_admin_referer( 'ufmail_' . $action );
	}

	private static function guard_ajax() {
		check_ajax_referer( 'ufmail_ajax', 'nonce' );
		if ( ! current_user_can( self::cap() ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ufirstmail' ) ), 403 );
		}
	}

	/** Delimiters a CSV import can use: the name posted by the form => the character. */
	const DELIMITERS = array( 'comma' => ',', 'semicolon' => ';', 'tab' => "\t", 'pipe' => '|' );

	/**
	 * A posted value, cleaned as soon as it is read: text is sanitized (arrays of text too), keys in $html_keys are run
	 * through wp_kses_post(). Call guard() first: the nonce is checked there.
	 *
	 * @param string   $key       The field name.
	 * @param mixed    $default   Returned when the field was not posted.
	 * @param string[] $html_keys Keys of an array field that may hold post-style HTML.
	 * @return mixed
	 */
	private static function post( $key, $default = '', array $html_keys = array() ) {
		if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard().
			return $default;
		}
		return Ufmail_Util::clean_deep( wp_unslash( $_POST[ $key ] ), $html_keys ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- verified in guard(); cleaned by clean_deep().
	}

	/** A posted field that holds post-style HTML (an email's text), cleaned with wp_kses_post(). */
	private static function post_html( $key, $default = '' ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard().
			return $default;
		}
		return wp_kses_post( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in guard(); wp_kses_post() cleans it.
	}

	/** A posted email layout (a whole HTML document), cleaned by Ufmail_Templates::sanitize_html(): no scripts, styles, forms or frames. */
	private static function post_layout( $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard().
			return '';
		}
		return Ufmail_Templates::sanitize_html( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in guard(); cleaned by sanitize_html().
	}

	/** Posted passwords and API keys (any depth): control characters and surrounding spaces removed, nothing else changed. */
	private static function post_secrets( $key ) {
		if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard().
			return array();
		}
		return (array) Ufmail_Util::clean_secrets( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in guard(); cleaned by clean_secrets().
	}

	/** One posted password or API key: control characters and surrounding spaces removed, nothing else changed. Null when it was not posted. */
	private static function post_secret( $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard().
			return null;
		}
		return Ufmail_Util::clean_secret( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in guard(); cleaned by clean_secret().
	}

	/**
	 * The settings fields that were posted, each one read by name and cleaned (the SMTP password only loses control
	 * characters), ready for Ufmail_Settings::sanitize(). The rest of $_POST is never read.
	 */
	private static function posted_settings() {
		$out = array();
		foreach ( array_merge( array_keys( Ufmail_Settings::defaults() ), array( 'smtp_pass_clear' ) ) as $key ) {
			$value = 'smtp_pass' === $key ? self::post_secret( $key ) : self::post( $key, null );
			if ( null !== $value ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	private static function ids( $key ) {
		return array_values( array_filter( array_map( 'intval', (array) self::post( $key, array() ) ) ) );
	}

	private static function go( $page, array $args = array(), $done = '', $error = '' ) {
		if ( '' !== $done ) {
			$args['ufmail_done'] = $done;
		}
		if ( '' !== $error ) {
			$args['ufmail_error'] = $error;
		}
		wp_safe_redirect( Ufmail_UI::url( $page, $args ) );
		exit;
	}

	private static function view( $name ) {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'ufirstmail' ), 403 );
		}
		echo '<div class="wrap ufmail-wrap">';
		include UFMAIL_DIR . 'admin/views/' . $name . '.php';
		echo '</div>';
	}

	public static function q( $key, $default = '' ) {
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default; // phpcs:ignore WordPress.Security.NonceVerification
	}

	/** Audience from the posted editor fields. */
	private static function posted_audience() {
		$a = (array) self::post( 'aud', array() );
		$a['rules'] = self::post( 'rules', array() );
		return Ufmail_Segments::clean_audience( $a );
	}

	/* ----------------------------------------------------------------- pages */

	public static function page_dashboard() {
		self::view( 'dashboard' );
	}

	public static function page_campaigns() {
		$view = self::q( 'view', 'list' );
		self::view( in_array( $view, array( 'edit', 'report' ), true ) ? 'campaign-' . $view : 'campaigns-list' );
	}

	public static function page_contacts() {
		$view = self::q( 'view', 'list' );
		self::view( in_array( $view, array( 'edit', 'import' ), true ) ? 'contact-' . $view : 'contacts-list' );
	}

	public static function page_lists() {
		self::view( 'lists' );
	}

	public static function page_forms() {
		self::view( 'forms' );
	}

	public static function page_automations() {
		self::view( 'automations' );
	}

	public static function page_templates() {
		self::view( 'templates' );
	}

	public static function page_logs() {
		self::view( 'logs' );
	}

	public static function page_settings() {
		self::view( 'settings' );
	}

	public static function page_gopro() {
		self::view( 'go-pro' );
	}

	public static function page_plugins() {
		self::view( 'other-plugins' );
	}

	/** "Do not show again" on a tip about another UfirstDEV plugin, for this user only. */
	public static function handle_tip_close() {
		self::guard( 'tip_close' );
		Ufmail_Family::close_tip( sanitize_key( self::post( 'tip' ) ) );
		self::go( 'ufmail-forms', array(), __( 'Okay. That tip will not be shown again.', 'ufirstmail' ) );
	}

	/** "Not now" (hide the Pro hint for 60 days) or "Don't show again", for this user only. */
	public static function handle_promo() {
		self::guard( 'promo' );
		$do = sanitize_key( self::post( 'do' ) );
		update_user_meta( get_current_user_id(), 'ufmail_promo', 'hide' === $do ? array( 'hidden' => 1 ) : array( 'until' => time() + 60 * DAY_IN_SECONDS ) );
		self::go( 'ufmail', array(), __( 'Okay. You will not be asked again for now.', 'ufirstmail' ) );
	}

	/* -------------------------------------------------------------- settings */

	public static function handle_settings_save() {
		self::guard( 'settings_save' );
		$tab = sanitize_key( self::post( 'tab', 'general' ) );
		Ufmail_Settings::save( Ufmail_Settings::sanitize( self::posted_settings() ) );
		$default_list = absint( self::post( 'default_list', 0 ) );
		if ( 'subscribing' === $tab && $default_list ) {
			Ufmail_Settings::save( array( 'default_list' => $default_list ) );
		}
		/**
		 * Settings were saved (the nonce and permission were already checked). Add-ons save their own fields here.
		 *
		 * @param string $tab The settings tab that was open.
		 */
		do_action( 'ufmail_settings_saved', $tab );
		self::go( 'ufmail-settings', array( 'tab' => $tab ), __( 'Settings saved.', 'ufirstmail' ) );
	}

	public static function handle_api_key_create() {
		self::guard( 'api_key_create' );
		$origins = preg_split( '/[\s,]+/', (string) self::post( 'origins' ), -1, PREG_SPLIT_NO_EMPTY );
		$made    = Ufmail_API::create_key(
			sanitize_text_field( self::post( 'name' ) ),
			sanitize_key( self::post( 'scope', 'subscribe' ) ),
			(array) $origins,
			self::ids( 'lists' )
		);
		// Shown once on the next screen, then forgotten: only a hash is stored.
		set_transient( 'ufmail_newkey_' . get_current_user_id(), $made['key'], 5 * MINUTE_IN_SECONDS );
		self::go( 'ufmail-settings', array( 'tab' => 'api' ), __( 'API key created.', 'ufirstmail' ) );
	}

	public static function handle_api_key_delete() {
		self::guard( 'api_key_delete' );
		Ufmail_API::delete_key( sanitize_key( self::post( 'id' ) ) );
		self::go( 'ufmail-settings', array( 'tab' => 'api' ), __( 'API key deleted. Anything using it stops working now.', 'ufirstmail' ) );
	}

	public static function handle_dismiss_notice() {
		check_admin_referer( 'ufmail_dismiss_notice' );
		if ( current_user_can( self::cap() ) ) {
			delete_option( 'ufmail_notice' );
		}
		wp_safe_redirect( wp_get_referer() ?: Ufmail_UI::url() );
		exit;
	}

	/* -------------------------------------------------------------- contacts */

	public static function handle_contact_save() {
		self::guard( 'contact_save' );
		$id    = (int) self::post( 'id', 0 );
		$first = self::post( 'first_name' );
		$last  = self::post( 'last_name' );
		$email = self::post( 'email' );
		if ( ! $id ) {
			$status = 'pending' === self::post( 'status' ) ? 'pending' : 'subscribed';
			$res    = Ufmail_Contacts::add( array( 'email' => $email, 'first_name' => $first, 'last_name' => $last, 'status' => $status, 'source' => 'admin', 'lists' => self::ids( 'lists' ), 'tags' => array_filter( array_map( 'trim', explode( ',', self::post( 'tags' ) ) ) ), 'meta' => self::parse_meta( self::post( 'meta' ) ) ) );
			if ( is_wp_error( $res ) ) {
				self::go( 'ufmail-contacts', array( 'view' => 'edit' ), '', $res->get_error_message() );
			}
			Ufmail_Contacts::log_consent( $res, 'added-by-admin', array( 'by' => get_current_user_id() ) );
			/**
			 * A contact was added or saved from the contact page (nonce and permission already checked).
			 *
			 * @param int $id Contact ID.
			 */
			do_action( 'ufmail_contact_saved', (int) $res );
			self::go( 'ufmail-contacts', array( 'view' => 'edit', 'id' => $res ), __( 'Contact added.', 'ufirstmail' ) );
		}
		$contact = Ufmail_Contacts::get( $id );
		if ( ! $contact ) {
			self::go( 'ufmail-contacts', array(), '', __( 'That contact no longer exists.', 'ufirstmail' ) );
		}
		Ufmail_Contacts::update( $id, array( 'first_name' => $first, 'last_name' => $last, 'email' => $email ) );
		$status = sanitize_key( self::post( 'status', $contact->status ) );
		if ( in_array( $status, Ufmail_Contacts::STATUSES, true ) && $status !== $contact->status ) {
			Ufmail_Contacts::set_status( $id, $status );
			if ( 'subscribed' === $status && self::post( 'restore_lists' ) ) {
				global $wpdb;
				$wpdb->update( Ufmail_Install::table( 'list_contact' ), array( 'status' => 'subscribed' ), array( 'contact_id' => $id, 'status' => 'unsubscribed' ) );
			}
		}
		// Lists: tick = member, untick = removed.
		$want = self::ids( 'lists' );
		foreach ( array_keys( Ufmail_Contacts::memberships( $id ) ) as $list_id ) {
			if ( ! in_array( $list_id, $want, true ) ) {
				Ufmail_Contacts::remove_from_list( $id, $list_id );
			}
		}
		$now = Ufmail_Contacts::get( $id );
		Ufmail_Contacts::add_to_lists( $id, $want, in_array( $now->status, array( 'subscribed' ), true ) ? 'subscribed' : 'pending' );
		// Tags: exactly what was typed.
		$tags = array_unique( array_filter( array_map( 'trim', explode( ',', self::post( 'tags' ) ) ) ) );
		$keep = array();
		foreach ( $tags as $t ) {
			$tid = Ufmail_Lists::tag_ensure( $t );
			if ( $tid ) {
				$keep[] = $tid;
				Ufmail_Contacts::add_tag( $id, $tid );
			}
		}
		foreach ( Ufmail_Contacts::tag_ids( $id ) as $tid ) {
			if ( ! in_array( $tid, $keep, true ) ) {
				Ufmail_Contacts::remove_tag( $id, $tid );
			}
		}
		$meta = self::parse_meta( self::post( 'meta' ) );
		$cur  = Ufmail_Contacts::meta( Ufmail_Contacts::get( $id ) );
		foreach ( array_keys( $cur ) as $k ) {
			if ( '_' !== $k[0] && ! array_key_exists( $k, $meta ) ) {
				unset( $cur[ $k ] );
			}
		}
		global $wpdb;
		$wpdb->update( Ufmail_Install::table( 'contacts' ), array( 'meta' => wp_json_encode( $cur ) ), array( 'id' => $id ) );
		Ufmail_Contacts::merge_meta( $id, $meta );
		do_action( 'ufmail_contact_saved', $id );
		self::go( 'ufmail-contacts', array( 'view' => 'edit', 'id' => $id ), __( 'Contact saved.', 'ufirstmail' ) );
	}

	/** "key: value" lines into an array. */
	private static function parse_meta( $text ) {
		$out = array();
		foreach ( preg_split( '/\r?\n/', (string) $text ) as $line ) {
			if ( false !== strpos( $line, ':' ) ) {
				list( $k, $v ) = explode( ':', $line, 2 );
				$k = preg_replace( '/[^a-z0-9_]/', '', strtolower( trim( $k ) ) );
				if ( '' !== $k && '_' !== $k[0] ) {
					$out[ $k ] = trim( $v );
				}
			}
		}
		return $out;
	}

	public static function handle_contact_bulk() {
		self::guard( 'contact_bulk' );
		$ids    = self::ids( 'ids' );
		$action = sanitize_key( self::post( 'bulk' ) );
		$target = (int) self::post( 'target', 0 );
		if ( ! $ids || '' === $action ) {
			self::go( 'ufmail-contacts', array(), '', __( 'Choose some contacts and an action first.', 'ufirstmail' ) );
		}
		$n = 0;
		foreach ( $ids as $id ) {
			$contact = Ufmail_Contacts::get( $id );
			if ( ! $contact ) {
				continue;
			}
			switch ( $action ) {
				case 'add_list':
					if ( $target && ! in_array( $contact->status, Ufmail_Contacts::SUPPRESSED, true ) ) {
						Ufmail_Contacts::add_to_lists( $id, array( $target ), 'subscribed' === $contact->status ? 'subscribed' : 'pending' );
						++$n;
					}
					break;
				case 'remove_list':
					$target && Ufmail_Contacts::remove_from_list( $id, $target );
					++$n;
					break;
				case 'add_tag':
					$target && Ufmail_Contacts::add_tag( $id, $target );
					++$n;
					break;
				case 'remove_tag':
					$target && Ufmail_Contacts::remove_tag( $id, $target );
					++$n;
					break;
				case 'unsubscribe':
					Ufmail_Contacts::unsubscribe( $id );
					++$n;
					break;
				case 'delete':
					++$n;
					break;
			}
		}
		if ( 'delete' === $action ) {
			Ufmail_Contacts::delete( $ids );
		}
		self::go( 'ufmail-contacts', array(), sprintf( /* translators: %d: number of contacts. */ _n( 'Done for %d contact.', 'Done for %d contacts.', $n, 'ufirstmail' ), $n ) );
	}

	public static function handle_contact_action() {
		self::guard( 'contact_action' );
		$id     = (int) self::post( 'id', 0 );
		$action = sanitize_key( self::post( 'do' ) );
		if ( 'delete' === $action ) {
			Ufmail_Contacts::delete( array( $id ) );
			self::go( 'ufmail-contacts', array(), __( 'Contact deleted.', 'ufirstmail' ) );
		}
		if ( 'unsubscribe' === $action ) {
			Ufmail_Contacts::unsubscribe( $id );
		}
		if ( 'confirmation' === $action ) {
			$lists = array_keys( array_filter( Ufmail_Contacts::memberships( $id ), function ( $s ) { return 'pending' === $s; } ) );
			Ufmail_Contacts::send_confirmation( $id, $lists ?: array( Ufmail_Integrations::default_list_id() ) );
		}
		self::go( 'ufmail-contacts', array( 'view' => 'edit', 'id' => $id ), 'Done.' );
	}

	public static function handle_contacts_export() {
		self::guard( 'contacts_export' );
		Ufmail_Contacts::export_csv( array( 's' => self::post( 's' ), 'status' => self::post( 'status' ), 'list' => (int) self::post( 'list', 0 ), 'tag' => (int) self::post( 'tag', 0 ) ) );
		exit;
	}

	private static function import_dir() {
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'ufirstmail/imports';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( dirname( $dir ) . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writes a protective stub into our own uploads folder.
			file_put_contents( dirname( $dir ) . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writes a protective stub into our own uploads folder.
		}
		return $dir;
	}

	public static function import_path( $token ) {
		return preg_match( '/^[a-f0-9]{24}$/', (string) $token ) ? self::import_dir() . '/' . $token . '.csv' : '';
	}

	public static function handle_import_upload() {
		self::guard( 'import_upload' );
		// Only the five known parts of the upload are read, each cleaned: the name as a file name, the numbers as integers.
		$f = null;
		if ( isset( $_FILES['csv']['tmp_name'], $_FILES['csv']['name'], $_FILES['csv']['error'], $_FILES['csv']['size'] ) && is_string( $_FILES['csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard().
			$f = array(
				'tmp_name' => sanitize_text_field( $_FILES['csv']['tmp_name'] ), // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- a path PHP made; checked with is_uploaded_file() below.
				'name'     => sanitize_file_name( wp_unslash( (string) $_FILES['csv']['name'] ) ), // phpcs:ignore WordPress.Security.NonceVerification
				'error'    => (int) $_FILES['csv']['error'], // phpcs:ignore WordPress.Security.NonceVerification
				'size'     => (int) $_FILES['csv']['size'], // phpcs:ignore WordPress.Security.NonceVerification
			);
		}
		if ( ! $f || UPLOAD_ERR_OK !== $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
			self::go( 'ufmail-contacts', array( 'view' => 'import' ), '', __( 'Choose a CSV file to upload.', 'ufirstmail' ) );
		}
		$ext = strtolower( pathinfo( $f['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) || $f['size'] > 20 * MB_IN_BYTES ) {
			self::go( 'ufmail-contacts', array( 'view' => 'import' ), '', __( 'Please upload a .csv file under 20 MB.', 'ufirstmail' ) );
		}
		$token = Ufmail_Util::token( 24 );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$dir      = self::import_dir();
		$to_dir   = static function ( $u ) use ( $dir ) {
			$u['path']    = $dir;
			$u['url']     = trailingslashit( $u['baseurl'] ) . 'ufirstmail/imports';
			$u['subdir']  = '/ufirstmail/imports';
			$u['basedir'] = $dir;
			return $u;
		};
		$name_cb  = static function () use ( $token ) {
			return $token . '.csv';
		};
		$upload   = array(
			'name'     => $f['name'],
			'type'     => 'text/csv',
			'tmp_name' => $f['tmp_name'],
			'error'    => $f['error'],
			'size'     => $f['size'],
		);
		add_filter( 'upload_dir', $to_dir );
		$moved = wp_handle_upload( $upload, array( 'test_form' => false, 'test_type' => false, 'unique_filename_callback' => $name_cb ) );
		remove_filter( 'upload_dir', $to_dir );
		if ( ! empty( $moved['error'] ) || ! file_exists( self::import_path( $token ) ) ) {
			self::go( 'ufmail-contacts', array( 'view' => 'import' ), '', __( 'The file could not be saved. Please try again.', 'ufirstmail' ) );
		}
		self::go( 'ufmail-contacts', array( 'view' => 'import', 'file' => $token ) );
	}

	public static function handle_import_run() {
		self::guard( 'import_run' );
		$token = sanitize_key( self::post( 'file' ) );
		$path  = self::import_path( $token );
		if ( ! $path || ! file_exists( $path ) ) {
			self::go( 'ufmail-contacts', array( 'view' => 'import' ), '', __( 'That upload has expired. Please upload the file again.', 'ufirstmail' ) );
		}
		if ( ! self::post( 'confirm' ) ) {
			self::go( 'ufmail-contacts', array( 'view' => 'import', 'file' => $token ), '', __( 'Please confirm these people agreed to receive your emails.', 'ufirstmail' ) );
		}
		$map = array();
		foreach ( (array) self::post( 'map', array() ) as $i => $field ) {
			if ( '' !== $field ) {
				$map[ (int) $i ] = sanitize_text_field( $field );
			}
		}
		if ( ! in_array( 'email', $map, true ) ) {
			self::go( 'ufmail-contacts', array( 'view' => 'import', 'file' => $token ), '', __( 'Choose which column holds the email address.', 'ufirstmail' ) );
		}
		$stats = Ufmail_Contacts::import_csv(
			$path,
			array(
				'delimiter' => self::DELIMITERS[ sanitize_key( self::post( 'delimiter' ) ) ] ?? ',',
				'header'    => (bool) self::post( 'header' ),
				'map'       => $map,
				'lists'     => self::ids( 'lists' ),
				'tags'      => array_filter( array_map( 'trim', explode( ',', self::post( 'tags' ) ) ) ),
				'status'    => 'pending' === self::post( 'status' ) ? 'pending' : 'subscribed',
				'update'    => (bool) self::post( 'update' ),
			)
		);
		wp_delete_file( $path );
		$msg = sprintf( /* translators: placeholders are numbers or names filled in when the text is shown. */ __( 'Import finished: %1$d added, %2$d updated, %3$d skipped as invalid, %4$d duplicates, %5$d skipped because they had unsubscribed or bounced.', 'ufirstmail' ), $stats['added'], $stats['updated'], $stats['invalid'], $stats['duplicates'], $stats['suppressed'] );
		if ( 'pending' === self::post( 'status' ) ) {
			foreach ( Ufmail_Contacts::query( array( 'status' => 'pending', 'per_page' => 200 ) )['rows'] as $c ) {
				Ufmail_Contacts::send_confirmation( $c->id, array_keys( Ufmail_Contacts::memberships( $c->id ) ) );
			}
			$msg .= ' ' . __( 'Confirmation emails were sent.', 'ufirstmail' );
		}
		self::go( 'ufmail-contacts', array(), $msg );
	}

	public static function handle_import_users() {
		self::guard( 'import_users' );
		$stats = Ufmail_Integrations::import_wp_users( array_map( 'sanitize_key', (array) self::post( 'roles', array() ) ), self::post( 'status' ), self::ids( 'lists' ), array( 'wordpress-user' ) );
		self::go( 'ufmail-contacts', array(), sprintf( /* translators: 1: users checked, 2: users added, 3: users skipped. */ __( '%1$d users checked: %2$d added, %3$d skipped.', 'ufirstmail' ), $stats['users'], $stats['added'], $stats['skipped'] ) );
	}

	/* ------------------------------------------------- lists, tags, segments */

	public static function handle_list_save() {
		self::guard( 'list_save' );
		$id = Ufmail_Lists::save( array( 'name' => self::post( 'name' ), 'description' => self::post( 'description' ), 'double_optin' => self::post( 'double_optin' ) ), (int) self::post( 'id', 0 ) );
		self::go( 'ufmail-lists', array(), $id ? __( 'List saved.', 'ufirstmail' ) : '', $id ? '' : __( 'Give the list a name.', 'ufirstmail' ) );
	}

	public static function handle_list_delete() {
		self::guard( 'list_delete' );
		Ufmail_Lists::delete( (int) self::post( 'id', 0 ) );
		self::go( 'ufmail-lists', array(), __( 'List deleted. The people on it are still in your contacts.', 'ufirstmail' ) );
	}

	public static function handle_tag_save() {
		self::guard( 'tag_save' );
		foreach ( array_filter( array_map( 'trim', explode( ',', self::post( 'names' ) ) ) ) as $name ) {
			Ufmail_Lists::tag_ensure( $name );
		}
		self::go( 'ufmail-lists', array(), __( 'Tags saved.', 'ufirstmail' ) );
	}

	public static function handle_tag_delete() {
		self::guard( 'tag_delete' );
		Ufmail_Lists::tag_delete( (int) self::post( 'id', 0 ) );
		self::go( 'ufmail-lists', array(), __( 'Tag deleted.', 'ufirstmail' ) );
	}

	public static function handle_segment_save() {
		self::guard( 'segment_save' );
		$id = Ufmail_Segments::save( self::post( 'name' ), self::post( 'rules', array() ), (int) self::post( 'id', 0 ) );
		self::go( 'ufmail-lists', array(), $id ? __( 'Segment saved.', 'ufirstmail' ) : '', $id ? '' : __( 'Give the segment a name.', 'ufirstmail' ) );
	}

	public static function handle_segment_delete() {
		self::guard( 'segment_delete' );
		Ufmail_Segments::delete( (int) self::post( 'id', 0 ) );
		self::go( 'ufmail-lists', array(), __( 'Segment deleted.', 'ufirstmail' ) );
	}

	/* ------------------------------------------------------------- campaigns */

	public static function handle_campaign_save() {
		self::guard( 'campaign_save' );
		$id   = (int) self::post( 'id', 0 );
		$data = (array) self::post( 'c', array(), array( 'content' ) );
		$data['audience'] = self::posted_audience();
		$id   = Ufmail_Campaigns::save( $data, $id );
		if ( isset( $data['connection'] ) ) {
			$pick = sanitize_text_field( (string) $data['connection'] );
			$meta = Ufmail_Campaigns::meta( Ufmail_Campaigns::get( $id ) );
			if ( '' !== $pick && is_array( Ufmail_Connections::get( $pick ) ) ) {
				$meta['connection'] = $pick;
			} else {
				unset( $meta['connection'] );
			}
			Ufmail_Campaigns::update_meta( $id, $meta );
		}
		/**
		 * A campaign was saved (nonce and permission already checked). Add-ons save their own fields here.
		 *
		 * @param int   $id   Campaign ID.
		 * @param array $data The fields the editor posted.
		 */
		do_action( 'ufmail_campaign_saved', $id, Ufmail_Util::clean_deep( $data, array( 'content' ) ) );
		$submit = sanitize_key( self::post( 'go', 'save' ) );
		$edit   = array( 'view' => 'edit', 'id' => $id );

		if ( 'save' === $submit ) {
			self::go( 'ufmail-campaigns', $edit, __( 'Draft saved.', 'ufirstmail' ) );
		}
		$campaign = Ufmail_Campaigns::get( $id );
		$problems = Ufmail_Campaigns::problems( $campaign );
		if ( $problems['errors'] ) {
			self::go( 'ufmail-campaigns', $edit, '', /* translators: %s: the reason. */ sprintf( __( 'Saved, but not scheduled: %s', 'ufirstmail' ), $problems['errors'][0] ) );
		}
		if ( 'send_now' === $submit ) {
			Ufmail_Campaigns::send_now( $id );
			Ufmail_Sender::start( $id ); // Build the queue now so the report page can show live progress.
			self::go( 'ufmail-campaigns', array( 'view' => 'report', 'id' => $id ), __( 'Sending started.', 'ufirstmail' ) );
		}
		// Scheduled: the picker gives a time in the site's timezone.
		$when = self::post( 'schedule_at' );
		$ts   = $when ? ( new DateTime( $when, wp_timezone() ) )->getTimestamp() : 0;
		if ( $ts < time() + 60 ) {
			self::go( 'ufmail-campaigns', $edit, '', __( 'Saved, but pick a time in the future to schedule it.', 'ufirstmail' ) );
		}
		Ufmail_Campaigns::schedule( $id, $ts );
		self::go( 'ufmail-campaigns', array(), /* translators: %s: date and time. */ sprintf( __( 'Scheduled for %s.', 'ufirstmail' ), wp_date( 'j M Y, H:i', $ts ) ) );
	}

	public static function handle_campaign_action() {
		self::guard( 'campaign_action' );
		$id     = (int) self::post( 'id', 0 );
		$action = sanitize_key( self::post( 'do' ) );
		$report = array( 'view' => 'report', 'id' => $id );
		switch ( $action ) {
			case 'pause':
				Ufmail_Campaigns::pause( $id );
				self::go( 'ufmail-campaigns', $report, 'Paused.' );
				break;
			case 'resume':
				Ufmail_Campaigns::resume( $id );
				self::go( 'ufmail-campaigns', $report, 'Resumed.' );
				break;
			case 'cancel':
				Ufmail_Campaigns::cancel( $id );
				self::go( 'ufmail-campaigns', $report, __( 'Cancelled. People who had not been emailed yet were skipped.', 'ufirstmail' ) );
				break;
			case 'unschedule':
				Ufmail_Campaigns::unschedule( $id );
				self::go( 'ufmail-campaigns', array( 'view' => 'edit', 'id' => $id ), __( 'Back to draft.', 'ufirstmail' ) );
				break;
			case 'duplicate':
				$new = Ufmail_Campaigns::duplicate( $id );
				self::go( 'ufmail-campaigns', array( 'view' => 'edit', 'id' => $new ), __( 'Copy created.', 'ufirstmail' ) );
				break;
			case 'resend_unopened':
				$new = Ufmail_Campaigns::create_follow_up( $id, array( 'when' => 'not_opened' ) );
				if ( is_int( $new ) ) {
					self::go( 'ufmail-campaigns', array( 'view' => 'edit', 'id' => $new ), __( 'Draft ready: it goes only to people who did not open the first email.', 'ufirstmail' ) );
				}
				self::go( 'ufmail-campaigns', array( 'view' => 'report', 'id' => $id ), '', (string) $new );
				break;
			case 'delete':
				Ufmail_Campaigns::delete( $id );
				self::go( 'ufmail-campaigns', array(), __( 'Campaign deleted.', 'ufirstmail' ) );
				break;
		}
		self::go( 'ufmail-campaigns' );
	}

	/* ----------------------------------------------------------------- forms */

	public static function handle_form_save() {
		self::guard( 'form_save' );
		$id = Ufmail_Forms::save( self::post( 'name' ), (array) self::post( 'f', array() ), (int) self::post( 'id', 0 ) );
		/**
		 * A signup form was saved (nonce and permission already checked).
		 *
		 * @param int $id Form ID.
		 */
		do_action( 'ufmail_form_saved', $id );
		self::go( 'ufmail-forms', array( 'edit' => $id ), __( 'Form saved.', 'ufirstmail' ) );
	}

	public static function handle_form_delete() {
		self::guard( 'form_delete' );
		Ufmail_Forms::delete( (int) self::post( 'id', 0 ) );
		self::go( 'ufmail-forms', array(), __( 'Form deleted.', 'ufirstmail' ) );
	}

	/* ----------------------------------------------------------- automations */

	public static function handle_automation_save() {
		self::guard( 'automation_save' );
		$id = Ufmail_Automations::save( (array) self::post( 'a', array() ), (int) self::post( 'id', 0 ) );
		Ufmail_Automations::save_steps( $id, array_values( (array) self::post( 'steps', array(), array( 'content' ) ) ) );
		/**
		 * A sequence and its emails were saved (nonce and permission already checked).
		 *
		 * @param int $id Sequence ID.
		 */
		do_action( 'ufmail_automation_saved', $id );
		if ( 'active' === self::post( 'activate' ) ) {
			if ( ! Ufmail_Automations::steps( $id ) ) {
				Ufmail_Automations::set_status( $id, 'paused' );
				self::go( 'ufmail-automations', array( 'edit' => $id ), '', __( 'Add at least one email before turning it on.', 'ufirstmail' ) );
			}
			Ufmail_Automations::set_status( $id, 'active' );
		}
		self::go( 'ufmail-automations', array( 'edit' => $id ), __( 'Sequence saved.', 'ufirstmail' ) );
	}

	/** Add everyone in a chosen audience to a sequence. */
	public static function handle_sequence_enroll() {
		self::guard( 'sequence_enroll' );
		$id = (int) self::post( 'id', 0 );
		$a  = Ufmail_Automations::get( $id );
		if ( ! $a ) {
			self::go( 'ufmail-automations', array(), '', __( 'That sequence no longer exists.', 'ufirstmail' ) );
		}
		$back     = array( 'edit' => $id );
		$audience = array(
			'lists'      => self::ids( 'lists' ),
			'tags'       => self::ids( 'tags' ),
			'segment_id' => (int) self::post( 'segment_id', 0 ),
		);
		if ( ! $audience['lists'] && ! $audience['tags'] && ! $audience['segment_id'] && ! self::post( 'everyone' ) ) {
			self::go( 'ufmail-automations', $back, '', __( 'Pick a list, a tag or a segment, or tick "every subscribed contact".', 'ufirstmail' ) );
		}
		if ( ! Ufmail_Automations::steps( $id ) ) {
			self::go( 'ufmail-automations', $back, '', __( 'Add at least one email to the sequence first.', 'ufirstmail' ) );
		}
		$added = Ufmail_Automations::enroll_audience( $a, $audience );
		self::go( 'ufmail-automations', $back, $added ? /* translators: %s: number of people. */ sprintf( _n( '%s person was added.', '%s people were added.', $added, 'ufirstmail' ), number_format_i18n( $added ) ) : __( 'Nobody new to add: everyone who matches is already in the sequence (or is not subscribed).', 'ufirstmail' ) );
	}

	/** Stop one person's run, or send their next email now. */
	public static function handle_sequence_run() {
		self::guard( 'sequence_run' );
		$id = (int) self::post( 'id', 0 );
		$do = sanitize_key( self::post( 'do' ) );
		$ok = Ufmail_Automations::run_action( (int) self::post( 'run', 0 ), $do );
		self::go( 'ufmail-automations', array( 'edit' => $id ), $ok ? ( 'stop' === $do ? __( 'Stopped for that person.', 'ufirstmail' ) : __( 'Their next email goes out within a minute.', 'ufirstmail' ) ) : '', $ok ? '' : __( 'Nothing changed.', 'ufirstmail' ) );
	}

	public static function handle_automation_action() {
		self::guard( 'automation_action' );
		$id = (int) self::post( 'id', 0 );
		switch ( sanitize_key( self::post( 'do' ) ) ) {
			case 'activate':
				if ( Ufmail_Automations::steps( $id ) ) {
					Ufmail_Automations::set_status( $id, 'active' );
					self::go( 'ufmail-automations', array(), __( 'Sequence is on.', 'ufirstmail' ) );
				}
				self::go( 'ufmail-automations', array( 'edit' => $id ), '', __( 'Add at least one email first.', 'ufirstmail' ) );
				break;
			case 'pause':
				Ufmail_Automations::set_status( $id, 'paused' );
				self::go( 'ufmail-automations', array(), __( 'Sequence paused.', 'ufirstmail' ) );
				break;
			case 'delete':
				Ufmail_Automations::delete( $id );
				self::go( 'ufmail-automations', array(), __( 'Sequence deleted.', 'ufirstmail' ) );
				break;
		}
		self::go( 'ufmail-automations' );
	}

	/* ------------------------------------------------------------- templates */

	public static function handle_template_save() {
		self::guard( 'template_save' );
		$id = Ufmail_Templates::custom_save( self::post( 'name' ), self::post_layout( 'html' ), (int) self::post( 'id', 0 ) );
		if ( ! $id ) {
			self::go( 'ufmail-templates', array( 'edit' => (int) self::post( 'id', 0 ) ?: 'new' ), '', __( 'A layout needs a name and must contain {{content}} where the email text goes.', 'ufirstmail' ) );
		}
		self::go( 'ufmail-templates', array( 'edit' => $id ), __( 'Layout saved.', 'ufirstmail' ) );
	}

	public static function handle_template_delete() {
		self::guard( 'template_delete' );
		Ufmail_Templates::custom_delete( (int) self::post( 'id', 0 ) );
		self::go( 'ufmail-templates', array(), __( 'Layout deleted.', 'ufirstmail' ) );
	}

	public static function handle_logs_clear() {
		self::guard( 'logs_clear' );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Ufmail_Install::table( 'log' ) ) );
		self::go( 'ufmail-logs', array(), __( 'Email log cleared.', 'ufirstmail' ) );
	}

	/* ------------------------------------------------------------------ AJAX */

	public static function ajax_run_batch() {
		self::guard_ajax();
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard_ajax().
		$r  = Ufmail_Sender::process_campaign( $id, 25 );
		$c  = Ufmail_Campaigns::get( $id );
		wp_send_json_success( array_merge( $r, array( 'sent' => (int) ( $c->sent ?? 0 ), 'failed' => (int) ( $c->failed ?? 0 ), 'total' => (int) ( $c->total ?? 0 ), 'status' => $c->status ?? '' ) ) );
	}

	public static function ajax_audience_count() {
		self::guard_ajax();
		$aud = self::posted_audience();
		$sample = array();
		foreach ( Ufmail_Segments::sample( $aud, 5 ) as $s ) {
			$sample[] = trim( $s->first_name . ' ' . $s->last_name ) ?: $s->email;
		}
		$held  = 0;
		$hours = empty( $_POST['ignore_cap'] ) ? (int) Ufmail_Settings::get( 'frequency_hours' ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard_ajax().
		if ( $hours ) {
			$held = Ufmail_Campaigns::held_back_count( (object) array( 'id' => isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0, 'audience' => wp_json_encode( $aud ) ), $hours ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		wp_send_json_success( array( 'count' => Ufmail_Segments::count( $aud ), 'sample' => $sample, 'held' => $held, 'hours' => $hours ) );
	}

	public static function ajax_preview() {
		self::guard_ajax();
		$c = (object) array(
			'id'          => 0,
			'template'    => array_key_exists( self::post( 'template' ), Ufmail_Templates::choices() ) ? self::post( 'template' ) : 'builtin:newsletter',
			'content'     => self::post_html( 'content' ),
			'preheader'   => sanitize_text_field( self::post( 'preheader' ) ),
			'subject'     => sanitize_text_field( self::post( 'subject' ) ),
			'track_clicks' => 0,
			'track_opens' => 0,
		);
		$contact = (object) array( 'id' => 0, 'email' => 'alex@example.com', 'first_name' => 'Alex', 'last_name' => 'Sample', 'secret' => str_repeat( '0', 32 ), 'meta' => '' );
		$rec     = (object) array( 'token' => str_repeat( '0', 20 ), 'variant' => 'A' );
		$html    = Ufmail_Merge::personalize( Ufmail_Merge::compile_preview( $c ), $c, $contact, $rec );
		wp_send_json_success( array( 'html' => $html ) );
	}

	public static function ajax_send_test() {
		self::guard_ajax();
		$campaign = Ufmail_Campaigns::get( (int) self::post( 'id', 0 ) );
		if ( ! $campaign ) {
			wp_send_json_error( array( 'message' => __( 'Save the draft first, then send a test.', 'ufirstmail' ) ) );
		}
		// Send what is on screen, not only what was last saved.
		$campaign->subject   = sanitize_text_field( self::post( 'subject', $campaign->subject ) );
		$campaign->preheader = sanitize_text_field( self::post( 'preheader', $campaign->preheader ) );
		$campaign->template  = array_key_exists( self::post( 'template' ), Ufmail_Templates::choices() ) ? self::post( 'template' ) : $campaign->template;
		$campaign->content   = self::post_html( 'content', $campaign->content );
		list( $ok, $error ) = Ufmail_Sender::send_test( $campaign, self::post( 'to' ) );
		$ok ? wp_send_json_success( array( 'message' => __( 'Test email sent. Check your inbox (and spam).', 'ufirstmail' ) ) ) : wp_send_json_error( array( 'message' => $error ) );
	}

	public static function ajax_step_test() {
		self::guard_ajax();
		$step = Ufmail_Campaigns::get( (int) self::post( 'id', 0 ) );
		if ( ! $step || 'step' !== $step->type ) {
			wp_send_json_error( array( 'message' => __( 'Save the sequence first, then send a test.', 'ufirstmail' ) ) );
		}
		// Send what is on screen, not only what was last saved.
		$step->subject   = sanitize_text_field( self::post( 'subject', $step->subject ) );
		$step->preheader = sanitize_text_field( self::post( 'preheader', $step->preheader ) );
		$step->template  = array_key_exists( self::post( 'template' ), Ufmail_Templates::choices() ) ? self::post( 'template' ) : $step->template;
		$step->content   = self::post_html( 'content', $step->content );
		/**
		 * Sample facts for a test send of a sequence email, so {{tags}} an add-on provides (order total, recovery link...) show
		 * something in the test instead of staying empty.
		 *
		 * @param array  $context    Tag name => value. Empty by default.
		 * @param object $step       The email (a hidden campaign row).
		 * @param int    $sequence_id The sequence it belongs to.
		 */
		$sample = (array) apply_filters( 'ufmail_automation_sample_context', array(), $step, (int) $step->parent_id );
		list( $ok, $error ) = Ufmail_Sender::send_test( $step, self::post( 'to' ), $sample );
		$ok ? wp_send_json_success( array( 'message' => __( 'Test sent. Check your inbox (and spam).', 'ufirstmail' ) ) ) : wp_send_json_error( array( 'message' => $error ) );
	}

	/* ------------------------------------------------------- sending connections */

	public static function handle_conn_save() {
		self::guard( 'conn_save' );
		$id  = sanitize_text_field( (string) self::post( 'id' ) );
		$res = Ufmail_Connections::save(
			array(
				'provider' => sanitize_key( (string) self::post( 'provider' ) ),
				'name'     => sanitize_text_field( (string) self::post( 'name' ) ),
				'fields'   => self::post_secrets( 'fields' ),
			),
			$id
		);
		if ( is_wp_error( $res ) ) {
			self::go( 'ufmail-settings', array_filter( array( 'tab' => 'smtp', 'conn' => '' !== $id ? $id : 'new', 'provider' => sanitize_key( (string) self::post( 'provider' ) ) ) ), '', $res->get_error_message() );
		}
		self::go( 'ufmail-settings', array( 'tab' => 'smtp' ), __( 'Connection saved. Use "Send test email" to check it works.', 'ufirstmail' ) );
	}

	/** Copy one sending setup from another SMTP plugin into a new connection. The other plugin is left untouched. */
	public static function handle_conn_import() {
		self::guard( 'conn_import' );
		$key  = sanitize_key( (string) self::post( 'key' ) );
		$item = Ufmail_Import_SMTP::found()[ $key ] ?? null;
		$res  = Ufmail_Import_SMTP::import( $key, self::post_secrets( 'secret' ), '1' === self::post( 'use_from' ) );
		if ( is_wp_error( $res ) ) {
			self::go( 'ufmail-settings', array( 'tab' => 'smtp' ), '', $res->get_error_message() );
		}
		$done = __( 'Settings imported. Send a test email to check the connection works.', 'ufirstmail' );
		if ( $item && $item['active'] ) {
			/* translators: %s: a plugin name such as "WP Mail SMTP". */
			$done .= ' ' . sprintf( __( 'Once it does, deactivate %s so only one plugin handles your email.', 'ufirstmail' ), $item['source'] );
		}
		self::go( 'ufmail-settings', array( 'tab' => 'smtp' ), $done );
	}

	public static function handle_conn_delete() {
		self::guard( 'conn_delete' );
		Ufmail_Connections::delete( sanitize_text_field( (string) self::post( 'id' ) ) );
		self::go( 'ufmail-settings', array( 'tab' => 'smtp' ), __( 'Connection deleted.', 'ufirstmail' ) );
	}

	public static function handle_conn_default() {
		self::guard( 'conn_default' );
		$ok = Ufmail_Connections::set_default( sanitize_text_field( (string) self::post( 'id' ) ) );
		self::go( 'ufmail-settings', array( 'tab' => 'smtp' ), $ok ? __( 'That connection is now the default.', 'ufirstmail' ) : '', $ok ? '' : __( 'That connection no longer exists.', 'ufirstmail' ) );
	}

	public static function handle_conn_fallback() {
		self::guard( 'conn_fallback' );
		Ufmail_Connections::set_fallback( sanitize_text_field( (string) self::post( 'id' ) ) );
		self::go( 'ufmail-settings', array( 'tab' => 'smtp' ), __( 'Saved.', 'ufirstmail' ) );
	}

	public static function handle_conn_test() {
		self::guard( 'conn_test' );
		$id   = sanitize_text_field( (string) self::post( 'id' ) );
		$mode = 'connect' === self::post( 'mode' ) ? 'connect' : 'send';
		$r    = 'connect' === $mode ? Ufmail_SMTP::test_connection( $id ) : Ufmail_SMTP::send_test( (string) self::post( 'to' ), $id );
		if ( 'send' === $mode || ! empty( $r['ok'] ) ) {
			Ufmail_Connections::remember_test( $id, ! empty( $r['ok'] ), (string) $r['message'] );
		}
		self::go( 'ufmail-settings', array( 'tab' => 'smtp' ), ! empty( $r['ok'] ) ? (string) $r['message'] : '', empty( $r['ok'] ) ? (string) $r['message'] : '' );
	}

	public static function ajax_smtp_test() {
		self::guard_ajax();
		Ufmail_Settings::save( Ufmail_Settings::sanitize( self::posted_settings() ) );
		$r = Ufmail_SMTP::test_connection();
		$r['ok'] ? wp_send_json_success( $r ) : wp_send_json_error( $r );
	}

	public static function ajax_smtp_send_test() {
		self::guard_ajax();
		$r = Ufmail_SMTP::send_test( self::post( 'to' ) );
		$r['ok'] ? wp_send_json_success( $r ) : wp_send_json_error( $r );
	}
}
