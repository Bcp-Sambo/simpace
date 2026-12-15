<?php
/**
 * Tests for schedule parsing.
 *
 * @package SIMPace
 */

use PHPUnit\Framework\TestCase;

/**
 * @covers SIMPace_Schedule
 */
class ScheduleTest extends TestCase {

	private function lagos() {
		return new DateTimeZone( 'Africa/Lagos' ); // UTC+1, no DST.
	}

	public function test_converts_site_time_to_utc() {
		$now = gmmktime( 0, 0, 0, 12, 14, 2026 );
		$ts  = SIMPace_Schedule::to_utc_ts( '2026-12-20T09:30', $this->lagos(), $now );
		$this->assertSame( gmmktime( 8, 30, 0, 12, 20, 2026 ), $ts );
	}

	public function test_trailing_z_means_utc() {
		$now = gmmktime( 0, 0, 0, 12, 14, 2026 );
		$this->assertSame( gmmktime( 9, 30, 0, 12, 20, 2026 ), SIMPace_Schedule::to_utc_ts( '2026-12-20T09:30:00Z', $this->lagos(), $now ) );
	}

	public function test_accepts_space_and_seconds() {
		$now = gmmktime( 0, 0, 0, 12, 14, 2026 );
		$this->assertSame( gmmktime( 8, 30, 15, 12, 20, 2026 ), SIMPace_Schedule::to_utc_ts( '2026-12-20 09:30:15', $this->lagos(), $now ) );
	}

	public function test_rejects_garbage_and_impossible_dates() {
		$now = gmmktime( 0, 0, 0, 12, 14, 2026 );
		$this->assertSame( 'invalid', SIMPace_Schedule::to_utc_ts( 'tomorrow', $this->lagos(), $now ) );
		$this->assertSame( 'invalid', SIMPace_Schedule::to_utc_ts( '2026-02-31T10:00', $this->lagos(), $now ) );
		$this->assertSame( 'invalid', SIMPace_Schedule::to_utc_ts( '', $this->lagos(), $now ) );
	}

	public function test_too_soon_and_too_far() {
		$now = gmmktime( 8, 0, 0, 12, 14, 2026 );
		$this->assertSame( 'too_soon', SIMPace_Schedule::to_utc_ts( '2026-12-14T09:00', $this->lagos(), $now ) );
		$this->assertSame( 'too_far', SIMPace_Schedule::to_utc_ts( '2028-12-14T09:00', $this->lagos(), $now ) );
		$this->assertIsInt( SIMPace_Schedule::to_utc_ts( '2026-12-14T09:05', $this->lagos(), $now ) );
	}
}
