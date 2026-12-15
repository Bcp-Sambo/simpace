<?php
/**
 * Tests for the phone watch decisions.
 *
 * @package SIMPace
 */

use PHPUnit\Framework\TestCase;

/**
 * @covers SIMPace_Phone_Watch
 */
class PhoneWatchTest extends TestCase {

	public function test_online_when_seen_recently() {
		$this->assertSame( 'online', SIMPace_Phone_Watch::classify( true, 1000 - 600, null, 1000, 30 ) );
	}

	public function test_offline_when_silent_longer_than_threshold() {
		$this->assertSame( 'offline', SIMPace_Phone_Watch::classify( true, 1000, null, 5000, 30 ) );
	}

	public function test_a_recent_webhook_counts_as_life() {
		$this->assertSame( 'online', SIMPace_Phone_Watch::classify( true, 1000, 4900, 5000, 30 ) );
	}

	public function test_unreachable_gateway_is_not_blamed_on_the_phone() {
		$this->assertSame( 'unreachable', SIMPace_Phone_Watch::classify( false, null, null, 5000, 30 ) );
	}

	public function test_never_seen_is_unknown() {
		$this->assertSame( 'unknown', SIMPace_Phone_Watch::classify( true, null, null, 5000, 30 ) );
	}

	public function test_alert_once_per_outage() {
		$this->assertTrue( SIMPace_Phone_Watch::should_alert( 'offline', false ) );
		$this->assertFalse( SIMPace_Phone_Watch::should_alert( 'offline', true ) );
		$this->assertFalse( SIMPace_Phone_Watch::should_alert( 'online', false ) );
		$this->assertFalse( SIMPace_Phone_Watch::should_alert( 'unreachable', false ) );
	}
}
