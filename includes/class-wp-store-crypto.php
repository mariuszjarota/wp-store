<?php
/**
 * Authenticated encryption for GitHub access tokens.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts and decrypts credentials using AES-256-GCM.
 */
final class WP_Store_Crypto {
	/**
	 * Derive an encryption key from the configured secret.
	 *
	 * @return string|WP_Error
	 */
	private static function key() {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return new WP_Error( 'crypto', 'OpenSSL required' );
		}$s = defined( 'WP_STORE_ENCRYPTION_KEY' ) && WP_STORE_ENCRYPTION_KEY ? WP_STORE_ENCRYPTION_KEY : ( ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '' ) );
		return $s ? hash( 'sha256', $s, true ) : new WP_Error( 'key', 'Define WP_STORE_ENCRYPTION_KEY in wp-config.php' );}
	/**
	 * Encrypt a token.
	 *
	 * @param string $v Plaintext token.
	 * @return string|WP_Error
	 */
	public static function encrypt( $v ) {
		$k = self::key();
		if ( is_wp_error( $k ) ) {
			return $k;
		}try {
			$iv  = random_bytes( 12 );
			$tag = '';
			$c   = openssl_encrypt( (string) $v, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- AES-GCM ciphertext is Base64 encoded for safe option storage.
			return false === $c ? new WP_Error( 'encrypt', 'Encryption failed' ) : 'v1:' . base64_encode( $iv . $tag . $c );
		} catch ( Throwable $e ) {
			return new WP_Error( 'encrypt', 'Encryption failed' );}}
	/**
	 * Decrypt a stored token.
	 *
	 * @param string $v Ciphertext.
	 * @return string|WP_Error
	 */
	public static function decrypt( $v ) {
		$k = self::key();
		if ( is_wp_error( $k ) ) {
			return $k;
		}if ( 0 !== strpos( (string) $v, 'v1:' ) ) {
			return new WP_Error( 'cipher', 'Unsupported token' );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode the stored AES-GCM ciphertext format.
		$b = base64_decode( substr( $v, 3 ), true );
		if ( ! $b || strlen( $b ) < 29 ) {
			return new WP_Error( 'cipher', 'Invalid token' );
		}$p = openssl_decrypt( substr( $b, 28 ), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr( $b, 0, 12 ), substr( $b, 12, 16 ) );
		return false === $p ? new WP_Error( 'decrypt', 'Decryption failed' ) : $p;}
}
