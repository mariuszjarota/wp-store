<?php
/**
 * Installed versus cached GitHub catalog version regressions.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Prevents the catalog from displaying a downgrade after a successful update.
 */
final class WP_Store_Catalog_Version_Test extends TestCase {
	/**
	 * Reset fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']    = array();
		$GLOBALS['wp_store_test_transients'] = array();
		$GLOBALS['wp_store_test_release']    = array( 'tag_name' => 'v1.5.13' );
	}

	/**
	 * An installed 1.5.14 must never be shown as an available 1.5.13 release.
	 *
	 * The source is revalidated first; if GitHub still reports an older tag (or
	 * the cached tag is the only known value), the installed version wins in UI.
	 *
	 * @return void
	 */
	public function test_catalog_displays_installed_version_when_github_cache_is_older() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$item   = array(
			'source'  => $source['id'],
			'repo'    => 'ExampleOrg/wp-security',
			'version' => '1.5.13',
		);
		$state  = array(
			'installed' => true,
			'version'   => '1.5.14',
		);

		$method = new ReflectionMethod( 'WP_Store_Views', 'reconcile_item_version' );
		$method->setAccessible( true );
		$result = $method->invoke( null, $item, $state );

		$this->assertSame( '1.5.14', $result['version'] );
		$this->assertSame( 'installed', $result['version_status'] );
	}

	/**
	 * A freshly revalidated GitHub release newer than the installed version remains visible.
	 *
	 * @return void
	 */
	public function test_catalog_displays_a_newer_revalidated_github_release() {
		$source                           = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_release'] = array( 'tag_name' => 'v1.5.15' );
		$item                             = array(
			'source'  => $source['id'],
			'repo'    => 'ExampleOrg/wp-security',
			'version' => '1.5.13',
		);
		$state                            = array(
			'installed' => true,
			'version'   => '1.5.14',
		);

		$method = new ReflectionMethod( 'WP_Store_Views', 'reconcile_item_version' );
		$method->setAccessible( true );
		$result = $method->invoke( null, $item, $state );

		$this->assertSame( '1.5.15', $result['version'] );
		$this->assertSame( 'available', $result['version_status'] );
	}

	/**
	 * Equal installed and catalog versions are labeled as installed, not as an update.
	 *
	 * @return void
	 */
	public function test_catalog_marks_an_equal_version_as_installed() {
		$item  = array(
			'source'  => 'wordpress.org',
			'repo'    => '',
			'version' => 'v1.5.14',
		);
		$state = array(
			'installed' => true,
			'version'   => '1.5.14',
		);

		$method = new ReflectionMethod( 'WP_Store_Views', 'reconcile_item_version' );
		$method->setAccessible( true );
		$result = $method->invoke( null, $item, $state );

		$this->assertSame( '1.5.14', $result['version'] );
		$this->assertSame( 'installed', $result['version_status'] );
	}
}
