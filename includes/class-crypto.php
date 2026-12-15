<?php
/**
 * Secret encryption helper (libsodium secretbox, key derived from WordPress salts).
 *
 * @package SIMPace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts and decrypts short secrets such as the gateway password.
 */
class SIMPace_Crypto {

	/**
	 * Derive the 32-byte key from the site's auth salt.
	 *
	 * @return string
	 */
	private static function key() {
		return sodium_crypto_generichash( 'simpace|' . wp_salt( 'auth' ), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Encrypt a string. Returns an empty string for empty input.
	 *
	 * @param string $plain Plain text.
	 * @return string Versioned, base64 encoded cipher text.
	 */
	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain ) {
			return '';
		}
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plain, $nonce, self::key() );
		return 'v1:' . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary to text for storage, not obfuscation.
	}

	/**
	 * Decrypt a string produced by encrypt().
	 *
	 * @param string $stored Stored value.
	 * @return string Plain text, or an empty string if it cannot be decrypted.
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 !== strpos( $stored, 'v1:' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding our own stored cipher text.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, self::key() );
		return false === $plain ? '' : $plain;
	}
}
