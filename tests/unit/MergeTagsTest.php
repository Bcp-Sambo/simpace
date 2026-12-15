<?php
/**
 * Tests for merge tags.
 *
 * @package SIMPace
 */

use PHPUnit\Framework\TestCase;

/**
 * @covers SIMPace_Merge_Tags
 */
class MergeTagsTest extends TestCase {

	private $c = array(
		'first_name' => 'Ada',
		'last_name'  => 'Obi',
	);

	public function test_basic_tags() {
		$this->assertSame( 'Hi Ada Obi (Ada, Obi) from Choir', SIMPace_Merge_Tags::render( 'Hi {name} ({first_name}, {last_name}) from {group}', $this->c, 'Choir' ) );
	}

	public function test_case_and_spaces_are_forgiving() {
		$this->assertSame( 'Hi Ada', SIMPace_Merge_Tags::render( 'Hi { First_Name }', $this->c ) );
	}

	public function test_fallback_used_when_empty() {
		$this->assertSame( 'Hi friend', SIMPace_Merge_Tags::render( 'Hi {first_name|friend}', array( 'first_name' => '' ) ) );
		$this->assertSame( 'Hi friend', SIMPace_Merge_Tags::render( 'Hi {first_name|friend}', null ) );
		$this->assertSame( 'Hi Ada', SIMPace_Merge_Tags::render( 'Hi {first_name|friend}', $this->c ) );
	}

	public function test_empty_tag_without_fallback_tidies_spacing() {
		$this->assertSame( 'Hello, come early', SIMPace_Merge_Tags::render( 'Hello {first_name}, come early', array() ) );
		$this->assertSame( 'Hello there', SIMPace_Merge_Tags::render( 'Hello {first_name} there', array() ) );
	}

	public function test_text_without_blank_tags_is_not_reformatted() {
		$this->assertSame( 'Hi  Ada !', SIMPace_Merge_Tags::render( 'Hi  {first_name} !', $this->c ) );
	}

	public function test_unknown_tags_are_left_and_reported() {
		$this->assertSame( 'Hi {firstname}', SIMPace_Merge_Tags::render( 'Hi {firstname}', $this->c ) );
		$this->assertSame( array( '{firstname}' ), SIMPace_Merge_Tags::unknown( 'Hi {firstname} {first_name} {firstname}' ) );
	}

	public function test_values_containing_braces_are_not_re_expanded() {
		$this->assertSame( 'Hi {last_name}', SIMPace_Merge_Tags::render( 'Hi {first_name}', array( 'first_name' => '{last_name}', 'last_name' => 'X' ) ) );
	}
}
