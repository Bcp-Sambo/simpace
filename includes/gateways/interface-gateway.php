<?php
/**
 * Gateway driver contract.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The result value object lives next to its interface.

/**
 * Result of handing one message to a gateway.
 */
class SIMPace_Gateway_Result {

	/**
	 * One of accepted, duplicate, rejected, busy, auth, error.
	 *
	 * @var string
	 */
	public $status;

	/**
	 * Gateway message id when accepted.
	 *
	 * @var string
	 */
	public $message_id = '';

	/**
	 * Human readable error (never contains credentials).
	 *
	 * @var string
	 */
	public $error = '';

	/**
	 * HTTP status, 0 when the request never completed.
	 *
	 * @var int
	 */
	public $http = 0;

	/**
	 * Constructor.
	 *
	 * @param string $status     Status.
	 * @param string $message_id Gateway id.
	 * @param string $error      Error text.
	 * @param int    $http       HTTP status.
	 */
	public function __construct( $status, $message_id = '', $error = '', $http = 0 ) {
		$this->status     = $status;
		$this->message_id = $message_id;
		$this->error      = $error;
		$this->http       = $http;
	}

	/**
	 * Did the gateway take responsibility for the message?
	 *
	 * @return bool
	 */
	public function is_accepted() {
		return in_array( $this->status, array( 'accepted', 'duplicate' ), true );
	}
}

/**
 * A gateway SIMPace can send through. SMSGate is the only real driver in v1.
 */
interface SIMPace_Gateway {

	/**
	 * Hand one message to the gateway.
	 *
	 * @param string $e164 Recipient.
	 * @param string $text Final text.
	 * @param array  $opts client_id (idempotency id), ttl (seconds), priority, device_id.
	 * @return SIMPace_Gateway_Result
	 */
	public function send( $e164, $text, array $opts = array() );

	/**
	 * Cancel a message the gateway has not handed to the phone yet.
	 *
	 * @param string $gateway_message_id Gateway id.
	 * @return bool
	 */
	public function cancel( $gateway_message_id );

	/**
	 * Ask for a message's current state.
	 *
	 * @param string $gateway_message_id Gateway id.
	 * @return array{ok:bool,gateway_state:string,reason:string}
	 */
	public function status( $gateway_message_id );

	/**
	 * Register webhooks pointing at our endpoint.
	 *
	 * @param string $url Public webhook URL.
	 * @return array{ok:bool,registered:string[],errors:string[]}
	 */
	public function register_webhooks( $url );

	/**
	 * Check credentials and reachability.
	 *
	 * @return array{ok:bool,ms:int,message:string,last_seen:string,phones:string[],devices:int}
	 */
	public function test_connection();
}
