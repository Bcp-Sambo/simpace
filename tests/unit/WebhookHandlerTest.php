<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/InMemoryStore.php';

class WebhookHandlerTest extends TestCase {

	const NOW = 1800000000;

	private $store;
	private $handler;

	protected function setUp(): void {
		$this->store = new SIMPace_Test_Store();
		$this->store->add_message( array( 'id' => 1 ) );
		$this->handler = new SIMPace_Webhook_Handler(
			$this->store,
			new SIMPace_Retry_Policy( 2, array( 5, 30 ) ),
			function () { return WebhookHandlerTest::NOW; }
		);
	}

	private function env( $event, $payload = array(), $id = 'env-1' ) {
		return array(
			'deviceId' => 'dev1', 'event' => $event, 'id' => $id, 'webhookId' => 'wh1',
			'payload'  => array_merge( array( 'messageId' => 'gw-1', 'recipient' => '+2348031234567' ), $payload ),
		);
	}

	public function test_sent_event_updates_state_and_time() {
		$r = $this->handler->handle( $this->env( 'sms:sent', array( 'sentAt' => '2026-12-14T10:00:00.000+01:00' ) ) );
		$this->assertSame( 'ok', $r['status'] );
		$this->assertSame( 'sent', $this->store->messages[1]['state'] );
		$this->assertSame( '2026-12-14 09:00:00', $this->store->messages[1]['sent_at'] );
	}

	public function test_same_event_twice_is_counted_once() {
		$first  = $this->handler->handle( $this->env( 'sms:delivered' ) );
		$second = $this->handler->handle( $this->env( 'sms:delivered' ) );
		$this->assertSame( 'ok', $first['status'] );
		$this->assertSame( 'duplicate', $second['status'] );
		$this->assertCount( 1, $this->store->events );
		$this->assertSame( 1, $this->store->messages[1]['attempts'] );
	}

	public function test_multipart_delivery_reports_keep_the_first_delivered_time() {
		$this->handler->handle( $this->env( 'sms:delivered', array( 'deliveredAt' => '2026-12-14T10:00:00Z' ), 'part-1' ) );
		$this->handler->handle( $this->env( 'sms:delivered', array( 'deliveredAt' => '2026-12-14T10:05:00Z' ), 'part-2' ) );
		$this->assertSame( 'delivered', $this->store->messages[1]['state'] );
		$this->assertSame( '2026-12-14 10:00:00', $this->store->messages[1]['delivered_at'] );
		$this->assertCount( 2, $this->store->events );
	}

	public function test_late_sent_does_not_undo_delivered() {
		$this->handler->handle( $this->env( 'sms:delivered', array(), 'a' ) );
		$this->handler->handle( $this->env( 'sms:sent', array(), 'b' ) );
		$this->assertSame( 'delivered', $this->store->messages[1]['state'] );
	}

	public function test_failure_schedules_a_retry_with_the_reason_kept() {
		$r = $this->handler->handle( $this->env( 'sms:failed', array( 'reason' => 'RESULT_RIL_GENERIC_ERROR' ) ) );
		$m = $this->store->messages[1];
		$this->assertSame( 'failed', $m['state'] );
		$this->assertSame( 'RESULT_RIL_GENERIC_ERROR', $m['last_error'] );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', self::NOW + 300 ), $m['next_attempt_at'] );
		$this->assertSame( 'retry', $r['decision'] );
	}

	public function test_failure_after_last_retry_gives_up() {
		$this->store->messages[1]['attempts'] = 3;
		$r = $this->handler->handle( $this->env( 'sms:failed', array( 'reason' => 'Network error' ) ) );
		$this->assertSame( 'give_up', $r['decision'] );
		$this->assertNull( $this->store->messages[1]['next_attempt_at'] );
	}

	public function test_invalid_number_marks_the_contact() {
		$this->handler->handle( $this->env( 'sms:failed', array( 'reason' => 'Invalid number' ) ) );
		$this->assertSame( array( 10 ), $this->store->invalid_contacts );
		$this->assertNull( $this->store->messages[1]['next_attempt_at'] );
	}

	public function test_failed_after_delivered_is_ignored() {
		$this->handler->handle( $this->env( 'sms:delivered', array(), 'a' ) );
		$this->handler->handle( $this->env( 'sms:failed', array( 'reason' => 'x' ), 'b' ) );
		$this->assertSame( 'delivered', $this->store->messages[1]['state'] );
	}

	public function test_late_delivery_after_failure_clears_the_retry() {
		$this->handler->handle( $this->env( 'sms:failed', array( 'reason' => 'x' ), 'a' ) );
		$this->handler->handle( $this->env( 'sms:delivered', array(), 'b' ) );
		$this->assertSame( 'delivered', $this->store->messages[1]['state'] );
		$this->assertNull( $this->store->messages[1]['next_attempt_at'] );
	}

	public function test_unknown_message_is_recorded_once() {
		$env = $this->env( 'sms:delivered' );
		$env['payload']['messageId'] = 'nope';
		$this->assertSame( 'unknown_message', $this->handler->handle( $env )['status'] );
		$this->assertSame( 'duplicate', $this->handler->handle( $env )['status'] );
	}

	public function test_rejects_malformed_payloads() {
		$this->assertSame( 'invalid', $this->handler->handle( array( 'payload' => array() ) )['status'] );
		$this->assertSame( 'invalid', $this->handler->handle( array( 'event' => 'sms:sent', 'payload' => 'x' ) )['status'] );
		$bad = $this->env( 'sms:sent' );
		$bad['payload']['messageId'] = array( 'x' );
		$this->assertSame( 'invalid', $this->handler->handle( $bad )['status'] );
		$long = $this->env( 'sms:sent' );
		$long['payload']['messageId'] = str_repeat( 'a', 101 );
		$this->assertSame( 'invalid', $this->handler->handle( $long )['status'] );
	}

	public function test_other_events_are_ignored_without_touching_messages() {
		$r = $this->handler->handle( array( 'event' => 'system:ping', 'id' => 'p', 'payload' => array( 'health' => 'pass' ) ) );
		$this->assertSame( 'ignored', $r['status'] );
		$this->assertSame( 'queued', $this->store->messages[1]['state'] );
	}

	public function test_event_key_is_stable_and_bounded() {
		$k = SIMPace_Webhook_Handler::event_key( $this->env( 'sms:sent' ) );
		$this->assertSame( $k, SIMPace_Webhook_Handler::event_key( $this->env( 'sms:sent' ) ) );
		$this->assertLessThanOrEqual( 64, strlen( $k ) );
		$this->assertNotSame( $k, SIMPace_Webhook_Handler::event_key( $this->env( 'sms:sent', array(), 'env-2' ) ) );
	}
}
