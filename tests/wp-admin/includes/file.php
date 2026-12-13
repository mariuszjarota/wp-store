<?php
/**
 * WordPress filesystem test doubles.
 *
 * @package WP_Store
 */

/**
 * Initialize the test filesystem.
 *
 * @return bool
 */
function WP_Filesystem() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	require_once dirname( __DIR__, 2 ) . '/class-wp-store-test-filesystem.php';
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Deliberate WordPress filesystem global double.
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
