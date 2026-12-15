<?php
/**
 * Tests for health evaluation.
 *
 * @package SIMPace
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( '__' ) ) {
	/**
	 * Test stand-in for the WordPress translation function.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function __( $text ) { // phpcs:ignore
		return $text;
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * Test stand-in for wp_parse_url.
	 *
	 * @param string $url URL.
	 * @return array|false
	 */
	function wp_parse_url( $url ) { // phpcs:ignore
		return parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	}
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

/**
 * @covers SIMPace_Health
 */
class HealthTest extends TestCase {

	private function status( array $facts, $id ) {
		foreach ( SIMPace_Health::evaluate( $facts ) as $c ) {
			if ( $c['id'] === $id ) {
				return $c['status'];
			}
		}
		return null;
	}

	private function good() {
		return array(
			'configured'       => true,
			'https'            => true,
			'tick_age'         => 30,
			'webhook_age'      => 60,
			'check_ok'         => true,
			'hooks_registered' => true,
		);
	}

	public function test_healthy_site_is_all_ok() {
		$checks = SIMPace_Health::evaluate( $this->good() );
		$this->assertSame( 'ok', SIMPace_Health::overall( $checks ) );
	}

	public function test_missing_login_fails() {
		$this->assertSame( 'fail', $this->status( array_merge( $this->good(), array( 'configured' => false ) ), 'account' ) );
	}

	public function test_queue_never_ran_or_stale_fails() {
		$this->assertSame( 'fail', $this->status( array_merge( $this->good(), array( 'tick_age' => null ) ), 'cron' ) );
		$this->assertSame( 'fail', $this->status( array_merge( $this->good(), array( 'tick_age' => 900 ) ), 'cron' ) );
		$this->assertSame( 'ok', $this->status( $this->good(), 'cron' ) );
	}

	public function test_webhook_states() {
		$this->assertSame( 'fail', $this->status( array_merge( $this->good(), array( 'https' => false ) ), 'webhook' ) );
		$this->assertSame( 'fail', $this->status( array_merge( $this->good(), array( 'hooks_registered' => false ) ), 'webhook' ) );
		$this->assertSame( 'warn', $this->status( array_merge( $this->good(), array( 'webhook_age' => null ) ), 'webhook' ) );
		$this->assertSame( 'warn', $this->status( array_merge( $this->good(), array( 'webhook_age' => 200000, 'sent_24h' => 3 ) ), 'webhook' ) );
		$this->assertSame( 'ok', $this->status( array_merge( $this->good(), array( 'mock' => true, 'https' => false ) ), 'webhook' ) );
	}

	public function test_failure_rate_thresholds() {
		$this->assertSame( 'ok', $this->status( array_merge( $this->good(), array( 'sent_7d' => 20, 'failure_rate_7d' => 5.0 ) ), 'failures' ) );
		$this->assertSame( 'warn', $this->status( array_merge( $this->good(), array( 'sent_7d' => 20, 'failure_rate_7d' => 25.0 ) ), 'failures' ) );
		$this->assertSame( 'fail', $this->status( array_merge( $this->good(), array( 'sent_7d' => 20, 'failure_rate_7d' => 60.0 ) ), 'failures' ) );
		$this->assertSame( 'ok', $this->status( array_merge( $this->good(), array( 'sent_7d' => 2, 'failure_rate_7d' => 100.0 ) ), 'failures' ) );
	}

	public function test_stuck_queue_is_a_warning_unless_quiet_hours() {
		$this->assertSame( 'warn', $this->status( array_merge( $this->good(), array( 'oldest_pending_age' => 3000 ) ), 'queue' ) );
		$this->assertSame( 'ok', $this->status( array_merge( $this->good(), array( 'oldest_pending_age' => 3000, 'quiet_now' => true ) ), 'queue' ) );
	}

	public function test_sim_alert_and_missing_sodium() {
		$this->assertSame( 'fail', $this->status( array_merge( $this->good(), array( 'sim_alert' => true ) ), 'sim' ) );
		$this->assertSame( 'warn', $this->status( array_merge( $this->good(), array( 'sodium' => false ) ), 'crypto' ) );
		$this->assertNull( $this->status( $this->good(), 'sim' ) );
	}

	public function test_insecure_gateway_url() {
		$this->assertTrue( SIMPace_Health::is_insecure_url( 'http://sms.example.com' ) );
		$this->assertFalse( SIMPace_Health::is_insecure_url( 'https://sms.example.com' ) );
		$this->assertFalse( SIMPace_Health::is_insecure_url( 'http://192.168.1.5:8080' ) );
		$this->assertFalse( SIMPace_Health::is_insecure_url( 'http://localhost:8080' ) );
		$this->assertSame( 'warn', $this->status( array_merge( $this->good(), array( 'gateway_insecure' => true ) ), 'transport' ) );
	}

	public function test_overall_is_the_worst_status() {
		$this->assertSame( 'fail', SIMPace_Health::overall( array( array( 'status' => 'ok' ), array( 'status' => 'warn' ), array( 'status' => 'fail' ) ) ) );
		$this->assertSame( 'warn', SIMPace_Health::overall( array( array( 'status' => 'ok' ), array( 'status' => 'warn' ) ) ) );
	}
}
