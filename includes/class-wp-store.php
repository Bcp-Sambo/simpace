<?php
/**
 * Database implementation of the message store.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Message and event storage on $wpdb.
 */
class SIMPace_WP_Store implements SIMPace_Message_Store {

	/**
	 * Record an event once.
	 *
	 * @param string   $key          Unique event key.
	 * @param int|null $message_id   Local message id, if known.
	 * @param string   $type         Event type.
	 * @param string   $payload_json Payload JSON (no secrets).
	 * @return bool False if the key was already recorded.
	 */
	public function record_event( $key, $message_id, $type, $payload_json ) {
		global $wpdb;
		$table = SIMPace_Installer::table( 'events' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		if ( null === $message_id ) {
			$sql = $wpdb->prepare( "INSERT IGNORE INTO {$table} (message_id, type, event_key, payload_json, received_at) VALUES (NULL, %s, %s, %s, %s)", $type, $key, $payload_json, $now ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal.
		} else {
			$sql = $wpdb->prepare( "INSERT IGNORE INTO {$table} (message_id, type, event_key, payload_json, received_at) VALUES (%d, %s, %s, %s, %s)", $message_id, $type, $key, $payload_json, $now ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal.
		}
		return 1 === (int) $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
	}

	/**
	 * Find a message by the gateway's id.
	 *
	 * @param string $gateway_id Gateway message id.
	 * @return array|null Row with id, contact_id, state, attempts, sent_at, delivered_at.
	 */
	public function find_message_by_gateway_id( $gateway_id ) {
		global $wpdb;
		$table = SIMPace_Installer::table( 'messages' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, contact_id, state, attempts, sent_at, delivered_at, next_attempt_at, last_error FROM {$table} WHERE gateway_message_id = %s LIMIT 1", $gateway_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal.
		return $row ? $row : null;
	}

	/**
	 * Update message columns.
	 *
	 * @param int   $id      Message id.
	 * @param array $changes Column => value.
	 * @return void
	 */
	public function update_message( $id, array $changes ) {
		global $wpdb;
		$old = null;
		if ( isset( $changes['state'] ) ) {
			$table = SIMPace_Installer::table( 'messages' );
			$old   = $wpdb->get_var( $wpdb->prepare( "SELECT state FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal.
		}
		$changes['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		$wpdb->update( SIMPace_Installer::table( 'messages' ), $changes, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		if ( null !== $old && $old !== $changes['state'] ) {
			/**
			 * Fires after a message changes state.
			 *
			 * @param int    $id        Message id.
			 * @param string $old_state Previous state.
			 * @param string $new_state New state.
			 */
			do_action( 'simpace_message_state_changed', (int) $id, $old, $changes['state'] );
		}
	}

	/**
	 * Flag a contact's number as invalid.
	 *
	 * @param int $contact_id Contact id.
	 * @return void
	 */
	public function mark_contact_invalid( $contact_id ) {
		global $wpdb;
		$table = SIMPace_Installer::table( 'contacts' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'invalid', updated_at = %s WHERE id = %d AND status = 'active'", gmdate( 'Y-m-d H:i:s' ), $contact_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal.
	}
}
