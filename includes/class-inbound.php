<?php
/**
 * Inbound SMS (replies): storage, STOP handling, conversations.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Inbox.
 */
class SIMPace_Inbound {

	const MAX_BODY = 1600;

	const MMS_NO_TEXT = '[Picture or attachment with no text. Open the phone to see it.]';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function t() {
		return SIMPace_Installer::table( 'inbound' );
	}

	/**
	 * STOP keywords from settings.
	 *
	 * @return string[]
	 */
	public static function keywords() {
		$kw = SIMPace_Stop_Keywords::parse( (string) SIMPace_Settings::get( 'stop_keywords' ) );
		return $kw ? $kw : SIMPace_Stop_Keywords::parse( SIMPace_Stop_Keywords::DEFAULTS );
	}

	/**
	 * Handle one sms:received envelope from the gateway.
	 *
	 * @param array $env Decoded webhook body.
	 * @return string ok, duplicate or invalid.
	 */
	public static function handle( array $env ) {
		global $wpdb;
		$payload = isset( $env['payload'] ) && is_array( $env['payload'] ) ? $env['payload'] : null;
		$event   = isset( $env['event'] ) && is_string( $env['event'] ) ? $env['event'] : 'sms:received';
		$is_mms  = 'mms:downloaded' === $event;
		$field   = $is_mms ? 'body' : 'message';
		if ( ! $payload || ! isset( $payload['sender'] ) || ! is_scalar( $payload['sender'] ) ) {
			return 'invalid';
		}
		if ( ! $is_mms && ( ! isset( $payload['message'] ) || ! is_scalar( $payload['message'] ) ) ) {
			return 'invalid';
		}
		// An MMS (which is what RCS chats and picture messages can arrive as) may have no text.
		$text = isset( $payload[ $field ] ) && is_scalar( $payload[ $field ] ) ? (string) $payload[ $field ] : '';
		$body = substr( sanitize_textarea_field( $text ), 0, self::MAX_BODY );
		if ( $is_mms && '' === trim( $body ) ) {
			$body = self::MMS_NO_TEXT;
		}
		$raw  = trim( (string) $payload['sender'] );
		$p    = SIMPace_Contacts::normalize_phone( $raw );
		$from = $p['ok'] ? $p['e164'] : substr( preg_replace( '/[^0-9+]/', '', $raw ), 0, 20 );
		if ( '' === $from ) {
			return 'invalid';
		}
		$when = isset( $payload['receivedAt'] ) && is_scalar( $payload['receivedAt'] ) ? strtotime( (string) $payload['receivedAt'] ) : false;
		$when = $when ? $when : time();

		// Idempotent: the gateway retries the same envelope until it gets a 2xx.
		if ( ! empty( $env['id'] ) && is_scalar( $env['id'] ) ) {
			$key = SIMPace_Webhook_Handler::event_key( $env );
		} else {
			$key = sha1( $event . '|' . $from . '|' . $when . '|' . $body );
		}
		$clean = $payload;
		unset( $clean['message'], $clean['body'], $clean['attachments'], $clean['subject'] ); // The text lives in the inbound table only; attachments are never stored.
		$store = new SIMPace_WP_Store();
		if ( ! $store->record_event( $key, null, $event, substr( (string) wp_json_encode( $clean ), 0, 2000 ) ) ) {
			return 'duplicate';
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			self::t(),
			array(
				'phone_e164'  => $from,
				'body'        => $body,
				'received_at' => gmdate( 'Y-m-d H:i:s', $when ),
				'handled'     => 0,
			)
		);
		$id = (int) $wpdb->insert_id;

		if ( SIMPace_Stop_Keywords::matches( $body, self::keywords() ) ) {
			self::opt_out( $from );
		}

		/**
		 * Fires after an inbound SMS is stored.
		 *
		 * @param int    $id    Inbound row id.
		 * @param string $from  Sender number.
		 * @param string $body  Message text.
		 */
		do_action( 'simpace_inbound_received', $id, $from, $body );
		return 'ok';
	}

	/**
	 * Opt a number out, create the contact if needed, and stop anything still waiting for it.
	 *
	 * @param string $e164 Number.
	 * @return void
	 */
	private static function opt_out( $e164 ) {
		global $wpdb;
		$c = SIMPace_Contacts::find_by_phone( $e164 );
		if ( $c ) {
			if ( 'opted_out' !== $c['status'] ) {
				SIMPace_Contacts::set_status( array( (int) $c['id'] ), 'opted_out' );
			}
		} else {
			// Remember the opt-out so a later import or send cannot message this number.
			$saved = SIMPace_Contacts::save(
				array(
					'phone'          => $e164,
					'consent_source' => 'stop_reply',
				)
			);
			if ( ! is_wp_error( $saved ) && ! empty( $saved['id'] ) ) {
				SIMPace_Contacts::set_status( array( (int) $saved['id'] ), 'opted_out' );
			}
		}
		$m = SIMPace_Installer::table( 'messages' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$m} SET state = 'cancelled', next_attempt_at = NULL, last_error = %s, updated_at = %s WHERE phone_e164 = %s AND (state = 'pending' OR (state = 'failed' AND next_attempt_at IS NOT NULL))", __( 'Opted out by reply', 'simpace' ), gmdate( 'Y-m-d H:i:s' ), $e164 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
	}

	/**
	 * Unread replies.
	 *
	 * @return int
	 */
	public static function unread() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t() . ' WHERE handled = 0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
	}

	/**
	 * Conversations, newest first.
	 *
	 * @param int $page     Page.
	 * @param int $per_page Per page.
	 * @return array total, items.
	 */
	public static function threads( $page = 1, $per_page = 30 ) {
		global $wpdb;
		$t        = self::t();
		$page     = max( 1, (int) $page );
		$per_page = min( 100, max( 1, (int) $per_page ) );
		$total    = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT phone_e164) FROM {$t}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		$rows     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT i.phone_e164, i.body, i.received_at, g.total, g.unread FROM {$t} i JOIN (SELECT MAX(id) AS mid, COUNT(*) AS total, SUM(handled = 0) AS unread FROM {$t} GROUP BY phone_e164) g ON i.id = g.mid ORDER BY i.id DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		$kw       = self::keywords();
		$items    = array();
		foreach ( $rows as $r ) {
			$c       = SIMPace_Contacts::find_by_phone( $r['phone_e164'] );
			$items[] = array(
				'phone'     => $r['phone_e164'],
				'name'      => $c ? trim( $c['first_name'] . ' ' . $c['last_name'] ) : '',
				'status'    => $c ? $c['status'] : '',
				'last_body' => $r['body'],
				'last_at'   => $r['received_at'],
				'total'     => (int) $r['total'],
				'unread'    => (int) $r['unread'],
				'is_stop'   => SIMPace_Stop_Keywords::matches( $r['body'], $kw ),
			);
		}
		return array(
			'total' => $total,
			'items' => $items,
		);
	}

	/**
	 * One conversation: replies in, messages out, oldest first.
	 *
	 * @param string $phone E.164 number.
	 * @return array
	 */
	public static function thread( $phone ) {
		global $wpdb;
		$kw   = self::keywords();
		$in   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, body, received_at FROM ' . self::t() . ' WHERE phone_e164 = %s ORDER BY id DESC LIMIT 200', $phone ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		$out  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, body_rendered, state, COALESCE(sent_at, queued_at, updated_at) AS at FROM ' . SIMPace_Installer::table( 'messages' ) . " WHERE phone_e164 = %s AND state IN ('sent','delivered','failed') ORDER BY id DESC LIMIT 200", $phone ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		$list = array();
		foreach ( $in as $r ) {
			$list[] = array(
				'dir'     => 'in',
				'body'    => $r['body'],
				'at'      => $r['received_at'],
				'is_stop' => SIMPace_Stop_Keywords::matches( $r['body'], $kw ),
			);
		}
		foreach ( $out as $r ) {
			$list[] = array(
				'dir'   => 'out',
				'body'  => $r['body_rendered'],
				'at'    => $r['at'],
				'state' => $r['state'],
			);
		}
		usort(
			$list,
			function ( $a, $b ) {
				return strcmp( (string) $a['at'], (string) $b['at'] );
			}
		);
		$c = SIMPace_Contacts::find_by_phone( $phone );
		return array(
			'phone'   => $phone,
			'name'    => $c ? trim( $c['first_name'] . ' ' . $c['last_name'] ) : '',
			'status'  => $c ? $c['status'] : '',
			'contact' => $c ? (int) $c['id'] : 0,
			'items'   => $list,
		);
	}

	/**
	 * Mark a conversation read.
	 *
	 * @param string $phone Number.
	 * @return int Rows changed.
	 */
	public static function mark_read( $phone ) {
		global $wpdb;
		return (int) $wpdb->update( self::t(), array( 'handled' => 1 ), array( 'phone_e164' => $phone ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	}

	/**
	 * Delete a conversation's received messages.
	 *
	 * @param string $phone Number.
	 * @return int Rows deleted.
	 */
	public static function delete_thread( $phone ) {
		global $wpdb;
		return (int) $wpdb->delete( self::t(), array( 'phone_e164' => $phone ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	}
}
