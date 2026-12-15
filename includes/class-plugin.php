<?php
/**
 * Plugin bootstrap.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin together.
 */
final class SIMPace_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var SIMPace_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Capabilities granted to administrators.
	 *
	 * @return string[]
	 */
	public static function capabilities() {
		return array( 'simpace_send', 'simpace_manage_contacts', 'simpace_settings' );
	}

	/**
	 * Get the instance.
	 *
	 * @return SIMPace_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Load files and register hooks.
	 *
	 * @return void
	 */
	public function boot() {
		$this->load_files();
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'maybe_upgrade' ) );
		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval -- One minute is intended for the release tick.

		add_action( 'simpace_tick', array( 'SIMPace_Queue', 'tick' ) );
		SIMPace_Privacy::register();
		( new SIMPace_REST() )->register();

		if ( is_admin() ) {
			( new SIMPace_Admin_Menu() )->register();
		}
	}

	/**
	 * Require the class files.
	 *
	 * @return void
	 */
	private function load_files() {
		$files = array(
			'class-crypto.php',
			'class-settings.php',
			'class-installer.php',
			'class-phone.php',
			'class-segments.php',
			'class-queue-planner.php',
			'class-retry-policy.php',
			'class-merge-tags.php',
			'class-schedule.php',
			'class-templates.php',
			'class-stop-keywords.php',
			'class-sim-watch.php',
			'class-privacy.php',
			'class-message-state.php',
			'class-recipient-filter.php',
			'interface-message-store.php',
			'class-webhook-handler.php',
			'gateways/interface-gateway.php',
			'gateways/class-smsgate.php',
			'gateways/class-mock.php',
			'class-gateways.php',
			'class-wp-store.php',
			'class-contacts.php',
			'class-groups.php',
			'class-importer.php',
			'class-campaigns.php',
			'class-queue.php',
			'class-inbound.php',
			'class-phone-watch.php',
			'class-health.php',
			'class-reports.php',
			'class-woo.php',
			'class-demo.php',
			'class-rest.php',
			'functions.php',
			'admin/class-strings.php',
			'admin/class-admin-menu.php',
		);
		foreach ( $files as $file ) {
			require_once SIMPACE_DIR . 'includes/' . $file;
		}
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'simpace', false, dirname( plugin_basename( SIMPACE_FILE ) ) . '/languages' );
	}

	/**
	 * Run migrations when the stored DB version is behind.
	 *
	 * @return void
	 */
	public function maybe_upgrade() {
		if ( get_option( 'simpace_db_version' ) !== SIMPACE_DB_VERSION ) {
			SIMPace_Installer::install();
		}
	}

	/**
	 * Add the one-minute cron interval.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function cron_schedules( $schedules ) {
		$schedules['simpace_minute'] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Every minute (SIMPace)', 'simpace' ),
		);
		return $schedules;
	}

	/**
	 * Activation hook.
	 *
	 * @return void
	 */
	public static function activate() {
		require_once SIMPACE_DIR . 'includes/class-crypto.php';
		require_once SIMPACE_DIR . 'includes/class-settings.php';
		require_once SIMPACE_DIR . 'includes/class-installer.php';
		SIMPace_Installer::install();
		SIMPace_Installer::add_capabilities();
		if ( ! wp_next_scheduled( 'simpace_tick' ) ) {
			wp_schedule_event( time() + 60, 'simpace_minute', 'simpace_tick' );
		}
	}

	/**
	 * Deactivation hook. Data is kept.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'simpace_tick' );
	}
}
