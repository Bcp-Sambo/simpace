<?php
/**
 * WooCommerce: copy customers' billing details into SIMPace contacts.
 *
 * Optional. Nothing here runs unless WooCommerce is active, and only when an admin
 * confirms they have permission to message the customers.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce customer sync.
 */
class SIMPace_Woo {

	const PER_PAGE = 50;

	/**
	 * Is WooCommerce usable?
	 *
	 * @return bool
	 */
	public static function is_active() {
		return function_exists( 'wc_get_orders' );
	}

	/**
	 * Pure: build an international number from a billing phone and the customer's calling code.
	 *
	 * @param string $phone        Phone as typed at checkout.
	 * @param string $calling_code Digits of the customer's country calling code (for example 44), or empty.
	 * @return string Number to normalise: unchanged when it has no country information to add.
	 */
	public static function to_international( $phone, $calling_code ) {
		$phone  = trim( (string) $phone );
		$digits = preg_replace( '/\D+/', '', $phone );
		if ( '' === $digits || 0 === strpos( $phone, '+' ) ) {
			return $phone;
		}
		if ( 0 === strpos( $digits, '00' ) ) {
			return '+' . substr( $digits, 2 );
		}
		$cc = preg_replace( '/\D+/', '', (string) $calling_code );
		if ( '' === $cc ) {
			return $phone;
		}
		if ( 0 === strpos( $digits, $cc ) && strlen( $digits ) >= 11 ) {
			return '+' . $digits; // Already has the country code, only the plus is missing.
		}
		return '+' . $cc . ltrim( $digits, '0' );
	}

	/**
	 * Pure: one order's contact details.
	 *
	 * @param object   $order    Object with the WooCommerce order getters.
	 * @param callable $calling  Maps a country code (NG) to a calling code (234).
	 * @return array first_name, last_name, email, phone.
	 */
	public static function row_from_order( $order, $calling ) {
		$country = (string) $order->get_billing_country();
		return array(
			'first_name' => (string) $order->get_billing_first_name(),
			'last_name'  => (string) $order->get_billing_last_name(),
			'email'      => (string) $order->get_billing_email(),
			'phone'      => self::to_international( (string) $order->get_billing_phone(), '' !== $country ? (string) call_user_func( $calling, $country ) : '' ),
		);
	}

	/**
	 * Calling code for a country using WooCommerce's own data.
	 *
	 * @param string $country Two-letter country code.
	 * @return string Digits, or empty.
	 */
	public static function calling_code( $country ) {
		if ( ! function_exists( 'WC' ) || ! WC() || ! isset( WC()->countries ) ) {
			return '';
		}
		$code = WC()->countries->get_country_calling_code( $country );
		$code = is_array( $code ) ? reset( $code ) : $code;
		return preg_replace( '/\D+/', '', (string) $code );
	}

	/**
	 * Numbers and totals for the Sync screen.
	 *
	 * @return array
	 */
	public static function summary() {
		global $wpdb;
		$out = array(
			'active'  => self::is_active(),
			'orders'  => 0,
			'synced'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . SIMPace_Installer::table( 'contacts' ) . ' WHERE consent_source = %s', 'woocommerce' ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Internal table name.
			'version' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
		);
		if ( $out['active'] ) {
			$r             = wc_get_orders(
				array(
					'limit'    => 1,
					'paginate' => true,
					'return'   => 'ids',
					'status'   => self::statuses(),
				)
			);
			$out['orders'] = is_object( $r ) && isset( $r->total ) ? (int) $r->total : 0;
		}
		return $out;
	}

	/**
	 * Order statuses whose customers count (they actually bought).
	 *
	 * @return string[]
	 */
	private static function statuses() {
		return array( 'wc-processing', 'wc-completed', 'wc-on-hold' );
	}

	/**
	 * Copy one page of orders' customers into contacts.
	 *
	 * @param int    $page       Page, from 1.
	 * @param string $group_name Optional group to put them in (created if missing).
	 * @return array|WP_Error page, pages, created, existing, invalid, no_phone, done.
	 */
	public static function sync_page( $page, $group_name = '' ) {
		if ( ! self::is_active() ) {
			return new WP_Error( 'simpace_no_woocommerce', __( 'WooCommerce is not active on this site.', 'simpace' ), array( 'status' => 400 ) );
		}
		$page = max( 1, (int) $page );
		$gid  = 0;
		$name = trim( sanitize_text_field( (string) $group_name ) );
		if ( '' !== $name ) {
			$g = SIMPace_Groups::find_by_name( $name );
			if ( ! $g ) {
				$g = SIMPace_Groups::save( array( 'name' => $name ) );
			}
			if ( is_wp_error( $g ) ) {
				return $g;
			}
			$gid = (int) $g['id'];
		}

		$res    = wc_get_orders(
			array(
				'limit'    => self::PER_PAGE,
				'paged'    => $page,
				'paginate' => true,
				'orderby'  => 'ID',
				'order'    => 'ASC',
				'status'   => self::statuses(),
			)
		);
		$out    = array(
			'page'     => $page,
			'pages'    => is_object( $res ) && isset( $res->max_num_pages ) ? (int) $res->max_num_pages : 1,
			'created'  => 0,
			'existing' => 0,
			'invalid'  => 0,
			'no_phone' => 0,
			'done'     => false,
		);
		$orders = is_object( $res ) && isset( $res->orders ) ? $res->orders : array();
		foreach ( $orders as $order ) {
			$row = self::row_from_order( $order, array( __CLASS__, 'calling_code' ) );
			if ( '' === trim( $row['phone'] ) ) {
				++$out['no_phone'];
				continue;
			}
			$row['consent_source'] = 'woocommerce';
			if ( '' !== $row['email'] && '' === sanitize_email( $row['email'] ) ) {
				$row['email'] = '';
			}
			$saved = SIMPace_Contacts::save( $row );
			if ( is_wp_error( $saved ) ) {
				if ( 'simpace_duplicate_phone' === $saved->get_error_code() ) {
					++$out['existing'];
					$c = SIMPace_Contacts::find_by_phone( SIMPace_Contacts::normalize_phone( $row['phone'] )['e164'] );
					if ( $gid && $c ) {
						SIMPace_Groups::add_contacts( $gid, array( (int) $c['id'] ) );
					}
				} else {
					++$out['invalid'];
				}
				continue;
			}
			++$out['created'];
			if ( $gid ) {
				SIMPace_Groups::add_contacts( $gid, array( (int) $saved['id'] ) );
			}
		}
		$out['done'] = $page >= $out['pages'];
		return $out;
	}
}
