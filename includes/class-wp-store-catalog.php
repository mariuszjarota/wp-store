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
		$settings = get_option( 'wp_store_settings', array() );
		if ( is_array( $settings ) && array_key_exists( 'takeover', $settings ) ) {
			unset( $settings['takeover'] );
			update_option( 'wp_store_settings', $settings, false );
		}
		add_action( 'load-plugin-install.php', array( __CLASS__, 'takeover' ) );
		add_action( 'load-theme-install.php', array( __CLASS__, 'takeover' ) );
	}

	/**
	 * Redirect installer screens while preserving native details/install flows.
	 *
	 * @return void
	 */
	public static function takeover() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only installer navigation query.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The theme query only preserves native read-only detail views.
		if ( 'plugin-information' === $tab || isset( $_GET['theme'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Server script path is sanitized immediately and used only to choose the installer tab.
		$script = isset( $_SERVER['PHP_SELF'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) : '';
		$target = false !== strpos( $script, 'theme-install' ) ? 'themes' : 'plugins';
		wp_safe_redirect( admin_url( 'admin.php?page=wp-store&tab=' . $target ) );
		exit;
	}

	/**
	 * Normalize WordPress.org plugin and theme records for catalog rendering.
	 *
	 * @param object|array $item Raw API item.
	 * @param string       $type Resource type.
	 * @return object
	 */
	public static function normalize_item( $item, $type ) {
		$data        = is_object( $item ) ? get_object_vars( $item ) : ( is_array( $item ) ? $item : array() );
		$pick        = static function ( $keys, $default = '' ) use ( $data ) {
			foreach ( $keys as $key ) {
				if ( isset( $data[ $key ] ) && '' !== $data[ $key ] ) {
					return $data[ $key ];
				}
			}
			return $default;
		};
		$name        = $pick( array( 'name', 'title' ) );
		$slug        = sanitize_title( $pick( array( 'slug' ), $name ) );
		$description = $pick( array( 'short_description', 'description' ) );
		if ( is_array( $description ) ) {
			$description = implode( ' ', array_map( 'strval', $description ) ); }
		$icons = $pick( array( 'icons' ), array() );
		$image = '';
		if ( is_array( $icons ) ) {
			foreach ( array( '2x', '1x', 'svg', 'default' ) as $size ) {
				if ( ! empty( $icons[ $size ] ) && is_string( $icons[ $size ] ) ) {
					$image = $icons[ $size ];
					break; }
			}
		}
		if ( 'theme' === $type && '' === $image ) {
			$screenshots = $pick( array( 'screenshot_url' ), array() );
			$image       = is_array( $screenshots ) ? (string) reset( $screenshots ) : (string) $screenshots;
		}
		$author = $pick( array( 'author', 'author_name' ) );
		$tags   = $pick( array( 'tags' ), array() );
		if ( is_object( $tags ) ) {
			$tags = get_object_vars( $tags ); }
		if ( ! is_array( $tags ) ) {
			$tags = array(); }
		$tag_names = array();
		foreach ( $tags as $tag_name => $tag_value ) {
			$tag_names[] = sanitize_text_field( is_string( $tag_name ) && is_string( $tag_value ) ? $tag_name : (string) $tag_value );
		}
		return (object) array(
			'name'              => is_scalar( $name ) ? wp_strip_all_tags( (string) $name ) : $slug,
			'slug'              => $slug,
			'version'           => (string) $pick( array( 'version' ) ),
			'author'            => is_scalar( $author ) ? wp_strip_all_tags( (string) $author ) : '',
			'short_description' => wp_strip_all_tags( (string) $description ),
			'image'             => esc_url_raw( (string) $image ),
			'homepage'          => esc_url_raw( (string) $pick( array( 'homepage', 'preview_url' ) ) ),
			'rating'            => absint( $pick( array( 'rating' ), 0 ) ),
			'num_ratings'       => absint( $pick( array( 'num_ratings' ), 0 ) ),
			'active_installs'   => absint( $pick( array( 'active_installs' ), 0 ) ),
			'tags'              => array_slice( $tag_names, 0, 6 ),
			'tested'            => sanitize_text_field( (string) $pick( array( 'tested' ) ) ),
			'requires'          => sanitize_text_field( (string) $pick( array( 'requires' ) ) ),
			'last_updated'      => sanitize_text_field( (string) $pick( array( 'last_updated' ) ) ),
		);
	}

	/**
	 * Return a normalized paginated WordPress.org response.
	 *
	 * @param string $type Plugin or theme.
	 * @param string $search Search phrase.
	 * @param int    $page One-based page.
	 * @param int    $per_page Number of items per page.
	 * @param string $browse Optional WordPress.org listing: popular, updated or new.
	 * @param string $tag    Optional WordPress.org tag slug to filter by.
	 * @return array|WP_Error
	 */
	public static function wporg( $type, $search = '', $page = 1, $per_page = 24, $browse = '', $tag = '' ) {
		$page     = max( 1, absint( $page ) );
		$per_page = min( 100, max( 1, absint( $per_page ) ) );
		$search   = sanitize_text_field( $search );
		$browse   = in_array( $browse, array( 'popular', 'updated', 'new' ), true ) ? $browse : '';
		$tag      = sanitize_title( $tag );

		if ( 'plugin' === $type ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			$args = array(
				'page'     => $page,
				'per_page' => $per_page,
				'search'   => $search,
				'fields'   => array(
					'description'     => true,
					'sections'        => false,
					'icons'           => true,
					'banners'         => true,
					'author'          => true,
					'version'         => true,
					'rating'          => true,
					'num_ratings'     => true,
					'active_installs' => true,
					'tags'            => true,
					'tested'          => true,
					'requires'        => true,
					'last_updated'    => true,
					'homepage'        => true,
				),
			);
			if ( '' !== $browse ) {
				$args['browse'] = $browse;
			}
			if ( '' !== $tag ) {
				$args['tag'] = $tag;
			}
			$response = plugins_api( 'query_plugins', $args );
			$list_key = 'plugins';
		} elseif ( 'theme' === $type ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
			$args = array(
				'page'     => $page,
				'per_page' => $per_page,
				'search'   => $search,
				'fields'   => array(
					'description'    => true,
					'screenshot_url' => true,
					'author'         => true,
					'version'        => true,
					'tags'           => true,
					'rating'         => true,
					'num_ratings'    => true,
					'preview_url'    => true,
					'homepage'       => true,
					'requires'       => true,
					'requires_php'   => true,
					'last_updated'   => true,
				),
			);
			if ( '' !== $browse ) {
				$args['browse'] = $browse;
			}
			if ( '' !== $tag ) {
				$args['tag'] = array( $tag );
			}
			$response = themes_api( 'query_themes', $args );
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
			'items'    => array_map(
				static function ( $item ) use ( $type ) {
					return self::normalize_item( $item, $type ); },
				$response->{$list_key}
			),
			'page'     => $page,
			'per_page' => $per_page,
			'pages'    => max( 1, $pages ),
			'results'  => $results,
			'search'   => $search,
		);
	}

	/**
	 * Most popular WordPress.org entries, used as featured-pick candidates.
	 *
	 * The ranking is cached for half a day. When WordPress.org cannot be reached the
	 * last good list keeps being served, and without one the failure is remembered for
	 * a few minutes so that an outage never adds a slow request to every screen view.
	 *
	 * @param string $type Plugin or theme.
	 * @return array|WP_Error Normalized entries in WordPress.org popularity order.
	 */
	public static function wporg_popular( $type ) {
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) {
			return new WP_Error( 'wp_store_invalid_type', __( 'Unsupported catalog type.', 'wp-store' ) );
		}
		$cache_key = 'wps_wporg_popular_' . $type;
		$stale_key = $cache_key . '_stale';
		$fail_key  = $cache_key . '_failed';

		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$stale = get_transient( $stale_key );
		$stale = is_array( $stale ) ? $stale : null;
		if ( null === $stale && false !== get_transient( $fail_key ) ) {
			return new WP_Error( 'wp_store_wporg_unavailable', __( 'The WordPress.org popularity ranking is temporarily unavailable.', 'wp-store' ) );
		}

		$result = self::wporg( $type, '', 1, 24, 'popular' );
		if ( is_wp_error( $result ) ) {
			if ( null !== $stale ) {
				set_transient( $cache_key, $stale, 5 * MINUTE_IN_SECONDS );
				return $stale;
			}
			set_transient( $fail_key, 1, 5 * MINUTE_IN_SECONDS );
			return $result;
		}

		delete_transient( $fail_key );
		set_transient( $cache_key, $result['items'], 12 * HOUR_IN_SECONDS );
		set_transient( $stale_key, $result['items'], 30 * DAY_IN_SECONDS );
		return $result['items'];
	}
}
