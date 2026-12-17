<?php
/**
 * WordPress.org popularity ranking tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * The popularity ranking feeds the featured picks; it must be cached and fail safe.
 */
final class WP_Store_Popular_Catalog_Test extends TestCase {
	/**
	 * Reset fixtures before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_transients']    = array();
		$GLOBALS['wp_store_test_transient_ttl'] = array();
		$GLOBALS['wp_store_test_api_args']      = array();
		$GLOBALS['wp_store_test_api_response']  = $this->plugin_response();
	}

	/**
	 * A WordPress.org plugin query response with one popular plugin.
	 *
	 * @return object
	 */
	private function plugin_response() {
		return (object) array(
			'plugins' => array(
				(object) array(
					'name'            => 'Popular One',
					'slug'            => 'popular-one',
					'version'         => '3.1.0',
					'active_installs' => 400000,
					'rating'          => 94,
					'num_ratings'     => 120,
					'last_updated'    => '2026-12-01 10:00am GMT',
					'tags'            => array( 'cache' => 'Cache' ),
				),
			),
			'info'    => array(
				'pages'   => 1,
				'results' => 1,
			),
		);
	}

	/**
	 * The ranking is requested once, sorted by WordPress.org popularity, and cached.
	 *
	 * @return void
	 */
	public function test_popular_ranking_is_requested_once_and_cached() {
		$items = WP_Store_Catalog::wporg_popular( 'plugin' );

		$this->assertSame( 'popular', $GLOBALS['wp_store_test_api_args']['browse'] );
		$this->assertSame( 1, $GLOBALS['wp_store_test_api_args']['page'] );
		$this->assertSame( 24, $GLOBALS['wp_store_test_api_args']['per_page'] );
		$this->assertSame( '', $GLOBALS['wp_store_test_api_args']['search'] );
		$this->assertCount( 1, $items );
		$this->assertSame( 'popular-one', $items[0]->slug );
		$this->assertSame( 12 * HOUR_IN_SECONDS, $GLOBALS['wp_store_test_transient_ttl']['wps_wporg_popular_plugin'] );
		$this->assertSame( 30 * DAY_IN_SECONDS, $GLOBALS['wp_store_test_transient_ttl']['wps_wporg_popular_plugin_stale'] );

		$GLOBALS['wp_store_test_api_args'] = array();
		$again                             = WP_Store_Catalog::wporg_popular( 'plugin' );
		$this->assertSame( array(), $GLOBALS['wp_store_test_api_args'], 'the cached ranking must not hit WordPress.org again' );
		$this->assertSame( $items, $again );
	}

	/**
	 * Plugins and themes are cached independently.
	 *
	 * @return void
	 */
	public function test_theme_ranking_uses_the_theme_api_and_its_own_cache() {
		WP_Store_Catalog::wporg_popular( 'plugin' );

		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'themes' => array(
				(object) array(
					'name'    => 'Popular Theme',
					'slug'    => 'popular-theme',
					'version' => '1.0.0',
				),
			),
			'info'   => array(
				'pages'   => 1,
				'results' => 1,
			),
		);
		$items                                 = WP_Store_Catalog::wporg_popular( 'theme' );

		$this->assertSame( 'popular', $GLOBALS['wp_store_test_api_args']['browse'] );
		$this->assertSame( 'popular-theme', $items[0]->slug );
		$this->assertTrue( isset( $GLOBALS['wp_store_test_transients']['wps_wporg_popular_theme'] ) );
	}

	/**
	 * Unknown resource types are rejected without a request.
	 *
	 * @return void
	 */
	public function test_unsupported_type_is_rejected_without_a_request() {
		$result = WP_Store_Catalog::wporg_popular( 'mu-plugin' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wp_store_invalid_type', $result->get_error_code() );
		$this->assertSame( array(), $GLOBALS['wp_store_test_api_args'] );
	}

	/**
	 * Without any cached ranking, an outage is reported and remembered briefly, so every
	 * later page view does not wait for a request that is known to fail.
	 *
	 * @return void
	 */
	public function test_failure_without_cache_is_reported_and_remembered_briefly() {
		$GLOBALS['wp_store_test_api_response'] = new WP_Error( 'api_down', 'down' );

		$first = WP_Store_Catalog::wporg_popular( 'plugin' );
		$this->assertInstanceOf( WP_Error::class, $first );
		$this->assertSame( 5 * MINUTE_IN_SECONDS, $GLOBALS['wp_store_test_transient_ttl']['wps_wporg_popular_plugin_failed'] );
		$this->assertFalse( isset( $GLOBALS['wp_store_test_transients']['wps_wporg_popular_plugin'] ), 'an error is never cached as a ranking' );

		$GLOBALS['wp_store_test_api_args']     = array();
		$GLOBALS['wp_store_test_api_response'] = $this->plugin_response();
		$second                                = WP_Store_Catalog::wporg_popular( 'plugin' );
		$this->assertInstanceOf( WP_Error::class, $second );
		$this->assertSame( 'wp_store_wporg_unavailable', $second->get_error_code() );
		$this->assertSame( array(), $GLOBALS['wp_store_test_api_args'], 'no request while the failure is remembered' );
	}

	/**
	 * When WordPress.org fails but an older ranking exists, that ranking keeps being used.
	 *
	 * @return void
	 */
	public function test_stale_ranking_is_served_when_wordpress_org_fails() {
		$stale = array( (object) array( 'slug' => 'old-favourite' ) );
		$GLOBALS['wp_store_test_transients']['wps_wporg_popular_plugin_stale'] = $stale;
		$GLOBALS['wp_store_test_api_response']                                 = new WP_Error( 'api_down', 'down' );

		$result = WP_Store_Catalog::wporg_popular( 'plugin' );

		$this->assertSame( $stale, $result );
		$this->assertSame( 5 * MINUTE_IN_SECONDS, $GLOBALS['wp_store_test_transient_ttl']['wps_wporg_popular_plugin'], 'the stale list is retried soon' );
		$this->assertFalse( isset( $GLOBALS['wp_store_test_transients']['wps_wporg_popular_plugin_failed'] ), 'a stale ranking makes the failure marker unnecessary' );
	}

	/**
	 * A remembered failure never blocks a retry when an older ranking exists.
	 *
	 * @return void
	 */
	public function test_failure_marker_does_not_block_retry_when_stale_exists() {
		$GLOBALS['wp_store_test_transients']['wps_wporg_popular_plugin_stale']  = array( (object) array( 'slug' => 'old' ) );
		$GLOBALS['wp_store_test_transients']['wps_wporg_popular_plugin_failed'] = 1;

		$items = WP_Store_Catalog::wporg_popular( 'plugin' );

		$this->assertSame( 'popular-one', $items[0]->slug, 'the fresh ranking replaces the stale one' );
		$this->assertFalse( isset( $GLOBALS['wp_store_test_transients']['wps_wporg_popular_plugin_failed'] ), 'recovery clears the failure marker' );
	}

	/**
	 * Ordinary listings and searches must keep working exactly as before.
	 *
	 * @return void
	 */
	public function test_regular_listing_does_not_send_a_browse_argument() {
		WP_Store_Catalog::wporg( 'plugin', 'smtp', 2, 12 );
		$this->assertArrayNotHasKey( 'browse', $GLOBALS['wp_store_test_api_args'] );
		$this->assertSame( 'smtp', $GLOBALS['wp_store_test_api_args']['search'] );
		$this->assertSame( 2, $GLOBALS['wp_store_test_api_args']['page'] );

		WP_Store_Catalog::wporg( 'plugin', '', 1, 24, 'featured' );
		$this->assertArrayNotHasKey( 'browse', $GLOBALS['wp_store_test_api_args'], 'only the popular, updated and new listings are supported' );
	}
}
