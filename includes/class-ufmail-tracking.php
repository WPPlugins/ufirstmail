<?php
/**
 * Everything that happens when a person (or their mail app) hits one of our
 * links: opens, clicks, unsubscribe, preferences, view in browser, double
 * opt-in confirmation, and the bounce webhook.
 *
 * All use /?ufmail=<action>&... so they work without any rewrite rules.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Tracking {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'dispatch' ), 1 );
	}

	public static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), 0, 45 ) : '';
	}

	private static function ua() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
	}

	/* ------------------------------------------------------------- recording */

	public static function record( $type, $campaign_id, $contact_id, $recipient_id = 0, $link_id = 0, $ua = null ) {
		global $wpdb;
		$ua = null === $ua ? self::ua() : $ua;
		$wpdb->insert(
			Ufmail_Install::table( 'events' ),
			array(
				'campaign_id'  => (int) $campaign_id,
				'contact_id'   => (int) $contact_id,
				'recipient_id' => (int) $recipient_id,
				'type'         => $type,
				'link_id'      => (int) $link_id,
				'device'       => in_array( $type, array( 'open', 'click' ), true ) ? Ufmail_Util::device( $ua ) : '',
				'ua'           => in_array( $type, array( 'open', 'click' ), true ) ? $ua : '',
				'created_at'   => Ufmail_Util::now(),
			)
		);
		/**
		 * An email event was recorded: open, click, unsubscribe, bounce, complaint.
		 *
		 * @param string $type         The event type.
		 * @param int    $campaign_id  The campaign (or sequence email).
		 * @param int    $contact_id   The person.
		 * @param int    $recipient_id The recipient row.
		 * @param int    $link_id      The link, for a click.
		 */
		do_action( 'ufmail_event_recorded', (string) $type, (int) $campaign_id, (int) $contact_id, (int) $recipient_id, (int) $link_id );
	}

	private static function recipient_by_token( $token ) {
		global $wpdb;
		return preg_match( '/^[a-f0-9]{20}$/', (string) $token ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token = %s', Ufmail_Install::table( 'recipients' ), $token ) ) : null;
	}

	/** Count an open once per request and update the totals. */
	private static function register_open( $rec ) {
		global $wpdb;
		$now = Ufmail_Util::now();
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET opens = opens + 1, first_open_at = COALESCE(first_open_at, %s) WHERE id = %d', Ufmail_Install::table( 'recipients' ), $now, $rec->id ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET opens = opens + 1, last_open_at = %s WHERE id = %d', Ufmail_Install::table( 'contacts' ), $now, $rec->contact_id ) );
		self::record( 'open', $rec->campaign_id, $rec->contact_id, $rec->id );
	}

	/* -------------------------------------------------------------- dispatch */

	public static function dispatch() {
		if ( ! isset( $_GET['ufmail'] ) || is_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$action = sanitize_key( wp_unslash( $_GET['ufmail'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		switch ( $action ) {
			case 'o':
				self::open();
				break;
			case 'c':
				self::click();
				break;
			case 'u':
				self::unsubscribe_page();
				break;
			case 'p':
				self::preferences_page();
				break;
			case 'v':
				self::view_in_browser();
				break;
			case 'confirm':
				self::confirm_page();
				break;
			case 'bounce':
				self::bounce_webhook();
				break;
			case 'ses':
				Ufmail_SES::handle_sns();
				break;
			case 'embed':
				Ufmail_API::embed_page();
				break;
		}
	}

	private static function q( $key ) {
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	/* ------------------------------------------------------------------ open */

	private static function open() {
		$rec = self::recipient_by_token( self::q( 'r' ) );
		if ( $rec && 'HEAD' !== Ufmail_Util::request_method() ) {
			self::register_open( $rec );
		}
		nocache_headers();
		header( 'Content-Type: image/gif' );
		header( 'X-Robots-Tag: noindex' );
		echo pack( 'H*', '47494638396101000100800000000000ffffff21f90401000000002c000000000100010000020144003b' ); // phpcs:ignore WordPress.Security.EscapeOutput -- a fixed 1x1 transparent GIF: binary image data, nothing to escape.
		exit;
	}

	/* ----------------------------------------------------------------- click */

	private static function click() {
		global $wpdb;
		$link = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Ufmail_Install::table( 'links' ), (int) self::q( 'l' ) ) );
		if ( ! $link || ! preg_match( '#^https?://#i', $link->url ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$rec = self::recipient_by_token( self::q( 'r' ) );
		if ( $rec && (int) $rec->campaign_id === (int) $link->campaign_id ) {
			$now = Ufmail_Util::now();
			if ( ! (int) $rec->opens ) {
				self::register_open( $rec ); // A click proves it was opened.
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET clicks = clicks + 1, first_click_at = COALESCE(first_click_at, %s) WHERE id = %d', Ufmail_Install::table( 'recipients' ), $now, $rec->id ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET clicks = clicks + 1, last_click_at = %s WHERE id = %d', Ufmail_Install::table( 'contacts' ), $now, $rec->contact_id ) );
			self::record( 'click', $rec->campaign_id, $rec->contact_id, $rec->id, $link->id );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		/**
		 * Where a tracked link sends the visitor. An add-on can add to the address (campaign tags, for example). Only
		 * http and https addresses are followed.
		 *
		 * @param string      $url  The link's address.
		 * @param object      $link The link row (id, campaign_id, url).
		 * @param object|null $rec  The recipient row, when the click is from a real email.
		 */
		$to = (string) apply_filters( 'ufmail_click_url', $link->url, $link, $rec );
		$to = preg_match( '#^https?://#i', $to ) ? $to : $link->url;
		wp_redirect( $to, 302, 'UfirstMail' ); // phpcs:ignore WordPress.Security.SafeRedirect -- only URLs stored in our own links table, possibly with tags added by an add-on.
		exit;
	}

	/* ------------------------------------------------------ standalone pages */

	/** A small branded page, independent of the active theme. */
	public static function page( $title, $body_html, $status = 200 ) {
		$s = Ufmail_Settings::all();
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		$brand = sanitize_hex_color( (string) $s['brand_color'] ) ?: '#ff6b1a';
		$css = '*{box-sizing:border-box}body{margin:0;background:#f3f4f8;font:16px/1.6 -apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1e293b;display:grid;place-items:center;min-height:100vh;padding:20px}'
			. '.card{background:#fff;border:1px solid #e3e6ee;border-radius:16px;max-width:520px;width:100%;overflow:hidden;box-shadow:0 10px 30px rgba(15,23,42,.06)}.bar{height:6px;background:' . $brand . '}.in{padding:32px 34px}'
			. 'h1{font-size:22px;margin:0 0 10px}p{margin:0 0 16px;color:#475569}.btn{display:inline-block;background:' . $brand . ';color:#fff;border:0;border-radius:10px;padding:12px 22px;font-weight:700;font-size:15px;font-family:inherit;line-height:1.2;cursor:pointer;text-decoration:none}'
			. '.btn.alt{background:#fff;color:#334155;border:1px solid #cbd5e1}.row{display:flex;gap:10px;flex-wrap:wrap;margin-top:6px}label.check{display:flex;gap:10px;align-items:flex-start;margin:0 0 12px;color:#334155}.small{font-size:13px;color:#94a3b8;margin-top:22px}';
		// $brand is a checked hex colour. The stylesheet is registered and printed the WordPress way, on a page that is not part of the theme.
		wp_register_style( 'ufmail-page', false, array(), UFMAIL_VERSION );
		wp_add_inline_style( 'ufmail-page', $css );
		echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( $title ) . '</title>';
		wp_print_styles( 'ufmail-page' );
		echo '</head><body><div class="card"><div class="bar"></div><div class="in">';
		echo wp_kses( (string) $body_html, Ufmail_UI::allowed_html() );
		echo '<p class="small">' . esc_html( $s['company_name'] ) . '</p></div></div></body></html>';
		exit;
	}

	/* ----------------------------------------------------------- unsubscribe */

	private static function unsubscribe_page() {
		$contact = Ufmail_Contacts::get_by_secret( self::q( 'c' ) );
		$rec     = self::recipient_by_token( self::q( 'r' ) );
		if ( ! $contact ) {
			self::page( 'Link not valid', '<h1>' . esc_html__( 'This link is not valid', 'ufirstmail' ) . '</h1><p>' . esc_html__( 'It may be incomplete. Use the unsubscribe link from your most recent email.', 'ufirstmail' ) . '</p>', 404 );
		}
		$campaign_id = $rec ? (int) $rec->campaign_id : 0;
		$post        = 'POST' === Ufmail_Util::request_method();
		// One-click unsubscribe (RFC 8058) from mail apps posts List-Unsubscribe=One-Click.
		$one_click = $post && isset( $_POST['List-Unsubscribe'] ) && 'One-Click' === sanitize_text_field( wp_unslash( $_POST['List-Unsubscribe'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $post && ( $one_click || ! empty( $_POST['confirm_unsubscribe'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			Ufmail_Contacts::unsubscribe( $contact->id, null, $campaign_id, $rec ? $rec->id : 0 );
			if ( $one_click ) {
				status_header( 200 );
				exit;
			}
			$again = Ufmail_Util::url( 'u', array( 'c' => $contact->secret, 'r' => $rec ? $rec->token : '' ) );
			self::page(
				'Unsubscribed',
				'<h1>' . esc_html__( 'You are unsubscribed', 'ufirstmail' ) . '</h1><p>' . esc_html__( 'We have removed', 'ufirstmail' ) . ' <strong>' . esc_html( $contact->email ) . '</strong> ' . esc_html__( 'from our emails. It can take a few minutes to take effect.', 'ufirstmail' ) . '</p>'
				. '<form method="post" action="' . esc_url( $again ) . '"><p>' . esc_html__( 'Unsubscribed by mistake?', 'ufirstmail' ) . '</p><button class="btn alt" name="resubscribe" value="1">' . esc_html__( 'Subscribe me again', 'ufirstmail' ) . '</button></form>'
			);
		}
		if ( $post && ! empty( $_POST['resubscribe'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			global $wpdb;
			Ufmail_Contacts::set_status( $contact->id, 'subscribed' );
			$wpdb->update( Ufmail_Install::table( 'list_contact' ), array( 'status' => 'subscribed' ), array( 'contact_id' => (int) $contact->id, 'status' => 'unsubscribed' ) );
			Ufmail_Contacts::log_consent( $contact->id, 'resubscribed', array( 'ip' => self::ip() ) );
			self::page( 'Welcome back', '<h1>' . esc_html__( 'Welcome back', 'ufirstmail' ) . '</h1><p>' . esc_html__( 'You are subscribed again. Thanks for staying with us.', 'ufirstmail' ) . '</p>' );
		}
		if ( 'unsubscribed' === $contact->status ) {
			self::page( 'Unsubscribed', '<h1>' . esc_html__( 'You are already unsubscribed', 'ufirstmail' ) . '</h1><p><strong>' . esc_html( $contact->email ) . '</strong> ' . esc_html__( 'will not get any more emails from us.', 'ufirstmail' ) . '</p>' );
		}
		$action = Ufmail_Util::url( 'u', array( 'c' => $contact->secret, 'r' => $rec ? $rec->token : '' ) );
		$prefs  = Ufmail_Util::url( 'p', array( 'c' => $contact->secret, 'r' => $rec ? $rec->token : '' ) );
		self::page(
			'Unsubscribe',
			'<h1>' . esc_html__( 'Unsubscribe', 'ufirstmail' ) . '</h1><p>' . esc_html__( 'Stop all emails to', 'ufirstmail' ) . ' <strong>' . esc_html( $contact->email ) . '</strong>?</p>'
			. '<form method="post" action="' . esc_url( $action ) . '"><div class="row"><button class="btn" name="confirm_unsubscribe" value="1">' . esc_html__( 'Yes, unsubscribe me', 'ufirstmail' ) . '</button><a class="btn alt" href="' . esc_url( $prefs ) . '">' . esc_html__( 'Choose what I get instead', 'ufirstmail' ) . '</a></div></form>'
		);
	}

	/* ----------------------------------------------------------- preferences */

	private static function preferences_page() {
		global $wpdb;
		$contact = Ufmail_Contacts::get_by_secret( self::q( 'c' ) );
		if ( ! $contact ) {
			self::page( 'Link not valid', '<h1>' . esc_html__( 'This link is not valid', 'ufirstmail' ) . '</h1><p>' . esc_html__( 'Use the preferences link from your most recent email.', 'ufirstmail' ) . '</p>', 404 );
		}
		$lc        = Ufmail_Install::table( 'list_contact' );
		$member_of = Ufmail_Contacts::memberships( $contact->id );
		$names     = Ufmail_Lists::names( array_keys( $member_of ) );
		$action    = Ufmail_Util::url( 'p', array( 'c' => $contact->secret, 'r' => self::q( 'r' ) ) );
		$saved     = false;

		if ( 'POST' === Ufmail_Util::request_method() ) { // phpcs:ignore WordPress.Security.NonceVerification
			$keep = isset( $_POST['lists'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['lists'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
			foreach ( $member_of as $list_id => $status ) {
				if ( in_array( $list_id, $keep, true ) ) {
					if ( 'unsubscribed' === $status && 'subscribed' === $contact->status ) {
						$wpdb->update( $lc, array( 'status' => 'subscribed' ), array( 'list_id' => $list_id, 'contact_id' => (int) $contact->id ) );
					}
				} elseif ( 'unsubscribed' !== $status ) {
					$wpdb->update( $lc, array( 'status' => 'unsubscribed' ), array( 'list_id' => $list_id, 'contact_id' => (int) $contact->id ) );
				}
			}
			$member_of = Ufmail_Contacts::memberships( $contact->id );
			$saved     = true;
		}
		$boxes = '';
		foreach ( $member_of as $list_id => $status ) {
			if ( isset( $names[ $list_id ] ) ) {
				$boxes .= '<label class="check"><input type="checkbox" name="lists[]" value="' . (int) $list_id . '"' . checked( 'subscribed', $status, false ) . '> <span>' . esc_html( $names[ $list_id ] ) . '</span></label>';
			}
		}
		$unsub = Ufmail_Util::url( 'u', array( 'c' => $contact->secret, 'r' => self::q( 'r' ) ) );
		self::page(
			'Email preferences',
			'<h1>' . esc_html__( 'Email preferences', 'ufirstmail' ) . '</h1>' . ( $saved ? '<p style="color:#15803d;font-weight:700;">' . esc_html__( 'Saved.', 'ufirstmail' ) . '</p>' : '<p>' . esc_html__( 'Choose which emails you want at', 'ufirstmail' ) . ' <strong>' . esc_html( $contact->email ) . '</strong>.</p>' )
			. ( $boxes ? '<form method="post" action="' . esc_url( $action ) . '">' . $boxes . '<div class="row"><button class="btn">' . esc_html__( 'Save preferences', 'ufirstmail' ) . '</button><a class="btn alt" href="' . esc_url( $unsub ) . '">' . esc_html__( 'Unsubscribe from everything', 'ufirstmail' ) . '</a></div></form>' : '<p>' . esc_html__( 'You are not on any lists.', 'ufirstmail' ) . '</p><p><a class="btn alt" href="' . esc_url( $unsub ) . '">' . esc_html__( 'Unsubscribe from everything', 'ufirstmail' ) . '</a></p>' )
		);
	}

	/* ------------------------------------------------------- view in browser */

	private static function view_in_browser() {
		$rec = self::recipient_by_token( self::q( 'r' ) );
		if ( ! $rec ) {
			self::page( 'Not found', '<h1>' . esc_html__( 'This email is no longer available', 'ufirstmail' ) . '</h1>', 404 );
		}
		$campaign = Ufmail_Campaigns::get( $rec->campaign_id );
		$contact  = Ufmail_Contacts::get( $rec->contact_id );
		if ( ! $campaign || ! $contact ) {
			self::page( 'Not found', '<h1>' . esc_html__( 'This email is no longer available', 'ufirstmail' ) . '</h1>', 404 );
		}
		$compiled = $campaign->compiled ?: Ufmail_Merge::compile( $campaign );
		$compiled = preg_replace( '#<img[^>]*%%Ufmail_PIXEL%%[^>]*>#i', '', $compiled ); // Do not count a browser view as an open.
		$html     = Ufmail_Merge::personalize( $compiled, $campaign, $contact, $rec );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		// An email never needs scripts, so the browser is told to run none (defence in depth on top of the HTML cleaning at save time).
		header( "Content-Security-Policy: default-src 'none'; img-src * data:; style-src 'unsafe-inline'; font-src *; base-uri 'none'; form-action 'none'" );
		// The campaign's own HTML, personalised. Escaped here with the email allow-list, plus the layout's own <style> block (no script is allowed).
		$allowed          = Ufmail_Templates::allowed_html();
		$allowed['style'] = array( 'type' => true, 'media' => true );
		echo '<!doctype html>';
		echo wp_kses( (string) preg_replace( '/^\s*<!doctype[^>]*>/i', '', $html ), $allowed );
		exit;
	}

	/* ---------------------------------------------------------- confirmation */

	private static function confirm_page() {
		$ok = Ufmail_Contacts::confirm( self::q( 'c' ), self::q( 'l' ), self::q( 's' ), self::ip() );
		if ( $ok ) {
			self::page( 'Subscription confirmed', '<h1>' . esc_html__( 'You are subscribed', 'ufirstmail' ) . '</h1><p>' . esc_html__( 'Thanks for confirming. You will start getting our emails soon.', 'ufirstmail' ) . '</p><p><a class="btn alt" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the site', 'ufirstmail' ) . '</a></p>' );
		}
		self::page( 'Link not valid', '<h1>' . esc_html__( 'This confirmation link is not valid', 'ufirstmail' ) . '</h1><p>' . esc_html__( 'It may have been used already or copied incorrectly. Try signing up again.', 'ufirstmail' ) . '</p>', 400 );
	}

	/* ------------------------------------------------------- bounce webhook */

	/**
	 * Let a mail provider (or a script) tell us about bounces and complaints:
	 * POST /?ufmail=bounce&key=SECRET  with email=...&type=hard|soft|complaint
	 */
	/** A provider's own webhook: ?ufmail=bounce&provider=postmark&key=SECRET with their JSON in the body. */
	private static function provider_webhook( $format ) {
		$raw  = (string) file_get_contents( 'php://input' );
		$data = strlen( $raw ) <= 524288 ? json_decode( $raw, true ) : null;
		$n    = 0;
		foreach ( Ufmail_Providers::parse_events( $format, $data ) as $ev ) {
			$n += self::apply_bounce( $ev[0], $ev[1] ) ? 1 : 0;
		}
		status_header( 200 );
		echo wp_json_encode( array( 'ok' => true, 'applied' => $n ) );
		exit;
	}

	private static function bounce_webhook() {
		header( 'Content-Type: application/json' );
		nocache_headers();
		$key = self::q( 'key' );
		if ( 'POST' !== Ufmail_Util::request_method() || ! hash_equals( (string) Ufmail_Settings::get( 'bounce_key' ), $key ) ) {
			status_header( 403 );
			echo wp_json_encode( array( 'ok' => false ) );
			exit;
		}
		$format = self::q( 'provider' );
		if ( '' !== $format ) {
			self::provider_webhook( sanitize_key( $format ) );
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- webhook, authenticated by the secret key.
		$type  = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'hard'; // phpcs:ignore WordPress.Security.NonceVerification
		self::apply_bounce( $email, $type );
		echo wp_json_encode( array( 'ok' => true ) );
		exit;
	}

	/**
	 * Act on a bounce or complaint report for one address, from any source
	 * (the webhook, Amazon SES notifications, the REST API).
	 *
	 * @param string $email Address.
	 * @param string $type  hard | soft | complaint. Soft reports change nothing.
	 * @return bool Whether the address belongs to a contact we updated.
	 */
	public static function apply_bounce( $email, $type = 'hard' ) {
		global $wpdb;
		$email = Ufmail_Util::normalize_email( $email );
		$c     = $email ? Ufmail_Contacts::get_by_email( $email ) : null;
		if ( ! $c || 'soft' === $type ) {
			return false;
		}
		$rec = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE contact_id = %d AND status = 'sent' ORDER BY sent_at DESC LIMIT 1", Ufmail_Install::table( 'recipients' ), $c->id ) );
		if ( 'complaint' === $type ) {
			Ufmail_Contacts::set_status( $c->id, 'complained' );
			self::record( 'complaint', $rec ? $rec->campaign_id : 0, $c->id, $rec ? $rec->id : 0 );
			return true;
		}
		Ufmail_Contacts::set_status( $c->id, 'bounced' );
		self::record( 'bounce', $rec ? $rec->campaign_id : 0, $c->id, $rec ? $rec->id : 0 );
		if ( $rec ) {
			$wpdb->update( Ufmail_Install::table( 'recipients' ), array( 'bounced' => 1 ), array( 'id' => (int) $rec->id ) );
		}
		return true;
	}
}
