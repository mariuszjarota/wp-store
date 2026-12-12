<?php
/**
 * WordPress filesystem test doubles.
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

/**
 * Initialize the test filesystem.
 *
 * @return bool
 */
function WP_Filesystem() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	$GLOBALS['wp_filesystem'] = new WP_Store_Test_Filesystem();
	return true;
}

if ( ! function_exists( 'trailingslashit' ) ) {
	/**
	 * Append a single trailing slash.
	 *
	 * @param string $value Path.
	 * @return string
	 */
	function trailingslashit( $value ) {
		return rtrim( $value, '/\\' ) . '/';
	}
}

if ( ! function_exists( 'wp_normalize_path' ) ) {
	/**
	 * Normalize directory separators.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	function wp_normalize_path( $path ) {
		return str_replace( '\\', '/', $path );
	}
}
