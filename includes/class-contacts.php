<?php
/**
 * Contacts repository.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * CRUD, search and opt-out for contacts.
 */
class SIMPace_Contacts {

	const STATUSES = array( 'active', 'opted_out', 'invalid' );

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function t() {
		return SIMPace_Installer::table( 'contacts' );
	}

	/**
	 * Reason code to message.
	 *
	 * @param string $code Reason from SIMPace_Phone.
	 * @return string
	 */
	public static function phone_reason( $code ) {
		$map = array(
			'empty'          => __( 'No phone number.', 'simpace' ),
			'invalid_chars'  => __( 'The number contains characters that are not allowed.', 'simpace' ),
			'invalid_format' => __( 'The number is not in a recognised format.', 'simpace' ),
			'too_short'      => __( 'The number is too short.', 'simpace' ),
			'too_long'       => __( 'The number is too long.', 'simpace' ),
			'invalid_length' => __( 'The number has the wrong length for its country.', 'simpace' ),
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : __( 'Invalid number.', 'simpace' );
	}

	/**
	 * Normalise using the site's default country and the filter hook.
	 *
	 * @param string $input Number as typed.
	 * @return array
	 */
	public static function normalize_phone( $input ) {
		$r = SIMPace_Phone::normalize( $input, (string) SIMPace_Settings::get( 'country_code' ) );
		/**
		 * Filter a normalised phone result.
		 *
		 * @param array  $r     ok, e164, reason.
		 * @param string $input Original input.
		 */
		return apply_filters( 'simpace_normalize_phone', $r, $input );
	}

	/**
	 * One contact with its groups.
	 *
	 * @param int $id Contact id.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		if ( ! $row ) {
			return null;
		}
		$rows = self::attach_groups( array( $row ) );
		return $rows[0];
	}

	/**
	 * Find by E.164 number.
	 *
	 * @param string $e164 Number.
	 * @return array|null
	 */
	public static function find_by_phone( $e164 ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE phone_e164 = %s', $e164 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		return $row ? $row : null;
	}

	/**
	 * Add a "groups" list of {id,name} to each contact row.
	 *
	 * @param array[] $rows Contact rows.
	 * @return array[]
	 */
	private static function attach_groups( array $rows ) {
		global $wpdb;
		if ( empty( $rows ) ) {
			return $rows;
		}
		$ids = array_map( 'intval', array_column( $rows, 'id' ) );
		$in  = implode( ',', $ids );
		$gt  = SIMPace_Installer::table( 'groups' );
		$gc  = SIMPace_Installer::table( 'group_contact' );
		$map = array();
		$res = $wpdb->get_results( "SELECT gc.contact_id, g.id, g.name FROM {$gc} gc INNER JOIN {$gt} g ON g.id = gc.group_id WHERE gc.contact_id IN ({$in}) ORDER BY g.name", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Ids are cast to int above.
		foreach ( (array) $res as $g ) {
			$map[ (int) $g['contact_id'] ][] = array(
				'id'   => (int) $g['id'],
				'name' => $g['name'],
			);
		}
		foreach ( $rows as &$row ) {
			$row['id']     = (int) $row['id'];
			$row['groups'] = isset( $map[ $row['id'] ] ) ? $map[ $row['id'] ] : array();
			unset( $row['custom'] );
		}
		return $rows;
	}

	/**
	 * List contacts.
	 *
	 * @param array $args search, group_id, status, page, per_page.
	 * @return array{items:array[],total:int,page:int,per_page:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$t        = self::t();
		$gc       = SIMPace_Installer::table( 'group_contact' );
		$page     = max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 );
		$per_page = min( 100, max( 1, isset( $args['per_page'] ) ? (int) $args['per_page'] : 25 ) );
		$where    = array( '1=1' );
		$params   = array();

		if ( ! empty( $args['search'] ) ) {
			$like   = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$digits = preg_replace( '/\D+/', '', (string) $args['search'] );
			// A local number such as 08031234567 is stored as +2348031234567, so also search without the leading zeros.
			$core    = strlen( $digits ) >= 6 ? ltrim( $digits, '0' ) : $digits;
			$where[] = '(c.first_name LIKE %s OR c.last_name LIKE %s OR CONCAT(c.first_name, \' \', c.last_name) LIKE %s OR c.phone_e164 LIKE %s OR c.email LIKE %s' . ( '' !== $digits ? ' OR c.phone_e164 LIKE %s' : '' ) . ( '' !== $core && $core !== $digits ? ' OR c.phone_e164 LIKE %s' : '' ) . ')';
			array_push( $params, $like, $like, $like, $like, $like );
			if ( '' !== $digits ) {
				$params[] = '%' . $wpdb->esc_like( $digits ) . '%';
			}
			if ( '' !== $core && $core !== $digits ) {
				$params[] = '%' . $wpdb->esc_like( $core ) . '%';
			}
		}
		if ( ! empty( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ) {
			$where[]  = 'c.status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['group_id'] ) ) {
			$where[]  = "c.id IN (SELECT contact_id FROM {$gc} WHERE group_id = %d)";
			$params[] = (int) $args['group_id'];
		}
		$where_sql = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM {$t} c WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Placeholders only; internal table name.

		$list_sql = "SELECT c.* FROM {$t} c WHERE {$where_sql} ORDER BY c.created_at DESC, c.id DESC LIMIT %d OFFSET %d";
		$p2       = array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) );
		$rows     = $wpdb->get_results( $wpdb->prepare( $list_sql, $p2 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Placeholders only; internal table name.

		return array(
			'items'    => self::attach_groups( (array) $rows ),
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Create or update a contact.
	 *
	 * @param array $data  first_name, last_name, phone, email, status, consent_source, group_ids.
	 * @param int   $id    Existing id, or 0 to create.
	 * @return array|WP_Error The saved contact.
	 */
	public static function save( array $data, $id = 0 ) {
		global $wpdb;
		$existing = $id ? self::find( $id ) : null;
		if ( $id && ! $existing ) {
			return new WP_Error( 'simpace_not_found', __( 'Contact not found.', 'simpace' ), array( 'status' => 404 ) );
		}

		$row = array();
		foreach ( array( 'first_name', 'last_name' ) as $f ) {
			if ( array_key_exists( $f, $data ) ) {
				$row[ $f ] = mb_substr( sanitize_text_field( (string) $data[ $f ] ), 0, 100 );
			}
		}
		if ( array_key_exists( 'email', $data ) ) {
			$email = sanitize_email( (string) $data['email'] );
			if ( '' !== (string) $data['email'] && '' === $email ) {
				return new WP_Error( 'simpace_invalid_email', __( 'That email address does not look right.', 'simpace' ), array( 'status' => 400 ) );
			}
			$row['email'] = $email;
		}
		if ( array_key_exists( 'consent_source', $data ) ) {
			$row['consent_source'] = mb_substr( sanitize_text_field( (string) $data['consent_source'] ), 0, 50 );
		}

		if ( array_key_exists( 'phone', $data ) || ! $id ) {
			$raw   = isset( $data['phone'] ) ? (string) $data['phone'] : '';
			$phone = self::normalize_phone( $raw );
			if ( ! $phone['ok'] ) {
				return new WP_Error(
					'simpace_invalid_phone',
					self::phone_reason( $phone['reason'] ),
					array(
						'status' => 400,
						'reason' => $phone['reason'],
					)
				);
			}
			$clash = self::find_by_phone( $phone['e164'] );
			if ( $clash && (int) $clash['id'] !== (int) $id ) {
				return new WP_Error( 'simpace_duplicate_phone', __( 'A contact with this number already exists.', 'simpace' ), array( 'status' => 409 ) );
			}
			$row['phone_e164'] = $phone['e164'];
			$row['phone_raw']  = mb_substr( sanitize_text_field( $raw ), 0, 60 );
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		if ( array_key_exists( 'status', $data ) ) {
			if ( ! in_array( $data['status'], self::STATUSES, true ) ) {
				return new WP_Error( 'simpace_invalid_status', __( 'Unknown contact status.', 'simpace' ), array( 'status' => 400 ) );
			}
			$row['status'] = $data['status'];
			$was           = $existing ? $existing['status'] : 'active';
			if ( 'opted_out' === $data['status'] && 'opted_out' !== $was ) {
				$row['opted_out_at'] = $now;
			}
			if ( 'active' === $data['status'] && 'opted_out' === $was ) {
				$row['opted_in_at'] = $now;
			}
		}

		$row['updated_at'] = $now;
		if ( $id ) {
			$wpdb->update( self::t(), $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		} else {
			$row              += array(
				'first_name'  => '',
				'last_name'   => '',
				'status'      => 'active',
				'opted_in_at' => $now,
			);
			$row['created_at'] = $now;
			$wpdb->insert( self::t(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$id = (int) $wpdb->insert_id;
			if ( ! $id ) {
				return new WP_Error( 'simpace_db_error', __( 'The contact could not be saved.', 'simpace' ), array( 'status' => 500 ) );
			}
		}

		if ( isset( $data['group_ids'] ) && is_array( $data['group_ids'] ) ) {
			SIMPace_Groups::set_contact_groups( $id, array_map( 'intval', $data['group_ids'] ) );
		}
		return self::find( $id );
	}

	/**
	 * Delete contacts. Their messages stay, unlinked.
	 *
	 * @param int[] $ids Ids.
	 * @return int Rows deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( empty( $ids ) ) {
			return 0;
		}
		$in = implode( ',', $ids );
		$wpdb->query( 'DELETE FROM ' . SIMPace_Installer::table( 'group_contact' ) . " WHERE contact_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Ids are cast to int.
		$wpdb->query( 'UPDATE ' . SIMPace_Installer::table( 'messages' ) . " SET contact_id = NULL WHERE contact_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Ids are cast to int.
		return (int) $wpdb->query( 'DELETE FROM ' . self::t() . " WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Ids are cast to int.
	}

	/**
	 * Set status on several contacts.
	 *
	 * @param int[]  $ids    Ids.
	 * @param string $status active or opted_out.
	 * @return int Rows changed.
	 */
	public static function set_status( array $ids, $status ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( empty( $ids ) || ! in_array( $status, self::STATUSES, true ) ) {
			return 0;
		}
		$in   = implode( ',', $ids );
		$now  = gmdate( 'Y-m-d H:i:s' );
		$col  = 'opted_out' === $status ? ', opted_out_at = %s' : ( 'active' === $status ? ', opted_in_at = %s' : '' );
		$sql  = 'UPDATE ' . self::t() . " SET status = %s, updated_at = %s{$col} WHERE id IN ({$in})";
		$args = array( $status, $now );
		if ( '' !== $col ) {
			$args[] = $now;
		}
		return (int) $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Ids are cast to int.
	}

	/**
	 * Totals by status.
	 *
	 * @return array{total:int,active:int,opted_out:int,invalid:int}
	 */
	public static function counts() {
		global $wpdb;
		$out  = array(
			'total'     => 0,
			'active'    => 0,
			'opted_out' => 0,
			'invalid'   => 0,
		);
		$rows = $wpdb->get_results( 'SELECT status, COUNT(*) AS n FROM ' . self::t() . ' GROUP BY status', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		foreach ( (array) $rows as $r ) {
			if ( isset( $out[ $r['status'] ] ) ) {
				$out[ $r['status'] ] = (int) $r['n'];
			}
			$out['total'] += (int) $r['n'];
		}
		return $out;
	}
}
