<?php
/**
 * Recognises opt-out replies such as STOP.
 *
 * Pure logic: no WordPress calls, so it is unit tested.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * STOP keyword matching.
 */
class SIMPace_Stop_Keywords {

	const DEFAULTS = 'STOP, STOPALL, UNSUBSCRIBE, CANCEL, END, QUIT';

	/**
	 * Turn "stop, Unsubscribe ,END" into a clean upper-case list.
	 *
	 * @param string $setting Comma separated keywords.
	 * @return string[]
	 */
	public static function parse( $setting ) {
		$out = array();
		foreach ( explode( ',', (string) $setting ) as $word ) {
			$word = self::normalise( $word );
			if ( '' !== $word && ! in_array( $word, $out, true ) ) {
				$out[] = $word;
			}
		}
		return $out;
	}

	/**
	 * Is the whole reply an opt-out keyword?
	 *
	 * Only a reply that is the keyword (ignoring case, spaces and punctuation) counts, so
	 * "please don't stop the music" does not opt anyone out.
	 *
	 * @param string   $body     Reply text.
	 * @param string[] $keywords Normalised keywords.
	 * @return bool
	 */
	public static function matches( $body, array $keywords ) {
		$word = self::normalise( $body );
		return '' !== $word && in_array( $word, $keywords, true );
	}

	/**
	 * Upper-case, trim, and drop surrounding punctuation.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function normalise( $text ) {
		$text = trim( (string) $text );
		$text = preg_replace( '/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $text );
		$text = preg_replace( '/\s+/u', ' ', (string) $text );
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( (string) $text, 'UTF-8' ) : strtoupper( (string) $text );
	}
}
