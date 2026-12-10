<?php
/**
 * Credential encryption tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests authenticated encryption for stored GitHub tokens.
 */
final class WP_Store_Crypto_Test extends TestCase {
	/**
	 * Encrypt and decrypt a token without storing plaintext.
	 *
	 * @return void
	 */
	public function test_token_round_trip() {
		$token     = 'ghp_example_token_for_unit_test';
		$encrypted = WP_Store_Crypto::encrypt( $token );

		$this->assertIsString( $encrypted );
		$this->assertStringStartsWith( 'v1:', $encrypted );
		$this->assertNotSame( $token, $encrypted );
		$this->assertSame( $token, WP_Store_Crypto::decrypt( $encrypted ) );
	}

	/**
	 * Reject ciphertext modified after encryption.
	 *
	 * @return void
	 */
	public function test_rejects_tampered_ciphertext() {
		$encrypted = WP_Store_Crypto::encrypt( 'token-to-protect' );
		$tampered  = substr( $encrypted, 0, -1 ) . ( 'A' === substr( $encrypted, -1 ) ? 'B' : 'A' );

		$this->assertInstanceOf( WP_Error::class, WP_Store_Crypto::decrypt( $tampered ) );
	}
}
