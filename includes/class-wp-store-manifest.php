<?php
/**
 * Installed resource ownership manifest.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Persists the source that owns each installed plugin or theme.
 */
final class WP_Store_Manifest {
	/**
	 * Return all mappings.
	 *
	 * @return array
	 */
	public static function all() {
		$items = get_option( 'wp_store_manifest', array() );
		return is_array( $items ) ? $items : array();
	}

	/**
	 * Save a mapping.
	 *
	 * @param array $mapping Resource mapping.
	 * @return true|WP_Error
	 */
	public static function put( $mapping ) {
		foreach ( array( 'source_id', 'repo_full_name', 'type', 'slug' ) as $required ) {
			if ( empty( $mapping[ $required ] ) ) {
				return new WP_Error(
					'wp_store_manifest_required',
					sprintf(
						/* translators: %s: missing manifest field name. */
						__( 'Missing manifest field: %s', 'wp-store' ),
						$required
					)
				);
			}
		}
		if ( ! in_array( $mapping['type'], array( 'plugin', 'theme' ), true ) || ! preg_match( '#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $mapping['repo_full_name'] ) ) {
			return new WP_Error( 'wp_store_manifest_invalid', __( 'Invalid resource mapping.', 'wp-store' ) );
		}
		$mapping['slug'] = sanitize_title( $mapping['slug'] );
		$key             = $mapping['type'] . ':' . $mapping['slug'];
		$items           = self::all();
		$items[ $key ]   = array_merge(
			array(
				'plugin_file'   => '',
				'stylesheet'    => '',
				'version'       => '',
				'updated_at'    => time(),
				'source_pinned' => false,
			),
			$mapping
		);
		update_option( 'wp_store_manifest', $items, false );
		return true;
	}

	/**
	 * Remove a mapping when its resource is deleted.
	 *
	 * @param string $type Plugin or theme.
	 * @param string $slug Resource slug.
	 * @return void
	 */
	public static function remove( $type, $slug ) {
		$key   = sanitize_key( $type ) . ':' . sanitize_title( $slug );
		$items = self::all();
		if ( isset( $items[ $key ] ) ) {
			unset( $items[ $key ] );
			update_option( 'wp_store_manifest', $items, false );
		}
	}

	/**
	 * Remove a plugin mapping by its installed plugin file.
	 *
	 * @param string $plugin_file Plugin basename.
	 * @return void
	 */
	public static function remove_by_file( $plugin_file ) {
		$mapping = self::by_file( $plugin_file );
		if ( $mapping ) {
			self::remove( 'plugin', $mapping['slug'] );
		}
	}

	/**
	 * Find a plugin mapping by its plugin file.
	 *
	 * @param string $plugin_file Plugin basename.
	 * @return array|null
	 */
	public static function by_file( $plugin_file ) {
		foreach ( self::all() as $mapping ) {
			if ( 'plugin' === $mapping['type'] && $plugin_file === $mapping['plugin_file'] ) {
				return $mapping;
			}
		}
		return null;
	}

	/**
	 * Return slugs protected from WordPress.org update offers.
	 *
	 * @param string $type Resource type.
	 * @return array
	 */
	public static function protected( $type ) {
		$slugs = array();
		foreach ( self::all() as $mapping ) {
			if ( $type === $mapping['type'] && 'wordpress.org' !== $mapping['source_id'] ) {
				$slugs[] = sanitize_title( $mapping['slug'] );
			}
		}
		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Register install/update completion tracking.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'upgrader_process_complete', array( __CLASS__, 'completed' ), 10, 2 );
		add_action( 'deleted_plugin', array( __CLASS__, 'deleted_plugin' ) );
		add_action( 'deleted_theme', array( __CLASS__, 'deleted_theme' ) );
	}

	/**
	 * Remove source ownership after a plugin is deleted through WordPress.
	 *
	 * @param string $plugin_file Plugin basename.
	 * @return void
	 */
	public static function deleted_plugin( $plugin_file ) {
		self::remove_by_file( $plugin_file );
	}

	/**
	 * Remove source ownership after a theme is deleted through WordPress.
	 *
	 * @param string $stylesheet Theme stylesheet slug.
	 * @return void
	 */
	public static function deleted_theme( $stylesheet ) {
		self::remove( 'theme', $stylesheet );
	}

	/**
	 * Persist ownership after install or update.
	 *
	 * @param WP_Upgrader $upgrader Upgrader instance.
	 * @param array       $options Upgrade options.
	 * @return void
	 */
	public static function completed( $upgrader, $options ) {
		unset( $upgrader );
		$pending = get_transient( 'wps_pending' );
		if ( is_array( $pending ) && 'install' === ( $options['action'] ?? '' ) ) {
			if ( 'plugin' === $pending['type'] ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				$plugins = get_plugins( '/' . sanitize_title( $pending['slug'] ) );
				if ( ! empty( $plugins ) ) {
					$pending['plugin_file'] = sanitize_text_field( key( $plugins ) );
					$header                 = get_plugin_data( trailingslashit( WP_PLUGIN_DIR ) . $pending['plugin_file'], false, false );
					$pending['version']     = isset( $header['Version'] ) ? $header['Version'] : '';
				}
			} else {
				$theme = wp_get_theme( sanitize_title( $pending['slug'] ) );
				if ( $theme->exists() ) {
					$pending['stylesheet'] = sanitize_title( $pending['slug'] );
					$pending['version']    = $theme->get( 'Version' );
				}
			}
			self::put( $pending );
			delete_transient( 'wps_pending' );
			return;
		}

		if ( 'update' !== ( $options['action'] ?? '' ) ) {
			return;
		}
		$type = isset( $options['type'] ) ? sanitize_key( $options['type'] ) : '';
		if ( 'plugin' === $type && ! empty( $options['plugins'] ) ) {
			foreach ( $options['plugins'] as $plugin_file ) {
				$mapping = self::by_file( $plugin_file );
				if ( $mapping ) {
					$header                = get_plugin_data( trailingslashit( WP_PLUGIN_DIR ) . $plugin_file, false, false );
					$mapping['version']    = isset( $header['Version'] ) ? $header['Version'] : $mapping['version'];
					$mapping['updated_at'] = time();
					self::put( $mapping );
					WP_Store_Updater::invalidate_offer( $mapping );
					WP_Store_Sources::refresh_repository_version( $mapping['source_id'], $mapping['repo_full_name'], true );
				}
			}
		}
		if ( 'theme' === $type && ! empty( $options['themes'] ) ) {
			foreach ( $options['themes'] as $stylesheet ) {
				foreach ( self::all() as $mapping ) {
					if ( 'theme' === $mapping['type'] && $stylesheet === $mapping['stylesheet'] ) {
						$theme                 = wp_get_theme( $stylesheet );
						$mapping['version']    = $theme->get( 'Version' );
						$mapping['updated_at'] = time();
						self::put( $mapping );
						WP_Store_Updater::invalidate_offer( $mapping );
						WP_Store_Sources::refresh_repository_version( $mapping['source_id'], $mapping['repo_full_name'], true );
					}
				}
			}
		}
	}
}
