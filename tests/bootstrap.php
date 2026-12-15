<?php
/**
 * PHPUnit bootstrap. Unit tests cover pure logic and do not load WordPress.
 *
 * @package SIMPace
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

foreach ( array(
	'class-phone.php',
	'class-segments.php',
	'class-queue-planner.php',
	'class-retry-policy.php',
	'class-merge-tags.php',
	'class-schedule.php',
	'class-templates.php',
	'class-stop-keywords.php',
	'class-woo.php',
	'class-phone-watch.php',
	'class-health.php',
	'class-reports.php',
	'class-sim-watch.php',
	'class-message-state.php',
	'class-recipient-filter.php',
	'interface-message-store.php',
	'class-webhook-handler.php',
) as $simpace_file ) {
	require_once dirname( __DIR__ ) . '/includes/' . $simpace_file;
}
