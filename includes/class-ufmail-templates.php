<?php
/**
 * Email layouts. A layout is the HTML shell around a campaign's content: header,
 * brand colours, footer with the address and unsubscribe links.
 *
 * Built-in layouts live here. Your own are saved in the database and must
 * contain {{content}}. Both use the brand settings (colour, logo, address).
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Templates {

	/** The four layouts UfirstMail ships: key => label. */
	public static function core() {
		return array(
			'builtin:newsletter'   => __( 'Newsletter (card on grey)', 'ufirstmail' ),
			'builtin:minimal'      => __( 'Plain (looks like a personal email)', 'ufirstmail' ),
			'builtin:announcement' => __( 'Announcement (colour banner)', 'ufirstmail' ),
			'builtin:dark'         => __( 'Dark', 'ufirstmail' ),
		);
	}

	/**
	 * Built-in layouts: UfirstMail's own, then any an add-on registers. key => label.
	 *
	 * Add-ons register layouts with the ufmail_layouts filter and give their HTML with ufmail_layout_shell. Their keys
	 * use their own prefix (for example "pro:retail"); keys starting with "builtin:" or "db:" are ignored.
	 */
	public static function builtins() {
		$out = self::core();
		/**
		 * Layouts added by an add-on: key => label.
		 *
		 * @param array $layouts Empty by default.
		 */
		foreach ( (array) apply_filters( 'ufmail_layouts', array() ) as $key => $label ) {
			$key = (string) $key;
			if ( preg_match( '/^[a-z0-9_-]+:[a-z0-9_-]+$/', $key ) && 0 !== strpos( $key, 'builtin:' ) && 0 !== strpos( $key, 'db:' ) ) {
				$out[ $key ] = sanitize_text_field( (string) $label );
			}
		}
		return $out;
	}

	/** Every layout choice: key => label (built-ins, then saved ones). */
	public static function choices() {
		$out = self::builtins();
		foreach ( self::custom_all() as $t ) {
			$out[ 'db:' . $t->id ] = /* translators: %s: layout name. */ sprintf( __( '%s (saved)', 'ufirstmail' ), $t->name );
		}
		return $out;
	}

	/* ------------------------------------------------------- saved layouts */

	public static function custom_all() {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY name ASC', Ufmail_Install::table( 'templates' ) ) );
	}

	public static function custom_get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Ufmail_Install::table( 'templates' ), $id ) );
	}

	/**
	 * Clean the HTML of a saved layout. A layout is the frame around an email, so it only needs structure, text, images,
	 * links and inline styles. Scripts, style blocks, forms, frames and other active content are removed for everyone,
	 * including users who are allowed to post unfiltered HTML. Placeholders such as {{brand_color}} are kept.
	 *
	 * @param string $html Layout HTML.
	 * @return string
	 */
	/**
	 * The HTML an email may contain: what a post may hold, plus the document tags and the table attributes
	 * email clients rely on. No scripts, forms, frames or styles blocks.
	 *
	 * @return array Tag => attributes, in the format wp_kses() expects.
	 */
	public static function allowed_html() {
		$allowed = wp_kses_allowed_html( 'post' );
		$global  = array( 'style' => true, 'class' => true, 'id' => true, 'dir' => true, 'lang' => true, 'role' => true, 'title' => true, 'align' => true, 'width' => true, 'height' => true, 'bgcolor' => true, 'valign' => true );
		foreach ( array( 'html', 'head', 'body', 'center', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'div', 'span', 'p', 'a', 'img', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $tag ) {
			$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(), $global );
		}
		$allowed['table']  = array_merge( $allowed['table'], array( 'cellpadding' => true, 'cellspacing' => true, 'border' => true, 'background' => true ) );
		$allowed['td']     = array_merge( $allowed['td'], array( 'colspan' => true, 'rowspan' => true, 'background' => true ) );
		$allowed['meta']   = array( 'charset' => true, 'name' => true, 'content' => true, 'http-equiv' => true );
		$allowed['title']  = array();
		$allowed['a']      = array_merge( $allowed['a'], array( 'href' => true, 'target' => true, 'rel' => true, 'name' => true ) );
		$allowed['img']    = array_merge( $allowed['img'], array( 'src' => true, 'alt' => true, 'border' => true ) );
		unset( $allowed['form'], $allowed['input'], $allowed['button'], $allowed['select'], $allowed['textarea'], $allowed['iframe'], $allowed['object'], $allowed['embed'], $allowed['script'], $allowed['style'], $allowed['link'], $allowed['svg'] );
		return $allowed;
	}

	public static function sanitize_html( $html ) {
		$html     = (string) $html;
		// Remove active blocks together with what is inside them, so no script or CSS text is left behind as plain text.
		$html     = (string) preg_replace( '#<(script|style|iframe|object|embed|noscript|template|form|svg)\b[^>]*>.*?</\1\s*>#is', '', $html );
		$html     = (string) preg_replace( '#<(script|style|iframe|object|embed|link|base|input|button|select|textarea)\b[^>]*/?>#i', '', $html );
		$doctype  = (bool) preg_match( '/^\s*<!doctype\s+html/i', $html );
		$holders  = array();
		$html     = preg_replace_callback(
			'/\{\{[a-z0-9_.|\- ]+\}\}/i',
			function ( $m ) use ( &$holders ) {
				$token             = 'UFMAILPH' . count( $holders ) . 'END';
				$holders[ $token ] = $m[0];
				return $token;
			},
			$html
		);
		$html = wp_kses( $html, self::allowed_html() );
		$html = strtr( $html, $holders );
		$html = preg_replace( '/^\s*<!doctype[^>]*>/i', '', $html );
		return ( $doctype ? '<!doctype html>' : '' ) . $html;
	}

	public static function custom_save( $name, $html, $id = 0 ) {
		global $wpdb;
		$name = sanitize_text_field( $name );
		if ( '' === $name || false === strpos( $html, '{{content}}' ) ) {
			return 0;
		}
		$row = array( 'name' => $name, 'html' => self::sanitize_html( $html ) );
		if ( $id ) {
			$wpdb->update( Ufmail_Install::table( 'templates' ), $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$row['created_at'] = Ufmail_Util::now();
		$wpdb->insert( Ufmail_Install::table( 'templates' ), $row );
		return (int) $wpdb->insert_id;
	}

	public static function custom_delete( $id ) {
		global $wpdb;
		$wpdb->delete( Ufmail_Install::table( 'templates' ), array( 'id' => (int) $id ) );
	}

	/* ---------------------------------------------------------------- shells */

	/** The raw shell for a layout key, with {{content}} and brand placeholders. */
	public static function shell( $key ) {
		if ( 0 === strpos( (string) $key, 'db:' ) ) {
			$t = self::custom_get( (int) substr( $key, 3 ) );
			if ( $t && false !== strpos( (string) $t->html, '{{content}}' ) ) {
				return self::sanitize_html( (string) $t->html ); // Also cleans layouts saved before scripts were refused.
			}
			$key = 'builtin:newsletter';
		}
		if ( ! isset( self::core()[ $key ] ) && isset( self::builtins()[ $key ] ) ) {
			/**
			 * The HTML of a layout an add-on registered with ufmail_layouts. It must contain {{content}} and may use the
			 * same placeholders as the built-in layouts. It comes from plugin code, like the built-in layouts, so it is
			 * used as given; a layout without {{content}} falls back to the Newsletter layout.
			 *
			 * @param string $html Empty by default.
			 * @param string $key  The layout key.
			 */
			$html = (string) apply_filters( 'ufmail_layout_shell', '', $key );
			if ( false !== strpos( $html, '{{content}}' ) ) {
				return $html;
			}
		}
		switch ( $key ) {
			case 'builtin:minimal':
				return self::minimal();
			case 'builtin:announcement':
				return self::announcement();
			case 'builtin:dark':
				return self::dark();
			default:
				return self::newsletter();
		}
	}

	/** Brand placeholders filled in; contact placeholders left for sending time. */
	public static function render( $key, $content, $preheader = '' ) {
		$s    = Ufmail_Settings::all();
		$html = str_replace( '{{content}}', (string) $content, self::shell( $key ) );
		$logo = $s['logo_url'] ? '<img src="' . esc_url( $s['logo_url'] ) . '" alt="' . esc_attr( $s['company_name'] ) . '" style="max-width:180px;height:auto;border:0;display:block;">' : '<span style="font-size:20px;font-weight:800;color:' . esc_attr( $s['brand_color'] ) . ';">' . esc_html( $s['company_name'] ) . '</span>';
		$pre  = '' !== $preheader ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">' . esc_html( $preheader ) . str_repeat( '&nbsp;&zwnj;', 40 ) . '</div>' : '';
		$map  = array(
			'{{logo_html}}'    => $logo,
			'{{preheader_html}}' => $pre,
			'{{preheader}}'    => esc_html( $preheader ),
			'{{brand_color}}'  => esc_attr( $s['brand_color'] ),
			'{{company}}'      => esc_html( $s['company_name'] ),
			'{{address}}'      => nl2br( esc_html( $s['address'] ) ),
			'{{footer_text}}'  => nl2br( esc_html( $s['footer_text'] ) ),
		);
		return strtr( $html, $map );
	}

	/** A small branded wrapper for system emails (confirmation, test). No unsubscribe footer. */
	public static function wrap_simple( $body_html ) {
		$s = Ufmail_Settings::all();
		return '<!doctype html><html><body style="margin:0;background:#f3f4f8;padding:24px 12px;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">'
			. '<table role="presentation" width="560" style="max-width:100%;background:#fff;border-radius:12px;overflow:hidden;border:1px solid #e3e6ee;" cellpadding="0" cellspacing="0">'
			. '<tr><td style="background:' . esc_attr( $s['brand_color'] ) . ';height:5px;font-size:0;line-height:0;">&nbsp;</td></tr>'
			. '<tr><td style="padding:32px 36px;color:#1e293b;font-size:16px;line-height:1.6;">' . $body_html . '</td></tr>'
			. '<tr><td style="padding:16px 36px;background:#f8fafc;color:#94a3b8;font-size:12px;border-top:1px solid #e3e6ee;">' . esc_html( $s['company_name'] ) . ( $s['address'] ? ' · ' . esc_html( str_replace( "\n", ', ', $s['address'] ) ) : '' ) . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	private static function head() {
		return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="x-apple-disable-message-reformatting"><title>{{subject}}</title>'
			. '<style>body{margin:0;padding:0;-webkit-text-size-adjust:100%;} img{max-width:100%;height:auto;border:0;} a{color:{{brand_color}};}'
			. '.ufmail-content h1{font-size:26px;line-height:1.25;margin:0 0 16px;} .ufmail-content h2{font-size:21px;line-height:1.3;margin:24px 0 12px;} .ufmail-content h3{font-size:17px;margin:20px 0 10px;}'
			. '.ufmail-content p{margin:0 0 16px;} .ufmail-content ul,.ufmail-content ol{margin:0 0 16px;padding-left:22px;} .ufmail-content blockquote{margin:0 0 16px;padding:8px 16px;border-left:4px solid {{brand_color}};color:#475569;}'
			. '.ufmail-btn{display:inline-block;background:{{brand_color}};color:#ffffff !important;padding:13px 26px;border-radius:8px;text-decoration:none;font-weight:700;}'
			. '@media only screen and (max-width:620px){.ufmail-pad{padding:24px 20px !important;}}</style></head>';
	}

	private static function footer( $color = '#94a3b8', $link = '#64748b' ) {
		return '<div style="font-size:12px;line-height:1.6;color:' . $color . ';">'
			. '<div>{{footer_text}}</div><div style="margin-top:6px;">{{company}}<br>{{address}}</div>'
			. '<div style="margin-top:10px;"><a href="{{view_in_browser_url}}" style="color:' . $link . ';">View in browser</a> &nbsp;·&nbsp; <a href="{{preferences_url}}" style="color:' . $link . ';">Email preferences</a> &nbsp;·&nbsp; <a href="{{unsubscribe_url}}" style="color:' . $link . ';">Unsubscribe</a></div></div>';
	}

	private static function newsletter() {
		return self::head() . '<body style="margin:0;background:#f3f4f8;">{{preheader_html}}'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f8;"><tr><td align="center" style="padding:28px 12px;">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:100%;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e3e6ee;">'
			. '<tr><td style="background:{{brand_color}};height:6px;font-size:0;line-height:0;">&nbsp;</td></tr>'
			. '<tr><td style="padding:26px 36px 0;" class="ufmail-pad">{{logo_html}}</td></tr>'
			. '<tr><td class="ufmail-pad" style="padding:22px 36px 32px;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:16px;line-height:1.65;color:#1e293b;"><div class="ufmail-content">{{content}}</div></td></tr>'
			. '<tr><td class="ufmail-pad" style="padding:20px 36px 28px;background:#f8fafc;border-top:1px solid #e3e6ee;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;">' . self::footer() . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	private static function minimal() {
		return self::head() . '<body style="margin:0;background:#ffffff;">{{preheader_html}}'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 16px;">'
			. '<table role="presentation" width="580" cellpadding="0" cellspacing="0" style="max-width:100%;"><tr><td class="ufmail-pad" style="font-family:Georgia,\'Times New Roman\',serif;font-size:17px;line-height:1.7;color:#1e293b;"><div class="ufmail-content">{{content}}</div>'
			. '<div style="margin-top:36px;padding-top:16px;border-top:1px solid #e5e7eb;font-family:Arial,sans-serif;">' . self::footer() . '</div></td></tr></table></td></tr></table></body></html>';
	}

	private static function announcement() {
		return self::head() . '<body style="margin:0;background:#eef0f6;">{{preheader_html}}'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef0f6;"><tr><td align="center" style="padding:0 0 28px;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{brand_color}};"><tr><td align="center" style="padding:30px 20px 34px;">{{logo_html}}</td></tr></table>'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:100%;background:#ffffff;border-radius:0 0 14px 14px;margin-top:-1px;border:1px solid #e3e6ee;border-top:0;">'
			. '<tr><td class="ufmail-pad" style="padding:34px 40px;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:16px;line-height:1.65;color:#1e293b;"><div class="ufmail-content">{{content}}</div></td></tr>'
			. '<tr><td class="ufmail-pad" style="padding:20px 40px 28px;background:#f8fafc;border-top:1px solid #e3e6ee;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;">' . self::footer() . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	private static function dark() {
		return str_replace( 'a{color:{{brand_color}};}', 'a{color:{{brand_color}};} .ufmail-content h1,.ufmail-content h2,.ufmail-content h3{color:#ffffff;} .ufmail-content blockquote{color:#cbd5e1;}', self::head() ) . '<body style="margin:0;background:#0a1128;">{{preheader_html}}'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#0a1128;"><tr><td align="center" style="padding:28px 12px;">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:100%;background:#141f45;border-radius:14px;overflow:hidden;">'
			. '<tr><td style="background:{{brand_color}};height:6px;font-size:0;line-height:0;">&nbsp;</td></tr>'
			. '<tr><td style="padding:26px 36px 0;" class="ufmail-pad">{{logo_html}}</td></tr>'
			. '<tr><td class="ufmail-pad" style="padding:22px 36px 32px;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:16px;line-height:1.65;color:#dbe3f5;"><div class="ufmail-content">{{content}}</div></td></tr>'
			. '<tr><td class="ufmail-pad" style="padding:20px 36px 28px;background:#0f1938;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;">' . self::footer( '#8b97b8', '#aab6d6' ) . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}
}
