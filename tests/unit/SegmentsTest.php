<?php
use PHPUnit\Framework\TestCase;

class SegmentsTest extends TestCase {

	public function test_empty_message_has_zero_segments() {
		$r = SIMPace_Segments::count( '' );
		$this->assertSame( 0, $r['segments'] );
		$this->assertSame( 'GSM-7', $r['encoding'] );
	}

	public function test_short_gsm_message() {
		$r = SIMPace_Segments::count( 'Hello' );
		$this->assertSame( 'GSM-7', $r['encoding'] );
		$this->assertSame( 5, $r['units'] );
		$this->assertSame( 1, $r['segments'] );
		$this->assertSame( 155, $r['remaining'] );
	}

	public function test_gsm_boundaries() {
		$this->assertSame( 1, SIMPace_Segments::count( str_repeat( 'a', 160 ) )['segments'] );
		$this->assertSame( 2, SIMPace_Segments::count( str_repeat( 'a', 161 ) )['segments'] );
		$this->assertSame( 2, SIMPace_Segments::count( str_repeat( 'a', 306 ) )['segments'] );
		$this->assertSame( 3, SIMPace_Segments::count( str_repeat( 'a', 307 ) )['segments'] );
	}

	public function test_extension_characters_count_double() {
		$this->assertSame( 160, SIMPace_Segments::count( str_repeat( '€', 80 ) )['units'] );
		$this->assertSame( 1, SIMPace_Segments::count( str_repeat( '€', 80 ) )['segments'] );
		$this->assertSame( 2, SIMPace_Segments::count( str_repeat( '€', 81 ) )['segments'] );
		$this->assertSame( 'GSM-7', SIMPace_Segments::count( '€' )['encoding'] );
	}

	public function test_extension_char_is_not_split_across_segments() {
		// The euro (2 septets) does not fit after 152 septets in a 153 part, so it starts part 2.
		// A naive ceil(306 / 153) would say 2 parts; the real answer is 3.
		$r = SIMPace_Segments::count( str_repeat( 'a', 152 ) . '€' . str_repeat( 'b', 152 ) );
		$this->assertSame( 306, $r['units'] );
		$this->assertSame( 3, $r['segments'] );
		// 154 units still fit in one single SMS.
		$this->assertSame( 1, SIMPace_Segments::count( str_repeat( 'a', 152 ) . '€' )['segments'] );
	}

	public function test_curly_quote_flips_to_ucs2() {
		$r = SIMPace_Segments::count( 'It’s ok' );
		$this->assertSame( 'UCS-2', $r['encoding'] );
		$this->assertSame( array( '’' ), $r['non_gsm'] );
		$this->assertSame( 1, $r['segments'] );
	}

	public function test_ucs2_boundaries() {
		$this->assertSame( 1, SIMPace_Segments::count( str_repeat( 'a', 69 ) . '’' )['segments'] );
		$this->assertSame( 2, SIMPace_Segments::count( str_repeat( 'a', 70 ) . '’' )['segments'] );
		$this->assertSame( 2, SIMPace_Segments::count( str_repeat( 'a', 133 ) . '’' )['segments'] );
		$this->assertSame( 3, SIMPace_Segments::count( str_repeat( 'a', 135 ) . '’' )['segments'] );
	}

	public function test_emoji_costs_two_units() {
		$this->assertSame( 70, SIMPace_Segments::count( str_repeat( '😀', 35 ) )['units'] );
		$this->assertSame( 1, SIMPace_Segments::count( str_repeat( '😀', 35 ) )['segments'] );
		$this->assertSame( 2, SIMPace_Segments::count( str_repeat( '😀', 36 ) )['segments'] );
	}

	public function test_emoji_pair_is_not_split_across_segments() {
		$r = SIMPace_Segments::count( str_repeat( 'a', 66 ) . '😀' . str_repeat( 'b', 5 ) );
		$this->assertSame( 'UCS-2', $r['encoding'] );
		$this->assertSame( 2, $r['segments'] );
	}

	public function test_yoruba_letters_need_ucs2_but_basic_accents_do_not() {
		$this->assertSame( 'UCS-2', SIMPace_Segments::count( 'Ẹ kú ọdún' )['encoding'] );
		$this->assertSame( 'GSM-7', SIMPace_Segments::count( 'café ñandù ü' )['encoding'] );
	}

	public function test_newline_is_gsm() {
		$this->assertSame( 'GSM-7', SIMPace_Segments::count( "Line1\nLine2" )['encoding'] );
	}
}
