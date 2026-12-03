<?php
/**
 * Shared building blocks for the admin screens: header and tabs, pills, stat
 * tiles, charts (plain SVG, no library), switches, pagination.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ufmail_UI {

	/**
	 * The HTML the admin screens are allowed to print: what a post may hold, plus the form controls and the
	 * small inline SVG used by the stat tiles, charts and empty states. Everything the helpers below build is
	 * passed through wp_kses() with this list at the moment it is echoed.
	 *
	 * @return array Tag => attributes, in the format wp_kses() expects.
	 */
	public static function allowed_html() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}
		$common  = array(
			'class'      => true,
			'id'         => true,
			'style'      => true,
			'title'      => true,
			'role'       => true,
			'hidden'     => true,
			'tabindex'   => true,
			'data-*'     => true,
			'aria-*'     => true,
		);
		$allowed = wp_kses_allowed_html( 'post' );
		$extra   = array(
			'form'     => array( 'method' => true, 'action' => true, 'enctype' => true, 'novalidate' => true, 'autocomplete' => true ),
			'input'    => array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'disabled' => true, 'readonly' => true, 'placeholder' => true, 'min' => true, 'max' => true, 'step' => true, 'maxlength' => true, 'size' => true, 'required' => true, 'autocomplete' => true, 'accept' => true, 'multiple' => true, 'for' => true, 'inputmode' => true, 'pattern' => true ),
			'select'   => array( 'name' => true, 'multiple' => true, 'disabled' => true, 'required' => true, 'size' => true ),
			'option'   => array( 'value' => true, 'selected' => true, 'disabled' => true ),
			'optgroup' => array( 'label' => true, 'disabled' => true ),
			'textarea' => array( 'name' => true, 'rows' => true, 'cols' => true, 'placeholder' => true, 'readonly' => true, 'disabled' => true, 'required' => true, 'maxlength' => true ),
			'button'   => array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true ),
			'label'    => array( 'for' => true ),
			'a'        => array( 'href' => true, 'target' => true, 'rel' => true, 'download' => true ),
			'nav'      => array( 'aria-label' => true ),
			'header'   => array(),
			'small'    => array(),
			'strong'   => array(),
			'i'        => array(),
			'code'     => array(),
			'span'     => array(),
			'div'      => array(),
			'p'        => array(),
			'h1'       => array(),
			'h2'       => array(),
			'h3'       => array(),
			'table'    => array(),
			'thead'    => array(),
			'tbody'    => array(),
			'tr'       => array(),
			'th'       => array( 'colspan' => true, 'scope' => true ),
			'td'       => array( 'colspan' => true ),
			'ul'       => array(),
			'ol'       => array(),
			'li'       => array(),
			'svg'      => array( 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'preserveaspectratio' => true, 'aria-hidden' => true, 'aria-label' => true, 'focusable' => true ),
			'g'        => array( 'fill' => true, 'stroke' => true, 'transform' => true ),
			'path'     => array( 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'transform' => true ),
			'circle'   => array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
			'rect'     => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
			'line'     => array( 'x1' => true, 'x2' => true, 'y1' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-dasharray' => true ),
			'polyline' => array( 'points' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true ),
			'text'     => array( 'x' => true, 'y' => true, 'text-anchor' => true, 'font-size' => true, 'fill' => true, 'dominant-baseline' => true ),
			'title'    => array(),
		);
		foreach ( $extra as $tag => $attrs ) {
			$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(), $attrs, $common );
		}
		return $allowed;
	}

	/** Tabs across the top: page slug => label. */
	public static function tabs() {
		$tabs = array(
			'ufmail'             => __( 'Dashboard', 'ufirstmail' ),
			'ufmail-campaigns'   => __( 'Campaigns', 'ufirstmail' ),
			'ufmail-contacts'    => __( 'Contacts', 'ufirstmail' ),
			'ufmail-lists'       => __( 'Lists & segments', 'ufirstmail' ),
			'ufmail-forms'       => __( 'Forms', 'ufirstmail' ),
			'ufmail-automations' => __( 'Sequences', 'ufirstmail' ),
			'ufmail-templates'   => __( 'Layouts', 'ufirstmail' ),
			'ufmail-logs'        => __( 'Email log', 'ufirstmail' ),
			'ufmail-settings'    => __( 'Settings', 'ufirstmail' ),
		);
		if ( Ufmail_Family::enabled() ) {
			$tabs['ufmail-plugins'] = __( 'Other plugins', 'ufirstmail' ); // A static list of plugins by the same team.
		}
		if ( ! Ufmail_Util::pro_installed() ) {
			$tabs['ufmail-gopro'] = __( 'More', 'ufirstmail' ); // A plain information page, not a locked feature.
		}
		/**
		 * The tabs across the top (and the submenu): page slug => label. Add-ons add their own screens here
		 * and draw them on the ufmail_render_page_{slug} action.
		 *
		 * @param array $tabs Slug => label.
		 */
		$tabs = (array) apply_filters( 'ufmail_admin_tabs', $tabs );
		// Other plugins, then the Pro tab (or the page about Pro), always come last, after anything an add-on adds.
		foreach ( array( 'ufmail-plugins', 'ufmail-gopro', 'ufmail-pro' ) as $last ) {
			if ( isset( $tabs[ $last ] ) ) {
				$label = $tabs[ $last ];
				unset( $tabs[ $last ] );
				$tabs[ $last ] = $label;
			}
		}
		return $tabs;
	}

	/**
	 * The tabs shown in the branded header: the few that matter most, plus the screen you are on, plus "More".
	 * The side menu keeps the full list (see tabs()).
	 *
	 * @param string $current The current page slug.
	 * @return array Slug => label.
	 */
	public static function header_tabs( $current = '' ) {
		/**
		 * The screens always shown across the top of UfirstMail (page slugs). The rest stay in the side menu.
		 *
		 * @param string[] $slugs Page slugs.
		 */
		$main = (array) apply_filters( 'ufmail_header_tabs', array( 'ufmail', 'ufmail-campaigns', 'ufmail-contacts', 'ufmail-automations', 'ufmail-insights', 'ufmail-settings' ) );
		$out  = array();
		foreach ( self::tabs() as $slug => $label ) {
			if ( in_array( $slug, $main, true ) || $slug === $current || in_array( $slug, array( 'ufmail-gopro', 'ufmail-pro' ), true ) ) {
				$out[ $slug ] = $label;
			}
		}
		return $out;
	}

	public static function url( $page = 'ufmail', array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * One quiet, dismissible hint about Pro. Only on the UfirstMail dashboard, only for people who can manage
	 * email, only once a campaign has gone out, never when Pro is installed, and gone for good with one click.
	 */
	public static function pro_hint() {
		if ( Ufmail_Util::pro_installed() || ! current_user_can( Ufmail_Admin::cap() ) ) {
			return;
		}
		$pref = get_user_meta( get_current_user_id(), 'ufmail_promo', true );
		if ( is_array( $pref ) && ( ! empty( $pref['hidden'] ) || ( ! empty( $pref['until'] ) && (int) $pref['until'] > time() ) ) ) {
			return;
		}
		if ( empty( Ufmail_Campaigns::counts()['sent'] ) ) {
			return;
		}
		echo '<div class="ufmail-alert"><span>' . esc_html__( 'Want A/B subject tests, smart follow-ups and behaviour segments?', 'ufirstmail' ) . ' <a href="' . esc_url( self::url( 'ufmail-gopro' ) ) . '">' . esc_html__( 'See what Pro adds', 'ufirstmail' ) . '</a></span>';
		echo '<span style="display:inline-flex;gap:6px;">';
		echo wp_kses( self::form_open( 'promo', 'style="display:inline"' ) . '<button class="ufmail-btn ufmail-btn--small ufmail-btn--ghost" name="do" value="snooze">' . esc_html__( 'Not now', 'ufirstmail' ) . '</button></form>', self::allowed_html() );
		echo wp_kses( self::form_open( 'promo', 'style="display:inline"' ) . '<button class="ufmail-btn ufmail-btn--small ufmail-btn--ghost" name="do" value="hide">' . esc_html__( 'Do not show again', 'ufirstmail' ) . '</button></form>', self::allowed_html() );
		echo '</span></div>';
	}

	public static function logo() {
		return '<svg viewBox="0 0 100 100" width="40" height="40" aria-hidden="true"><rect width="100" height="100" rx="22" fill="#ff6b1a"/><path d="M30 26V54a20 20 0 0 0 40 0V26" fill="none" stroke="#fff" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/><path d="M30 26L50 42L70 26" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/** Branded header band with the tab bar. $actions is trusted HTML. */
	public static function header( $title, $sub = '', $actions = '' ) {
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'ufmail'; // phpcs:ignore WordPress.Security.NonceVerification
		$notice  = get_option( 'ufmail_notice' );
		// WordPress moves admin notices to just after .wp-header-end. Placing it before the branded header keeps
		// notices from any plugin above UfirstMail's header instead of inside the page. Nothing is hidden.
		echo '<hr class="wp-header-end">';
		echo wp_kses( '<header class="ufmail-head"><div class="ufmail-head__top"><div class="ufmail-head__brand">' . self::logo() . '<div><span class="ufmail-eyebrow">UfirstMail</span><h1>' . esc_html( $title ) . '</h1>' . ( $sub ? '<p>' . esc_html( $sub ) . '</p>' : '' ) . '</div></div>', self::allowed_html() );
		echo '<div class="ufmail-head__actions">' . wp_kses( $actions, self::allowed_html() ) . '</div></div>';
		echo '<nav class="ufmail-tabs" aria-label="' . esc_attr__( 'UfirstMail sections', 'ufirstmail' ) . '">';
		foreach ( self::header_tabs( $current ) as $slug => $label ) {
			$active = ( $slug === $current );
			$more   = in_array( $slug, array( 'ufmail-gopro', 'ufmail-pro' ), true );
			echo '<a href="' . esc_url( self::url( $slug ) ) . '" class="' . esc_attr( trim( ( $active ? 'is-active ' : '' ) . ( $more ? 'is-more' : '' ) ) ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav></header>';
		echo '<div class="ufmail-wrap-in">';
		if ( ! empty( $notice['text'] ) ) {
			echo '<div class="ufmail-alert ufmail-alert--' . esc_attr( $notice['type'] ?? 'info' ) . '"><span>' . esc_html( $notice['text'] ) . '</span><a class="ufmail-alert__x" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ufmail_dismiss_notice' ), 'ufmail_dismiss_notice' ) ) . '">' . esc_html__( 'Dismiss', 'ufirstmail' ) . '</a></div>';
		}
		if ( ! empty( $_GET['ufmail_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="ufmail-toast">' . esc_html( sanitize_text_field( wp_unslash( $_GET['ufmail_done'] ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( ! empty( $_GET['ufmail_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="ufmail-alert ufmail-alert--error"><span>' . esc_html( sanitize_text_field( wp_unslash( $_GET['ufmail_error'] ) ) ) . '</span></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
	}

	public static function footer() {
		/* translators: 1: plugin version, 2: link to the UfirstDEV Technologies website. */
		$credit = sprintf( __( 'UfirstMail %1$s · made by %2$s', 'ufirstmail' ), UFMAIL_VERSION, '<a href="https://ufirstdev.com/" target="_blank" rel="noopener">UfirstDEV Technologies</a>' );
		echo '<p class="ufmail-foot">' . wp_kses( $credit, array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ) . '</p></div>';
	}

	/* --------------------------------------------------------------- pieces */

	public static function pill( $label, $type = '' ) {
		return '<span class="ufmail-pill' . ( $type ? ' ufmail-pill--' . esc_attr( $type ) : '' ) . '">' . esc_html( $label ) . '</span>';
	}

	public static function status_pill( $status ) {
		$map = array(
			'subscribed' => 'ok', 'pending' => 'warn', 'unsubscribed' => 'muted', 'bounced' => 'bad', 'complained' => 'bad', 'cleaned' => 'muted',
			'draft' => 'muted', 'scheduled' => 'info', 'sending' => 'live', 'paused' => 'warn', 'sent' => 'ok', 'cancelled' => 'muted',
			'active' => 'ok', 'failed' => 'bad', 'queued' => 'info', 'skipped' => 'muted', 'completed' => 'ok',
		);
		return self::pill( ucfirst( $status ), $map[ $status ] ?? '' );
	}

	/** A stat tile. $accent is a CSS colour. */
	public static function tile( $label, $value, $sub = '', $accent = '#ff6b1a', $href = '' ) {
		$tag  = $href ? 'a' : 'div';
		$attr = $href ? ' href="' . esc_url( $href ) . '"' : '';
		return '<' . $tag . $attr . ' class="ufmail-tile"><span class="ufmail-tile__bar" style="background:' . esc_attr( $accent ) . '"></span><strong>' . esc_html( (string) $value ) . '</strong><span class="ufmail-tile__label">' . esc_html( $label ) . '</span>' . ( '' !== $sub ? '<small>' . esc_html( $sub ) . '</small>' : '' ) . '</' . $tag . '>';
	}

	public static function empty_state( $title, $text, $action = '' ) {
		return '<div class="ufmail-empty"><svg viewBox="0 0 64 64" width="56" height="56" aria-hidden="true"><circle cx="32" cy="32" r="30" fill="#fff3ea"/><rect x="14" y="20" width="36" height="26" rx="4" fill="#fff" stroke="#ff6b1a" stroke-width="2.5"/><path d="m16 23 16 12 16-12" fill="none" stroke="#ff6b1a" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg><h3>' . esc_html( $title ) . '</h3><p>' . esc_html( $text ) . '</p>' . $action . '</div>';
	}

	public static function switch_field( $name, $checked, $label, $help = '', $value = '1' ) {
		return '<label class="ufmail-switch"><input type="hidden" name="' . esc_attr( $name ) . '" value="0"><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( (bool) $checked, true, false ) . '><span class="ufmail-switch__track"><i></i></span><span class="ufmail-switch__text"><strong>' . esc_html( $label ) . '</strong>' . ( $help ? '<small>' . esc_html( $help ) . '</small>' : '' ) . '</span></label>';
	}

	public static function pagination( $total, $per_page, $paged, array $args = array(), $page = 'ufmail-contacts' ) {
		$pages = (int) ceil( $total / max( 1, $per_page ) );
		if ( $pages < 2 ) {
			return '';
		}
		$out = '<nav class="ufmail-pager" aria-label="' . esc_attr__( 'Pages', 'ufirstmail' ) . '"><span>' . esc_html( /* translators: %s: number of items. */ sprintf( _n( '%s item', '%s items', (int) $total, 'ufirstmail' ), number_format_i18n( $total ) ) ) . '</span>';
		$link = function ( $n, $label, $current = false, $disabled = false ) use ( $args, $page ) {
			if ( $disabled ) {
				return '<span class="is-disabled">' . esc_html( $label ) . '</span>';
			}
			return '<a href="' . esc_url( self::url( $page, array_merge( $args, array( 'paged' => $n ) ) ) ) . '"' . ( $current ? ' class="is-current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		};
		$out .= $link( max( 1, $paged - 1 ), __( '← Prev', 'ufirstmail' ), false, $paged <= 1 );
		$start = max( 1, $paged - 2 );
		$end   = min( $pages, $paged + 2 );
		for ( $i = $start; $i <= $end; $i++ ) {
			$out .= $link( $i, (string) $i, $i === $paged );
		}
		$out .= $link( min( $pages, $paged + 1 ), __( 'Next →', 'ufirstmail' ), false, $paged >= $pages );
		return $out . '</nav>';
	}

	/* --------------------------------------------------------------- charts */

	/**
	 * Grouped bar chart as inline SVG.
	 *
	 * @param string[]               $labels  One per category.
	 * @param array<string,int[]>    $series  name => values (same length as labels).
	 * @param array<string,string>   $colors  name => colour.
	 */
	public static function bars( array $labels, array $series, array $colors, $height = 190, $label = 'Chart' ) {
		$n = count( $labels );
		if ( ! $n || ! $series ) {
			return '';
		}
		$w   = 640;
		$pad = array( 'l' => 34, 'r' => 8, 't' => 10, 'b' => 26 );
		$max = 1;
		foreach ( $series as $vals ) {
			$max = max( $max, max( $vals ?: array( 0 ) ) );
		}
		// Round the top of the scale to something tidy.
		$step = max( 1, (int) pow( 10, floor( log10( $max ) ) ) );
		$top  = (int) ( ceil( $max / $step ) * $step );
		$ph   = $height - $pad['t'] - $pad['b'];
		$pw   = $w - $pad['l'] - $pad['r'];
		$slot = $pw / $n;
		$cnt  = count( $series );
		$bw   = max( 2, min( 22, ( $slot * 0.72 ) / $cnt ) );
		$svg  = '<svg class="ufmail-chart" viewBox="0 0 ' . $w . ' ' . $height . '" role="img" aria-label="' . esc_attr( $label ) . '" preserveAspectRatio="none">';
		for ( $g = 0; $g <= 4; $g++ ) {
			$y    = $pad['t'] + $ph - ( $ph * $g / 4 );
			$svg .= '<line x1="' . $pad['l'] . '" x2="' . ( $w - $pad['r'] ) . '" y1="' . round( $y, 1 ) . '" y2="' . round( $y, 1 ) . '" stroke="#e5e8ef" stroke-width="1"/>';
			$svg .= '<text x="' . ( $pad['l'] - 6 ) . '" y="' . round( $y + 3.5, 1 ) . '" text-anchor="end" font-size="10" fill="#8a94a8">' . esc_html( number_format_i18n( $top * $g / 4 ) ) . '</text>';
		}
		$every = max( 1, (int) ceil( $n / 8 ) );
		$si    = 0;
		foreach ( $series as $name => $vals ) {
			foreach ( array_values( $vals ) as $i => $v ) {
				$h    = $top > 0 ? ( $ph * $v / $top ) : 0;
				$x    = $pad['l'] + $slot * $i + ( $slot - $bw * $cnt ) / 2 + $bw * $si;
				$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pad['t'] + $ph - $h, 1 ) . '" width="' . round( $bw - 1, 1 ) . '" height="' . round( $h, 1 ) . '" rx="2" fill="' . esc_attr( $colors[ $name ] ?? '#ff6b1a' ) . '"><title>' . esc_html( $labels[ $i ] . ': ' . $v . ' ' . $name ) . '</title></rect>';
			}
			++$si;
		}
		foreach ( $labels as $i => $l ) {
			if ( 0 === $i % $every ) {
				$svg .= '<text x="' . round( $pad['l'] + $slot * $i + $slot / 2, 1 ) . '" y="' . ( $height - 8 ) . '" text-anchor="middle" font-size="10" fill="#8a94a8">' . esc_html( $l ) . '</text>';
			}
		}
		$legend = '<div class="ufmail-legend">';
		foreach ( $series as $name => $vals ) {
			$legend .= '<span><i style="background:' . esc_attr( $colors[ $name ] ?? '#ff6b1a' ) . '"></i>' . esc_html( ucfirst( $name ) ) . '</span>';
		}
		return '<div class="ufmail-chartwrap">' . $legend . '</div>' . $svg . '</svg>';
	}

	/** Horizontal bar for a share (0-100). */
	public static function meter( $pct, $color = '#ff6b1a' ) {
		return '<span class="ufmail-meter" role="img" aria-label="' . esc_attr( /* translators: %d: percentage. */ sprintf( __( '%d percent', 'ufirstmail' ), round( $pct ) ) ) . '"><i style="width:' . max( 0, min( 100, (float) $pct ) ) . '%;background:' . esc_attr( $color ) . '"></i></span>';
	}

	/** Opening <form> tag posting to admin-post.php with the nonce and action fields. */
	public static function form_open( $action, $attrs = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $attrs . '><input type="hidden" name="action" value="ufmail_' . esc_attr( $action ) . '">' . wp_nonce_field( 'ufmail_' . $action, '_wpnonce', true, false );
	}

	/** A <select> from id => label pairs. */
	public static function select( $name, array $options, $selected = '', $attrs = '' ) {
		$out = '<select name="' . esc_attr( $name ) . '" ' . $attrs . '>';
		foreach ( $options as $value => $label ) {
			$out .= '<option value="' . esc_attr( $value ) . '"' . selected( (string) $selected, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $out . '</select>';
	}

	/** The value control for one rule. */
	private static function rule_value( $kind, $name, $value, array $choices ) {
		if ( isset( $choices[ $kind ] ) ) {
			$out   = '<select name="' . esc_attr( $name ) . '" class="rule-value">';
			$known = array_map( 'strval', array_column( $choices[ $kind ], 0 ) );
			if ( '' !== (string) $value && ! in_array( (string) $value, $known, true ) ) {
				$out .= '<option value="' . esc_attr( $value ) . '" selected>' . esc_html( 'campaign_link' === $kind ? __( 'Selected links (', 'ufirstmail' ) . count( array_filter( explode( ',', (string) substr( strstr( (string) $value, ':' ), 1 ) ) ) ) . ')' : __( 'Current choice', 'ufirstmail' ) ) . '</option>';
			}
			foreach ( $choices[ $kind ] as $c ) {
				$out .= '<option value="' . esc_attr( $c[0] ) . '"' . selected( (string) $value, (string) $c[0], false ) . '>' . esc_html( $c[1] ) . '</option>';
			}
			return $out . '</select>';
		}
		if ( 'days' === $kind ) {
			return '<input type="number" min="1" max="3650" class="rule-value" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ?: 30 ) . '" style="width:90px"> days';
		}
		if ( 'date' === $kind ) {
			return '<input type="date" class="rule-value" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		return '<input type="text" class="rule-value" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr__( 'value', 'ufirstmail' ) . '">';
	}

	/**
	 * The "match all/any of these conditions" builder. New rows are added by admin.js;
	 * rows already saved are drawn here.
	 */
	public static function rules_builder( $prefix, $rules ) {
		$rules   = Ufmail_Segments::clean_rules( $rules );
		$types   = Ufmail_Segments::condition_types();
		$choices = Ufmail_Admin::choices();
		$out     = '<div class="ufmail-rules" data-prefix="' . esc_attr( $prefix ) . '"><p style="margin:0 0 10px;">' . esc_html__( 'Match', 'ufirstmail' ) . ' <select name="' . esc_attr( $prefix ) . '[match]"><option value="all"' . selected( $rules['match'], 'all', false ) . '>' . esc_html__( 'all', 'ufirstmail' ) . '</option><option value="any"' . selected( $rules['match'], 'any', false ) . '>' . esc_html__( 'any', 'ufirstmail' ) . '</option></select> ' . esc_html__( 'of these conditions:', 'ufirstmail' ) . '</p><div class="rules-list">';
		foreach ( $rules['conditions'] as $i => $c ) {
		if ( ! isset( $types[ $c['type'] ] ) ) {
			// A rule the builder cannot show (it comes from an add-on that is off, or from a follow-up). Keep it, so saving does not lose it.
			$field = esc_attr( $prefix ) . '[conditions][' . (int) $i . ']';
			$out  .= '<div class="rule rule--locked"><input type="hidden" name="' . $field . '[type]" value="' . esc_attr( $c['type'] ) . '"><input type="hidden" name="' . $field . '[op]" value="' . esc_attr( $c['op'] ) . '"><input type="hidden" name="' . $field . '[value]" value="' . esc_attr( $c['value'] ) . '"><span class="ufmail-muted" style="flex:1">' . esc_html( Ufmail_Segments::describe( $c ) ) . '</span><button type="button" class="ufmail-btn ufmail-btn--small rule__x" data-remove-rule>' . esc_html__( 'Remove', 'ufirstmail' ) . '</button></div>';
			continue;
		}
			$t     = $types[ $c['type'] ];
			$out  .= '<div class="rule"><select class="rule-type" name="' . esc_attr( $prefix ) . '[conditions][' . (int) $i . '][type]">';
			foreach ( $types as $key => $tt ) {
				$out .= '<option value="' . esc_attr( $key ) . '"' . selected( $c['type'], $key, false ) . '>' . esc_html( $tt[0] ) . '</option>';
			}
			$out .= '</select><select class="rule-op" name="' . esc_attr( $prefix ) . '[conditions][' . (int) $i . '][op]">';
			foreach ( $t[2] as $op => $label ) {
				$out .= '<option value="' . esc_attr( $op ) . '"' . selected( $c['op'], $op, false ) . '>' . esc_html( $label ) . '</option>';
			}
			$out .= '</select><span class="rule-value-wrap">' . self::rule_value( $t[1], $prefix . '[conditions][' . (int) $i . '][value]', $c['value'], $choices ) . '</span><button type="button" class="ufmail-btn ufmail-btn--small rule__x" data-remove-rule>' . esc_html__( 'Remove', 'ufirstmail' ) . '</button></div>';
		}
		return $out . '</div><button type="button" class="ufmail-btn ufmail-btn--small" data-add-rule>' . esc_html__( '+ Add a condition', 'ufirstmail' ) . '</button></div>';
	}

	public static function nonce_fields( $action, $name = '_wpnonce' ) {
		return wp_nonce_field( $action, $name, true, false );
	}
}
