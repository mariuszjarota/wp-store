<?php
/**
 * ZIP validator unit tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests ZIP package validation.
 */
final class WP_Store_Zip_Test extends TestCase {
	/**
	 * Reject arbitrary non-ZIP files.
	 *
	 * @return void
	 */
	public function test_rejects_non_zip_input() {
		$file = tempnam( sys_get_temp_dir(), 'wpstore' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Create a disposable malformed ZIP fixture.
		file_put_contents( $file, 'not a zip' );
		$this->assertInstanceOf( WP_Error::class, WP_Store_Zip::validate( $file ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary test fixture.
		unlink( $file );
	}

	/**
	 * Reject Zip Slip entries.
	 *
	 * @return void
	 */
	public function test_rejects_path_traversal() {
		$file = tempnam( sys_get_temp_dir(), 'wpstore' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::OVERWRITE );
		$zip->addFromString( '../evil.php', '<?php echo 1;' );
		$zip->close();
		$this->assertInstanceOf( WP_Error::class, WP_Store_Zip::validate( $file ) );
		unlink( $file );
	}

	/**
	 * Accept a valid plugin archive with one top-level directory.
	 *
	 * @return void
	 */
	public function test_accepts_valid_plugin_archive() {
		$file = tempnam( sys_get_temp_dir(), 'wpstore' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::OVERWRITE );
		$zip->addFromString( 'sample-plugin/sample-plugin.php', "<?php\n/*\nPlugin Name: Sample Plugin\nVersion: 1.0.0\n*/\n" );
		$zip->close();
		$this->assertSame( 'sample-plugin', WP_Store_Zip::validate( $file, 'plugin' ) );
		unlink( $file );
	}
}
