<?php
/**
 * Release readiness and package retry regression tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Covers the race between release discovery and package availability.
 */
class WP_Store_Release_Readiness_Test extends TestCase {
	/**
	 * An observed tag without completed release metadata must not be offered.
	 *
	 * @return void
	 */
	public function test_release_without_loaded_metadata_is_not_ready() {
		$release = array(
			'tag_name'      => 'v2.4.0',
			'assets_loaded' => false,
		);

		$this->assertFalse( WP_Store_Release_Parser::release_is_ready( $release ) );
	}

	/**
	 * Complete release metadata is eligible for a pinned package reference.
	 *
	 * @return void
	 */
	public function test_ready_release_keeps_the_discovered_tag_in_the_package_url() {
		$release = array(
			'tag_name'      => 'v2.4.0',
			'assets_loaded' => true,
		);

		$this->assertTrue( WP_Store_Release_Parser::release_is_ready( $release ) );
		$this->assertSame(
			'https://github.com/ExampleOrg/sample/archive/refs/tags/v2.4.0.zip',
			WP_Store_Release_Parser::archive_url( 'ExampleOrg/sample', $release['tag_name'] )
		);
	}

	/**
	 * Retry only statuses that may be temporary during release propagation.
	 *
	 * @return void
	 */
	public function test_download_retry_statuses_are_bounded_to_transient_http_errors() {
		foreach ( array( 404, 408, 425, 429, 500, 502, 503, 504 ) as $status ) {
			$this->assertTrue( WP_Store_Release_Parser::retryable_download_status( $status ), (string) $status );
		}

		foreach ( array( 200, 400, 401, 403, 410 ) as $status ) {
			$this->assertFalse( WP_Store_Release_Parser::retryable_download_status( $status ), (string) $status );
		}
	}
}
