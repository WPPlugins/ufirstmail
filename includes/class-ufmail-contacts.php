<?php
/**
 * Contacts: the people on your lists.
 *
 * Rules that matter for deliverability and consent:
 *  - A contact who unsubscribed, bounced or complained is never quietly
 *    re-subscribed by an import or an integration. Only the person themselves
 *    (a form they filled in, or a confirmation link) can come back.
 *  - Double opt-in keeps people "pending" until they click the link we email.
 *  - Consent is logged (when, from where, which form) on the contact.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Contacts {

	const STATUSES = array( 'subscribed', 'pending', 'unsubscribed', 'bounced', 'complained', 'cleaned' );

	/** Statuses that are never emailed and never resurrected by an import. */
	const SUPPRESSED = array( 'unsubscribed', 'bounced', 'complained', 'cleaned' );

	public static function init() {
		// Nothing to hook on its own: the other classes call into this one.
	}

	/* ----------------------------------------------------------------- reads */

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Ufmail_Install::table( 'contacts' ), $id ) );
	}

	public static function get_by_email( $email ) {
		global $wpdb;
		$email = Ufmail_Util::normalize_email( $email );
		return '' === $email ? null : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', Ufmail_Install::table( 'contacts' ), $email ) );
	}

	public static function get_by_secret( $secret ) {
		global $wpdb;
		return preg_match( '/^[a-f0-9]{32}$/', (string) $secret ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE secret = %s', Ufmail_Install::table( 'contacts' ), $secret ) ) : null;
	}

	public static function full_name( $contact ) {
		return trim( $contact->first_name . ' ' . $contact->last_name );
	}

	public static function meta( $contact ) {
		$meta = $contact->meta ? json_decode( $contact->meta, true ) : array();
		return is_array( $meta ) ? $meta : array();
	}

	/** List memberships: list_id => status. */
	public static function memberships( $contact_id ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT list_id, status FROM %i WHERE contact_id = %d', Ufmail_Install::table( 'list_contact' ), $contact_id ) ) as $row ) {
			$out[ (int) $row->list_id ] = $row->status;
		}
		return $out;
	}

	/** Tag IDs on a contact. @return int[] */
	public static function tag_ids( $contact_id ) {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT tag_id FROM %i WHERE contact_id = %d', Ufmail_Install::table( 'tag_contact' ), $contact_id ) ) );
	}

	/** @return array<string,int> Counts by status plus 'all'. */
	public static function counts() {
		global $wpdb;
		$out = array_fill_keys( self::STATUSES, 0 );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) n FROM %i GROUP BY status', Ufmail_Install::table( 'contacts' ) ) ) as $row ) {
			$out[ $row->status ] = (int) $row->n;
		}
		$out['all'] = array_sum( $out );
		return $out;
	}

	/**
	 * Filtered, paged contacts for the admin list.
	 *
	 * @param array $a {s, status, list, tag, orderby, order, per_page, paged}
	 * @return array{rows:object[],total:int}
	 */
	public static function query( array $a ) {
		global $wpdb;
		$c      = Ufmail_Install::table( 'contacts' );
		$where  = array( '1=1' );
		$params = array();
		$a['s'] = isset( $a['s'] ) ? sanitize_text_field( (string) $a['s'] ) : '';
		if ( '' !== $a['s'] ) {
			$like     = '%' . $wpdb->esc_like( $a['s'] ) . '%';
			$where[]  = '(c.email LIKE %s OR c.first_name LIKE %s OR c.last_name LIKE %s)';
			$params   = array_merge( $params, array( $like, $like, $like ) );
		}
		if ( ! empty( $a['status'] ) && in_array( $a['status'], self::STATUSES, true ) ) {
			$where[]  = 'c.status = %s';
			$params[] = $a['status'];
		}
		if ( ! empty( $a['list'] ) ) {
			$where[]  = 'EXISTS (SELECT 1 FROM %i lc WHERE lc.contact_id = c.id AND lc.list_id = %d)';
			$params[] = Ufmail_Install::table( 'list_contact' );
			$params[] = (int) $a['list'];
		}
		if ( ! empty( $a['tag'] ) ) {
			$where[]  = 'EXISTS (SELECT 1 FROM %i tc WHERE tc.contact_id = c.id AND tc.tag_id = %d)';
			$params[] = Ufmail_Install::table( 'tag_contact' );
			$params[] = (int) $a['tag'];
		}
		$orderby  = in_array( $a['orderby'] ?? '', array( 'email', 'created_at', 'opens', 'clicks', 'last_open_at' ), true ) ? $a['orderby'] : 'created_at';
		$order    = 'ASC' === strtoupper( $a['order'] ?? 'DESC' ) ? 'ASC' : 'DESC';
		$per_page = max( 1, min( 200, (int) ( $a['per_page'] ?? 25 ) ) );
		$offset   = max( 0, ( (int) ( $a['paged'] ?? 1 ) - 1 ) * $per_page );
		$sql_w    = implode( ' AND ', $where );

		// $sql_w is built only from the fixed fragments above: every value in it is a %s or %d placeholder, every table a %i.
		$total_sql = 'SELECT COUNT(*) FROM %i c WHERE ' . $sql_w;
		$total     = (int) $wpdb->get_var( $wpdb->prepare( $total_sql, array_merge( array( $c ), $params ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed fragments, all values are placeholders.
		$rows_sql  = 'SELECT c.* FROM %i c WHERE ' . $sql_w . ' ORDER BY c.%i ' . $order . ', c.id DESC LIMIT %d OFFSET %d';
		$rows      = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( array( $c ), $params, array( $orderby, $per_page, $offset ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed fragments, all values are placeholders; $order is ASC or DESC only.
		return array( 'rows' => (array) $rows, 'total' => $total );
	}

	/* ---------------------------------------------------------------- writes */

	/**
	 * Add or update a contact by email.
	 *
	 * @param array $d {email, first_name, last_name, status, source, ip, user_id, lists[], tags[] (names or IDs), meta[],
	 *                  update (bool: overwrite names), resubscribe (bool: allowed to override suppression)}
	 * @return int|WP_Error Contact ID.
	 */
	public static function add( array $d ) {
		global $wpdb;
		$email = Ufmail_Util::normalize_email( $d['email'] ?? '' );
		if ( '' === $email ) {
			return new WP_Error( 'ufmail_email', __( 'That email address does not look right.', 'ufirstmail' ) );
		}
		$status = $d['status'] ?? 'subscribed';
		if ( ! in_array( $status, array( 'subscribed', 'pending' ), true ) ) {
			$status = 'subscribed';
		}
		$first  = sanitize_text_field( $d['first_name'] ?? '' );
		$last   = sanitize_text_field( $d['last_name'] ?? '' );
		$now    = Ufmail_Util::now();
		$table  = Ufmail_Install::table( 'contacts' );
		$exist  = self::get_by_email( $email );
		$new    = false;

		if ( $exist ) {
			$id     = (int) $exist->id;
			$update = array( 'updated_at' => $now );
			if ( ! empty( $d['update'] ) || '' === $exist->first_name ) {
				if ( '' !== $first ) {
					$update['first_name'] = $first;
				}
			}
			if ( ! empty( $d['update'] ) || '' === $exist->last_name ) {
				if ( '' !== $last ) {
					$update['last_name'] = $last;
				}
			}
			if ( ! empty( $d['user_id'] ) && ! $exist->user_id ) {
				$update['user_id'] = (int) $d['user_id'];
			}
			$wpdb->update( $table, $update, array( 'id' => $id ) );
			$suppressed = in_array( $exist->status, self::SUPPRESSED, true );
			if ( $suppressed && ! empty( $d['resubscribe'] ) ) {
				self::set_status( $id, $status );
			} elseif ( ! $suppressed && 'subscribed' === $status && 'pending' === $exist->status ) {
				self::set_status( $id, 'subscribed' );
			}
		} else {
			// Two requests adding the same new address at the same moment: the unique email key lets one win.
			$quiet = $wpdb->suppress_errors( true );
			$wpdb->insert(
				$table,
				array(
					'email'        => $email,
					'first_name'   => $first,
					'last_name'    => $last,
					'status'       => $status,
					'source'       => substr( sanitize_text_field( $d['source'] ?? '' ), 0, 40 ),
					'ip'           => substr( (string) ( $d['ip'] ?? '' ), 0, 45 ),
					'user_id'      => (int) ( $d['user_id'] ?? 0 ),
					'secret'       => Ufmail_Util::token( 32 ),
					'created_at'   => $now,
					'confirmed_at' => 'subscribed' === $status ? $now : null,
					'updated_at'   => $now,
				)
			);
			$id = (int) $wpdb->insert_id;
			$wpdb->suppress_errors( $quiet );
			if ( ! $id ) {
				// The other request created them first: carry on as an update of that contact (once).
				if ( empty( $d['_retry'] ) && self::get_by_email( $email ) ) {
					$d['_retry'] = true;
					return self::add( $d );
				}
				return new WP_Error( 'ufmail_db', __( 'Could not save the contact.', 'ufirstmail' ) );
			}
			$new = true;
		}

		$contact = self::get( $id );
		if ( ! empty( $d['meta'] ) && is_array( $d['meta'] ) ) {
			self::merge_meta( $id, $d['meta'] );
		}
		// A suppressed contact is not put on lists unless they came back on purpose.
		if ( ! in_array( $contact->status, self::SUPPRESSED, true ) ) {
			if ( ! empty( $d['lists'] ) ) {
				self::add_to_lists( $id, (array) $d['lists'], 'subscribed' === $contact->status ? 'subscribed' : 'pending' );
			}
			foreach ( (array) ( $d['tags'] ?? array() ) as $tag ) {
				self::add_tag( $id, $tag );
			}
		}
		if ( $new ) {
			do_action( 'ufmail_contact_created', $id );
			if ( 'subscribed' === $contact->status ) {
				do_action( 'ufmail_contact_subscribed', $id );
			}
		}
		return $id;
	}

	public static function update( $id, array $f ) {
		global $wpdb;
		$row = array( 'updated_at' => Ufmail_Util::now() );
		if ( isset( $f['first_name'] ) ) {
			$row['first_name'] = sanitize_text_field( $f['first_name'] );
		}
		if ( isset( $f['last_name'] ) ) {
			$row['last_name'] = sanitize_text_field( $f['last_name'] );
		}
		if ( isset( $f['email'] ) ) {
			$email = Ufmail_Util::normalize_email( $f['email'] );
			$taken = $email ? self::get_by_email( $email ) : null;
			if ( $email && ( ! $taken || (int) $taken->id === (int) $id ) ) {
				$row['email'] = $email;
			}
		}
		$wpdb->update( Ufmail_Install::table( 'contacts' ), $row, array( 'id' => (int) $id ) );
	}

	/** Change a contact's overall status, with the side effects that come with it. */
	public static function set_status( $id, $status ) {
		global $wpdb;
		$contact = self::get( $id );
		if ( ! $contact || ! in_array( $status, self::STATUSES, true ) || $contact->status === $status ) {
			return false;
		}
		$now = Ufmail_Util::now();
		$row = array( 'status' => $status, 'updated_at' => $now );
		if ( 'subscribed' === $status ) {
			$row['confirmed_at']    = $now;
			$row['unsubscribed_at'] = null;
		} elseif ( in_array( $status, self::SUPPRESSED, true ) ) {
			$row['unsubscribed_at'] = $now;
		}
		$wpdb->update( Ufmail_Install::table( 'contacts' ), $row, array( 'id' => (int) $id ) );
		$lc = Ufmail_Install::table( 'list_contact' );
		if ( in_array( $status, self::SUPPRESSED, true ) ) {
			$wpdb->update( $lc, array( 'status' => 'unsubscribed' ), array( 'contact_id' => (int) $id ) );
		} elseif ( 'subscribed' === $status ) {
			$pending = (array) $wpdb->get_col( $wpdb->prepare( "SELECT list_id FROM %i WHERE contact_id = %d AND status = 'pending'", $lc, $id ) );
			$wpdb->update( $lc, array( 'status' => 'subscribed' ), array( 'contact_id' => (int) $id, 'status' => 'pending' ) );
			foreach ( $pending as $list_id ) {
				do_action( 'ufmail_list_subscribed', (int) $id, (int) $list_id );
			}
		}
		do_action( 'ufmail_contact_status_changed', (int) $id, $contact->status, $status );
		if ( 'subscribed' === $status ) {
			do_action( 'ufmail_contact_subscribed', (int) $id );
		}
		return true;
	}

	/** Put a contact on lists. $status is the membership status for new rows. */
	public static function add_to_lists( $contact_id, array $list_ids, $status = 'subscribed' ) {
		global $wpdb;
		$lc  = Ufmail_Install::table( 'list_contact' );
		$now = Ufmail_Util::now();
		foreach ( array_unique( array_filter( array_map( 'intval', $list_ids ) ) ) as $list_id ) {
			$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE list_id = %d AND contact_id = %d', $lc, $list_id, $contact_id ) );
			if ( null === $existing ) {
				$wpdb->insert( $lc, array( 'list_id' => $list_id, 'contact_id' => (int) $contact_id, 'status' => $status, 'added_at' => $now ) );
				if ( 'subscribed' === $status ) {
					do_action( 'ufmail_list_subscribed', (int) $contact_id, $list_id );
				}
			} elseif ( 'pending' === $existing && 'subscribed' === $status ) {
				$wpdb->update( $lc, array( 'status' => 'subscribed' ), array( 'list_id' => $list_id, 'contact_id' => (int) $contact_id ) );
				do_action( 'ufmail_list_subscribed', (int) $contact_id, $list_id );
			}
			// Someone who left a list stays off it unless they sign up again on purpose (see resubscribe_lists).
		}
	}

	/** A person signing up again on purpose: put them back on these lists. */
	public static function resubscribe_lists( $contact_id, array $list_ids, $status ) {
		global $wpdb;
		$lc = Ufmail_Install::table( 'list_contact' );
		foreach ( array_filter( array_map( 'intval', $list_ids ) ) as $list_id ) {
			$wpdb->replace( $lc, array( 'list_id' => $list_id, 'contact_id' => (int) $contact_id, 'status' => $status, 'added_at' => Ufmail_Util::now() ) );
			if ( 'subscribed' === $status ) {
				do_action( 'ufmail_list_subscribed', (int) $contact_id, $list_id );
			}
		}
	}

	public static function remove_from_list( $contact_id, $list_id ) {
		global $wpdb;
		$wpdb->delete( Ufmail_Install::table( 'list_contact' ), array( 'list_id' => (int) $list_id, 'contact_id' => (int) $contact_id ) );
	}

	/** Add a tag (by name or ID). */
	public static function add_tag( $contact_id, $tag ) {
		global $wpdb;
		$tag_id = is_numeric( $tag ) ? (int) $tag : Ufmail_Lists::tag_ensure( $tag );
		if ( ! $tag_id ) {
			return;
		}
		$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE tag_id = %d AND contact_id = %d', Ufmail_Install::table( 'tag_contact' ), $tag_id, $contact_id ) );
		if ( ! $exists ) {
			$wpdb->insert( Ufmail_Install::table( 'tag_contact' ), array( 'tag_id' => $tag_id, 'contact_id' => (int) $contact_id, 'added_at' => Ufmail_Util::now() ) );
			do_action( 'ufmail_tag_added', (int) $contact_id, $tag_id );
		}
	}

	public static function remove_tag( $contact_id, $tag_id ) {
		global $wpdb;
		$wpdb->delete( Ufmail_Install::table( 'tag_contact' ), array( 'tag_id' => (int) $tag_id, 'contact_id' => (int) $contact_id ) );
	}

	public static function merge_meta( $id, array $values ) {
		global $wpdb;
		$contact = self::get( $id );
		if ( ! $contact ) {
			return;
		}
		$meta = self::meta( $contact );
		foreach ( $values as $k => $v ) {
			$k = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $k ) );
			if ( '' !== $k ) {
				$meta[ $k ] = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : $v;
			}
		}
		$wpdb->update( Ufmail_Install::table( 'contacts' ), array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => (int) $id ) );
	}

	/** Remember where and when someone agreed to hear from us. */
	public static function log_consent( $id, $type, array $data = array() ) {
		$contact = self::get( $id );
		if ( ! $contact ) {
			return;
		}
		$meta  = self::meta( $contact );
		$log   = (array) ( $meta['_consent'] ?? array() );
		$log[] = array_merge( array( 'type' => $type, 'at' => Ufmail_Util::now() ), $data );
		$meta['_consent'] = array_slice( $log, -20 );
		global $wpdb;
		$wpdb->update( Ufmail_Install::table( 'contacts' ), array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => (int) $id ) );
	}

	/**
	 * Unsubscribe. With no list IDs it is a full unsubscribe from everything.
	 *
	 * @param int[]|null $list_ids Lists to leave, or null for all mail.
	 */
	public static function unsubscribe( $contact_id, $list_ids = null, $campaign_id = 0, $recipient_id = 0 ) {
		global $wpdb;
		$contact = self::get( $contact_id );
		if ( ! $contact ) {
			return false;
		}
		if ( null === $list_ids ) {
			self::set_status( $contact_id, 'unsubscribed' );
		} else {
			foreach ( array_filter( array_map( 'intval', (array) $list_ids ) ) as $list_id ) {
				$wpdb->update( Ufmail_Install::table( 'list_contact' ), array( 'status' => 'unsubscribed' ), array( 'list_id' => $list_id, 'contact_id' => (int) $contact_id ) );
			}
		}
		if ( $recipient_id ) {
			$wpdb->update( Ufmail_Install::table( 'recipients' ), array( 'unsubscribed' => 1 ), array( 'id' => (int) $recipient_id ) );
		}
		Ufmail_Tracking::record( 'unsub', (int) $campaign_id, (int) $contact_id, (int) $recipient_id );
		return true;
	}

	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$ids   = array_values( $ids );
		$marks = Ufmail_Util::placeholders( $ids ); // One %d per id.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE contact_id IN ($marks)", array_merge( array( Ufmail_Install::table( 'list_contact' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE contact_id IN ($marks)", array_merge( array( Ufmail_Install::table( 'tag_contact' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE contact_id IN ($marks)", array_merge( array( Ufmail_Install::table( 'runs' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders.
		// Keep campaign statistics, drop the personal details.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET email = '', contact_id = 0 WHERE contact_id IN ($marks)", array_merge( array( Ufmail_Install::table( 'recipients' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET contact_id = 0, ua = '' WHERE contact_id IN ($marks)", array_merge( array( Ufmail_Install::table( 'events' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders.
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($marks)", array_merge( array( Ufmail_Install::table( 'contacts' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders.
		/**
		 * Contacts were deleted. Add-ons remove the personal data they keep.
		 *
		 * @param int[] $ids The contact IDs.
		 */
		do_action( 'ufmail_contacts_deleted', array_values( $ids ) );
		return $deleted;
	}

	/* ------------------------------------------------------- double opt-in */

	public static function confirm_url( $contact, array $list_ids ) {
		$ids = implode( '-', array_filter( array_map( 'intval', $list_ids ) ) );
		return Ufmail_Util::url( 'confirm', array( 'c' => $contact->secret, 'l' => $ids, 's' => Ufmail_Util::sign( 'confirm|' . $contact->secret . '|' . $ids ) ) );
	}

	/** Email the "please confirm" message. */
	public static function send_confirmation( $contact_id, array $list_ids ) {
		$contact = self::get( $contact_id );
		if ( ! $contact || in_array( $contact->status, array( 'bounced', 'complained', 'cleaned' ), true ) ) {
			return false;
		}
		$s    = Ufmail_Settings::all();
		$url  = self::confirm_url( $contact, $list_ids );
		$body = '<h2 style="margin:0 0 14px;">' . esc_html__( 'Confirm your subscription', 'ufirstmail' ) . '</h2>'
			. '<p>' . nl2br( esc_html( $s['confirm_message'] ) ) . '</p>'
			. '<p style="margin:26px 0;"><a href="' . esc_url( $url ) . '" style="background:' . esc_attr( $s['brand_color'] ) . ';color:#fff;padding:13px 26px;border-radius:8px;text-decoration:none;font-weight:700;display:inline-block;">Yes, subscribe me</a></p>'
			. '<p style="color:#64748b;font-size:13px;">' . esc_html__( 'If you did not ask for this, just ignore this email and you will not be subscribed.', 'ufirstmail' ) . '</p>';
		list( $ok ) = Ufmail_SMTP::deliver(
			array(
				'to'      => $contact->email,
				'to_name' => self::full_name( $contact ),
				'subject' => $s['confirm_subject'],
				'html'    => Ufmail_Templates::wrap_simple( $body ),
				'context' => 'system',
			)
		);
		return $ok;
	}

	/** Handle a click on the confirmation link. */
	public static function confirm( $secret, $ids, $sig, $ip = '' ) {
		if ( ! Ufmail_Util::verify( 'confirm|' . $secret . '|' . $ids, $sig ) ) {
			return false;
		}
		$contact = self::get_by_secret( $secret );
		if ( ! $contact || in_array( $contact->status, array( 'bounced', 'complained', 'cleaned' ), true ) ) {
			return false;
		}
		$list_ids = array_filter( array_map( 'intval', explode( '-', (string) $ids ) ) );
		if ( 'subscribed' !== $contact->status ) {
			self::set_status( $contact->id, 'subscribed' );
		}
		// The links they confirmed are subscribed (including a list they had left earlier).
		self::resubscribe_lists( $contact->id, $list_ids, 'subscribed' );
		self::log_consent( $contact->id, 'double-opt-in', array( 'ip' => $ip, 'lists' => array_values( $list_ids ) ) );
		return $contact->id;
	}

	/* -------------------------------------------------------- import / export */

	/** First rows of a CSV, plus its delimiter, so the importer can show a column mapper. */
	public static function peek_csv( $path, $rows = 5 ) {
		$fh = @fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return array( 'delimiter' => ',', 'rows' => array() );
		}
		$first = fgets( $fh );
		$first = false === $first ? '' : preg_replace( '/^\xEF\xBB\xBF/', '', $first );
		$delim = ',';
		$best  = -1;
		foreach ( array( ',', ';', "\t", '|' ) as $d ) {
			$n = substr_count( $first, $d );
			if ( $n > $best ) {
				$best  = $n;
				$delim = $d;
			}
		}
		rewind( $fh );
		$out = array();
		while ( count( $out ) < $rows && false !== ( $row = fgetcsv( $fh, 0, $delim, '"', '' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			if ( array( null ) === $row ) {
				continue;
			}
			if ( empty( $out ) && isset( $row[0] ) ) {
				$row[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $row[0] );
			}
			$out[] = $row;
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return array( 'delimiter' => $delim, 'rows' => $out );
	}

	/**
	 * Import a CSV.
	 *
	 * @param string $path File on disk.
	 * @param array  $o {delimiter, header (bool), map: array(column index => field), lists[], tags[], status, update (bool)}
	 *                  field is one of: email, first_name, last_name, meta:<key>, tags, ''(ignore)
	 * @return array Stats.
	 */
	public static function import_csv( $path, array $o ) {
		$stats = array( 'added' => 0, 'updated' => 0, 'invalid' => 0, 'suppressed' => 0, 'duplicates' => 0, 'rows' => 0, 'invalid_samples' => array() );
		$fh    = @fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return $stats;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions.Discouraged -- a big CSV import can run longer than the default limit.
		}
		$delim  = $o['delimiter'] ?? ',';
		$map    = (array) ( $o['map'] ?? array() );
		$status = in_array( $o['status'] ?? 'subscribed', array( 'subscribed', 'pending' ), true ) ? $o['status'] : 'subscribed';
		$seen   = array();
		$line   = 0;
		while ( false !== ( $row = fgetcsv( $fh, 0, $delim, '"', '' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			++$line;
			if ( 1 === $line && ! empty( $o['header'] ) ) {
				continue;
			}
			if ( array( null ) === $row ) {
				continue;
			}
			if ( 1 === $line && isset( $row[0] ) ) {
				$row[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $row[0] );
			}
			++$stats['rows'];
			$d = array( 'lists' => (array) ( $o['lists'] ?? array() ), 'tags' => (array) ( $o['tags'] ?? array() ), 'source' => 'import', 'status' => $status, 'update' => ! empty( $o['update'] ), 'meta' => array() );
			$extra = array();
			foreach ( $map as $index => $field ) {
				$value = isset( $row[ (int) $index ] ) ? trim( (string) $row[ (int) $index ] ) : '';
				if ( 'email' === $field || 'first_name' === $field || 'last_name' === $field ) {
					$d[ $field ] = $value;
				} elseif ( 0 === strpos( (string) $field, 'meta:' ) && '' !== $value ) {
					$d['meta'][ substr( $field, 5 ) ] = $value;
				} elseif ( 'tags' === $field && '' !== $value ) {
					$d['tags'] = array_merge( $d['tags'], array_filter( array_map( 'trim', preg_split( '/[,;|]/', $value ) ) ) );
				} elseif ( '' !== $value && '' !== (string) $field && 'tags' !== $field ) {
					$extra[ (string) $field ] = $value; // A column an add-on asked for.
				}
			}
			$email = Ufmail_Util::normalize_email( $d['email'] ?? '' );
			if ( '' === $email ) {
				++$stats['invalid'];
				if ( count( $stats['invalid_samples'] ) < 5 ) {
					$stats['invalid_samples'][] = /* translators: 1: row number, 2: the value found. */ sprintf( __( 'Row %1$d: %2$s', 'ufirstmail' ), $line, substr( (string) ( $d['email'] ?? '' ), 0, 60 ) );
				}
				continue;
			}
			if ( isset( $seen[ $email ] ) ) {
				++$stats['duplicates'];
				continue;
			}
			$seen[ $email ] = true;
			$existing       = self::get_by_email( $email );
			if ( $existing && in_array( $existing->status, self::SUPPRESSED, true ) ) {
				++$stats['suppressed']; // They opted out (or bounced): an import must not undo that.
				continue;
			}
			$result = self::add( $d );
			if ( is_wp_error( $result ) ) {
				++$stats['invalid'];
				continue;
			}
			$existing ? ++$stats['updated'] : ++$stats['added'];
			if ( $extra ) {
				/**
				 * A CSV row was imported and had columns UfirstMail does not know. Add-ons save their own values here.
				 *
				 * @param int   $contact_id The contact.
				 * @param array $extra      Mapped column key => value (sanitized).
				 */
				do_action( 'ufmail_import_extra', (int) $result, Ufmail_Util::clean_deep( $extra ) );
			}
			if ( ! $existing ) {
				self::log_consent( $result, 'import', array( 'source' => 'csv import' ) );
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $stats;
	}

	/** Stream the contacts matching the filters as CSV. */
	/** A value for a CSV cell: one that a spreadsheet would run as a formula (starts with = + - @, a tab or a return) gets a quote in front, so opening the file is safe. */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		return ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', chr( 9 ), chr( 13 ) ), true ) && ! is_numeric( $value ) ) ? "'" . $value : $value;
	}

	public static function export_csv( array $a ) {
		$a['per_page'] = 200;
		$name          = 'ufirstmail-contacts-' . gmdate( 'Y-m-d' ) . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array( 'email', 'first_name', 'last_name', 'status', 'source', 'lists', 'tags', 'opens', 'clicks', 'subscribed_at', 'created_at' ), ',', '"', '' );
		$page = 1;
		do {
			$a['paged'] = $page++;
			$res        = self::query( $a );
			foreach ( $res['rows'] as $c ) {
				$lists = array_intersect_key( Ufmail_Lists::names( array_keys( self::memberships( $c->id ) ) ), array_flip( array_keys( self::memberships( $c->id ) ) ) );
				$tags  = Ufmail_Lists::tag_names( self::tag_ids( $c->id ) );
				fputcsv( $out, array_map( array( __CLASS__, 'csv_cell' ), array( $c->email, $c->first_name, $c->last_name, $c->status, $c->source, implode( '; ', $lists ), implode( '; ', $tags ), $c->opens, $c->clicks, $c->confirmed_at, $c->created_at ) ), ',', '"', '' );
			}
		} while ( count( $res['rows'] ) === $a['per_page'] );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
