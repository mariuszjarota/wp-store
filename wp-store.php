<?php
/**
 * Plugin Name: WP Store
 * Description: GitHub and WordPress.org catalog, secure installer and source-aware updates.
 * Version: 2.0.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Mariusz Jarota
 * Author URI: https://www.mariuszjarota.pl
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-store
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;
define( 'WP_STORE_VERSION', '2.0.1' );
define( 'WP_STORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP_STORE_URL', plugin_dir_url( __FILE__ ) );
foreach ( array( 'crypto', 'release-parser', 'package-retry', 'sources', 'manifest', 'github', 'zip', 'installer', 'updater', 'catalog', 'featured', 'views', 'admin' ) as $wp_store_component ) {
	require_once WP_STORE_DIR . 'includes/class-wp-store-' . $wp_store_component . '.php';
}
add_action(
	'plugins_loaded',
	function () {
		WP_Store_Sources::init();
		WP_Store_Manifest::init();
		WP_Store_Updater::init();
		WP_Store_Installer::init();
		WP_Store_Catalog::init();
		WP_Store_Admin::init_admin_bar();
		if ( is_admin() ) {
			WP_Store_Admin::init();
		}
	},
	20
);
register_activation_hook(
	__FILE__,
	function () {
		WP_Store_Sources::ensure_defaults();
		if ( false === get_option( 'wp_store_settings', false ) ) {
			update_option(
				'wp_store_settings',
				array(
					'wporg'             => true,
					'background_checks' => true,
					'check_interval'    => 15,
				),
				false
			);
		}
		WP_Store_Updater::schedule();
	}
);
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'wp_store_refresh_catalogs' );
		wp_clear_scheduled_hook( 'wp_store_check_releases' );
	}
);
