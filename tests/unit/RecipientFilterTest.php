<?php
use PHPUnit\Framework\TestCase;

class RecipientFilterTest extends TestCase {

	private function c( $id, $phone, $status = 'active' ) {
		return array( 'id' => $id, 'phone_e164' => $phone, 'status' => $status );
	}

	public function test_excludes_opted_out_invalid_and_duplicates() {
		$r = SIMPace_Recipient_Filter::filter(
			array(
				$this->c( 1, '+2348031111111' ),
				$this->c( 2, '+2348032222222', 'opted_out' ),
				$this->c( 3, '+2348033333333', 'invalid' ),
				$this->c( 4, '+2348031111111' ),
				$this->c( 5, '' ),
				$this->c( 6, '+2348034444444' ),
			)
		);
		$this->assertSame( array( 1, 6 ), array_column( $r['send'], 'id' ) );
		$this->assertSame( 1, $r['opted_out'] );
		$this->assertSame( 2, $r['invalid'] );
		$this->assertSame( 1, $r['duplicates'] );
	}

	public function test_opted_out_wins_over_an_earlier_duplicate_entry_order() {
		$r = SIMPace_Recipient_Filter::filter(
			array( $this->c( 1, '+2348031111111', 'opted_out' ), $this->c( 2, '+2348031111111' ) )
		);
		$this->assertSame( array(), $r['send'] );
		$this->assertSame( 1, $r['opted_out'] );
	}

	public function test_is_allowed_for_single_sends() {
		$this->assertTrue( SIMPace_Recipient_Filter::is_allowed( null ) );
		$this->assertTrue( SIMPace_Recipient_Filter::is_allowed( $this->c( 1, '+1' ) ) );
		$this->assertFalse( SIMPace_Recipient_Filter::is_allowed( $this->c( 1, '+1', 'opted_out' ) ) );
		$this->assertFalse( SIMPace_Recipient_Filter::is_allowed( $this->c( 1, '+1', 'invalid' ) ) );
	}
}
