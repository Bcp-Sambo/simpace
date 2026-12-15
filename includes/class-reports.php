<?php
/**
 * Delivery reports: totals, rates, daily trend, failure reasons and per-campaign results.
 *
 * Messages are counted by the time they were sent (or last changed, if never sent).
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reports.
 */
class SIMPace_Reports {

	const MAX_DAYS = 366;

	/**
	 * Pure: turn two local dates into a UTC range.
	 *
	 * @param string       $from  Y-m-d (site time), or empty for 30 days before $to.
	 * @param string       $to    Y-m-d (site time), or empty for today.
	 * @param DateTimeZone $tz    Site timezone.
	 * @param int          $now   Current Unix time.
	 * @return array|WP_Error from_utc, to_utc (Y-m-d H:i:s), from, to, days.
	 */
	public static function range( $from, $to, DateTimeZone $tz, $now ) {
		$ok = function ( $d ) {
			return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && false !== strtotime( $d );
		};
		if ( '' === $to ) {
			$to = ( new DateTimeImmutable( '@' . (int) $now ) )->setTimezone( $tz )->format( 'Y-m-d' );
		}
		if ( '' === $from ) {
			$from = ( new DateTimeImmutable( $to . ' 00:00:00', $tz ) )->modify( '-29 days' )->format( 'Y-m-d' );
		}
		if ( ! $ok( $from ) || ! $ok( $to ) ) {
			return new WP_Error( 'simpace_invalid_range', __( 'Use dates like 2026-01-31.', 'simpace' ), array( 'status' => 400 ) );
		}
		$start = new DateTimeImmutable( $from . ' 00:00:00', $tz );
		$end   = new DateTimeImmutable( $to . ' 23:59:59', $tz );
		if ( $end < $start ) {
			return new WP_Error( 'simpace_invalid_range', __( 'The end date is before the start date.', 'simpace' ), array( 'status' => 400 ) );
		}
		$days = (int) floor( ( $end->getTimestamp() - $start->getTimestamp() ) / 86400 ) + 1;
		if ( $days > self::MAX_DAYS ) {
			return new WP_Error( 'simpace_range_too_long', __( 'Choose a range of one year or less.', 'simpace' ), array( 'status' => 400 ) );
		}
		return array(
			'from'     => $from,
			'to'       => $to,
			'from_utc' => gmdate( 'Y-m-d H:i:s', $start->getTimestamp() ),
			'to_utc'   => gmdate( 'Y-m-d H:i:s', $end->getTimestamp() ),
			'days'     => $days,
		);
	}

	/**
	 * Pure: rates from state counts.
	 *
	 * Finished = delivered + failed + expired + unknown. Cancelled messages are left out
	 * because they were never attempted.
	 *
	 * @param array<string,int> $counts State => count.
	 * @return array finished, delivery_rate, failure_rate (percent or null when nothing finished).
	 */
	public static function rates( array $counts ) {
		$n        = function ( $k ) use ( $counts ) {
			return isset( $counts[ $k ] ) ? (int) $counts[ $k ] : 0;
		};
		$finished = $n( 'delivered' ) + $n( 'failed' ) + $n( 'expired' ) + $n( 'unknown' );
		return array(
			'finished'      => $finished,
			'delivery_rate' => $finished > 0 ? round( 100 * $n( 'delivered' ) / $finished, 1 ) : null,
			'failure_rate'  => $finished > 0 ? round( 100 * ( $n( 'failed' ) + $n( 'expired' ) ) / $finished, 1 ) : null,
		);
	}

	/**
	 * Pure: fill gaps so every day in the range has a row.
	 *
	 * @param array[] $rows  Rows with day (Y-m-d), sent, delivered, failed.
	 * @param string  $from  First day.
	 * @param int     $days  Number of days.
	 * @return array[]
	 */
	public static function fill_days( array $rows, $from, $days ) {
		$by = array();
		foreach ( $rows as $r ) {
			$by[ $r['day'] ] = $r;
		}
		$out = array();
		$d   = new DateTimeImmutable( $from . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < $days; $i++ ) {
			$k     = $d->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
			$out[] = array(
				'day'       => $k,
				'total'     => isset( $by[ $k ] ) ? (int) $by[ $k ]['total'] : 0,
				'delivered' => isset( $by[ $k ] ) ? (int) $by[ $k ]['delivered'] : 0,
				'failed'    => isset( $by[ $k ] ) ? (int) $by[ $k ]['failed'] : 0,
			);
		}
		return $out;
	}

	/**
	 * Full report for a range.
	 *
	 * @param string $from Y-m-d or empty.
	 * @param string $to   Y-m-d or empty.
	 * @return array|WP_Error
	 */
	public static function build( $from, $to ) {
		global $wpdb;
		$r = self::range( (string) $from, (string) $to, wp_timezone(), time() );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$m      = SIMPace_Installer::table( 'messages' );
		$c      = SIMPace_Installer::table( 'campaigns' );
		$anchor = 'COALESCE(m.sent_at, m.updated_at)';
		$where  = "$anchor BETWEEN %s AND %s";
		$args   = array( $r['from_utc'], $r['to_utc'] );
		$offset = (int) wp_timezone()->getOffset( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );

		$states = $wpdb->get_results( $wpdb->prepare( "SELECT m.state, COUNT(*) AS n, SUM(m.segments) AS seg FROM {$m} m WHERE {$where} GROUP BY m.state", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Internal table names; placeholders only.
		$counts = array();
		$total  = 0;
		$seg    = 0;
		foreach ( (array) $states as $s ) {
			$counts[ $s['state'] ] = (int) $s['n'];
			$total                += (int) $s['n'];
			if ( 'cancelled' !== $s['state'] ) {
				$seg += (int) $s['seg'];
			}
		}

		$avg = $wpdb->get_var( $wpdb->prepare( "SELECT AVG(TIMESTAMPDIFF(SECOND, m.sent_at, m.delivered_at)) FROM {$m} m WHERE m.state = 'delivered' AND m.sent_at IS NOT NULL AND m.delivered_at IS NOT NULL AND {$where}", $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Internal table names; placeholders only.

		$daily = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(DATE_ADD({$anchor}, INTERVAL %d SECOND)) AS day, COUNT(*) AS total, SUM(m.state = 'delivered') AS delivered, SUM(m.state IN ('failed','expired')) AS failed FROM {$m} m WHERE {$where} GROUP BY day", array_merge( array( $offset ), $args ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Internal table names; placeholders only.

		$reasons = $wpdb->get_results( $wpdb->prepare( "SELECT m.last_error AS reason, COUNT(*) AS n FROM {$m} m WHERE m.state IN ('failed','expired') AND m.last_error <> '' AND {$where} GROUP BY m.last_error ORDER BY n DESC LIMIT 8", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Internal table names; placeholders only.

		$campaigns = self::campaign_rows( $r );

		return array(
			'range'     => array(
				'from' => $r['from'],
				'to'   => $r['to'],
				'days' => $r['days'],
			),
			'totals'    => array_merge(
				array(
					'messages'  => $total,
					'segments'  => $seg,
					'counts'    => $counts,
					'avg_delay' => null === $avg ? null : (int) round( (float) $avg ),
				),
				self::rates( $counts )
			),
			'daily'     => self::fill_days( (array) $daily, $r['from'], $r['days'] ),
			'reasons'   => array_map(
				function ( $x ) {
					return array(
						'reason' => (string) $x['reason'],
						'count'  => (int) $x['n'],
					);
				},
				(array) $reasons
			),
			'campaigns' => $campaigns,
		);
	}

	/**
	 * Per-campaign results inside a range.
	 *
	 * @param array $r Range from range().
	 * @return array[]
	 */
	public static function campaign_rows( array $r ) {
		global $wpdb;
		$m    = SIMPace_Installer::table( 'messages' );
		$c    = SIMPace_Installer::table( 'campaigns' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.id, c.title, c.status, c.started_at, COUNT(m.id) AS total, SUM(m.state = 'delivered') AS delivered, SUM(m.state = 'failed') AS failed, SUM(m.state = 'expired') AS expired, SUM(m.state = 'cancelled') AS cancelled, SUM(m.segments) AS segments FROM {$m} m JOIN {$c} c ON c.id = m.campaign_id WHERE COALESCE(m.sent_at, m.updated_at) BETWEEN %s AND %s GROUP BY c.id ORDER BY c.id DESC LIMIT 500", $r['from_utc'], $r['to_utc'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Internal table names; placeholders only.
		$out  = array();
		foreach ( (array) $rows as $x ) {
			$counts = array(
				'delivered' => (int) $x['delivered'],
				'failed'    => (int) $x['failed'],
				'expired'   => (int) $x['expired'],
			);
			$out[]  = array_merge(
				array(
					'id'         => (int) $x['id'],
					'title'      => (string) $x['title'],
					'status'     => (string) $x['status'],
					'started_at' => $x['started_at'],
					'total'      => (int) $x['total'],
					'delivered'  => (int) $x['delivered'],
					'failed'     => (int) $x['failed'] + (int) $x['expired'],
					'cancelled'  => (int) $x['cancelled'],
					'segments'   => (int) $x['segments'],
				),
				array( 'delivery_rate' => self::rates( $counts )['delivery_rate'] )
			);
		}
		return $out;
	}

	/**
	 * CSV rows for the per-campaign summary.
	 *
	 * @param array $report Output of build().
	 * @return array{header:string[],rows:array[]}
	 */
	public static function campaign_csv( array $report ) {
		$rows = array();
		foreach ( $report['campaigns'] as $c ) {
			$rows[] = array( $c['id'], $c['title'], $c['status'], (string) $c['started_at'], $c['total'], $c['delivered'], $c['failed'], $c['cancelled'], $c['segments'], null === $c['delivery_rate'] ? '' : $c['delivery_rate'] . '%' );
		}
		return array(
			'header' => array( 'campaign_id', 'title', 'status', 'started_utc', 'messages', 'delivered', 'failed_or_expired', 'cancelled', 'sms_segments', 'delivery_rate' ),
			'rows'   => $rows,
		);
	}
}
