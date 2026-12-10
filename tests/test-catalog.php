<?php
/**
 * WordPress.org catalog API integration tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests the catalog adapter's paging and error handling.
 */
final class WP_Store_Catalog_Test extends TestCase {
	/**
	 * Reset API fixtures before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_api_args']     = array();
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'plugins' => array( (object) array( 'slug' => 'sample' ) ),
			'info'    => array(
				'pages'   => 4,
				'results' => 73,
			),
		);
	}

	/**
	 * Pass page, per-page size and search through to WordPress.org.
	 *
	 * @return void
	 */
	public function test_plugin_catalog_paginates_and_reports_totals() {
		$result = WP_Store_Catalog::wporg( 'plugin', 'smtp', 3, 50 );
		$this->assertSame( 3, $GLOBALS['wp_store_test_api_args']['page'] );
		$this->assertSame( 50, $GLOBALS['wp_store_test_api_args']['per_page'] );
		$this->assertSame( 'smtp', $GLOBALS['wp_store_test_api_args']['search'] );
		$this->assertSame( 4, $result['pages'] );
		$this->assertSame( 73, $result['results'] );
		$this->assertCount( 1, $result['items'] );
	}

	/**
	 * Return WordPress API errors without disguising them as empty results.
	 *
	 * @return void
	 */
	public function test_catalog_preserves_wp_error() {
		$error                                 = new WP_Error( 'api_error', 'API unavailable' );
		$GLOBALS['wp_store_test_api_response'] = $error;
		$this->assertSame( $error, WP_Store_Catalog::wporg( 'plugin', 'smtp', 1, 24 ) );
	}

	/**
	 * Support theme API pagination through the same adapter contract.
	 *
	 * @return void
	 */
	public function test_theme_catalog_paginates() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'themes' => array( (object) array( 'slug' => 'sample-theme' ) ),
			'info'   => (object) array(
				'pages'   => 2,
				'results' => 31,
			),
		);
		$result                                = WP_Store_Catalog::wporg( 'theme', 'block', 2, 20 );
		$this->assertSame( 2, $GLOBALS['wp_store_test_api_args']['page'] );
		$this->assertSame( 20, $GLOBALS['wp_store_test_api_args']['per_page'] );
		$this->assertSame( 2, $result['pages'] );
		$this->assertSame( 31, $result['results'] );
	}
}
