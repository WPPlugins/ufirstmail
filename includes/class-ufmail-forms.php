<?php
/**
 * Subscription forms: the [ufmail_form id="1"] shortcode, the AJAX and plain-post
 * handlers behind it, and the rules for who gets subscribed how.
 *
 * Signing up never reveals whether an address is already on a list (it is the
 * same friendly message either way), a person who unsubscribed can come back by
 * signing up again, and an address that bounced or complained cannot.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Forms {

	public static function init() {
		add_shortcode( 'ufmail_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_ajax_ufmail_subscribe', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_ufmail_subscribe', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_post_ufmail_subscribe', array( __CLASS__, 'post' ) );
		add_action( 'admin_post_nopriv_ufmail_subscribe', array( __CLASS__, 'post' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/* ------------------------------------------------------------------- data */

	public static function defaults( array $over = array() ) {
		return array_merge(
			array(
				'lists'          => array(),
				'tags'           => array(),
				'show_first_name' => 1,
				'show_last_name' => 0,
				'require_name'   => 0,
				'intro'          => '',
				'placeholder'    => __( 'Your email address', 'ufirstmail' ),
				'button'         => __( 'Subscribe', 'ufirstmail' ),
				'success'        => '',
				'redirect'       => '',
				'consent_text'   => '',
				'double_optin'   => 'inherit',
				'choose_lists'   => 0,
				'style'          => 'stacked',
			),
			$over
		);
	}

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Ufmail_Install::table( 'forms' ), $id ) );
		if ( $row ) {
			$row->cfg = self::defaults( (array) json_decode( (string) $row->config, true ) );
		}
		return $row;
	}

	public static function all() {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', Ufmail_Install::table( 'forms' ) ) );
	}

	/** Form layouts: slug => label. Add-ons add display styles with this filter. */
	public static function styles() {
		return (array) apply_filters(
			'ufmail_form_styles',
			array(
				'stacked' => __( 'Stacked (narrow spaces)', 'ufirstmail' ),
				'inline'  => __( 'In a row (wide spaces)', 'ufirstmail' ),
			)
		);
	}

	public static function clean_config( array $c ) {
		$ids = function ( $v ) {
			return array_values( array_unique( array_filter( array_map( 'intval', (array) $v ) ) ) );
		};
		$clean = self::defaults(
			array(
				'lists'           => $ids( $c['lists'] ?? array() ),
				'tags'            => array_values( array_filter( array_map( 'sanitize_text_field', is_array( $c['tags'] ?? null ) ? $c['tags'] : preg_split( '/\s*,\s*/', (string) ( $c['tags'] ?? '' ) ) ) ) ),
				'show_first_name' => empty( $c['show_first_name'] ) ? 0 : 1,
				'show_last_name'  => empty( $c['show_last_name'] ) ? 0 : 1,
				'require_name'    => empty( $c['require_name'] ) ? 0 : 1,
				'intro'           => sanitize_text_field( $c['intro'] ?? '' ),
				'placeholder'     => sanitize_text_field( $c['placeholder'] ?? 'Your email address' ),
				'button'          => sanitize_text_field( $c['button'] ?? 'Subscribe' ) ?: __( 'Subscribe', 'ufirstmail' ),
				'success'         => sanitize_text_field( $c['success'] ?? '' ),
				'redirect'        => esc_url_raw( $c['redirect'] ?? '' ),
				'consent_text'    => sanitize_text_field( $c['consent_text'] ?? '' ),
				'double_optin'    => in_array( $c['double_optin'] ?? 'inherit', array( 'inherit', '0', '1', 0, 1 ), true ) ? (string) ( $c['double_optin'] ?? 'inherit' ) : 'inherit',
				'choose_lists'    => empty( $c['choose_lists'] ) ? 0 : 1,
				'style'           => array_key_exists( $c['style'] ?? '', self::styles() ) ? $c['style'] : 'stacked',
			)
		);
		/**
		 * The form settings about to be saved. Add-ons add their own keys.
		 *
		 * @param array $clean The cleaned settings.
		 * @param array $c     What was posted.
		 */
		return (array) apply_filters( 'ufmail_form_config', $clean, Ufmail_Util::clean_deep( $c ) );
	}

	public static function save( $name, array $config, $id = 0 ) {
		global $wpdb;
		$row = array( 'name' => sanitize_text_field( $name ) ?: __( 'Untitled form', 'ufirstmail' ), 'config' => wp_json_encode( self::clean_config( $config ) ) );
		if ( $id ) {
			$wpdb->update( Ufmail_Install::table( 'forms' ), $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$row['created_at'] = Ufmail_Util::now();
		$wpdb->insert( Ufmail_Install::table( 'forms' ), $row );
		return (int) $wpdb->insert_id;
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Ufmail_Install::table( 'forms' ), array( 'id' => (int) $id ) );
	}

	/* ----------------------------------------------------------------- render */

	public static function register_assets() {
		wp_register_style( 'ufmail-public', UFMAIL_URL . 'assets/public.css', array(), UFMAIL_VERSION );
		wp_register_script( 'ufmail-public', UFMAIL_URL . 'assets/public.js', array(), UFMAIL_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0, 'button' => '', 'lists' => '' ), $atts, 'ufmail_form' );
		return self::render( (int) $atts['id'], $atts );
	}

	/** The form's HTML. $over can override button text and lists. */
	public static function render( $id, array $over = array() ) {
		$form = self::get( $id );
		if ( ! $form ) {
			return current_user_can( 'manage_options' ) ? '<p><em>' . esc_html__( 'UfirstMail: form #', 'ufirstmail' ) . (int) $id . ' ' . esc_html__( 'was not found.', 'ufirstmail' ) . '</em></p>' : '';
		}
		$c = $form->cfg;
		if ( ! empty( $over['button'] ) ) {
			$c['button'] = sanitize_text_field( $over['button'] );
		}
		if ( ! empty( $over['lists'] ) ) {
			$c['lists'] = array_filter( array_map( 'intval', explode( ',', (string) $over['lists'] ) ) );
		}
		wp_enqueue_style( 'ufmail-public' );
		wp_enqueue_script( 'ufmail-public' );
		wp_localize_script( 'ufmail-public', 'UFMAIL_FORMS', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'error' => __( 'Something went wrong. Please try again.', 'ufirstmail' ) ) );

		$s       = Ufmail_Settings::all();
		$uid     = 'ufmail-' . (int) $id . '-' . wp_rand( 100, 999 );
		$msg     = self::flash_message( $id );
		$stamp   = time();
		$names   = Ufmail_Lists::names( $c['lists'] );
		$html    = '<div class="ufmail-wrap" style="--ufmail-brand:' . esc_attr( $s['brand_color'] ) . ';">';
		$html   .= '<form class="ufmail-form ufmail-form--' . esc_attr( $c['style'] ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-form="' . (int) $id . '" novalidate>';
		$html   .= '<input type="hidden" name="action" value="ufmail_subscribe"><input type="hidden" name="form" value="' . (int) $id . '">';
		$html   .= '<input type="hidden" name="t" value="' . (int) $stamp . '"><input type="hidden" name="ts" value="' . esc_attr( Ufmail_Util::sign( 't|' . $stamp . '|' . $id ) ) . '">';
		$html   .= '<input type="hidden" name="back" value="' . esc_url( self::current_url() ) . '">';
		$html   .= '<div class="ufmail-hp" aria-hidden="true"><label>' . esc_html__( 'Website', 'ufirstmail' ) . '<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
		if ( $c['intro'] ) {
			$html .= '<p class="ufmail-intro">' . esc_html( $c['intro'] ) . '</p>';
		}
		$html .= '<div class="ufmail-msg" role="status" aria-live="polite">' . ( $msg ? '<span class="' . ( $msg[0] ? 'is-ok' : 'is-err' ) . '">' . esc_html( $msg[1] ) . '</span>' : '' ) . '</div>';
		$html .= '<div class="ufmail-fields">';
		if ( $c['show_first_name'] ) {
			$html .= '<label class="ufmail-field"><span class="screen-reader-text">' . esc_html__( 'First name', 'ufirstmail' ) . '</span><input type="text" name="first_name" placeholder="' . esc_attr__( 'First name', 'ufirstmail' ) . '" autocomplete="given-name"' . ( $c['require_name'] ? ' required' : '' ) . '></label>';
		}
		if ( $c['show_last_name'] ) {
			$html .= '<label class="ufmail-field"><span class="screen-reader-text">' . esc_html__( 'Last name', 'ufirstmail' ) . '</span><input type="text" name="last_name" placeholder="' . esc_attr__( 'Last name', 'ufirstmail' ) . '" autocomplete="family-name"></label>';
		}
		$html .= '<label class="ufmail-field ufmail-field--email"><span class="screen-reader-text">' . esc_html__( 'Email address', 'ufirstmail' ) . '</span><input type="email" name="email" placeholder="' . esc_attr( $c['placeholder'] ) . '" autocomplete="email" required></label>';
		/**
		 * Extra fields for the public form (HTML, escaped by the add-on), shown after the email field.
		 *
		 * @param string $fields_html Empty.
		 * @param int    $id          Form ID.
		 * @param array  $c           The form's settings.
		 */
		$html .= (string) apply_filters( 'ufmail_form_fields_html', '', $id, $c );
		$html .= '</div>';
		if ( $c['choose_lists'] && count( $names ) > 1 ) {
			$html .= '<fieldset class="ufmail-lists"><legend class="screen-reader-text">' . esc_html__( 'Choose your emails', 'ufirstmail' ) . '</legend>';
			foreach ( $names as $lid => $lname ) {
				$html .= '<label class="ufmail-check"><input type="checkbox" name="lists[]" value="' . (int) $lid . '" checked> <span>' . esc_html( $lname ) . '</span></label>';
			}
			$html .= '</fieldset>';
		}
		if ( $c['consent_text'] ) {
			$html .= '<label class="ufmail-check ufmail-consent"><input type="checkbox" name="consent" value="1" required> <span>' . esc_html( $c['consent_text'] ) . '</span></label>';
		}
		$html .= '<button type="submit" class="ufmail-btn">' . esc_html( $c['button'] ) . '</button></form></div>';
		/**
		 * The finished form HTML.
		 *
		 * @param string $html The form.
		 * @param int    $id   Form ID.
		 * @param array  $c    The form's settings.
		 */
		return (string) apply_filters( 'ufmail_form_html', $html, $id, $c );
	}

	private static function current_url() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$base = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $base && 0 === strpos( $uri, $base . '/' ) ) {
			$uri = substr( $uri, strlen( $base ) );
		}
		return remove_query_arg( array( 'ufmail_ok', 'ufmail_msg', 'ufmail_form' ), home_url( $uri ) );
	}

	/** Message left by the no-JavaScript submit, shown on the form it came from. */
	private static function flash_message( $form_id ) {
		if ( ! isset( $_GET['ufmail_form'], $_GET['ufmail_msg'] ) || absint( wp_unslash( $_GET['ufmail_form'] ) ) !== (int) $form_id ) { // phpcs:ignore WordPress.Security.NonceVerification
			return null;
		}
		return array( ! empty( $_GET['ufmail_ok'] ), sanitize_text_field( wp_unslash( $_GET['ufmail_msg'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	/* --------------------------------------------------------------- handlers */

	/**
	 * The fields a signup form posts, each one read by name and cleaned. The rest of $_POST is never read.
	 * Add-ons that put extra fields in the form list their names on the ufmail_form_post_keys filter.
	 *
	 * @return array
	 */
	private static function posted() {
		/**
		 * The names of the fields a signup form may post. Add-ons that add a field to the form (see ufmail_form_fields_html) add its name.
		 *
		 * @param string[] $keys Field names.
		 */
		$keys = (array) apply_filters( 'ufmail_form_post_keys', array( 'form', 'website', 't', 'ts', 'email', 'first_name', 'last_name', 'consent', 'lists' ) );
		$out  = array();
		foreach ( $keys as $key ) {
			$key = (string) $key;
			if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- public form: protected by honeypot, timing and rate limit.
				$out[ $key ] = Ufmail_Util::clean_deep( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- public form; cleaned by clean_deep().
			}
		}
		return $out;
	}

	public static function ajax() {
		$result = self::handle( self::posted() ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- public form: protected by honeypot, timing and rate limit; cleaned by clean_deep().
		if ( $result['ok'] && ! empty( $result['redirect'] ) ) {
			wp_send_json_success( array( 'message' => $result['message'], 'redirect' => $result['redirect'] ) );
		}
		$result['ok'] ? wp_send_json_success( array( 'message' => $result['message'] ) ) : wp_send_json_error( array( 'message' => $result['message'] ), 400 );
	}

	public static function post() {
		$data   = self::posted();
		$result = self::handle( $data );
		// The page the visitor came from: a URL, so it is sanitized as one (text cleaning would change its percent-encoding).
		$back   = isset( $_POST['back'] ) && is_string( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- public form: protected by honeypot, timing and rate limit.
		$back   = wp_validate_redirect( $back, home_url( '/' ) );
		if ( $result['ok'] && ! empty( $result['redirect'] ) ) {
			wp_redirect( $result['redirect'] ); // phpcs:ignore WordPress.Security.SafeRedirect -- the form owner's chosen thank-you page.
			exit;
		}
		wp_safe_redirect( add_query_arg( array( 'ufmail_form' => (int) ( $data['form'] ?? 0 ), 'ufmail_ok' => $result['ok'] ? 1 : 0, 'ufmail_msg' => rawurlencode( $result['message'] ) ), $back ) );
		exit;
	}

	/**
	 * Process one submission.
	 *
	 * @param array $in Posted data.
	 * @return array{ok:bool,message:string,redirect?:string}
	 */
	public static function handle( array $in ) {
		$form_id = (int) ( $in['form'] ?? 0 );
		$form    = self::get( $form_id );
		if ( ! $form ) {
			return array( 'ok' => false, 'message' => __( 'This form is not available.', 'ufirstmail' ) );
		}
		$c = $form->cfg;

		// Spam traps: honeypot, and a form that was filled in faster than a person could.
		if ( ! empty( $in['website'] ) ) {
			return array( 'ok' => true, 'message' => 'Thanks!' ); // Pretend it worked.
		}
		$t = (int) ( $in['t'] ?? 0 );
		if ( ! Ufmail_Util::verify( 't|' . $t . '|' . $form_id, (string) ( $in['ts'] ?? '' ) ) || time() - $t > DAY_IN_SECONDS * 2 ) {
			return array( 'ok' => false, 'message' => __( 'This form expired. Please reload the page and try again.', 'ufirstmail' ) );
		}
		if ( time() - $t < 2 ) {
			return array( 'ok' => false, 'message' => __( 'That was quick! Please try again.', 'ufirstmail' ) );
		}
		$ip  = Ufmail_Tracking::ip();
		$key = 'ufmail_rl_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= 10 ) {
			return array( 'ok' => false, 'message' => __( 'Too many attempts. Please try again later.', 'ufirstmail' ) );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		$email = Ufmail_Util::normalize_email( $in['email'] ?? '' );
		if ( '' === $email ) {
			return array( 'ok' => false, 'message' => __( 'Please enter a valid email address.', 'ufirstmail' ) );
		}
		if ( $c['require_name'] && '' === trim( (string) ( $in['first_name'] ?? '' ) ) ) {
			return array( 'ok' => false, 'message' => __( 'Please tell us your name.', 'ufirstmail' ) );
		}
		if ( $c['consent_text'] && empty( $in['consent'] ) ) {
			return array( 'ok' => false, 'message' => __( 'Please tick the box to agree.', 'ufirstmail' ) );
		}
		/**
		 * Check what an add-on added to the form. Return a message to refuse the submission, or an empty string.
		 *
		 * @param string $error   Empty.
		 * @param array  $in      What was posted (already sanitized).
		 * @param array  $c       The form's settings.
		 * @param int    $form_id Form ID.
		 */
		$problem = (string) apply_filters( 'ufmail_form_validate', '', $in, $c, $form_id );
		if ( '' !== $problem ) {
			return array( 'ok' => false, 'message' => $problem );
		}

		$lists = $c['lists'];
		if ( $c['choose_lists'] && ! empty( $in['lists'] ) ) {
			$lists = array_values( array_intersect( $c['lists'], array_map( 'intval', (array) $in['lists'] ) ) ) ?: $c['lists'];
		}
		$res = self::subscribe(
			$email,
			array(
				'first_name'   => $in['first_name'] ?? '',
				'last_name'    => $in['last_name'] ?? '',
				'lists'        => $lists,
				'tags'         => $c['tags'],
				'source'       => 'form:' . $form_id,
				'double_optin' => $c['double_optin'],
				'ip'           => $ip,
				'consent_text' => $c['consent_text'],
			)
		);
		/**
		 * Someone submitted a signup form and was added (or was already known).
		 *
		 * @param int   $contact_id The contact.
		 * @param array $in         What was posted (already sanitized).
		 * @param array $c          The form's settings.
		 * @param int   $form_id    Form ID.
		 */
		do_action( 'ufmail_form_submitted', (int) ( $res['contact_id'] ?? 0 ), $in, $c, $form_id );
		// The message depends only on the form's settings, never on whether the address was already known.
		$double  = 'inherit' === $c['double_optin'] ? (bool) Ufmail_Settings::get( 'double_optin' ) : (bool) (int) $c['double_optin'];
		$message = $c['success'];
		if ( '' === $message ) {
			$message = $double ? __( 'Almost done! Check your inbox for a message to confirm your subscription.', 'ufirstmail' ) : __( 'Thanks, you are subscribed!', 'ufirstmail' );
		}
		return array( 'ok' => true, 'message' => $message, 'redirect' => $c['redirect'] );
	}

	/**
	 * Subscribe an address. Used by forms and by other code (see ufmail_subscribe()).
	 *
	 * @param array $a {first_name, last_name, lists[], tags[], source, double_optin ('inherit'|0|1), ip, consent_text}
	 * @return array{contact_id:int,pending:bool}
	 */
	public static function subscribe( $email, array $a = array() ) {
		$email = Ufmail_Util::normalize_email( $email );
		$lists = array_filter( array_map( 'intval', (array) ( $a['lists'] ?? array() ) ) );
		if ( ! $lists ) {
			$lists = array( Ufmail_Lists::ensure( 'Newsletter', 'People who want news and updates from us.', 1 ) );
		}
		$double = $a['double_optin'] ?? 'inherit';
		$double = 'inherit' === $double ? (bool) Ufmail_Settings::get( 'double_optin' ) : (bool) (int) $double;
		$exist  = Ufmail_Contacts::get_by_email( $email );

		// Never email someone whose address bounced or who reported us as spam.
		if ( $exist && in_array( $exist->status, array( 'bounced', 'complained', 'cleaned' ), true ) ) {
			return array( 'contact_id' => (int) $exist->id, 'pending' => false );
		}
		$status = $double ? 'pending' : 'subscribed';
		if ( $exist && 'subscribed' === $exist->status ) {
			$status = 'subscribed'; // Already confirmed once: adding a list needs no second confirmation.
		}
		$id = Ufmail_Contacts::add(
			array(
				'email'       => $email,
				'first_name'  => $a['first_name'] ?? '',
				'last_name'   => $a['last_name'] ?? '',
				'status'      => $status,
				'source'      => $a['source'] ?? 'api',
				'ip'          => $a['ip'] ?? '',
				'tags'        => (array) ( $a['tags'] ?? array() ),
				'resubscribe' => true,
			)
		);
		if ( is_wp_error( $id ) ) {
			return array( 'contact_id' => 0, 'pending' => false );
		}
		$contact = Ufmail_Contacts::get( $id );
		$list_status = 'subscribed' === $contact->status ? 'subscribed' : 'pending';
		Ufmail_Contacts::resubscribe_lists( $id, $lists, $list_status );
		Ufmail_Contacts::log_consent( $id, $double ? 'signup-pending' : 'single-opt-in', array( 'ip' => $a['ip'] ?? '', 'source' => $a['source'] ?? 'api', 'text' => $a['consent_text'] ?? '', 'lists' => array_values( $lists ) ) );

		$pending = 'pending' === $list_status;
		if ( $pending ) {
			$key = 'ufmail_confirm_' . $id;
			if ( ! get_transient( $key ) ) { // Do not let a form be used to spam one inbox.
				set_transient( $key, 1, 5 * MINUTE_IN_SECONDS );
				Ufmail_Contacts::send_confirmation( $id, $lists );
			}
		}
		return array( 'contact_id' => (int) $id, 'pending' => $pending );
	}
}

/**
 * Subscribe an email address from other code (a theme, another plugin).
 *
 * @param string $email Address.
 * @param array  $args  first_name, last_name, lists (IDs), tags (names), source, double_optin ('inherit'|0|1).
 * @return array{contact_id:int,pending:bool}
 */
function ufmail_subscribe( $email, array $args = array() ) {
	return Ufmail_Forms::subscribe( $email, $args );
}
