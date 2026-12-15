<?php
/**
 * Database tables, capabilities and removal.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates and removes the plugin's storage.
 */
class SIMPace_Installer {

	/**
	 * Table names without prefix.
	 *
	 * @return string[]
	 */
	public static function table_names() {
		return array( 'contacts', 'groups', 'group_contact', 'campaigns', 'messages', 'events', 'inbound' );
	}

	/**
	 * Full table name.
	 *
	 * @param string $name Short name.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'simpace_' . $name;
	}

	/**
	 * Create or update tables and default options.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$c = $wpdb->get_charset_collate();
		$t = array();
		foreach ( self::table_names() as $name ) {
			$t[ $name ] = self::table( $name );
		}

		// Schema follows spec section 6. Additions agreed for M1 are marked.
		$sql = array();

		$sql[] = "CREATE TABLE {$t['contacts']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  phone_e164 varchar(20) NOT NULL,
  phone_raw varchar(60) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'active',
  opted_in_at datetime NULL DEFAULT NULL,
  opted_out_at datetime NULL DEFAULT NULL,
  consent_source varchar(50) NOT NULL DEFAULT '',
  custom longtext NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY phone_e164 (phone_e164),
  KEY status (status)
) $c;";

		$sql[] = "CREATE TABLE {$t['groups']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(150) NOT NULL,
  description text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id)
) $c;";

		$sql[] = "CREATE TABLE {$t['group_contact']} (
  group_id bigint(20) unsigned NOT NULL,
  contact_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (group_id,contact_id),
  KEY contact_id (contact_id)
) $c;";

		$sql[] = "CREATE TABLE {$t['campaigns']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(190) NOT NULL DEFAULT '',
  body text NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'draft',
  scheduled_at datetime NULL DEFAULT NULL,
  started_at datetime NULL DEFAULT NULL,
  finished_at datetime NULL DEFAULT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  total int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status (status)
) $c;";

		// Additions: next_attempt_at (retry backoff) and source (developer API tag).
		$sql[] = "CREATE TABLE {$t['messages']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  campaign_id bigint(20) unsigned NULL DEFAULT NULL,
  contact_id bigint(20) unsigned NULL DEFAULT NULL,
  phone_e164 varchar(20) NOT NULL,
  body_rendered text NOT NULL,
  segments smallint(5) unsigned NOT NULL DEFAULT 1,
  state varchar(20) NOT NULL DEFAULT 'pending',
  gateway_message_id varchar(100) NULL DEFAULT NULL,
  attempts smallint(5) unsigned NOT NULL DEFAULT 0,
  last_error varchar(190) NOT NULL DEFAULT '',
  source varchar(50) NOT NULL DEFAULT '',
  next_attempt_at datetime NULL DEFAULT NULL,
  queued_at datetime NULL DEFAULT NULL,
  sent_at datetime NULL DEFAULT NULL,
  delivered_at datetime NULL DEFAULT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY campaign_state (campaign_id,state),
  KEY gateway_message_id (gateway_message_id),
  KEY state_next (state,next_attempt_at)
) $c;";

		// Addition: event_key (unique) makes webhook handling idempotent.
		$sql[] = "CREATE TABLE {$t['events']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  message_id bigint(20) unsigned NULL DEFAULT NULL,
  type varchar(40) NOT NULL DEFAULT '',
  event_key varchar(64) NOT NULL,
  payload_json longtext NULL,
  received_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY event_key (event_key),
  KEY message_id (message_id),
  KEY received_at (received_at)
) $c;";

		$sql[] = "CREATE TABLE {$t['inbound']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  phone_e164 varchar(20) NOT NULL,
  body text NOT NULL,
  received_at datetime NOT NULL,
  handled tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY phone_e164 (phone_e164)
) $c;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		if ( false === get_option( SIMPace_Settings::OPTION ) ) {
			add_option( SIMPace_Settings::OPTION, SIMPace_Settings::defaults(), '', false );
		}
		SIMPace_Settings::webhook_secret();
		update_option( 'simpace_db_version', SIMPACE_DB_VERSION, false );
	}

	/**
	 * Grant plugin capabilities to administrators.
	 *
	 * @return void
	 */
	public static function add_capabilities() {
		$role = get_role( 'administrator' );
		if ( $role ) {
			foreach ( SIMPace_Plugin::capabilities() as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove plugin capabilities from every role.
	 *
	 * @return void
	 */
	public static function remove_capabilities() {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( SIMPace_Plugin::capabilities() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}

	/**
	 * Drop every table and option. Used by uninstall and "Delete all data".
	 *
	 * @return void
	 */
	public static function drop_all() {
		global $wpdb;
		foreach ( self::table_names() as $name ) {
			$table = self::table( $name );
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the prefix and a fixed list.
		}
		// Every option and transient SIMPace created (settings, secrets, status, locks, alerts).
		$like = $wpdb->esc_like( 'simpace_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $like, $wpdb->esc_like( '_transient_simpace_' ) . '%', $wpdb->esc_like( '_transient_timeout_simpace_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall clean-up.
		wp_cache_flush();
	}
}
