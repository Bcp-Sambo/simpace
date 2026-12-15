<?php
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase {

	/**
	 * @dataProvider valid_numbers
	 */
	public function test_normalises_valid_numbers( $input, $expected, $cc = '234' ) {
		$r = SIMPace_Phone::normalize( $input, $cc );
		$this->assertTrue( $r['ok'], "Expected $input to be valid, got " . $r['reason'] );
		$this->assertSame( $expected, $r['e164'] );
	}

	public function valid_numbers() {
		return array(
			'local with zero'        => array( '08031234567', '+2348031234567' ),
			'local with spaces'      => array( '0803 123 4567', '+2348031234567' ),
			'no leading zero'        => array( '803 123 4567', '+2348031234567' ),
			'plus 234'               => array( '+234 803 123 4567', '+2348031234567' ),
			'234 no plus'            => array( '2348031234567', '+2348031234567' ),
			'brackets and dashes'    => array( '(0803) 123-4567', '+2348031234567' ),
			'double zero prefix'     => array( '00234 803 123 4567', '+2348031234567' ),
			'trunk zero after cc'    => array( '+2340803 123 4567', '+2348031234567' ),
			'dots'                   => array( '0803.123.4567', '+2348031234567' ),
			'other country intl'     => array( '+1 415 555 2671', '+14155552671' ),
			'other default country'  => array( '07911 123456', '+447911123456', '44' ),
		);
	}

	/**
	 * @dataProvider invalid_numbers
	 */
	public function test_rejects_invalid_numbers_with_reason( $input, $reason ) {
		$r = SIMPace_Phone::normalize( $input, '234' );
		$this->assertFalse( $r['ok'] );
		$this->assertSame( $reason, $r['reason'] );
		$this->assertSame( '', $r['e164'] );
	}

	public function invalid_numbers() {
		return array(
			'empty'            => array( '', 'empty' ),
			'spaces only'      => array( '   ', 'empty' ),
			'letters'          => array( 'call me', 'invalid_chars' ),
			'too short'        => array( '12345', 'too_short' ),
			'nigerian 9 digit' => array( '0803123456', 'invalid_length' ),
			'nigerian 11'      => array( '080312345678', 'invalid_length' ),
			'plus 234 short'   => array( '+234803123', 'invalid_length' ),
			'too long intl'    => array( '+1234567890123456', 'too_long' ),
			'plus then zero'   => array( '+0803123456', 'invalid_format' ),
		);
	}

	public function test_dedupe_keeps_first_and_order() {
		$out = SIMPace_Phone::dedupe( array( '+2348031234567', '+2349031234567', '+2348031234567' ) );
		$this->assertSame( array( '+2348031234567', '+2349031234567' ), $out );
	}
}
