<?php
/**
 * Picks the configured gateway driver.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Driver factory.
 */
class SIMPace_Gateways {

	/**
	 * Build the driver for the current settings, or null if it is not configured.
	 *
	 * @return SIMPace_Gateway|null
	 */
	public static function make() {
		$s = SIMPace_Settings::all();
		if ( 'mock' === $s['gateway_driver'] && in_array( 'mock', SIMPace_Settings::allowed_drivers(), true ) ) {
			return new SIMPace_Gateway_Mock();
		}
		$cred = SIMPace_Settings::credentials();
		if ( '' === $cred['username'] || '' === $cred['password'] || '' === $s['base_url'] ) {
			return null;
		}
		return new SIMPace_Gateway_SMSGate( $s['base_url'], $cred['username'], $cred['password'] );
	}

	/**
	 * Public webhook URL for this site.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return rest_url( SIMPACE_REST_NAMESPACE . '/webhook/' . SIMPace_Settings::webhook_secret() );
	}
}
