<?php
/**
 * SMS segment counter (GSM-7 versus UCS-2). Pure logic.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Counts how many SMS segments a text will use. Each segment is billed as one SMS.
 */
class SIMPace_Segments {

	/**
	 * GSM 03.38 basic character set (1 septet each).
	 */
	const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

	/**
	 * GSM 03.38 extension table (2 septets each).
	 */
	const GSM_EXTENSION = '^{}\\[~]|€';

	/**
	 * Count segments.
	 *
	 * @param string $text Final message text, including any prefix.
	 * @return array{encoding:string,chars:int,units:int,segments:int,per_segment:int,remaining:int,non_gsm:string[]}
	 */
	public static function count( $text ) {
		$chars = preg_split( '//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( false === $chars ) {
			$chars = array();
		}

		$basic = preg_split( '//u', self::GSM_BASIC, -1, PREG_SPLIT_NO_EMPTY );
		$ext   = preg_split( '//u', self::GSM_EXTENSION, -1, PREG_SPLIT_NO_EMPTY );
		$basic = array_flip( $basic );
		$ext   = array_flip( $ext );

		$non_gsm = array();
		foreach ( $chars as $ch ) {
			if ( ! isset( $basic[ $ch ] ) && ! isset( $ext[ $ch ] ) && ! in_array( $ch, $non_gsm, true ) ) {
				$non_gsm[] = $ch;
			}
		}
		$is_gsm = empty( $non_gsm );

		$costs = array();
		foreach ( $chars as $ch ) {
			if ( $is_gsm ) {
				$costs[] = isset( $ext[ $ch ] ) ? 2 : 1;
			} else {
				// A character above U+FFFF (an emoji, for example) is 4 bytes in UTF-8 and 2 UTF-16 units.
				$costs[] = strlen( $ch ) >= 4 ? 2 : 1;
			}
		}

		$units  = array_sum( $costs );
		$single = $is_gsm ? 160 : 70;
		$multi  = $is_gsm ? 153 : 67;

		if ( 0 === $units ) {
			$segments  = 0;
			$per       = $single;
			$remaining = $single;
		} elseif ( $units <= $single ) {
			$segments  = 1;
			$per       = $single;
			$remaining = $single - $units;
		} else {
			$per      = $multi;
			$segments = 1;
			$used     = 0;
			foreach ( $costs as $cost ) {
				if ( $used + $cost > $per ) {
					++$segments;
					$used = 0;
				}
				$used += $cost;
			}
			$remaining = $per - $used;
		}

		return array(
			'encoding'    => $is_gsm ? 'GSM-7' : 'UCS-2',
			'chars'       => count( $chars ),
			'units'       => $units,
			'segments'    => $segments,
			'per_segment' => $per,
			'remaining'   => $remaining,
			'non_gsm'     => $non_gsm,
		);
	}
}
