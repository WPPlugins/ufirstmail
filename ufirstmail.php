<?php
/**
 * Plugin Name:       UfirstMail - Email Marketing, Newsletters & Automation
 * Plugin URI:        https://ufirstmail.ufirstdev.com/
 * Description:       Email marketing inside WordPress: SMTP or Amazon SES delivery, subscribers, lists, segments, signup forms, campaigns, sequences and tracking reports.
 * Version:           1.6.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            UfirstDEV Technologies
 * Author URI:        https://ufirstdev.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ufirstmail
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UFMAIL_VERSION', '1.6.0' );
define( 'UFMAIL_FILE', __FILE__ );
define( 'UFMAIL_DIR', plugin_dir_path( __FILE__ ) );
define( 'UFMAIL_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'util', 'install', 'settings', 'providers', 'connections', 'import-smtp', 'smtp', 'lists', 'contacts', 'segments', 'templates', 'merge', 'campaigns', 'tracking', 'sender', 'forms', 'automations', 'reports', 'integrations', 'privacy', 'ses', 'api', 'ui', 'family', 'admin' ) as $ufmail_part ) {
	require_once UFMAIL_DIR . 'includes/class-ufmail-' . $ufmail_part . '.php';
}
unset( $ufmail_part );

register_activation_hook( __FILE__, array( 'Ufmail_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Ufmail_Install', 'deactivate' ) );

add_action(
	'plugins_loaded',
	function () {
		Ufmail_Install::init();
		Ufmail_Connections::init();
		Ufmail_SMTP::init();
		Ufmail_Contacts::init();
		Ufmail_Tracking::init();
		Ufmail_Sender::init();
		Ufmail_Forms::init();
		Ufmail_Automations::init();
		Ufmail_Integrations::init();
		Ufmail_Privacy::init();
		Ufmail_API::init();
		Ufmail_Admin::init();
		/**
		 * Fires once UfirstMail is loaded. Add-ons hook here to register their own screens, settings and features.
		 */
		do_action( 'ufmail_loaded' );
	},
	5
);
