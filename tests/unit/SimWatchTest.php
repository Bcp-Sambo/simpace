<?php
/**
 * Tests for the SIM watch rule.
 *
 * @package SIMPace
 */

use PHPUnit\Framework\TestCase;

/**
 * @covers SIMPace_Sim_Watch
 */
class SimWatchTest extends TestCase {

	private function f( $reason = 'Send result: RESULT_RIL_GENERIC_ERROR' ) {
		return array(
			'state'  => 'failed',
			'reason' => $reason,
		);
	}

	public function test_alerts_on_run_of_radio_failures() {
		$this->assertTrue( SIMPace_Sim_Watch::should_alert( array( $this->f(), $this->f(), $this->f() ), 3 ) );
	}

	public function test_a_delivered_message_in_the_run_prevents_alert() {
		$d = array(
			'state'  => 'delivered',
			'reason' => '',
		);
		$this->assertFalse( SIMPace_Sim_Watch::should_alert( array( $this->f(), $d, $this->f() ), 3 ) );
	}

	public function test_not_enough_history_or_other_reasons_do_not_alert() {
		$this->assertFalse( SIMPace_Sim_Watch::should_alert( array( $this->f(), $this->f() ), 3 ) );
		$this->assertFalse( SIMPace_Sim_Watch::should_alert( array( $this->f(), $this->f( 'Invalid number' ), $this->f() ), 3 ) );
	}

	public function test_threshold_zero_is_off() {
		$this->assertFalse( SIMPace_Sim_Watch::should_alert( array( $this->f(), $this->f(), $this->f() ), 0 ) );
	}
}
