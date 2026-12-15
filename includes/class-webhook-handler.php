<?php
/**
 * Applies gateway webhook events to messages, idempotently.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Validates one webhook envelope and updates the matching message.
 */
class SIMPace_Webhook_Handler {

	const OUTBOUND_EVENTS = array( 'sms:sent', 'sms:delivered', 'sms:failed', 'sms:cancelled' );

	/**
	 * Store.
	 *
	 * @var SIMPace_Message_Store
	 */
	private $store;

	/**
	 * Retry policy.
	 *
	 * @var SIMPace_Retry_Policy
	 */
	private $policy;

	/**
	 * Clock returning a Unix time.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param SIMPace_Message_Store $store  Store.
	 * @param SIMPace_Retry_Policy  $policy Retry policy.
	 * @param callable|null         $clock  Clock, defaults to time().
	 */
	public function __construct( SIMPace_Message_Store $store, SIMPace_Retry_Policy $policy, $clock = null ) {
		$this->store  = $store;
		$this->policy = $policy;
		$this->clock  = $clock ? $clock : 'time';
	}

	/**
	 * Stable key for one envelope. Gateway retries reuse the envelope id.
	 *
	 * @param array $env Envelope.
	 * @return string 40 hex chars.
	 */
	public static function event_key( array $env ) {
		$event   = isset( $env['event'] ) ? (string) $env['event'] : '';
		$payload = isset( $env['payload'] ) && is_array( $env['payload'] ) ? $env['payload'] : array();
		$id      = isset( $env['id'] ) && is_scalar( $env['id'] ) ? (string) $env['id'] : '';
		if ( '' !== $id ) {
			$device = isset( $env['deviceId'] ) && is_scalar( $env['deviceId'] ) ? (string) $env['deviceId'] : '';
			return sha1( $device . '|' . $id . '|' . $event );
		}
		$when = '';
		foreach ( array( 'sentAt', 'deliveredAt', 'failedAt', 'cancelledAt' ) as $field ) {
			if ( isset( $payload[ $field ] ) && is_scalar( $payload[ $field ] ) ) {
				$when = (string) $payload[ $field ];
			}
		}
		$mid = isset( $payload['messageId'] ) && is_scalar( $payload['messageId'] ) ? (string) $payload['messageId'] : '';
		return sha1( $event . '|' . $mid . '|' . $when );
	}

	/**
	 * Handle one envelope.
	 *
	 * @param array $env Decoded webhook body.
	 * @return array{status:string,message_id?:int,state?:string,decision?:string} status is ok, duplicate, ignored, unknown_message or invalid.
	 */
	public function handle( array $env ) {
		$event   = isset( $env['event'] ) && is_string( $env['event'] ) ? $env['event'] : '';
		$payload = isset( $env['payload'] ) ? $env['payload'] : null;
		if ( '' === $event || ! is_array( $payload ) ) {
			return array( 'status' => 'invalid' );
		}
		if ( ! in_array( $event, self::OUTBOUND_EVENTS, true ) ) {
			return array( 'status' => 'ignored' );
		}
		$gateway_id = isset( $payload['messageId'] ) ? $payload['messageId'] : null;
		if ( ! is_string( $gateway_id ) || '' === $gateway_id || strlen( $gateway_id ) > 100 ) {
			return array( 'status' => 'invalid' );
		}

		$now  = (int) call_user_func( $this->clock );
		$msg  = $this->store->find_message_by_gateway_id( $gateway_id );
		$json = substr( (string) json_encode( $payload ), 0, 4000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Pure logic class, no WordPress available in unit tests.

		if ( ! $this->store->record_event( self::event_key( $env ), $msg ? (int) $msg['id'] : null, $event, $json ) ) {
			return array( 'status' => 'duplicate' );
		}
		if ( ! $msg ) {
			return array( 'status' => 'unknown_message' );
		}

		$short   = substr( $event, 4 );
		$current = (string) $msg['state'];
		$new     = SIMPace_Message_State::next( $current, $short );
		$changes = array();
		$result  = array(
			'status'     => 'ok',
			'message_id' => (int) $msg['id'],
			'state'      => $new,
		);

		if ( $new !== $current ) {
			$changes['state'] = $new;
		}

		if ( 'sent' === $short && 'sent' === $new && empty( $msg['sent_at'] ) ) {
			$changes['sent_at'] = self::to_gmt( isset( $payload['sentAt'] ) ? $payload['sentAt'] : null, $now );
		}
		if ( 'delivered' === $short && 'delivered' === $new ) {
			if ( empty( $msg['delivered_at'] ) ) {
				$changes['delivered_at'] = self::to_gmt( isset( $payload['deliveredAt'] ) ? $payload['deliveredAt'] : null, $now );
			}
			$changes['next_attempt_at'] = null;
			$changes['last_error']      = '';
		}
		if ( 'cancelled' === $short && 'cancelled' === $new ) {
			$changes['next_attempt_at'] = null;
		}
		if ( 'failed' === $short && 'failed' === $new && 'failed' !== $current ) {
			$reason                = isset( $payload['reason'] ) && is_scalar( $payload['reason'] ) ? substr( (string) $payload['reason'], 0, 190 ) : '';
			$changes['last_error'] = $reason;
			$decision              = $this->policy->decide( 'failed', (int) $msg['attempts'], $reason, $now );
			$result['decision']    = $decision['action'];
			if ( 'retry' === $decision['action'] ) {
				$changes['next_attempt_at'] = gmdate( 'Y-m-d H:i:s', $decision['next_attempt_ts'] );
			} else {
				$changes['next_attempt_at'] = null;
				if ( 'mark_invalid' === $decision['action'] && ! empty( $msg['contact_id'] ) ) {
					$this->store->mark_contact_invalid( (int) $msg['contact_id'] );
				}
			}
		}

		if ( ! empty( $changes ) ) {
			$this->store->update_message( (int) $msg['id'], $changes );
		}
		return $result;
	}

	/**
	 * Convert a gateway timestamp to a GMT MySQL datetime.
	 *
	 * @param mixed $value    Timestamp string from the payload.
	 * @param int   $fallback Unix time to use if it cannot be parsed.
	 * @return string
	 */
	private static function to_gmt( $value, $fallback ) {
		$ts = is_string( $value ) ? strtotime( $value ) : false;
		return gmdate( 'Y-m-d H:i:s', false === $ts ? $fallback : $ts );
	}
}
