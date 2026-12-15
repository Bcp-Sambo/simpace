<?php
/**
 * Health checks: is everything needed for sending and tracking actually working?
 *
 * The evaluate method is pure (facts in, checks out) and unit tested. The gather method collects the facts from WordPress.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Health screen data.
 */
class SIMPace_Health {

	const STALE_TICK = 300;

	const STUCK_PENDING = 900;

	/**
	 * Pure: turn facts into a list of checks.
	 *
	 * @param array $f Facts (see gather()).
	 * @return array[] Each: id, status (ok|warn|fail), title, detail.
	 */
	public static function evaluate( array $f ) {
		$f      = array_merge(
			array(
				'configured'         => false,
				'mock'               => false,
				'https'              => false,
				'cron_disabled'      => false,
				'tick_age'           => null,
				'webhook_age'        => null,
				'check_ok'           => null,
				'check_message'      => '',
				'check_age'          => null,
				'hooks_registered'   => null,
				'oldest_pending_age' => null,
				'quiet_now'          => false,
				'sent_7d'            => 0,
				'failure_rate_7d'    => null,
				'sim_alert'          => false,
				'sodium'             => true,
				'sent_24h'           => 0,
				'gateway_insecure'   => false,
				'phone_state'        => null,
				'phone_age'          => null,
			),
			$f
		);
		$checks = array();
		$add    = function ( $id, $status, $title, $detail ) use ( &$checks ) {
			$checks[] = array(
				'id'     => $id,
				'status' => $status,
				'title'  => $title,
				'detail' => $detail,
			);
		};

		// Gateway account.
		if ( $f['configured'] ) {
			$add( 'account', 'ok', __( 'Gateway login is saved', 'simpace' ), $f['mock'] ? __( 'The mock gateway is selected. No real SMS are sent.', 'simpace' ) : '' );
		} else {
			$add( 'account', 'fail', __( 'Gateway login is missing', 'simpace' ), __( 'Open Settings, enter the username and password from the SMSGate app, then press Test connection.', 'simpace' ) );
		}

		if ( $f['gateway_insecure'] ) {
			$add( 'transport', 'warn', __( 'The gateway address is not HTTPS', 'simpace' ), __( 'Your gateway username and password are sent with every request. Over plain http they can be read by anyone on the network path. Use an https address unless the gateway is on the same private network as this site.', 'simpace' ) );
		}

		// Reachability of the gateway / phone.
		if ( true === $f['check_ok'] ) {
			$add( 'connection', 'ok', __( 'Gateway and phone reachable', 'simpace' ), '' );
		} elseif ( false === $f['check_ok'] ) {
			$add( 'connection', 'fail', __( 'The gateway check failed', 'simpace' ), '' !== $f['check_message'] ? $f['check_message'] : __( 'Press Test connection in Settings and read the message.', 'simpace' ) );
		} else {
			$add( 'connection', 'warn', __( 'Connection not tested yet', 'simpace' ), __( 'Press Test connection in Settings.', 'simpace' ) );
		}

		// The phone itself.
		if ( 'offline' === $f['phone_state'] ) {
			$add( 'phone', 'fail', __( 'The phone looks offline', 'simpace' ), __( 'The gateway has not seen the phone recently. Check it is on, charged, online, and that the SMSGate app is running and not stopped by battery saving.', 'simpace' ) );
		} elseif ( 'online' === $f['phone_state'] ) {
			$add( 'phone', 'ok', __( 'The phone is online', 'simpace' ), '' );
		}

		// The queue runner.
		if ( null === $f['tick_age'] ) {
			$add( 'cron', 'fail', __( 'The sending queue has never run', 'simpace' ), __( 'Messages are only released when WordPress cron runs. Set up a cron job (see the instructions below).', 'simpace' ) );
		} elseif ( $f['tick_age'] > self::STALE_TICK ) {
			$add( 'cron', 'fail', __( 'The sending queue has stopped running', 'simpace' ), __( 'It last ran more than 5 minutes ago, so nothing is being sent. Set up a cron job (see the instructions below) or visit the site to wake it.', 'simpace' ) );
		} elseif ( ! $f['cron_disabled'] ) {
			$add( 'cron', 'ok', __( 'The sending queue is running', 'simpace' ), __( 'It runs when visitors load the site. For exact timing, especially for scheduled campaigns, set up a real cron job (see below).', 'simpace' ) );
		} else {
			$add( 'cron', 'ok', __( 'The sending queue is running', 'simpace' ), __( 'A real cron job is driving it.', 'simpace' ) );
		}

		// Delivery reports.
		if ( $f['mock'] ) {
			$add( 'webhook', 'ok', __( 'Delivery reports (mock gateway)', 'simpace' ), '' );
		} elseif ( ! $f['https'] ) {
			$add( 'webhook', 'fail', __( 'This site is not on HTTPS', 'simpace' ), __( 'The gateway only sends delivery reports to HTTPS addresses, so messages will stay at Sent. Use HTTPS.', 'simpace' ) );
		} elseif ( false === $f['hooks_registered'] ) {
			$add( 'webhook', 'fail', __( 'Delivery reports are not registered', 'simpace' ), __( 'Open Settings and press Register with gateway. Do this again after updating the plugin.', 'simpace' ) );
		} elseif ( null === $f['webhook_age'] ) {
			$add( 'webhook', 'warn', __( 'No report received yet', 'simpace' ), __( 'Press Register with gateway in Settings, then send a test message to your own number.', 'simpace' ) );
		} elseif ( $f['sent_24h'] > 0 && $f['webhook_age'] > DAY_IN_SECONDS ) {
			$add( 'webhook', 'warn', __( 'No report for over a day', 'simpace' ), __( 'Messages went out but the phone has not reported back. Check the phone is online and register the webhooks again.', 'simpace' ) );
		} else {
			$add( 'webhook', 'ok', __( 'Delivery reports are arriving', 'simpace' ), '' );
		}

		// Messages waiting too long.
		if ( null !== $f['oldest_pending_age'] && $f['oldest_pending_age'] > self::STUCK_PENDING && ! $f['quiet_now'] ) {
			$add( 'queue', 'warn', __( 'Messages are waiting longer than expected', 'simpace' ), __( 'Some messages have waited over 15 minutes. Check the queue is running and the phone is online.', 'simpace' ) );
		} elseif ( $f['quiet_now'] && null !== $f['oldest_pending_age'] ) {
			$add( 'queue', 'ok', __( 'Quiet hours are holding messages', 'simpace' ), __( 'They will go out when quiet hours end.', 'simpace' ) );
		} else {
			$add( 'queue', 'ok', __( 'Nothing is stuck in the queue', 'simpace' ), '' );
		}

		// Failure rate.
		if ( null !== $f['failure_rate_7d'] && $f['sent_7d'] >= 5 ) {
			if ( $f['failure_rate_7d'] >= 50 ) {
				$add( 'failures', 'fail', __( 'Most messages are failing', 'simpace' ), __( 'Check the phone has airtime, signal and the right SIM selected for SMS.', 'simpace' ) );
			} elseif ( $f['failure_rate_7d'] >= 20 ) {
				$add( 'failures', 'warn', __( 'Many messages are failing', 'simpace' ), __( 'Look at the Logs for the reason. Weak signal and low airtime are common causes.', 'simpace' ) );
			} else {
				$add( 'failures', 'ok', __( 'Failure rate is low', 'simpace' ), '' );
			}
		} else {
			$add( 'failures', 'ok', __( 'Not enough recent messages to judge failures', 'simpace' ), '' );
		}

		if ( $f['sim_alert'] ) {
			$add( 'sim', 'fail', __( 'Sending was paused: possible airtime or signal problem', 'simpace' ), __( 'Several messages in a row failed with a phone radio error. Fix the SIM, then resume from the banner on the Dashboard.', 'simpace' ) );
		}

		if ( ! $f['sodium'] ) {
			$add( 'crypto', 'warn', __( 'Encryption library missing', 'simpace' ), __( 'PHP libsodium is not available, so the saved gateway password cannot be encrypted. Ask your host to enable it.', 'simpace' ) );
		}
		return $checks;
	}

	/**
	 * Pure: does this address send credentials over plain http to a non-local host?
	 *
	 * @param string $url Gateway base URL.
	 * @return bool
	 */
	public static function is_insecure_url( $url ) {
		$p = wp_parse_url( trim( $url ) );
		if ( empty( $p['scheme'] ) || 'http' !== strtolower( $p['scheme'] ) || empty( $p['host'] ) ) {
			return false;
		}
		$h = strtolower( $p['host'] );
		return ! ( 'localhost' === $h || preg_match( '/^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $h ) || preg_match( '/\.(local|test|localhost)$/', $h ) );
	}

	/**
	 * Pure: the worst status in a list of checks.
	 *
	 * @param array[] $checks Checks.
	 * @return string ok, warn or fail.
	 */
	public static function overall( array $checks ) {
		$rank  = array(
			'ok'   => 0,
			'warn' => 1,
			'fail' => 2,
		);
		$worst = 'ok';
		foreach ( $checks as $c ) {
			if ( isset( $rank[ $c['status'] ] ) && $rank[ $c['status'] ] > $rank[ $worst ] ) {
				$worst = $c['status'];
			}
		}
		return $worst;
	}

	/**
	 * Collect the facts from this site.
	 *
	 * @return array
	 */
	public static function gather() {
		global $wpdb;
		$s     = SIMPace_Settings::all();
		$cred  = SIMPace_Settings::credentials();
		$mock  = 'mock' === $s['gateway_driver'];
		$check = get_option( 'simpace_gateway_status', array() );
		$tick  = (int) get_option( 'simpace_last_tick', 0 );
		$hook  = (int) get_option( 'simpace_last_webhook', 0 );
		$hooks = get_option( 'simpace_webhooks', null );
		$pw    = SIMPace_Phone_Watch::current();
		$m     = SIMPace_Installer::table( 'messages' );
		$c     = SIMPace_Installer::table( 'campaigns' );
		$week  = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
		$day   = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );

		$oldest = $wpdb->get_var( "SELECT MIN(m.updated_at) FROM {$m} m JOIN {$c} c ON c.id = m.campaign_id WHERE m.state = 'pending' AND c.status = 'sending'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names.
		$ok7    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$m} WHERE delivered_at >= %s", $week ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		$bad7   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$m} WHERE state = 'failed' AND updated_at >= %s", $week ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		$sent24 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$m} WHERE sent_at >= %s", $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.

		return array(
			'configured'         => $mock || ( '' !== $cred['username'] && '' !== $cred['password'] ),
			'mock'               => $mock,
			'https'              => is_ssl(),
			'cron_disabled'      => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'tick_age'           => $tick ? time() - $tick : null,
			'webhook_age'        => $hook ? time() - $hook : null,
			'check_ok'           => isset( $check['ok'] ) ? (bool) $check['ok'] : null,
			'check_message'      => isset( $check['message'] ) ? (string) $check['message'] : '',
			'check_age'          => ! empty( $check['at'] ) ? time() - (int) $check['at'] : null,
			'hooks_registered'   => is_array( $hooks ) ? ! empty( $hooks['ok'] ) : null,
			'oldest_pending_age' => $oldest ? max( 0, time() - (int) strtotime( $oldest . ' UTC' ) ) : null,
			'quiet_now'          => SIMPace_Queue_Planner::is_quiet( SIMPace_Queue_Planner::minutes( current_time( 'H:i' ) ), $s['quiet_start'], $s['quiet_end'], (bool) $s['quiet_enabled'] ),
			'sent_7d'            => $ok7 + $bad7,
			'failure_rate_7d'    => ( $ok7 + $bad7 ) > 0 ? round( 100 * $bad7 / ( $ok7 + $bad7 ), 1 ) : null,
			'sim_alert'          => (bool) SIMPace_Sim_Watch::current(),
			'sodium'             => function_exists( 'sodium_crypto_secretbox' ),
			'sent_24h'           => $sent24,
			'phone_state'        => $mock ? null : ( isset( $pw['state'] ) ? $pw['state'] : null ),
			'phone_age'          => ! empty( $pw['last_seen'] ) ? time() - (int) $pw['last_seen'] : null,
			'gateway_insecure'   => ! $mock && self::is_insecure_url( (string) $s['base_url'] ),
		);
	}

	/**
	 * Everything the Health screen shows.
	 *
	 * @param bool $refresh Ask the gateway about the phone right now.
	 * @return array
	 */
	public static function report( $refresh = false ) {
		if ( $refresh ) {
			SIMPace_Phone_Watch::check( true );
		}
		$facts  = self::gather();
		$checks = self::evaluate( $facts );
		$hook   = (int) get_option( 'simpace_last_webhook', 0 );
		$tick   = (int) get_option( 'simpace_last_tick', 0 );
		global $wp_version;
		return array(
			'overall' => self::overall( $checks ),
			'checks'  => $checks,
			'env'     => array(
				'version'      => SIMPACE_VERSION,
				'php'          => PHP_VERSION,
				'wordpress'    => $wp_version,
				'driver'       => SIMPace_Settings::get( 'gateway_driver' ),
				'timezone'     => wp_timezone_string(),
				'debug'        => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'last_tick'    => $tick ? gmdate( 'c', $tick ) : null,
				'last_webhook' => $hook ? gmdate( 'c', $hook ) : null,
				'unread'       => SIMPace_Inbound::unread(),
			),
			'cron'    => array(
				'url'      => site_url( 'wp-cron.php?doing_wp_cron' ),
				'path'     => untrailingslashit( ABSPATH ),
				'disabled' => $facts['cron_disabled'],
			),
		);
	}
}
