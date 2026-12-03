<?php
/**
 * Other plugins by UfirstDEV, the team behind UfirstMail.
 *
 * The list is written into this file. Nothing is fetched from the internet to show it, nothing is counted or
 * tracked, and nothing is installed unless an administrator clicks Install in WordPress's own plugin window.
 * Turn the whole thing off with: add_filter( 'ufmail_show_other_plugins', '__return_false' );
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ufmail_Family {

	/** Per-user record of tips this person closed. */
	const TIPS_META = 'ufmail_tips';

	/** True unless a site owner turned the "Other plugins" screen and tips off. */
	public static function enabled() {
		/**
		 * Show the "Other plugins" screen and the one related tip on the Forms screen.
		 *
		 * @param bool $show Default true.
		 */
		return (bool) apply_filters( 'ufmail_show_other_plugins', true );
	}

	/**
	 * The plugins, in the order shown. 'slug' is the WordPress.org slug (empty when the plugin is not on
	 * WordPress.org), 'folders' are plugin folders that count as installed, 'page' is its admin screen.
	 */
	public static function products() {
		return array(
			'acquisitionsuite' => array(
				'name'    => 'AcquisitionSuite',
				'slug'    => 'acquisitionsuite',
				'folders' => array( 'acquisitionsuite', 'acquisitionsuite-pro' ),
				'page'    => 'acquisitionsuite',
				'url'     => 'https://wordpress.org/plugins/acquisitionsuite/',
				'tagline' => __( 'Lead capture: gated downloads, forms and lead funnels.', 'ufirstmail' ),
				'text'    => __( 'Offer a download, a checklist or a quote in exchange for an email address, and build multi-step lead funnels. AcquisitionSuite can add each lead to your UfirstMail lists, respecting the marketing consent they gave.', 'ufirstmail' ),
				'works'   => __( 'Works with UfirstMail: leads arrive in your contacts marked "via AcquisitionSuite".', 'ufirstmail' ),
			),
			'synapost'         => array(
				'name'    => 'SynaPost',
				'slug'    => 'synapost',
				'folders' => array( 'synapost' ),
				'page'    => 'synapost',
				'url'     => 'https://wordpress.org/plugins/synapost/',
				'tagline' => __( 'Plan, write and schedule blog posts with AI help.', 'ufirstmail' ),
				'text'    => __( 'Plan topics, research, write and optimise posts, then approve and schedule them from your dashboard. Regular posts give your newsletter something new to share.', 'ufirstmail' ),
				'works'   => '',
			),
			'onepage-sale'     => array(
				'name'    => 'OnePage Sale',
				'slug'    => '',
				'folders' => array( 'onepage-sale-engine' ),
				'page'    => '',
				'url'     => 'https://onepagesale.app/wordpress',
				'tagline' => __( 'A one-product sales page with orders built in.', 'ufirstmail' ),
				'text'    => __( 'Turn one product into a sales page with bundle and volume discounts, order confirmations, pay on delivery and verified reviews, without WooCommerce.', 'ufirstmail' ),
				'works'   => '',
			),
		);
	}

	/** 'active', 'installed' (not active) or 'missing', with the plugin file when found. */
	public static function status( array $p ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$found = '';
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( in_array( dirname( $file ), $p['folders'], true ) ) {
				if ( is_plugin_active( $file ) ) {
					return array( 'active', $file );
				}
				$found = $found ? $found : $file;
			}
		}
		return array( $found ? 'installed' : 'missing', $found );
	}

	/** Installed (active or not)? */
	public static function installed( $key ) {
		$all = self::products();
		return isset( $all[ $key ] ) && 'missing' !== self::status( $all[ $key ] )[0];
	}

	/** WordPress's own plugin details window, where the Install button lives. */
	public static function details_url( $slug ) {
		return self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $slug ) . '&TB_iframe=true&width=772&height=600' );
	}

	/** The thickbox and script WordPress uses for its plugin details window, on the Other plugins screen only. */
	public static function assets( $hook = '' ) {
		if ( '_page_ufmail-plugins' === substr( (string) $hook, -20 ) && current_user_can( 'install_plugins' ) ) {
			add_thickbox();
			wp_enqueue_script( 'plugin-install' );
		}
	}

	/** Has this person closed the tip with this key? */
	public static function tip_closed( $key ) {
		$closed = get_user_meta( get_current_user_id(), self::TIPS_META, true );
		return is_array( $closed ) && ! empty( $closed[ $key ] );
	}

	/**
	 * One tip on the Forms list: only for people who can install plugins, only while AcquisitionSuite is not
	 * installed, and gone for good with one click.
	 */
	public static function forms_tip() {
		if ( ! self::enabled() || ! current_user_can( 'install_plugins' ) || ! current_user_can( Ufmail_Admin::cap() ) || self::tip_closed( 'acquisitionsuite' ) || self::installed( 'acquisitionsuite' ) ) {
			return;
		}
		echo '<div class="ufmail-alert ufmail-alert--tip"><span>' . esc_html__( 'Want to offer a download or a quote in exchange for an email address? AcquisitionSuite, our free lead capture plugin, does that and adds the leads to your UfirstMail lists.', 'ufirstmail' ) . ' <a href="' . esc_url( Ufmail_UI::url( 'ufmail-plugins' ) ) . '">' . esc_html__( 'Learn more', 'ufirstmail' ) . '</a></span>';
		echo wp_kses( Ufmail_UI::form_open( 'tip_close', 'style="display:inline"' ) . '<input type="hidden" name="tip" value="acquisitionsuite"><button class="ufmail-btn ufmail-btn--small ufmail-btn--ghost">' . esc_html__( 'Do not show again', 'ufirstmail' ) . '</button></form>', Ufmail_UI::allowed_html() );
		echo '</div>';
	}

	/** Remember that this person closed a tip. Only known tip keys are stored. */
	public static function close_tip( $key ) {
		if ( ! in_array( $key, array( 'acquisitionsuite' ), true ) ) {
			return;
		}
		$closed         = get_user_meta( get_current_user_id(), self::TIPS_META, true );
		$closed         = is_array( $closed ) ? $closed : array();
		$closed[ $key ] = 1;
		update_user_meta( get_current_user_id(), self::TIPS_META, $closed );
	}
}
