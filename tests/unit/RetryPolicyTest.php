<?php
use PHPUnit\Framework\TestCase;

class RetryPolicyTest extends TestCase {

	private function policy( $max = 2, $delays = array( 5, 30 ) ) {
		return new SIMPace_Retry_Policy( $max, $delays );
	}

	public function test_generic_radio_error_is_retryable_by_default() {
		$d = $this->policy()->decide( 'failed', 1, 'RESULT_RIL_GENERIC_ERROR', 1000 );
		$this->assertSame( 'retry', $d['action'] );
	}

	public function test_backoff_uses_configured_delays_in_minutes() {
		$p = $this->policy();
		$this->assertSame( 1000 + 300, $p->decide( 'failed', 1, 'Network error', 1000 )['next_attempt_ts'] );
		$this->assertSame( 1000 + 1800, $p->decide( 'failed', 2, 'Network error', 1000 )['next_attempt_ts'] );
	}

	public function test_gives_up_after_max_retries() {
		$this->assertSame( 'give_up', $this->policy()->decide( 'failed', 3, 'Network error', 1000 )['action'] );
		$this->assertSame( 'give_up', $this->policy( 0 )->decide( 'failed', 1, 'Network error', 1000 )['action'] );
	}

	public function test_last_delay_is_reused_when_more_retries_than_delays() {
		$p = $this->policy( 4, array( 5, 30 ) );
		$this->assertSame( 1000 + 1800, $p->decide( 'failed', 4, 'x', 1000 )['next_attempt_ts'] );
	}

	public function test_invalid_number_is_permanent_and_marks_contact() {
		$d = $this->policy()->decide( 'failed', 1, 'Invalid number', 1000 );
		$this->assertSame( 'mark_invalid', $d['action'] );
	}

	public function test_unknown_and_expired_never_auto_retry() {
		$this->assertSame( 'none', $this->policy()->decide( 'unknown', 1, '', 1000 )['action'] );
		$this->assertSame( 'none', $this->policy()->decide( 'expired', 1, '', 1000 )['action'] );
		$this->assertSame( 'none', $this->policy()->decide( 'delivered', 1, '', 1000 )['action'] );
	}

	public function test_patterns_are_configurable() {
		$p = new SIMPace_Retry_Policy( 2, array( 5 ), array( 'barred' ) );
		$this->assertSame( 'mark_invalid', $p->decide( 'failed', 1, 'Recipient BARRED', 1000 )['action'] );
		$this->assertSame( 'retry', $p->decide( 'failed', 1, 'Invalid number', 1000 )['action'] );
	}

	public function test_parse_delays() {
		$this->assertSame( array( 5, 30 ), SIMPace_Retry_Policy::parse_delays( '5, 30' ) );
		$this->assertSame( array( 5 ), SIMPace_Retry_Policy::parse_delays( '' ) );
		$this->assertSame( array( 10 ), SIMPace_Retry_Policy::parse_delays( 'x,10,-4' ) );
	}
}
