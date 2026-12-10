<?php
/**
 * WP Store admin navigation regression tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require dirname( __DIR__ ) . '/includes/class-wp-store-admin.php';

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Deliberate WordPress admin API test doubles.

$GLOBALS['wp_store_test_admin_menu'] = array();

/**
 * Record submenu removal for the isolated admin-menu test.
 *
 * @param string $parent Parent menu slug.
 * @param string $menu_slug Submenu slug.
 * @return bool
 */
function remove_submenu_page( $parent, $menu_slug ) {
	$GLOBALS['wp_store_test_admin_menu']['removed'][] = array( $parent, $menu_slug );
	return true;
}

/**
 * Record submenu registration for the isolated admin-menu test.
 *
 * @param string   $parent Parent menu slug.
 * @param string   $page_title Page title.
 * @param string   $menu_title Menu title.
 * @param string   $capability Required capability.
 * @param string   $menu_slug Submenu slug.
 * @param callable $callback Page callback.
 * @return string
 */
function add_submenu_page( $parent, $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
	$GLOBALS['wp_store_test_admin_menu']['added'][] = array( $parent, $page_title, $menu_title, $capability, $menu_slug, $callback );
	return 'plugins_page_' . $menu_slug;
}

/**
 * Ensure WP Store replaces only the native Add Plugins entry.
 */
final class WP_Store_Admin_Menu_Test extends TestCase {
	/**
	 * Reset captured menu registrations.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_admin_menu'] = array();
	}

	/**
	 * Keep the Plugins parent, installed plugins and unrelated submenus intact.
	 *
	 * @return void
	 */
	public function test_store_replaces_only_the_native_add_plugins_submenu() {
		WP_Store_Admin::menu();

		$this->assertSame(
			array( array( 'plugins.php', 'plugin-install.php' ) ),
			$GLOBALS['wp_store_test_admin_menu']['removed']
		);
		$this->assertCount( 1, $GLOBALS['wp_store_test_admin_menu']['added'] );
		$this->assertSame( 'plugins.php', $GLOBALS['wp_store_test_admin_menu']['added'][0][0] );
		$this->assertSame( 'WP Store', $GLOBALS['wp_store_test_admin_menu']['added'][0][1] );
		$this->assertSame( 'Dodaj wtyczkę', $GLOBALS['wp_store_test_admin_menu']['added'][0][2] );
		$this->assertSame( 'wp-store', $GLOBALS['wp_store_test_admin_menu']['added'][0][4] );
	}
}
