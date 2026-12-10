<?php
/**
 * ZIP validator unit tests.
 *
 * @package WP_Store
 */
use PHPUnit\Framework\TestCase;
/**
 * Tests package validation.
 */
final class WPStoreZipTest extends TestCase {
 /**
  * Reject arbitrary non-ZIP files.
  *
  * @return void
  */
 public function test_rejects_non_zip_input() {
  $file = tempnam(sys_get_temp_dir(), 'wpstore');
  file_put_contents($file, 'not a zip');
  $this->assertInstanceOf(WP_Error::class, WP_Store_Zip::validate($file));
  unlink($file);
 }
}
