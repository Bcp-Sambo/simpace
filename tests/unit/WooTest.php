<?php
/**
 * Tests for the WooCommerce sync helpers.
 *
 * @package SIMPace
 */

use PHPUnit\Framework\TestCase;

/**
 * @covers SIMPace_Woo
 */
class WooTest extends TestCase {

	public function test_to_international() {
		$this->assertSame( '+2348031234567', SIMPace_Woo::to_international( '0803 123 4567', '234' ) );
		$this->assertSame( '+447700900123', SIMPace_Woo::to_international( '07700 900123', '44' ) );
		$this->assertSame( '+2348031234567', SIMPace_Woo::to_international( '+2348031234567', '44' ) );
		$this->assertSame( '+447700900123', SIMPace_Woo::to_international( '00447700900123', '234' ) );
		$this->assertSame( '+2348031234567', SIMPace_Woo::to_international( '2348031234567', '234' ) );
		$this->assertSame( '08031234567', SIMPace_Woo::to_international( '08031234567', '' ) );
		$this->assertSame( '', SIMPace_Woo::to_international( '  ', '234' ) );
	}

	public function test_row_from_order_uses_country_calling_code() {
		$order = new class() {
			public function get_billing_country() {
				return 'GB';
			}
			public function get_billing_first_name() {
				return 'Ann';
			}
			public function get_billing_last_name() {
				return 'Lee';
			}
			public function get_billing_email() {
				return 'ann@example.test';
			}
			public function get_billing_phone() {
				return '07700 900123';
			}
		};
		$row   = SIMPace_Woo::row_from_order(
			$order,
			function ( $country ) {
				return 'GB' === $country ? '44' : '';
			}
		);
		$this->assertSame( '+447700900123', $row['phone'] );
		$this->assertSame( 'Ann', $row['first_name'] );
		$this->assertSame( 'ann@example.test', $row['email'] );
	}
}
