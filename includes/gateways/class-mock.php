<?php
/**
 * Mock gateway for local testing. Never talks to the network.
 *
 * Behaviour, chosen by the last two digits of the number:
 *   99  fails on the first attempt with RESULT_RIL_GENERIC_ERROR, delivers on retry
 *   00  fails with "Invalid number"
 *   77  is sent but never reports delivery
 *   any other number is sent, then delivered.
 *
 * Each cron tick moves every message one step and posts the webhook through the
 * real webhook route, so the whole path is exercised.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fake driver that mimics sent, delivered and failed webhooks.
 */
class SIMPace_Gateway_Mock implements SIMPace_Gateway {

	const OPTION = 'simpace_mock_outbox';

	/**
	 * Hand one message to the gateway.
	 *
	 * @param string $e164 Recipient.
	 * @param string $text Final text.
	 * @param array  $opts client_id (idempotency id), ttl (seconds), priority, device_id.
	 * @return SIMPace_Gateway_Result
	 */
	public function send( $e164, $text, array $opts = array() ) {
		$id     = isset( $opts['client_id'] ) && '' !== $opts['client_id'] ? (string) $opts['client_id'] : 'mock-' . wp_generate_password( 12, false );
		$outbox = get_option( self::OPTION, array() );
		if ( isset( $outbox[ $id ] ) ) {
			return new SIMPace_Gateway_Result( 'duplicate', $id, '', 409 );
		}
		$outbox[ $id ] = array(
			'phone' => $e164,
			'stage' => 0,
		);
		update_option( self::OPTION, $outbox, false );
		return new SIMPace_Gateway_Result( 'accepted', $id, '', 202 );
	}

	/**
	 * Cancel a message the gateway has not handed to the phone yet.
	 *
	 * @param string $gateway_message_id Gateway id.
	 * @return bool
	 */
	public function cancel( $gateway_message_id ) {
		$outbox = get_option( self::OPTION, array() );
		if ( isset( $outbox[ $gateway_message_id ] ) && 0 === (int) $outbox[ $gateway_message_id ]['stage'] ) {
			unset( $outbox[ $gateway_message_id ] );
			update_option( self::OPTION, $outbox, false );
			return true;
		}
		return false;
	}

	/**
	 * Ask for a message's current state.
	 *
	 * @param string $gateway_message_id Gateway id.
	 * @return array{ok:bool,gateway_state:string,reason:string}
	 */
	public function status( $gateway_message_id ) {
		$outbox = get_option( self::OPTION, array() );
		if ( ! isset( $outbox[ $gateway_message_id ] ) ) {
			return array(
				'ok'            => true,
				'gateway_state' => 'Delivered',
				'reason'        => '',
			);
		}
		return array(
			'ok'            => true,
			'gateway_state' => 0 === (int) $outbox[ $gateway_message_id ]['stage'] ? 'Pending' : 'Sent',
			'reason'        => '',
		);
	}

	/**
	 * Register webhooks pointing at our endpoint.
	 *
	 * @param string $url Public webhook URL.
	 * @return array{ok:bool,registered:string[],errors:string[]}
	 */
	public function register_webhooks( $url ) {
		return array(
			'ok'         => true,
			'registered' => SIMPace_Gateway_SMSGate::WEBHOOK_EVENTS,
			'errors'     => array(),
		);
	}

	/**
	 * Check credentials and reachability.
	 *
	 * @return array{ok:bool,ms:int,message:string,last_seen:string,phones:string[],devices:int}
	 */
	public function test_connection() {
		return array(
			'ok'        => true,
			'ms'        => 1,
			'message'   => __( 'Mock gateway: no real phone is involved.', 'simpace' ),
			'last_seen' => gmdate( 'c' ),
			'phones'    => array( '+2348030000000' ),
			'devices'   => 1,
		);
	}

	/**
	 * Move every waiting message one step and post the webhook for it.
	 *
	 * @return int Number of webhooks posted.
	 */
	public static function pump() {
		$outbox = get_option( self::OPTION, array() );
		if ( empty( $outbox ) ) {
			return 0;
		}
		$posted = 0;
		foreach ( $outbox as $id => $item ) {
			$tail    = substr( preg_replace( '/\D/', '', $item['phone'] ), -2 );
			$attempt = (int) substr( strrchr( $id, '-' ), 1 );
			if ( 0 === (int) $item['stage'] ) {
				self::post(
					'sms:sent',
					$id,
					$item['phone'],
					array(
						'sentAt'     => gmdate( 'c' ),
						'partsCount' => 1,
					)
				);
				$outbox[ $id ]['stage'] = 1;
				++$posted;
				continue;
			}
			if ( '99' === $tail && $attempt <= 1 ) {
				self::post(
					'sms:failed',
					$id,
					$item['phone'],
					array(
						'failedAt' => gmdate( 'c' ),
						'reason'   => 'RESULT_RIL_GENERIC_ERROR',
					)
				);
			} elseif ( '00' === $tail ) {
				self::post(
					'sms:failed',
					$id,
					$item['phone'],
					array(
						'failedAt' => gmdate( 'c' ),
						'reason'   => 'Invalid number',
					)
				);
			} elseif ( '77' !== $tail ) {
				self::post( 'sms:delivered', $id, $item['phone'], array( 'deliveredAt' => gmdate( 'c' ) ) );
			}
			unset( $outbox[ $id ] );
			++$posted;
		}
		update_option( self::OPTION, $outbox, false );
		return $posted;
	}

	/**
	 * Post one webhook through the real REST route.
	 *
	 * @param string $event     Event name.
	 * @param string $id        Gateway message id.
	 * @param string $recipient Recipient number.
	 * @param array  $extra     Extra payload fields.
	 * @return void
	 */
	private static function post( $event, $id, $recipient, array $extra ) {
		$body    = array(
			'deviceId'  => 'mock-device',
			'event'     => $event,
			'id'        => 'mock-' . wp_generate_password( 14, false ),
			'webhookId' => 'mock-webhook',
			'payload'   => array_merge(
				array(
					'messageId' => $id,
					'sender'    => '+2348030000000',
					'recipient' => $recipient,
					'simNumber' => 1,
				),
				$extra
			),
		);
		$request = new WP_REST_Request( 'POST', '/' . SIMPACE_REST_NAMESPACE . '/webhook/' . SIMPace_Settings::webhook_secret() );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		rest_do_request( $request );
	}
}
