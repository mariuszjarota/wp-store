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
final class WP_Store_Release_Readiness_Test extends TestCase {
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
			'via'           => 'tags',
		);

		$this->assertTrue( WP_Store_Release_Parser::release_is_ready( $release ) );
		$this->assertSame(
			'https://github.com/ExampleOrg/sample/archive/refs/tags/v2.4.0.zip',
			WP_Store_Release_Parser::archive_url( 'ExampleOrg/sample', $release['tag_name'] )
		);
	}

	/**
	 * Private repository source archives are ready without public release assets.
	 *
	 * @return void
	 */
	public function test_private_release_readiness_does_not_depend_on_public_assets() {
		$release = array(
			'tag_name'      => 'v2.4.0',
			'assets_loaded' => true,
			'visibility'    => 'private',
			'assets'        => array(),
		);

		$this->assertTrue( WP_Store_Release_Parser::release_is_ready( $release ) );
		$release['assets_loaded'] = false;
		$this->assertFalse( WP_Store_Release_Parser::release_is_ready( $release ) );
	}

	/**
	 * Do not offer a public release while its ZIP is still being attached.
	 *
	 * @return void
	 */
	public function test_release_with_no_assets_waits_for_the_asset_propagation_window() {
		$release = array(
			'tag_name'      => 'v2.4.0',
			'assets'        => array(),
			'assets_loaded' => true,
			'via'           => 'release',
			'published_at'  => gmdate( 'c', 1000 ),
		);

		$this->assertFalse( WP_Store_Release_Parser::release_is_ready( $release, 1050, 120 ) );
		$this->assertTrue( WP_Store_Release_Parser::release_is_ready( $release, 1121, 120 ) );
	}

	/**
	 * A release asset is not ready until GitHub reports it uploaded and non-empty.
	 *
	 * @return void
	 */
	public function test_release_asset_must_be_uploaded_before_it_can_be_selected() {
		$release = array(
			'tag_name'      => 'v2.4.0',
			'assets'        => array(
				array(
					'name'                 => 'sample-2.4.0.zip',
					'browser_download_url' => 'https://github.com/ExampleOrg/sample/releases/download/v2.4.0/sample-2.4.0.zip',
					'state'                => 'new',
					'size'                 => 0,
				),
			),
			'assets_loaded' => true,
			'via'           => 'release',
			'published_at'  => gmdate( 'c', 1000 ),
		);

		$this->assertFalse( WP_Store_Release_Parser::release_is_ready( $release, 2000, 120 ) );
		$this->assertSame(
			'',
			WP_Store_Release_Parser::pick_package_asset(
				$release['assets'],
				'sample',
				'2.4.0',
				'https://github.com/ExampleOrg/sample/releases/download/v2.4.0/'
			)
		);
	}

	/**
	 * Do not treat a release as ready while any ZIP asset is still uploading.
	 *
	 * @return void
	 */
	public function test_release_waits_for_every_zip_asset_to_finish_uploading() {
		$release = array(
			'tag_name'      => 'v2.4.0',
			'assets_loaded' => true,
			'via'           => 'release',
			'assets'        => array(
				array(
					'name'                 => 'sample-2.4.0.zip',
					'browser_download_url' => 'https://github.com/ExampleOrg/sample/releases/download/v2.4.0/sample-2.4.0.zip',
					'state'                => 'uploaded',
					'size'                 => 1024,
				),
				array(
					'name'                 => 'sample-addon-2.4.0.zip',
					'browser_download_url' => 'https://github.com/ExampleOrg/sample/releases/download/v2.4.0/sample-addon-2.4.0.zip',
					'state'                => 'new',
					'size'                 => 0,
				),
			),
		);

		$this->assertFalse( WP_Store_Release_Parser::release_is_ready( $release, 2000, 120 ) );
		$release['assets'][1]['state'] = 'uploaded';
		$release['assets'][1]['size']  = 512;

		$this->assertTrue( WP_Store_Release_Parser::release_is_ready( $release, 2000, 120 ) );
	}

	/**
	 * Refresh incomplete release details only after the cooldown has elapsed.
	 *
	 * @return void
	 */
	public function test_incomplete_release_details_respect_the_thirty_second_cooldown() {
		$release = array(
			'tag_name'           => 'v2.4.0',
			'assets_loaded'      => false,
			'details_attempt_at' => 1000,
		);

		$this->assertFalse( WP_Store_Release_Parser::should_refresh_release_details( $release, 1029, 30 ) );
		$this->assertTrue( WP_Store_Release_Parser::should_refresh_release_details( $release, 1031, 30 ) );
	}

	/**
	 * A ready cached record must still match the exact discovered tag.
	 *
	 * @return void
	 */
	public function test_release_reference_requires_the_same_ready_tag() {
		$release = array(
			'tag_name'      => 'v2.4.0',
			'assets'        => array(),
			'assets_loaded' => true,
			'via'           => 'tags',
		);

		$this->assertTrue( WP_Store_Release_Parser::release_reference_is_ready( $release, 'v2.4.0' ) );
		$this->assertFalse( WP_Store_Release_Parser::release_reference_is_ready( $release, 'v2.5.0' ) );
	}

	/**
	 * Extract and verify the tag from supported GitHub package URL forms.
	 *
	 * @return void
	 */
	public function test_package_url_tag_is_pinned_to_the_expected_repository() {
		$this->assertSame(
			'v2.4.0',
			WP_Store_Release_Parser::tag_from_package_url( 'https://github.com/ExampleOrg/sample/releases/download/v2.4.0/sample.zip', 'ExampleOrg/sample' )
		);
		$this->assertSame(
			'v2.4.0',
			WP_Store_Release_Parser::tag_from_package_url( 'https://api.github.com/repos/ExampleOrg/sample/zipball/v2.4.0', 'ExampleOrg/sample' )
		);
		$this->assertSame(
			'',
			WP_Store_Release_Parser::tag_from_package_url( 'https://github.com/OtherOrg/sample/releases/download/v2.4.0/sample.zip', 'ExampleOrg/sample' )
		);
	}

	/**
	 * The cached offer records the same immutable release reference used for its package.
	 *
	 * @return void
	 */
	public function test_update_offer_keeps_version_tag_source_and_package_in_sync() {
		$previous_release                 = $GLOBALS['wp_store_test_release'];
		$GLOBALS['wp_store_test_release'] = array(
			'tag_name'      => 'v2.4.0',
			'release_id'    => 240,
			'html_url'      => 'https://github.com/mariuszjarota/wp-store/releases/tag/v2.4.0',
			'assets'        => array(),
			'assets_loaded' => true,
			'notes'         => '',
		);
		$cache_key                        = 'wps_update_offer_' . md5( '__self|mariuszjarota/wp-store|wp-store|plugin' );
		unset( $GLOBALS['wp_store_test_transients'][ $cache_key ], $GLOBALS['wp_store_test_transients'][ $cache_key . '_stale' ] );

		$method = new ReflectionMethod( 'WP_Store_Updater', 'offer' );
		$method->setAccessible( true );
		$offer = $method->invoke(
			null,
			array(
				'source_id'      => '__self',
				'repo_full_name' => 'mariuszjarota/wp-store',
				'type'           => 'plugin',
				'slug'           => 'wp-store',
				'version'        => '1.9.4',
			),
			true,
			true
		);

		$this->assertSame( '2.4.0', $offer['version'] );
		$this->assertSame( 'v2.4.0', $offer['tag'] );
		$this->assertSame( 240, $offer['release_id'] );
		$this->assertSame( '__self', $offer['source_id'] );
		$this->assertSame( 'mariuszjarota/wp-store', $offer['repository'] );
		$this->assertStringContainsString( '/zipball/v2.4.0', $offer['package'] );
		$GLOBALS['wp_store_test_release'] = $previous_release;
	}

	/**
	 * Retry only statuses that may be temporary during release propagation.
	 *
	 * @return void
	 */
	public function test_download_retry_statuses_are_bounded_to_transient_http_errors() {
		foreach ( array( 404, 408, 425, 500, 502, 503, 504 ) as $status ) {
			$this->assertTrue( WP_Store_Release_Parser::retryable_download_status( $status ), (string) $status );
		}

		foreach ( array( 200, 400, 401, 403, 410, 429 ) as $status ) {
			$this->assertFalse( WP_Store_Release_Parser::retryable_download_status( $status ), (string) $status );
		}
	}
}
