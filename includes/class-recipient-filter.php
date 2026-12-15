<?php
/**
 * Recipient filtering: opt-out, invalid numbers and duplicates. Pure logic.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every send path runs its recipients through here.
 */
class SIMPace_Recipient_Filter {

	/**
	 * Filter a list of contact rows.
	 *
	 * @param array[] $contacts Rows with id, phone_e164 and status.
	 * @return array{send:array[],opted_out:int,invalid:int,duplicates:int}
	 */
	public static function filter( array $contacts ) {
		$blocked = array();
		foreach ( $contacts as $c ) {
			$phone = isset( $c['phone_e164'] ) ? (string) $c['phone_e164'] : '';
			$state = isset( $c['status'] ) ? (string) $c['status'] : 'active';
			if ( '' !== $phone && in_array( $state, array( 'opted_out', 'invalid' ), true ) ) {
				// Opted out beats invalid if both ever apply to the same number.
				if ( ! isset( $blocked[ $phone ] ) || 'opted_out' === $state ) {
					$blocked[ $phone ] = $state;
				}
			}
		}

		$out     = array(
			'send'       => array(),
			'opted_out'  => 0,
			'invalid'    => 0,
			'duplicates' => 0,
		);
		$seen    = array();
		$counted = array();
		foreach ( $contacts as $c ) {
			$phone = isset( $c['phone_e164'] ) ? (string) $c['phone_e164'] : '';
			if ( '' === $phone ) {
				++$out['invalid'];
				continue;
			}
			if ( isset( $blocked[ $phone ] ) ) {
				if ( ! isset( $counted[ $phone ] ) ) {
					$counted[ $phone ] = true;
					++$out[ $blocked[ $phone ] ];
				}
				continue;
			}
			if ( isset( $seen[ $phone ] ) ) {
				++$out['duplicates'];
				continue;
			}
			$seen[ $phone ] = true;
			$out['send'][]  = $c;
		}
		return $out;
	}

	/**
	 * May we message this contact? A number with no contact row is allowed.
	 *
	 * @param array|null $contact Contact row or null.
	 * @return bool
	 */
	public static function is_allowed( $contact ) {
		if ( null === $contact ) {
			return true;
		}
		return ! in_array( isset( $contact['status'] ) ? $contact['status'] : 'active', array( 'opted_out', 'invalid' ), true );
	}
}
