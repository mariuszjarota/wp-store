<?php
/**
 * Update directory normalization regression tests (issue #60).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-admin/includes/file.php';

/**
 * Ensures an update lands in the installed plugin directory.
 */
final class WP_Store_Normalize_Update_Test extends TestCase {
	/**
	 * Temporary upgrade working directory.
	 *
	 * @var string
	 */
	private $remote;

	/**
	 * Create an extraction directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']    = array();
		$GLOBALS['wp_store_test_transients'] = array();
		$this->remote                        = sys_get_temp_dir() . '/wps-normalize-' . uniqid();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Disposable fixture.
		mkdir( $this->remote . '/wp-store-1.9.2', 0777, true );
	}

	/**
	 * Remove the extraction directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( glob( $this->remote . '/*' ) as $dir ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Disposable fixture.
			rmdir( $dir );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Disposable fixture.
		rmdir( $this->remote );
	}

	/**
	 * WP Store has no manifest entry, yet its update must keep the wp-store directory.
	 *
	 * @return void
	 */
	public function test_self_update_is_renamed_to_the_installed_directory() {
		$result = WP_Store_Zip::normalize(
			$this->remote . '/wp-store-1.9.2',
			$this->remote . '/',
			null,
			array(
				'action' => 'update',
				'type'   => 'plugin',
				'plugin' => 'wp-store/wp-store.php',
			)
		);

		$this->assertSame( realpath( $this->remote ) . '/wp-store/', $result );
		$this->assertDirectoryExists( $this->remote . '/wp-store' );
	}

	/**
	 * Updates of unrelated plugins are left alone.
	 *
	 * @return void
	 */
	public function test_unrelated_plugin_update_is_untouched() {
		$source = $this->remote . '/wp-store-1.9.2';

		$result = WP_Store_Zip::normalize(
			$source,
			$this->remote . '/',
			null,
			array(
				'action' => 'update',
				'type'   => 'plugin',
				'plugin' => 'other/other.php',
			)
		);

		$this->assertSame( $source, $result );
	}
}
