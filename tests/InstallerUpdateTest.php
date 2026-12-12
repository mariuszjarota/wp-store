<?php
/**
 * Plugin update activation-state regression tests (issue #60).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-admin/includes/plugin.php';
require_once __DIR__ . '/wp-admin/includes/class-wp-upgrader.php';

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Grant every capability in tests.
	 *
	 * @return bool
	 */
	function current_user_can() {
		return true;
	}
}
if ( ! function_exists( 'validate_file' ) ) {
	/**
	 * Accept every path in tests.
	 *
	 * @return int
	 */
	function validate_file() {
		return 0;
	}
}
if ( ! function_exists( 'is_multisite' ) ) {
	/**
	 * Single-site tests.
	 *
	 * @return bool
	 */
	function is_multisite() {
		return false;
	}
}
if ( ! function_exists( 'do_action' ) ) {
	/**
	 * Ignore actions in tests.
	 *
	 * @return void
	 */
	function do_action() {}
}
require_once dirname( __DIR__ ) . '/includes/class-wp-store-installer.php';

/**
 * Ensures updates never leave an active plugin deactivated.
 */
final class WP_Store_Installer_Update_Test extends TestCase {
	const PLUGIN = 'example/example.php';

	/**
	 * Reset the fake plugin environment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']        = array( 'active_plugins' => array( self::PLUGIN ) );
		$GLOBALS['wp_store_test_plugin_files']   = array( self::PLUGIN );
		$GLOBALS['wp_store_test_activations']    = array();
		$GLOBALS['wp_store_test_activate_error'] = false;
		$GLOBALS['wp_store_test_upgrade_result'] = true;
	}

	/**
	 * An active plugin is active again after a successful update.
	 *
	 * @return void
	 */
	public function test_active_plugin_stays_active_after_update() {
		$this->assertTrue( WP_Store_Installer::update( 'plugin', self::PLUGIN ) );
		$this->assertTrue( is_plugin_active( self::PLUGIN ) );
	}

	/**
	 * A failed update must still restore the activation state.
	 *
	 * @return void
	 */
	public function test_failed_update_restores_activation_and_returns_the_error() {
		$GLOBALS['wp_store_test_upgrade_result'] = new WP_Error( 'copy_failed', 'Could not copy file.' );

		$result = WP_Store_Installer::update( 'plugin', self::PLUGIN );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'copy_failed', $result->get_error_code() );
		$this->assertTrue( is_plugin_active( self::PLUGIN ) );
	}

	/**
	 * An upgrader that returns false is handled the same way.
	 *
	 * @return void
	 */
	public function test_false_upgrade_result_restores_activation() {
		$GLOBALS['wp_store_test_upgrade_result'] = false;

		$this->assertInstanceOf( WP_Error::class, WP_Store_Installer::update( 'plugin', self::PLUGIN ) );
		$this->assertTrue( is_plugin_active( self::PLUGIN ) );
	}

	/**
	 * An inactive plugin must not be activated by an update.
	 *
	 * @return void
	 */
	public function test_inactive_plugin_is_not_activated() {
		$GLOBALS['wp_store_test_options']['active_plugins'] = array();

		$this->assertTrue( WP_Store_Installer::update( 'plugin', self::PLUGIN ) );
		$this->assertFalse( is_plugin_active( self::PLUGIN ) );
		$this->assertSame( array(), $GLOBALS['wp_store_test_activations'] );
	}

	/**
	 * Missing plugin files give a clear error instead of a blind activation attempt.
	 *
	 * @return void
	 */
	public function test_missing_files_report_a_clear_error() {
		$GLOBALS['wp_store_test_plugin_files'] = array();

		$result = WP_Store_Installer::update( 'plugin', self::PLUGIN );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wp_store_update_missing_files', $result->get_error_code() );
		$this->assertSame( array(), $GLOBALS['wp_store_test_activations'] );
	}

	/**
	 * A reactivation failure is surfaced rather than swallowed.
	 *
	 * @return void
	 */
	public function test_reactivation_failure_is_reported() {
		$GLOBALS['wp_store_test_activate_error'] = true;

		$result = WP_Store_Installer::update( 'plugin', self::PLUGIN );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'plugin_fatal', $result->get_error_code() );
	}
}
