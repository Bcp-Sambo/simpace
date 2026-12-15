<?php
/**
 * Groups repository.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Groups and their members.
 */
class SIMPace_Groups {

	/**
	 * All groups with member counts and last-messaged time.
	 *
	 * @return array[]
	 */
	public static function all() {
		global $wpdb;
		$g  = SIMPace_Installer::table( 'groups' );
		$gc = SIMPace_Installer::table( 'group_contact' );
		$m  = SIMPace_Installer::table( 'messages' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- Internal table names only.
		$rows = $wpdb->get_results(
			"SELECT g.id, g.name, g.description, g.created_at,
				(SELECT COUNT(*) FROM {$gc} x WHERE x.group_id = g.id) AS members,
				(SELECT MAX(mm.queued_at) FROM {$m} mm INNER JOIN {$gc} y ON y.contact_id = mm.contact_id WHERE y.group_id = g.id) AS last_messaged
			FROM {$g} g ORDER BY g.name ASC",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as &$r ) {
			$r['id']      = (int) $r['id'];
			$r['members'] = (int) $r['members'];
		}
		return (array) $rows;
	}

	/**
	 * One group.
	 *
	 * @param int $id Group id.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . SIMPace_Installer::table( 'groups' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		if ( ! $row ) {
			return null;
		}
		$row['id'] = (int) $row['id'];
		return $row;
	}

	/**
	 * Find a group by exact name (case-insensitive).
	 *
	 * @param string $name Name.
	 * @return array|null
	 */
	public static function find_by_name( $name ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . SIMPace_Installer::table( 'groups' ) . ' WHERE name = %s LIMIT 1', $name ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		return $row ? $row : null;
	}

	/**
	 * Create or rename a group.
	 *
	 * @param array $data name, description.
	 * @param int   $id   Existing id or 0.
	 * @return array|WP_Error
	 */
	public static function save( array $data, $id = 0 ) {
		global $wpdb;
		$name = isset( $data['name'] ) ? mb_substr( sanitize_text_field( (string) $data['name'] ), 0, 150 ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'simpace_invalid_group', __( 'Give the group a name.', 'simpace' ), array( 'status' => 400 ) );
		}
		$clash = self::find_by_name( $name );
		if ( $clash && (int) $clash['id'] !== (int) $id ) {
			return new WP_Error( 'simpace_duplicate_group', __( 'A group with this name already exists.', 'simpace' ), array( 'status' => 409 ) );
		}
		$row = array( 'name' => $name );
		if ( array_key_exists( 'description', $data ) ) {
			$row['description'] = sanitize_textarea_field( (string) $data['description'] );
		}
		if ( $id ) {
			if ( ! self::find( $id ) ) {
				return new WP_Error( 'simpace_not_found', __( 'Group not found.', 'simpace' ), array( 'status' => 404 ) );
			}
			$wpdb->update( SIMPace_Installer::table( 'groups' ), $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		} else {
			$row['created_at'] = gmdate( 'Y-m-d H:i:s' );
			$wpdb->insert( SIMPace_Installer::table( 'groups' ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$id = (int) $wpdb->insert_id;
		}
		return self::find( $id );
	}

	/**
	 * Delete a group. Contacts are kept.
	 *
	 * @param int $id Group id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( SIMPace_Installer::table( 'group_contact' ), array( 'group_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		return (bool) $wpdb->delete( SIMPace_Installer::table( 'groups' ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	}

	/**
	 * Add contacts to a group (ignores ones already in it).
	 *
	 * @param int   $group_id    Group id.
	 * @param int[] $contact_ids Contact ids.
	 * @return int Rows added.
	 */
	public static function add_contacts( $group_id, array $contact_ids ) {
		global $wpdb;
		$added = 0;
		foreach ( array_filter( array_map( 'intval', $contact_ids ) ) as $cid ) {
			$added += (int) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . SIMPace_Installer::table( 'group_contact' ) . ' (group_id, contact_id) VALUES (%d, %d)', $group_id, $cid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		}
		return $added;
	}

	/**
	 * Remove contacts from a group.
	 *
	 * @param int   $group_id    Group id.
	 * @param int[] $contact_ids Contact ids.
	 * @return int Rows removed.
	 */
	public static function remove_contacts( $group_id, array $contact_ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $contact_ids ) );
		if ( empty( $ids ) ) {
			return 0;
		}
		$in = implode( ',', $ids );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . SIMPace_Installer::table( 'group_contact' ) . " WHERE group_id = %d AND contact_id IN ({$in})", $group_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Ids are cast to int.
	}

	/**
	 * Replace the set of groups one contact belongs to.
	 *
	 * @param int   $contact_id Contact id.
	 * @param int[] $group_ids  Group ids.
	 * @return void
	 */
	public static function set_contact_groups( $contact_id, array $group_ids ) {
		global $wpdb;
		$wpdb->delete( SIMPace_Installer::table( 'group_contact' ), array( 'contact_id' => (int) $contact_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		foreach ( array_unique( array_filter( $group_ids ) ) as $gid ) {
			if ( self::find( $gid ) ) {
				self::add_contacts( $gid, array( $contact_id ) );
			}
		}
	}

	/**
	 * Contact rows (id, phone, status, names) for several groups, for sending.
	 *
	 * @param int[] $group_ids Group ids.
	 * @return array[]
	 */
	public static function contacts_for_sending( array $group_ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $group_ids ) );
		if ( empty( $ids ) ) {
			return array();
		}
		$in   = implode( ',', $ids );
		$c    = SIMPace_Installer::table( 'contacts' );
		$gc   = SIMPace_Installer::table( 'group_contact' );
		$rows = $wpdb->get_results( "SELECT DISTINCT c.id, c.first_name, c.last_name, c.phone_e164, c.status FROM {$c} c INNER JOIN {$gc} gc ON gc.contact_id = c.id WHERE gc.group_id IN ({$in}) ORDER BY c.id", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Ids are cast to int.
		return (array) $rows;
	}
}
