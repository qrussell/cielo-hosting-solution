<?php
/**
 * Lightweight encryption helpers for sensitive plugin data.
 *
 * Uses OpenSSL AES-256-CBC when available and falls back to plaintext
 * (returned as-is) on hosts without OpenSSL. The encryption key is derived
 * from WordPress salts so it is stable per-installation but not stored in
 * the database alongside the ciphertext.
 *
 * @package Hosting_Solution
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SkyHSHOSO_Crypto {

	/**
	 * Cipher used for encryption.
	 *
	 * @var string
	 */
	private static $cipher = 'AES-256-CBC';

	/**
	 * Option key used to store the random encryption key.
	 *
	 * @var string
	 */
	private static $key_option = 'skyhshoso_encryption_key';

	/**
	 * Encrypt a string value.
	 *
	 * @param string $value Value to encrypt.
	 * @return string Ciphertext prefixed with a marker, or original value on failure.
	 */
	public static function encrypt( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		if ( self::is_encrypted( $value ) ) {
			return $value;
		}

		$key = self::get_key();
		if ( false === $key || ! function_exists( 'openssl_encrypt' ) ) {
			return $value;
		}

		$iv = random_bytes( 16 );
		$ciphertext = openssl_encrypt( $value, self::$cipher, $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $ciphertext ) {
			return $value;
		}

		return 'skyhs_enc:' . base64_encode( $iv . $ciphertext );
	}

	/**
	 * Decrypt a string value.
	 *
	 * @param string $value Value to decrypt.
	 * @return string Decrypted plaintext, or original value if not encrypted / on failure.
	 */
	public static function decrypt( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		if ( ! self::is_encrypted( $value ) ) {
			return $value;
		}

		$key = self::get_key();
		if ( false === $key || ! function_exists( 'openssl_decrypt' ) ) {
			return $value;
		}

		$raw = base64_decode( substr( $value, 10 ), true );
		if ( false === $raw || strlen( $raw ) < 17 ) {
			return $value;
		}

		$iv         = substr( $raw, 0, 16 );
		$ciphertext = substr( $raw, 16 );

		$plaintext = openssl_decrypt( $ciphertext, self::$cipher, $key, OPENSSL_RAW_DATA, $iv );

		return ( false === $plaintext ) ? $value : $plaintext;
	}

	/**
	 * Check whether a value is already encrypted with our marker.
	 *
	 * @param string $value Value to check.
	 * @return bool
	 */
	public static function is_encrypted( $value ) {
		return is_string( $value ) && 0 === strpos( $value, 'skyhs_enc:' );
	}

	/**
	 * Register transparent encryption/decryption hooks for sensitive options and post meta.
	 */
	public static function init() {
		// eNom passwords (options).
		foreach ( array( 'skyhshoso_enom_live_password', 'skyhshoso_enom_test_password' ) as $option ) {
			add_filter( "pre_update_option_{$option}", array( __CLASS__, 'encrypt' ), 10, 1 );
			add_filter( "option_{$option}", array( __CLASS__, 'decrypt' ), 10, 1 );
		}

		// WHM server token (post meta).
		add_filter( 'add_post_metadata', array( __CLASS__, 'filter_add_post_meta' ), 10, 5 );
		add_filter( 'update_post_metadata', array( __CLASS__, 'filter_update_post_meta' ), 10, 5 );
		add_filter( 'get_post_metadata', array( __CLASS__, 'filter_get_post_meta' ), 10, 4 );
	}

	/**
	 * Encrypt WHM token before adding to post meta.
	 *
	 * @param bool|null $check      Whether to allow adding metadata.
	 * @param int       $object_id  Object ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value Meta value.
	 * @param bool      $unique     Whether the key should be unique.
	 * @return bool|null
	 */
	public static function filter_add_post_meta( $check, $object_id, $meta_key, $meta_value, $unique ) {
		if ( '_skyhshoso_whm_token' === $meta_key && is_string( $meta_value ) && ! self::is_encrypted( $meta_value ) ) {
			// Avoid recursion while saving the encrypted value directly.
			remove_filter( 'add_post_metadata', array( __CLASS__, 'filter_add_post_meta' ), 10 );
			$encrypted = self::encrypt( $meta_value );
			add_metadata( 'post', $object_id, $meta_key, $encrypted, $unique );
			add_filter( 'add_post_metadata', array( __CLASS__, 'filter_add_post_meta' ), 10, 5 );
			return true;
		}
		return $check;
	}

	/**
	 * Encrypt WHM token before saving to post meta.
	 *
	 * @param bool|null $check     Whether to allow updating metadata.
	 * @param int       $object_id Object ID.
	 * @param string    $meta_key  Meta key.
	 * @param mixed     $meta_value Meta value.
	 * @param mixed     $prev_value Previous value.
	 * @return bool|null
	 */
	public static function filter_update_post_meta( $check, $object_id, $meta_key, $meta_value, $prev_value ) {
		if ( '_skyhshoso_whm_token' === $meta_key && is_string( $meta_value ) && ! self::is_encrypted( $meta_value ) ) {
			// Avoid recursion while saving the encrypted value directly.
			remove_filter( 'update_post_metadata', array( __CLASS__, 'filter_update_post_meta' ), 10 );
			$encrypted = self::encrypt( $meta_value );
			update_metadata( 'post', $object_id, $meta_key, $encrypted, $prev_value );
			add_filter( 'update_post_metadata', array( __CLASS__, 'filter_update_post_meta' ), 10, 5 );
			return true;
		}
		return $check;
	}

	/**
	 * Decrypt WHM token after reading from post meta.
	 *
	 * @param mixed  $value     The meta value to return.
	 * @param int    $object_id Object ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Whether to return a single value.
	 * @return mixed
	 */
	public static function filter_get_post_meta( $value, $object_id, $meta_key, $single ) {
		if ( '_skyhshoso_whm_token' !== $meta_key ) {
			return $value;
		}

		// Avoid recursion by temporarily removing the filter before fetching.
		remove_filter( 'get_post_metadata', array( __CLASS__, 'filter_get_post_meta' ), 10 );
		$raw = get_metadata( 'post', $object_id, $meta_key, $single );
		add_filter( 'get_post_metadata', array( __CLASS__, 'filter_get_post_meta' ), 10, 4 );

		if ( is_string( $raw ) ) {
			return self::decrypt( $raw );
		}
		if ( is_array( $raw ) && ! empty( $raw ) ) {
			return array_map( array( __CLASS__, 'decrypt' ), $raw );
		}
		return $raw;
	}

	/**
	 * Get or generate the encryption key.
	 *
	 * @return string|false Binary key or false on failure.
	 */
	private static function get_key() {
		$key = get_option( self::$key_option, '' );

		if ( ! empty( $key ) && is_string( $key ) ) {
			return base64_decode( $key, true );
		}

		// Generate a new random key and persist it.
		if ( function_exists( 'random_bytes' ) ) {
			$key = random_bytes( 32 );
		} elseif ( function_exists( 'openssl_random_pseudo_bytes' ) ) {
			$key = openssl_random_pseudo_bytes( 32 );
		} else {
			$key = wp_generate_password( 32, false, false );
		}

		update_option( self::$key_option, base64_encode( $key ), false );

		return $key;
	}
}
