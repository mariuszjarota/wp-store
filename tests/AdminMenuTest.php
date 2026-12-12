<?php
/**
 * WP Store admin navigation regression tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-wp-store-admin.php';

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
		unset( $GLOBALS['submenu'] );
	}

	/**
	 * Leave no menu global behind for other tests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['submenu'] );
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

	/**
	 * Pages other plugins add under Plugins stay reachable from the WP Store menu (#37).
	 *
	 * @return void
	 */
	public function test_submenu_pages_of_other_plugins_are_kept(): void {
		$GLOBALS['submenu'] = array(
			'plugins.php' => array(
				5  => array( 'Zainstalowane wtyczki', 'activate_plugins', 'plugins.php' ),
				10 => array( 'Dodaj nową', 'install_plugins', 'plugin-install.php' ),
				15 => array( 'Edytor', 'edit_plugins', 'plugin-editor.php' ),
				20 => array( 'Foo Ustawienia', 'manage_options', 'foo-settings', 'Foo Settings Page' ),
				25 => array( 'Bar', 'edit_posts', 'bar-tools' ),
				30 => array( 'Plik', 'manage_options', 'baz/admin.php' ),
			),
		);

		WP_Store_Admin::menu();

		$subs = array_values(
			array_filter(
				$GLOBALS['wp_store_test_admin_menu']['added'],
				static function ( $item ) {
					return 'wp-store' === $item[0];
				}
			)
		);
		$this->assertCount( 3, $subs, 'only the three non-native entries are carried over' );
		$this->assertSame( array( 'wp-store', 'Foo Settings Page', 'Foo Ustawienia', 'manage_options', 'plugins.php?page=foo-settings', '' ), $subs[0] );
		$this->assertSame( 'Bar', $subs[1][1], 'page title falls back to the menu title' );
		$this->assertSame( 'edit_posts', $subs[1][3], 'the original capability is preserved' );
		$this->assertSame( 'plugins.php?page=bar-tools', $subs[1][4] );
		$this->assertSame( 'baz/admin.php', $subs[2][4], 'a file link is kept as it is' );
		$this->assertSame(
			array( 'foo-settings', 'bar-tools', 'baz/admin.php' ),
			array_map(
				static function ( $item ) {
					return 'plugins.php?page=' === substr( $item[4], 0, 17 ) ? substr( $item[4], 17 ) : $item[4];
				},
				$subs
			),
			'the original ordering is preserved'
		);
	}

	/**
	 * Without foreign entries nothing extra is registered.
	 *
	 * @return void
	 */
	public function test_no_foreign_submenus_adds_nothing_extra(): void {
		$GLOBALS['submenu'] = array(
			'plugins.php' => array(
				5  => array( 'Zainstalowane wtyczki', 'activate_plugins', 'plugins.php' ),
				10 => array( 'Dodaj nową', 'install_plugins', 'plugin-install.php' ),
			),
		);

		WP_Store_Admin::menu();

		$this->assertCount( 1, $GLOBALS['wp_store_test_admin_menu']['added'] );
	}
}
