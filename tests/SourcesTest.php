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
		$GLOBALS['wp_store_test_options']             = array();
		$GLOBALS['wp_store_test_transients']          = array();
		$GLOBALS['wp_store_test_github_response']     = null;
		$GLOBALS['wp_store_test_plugins']             = array();
		$GLOBALS['wp_store_test_option_updates']      = array();
		$GLOBALS['wp_store_test_fail_option_updates'] = array();
		$GLOBALS['wp_store_test_api_response']        = false;
		$GLOBALS['wp_store_test_site_transients']     = array();
	}
	/**
	 * Resolve an installed plugin only through its exact canonical WordPress.org slug.
	 *
	 * @return void
	 */
	public function test_wordpress_org_plugin_candidate_uses_exact_directory_slug() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'google-site-kit',
			'name' => 'Site Kit by Google',
		);
		$candidate                             = WP_Store_Sources::wordpress_org_plugin_candidate(
			'google-site-kit/google-site-kit.php',
			array( 'Name' => 'Site Kit by Google' ),
			true
		);
		$this->assertIsArray( $candidate );
		$this->assertSame( 'wordpress.org', $candidate['source_id'] );
		$this->assertSame( 'wordpress.org/google-site-kit', $candidate['repo_full_name'] );
		$this->assertSame( 'google-site-kit', $candidate['slug'] );
		$this->assertSame( 'google-site-kit', $GLOBALS['wp_store_test_api_args']['slug'] );
	}



	/**
	 * Detect an official plugin from WordPress Core's exact no-update transient entry.
	 *
	 * @return void
	 */
	public function test_wordpress_org_plugin_candidate_detects_core_update_transient_slug() {
		$GLOBALS['wp_store_test_site_transients']['update_plugins'] = (object) array(
			'response'  => array(),
			'no_update' => array(
				'google-site-kit/google-site-kit.php' => (object) array( 'slug' => 'google-site-kit' ),
			),
		);
		$candidate = WP_Store_Sources::wordpress_org_plugin_candidate(
			'google-site-kit/google-site-kit.php',
			array( 'Name' => 'Site Kit by Google' )
		);
		$this->assertIsArray( $candidate );
		$this->assertSame( 'wordpress.org/google-site-kit', $candidate['repo_full_name'] );
		$this->assertSame( 'wordpress.org/google-site-kit', $candidate['full'] );
	}

	/**
	 * Resolve Yoast SEO through its canonical WordPress.org directory slug.
	 *
	 * @return void
	 */
	public function test_wordpress_org_yoast_candidate_uses_canonical_slug() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'wordpress-seo',
			'name' => 'Yoast SEO',
		);
		$candidate                             = WP_Store_Sources::wordpress_org_plugin_candidate(
			'wordpress-seo/wp-seo.php',
			array( 'Name' => 'Yoast SEO' ),
			true
		);
		$this->assertIsArray( $candidate );
		$this->assertSame( 'wordpress.org/wordpress-seo', $candidate['repo_full_name'] );
		$this->assertSame( 'wordpress-seo', $candidate['slug'] );
	}


	/**
	 * Allow a manually supplied WordPress.org slug when the installed folder differs.
	 *
	 * @return void
	 */
	public function test_wordpress_org_plugin_candidate_verifies_manual_slug() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'wordpress-seo',
			'name' => 'Yoast SEO',
		);
		$candidate                             = WP_Store_Sources::wordpress_org_plugin_candidate(
			'custom-folder/custom-plugin.php',
			array( 'Name' => 'Custom Plugin' ),
			true,
			'wordpress-seo'
		);
		$this->assertIsArray( $candidate );
		$this->assertSame( 'wordpress.org/wordpress-seo', $candidate['repo_full_name'] );
		$this->assertSame( 'wordpress-seo', $candidate['slug'] );
	}

	/**
	 * Reject WordPress.org API responses that do not identify the exact installed slug.
	 *
	 * @return void
	 */
	public function test_wordpress_org_plugin_candidate_rejects_slug_mismatch_and_api_errors() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'different-plugin',
			'name' => 'Different Plugin',
		);
		$this->assertFalse(
			WP_Store_Sources::wordpress_org_plugin_candidate( 'google-site-kit/google-site-kit.php', array( 'Name' => 'Site Kit by Google' ), true )
		);
		$this->assertFalse(
			WP_Store_Sources::wordpress_org_plugin_candidate( 'custom-folder/custom-plugin.php', array( 'Name' => 'Custom Plugin' ), true, '../invalid slug' )
		);
		$GLOBALS['wp_store_test_api_response'] = new WP_Error( 'directory_unavailable', 'unavailable' );
		$this->assertInstanceOf(
			WP_Error::class,
			WP_Store_Sources::wordpress_org_plugin_candidate( 'google-site-kit/google-site-kit.php', array( 'Name' => 'Site Kit by Google' ), true )
		);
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
				'source_id'       => $source['id'],
				'owner'           => 'ExampleOrg',
				'repo'            => 'cached-plugin',
				'full'            => 'ExampleOrg/cached-plugin',
				'private'         => false,
				'description'     => 'Cached description',
				'url'             => 'https://github.com/ExampleOrg/cached-plugin',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'plugin_file'     => 'cached-plugin.php',
				'label'           => 'Cached Plugin',
				'version'         => '1.2.3',
				'image'           => '',
				'tags'            => array(),
			),
		);
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = $cached;

		$this->assertSame( $cached, WP_Store_Sources::all_repos( 'plugin' ) );
		$this->assertSame( array(), WP_Store_Sources::all_repos( 'theme' ) );

		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) . '_stale' ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'stale-generic',
				'full'            => 'ExampleOrg/stale-generic',
				'type'            => 'plugin',
				'label'           => 'Stale generic',
				'plugin_file'     => '',
				'metadata_schema' => 4,
			),
		);
		unset( $GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] );
		$this->assertSame( array(), WP_Store_Sources::all_repos( 'plugin' ) );
	}

	/**
	 * Cached catalogs without a successful refresh marker must be synchronized.
	 *
	 * @return void
	 */
	public function test_catalog_without_refresh_marker_needs_sync() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$key    = 'wps_catalog_' . md5( $source['id'] );
		$GLOBALS['wp_store_test_transients'][ $key ] = array(
			array(
				'source_id' => $source['id'],
				'repo'      => 'sample-plugin',
				'type'      => 'plugin',
			),
		);

		$this->assertTrue( WP_Store_Sources::needs_catalog_sync() );
	}

	/**
	 * Catalogs refreshed within twelve hours do not need another synchronization.
	 *
	 * @return void
	 */
	public function test_recent_catalog_does_not_need_sync() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$key    = 'wps_catalog_' . md5( $source['id'] );
		$GLOBALS['wp_store_test_transients'][ $key ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'sample-plugin',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
			),
		);
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_refreshed_' . md5( $source['id'] ) ] = time();

		$this->assertFalse( WP_Store_Sources::needs_catalog_sync() );
	}

	/**
	 * Catalogs created before the current validation schema are rebuilt immediately.
	 *
	 * @return void
	 */
	public function test_old_catalog_schema_needs_sync_even_when_recent() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$key    = 'wps_catalog_' . md5( $source['id'] );
		$GLOBALS['wp_store_test_transients'][ $key ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'stale-plugin',
				'type'            => 'plugin',
				'metadata_schema' => 4,
			),
		);
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_refreshed_' . md5( $source['id'] ) ] = time();

		$this->assertTrue( WP_Store_Sources::needs_catalog_sync() );
	}

	/**
	 * Catalogs older than twelve hours need synchronization even when their cache exists.
	 *
	 * @return void
	 */
	public function test_expired_catalog_needs_sync() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$key    = 'wps_catalog_' . md5( $source['id'] );
		$GLOBALS['wp_store_test_transients'][ $key ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'sample-plugin',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
			),
		);
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_refreshed_' . md5( $source['id'] ) ] = time() - 12 * HOUR_IN_SECONDS - 1;

		$this->assertTrue( WP_Store_Sources::needs_catalog_sync() );
	}

	/**
	 * Report refresh failures even when a last-known catalog can still be displayed.
	 *
	 * @return void
	 */
	public function test_catalog_refresh_reports_api_failure_when_stale_cache_exists() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$key    = 'wps_catalog_' . md5( $source['id'] );
		$GLOBALS['wp_store_test_transients'][ $key . '_stale' ] = array(
			array(
				'source_id' => $source['id'],
				'repo'      => 'sample-plugin',
				'type'      => 'plugin',
			),
		);
		$GLOBALS['wp_store_test_github_response']               = new WP_Error( 'wp_store_github_rate_limit', 'rate limited' );

		$result = WP_Store_Sources::refresh_catalogs();

		$this->assertFalse( $result['done'] );
		$this->assertSame( 'rate limited', $result['error'] );
	}

	/**
	 * Revalidate a repository version and update both current and stale catalog caches.
	 *
	 * @return void
	 */
	public function test_repository_version_revalidation_updates_catalog_cache() {
		$source  = WP_Store_Sources::add( 'ExampleOrg' );
		$catalog = array(
			array(
				'full'    => 'ExampleOrg/sample-plugin',
				'version' => '1.5.13',
			),
		);
		$key     = 'wps_catalog_' . md5( $source['id'] );
		$GLOBALS['wp_store_test_transients'][ $key ]            = $catalog;
		$GLOBALS['wp_store_test_transients'][ $key . '_stale' ] = $catalog;
		$GLOBALS['wp_store_test_release']                       = array( 'tag_name' => 'v1.5.14' );

		$this->assertSame( '1.5.14', WP_Store_Sources::refresh_repository_version( $source['id'], 'ExampleOrg/sample-plugin', true ) );
		$this->assertTrue( $GLOBALS['wp_store_test_latest_version_force'] );
		$this->assertSame( '1.5.14', $GLOBALS['wp_store_test_transients'][ $key ][0]['version'] );
		$this->assertSame( '1.5.14', $GLOBALS['wp_store_test_transients'][ $key . '_stale' ][0]['version'] );
	}

	/**
	 * A forced refresh must not overwrite a higher stable version already in the catalog.
	 *
	 * @return void
	 */
	public function test_repository_version_revalidation_never_regresses_catalog_version() {
		$source  = WP_Store_Sources::add( 'ExampleOrg' );
		$catalog = array(
			array(
				'full'    => 'ExampleOrg/sample-plugin',
				'version' => '1.5.14',
			),
		);
		$key     = 'wps_catalog_' . md5( $source['id'] );
		$GLOBALS['wp_store_test_transients'][ $key ]            = $catalog;
		$GLOBALS['wp_store_test_transients'][ $key . '_stale' ] = array(
			array(
				'full'    => 'ExampleOrg/sample-plugin',
				'version' => '1.5.13',
			),
		);
		$GLOBALS['wp_store_test_release']                       = array( 'tag_name' => 'v1.5.13' );

		$this->assertSame( '1.5.14', WP_Store_Sources::refresh_repository_version( $source['id'], 'ExampleOrg/sample-plugin', true ) );
		$this->assertSame( '1.5.14', $GLOBALS['wp_store_test_transients'][ $key ][0]['version'] );
		$this->assertSame( '1.5.14', $GLOBALS['wp_store_test_transients'][ $key . '_stale' ][0]['version'] );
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
	 * Theme discovery matches canonical Text Domain even when repository slug differs.
	 *
	 * @return void
	 */
	public function test_theme_candidates_match_canonical_text_domain_and_exact_name() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'type'            => 'theme',
				'repo'            => 'theme-source',
				'full'            => 'ExampleOrg/theme-source',
				'label'           => 'Example Theme',
				'author'          => 'Example Author',
				'text_domain'     => 'installed-theme',
			),
			array(
				'source_id'       => $source['id'],
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'type'            => 'theme',
				'repo'            => 'theme-source-fork',
				'full'            => 'ExampleOrg/theme-source-fork',
				'label'           => 'Example Theme',
				'author'          => 'Different Author',
				'text_domain'     => 'installed-theme',
			),
		);
		$candidates = WP_Store_Sources::theme_candidates(
			'installed-theme',
			array(
				'Name'       => 'Example Theme',
				'Author'     => 'Different Author',
				'TextDomain' => 'installed-theme',
			)
		);
		$this->assertCount( 2, $candidates );
		$this->assertSame( 'ExampleOrg/theme-source', $candidates[0]['full'] );
		$this->assertSame( 'ExampleOrg/theme-source-fork', $candidates[1]['full'] );
	}

	/**
	 * Theme discovery rejects name-only matches and plugin catalog entries.
	 *
	 * @return void
	 */
	public function test_theme_candidates_reject_name_only_and_wrong_resource_types() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'type'            => 'theme',
				'repo'            => 'unrelated',
				'full'            => 'ExampleOrg/unrelated',
				'label'           => 'Example Theme',
				'author'          => 'Someone Else',
				'text_domain'     => 'unrelated',
			),
			array(
				'source_id'       => $source['id'],
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'type'            => 'plugin',
				'repo'            => 'installed-theme',
				'full'            => 'ExampleOrg/installed-theme',
				'label'           => 'Example Theme',
				'author'          => 'Example Author',
			),
		);
		$this->assertSame(
			array(),
			WP_Store_Sources::theme_candidates(
				'installed-theme',
				array(
					'Name'       => 'Example Theme',
					'Author'     => 'Example Author',
					'TextDomain' => 'installed-theme',
				)
			)
		);
	}

	/**
	 * Exact repository slug fallback still requires matching name and author headers.
	 *
	 * @return void
	 */
	public function test_theme_candidates_require_author_for_slug_fallback() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'type'            => 'theme',
				'repo'            => 'installed-theme',
				'full'            => 'ExampleOrg/installed-theme',
				'label'           => 'Example Theme',
				'author'          => 'Example Author',
				'text_domain'     => '',
			),
		);
		$candidates = WP_Store_Sources::theme_candidates(
			'installed-theme',
			array(
				'Name'       => 'Example Theme',
				'Author'     => 'Example Author',
				'TextDomain' => 'installed-theme',
			)
		);
		$this->assertCount( 1, $candidates );
	}

	/**
	 * A WordPress.org theme is offered only after the directory confirms its canonical slug.
	 *
	 * @return void
	 */
	public function test_wordpress_org_theme_candidate_requires_exact_directory_slug() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'installed-theme',
			'name' => 'Installed Theme',
		);
		$candidate                             = WP_Store_Sources::wordpress_org_theme_candidate( 'installed-theme', true );
		$this->assertIsArray( $candidate );
		$this->assertSame( 'wordpress.org', $candidate['source_id'] );
		$this->assertSame( 'wordpress.org/installed-theme', $candidate['repo_full_name'] );
		$this->assertSame( 'wordpress.org/installed-theme', $candidate['full'] );

		$GLOBALS['wp_store_test_transients']   = array();
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'another-theme',
			'name' => 'Installed Theme',
		);
		$this->assertFalse( WP_Store_Sources::wordpress_org_theme_candidate( 'installed-theme', true ) );
	}



	/**
	 * Detect WordPress.org themes from the authoritative core update transient without a page-load API request.
	 *
	 * @return void
	 */
	public function test_wordpress_org_theme_candidate_detects_response_and_no_update_entries() {
		$GLOBALS['wp_store_test_site_transients']['update_themes'] = (object) array(
			'response'  => array( 'theme-with-update' => (object) array( 'new_version' => '2.0.0' ) ),
			'no_update' => array( 'theme-without-update' => (object) array( 'new_version' => '1.0.0' ) ),
		);
		$with_update    = WP_Store_Sources::wordpress_org_theme_candidate( 'theme-with-update' );
		$without_update = WP_Store_Sources::wordpress_org_theme_candidate( 'theme-without-update' );
		$this->assertSame( 'wordpress.org/theme-with-update', $with_update['repo_full_name'] );
		$this->assertSame( 'wordpress.org/theme-without-update', $without_update['repo_full_name'] );
	}

	/**
	 * Normal theme-row rendering never performs a remote WordPress.org lookup.
	 *
	 * @return void
	 */
	public function test_wordpress_org_theme_candidate_requires_explicit_refresh_when_uncached() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'uncached-theme',
			'name' => 'Uncached Theme',
		);
		$this->assertFalse( WP_Store_Sources::wordpress_org_theme_candidate( 'uncached-theme' ) );
	}

	/**
	 * WordPress.org directory outages never create a source candidate.
	 *
	 * @return void
	 */
	public function test_wordpress_org_theme_candidate_rejects_api_errors() {
		$GLOBALS['wp_store_test_api_response'] = new WP_Error( 'directory_unavailable', 'Unavailable' );
		$this->assertInstanceOf( WP_Error::class, WP_Store_Sources::wordpress_org_theme_candidate( 'installed-theme', true ) );
	}

	/**
	 * Explicit manual selection accepts only repositories already validated as themes.
	 *
	 * @return void
	 */
	public function test_find_theme_candidate_allows_explicit_validated_manual_selection() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'type'            => 'theme',
				'repo'            => 'custom-theme-repo',
				'full'            => 'ExampleOrg/custom-theme-repo',
				'label'           => 'Unrelated Theme Name',
				'author'          => 'Another Author',
				'text_domain'     => 'another-theme',
			),
		);
		$candidate = WP_Store_Sources::find_theme_candidate(
			$source['id'],
			'ExampleOrg/custom-theme-repo',
			'installed-theme',
			array(
				'Name'       => 'Installed Theme',
				'Author'     => 'Installed Author',
				'TextDomain' => 'installed-theme',
			)
		);
		$this->assertIsArray( $candidate );
		$this->assertTrue( $candidate['manual_assignment'] );
	}

	/**
	 * Manual theme selection cannot select a plugin or an unvalidated repository.
	 *
	 * @return void
	 */
	public function test_find_theme_candidate_rejects_plugin_and_unknown_repositories() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'type'            => 'plugin',
				'repo'            => 'sample-plugin',
				'full'            => 'ExampleOrg/sample-plugin',
				'label'           => 'Sample Plugin',
				'plugin_file'     => 'sample-plugin.php',
			),
		);
		$result = WP_Store_Sources::find_theme_candidate(
			$source['id'],
			'ExampleOrg/sample-plugin',
			'installed-theme',
			array(
				'Name'       => 'Installed Theme',
				'Author'     => 'Installed Author',
				'TextDomain' => 'installed-theme',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Reassigning a theme to a different repository slug preserves stylesheet ownership.
	 *
	 * @return void
	 */
	public function test_theme_manifest_can_change_repository_slug_for_same_stylesheet() {
		$first = WP_Store_Manifest::put(
			array(
				'source_id'      => 'github-first',
				'repo_full_name' => 'FirstOrg/old-repository',
				'type'           => 'theme',
				'slug'           => 'old-repository',
				'stylesheet'     => 'installed-theme',
			)
		);
		$this->assertTrue( $first );

		$second = WP_Store_Manifest::put(
			array(
				'source_id'      => 'github-second',
				'repo_full_name' => 'SecondOrg/new-repository',
				'type'           => 'theme',
				'slug'           => 'new-repository',
				'stylesheet'     => 'installed-theme',
			)
		);
		$this->assertTrue( $second );
		$this->assertCount( 1, WP_Store_Manifest::all() );
		$mappings = WP_Store_Manifest::all();
		$mapping  = reset( $mappings );
		$this->assertSame( 'SecondOrg/new-repository', $mapping['repo_full_name'] );
		$this->assertSame( 'installed-theme', $mapping['stylesheet'] );
	}

	/**
	 * Theme identity headers are normalized for candidate discovery.
	 *
	 * @return void
	 */
	public function test_theme_header_parser_reads_text_domain_and_template() {
		$headers = WP_Store_Sources::parse_headers(
			"/*\nTheme Name: Child Theme\nText Domain: child-theme\nTemplate: parent-theme\n*/",
			'theme'
		);
		$this->assertSame( 'child-theme', $headers['text_domain'] );
		$this->assertSame( 'parent-theme', $headers['template'] );
	}


	/**
	 * Live theme verification rejects repositories outside the selected source owner.
	 *
	 * @return void
	 */
	public function test_theme_repository_verification_rejects_wrong_owner_and_disabled_source() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$result = WP_Store_Sources::verify_theme_repository( $source['id'], 'OtherOrg/sample-theme' );
		$this->assertInstanceOf( WP_Error::class, $result );

		WP_Store_Sources::set_enabled( $source['id'], false );
		$result = WP_Store_Sources::verify_theme_repository( $source['id'], 'ExampleOrg/sample-theme' );
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * A manifest declaration cannot replace valid WordPress files.
	 *
	 * @return void
	 */
	public function test_repository_manifest_is_only_a_hint_and_requires_valid_files() {
		$this->assertSame( '', WP_Store_Sources::classify_repository( array(), array(), array( 'type' => 'theme' ) ) );
		$this->assertSame( '', WP_Store_Sources::classify_repository( array(), array(), array( 'type' => 'plugin' ) ) );
		$this->assertSame( 'plugin', WP_Store_Sources::classify_repository( array(), array(), array( 'type' => 'plugin' ), '', "<?php\n/*\nPlugin Name: Example Plugin\n*/\n" ) );
		$this->assertSame( 'theme', WP_Store_Sources::classify_repository( array(), array( 'index.php' => 'file' ), array( 'type' => 'theme' ), "/*\nTheme Name: Example Theme\n*/" ) );
	}

	/**
	 * Topics alone cannot classify repositories; theme metadata and structure are required.
	 *
	 * @return void
	 */
	public function test_repository_topics_do_not_substitute_for_wordpress_metadata() {
		$this->assertSame( '', WP_Store_Sources::classify_repository( array( 'topics' => array( 'wordpress-theme' ) ) ) );
		$this->assertSame( '', WP_Store_Sources::classify_repository( array( 'topics' => array( 'wordpress-plugin' ) ) ) );
		$this->assertSame( 'theme', WP_Store_Sources::classify_repository( array( 'topics' => array( 'wordpress-theme' ) ), array( 'index.php' => 'file' ), array(), "/*\nTheme Name: Example Theme\n*/" ) );
		$this->assertSame( 'theme', WP_Store_Sources::classify_repository( array(), array( 'templates/index.html' => 'file' ), array(), "/*\nTheme Name: Block Theme\n*/" ) );
		$this->assertSame( '', WP_Store_Sources::classify_repository( array(), array( 'index.php' => 'file' ), array(), "/*\nTheme Name:\n*/" ) );
		$this->assertSame( '', WP_Store_Sources::classify_repository( array(), array( 'index.php' => 'file' ), array(), 'Theme Name: Not a stylesheet header' ) );
	}

	/**
	 * Detect a WordPress plugin header and prefer it over theme heuristics.
	 *
	 * @return void
	 */
	public function test_repository_plugin_header_classifies_plugin() {
		$this->assertSame( 'plugin', WP_Store_Sources::classify_repository( array(), array(), array(), "/*\nTheme Name: Conflicting Theme\n*/", "<?php\n/*\nPlugin Name: Example Plugin\n*/" ) );
		$this->assertSame( 'plugin', WP_Store_Sources::classify_repository( array(), array(), array(), '', "<?php\n// Plugin Name: Line Comment Plugin\n" ) );
		$this->assertSame( '', WP_Store_Sources::classify_repository( array(), array(), array(), '', "<?php\n\$label = 'Plugin Name: Not a header';\n" ) );
		$this->assertSame( '', WP_Store_Sources::classify_repository( array(), array(), array(), '', "<?php\n/* Plugin Name:    */\n" ) );
		$this->assertSame( '', WP_Store_Sources::classify_repository( array(), array(), array(), '', "<?php\n/* Plugin Name: Invalid Syntax\n*/\nfunction (\n" ) );
	}

	/**
	 * Generic GitHub projects must not appear in either WordPress catalog.
	 *
	 * @return void
	 */
	public function test_generic_repository_is_excluded_from_both_catalog_types() {
		$this->assertSame(
			'',
			WP_Store_Sources::classify_repository(
				array(
					'name'        => 'selfhosted-runner-kit',
					'description' => 'Containerized GitHub Actions self-hosted runner toolkit',
				)
			)
		);
		$this->assertSame(
			'',
			WP_Store_Sources::classify_repository(
				array(
					'name'   => 'generic-tooling',
					'topics' => array( 'wordpress-plugin' ),
				)
			)
		);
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
	 * Preserve source insertion order without exposing numeric priorities.
	 *
	 * @return void
	 */
	public function test_sources_keep_their_saved_order_without_priority_fields() {
		$primary = WP_Store_Sources::add( 'mariuszjarota' );
		$other   = WP_Store_Sources::add( 'ExampleOrg' );
		$this->assertSame( array( $primary['id'], $other['id'] ), array_keys( WP_Store_Sources::ordered() ) );
		$this->assertArrayNotHasKey( 'priority', WP_Store_Sources::get( $primary['id'] ) );
	}

	/**
	 * Remove legacy numeric priority values from existing installations on read.
	 *
	 * @return void
	 */
	public function test_legacy_source_priorities_are_migrated_away() {
		update_option(
			WP_Store_Sources::OPT,
			array(
				'github-exampleorg'    => array(
					'id'       => 'github-exampleorg',
					'owner'    => 'ExampleOrg',
					'priority' => 999,
					'enabled'  => true,
				),
				'github-mariuszjarota' => array(
					'id'       => 'github-mariuszjarota',
					'owner'    => 'mariuszjarota',
					'priority' => 10,
					'enabled'  => true,
				),
			),
			false
		);

		$sources = WP_Store_Sources::all();

		$this->assertSame( array( 'github-mariuszjarota', 'github-exampleorg' ), array_keys( $sources ) );
		$this->assertArrayNotHasKey( 'priority', $sources['github-exampleorg'] );
		$this->assertArrayNotHasKey( 'priority', get_option( WP_Store_Sources::OPT )['github-exampleorg'] );
	}

	/**
	 * Reordering changes only the intuitive list order and preserves omitted sources.
	 *
	 * @return void
	 */
	public function test_source_order_can_be_reordered_without_numeric_values() {
		$first  = WP_Store_Sources::add( 'mariuszjarota' );
		$second = WP_Store_Sources::add( 'ExampleOrg' );
		$third  = WP_Store_Sources::add( 'ThirdOrg' );
		WP_Store_Sources::reorder( array( $third['id'], $first['id'], 'unknown' ) );
		$this->assertSame( array( $third['id'], $first['id'], $second['id'] ), array_keys( WP_Store_Sources::ordered() ) );
		$this->assertArrayNotHasKey( 'priority', WP_Store_Sources::get( $third['id'] ) );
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

	/**
	 * Accept an owner, owner/repository, a GitHub URL or an SSH remote.
	 *
	 * @return void
	 */
	public function test_parse_target_accepts_owner_repository_and_urls() {
		$this->assertSame(
			array(
				'owner' => 'ExampleOrg',
				'repo'  => '',
			),
			WP_Store_Sources::parse_target( ' ExampleOrg ' )
		);
		$expected = array(
			'owner' => 'ExampleOrg',
			'repo'  => 'my-plugin',
		);
		$this->assertSame( $expected, WP_Store_Sources::parse_target( 'ExampleOrg/my-plugin' ) );
		$this->assertSame( $expected, WP_Store_Sources::parse_target( 'https://github.com/ExampleOrg/my-plugin.git' ) );
		$this->assertSame( $expected, WP_Store_Sources::parse_target( 'https://github.com/ExampleOrg/my-plugin/releases/tag/v1.0.0' ) );
		$this->assertSame( $expected, WP_Store_Sources::parse_target( 'git@github.com:ExampleOrg/my-plugin.git' ) );
		$this->assertInstanceOf( 'WP_Error', WP_Store_Sources::parse_target( 'bad owner!' ) );
		$this->assertInstanceOf( 'WP_Error', WP_Store_Sources::parse_target( 'ExampleOrg/..' ) );
		$this->assertInstanceOf( 'WP_Error', WP_Store_Sources::parse_target( '' ) );
	}

	/**
	 * A single repository creates a selected-repositories source; an owner keeps everything.
	 *
	 * @return void
	 */
	public function test_add_target_limits_a_new_source_to_the_selected_repository() {
		$single = WP_Store_Sources::add_target( 'ExampleOrg/one' );
		$this->assertTrue( $single['created'] );
		$this->assertSame( 'selected', $single['source']['scope'] );
		$this->assertSame( array( 'one' ), $single['source']['include'] );

		$again = WP_Store_Sources::add_target( 'exampleorg/two' );
		$this->assertFalse( $again['created'] );
		$this->assertSame( array( 'one', 'two' ), $again['source']['include'] );
		$this->assertCount( 1, WP_Store_Sources::all() );

		$whole = WP_Store_Sources::add_target( 'OtherOrg' );
		$this->assertSame( 'all', $whole['source']['scope'] );
		$this->assertSame( array(), $whole['source']['include'] );
	}

	/**
	 * Repositories can be removed from a selection and the scope switched.
	 *
	 * @return void
	 */
	public function test_selected_repositories_and_scope_can_be_changed() {
		$source = WP_Store_Sources::add_target( 'ExampleOrg/one' )['source'];
		WP_Store_Sources::include_repo( $source['id'], 'two' );
		WP_Store_Sources::exclude_repo( $source['id'], 'ONE' );
		$this->assertSame( array( 'two' ), WP_Store_Sources::get( $source['id'] )['include'] );
		$this->assertInstanceOf( 'WP_Error', WP_Store_Sources::include_repo( $source['id'], '../x' ) );
		WP_Store_Sources::set_scope( $source['id'], 'all' );
		$this->assertSame( 'all', WP_Store_Sources::get( $source['id'] )['scope'] );
		$this->assertInstanceOf( 'WP_Error', WP_Store_Sources::set_scope( $source['id'], 'nope' ) );
	}

	/**
	 * WordPress.org enablement is controlled by the unified source registry.
	 *
	 * @return void
	 */
	public function test_wordpress_org_source_can_be_enabled_and_disabled_from_sources() {
		$disabled = WP_Store_Sources::set_enabled( 'wordpress.org', false );
		$this->assertSame( 'wordpress.org', $disabled['id'] );
		$this->assertFalse( get_option( 'wp_store_settings', array() )['wporg'] );

		$enabled = WP_Store_Sources::set_enabled( 'wordpress.org', true );
		$this->assertTrue( $enabled['enabled'] );
		$this->assertTrue( get_option( 'wp_store_settings', array() )['wporg'] );
	}

	/**
	 * A source can be disabled, and removed only when no installed add-on depends on it.
	 *
	 * @return void
	 */
	public function test_source_can_be_disabled_and_removed_only_when_unused() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Sources::set_enabled( $source['id'], false );
		$this->assertFalse( WP_Store_Sources::get( $source['id'] )['enabled'] );

		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
			)
		);
		$blocked = WP_Store_Sources::remove( $source['id'] );
		$this->assertInstanceOf( 'WP_Error', $blocked );
		$this->assertSame( 'wp_store_source_in_use', $blocked->get_error_code() );

		WP_Store_Manifest::remove( 'plugin', 'sample' );
		$this->assertTrue( WP_Store_Sources::remove( $source['id'] ) );
		$this->assertNull( WP_Store_Sources::get( $source['id'] ) );
	}

	/**
	 * Tokens are stored encrypted with only a four-character hint, and can be removed.
	 *
	 * @return void
	 */
	public function test_token_is_encrypted_hinted_and_removable() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$token  = 'github_pat_ABCDEF1234567890wxyz';
		$this->assertTrue( WP_Store_Sources::set_token( $source['id'], $token ) );

		$stored = WP_Store_Sources::get( $source['id'] );
		$this->assertSame( 'wxyz', $stored['token_hint'] );
		$this->assertSame( 'private', $stored['access'] );
		$this->assertStringStartsWith( 'v1:', $stored['token'] );
		$this->assertSame( $token, WP_Store_Sources::token( $stored ) );

		$this->assertTrue( WP_Store_Sources::clear_token( $source['id'] ) );
		$cleared = WP_Store_Sources::get( $source['id'] );
		$this->assertSame( '', $cleared['token'] );
		$this->assertSame( 'public', $cleared['access'] );
		$this->assertArrayNotHasKey( 'token_hint', $cleared );
	}

	/**
	 * Repository lists keep only the fields the catalog needs and skip archived repositories.
	 *
	 * @return void
	 */
	public function test_repository_list_is_slimmed_and_archived_repositories_are_skipped() {
		$source                                   = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_github_response'] = array(
			array(
				'name'        => 'kept',
				'html_url'    => 'https://github.com/ExampleOrg/kept',
				'description' => 'Kept',
				'owner'       => array( 'login' => 'ExampleOrg' ),
				'topics'      => array( 'wordpress-plugin' ),
				'pushed_at'   => '2026-01-01T00:00:00Z',
			),
			array(
				'name'     => 'old',
				'html_url' => 'https://github.com/ExampleOrg/old',
				'archived' => true,
			),
		);

		$repos = WP_Store_Sources::repos( $source['id'], true );

		$this->assertCount( 1, $repos );
		$this->assertSame( 'kept', $repos[0]['name'] );
		$this->assertArrayNotHasKey( 'owner', $repos[0] );
		$this->assertSame( array( 'wordpress-plugin' ), $repos[0]['topics'] );
	}
	/**
	 * Discover repositories by exact main-file identity, including repositories
	 * whose repository slug differs from the installed plugin slug.
	 *
	 * @return void
	 */
	public function test_plugin_candidates_match_exact_discovered_main_file() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'owner'           => 'ExampleOrg',
				'repo'            => 'security-suite',
				'full'            => 'ExampleOrg/security-suite',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'WP Security',
				'author'          => 'Mariusz Jarota',
				'plugin_file'     => 'wp-security.php',
			),
		);
		$candidates = WP_Store_Sources::plugin_candidates(
			'wp-security.php',
			array(
				'Name'   => 'WP Security',
				'Author' => 'Mariusz Jarota',
			)
		);
		$this->assertCount( 1, $candidates );
		$this->assertSame( 'ExampleOrg/security-suite', $candidates[0]['full'] );
	}

	/**
	 * Return every valid candidate and do not infer ownership from a slug alone.
	 *
	 * @return void
	 */
	public function test_plugin_candidates_keep_ambiguous_matches_and_reject_slug_only() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'wp-security',
				'full'            => 'ExampleOrg/wp-security',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'WP Security',
				'author'          => 'Mariusz Jarota',
				'plugin_file'     => 'wp-security.php',
			),
			array(
				'source_id'       => $source['id'],
				'repo'            => 'security-backup',
				'full'            => 'ExampleOrg/security-backup',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'WP Security',
				'author'          => 'Mariusz Jarota',
				'plugin_file'     => 'repo-main.php',
			),
			array(
				'source_id'       => $source['id'],
				'repo'            => 'wp-security',
				'full'            => 'ExampleOrg/wp-security',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'Completely Different Plugin',
				'author'          => 'Someone Else',
			),
			array(
				'source_id'       => $source['id'],
				'repo'            => 'wp-security',
				'full'            => 'ExampleOrg/wp-security-old-cache',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'WP Security',
				'author'          => 'Mariusz Jarota',
			),
		);
		$candidates = WP_Store_Sources::plugin_candidates(
			'wp-security/wp-security.php',
			array(
				'Name'   => 'WP Security',
				'Author' => 'Mariusz Jarota',
			)
		);
		$this->assertCount( 2, $candidates );
		$this->assertSame(
			array( 'ExampleOrg/wp-security', 'ExampleOrg/security-backup' ),
			array_column( $candidates, 'full' )
		);
	}

	/**
	 * A repository with no exact file/header identity is not suggested.
	 *
	 * @return void
	 */
	public function test_plugin_candidates_return_empty_when_no_reliable_identity_matches() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'wp-security',
				'full'            => 'ExampleOrg/wp-security',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'Security Toolkit',
				'author'          => 'Another Author',
				'plugin_file'     => 'different/different.php',
			),
		);
		$this->assertSame(
			array(),
			WP_Store_Sources::plugin_candidates(
				'wp-security/wp-security.php',
				array(
					'Name'   => 'WP Security',
					'Author' => 'Mariusz Jarota',
				)
			)
		);
	}

	/**
	 * Never overwrite a manifest entry belonging to another installed plugin.
	 *
	 * @return void
	 */
	public function test_manifest_rejects_repository_slug_collision_between_plugins() {
		$GLOBALS['wp_store_test_plugins'] = array(
			'security/security.php' => array( 'Name' => 'Security' ),
		);
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => 'github-exampleorg',
					'repo_full_name' => 'ExampleOrg/security',
					'type'           => 'plugin',
					'slug'           => 'security',
					'plugin_file'    => 'security/security.php',
				)
			)
		);
		$result = WP_Store_Manifest::put(
			array(
				'source_id'      => 'github-exampleorg',
				'repo_full_name' => 'ExampleOrg/security',
				'type'           => 'plugin',
				'slug'           => 'security',
				'plugin_file'    => 'another-security/another-security.php',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wp_store_manifest_conflict', $result->get_error_code() );
		$this->assertStringContainsString( 'security/security.php', $result->get_error_message() );
		$this->assertSame( 'security/security.php', WP_Store_Manifest::all()['plugin:security']['plugin_file'] );
	}

	/**
	 * Canonical GitHub URL and SSH forms resolve to the same repository candidate.
	 *
	 * @return void
	 */
	public function test_plugin_candidate_normalizes_github_repository_url_variants() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'security-suite',
				'full'            => 'ExampleOrg/security-suite',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'Security Suite',
				'author'          => 'Example Author',
				'plugin_file'     => 'security-suite.php',
			),
		);
		$plugin_data = array(
			'Name'   => 'Security Suite',
			'Author' => 'Example Author',
		);

		foreach ( array(
			'ExampleOrg/security-suite',
			'https://github.com/ExampleOrg/security-suite',
			'https://github.com/ExampleOrg/security-suite.git',
			'https://github.com/ExampleOrg/security-suite.git/',
			'git@github.com:ExampleOrg/security-suite.git',
			'ssh://git@github.com/ExampleOrg/security-suite.git',
		) as $reference ) {
			$this->assertIsArray(
				WP_Store_Sources::find_plugin_candidate( $source['id'], $reference, 'security-suite/security.php', $plugin_data ),
				$reference
			);
		}
		$this->assertInstanceOf(
			WP_Error::class,
			WP_Store_Sources::find_plugin_candidate( $source['id'], 'https://example.com/ExampleOrg/security-suite', 'security-suite/security.php', $plugin_data )
		);
	}

	/**
	 * A failed manifest write is returned as an error and does not report success.
	 *
	 * @return void
	 */
	public function test_manifest_reports_persistence_failures() {
		$GLOBALS['wp_store_test_fail_option_updates']['wp_store_manifest'] = true;
		$result = WP_Store_Manifest::put(
			array(
				'source_id'      => 'github-exampleorg',
				'repo_full_name' => 'ExampleOrg/wp-security',
				'type'           => 'plugin',
				'slug'           => 'wp-security',
				'plugin_file'    => 'custom-dir/wp-security.php',
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wp_store_manifest_save_failed', $result->get_error_code() );
		$this->assertSame( array(), WP_Store_Manifest::all() );
	}

	/**
	 * Reclaim a repository slug when its previous installed owner was removed.
	 *
	 * @return void
	 */
	public function test_manifest_reclaims_slug_owned_by_a_missing_plugin_file() {
		$GLOBALS['wp_store_test_plugins']                      = array();
		$GLOBALS['wp_store_test_options']['wp_store_manifest'] = array(
			'plugin:wp-security' => array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress/wp-security',
				'type'           => 'plugin',
				'slug'           => 'wp-security',
				'plugin_file'    => 'removed-security/wp-security.php',
			),
		);

		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => 'github-exampleorg',
					'repo_full_name' => 'ExampleOrg/wp-security',
					'type'           => 'plugin',
					'slug'           => 'wp-security',
					'plugin_file'    => 'custom-dir/wp-security.php',
				)
			)
		);
		$manifest = WP_Store_Manifest::all();
		$this->assertCount( 1, $manifest );
		$this->assertSame( 'custom-dir/wp-security.php', $manifest['plugin:wp-security']['plugin_file'] );
		$this->assertSame( 'github-exampleorg', $manifest['plugin:wp-security']['source_id'] );
	}

	/**
	 * Equivalent plugin-file path spellings identify the same installed resource.
	 *
	 * @return void
	 */
	public function test_manifest_normalizes_plugin_file_identity_before_collision_checks() {
		$GLOBALS['wp_store_test_options']['wp_store_manifest'] = array(
			'plugin:wp-security' => array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress/wp-security',
				'type'           => 'plugin',
				'slug'           => 'wp-security',
				'plugin_file'    => './custom-dir' . chr( 92 ) . 'wp-security.php',
			),
		);

		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => 'github-exampleorg',
					'repo_full_name' => 'ExampleOrg/wp-security',
					'type'           => 'plugin',
					'slug'           => 'wp-security',
					'plugin_file'    => 'custom-dir/wp-security.php',
				)
			)
		);
		$this->assertSame( 'github-exampleorg', WP_Store_Manifest::all()['plugin:wp-security']['source_id'] );
	}

	/**
	 * Removing a plugin clears every legacy alias for its canonical installed file.
	 *
	 * @return void
	 */
	public function test_remove_by_file_clears_all_manifest_aliases() {
		$GLOBALS['wp_store_test_options']['wp_store_manifest'] = array(
			'plugin:old-security' => array(
				'source_id'      => 'github-exampleorg',
				'repo_full_name' => 'ExampleOrg/wp-security',
				'type'           => 'plugin',
				'slug'           => 'old-security',
				'plugin_file'    => 'custom-dir' . chr( 92 ) . 'wp-security.php',
			),
			'plugin:wp-security'  => array(
				'source_id'      => 'github-exampleorg',
				'repo_full_name' => 'ExampleOrg/wp-security',
				'type'           => 'plugin',
				'slug'           => 'wp-security',
				'plugin_file'    => 'custom-dir/wp-security.php',
			),
		);

		WP_Store_Manifest::remove_by_file( 'custom-dir/wp-security.php' );

		$this->assertSame( array(), WP_Store_Manifest::all() );
	}

	/**
	 * Manifest persistence stores only the canonical owner/repository identifier.
	 *
	 * @return void
	 */
	public function test_manifest_normalizes_repository_url_before_persisting() {
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => 'github-exampleorg',
					'repo_full_name' => 'https://github.com/ExampleOrg/wp-security.git',
					'type'           => 'plugin',
					'slug'           => 'wp-security',
					'plugin_file'    => 'custom-dir/wp-security.php',
				)
			)
		);
		$this->assertSame( 'ExampleOrg/wp-security', WP_Store_Manifest::all()['plugin:wp-security']['repo_full_name'] );
	}

	/**
	 * Repository owner/name casing differences do not create a changed mapping.
	 *
	 * @return void
	 */
	public function test_manifest_assignment_is_idempotent_for_repository_case_variants() {
		$mapping = array(
			'source_id'      => 'github-exampleorg',
			'repo_full_name' => 'ExampleOrg/wp-security',
			'type'           => 'plugin',
			'slug'           => 'wp-security',
			'plugin_file'    => 'custom-dir/wp-security.php',
			'updated_at'     => 1234567890,
			'source_pinned'  => true,
		);
		$this->assertTrue( WP_Store_Manifest::put( $mapping ) );
		$before                    = WP_Store_Manifest::all();
		$update_count              = count( $GLOBALS['wp_store_test_option_updates'] );
		$mapping['repo_full_name'] = 'EXAMPLEORG/WP-SECURITY';

		$this->assertTrue( WP_Store_Manifest::put( $mapping ) );
		$this->assertSame( $before, WP_Store_Manifest::all() );
		$this->assertSame( $update_count, count( $GLOBALS['wp_store_test_option_updates'] ) );
	}

	/**
	 * Repeating an identical repository assignment does not rewrite the manifest.
	 *
	 * @return void
	 */
	public function test_manifest_assignment_is_idempotent() {
		$mapping = array(
			'source_id'      => 'github-exampleorg',
			'repo_full_name' => 'ExampleOrg/wp-security',
			'type'           => 'plugin',
			'slug'           => 'wp-security',
			'plugin_file'    => 'custom-dir/wp-security.php',
			'updated_at'     => 1234567890,
			'source_pinned'  => true,
		);
		$this->assertTrue( WP_Store_Manifest::put( $mapping ) );
		$before       = WP_Store_Manifest::all();
		$update_count = count( $GLOBALS['wp_store_test_option_updates'] );

		$this->assertTrue( WP_Store_Manifest::put( $mapping ) );
		$this->assertSame( $before, WP_Store_Manifest::all() );
		$this->assertSame( $update_count, count( $GLOBALS['wp_store_test_option_updates'] ) );
	}

	/**
	 * The admin assignment persistence path stores the selected WP Security candidate.
	 *
	 * @return void
	 */
	public function test_admin_assignment_persists_verified_wp_security_candidate() {
		$source = WP_Store_Sources::add( 'mariuszjarota' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'wp-security',
				'full'            => 'mariuszjarota/wp-security',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'WP Security',
				'author'          => 'Mariusz Jarota',
				'plugin_file'     => 'wp-security.php',
			),
		);
		$GLOBALS['wp_store_test_options']['wp_store_manifest']                        = array(
			'plugin:legacy-wp-security' => array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress/wp-security',
				'type'           => 'plugin',
				'slug'           => 'legacy-wp-security',
				'plugin_file'    => 'custom-dir/wp-security.php',
			),
			'plugin:wp-security'        => array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress/wp-security',
				'type'           => 'plugin',
				'slug'           => 'wp-security',
				'plugin_file'    => 'removed-wp-security/wp-security.php',
			),
		);
		$candidate = WP_Store_Sources::find_plugin_candidate(
			$source['id'],
			'https://github.com/mariuszjarota/wp-security.git',
			'custom-dir/wp-security.php',
			array(
				'Name'   => 'WP Security',
				'Author' => 'Mariusz Jarota',
			)
		);
		$this->assertIsArray( $candidate );

		$method = new ReflectionMethod( 'WP_Store_Admin', 'persist_pinned_source' );
		$method->setAccessible( true );
		$result = $method->invoke(
			null,
			array(
				'type'        => 'plugin',
				'slug'        => 'wp-security',
				'plugin_file' => 'custom-dir/wp-security.php',
				'version'     => '1.5.14',
			),
			$candidate
		);

		$this->assertTrue( $result );
		$manifest = WP_Store_Manifest::all();
		$this->assertCount( 1, $manifest );
		$this->assertSame( $source['id'], $manifest['plugin:wp-security']['source_id'] );
		$this->assertSame( 'mariuszjarota/wp-security', $manifest['plugin:wp-security']['repo_full_name'] );
		$this->assertSame( 'custom-dir/wp-security.php', $manifest['plugin:wp-security']['plugin_file'] );
		$this->assertSame( 'wp-security.php', $manifest['plugin:wp-security']['repository_plugin_file'] );
		$this->assertTrue( $manifest['plugin:wp-security']['source_pinned'] );
	}

	/**
	 * The WP Security candidate can replace an orphaned WordPress.org slug mapping.
	 *
	 * @return void
	 */
	public function test_wp_security_candidate_can_be_persisted_after_stale_slug_cleanup() {
		$source = WP_Store_Sources::add( 'mariuszjarota' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'wp-security',
				'full'            => 'mariuszjarota/wp-security',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'WP Security',
				'author'          => 'Mariusz Jarota',
				'plugin_file'     => 'wp-security.php',
			),
		);
		$GLOBALS['wp_store_test_options']['wp_store_manifest']                        = array(
			'plugin:wp-security' => array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress/wp-security',
				'type'           => 'plugin',
				'slug'           => 'wp-security',
				'plugin_file'    => 'removed-wp-security/wp-security.php',
			),
		);

		$candidate = WP_Store_Sources::find_plugin_candidate(
			$source['id'],
			'mariuszjarota/wp-security',
			'custom-dir/wp-security.php',
			array(
				'Name'   => 'WP Security',
				'Author' => 'Mariusz Jarota',
			)
		);
		$this->assertIsArray( $candidate );
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'              => $candidate['source_id'],
					'repo_full_name'         => $candidate['full'],
					'type'                   => 'plugin',
					'slug'                   => $candidate['repo'],
					'plugin_file'            => 'custom-dir/wp-security.php',
					'repository_plugin_file' => $candidate['plugin_file'],
					'source_pinned'          => true,
				)
			)
		);
		$manifest = WP_Store_Manifest::all();
		$this->assertCount( 1, $manifest );
		$this->assertSame( 'mariuszjarota/wp-security', $manifest['plugin:wp-security']['repo_full_name'] );
		$this->assertSame( 'custom-dir/wp-security.php', $manifest['plugin:wp-security']['plugin_file'] );
	}

	/**
	 * Exact Plugin Name and author metadata can identify a repository when its
	 * main PHP filename differs from the installed plugin entry filename.
	 *
	 * @return void
	 */
	public function test_plugin_candidates_match_exact_header_when_entry_filenames_differ() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'security-suite',
				'full'            => 'ExampleOrg/security-suite',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'WP Security',
				'author'          => 'Mariusz Jarota',
				'plugin_file'     => 'repo-main.php',
			),
		);
		$candidates = WP_Store_Sources::plugin_candidates(
			'wp-security/wp-security.php',
			array(
				'Name'   => 'WP Security',
				'Author' => '<a href="https://example.test">Mariusz Jarota</a>',
			)
		);
		$this->assertCount( 1, $candidates );
		$this->assertSame( 'repo-main.php', $candidates[0]['plugin_file'] );
	}

	/**
	 * Explicitly assigning a WordPress.org-installed plugin to GitHub rekeys its
	 * manifest without leaving a stale provider entry behind.
	 *
	 * @return void
	 */
	public function test_manifest_rekeys_existing_plugin_mapping_when_slug_changes() {
		WP_Store_Manifest::put(
			array(
				'source_id'      => 'wordpress.org',
				'repo_full_name' => 'wordpress/wp-security',
				'type'           => 'plugin',
				'slug'           => 'wp-security',
				'plugin_file'    => 'wp-security/wp-security.php',
			)
		);
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'              => 'github-exampleorg',
					'repo_full_name'         => 'ExampleOrg/security-suite',
					'type'                   => 'plugin',
					'slug'                   => 'security-suite',
					'plugin_file'            => 'wp-security/wp-security.php',
					'repository_plugin_file' => 'repo-main.php',
				)
			)
		);
		$manifest = WP_Store_Manifest::all();
		$this->assertArrayNotHasKey( 'plugin:wp-security', $manifest );
		$this->assertSame( 'github-exampleorg', $manifest['plugin:security-suite']['source_id'] );
		$this->assertSame( 'repo-main.php', $manifest['plugin:security-suite']['repository_plugin_file'] );
	}

	/**
	 * Reject tampered source IDs and repository names at the server-side selection boundary.
	 *
	 * @return void
	 */
	public function test_find_plugin_candidate_rejects_tampered_source_and_repository() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'source_id'       => $source['id'],
				'repo'            => 'security-suite',
				'full'            => 'ExampleOrg/security-suite',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'label'           => 'WP Security',
				'author'          => 'Mariusz Jarota',
				'plugin_file'     => 'repo-main.php',
			),
		);
		$plugin_data = array(
			'Name'   => 'WP Security',
			'Author' => 'Mariusz Jarota',
		);

		$this->assertIsArray(
			WP_Store_Sources::find_plugin_candidate( $source['id'], 'ExampleOrg/security-suite', 'wp-security/wp-security.php', $plugin_data )
		);
		$this->assertInstanceOf(
			WP_Error::class,
			WP_Store_Sources::find_plugin_candidate( $source['id'], 'ExampleOrg/other-repository', 'wp-security/wp-security.php', $plugin_data )
		);
		$this->assertInstanceOf(
			WP_Error::class,
			WP_Store_Sources::find_plugin_candidate( 'github-someone-else', 'ExampleOrg/security-suite', 'wp-security/wp-security.php', $plugin_data )
		);
	}
	/**
	 * Persist a verified WordPress.org plugin assignment through the shared manifest path.
	 *
	 * @return void
	 */
	public function test_wordpress_org_plugin_assignment_persists_native_provider_identity() {
		$GLOBALS['wp_store_test_plugins'] = array(
			'google-site-kit/google-site-kit.php' => array( 'Version' => '1.194.0' ),
		);
		$candidate                        = array(
			'source_id'      => 'wordpress.org',
			'repo'           => 'google-site-kit',
			'full'           => 'wordpress.org/google-site-kit',
			'repo_full_name' => 'wordpress.org/google-site-kit',
			'slug'           => 'google-site-kit',
			'label'          => 'Site Kit by Google',
		);
		$method                           = new ReflectionMethod( 'WP_Store_Admin', 'persist_pinned_source' );
		$method->setAccessible( true );
		$result = $method->invoke(
			null,
			array(
				'type'        => 'plugin',
				'slug'        => 'site-kit',
				'plugin_file' => 'google-site-kit/google-site-kit.php',
				'version'     => '1.194.0',
			),
			$candidate
		);
		$this->assertTrue( $result );
		$mapping = WP_Store_Manifest::by_file( 'google-site-kit/google-site-kit.php' );
		$this->assertSame( 'wordpress.org', $mapping['source_id'] );
		$this->assertSame( 'wordpress.org/google-site-kit', $mapping['repo_full_name'] );
		$this->assertTrue( $mapping['source_pinned'] );
	}
}
