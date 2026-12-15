<?php
/**
 * Tests for STOP keyword matching.
 *
 * @package SIMPace
 */

use PHPUnit\Framework\TestCase;

/**
 * @covers SIMPace_Stop_Keywords
 */
class StopKeywordsTest extends TestCase {

	private function kw() {
		return SIMPace_Stop_Keywords::parse( SIMPace_Stop_Keywords::DEFAULTS );
	}

	public function test_parse_cleans_and_dedupes() {
		$this->assertSame( array( 'STOP', 'END', 'NO MORE' ), SIMPace_Stop_Keywords::parse( ' stop ,End,, STOP, no  more ' ) );
		$this->assertSame( array(), SIMPace_Stop_Keywords::parse( ' , ' ) );
	}

	public function test_matches_ignores_case_spaces_and_punctuation() {
		foreach ( array( 'STOP', 'stop', ' Stop. ', "STOP!\n", 'unsubscribe', 'stopall' ) as $body ) {
			$this->assertTrue( SIMPace_Stop_Keywords::matches( $body, $this->kw() ), $body );
		}
	}

	public function test_sentences_do_not_match() {
		foreach ( array( "please don't stop the music", 'stop calling me', 'I want to end this', 'okay', '', '   ' ) as $body ) {
			$this->assertFalse( SIMPace_Stop_Keywords::matches( $body, $this->kw() ), $body );
		}
	}

	public function test_custom_keyword_with_spaces() {
		$kw = SIMPace_Stop_Keywords::parse( 'NO MORE' );
		$this->assertTrue( SIMPace_Stop_Keywords::matches( 'no   more', $kw ) );
	}
}
