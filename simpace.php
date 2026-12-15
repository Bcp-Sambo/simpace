<?php
/**
 * Plugin Name:       SIMPace
 * Plugin URI:        https://simpace.bubblebotsolutions.com
 * Description:       Send SMS broadcasts from a real SIM card in a dedicated Android phone, paced and tracked per recipient. Works with the SMSGate Android app.
 * Version:           0.9.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Kabiru Sambo
 * Author URI:        https://simpace.bubblebotsolutions.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       simpace
 * Domain Path:       /languages
 *
 * SIMPace is an independent project. It is not affiliated with or endorsed by
 * the SMSGate / capcom6 project; it is a client of the gateway's public API.
 *
 * @package SIMPace
 */

// SPDX-License-Identifier: GPL-2.0-or-later.

defined( 'ABSPATH' ) || exit;

define( 'SIMPACE_VERSION', '0.9.1' );
define( 'SIMPACE_DB_VERSION', '1' );
define( 'SIMPACE_FILE', __FILE__ );
define( 'SIMPACE_DIR', plugin_dir_path( __FILE__ ) );
define( 'SIMPACE_URL', plugin_dir_url( __FILE__ ) );
define( 'SIMPACE_REST_NAMESPACE', 'simpace/v1' );

require_once SIMPACE_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'SIMPace_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SIMPace_Plugin', 'deactivate' ) );

SIMPace_Plugin::instance()->boot();
