<?php
/**
 * SIM watch: spots a run of radio failures (typically no airtime or no signal),
 * pauses sending and raises an alert. It can only infer this; the gateway has no balance call.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Failure-pattern detector and alert state.
 */
class SIMPace_Sim_Watch {

	const OPTION = 'simpace_sim_alert';

	const PATTERNS = array( 'ril', 'radio', 'generic_error', 'no_service', 'out_of_service', 'null_pdu', 'sms_send_fail' );

	/**
	 * Pure rule: do the newest results show a run of radio failures?
	 *
	 * @param array $recent    Newest first. Each: array( 'state' => string, 'reason' => string ).
	 * @param int   $threshold Consecutive failures needed. 0 turns the watch off.
	 * @return bool
	 */
	public static function should_alert( array $recent, $threshold ) {
		$threshold = (int) $threshold;
		if ( $threshold < 1 || count( $recent ) < $threshold ) {
			return false;
		}
		foreach ( array_slice( $recent, 0, $threshold ) as $row ) {
			if ( ! isset( $row['state'] ) || 'failed' !== $row['state'] || ! self::is_radio_reason( isset( $row['reason'] ) ? $row['reason'] : '' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Does a failure reason look like a phone/SIM-side problem?
	 *
	 * @param string $reason Reason text.
	 * @return bool
	 */
	public static function is_radio_reason( $reason ) {
		foreach ( self::PATTERNS as $p ) {
			if ( false !== stripos( (string) $reason, $p ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Current alert, or null.
	 *
	 * @return array|null
	 */
	public static function current() {
		$a = get_option( self::OPTION );
		return is_array( $a ) && ! empty( $a['at'] ) ? $a : null;
	}

	/**
	 * Called each queue tick: raise the alert and pause sending if the pattern shows.
	 *
	 * @return bool True when a new alert was raised.
	 */
	public static function check() {
		global $wpdb;
		$threshold = (int) SIMPace_Settings::all()['sim_watch_threshold'];
		if ( $threshold < 1 || self::current() ) {
			return false;
		}
		$m    = SIMPace_Installer::table( 'messages' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT state, last_error AS reason FROM {$m} WHERE state IN ('failed','sent','delivered') AND campaign_id IS NOT NULL ORDER BY updated_at DESC, id DESC LIMIT %d", $threshold ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		if ( ! self::should_alert( (array) $rows, $threshold ) ) {
			return false;
		}
		$c   = SIMPace_Installer::table( 'campaigns' );
		$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$c} WHERE status = 'sending'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		foreach ( $ids as $id ) {
			SIMPace_Campaigns::pause( $id );
		}
		update_option(
			self::OPTION,
			array(
				'at'        => time(),
				'count'     => $threshold,
				'campaigns' => $ids,
				'reason'    => isset( $rows[0]['reason'] ) ? substr( (string) $rows[0]['reason'], 0, 190 ) : '',
			),
			false
		);
		self::email( $threshold );
		return true;
	}

	/**
	 * Resume the campaigns paused by the alert (optional) and clear it.
	 *
	 * @param bool $resume Resume the paused campaigns.
	 * @return int Campaigns resumed.
	 */
	public static function clear( $resume ) {
		$a = self::current();
		$n = 0;
		if ( $a && $resume ) {
			foreach ( (array) $a['campaigns'] as $id ) {
				if ( SIMPace_Campaigns::resume( (int) $id ) ) {
					++$n;
				}
			}
		}
		delete_option( self::OPTION );
		return $n;
	}

	/**
	 * Tell the site admin once.
	 *
	 * @param int $count Failures in a row.
	 * @return void
	 */
	private static function email( $count ) {
		$to = get_option( 'admin_email' );
		if ( ! $to ) {
			return;
		}
		wp_mail(
			$to,
			/* translators: %s: site name. */
			sprintf( __( '[%s] SIMPace paused sending: the phone may be out of airtime', 'simpace' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			sprintf(
				/* translators: 1: number of failures, 2: admin URL. */
				__( "The last %1\$d messages in a row failed with a phone radio error. This usually means the SIM is out of airtime or has no signal. SIMPace has paused your running campaigns.\n\nTop up or check the phone, then open SIMPace and press Resume:\n%2\$s", 'simpace' ),
				$count,
				admin_url( 'admin.php?page=simpace' )
			)
		);
	}
}
