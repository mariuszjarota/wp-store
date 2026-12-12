<?php
/**
 * WordPress upgrader test doubles.
 *
 * @package WP_Store
 */

/**
 * Non-interactive upgrader skin double.
 */
class Automatic_Upgrader_Skin {
	/**
	 * Return collected errors.
	 *
	 * @return WP_Error
	 */
	public function get_errors() {
		return new WP_Error();
	}
}

/**
 * Plugin upgrader double that mimics core by deactivating before the upgrade.
 */
class Plugin_Upgrader {
	/**
	 * Accept the skin.
	 *
	 * @param object $skin Upgrader skin.
	 */
	public function __construct( $skin ) {
		unset( $skin );
	}

	/**
	 * Deactivate the plugin, as core does, and return the configured result.
	 *
	 * @param string $plugin Plugin basename.
	 * @return mixed
	 */
	public function upgrade( $plugin ) {
		$active                                       = get_option( 'active_plugins', array() );
		$GLOBALS['wp_store_test_options']['active_plugins'] = array_values( array_diff( $active, array( $plugin ) ) );
		return $GLOBALS['wp_store_test_upgrade_result'];
	}
}

/**
 * Theme upgrader double.
 */
class Theme_Upgrader extends Plugin_Upgrader {
}
