<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Your subscribers, campaigns and reports are kept unless "Delete all data
 * when the plugin is deleted" is ticked in Settings → Advanced.
 *
 * @package UfirstMail
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$ufmail_settings = get_option( 'ufmail_settings' );
wp_clear_scheduled_hook( 'ufmail_process_queue' );
delete_metadata( 'user', 0, 'ufmail_promo', '', true );
delete_metadata( 'user', 0, 'ufmail_tips', '', true );
if ( empty( $ufmail_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$ufmail_tables = array( 'contacts', 'lists', 'list_contact', 'tags', 'tag_contact', 'campaigns', 'recipients', 'events', 'links', 'forms', 'segments', 'automations', 'runs', 'log', 'templates' );
foreach ( $ufmail_tables as $ufmail_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ufmail_' . $ufmail_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing our own tables on request.
}

foreach ( array( 'ufmail_settings', 'ufmail_version', 'ufmail_db_version', 'ufmail_seeded', 'ufmail_notice', 'ufmail_last_run', 'ufmail_api_keys', 'ufmail_connections', 'ufmail_ses_last' ) as $ufmail_option ) {
	delete_option( $ufmail_option );
}

// Leftover locks and rate-limit counters.
$ufmail_like = array(
	$wpdb->esc_like( 'ufmail_starting_' ) . '%',
	$wpdb->esc_like( '_transient_ufmail_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_ufmail_' ) . '%',
);
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $ufmail_like[0], $ufmail_like[1], $ufmail_like[2] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing our own leftovers on uninstall.

// Uploaded import files.
$ufmail_upload = wp_upload_dir();
$ufmail_dir    = trailingslashit( $ufmail_upload['basedir'] ) . 'ufirstmail';
if ( is_dir( $ufmail_dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();
	global $wp_filesystem;
	if ( $wp_filesystem ) {
		$wp_filesystem->delete( $ufmail_dir, true );
	}
}
