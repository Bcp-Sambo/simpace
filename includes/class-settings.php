<?php
/**
 * Settings storage and sanitising.
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the single `simpace_settings` option.
 */
class SIMPace_Settings {

	const OPTION = 'simpace_settings';

	/**
	 * Default values. Spec section 10 plus the pacing additions agreed for M1.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'gateway_driver'          => 'smsgate',
			'base_url'                => 'https://api.sms-gate.app/3rdparty/v1',
			'username'                => '',
			'password_enc'            => '',
			'e2e_enabled'             => false,
			'e2e_passphrase_enc'      => '',
			'webhook_signing_key_enc' => '',
			'country_code'            => '234',
			'prefix'                  => '',
			'chunk_size'              => 20,
			'max_queued'              => 100,
			'ttl_hours'               => 6,
			'retries'                 => 2,
			'retry_delays'            => '5,30',
			'quiet_enabled'           => true,
			'quiet_start'             => '21:00',
			'quiet_end'               => '07:00',
			'log_retention_days'      => 30,
			'delete_on_uninstall'     => false,
			'pace_seconds'            => 0,
			'assumed_delay_secs'      => 14,
			'sim_watch_threshold'     => 3,
			'phone_offline_minutes'   => 30,
			'stop_keywords'           => 'STOP, STOPALL, UNSUBSCRIBE, CANCEL, END, QUIT',
			'phone_number'            => '',
			'setup_done'              => false,
		);
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Settings safe to send to the browser. Secrets are never included.
	 *
	 * @return array
	 */
	public static function public_view() {
		$all  = self::all();
		$cred = self::credentials();
		unset( $all['password_enc'], $all['e2e_passphrase_enc'], $all['webhook_signing_key_enc'] );
		$all['webhook_signing_key_set'] = '' !== SIMPace_Crypto::decrypt( self::get( 'webhook_signing_key_enc' ) );
		$all['password_set']            = '' !== $cred['password'];
		$all['credentials_source']      = $cred['source'];
		$all['e2e_passphrase_set']      = '' !== SIMPace_Crypto::decrypt( self::get( 'e2e_passphrase_enc' ) );
		if ( 'constant' === $cred['source'] ) {
			$all['username'] = $cred['username'];
		}
		return $all;
	}

	/**
	 * Gateway credentials. wp-config.php constants override stored values.
	 *
	 * @return array{username:string,password:string,source:string}
	 */
	public static function credentials() {
		if ( defined( 'SIMPACE_GATEWAY_USER' ) && defined( 'SIMPACE_GATEWAY_PASS' ) ) {
			return array(
				'username' => (string) SIMPACE_GATEWAY_USER,
				'password' => (string) SIMPACE_GATEWAY_PASS,
				'source'   => 'constant',
			);
		}
		return array(
			'username' => (string) self::get( 'username' ),
			'password' => SIMPace_Crypto::decrypt( self::get( 'password_enc' ) ),
			'source'   => 'option',
		);
	}

	/**
	 * Validate and save settings. Unknown keys are ignored.
	 *
	 * @param array $input Raw input.
	 * @return array|WP_Error Saved public view, or an error naming the first bad field.
	 */
	public static function update( array $input ) {
		$current = self::all();
		$next    = $current;

		$int_rules = array(
			'chunk_size'            => array( 1, 200 ),
			'max_queued'            => array( 1, 1000 ),
			'ttl_hours'             => array( 1, 72 ),
			'retries'               => array( 0, 5 ),
			'sim_watch_threshold'   => array( 0, 20 ),
			'phone_offline_minutes' => array( 5, 1440 ),
			'log_retention_days'    => array( 1, 365 ),
			'pace_seconds'          => array( 0, 3600 ),
			'assumed_delay_secs'    => array( 1, 600 ),
		);
		foreach ( $int_rules as $key => $range ) {
			if ( array_key_exists( $key, $input ) ) {
				$value = filter_var( $input[ $key ], FILTER_VALIDATE_INT );
				if ( false === $value || $value < $range[0] || $value > $range[1] ) {
					return new WP_Error(
						'simpace_invalid_setting',
						/* translators: 1: setting key, 2: minimum, 3: maximum. */
						sprintf( __( '%1$s must be a whole number from %2$d to %3$d.', 'simpace' ), $key, $range[0], $range[1] ),
						array(
							'status' => 400,
							'field'  => $key,
						)
					);
				}
				$next[ $key ] = $value;
			}
		}

		foreach ( array( 'e2e_enabled', 'quiet_enabled', 'delete_on_uninstall', 'setup_done' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$next[ $key ] = (bool) rest_sanitize_boolean( $input[ $key ] );
			}
		}

		foreach ( array( 'quiet_start', 'quiet_end' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$value = sanitize_text_field( (string) $input[ $key ] );
				if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ) {
					return new WP_Error(
						'simpace_invalid_setting',
						__( 'Times must look like 21:00.', 'simpace' ),
						array(
							'status' => 400,
							'field'  => $key,
						)
					);
				}
				$next[ $key ] = $value;
			}
		}

		if ( array_key_exists( 'country_code', $input ) ) {
			$digits = preg_replace( '/\D+/', '', (string) $input['country_code'] );
			if ( '' === $digits || strlen( $digits ) > 3 ) {
				return new WP_Error(
					'simpace_invalid_setting',
					__( 'Country code must be 1 to 3 digits, for example +234.', 'simpace' ),
					array(
						'status' => 400,
						'field'  => 'country_code',
					)
				);
			}
			$next['country_code'] = $digits;
		}

		if ( array_key_exists( 'base_url', $input ) ) {
			$url = esc_url_raw( trim( (string) $input['base_url'] ), array( 'https', 'http' ) );
			if ( '' === $url ) {
				return new WP_Error(
					'simpace_invalid_setting',
					__( 'Enter a valid gateway URL.', 'simpace' ),
					array(
						'status' => 400,
						'field'  => 'base_url',
					)
				);
			}
			$next['base_url'] = untrailingslashit( $url );
		}

		if ( array_key_exists( 'stop_keywords', $input ) ) {
			$words = SIMPace_Stop_Keywords::parse( (string) $input['stop_keywords'] );
			if ( empty( $words ) || count( $words ) > 20 ) {
				return new WP_Error(
					'simpace_invalid_setting',
					__( 'Enter between 1 and 20 opt-out words separated by commas, for example STOP, UNSUBSCRIBE.', 'simpace' ),
					array(
						'status' => 400,
						'field'  => 'stop_keywords',
					)
				);
			}
			$next['stop_keywords'] = implode( ', ', $words );
		}

		if ( array_key_exists( 'retry_delays', $input ) ) {
			$parts = array_filter( array_map( 'trim', explode( ',', (string) $input['retry_delays'] ) ), 'strlen' );
			foreach ( $parts as $part ) {
				if ( ! ctype_digit( $part ) || (int) $part < 1 || (int) $part > 1440 ) {
					return new WP_Error(
						'simpace_invalid_setting',
						__( 'Retry delays are minutes separated by commas, for example 5,30.', 'simpace' ),
						array(
							'status' => 400,
							'field'  => 'retry_delays',
						)
					);
				}
			}
			$next['retry_delays'] = implode( ',', array_map( 'intval', $parts ) );
		}

		if ( array_key_exists( 'gateway_driver', $input ) ) {
			$driver = sanitize_key( $input['gateway_driver'] );
			if ( ! in_array( $driver, self::allowed_drivers(), true ) ) {
				return new WP_Error(
					'simpace_invalid_setting',
					__( 'Unknown gateway driver.', 'simpace' ),
					array(
						'status' => 400,
						'field'  => 'gateway_driver',
					)
				);
			}
			$next['gateway_driver'] = $driver;
		}

		if ( array_key_exists( 'username', $input ) ) {
			$next['username'] = sanitize_text_field( (string) $input['username'] );
		}
		if ( array_key_exists( 'prefix', $input ) ) {
			$next['prefix'] = sanitize_text_field( (string) $input['prefix'] );
		}
		if ( array_key_exists( 'phone_number', $input ) ) {
			$next['phone_number'] = sanitize_text_field( (string) $input['phone_number'] );
		}

		// Secrets: only replaced when a non-empty value is sent. Never echoed back.
		if ( ! empty( $input['password'] ) && is_string( $input['password'] ) ) {
			$next['password_enc'] = SIMPace_Crypto::encrypt( $input['password'] );
		}
		if ( array_key_exists( 'webhook_signing_key', $input ) && is_string( $input['webhook_signing_key'] ) && '' !== trim( $input['webhook_signing_key'] ) ) {
			$next['webhook_signing_key_enc'] = SIMPace_Crypto::encrypt( trim( $input['webhook_signing_key'] ) );
		}
		if ( ! empty( $input['e2e_passphrase'] ) && is_string( $input['e2e_passphrase'] ) ) {
			$next['e2e_passphrase_enc'] = SIMPace_Crypto::encrypt( $input['e2e_passphrase'] );
		}

		update_option( self::OPTION, $next, false );
		return self::public_view();
	}

	/**
	 * Drivers a user may pick. The mock driver is for local development only.
	 *
	 * @return string[]
	 */
	public static function allowed_drivers() {
		$drivers = array( 'smsgate' );
		if ( ( defined( 'WP_DEBUG' ) && WP_DEBUG ) || ( defined( 'SIMPACE_ENABLE_MOCK' ) && SIMPACE_ENABLE_MOCK ) ) {
			$drivers[] = 'mock';
		}
		return $drivers;
	}

	/**
	 * The webhook secret, created on activation.
	 *
	 * @return string
	 */
	public static function webhook_secret() {
		$secret = get_option( 'simpace_webhook_secret' );
		if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
			$secret = self::rotate_webhook_secret();
		}
		return $secret;
	}

	/**
	 * Create a new webhook secret.
	 *
	 * @return string
	 */
	public static function rotate_webhook_secret() {
		$secret = wp_generate_password( 40, false, false );
		update_option( 'simpace_webhook_secret', $secret, false );
		return $secret;
	}
}
