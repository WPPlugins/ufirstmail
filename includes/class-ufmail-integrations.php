<?php
/**
 * Ways for other plugins and WordPress itself to add people: a public sync API for other plugins,
 * and import from WordPress users.
 *
 * Everything here respects opt-outs: people who unsubscribed, bounced or complained are never
 * added back, and new people can be sent a confirmation email first.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ufmail_Integrations {

	public static function init() {}

	/** The list that general signups (theme forms, API) go to. */
	public static function default_list_id() {
		$id = (int) Ufmail_Settings::get( 'default_list' );
		if ( $id && Ufmail_Lists::get( $id ) ) {
			return $id;
		}
		return Ufmail_Lists::ensure( 'Newsletter', 'People who want news and updates from us.', 1 );
	}

	/* -------------------------------------------------------- other plugins */

	/**
	 * Add or update one contact on behalf of another plugin (a membership or
	 * e-commerce plugin, for example), with the same opt-out rules as every other automatic
	 * route in:
	 *  - someone who unsubscribed, bounced or complained is never added back;
	 *  - someone who signed up but has not confirmed yet stays "pending", whatever
	 *    mode is asked for, so a sync can never skip their confirmation.
	 *
	 * @param string $email Address.
	 * @param array  $o {
	 *     @type string   $name       Full name (or first_name / last_name).
	 *     @type string   $mode       'subscribed' or 'pending' (confirmation email is sent for new contacts).
	 *     @type string   $source     Where they came from, e.g. 'my-plugin'.
	 *     @type int      $user_id    Linked WordPress user.
	 *     @type string[] $lists      List names (created when missing).
	 *     @type int[]    $list_ids   Existing list IDs.
	 *     @type string[] $tags       Tag names.
	 *     @type array    $meta       Custom fields, usable as merge tags: {{key}}.
	 *     @type string   $consent    Consent record type, e.g. 'my-plugin-sync'.
	 * }
	 * @return int Contact ID, or 0 when skipped.
	 */
	public static function sync_contact( $email, array $o = array() ) {
		$email = Ufmail_Util::normalize_email( $email );
		$mode  = $o['mode'] ?? 'pending';
		if ( '' === $email || ! in_array( $mode, array( 'subscribed', 'pending' ), true ) ) {
			return 0;
		}
		$existing = Ufmail_Contacts::get_by_email( $email );
		if ( $existing && in_array( $existing->status, Ufmail_Contacts::SUPPRESSED, true ) ) {
			return 0;
		}
		if ( $existing && 'pending' === $existing->status ) {
			$mode = 'pending';
		}
		$first = $o['first_name'] ?? '';
		$last  = $o['last_name'] ?? '';
		if ( '' === $first && ! empty( $o['name'] ) ) {
			$parts = preg_split( '/\s+/', trim( (string) $o['name'] ), 2 );
			$first = $parts[0] ?? '';
			$last  = $parts[1] ?? '';
		}
		$lists = array_map( 'intval', (array) ( $o['list_ids'] ?? array() ) );
		foreach ( (array) ( $o['lists'] ?? array() ) as $name ) {
			$lists[] = Ufmail_Lists::ensure( (string) $name, '', 0 );
		}
		$lists = array_values( array_unique( array_filter( $lists ) ) );
		$id    = Ufmail_Contacts::add(
			array(
				'email'      => $email,
				'first_name' => $first,
				'last_name'  => $last,
				'status'     => $mode,
				'source'     => $o['source'] ?? 'sync',
				'user_id'    => (int) ( $o['user_id'] ?? 0 ),
				'lists'      => $lists,
				'tags'       => (array) ( $o['tags'] ?? array() ),
				'meta'       => (array) ( $o['meta'] ?? array() ),
			)
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		if ( ! $existing ) {
			Ufmail_Contacts::log_consent( $id, $o['consent'] ?? 'sync', array( 'source' => $o['source'] ?? 'sync', 'mode' => $mode ) );
			if ( 'pending' === $mode && $lists ) {
				Ufmail_Contacts::send_confirmation( $id, $lists );
			}
		}
		do_action( 'ufmail_contact_synced', (int) $id, (string) ( $o['source'] ?? 'sync' ) );
		return (int) $id;
	}

	/**
	 * Change an existing contact (never creates one): tags, custom fields, list membership.
	 *
	 * @param array $o {tags_add[], tags_remove[], meta[], leave_lists[] (names), user_id}
	 * @return bool False when there is no such contact.
	 */
	public static function update_contact( $email, array $o = array() ) {
		$c = Ufmail_Contacts::get_by_email( Ufmail_Util::normalize_email( $email ) );
		if ( ! $c ) {
			return false;
		}
		if ( ! in_array( $c->status, Ufmail_Contacts::SUPPRESSED, true ) ) {
			foreach ( (array) ( $o['tags_add'] ?? array() ) as $tag ) {
				Ufmail_Contacts::add_tag( $c->id, $tag );
			}
		}
		foreach ( (array) ( $o['tags_remove'] ?? array() ) as $tag ) {
			$tag_id = Ufmail_Lists::tag_ensure( (string) $tag );
			$tag_id && Ufmail_Contacts::remove_tag( $c->id, $tag_id );
		}
		if ( ! empty( $o['meta'] ) ) {
			Ufmail_Contacts::merge_meta( $c->id, (array) $o['meta'] );
		}
		foreach ( (array) ( $o['leave_lists'] ?? array() ) as $name ) {
			$list = Ufmail_Lists::by_slug( sanitize_title( (string) $name ) );
			$list && Ufmail_Contacts::remove_from_list( $c->id, (int) $list->id );
		}
		return true;
	}

	/* -------------------------------------------------------- WordPress users */

	/**
	 * @param string[] $roles Roles to import (empty = all).
	 * @return array{users:int,added:int,skipped:int}
	 */
	public static function import_wp_users( array $roles, $status, array $lists, array $tags ) {
		$stats = array( 'users' => 0, 'added' => 0, 'skipped' => 0 );
		$args  = array( 'fields' => array( 'ID', 'user_email', 'display_name' ), 'number' => 5000 );
		if ( $roles ) {
			$args['role__in'] = $roles;
		}
		foreach ( get_users( $args ) as $u ) {
			++$stats['users'];
			$before = Ufmail_Contacts::get_by_email( $u->user_email );
			if ( $before && in_array( $before->status, Ufmail_Contacts::SUPPRESSED, true ) ) {
				++$stats['skipped'];
				continue;
			}
			$parts = preg_split( '/\s+/', trim( $u->display_name ), 2 );
			$id    = Ufmail_Contacts::add( array( 'email' => $u->user_email, 'first_name' => $parts[0] ?? '', 'last_name' => $parts[1] ?? '', 'status' => 'pending' === $status ? 'pending' : 'subscribed', 'source' => 'wp-user', 'user_id' => $u->ID, 'lists' => $lists, 'tags' => $tags ) );
			if ( is_wp_error( $id ) ) {
				++$stats['skipped'];
				continue;
			}
			if ( ! $before ) {
				++$stats['added'];
				Ufmail_Contacts::log_consent( $id, 'wp-user-import', array( 'source' => 'wordpress users' ) );
				if ( 'pending' === $status ) {
					Ufmail_Contacts::send_confirmation( $id, $lists );
				}
			}
		}
		return $stats;
	}
}

/**
 * For other plugins: add or update a contact, keeping every opt-out rule.
 *
 * @see Ufmail_Integrations::sync_contact()
 */
function ufmail_sync_contact( $email, array $args = array() ) {
	return Ufmail_Integrations::sync_contact( $email, $args );
}

/**
 * For other plugins: change tags, custom fields or list membership of an existing contact.
 *
 * @see Ufmail_Integrations::update_contact()
 */
function ufmail_update_contact( $email, array $args = array() ) {
	return Ufmail_Integrations::update_contact( $email, $args );
}
