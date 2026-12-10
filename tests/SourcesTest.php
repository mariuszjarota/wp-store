<?php
/**
 * GitHub source registry unit tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests source and repository deduplication.
 */
final class WP_Store_Sources_Test extends TestCase {
	/**
	 * Reset option and transient state before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']         = array();
		$GLOBALS['wp_store_test_transients']      = array();
		$GLOBALS['wp_store_test_github_response'] = null;
	}
	/**
	 * Serve the last known-good repository list when GitHub is rate-limited.
	 *
	 * @return void
	 */
	public function test_repository_list_uses_stale_cache_when_api_fails() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$cached = array(
			array(
				'name'     => 'sample-plugin',
				'html_url' => 'https://github.com/ExampleOrg/sample-plugin',
			),
		);
		$GLOBALS['wp_store_test_transients'][ 'wps_repos_' . md5( $source['id'] ) . '_stale' ] = $cached;
		$GLOBALS['wp_store_test_github_response'] = new WP_Error( 'wp_store_github_rate_limit', 'rate limited' );

		$this->assertSame( $cached, WP_Store_Sources::repos( $source['id'], true ) );
	}

	/**
	 * Serve the normalized catalog from local cache without rebuilding it.
	 *
	 * @return void
	 */
	public function test_catalog_reads_cached_repositories_without_github_refresh() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$cached = array(
			array(
				'source_id'   => $source['id'],
				'priority'    => 100,
				'owner'       => 'ExampleOrg',
				'repo'        => 'cached-plugin',
				'full'        => 'ExampleOrg/cached-plugin',
				'private'     => false,
				'description' => 'Cached description',
				'url'         => 'https://github.com/ExampleOrg/cached-plugin',
				'type'        => 'plugin',
				'version'     => '1.2.3',
				'image'       => '',
				'tags'        => array(),
			),
		);
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = $cached;

		$this->assertSame( $cached, WP_Store_Sources::all_repos( 'plugin' ) );
		$this->assertSame( array(), WP_Store_Sources::all_repos( 'theme' ) );
	}

	/**
	 * Request an initial sync only when an enabled source has no current or stale catalog.
	 *
	 * @return void
	 */
	public function test_initial_catalog_sync_is_required_only_without_cached_catalog() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$this->assertTrue( WP_Store_Sources::needs_initial_catalog_sync() );

		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) . '_stale' ] = array();
		$this->assertFalse( WP_Store_Sources::needs_initial_catalog_sync() );
	}

	/**
	 * Use an explicit manifest as the authoritative resource type.
	 *
	 * @return void
	 */
	public function test_repository_manifest_classifies_theme_and_plugin() {
		$this->assertSame( 'theme', WP_Store_Sources::classify_repository( array(), array(), array( 'type' => 'theme' ) ) );
		$this->assertSame( 'plugin', WP_Store_Sources::classify_repository( array(), array(), array( 'type' => 'plugin' ) ) );
	}

	/**
	 * Recognize WordPress repository topics and theme headers.
	 *
	 * @return void
	 */
	public function test_repository_topics_and_theme_header_classify_resources() {
		$this->assertSame( 'theme', WP_Store_Sources::classify_repository( array( 'topics' => array( 'wordpress-theme' ) ) ) );
		$this->assertSame( 'plugin', WP_Store_Sources::classify_repository( array( 'topics' => array( 'wordpress-plugin' ) ) ) );
		$this->assertSame( 'theme', WP_Store_Sources::classify_repository( array(), array(), array(), "/*\nTheme Name: Example Theme\n*/" ) );
	}

	/**
	 * Detect a WordPress plugin header and prefer it over theme heuristics.
	 *
	 * @return void
	 */
	public function test_repository_plugin_header_classifies_plugin() {
		$this->assertSame( 'plugin', WP_Store_Sources::classify_repository( array(), array(), array(), "/*\nTheme Name: Conflicting Theme\n*/", "<?php\n/*\nPlugin Name: Example Plugin\n*/" ) );
	}

	/**
	 * Ambiguous GitHub repositories must never appear in the Themes view.
	 *
	 * @return void
	 */
	public function test_ambiguous_repository_defaults_to_plugin() {
		$this->assertSame( 'plugin', WP_Store_Sources::classify_repository( array( 'name' => 'wp-store' ) ) );
	}

	/**
	 * Reuse the same source key for repeated public/private source registration.
	 *
	 * @return void
	 */
	public function test_owner_source_is_deduplicated() {
		$first  = WP_Store_Sources::add( 'ExampleOrg' );
		$second = WP_Store_Sources::add( 'exampleorg' );
		$this->assertSame( 'github-exampleorg', $first['id'] );
		$this->assertSame( $first['id'], $second['id'] );
		$this->assertCount( 1, WP_Store_Sources::all() );
	}

	/**
	 * Give the primary owner the default highest priority and WordPress.org last.
	 *
	 * @return void
	 */
	public function test_default_source_priorities_and_ordering() {
		$primary = WP_Store_Sources::add( 'mariuszjarota' );
		$other   = WP_Store_Sources::add( 'ExampleOrg' );
		$this->assertSame( 10, WP_Store_Sources::priority( $primary['id'] ) );
		$this->assertSame( 100, WP_Store_Sources::priority( $other['id'] ) );
		$this->assertSame( 9999, WP_Store_Sources::priority( 'wordpress.org' ) );
		$this->assertSame( $primary['id'], array_key_first( WP_Store_Sources::ordered() ) );
	}

	/**
	 * Persist administrator-selected source priorities.
	 *
	 * @return void
	 */
	public function test_source_priorities_can_be_updated() {
		$primary = WP_Store_Sources::add( 'mariuszjarota' );
		$other   = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Sources::update_priorities(
			array(
				$primary['id'] => 250,
				$other['id']   => 5,
			)
		);
		$this->assertSame( 250, WP_Store_Sources::priority( $primary['id'] ) );
		$this->assertSame( 5, WP_Store_Sources::priority( $other['id'] ) );
		$this->assertSame( $other['id'], array_key_first( WP_Store_Sources::ordered() ) );
	}


	/**
	 * Deduplicate by stable source key, owner/repository and resource type.
	 *
	 * @return void
	 */
	public function test_repository_mapping_is_deduplicated_per_type() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$plugin = WP_Store_Sources::add_repo( $source['id'], 'ExampleOrg/PrivateRepo', 'plugin' );
		$again  = WP_Store_Sources::add_repo( $source['id'], 'exampleorg/privaterepo', 'plugin' );
		$theme  = WP_Store_Sources::add_repo( $source['id'], 'ExampleOrg/PrivateRepo', 'theme' );
		$this->assertSame( $plugin['key'], $again['key'] );
		$this->assertNotSame( $plugin['key'], $theme['key'] );
		$this->assertCount( 2, WP_Store_Sources::get( $source['id'] )['repos'] );
	}
}
