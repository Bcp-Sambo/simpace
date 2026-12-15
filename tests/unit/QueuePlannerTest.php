<?php
use PHPUnit\Framework\TestCase;

class QueuePlannerTest extends TestCase {

	public function test_releases_a_full_chunk_when_there_is_room() {
		$this->assertSame( 20, SIMPace_Queue_Planner::release_count( 214, 0, 20, 100 ) );
	}

	public function test_releases_only_what_is_pending() {
		$this->assertSame( 14, SIMPace_Queue_Planner::release_count( 14, 0, 20, 100 ) );
		$this->assertSame( 0, SIMPace_Queue_Planner::release_count( 0, 0, 20, 100 ) );
	}

	public function test_back_pressure_stops_release_at_the_limit() {
		$this->assertSame( 0, SIMPace_Queue_Planner::release_count( 50, 100, 20, 100 ) );
		$this->assertSame( 0, SIMPace_Queue_Planner::release_count( 50, 140, 20, 100 ) );
	}

	public function test_never_exceeds_headroom() {
		$this->assertSame( 5, SIMPace_Queue_Planner::release_count( 50, 95, 20, 100 ) );
	}

	public function test_blocked_releases_nothing() {
		$this->assertSame( 0, SIMPace_Queue_Planner::release_count( 50, 0, 20, 100, true ) );
	}

	public function test_negative_inputs_are_safe() {
		$this->assertSame( 0, SIMPace_Queue_Planner::release_count( -5, 0, 20, 100 ) );
		$this->assertSame( 0, SIMPace_Queue_Planner::release_count( 10, 0, 0, 100 ) );
	}

	public function test_per_tick_cap_follows_pacing() {
		$this->assertSame( 20, SIMPace_Queue_Planner::per_tick_cap( 20, 0 ) );
		$this->assertSame( 6, SIMPace_Queue_Planner::per_tick_cap( 20, 10 ) );
		$this->assertSame( 1, SIMPace_Queue_Planner::per_tick_cap( 20, 120 ) );
		$this->assertSame( 5, SIMPace_Queue_Planner::per_tick_cap( 5, 3 ) );
	}

	public function test_quiet_hours_overnight_window() {
		$m = function ( $hhmm ) { return SIMPace_Queue_Planner::minutes( $hhmm ); };
		$this->assertTrue( SIMPace_Queue_Planner::is_quiet( $m( '21:00' ), '21:00', '07:00' ) );
		$this->assertTrue( SIMPace_Queue_Planner::is_quiet( $m( '23:59' ), '21:00', '07:00' ) );
		$this->assertTrue( SIMPace_Queue_Planner::is_quiet( $m( '00:00' ), '21:00', '07:00' ) );
		$this->assertTrue( SIMPace_Queue_Planner::is_quiet( $m( '06:59' ), '21:00', '07:00' ) );
		$this->assertFalse( SIMPace_Queue_Planner::is_quiet( $m( '07:00' ), '21:00', '07:00' ) );
		$this->assertFalse( SIMPace_Queue_Planner::is_quiet( $m( '12:00' ), '21:00', '07:00' ) );
		$this->assertFalse( SIMPace_Queue_Planner::is_quiet( $m( '20:59' ), '21:00', '07:00' ) );
	}

	public function test_quiet_hours_same_day_window_and_disabled() {
		$this->assertTrue( SIMPace_Queue_Planner::is_quiet( 13 * 60, '12:00', '14:00' ) );
		$this->assertFalse( SIMPace_Queue_Planner::is_quiet( 15 * 60, '12:00', '14:00' ) );
		$this->assertFalse( SIMPace_Queue_Planner::is_quiet( 22 * 60, '21:00', '07:00', false ) );
		$this->assertFalse( SIMPace_Queue_Planner::is_quiet( 22 * 60, '08:00', '08:00' ) );
	}

	public function test_estimate_uses_the_slower_of_phone_delay_and_pacing() {
		$this->assertSame( 2674, SIMPace_Queue_Planner::estimate_seconds( 191, 14, 0 ) );
		$this->assertSame( 1910, SIMPace_Queue_Planner::estimate_seconds( 191, 5, 10 ) );
		$this->assertSame( 0, SIMPace_Queue_Planner::estimate_seconds( 0, 14, 0 ) );
	}
}
