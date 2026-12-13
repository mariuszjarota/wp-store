<?php
/**
 * Update package provenance tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Ensures the upgrader downloads only the exact offer selected by WordPress.
 */
final class WP_Store_Installer_Offer_Test extends TestCase {
	/**
	 * Reset site transients before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_site_transients'] = array();
	}

	/**
	 * The selected package must match its source, repository, tag and version.
	 *
	 * @return void
	 */
	public function test_update_offer_accepts_the_exact_selected_release_package() {
		$package = 'https://github.com/ExampleOrg/sample/releases/download/v2.4.0/sample.zip';
		$GLOBALS['wp_store_test_site_transients']['update_plugins'] = (object) array(
			'response' => array(
				'sample/sample.php' => (object) array(
					'package'                 => $package,
					'new_version'             => '2.4.0',
					'_wp_store_source_id'     => 'source-123',
					'_wp_store_repository'    => 'ExampleOrg/sample',
					'_wp_store_release_tag'   => 'v2.4.0',
					'_wp_store_release_id'    => 240,
					'_wp_store_offer_version' => '2.4.0',
				),
			),
		);

		$method = new ReflectionMethod( 'WP_Store_Installer', 'validate_update_offer' );
		$method->setAccessible( true );
		$result = $method->invoke(
			null,
			'plugin',
			'sample/sample.php',
			$package,
			array(
				'source_id'      => 'source-123',
				'repo_full_name' => 'ExampleOrg/sample',
			)
		);

		$this->assertTrue( $result );
	}

	/**
	 * Reject a package when the offer changed after the update was displayed.
	 *
	 * @return void
	 */
	public function test_update_offer_rejects_a_package_that_no_longer_matches_the_transient() {
		$GLOBALS['wp_store_test_site_transients']['update_plugins'] = (object) array(
			'response' => array(
				'sample/sample.php' => (object) array(
					'package'                 => 'https://github.com/ExampleOrg/sample/releases/download/v2.5.0/sample.zip',
					'new_version'             => '2.5.0',
					'_wp_store_source_id'     => 'source-123',
					'_wp_store_repository'    => 'ExampleOrg/sample',
					'_wp_store_release_tag'   => 'v2.5.0',
					'_wp_store_offer_version' => '2.5.0',
				),
			),
		);

		$method = new ReflectionMethod( 'WP_Store_Installer', 'validate_update_offer' );
		$method->setAccessible( true );
		$result = $method->invoke(
			null,
			'plugin',
			'sample/sample.php',
			'https://github.com/ExampleOrg/sample/releases/download/v2.4.0/sample.zip',
			array(
				'source_id'      => 'source-123',
				'repo_full_name' => 'ExampleOrg/sample',
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wp_store_update_offer_changed', $result->get_error_code() );
	}

	/**
	 * Reject legacy update transients that do not carry immutable release metadata.
	 *
	 * @return void
	 */
	public function test_update_offer_rejects_legacy_entries_without_release_provenance() {
		$GLOBALS['wp_store_test_site_transients']['update_plugins'] = (object) array(
			'response' => array(
				'sample/sample.php' => (object) array(
					'package' => 'https://github.com/ExampleOrg/sample/releases/download/v2.4.0/sample.zip',
				),
			),
		);

		$method = new ReflectionMethod( 'WP_Store_Installer', 'validate_update_offer' );
		$method->setAccessible( true );
		$result = $method->invoke(
			null,
			'plugin',
			'sample/sample.php',
			'https://github.com/ExampleOrg/sample/releases/download/v2.4.0/sample.zip',
			array(
				'source_id'      => 'source-123',
				'repo_full_name' => 'ExampleOrg/sample',
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wp_store_update_offer_legacy', $result->get_error_code() );
	}

	/**
	 * Reject source or tag drift even when the repository URL still looks valid.
	 *
	 * @return void
	 */
	public function test_update_offer_rejects_source_and_release_tag_mismatches() {
		$package = 'https://github.com/ExampleOrg/sample/releases/download/v2.4.0/sample.zip';
		$GLOBALS['wp_store_test_site_transients']['update_plugins'] = (object) array(
			'response' => array(
				'sample/sample.php' => (object) array(
					'package'                 => $package,
					'new_version'             => '2.4.0',
					'_wp_store_source_id'     => 'other-source',
					'_wp_store_repository'    => 'ExampleOrg/sample',
					'_wp_store_release_tag'   => 'v2.4.0',
					'_wp_store_offer_version' => '2.4.0',
				),
			),
		);

		$method = new ReflectionMethod( 'WP_Store_Installer', 'validate_update_offer' );
		$method->setAccessible( true );
		$source_error = $method->invoke(
			null,
			'plugin',
			'sample/sample.php',
			$package,
			array(
				'source_id'      => 'source-123',
				'repo_full_name' => 'ExampleOrg/sample',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $source_error );
		$this->assertSame( 'wp_store_update_source_mismatch', $source_error->get_error_code() );

		$GLOBALS['wp_store_test_site_transients']['update_plugins']->response['sample/sample.php']->_wp_store_source_id   = 'source-123';
		$GLOBALS['wp_store_test_site_transients']['update_plugins']->response['sample/sample.php']->_wp_store_release_tag = 'v2.5.0';
		$tag_error = $method->invoke(
			null,
			'plugin',
			'sample/sample.php',
			$package,
			array(
				'source_id'      => 'source-123',
				'repo_full_name' => 'ExampleOrg/sample',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $tag_error );
		$this->assertSame( 'wp_store_update_version_mismatch', $tag_error->get_error_code() );
	}
}
