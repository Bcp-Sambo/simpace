<?php
/**
 * Runs when the plugin is deleted from WordPress.
 *
 * Data is removed only if the "Delete all data when the plugin is deleted"
 * setting is on (default off).
 *
 * @package SIMPace
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$simpace_settings = get_option( 'simpace_settings', array() );

wp_clear_scheduled_hook( 'simpace_tick' );

if ( is_array( $simpace_settings ) && ! empty( $simpace_settings['delete_on_uninstall'] ) ) {
	define( 'SIMPACE_DIR', plugin_dir_path( __FILE__ ) );
	define( 'SIMPACE_VERSION', 'uninstall' );
	require_once SIMPACE_DIR . 'includes/class-crypto.php';
	require_once SIMPACE_DIR . 'includes/class-settings.php';
	require_once SIMPACE_DIR . 'includes/class-plugin.php';
	require_once SIMPACE_DIR . 'includes/class-installer.php';

	SIMPace_Installer::drop_all();
	SIMPace_Installer::remove_capabilities();
}
