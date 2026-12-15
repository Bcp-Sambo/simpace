<?php
/**
 * Storage the webhook handler needs.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lets the handler be tested without a database.
 */
interface SIMPace_Message_Store {

	/**
	 * Record an event once.
	 *
	 * @param string   $key          Unique event key.
	 * @param int|null $message_id   Local message id, if known.
	 * @param string   $type         Event type.
	 * @param string   $payload_json Payload JSON (no secrets).
	 * @return bool False if the key was already recorded.
	 */
	public function record_event( $key, $message_id, $type, $payload_json );

	/**
	 * Find a message by the gateway's id.
	 *
	 * @param string $gateway_id Gateway message id.
	 * @return array|null Row with id, contact_id, state, attempts, sent_at, delivered_at.
	 */
	public function find_message_by_gateway_id( $gateway_id );

	/**
	 * Update message columns.
	 *
	 * @param int   $id      Message id.
	 * @param array $changes Column => value.
	 * @return void
	 */
	public function update_message( $id, array $changes );

	/**
	 * Flag a contact's number as invalid.
	 *
	 * @param int $contact_id Contact id.
	 * @return void
	 */
	public function mark_contact_invalid( $contact_id );
}
