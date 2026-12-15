<?php
/**
 * Phone number normalisation. Pure logic, no WordPress calls.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns whatever an admin typed into E.164, or says why it cannot.
 */
class SIMPace_Phone {

	/**
	 * Known national-number lengths by country code. Countries not listed accept 6 to 12 digits.
	 *
	 * @var array<string,int[]>
	 */
	const NATIONAL_LENGTHS = array(
		'234' => array( 10 ),
		'1'   => array( 10 ),
	);

	/**
	 * Normalise a number.
	 *
	 * Reason codes: empty, invalid_chars, invalid_format, too_short, too_long, invalid_length.
	 *
	 * @param string $input        Number as typed.
	 * @param string $country_code Default country code, digits only (for example 234).
	 * @return array{ok:bool,e164:string,reason:string}
	 */
	public static function normalize( $input, $country_code = '234' ) {
		$raw = trim( (string) $input );
		if ( '' === $raw ) {
			return self::fail( 'empty' );
		}
		if ( preg_match( '/[^\d\s+\-().]/u', $raw ) ) {
			return self::fail( 'invalid_chars' );
		}
		$plus_count = substr_count( $raw, '+' );
		$has_plus   = 0 === strpos( $raw, '+' );
		if ( $plus_count > 1 || ( 1 === $plus_count && ! $has_plus ) ) {
			return self::fail( 'invalid_chars' );
		}

		$digits = preg_replace( '/\D+/', '', $raw );
		if ( '' === $digits ) {
			return self::fail( 'empty' );
		}
		$cc = preg_replace( '/\D+/', '', (string) $country_code );

		if ( ! $has_plus && 0 === strpos( $digits, '00' ) ) {
			$digits   = substr( $digits, 2 );
			$has_plus = true;
		}

		if ( $has_plus ) {
			if ( '' === $digits || '0' === $digits[0] ) {
				return self::fail( 'invalid_format' );
			}
			// Trunk zero typed after the default country code, for example +234 0803...
			if ( '' !== $cc && 0 === strpos( $digits, $cc . '0' ) ) {
				$digits = $cc . substr( $digits, strlen( $cc ) + 1 );
			}
			return self::finish( $digits, null );
		}

		if ( '0' === $digits[0] ) {
			$national = substr( $digits, 1 );
			return self::finish( $cc . $national, strlen( $national ) );
		}

		if ( '' !== $cc && 0 === strpos( $digits, $cc ) ) {
			$rest_len = strlen( $digits ) - strlen( $cc );
			if ( self::length_ok( $cc, $rest_len ) ) {
				return self::finish( $digits, $rest_len );
			}
		}

		return self::finish( $cc . $digits, strlen( $digits ) );
	}

	/**
	 * Remove duplicates, keeping the first occurrence and the order.
	 *
	 * @param string[] $numbers E.164 numbers.
	 * @return string[]
	 */
	public static function dedupe( array $numbers ) {
		return array_values( array_unique( $numbers ) );
	}

	/**
	 * Validate the length once the full digit string is known.
	 *
	 * @param string   $digits   Full number without plus.
	 * @param int|null $national National part length if known.
	 * @return array
	 */
	private static function finish( $digits, $national ) {
		if ( null !== $national && $national < 6 ) {
			return self::fail( 'too_short' );
		}
		$len = strlen( $digits );
		if ( $len > 15 ) {
			return self::fail( 'too_long' );
		}
		if ( $len < 8 ) {
			return self::fail( 'too_short' );
		}
		foreach ( self::NATIONAL_LENGTHS as $code => $lengths ) {
			$code = (string) $code;
			if ( 0 === strpos( $digits, $code ) && ! in_array( $len - strlen( $code ), $lengths, true ) ) {
				return self::fail( 'invalid_length' );
			}
		}
		return array(
			'ok'     => true,
			'e164'   => '+' . $digits,
			'reason' => '',
		);
	}

	/**
	 * Is a national length plausible for this country code?
	 *
	 * @param string $cc  Country code.
	 * @param int    $len National length.
	 * @return bool
	 */
	private static function length_ok( $cc, $len ) {
		if ( isset( self::NATIONAL_LENGTHS[ $cc ] ) ) {
			return in_array( $len, self::NATIONAL_LENGTHS[ $cc ], true );
		}
		return $len >= 6 && $len <= 12;
	}

	/**
	 * Failure result.
	 *
	 * @param string $reason Reason code.
	 * @return array
	 */
	private static function fail( $reason ) {
		return array(
			'ok'     => false,
			'e164'   => '',
			'reason' => $reason,
		);
	}
}
