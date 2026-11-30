<?php
/**
 * Database tables, defaults, cron schedule, activation.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Install {

	const DB_VERSION        = '1.4';
	const DB_VERSION_OPTION = 'ufmail_db_version';
	const CRON_HOOK         = 'ufmail_process_queue';

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Scheduled and background emails need a one-minute check to go out on time. The job returns at once when nothing is due.
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 1 );
		add_action( 'init', array( __CLASS__, 'ensure_cron' ), 20 );
	}

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'ufmail_' . $name;
	}

	public static function cron_schedules( $schedules ) {
		// Anyone may ask for the cron schedules before translations are allowed to load, so only translate once they are.
		$display                    = ( did_action( 'init' ) || doing_action( 'init' ) ) ? __( 'Every minute (UfirstMail)', 'ufirstmail' ) : 'Every minute (UfirstMail)';
		$schedules['ufmail_minute'] = array( 'interval' => 60, 'display' => $display );
		return $schedules;
	}

	public static function ensure_cron() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 30, 'ufmail_minute', self::CRON_HOOK );
		}
	}

	public static function activate() {
		self::create_tables();
		self::seed();
		self::ensure_cron();
		update_option( 'ufmail_version', UFMAIL_VERSION, false );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::create_tables();
			self::seed();
		}
	}

	/**
	 * Collapse duplicate (campaign, contact) recipient rows to one before the unique key goes on.
	 * The kept row is the best one: sent beats queued, then the most opens and clicks, then the
	 * earliest. Events recorded against a removed row are moved to the kept one.
	 */
	private static function dedupe_recipients() {
		global $wpdb;
		$r = self::table( 'recipients' );
		if ( $r !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $r ) ) ) {
			return; // Fresh install: nothing to clean.
		}
		$has_run = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $r, 'run_id' ) );
		if ( $has_run ) {
			$groups = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT campaign_id, contact_id, run_id FROM %i GROUP BY campaign_id, contact_id, run_id HAVING COUNT(*) > 1', $r ) );
		} else {
			$groups = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT campaign_id, contact_id FROM %i GROUP BY campaign_id, contact_id HAVING COUNT(*) > 1', $r ) );
		}
		foreach ( $groups as $g ) {
			if ( $has_run ) {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE campaign_id = %d AND contact_id = %d AND run_id = %d ORDER BY (status = 'sent') DESC, (opens + clicks) DESC, id ASC", $r, $g->campaign_id, $g->contact_id, $g->run_id ) );
			} else {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE campaign_id = %d AND contact_id = %d ORDER BY (status = 'sent') DESC, (opens + clicks) DESC, id ASC", $r, $g->campaign_id, $g->contact_id ) );
			}
			$ids  = array_map( 'intval', (array) $ids );
			$keep = array_shift( $ids );
			if ( ! $keep || ! $ids ) {
				continue;
			}
			$marks = Ufmail_Util::placeholders( $ids );
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET recipient_id = %d WHERE recipient_id IN ($marks)", array_merge( array( self::table( 'events' ), $keep ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only a list of %d placeholders, one per id.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($marks)", array_merge( array( $r ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only a list of %d placeholders, one per id.
		}
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$p = $wpdb->prefix . 'ufmail_';

		dbDelta( "CREATE TABLE {$p}contacts (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(190) NOT NULL,
			first_name varchar(100) NOT NULL DEFAULT '',
			last_name varchar(100) NOT NULL DEFAULT '',
			status varchar(16) NOT NULL DEFAULT 'subscribed',
			source varchar(40) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			meta longtext NULL,
			secret char(32) NOT NULL,
			opens int(10) unsigned NOT NULL DEFAULT 0,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			last_open_at datetime NULL,
			last_click_at datetime NULL,
			created_at datetime NOT NULL,
			confirmed_at datetime NULL,
			unsubscribed_at datetime NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email (email),
			KEY status (status),
			KEY created_at (created_at)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}lists (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(120) NOT NULL,
			slug varchar(140) NOT NULL,
			description text NULL,
			double_optin tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}list_contact (
			list_id bigint(20) unsigned NOT NULL,
			contact_id bigint(20) unsigned NOT NULL,
			status varchar(12) NOT NULL DEFAULT 'subscribed',
			added_at datetime NOT NULL,
			PRIMARY KEY  (list_id,contact_id),
			KEY contact_id (contact_id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}tags (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(80) NOT NULL,
			slug varchar(100) NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}tag_contact (
			tag_id bigint(20) unsigned NOT NULL,
			contact_id bigint(20) unsigned NOT NULL,
			added_at datetime NOT NULL,
			PRIMARY KEY  (tag_id,contact_id),
			KEY contact_id (contact_id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}campaigns (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(12) NOT NULL DEFAULT 'campaign',
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			position int(10) unsigned NOT NULL DEFAULT 0,
			name varchar(190) NOT NULL DEFAULT '',
			subject varchar(300) NOT NULL DEFAULT '',
			preheader varchar(300) NOT NULL DEFAULT '',
			from_name varchar(120) NOT NULL DEFAULT '',
			from_email varchar(190) NOT NULL DEFAULT '',
			reply_to varchar(190) NOT NULL DEFAULT '',
			template varchar(40) NOT NULL DEFAULT 'builtin:newsletter',
			content longtext NULL,
			compiled longtext NULL,
			audience longtext NULL,
			status varchar(16) NOT NULL DEFAULT 'draft',
			scheduled_at datetime NULL,
			started_at datetime NULL,
			completed_at datetime NULL,
			total int(10) unsigned NOT NULL DEFAULT 0,
			sent int(10) unsigned NOT NULL DEFAULT 0,
			failed int(10) unsigned NOT NULL DEFAULT 0,
			held_back int(10) unsigned NOT NULL DEFAULT 0,
			ignore_cap tinyint(1) NOT NULL DEFAULT 0,
			follow_of bigint(20) unsigned NOT NULL DEFAULT 0,
			track_opens tinyint(1) NOT NULL DEFAULT 1,
			track_clicks tinyint(1) NOT NULL DEFAULT 1,
			meta longtext NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY type_parent (type,parent_id),
			KEY follow_of (follow_of)
		) $c;" );

		// A person can only be queued once per campaign. Older installs may hold duplicates, which would stop the unique key from being added.
		self::dedupe_recipients();

		dbDelta( "CREATE TABLE {$p}recipients (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign_id bigint(20) unsigned NOT NULL,
			contact_id bigint(20) unsigned NOT NULL,
			email varchar(190) NOT NULL,
			status varchar(12) NOT NULL DEFAULT 'queued',
			variant char(1) NOT NULL DEFAULT 'A',
			token char(20) NOT NULL,
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			error varchar(255) NOT NULL DEFAULT '',
			sent_at datetime NULL,
			opens int(10) unsigned NOT NULL DEFAULT 0,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			first_open_at datetime NULL,
			first_click_at datetime NULL,
			unsubscribed tinyint(1) NOT NULL DEFAULT 0,
			bounced tinyint(1) NOT NULL DEFAULT 0,
			run_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			UNIQUE KEY campaign_contact_run (campaign_id,contact_id,run_id),
			KEY campaign_status (campaign_id,status),
			KEY contact_id (contact_id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}events (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			contact_id bigint(20) unsigned NOT NULL DEFAULT 0,
			recipient_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(12) NOT NULL,
			link_id bigint(20) unsigned NOT NULL DEFAULT 0,
			device varchar(12) NOT NULL DEFAULT '',
			ua varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY campaign_type (campaign_id,type,created_at),
			KEY contact_id (contact_id),
			KEY type_created (type,created_at)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}links (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign_id bigint(20) unsigned NOT NULL,
			hash char(32) NOT NULL,
			url text NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY campaign_hash (campaign_id,hash)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}forms (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(150) NOT NULL,
			config longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}segments (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(150) NOT NULL,
			rules longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}automations (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(150) NOT NULL,
			trigger_type varchar(64) NOT NULL DEFAULT 'list_subscribed',
			trigger_id bigint(20) unsigned NOT NULL DEFAULT 0,
			settings longtext NULL,
			status varchar(12) NOT NULL DEFAULT 'paused',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}runs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			automation_id bigint(20) unsigned NOT NULL,
			contact_id bigint(20) unsigned NOT NULL,
			step int(10) unsigned NOT NULL DEFAULT 0,
			next_run_at datetime NULL,
			status varchar(12) NOT NULL DEFAULT 'active',
			exit_reason varchar(40) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			ref varchar(64) NOT NULL DEFAULT '',
			context longtext NULL,
			event_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY automation_contact_ref (automation_id,contact_id,ref),
			KEY due (status,next_run_at)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}log (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			to_email varchar(190) NOT NULL DEFAULT '',
			subject varchar(300) NOT NULL DEFAULT '',
			status varchar(10) NOT NULL DEFAULT 'sent',
			error text NULL,
			context varchar(16) NOT NULL DEFAULT '',
			campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY status (status),
			KEY context_created (context,created_at)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}templates (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(150) NOT NULL,
			html longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) $c;" );

		// The two older unique keys are replaced by ones that include the run, so a person can go through a sequence again.
		self::drop_index( 'recipients', 'campaign_contact' );
		self::drop_index( 'runs', 'automation_contact' );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/** Drop an index if it exists (dbDelta adds and changes, but never removes). */
	private static function drop_index( $name, $index ) {
		global $wpdb;
		$table = self::table( $name );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, $index ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX %i', $table, $index ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing one of our own old indexes.
		}
	}

	/** A first list and form so the plugin is useful the moment it is activated. */
	private static function seed() {
		global $wpdb;
		if ( get_option( 'ufmail_seeded' ) ) {
			return;
		}
		$now = Ufmail_Util::now();
		$wpdb->insert( self::table( 'lists' ), array( 'name' => 'Newsletter', 'slug' => 'newsletter', 'description' => 'People who want news and updates from us.', 'double_optin' => 1, 'created_at' => $now ) );
		$list_id = (int) $wpdb->insert_id;
		if ( $list_id ) {
			$wpdb->insert(
				self::table( 'forms' ),
				array(
					'name'       => 'Newsletter signup',
					'config'     => wp_json_encode( Ufmail_Forms::defaults( array( 'lists' => array( $list_id ) ) ) ),
					'created_at' => $now,
				)
			);
		}
		update_option( 'ufmail_seeded', 1, false );
	}
}
