<?php
/**
 * The numbers: per-campaign reports and the dashboard overview.
 *
 * Definitions (so the numbers are never a mystery):
 *   Sent         accepted by your mail server (not the same as delivered to the inbox)
 *   Open rate    people who opened at least once / sent. Image-blocking and Apple Mail
 *                privacy features mean opens are an estimate, so treat clicks as the
 *                more reliable signal. A click also counts as an open.
 *   Click rate   people who clicked at least once / sent
 *   Click-to-open  people who clicked / people who opened
 *
 * @package UfirstMail
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.Security.DirectDB, WordPress.DB.DirectDatabaseQuery -- Plugin-owned tables: the plugin reads and writes its own tables directly. Table names are bound with %i, every value is a placeholder of $wpdb->prepare().

class Ufmail_Reports {

	/** Totals and rates for one campaign (or automation step). */
	public static function campaign( $id ) {
		global $wpdb;
		$r   = Ufmail_Install::table( 'recipients' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) total,
				SUM(status = 'queued') queued,
				SUM(status = 'sent') sent,
				SUM(status = 'failed') failed,
				SUM(status = 'skipped') skipped,
				SUM(status = 'sent' AND opens > 0) opens_unique,
				COALESCE(SUM(CASE WHEN status = 'sent' THEN opens ELSE 0 END), 0) opens_total,
				SUM(status = 'sent' AND clicks > 0) clicks_unique,
				COALESCE(SUM(CASE WHEN status = 'sent' THEN clicks ELSE 0 END), 0) clicks_total,
				SUM(unsubscribed = 1) unsubs,
				SUM(bounced = 1) bounces
			FROM %i WHERE campaign_id = %d", $r, $id ) );
		$sent  = (int) $row->sent;
		$stats = array(
			'total'         => (int) $row->total,
			'queued'        => (int) $row->queued,
			'sent'          => $sent,
			'failed'        => (int) $row->failed,
			'skipped'       => (int) $row->skipped,
			'opens_unique'  => (int) $row->opens_unique,
			'opens_total'   => (int) $row->opens_total,
			'clicks_unique' => (int) $row->clicks_unique,
			'clicks_total'  => (int) $row->clicks_total,
			'unsubs'        => (int) $row->unsubs,
			'bounces'       => (int) $row->bounces,
		);
		$stats['complaints']   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE campaign_id = %d AND type = 'complaint'", Ufmail_Install::table( 'events' ), $id ) );
		$stats['open_rate']    = Ufmail_Util::pct( $stats['opens_unique'], $sent );
		$stats['click_rate']   = Ufmail_Util::pct( $stats['clicks_unique'], $sent );
		$stats['ctor']         = Ufmail_Util::pct( $stats['clicks_unique'], $stats['opens_unique'] );
		$stats['unsub_rate']   = Ufmail_Util::pct( $stats['unsubs'], $sent );
		$stats['bounce_rate']  = Ufmail_Util::pct( $stats['bounces'], $stats['total'] );
		$stats['delivery_rate'] = Ufmail_Util::pct( $sent, $sent + $stats['failed'] );
		/**
		 * A campaign's numbers. Add-ons add their own figures.
		 *
		 * @param array $stats The numbers.
		 * @param int   $id    Campaign ID.
		 */
		return (array) apply_filters( 'ufmail_campaign_stats', $stats, (int) $id );
	}

	/**
	 * Opens and clicks over time: hourly for the first 3 days after sending, daily after that.
	 *
	 * @return array{labels:string[],opens:int[],clicks:int[],unit:string}
	 */
	public static function timeline( $id, $started_at ) {
		global $wpdb;
		$e     = Ufmail_Install::table( 'events' );
		$start = $started_at ? strtotime( $started_at . ' UTC' ) : time();
		$hours = ( time() - $start ) < 3 * DAY_IN_SECONDS;
		$fmt   = $hours ? '%Y-%m-%d %H:00' : '%Y-%m-%d'; // Passed to MySQL as a value, not built into the query.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(created_at, %s) b, type, COUNT(*) n FROM %i WHERE campaign_id = %d AND type IN ('open','click') GROUP BY b, type ORDER BY b ASC", $fmt, $e, $id ) );
		$opens  = array();
		$clicks = array();
		foreach ( $rows as $row ) {
			if ( 'open' === $row->type ) {
				$opens[ $row->b ] = (int) $row->n;
			} else {
				$clicks[ $row->b ] = (int) $row->n;
			}
		}
		$keys = array_unique( array_merge( array_keys( $opens ), array_keys( $clicks ) ) );
		sort( $keys );
		$labels = array();
		$o      = array();
		$c      = array();
		foreach ( $keys as $k ) {
			$labels[] = $hours ? Ufmail_Util::local( $k . ':00', 'j M H:i' ) : Ufmail_Util::local( $k . ' 00:00:00', 'j M' );
			$o[]      = $opens[ $k ] ?? 0;
			$c[]      = $clicks[ $k ] ?? 0;
		}
		return array( 'labels' => $labels, 'opens' => $o, 'clicks' => $c, 'unit' => $hours ? 'hour' : 'day' );
	}

	/** Most-clicked links. */
	public static function top_links( $id, $limit = 10 ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.id, l.url, COUNT(e.id) clicks, COUNT(DISTINCT e.recipient_id) people FROM %i l LEFT JOIN %i e ON e.link_id = l.id AND e.type = 'click' WHERE l.campaign_id = %d GROUP BY l.id ORDER BY clicks DESC, l.id ASC LIMIT %d", Ufmail_Install::table( 'links' ), Ufmail_Install::table( 'events' ), $id, $limit ) );
	}

	/** Opens by device: label => people. */
	public static function devices( $id ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT device, COUNT(DISTINCT recipient_id) n FROM %i WHERE campaign_id = %d AND type = 'open' GROUP BY device ORDER BY n DESC", Ufmail_Install::table( 'events' ), $id ) ) as $row ) {
			$out[ $row->device ?: 'unknown' ] = (int) $row->n;
		}
		return $out;
	}

	/** People who engaged: list of recipients for the report tables. */
	public static function recipients( $id, $filter = 'all', $per_page = 20, $paged = 1 ) {
		global $wpdb;
		$r     = Ufmail_Install::table( 'recipients' );
		$filter = in_array( $filter, array( 'opened', 'clicked', 'unopened', 'failed', 'unsubscribed' ), true ) ? $filter : 'all';
		// One fixed query: the filter is a value, and the CASE picks the matching condition.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE campaign_id = %d AND CASE %s WHEN 'opened' THEN (status = 'sent' AND opens > 0) WHEN 'clicked' THEN (status = 'sent' AND clicks > 0) WHEN 'unopened' THEN (status = 'sent' AND opens = 0) WHEN 'failed' THEN (status = 'failed') WHEN 'unsubscribed' THEN (unsubscribed = 1) ELSE 1 END", $r, $id, $filter ) );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE campaign_id = %d AND CASE %s WHEN 'opened' THEN (status = 'sent' AND opens > 0) WHEN 'clicked' THEN (status = 'sent' AND clicks > 0) WHEN 'unopened' THEN (status = 'sent' AND opens = 0) WHEN 'failed' THEN (status = 'failed') WHEN 'unsubscribed' THEN (unsubscribed = 1) ELSE 1 END ORDER BY COALESCE(first_click_at, first_open_at, sent_at) DESC, id DESC LIMIT %d OFFSET %d", $r, $id, $filter, $per_page, max( 0, ( $paged - 1 ) * $per_page ) ) );
		return array( 'rows' => $rows, 'total' => $total );
	}

	/* -------------------------------------------------------------- dashboard */

	/** Subscriber joins per day for the last $days days (oldest first). */
	public static function growth( $days = 30 ) {
		global $wpdb;
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = array( 'joined' => 0, 'left' => 0 );
		}
		$from = array_key_first( $out ) . ' 00:00:00';
		$c    = Ufmail_Install::table( 'contacts' );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) d, COUNT(*) n FROM %i WHERE created_at >= %s AND status IN ('subscribed','pending','unsubscribed','bounced','complained') GROUP BY d", $c, $from ) ) as $row ) {
			if ( isset( $out[ $row->d ] ) ) {
				$out[ $row->d ]['joined'] = (int) $row->n;
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT DATE(unsubscribed_at) d, COUNT(*) n FROM %i WHERE unsubscribed_at >= %s GROUP BY d', $c, $from ) ) as $row ) {
			if ( isset( $out[ $row->d ] ) ) {
				$out[ $row->d ]['left'] = (int) $row->n;
			}
		}
		return $out;
	}

	/** Averages across campaigns sent in the last $days days. */
	public static function averages( $days = 90 ) {
		global $wpdb;
		$c   = Ufmail_Install::table( 'campaigns' );
		$r   = Ufmail_Install::table( 'recipients' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT c.id) campaigns, SUM(r.status = 'sent') sent, SUM(r.status = 'sent' AND r.opens > 0) opened, SUM(r.status = 'sent' AND r.clicks > 0) clicked, SUM(r.unsubscribed = 1) unsubs
			FROM %i c JOIN %i r ON r.campaign_id = c.id WHERE c.type = 'campaign' AND c.status IN ('sent','sending') AND c.started_at >= %s", $c, $r, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		$sent = (int) $row->sent;
		return array(
			'campaigns'  => (int) $row->campaigns,
			'sent'       => $sent,
			'open_rate'  => Ufmail_Util::pct( (int) $row->opened, $sent ),
			'click_rate' => Ufmail_Util::pct( (int) $row->clicked, $sent ),
			'unsub_rate' => Ufmail_Util::pct( (int) $row->unsubs, $sent ),
		);
	}

	/** Emails sent, opened and clicked per day for the last $days days. */
	public static function daily( $days = 14 ) {
		global $wpdb;
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = array( 'sent' => 0, 'opens' => 0, 'clicks' => 0 );
		}
		$from = array_key_first( $out ) . ' 00:00:00';
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) d, COUNT(*) n FROM %i WHERE status = 'sent' AND context IN ('campaign','automation') AND created_at >= %s GROUP BY d", Ufmail_Install::table( 'log' ), $from ) ) as $row ) {
			if ( isset( $out[ $row->d ] ) ) {
				$out[ $row->d ]['sent'] = (int) $row->n;
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) d, type, COUNT(*) n FROM %i WHERE type IN ('open','click') AND created_at >= %s GROUP BY d, type", Ufmail_Install::table( 'events' ), $from ) ) as $row ) {
			if ( isset( $out[ $row->d ] ) ) {
				$out[ $row->d ][ 'open' === $row->type ? 'opens' : 'clicks' ] = (int) $row->n;
			}
		}
		return $out;
	}
}
