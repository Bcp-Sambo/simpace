<?php
/**
 * Public developer API. See docs/developer-api.md.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'simpace_send' ) ) {
	/**
	 * Queue one SMS. It is sent by the next queue tick, never immediately.
	 *
	 * Opted-out and invalid contacts are refused. M1 uses the global message TTL;
	 * per-message ttl and priority options are accepted but not yet applied.
	 *
	 * @param string $phone Recipient number in any common format.
	 * @param string $text  Message text. The signature prefix is added automatically.
	 * @param array  $opts  Optional: source (string tag, for example woocommerce).
	 * @return int|WP_Error Message id, or an error.
	 */
	function simpace_send( $phone, $text, array $opts = array() ) {
		global $wpdb;
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return new WP_Error( 'simpace_empty_message', __( 'The message is empty.', 'simpace' ) );
		}
		$p = SIMPace_Contacts::normalize_phone( (string) $phone );
		if ( ! $p['ok'] ) {
			return new WP_Error( 'simpace_invalid_phone', SIMPace_Contacts::phone_reason( $p['reason'] ), array( 'reason' => $p['reason'] ) );
		}
		$contact = SIMPace_Contacts::find_by_phone( $p['e164'] );
		if ( ! SIMPace_Recipient_Filter::is_allowed( $contact ) ) {
			return new WP_Error( 'simpace_recipient_blocked', __( 'This contact has opted out or has an invalid number.', 'simpace' ) );
		}
		if ( ! apply_filters( 'simpace_recipient_allowed', true, $contact ? $contact : array( 'phone_e164' => $p['e164'] ) ) ) {
			return new WP_Error( 'simpace_recipient_blocked', __( 'A filter blocked this recipient.', 'simpace' ) );
		}
		$body = SIMPace_Campaigns::render_body( $text, $contact );
		$seg  = SIMPace_Segments::count( $body );
		$ok   = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			SIMPace_Installer::table( 'messages' ),
			array(
				'campaign_id'   => null,
				'contact_id'    => $contact ? (int) $contact['id'] : null,
				'phone_e164'    => $p['e164'],
				'body_rendered' => $body,
				'segments'      => max( 1, $seg['segments'] ),
				'state'         => 'pending',
				'attempts'      => 0,
				'source'        => isset( $opts['source'] ) ? substr( sanitize_key( $opts['source'] ), 0, 50 ) : '',
				'updated_at'    => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		return $ok ? (int) $wpdb->insert_id : new WP_Error( 'simpace_db_error', __( 'The message could not be queued.', 'simpace' ) );
	}
}

if ( ! function_exists( 'simpace_send_to_group' ) ) {
	/**
	 * Queue the same SMS to every active member of a group, as one campaign.
	 *
	 * @param int    $group_id Group id.
	 * @param string $text     Message text.
	 * @param array  $opts     Optional: title (campaign name).
	 * @return int|WP_Error Campaign id, or an error.
	 */
	function simpace_send_to_group( $group_id, $text, array $opts = array() ) {
		$group = SIMPace_Groups::find( (int) $group_id );
		if ( ! $group ) {
			return new WP_Error( 'simpace_group_missing', __( 'That group does not exist.', 'simpace' ) );
		}
		$campaign = SIMPace_Campaigns::create(
			array(
				'title'     => isset( $opts['title'] ) ? $opts['title'] : $group['name'],
				'body'      => (string) $text,
				'group_ids' => array( (int) $group_id ),
			),
			'send'
		);
		return is_wp_error( $campaign ) ? $campaign : (int) $campaign['id'];
	}
}
