<?php
/**
 * GitHub catalog installed-plugin identity regression tests (#117).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-core-stubs.php';
require_once __DIR__ . '/wp-admin/includes/plugin.php';

/**
 * Catalog identity must use canonical repository and verified plugin identity.
 */
final class WP_Store_Catalog_Installed_Identity_Test extends TestCase {
	/**
	 * Configured source used by the catalog fixtures.
	 *
	 * @var array
	 */
	private $source;

	/**
	 * Reset installed plugins, caches and the request-local index.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']              = array(
			'active_plugins' => array( 'custom-dir/wp-security.php' ),
		);
		$GLOBALS['wp_store_test_transients']           = array();
		$GLOBALS['wp_store_test_site_transients']      = array();
		$GLOBALS['wp_store_test_option_updates']       = array();
		$GLOBALS['wp_store_test_plugins']              = array(
			'custom-dir/wp-security.php' => array(
				'Name'    => 'WP Security',
				'Author'  => 'Mariusz Jarota',
				'Version' => '1.5.14',
			),
		);
		$GLOBALS['wp_store_test_release']              = array( 'tag_name' => 'v1.5.17' );
		$GLOBALS['wp_store_test_latest_version_force'] = false;
		$GLOBALS['wp_store_test_release_calls']        = 0;

		$this->source = WP_Store_Sources::add( 'ExampleOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $this->source['id'] ) ] = array(
			array(
				'source_id'       => $this->source['id'],
				'owner'           => 'ExampleOrg',
				'repo'            => 'wp-security',
				'full'            => 'ExampleOrg/wp-security',
				'type'            => 'plugin',
				'metadata_schema' => WP_Store_Sources::META_SCHEMA,
				'plugin_file'     => 'wp-security.php',
				'label'           => 'WP Security',
				'author'          => 'Mariusz Jarota',
				'version'         => '1.5.17',
			),
		);

		$index = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );
	}

	/**
	 * Invoke a private catalog method for focused integration assertions.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Method arguments.
	 * @return mixed
	 */
	private function invoke_view( $method, $args ) {
		$reflection = new ReflectionMethod( 'WP_Store_Views', $method );
		$reflection->setAccessible( true );
		return $reflection->invokeArgs( null, $args );
	}

	/**
	 * Build the WP Security catalog row.
	 *
	 * @return array
	 */
	private function item() {
		return array(
			'name'        => 'WP Security',
			'slug'        => 'wp-security',
			'author'      => 'Mariusz Jarota',
			'version'     => '1.5.17',
			'description' => 'WordPress security plugin.',
			'image'       => '',
			'tags'        => array(),
			'source'      => $this->source['id'],
			'repo'        => 'ExampleOrg/wp-security',
			'private'     => false,
			'url'         => 'https://github.com/ExampleOrg/wp-security',
		);
	}

	/**
	 * Match a plugin whose installed folder differs from the repository slug.
	 *
	 * @return void
	 */
	public function test_catalog_recognizes_unassigned_plugin_by_exact_header_identity() {
		$item  = $this->item();
		$state = $this->invoke_view( 'state', array( $item, 'plugin' ) );

		$this->assertTrue( $state['installed'] );
		$this->assertTrue( $state['source_candidate'] );
		$this->assertSame( 'custom-dir/wp-security.php', $state['file'] );
		$this->assertSame( '1.5.14', $state['version'] );

		$item = $this->invoke_view( 'reconcile_item_version', array( $item, $state ) );
		$this->assertSame( '1.5.17', $item['version'] );
		$this->assertSame( 'available', $item['version_status'] );
		$this->assertTrue( $GLOBALS['wp_store_test_latest_version_force'] );

		ob_start();
		$this->invoke_view( 'action', array( $item, 'plugin', $state ) );
		$action = ob_get_clean();

		$this->assertStringContainsString( 'wp_store_pin_source', $action );
		$this->assertStringContainsString( 'custom-dir/wp-security.php', $action );
		$this->assertStringContainsString( 'Przypisz źródło aktualizacji', $action );
		$this->assertStringNotContainsString( 'wp_store_install', $action );
		$this->assertStringNotContainsString( 'Pobierz', $action );
	}

	/**
	 * A catalog version below the installed version is never shown as an update.
	 *
	 * @return void
	 */
	public function test_catalog_never_offers_a_downgrade_for_a_matched_plugin() {
		$GLOBALS['wp_store_test_plugins']['custom-dir/wp-security.php']['Version'] = '1.5.18';
		$index = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$item  = $this->item();
		$state = $this->invoke_view( 'state', array( $item, 'plugin' ) );
		$item  = $this->invoke_view( 'reconcile_item_version', array( $item, $state ) );

		$this->assertSame( '1.5.18', $item['version'] );
		$this->assertSame( 'installed', $item['version_status'] );
		$this->assertSame( '1.5.18', $state['version'] );
	}

	/**
	 * A persisted exact source mapping remains authoritative and enables updates.
	 *
	 * @return void
	 */
	public function test_exact_manifest_mapping_uses_the_canonical_repository_identity() {
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'              => $this->source['id'],
					'repo_full_name'         => 'ExampleOrg/wp-security',
					'type'                   => 'plugin',
					'slug'                   => 'wp-security',
					'plugin_file'            => 'custom-dir/wp-security.php',
					'repository_plugin_file' => 'wp-security.php',
				)
			)
		);
		$GLOBALS['wp_store_test_site_transients']['update_plugins'] = (object) array(
			'response' => array(
				'custom-dir/wp-security.php' => (object) array( 'new_version' => '1.5.17' ),
			),
		);
		$index = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$state = $this->invoke_view( 'state', array( $this->item(), 'plugin' ) );

		$this->assertTrue( $state['installed'] );
		$this->assertTrue( $state['source_pinned'] );
		$this->assertTrue( $state['update'] );
		$this->assertSame( 'custom-dir/wp-security.php', $state['file'] );

		ob_start();
		$this->invoke_view( 'action', array( $this->item(), 'plugin', $state ) );
		$action = ob_get_clean();
		$this->assertStringContainsString( 'Aktualizuj', $action );
		$this->assertStringContainsString( 'data-type="plugin"', $action );
		$this->assertStringNotContainsString( 'wp_store_install', $action );
	}

	/**
	 * A plugin already assigned to another repository is never silently reassigned.
	 *
	 * @return void
	 */
	public function test_existing_different_source_mapping_blocks_catalog_installation() {
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => $this->source['id'],
					'repo_full_name' => 'ExampleOrg/other-security',
					'type'           => 'plugin',
					'slug'           => 'other-security',
					'plugin_file'    => 'custom-dir/wp-security.php',
				)
			)
		);
		$index = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$state = $this->invoke_view( 'state', array( $this->item(), 'plugin' ) );

		$this->assertTrue( $state['installed'] );
		$this->assertTrue( $state['source_conflict'] );

		ob_start();
		$this->invoke_view( 'action', array( $this->item(), 'plugin', $state ) );
		$action = ob_get_clean();
		$this->assertStringContainsString( 'Zainstalowana z innego źródła', $action );
		$this->assertStringNotContainsString( 'wp_store_pin_source', $action );
		$this->assertStringNotContainsString( 'wp_store_install', $action );
	}

	/**
	 * Multiple installed matches are treated as ambiguous, never as a fresh install.
	 *
	 * @return void
	 */
	public function test_ambiguous_installed_matches_do_not_offer_download() {
		$GLOBALS['wp_store_test_plugins']['second-dir/wp-security.php'] = array(
			'Name'    => 'WP Security',
			'Author'  => 'Mariusz Jarota',
			'Version' => '1.5.14',
		);
		$index = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$state = $this->invoke_view( 'state', array( $this->item(), 'plugin' ) );

		$this->assertFalse( $state['installed'] );
		$this->assertTrue( $state['source_ambiguous'] );

		ob_start();
		$this->invoke_view( 'action', array( $this->item(), 'plugin', $state ) );
		$action = ob_get_clean();
		$this->assertStringContainsString( 'Niejednoznaczna instalacja', $action );
		$this->assertStringNotContainsString( 'wp_store_install', $action );
		$this->assertStringNotContainsString( 'Pobierz', $action );
	}

	/**
	 * A slug collision without verified identity must not be treated as installed.
	 *
	 * @return void
	 */
	public function test_same_slug_without_matching_header_is_blocked_as_a_collision() {
		$GLOBALS['wp_store_test_plugins'] = array(
			'wp-security/wp-security.php' => array(
				'Name'    => 'Unrelated plugin',
				'Author'  => 'Another Author',
				'Version' => '9.9.9',
			),
		);
		$index                            = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$state = $this->invoke_view( 'state', array( $this->item(), 'plugin' ) );

		$this->assertFalse( $state['installed'] );
		$this->assertTrue( $state['slug_conflict'] );

		ob_start();
		$this->invoke_view( 'action', array( $this->item(), 'plugin', $state ) );
		$action = ob_get_clean();
		$this->assertStringContainsString( 'Konflikt identyfikacji', $action );
		$this->assertStringNotContainsString( 'wp_store_install', $action );
		$this->assertStringNotContainsString( 'Pobierz', $action );
	}
	/**
	 * A WordPress.org-owned plugin can be explicitly reassigned to its GitHub candidate.
	 *
	 * @return void
	 */
	public function test_wordpress_org_mapping_can_be_explicitly_assigned_to_matching_github_repo() {
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => 'wordpress.org',
					'repo_full_name' => 'WordPress/wp-security',
					'type'           => 'plugin',
					'slug'           => 'wp-security',
					'plugin_file'    => 'custom-dir/wp-security.php',
				)
			)
		);
		$index = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$state = $this->invoke_view( 'state', array( $this->item(), 'plugin' ) );

		$this->assertTrue( $state['installed'] );
		$this->assertTrue( $state['source_candidate'] );

		ob_start();
		$this->invoke_view( 'action', array( $this->item(), 'plugin', $state ) );
		$action = ob_get_clean();
		$this->assertStringContainsString( 'wp_store_pin_source', $action );
		$this->assertStringNotContainsString( 'wp_store_install', $action );
	}

	/**
	 * An exact installed/catalog version match is up to date, not a duplicate download.
	 *
	 * @return void
	 */
	public function test_exact_version_match_is_rendered_as_installed_and_up_to_date() {
		$GLOBALS['wp_store_test_plugins']['custom-dir/wp-security.php']['Version'] = '1.5.17';
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'              => $this->source['id'],
					'repo_full_name'         => 'ExampleOrg/wp-security',
					'type'                   => 'plugin',
					'slug'                   => 'wp-security',
					'plugin_file'            => 'custom-dir/wp-security.php',
					'repository_plugin_file' => 'wp-security.php',
				)
			)
		);
		$index = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$item  = $this->item();
		$state = $this->invoke_view( 'state', array( $item, 'plugin' ) );
		$item  = $this->invoke_view( 'reconcile_item_version', array( $item, $state ) );

		$this->assertTrue( $state['installed'] );
		$this->assertSame( '1.5.17', $item['version'] );
		$this->assertSame( 'installed', $item['version_status'] );

		ob_start();
		$this->invoke_view( 'action', array( $item, 'plugin', $state ) );
		$action = ob_get_clean();
		$this->assertStringContainsString( 'Aktywna', $action );
		$this->assertStringNotContainsString( 'Aktualizuj', $action );
		$this->assertStringNotContainsString( 'wp_store_install', $action );
		$this->assertStringNotContainsString( 'Pobierz', $action );
	}

	/**
	 * A newer pinned release requests the native update check before offering upgrade.
	 *
	 * @return void
	 */
	public function test_pinned_newer_release_requests_native_update_check_when_offer_is_missing() {
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'              => $this->source['id'],
					'repo_full_name'         => 'ExampleOrg/wp-security',
					'type'                   => 'plugin',
					'slug'                   => 'wp-security',
					'plugin_file'            => 'custom-dir/wp-security.php',
					'repository_plugin_file' => 'wp-security.php',
				)
			)
		);
		$index = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$item  = $this->item();
		$state = $this->invoke_view( 'state', array( $item, 'plugin' ) );
		$item  = $this->invoke_view( 'reconcile_item_version', array( $item, $state ) );

		$this->assertTrue( $state['source_pinned'] );
		$this->assertSame( 'available', $item['version_status'] );
		$this->assertFalse( $state['update'] );

		ob_start();
		$this->invoke_view( 'action', array( $item, 'plugin', $state ) );
		$action = ob_get_clean();
		$this->assertStringContainsString( 'wps-check-updates', $action );
		$this->assertStringContainsString( 'Sprawdź aktualizacje', $action );
		$this->assertStringNotContainsString( 'wp_store_install', $action );
		$this->assertStringNotContainsString( 'Pobierz', $action );
	}


	/**
	 * A GitHub-owned installation is not offered again as a WordPress.org download.
	 *
	 * @return void
	 */
	public function test_wordpress_org_catalog_does_not_offer_a_github_owned_install_again() {
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'              => $this->source['id'],
					'repo_full_name'         => 'ExampleOrg/wp-security',
					'type'                   => 'plugin',
					'slug'                   => 'wp-security',
					'plugin_file'            => 'custom-dir/wp-security.php',
					'repository_plugin_file' => 'wp-security.php',
				)
			)
		);
		$index = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$item           = $this->item();
		$item['source'] = 'wordpress.org';
		unset( $item['repo'] );
		$state = $this->invoke_view( 'state', array( $item, 'plugin' ) );

		$this->assertTrue( $state['installed'] );
		$this->assertTrue( $state['source_conflict'] );
		$this->assertSame( 'custom-dir/wp-security.php', $state['file'] );

		ob_start();
		$this->invoke_view( 'action', array( $item, 'plugin', $state ) );
		$action = ob_get_clean();
		$this->assertStringContainsString( 'Zainstalowana z innego źródła', $action );
		$this->assertStringNotContainsString( 'wp_store_install', $action );
		$this->assertStringNotContainsString( 'Pobierz', $action );
	}

	/**
	 * WordPress.org ownership is explicit and must not be reported as unresolved.
	 *
	 * @return void
	 */
	public function test_wordpress_org_owned_install_is_not_reported_as_unassigned() {
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => 'wordpress.org',
					'repo_full_name' => 'wordpress.org/wp-security',
					'type'           => 'plugin',
					'slug'           => 'wp-security',
					'plugin_file'    => 'custom-dir/wp-security.php',
				)
			)
		);
		$resources = $this->invoke_view(
			'unassigned_resources',
			array(
				$GLOBALS['wp_store_test_plugins'],
				array(),
				'wp-store/wp-store.php',
			)
		);
		$this->assertCount( 0, $resources );
	}

	/**
	 * A GitHub mapping whose publisher no longer exists is not a usable update source.
	 *
	 * @return void
	 */
	public function test_removed_github_source_is_reported_as_unassigned() {
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => $this->source['id'],
					'repo_full_name' => 'ExampleOrg/wp-security',
					'type'           => 'plugin',
					'slug'           => 'wp-security',
					'plugin_file'    => 'custom-dir/wp-security.php',
				)
			)
		);
		unset( $GLOBALS['wp_store_test_options'][ WP_Store_Sources::OPT ][ $this->source['id'] ] );

		$resources = $this->invoke_view(
			'unassigned_resources',
			array( $GLOBALS['wp_store_test_plugins'], array(), 'wp-store/wp-store.php' )
		);
		$this->assertCount( 1, $resources );
		$this->assertSame( 'custom-dir/wp-security.php', $resources[0]['file'] );
	}

	/**
	 * The unresolved-resource list reflects zero, one and multiple live resources.
	 *
	 * @return void
	 */
	public function test_unassigned_resource_list_tracks_zero_one_and_multiple_plugins() {
		$plugins = array(
			'custom-dir/wp-security.php' => array( 'Name' => 'WP Security' ),
		);
		$this->assertCount(
			1,
			$this->invoke_view( 'unassigned_resources', array( $plugins, array(), 'wp-store/wp-store.php' ) )
		);
		$plugins['second-plugin/second-plugin.php'] = array( 'Name' => 'Second Plugin' );
		$this->assertCount(
			2,
			$this->invoke_view( 'unassigned_resources', array( $plugins, array(), 'wp-store/wp-store.php' ) )
		);
		$this->assertCount(
			0,
			$this->invoke_view( 'unassigned_resources', array( array(), array(), 'wp-store/wp-store.php' ) )
		);
	}

	/**
	 * Plugins explicitly marked as administrator-owned are intentionally excluded.
	 *
	 * @return void
	 */
	public function test_intentionally_user_managed_plugin_is_not_reported_as_unassigned() {
		$GLOBALS['wp_store_test_options']['wp_store_blocked_plugins'] = array( 'custom-dir/wp-security.php' );
		$resources = $this->invoke_view(
			'unassigned_resources',
			array(
				$GLOBALS['wp_store_test_plugins'],
				array(),
				'wp-store/wp-store.php',
			)
		);
		$this->assertCount( 0, $resources );
	}

	/**
	 * The Installed overview warning is absent for zero resources and links every affected row.
	 *
	 * @return void
	 */
	public function test_unassigned_notice_renders_accurate_count_and_resource_links() {
		ob_start();
		$this->invoke_view( 'render_unassigned_notice', array( array() ) );
		$this->assertSame( '', ob_get_clean() );

		$resources = array(
			array(
				'type' => 'plugin',
				'name' => 'WP Security',
				'id'   => 'wps-unassigned-plugin-one',
			),
			array(
				'type' => 'plugin',
				'name' => 'Second <script>alert(1)</script>',
				'id'   => 'wps-unassigned-plugin-two',
			),
			array(
				'type' => 'theme',
				'name' => 'Example Theme',
				'id'   => 'wps-unassigned-theme-three',
			),
		);

		ob_start();
		$this->invoke_view( 'render_unassigned_notice', array( $resources ) );
		$html = ob_get_clean();

		ob_start();
		$this->invoke_view( 'render_unassigned_notice', array( array( $resources[0] ) ) );
		$single_html = ob_get_clean();
		$this->assertStringContainsString( 'Liczba wtyczek bez przypisanego źródła: 1', $single_html );

		ob_start();
		$this->invoke_view( 'render_unassigned_notice', array( array( $resources[2] ) ) );
		$this->assertSame( '', ob_get_clean() );

		$this->assertStringContainsString( 'role="alert"', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$this->assertStringContainsString( 'Liczba wtyczek bez przypisanego źródła: 2', $html );
		$this->assertStringContainsString( 'kind=plugins#wps-unassigned-plugin-one"', $html );
		$this->assertStringContainsString( 'kind=plugins#wps-unassigned-plugin-two"', $html );
		$this->assertStringNotContainsString( 'wps-unassigned-theme-three', $html );
		$this->assertStringContainsString( 'WP Security (wtyczka)', $html );
		$this->assertStringContainsString( 'Second &lt;script&gt;alert(1)&lt;/script&gt; (wtyczka)', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( 'Example Theme (motyw)', $html );
	}

	/**
	 * Plugin and theme rows share the same warning treatment without changing assigned labels.
	 *
	 * @return void
	 */
	public function test_source_status_renders_warning_badge_or_escaped_assigned_source() {
		ob_start();
		$this->invoke_view( 'render_source_status', array( array( 'id' => 'unassigned' ), 'Ignored source' ) );
		$warning = ob_get_clean();

		$this->assertStringContainsString( 'class="wps-source-warning"', $warning );
		$this->assertStringContainsString( 'role="status"', $warning );
		$this->assertStringContainsString( 'Nieprzypisano', $warning );
		$this->assertStringNotContainsString( 'Ignored source', $warning );

		ob_start();
		$this->invoke_view( 'render_source_status', array( null, 'ExampleOrg/wp-security' ) );
		$assigned = ob_get_clean();

		$this->assertSame( 'ExampleOrg/wp-security', $assigned );
		$this->assertStringNotContainsString( 'wps-source-warning', $assigned );
	}

	/**
	 * Assigning and later removing a plugin source reconciles the warning from live manifest state.
	 *
	 * @return void
	 */
	public function test_plugin_warning_disappears_after_assignment_and_returns_after_unassignment() {
		$plugins = $GLOBALS['wp_store_test_plugins'];
		$this->assertCount(
			1,
			$this->invoke_view( 'unassigned_resources', array( $plugins, array(), 'wp-store/wp-store.php' ) )
		);

		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => $this->source['id'],
					'repo_full_name' => 'ExampleOrg/wp-security',
					'type'           => 'plugin',
					'slug'           => 'wp-security',
					'plugin_file'    => 'custom-dir/wp-security.php',
				)
			)
		);
		$this->assertCount(
			0,
			$this->invoke_view( 'unassigned_resources', array( $plugins, array(), 'wp-store/wp-store.php' ) )
		);

		WP_Store_Manifest::remove( 'plugin', 'wp-security' );
		$this->assertCount(
			1,
			$this->invoke_view( 'unassigned_resources', array( $plugins, array(), 'wp-store/wp-store.php' ) )
		);
	}

	/**
	 * Theme source ownership follows the same assignment and removal lifecycle as plugins.
	 *
	 * @return void
	 */
	public function test_theme_warning_disappears_after_assignment_and_returns_after_unassignment() {
		$themes = array( 'example-theme' => 'Example Theme' );
		$this->assertCount(
			1,
			$this->invoke_view( 'unassigned_resources', array( array(), $themes, 'wp-store/wp-store.php' ) )
		);

		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => $this->source['id'],
					'repo_full_name' => 'ExampleOrg/example-theme',
					'type'           => 'theme',
					'slug'           => 'example-theme',
					'stylesheet'     => 'example-theme',
				)
			)
		);
		$this->assertCount(
			0,
			$this->invoke_view( 'unassigned_resources', array( array(), $themes, 'wp-store/wp-store.php' ) )
		);

		WP_Store_Manifest::remove( 'theme', 'example-theme' );
		$this->assertCount(
			1,
			$this->invoke_view( 'unassigned_resources', array( array(), $themes, 'wp-store/wp-store.php' ) )
		);
	}

	/**
	 * WP Store itself is covered by its built-in updater and is never listed as unassigned.
	 *
	 * @return void
	 */
	public function test_wp_store_plugin_is_excluded_from_unassigned_resources() {
		$plugins = array(
			'wp-store/wp-store.php' => array( 'Name' => 'WP Store' ),
		);
		$this->assertCount(
			0,
			$this->invoke_view( 'unassigned_resources', array( $plugins, array(), 'wp-store/wp-store.php' ) )
		);
	}

	/**
	 * A GitHub assignment remains the displayed source when the administrator blocks WP.org offers.
	 *
	 * @return void
	 */
	public function test_blocked_github_plugin_displays_only_its_canonical_repository_source() {
		$mapping = array(
			'source_id'      => $this->source['id'],
			'repo_full_name' => 'ExampleOrg/wp-security',
		);

		$this->assertSame(
			'ExampleOrg/wp-security',
			$this->invoke_view( 'installed_plugin_source_label', array( $mapping, true ) )
		);
	}

	/**
	 * An explicit WordPress.org assignment uses the provider name, not a repository-shaped label.
	 *
	 * @return void
	 */
	public function test_blocked_wordpress_org_plugin_displays_wordpress_org_source() {
		$mapping = array(
			'source_id'      => 'wordpress.org',
			'repo_full_name' => 'wordpress.org/wp-security',
		);

		$this->assertSame(
			'WordPress.org',
			$this->invoke_view( 'installed_plugin_source_label', array( $mapping, true ) )
		);
		$this->assertSame(
			'WordPress.org',
			$this->invoke_view( 'source_label', array( $mapping, 'Fallback' ) )
		);
	}

	/**
	 * An intentionally managed plugin stays distinct from a genuinely unassigned plugin.
	 *
	 * @return void
	 */
	public function test_installed_plugin_source_label_distinguishes_blocked_and_unassigned_plugins() {
		$this->assertSame(
			'Własna wtyczka',
			$this->invoke_view( 'installed_plugin_source_label', array( null, true ) )
		);
		$this->assertSame(
			'Nieprzypisano',
			$this->invoke_view( 'installed_plugin_source_label', array( null, false ) )
		);
	}

	/**
	 * Theme and update rows share canonical source labels for both supported providers.
	 *
	 * @return void
	 */
	public function test_source_label_is_consistent_for_github_and_wordpress_org_resources() {
		$github = array(
			'source_id'      => $this->source['id'],
			'repo_full_name' => 'ExampleOrg/example-theme',
		);
		$wporg  = array(
			'source_id'      => 'wordpress.org',
			'repo_full_name' => 'wordpress.org/example-theme',
		);

		$this->assertSame( 'ExampleOrg/example-theme', $this->invoke_view( 'source_label', array( $github, 'Fallback' ) ) );
		$this->assertSame( 'WordPress.org', $this->invoke_view( 'source_label', array( $wporg, 'Fallback' ) ) );
		$this->assertSame( 'Fallback', $this->invoke_view( 'source_label', array( null, 'Fallback' ) ) );
	}
	/**
	 * Exact WordPress.org plugin slug resolves to a first-class source candidate.
	 *
	 * @return void
	 */
	public function test_wordpress_org_plugin_candidate_requires_an_exact_directory_slug() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'site-kit-by-google',
			'name' => 'Site Kit by Google',
		);
		$candidate = WP_Store_Sources::wordpress_org_plugin_candidate( 'site-kit-by-google', true );

		$this->assertIsArray( $candidate );
		$this->assertSame( 'wordpress.org', $candidate['source_id'] );
		$this->assertSame( 'wordpress.org/site-kit-by-google', $candidate['repo_full_name'] );
		$this->assertSame( 'site-kit-by-google', $GLOBALS['wp_store_test_api_args']['slug'] );
		$this->assertSame( 'plugin_information', $GLOBALS['wp_store_test_api_action'] );
	}

	/**
	 * Do not map a plugin when the WordPress.org API returns a different slug.
	 *
	 * @return void
	 */
	public function test_wordpress_org_plugin_candidate_rejects_a_different_directory_slug() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'different-plugin',
			'name' => 'A different plugin',
		);

		$this->assertFalse( WP_Store_Sources::wordpress_org_plugin_candidate( 'site-kit-by-google', true ) );
	}

	/**
	 * An unassigned installed plugin menu offers WordPress.org as a valid provider.
	 *
	 * @return void
	 */
	public function test_unassigned_installed_plugin_menu_offers_wordpress_org_assignment() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'wp-security',
			'name' => 'WP Security',
		);
		if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
			define( 'WP_PLUGIN_DIR', sys_get_temp_dir() . '/wp-store-test-plugins' );
		}
		if ( ! is_dir( WP_PLUGIN_DIR . '/custom-dir' ) ) {
			mkdir( WP_PLUGIN_DIR . '/custom-dir', 0777, true );
		}
		file_put_contents( WP_PLUGIN_DIR . '/custom-dir/wp-security.php', '<?php /* Plugin Name: WP Security */' );
		$menu = new ReflectionMethod( 'WP_Store_Views', 'overflow_menu' );
		$menu->setAccessible( true );
		ob_start();
		$menu->invoke( null, 'plugin', 'custom-dir/wp-security.php', null, 'wp-security', false );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'wordpress.org|wordpress.org/wp-security', $html );
		$this->assertStringContainsString( 'WordPress.org', $html );
	}

	/**
	 * A verified WordPress.org assignment persists canonical provider ownership.
	 *
	 * @return void
	 */
	public function test_wordpress_org_plugin_assignment_persists_the_canonical_mapping() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'site-kit-by-google',
			'name' => 'Site Kit by Google',
		);
		$candidate = WP_Store_Sources::wordpress_org_plugin_candidate( 'site-kit-by-google', true );
		$this->assertIsArray( $candidate );
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => $candidate['source_id'],
					'repo_full_name' => $candidate['repo_full_name'],
					'type'           => 'plugin',
					'slug'           => $candidate['slug'],
					'plugin_file'    => 'site-kit-by-google/google-site-kit.php',
					'source_pinned'  => true,
				)
			)
		);
		$mapping = WP_Store_Manifest::by_file( 'site-kit-by-google/google-site-kit.php' );

		$this->assertSame( 'wordpress.org', $mapping['source_id'] );
		$this->assertSame( 'wordpress.org/site-kit-by-google', $mapping['repo_full_name'] );
		$this->assertSame( 'site-kit-by-google', $mapping['slug'] );
	}

	/**
	 * A WordPress.org assignment is not offered when the API confirms another slug.
	 *
	 * @return void
	 */
	public function test_wordpress_org_plugin_slug_mismatch_does_not_create_a_candidate() {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'not-site-kit',
			'name' => 'Unrelated plugin',
		);
		$this->assertFalse( WP_Store_Sources::wordpress_org_plugin_candidate( 'site-kit-by-google', true ) );
		$this->assertNull( WP_Store_Manifest::by_file( 'site-kit-by-google/google-site-kit.php' ) );
	}

	/**
	 * An existing GitHub assignment remains authoritative when the directory has a matching slug.
	 *
	 * @return void
	 */
	public function test_github_owned_plugin_is_not_relabelled_as_wordpress_org() {
		$this->assertTrue(
			WP_Store_Manifest::put(
				array(
					'source_id'      => $this->source['id'],
					'repo_full_name' => 'ExampleOrg/site-kit-by-google',
					'type'           => 'plugin',
					'slug'           => 'site-kit-by-google',
					'plugin_file'    => 'site-kit-by-google/google-site-kit.php',
				)
			)
		);
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'slug' => 'site-kit-by-google',
			'name' => 'Site Kit by Google',
		);
		$menu = new ReflectionMethod( 'WP_Store_Views', 'overflow_menu' );
		$menu->setAccessible( true );
		ob_start();
		$menu->invoke(
			null,
			'plugin',
			'site-kit-by-google/google-site-kit.php',
			WP_Store_Manifest::by_file( 'site-kit-by-google/google-site-kit.php' ),
			'site-kit-by-google',
			false
		);
		$html = ob_get_clean();

		$this->assertStringNotContainsString( 'wordpress.org|wordpress.org/site-kit-by-google', $html );
	}

	/**
	 * Exact WordPress.org update slugs are exposed as candidates without persisting ownership.
	 *
	 * @return void
	 */
	public function test_index_suggests_wordpress_org_for_an_exact_native_update_slug() {
		$index_property = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index_property->setAccessible( true );
		$index_property->setValue( null, array() );
		$GLOBALS['wp_store_test_plugins'] = array(
			'custom-dir/wp-security.php' => array(
				'Name'    => 'WP Security',
				'Author'  => 'Mariusz Jarota',
				'Version' => '1.5.14',
			),
		);
		$GLOBALS['wp_store_test_site_transients']['update_plugins'] = (object) array(
			'no_update' => array(
				'custom-dir/wp-security.php' => (object) array(
					'slug' => 'wp-security',
				),
			),
		);
		$index = new ReflectionMethod( 'WP_Store_Views', 'installed_index' );
		$index->setAccessible( true );
		$map = $index->invoke( null, 'plugin' );
		$key = '__wp_store_repo_' . md5( 'wordpress.org|wordpress.org/wp-security' );

		$this->assertArrayHasKey( $key, $map );
		$this->assertSame( 'custom-dir/wp-security.php', $map[ $key ]['file'] );
		$this->assertTrue( $map[ $key ]['source_candidate'] );
		$this->assertNull( WP_Store_Manifest::by_file( 'custom-dir/wp-security.php' ) );
	}

}
