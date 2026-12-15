<?php
/**
 * Message state transitions driven by gateway events. Pure logic.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Never lets an out-of-order or repeated event move a message backwards.
 */
class SIMPace_Message_State {

	/**
	 * Next state after an event.
	 *
	 * @param string $current Current state.
	 * @param string $event   One of sent, delivered, failed, cancelled.
	 * @return string
	 */
	public static function next( $current, $event ) {
		$targets = array(
			'sent'      => 'sent',
			'delivered' => 'delivered',
			'failed'    => 'failed',
			'cancelled' => 'cancelled',
		);
		if ( ! isset( $targets[ $event ] ) ) {
			return $current;
		}
		$target = $targets[ $event ];

		switch ( $current ) {
			case 'pending':
			case 'queued':
			case 'unknown':
				return $target;
			case 'sent':
				return 'cancelled' === $target ? 'sent' : $target;
			case 'failed':
				return 'delivered' === $target ? 'delivered' : 'failed';
			case 'expired':
				return 'delivered' === $target ? 'delivered' : 'expired';
			default:
				// delivered and cancelled are final.
				return $current;
		}
	}
}
