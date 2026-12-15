<?php
/**
 * In-memory message store for tests.
 */
class SIMPace_Test_Store implements SIMPace_Message_Store {

	public $messages = array();
	public $events   = array();
	public $invalid_contacts = array();

	public function add_message( array $m ) {
		$defaults = array(
			'id' => 1, 'contact_id' => 10, 'state' => 'queued', 'attempts' => 1,
			'gateway_message_id' => 'gw-1', 'last_error' => '', 'sent_at' => null,
			'delivered_at' => null, 'next_attempt_at' => null,
		);
		$m = array_merge( $defaults, $m );
		$this->messages[ $m['id'] ] = $m;
	}

	public function record_event( $key, $message_id, $type, $payload_json ) {
		if ( isset( $this->events[ $key ] ) ) {
			return false;
		}
		$this->events[ $key ] = array( 'message_id' => $message_id, 'type' => $type );
		return true;
	}

	public function find_message_by_gateway_id( $gateway_id ) {
		foreach ( $this->messages as $m ) {
			if ( $m['gateway_message_id'] === $gateway_id ) {
				return $m;
			}
		}
		return null;
	}

	public function update_message( $id, array $changes ) {
		$this->messages[ $id ] = array_merge( $this->messages[ $id ], $changes );
	}

	public function mark_contact_invalid( $contact_id ) {
		$this->invalid_contacts[] = $contact_id;
	}
}
