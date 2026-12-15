<?php
/**
 * Tests for the pure parts of reports.
 *
 * @package SIMPace
 */

use PHPUnit\Framework\TestCase;

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Test stand-in for WP_Error.
	 */
	class WP_Error { // phpcs:ignore
		public function __construct( $code = '', $message = '', $data = '' ) {} // phpcs:ignore
	}
}
if ( ! function_exists( '__' ) ) {
	/**
	 * Test stand-in for the translation function.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function __( $text ) { // phpcs:ignore
		return $text;
	}
}

/**
 * @covers SIMPace_Reports
 */
class ReportsTest extends TestCase {

	public function test_rates_leave_out_cancelled_and_handle_empty() {
		$r = SIMPace_Reports::rates(
			array(
				'delivered' => 8,
				'failed'    => 1,
				'expired'   => 1,
				'cancelled' => 50,
				'queued'    => 4,
			)
		);
		$this->assertSame( 10, $r['finished'] );
		$this->assertSame( 80.0, $r['delivery_rate'] );
		$this->assertSame( 20.0, $r['failure_rate'] );
		$this->assertNull( SIMPace_Reports::rates( array() )['delivery_rate'] );
	}

	public function test_range_defaults_to_thirty_days_in_site_time() {
		$tz = new DateTimeZone( 'Africa/Lagos' );
		$r  = SIMPace_Reports::range( '', '', $tz, strtotime( '2026-03-31 12:00:00 UTC' ) );
		$this->assertSame( '2026-03-31', $r['to'] );
		$this->assertSame( '2026-03-02', $r['from'] );
		$this->assertSame( 30, $r['days'] );
		$this->assertSame( '2026-03-01 23:00:00', $r['from_utc'] ); // Lagos is UTC+1.
		$this->assertSame( '2026-03-31 22:59:59', $r['to_utc'] );
	}

	public function test_range_rejects_bad_input() {
		$tz = new DateTimeZone( 'UTC' );
		$this->assertInstanceOf( 'WP_Error', SIMPace_Reports::range( 'nope', '2026-01-01', $tz, 0 ) );
		$this->assertInstanceOf( 'WP_Error', SIMPace_Reports::range( '2026-02-01', '2026-01-01', $tz, 0 ) );
		$this->assertInstanceOf( 'WP_Error', SIMPace_Reports::range( '2024-01-01', '2026-01-01', $tz, 0 ) );
		$this->assertIsArray( SIMPace_Reports::range( '2026-01-01', '2026-01-01', $tz, 0 ) );
	}

	public function test_fill_days_adds_missing_days() {
		$rows = array(
			array(
				'day'       => '2026-01-02',
				'total'     => 5,
				'delivered' => 4,
				'failed'    => 1,
			),
		);
		$out  = SIMPace_Reports::fill_days( $rows, '2026-01-01', 3 );
		$this->assertCount( 3, $out );
		$this->assertSame( 0, $out[0]['total'] );
		$this->assertSame( 5, $out[1]['total'] );
		$this->assertSame( '2026-01-03', $out[2]['day'] );
	}
}
