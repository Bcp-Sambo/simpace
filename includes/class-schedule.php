<?php
/**
 * Parsing and validating a chosen send time.
 *
 * Pure logic: no WordPress calls, so it is unit tested.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Converts a time typed in the site's timezone to a UTC timestamp.
 */
class SIMPace_Schedule {

	const MIN_LEAD = 120;

	const MAX_LEAD = 31536000;

	/**
	 * Convert "2026-12-20T09:30" (site time), or "2026-12-20T08:30:00Z" (UTC), to a UTC timestamp.
	 *
	 * @param string       $local Local date and time.
	 * @param DateTimeZone $tz    Site timezone.
	 * @param int          $now   Current UTC timestamp.
	 * @return int|string Timestamp, or an error code: invalid, too_soon, too_far.
	 */
	public static function to_utc_ts( $local, DateTimeZone $tz, $now ) {
		$local = trim( str_replace( 'T', ' ', (string) $local ) );
		if ( '' !== $local && 'Z' === substr( $local, -1 ) ) {
			// A trailing Z means the time is already UTC (sent by the app from the browser's clock).
			$local = rtrim( substr( $local, 0, -1 ) );
			$tz    = new DateTimeZone( 'UTC' );
		}
		$dt = false;
		foreach ( array( 'Y-m-d H:i', 'Y-m-d H:i:s' ) as $format ) {
			$try = DateTimeImmutable::createFromFormat( '!' . $format, $local, $tz );
			$err = DateTimeImmutable::getLastErrors();
			if ( $try && ( ! $err || ( 0 === $err['warning_count'] && 0 === $err['error_count'] ) ) ) {
				$dt = $try;
				break;
			}
		}
		if ( ! $dt ) {
			return 'invalid';
		}
		$ts = $dt->getTimestamp();
		if ( $ts < (int) $now + self::MIN_LEAD ) {
			return 'too_soon';
		}
		if ( $ts > (int) $now + self::MAX_LEAD ) {
			return 'too_far';
		}
		return $ts;
	}
}
