<?php
/**
 * Bulk-update error reporting tests (#41).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-wp-store-admin.php';

/**
 * Update failures must be specific and must never leak GitHub credentials.
 */
final class WP_Store_Admin_Error_Test extends TestCase {
	/**
	 * Every upgrader message is kept, once, so the failing step is visible.
	 *
	 * @return void
	 */
	public function test_error_summary_keeps_every_distinct_message(): void {
		$error = new WP_Error( 'download_failed', 'Download failed. Not Found' );
		$error->add( 'unpack_failed', 'Could not extract the package.' );
		$error->add( 'unpack_failed', 'Could not extract the package.' );

		$this->assertSame( 'Download failed. Not Found — Could not extract the package.', WP_Store_Admin::error_summary( $error ) );
	}

	/**
	 * An error without text still produces a readable message.
	 *
	 * @return void
	 */
	public function test_error_summary_has_a_fallback(): void {
		$this->assertNotSame( '', WP_Store_Admin::error_summary( new WP_Error( 'x' ) ) );
	}

	/**
	 * Tokens and authorization headers are removed from diagnostics.
	 *
	 * @return void
	 */
	public function test_tokens_are_redacted(): void {
		$text = WP_Store_Admin::redact( 'GET failed: Authorization: Bearer ghp_abcdefghijklmnopqrstuvwxyz0123456789 and github_pat_11ABCDEF_secretvalue123 token abcdef1234567890' );

		$this->assertStringNotContainsString( 'ghp_abc', $text );
		$this->assertStringNotContainsString( 'github_pat_11', $text );
		$this->assertStringNotContainsString( 'abcdef1234567890', $text );
		$this->assertStringContainsString( '[token]', $text );
		$this->assertStringContainsString( 'GET failed', $text );
	}

	/**
	 * Redaction is applied to the summary shown in the browser.
	 *
	 * @return void
	 */
	public function test_error_summary_redacts_secrets(): void {
		$error = new WP_Error( 'http_request_failed', 'Request to https://api.github.com failed with token ghp_abcdefghijklmnopqrstuvwxyz0123456789' );

		$this->assertStringNotContainsString( 'ghp_', WP_Store_Admin::error_summary( $error ) );
	}
}
