<?php
/**
 * SMSGate driver (cloud, private server or local server API).
 *
 * See docs/gateway-notes.md for the verified API shape.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the SMSGate REST API with HTTP Basic auth.
 */
class SIMPace_Gateway_SMSGate implements SIMPace_Gateway {

	const WEBHOOK_EVENTS = array( 'sms:sent', 'sms:delivered', 'sms:failed', 'sms:cancelled', 'sms:received', 'mms:downloaded' );

	/**
	 * Events whose registration may fail (an older gateway app may not know them) without counting as a failure.
	 */
	const OPTIONAL_EVENTS = array( 'mms:downloaded' );

	/**
	 * Base URL without trailing slash.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Username.
	 *
	 * @var string
	 */
	private $user;

	/**
	 * Password. Never logged or returned.
	 *
	 * @var string
	 */
	private $pass;

	/**
	 * Constructor.
	 *
	 * @param string $base Base URL.
	 * @param string $user Username.
	 * @param string $pass Password.
	 */
	public function __construct( $base, $user, $pass ) {
		$this->base = untrailingslashit( $base );
		$this->user = $user;
		$this->pass = $pass;
	}

	/**
	 * Make a request.
	 *
	 * @param string     $method  HTTP method.
	 * @param string     $path    Path starting with a slash.
	 * @param array|null $body    JSON body.
	 * @param int        $timeout Seconds.
	 * @return array{code:int,data:mixed,error:string,ms:int}
	 */
	private function request( $method, $path, $body = null, $timeout = 20 ) {
		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => array(
				'Authorization' => 'Basic ' . base64_encode( $this->user . ':' . $this->pass ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth header.
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$start = microtime( true );
		$res   = wp_remote_request( $this->base . $path, $args );
		$ms    = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $res ) ) {
			return array(
				'code'  => 0,
				'data'  => null,
				'error' => $res->get_error_message(),
				'ms'    => $ms,
			);
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		return array(
			'code'  => (int) wp_remote_retrieve_response_code( $res ),
			'data'  => $data,
			'error' => '',
			'ms'    => $ms,
		);
	}

	/**
	 * Error text out of a response body.
	 *
	 * @param array $r Response from request().
	 * @return string
	 */
	private static function error_text( array $r ) {
		if ( is_array( $r['data'] ) && ! empty( $r['data']['message'] ) && is_string( $r['data']['message'] ) ) {
			return substr( $r['data']['message'], 0, 190 );
		}
		return $r['error'] ? substr( $r['error'], 0, 190 ) : 'HTTP ' . $r['code'];
	}

	/**
	 * Hand one message to the gateway.
	 *
	 * @param string $e164 Recipient.
	 * @param string $text Final text.
	 * @param array  $opts client_id (idempotency id), ttl (seconds), priority, device_id.
	 * @return SIMPace_Gateway_Result
	 */
	public function send( $e164, $text, array $opts = array() ) {
		$body      = array(
			'textMessage'        => array( 'text' => $text ),
			'phoneNumbers'       => array( $e164 ),
			'withDeliveryReport' => true,
		);
		$client_id = isset( $opts['client_id'] ) ? substr( (string) $opts['client_id'], 0, 36 ) : '';
		if ( '' !== $client_id ) {
			$body['id'] = $client_id;
		}
		if ( ! empty( $opts['ttl'] ) ) {
			$body['ttl'] = max( 5, (int) $opts['ttl'] );
		}
		if ( isset( $opts['priority'] ) && 0 !== (int) $opts['priority'] ) {
			$body['priority'] = (int) $opts['priority'];
		}
		if ( ! empty( $opts['device_id'] ) ) {
			$body['deviceId'] = (string) $opts['device_id'];
		}
		/**
		 * Filter the JSON body sent to the gateway.
		 *
		 * @param array  $body Request body.
		 * @param string $e164 Recipient.
		 * @param array  $opts Send options.
		 */
		$body = apply_filters( 'simpace_gateway_args', $body, $e164, $opts );

		$r = $this->request( 'POST', '/messages', $body );

		if ( in_array( $r['code'], array( 200, 201, 202 ), true ) ) {
			$id = is_array( $r['data'] ) && ! empty( $r['data']['id'] ) ? (string) $r['data']['id'] : $client_id;
			return new SIMPace_Gateway_Result( 'accepted', $id, '', $r['code'] );
		}
		if ( 409 === $r['code'] ) {
			return new SIMPace_Gateway_Result( 'duplicate', $client_id, '', 409 );
		}
		if ( 400 === $r['code'] ) {
			return new SIMPace_Gateway_Result( 'rejected', '', self::error_text( $r ), 400 );
		}
		if ( in_array( $r['code'], array( 401, 403 ), true ) ) {
			return new SIMPace_Gateway_Result( 'auth', '', self::error_text( $r ), $r['code'] );
		}
		if ( in_array( $r['code'], array( 429, 503 ), true ) ) {
			return new SIMPace_Gateway_Result( 'busy', '', self::error_text( $r ), $r['code'] );
		}
		return new SIMPace_Gateway_Result( 'error', '', self::error_text( $r ), $r['code'] );
	}

	/**
	 * Cancel a message the gateway has not handed to the phone yet.
	 *
	 * @param string $gateway_message_id Gateway id.
	 * @return bool
	 */
	public function cancel( $gateway_message_id ) {
		$r = $this->request( 'DELETE', '/messages/' . rawurlencode( $gateway_message_id ), null, 10 );
		return 200 === $r['code'];
	}

	/**
	 * Ask for a message's current state.
	 *
	 * @param string $gateway_message_id Gateway id.
	 * @return array{ok:bool,gateway_state:string,reason:string}
	 */
	public function status( $gateway_message_id ) {
		$r = $this->request( 'GET', '/messages/' . rawurlencode( $gateway_message_id ), null, 10 );
		if ( 200 !== $r['code'] || ! is_array( $r['data'] ) ) {
			return array(
				'ok'            => false,
				'gateway_state' => '',
				'reason'        => self::error_text( $r ),
			);
		}
		$reason = '';
		if ( ! empty( $r['data']['recipients'][0]['error'] ) && is_string( $r['data']['recipients'][0]['error'] ) ) {
			$reason = substr( $r['data']['recipients'][0]['error'], 0, 190 );
		}
		return array(
			'ok'            => true,
			'gateway_state' => isset( $r['data']['state'] ) ? (string) $r['data']['state'] : '',
			'reason'        => $reason,
		);
	}

	/**
	 * Register webhooks pointing at our endpoint.
	 *
	 * @param string $url Public webhook URL.
	 * @return array{ok:bool,registered:string[],errors:string[]}
	 */
	public function register_webhooks( $url ) {
		$out = array(
			'ok'         => true,
			'registered' => array(),
			'errors'     => array(),
			'warnings'   => array(),
		);
		foreach ( self::WEBHOOK_EVENTS as $event ) {
			$r = $this->request(
				'POST',
				'/webhooks',
				array(
					'id'    => 'simpace-' . ( 0 === strpos( $event, 'sms:' ) ? substr( $event, 4 ) : str_replace( ':', '-', $event ) ),
					'url'   => $url,
					'event' => $event,
				),
				15
			);
			if ( in_array( $r['code'], array( 200, 201 ), true ) ) {
				$out['registered'][] = $event;
			} elseif ( in_array( $event, self::OPTIONAL_EVENTS, true ) ) {
				$out['warnings'][] = $event . ': ' . self::error_text( $r );
			} else {
				$out['ok']       = false;
				$out['errors'][] = $event . ': ' . self::error_text( $r );
			}
		}
		return $out;
	}

	/**
	 * Check credentials and reachability.
	 *
	 * @return array{ok:bool,ms:int,message:string,last_seen:string,phones:string[],devices:int}
	 */
	public function test_connection() {
		$r = $this->request( 'GET', '/devices', null, 15 );
		if ( 200 !== $r['code'] || ! is_array( $r['data'] ) ) {
			if ( in_array( $r['code'], array( 401, 403 ), true ) ) {
				$msg = __( 'The gateway rejected the username or password.', 'simpace' );
			} elseif ( 0 === $r['code'] ) {
				$msg = __( 'Could not reach the gateway.', 'simpace' );
			} else {
				/* translators: %s: error text. */
				$msg = sprintf( __( 'The gateway answered with an error: %s', 'simpace' ), self::error_text( $r ) );
			}
			return array(
				'ok'        => false,
				'ms'        => $r['ms'],
				'message'   => $msg,
				'last_seen' => '',
				'phones'    => array(),
				'devices'   => 0,
			);
		}
		$phones    = array();
		$last_seen = '';
		foreach ( $r['data'] as $device ) {
			if ( ! is_array( $device ) ) {
				continue;
			}
			if ( ! empty( $device['lastSeen'] ) && is_string( $device['lastSeen'] ) && $device['lastSeen'] > $last_seen ) {
				$last_seen = $device['lastSeen'];
			}
			if ( ! empty( $device['simCards'] ) && is_array( $device['simCards'] ) ) {
				foreach ( $device['simCards'] as $sim ) {
					if ( ! empty( $sim['phoneNumber'] ) && is_string( $sim['phoneNumber'] ) ) {
						$phones[] = $sim['phoneNumber'];
					}
				}
			}
		}
		return array(
			'ok'        => true,
			'ms'        => $r['ms'],
			'message'   => '',
			'last_seen' => $last_seen,
			'phones'    => array_values( array_unique( $phones ) ),
			'devices'   => count( $r['data'] ),
		);
	}
}
