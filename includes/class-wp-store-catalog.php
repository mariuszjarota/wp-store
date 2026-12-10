<?php
/**
 * WordPress.org catalog integration.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Retrieves paginated plugin and theme data from WordPress.org.
 */
final class WP_Store_Catalog {
	/**
	 * Register native installer takeover.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'load-plugin-install.php', array( __CLASS__, 'takeover' ) );
		add_action( 'load-theme-install.php', array( __CLASS__, 'takeover' ) );
	}

	/**
	 * Redirect installer screens while preserving native details/install flows.
	 *
	 * @return void
	 */
	public static function takeover() {
		$settings = get_option( 'wp_store_settings', array() );
		if ( empty( $settings['takeover'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only installer navigation query.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The theme query only preserves native read-only detail views.
		if ( in_array( $tab, array( 'plugin-information', 'install-plugin' ), true ) || isset( $_GET['theme'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Server script path is sanitized immediately and used only to choose the installer tab.
		$script = isset( $_SERVER['PHP_SELF'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) : '';
		$target = false !== strpos( $script, 'theme-install' ) ? 'themes' : 'plugins';
		wp_safe_redirect( admin_url( 'admin.php?page=wp-store&tab=' . $target ) );
		exit;
	}

	/**
	 * Return a normalized paginated WordPress.org response.
	 *
	 * @param string $type Plugin or theme.
	 * @param string $search Search phrase.
	 * @param int    $page One-based page.
	 * @param int    $per_page Number of items per page.
	 * @return array|WP_Error
	 */
	public static function wporg( $type, $search = '', $page = 1, $per_page = 24 ) {
		$page     = max( 1, absint( $page ) );
		$per_page = min( 100, max( 1, absint( $per_page ) ) );
		$search   = sanitize_text_field( $search );

		if ( 'plugin' === $type ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			$response = plugins_api(
				'query_plugins',
				array(
					'page'     => $page,
					'per_page' => $per_page,
					'search'   => $search,
					'fields'   => array(
						'description' => true,
						'sections'    => false,
					),
				)
			);
			$list_key = 'plugins';
		} elseif ( 'theme' === $type ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
			$response = themes_api(
				'query_themes',
				array(
					'page'     => $page,
					'per_page' => $per_page,
					'search'   => $search,
				)
			);
			$list_key = 'themes';
		} else {
			return new WP_Error( 'wp_store_invalid_type', __( 'Unsupported catalog type.', 'wp-store' ) );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( ! is_object( $response ) || ! isset( $response->{$list_key} ) || ! is_array( $response->{$list_key} ) ) {
			return new WP_Error( 'wp_store_invalid_response', __( 'WordPress.org returned an invalid catalog response.', 'wp-store' ) );
		}

		$info    = isset( $response->info ) ? (array) $response->info : array();
		$pages   = isset( $info['pages'] ) ? absint( $info['pages'] ) : 1;
		$results = isset( $info['results'] ) ? absint( $info['results'] ) : count( $response->{$list_key} );

		return array(
			'items'    => $response->{$list_key},
			'page'     => $page,
			'per_page' => $per_page,
			'pages'    => max( 1, $pages ),
			'results'  => $results,
			'search'   => $search,
		);
	}
}
