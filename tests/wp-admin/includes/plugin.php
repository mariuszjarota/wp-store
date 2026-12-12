<?php
/**
 * WordPress plugin API test doubles.
 *
 * @package WP_Store
 */

/**
 * Whether a plugin is active.
 *
 * @param string $plugin Plugin basename.
 * @return bool
 */
function is_plugin_active( $plugin ) {
	return in_array( $plugin, get_option( 'active_plugins', array() ), true );
}

/**
 * Network activation is not modelled.
 *
 * @param string $plugin Plugin basename.
 * @return bool
 */
function is_plugin_active_for_network( $plugin ) {
	unset( $plugin );
	return false;
}

/**
 * Validate that the plugin entry file exists.
 *
 * @param string $plugin Plugin basename.
 * @return int|WP_Error
 */
function validate_plugin( $plugin ) {
	return in_array( $plugin, $GLOBALS['wp_store_test_plugin_files'], true ) ? 0 : new WP_Error( 'plugin_not_found', 'Plugin file does not exist.' );
}

/**
 * Record an activation and optionally fail it.
 *
 * @param string $plugin  Plugin basename.
 * @param string $redirect Redirect URL.
 * @param bool   $network Network wide.
 * @param bool   $silent  Silent mode.
 * @return null|WP_Error
 */
function activate_plugin( $plugin, $redirect = '', $network = false, $silent = false ) {
	unset( $redirect, $network, $silent );
	$GLOBALS['wp_store_test_activations'][] = $plugin;
	if ( ! empty( $GLOBALS['wp_store_test_activate_error'] ) ) {
		return new WP_Error( 'plugin_fatal', 'Plugin could not be activated.' );
	}
	$active   = get_option( 'active_plugins', array() );
	$active[] = $plugin;
	$GLOBALS['wp_store_test_options']['active_plugins'] = array_values( array_unique( $active ) );
	return null;
}
