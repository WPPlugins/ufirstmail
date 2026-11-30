<?php
/**
 * Audiences and segments.
 *
 * An audience is who a campaign goes to:
 *   lists          people on ANY of these lists (empty = everyone subscribed)
 *   tags           narrowed to people with ANY of these tags
 *   segment_id     narrowed to a saved segment
 *   rules          narrowed to ad-hoc rules (same shape as a segment)
 *   exclude_lists / exclude_tags   removed afterwards
 * Only people with status "subscribed" are ever included.
 *
 * Rules: { "match": "all"|"any", "conditions": [ { "type": ..., "op": ..., "value": ... } ] }
 * Behaviour-based conditions (opened, clicked, ...) come from UfirstMail Pro through the condition filters.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Segments {

	/** Condition types the rule builder offers: type => array( label, kind of value, ops ). */
	public static function condition_types() {
		$types = array(
			'list'              => array( __( 'On list', 'ufirstmail' ), 'list', array( 'is' => __( 'is on', 'ufirstmail' ), 'not' => __( 'is not on', 'ufirstmail' ) ) ),
			'tag'               => array( __( 'Has tag', 'ufirstmail' ), 'tag', array( 'is' => 'has', 'not' => __( 'does not have', 'ufirstmail' ) ) ),
			'status'            => array( __( 'Status', 'ufirstmail' ), 'status', array( 'is' => 'is' ) ),
			'source'            => array( __( 'Signed up via', 'ufirstmail' ), 'text', array( 'is' => 'is', 'not' => __( 'is not', 'ufirstmail' ) ) ),
			'email_domain'      => array( __( 'Email domain', 'ufirstmail' ), 'text', array( 'is' => 'is', 'not' => __( 'is not', 'ufirstmail' ) ) ),
			'created'           => array( __( 'Joined', 'ufirstmail' ), 'date', array( 'after' => 'after', 'before' => 'before' ) ),
		);
		/**
		 * The conditions the rule builder offers: type => array( label, kind of value, ops ).
		 * Add-ons add their own, and decide them on ufmail_segment_condition_sql (and may add pickers with ufmail_admin_choices).
		 *
		 * @param array $types The conditions.
		 */
		return (array) apply_filters( 'ufmail_segment_condition_types', $types );
	}

	/**
	 * Conditions the engine understands but the rule builder does not offer. UfirstMail's own "resend to people
	 * who did not open" uses them. (They are listed in the builder only when an add-on adds them to condition_types.)
	 */
	public static function internal_types() {
		return array(
			'campaign_opened' => array( __( 'Opened campaign', 'ufirstmail' ), 'campaign', array( 'is' => 'opened', 'not' => __( 'did not open', 'ufirstmail' ) ) ),
			'campaign_sent'   => array( __( 'Was sent campaign', 'ufirstmail' ), 'campaign', array( 'is' => __( 'was sent', 'ufirstmail' ), 'not' => __( 'was not sent', 'ufirstmail' ) ) ),
		);
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Ufmail_Install::table( 'segments' ), $id ) );
	}

	public static function all() {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY name ASC', Ufmail_Install::table( 'segments' ) ) );
	}

	public static function save( $name, $rules, $id = 0 ) {
		global $wpdb;
		$row = array( 'name' => sanitize_text_field( $name ), 'rules' => wp_json_encode( self::clean_rules( $rules ) ) );
		if ( '' === $row['name'] ) {
			return 0;
		}
		if ( $id ) {
			$wpdb->update( Ufmail_Install::table( 'segments' ), $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$row['created_at'] = Ufmail_Util::now();
		$wpdb->insert( Ufmail_Install::table( 'segments' ), $row );
		return (int) $wpdb->insert_id;
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Ufmail_Install::table( 'segments' ), array( 'id' => (int) $id ) );
	}

	public static function rules_of( $segment ) {
		$rules = $segment && $segment->rules ? json_decode( $segment->rules, true ) : array();
		return self::clean_rules( $rules );
	}

	/**
	 * Keep only well-formed conditions. A condition of a type that is not available right now (an add-on that is
	 * switched off) is kept as it is, so that nothing is lost, and it matches nobody (see condition_sql).
	 */
	public static function clean_rules( $rules ) {
		$rules = is_array( $rules ) ? $rules : array();
		$types = self::condition_types() + self::internal_types();
		$out   = array( 'match' => ( $rules['match'] ?? 'all' ) === 'any' ? 'any' : 'all', 'conditions' => array() );
		foreach ( (array) ( $rules['conditions'] ?? array() ) as $c ) {
			$type = sanitize_key( (string) ( $c['type'] ?? '' ) );
			$v    = $c['value'] ?? '';
			if ( '' === $type || '' === trim( (string) $v ) ) {
				continue;
			}
			if ( isset( $types[ $type ] ) ) {
				$op = array_key_exists( $c['op'] ?? '', $types[ $type ][2] ) ? $c['op'] : array_key_first( $types[ $type ][2] );
			} else {
				$op = sanitize_key( (string) ( $c['op'] ?? '' ) );
			}
			$out['conditions'][] = array( 'type' => $type, 'op' => $op, 'value' => sanitize_text_field( (string) $v ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------- SQL */

	/** SQL for one condition on contacts aliased "c". Appends to $params. */
	private static function condition_sql( array $c, array &$params ) {
		global $wpdb;
		$not   = ( 'not' === $c['op'] );
		$v     = $c['value'];
		$days  = max( 1, (int) $v );

		switch ( $c['type'] ) {
			case 'list':
				$params[] = Ufmail_Install::table( 'list_contact' );
				$params[] = (int) $v;
				return ( $not ? 'NOT ' : '' ) . "EXISTS (SELECT 1 FROM %i x WHERE x.contact_id = c.id AND x.list_id = %d AND x.status = 'subscribed')";
			case 'tag':
				$params[] = Ufmail_Install::table( 'tag_contact' );
				$params[] = (int) $v;
				return ( $not ? 'NOT ' : '' ) . "EXISTS (SELECT 1 FROM %i x WHERE x.contact_id = c.id AND x.tag_id = %d)";
			case 'status':
				$params[] = $v;
				return 'c.status = %s';
			case 'source':
				$params[] = $v;
				return 'c.source ' . ( $not ? '<>' : '=' ) . ' %s';
			case 'email_domain':
				$params[] = '%@' . $wpdb->esc_like( ltrim( strtolower( $v ), '@' ) );
				return 'c.email ' . ( $not ? 'NOT LIKE' : 'LIKE' ) . ' %s';
			case 'created':
				$params[] = gmdate( 'Y-m-d H:i:s', strtotime( $v . ' UTC' ) ?: 0 );
				return 'c.created_at ' . ( 'before' === $c['op'] ? '<' : '>=' ) . ' %s';
			case 'campaign_opened':
				$params[] = Ufmail_Install::table( 'recipients' );
				$params[] = (int) $v;
				return "EXISTS (SELECT 1 FROM %i x WHERE x.contact_id = c.id AND x.campaign_id = %d AND x.status = 'sent' AND x.opens " . ( $not ? '= 0' : '> 0' ) . ')';
			case 'campaign_sent':
				$params[] = Ufmail_Install::table( 'recipients' );
				$params[] = (int) $v;
				return ( $not ? 'NOT ' : '' ) . "EXISTS (SELECT 1 FROM %i x WHERE x.contact_id = c.id AND x.campaign_id = %d AND x.status = 'sent')";
		}
		// Conditions added by other plugins: return array( sql, params ) for the contact aliased "c", or null if not theirs.
		$ext = apply_filters( 'ufmail_segment_condition_sql', null, $c, $not, $days );
		if ( is_array( $ext ) && isset( $ext[0] ) ) {
			foreach ( (array) ( $ext[1] ?? array() ) as $p ) {
				$params[] = $p;
			}
			return (string) $ext[0];
		}
		// A condition nobody can evaluate (its add-on is off) matches nobody. Never everybody: that would widen an audience by mistake.
		return '1=0';
	}

	/**
	 * Condition types used by an audience (its rules and its saved segment) that nobody can evaluate right now.
	 *
	 * @return string[]
	 */
	public static function unknown_types( $audience ) {
		$a     = self::clean_audience( $audience );
		$known = self::condition_types() + self::internal_types();
		$sets  = array( $a['rules'] );
		if ( $a['segment_id'] ) {
			$sets[] = self::rules_of( self::get( $a['segment_id'] ) );
		}
		$out = array();
		foreach ( $sets as $rules ) {
			foreach ( $rules['conditions'] as $c ) {
				if ( ! isset( $known[ $c['type'] ] ) ) {
					$out[] = $c['type'];
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Plain words for a condition the rule builder cannot draw as a normal row. */
	public static function describe( array $c ) {
		$internal = self::internal_types();
		if ( isset( $internal[ $c['type'] ] ) ) {
			$campaign = Ufmail_Campaigns::get( (int) $c['value'] );
			$op       = $internal[ $c['type'] ][2][ $c['op'] ] ?? $c['op'];
			/* translators: 1: kind of rule such as "Opened campaign", 2: the campaign name, 3: "did not open" or similar. */
			return sprintf( __( '%1$s "%2$s" (%3$s)', 'ufirstmail' ), $internal[ $c['type'] ][0], $campaign ? $campaign->name : '#' . (int) $c['value'], $op );
		}
		/* translators: %s: the internal name of the rule. */
		return sprintf( __( 'A rule from UfirstMail Pro (%s). It matches nobody while Pro is off.', 'ufirstmail' ), $c['type'] );
	}

	/** SQL for a rule set. Returns '' when there are no usable conditions. */
	public static function rules_sql( $rules, array &$params ) {
		$rules = self::clean_rules( $rules );
		if ( ! $rules['conditions'] ) {
			return '';
		}
		$parts = array();
		foreach ( $rules['conditions'] as $c ) {
			$parts[] = '(' . self::condition_sql( $c, $params ) . ')';
		}
		return '(' . implode( 'any' === $rules['match'] ? ' OR ' : ' AND ', $parts ) . ')';
	}

	/** Normalise an audience array from a form or JSON. */
	public static function clean_audience( $a ) {
		$a   = is_array( $a ) ? $a : array();
		$ids = function ( $key ) use ( $a ) {
			return array_values( array_unique( array_filter( array_map( 'intval', (array) ( $a[ $key ] ?? array() ) ) ) ) );
		};
		return array(
			'lists'         => $ids( 'lists' ),
			'tags'          => $ids( 'tags' ),
			'segment_id'    => (int) ( $a['segment_id'] ?? 0 ),
			'rules'         => self::clean_rules( $a['rules'] ?? array() ),
			'exclude_lists' => $ids( 'exclude_lists' ),
			'exclude_tags'  => $ids( 'exclude_tags' ),
		);
	}

	/**
	 * WHERE clause (on contacts aliased "c") for an audience.
	 *
	 * @return string SQL with %d / %s placeholders; $params is filled in order.
	 */
	public static function audience_where( $audience, array &$params ) {
		$a     = self::clean_audience( $audience );
		$lc    = Ufmail_Install::table( 'list_contact' );
		$tc    = Ufmail_Install::table( 'tag_contact' );
		$where = array( "c.status = 'subscribed'" );
		// Every id is its own %d placeholder, every table a %i; the values are added to $params in the order the clauses appear.
		if ( $a['lists'] ) {
			$where[] = "EXISTS (SELECT 1 FROM %i x WHERE x.contact_id = c.id AND x.status = 'subscribed' AND x.list_id IN (" . Ufmail_Util::placeholders( $a['lists'] ) . '))';
			$params   = array_merge( $params, array( $lc ), $a['lists'] );
		}
		if ( $a['tags'] ) {
			$where[] = "EXISTS (SELECT 1 FROM %i x WHERE x.contact_id = c.id AND x.tag_id IN (" . Ufmail_Util::placeholders( $a['tags'] ) . '))';
			$params   = array_merge( $params, array( $tc ), $a['tags'] );
		}
		if ( $a['segment_id'] ) {
			$sql = self::rules_sql( self::rules_of( self::get( $a['segment_id'] ) ), $params );
			if ( '' !== $sql ) {
				$where[] = $sql;
			}
		}
		$sql = self::rules_sql( $a['rules'], $params );
		if ( '' !== $sql ) {
			$where[] = $sql;
		}
		if ( $a['exclude_lists'] ) {
			$where[] = "NOT EXISTS (SELECT 1 FROM %i x WHERE x.contact_id = c.id AND x.status = 'subscribed' AND x.list_id IN (" . Ufmail_Util::placeholders( $a['exclude_lists'] ) . '))';
			$params   = array_merge( $params, array( $lc ), $a['exclude_lists'] );
		}
		if ( $a['exclude_tags'] ) {
			$where[] = "NOT EXISTS (SELECT 1 FROM %i x WHERE x.contact_id = c.id AND x.tag_id IN (" . Ufmail_Util::placeholders( $a['exclude_tags'] ) . '))';
			$params   = array_merge( $params, array( $tc ), $a['exclude_tags'] );
		}
		return implode( ' AND ', $where );
	}

	/** How many people an audience reaches. */
	public static function count( $audience ) {
		global $wpdb;
		$params = array();
		$where  = self::audience_where( $audience, $params );
		$sql    = 'SELECT COUNT(*) FROM %i c WHERE ' . $where;
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, array_merge( array( Ufmail_Install::table( 'contacts' ) ), $params ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the clause is built from fixed fragments; every value is a placeholder.
	}

	/** A few contacts from an audience, to show in the preview. */
	public static function sample( $audience, $limit = 5 ) {
		global $wpdb;
		$params = array();
		$where  = self::audience_where( $audience, $params );
		$sql    = 'SELECT c.id, c.email, c.first_name, c.last_name FROM %i c WHERE ' . $where . ' ORDER BY c.id DESC LIMIT %d';
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( Ufmail_Install::table( 'contacts' ) ), $params, array( (int) $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the clause is built from fixed fragments; every value is a placeholder.
	}
}
