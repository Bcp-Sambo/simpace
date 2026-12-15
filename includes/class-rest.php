<?php
/**
 * REST API for the admin app and the webhook.
 *
 * Every route has a permission callback. The webhook route is the only public
 * one and is gated by a secret in its path.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Route registration and handlers.
 */
class SIMPace_REST {

	const CAP_SEND     = 'simpace_send';
	const CAP_CONTACTS = 'simpace_manage_contacts';
	const CAP_SETTINGS = 'simpace_settings';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Permission callback factory.
	 *
	 * @param string|string[] $caps One or several capabilities (any one is enough).
	 * @return callable
	 */
	private static function can( $caps ) {
		$caps = (array) $caps;
		return function () use ( $caps ) {
			foreach ( $caps as $cap ) {
				if ( current_user_can( $cap ) ) {
					return true;
				}
			}
			return new WP_Error( 'simpace_forbidden', __( 'You are not allowed to do that.', 'simpace' ), array( 'status' => rest_authorization_required_code() ) );
		};
	}

	/**
	 * Register one route.
	 *
	 * @param string          $path   Route.
	 * @param string          $method HTTP method.
	 * @param string          $handler Static handler name.
	 * @param string|string[] $caps   Capabilities.
	 * @return void
	 */
	private function add( $path, $method, $handler, $caps ) {
		register_rest_route(
			SIMPACE_REST_NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( __CLASS__, $handler ),
				'permission_callback' => self::can( $caps ),
			)
		);
	}

	/**
	 * Register all routes.
	 *
	 * @return void
	 */
	public function routes() {
		$any = array( self::CAP_SEND, self::CAP_CONTACTS, self::CAP_SETTINGS );
		$id  = '/(?P<id>\d+)';

		$this->add( '/status', 'GET', 'status', $any );
		$this->add( '/settings', 'GET', 'settings_get', self::CAP_SETTINGS );
		$this->add( '/settings', 'POST', 'settings_save', self::CAP_SETTINGS );
		$this->add( '/settings/test-connection', 'POST', 'test_connection', self::CAP_SETTINGS );
		$this->add( '/settings/webhook-url', 'GET', 'webhook_url', self::CAP_SETTINGS );
		$this->add( '/settings/rotate-secret', 'POST', 'rotate_secret', self::CAP_SETTINGS );
		$this->add( '/settings/register-webhooks', 'POST', 'register_webhooks', self::CAP_SETTINGS );
		$this->add( '/settings/delete-all-data', 'POST', 'delete_all', self::CAP_SETTINGS );
		$this->add( '/health', 'GET', 'health', self::CAP_SETTINGS );
		$this->add( '/phone/check', 'POST', 'phone_check', self::CAP_SEND );
		$this->add( '/reports', 'GET', 'reports', self::CAP_SEND );
		$this->add( '/reports/export', 'GET', 'reports_export', self::CAP_SEND );
		$this->add( '/campaigns/(?P<id>\\d+)/export', 'GET', 'campaign_export', self::CAP_SEND );
		$this->add( '/woocommerce', 'GET', 'woo_summary', self::CAP_CONTACTS );
		$this->add( '/woocommerce/sync', 'POST', 'woo_sync', self::CAP_CONTACTS );
		$this->add( '/inbox', 'GET', 'inbox_list', self::CAP_SEND );
		$this->add( '/inbox/thread', 'GET', 'inbox_thread', self::CAP_SEND );
		$this->add( '/inbox/read', 'POST', 'inbox_read', self::CAP_SEND );
		$this->add( '/inbox/delete', 'POST', 'inbox_delete', self::CAP_SEND );
		$this->add( '/templates', 'GET', 'templates_list', self::CAP_SEND );
		$this->add( '/templates', 'POST', 'templates_create', self::CAP_SEND );
		$this->add( '/templates' . $id, 'PUT', 'templates_update', self::CAP_SEND );
		$this->add( '/templates' . $id, 'DELETE', 'templates_delete', self::CAP_SEND );
		$this->add( '/sim-alert/clear', 'POST', 'sim_alert_clear', self::CAP_SEND );
		$this->add( '/demo/load', 'POST', 'demo_load', self::CAP_SETTINGS );
		$this->add( '/demo/remove', 'POST', 'demo_remove', self::CAP_SETTINGS );

		$this->add( '/contacts', 'GET', 'contacts_list', self::CAP_CONTACTS );
		$this->add( '/contacts', 'POST', 'contacts_create', self::CAP_CONTACTS );
		$this->add( '/contacts/bulk', 'POST', 'contacts_bulk', self::CAP_CONTACTS );
		$this->add( '/contacts/export', 'GET', 'contacts_export', self::CAP_CONTACTS );
		$this->add( '/contacts/import/upload', 'POST', 'import_upload', self::CAP_CONTACTS );
		$this->add( '/contacts/import/preview', 'POST', 'import_preview', self::CAP_CONTACTS );
		$this->add( '/contacts/import/commit', 'POST', 'import_commit', self::CAP_CONTACTS );
		$this->add( '/contacts' . $id, 'GET', 'contacts_get', self::CAP_CONTACTS );
		$this->add( '/contacts' . $id, 'PUT', 'contacts_update', self::CAP_CONTACTS );
		$this->add( '/contacts' . $id, 'DELETE', 'contacts_delete', self::CAP_CONTACTS );

		$this->add( '/groups', 'GET', 'groups_list', array( self::CAP_CONTACTS, self::CAP_SEND ) );
		$this->add( '/groups', 'POST', 'groups_create', self::CAP_CONTACTS );
		$this->add( '/groups' . $id, 'PUT', 'groups_update', self::CAP_CONTACTS );
		$this->add( '/groups' . $id, 'DELETE', 'groups_delete', self::CAP_CONTACTS );
		$this->add( '/groups' . $id . '/members', 'POST', 'groups_members', self::CAP_CONTACTS );

		$this->add( '/campaigns', 'GET', 'campaigns_list', self::CAP_SEND );
		$this->add( '/campaigns', 'POST', 'campaigns_create', self::CAP_SEND );
		$this->add( '/campaigns/preview', 'POST', 'campaigns_preview', self::CAP_SEND );
		$this->add( '/campaigns' . $id, 'GET', 'campaigns_get', self::CAP_SEND );
		$this->add( '/campaigns' . $id, 'DELETE', 'campaigns_delete', self::CAP_SEND );
		$this->add( '/campaigns' . $id . '/messages', 'GET', 'campaigns_messages', self::CAP_SEND );
		$this->add( '/campaigns' . $id . '/(?P<action>pause|resume|cancel|retry-failed)', 'POST', 'campaigns_action', self::CAP_SEND );
		$this->add( '/messages' . $id . '/retry', 'POST', 'message_retry', self::CAP_SEND );

		$this->add( '/logs/messages', 'GET', 'logs_messages', self::CAP_SEND );
		$this->add( '/logs/events', 'GET', 'logs_events', self::CAP_SEND );
		$this->add( '/logs/export', 'GET', 'logs_export', self::CAP_SEND );
		$this->add( '/dashboard', 'GET', 'dashboard', self::CAP_SEND );
		$this->add( '/queue/run', 'POST', 'queue_run', self::CAP_SEND );

		register_rest_route(
			SIMPACE_REST_NAMESPACE,
			'/webhook/(?P<secret>[A-Za-z0-9]{20,100})',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'webhook' ),
				'permission_callback' => '__return_true', // Public by design: gated by the secret in the path, checked in the callback.
			)
		);
	}

	/**
	 * JSON body as an array.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array
	 */
	private static function body( WP_REST_Request $req ) {
		$p = $req->get_json_params();
		return is_array( $p ) ? $p : array();
	}

	/**
	 * Convert a REST value into a list of ints.
	 *
	 * @param mixed $v Value.
	 * @return int[]
	 */
	private static function ints( $v ) {
		return is_array( $v ) ? array_values( array_filter( array_map( 'intval', $v ) ) ) : array();
	}

	/* ---------------------------------------------------------------- status */

	/**
	 * App status: gateway, queue and system checks.
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		global $wpdb;
		$s      = SIMPace_Settings::all();
		$m      = SIMPace_Installer::table( 'messages' );
		$cred   = SIMPace_Settings::credentials();
		$mock   = 'mock' === $s['gateway_driver'];
		$check  = get_option( 'simpace_gateway_status', array() );
		$hook   = (int) get_option( 'simpace_last_webhook', 0 );
		$tick   = (int) get_option( 'simpace_last_tick', 0 );
		$config = $mock || ( '' !== $cred['username'] && '' !== $cred['password'] );
		$queued = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$m} WHERE state = 'queued'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		$pend   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$m} WHERE state = 'pending'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.

		$phone = array(
			'state'  => 'unconfigured',
			'detail' => __( 'Not connected yet', 'simpace' ),
		);
		if ( $config ) {
			$phone = array(
				'state'  => 'unknown',
				'detail' => __( 'Not checked yet. Run Test connection.', 'simpace' ),
			);
			$pw    = SIMPace_Phone_Watch::current();
			if ( $mock ) {
				$phone = array(
					'state'  => 'online',
					'detail' => __( 'Mock gateway (no real phone)', 'simpace' ),
				);
			} elseif ( ! empty( $pw['state'] ) ) {
				$seen  = ! empty( $pw['last_seen'] ) ? (int) $pw['last_seen'] : 0;
				$texts = array(
					'online'      => $seen ? sprintf( /* translators: %s: time since. */ __( 'Seen %s ago', 'simpace' ), human_time_diff( $seen ) ) : __( 'Reporting to the gateway', 'simpace' ),
					'offline'     => $seen ? sprintf( /* translators: %s: time since. */ __( 'Last seen %s ago', 'simpace' ), human_time_diff( $seen ) ) : __( 'The gateway has not seen the phone', 'simpace' ),
					'unreachable' => '' !== $pw['message'] ? $pw['message'] : __( 'Could not reach the gateway.', 'simpace' ),
					'unknown'     => __( 'Not checked yet.', 'simpace' ),
				);
				$phone = array(
					'state'      => 'unreachable' === $pw['state'] ? 'offline' : $pw['state'],
					'detail'     => isset( $texts[ $pw['state'] ] ) ? $texts[ $pw['state'] ] : '',
					'checked_at' => ! empty( $pw['checked_at'] ) ? gmdate( 'c', (int) $pw['checked_at'] ) : null,
					'gateway_ok' => 'unreachable' !== $pw['state'],
				);
			}
		}

		$last_cron = $tick ? ( time() - $tick ) : null;
		return rest_ensure_response(
			array(
				'version'        => SIMPACE_VERSION,
				'timezone'       => wp_timezone_string(),
				'configured'     => $config,
				'driver'         => $s['gateway_driver'],
				'mock'           => $mock,
				'setup_done'     => (bool) $s['setup_done'],
				'phone'          => $phone,
				'gateway_check'  => $check,
				'last_webhook'   => $hook ? gmdate( 'c', $hook ) : null,
				'last_tick'      => $tick ? gmdate( 'c', $tick ) : null,
				'queue'          => array(
					'pending' => $pend,
					'queued'  => $queued,
					'max'     => (int) $s['max_queued'],
				),
				'sender_number'  => SIMPace_Campaigns::sender_number(),
				'chunk_size'     => (int) $s['chunk_size'],
				'retention_days' => (int) $s['log_retention_days'],
				'demo_loaded'    => SIMPace_Demo::is_loaded(),
				'auth_problem'   => (bool) get_option( 'simpace_gateway_error' ),
				'sim_alert'      => SIMPace_Sim_Watch::current(),
				'unread_inbox'   => SIMPace_Inbound::unread(),
				'woocommerce'    => SIMPace_Woo::is_active(),
				'system'         => array(
					'https'       => is_ssl(),
					'wp_cron_off' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
					'cron_recent' => null !== $last_cron && $last_cron < 5 * MINUTE_IN_SECONDS,
					'php'         => PHP_VERSION,
					'debug'       => defined( 'WP_DEBUG' ) && WP_DEBUG,
				),
				'quiet'          => array(
					'enabled' => (bool) $s['quiet_enabled'],
					'start'   => $s['quiet_start'],
					'end'     => $s['quiet_end'],
					'now'     => SIMPace_Queue_Planner::is_quiet( SIMPace_Queue_Planner::minutes( current_time( 'H:i' ) ), $s['quiet_start'], $s['quiet_end'], (bool) $s['quiet_enabled'] ),
				),
				'caps'           => array(
					'send'     => current_user_can( self::CAP_SEND ),
					'contacts' => current_user_can( self::CAP_CONTACTS ),
					'settings' => current_user_can( self::CAP_SETTINGS ),
				),
			)
		);
	}

	/* -------------------------------------------------------------- settings */

	/**
	 * Settings, without secrets.
	 *
	 * @return WP_REST_Response
	 */
	public static function settings_get() {
		return rest_ensure_response(
			array(
				'settings' => SIMPace_Settings::public_view(),
				'drivers'  => SIMPace_Settings::allowed_drivers(),
			)
		);
	}

	/**
	 * Save settings.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings_save( WP_REST_Request $req ) {
		$saved = SIMPace_Settings::update( self::body( $req ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		delete_option( 'simpace_gateway_error' );
		return rest_ensure_response( array( 'settings' => $saved ) );
	}

	/**
	 * Test the gateway connection and remember the result.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test_connection() {
		$gw = SIMPace_Gateways::make();
		if ( ! $gw ) {
			return new WP_Error( 'simpace_not_configured', __( 'Enter the gateway username and password first.', 'simpace' ), array( 'status' => 400 ) );
		}
		$r = $gw->test_connection();
		SIMPace_Phone_Watch::record( $r );
		if ( $r['ok'] ) {
			delete_option( 'simpace_gateway_error' );
			if ( ! empty( $r['phones'] ) && '' === (string) get_option( 'simpace_device_phone', '' ) ) {
				update_option( 'simpace_device_phone', sanitize_text_field( $r['phones'][0] ), false );
			}
		}
		return rest_ensure_response( $r );
	}

	/**
	 * Full webhook URL, for copying.
	 *
	 * @return WP_REST_Response
	 */
	public static function webhook_url() {
		return rest_ensure_response( array( 'url' => SIMPace_Gateways::webhook_url() ) );
	}

	/**
	 * Replace the webhook secret.
	 *
	 * @return WP_REST_Response
	 */
	public static function rotate_secret() {
		SIMPace_Settings::rotate_webhook_secret();
		return rest_ensure_response( array( 'url' => SIMPace_Gateways::webhook_url() ) );
	}

	/**
	 * Register webhooks with the gateway.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function register_webhooks() {
		$gw = SIMPace_Gateways::make();
		if ( ! $gw ) {
			return new WP_Error( 'simpace_not_configured', __( 'Enter the gateway username and password first.', 'simpace' ), array( 'status' => 400 ) );
		}
		if ( ! is_ssl() && 'mock' !== SIMPace_Settings::get( 'gateway_driver' ) ) {
			return new WP_Error( 'simpace_needs_https', __( 'The gateway only delivers webhooks to HTTPS addresses. This site is not on HTTPS.', 'simpace' ), array( 'status' => 400 ) );
		}
		$res = $gw->register_webhooks( SIMPace_Gateways::webhook_url() );
		update_option(
			'simpace_webhooks',
			array(
				'at' => time(),
				'ok' => is_array( $res ) && ! empty( $res['ok'] ),
			),
			false
		);
		return rest_ensure_response( $res );
	}

	/**
	 * Delete every contact, campaign and log.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_all( WP_REST_Request $req ) {
		$b = self::body( $req );
		if ( empty( $b['confirm'] ) || 'DELETE' !== $b['confirm'] ) {
			return new WP_Error( 'simpace_confirm', __( 'Type DELETE to confirm.', 'simpace' ), array( 'status' => 400 ) );
		}
		$keep = SIMPace_Settings::all();
		SIMPace_Installer::drop_all();
		SIMPace_Installer::install();
		update_option( SIMPace_Settings::OPTION, $keep, false );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Load demo data.
	 *
	 * @return WP_REST_Response
	 */
	public static function demo_load() {
		return rest_ensure_response( SIMPace_Demo::load() );
	}

	/**
	 * WooCommerce sync summary.
	 *
	 * @return WP_REST_Response
	 */
	public static function woo_summary() {
		return rest_ensure_response( SIMPace_Woo::summary() );
	}

	/**
	 * Copy one page of WooCommerce customers into contacts.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function woo_sync( WP_REST_Request $req ) {
		$b = self::body( $req );
		if ( empty( $b['confirm'] ) ) {
			return new WP_Error( 'simpace_confirm', __( 'Confirm that you have permission to message these customers.', 'simpace' ), array( 'status' => 400 ) );
		}
		$r = SIMPace_Woo::sync_page( isset( $b['page'] ) ? (int) $b['page'] : 1, isset( $b['group_name'] ) ? (string) $b['group_name'] : '' );
		return is_wp_error( $r ) ? $r : rest_ensure_response( $r );
	}

	/**
	 * Delivery report for a date range.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reports( WP_REST_Request $req ) {
		$r = SIMPace_Reports::build( sanitize_text_field( (string) $req->get_param( 'from' ) ), sanitize_text_field( (string) $req->get_param( 'to' ) ) );
		return is_wp_error( $r ) ? $r : rest_ensure_response( $r );
	}

	/**
	 * Per-campaign results as CSV text.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reports_export( WP_REST_Request $req ) {
		$r = SIMPace_Reports::build( sanitize_text_field( (string) $req->get_param( 'from' ) ), sanitize_text_field( (string) $req->get_param( 'to' ) ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$c = SIMPace_Reports::campaign_csv( $r );
		return rest_ensure_response(
			array(
				'filename' => 'simpace-report-' . $r['range']['from'] . '-to-' . $r['range']['to'] . '.csv',
				'csv'      => self::csv( $c['header'], $c['rows'] ),
			)
		);
	}

	/**
	 * One campaign's per-recipient delivery results as CSV text.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function campaign_export( WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( ! SIMPace_Campaigns::get( $id ) ) {
			return new WP_Error( 'simpace_not_found', __( 'Campaign not found.', 'simpace' ), array( 'status' => 404 ) );
		}
		$rows = array();
		for ( $page = 1; $page <= 100; $page++ ) { // Up to 10,000 recipients.
			$res = SIMPace_Campaigns::messages(
				$id,
				array(
					'page'     => $page,
					'per_page' => 100,
				)
			);
			foreach ( $res['items'] as $i ) {
				$rows[] = array( $i['phone_e164'], $i['name'], $i['state'], $i['attempts'], (string) $i['sent_at'], (string) $i['delivered_at'], $i['last_error'] );
			}
			if ( count( $res['items'] ) < 100 ) {
				break;
			}
		}
		return rest_ensure_response(
			array(
				'filename' => 'simpace-campaign-' . $id . '-results.csv',
				'csv'      => self::csv( array( 'phone', 'name', 'state', 'attempts', 'sent_utc', 'delivered_utc', 'detail' ), $rows ),
			)
		);
	}

	/**
	 * Ask the gateway now whether the phone is online.
	 *
	 * @return WP_REST_Response
	 */
	public static function phone_check() {
		SIMPace_Phone_Watch::check( true );
		return self::status();
	}

	/**
	 * Health checks.
	 *
	 * @param WP_REST_Request $req Request; `refresh` asks the gateway about the phone now.
	 * @return WP_REST_Response
	 */
	public static function health( WP_REST_Request $req ) {
		return rest_ensure_response( SIMPace_Health::report( (bool) $req->get_param( 'refresh' ) ) );
	}

	/**
	 * Read the `phone` parameter as an E.164 number.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return string Empty if invalid.
	 */
	private static function inbox_phone( WP_REST_Request $req ) {
		$b   = $req->get_json_params();
		$raw = (string) ( $req->get_param( 'phone' ) ? $req->get_param( 'phone' ) : ( is_array( $b ) && isset( $b['phone'] ) ? $b['phone'] : '' ) );
		return substr( preg_replace( '/[^0-9+]/', '', $raw ), 0, 20 );
	}

	/**
	 * Conversation list.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function inbox_list( WP_REST_Request $req ) {
		return rest_ensure_response( SIMPace_Inbound::threads( (int) $req->get_param( 'page' ), 30 ) );
	}

	/**
	 * One conversation.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function inbox_thread( WP_REST_Request $req ) {
		$phone = self::inbox_phone( $req );
		if ( '' === $phone ) {
			return new WP_Error( 'simpace_bad_phone', __( 'A phone number is required.', 'simpace' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( SIMPace_Inbound::thread( $phone ) );
	}

	/**
	 * Mark a conversation read.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function inbox_read( WP_REST_Request $req ) {
		$phone = self::inbox_phone( $req );
		if ( '' === $phone ) {
			return new WP_Error( 'simpace_bad_phone', __( 'A phone number is required.', 'simpace' ), array( 'status' => 400 ) );
		}
		SIMPace_Inbound::mark_read( $phone );
		return rest_ensure_response( array( 'unread' => SIMPace_Inbound::unread() ) );
	}

	/**
	 * Delete a conversation's received messages.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function inbox_delete( WP_REST_Request $req ) {
		$phone = self::inbox_phone( $req );
		if ( '' === $phone ) {
			return new WP_Error( 'simpace_bad_phone', __( 'A phone number is required.', 'simpace' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'deleted' => SIMPace_Inbound::delete_thread( $phone ) ) );
	}

	/**
	 * List saved templates.
	 *
	 * @return WP_REST_Response
	 */
	public static function templates_list() {
		return rest_ensure_response( array( 'items' => SIMPace_Templates::all() ) );
	}

	/**
	 * Save a new template.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function templates_create( WP_REST_Request $req ) {
		$b = self::body( $req );
		$t = SIMPace_Templates::save( isset( $b['name'] ) ? $b['name'] : '', isset( $b['body'] ) ? $b['body'] : '' );
		return is_wp_error( $t ) ? $t : new WP_REST_Response( $t, 201 );
	}

	/**
	 * Update a template.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function templates_update( WP_REST_Request $req ) {
		$b = self::body( $req );
		$t = SIMPace_Templates::save( isset( $b['name'] ) ? $b['name'] : '', isset( $b['body'] ) ? $b['body'] : '', (int) $req['id'] );
		return is_wp_error( $t ) ? $t : rest_ensure_response( $t );
	}

	/**
	 * Delete a template.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function templates_delete( WP_REST_Request $req ) {
		return SIMPace_Templates::delete( (int) $req['id'] )
			? rest_ensure_response( array( 'deleted' => true ) )
			: new WP_Error( 'simpace_template_missing', __( 'Template not found.', 'simpace' ), array( 'status' => 404 ) );
	}

	/**
	 * Clear the SIM alert, optionally resuming the campaigns it paused.
	 *
	 * @param WP_REST_Request $req Request (resume: bool).
	 * @return WP_REST_Response
	 */
	public static function sim_alert_clear( WP_REST_Request $req ) {
		$n = SIMPace_Sim_Watch::clear( (bool) $req->get_param( 'resume' ) );
		return rest_ensure_response( array( 'resumed' => $n ) );
	}

	/**
	 * Remove demo data.
	 *
	 * @return WP_REST_Response
	 */
	public static function demo_remove() {
		return rest_ensure_response( SIMPace_Demo::remove() );
	}

	/* -------------------------------------------------------------- contacts */

	/**
	 * List contacts.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function contacts_list( WP_REST_Request $req ) {
		$r           = SIMPace_Contacts::query(
			array(
				'search'   => sanitize_text_field( (string) $req->get_param( 'search' ) ),
				'group_id' => (int) $req->get_param( 'group_id' ),
				'status'   => sanitize_key( (string) $req->get_param( 'status' ) ),
				'page'     => (int) $req->get_param( 'page' ),
				'per_page' => (int) $req->get_param( 'per_page' ),
			)
		);
		$r['counts'] = SIMPace_Contacts::counts();
		return rest_ensure_response( $r );
	}

	/**
	 * Create a contact.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function contacts_create( WP_REST_Request $req ) {
		$b = self::body( $req );
		if ( empty( $b['consent_source'] ) ) {
			$b['consent_source'] = 'admin';
		}
		$c = SIMPace_Contacts::save( $b );
		return is_wp_error( $c ) ? $c : new WP_REST_Response( $c, 201 );
	}

	/**
	 * Get one contact.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function contacts_get( WP_REST_Request $req ) {
		$c = SIMPace_Contacts::find( (int) $req['id'] );
		return $c ? rest_ensure_response( $c ) : new WP_Error( 'simpace_not_found', __( 'Contact not found.', 'simpace' ), array( 'status' => 404 ) );
	}

	/**
	 * Update a contact.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function contacts_update( WP_REST_Request $req ) {
		$c = SIMPace_Contacts::save( self::body( $req ), (int) $req['id'] );
		return is_wp_error( $c ) ? $c : rest_ensure_response( $c );
	}

	/**
	 * Delete a contact.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function contacts_delete( WP_REST_Request $req ) {
		return rest_ensure_response( array( 'deleted' => SIMPace_Contacts::delete( array( (int) $req['id'] ) ) ) );
	}

	/**
	 * Bulk action on contacts.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function contacts_bulk( WP_REST_Request $req ) {
		$b      = self::body( $req );
		$ids    = self::ints( isset( $b['ids'] ) ? $b['ids'] : array() );
		$action = isset( $b['action'] ) ? sanitize_key( $b['action'] ) : '';
		$gid    = isset( $b['group_id'] ) ? (int) $b['group_id'] : 0;
		if ( empty( $ids ) ) {
			return new WP_Error( 'simpace_no_selection', __( 'Select at least one contact.', 'simpace' ), array( 'status' => 400 ) );
		}
		switch ( $action ) {
			case 'delete':
				$n = SIMPace_Contacts::delete( $ids );
				break;
			case 'opt_out':
				$n = SIMPace_Contacts::set_status( $ids, 'opted_out' );
				break;
			case 'opt_in':
				$n = SIMPace_Contacts::set_status( $ids, 'active' );
				break;
			case 'add_group':
			case 'remove_group':
				if ( ! SIMPace_Groups::find( $gid ) ) {
					return new WP_Error( 'simpace_not_found', __( 'Group not found.', 'simpace' ), array( 'status' => 404 ) );
				}
				$n = 'add_group' === $action ? SIMPace_Groups::add_contacts( $gid, $ids ) : SIMPace_Groups::remove_contacts( $gid, $ids );
				break;
			default:
				return new WP_Error( 'simpace_bad_action', __( 'Unknown action.', 'simpace' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'affected' => (int) $n ) );
	}

	/**
	 * Build CSV text from rows.
	 *
	 * @param string[] $header Header cells.
	 * @param array[]  $rows   Rows.
	 * @return string
	 */
	private static function csv( array $header, array $rows ) {
		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream.
		fputcsv( $fh, $header, ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- In-memory stream.
		foreach ( $rows as $row ) {
			fputcsv( $fh, array_map( array( 'SIMPace_Importer', 'safe_cell' ), $row ), ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- In-memory stream.
		}
		rewind( $fh );
		$out = stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
		return (string) $out;
	}

	/**
	 * Export contacts as CSV text.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function contacts_export( WP_REST_Request $req ) {
		$q    = SIMPace_Contacts::query(
			array(
				'search'   => sanitize_text_field( (string) $req->get_param( 'search' ) ),
				'group_id' => (int) $req->get_param( 'group_id' ),
				'status'   => sanitize_key( (string) $req->get_param( 'status' ) ),
				'per_page' => 100,
			)
		);
		$rows = array();
		$page = 1;
		do {
			foreach ( $q['items'] as $c ) {
				$rows[] = array( $c['first_name'], $c['last_name'], $c['phone_e164'], $c['email'], $c['status'], implode( '; ', array_column( $c['groups'], 'name' ) ), $c['created_at'] );
			}
			++$page;
			$q = SIMPace_Contacts::query(
				array(
					'search'   => sanitize_text_field( (string) $req->get_param( 'search' ) ),
					'group_id' => (int) $req->get_param( 'group_id' ),
					'status'   => sanitize_key( (string) $req->get_param( 'status' ) ),
					'per_page' => 100,
					'page'     => $page,
				)
			);
		} while ( ! empty( $q['items'] ) && $page < 200 );
		return rest_ensure_response(
			array(
				'filename' => 'simpace-contacts-' . gmdate( 'Ymd' ) . '.csv',
				'csv'      => self::csv( array( 'first_name', 'last_name', 'phone', 'email', 'status', 'groups', 'added' ), $rows ),
			)
		);
	}

	/**
	 * Upload a CSV for import.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function import_upload( WP_REST_Request $req ) {
		$files = $req->get_file_params();
		if ( empty( $files['file'] ) ) {
			return new WP_Error( 'simpace_upload', __( 'Choose a CSV file.', 'simpace' ), array( 'status' => 400 ) );
		}
		$r = SIMPace_Importer::parse_upload( $files['file'], get_current_user_id() );
		return is_wp_error( $r ) ? $r : rest_ensure_response( $r );
	}

	/**
	 * Common import arguments.
	 *
	 * @param WP_REST_Request $req    Request.
	 * @param bool            $commit Apply the import.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function import_run( WP_REST_Request $req, $commit ) {
		$b    = self::body( $req );
		$held = SIMPace_Importer::load( isset( $b['token'] ) ? (string) $b['token'] : '', get_current_user_id() );
		if ( is_wp_error( $held ) ) {
			return $held;
		}
		$mapping = array();
		if ( isset( $b['mapping'] ) && is_array( $b['mapping'] ) ) {
			foreach ( $b['mapping'] as $i => $f ) {
				$mapping[ (int) $i ] = sanitize_key( (string) $f );
			}
		}
		$mode = isset( $b['mode'] ) && 'update' === $b['mode'] ? 'update' : 'skip';
		$r    = SIMPace_Importer::run( $held, $mapping, $mode, isset( $b['group_id'] ) ? (int) $b['group_id'] : 0, $commit );
		if ( ! is_wp_error( $r ) && $commit ) {
			delete_transient( 'simpace_import_' . sanitize_key( $b['token'] ) );
		}
		return is_wp_error( $r ) ? $r : rest_ensure_response( $r );
	}

	/**
	 * Preview an import.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function import_preview( WP_REST_Request $req ) {
		return self::import_run( $req, false );
	}

	/**
	 * Commit an import.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function import_commit( WP_REST_Request $req ) {
		return self::import_run( $req, true );
	}

	/* --------------------------------------------------------------- groups */

	/**
	 * List groups.
	 *
	 * @return WP_REST_Response
	 */
	public static function groups_list() {
		return rest_ensure_response( array( 'items' => SIMPace_Groups::all() ) );
	}

	/**
	 * Create a group.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function groups_create( WP_REST_Request $req ) {
		$g = SIMPace_Groups::save( self::body( $req ) );
		return is_wp_error( $g ) ? $g : new WP_REST_Response( $g, 201 );
	}

	/**
	 * Rename or edit a group.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function groups_update( WP_REST_Request $req ) {
		$g = SIMPace_Groups::save( self::body( $req ), (int) $req['id'] );
		return is_wp_error( $g ) ? $g : rest_ensure_response( $g );
	}

	/**
	 * Delete a group.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function groups_delete( WP_REST_Request $req ) {
		return rest_ensure_response( array( 'deleted' => SIMPace_Groups::delete( (int) $req['id'] ) ) );
	}

	/**
	 * Add or remove group members.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function groups_members( WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( ! SIMPace_Groups::find( $id ) ) {
			return new WP_Error( 'simpace_not_found', __( 'Group not found.', 'simpace' ), array( 'status' => 404 ) );
		}
		$b = self::body( $req );
		return rest_ensure_response(
			array(
				'added'   => SIMPace_Groups::add_contacts( $id, self::ints( isset( $b['add'] ) ? $b['add'] : array() ) ),
				'removed' => SIMPace_Groups::remove_contacts( $id, self::ints( isset( $b['remove'] ) ? $b['remove'] : array() ) ),
			)
		);
	}

	/* ------------------------------------------------------------ campaigns */

	/**
	 * List campaigns.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function campaigns_list( WP_REST_Request $req ) {
		return rest_ensure_response( SIMPace_Campaigns::all( sanitize_key( (string) $req->get_param( 'status' ) ) ) );
	}

	/**
	 * Preview a campaign (recipient count, segments, sample).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function campaigns_preview( WP_REST_Request $req ) {
		return rest_ensure_response( SIMPace_Campaigns::preview( self::body( $req ) ) );
	}

	/**
	 * Create a campaign: send now, or save as a draft.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function campaigns_create( WP_REST_Request $req ) {
		$b    = self::body( $req );
		$mode = isset( $b['mode'] ) && 'draft' === $b['mode'] ? 'draft' : 'send';
		if ( 'send' === $mode && empty( $b['confirmed'] ) ) {
			return new WP_Error( 'simpace_not_confirmed', __( 'Confirm the send first.', 'simpace' ), array( 'status' => 400 ) );
		}
		$c = SIMPace_Campaigns::create( $b, $mode, isset( $b['id'] ) ? (int) $b['id'] : 0 );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		if ( 'send' === $mode && ! wp_next_scheduled( 'simpace_tick' ) ) {
			wp_schedule_event( time() + 30, 'simpace_minute', 'simpace_tick' );
		}
		return new WP_REST_Response( $c, 201 );
	}

	/**
	 * One campaign.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function campaigns_get( WP_REST_Request $req ) {
		$c = SIMPace_Campaigns::get( (int) $req['id'] );
		return $c ? rest_ensure_response( $c ) : new WP_Error( 'simpace_not_found', __( 'Campaign not found.', 'simpace' ), array( 'status' => 404 ) );
	}

	/**
	 * Delete a campaign.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function campaigns_delete( WP_REST_Request $req ) {
		return SIMPace_Campaigns::delete( (int) $req['id'] )
			? rest_ensure_response( array( 'deleted' => true ) )
			: new WP_Error( 'simpace_cannot_delete', __( 'A campaign that is sending cannot be deleted. Pause or cancel it first.', 'simpace' ), array( 'status' => 409 ) );
	}

	/**
	 * Recipients of a campaign.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function campaigns_messages( WP_REST_Request $req ) {
		return rest_ensure_response(
			SIMPace_Campaigns::messages(
				(int) $req['id'],
				array(
					'state'    => sanitize_key( (string) $req->get_param( 'state' ) ),
					'search'   => sanitize_text_field( (string) $req->get_param( 'search' ) ),
					'page'     => (int) $req->get_param( 'page' ),
					'per_page' => (int) $req->get_param( 'per_page' ),
				)
			)
		);
	}

	/**
	 * Pause, resume, cancel or retry failed.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function campaigns_action( WP_REST_Request $req ) {
		$id     = (int) $req['id'];
		$action = (string) $req['action'];
		if ( ! SIMPace_Campaigns::get( $id ) ) {
			return new WP_Error( 'simpace_not_found', __( 'Campaign not found.', 'simpace' ), array( 'status' => 404 ) );
		}
		$ok = true;
		switch ( $action ) {
			case 'pause':
				$ok = SIMPace_Campaigns::pause( $id );
				break;
			case 'resume':
				$ok = SIMPace_Campaigns::resume( $id );
				break;
			case 'cancel':
				$ok = SIMPace_Campaigns::cancel( $id );
				break;
			case 'retry-failed':
				$ok = SIMPace_Campaigns::retry_failed( $id ) > 0;
				break;
		}
		if ( ! $ok ) {
			return new WP_Error( 'simpace_cannot_do', __( 'That is not possible in the campaign\'s current state.', 'simpace' ), array( 'status' => 409 ) );
		}
		return rest_ensure_response( SIMPace_Campaigns::get( $id ) );
	}

	/**
	 * Resend one message.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function message_retry( WP_REST_Request $req ) {
		return SIMPace_Campaigns::retry_message( (int) $req['id'] )
			? rest_ensure_response( array( 'ok' => true ) )
			: new WP_Error( 'simpace_cannot_do', __( 'Only failed, expired or unconfirmed messages can be resent.', 'simpace' ), array( 'status' => 409 ) );
	}

	/* ----------------------------------------------------------------- logs */

	/**
	 * Message log query.
	 *
	 * @param WP_REST_Request $req   Request.
	 * @param bool            $all   Ignore paging (for export).
	 * @return array
	 */
	private static function message_log( WP_REST_Request $req, $all = false ) {
		global $wpdb;
		$m        = SIMPace_Installer::table( 'messages' );
		$c        = SIMPace_Installer::table( 'campaigns' );
		$page     = max( 1, (int) $req->get_param( 'page' ) );
		$per_page = $all ? 5000 : min( 100, max( 1, (int) $req->get_param( 'per_page' ) ? (int) $req->get_param( 'per_page' ) : 25 ) );
		$where    = array( '1=1' );
		$params   = array();
		$state    = sanitize_key( (string) $req->get_param( 'state' ) );
		if ( '' !== $state && in_array( $state, SIMPace_Campaigns::STATES, true ) ) {
			$where[]  = 'm.state = %s';
			$params[] = $state;
		}
		$search = sanitize_text_field( (string) $req->get_param( 'search' ) );
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(m.phone_e164 LIKE %s OR c.title LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		$w     = implode( ' AND ', $where );
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$m} m LEFT JOIN {$c} c ON c.id = m.campaign_id WHERE {$w}", $params ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM {$m} m LEFT JOIN {$c} c ON c.id = m.campaign_id WHERE {$w}" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Internal table names; placeholders only.
		$p2    = array_merge( $params, array( $per_page, $all ? 0 : ( $page - 1 ) * $per_page ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT m.id, m.phone_e164, m.state, m.attempts, m.last_error, m.updated_at, m.source, c.title AS campaign FROM {$m} m LEFT JOIN {$c} c ON c.id = m.campaign_id WHERE {$w} ORDER BY m.updated_at DESC, m.id DESC LIMIT %d OFFSET %d", $p2 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Internal table names; placeholders only.
		return array(
			'items' => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Message log.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function logs_messages( WP_REST_Request $req ) {
		return rest_ensure_response( self::message_log( $req ) );
	}

	/**
	 * Event log.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function logs_events( WP_REST_Request $req ) {
		global $wpdb;
		$e        = SIMPace_Installer::table( 'events' );
		$page     = max( 1, (int) $req->get_param( 'page' ) );
		$per_page = min( 100, max( 1, (int) $req->get_param( 'per_page' ) ? (int) $req->get_param( 'per_page' ) : 25 ) );
		$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$e}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT id, message_id, type, payload_json, received_at FROM {$e} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.
		return rest_ensure_response(
			array(
				'items' => (array) $rows,
				'total' => $total,
			)
		);
	}

	/**
	 * Export the message log as CSV text.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function logs_export( WP_REST_Request $req ) {
		$r    = self::message_log( $req, true );
		$rows = array();
		foreach ( $r['items'] as $i ) {
			$rows[] = array( $i['updated_at'], $i['phone_e164'], (string) $i['campaign'], $i['state'], $i['attempts'], $i['last_error'] );
		}
		return rest_ensure_response(
			array(
				'filename' => 'simpace-log-' . gmdate( 'Ymd' ) . '.csv',
				'csv'      => self::csv( array( 'time_utc', 'recipient', 'campaign', 'state', 'attempts', 'detail' ), $rows ),
			)
		);
	}

	/* ------------------------------------------------------------ dashboard */

	/**
	 * Dashboard numbers.
	 *
	 * @return WP_REST_Response
	 */
	public static function dashboard() {
		global $wpdb;
		$m         = SIMPace_Installer::table( 'messages' );
		$s         = SIMPace_Settings::all();
		$tz        = wp_timezone();
		$today     = new DateTimeImmutable( 'today', $tz );
		$utc       = new DateTimeZone( 'UTC' );
		$from      = $today->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$count     = function ( $sql, $args ) use ( $wpdb ) {
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Callers pass internal table names and placeholders only.
		};
		$sent      = $count( "SELECT COUNT(*) FROM {$m} WHERE sent_at >= %s", array( $from ) );
		$delivered = $count( "SELECT COUNT(*) FROM {$m} WHERE delivered_at >= %s", array( $from ) );
		$failed    = $count( "SELECT COUNT(*) FROM {$m} WHERE state = 'failed' AND updated_at >= %s", array( $from ) );
		$queued    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$m} WHERE state = 'queued'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name.

		$chart = array();
		for ( $i = 6; $i >= 0; $i-- ) {
			$start   = $today->modify( "-{$i} days" );
			$end     = $start->modify( '+1 day' );
			$a       = $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$b       = $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$chart[] = array(
				'label'     => 0 === $i ? __( 'Today', 'simpace' ) : wp_date( 'D', $start->getTimestamp() ),
				'delivered' => $count( "SELECT COUNT(*) FROM {$m} WHERE delivered_at >= %s AND delivered_at < %s", array( $a, $b ) ),
				'failed'    => $count( "SELECT COUNT(*) FROM {$m} WHERE state = 'failed' AND updated_at >= %s AND updated_at < %s", array( $a, $b ) ),
			);
		}
		$week_from = $today->modify( '-6 days' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$wk_ok     = $count( "SELECT COUNT(*) FROM {$m} WHERE delivered_at >= %s", array( $week_from ) );
		$wk_bad    = $count( "SELECT COUNT(*) FROM {$m} WHERE state = 'failed' AND updated_at >= %s", array( $week_from ) );

		$campaigns = SIMPace_Campaigns::all();
		$last      = $wpdb->get_var( 'SELECT title FROM ' . SIMPace_Installer::table( 'campaigns' ) . " WHERE status IN ('sending','done') ORDER BY started_at DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
		$hook      = (int) get_option( 'simpace_last_webhook', 0 );

		return rest_ensure_response(
			array(
				'sent_today'      => $sent,
				'delivered_today' => $delivered,
				'delivered_pct'   => $sent > 0 ? round( 100 * $delivered / $sent, 1 ) : null,
				'failed_today'    => $failed,
				'queued'          => $queued,
				'max_queued'      => (int) $s['max_queued'],
				'last_campaign'   => $last,
				'chart'           => $chart,
				'failure_rate_7d' => ( $wk_ok + $wk_bad ) > 0 ? round( 100 * $wk_bad / ( $wk_ok + $wk_bad ), 1 ) : null,
				'last_webhook'    => $hook ? gmdate( 'c', $hook ) : null,
				'recent'          => array_slice( $campaigns['items'], 0, 4 ),
			)
		);
	}

	/**
	 * Run the queue now (same as a cron tick).
	 *
	 * @return WP_REST_Response
	 */
	public static function queue_run() {
		return rest_ensure_response( SIMPace_Queue::tick() );
	}

	/* -------------------------------------------------------------- webhook */

	/**
	 * Allow at most 600 webhook calls per minute.
	 *
	 * @return bool
	 */
	private static function rate_ok() {
		$key = 'simpace_wh_' . gmdate( 'YmdHi' );
		$n   = (int) get_transient( $key );
		if ( $n >= 600 ) {
			return false;
		}
		set_transient( $key, $n + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Public webhook endpoint.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function webhook( WP_REST_Request $req ) {
		if ( ! hash_equals( SIMPace_Settings::webhook_secret(), (string) $req['secret'] ) ) {
			// Same answer as an unknown route, so the secret cannot be probed.
			return new WP_Error( 'rest_no_route', __( 'No route was found matching the URL and request method.', 'simpace' ), array( 'status' => 404 ) );
		}
		if ( ! self::rate_ok() ) {
			return new WP_Error( 'simpace_rate_limited', __( 'Too many requests.', 'simpace' ), array( 'status' => 429 ) );
		}
		$body = (string) $req->get_body();
		// Normal events are tiny. A downloaded MMS can carry pictures, so only that event may be larger (still capped).
		$size = strlen( $body );
		if ( $size > 8388608 || ( $size > 65536 && false === strpos( $body, '"mms:downloaded"' ) ) ) {
			return new WP_Error( 'simpace_too_large', __( 'Payload too large.', 'simpace' ), array( 'status' => 413 ) );
		}

		// Optional HMAC check, only when a signing key was entered (see docs/gateway-notes.md).
		$key = SIMPace_Crypto::decrypt( SIMPace_Settings::get( 'webhook_signing_key_enc' ) );
		if ( '' !== $key && 'mock' !== SIMPace_Settings::get( 'gateway_driver' ) ) {
			$sig = strtolower( trim( (string) $req->get_header( 'x_signature' ) ) );
			$ts  = (string) $req->get_header( 'x_timestamp' );
			if ( '' === $sig || ! ctype_digit( $ts ) || abs( time() - (int) $ts ) > 300 || ! hash_equals( hash_hmac( 'sha256', $body . $ts, $key ), $sig ) ) {
				return new WP_Error( 'simpace_bad_signature', __( 'Invalid signature.', 'simpace' ), array( 'status' => 401 ) );
			}
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'simpace_bad_payload', __( 'Invalid payload.', 'simpace' ), array( 'status' => 400 ) );
		}
		update_option( 'simpace_last_webhook', time(), false );

		// Replies are handled apart: there `sender` is the other person, not this phone.
		if ( isset( $data['event'] ) && in_array( $data['event'], array( 'sms:received', 'mms:downloaded' ), true ) ) {
			$status = SIMPace_Inbound::handle( $data );
			if ( 'invalid' === $status ) {
				return new WP_Error( 'simpace_bad_payload', __( 'Invalid payload.', 'simpace' ), array( 'status' => 400 ) );
			}
			return rest_ensure_response(
				array(
					'ok'     => true,
					'status' => $status,
				)
			);
		}

		// The device reports its own number as `sender` on outbound events.
		if ( isset( $data['payload']['sender'] ) && is_string( $data['payload']['sender'] ) && preg_match( '/^\+?\d{7,15}$/', $data['payload']['sender'] ) ) {
			if ( get_option( 'simpace_device_phone' ) !== $data['payload']['sender'] ) {
				update_option( 'simpace_device_phone', $data['payload']['sender'], false );
			}
		}

		$result = SIMPace_Queue::handler( new SIMPace_WP_Store() )->handle( $data );
		if ( 'invalid' === $result['status'] ) {
			return new WP_Error( 'simpace_bad_payload', __( 'Invalid payload.', 'simpace' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response(
			array(
				'ok'     => true,
				'status' => $result['status'],
			)
		);
	}
}
