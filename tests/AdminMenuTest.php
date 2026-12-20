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
		$GLOBALS['wp_store_test_admin_menu']   = array(
			'removed' => array(),
			'added'   => array(),
		);
		$GLOBALS['wp_store_test_actions']      = array();
		$GLOBALS['wp_store_test_capabilities'] = array(
			'activate_plugins' => true,
			'manage_options'   => true,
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
		unset( $GLOBALS['wp_store_test_actions'], $GLOBALS['wp_store_test_capabilities'] );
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
	 * Register the admin-bar callback independently of dashboard-only hooks.
	 *
	 * @return void
	 */
	public function test_admin_bar_hook_is_registered_for_frontend_and_backend(): void {
		WP_Store_Admin::init_admin_bar();

		$this->assertSame(
			array( 'admin_bar_menu', array( WP_Store_Admin::class, 'admin_bar_menu' ), 999, 1 ),
			$GLOBALS['wp_store_test_actions'][0]
		);
	}

	/**
	 * Route the core Plugins node to WP-Store and remove the redundant native route.
	 *
	 * @return void
	 */
	public function test_admin_bar_plugins_node_uses_registered_store_page_and_removes_native_route(): void {
		$admin_bar = new class() {
			/**
			 * Captured admin-bar nodes.
			 *
			 * @var array
			 */
			public $nodes = array();

			/**
			 * Read a node by ID.
			 *
			 * @param string $id Node ID.
			 * @return object|false
			 */
			public function get_node( $id ) {
				return isset( $this->nodes[ $id ] ) ? $this->nodes[ $id ] : false;
			}

			/**
			 * Add or replace a node.
			 *
			 * @param array $args Node arguments.
			 * @return void
			 */
			public function add_node( $args ) {
				$this->nodes[ $args['id'] ] = (object) $args;
			}

			/**
			 * Remove a node by ID.
			 *
			 * @param string $id Node ID.
			 * @return void
			 */
			public function remove_node( $id ) {
				unset( $this->nodes[ $id ] );
			}
		};
		$admin_bar->add_node(
			array(
				'parent' => 'site-name',
				'id'     => 'wp-store-native-plugins',
				'title'  => 'Natywne wtyczki',
				'href'   => 'https://example.test/wp-admin/plugins.php',
			)
		);
		$admin_bar->add_node(
			array(
				'parent' => 'site-name',
				'id'     => 'plugins',
				'title'  => 'Plugins',
				'href'   => 'https://example.test/wp-admin/plugins.php',
				'group'  => false,
				'meta'   => array( 'class' => 'original-core-node' ),
			)
		);

		WP_Store_Admin::admin_bar_menu( $admin_bar );

		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=wp-store', $admin_bar->get_node( 'plugins' )->href );
		$this->assertSame( 'Plugins', $admin_bar->get_node( 'plugins' )->title );
		$this->assertSame( array( 'class' => 'original-core-node' ), $admin_bar->get_node( 'plugins' )->meta );
		$this->assertCount(
			1,
			$admin_bar->nodes,
			'only the WP-Store-routed Plugins node remains in the site menu'
		);
		$this->assertFalse( $admin_bar->get_node( 'wp-store-native-plugins' ) );
	}

	/**
	 * Do not redirect users who cannot access the WP-Store management page.
	 *
	 * @return void
	 */
	public function test_admin_bar_keeps_native_plugins_link_for_users_without_manage_options(): void {
		$GLOBALS['wp_store_test_capabilities']['manage_options'] = false;
		$admin_bar = new class() {
			/**
			 * Captured admin-bar nodes.
			 *
			 * @var array
			 */
			public $nodes = array();

			/**
			 * Read a node by ID.
			 *
			 * @param string $id Node ID.
			 * @return object|false
			 */
			public function get_node( $id ) {
				return isset( $this->nodes[ $id ] ) ? $this->nodes[ $id ] : false;
			}

			/**
			 * Add or replace a node.
			 *
			 * @param array $args Node arguments.
			 * @return void
			 */
			public function add_node( $args ) {
				$this->nodes[ $args['id'] ] = (object) $args;
			}

			/**
			 * Remove a node by ID.
			 *
			 * @param string $id Node ID.
			 * @return void
			 */
			public function remove_node( $id ) {
				unset( $this->nodes[ $id ] );
			}
		};
		$admin_bar->add_node(
			array(
				'parent' => 'site-name',
				'id'     => 'wp-store-native-plugins',
				'title'  => 'Natywne wtyczki',
				'href'   => 'https://example.test/wp-admin/plugins.php',
			)
		);
		$admin_bar->add_node(
			array(
				'parent' => 'site-name',
				'id'     => 'plugins',
				'title'  => 'Plugins',
				'href'   => 'https://example.test/wp-admin/plugins.php',
			)
		);

		WP_Store_Admin::admin_bar_menu( $admin_bar );

		$this->assertSame( 'https://example.test/wp-admin/plugins.php', $admin_bar->get_node( 'plugins' )->href );
		$this->assertFalse( $admin_bar->get_node( 'wp-store-native-plugins' ) );
	}

	/**
	 * Do nothing when WordPress has not registered its Plugins node.
	 *
	 * @return void
	 */
	public function test_admin_bar_does_not_create_plugins_entry_when_core_node_is_missing(): void {
		$admin_bar = new class() {
			/**
			 * Captured admin-bar nodes.
			 *
			 * @var array
			 */
			public $nodes = array();

			/**
			 * Read a node by ID.
			 *
			 * @param string $id Node ID.
			 * @return object|false
			 */
			public function get_node( $id ) {
				return isset( $this->nodes[ $id ] ) ? $this->nodes[ $id ] : false;
			}

			/**
			 * Add or replace a node.
			 *
			 * @param array $args Node arguments.
			 * @return void
			 */
			public function add_node( $args ) {
				$this->nodes[ $args['id'] ] = (object) $args;
			}
		};

		WP_Store_Admin::admin_bar_menu( $admin_bar );

		$this->assertSame( array(), $admin_bar->nodes );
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
