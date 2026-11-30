<?php
/**
 * Campaigns: create, check, schedule, pause, duplicate, delete.
 *
 * Lifecycle: draft -> scheduled -> sending -> sent   (pause / cancel on the way)
 * Sending itself (batches, throttling) is Ufmail_Sender's job.
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Campaigns {

	const STATUSES = array( 'draft', 'scheduled', 'sending', 'paused', 'sent', 'cancelled' );

	/** Extra settings that add-ons keep on a campaign (a JSON column UfirstMail itself never reads). */
	public static function meta( $campaign ) {
		$data = is_object( $campaign ) ? json_decode( (string) ( $campaign->meta ?? '' ), true ) : null;
		return is_array( $data ) ? $data : array();
	}

	public static function update_meta( $id, array $meta ) {
		global $wpdb;
		$wpdb->update( Ufmail_Install::table( 'campaigns' ), array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => (int) $id ) );
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Ufmail_Install::table( 'campaigns' ), $id ) );
	}

	public static function audience_of( $campaign ) {
		return Ufmail_Segments::clean_audience( $campaign && $campaign->audience ? json_decode( $campaign->audience, true ) : array() );
	}

	/** Campaigns for the list screen. @return array{rows:object[],total:int} */
	public static function query( array $a ) {
		global $wpdb;
		$t      = Ufmail_Install::table( 'campaigns' );
		// Each filter is a value: an empty one matches everything, so the query itself never changes.
		$status = ! empty( $a['status'] ) && in_array( $a['status'], self::STATUSES, true ) ? $a['status'] : '';
		$like   = ! empty( $a['s'] ) ? '%' . $wpdb->esc_like( sanitize_text_field( (string) $a['s'] ) ) . '%' : '';
		$per    = max( 1, min( 100, (int) ( $a['per_page'] ?? 20 ) ) );
		$offset = max( 0, ( (int) ( $a['paged'] ?? 1 ) - 1 ) * $per );
		$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'campaign' AND (%s = '' OR status = %s) AND (%s = '' OR name LIKE %s OR subject LIKE %s)", $t, $status, $status, $like, $like, $like ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE type = 'campaign' AND (%s = '' OR status = %s) AND (%s = '' OR name LIKE %s OR subject LIKE %s) ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", $t, $status, $status, $like, $like, $like, $per, $offset ) );
		return array( 'rows' => (array) $rows, 'total' => $total );
	}

	public static function counts() {
		global $wpdb;
		$out = array_fill_keys( self::STATUSES, 0 );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) n FROM %i WHERE type = 'campaign' GROUP BY status", Ufmail_Install::table( 'campaigns' ) ) ) as $row ) {
			$out[ $row->status ] = (int) $row->n;
		}
		$out['all'] = array_sum( $out );
		return $out;
	}

	/** Create or update. Sent campaigns keep their content; only the name can change. */
	public static function save( array $d, $id = 0 ) {
		global $wpdb;
		$s       = Ufmail_Settings::all();
		$current = $id ? self::get( $id ) : null;
		$locked  = $current && in_array( $current->status, array( 'sending', 'sent' ), true );
		$now     = Ufmail_Util::now();
		$row     = array( 'name' => sanitize_text_field( $d['name'] ?? '' ), 'updated_at' => $now );
		if ( '' === $row['name'] ) {
			$row['name'] = __( 'Untitled campaign', 'ufirstmail' );
		}
		if ( ! $locked ) {
			$content = (string) ( $d['content'] ?? '' );
			$row    += array(
				'subject'     => sanitize_text_field( $d['subject'] ?? '' ),
				'preheader'   => sanitize_text_field( $d['preheader'] ?? '' ),
				'from_name'   => sanitize_text_field( $d['from_name'] ?? $s['from_name'] ),
				'from_email'  => sanitize_email( $d['from_email'] ?? $s['from_email'] ),
				'reply_to'    => sanitize_email( $d['reply_to'] ?? '' ),
				'template'    => array_key_exists( $d['template'] ?? '', Ufmail_Templates::choices() ) ? $d['template'] : 'builtin:newsletter',
				'content'     => wp_kses_post( $content ),
				'audience'    => wp_json_encode( Ufmail_Segments::clean_audience( $d['audience'] ?? array() ) ),
				'track_opens' => isset( $d['track_opens'] ) ? ( empty( $d['track_opens'] ) ? 0 : 1 ) : (int) $s['track_opens'],
				'track_clicks' => isset( $d['track_clicks'] ) ? ( empty( $d['track_clicks'] ) ? 0 : 1 ) : (int) $s['track_clicks'],
				'ignore_cap'  => isset( $d['ignore_cap'] ) ? ( empty( $d['ignore_cap'] ) ? 0 : 1 ) : (int) ( $current->ignore_cap ?? 0 ),
				'compiled'    => null, // Rebuilt the next time it is previewed or sent.
			);
		}
		if ( $id ) {
			$wpdb->update( Ufmail_Install::table( 'campaigns' ), $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$row += array(
			'type'       => 'campaign',
			'status'     => 'draft',
			'created_by' => get_current_user_id(),
			'created_at' => $now,
		);
		$wpdb->insert( Ufmail_Install::table( 'campaigns' ), $row );
		return (int) $wpdb->insert_id;
	}

	public static function duplicate( $id ) {
		$c = self::get( $id );
		if ( ! $c ) {
			return 0;
		}
		return self::save(
			array(
				'name'         => /* translators: %s: campaign name. */ sprintf( __( '%s (copy)', 'ufirstmail' ), $c->name ),
				'subject'      => $c->subject,
				'preheader'    => $c->preheader,
				'from_name'    => $c->from_name,
				'from_email'   => $c->from_email,
				'reply_to'     => $c->reply_to,
				'template'     => $c->template,
				'content'      => $c->content,
				'audience'     => self::audience_of( $c ),
				'track_opens'  => $c->track_opens,
				'track_clicks' => $c->track_clicks,
			)
		);
	}

	/** Remove a campaign and everything recorded about it. */
	public static function delete( $id ) {
		global $wpdb;
		$id = (int) $id;
		foreach ( array( 'recipients', 'events', 'links' ) as $table ) {
			$wpdb->delete( Ufmail_Install::table( $table ), array( 'campaign_id' => $id ) );
		}
		$wpdb->delete( Ufmail_Install::table( 'log' ), array( 'campaign_id' => $id ) );
		$wpdb->update( Ufmail_Install::table( 'campaigns' ), array( 'follow_of' => 0 ), array( 'follow_of' => $id ) );
		$wpdb->delete( Ufmail_Install::table( 'campaigns' ), array( 'id' => $id ) );
		/**
		 * A campaign was deleted.
		 *
		 * @param int $id Campaign ID.
		 */
		do_action( 'ufmail_campaign_deleted', $id );
	}

	/* ------------------------------------------------------------ readiness */

	/**
	 * What stops (errors) or deserves a look before (warnings) this goes out.
	 *
	 * @return array{errors:string[],warnings:string[]}
	 */
	public static function problems( $c ) {
		$errors   = array();
		$warnings = array();
		$held     = 0;
		$s        = Ufmail_Settings::all();
		if ( '' === trim( (string) $c->subject ) ) {
			$errors[] = __( 'Add a subject line.', 'ufirstmail' );
		}
		if ( ! is_email( $c->from_email ) ) {
			$errors[] = __( 'Add a valid From email address.', 'ufirstmail' );
		}
		if ( '' === trim( wp_strip_all_tags( (string) $c->content ) ) && false === stripos( (string) $c->content, '<img' ) ) {
			$errors[] = __( 'The email has no content yet.', 'ufirstmail' );
		}
		if ( '' === trim( (string) $s['address'] ) ) {
			$errors[] = __( 'Add your business postal address in Settings. Most countries require it in marketing email.', 'ufirstmail' );
		}
		$reach = Ufmail_Segments::count( self::audience_of( $c ) );
		if ( 0 === $reach ) {
			$errors[] = __( 'No subscribed contacts match this audience.', 'ufirstmail' );
		}
		if ( ! Ufmail_SMTP::is_ready() ) {
			$warnings[] = __( 'SMTP is not set up, so email will use this server\'s own mail function. That often lands in spam or fails. Set up SMTP in Settings.', 'ufirstmail' );
		}
		if ( Ufmail_Segments::unknown_types( self::audience_of( $c ) ) ) {
			$errors[] = __( 'This audience uses a rule from UfirstMail Pro, which is not active. Remove the rule or turn Pro back on.', 'ufirstmail' );
		}
		if ( strlen( (string) $c->subject ) > 78 ) {
			$warnings[] = __( 'The subject is long and may be cut off in inboxes.', 'ufirstmail' );
		}
		// Overlap with campaigns that already went out. Not shown for a campaign set to ignore the frequency limit
		// (a resend to non-openers does that on purpose).
		if ( empty( $c->ignore_cap ) && in_array( $c->status, array( 'draft', 'scheduled' ), true ) ) {
			$hours = (int) $s['frequency_hours'];
			if ( $hours && $reach > 0 ) {
				$held = self::held_back_count( $c, $hours );
				if ( $held >= $reach ) {
					$errors[] = /* translators: %d: number of hours. */ sprintf( __( 'Everyone in this audience already got a campaign in the last %d hours, so nothing would be sent. Wait, change the audience, or tick "Send to everyone, even if emailed recently".', 'ufirstmail' ), $hours );
				} elseif ( $held > 0 ) {
					$warnings[] = /* translators: 1: number of people skipped, 2: total people, 3: number of hours. */ sprintf( __( '%1$d of the %2$d people already got another campaign in the last %3$d hours and will be skipped (your frequency limit). Tick "Send to everyone, even if emailed recently" to include them.', 'ufirstmail' ), $held, $reach, $hours );
				}
			}
			if ( '' !== trim( (string) $c->subject ) && $reach > 0 ) {
				$same = self::held_back_count( $c, 24 * 7, true );
				if ( $same > 0 ) {
					$warnings[] = /* translators: %d: number of people. */ sprintf( __( 'A campaign with this exact subject already went to %d of these people in the last 7 days. Sending this one will email them again.', 'ufirstmail' ), $same );
				}
			}
		}
		/**
		 * The pre-send check of a campaign. Add-ons add their own errors (which stop sending) and warnings.
		 *
		 * @param array  $result   errors, warnings, reach, held.
		 * @param object $c        The campaign.
		 */
		return (array) apply_filters( 'ufmail_campaign_problems', array( 'errors' => $errors, 'warnings' => $warnings, 'reach' => $reach, 'held' => $held ), $c );
	}

	/* ---------------------------------------------------------- state changes */

	private static function set_status( $id, $status, array $extra = array() ) {
		global $wpdb;
		return false !== $wpdb->update( Ufmail_Install::table( 'campaigns' ), array_merge( array( 'status' => $status, 'updated_at' => Ufmail_Util::now() ), $extra ), array( 'id' => (int) $id ) );
	}

	/** Schedule for a UTC timestamp. Returns false if the campaign is not ready. */
	public static function schedule( $id, $timestamp ) {
		$c = self::get( $id );
		if ( ! $c || ! in_array( $c->status, array( 'draft', 'scheduled' ), true ) || self::problems( $c )['errors'] ) {
			return false;
		}
		return self::set_status( $id, 'scheduled', array( 'scheduled_at' => gmdate( 'Y-m-d H:i:s', max( time(), (int) $timestamp ) ) ) );
	}

	public static function send_now( $id ) {
		return self::schedule( $id, time() );
	}

	public static function unschedule( $id ) {
		$c = self::get( $id );
		return $c && 'scheduled' === $c->status && self::set_status( $id, 'draft', array( 'scheduled_at' => null ) );
	}

	public static function pause( $id ) {
		$c = self::get( $id );
		return $c && in_array( $c->status, array( 'sending', 'scheduled' ), true ) && self::set_status( $id, 'paused' );
	}

	public static function resume( $id ) {
		$c = self::get( $id );
		if ( ! $c || 'paused' !== $c->status ) {
			return false;
		}
		return self::set_status( $id, $c->started_at ? 'sending' : 'scheduled' );
	}

	/** Stop for good. Anyone not yet emailed is skipped. */
	public static function cancel( $id ) {
		global $wpdb;
		$c = self::get( $id );
		if ( ! $c || ! in_array( $c->status, array( 'scheduled', 'sending', 'paused' ), true ) ) {
			return false;
		}
		$wpdb->update( Ufmail_Install::table( 'recipients' ), array( 'status' => 'skipped' ), array( 'campaign_id' => (int) $id, 'status' => 'queued' ) );
		self::refresh_counts( $id );
		return self::set_status( $id, 'cancelled', array( 'completed_at' => Ufmail_Util::now() ) );
	}

	/* --------------------------------------------------------------- queue */

	/**
	 * Turn the audience into recipient rows. Safe to run twice: people who are
	 * already queued are not added again.
	 *
	 * @return int Recipients in the campaign afterwards.
	 */
	public static function build_queue( $id ) {
		global $wpdb;
		$c = self::get( $id );
		if ( ! $c ) {
			return 0;
		}
		$hours  = self::frequency_hours( $c );
		$held   = $hours ? self::held_back_count( $c, $hours ) : 0;
		// INSERT IGNORE plus the unique (campaign, contact) key means nobody can be queued twice,
		// even if two requests build the queue at the same moment.
		// Every table is a %i and every value a placeholder; $params is filled in the order the placeholders appear.
		$params = array( Ufmail_Install::table( 'recipients' ), (int) $id, Ufmail_Install::table( 'contacts' ) );
		$where  = Ufmail_Segments::audience_where( self::audience_of( $c ), $params );
		$sql    = 'INSERT IGNORE INTO %i (campaign_id, contact_id, email, status, variant, token) '
			. "SELECT %d, c.id, c.email, 'queued', 'A', SUBSTRING(MD5(CONCAT(UUID(), c.id)), 1, 20) FROM %i c WHERE " . $where
			. ' AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.campaign_id = %d AND r.contact_id = c.id)';
		$params[] = Ufmail_Install::table( 'recipients' );
		$params[] = (int) $id;
		if ( $hours ) {
			$sql .= ' AND ' . self::recent_clause( 'c', false, $params, (int) $id, self::since( $hours ) );
		}
		$wpdb->query( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from fixed fragments; every table is %i and every value a placeholder.
		$wpdb->update( Ufmail_Install::table( 'campaigns' ), array( 'held_back' => $held ), array( 'id' => (int) $id ) );
		self::refresh_counts( $id );
		/**
		 * The list of people to email has just been built. Every recipient has variant "A"; an add-on can
		 * move some of them to another variant (for example to test two versions of an email).
		 *
		 * @param int $id Campaign ID.
		 */
		do_action( 'ufmail_queue_built', (int) $id );
		return (int) self::get( $id )->total;
	}

	/* ------------------------------------------------- frequency and overlap */

	/** The frequency limit that applies to this campaign, in hours (0 = none). */
	public static function frequency_hours( $c ) {
		return ! empty( $c->ignore_cap ) ? 0 : (int) Ufmail_Settings::get( 'frequency_hours' );
	}

	private static function since( $hours ) {
		return gmdate( 'Y-m-d H:i:s', time() - (int) $hours * HOUR_IN_SECONDS );
	}

	/**
	 * SQL on contacts aliased $alias: has (or, when $has is false, has NOT) received another
	 * campaign since the cutoff. Adds its tables and values to $params, in order. Automation emails are not counted.
	 *
	 * @param string      $alias   The alias of the contacts table in the query.
	 * @param bool        $has     True for "has received", false for "has not".
	 * @param array       $params  The values for the query's placeholders; this appends to it.
	 * @param int         $ignore  The campaign ID to ignore (the one being sent).
	 * @param string      $since   The cutoff, as a MySQL datetime.
	 * @param string|null $subject Only count emails with this subject line.
	 * @return string SQL with %i, %d and %s placeholders.
	 */
	private static function recent_clause( $alias, $has, array &$params, $ignore, $since, $subject = null ) {
		$params[] = Ufmail_Install::table( 'recipients' );
		$params[] = Ufmail_Install::table( 'campaigns' );
		$params[] = (int) $ignore;
		$params[] = (string) $since;
		if ( null !== $subject ) {
			$params[] = (string) $subject;
		}
		$alias = preg_replace( '/[^a-z_]/i', '', $alias );
		return ( $has ? '' : 'NOT ' ) . 'EXISTS (SELECT 1 FROM %i rr JOIN %i kk ON kk.id = rr.campaign_id WHERE rr.contact_id = ' . $alias . ".id AND rr.campaign_id <> %d AND kk.type = 'campaign' AND rr.status = 'sent' AND rr.sent_at >= %s" . ( null !== $subject ? ' AND kk.subject = %s' : '' ) . ')';
	}

	/** How many people in this campaign's audience got another campaign in the last $hours hours. */
	public static function held_back_count( $c, $hours, $same_subject = false ) {
		global $wpdb;
		$params = array( Ufmail_Install::table( 'contacts' ) );
		$where  = Ufmail_Segments::audience_where( self::audience_of( $c ), $params );
		$clause = self::recent_clause( 'c', true, $params, (int) ( $c->id ?? 0 ), self::since( $hours ), $same_subject ? (string) $c->subject : null );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i c WHERE ' . $where . ' AND ' . $clause, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from fixed fragments; every table is %i and every value a placeholder.
	}
	public static function refresh_counts( $id ) {
		global $wpdb;
		$r   = Ufmail_Install::table( 'recipients' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) total, SUM(status = 'sent') sent, SUM(status = 'failed') failed FROM %i WHERE campaign_id = %d", $r, $id ) );
		$wpdb->update( Ufmail_Install::table( 'campaigns' ), array( 'total' => (int) $row->total, 'sent' => (int) $row->sent, 'failed' => (int) $row->failed ), array( 'id' => (int) $id ) );
	}

	/* ----------------------------------------------------------- follow-ups */

	/**
	 * Who a follow-up can go to, judged by what they did with the campaign it follows.
	 * UfirstMail itself offers one: people who were sent it and did not open it. Add-ons add more.
	 *
	 * @param array $kinds Key => label.
	 */
	public static function follow_options() {
		return (array) apply_filters( 'ufmail_follow_up_kinds', array( 'not_opened' => __( 'Did not open it', 'ufirstmail' ) ) );
	}

	/** Sensible subject line for a follow-up. */
	public static function follow_subject( $when, $subject ) {
		$default = __( 'Did you see this?', 'ufirstmail' ) . ' ' . $subject;
		/**
		 * The suggested subject line of a follow-up.
		 *
		 * @param string $default The suggestion.
		 * @param string $when    The kind of follow-up.
		 * @param string $subject The first campaign's subject.
		 */
		return (string) apply_filters( 'ufmail_follow_up_subject', $default, $when, $subject );
	}

	/** Can this campaign be followed up? Once it is scheduled or going out (so a follow-up can be lined up early), or after it has gone out. */
	public static function can_follow_up( $c ) {
		if ( ! $c || 'campaign' !== $c->type ) {
			return false;
		}
		if ( in_array( $c->status, array( 'scheduled', 'sending', 'paused', 'sent' ), true ) ) {
			return true;
		}
		return 'cancelled' === $c->status && (int) $c->sent > 0;
	}

	/** Rule conditions for a follow-up kind. */
	public static function follow_rules( $source_id, $when, array $link_ids = array() ) {
		/**
		 * The audience rules for a kind of follow-up that an add-on added. Return the rules array, or null.
		 *
		 * @param array|null $rules     Null.
		 * @param int        $source_id The campaign being followed up.
		 * @param string     $when      The kind.
		 * @param int[]      $link_ids  Links the owner picked.
		 */
		$custom = apply_filters( 'ufmail_follow_up_rules', null, (int) $source_id, $when, $link_ids );
		if ( is_array( $custom ) ) {
			return $custom;
		}
		$id = (string) (int) $source_id;
		if ( 'not_opened' === $when ) {
			$list = array( array( 'type' => 'campaign_opened', 'op' => 'not', 'value' => $id ) );
		} else {
			$list = array( array( 'type' => 'campaign_sent', 'op' => 'is', 'value' => $id ) );
		}
		return array( 'match' => 'all', 'conditions' => $list );
	}

	/** Links of a campaign that can be picked: id => url. */
	public static function links_of( $campaign_id ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, url FROM %i WHERE campaign_id = %d ORDER BY id ASC', Ufmail_Install::table( 'links' ), $campaign_id ) ) as $l ) {
			$out[ (int) $l->id ] = $l->url;
		}
		return $out;
	}

	/** Campaigns that follow up this one. */
	public static function follow_ups( $source_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE type = 'campaign' AND follow_of = %d ORDER BY id ASC", Ufmail_Install::table( 'campaigns' ), $source_id ) );
	}

	/** Plain-English "who" for a follow-up row. */
	public static function follow_label( $c ) {
		$opts = self::follow_options();
		$when = (string) ( self::meta( $c )['follow']['when'] ?? '' );
		$what = $opts[ $when ] ?? __( 'People who got it', 'ufirstmail' );
		/**
		 * The description of who a follow-up goes to (and when). Add-ons add detail such as automatic sending.
		 *
		 * @param string $what The description.
		 * @param object $c    The follow-up campaign.
		 */
		return (string) apply_filters( 'ufmail_follow_up_label', $what, $c );
	}

	/**
	 * Create a follow-up to a campaign: a draft copy aimed at some of the people who were sent it.
	 *
	 * @param int   $source_id Campaign being followed up.
	 * @param array $o         when, links[], subject, name, copy (reuse the first email's content). Add-ons may pass more keys.
	 * @return int|string New campaign ID, or an error message.
	 */
	public static function create_follow_up( $source_id, array $o ) {
		global $wpdb;
		$src = self::get( $source_id );
		if ( ! $src || 'campaign' !== $src->type ) {
			return __( 'That campaign no longer exists.', 'ufirstmail' );
		}
		if ( ! self::can_follow_up( $src ) ) {
			return __( 'Send the campaign first. A follow-up goes to people based on what they did with it.', 'ufirstmail' );
		}
		$opts = self::follow_options();
		$when = array_key_exists( $o['when'] ?? '', $opts ) ? $o['when'] : 'not_opened';
		$pick = array_values( array_intersect( array_map( 'intval', (array) ( $o['links'] ?? array() ) ), array_keys( self::links_of( $source_id ) ) ) );
		$rules = self::follow_rules( $source_id, $when, $pick );
		if ( empty( $rules['conditions'] ) ) {
			return __( 'Pick at least one link.', 'ufirstmail' );
		}
		$new = self::duplicate( $source_id );
		if ( ! $new ) {
			return __( 'Could not create the follow-up.', 'ufirstmail' );
		}
		$subject = sanitize_text_field( $o['subject'] ?? '' );
		$name    = sanitize_text_field( $o['name'] ?? '' );
		$row     = array(
			'name'       => '' !== $name ? $name : /* translators: 1: campaign name, 2: kind of follow-up. */ sprintf( __( '%1$s (follow-up: %2$s)', 'ufirstmail' ), $src->name, strtolower( $opts[ $when ] ) ),
			'subject'    => '' !== $subject ? $subject : self::follow_subject( $when, $src->subject ),
			'audience'   => wp_json_encode( Ufmail_Segments::clean_audience( array( 'rules' => $rules ) ) ),
			'ignore_cap' => 1,
			'follow_of'  => (int) $source_id,
			'updated_at' => Ufmail_Util::now(),
		);
		if ( isset( $o['copy'] ) && empty( $o['copy'] ) ) {
			$row['content']  = '';
			$row['compiled'] = null;
		}
		$wpdb->update( Ufmail_Install::table( 'campaigns' ), $row, array( 'id' => (int) $new ) );
		self::update_meta( $new, array( 'follow' => array( 'when' => $when, 'links' => $pick ) ) );
		/**
		 * A follow-up was created.
		 *
		 * @param int   $new       The new campaign.
		 * @param int   $source_id The campaign it follows.
		 * @param array $o         What was asked for, plus the cleaned "when" and "links".
		 */
		do_action( 'ufmail_follow_up_created', (int) $new, (int) $source_id, array_merge( $o, array( 'when' => $when, 'links' => $pick ) ) );
		return (int) $new;
	}

	public static function status_label( $status ) {
		$labels = array( 'draft' => __( 'Draft', 'ufirstmail' ), 'scheduled' => __( 'Scheduled', 'ufirstmail' ), 'sending' => __( 'Sending', 'ufirstmail' ), 'paused' => __( 'Paused', 'ufirstmail' ), 'sent' => __( 'Sent', 'ufirstmail' ), 'cancelled' => __( 'Cancelled', 'ufirstmail' ) );
		return $labels[ $status ] ?? ucfirst( $status );
	}
}
