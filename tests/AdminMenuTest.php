<?php
/**
 * WP Store admin navigation regression tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require dirname( __DIR__ ) . '/includes/class-wp-store-admin.php';

/**
 * Ensure the top-level Plugins entry opens WP Store directly.
 */
final class WP_Store_Admin_Menu_Test extends TestCase {
	/**
	 * Reset captured menu registrations.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_admin_menu'] = array(
			'removed' => array(),
			'added'   => array(),
		);
	}

	/**
	 * Replace the native Plugins menu with the WP Store catalog.
	 *
	 * @return void
	 */
	public function test_store_replaces_the_native_plugins_menu(): void {
		WP_Store_Admin::menu();

		$this->assertSame( array( 'plugins.php' ), $GLOBALS['wp_store_test_admin_menu']['removed'] );
		$this->assertCount( 1, $GLOBALS['wp_store_test_admin_menu']['added'] );
		$this->assertSame( 'Wtyczki', $GLOBALS['wp_store_test_admin_menu']['added'][0][0] );
		$this->assertSame( 'Wtyczki', $GLOBALS['wp_store_test_admin_menu']['added'][0][1] );
		$this->assertSame( 'wp-store', $GLOBALS['wp_store_test_admin_menu']['added'][0][3] );
	}
}
