<?php
/**
 * Campaigns: preview, create, progress and actions.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * A campaign is a body plus one message row per recipient.
 */
class SIMPace_Campaigns {

	const STATES = array( 'pending', 'queued', 'sent', 'delivered', 'failed', 'expired', 'unknown', 'cancelled' );

	/**
	 * Table name.
	 *
	 * @param string $name Short name.
	 * @return string
	 */
	private static function t( $name ) {
		return SIMPace_Installer::table( $name );
	}

	/**
	 * Final text for one recipient: signature prefix plus body.
	 *
	 * @param string     $body    Message body.
	 * @param array|null $contact Contact row, if any.
	 * @param string     $group   Group name for the {group} tag.
	 * @return string
	 */
	public static function render_body( $body, $contact = null, $group = '' ) {
		$prefix = trim( (string) SIMPace_Settings::get( 'prefix' ) );
		$text   = SIMPace_Merge_Tags::render( '' !== $prefix ? $prefix . ' ' . $body : $body, $contact, $group );
		/**
		 * Filter a rendered message body.
		 *
		 * @param string     $text    Final text.
		 * @param array|null $contact Contact row.
		 */
		return (string) apply_filters( 'simpace_message_body', $text, $contact );
	}

	/**
	 * Turn group ids and pasted numbers into a filtered recipient list.
	 *
	 * @param int[]    $group_ids Group ids.
	 * @param string[] $numbers   Pasted numbers.
	 * @return array send, opted_out, invalid, duplicates, bad_numbers.
	 */
	public static function resolve_recipients( array $group_ids, array $numbers ) {
		$rows        = SIMPace_Groups::contacts_for_sending( $group_ids );
		$bad_numbers = array();
		foreach ( $numbers as $raw ) {
			$raw = trim( (string) $raw );
			if ( '' === $raw ) {
				continue;
			}
			$p = SIMPace_Contacts::normalize_phone( $raw );
			if ( ! $p['ok'] ) {
				$bad_numbers[] = array(
					'value'  => $raw,
					'reason' => SIMPace_Contacts::phone_reason( $p['reason'] ),
				);
				continue;
			}
			$c = SIMPace_Contacts::find_by_phone( $p['e164'] );
			if ( $c ) {
				$rows[] = array(
					'id'         => (int) $c['id'],
					'first_name' => $c['first_name'],
					'last_name'  => $c['last_name'],
					'phone_e164' => $c['phone_e164'],
					'status'     => $c['status'],
				);
			} else {
				$rows[] = array(
					'id'         => null,
					'first_name' => '',
					'last_name'  => '',
					'phone_e164' => $p['e164'],
					'status'     => 'active',
				);
			}
		}
		$out = SIMPace_Recipient_Filter::filter( $rows );
		// Filter hook: simpace_recipient_allowed lets other code veto a recipient.
		$out['send']        = array_values(
			array_filter(
				$out['send'],
				function ( $c ) {
					return (bool) apply_filters( 'simpace_recipient_allowed', true, $c );
				}
			)
		);
		$out['bad_numbers'] = $bad_numbers;
		return $out;
	}

	/**
	 * Name used for the {group} tag: the first chosen group.
	 *
	 * @param int[] $group_ids Group ids.
	 * @return string
	 */
	private static function group_name( array $group_ids ) {
		foreach ( $group_ids as $gid ) {
			$g = SIMPace_Groups::find( (int) $gid );
			if ( $g ) {
				return (string) $g['name'];
			}
		}
		return '';
	}

	/**
	 * Phone number messages come from, for display.
	 *
	 * @return string
	 */
	public static function sender_number() {
		$n = (string) SIMPace_Settings::get( 'phone_number' );
		return '' !== $n ? $n : (string) get_option( 'simpace_device_phone', '' );
	}

	/**
	 * Everything the Compose and confirm screens need.
	 *
	 * @param array $args body, group_ids, numbers.
	 * @return array
	 */
	public static function preview( array $args ) {
		$body  = isset( $args['body'] ) ? (string) $args['body'] : '';
		$r     = self::resolve_recipients(
			isset( $args['group_ids'] ) ? array_map( 'intval', (array) $args['group_ids'] ) : array(),
			isset( $args['numbers'] ) ? array_map( 'sanitize_text_field', (array) $args['numbers'] ) : array()
		);
		$s     = SIMPace_Settings::all();
		$first = $r['send'] ? $r['send'][0] : null;
		$group = self::group_name( isset( $args['group_ids'] ) ? (array) $args['group_ids'] : array() );
		$text  = self::render_body( $body, $first, $group );
		$seg   = SIMPace_Segments::count( $text );
		$count = count( $r['send'] );
		$total = 0;
		$each  = $seg['segments'];
		foreach ( $r['send'] as $c ) {
			$n      = SIMPace_Segments::count( self::render_body( $body, $c, $group ) )['segments'];
			$total += $n;
			$each   = max( $each, $n );
		}
		return array(
			'recipients'     => $count,
			'opted_out'      => $r['opted_out'],
			'invalid'        => $r['invalid'],
			'duplicates'     => $r['duplicates'],
			'bad_numbers'    => $r['bad_numbers'],
			'text'           => $text,
			'sample_to'      => $first ? $first['phone_e164'] : '',
			'encoding'       => $seg['encoding'],
			'chars'          => $seg['chars'],
			'units'          => $seg['units'],
			'segments_each'  => $each,
			'segments_total' => $total,
			'unknown_tags'   => SIMPace_Merge_Tags::unknown( $body ),
			'per_segment'    => $seg['per_segment'],
			'remaining'      => $seg['remaining'],
			'non_gsm'        => $seg['non_gsm'],
			'eta_seconds'    => SIMPace_Queue_Planner::estimate_seconds( $count, (int) $s['assumed_delay_secs'], (int) $s['pace_seconds'] ),
			'chunk_size'     => (int) $s['chunk_size'],
			'sender_number'  => self::sender_number(),
			'quiet_enabled'  => (bool) $s['quiet_enabled'],
			'quiet_start'    => $s['quiet_start'],
			'quiet_end'      => $s['quiet_end'],
			'ttl_hours'      => (int) $s['ttl_hours'],
		);
	}

	/**
	 * Create a campaign and its message rows.
	 *
	 * @param array  $args    title, body, group_ids, numbers.
	 * @param string $mode    send or draft.
	 * @param int    $edit_id Existing draft to replace, or 0.
	 * @return array|WP_Error
	 */
	public static function create( array $args, $mode = 'send', $edit_id = 0 ) {
		global $wpdb;
		$title = mb_substr( sanitize_text_field( isset( $args['title'] ) ? (string) $args['title'] : '' ), 0, 190 );
		$body  = sanitize_textarea_field( isset( $args['body'] ) ? (string) $args['body'] : '' );
		if ( '' === $title ) {
			return new WP_Error( 'simpace_campaign_title', __( 'Give the campaign a name.', 'simpace' ), array( 'status' => 400 ) );
		}
		if ( '' === trim( $body ) ) {
			return new WP_Error( 'simpace_campaign_body', __( 'Write a message first.', 'simpace' ), array( 'status' => 400 ) );
		}
		$group_ids = isset( $args['group_ids'] ) ? array_map( 'intval', (array) $args['group_ids'] ) : array();
		$numbers   = isset( $args['numbers'] ) ? array_map( 'sanitize_text_field', (array) $args['numbers'] ) : array();
		$r         = self::resolve_recipients( $group_ids, $numbers );
		if ( 'send' === $mode && empty( $r['send'] ) ) {
			return new WP_Error( 'simpace_campaign_recipients', __( 'There is nobody to send to. Pick a group or add a number.', 'simpace' ), array( 'status' => 400 ) );
		}

		$when = null;
		if ( 'send' === $mode && ! empty( $args['scheduled_at'] ) ) {
			$ts = SIMPace_Schedule::to_utc_ts( (string) $args['scheduled_at'], wp_timezone(), time() );
			if ( is_string( $ts ) ) {
				$messages = array(
					'invalid'  => __( 'That date and time is not valid.', 'simpace' ),
					'too_soon' => __( 'Pick a time at least a few minutes from now.', 'simpace' ),
					'too_far'  => __( 'Pick a time within the next year.', 'simpace' ),
				);
				return new WP_Error( 'simpace_campaign_schedule', $messages[ $ts ], array( 'status' => 400 ) );
			}
			$when = gmdate( 'Y-m-d H:i:s', $ts );
		}

		$now    = gmdate( 'Y-m-d H:i:s' );
		$status = 'draft';
		if ( 'send' === $mode ) {
			$status = $when ? 'scheduled' : 'sending';
		}
		$fields = array(
			'title'        => $title,
			'body'         => $body,
			'status'       => $status,
			'scheduled_at' => $when,
			'started_at'   => ( 'send' === $mode && ! $when ) ? $now : null,
			'total'        => count( $r['send'] ),
		);
		if ( $edit_id ) {
			$old = self::get( $edit_id );
			if ( ! $old || 'draft' !== $old['status'] ) {
				return new WP_Error( 'simpace_campaign_locked', __( 'Only drafts can be edited.', 'simpace' ), array( 'status' => 409 ) );
			}
			$wpdb->delete( self::t( 'messages' ), array( 'campaign_id' => (int) $edit_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$wpdb->update( self::t( 'campaigns' ), $fields, array( 'id' => (int) $edit_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$id = (int) $edit_id;
		} else {
			$fields['created_by'] = get_current_user_id();
			$fields['created_at'] = $now;
			$wpdb->insert( self::t( 'campaigns' ), $fields ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$id = (int) $wpdb->insert_id;
		}
		if ( ! $id ) {
			return new WP_Error( 'simpace_db_error', __( 'The campaign could not be saved.', 'simpace' ), array( 'status' => 500 ) );
		}
		update_option(
			'simpace_campaign_sel_' . $id,
			array(
				'group_ids' => $group_ids,
				'numbers'   => $numbers,
			),
			false
		);
		self::insert_messages( $id, $body, $r['send'], self::group_name( $group_ids ) );
		return self::get( $id );
	}

	/**
	 * Insert one pending message per recipient.
	 *
	 * @param int     $campaign_id Campaign.
	 * @param string  $body        Body.
	 * @param array[] $recipients  Recipients.
	 * @param string  $group       Group name for {group}.
	 * @return void
	 */
	private static function insert_messages( $campaign_id, $body, array $recipients, $group = '' ) {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		foreach ( $recipients as $c ) {
			$text = self::render_body( $body, $c, $group );
			$seg  = SIMPace_Segments::count( $text );
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
				self::t( 'messages' ),
				array(
					'campaign_id'   => $campaign_id,
					'contact_id'    => null === $c['id'] ? null : (int) $c['id'],
					'phone_e164'    => $c['phone_e164'],
					'body_rendered' => $text,
					'segments'      => max( 1, $seg['segments'] ),
					'state'         => 'pending',
					'attempts'      => 0,
					'updated_at'    => $now,
				)
			);
		}
	}

	/**
	 * One campaign with state counts.
	 *
	 * @param int $id Campaign id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'campaigns' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		if ( ! $row ) {
			return null;
		}
		$row['id']        = (int) $row['id'];
		$row['counts']    = self::counts( $id );
		$row['total']     = array_sum( $row['counts'] );
		$sel              = get_option( 'simpace_campaign_sel_' . $id, array() );
		$row['selection'] = is_array( $sel ) ? $sel : array();
		return $row;
	}

	/**
	 * Messages per state for a campaign.
	 *
	 * @param int $id Campaign id.
	 * @return array<string,int>
	 */
	public static function counts( $id ) {
		global $wpdb;
		$out  = array_fill_keys( self::STATES, 0 );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT state, COUNT(*) AS n FROM ' . self::t( 'messages' ) . ' WHERE campaign_id = %d GROUP BY state', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		foreach ( (array) $rows as $r ) {
			$out[ $r['state'] ] = (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Campaign list with summary numbers.
	 *
	 * @param string $status Optional status filter.
	 * @return array items, tabs.
	 */
	public static function all( $status = '' ) {
		global $wpdb;
		$c    = self::t( 'campaigns' );
		$m    = self::t( 'messages' );
		$sql  = "SELECT c.id, c.title, c.status, c.scheduled_at, c.started_at, c.finished_at, c.created_at,
				COUNT(m.id) AS total,
				SUM(m.state = 'delivered') AS delivered,
				SUM(m.state = 'failed') AS failed,
				SUM(m.state IN ('delivered','failed','expired','cancelled','unknown')) AS finished
			FROM {$c} c LEFT JOIN {$m} m ON m.campaign_id = c.id";
		$args = array();
		if ( '' !== $status ) {
			$sql   .= ' WHERE c.status = %s';
			$args[] = $status;
		}
		$sql .= ' GROUP BY c.id ORDER BY c.id DESC';
		if ( $args ) {
			$sql = $wpdb->prepare( $sql, $args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Internal table names; placeholders only.
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Prepared above or no variables.
		foreach ( (array) $rows as &$r ) {
			$r['id']        = (int) $r['id'];
			$r['total']     = (int) $r['total'];
			$r['delivered'] = (int) $r['delivered'];
			$r['failed']    = (int) $r['failed'];
			$r['progress']  = $r['total'] > 0 ? (int) round( 100 * (int) $r['finished'] / $r['total'] ) : 0;
			unset( $r['finished'] );
		}
		unset( $r );
		$tabs = array_fill_keys( array( 'all', 'sending', 'scheduled', 'done', 'draft', 'paused', 'cancelled' ), 0 );
		$cnt  = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$c} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		foreach ( (array) $cnt as $t ) {
			$tabs[ $t['status'] ] = (int) $t['n'];
			$tabs['all']         += (int) $t['n'];
		}
		return array(
			'items' => (array) $rows,
			'tabs'  => $tabs,
		);
	}

	/**
	 * Recipients of a campaign, with filters.
	 *
	 * @param int   $id   Campaign id.
	 * @param array $args state, search, page, per_page.
	 * @return array items, total.
	 */
	public static function messages( $id, array $args = array() ) {
		global $wpdb;
		$m        = self::t( 'messages' );
		$c        = self::t( 'contacts' );
		$page     = max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 );
		$per_page = min( 100, max( 1, isset( $args['per_page'] ) ? (int) $args['per_page'] : 25 ) );
		$where    = array( 'm.campaign_id = %d' );
		$params   = array( (int) $id );
		if ( ! empty( $args['state'] ) && in_array( $args['state'], self::STATES, true ) ) {
			$where[]  = 'm.state = %s';
			$params[] = $args['state'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = "(m.phone_e164 LIKE %s OR CONCAT(c.first_name, ' ', c.last_name) LIKE %s)";
			$params[] = $like;
			$params[] = $like;
		}
		$w     = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$m} m LEFT JOIN {$c} c ON c.id = m.contact_id WHERE {$w}", $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Internal table names; placeholders only.
		$p2    = array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT m.id, m.phone_e164, m.state, m.attempts, m.last_error, m.updated_at, m.sent_at, m.delivered_at, m.next_attempt_at, c.first_name, c.last_name FROM {$m} m LEFT JOIN {$c} c ON c.id = m.contact_id WHERE {$w} ORDER BY m.id ASC LIMIT %d OFFSET %d", $p2 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Internal table names; placeholders only.
		foreach ( (array) $rows as &$r ) {
			$r['id']   = (int) $r['id'];
			$r['name'] = trim( $r['first_name'] . ' ' . $r['last_name'] );
			unset( $r['first_name'], $r['last_name'] );
		}
		unset( $r );
		return array(
			'items' => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Pause a sending campaign.
	 *
	 * @param int $id Campaign id.
	 * @return bool
	 */
	public static function pause( $id ) {
		return self::set_status( $id, 'paused', array( 'sending' ) );
	}

	/**
	 * Resume a paused campaign.
	 *
	 * @param int $id Campaign id.
	 * @return bool
	 */
	public static function resume( $id ) {
		$c = self::get( $id );
		if ( $c && 'scheduled' === $c['status'] ) {
			self::drop_unsendable( (int) $id ); // "Send now" on a scheduled campaign.
		}
		return self::set_status( $id, 'sending', array( 'paused', 'draft', 'scheduled' ), true );
	}

	/**
	 * Start scheduled campaigns whose time has come. Called every queue tick.
	 *
	 * @return int Campaigns started.
	 */
	public static function start_due_scheduled() {
		global $wpdb;
		$c   = self::t( 'campaigns' );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$c} WHERE status = 'scheduled' AND scheduled_at <= %s", gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		$n   = 0;
		foreach ( (array) $ids as $id ) {
			self::drop_unsendable( (int) $id );
			if ( self::set_status( (int) $id, 'sending', array( 'scheduled' ), true ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Before a scheduled campaign starts, skip anyone who opted out or became invalid since it was created.
	 *
	 * @param int $id Campaign id.
	 * @return void
	 */
	private static function drop_unsendable( $id ) {
		global $wpdb;
		$m = self::t( 'messages' );
		$k = self::t( 'contacts' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$m} m JOIN {$k} k ON k.id = m.contact_id SET m.state = 'cancelled', m.last_error = %s, m.updated_at = %s WHERE m.campaign_id = %d AND m.state = 'pending' AND k.status <> 'active'", __( 'Opted out or invalid before the scheduled time', 'simpace' ), gmdate( 'Y-m-d H:i:s' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names.
	}

	/**
	 * Cancel: pending messages are cancelled here, queued ones at the gateway where possible.
	 *
	 * @param int $id Campaign id.
	 * @return bool
	 */
	public static function cancel( $id ) {
		global $wpdb;
		if ( ! self::set_status( $id, 'cancelled', array( 'sending', 'paused', 'scheduled', 'draft' ) ) ) {
			return false;
		}
		$m = self::t( 'messages' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$m} SET state = 'cancelled', next_attempt_at = NULL, updated_at = %s WHERE campaign_id = %d AND (state = 'pending' OR (state = 'failed' AND next_attempt_at IS NOT NULL))", gmdate( 'Y-m-d H:i:s' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.

		$gateway = SIMPace_Gateways::make();
		if ( $gateway ) {
			$queued = $wpdb->get_results( $wpdb->prepare( "SELECT id, gateway_message_id FROM {$m} WHERE campaign_id = %d AND state = 'queued' AND gateway_message_id IS NOT NULL LIMIT 100", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
			$store  = new SIMPace_WP_Store();
			foreach ( (array) $queued as $q ) {
				if ( $gateway->cancel( $q['gateway_message_id'] ) ) {
					$store->update_message( (int) $q['id'], array( 'state' => 'cancelled' ) );
				}
			}
		}
		return true;
	}

	/**
	 * Put failed and expired messages back in the queue.
	 *
	 * @param int $id Campaign id.
	 * @return int Messages requeued.
	 */
	public static function retry_failed( $id ) {
		global $wpdb;
		$m = self::t( 'messages' );
		$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$m} SET state = 'pending', next_attempt_at = NULL, updated_at = %s WHERE campaign_id = %d AND state IN ('failed','expired')", gmdate( 'Y-m-d H:i:s' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		if ( $n > 0 ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'campaigns' ) . " SET status = 'sending', finished_at = NULL WHERE id = %d AND status = 'done'", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		}
		return $n;
	}

	/**
	 * Manually resend one message (failed, expired or unknown).
	 *
	 * @param int $message_id Message id.
	 * @return bool
	 */
	public static function retry_message( $message_id ) {
		global $wpdb;
		$m   = self::t( 'messages' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, campaign_id FROM {$m} WHERE id = %d AND state IN ('failed','expired','unknown')", $message_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		if ( ! $row ) {
			return false;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$m,
			array(
				'state'           => 'pending',
				'next_attempt_at' => null,
				'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $message_id )
		);
		if ( $row['campaign_id'] ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'campaigns' ) . " SET status = 'sending', finished_at = NULL WHERE id = %d AND status = 'done'", $row['campaign_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		}
		return true;
	}

	/**
	 * Delete a campaign that is not sending, with its messages.
	 *
	 * @param int $id Campaign id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$c = self::get( $id );
		if ( ! $c || 'sending' === $c['status'] ) {
			return false;
		}
		$wpdb->delete( self::t( 'messages' ), array( 'campaign_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		delete_option( 'simpace_campaign_sel_' . $id );
		return (bool) $wpdb->delete( self::t( 'campaigns' ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	}

	/**
	 * Mark campaigns done when nothing is waiting, and reopen ones that have work again.
	 *
	 * "Waiting" means pending, queued, a retry that is scheduled, or sent within the
	 * last 30 minutes (a delivery report or failure may still arrive). Sent messages
	 * older than that are left as they are, since some carriers never confirm delivery.
	 *
	 * @return int Campaigns finished.
	 */
	public static function finish_completed() {
		global $wpdb;
		$c       = self::t( 'campaigns' );
		$m       = self::t( 'messages' );
		$recent  = gmdate( 'Y-m-d H:i:s', time() - ( 30 * MINUTE_IN_SECONDS ) );
		$waiting = "(m.state IN ('pending','queued') OR (m.state = 'failed' AND m.next_attempt_at IS NOT NULL) OR (m.state = 'sent' AND m.updated_at > %s))";

		// Reopen a finished campaign that has pending work again (for example a retry came due).
		$wpdb->query( "UPDATE {$c} c SET c.status = 'sending', c.finished_at = NULL WHERE c.status = 'done' AND EXISTS (SELECT 1 FROM {$m} m WHERE m.campaign_id = c.id AND (m.state = 'pending' OR (m.state = 'failed' AND m.next_attempt_at IS NOT NULL)))" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names, no variables.

		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT c.id FROM {$c} c WHERE c.status = 'sending' AND NOT EXISTS (SELECT 1 FROM {$m} m WHERE m.campaign_id = c.id AND {$waiting})", $recent ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Internal table names; $waiting holds a %s placeholder.
		foreach ( (array) $ids as $id ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
				$c,
				array(
					'status'      => 'done',
					'finished_at' => gmdate( 'Y-m-d H:i:s' ),
				),
				array( 'id' => (int) $id )
			);
			/**
			 * Fires when a campaign has finished.
			 *
			 * @param int $campaign_id Campaign id.
			 */
			do_action( 'simpace_campaign_finished', (int) $id );
		}
		return count( (array) $ids );
	}

	/**
	 * Move a campaign between statuses.
	 *
	 * @param int      $id      Campaign id.
	 * @param string   $to      New status.
	 * @param string[] $from    Allowed current statuses.
	 * @param bool     $started Stamp started_at if empty.
	 * @return bool
	 */
	private static function set_status( $id, $to, array $from, $started = false ) {
		global $wpdb;
		$c     = self::t( 'campaigns' );
		$in    = "'" . implode( "','", array_map( 'esc_sql', $from ) ) . "'";
		$extra = $started ? ', started_at = COALESCE(started_at, %s)' : '';
		$args  = array( $to );
		if ( $started ) {
			$args[] = gmdate( 'Y-m-d H:i:s' );
		}
		$args[] = (int) $id;
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$c} SET status = %s{$extra} WHERE id = %d AND status IN ({$in})", $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed status list, escaped.
	}
}
