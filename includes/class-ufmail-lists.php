<?php
/**
 * Lists and tags.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Lists {

	/* ---------------------------------------------------------------- lists */

	/** All lists with their subscriber counts. @return object[] */
	public static function all() {
		global $wpdb;
		$lists = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY name ASC', Ufmail_Install::table( 'lists' ) ) );
		$counts = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT lc.list_id, lc.status, COUNT(*) n FROM %i lc JOIN %i c ON c.id = lc.contact_id GROUP BY lc.list_id, lc.status', Ufmail_Install::table( 'list_contact' ), Ufmail_Install::table( 'contacts' ) ) ) as $row ) {
			$counts[ (int) $row->list_id ][ $row->status ] = (int) $row->n;
		}
		foreach ( $lists as $list ) {
			$list->subscribed = $counts[ (int) $list->id ]['subscribed'] ?? 0;
			$list->pending    = $counts[ (int) $list->id ]['pending'] ?? 0;
			$list->unsub      = $counts[ (int) $list->id ]['unsubscribed'] ?? 0;
		}
		return $lists;
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Ufmail_Install::table( 'lists' ), $id ) );
	}

	public static function by_slug( $slug ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s', Ufmail_Install::table( 'lists' ), $slug ) );
	}

	/** Find a list by name, creating it when missing. */
	public static function ensure( $name, $description = '', $double_optin = 0 ) {
		$slug = sanitize_title( $name );
		$list = self::by_slug( $slug );
		return $list ? (int) $list->id : self::save( array( 'name' => $name, 'description' => $description, 'double_optin' => $double_optin ) );
	}

	/** Create or update. @return int List ID. */
	public static function save( array $d, $id = 0 ) {
		global $wpdb;
		$name = sanitize_text_field( $d['name'] ?? '' );
		if ( '' === $name ) {
			return 0;
		}
		$row = array(
			'name'         => $name,
			'description'  => sanitize_textarea_field( $d['description'] ?? '' ),
			'double_optin' => empty( $d['double_optin'] ) ? 0 : 1,
		);
		if ( $id ) {
			$wpdb->update( Ufmail_Install::table( 'lists' ), $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$base = sanitize_title( $name ) ?: 'list';
		$slug = $base;
		$n    = 1;
		while ( self::by_slug( $slug ) ) {
			$slug = $base . '-' . ( ++$n );
		}
		$wpdb->insert( Ufmail_Install::table( 'lists' ), array_merge( $row, array( 'slug' => $slug, 'created_at' => Ufmail_Util::now() ) ) );
		return (int) $wpdb->insert_id;
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Ufmail_Install::table( 'list_contact' ), array( 'list_id' => (int) $id ) );
		$wpdb->delete( Ufmail_Install::table( 'lists' ), array( 'id' => (int) $id ) );
	}

	/** Names for a set of list IDs: id => name. */
	public static function names( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$out = array();
		$ids   = array_values( $ids );
		$marks = Ufmail_Util::placeholders( $ids );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM %i WHERE id IN ($marks)", array_merge( array( Ufmail_Install::table( 'lists' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders, one per id.
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->id ] = $row->name;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ tags */

	public static function tags() {
		global $wpdb;
		$tags = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY name ASC', Ufmail_Install::table( 'tags' ) ) );
		$counts = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT tag_id, COUNT(*) n FROM %i GROUP BY tag_id', Ufmail_Install::table( 'tag_contact' ) ) ) as $row ) {
			$counts[ (int) $row->tag_id ] = (int) $row->n;
		}
		foreach ( $tags as $tag ) {
			$tag->contacts = $counts[ (int) $tag->id ] ?? 0;
		}
		return $tags;
	}

	public static function tag_get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Ufmail_Install::table( 'tags' ), $id ) );
	}

	/** Tag ID for a name, creating the tag if needed. */
	public static function tag_ensure( $name ) {
		global $wpdb;
		$name = trim( sanitize_text_field( $name ) );
		$slug = sanitize_title( $name );
		if ( '' === $slug ) {
			return 0;
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', Ufmail_Install::table( 'tags' ), $slug ) );
		if ( $id ) {
			return $id;
		}
		$wpdb->insert( Ufmail_Install::table( 'tags' ), array( 'name' => substr( $name, 0, 80 ), 'slug' => substr( $slug, 0, 100 ) ) );
		return (int) $wpdb->insert_id;
	}

	public static function tag_delete( $id ) {
		global $wpdb;
		$wpdb->delete( Ufmail_Install::table( 'tag_contact' ), array( 'tag_id' => (int) $id ) );
		$wpdb->delete( Ufmail_Install::table( 'tags' ), array( 'id' => (int) $id ) );
	}

	public static function tag_names( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$out = array();
		$ids   = array_values( $ids );
		$marks = Ufmail_Util::placeholders( $ids );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM %i WHERE id IN ($marks)", array_merge( array( Ufmail_Install::table( 'tags' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders, one per id.
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->id ] = $row->name;
		}
		return $out;
	}
}
