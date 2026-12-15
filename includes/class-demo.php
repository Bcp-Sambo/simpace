<?php
/**
 * Demo data: fake contacts, groups and campaigns that are easy to remove.
 *
 * Demo messages are written straight to the database. They never go to a gateway,
 * and the queue ignores demo campaigns unless the mock gateway is selected.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads and removes demo data. Everything created is tracked in one option.
 */
class SIMPace_Demo {

	const OPTION = 'simpace_demo_ids';

	/**
	 * Ids of demo campaigns, so the queue can skip them on a real gateway.
	 *
	 * @return int[]
	 */
	public static function campaign_ids() {
		$ids = get_option( self::OPTION, array() );
		return isset( $ids['campaigns'] ) ? array_map( 'intval', $ids['campaigns'] ) : array();
	}

	/**
	 * Is demo data present?
	 *
	 * @return bool
	 */
	public static function is_loaded() {
		return (bool) get_option( self::OPTION );
	}

	/**
	 * Create the demo data.
	 *
	 * @return array{loaded:bool,contacts:int,groups:int,campaigns:int}
	 */
	public static function load() {
		global $wpdb;
		if ( self::is_loaded() ) {
			return array(
				'loaded'    => false,
				'contacts'  => 0,
				'groups'    => 0,
				'campaigns' => 0,
			);
		}
		$ids = array(
			'contacts'  => array(),
			'groups'    => array(),
			'campaigns' => array(),
		);

		$groups = array();
		foreach ( array( 'Demo: Choir', 'Demo: Youth' ) as $name ) {
			$g = SIMPace_Groups::find_by_name( $name );
			$g = $g ? $g : SIMPace_Groups::save(
				array(
					'name'        => $name,
					'description' => 'Demo data',
				)
			);
			if ( is_array( $g ) ) {
				$groups[]        = (int) $g['id'];
				$ids['groups'][] = (int) $g['id'];
			}
		}

		// Fake numbers in a clearly artificial range. Endings 99, 00 and 77 trigger the mock gateway's failure cases.
		$people = array(
			array( 'Adaeze', 'Okafor', '08030000001' ),
			array( 'Tunde', 'Bakare', '08030000002' ),
			array( 'Amina', 'Yusuf', '08030000003' ),
			array( 'Emeka', 'Nwosu', '08030000004' ),
			array( 'Folake', 'Adeyemi', '08030000099' ),
			array( 'Ibrahim', 'Musa', '08030000006' ),
			array( 'Chinedu', 'Eze', '08030000007' ),
			array( 'Ngozi', 'Obi', '08030000077' ),
			array( 'Seyi', 'Ogunleye', '08030000009' ),
			array( 'Hauwa', 'Bello', '08030000010' ),
			array( 'Kelechi', 'Uche', '08030000011' ),
			array( 'Yetunde', 'Alade', '08030000100' ),
		);
		foreach ( $people as $i => $p ) {
			$c = SIMPace_Contacts::save(
				array(
					'first_name'     => $p[0],
					'last_name'      => $p[1],
					'phone'          => $p[2],
					'consent_source' => 'demo',
					'status'         => 5 === $i ? 'opted_out' : 'active',
					'group_ids'      => array( $groups[ $i % 2 ] ),
				)
			);
			if ( is_array( $c ) ) {
				$ids['contacts'][] = (int) $c['id'];
			}
		}

		$now  = time();
		$plan = array(
			array(
				'title'  => '[Demo] Sunday service reminder',
				'body'   => 'Hi, a reminder that Sunday service starts at 9am. Please arrive early and invite someone.',
				'status' => 'sending',
				'start'  => $now - 3 * HOUR_IN_SECONDS,
				'states' => array( 'delivered', 'delivered', 'delivered', 'delivered', 'delivered', 'sent', 'sent', 'queued', 'failed', 'delivered' ),
			),
			array(
				'title'  => '[Demo] Choir rehearsal moved',
				'body'   => 'Choir rehearsal has moved to 6pm on Saturday.',
				'status' => 'done',
				'start'  => $now - 2 * DAY_IN_SECONDS,
				'states' => array( 'delivered', 'delivered', 'delivered', 'delivered', 'failed', 'expired', 'delivered' ),
			),
			array(
				'title'  => '[Demo] Youth camp payment',
				'body'   => 'Youth camp fees are due this Friday.',
				'status' => 'paused',
				'start'  => $now - 5 * DAY_IN_SECONDS,
				'states' => array( 'delivered', 'delivered', 'pending', 'pending', 'pending', 'pending' ),
			),
			array(
				'title'  => '[Demo] Carol night invitation',
				'body'   => 'You are invited to Carol Night on Friday at 4pm.',
				'status' => 'draft',
				'start'  => 0,
				'states' => array( 'pending', 'pending', 'pending' ),
			),
		);

		$mt = SIMPace_Installer::table( 'messages' );
		foreach ( $plan as $c ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
				SIMPace_Installer::table( 'campaigns' ),
				array(
					'title'       => $c['title'],
					'body'        => $c['body'],
					'status'      => $c['status'],
					'started_at'  => $c['start'] ? gmdate( 'Y-m-d H:i:s', $c['start'] ) : null,
					'finished_at' => 'done' === $c['status'] ? gmdate( 'Y-m-d H:i:s', $c['start'] + HOUR_IN_SECONDS ) : null,
					'created_by'  => get_current_user_id(),
					'total'       => count( $c['states'] ),
					'created_at'  => gmdate( 'Y-m-d H:i:s', $c['start'] ? $c['start'] : $now ),
				)
			);
			$cid                = (int) $wpdb->insert_id;
			$ids['campaigns'][] = $cid;
			foreach ( $c['states'] as $k => $state ) {
				$contact_id = isset( $ids['contacts'][ $k ] ) ? $ids['contacts'][ $k ] : null;
				$phone      = $contact_id ? $wpdb->get_var( $wpdb->prepare( 'SELECT phone_e164 FROM ' . SIMPace_Installer::table( 'contacts' ) . ' WHERE id = %d', $contact_id ) ) : '+2348030000001'; // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
				$t          = $c['start'] ? $c['start'] + ( $k * 90 ) : $now;
				$row        = array(
					'campaign_id'        => $cid,
					'contact_id'         => $contact_id,
					'phone_e164'         => $phone,
					'body_rendered'      => $c['body'],
					'segments'           => 1,
					'state'              => $state,
					'attempts'           => 'pending' === $state ? 0 : ( 'failed' === $state ? 2 : 1 ),
					'last_error'         => 'failed' === $state ? 'RESULT_RIL_GENERIC_ERROR' : ( 'expired' === $state ? 'Not delivered within 6 hours' : '' ),
					'gateway_message_id' => 'pending' === $state ? null : 'demo-' . $cid . '-' . $k,
					'queued_at'          => 'pending' === $state ? null : gmdate( 'Y-m-d H:i:s', $t ),
					'sent_at'            => in_array( $state, array( 'sent', 'delivered' ), true ) ? gmdate( 'Y-m-d H:i:s', $t + 5 ) : null,
					'delivered_at'       => 'delivered' === $state ? gmdate( 'Y-m-d H:i:s', $t + 12 ) : null,
					'updated_at'         => gmdate( 'Y-m-d H:i:s', 'queued' === $state ? $now : $t + 12 ),
				);
				$wpdb->insert( $mt, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			}
		}
		update_option( self::OPTION, $ids, false );
		return array(
			'loaded'    => true,
			'contacts'  => count( $ids['contacts'] ),
			'groups'    => count( $ids['groups'] ),
			'campaigns' => count( $ids['campaigns'] ),
		);
	}

	/**
	 * Remove everything the demo created.
	 *
	 * @return array{removed:bool}
	 */
	public static function remove() {
		$ids = get_option( self::OPTION, array() );
		if ( empty( $ids ) ) {
			return array( 'removed' => false );
		}
		foreach ( isset( $ids['campaigns'] ) ? $ids['campaigns'] : array() as $cid ) {
			SIMPace_Campaigns::delete( (int) $cid );
		}
		global $wpdb;
		foreach ( isset( $ids['campaigns'] ) ? $ids['campaigns'] : array() as $cid ) {
			// A demo campaign left in "sending" would refuse deletion above.
			$wpdb->delete( SIMPace_Installer::table( 'messages' ), array( 'campaign_id' => (int) $cid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$wpdb->delete( SIMPace_Installer::table( 'campaigns' ), array( 'id' => (int) $cid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			delete_option( 'simpace_campaign_sel_' . $cid );
		}
		SIMPace_Contacts::delete( isset( $ids['contacts'] ) ? $ids['contacts'] : array() );
		foreach ( isset( $ids['groups'] ) ? $ids['groups'] : array() as $gid ) {
			SIMPace_Groups::delete( (int) $gid );
		}
		delete_option( self::OPTION );
		return array( 'removed' => true );
	}
}
