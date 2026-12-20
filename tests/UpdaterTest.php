<?php
/**
 * Source-aware update detection regression tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Ensures GitHub updates are injected into cached WordPress update transients.
 */
final class WP_Store_Updater_Test extends TestCase {
	/**
	 * Reset source and transient state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']         = array();
		$GLOBALS['wp_store_test_transients']      = array();
		$GLOBALS['wp_store_test_site_transients'] = array();
		$GLOBALS['wp_store_test_update_checks']   = array(
			'clean_plugins' => 0,
			'clean_themes'  => 0,
			'plugins'       => 0,
			'themes'        => 0,
		);
		$GLOBALS['wp_store_test_filters']         = array();
		$GLOBALS['wp_store_test_release_calls']   = 0;
		$GLOBALS['wp_store_test_downloads']       = array();
		$GLOBALS['wp_store_test_plugins']         = array();
		$GLOBALS['wp_store_test_release']         = array(
			'tag_name' => 'v2.0.0',
			'html_url' => 'https://github.com/ExampleOrg/sample/releases/tag/v2.0.0',
		);
	}

	/**
	 * Register GitHub update filters on transient reads, not only transient writes.
	 *
	 * @return void
	 */
	public function test_update_filters_are_registered_for_cached_transients() {
		WP_Store_Updater::init();

		$registered = array_map(
			static function ( $filter ) {
				return array( $filter[0], $filter[1][1], $filter[2] );
			},
			$GLOBALS['wp_store_test_filters']
		);

		$this->assertContains( array( 'site_transient_update_plugins', 'cached_plugins', 100 ), $registered );
		$this->assertContains( array( 'site_transient_update_themes', 'cached_themes', 100 ), $registered );
	}

	/**
	 * A completed update invalidates and rebuilds both WordPress update transients.
	 *
	 * @return void
	 */
	public function test_refresh_after_update_rechecks_plugin_and_theme_updates() {
		$GLOBALS['wp_store_test_site_transients'] = array(
			'update_plugins' => (object) array( 'response' => array( 'old/old.php' => (object) array( 'new_version' => '2.0.0' ) ) ),
			'update_themes'  => (object) array( 'response' => array( 'old-theme' => array( 'new_version' => '2.0.0' ) ) ),
		);

		WP_Store_Updater::refresh_after_update();

		$this->assertSame( array(), get_site_transient( 'update_plugins' )->response );
		$this->assertSame( array(), get_site_transient( 'update_themes' )->response );
		$this->assertSame(
			array(
				'clean_plugins' => 1,
				'clean_themes'  => 1,
				'plugins'       => 1,
				'themes'        => 1,
			),
			$GLOBALS['wp_store_test_update_checks']
		);
	}

	/**
	 * Offer a GitHub Release update for WP Store itself without a manifest mapping.
	 *
	 * @return void
	 */
	public function test_wp_store_updates_itself_from_its_github_release() {
		$GLOBALS['wp_store_test_release'] = array(
			'tag_name' => 'v1.13.0',
			'html_url' => 'https://github.com/mariuszjarota/wp-store/releases/tag/v1.13.0',
			'assets'   => array(
				array(
					'name'                 => 'wp-store-1.13.0.zip',
					'browser_download_url' => 'https://github.com/mariuszjarota/wp-store/releases/download/v1.13.0/wp-store-1.13.0.zip',
				),
			),
		);
		$self_file                        = WP_Store_Updater::self_mapping()['plugin_file'];
		$this->assertSame( 'wp-store/wp-store.php', $self_file );
		$GLOBALS['wp_store_test_plugins'] = array(
			$self_file => array(
				'Name'    => 'WP Store',
				'Version' => '1.12.1',
			),
		);
		$other_offer                      = (object) array( 'new_version' => '2.0.0' );
		$transient                        = (object) array(
			'checked'  => array( $self_file => '1.12.1' ),
			'response' => array( 'other/other.php' => $other_offer ),
		);

		$result = WP_Store_Updater::plugins( $transient );

		$this->assertArrayHasKey( $self_file, $result->response );
		$this->assertSame( '1.13.0', $result->response[ $self_file ]->new_version );
		$this->assertSame( 'https://github.com/mariuszjarota/wp-store/releases/download/v1.13.0/wp-store-1.13.0.zip', $result->response[ $self_file ]->package );
		$this->assertTrue( $result->response[ $self_file ]->_wp_store_source );
		$this->assertSame( '__self', $result->response[ $self_file ]->_wp_store_source_id );
		$this->assertSame( $other_offer, $result->response['other/other.php'] );

		$GLOBALS['wp_store_test_site_transients']['update_plugins'] = $result;
		$download = WP_Store_Installer::pre_download(
			false,
			$result->response[ $self_file ]->package,
			null,
			array(
				'type'   => 'plugin',
				'plugin' => $self_file,
			)
		);
		$this->assertSame( '/tmp/wp-store-test-package.zip', $download );
		$this->assertSame( 'mariuszjarota', $GLOBALS['wp_store_test_downloads'][0]['source']['owner'] );
		$this->assertSame( 'wp-store.php', $GLOBALS['wp_store_test_downloads'][0]['expected_plugin_file'] );
		$this->assertSame( $result->response[ $self_file ]->package, $GLOBALS['wp_store_test_downloads'][0]['url'] );
	}

	/**
	 * A warmed self release is served from cache on transient reads without another request.
	 *
	 * @return void
	 */
	public function test_cached_transient_read_serves_the_warmed_self_update() {
		$GLOBALS['wp_store_test_plugins'] = array(
			'wp-store/wp-store.php' => array(
				'Name'    => 'WP Store',
				'Version' => '1.12.1',
			),
		);
		$GLOBALS['wp_store_test_release'] = array( 'tag_name' => 'v1.13.0' );
		WP_Store_Updater::refresh_all( true, 0 );
		$GLOBALS['wp_store_test_release_calls'] = 0;

		$result = WP_Store_Updater::cached_plugins(
			(object) array(
				'checked'  => array( 'wp-store/wp-store.php' => '1.12.1' ),
				'response' => array(),
			)
		);

		$this->assertSame( '1.13.0', $result->response['wp-store/wp-store.php']->new_version );
		$this->assertSame( 0, $GLOBALS['wp_store_test_release_calls'] );
	}

	/**
	 * A cached self offer disappears once the installed plugin header reaches that release.
	 *
	 * @return void
	 */
	public function test_cached_self_update_is_not_offered_after_installed_version_catches_up() {
		$GLOBALS['wp_store_test_plugins'] = array(
			'wp-store/wp-store.php' => array(
				'Name'    => 'WP Store',
				'Version' => '1.13.0',
			),
		);
		$GLOBALS['wp_store_test_release'] = array( 'tag_name' => 'v1.13.0' );
		WP_Store_Updater::refresh_all( true, 0 );

		$result = WP_Store_Updater::cached_plugins(
			(object) array(
				'checked'  => array( 'wp-store/wp-store.php' => '1.13.0' ),
				'response' => array(),
			)
		);

		$this->assertArrayNotHasKey( 'wp-store/wp-store.php', $result->response );
	}

	/**
	 * A self-update is not injected for a different or stale checked plugin basename.
	 *
	 * @return void
	 */
	public function test_self_update_requires_the_exact_wordpress_checked_basename() {
		$GLOBALS['wp_store_test_release'] = array( 'tag_name' => 'v1.13.0' );
		$result                           = WP_Store_Updater::plugins(
			(object) array(
				'checked'  => array( 'other/wp-store.php' => '1.12.1' ),
				'response' => array(),
			)
		);
		$this->assertArrayNotHasKey( 'other/wp-store.php', $result->response );
		$this->assertArrayNotHasKey( 'wp-store/wp-store.php', $result->response );
	}

	/**
	 * The watcher compares the self release with the version in the installed plugin header.
	 *
	 * @return void
	 */
	public function test_watcher_counts_self_update_from_installed_plugin_header() {
		$GLOBALS['wp_store_test_plugins'] = array(
			'wp-store/wp-store.php' => array(
				'Name'    => 'WP Store',
				'Version' => '1.12.1',
			),
		);
		$GLOBALS['wp_store_test_release'] = array( 'tag_name' => 'v1.13.0' );

		$result = WP_Store_Updater::refresh_all( true, 0 );

		$this->assertSame( 1, $result['checked'] );
		$this->assertSame( 1, $result['available'] );
	}

	/**
	 * The built-in self plugin never retains a WordPress.org update offer.
	 *
	 * @return void
	 */
	public function test_self_plugin_rejects_wordpress_org_update_offers() {
		$wordpress_offer = (object) array( 'new_version' => '99.0.0' );
		$transient       = (object) array(
			'response' => array( 'wp-store/wp-store.php' => $wordpress_offer ),
		);

		$result = WP_Store_Updater::guard_plugins( $transient );

		$this->assertArrayNotHasKey( 'wp-store/wp-store.php', $result->response );

		$github_offer = (object) array(
			'new_version'      => '1.13.0',
			'_wp_store_source' => true,
		);
		$transient    = (object) array(
			'response' => array( 'wp-store/wp-store.php' => $github_offer ),
		);
		$result       = WP_Store_Updater::guard_plugins( $transient );

		$this->assertSame( $github_offer, $result->response['wp-store/wp-store.php'] );

		$array_offer = array( 'new_version' => '99.0.0' );
		$result      = WP_Store_Updater::guard_plugins(
			(object) array( 'response' => array( 'wp-store/wp-store.php' => $array_offer ) )
		);
		$this->assertArrayNotHasKey( 'wp-store/wp-store.php', $result->response );
	}

	/**
	 * The self-update source remains available independently of configured publishers.
	 *
	 * @return void
	 */
	public function test_self_mapping_resolves_its_builtin_public_source() {
		$source = WP_Store_Updater::source_for( WP_Store_Updater::self_mapping() );

		$this->assertSame( '__self', $source['id'] );
		$this->assertSame( 'mariuszjarota', $source['owner'] );
		$this->assertSame( '', $source['token'] );
	}

	/**
	 * Never infer a plugin's installation origin from a matching GitHub slug.
	 * A WordPress.org update remains intact until an explicit GitHub install/pin
	 * writes an ownership mapping.
	 *
	 * @return void
	 */
	public function test_matching_github_slug_does_not_claim_wordpress_org_plugin() {
		$source                           = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_plugins'] = array(
			'sample/sample.php' => array( 'Version' => '1.0.0' ),
		);
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id' => $source['id'],
				'owner'     => 'ExampleOrg',
				'repo'      => 'sample',
				'full'      => 'ExampleOrg/sample',
				'type'      => 'plugin',
			),
		);
		$wordpress_offer = (object) array(
			'slug'        => 'sample',
			'plugin'      => 'sample/sample.php',
			'new_version' => '2.0.0',
			'package'     => 'https://downloads.wordpress.org/plugin/sample.2.0.0.zip',
		);
		$transient       = (object) array(
			'checked'  => array( 'sample/sample.php' => '1.0.0' ),
			'response' => array( 'sample/sample.php' => $wordpress_offer ),
		);

		$result = WP_Store_Updater::plugins( $transient );

		$this->assertNull( WP_Store_Manifest::by_file( 'sample/sample.php' ) );
		$this->assertSame( $wordpress_offer, $result->response['sample/sample.php'] );
	}

	/**
	 * Persist the original WordPress.org provider when the native installer completes.
	 *
	 * @return void
	 */
	public function test_wordpress_org_install_records_provider_and_repository() {
		$GLOBALS['wp_store_test_plugins'] = array(
			'sample/sample.php' => array( 'Version' => '1.2.3' ),
		);
		$upgrader                         = (object) array(
			'skin' => (object) array(
				'api' => (object) array(
					'slug'    => 'sample',
					'version' => '1.2.3',
				),
			),
		);

		WP_Store_Manifest::completed(
			$upgrader,
			array(
				'action' => 'install',
				'type'   => 'plugin',
			)
		);

		$mapping = WP_Store_Manifest::by_file( 'sample/sample.php' );
		$this->assertIsArray( $mapping );
		$this->assertSame( 'wordpress.org', $mapping['source_id'] );
		$this->assertSame( 'wordpress.org/sample', $mapping['repo_full_name'] );
		$this->assertSame( '1.2.3', $mapping['version'] );
	}

	/**
	 * Do not block the native WordPress.org update offer for a WordPress.org-owned plugin.
	 *
	 * @return void
	 */
	public function test_wordpress_org_manifest_keeps_wordpress_org_update_offer() {
		WP_Store_Manifest::put(
			array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress.org/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
			)
		);
		$offer     = (object) array(
			'plugin'      => 'sample/sample.php',
			'new_version' => '2.0.0',
			'package'     => 'https://downloads.wordpress.org/plugin/sample.2.0.0.zip',
		);
		$transient = (object) array( 'response' => array( 'sample/sample.php' => $offer ) );

		$result = WP_Store_Updater::guard_plugins( $transient );

		$this->assertSame( $offer, $result->response['sample/sample.php'] );
	}

	/**
	 * A pinned GitHub plugin replaces a conflicting WordPress.org offer and
	 * remains updateable even when its catalog source is disabled.
	 *
	 * @return void
	 */
	public function test_plugin_update_is_detected_from_cached_transient() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
			)
		);
		WP_Store_Sources::set_enabled( $source['id'], false );
		$wordpress_offer = (object) array(
			'slug'        => 'sample',
			'plugin'      => 'sample/sample.php',
			'new_version' => '9.9.9',
			'package'     => 'https://downloads.wordpress.org/plugin/sample.9.9.9.zip',
		);
		$transient       = (object) array(
			'checked'  => array( 'sample/sample.php' => '1.0.0' ),
			'response' => array( 'sample/sample.php' => $wordpress_offer ),
		);

		$result = WP_Store_Updater::plugins( $transient );

		$this->assertArrayHasKey( 'sample/sample.php', $result->response );
		$this->assertSame( '2.0.0', $result->response['sample/sample.php']->new_version );
		$this->assertSame( true, $result->response['sample/sample.php']->_wp_store_source );
		$this->assertSame( $source['id'], $result->response['sample/sample.php']->_wp_store_source_id );
		$this->assertSame( 'ExampleOrg/sample', $result->response['sample/sample.php']->_wp_store_repository );
		$this->assertSame( 'v2.0.0', $result->response['sample/sample.php']->_wp_store_release_tag );
	}

	/**
	 * Detect updates when a repository publishes SemVer tags but no GitHub Release.
	 *
	 * @return void
	 */
	public function test_plugin_update_accepts_tag_only_repository_version() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/tag-only-plugin',
				'type'           => 'plugin',
				'slug'           => 'tag-only-plugin',
				'plugin_file'    => 'tag-only-plugin/tag-only-plugin.php',
			)
		);
		$GLOBALS['wp_store_test_release'] = array(
			'tag_name' => 'v1.8.0',
			'html_url' => 'https://github.com/ExampleOrg/tag-only-plugin/releases/tag/v1.8.0',
			'assets'   => array(),
		);
		$transient                        = (object) array(
			'checked'  => array( 'tag-only-plugin/tag-only-plugin.php' => '1.2.0' ),
			'response' => array(),
		);

		$result = WP_Store_Updater::plugins( $transient );

		$this->assertArrayHasKey( 'tag-only-plugin/tag-only-plugin.php', $result->response );
		$this->assertSame( '1.8.0', $result->response['tag-only-plugin/tag-only-plugin.php']->new_version );
		$this->assertSame( 'https://api.github.com/repos/ExampleOrg/tag-only-plugin/zipball/v1.8.0', $result->response['tag-only-plugin/tag-only-plugin.php']->package );
	}

	/**
	 * Initialize a missing response collection before adding a mapped GitHub update.
	 *
	 * @return void
	 */
	public function test_plugin_update_initializes_missing_response_array() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
			)
		);
		$transient = (object) array(
			'checked' => array( 'sample/sample.php' => '1.0.0' ),
		);

		$result = WP_Store_Updater::plugins( $transient );

		$this->assertIsArray( $result->response );
		$this->assertArrayHasKey( 'sample/sample.php', $result->response );
	}

	/**
	 * Add a mapped GitHub theme to a transient that WordPress already cached.
	 *
	 * @return void
	 */
	public function test_theme_update_is_detected_from_cached_transient() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample-theme',
				'type'           => 'theme',
				'slug'           => 'sample-theme',
				'stylesheet'     => 'sample-theme',
			)
		);
		$transient = (object) array(
			'checked'  => array( 'sample-theme' => '1.0.0' ),
			'response' => array(),
		);

		$result = WP_Store_Updater::themes( $transient );

		$this->assertArrayHasKey( 'sample-theme', $result->response );
		$this->assertSame( '2.0.0', $result->response['sample-theme']['new_version'] );
		$this->assertSame( true, $result->response['sample-theme']['_wp_store_source'] );
		$this->assertSame( $source['id'], $result->response['sample-theme']['_wp_store_source_id'] );
		$this->assertSame( 'ExampleOrg/sample-theme', $result->response['sample-theme']['_wp_store_repository'] );
		$this->assertSame( 'v2.0.0', $result->response['sample-theme']['_wp_store_release_tag'] );
	}


	/**
	 * Changing a theme's assigned source invalidates the cached WordPress Core theme offers only.
	 *
	 * @return void
	 */
	public function test_theme_source_assignment_invalidates_core_theme_update_cache() {
		$GLOBALS['wp_store_test_site_transients']['update_themes']  = (object) array( 'response' => array( 'sample-theme' => array( 'new_version' => '2.0.0' ) ) );
		$GLOBALS['wp_store_test_site_transients']['update_plugins'] = (object) array( 'response' => array( 'sample-plugin' => array( 'new_version' => '2.0.0' ) ) );

		WP_Store_Updater::invalidate_theme_update_cache();

		$this->assertFalse( get_site_transient( 'update_themes' ) );
		$this->assertNotFalse( get_site_transient( 'update_plugins' ) );
	}

	/**
	 * Preserve native WordPress.org theme updates for explicitly WordPress.org-owned themes.
	 *
	 * @return void
	 */
	public function test_wordpress_org_theme_keeps_native_update_offer() {
		WP_Store_Manifest::put(
			array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress.org/sample-theme',
				'type'           => 'theme',
				'slug'           => 'sample-theme',
				'stylesheet'     => 'sample-theme',
			)
		);
		$transient = (object) array(
			'response' => array( 'sample-theme' => array( 'new_version' => '2.0.0' ) ),
		);
		$result    = WP_Store_Updater::guard_themes( $transient );
		$this->assertArrayHasKey( 'sample-theme', $result->response );
		$this->assertSame( '2.0.0', $result->response['sample-theme']['new_version'] );
	}

	/**
	 * A GitHub-owned theme cannot be replaced by a WordPress.org update offer.
	 *
	 * @return void
	 */
	public function test_github_owned_theme_suppresses_wordpress_org_update_offer() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample-theme',
				'type'           => 'theme',
				'slug'           => 'sample-theme',
				'stylesheet'     => 'sample-theme',
			)
		);
		$transient = (object) array(
			'response' => array( 'sample-theme' => array( 'new_version' => '2.0.0' ) ),
		);
		$result    = WP_Store_Updater::guard_themes( $transient );
		$this->assertArrayNotHasKey( 'sample-theme', $result->response );
	}

	/**
	 * Keep a previously discovered update visible during a temporary GitHub outage.
	 *
	 * @return void
	 */
	public function test_cached_plugin_update_survives_temporary_github_failure() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
			)
		);
		$transient = (object) array(
			'checked'  => array( 'sample/sample.php' => '1.0.0' ),
			'response' => array(),
		);

		$first = WP_Store_Updater::plugins( $transient );
		$this->assertArrayHasKey( 'sample/sample.php', $first->response );

		$cache_key = 'wps_update_offer_' . md5( $source['id'] . '|exampleorg/sample|sample|plugin' );
		unset( $GLOBALS['wp_store_test_transients'][ $cache_key ] );
		$GLOBALS['wp_store_test_release'] = new WP_Error( 'github_unavailable', 'GitHub temporarily unavailable.' );

		$retry = WP_Store_Updater::plugins(
			(object) array(
				'checked'  => array( 'sample/sample.php' => '1.0.0' ),
				'response' => array(),
			)
		);

		$this->assertArrayHasKey( 'sample/sample.php', $retry->response );
		$this->assertSame( '2.0.0', $retry->response['sample/sample.php']->new_version );
	}

	/**
	 * Remove both fresh and stale offer caches after a package is confirmed missing.
	 *
	 * @return void
	 */
	public function test_invalidate_offer_clears_fresh_and_stale_package_references() {
		$mapping   = array(
			'source_id'      => 'source-123',
			'repo_full_name' => 'ExampleOrg/sample',
			'type'           => 'plugin',
			'slug'           => 'sample',
		);
		$cache_key = 'wps_update_offer_' . md5( 'source-123|exampleorg/sample|sample|plugin' );
		set_transient( $cache_key, array( 'package' => 'https://github.com/ExampleOrg/sample/archive/refs/tags/v2.0.0.zip' ), 300 );
		set_transient( $cache_key . '_stale', array( 'package' => 'https://github.com/ExampleOrg/sample/archive/refs/tags/v2.0.0.zip' ), 600 );

		WP_Store_Updater::invalidate_offer( $mapping );

		$this->assertFalse( get_transient( $cache_key ) );
		$this->assertFalse( get_transient( $cache_key . '_stale' ) );
	}

	/**
	 * Reuse the cached release offer instead of changing results between transient reads.
	 *
	 * @return void
	 */
	public function test_plugin_update_offer_is_cached_between_transient_reads() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
			)
		);
		$first = WP_Store_Updater::plugins(
			(object) array(
				'checked'  => array( 'sample/sample.php' => '1.0.0' ),
				'response' => array(),
			)
		);
		$this->assertSame( '2.0.0', $first->response['sample/sample.php']->new_version );

		$GLOBALS['wp_store_test_release'] = array(
			'tag_name' => 'v3.0.0',
			'html_url' => 'https://github.com/ExampleOrg/sample/releases/tag/v3.0.0',
		);
		$second                           = WP_Store_Updater::plugins(
			(object) array(
				'checked'  => array( 'sample/sample.php' => '1.0.0' ),
				'response' => array(),
			)
		);

		$this->assertSame( '2.0.0', $second->response['sample/sample.php']->new_version );
	}

	/**
	 * Reading a cached transient must never wait for GitHub.
	 *
	 * @return void
	 */
	public function test_cached_transient_read_does_not_contact_github() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
			)
		);
		$transient = (object) array(
			'checked'  => array( 'sample/sample.php' => '1.0.0' ),
			'response' => array(),
		);

		$result = WP_Store_Updater::cached_plugins( $transient );

		$this->assertSame( 0, $GLOBALS['wp_store_test_release_calls'] );
		$this->assertArrayNotHasKey( 'sample/sample.php', $result->response );
	}

	/**
	 * Serve a warmed offer on read and keep an existing offer while the cache is cold.
	 *
	 * @return void
	 */
	public function test_cached_transient_read_serves_warmed_offer() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
			)
		);
		WP_Store_Updater::refresh_all();
		$GLOBALS['wp_store_test_release_calls'] = 0;

		$result = WP_Store_Updater::cached_plugins(
			(object) array(
				'checked'  => array( 'sample/sample.php' => '1.0.0' ),
				'response' => array(),
			)
		);

		$this->assertSame( 0, $GLOBALS['wp_store_test_release_calls'] );
		$this->assertSame( '2.0.0', $result->response['sample/sample.php']->new_version );

		$existing = (object) array( 'new_version' => '9.9.9' );
		$kept     = WP_Store_Updater::cached_plugins(
			(object) array(
				'checked'  => array( 'other/other.php' => '1.0.0' ),
				'response' => array( 'other/other.php' => $existing ),
			)
		);
		$this->assertSame( $existing, $kept->response['other/other.php'] );
	}

	/**
	 * The watcher checks WP Store itself and every GitHub-managed resource.
	 *
	 * @return void
	 */
	public function test_watcher_revalidates_self_and_mapped_resources() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
				'version'        => '1.0.0',
			)
		);
		WP_Store_Manifest::put(
			array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress/hello',
				'type'           => 'plugin',
				'slug'           => 'hello',
				'plugin_file'    => 'hello/hello.php',
			)
		);

		$result = WP_Store_Updater::refresh_all();

		$this->assertSame( 2, $result['checked'] );
		$this->assertSame( 1, $result['available'] );
		$this->assertSame( 2, $GLOBALS['wp_store_test_release_calls'] );
	}

	/**
	 * A successful upgrade refresh cannot leave a self update offer after the header changes.
	 *
	 * @return void
	 */
	public function test_refresh_after_update_rechecks_the_current_self_plugin_version() {
		$GLOBALS['wp_store_test_plugins'] = array(
			'wp-store/wp-store.php' => array(
				'Name'    => 'WP Store',
				'Version' => '1.13.0',
			),
		);
		$GLOBALS['wp_store_test_release'] = array( 'tag_name' => 'v1.13.0' );
		WP_Store_Updater::refresh_after_update();

		$result = WP_Store_Updater::plugins(
			(object) array(
				'checked'  => array( 'wp-store/wp-store.php' => '1.13.0' ),
				'response' => array(),
			)
		);

		$this->assertArrayNotHasKey( 'wp-store/wp-store.php', $result->response );
		$this->assertSame( 1, $GLOBALS['wp_store_test_update_checks']['plugins'] );
	}

	/**
	 * A release asset is preferred for public repositories; private ones use the authenticated archive.
	 *
	 * @return void
	 */
	public function test_package_prefers_release_asset_for_public_repositories_only() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
			)
		);
		$asset                            = array(
			'name'                 => 'sample-2.0.0.zip',
			'browser_download_url' => 'https://github.com/ExampleOrg/sample/releases/download/v2.0.0/sample-2.0.0.zip',
		);
		$GLOBALS['wp_store_test_release'] = array(
			'tag_name' => 'v2.0.0',
			'html_url' => 'https://github.com/ExampleOrg/sample/releases/tag/v2.0.0',
			'assets'   => array( $asset ),
		);
		$transient                        = (object) array(
			'checked'  => array( 'sample/sample.php' => '1.0.0' ),
			'response' => array(),
		);
		$public                           = WP_Store_Updater::plugins( $transient );
		$this->assertSame( $asset['browser_download_url'], $public->response['sample/sample.php']->package );

		$GLOBALS['wp_store_test_transients']         = array();
		$GLOBALS['wp_store_test_release']['private'] = true;
		$private                                     = WP_Store_Updater::plugins(
			(object) array(
				'checked'  => array( 'sample/sample.php' => '1.0.0' ),
				'response' => array(),
			)
		);
		$this->assertSame( 'https://api.github.com/repos/ExampleOrg/sample/zipball/v2.0.0', $private->response['sample/sample.php']->package );
	}

	/**
	 * Background checks default to every 15 minutes and honour the setting.
	 *
	 * @return void
	 */
	public function test_background_interval_defaults_and_validates_setting() {
		$this->assertTrue( WP_Store_Updater::background_enabled() );
		$this->assertSame( 900, WP_Store_Updater::interval() );
		update_option( 'wp_store_settings', array( 'check_interval' => 30 ) );
		$this->assertSame( 1800, WP_Store_Updater::interval() );
		update_option( 'wp_store_settings', array( 'check_interval' => 1 ) );
		$this->assertSame( 900, WP_Store_Updater::interval() );
		update_option( 'wp_store_settings', array( 'background_checks' => false ) );
		$this->assertFalse( WP_Store_Updater::background_enabled() );
	}

	/**
	 * A plugin marked as the administrator's own never gets a WordPress.org offer.
	 */
	public function test_blocked_plugin_never_receives_a_wordpress_org_offer() {
		WP_Store_Updater::set_blocked( 'wp-smtp/wp-smtp.php', true );
		$transient           = new stdClass();
		$transient->response = array(
			'wp-smtp/wp-smtp.php' => (object) array( 'new_version' => '3.0.0' ),
			'other/other.php'     => (object) array( 'new_version' => '2.0.0' ),
		);
		$result              = WP_Store_Updater::guard_plugins( $transient );
		$this->assertArrayNotHasKey( 'wp-smtp/wp-smtp.php', $result->response );
		$this->assertArrayHasKey( 'other/other.php', $result->response );

		WP_Store_Updater::set_blocked( 'wp-smtp/wp-smtp.php', false );
		$this->assertSame( array(), WP_Store_Updater::blocked() );
	}
	/**
	 * A manifest created from an explicit repository assignment remains the
	 * authoritative provider even when both repository slug and entry filename differ.
	 *
	 * @return void
	 */
	public function test_assigned_plugin_uses_repository_slug_and_discovered_entry_for_updates() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'              => $source['id'],
				'repo_full_name'         => 'ExampleOrg/security-suite',
				'type'                   => 'plugin',
				'slug'                   => 'security-suite',
				'plugin_file'            => 'wp-security/wp-security.php',
				'repository_plugin_file' => 'repo-main.php',
			)
		);
		$wordpress_offer = (object) array(
			'slug'        => 'wp-security',
			'plugin'      => 'wp-security/wp-security.php',
			'new_version' => '9.9.9',
			'package'     => 'https://downloads.wordpress.org/plugin/wp-security.9.9.9.zip',
		);
		$transient       = (object) array(
			'checked'  => array( 'wp-security/wp-security.php' => '1.5.14' ),
			'response' => array( 'wp-security/wp-security.php' => $wordpress_offer ),
		);

		$result = WP_Store_Updater::plugins( $transient );

		$this->assertArrayHasKey( 'wp-security/wp-security.php', $result->response );
		$this->assertSame( '2.0.0', $result->response['wp-security/wp-security.php']->new_version );
		$this->assertSame( 'security-suite', $result->response['wp-security/wp-security.php']->slug );
		$this->assertSame( 'ExampleOrg/security-suite', $result->response['wp-security/wp-security.php']->_wp_store_repository );
		$this->assertSame( true, $result->response['wp-security/wp-security.php']->_wp_store_source );
		$this->assertSame( 'repo-main.php', WP_Store_Manifest::by_file( 'wp-security/wp-security.php' )['repository_plugin_file'] );
	}
	/**
	 * Keep native WordPress.org plugin offers when an explicit WordPress.org mapping exists.
	 *
	 * @return void
	 */
	public function test_wordpress_org_plugin_mapping_preserves_native_update_offer() {
		WP_Store_Manifest::put(
			array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress.org/site-kit',
				'type'           => 'plugin',
				'slug'           => 'site-kit',
				'plugin_file'    => 'site-kit/google-site-kit.php',
			)
		);
		$offer     = (object) array(
			'slug'        => 'site-kit',
			'plugin'      => 'site-kit/google-site-kit.php',
			'new_version' => '2.0.0',
			'package'     => 'https://downloads.wordpress.org/plugin/site-kit.2.0.0.zip',
		);
		$transient = (object) array(
			'checked'  => array( 'site-kit/google-site-kit.php' => '1.0.0' ),
			'response' => array( 'site-kit/google-site-kit.php' => $offer ),
		);
		$result    = WP_Store_Updater::plugins( $transient );
		$this->assertSame( $offer, $result->response['site-kit/google-site-kit.php'] );
	}

	/**
	 * Keep native WordPress.org theme offers when an explicit WordPress.org mapping exists.
	 *
	 * @return void
	 */
	public function test_wordpress_org_theme_mapping_preserves_native_update_offer() {
		WP_Store_Manifest::put(
			array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress.org/twentytwentyfive',
				'type'           => 'theme',
				'slug'           => 'twentytwentyfive',
				'stylesheet'     => 'twentytwentyfive',
			)
		);
		$offer     = array(
			'theme'       => 'twentytwentyfive',
			'new_version' => '2.0.0',
			'package'     => 'https://downloads.wordpress.org/theme/twentytwentyfive.2.0.0.zip',
		);
		$transient = (object) array(
			'checked'  => array( 'twentytwentyfive' => '1.0.0' ),
			'response' => array( 'twentytwentyfive' => $offer ),
		);
		$result    = WP_Store_Updater::themes( $transient );
		$this->assertSame( $offer, $result->response['twentytwentyfive'] );
	}
}
