<?php
/**
 * WordPress personal-data exporter and eraser (Tools > Export / Erase Personal Data).
 *
 * Contacts are matched by the optional email address stored on the contact.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy tools integration.
 */
class SIMPace_Privacy {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'add_eraser' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $registered Exporters.
	 * @return array
	 */
	public static function add_exporter( $registered ) {
		$registered['simpace'] = array(
			'exporter_friendly_name' => __( 'SIMPace contacts and messages', 'simpace' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $registered;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $registered Erasers.
	 * @return array
	 */
	public static function add_eraser( $registered ) {
		$registered['simpace'] = array(
			'eraser_friendly_name' => __( 'SIMPace contacts and messages', 'simpace' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $registered;
	}

	/**
	 * Contact rows for an email address.
	 *
	 * @param string $email Email.
	 * @return array[]
	 */
	private static function contacts_for( $email ) {
		global $wpdb;
		if ( '' === trim( (string) $email ) ) {
			return array();
		}
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . SIMPace_Installer::table( 'contacts' ) . ' WHERE email = %s', $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
	}

	/**
	 * Export everything held about an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (unused: all in one go).
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		unset( $page );
		$items = array();
		foreach ( self::contacts_for( $email ) as $c ) {
			$items[] = array(
				'group_id'    => 'simpace-contacts',
				'group_label' => __( 'SIMPace contact', 'simpace' ),
				'item_id'     => 'simpace-contact-' . (int) $c['id'],
				'data'        => array(
					array(
						'name'  => __( 'Name', 'simpace' ),
						'value' => trim( $c['first_name'] . ' ' . $c['last_name'] ),
					),
					array(
						'name'  => __( 'Phone', 'simpace' ),
						'value' => $c['phone_e164'],
					),
					array(
						'name'  => __( 'Email', 'simpace' ),
						'value' => $c['email'],
					),
					array(
						'name'  => __( 'Status', 'simpace' ),
						'value' => $c['status'],
					),
					array(
						'name'  => __( 'Consent source', 'simpace' ),
						'value' => $c['consent_source'],
					),
				),
			);
			$msgs    = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, body_rendered, state, updated_at FROM ' . SIMPace_Installer::table( 'messages' ) . ' WHERE contact_id = %d ORDER BY id', (int) $c['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
			foreach ( $msgs as $m ) {
				$items[] = array(
					'group_id'    => 'simpace-messages',
					'group_label' => __( 'SIMPace messages sent', 'simpace' ),
					'item_id'     => 'simpace-message-' . (int) $m['id'],
					'data'        => array(
						array(
							'name'  => __( 'Message', 'simpace' ),
							'value' => $m['body_rendered'],
						),
						array(
							'name'  => __( 'State', 'simpace' ),
							'value' => $m['state'],
						),
						array(
							'name'  => __( 'Date (UTC)', 'simpace' ),
							'value' => $m['updated_at'],
						),
					),
				);
			}
			$replies = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, body, received_at FROM ' . SIMPace_Installer::table( 'inbound' ) . ' WHERE phone_e164 = %s ORDER BY id', $c['phone_e164'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
			foreach ( $replies as $r ) {
				$items[] = array(
					'group_id'    => 'simpace-replies',
					'group_label' => __( 'SIMPace replies received', 'simpace' ),
					'item_id'     => 'simpace-reply-' . (int) $r['id'],
					'data'        => array(
						array(
							'name'  => __( 'Message', 'simpace' ),
							'value' => $r['body'],
						),
						array(
							'name'  => __( 'Date (UTC)', 'simpace' ),
							'value' => $r['received_at'],
						),
					),
				);
			}
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erase the contact, its group links, messages and gateway events.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (unused).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		unset( $page );
		$contacts = self::contacts_for( $email );
		$removed  = false;
		if ( $contacts ) {
			$ids = array_map( 'intval', wp_list_pluck( $contacts, 'id' ) );
			$in  = implode( ',', $ids );
			$m   = SIMPace_Installer::table( 'messages' );
			$e   = SIMPace_Installer::table( 'events' );
			$wpdb->query( "DELETE FROM {$e} WHERE message_id IN (SELECT id FROM {$m} WHERE contact_id IN ({$in}))" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Ids are cast to int.
			$wpdb->query( "DELETE FROM {$m} WHERE contact_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Ids are cast to int.
			foreach ( wp_list_pluck( $contacts, 'phone_e164' ) as $phone ) {
				SIMPace_Inbound::delete_thread( $phone );
			}
			$removed = SIMPace_Contacts::delete( $ids ) > 0;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
