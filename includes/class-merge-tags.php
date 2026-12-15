<?php
/**
 * Merge tags such as {first_name} or {first_name|friend} in message text.
 *
 * Pure logic: no WordPress calls, so it is unit tested.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders merge tags per recipient.
 */
class SIMPace_Merge_Tags {

	const TAGS = array( 'first_name', 'last_name', 'name', 'group' );

	const PATTERN = '/\{\s*([a-z_]+)\s*(?:\|([^{}]*))?\}/i';

	/**
	 * Replace tags using a contact and group name.
	 *
	 * @param string     $text       Text with tags.
	 * @param array|null $contact    Contact row (first_name, last_name) or null.
	 * @param string     $group_name Group name or empty.
	 * @return string
	 */
	public static function render( $text, $contact = null, $group_name = '' ) {
		$first = is_array( $contact ) && isset( $contact['first_name'] ) ? trim( (string) $contact['first_name'] ) : '';
		$last  = is_array( $contact ) && isset( $contact['last_name'] ) ? trim( (string) $contact['last_name'] ) : '';
		$vars  = array(
			'first_name' => $first,
			'last_name'  => $last,
			'name'       => trim( $first . ' ' . $last ),
			'group'      => trim( (string) $group_name ),
		);
		$blank = false;
		$out   = preg_replace_callback(
			self::PATTERN,
			function ( $m ) use ( $vars, &$blank ) {
				$tag = strtolower( $m[1] );
				if ( ! isset( $vars[ $tag ] ) ) {
					return $m[0]; // Unknown tag: leave it so the sender notices.
				}
				if ( '' !== $vars[ $tag ] ) {
					return $vars[ $tag ];
				}
				if ( isset( $m[2] ) && '' !== trim( $m[2] ) ) {
					return trim( $m[2] );
				}
				$blank = true;
				return '';
			},
			(string) $text
		);
		if ( $blank ) {
			// Tidy the gap an empty tag leaves: "Hello , come" becomes "Hello, come".
			$out = preg_replace( '/[ \t]{2,}/', ' ', $out );
			$out = preg_replace( '/[ \t]+([,.!?;:])/', '$1', $out );
		}
		return $out;
	}

	/**
	 * Tags in the text that are not supported.
	 *
	 * @param string $text Text.
	 * @return string[] Unknown tag names as written, e.g. {firstname}.
	 */
	public static function unknown( $text ) {
		$found = array();
		if ( preg_match_all( self::PATTERN, (string) $text, $all, PREG_SET_ORDER ) ) {
			foreach ( $all as $m ) {
				if ( ! in_array( strtolower( $m[1] ), self::TAGS, true ) ) {
					$found[ $m[0] ] = true;
				}
			}
		}
		return array_keys( $found );
	}
}
