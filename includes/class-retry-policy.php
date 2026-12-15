<?php
/**
 * Retry rules for failed messages. Pure logic.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides what to do after a message fails.
 *
 * Only `failed` messages are retried. `unknown` and `expired` are never retried
 * automatically because the text may already have reached the recipient.
 */
class SIMPace_Retry_Policy {

	/**
	 * Failure texts that mean the number itself is bad (case-insensitive substrings).
	 *
	 * @var string[]
	 */
	const DEFAULT_PERMANENT = array( 'invalid number', 'invalid phone', 'invalid destination', 'not a valid', 'unallocated number' );

	/**
	 * Retries allowed after the first send.
	 *
	 * @var int
	 */
	private $max_retries;

	/**
	 * Delay in minutes before retry 1, 2, ... The last value repeats.
	 *
	 * @var int[]
	 */
	private $delays;

	/**
	 * Permanent-failure patterns.
	 *
	 * @var string[]
	 */
	private $permanent;

	/**
	 * Constructor.
	 *
	 * @param int           $max_retries Retries allowed.
	 * @param int[]         $delays      Delays in minutes.
	 * @param string[]|null $permanent   Permanent patterns, or null for the defaults.
	 */
	public function __construct( $max_retries, array $delays, $permanent = null ) {
		$this->max_retries = max( 0, (int) $max_retries );
		$this->delays      = empty( $delays ) ? array( 5 ) : array_values( array_map( 'intval', $delays ) );
		$this->permanent   = null === $permanent ? self::DEFAULT_PERMANENT : $permanent;
	}

	/**
	 * Parse "5,30" into minutes.
	 *
	 * @param string $setting Comma separated minutes.
	 * @return int[]
	 */
	public static function parse_delays( $setting ) {
		$out = array();
		foreach ( explode( ',', (string) $setting ) as $part ) {
			$part = trim( $part );
			if ( '' !== $part && ctype_digit( $part ) && (int) $part > 0 ) {
				$out[] = (int) $part;
			}
		}
		return empty( $out ) ? array( 5 ) : $out;
	}

	/**
	 * Decide the next step.
	 *
	 * @param string $state    Message state.
	 * @param int    $attempts Sends made so far, including the one that failed.
	 * @param string $reason   Failure text from the gateway.
	 * @param int    $now      Current Unix time.
	 * @return array{action:string,next_attempt_ts:?int} action is retry, give_up, mark_invalid or none.
	 */
	public function decide( $state, $attempts, $reason, $now ) {
		if ( 'failed' !== $state ) {
			return array(
				'action'          => 'none',
				'next_attempt_ts' => null,
			);
		}
		if ( $this->is_permanent( $reason ) ) {
			return array(
				'action'          => 'mark_invalid',
				'next_attempt_ts' => null,
			);
		}
		$retries_done = max( 0, (int) $attempts - 1 );
		if ( $retries_done >= $this->max_retries ) {
			return array(
				'action'          => 'give_up',
				'next_attempt_ts' => null,
			);
		}
		$index = min( $retries_done, count( $this->delays ) - 1 );
		return array(
			'action'          => 'retry',
			'next_attempt_ts' => (int) $now + ( $this->delays[ $index ] * 60 ),
		);
	}

	/**
	 * Does the failure text look permanent?
	 *
	 * @param string $reason Failure text.
	 * @return bool
	 */
	public function is_permanent( $reason ) {
		foreach ( $this->permanent as $pattern ) {
			if ( '' !== $pattern && false !== stripos( (string) $reason, $pattern ) ) {
				return true;
			}
		}
		return false;
	}
}
