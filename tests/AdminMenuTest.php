<?php
/**
 * WP Store admin navigation regression tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require dirname( __DIR__ ) . '/includes/class-wp-store-admin.php';

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Deliberate WordPress admin API test doubles.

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
