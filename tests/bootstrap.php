<?php
/**
 * Minimal WordPress test doubles.
 *
 * @package WP_Store
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- These are deliberate WordPress core API test doubles.

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_STORE_ENCRYPTION_KEY', 'wp-store-phpunit-test-encryption-key' );

$GLOBALS['wp_store_test_options'] = array();

/**
 * Stub WordPress action registration.
 *
 * @param string $hook Hook name.
 * @return bool
 */
function add_action( $hook ) {
	unset( $hook );
	return true;
}

/**
 * Stub WordPress filter registration.
 *
 * @param string $hook Hook name.
 * @return bool
 */
function add_filter( $hook ) {
	unset( $hook );
	return true;
}

/**
 * Read a test option.
 *
 * @param string $key Option key.
 * @param mixed  $default_value Default value.
 * @return mixed
 */
function get_option( $key, $default_value = false ) {
	return isset( $GLOBALS['wp_store_test_options'][ $key ] ) ? $GLOBALS['wp_store_test_options'][ $key ] : $default_value;
}

/**
 * Store a test option.
 *
 * @param string $key Option key.
 * @param mixed  $value Option value.
 * @return bool
 */
function update_option( $key, $value ) {
	$GLOBALS['wp_store_test_options'][ $key ] = $value;
	return true;
}

/**
 * Convert a value to an absolute integer.
 *
 * @param mixed $value Input value.
 * @return int
 */
function absint( $value ) {
	return abs( (int) $value );
}

/**
 * Sanitize plain text.
 *
 * @param string $value Input value.
 * @return string
 */
function sanitize_text_field( $value ) {
	return trim( (string) $value );
}

/**
 * Sanitize a key.
 *
 * @param string $value Input value.
 * @return string
 */
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) );
}

/**
 * Sanitize a slug.
 *
 * @param string $value Input value.
 * @return string
 */
function sanitize_title( $value ) {
	return strtolower( trim( preg_replace( '/[^a-z0-9]+/', '-', $value ), '-' ) );
}

/**
 * Check whether a value is a WP_Error.
 *
 * @param mixed $value Input value.
 * @return bool
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Stub the WordPress.org plugin API.
 *
 * @param string $action API action.
 * @param array  $args API arguments.
 * @return mixed
 */
function plugins_api( $action, $args ) {
	$GLOBALS['wp_store_test_api_args'] = $args;
	return $GLOBALS['wp_store_test_api_response'];
}

/**
 * Stub the WordPress.org theme API.
 *
 * @param string $action API action.
 * @param array  $args API arguments.
 * @return mixed
 */
function themes_api( $action, $args ) {
	$GLOBALS['wp_store_test_api_args'] = $args;
	return $GLOBALS['wp_store_test_api_response'];
}

/**
 * Return a translated test string.
 *
 * @param string $text Source text.
 * @param string $domain Text domain.
 * @return string
 */
function __( $text, $domain = 'default' ) {
	unset( $domain );
	return $text;
}

/**
 * Strip markup from a test string.
 *
 * @param string $value Input.
 * @return string
 */
function wp_strip_all_tags( $value ) {
	return strip_tags( (string) $value );
}

/**
 * Sanitize a URL for tests.
 *
 * @param string $value Input.
 * @return string
 */
function esc_url_raw( $value ) {
	return filter_var( (string) $value, FILTER_SANITIZE_URL );
}


require __DIR__ . '/class-wp-error.php';
require dirname( __DIR__ ) . '/includes/class-wp-store-crypto.php';
require dirname( __DIR__ ) . '/includes/class-wp-store-zip.php';
require dirname( __DIR__ ) . '/includes/class-wp-store-sources.php';
require dirname( __DIR__ ) . '/includes/class-wp-store-catalog.php';
