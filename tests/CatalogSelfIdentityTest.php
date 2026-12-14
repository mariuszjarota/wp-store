<?php
/**
 * WP Store self-catalog identity and downgrade regression tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Ensures the catalog recognizes WP Store itself without a manifest mapping.
 */
final class WP_Store_Catalog_Self_Identity_Test extends TestCase {
	/**
	 * Reset WordPress fixtures and the per-request installed index.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']         = array( 'active_plugins' => array( 'wp-store/wp-store.php' ) );
		$GLOBALS['wp_store_test_transients']      = array();
		$GLOBALS['wp_store_test_site_transients'] = array();
		$GLOBALS['wp_store_test_plugins']         = array(
			'wp-store/wp-store.php' => array(
				'Name'    => 'WP Store',
				'Version' => '1.11.0',
			),
		);
		$GLOBALS['wp_store_test_release']         = array( 'tag_name' => 'v1.9.10' );
		$GLOBALS['wp_store_test_release_calls']   = 0;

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
	 * Build the self-repository catalog item using the real repository slug.
	 *
	 * @param string $repository Repository identity.
	 * @return array
	 */
	private function self_item( $repository = 'mariuszjarota/wp-store' ) {
		return array(
			'name'        => 'WP Store',
			'slug'        => 'wp-store',
			'author'      => 'Mariusz Jarota',
			'version'     => '1.9.10',
			'description' => 'WP Store catalog and updater.',
			'image'       => '',
			'tags'        => array(),
			'source'      => 'mariuszjarota',
			'repo'        => $repository,
			'private'     => false,
			'url'         => 'https://github.com/mariuszjarota/wp-store',
			'featured'    => array(
				'label'  => 'Recommended',
				'detail' => 'Regression fixture',
			),
		);
	}

	/**
	 * An installed 1.11.0 self plugin must not be offered as catalog 1.9.10.
	 *
	 * The installed basename is wp-store/wp-store.php while the repository slug
	 * is wp-store; the synthetic updater mapping is the authoritative bridge.
	 *
	 * @return void
	 */
	public function test_self_catalog_recognizes_exact_installed_file_and_never_offers_downgrade() {
		$item  = $this->self_item();
		$state = $this->invoke_view( 'state', array( $item, 'plugin' ) );

		$this->assertSame( array(), WP_Store_Manifest::all() );
		$this->assertTrue( $state['installed'] );
		$this->assertSame( 'wp-store/wp-store.php', $state['file'] );
		$this->assertSame( '1.11.0', $state['version'] );
		$this->assertSame( 'wp-store/wp-store.php', WP_Store_Updater::self_mapping()['plugin_file'] );

		$item = $this->invoke_view( 'reconcile_item_version', array( $item, $state ) );
		$this->assertSame( '1.11.0', $item['version'] );
		$this->assertSame( 'installed', $item['version_status'] );
		$this->assertTrue( $GLOBALS['wp_store_test_latest_version_force'] );
		$this->assertSame( '', $GLOBALS['wp_store_test_release_token'] );

		ob_start();
		$this->invoke_view( 'row', array( $item, 'plugin' ) );
		$row = ob_get_clean();
		$this->assertStringContainsString( '1.11.0', $row );
		$this->assertStringContainsString( 'Zainstalowana', $row );
		$this->assertStringNotContainsString( 'wp_store_install', $row );
		$this->assertStringNotContainsString( 'Pobierz', $row );

		ob_start();
		$this->invoke_view( 'hero', array( $item, 'plugin' ) );
		$hero = ob_get_clean();
		$this->assertStringContainsString( 'Aktywna', $hero );
		$this->assertStringNotContainsString( 'wp_store_install', $hero );
		$this->assertStringNotContainsString( 'Pobierz', $hero );

		$sheet = json_decode( $this->invoke_view( 'sheet_data', array( $item, 'plugin', $state ) ), true );
		$this->assertTrue( $sheet['installed'] );
		$this->assertSame( '1.11.0', $sheet['version'] );
		$this->assertSame( 'Zainstalowana', $sheet['versionStatusLabel'] );
		$this->assertSame( '1.11.0', $sheet['installedVersion'] );
	}

	/**
	 * Featured-pick ranking receives the same installed identity as catalog rows.
	 *
	 * @return void
	 */
	public function test_featured_picks_mark_the_self_repository_as_installed() {
		$item          = $this->self_item();
		$item['stars'] = 200;
		$picks         = $this->invoke_view(
			'featured_picks',
			array(
				'plugin',
				array( $item ),
				array(),
				'github',
				array( 'mariuszjarota' => array() ),
				false,
			)
		);

		$this->assertCount( 1, $picks );
		$this->assertTrue( $picks[0]['installed'] );
	}

	/**
	 * A verified release newer than the installed version remains an update.
	 *
	 * @return void
	 */
	public function test_self_catalog_keeps_a_genuine_newer_release_available() {
		$GLOBALS['wp_store_test_release'] = array( 'tag_name' => 'v1.11.2' );
		$item                             = $this->self_item();
		$state                            = $this->invoke_view( 'state', array( $item, 'plugin' ) );
		$item                             = $this->invoke_view( 'reconcile_item_version', array( $item, $state ) );

		$this->assertSame( '1.11.2', $item['version'] );
		$this->assertSame( 'available', $item['version_status'] );
	}

	/**
	 * Revalidate self metadata even when the stale catalog version equals the installed version.
	 *
	 * @return void
	 */
	public function test_self_catalog_finds_a_newer_release_when_cached_version_equals_installed() {
		$GLOBALS['wp_store_test_release'] = array( 'tag_name' => 'v1.11.2' );
		$item                             = $this->self_item();
		$item['version']                  = '1.11.0';
		$state                            = $this->invoke_view( 'state', array( $item, 'plugin' ) );
		$item                             = $this->invoke_view( 'reconcile_item_version', array( $item, $state ) );

		$this->assertSame( '1.11.2', $item['version'] );
		$this->assertSame( 'available', $item['version_status'] );
	}

	/**
	 * A short cooldown reuses the result and does not repeat failed or successful checks.
	 *
	 * @return void
	 */
	public function test_self_release_version_is_reused_during_the_revalidation_cooldown() {
		$first = WP_Store_Updater::self_release_version();
		$this->assertSame( '1.9.10', $first );
		$this->assertSame( 1, $GLOBALS['wp_store_test_release_calls'] );

		$GLOBALS['wp_store_test_release'] = array( 'tag_name' => 'v1.11.2' );
		$second                           = WP_Store_Updater::self_release_version();

		$this->assertSame( '1.9.10', $second );
		$this->assertSame( 1, $GLOBALS['wp_store_test_release_calls'] );
	}

	/**
	 * Missing or unavailable release metadata falls back to the installed version.
	 *
	 * @return void
	 */
	public function test_missing_self_release_metadata_never_falls_back_to_older_catalog_version() {
		$GLOBALS['wp_store_test_release'] = new WP_Error( 'github_unavailable', 'GitHub unavailable.' );
		$item                             = $this->self_item();
		$state                            = $this->invoke_view( 'state', array( $item, 'plugin' ) );
		$item                             = $this->invoke_view( 'reconcile_item_version', array( $item, $state ) );

		$this->assertSame( '1.11.0', $item['version'] );
		$this->assertSame( 'installed', $item['version_status'] );
	}

	/**
	 * A different repository with the same slug must not inherit WP Store's install.
	 *
	 * @return void
	 */
	public function test_same_slug_from_another_repository_is_not_claimed_as_self() {
		$item  = $this->self_item( 'AnotherOwner/wp-store' );
		$state = $this->invoke_view( 'state', array( $item, 'plugin' ) );

		$this->assertFalse( $state['installed'] );
		$this->assertSame( '', $state['file'] );
	}

	/**
	 * The exact self file remains discoverable when another plugin has the same derived slug.
	 *
	 * @return void
	 */
	public function test_self_file_survives_a_duplicate_derived_slug() {
		$GLOBALS['wp_store_test_plugins'] = array(
			'wp-store.php'          => array(
				'Name'    => 'Unrelated root plugin',
				'Version' => '0.1.0',
			),
			'wp-store/wp-store.php' => array(
				'Name'    => 'WP Store',
				'Version' => '1.11.0',
			),
		);
		$index                            = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$state = $this->invoke_view( 'state', array( $this->self_item(), 'plugin' ) );

		$this->assertTrue( $state['installed'] );
		$this->assertSame( 'wp-store/wp-store.php', $state['file'] );
		$this->assertSame( '1.11.0', $state['version'] );
	}

	/**
	 * The exact self repository is not installed when only a different plugin file exists.
	 *
	 * @return void
	 */
	public function test_self_repository_requires_the_exact_plugin_basename() {
		$GLOBALS['wp_store_test_plugins'] = array(
			'other-directory/wp-store.php' => array(
				'Name'    => 'WP Store',
				'Version' => '9.9.9',
			),
		);
		$index                            = new ReflectionProperty( 'WP_Store_Views', 'index' );
		$index->setAccessible( true );
		$index->setValue( null, array() );

		$state = $this->invoke_view( 'state', array( $this->self_item(), 'plugin' ) );

		$this->assertFalse( $state['installed'] );
		$this->assertSame( '', $state['file'] );
	}

	/**
	 * The Installed row resolves WP Store by its exact plugin file, not its colliding slug.
	 *
	 * @return void
	 */
	public function test_installed_row_uses_the_exact_self_state_entry() {
		$state = array(
			'wp-store'        => array(
				'file'    => 'wp-store.php',
				'version' => '0.1.0',
				'update'  => false,
			),
			'__wp_store_self' => array(
				'file'    => 'wp-store/wp-store.php',
				'version' => '1.12.1',
				'update'  => true,
			),
		);

		$row_state = $this->invoke_view( 'installed_plugin_state', array( 'wp-store/wp-store.php', 'wp-store', $state ) );

		$this->assertSame( 'wp-store/wp-store.php', $row_state['file'] );
		$this->assertSame( '1.12.1', $row_state['version'] );
		$this->assertTrue( $row_state['update'] );
	}

	/**
	 * The Updates row uses the real installed header and the self repository's selected release.
	 *
	 * @return void
	 */
	public function test_updates_row_keeps_self_installed_version_and_release_identity() {
		$GLOBALS['wp_store_test_options']    = array();
		$GLOBALS['wp_store_test_transients'] = array();
		$source                              = WP_Store_Sources::add( 'mariuszjarota' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'full'  => 'mariuszjarota/wp-store',
				'type'  => 'plugin',
				'image' => 'https://avatars.githubusercontent.com/u/365460294?v=4',
			),
		);
		$offer = (object) array(
			'new_version'      => '1.13.0',
			'url'              => 'https://github.com/mariuszjarota/wp-store/releases/tag/v1.13.0',
			'_wp_store_source' => true,
		);

		$row = $this->invoke_view(
			'plugin_update_row',
			array(
				'wp-store/wp-store.php',
				$offer,
				array(
					'Name'    => 'WP Store',
					'Version' => '1.12.1',
				),
			)
		);

		$this->assertSame( '1.12.1', $row['from'] );
		$this->assertSame( '1.13.0', $row['to'] );
		$this->assertSame( 'mariuszjarota/wp-store', $row['source'] );
		$this->assertSame( 'https://avatars.githubusercontent.com/u/365460294?v=4', $row['icon'] );
		$this->assertSame( 'wp-store/wp-store.php', $row['file'] );
	}

	/**
	 * The Updates screen receives the built-in self mapping instead of an absent manifest row.
	 *
	 * @return void
	 */
	public function test_updates_resolve_the_self_plugin_mapping_by_exact_basename() {
		$mapping = $this->invoke_view( 'plugin_update_mapping', array( 'wp-store/wp-store.php' ) );

		$this->assertSame( '__self', $mapping['source_id'] );
		$this->assertSame( 'mariuszjarota/wp-store', $mapping['repo_full_name'] );
		$this->assertSame( 'wp-store/wp-store.php', $mapping['plugin_file'] );
		$this->assertNull( $this->invoke_view( 'plugin_update_mapping', array( 'other/wp-store.php' ) ) );
	}
}
