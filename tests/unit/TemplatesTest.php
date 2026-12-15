<?php
/**
 * Tests for template list logic.
 *
 * @package SIMPace
 */

use PHPUnit\Framework\TestCase;

/**
 * @covers SIMPace_Templates
 */
class TemplatesTest extends TestCase {

	public function test_new_templates_get_increasing_ids_and_go_first() {
		$a = SIMPace_Templates::apply_save( array(), 'Welcome', 'Hi {first_name}' );
		$b = SIMPace_Templates::apply_save( $a['list'], 'Reminder', 'Practice at 5' );
		$this->assertSame( 1, $a['template']['id'] );
		$this->assertSame( 2, $b['template']['id'] );
		$this->assertSame( 'Reminder', $b['list'][0]['name'] );
		$this->assertCount( 2, $b['list'] );
	}

	public function test_ids_are_not_reused_after_delete() {
		$a   = SIMPace_Templates::apply_save( array(), 'A', 'a' );
		$b   = SIMPace_Templates::apply_save( $a['list'], 'B', 'b' );
		$del = SIMPace_Templates::apply_delete( $b['list'], 1 );
		$c   = SIMPace_Templates::apply_save( $del, 'C', 'c' );
		$this->assertSame( 3, $c['template']['id'] );
	}

	public function test_update_replaces_in_place() {
		$a = SIMPace_Templates::apply_save( array(), 'A', 'old' );
		$u = SIMPace_Templates::apply_save( $a['list'], 'A2', 'new', 1 );
		$this->assertSame( 'new', $u['list'][0]['body'] );
		$this->assertCount( 1, $u['list'] );
		$this->assertSame( 'missing', SIMPace_Templates::apply_save( $a['list'], 'X', 'x', 99 ) );
	}

	public function test_validation() {
		$this->assertSame( 'name', SIMPace_Templates::apply_save( array(), '  ', 'x' ) );
		$this->assertSame( 'body', SIMPace_Templates::apply_save( array(), 'n', '  ' ) );
		$this->assertSame( 'name_long', SIMPace_Templates::apply_save( array(), str_repeat( 'a', 81 ), 'x' ) );
		$this->assertSame( 'body_long', SIMPace_Templates::apply_save( array(), 'n', str_repeat( 'a', 1601 ) ) );
	}

	public function test_limit() {
		$list = array();
		for ( $i = 1; $i <= SIMPace_Templates::MAX; $i++ ) {
			$list[] = array(
				'id'   => $i,
				'name' => 'n',
				'body' => 'b',
			);
		}
		$this->assertSame( 'limit', SIMPace_Templates::apply_save( $list, 'one more', 'x' ) );
	}

	public function test_delete_unknown_returns_null() {
		$this->assertNull( SIMPace_Templates::apply_delete( array(), 5 ) );
	}
}
