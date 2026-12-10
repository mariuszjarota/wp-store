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
	 * Normalize plugin metadata and choose the best available icon.
	 *
	 * @return void
	 */
	public function test_plugin_item_normalizes_metadata_and_icon() {
		$item = WP_Store_Catalog::normalize_item(
			(object) array(
				'name'              => 'Sample Plugin',
				'slug'              => 'sample-plugin',
				'version'           => '2.4.1',
				'author'            => '<a href="https://example.test">Example Author</a>',
				'short_description' => 'A <strong>useful</strong> plugin.',
				'icons'             => array(
					'2x' => 'https://example.test/icon.png',
					'1x' => 'https://example.test/icon-small.png',
				),
				'tags'              => array( 'security' => 'https://example.test/tag' ),
				'rating'            => 96,
				'active_installs'   => 1200,
			),
			'plugin'
		);
		$this->assertSame( 'Sample Plugin', $item->name );
		$this->assertSame( 'sample-plugin', $item->slug );
		$this->assertSame( '2.4.1', $item->version );
		$this->assertSame( 'Example Author', $item->author );
		$this->assertSame( 'A useful plugin.', $item->short_description );
		$this->assertSame( 'https://example.test/icon.png', $item->image );
		$this->assertSame( array( 'security' ), $item->tags );
		$this->assertSame( 96, $item->rating );
		$this->assertSame( 1200, $item->active_installs );
	}

	/**
	 * Normalize theme screenshot and object-shaped tag metadata.
	 *
	 * @return void
	 */
	public function test_theme_item_normalizes_screenshot_and_tags() {
		$item = WP_Store_Catalog::normalize_item(
			array(
				'name'           => 'Sample Theme',
				'slug'           => 'sample-theme',
				'version'        => '1.2.0',
				'author'         => 'Theme Author',
				'description'    => 'A theme description.',
				'screenshot_url' => 'https://example.test/screenshot.jpg',
				'tags'           => (object) array(
					'blog'      => 'Blog',
					'portfolio' => 'Portfolio',
				),
			),
			'theme'
		);
		$this->assertSame( 'Sample Theme', $item->name );
		$this->assertSame( 'https://example.test/screenshot.jpg', $item->image );
		$this->assertSame( array( 'blog', 'portfolio' ), $item->tags );
		$this->assertSame( 'A theme description.', $item->short_description );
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
