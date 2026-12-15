<?php
/**
 * Queue release maths: chunking, back-pressure, pacing and quiet hours. Pure logic.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides how many pending messages a cron tick may hand to the gateway.
 */
class SIMPace_Queue_Planner {

	/**
	 * How many messages to release this tick.
	 *
	 * @param int  $pending    Messages waiting in SIMPace.
	 * @param int  $queued     Messages already released and not yet sent by the phone.
	 * @param int  $chunk      Chunk size per tick.
	 * @param int  $max_queued Back-pressure limit.
	 * @param bool $blocked    True when paused or inside quiet hours.
	 * @return int
	 */
	public static function release_count( $pending, $queued, $chunk, $max_queued, $blocked = false ) {
		if ( $blocked || $pending <= 0 || $chunk <= 0 ) {
			return 0;
		}
		$headroom = $max_queued - $queued;
		if ( $headroom <= 0 ) {
			return 0;
		}
		return (int) min( $pending, $chunk, $headroom );
	}

	/**
	 * Largest chunk allowed by the per-recipient pacing, given a one-minute tick.
	 *
	 * @param int $chunk        Configured chunk size.
	 * @param int $pace_seconds Minimum seconds between gateway requests (0 = no extra pacing).
	 * @return int
	 */
	public static function per_tick_cap( $chunk, $pace_seconds ) {
		if ( $pace_seconds <= 0 ) {
			return (int) $chunk;
		}
		return (int) min( $chunk, max( 1, intdiv( 60, $pace_seconds ) ) );
	}

	/**
	 * Minutes since midnight for HH:MM.
	 *
	 * @param string $hhmm Time.
	 * @return int
	 */
	public static function minutes( $hhmm ) {
		if ( ! preg_match( '/^(\d{1,2}):(\d{2})$/', (string) $hhmm, $m ) ) {
			return 0;
		}
		return ( (int) $m[1] * 60 ) + (int) $m[2];
	}

	/**
	 * Is the given time inside the quiet window? The window may cross midnight.
	 *
	 * @param int    $now_minutes Minutes since midnight, site time.
	 * @param string $start       Start HH:MM.
	 * @param string $end         End HH:MM (exclusive).
	 * @param bool   $enabled     Quiet hours switch.
	 * @return bool
	 */
	public static function is_quiet( $now_minutes, $start, $end, $enabled = true ) {
		$s = self::minutes( $start );
		$e = self::minutes( $end );
		if ( ! $enabled || $s === $e ) {
			return false;
		}
		if ( $s < $e ) {
			return $now_minutes >= $s && $now_minutes < $e;
		}
		return $now_minutes >= $s || $now_minutes < $e;
	}

	/**
	 * Rough time to send a campaign, using the slower of the phone's delay and our pacing.
	 *
	 * @param int $recipients   Number of messages.
	 * @param int $avg_delay    Average phone delay in seconds.
	 * @param int $pace_seconds Plugin pacing in seconds.
	 * @return int Seconds.
	 */
	public static function estimate_seconds( $recipients, $avg_delay, $pace_seconds ) {
		return (int) max( 0, $recipients ) * (int) max( $avg_delay, $pace_seconds );
	}
}
