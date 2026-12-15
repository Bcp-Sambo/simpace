<?php
use PHPUnit\Framework\TestCase;

class MessageStateTest extends TestCase {

	/**
	 * @dataProvider transitions
	 */
	public function test_transition( $current, $event, $expected ) {
		$this->assertSame( $expected, SIMPace_Message_State::next( $current, $event ) );
	}

	public function transitions() {
		return array(
			array( 'queued', 'sent', 'sent' ),
			array( 'queued', 'delivered', 'delivered' ),
			array( 'queued', 'failed', 'failed' ),
			array( 'queued', 'cancelled', 'cancelled' ),
			array( 'sent', 'delivered', 'delivered' ),
			array( 'sent', 'failed', 'failed' ),
			array( 'sent', 'sent', 'sent' ),
			array( 'delivered', 'sent', 'delivered' ),
			array( 'delivered', 'failed', 'delivered' ),
			array( 'delivered', 'delivered', 'delivered' ),
			array( 'failed', 'delivered', 'delivered' ),
			array( 'failed', 'sent', 'failed' ),
			array( 'cancelled', 'sent', 'cancelled' ),
			array( 'cancelled', 'delivered', 'cancelled' ),
			array( 'expired', 'delivered', 'delivered' ),
			array( 'expired', 'failed', 'expired' ),
			array( 'unknown', 'delivered', 'delivered' ),
			array( 'unknown', 'sent', 'sent' ),
			array( 'unknown', 'failed', 'failed' ),
			array( 'queued', 'nonsense', 'queued' ),
		);
	}
}
