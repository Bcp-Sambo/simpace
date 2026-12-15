<?php
/**
 * The queue: the cron tick that expires, retries, polls and releases messages.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Releases pending messages to the gateway in paced chunks.
 */
class SIMPace_Queue {

	const LOCK = 'simpace_tick_lock';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function m() {
		return SIMPace_Installer::table( 'messages' );
	}

	/**
	 * Cron entry point.
	 *
	 * @return array Summary of what the tick did.
	 */
	public static function tick() {
		$summary = array(
			'ran'      => false,
			'released' => 0,
			'note'     => '',
		);
		if ( ! self::lock() ) {
			$summary['note'] = 'locked';
			return $summary;
		}
		try {
			$summary = self::run();
		} finally {
			delete_option( self::LOCK );
		}
		return $summary;
	}

	/**
	 * Take the tick lock. A lock older than two minutes is considered stale.
	 *
	 * @return bool
	 */
	private static function lock() {
		if ( add_option( self::LOCK, time(), '', 'no' ) ) {
			return true;
		}
		$held = (int) get_option( self::LOCK );
		if ( $held && time() - $held > 120 ) {
			update_option( self::LOCK, time(), false );
			return true;
		}
		return false;
	}

	/**
	 * One tick.
	 *
	 * @return array
	 */
	private static function run() {
		global $wpdb;
		$m       = self::m();
		$s       = SIMPace_Settings::all();
		$summary = array(
			'ran'      => true,
			'released' => 0,
			'note'     => '',
		);
		update_option( 'simpace_last_tick', time(), false );

		if ( 'mock' === $s['gateway_driver'] && class_exists( 'SIMPace_Gateway_Mock' ) ) {
			SIMPace_Gateway_Mock::pump();
		}

		$now = gmdate( 'Y-m-d H:i:s' );

		// 1. Expire: released but never reported back within the TTL.
		$ttl_cut = gmdate( 'Y-m-d H:i:s', time() - ( (int) $s['ttl_hours'] * HOUR_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$m} SET state = 'expired', last_error = %s, updated_at = %s WHERE state = 'queued' AND queued_at < %s AND (gateway_message_id IS NULL OR gateway_message_id NOT LIKE %s)", sprintf( /* translators: %d: hours. */ __( 'Not delivered within %d hours', 'simpace' ), (int) $s['ttl_hours'] ), $now, $ttl_cut, $wpdb->esc_like( 'demo-' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.

		// 2. Retries that are due go back to pending.
		$wpdb->query( $wpdb->prepare( "UPDATE {$m} SET state = 'pending', next_attempt_at = NULL, updated_at = %s WHERE state = 'failed' AND next_attempt_at IS NOT NULL AND next_attempt_at <= %s", $now, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.

		// Scheduled campaigns whose time has come start sending.
		SIMPace_Campaigns::start_due_scheduled();

		// Radio-failure run (likely no airtime): pause sending and alert.
		SIMPace_Sim_Watch::check();

		// Is the phone still checking in with the gateway? At most every five minutes.
		SIMPace_Phone_Watch::check();

		$gateway = SIMPace_Gateways::make();
		if ( ! $gateway ) {
			$summary['note'] = 'not_configured';
			SIMPace_Campaigns::finish_completed();
			return $summary;
		}

		// 3. Fallback poll for messages with no news.
		self::poll( $gateway );

		// 4. Release.
		$quiet = SIMPace_Queue_Planner::is_quiet(
			SIMPace_Queue_Planner::minutes( current_time( 'H:i' ) ),
			$s['quiet_start'],
			$s['quiet_end'],
			(bool) $s['quiet_enabled']
		);
		$c     = SIMPace_Installer::table( 'campaigns' );
		// Demo campaigns are never released to a real gateway.
		$skip = '';
		if ( 'mock' !== $s['gateway_driver'] && SIMPace_Demo::campaign_ids() ) {
			$skip = ' AND (m.campaign_id IS NULL OR m.campaign_id NOT IN (' . implode( ',', SIMPace_Demo::campaign_ids() ) . '))';
		}
		$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$m} m LEFT JOIN {$c} c ON c.id = m.campaign_id WHERE m.state = 'pending' AND (m.campaign_id IS NULL OR c.status = 'sending'){$skip}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names.
		$queued  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$m} WHERE state = 'queued'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		$chunk   = SIMPace_Queue_Planner::per_tick_cap( (int) $s['chunk_size'], (int) $s['pace_seconds'] );
		$count   = SIMPace_Queue_Planner::release_count( $pending, $queued, $chunk, (int) $s['max_queued'], $quiet );

		if ( $quiet && $pending > 0 ) {
			$summary['note'] = 'quiet_hours';
		} elseif ( $pending > 0 && 0 === $count ) {
			$summary['note'] = 'back_pressure';
		}

		if ( $count > 0 ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.id, m.campaign_id, m.contact_id, m.phone_e164, m.body_rendered, m.attempts, m.source FROM {$m} m LEFT JOIN {$c} c ON c.id = m.campaign_id WHERE m.state = 'pending' AND (m.campaign_id IS NULL OR c.status = 'sending'){$skip} ORDER BY m.id ASC LIMIT %d", $count ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names.
			foreach ( (array) $rows as $row ) {
				$outcome = self::release_one( $gateway, $row, $s );
				if ( 'sent' === $outcome ) {
					++$summary['released'];
					continue;
				}
				if ( 'continue' === $outcome ) {
					continue;
				}
				$summary['note'] = $outcome; // busy, auth or error: stop this tick.
				break;
			}
		}

		SIMPace_Campaigns::finish_completed();
		self::housekeeping( (int) $s['log_retention_days'] );
		return $summary;
	}

	/**
	 * Hand one pending message to the gateway.
	 *
	 * @param SIMPace_Gateway $gateway Driver.
	 * @param array           $row     Message row.
	 * @param array           $s       Settings.
	 * @return string sent, continue (rejected, handled), or busy, auth, error (stop the tick).
	 */
	private static function release_one( SIMPace_Gateway $gateway, array $row, array $s ) {
		global $wpdb;
		$m       = self::m();
		$attempt = (int) $row['attempts'] + 1;
		$now     = gmdate( 'Y-m-d H:i:s' );

		// Claim the row first so a second tick can never send it twice.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$m} SET state = 'queued', attempts = %d, queued_at = %s, next_attempt_at = NULL, last_error = '', updated_at = %s WHERE id = %d AND state = 'pending'", $attempt, $now, $now, $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		if ( 1 !== (int) $claimed ) {
			return 'continue';
		}

		$client_id = 'sp' . substr( md5( home_url() ), 0, 6 ) . '-' . $row['id'] . '-' . $attempt;
		$result    = $gateway->send(
			$row['phone_e164'],
			$row['body_rendered'],
			array(
				'client_id' => $client_id,
				'ttl'       => (int) $s['ttl_hours'] * HOUR_IN_SECONDS,
			)
		);

		if ( $result->is_accepted() ) {
			$wpdb->update( $m, array( 'gateway_message_id' => $result->message_id ? $result->message_id : $client_id ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			/**
			 * Fires when a message has been handed to the gateway.
			 *
			 * @param int $message_id Message id.
			 */
			do_action( 'simpace_message_queued', (int) $row['id'] );
			return 'sent';
		}

		if ( 'rejected' === $result->status ) {
			// The gateway refused this message for good (HTTP 400). No retry.
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
				$m,
				array(
					'state'      => 'failed',
					'last_error' => $result->error,
					'updated_at' => gmdate( 'Y-m-d H:i:s' ),
				),
				array( 'id' => (int) $row['id'] )
			);
			return 'continue';
		}

		// Busy (503), auth, or a network or server error: put it back untouched and stop.
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$m,
			array(
				'state'      => 'pending',
				'attempts'   => (int) $row['attempts'],
				'queued_at'  => null,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $row['id'] )
		);
		if ( 'auth' === $result->status ) {
			update_option(
				'simpace_gateway_error',
				array(
					'code' => 'auth',
					'at'   => time(),
				),
				false
			);
		}
		return $result->status;
	}

	/**
	 * Ask the gateway about messages that have heard nothing for a while.
	 *
	 * A message the phone handed to Android but never confirmed stays "Processed"
	 * forever, so it is marked unknown and never retried automatically.
	 *
	 * @param SIMPace_Gateway $gateway Driver.
	 * @return void
	 */
	private static function poll( SIMPace_Gateway $gateway ) {
		global $wpdb;
		$m    = self::m();
		$cut  = gmdate( 'Y-m-d H:i:s', time() - ( 15 * MINUTE_IN_SECONDS ) );
		$old  = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, gateway_message_id, state FROM {$m} WHERE gateway_message_id IS NOT NULL AND gateway_message_id NOT LIKE %s AND updated_at < %s AND ((state = 'queued') OR (state = 'sent' AND updated_at > %s)) ORDER BY updated_at ASC LIMIT 10", $wpdb->esc_like( 'demo-' ) . '%', $cut, $old ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		if ( empty( $rows ) ) {
			return;
		}
		$store   = new SIMPace_WP_Store();
		$handler = self::handler( $store );
		$events  = array(
			'Sent'      => 'sms:sent',
			'Delivered' => 'sms:delivered',
			'Failed'    => 'sms:failed',
			'Cancelled' => 'sms:cancelled',
		);
		foreach ( $rows as $row ) {
			$st = $gateway->status( $row['gateway_message_id'] );
			if ( ! $st['ok'] ) {
				continue;
			}
			if ( isset( $events[ $st['gateway_state'] ] ) ) {
				$handler->handle(
					array(
						'deviceId' => 'poll',
						'event'    => $events[ $st['gateway_state'] ],
						'id'       => 'poll-' . $row['gateway_message_id'] . '-' . $st['gateway_state'],
						'payload'  => array(
							'messageId' => $row['gateway_message_id'],
							'reason'    => $st['reason'],
						),
					)
				);
			} elseif ( 'Processed' === $st['gateway_state'] && 'queued' === $row['state'] ) {
				$store->update_message(
					(int) $row['id'],
					array(
						'state'      => 'unknown',
						'last_error' => __( 'Handed to the phone but never confirmed', 'simpace' ),
					)
				);
			}
			// Always bump updated_at so the same message is not polled every minute.
			$wpdb->update( $m, array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		}
	}

	/**
	 * Build a webhook handler wired to current settings.
	 *
	 * @param SIMPace_Message_Store $store Store.
	 * @return SIMPace_Webhook_Handler
	 */
	public static function handler( SIMPace_Message_Store $store ) {
		$s = SIMPace_Settings::all();
		return new SIMPace_Webhook_Handler(
			$store,
			new SIMPace_Retry_Policy( (int) $s['retries'], SIMPace_Retry_Policy::parse_delays( $s['retry_delays'] ) )
		);
	}

	/**
	 * Hourly clean-up of old events.
	 *
	 * @param int $days Retention in days.
	 * @return void
	 */
	private static function housekeeping( $days ) {
		global $wpdb;
		if ( get_transient( 'simpace_housekeeping' ) ) {
			return;
		}
		set_transient( 'simpace_housekeeping', 1, HOUR_IN_SECONDS );
		$cut = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . SIMPace_Installer::table( 'events' ) . ' WHERE received_at < %s', $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
	}
}
