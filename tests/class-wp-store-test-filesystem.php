<?php
/**
 * Filesystem test double.
 *
 * @package WP_Store
 */

/**
 * Filesystem double backed by rename().
 */
class WP_Store_Test_Filesystem {
	/**
	 * Move a directory.
	 *
	 * @param string $from      Source.
	 * @param string $to        Target.
	 * @param bool   $overwrite Overwrite flag.
	 * @return bool
	 */
	public function move( $from, $to, $overwrite = false ) {
		unset( $overwrite );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Test double.
		return rename( $from, $to );
	}
}
