<?php
/**
 * Phone watch: regularly asks the gateway when the phone was last seen and records whether it looks online.
 *
 * Runs from the one-minute queue tick, at most every five minutes. The classification is pure and unit tested.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Phone online/offline watch.
 */
class SIMPace_Phone_Watch {

	const OPTION = 'simpace_phone_state';

	const INTERVAL = 300;

	/**
	 * Pure: decide the phone's state.
	 *
	 * Evidence of life is the gateway's "last seen" time or the last webhook from the phone, whichever is newer.
	 *
	 * @param bool     $reachable        Whether the gateway could be reached and logged in to.
	 * @param int|null $last_seen        Unix time the gateway last saw the phone.
	 * @param int|null $last_webhook     Unix time of the last webhook received.
	 * @param int      $now              Current Unix time.
	 * @param int      $threshold_minutes Minutes of silence before the phone counts as offline.
	 * @return string online, offline, unreachable or unknown.
	 */
	public static function classify( $reachable, $last_seen, $last_webhook, $now, $threshold_minutes ) {
		if ( ! $reachable ) {
			return 'unreachable';
		}
		$seen = max( (int) $last_seen, (int) $last_webhook );
		if ( 0 === $seen ) {
			return 'unknown';
		}
		return ( $now - $seen ) <= max( 1, (int) $threshold_minutes ) * 60 ? 'online' : 'offline';
	}

	/**
	 * Pure: should the admin be emailed now?
	 *
	 * @param string $state    New state.
	 * @param bool   $notified Already emailed for this outage.
	 * @return bool
	 */
	public static function should_alert( $state, $notified ) {
		return 'offline' === $state && ! $notified;
	}

	/**
	 * Stored state.
	 *
	 * @return array
	 */
	public static function current() {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Check now if the last check is older than the interval.
	 *
	 * @param bool $force Check even if a recent check exists.
	 * @return array The stored state.
	 */
	public static function check( $force = false ) {
		$cur = self::current();
		if ( ! $force && ! empty( $cur['checked_at'] ) && ( time() - (int) $cur['checked_at'] ) < self::INTERVAL ) {
			return $cur;
		}
		if ( 'mock' === SIMPace_Settings::get( 'gateway_driver' ) ) {
			return $cur;
		}
		$gw = SIMPace_Gateways::make();
		if ( ! $gw ) {
			return $cur;
		}
		return self::record( $gw->test_connection() );
	}

	/**
	 * Store the result of a gateway check (also used by Test connection).
	 *
	 * @param array $r Result of test_connection().
	 * @return array The stored state.
	 */
	public static function record( array $r ) {
		$prev      = self::current();
		$now       = time();
		$last_seen = ! empty( $r['last_seen'] ) ? strtotime( (string) $r['last_seen'] ) : false;
		$hook      = (int) get_option( 'simpace_last_webhook', 0 );
		$state     = self::classify( ! empty( $r['ok'] ), $last_seen ? $last_seen : null, $hook ? $hook : null, $now, (int) SIMPace_Settings::get( 'phone_offline_minutes' ) );

		$notified = ! empty( $prev['notified'] ) && 'offline' === $state;
		if ( self::should_alert( $state, $notified ) ) {
			self::email( $last_seen );
			$notified = true;
		}
		$new = array(
			'state'      => $state,
			'checked_at' => $now,
			'last_seen'  => $last_seen ? $last_seen : null,
			'since'      => isset( $prev['state'] ) && $prev['state'] === $state && ! empty( $prev['since'] ) ? (int) $prev['since'] : $now,
			'notified'   => $notified,
			'message'    => isset( $r['message'] ) ? (string) $r['message'] : '',
		);
		update_option( self::OPTION, $new, false );
		update_option(
			'simpace_gateway_status',
			array(
				'ok'        => ! empty( $r['ok'] ),
				'at'        => $now,
				'ms'        => isset( $r['ms'] ) ? (int) $r['ms'] : 0,
				'message'   => isset( $r['message'] ) ? (string) $r['message'] : '',
				'last_seen' => isset( $r['last_seen'] ) ? (string) $r['last_seen'] : '',
			),
			false
		);
		return $new;
	}

	/**
	 * Email the site admin once per outage.
	 *
	 * @param int|false $last_seen Unix time the phone was last seen.
	 * @return void
	 */
	private static function email( $last_seen ) {
		$to = get_option( 'admin_email' );
		if ( ! $to ) {
			return;
		}
		wp_mail(
			$to,
			/* translators: %s: site name. */
			sprintf( __( '[%s] SIMPace: the phone looks offline', 'simpace' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			sprintf(
				/* translators: 1: minutes of silence allowed, 2: when the phone was last seen, 3: admin URL. */
				__( "The SMS phone has not been seen by the gateway for more than %1\$d minutes (last seen: %2\$s). Messages cannot be sent until it is back online.\n\nCheck that the phone is on, charged, has data or Wi-Fi, and that the SMSGate app is running and not restricted by battery saving.\n\n%3\$s", 'simpace' ),
				(int) SIMPace_Settings::get( 'phone_offline_minutes' ),
				$last_seen ? gmdate( 'Y-m-d H:i', $last_seen ) . ' UTC' : __( 'never', 'simpace' ),
				admin_url( 'admin.php?page=simpace#/health' )
			)
		);
	}
}
