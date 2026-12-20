<?php
/**
 * Minimal WordPress test doubles.
 *
 * @package WP_Store
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- These are deliberate WordPress core API test doubles.

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_STORE_ENCRYPTION_KEY', 'wp-store-phpunit-test-encryption-key' );
define( 'WP_STORE_DIR', dirname( __DIR__ ) . '/' );
define( 'WP_STORE_URL', 'https://example.test/wp-store/' );
define( 'WP_STORE_VERSION', '0.0.0-test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['wp_store_test_options']         = array();
$GLOBALS['wp_store_test_transients']      = array();
$GLOBALS['wp_store_test_site_transients'] = array();
$GLOBALS['wp_store_test_update_checks']   = array(
	'clean_plugins' => 0,
	'clean_themes'  => 0,
	'plugins'       => 0,
	'themes'        => 0,
);
$GLOBALS['wp_store_test_filters']         = array();
$GLOBALS['wp_store_test_admin_menu']      = array();
$GLOBALS['wp_store_test_github_response'] = null;
$GLOBALS['wp_store_test_release']         = array(
	'tag_name' => 'v2.0.0',
	'html_url' => 'https://github.com/ExampleOrg/sample/releases/tag/v2.0.0',
);

/**
 * Return the installed plugin basename in updater tests.
 *
 * @param string $file Plugin file path.
 * @return string
 */
function plugin_basename( $file ) {
	$file        = str_replace( '\\', '/', (string) $file );
	$plugin_root = rtrim( str_replace( '\\', '/', WP_STORE_DIR ), '/' );
	if ( 0 === strpos( $file, $plugin_root . '/' ) ) {
		$relative_file = ltrim( substr( $file, strlen( $plugin_root ) ), '/' );
		return 'wp-store/' . $relative_file;
	}
	return basename( $file );
}

/**
 * Return installed plugins configured by a test case.
 *
 * @return array
 */
function get_plugins() {
	return isset( $GLOBALS['wp_store_test_plugins'] ) && is_array( $GLOBALS['wp_store_test_plugins'] ) ? $GLOBALS['wp_store_test_plugins'] : array();
}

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
 * @param string   $hook Hook name.
 * @param callable $callback Filter callback.
 * @param int      $priority Filter priority.
 * @param int      $accepted_args Number of accepted arguments.
 * @return bool
 */
function add_filter( $hook, $callback = null, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wp_store_test_filters'][] = array( $hook, $callback, $priority, $accepted_args );
	return true;
}

/**
 * Stub WordPress submenu removal and capture the requested menu.
 *
 * @param string $parent Parent menu slug.
 * @param string $menu_slug Submenu slug.
 * @return bool
 */
function remove_submenu_page( $parent, $menu_slug ) {
	$GLOBALS['wp_store_test_admin_menu']['removed'][] = array( $parent, $menu_slug );
	return true;
}

/**
 * Stub WordPress submenu registration and capture the requested menu.
 *
 * @param string   $parent Parent menu slug.
 * @param string   $page_title Page title.
 * @param string   $menu_title Menu title.
 * @param string   $capability Required capability.
 * @param string   $menu_slug Submenu slug.
 * @param callable $callback Page callback.
 * @return string
 */
function add_submenu_page( $parent, $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
	$GLOBALS['wp_store_test_admin_menu']['added'][] = array( $parent, $page_title, $menu_title, $capability, $menu_slug, $callback );
	return 'plugins_page_' . $menu_slug;
}

/**
 * Minimal WP_Admin_Bar test double.
 */
class WP_Store_Test_Admin_Bar {
	/** @var array<int,array<string,mixed>> Added admin-bar nodes. */
	public $added = array();

	/**
	 * Retrieve a test node.
	 *
	 * @param string $id Node ID.
	 * @return object|null
	 */
	public function get_node( $id ) {
		return isset( $GLOBALS['wp_store_test_admin_bar_nodes'][ $id ] ) ? $GLOBALS['wp_store_test_admin_bar_nodes'][ $id ] : null;
	}

	/**
	 * Add or replace a test node.
	 *
	 * @param array $args Node arguments.
	 * @return void
	 */
	public function add_node( $args ) {
		$this->added[] = $args;
		$existing = $this->get_node( $args['id'] );
		$GLOBALS['wp_store_test_admin_bar_nodes'][ $args['id'] ] = (object) array_merge(
			$existing ? (array) $existing : array(),
			$args
		);
	}
}

/**
 * Stub the current user's capabilities.
 *
 * @param string $capability Capability to check.
 * @return bool
 */
function current_user_can( $capability ) {
	return ! empty( $GLOBALS['wp_store_test_capabilities'][ $capability ] );
}

/**
 * Stub the canonical URL of the registered WP-Store admin page.
 *
 * @param string $menu_slug Menu slug.
 * @param bool   $echo Whether to echo the URL.
 * @return string
 */
function menu_page_url( $menu_slug, $echo = true ) {
	$url = 'wp-store' === $menu_slug ? 'https://example.test/wp-admin/admin.php?page=wp-store' : '';
	if ( $echo ) {
		echo esc_url( $url );
	}
	return $url;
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
 * Store a test option using WordPress' update_option() signature.
 *
 * @param string           $key      Option key.
 * @param mixed            $value    Option value.
 * @param bool|string|null $autoload Whether the option is autoloaded.
 * @return bool
 */
function update_option( $key, $value, $autoload = null ) {
	unset( $autoload );
	if ( ! empty( $GLOBALS['wp_store_test_fail_option_updates'][ $key ] ) ) {
		return false;
	}
	$GLOBALS['wp_store_test_option_updates'][] = array( $key, $value );
	$GLOBALS['wp_store_test_options'][ $key ]  = $value;
	return true;
}

/**
 * Delete a test transient.
 *
 * @param string $key Transient key.
 * @return bool
 */
function delete_transient( $key ) {
	unset( $GLOBALS['wp_store_test_transients'][ $key ] );
	return true;
}

/**
 * Pass a value through unchanged, unless a test configured a filtered value for the hook.
 *
 * @param string $hook  Hook name.
 * @param mixed  $value Value.
 * @return mixed
 */
function apply_filters( $hook, $value ) {
	if ( isset( $GLOBALS['wp_store_test_filter_values'] ) && array_key_exists( $hook, $GLOBALS['wp_store_test_filter_values'] ) ) {
		return $GLOBALS['wp_store_test_filter_values'][ $hook ];
	}
	return $value;
}

/**
 * Format a number without localization in tests.
 *
 * @param float $number   Number.
 * @param int   $decimals Decimal places.
 * @return string
 */
function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, (int) $decimals, '.', ',' );
}

/**
 * Parse a URL component.
 *
 * @param string $url       URL.
 * @param int    $component Component.
 * @return mixed
 */
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Test double of wp_parse_url().
}

/**
 * Plural-aware translation test double.
 *
 * @param string $single Singular.
 * @param string $plural Plural.
 * @param int    $number Count.
 * @param string $domain Text domain.
 * @return string
 */
function _n( $single, $plural, $number, $domain = 'default' ) {
	unset( $domain );
	return 1 === $number ? $single : $plural;
}

/**
 * Cron test doubles.
 *
 * @return mixed
 */
function wp_next_scheduled() {
	return isset( $GLOBALS['wp_store_test_cron'] ) ? $GLOBALS['wp_store_test_cron'] : false;
}

/**
 * Schedule an event in tests.
 *
 * @return bool
 */
function wp_schedule_event() {
	$GLOBALS['wp_store_test_cron'] = time() + 60;
	return true;
}

/**
 * Clear scheduled events in tests.
 *
 * @return int
 */
function wp_clear_scheduled_hook() {
	$GLOBALS['wp_store_test_cron'] = false;
	return 1;
}

/**
 * Read a test transient.
 *
 * @param string $key Transient key.
 * @return mixed
 */
function get_transient( $key ) {
	return isset( $GLOBALS['wp_store_test_transients'][ $key ] ) ? $GLOBALS['wp_store_test_transients'][ $key ] : false;
}

/**
 * Read a test site transient.
 *
 * @param string $key Transient key.
 * @return mixed
 */
function get_site_transient( $key ) {
	return isset( $GLOBALS['wp_store_test_site_transients'][ $key ] ) ? $GLOBALS['wp_store_test_site_transients'][ $key ] : false;
}

/**
 * Clear a test site transient.
 *
 * @param string $key Transient key.
 * @return bool
 */
function delete_site_transient( $key ) {
	unset( $GLOBALS['wp_store_test_site_transients'][ $key ] );
	return true;
}

/**
 * Test double for WordPress plugin update-cache invalidation.
 *
 * @param bool $clear_update_cache Whether to clear update offers.
 * @return void
 */
function wp_clean_plugins_cache( $clear_update_cache = true ) {
	++$GLOBALS['wp_store_test_update_checks']['clean_plugins'];
	if ( $clear_update_cache ) {
		delete_site_transient( 'update_plugins' );
	}
}

/**
 * Test double for WordPress theme update-cache invalidation.
 *
 * @param bool $clear_update_cache Whether to clear update offers.
 * @return void
 */
function wp_clean_themes_cache( $clear_update_cache = true ) {
	++$GLOBALS['wp_store_test_update_checks']['clean_themes'];
	if ( $clear_update_cache ) {
		delete_site_transient( 'update_themes' );
	}
}

/**
 * Test double for the WordPress plugin update check.
 *
 * @return void
 */
function wp_update_plugins() {
	++$GLOBALS['wp_store_test_update_checks']['plugins'];
	$GLOBALS['wp_store_test_site_transients']['update_plugins'] = (object) array(
		'checked'  => array(),
		'response' => array(),
	);
}

/**
 * Test double for the WordPress theme update check.
 *
 * @return void
 */
function wp_update_themes() {
	++$GLOBALS['wp_store_test_update_checks']['themes'];
	$GLOBALS['wp_store_test_site_transients']['update_themes'] = (object) array(
		'checked'  => array(),
		'response' => array(),
	);
}

/**
 * Store a test transient.
 *
 * @param string $key Transient key.
 * @param mixed  $value Transient value.
 * @param int    $expiration Expiration in seconds.
 * @return bool
 */
function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['wp_store_test_transients'][ $key ]    = $value;
	$GLOBALS['wp_store_test_transient_ttl'][ $key ] = $expiration;
	return true;
}

/**
 * Build an admin URL.
 *
 * @param string $path Path relative to wp-admin.
 * @return string
 */
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
}

/**
 * Append query arguments to a URL.
 *
 * @param array  $args Query arguments.
 * @param string $url  URL.
 * @return string
 */
function add_query_arg( $args, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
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
	return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $value ) ), '-' );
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
 * Escape an HTML attribute in tests.
 *
 * @param string $value Input.
 * @return string
 */
function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escape HTML text in tests.
 *
 * @param string $value Input.
 * @return string
 */
function esc_html( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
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
 * Escape and return a translated test string.
 *
 * @param string $text Source text.
 * @param string $domain Text domain.
 * @return string
 */
function esc_html__( $text, $domain = 'default' ) {
	unset( $domain );
	return esc_html( $text );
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
 * JSON encoder test double.
 *
 * @param mixed $value Value.
 * @param int   $flags Encoding flags.
 * @param int   $depth Maximum depth.
 * @return string|false
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	return json_encode( $value, $flags, $depth );
}

/**
 * Word trimming test double.
 *
 * @param string $text Text.
 * @param int    $num_words Maximum number of words.
 * @param string $more Suffix.
 * @return string
 */
function wp_trim_words( $text, $num_words = 55, $more = null ) {
	$words = preg_split( '/\\s+/', trim( wp_strip_all_tags( (string) $text ) ) );
	if ( count( $words ) <= $num_words ) {
		return implode( ' ', $words );
	}
	$suffix = null === $more ? ' [&hellip;]' : $more;
	return implode( ' ', array_slice( $words, 0, $num_words ) ) . $suffix;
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
require dirname( __DIR__ ) . '/includes/class-wp-store-manifest.php';
require dirname( __DIR__ ) . '/includes/class-wp-store-release-parser.php';
require dirname( __DIR__ ) . '/includes/class-wp-store-package-retry.php';

require __DIR__ . '/class-wp-store-github.php';

require dirname( __DIR__ ) . '/includes/class-wp-store-updater.php';
require dirname( __DIR__ ) . '/includes/class-wp-store-catalog.php';
require dirname( __DIR__ ) . '/includes/class-wp-store-installer.php';
require dirname( __DIR__ ) . '/includes/class-wp-store-featured.php';
require dirname( __DIR__ ) . '/includes/class-wp-store-views.php';

/**
 * Atomic WordPress option insert test double.
 *
 * @param string      $key Option name.
 * @param mixed       $value Option value.
 * @param string      $deprecated Deprecated argument.
 * @param bool|string $autoload Autoload value.
 * @return bool
 */
function add_option( $key, $value, $deprecated = '', $autoload = 'yes' ) {
	unset( $deprecated, $autoload );
	if ( array_key_exists( $key, $GLOBALS['wp_store_test_options'] ) ) {
		return false;
	}
	$GLOBALS['wp_store_test_options'][ $key ] = $value;
	return true;
}

/**
 * Delete a WordPress option test double.
 *
 * @param string $key Option name.
 * @return bool
 */
function delete_option( $key ) {
	unset( $GLOBALS['wp_store_test_options'][ $key ] );
	return true;
}

/**
 * Read the current user id in tests.
 *
 * @return int
 */
function get_current_user_id() {
	return isset( $GLOBALS['wp_store_test_user_id'] ) ? (int) $GLOBALS['wp_store_test_user_id'] : 1;
}

/**
 * Test nonce verifier.
 *
 * @return bool
 */
function check_ajax_referer() {
	return true;
}

/**
 * Remove one registered test filter.
 *
 * @param string   $hook Hook name.
 * @param callable $callback Callback.
 * @param int      $priority Priority.
 * @return bool
 */
function remove_filter( $hook, $callback, $priority = 10 ) {
	foreach ( $GLOBALS['wp_store_test_filters'] as $index => $filter ) {
		if ( $filter[0] === $hook && $filter[1] === $callback && $filter[2] === $priority ) {
			unset( $GLOBALS['wp_store_test_filters'][ $index ] );
			return true;
		}
	}
	return false;
}

/**
 * Generate deterministic test UUIDs.
 *
 * @return string
 */
function wp_generate_uuid4() {
	$GLOBALS['wp_store_test_uuid'] = isset( $GLOBALS['wp_store_test_uuid'] ) ? $GLOBALS['wp_store_test_uuid'] + 1 : 1;
	return sprintf( '00000000-0000-4000-8000-%012d', $GLOBALS['wp_store_test_uuid'] );
}

require __DIR__ . '/class-wp-store-test-json-response.php';

/**
 * Send a successful JSON response in tests.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The test double captures the JSON payload in an exception; it never renders output.
/**
 * Send a successful JSON response in tests.
 *
 * @param mixed $data Response payload.
 * @param int   $status_code HTTP status.
 * @return void
 * @throws WP_Store_Test_Json_Response Test response.
 */
function wp_send_json_success( $data = null, $status_code = null ) {
	throw new WP_Store_Test_Json_Response( true, $data, null === $status_code ? 200 : $status_code );
}

/**
 * Send an error JSON response in tests.
 *
 * @param mixed $data Response payload.
 * @param int   $status_code HTTP status.
 * @return void
 * @throws WP_Store_Test_Json_Response Test response.
 */
function wp_send_json_error( $data = null, $status_code = null ) {
	throw new WP_Store_Test_Json_Response( false, $data, null === $status_code ? 200 : $status_code );
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * WordPress POST unslashing test double.
 *
 * @param mixed $value Input value.
 * @return mixed
 */
function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value );
}

/**
 * WordPress native update-count test double.
 *
 * @return array
 * @throws RuntimeException When the test is configured to simulate an update-count failure.
 */
function wp_get_update_data() {
	if ( ! empty( $GLOBALS['wp_store_test_update_data_exception'] ) ) {
		throw new RuntimeException( 'Simulated update-count failure.' );
	}
	return array(
		'counts' => array(
			'plugins' => 0,
			'themes'  => 0,
		),
	);
}


require dirname( __DIR__ ) . '/includes/class-wp-store-admin.php';

/**
 * Stub removal of a top-level admin menu.
 *
 * @param string $menu_slug Menu slug.
 * @return bool
 */
function remove_menu_page( $menu_slug ) {
	$GLOBALS['wp_store_test_admin_menu']['removed'][] = $menu_slug;
	return true;
}

/**
 * Stub registration of a top-level admin menu.
 *
 * @param string   $page_title Page title.
 * @param string   $menu_title Menu title.
 * @param string   $capability Required capability.
 * @param string   $menu_slug Menu slug.
 * @param callable $callback Page callback.
 * @param string   $icon_url Menu icon.
 * @param int      $position Menu position.
 * @return string
 */
function add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $callback, $icon_url = '', $position = null ) {
	$GLOBALS['wp_store_test_admin_menu']['added'][] = array( $page_title, $menu_title, $capability, $menu_slug, $callback, $icon_url, $position );
	return 'toplevel_page_' . $menu_slug;
}
