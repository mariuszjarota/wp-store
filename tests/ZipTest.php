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
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary test fixture.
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
		$this->assertSame( 'sample-plugin', WP_Store_Zip::validate( $file, 'plugin', 'sample-plugin', 'sample-plugin/sample-plugin.php' ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary test fixture.
		unlink( $file );
	}
	/**
	 * Reject an archive whose Plugin Name header is in a different entry file.
	 *
	 * @return void
	 */
	public function test_rejects_plugin_archive_without_the_installed_entry_file() {
		$file = tempnam( sys_get_temp_dir(), 'wpstore' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::OVERWRITE );
		$zip->addFromString( 'sample-plugin/renamed.php', "<?php\n/*\nPlugin Name: Sample Plugin\n*/\n" );
		$zip->close();

		$result = WP_Store_Zip::validate( $file, 'plugin', 'sample-plugin', 'sample-plugin/sample-plugin.php' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wp_store_zip_plugin_file', $result->get_error_code() );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary test fixture.
		unlink( $file );
	}

	/**
	 * Reject symbolic links in an otherwise valid plugin archive.
	 *
	 * @return void
	 */
	public function test_rejects_symbolic_links() {
		$file = tempnam( sys_get_temp_dir(), 'wpstore' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::OVERWRITE );
		$zip->addFromString( 'sample-plugin/sample-plugin.php', "<?php\n/*\nPlugin Name: Sample Plugin\n*/\n" );
		$zip->addFromString( 'sample-plugin/link', 'target' );
		$zip->setExternalAttributesName( 'sample-plugin/link', ZipArchive::OPSYS_UNIX, 0120777 << 16 );
		$zip->close();
		$this->assertInstanceOf( WP_Error::class, WP_Store_Zip::validate( $file ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary test fixture.
		unlink( $file );
	}

	/**
	 * Reject PHP files with syntax errors without executing the code.
	 *
	 * @return void
	 */
	public function test_rejects_invalid_php_syntax() {
		$file = tempnam( sys_get_temp_dir(), 'wpstore' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::OVERWRITE );
		$zip->addFromString( 'broken-plugin/broken.php', "<?php\n/*\nPlugin Name: Broken\n*/\nfunction (\n" );
		$zip->close();
		$this->assertInstanceOf( WP_Error::class, WP_Store_Zip::validate( $file ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary test fixture.
		unlink( $file );
	}
	/**
	 * Validate a repository entry file whose filename differs from the installed plugin.
	 *
	 * The extraction normalizer restores the installed filename after this validation.
	 *
	 * @return void
	 */
	public function test_accepts_repository_entry_filename_different_from_installed_plugin_file() {
		$file = tempnam( sys_get_temp_dir(), 'wpstore' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::OVERWRITE );
		$zip->addFromString( 'security-suite/repo-main.php', "<?php\n/*\nPlugin Name: WP Security\nVersion: 1.5.14\n*/\n" );
		$zip->close();

		$this->assertSame(
			'security-suite',
			WP_Store_Zip::validate( $file, 'plugin', 'security-suite', 'repo-main.php' )
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary test fixture.
		unlink( $file );
	}
	/**
	 * Require a valid WordPress theme entry point in addition to style.css.
	 *
	 * @return void
	 */
	public function test_accepts_classic_and_block_theme_archives() {
		$file = tempnam( sys_get_temp_dir(), 'wpstore' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::OVERWRITE );
		$zip->addFromString( 'sample-theme/style.css', "/*\\nTheme Name: Sample Theme\\n*/\\n" );
		$zip->addFromString( 'sample-theme/index.php', "<?php\\n" );
		$zip->close();
		$this->assertSame( 'sample-theme', WP_Store_Zip::validate( $file, 'theme', 'sample-theme' ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary ZIP fixture.
		unlink( $file );

		$file = tempnam( sys_get_temp_dir(), 'wpstore' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::OVERWRITE );
		$zip->addFromString( 'block-theme/style.css', "/*\\nTheme Name: Block Theme\\n*/\\n" );
		$zip->addFromString( 'block-theme/templates/index.html', '<!-- wp:template-part {"slug":"header"} /-->' );
		$zip->close();
		$this->assertSame( 'block-theme', WP_Store_Zip::validate( $file, 'theme', 'block-theme' ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary ZIP fixture.
		unlink( $file );
	}

	/**
	 * Reject theme metadata without a WordPress theme entry point.
	 *
	 * @return void
	 */
	public function test_rejects_theme_archive_without_entry_point() {
		$file = tempnam( sys_get_temp_dir(), 'wpstore' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::OVERWRITE );
		$zip->addFromString( 'incomplete-theme/style.css', "/*\\nTheme Name: Incomplete Theme\\n*/\\n" );
		$zip->close();

		$result = WP_Store_Zip::validate( $file, 'theme', 'incomplete-theme' );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wp_store_zip_theme_structure', $result->get_error_code() );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary ZIP fixture.
		unlink( $file );
	}

}
