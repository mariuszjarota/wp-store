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
		if ( isset( $items[ $key ] ) ) {
			$existing_file = 'plugin' === $mapping['type']
				? ( isset( $items[ $key ]['plugin_file'] ) ? $items[ $key ]['plugin_file'] : '' )
				: ( isset( $items[ $key ]['stylesheet'] ) ? $items[ $key ]['stylesheet'] : '' );
			$new_file      = 'plugin' === $mapping['type']
				? ( isset( $mapping['plugin_file'] ) ? $mapping['plugin_file'] : '' )
				: ( isset( $mapping['stylesheet'] ) ? $mapping['stylesheet'] : '' );
			if ( $existing_file !== $new_file && ( '' !== $existing_file || '' !== $new_file ) ) {
				return new WP_Error( 'wp_store_manifest_conflict', __( 'Inny zainstalowany zasób korzysta już z tego identyfikatora repozytorium.', 'wp-store' ) );
			}
		}
		foreach ( $items as $existing_key => $existing_mapping ) {
			if ( ! isset( $existing_mapping['type'] ) || $existing_mapping['type'] !== $mapping['type'] ) {
				continue;
			}
			$existing_resource_file = 'plugin' === $mapping['type']
				? ( isset( $existing_mapping['plugin_file'] ) ? $existing_mapping['plugin_file'] : '' )
				: ( isset( $existing_mapping['stylesheet'] ) ? $existing_mapping['stylesheet'] : '' );
			$new_resource_file      = 'plugin' === $mapping['type']
				? ( isset( $mapping['plugin_file'] ) ? $mapping['plugin_file'] : '' )
				: ( isset( $mapping['stylesheet'] ) ? $mapping['stylesheet'] : '' );
			if ( '' !== $new_resource_file && $existing_resource_file === $new_resource_file && $existing_key !== $key ) {
				unset( $items[ $existing_key ] );
			}
		}
		$items[ $key ] = array_merge(
			array(
				'plugin_file'            => '',
				'repository_plugin_file' => '',
				'stylesheet'             => '',
				'version'                => '',
				'updated_at'             => time(),
				'source_pinned'          => false,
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
	 * Record a WordPress.org install using the native installer API object.
	 * Local ZIP installs do not carry that object and are deliberately not guessed.
	 *
	 * @param WP_Upgrader $upgrader Upgrader instance.
	 * @param array       $options Upgrade options.
	 * @return void
	 */
	private static function record_wordpress_org_install( $upgrader, $options ) {
		$skin       = isset( $upgrader->skin ) && is_object( $upgrader->skin ) ? $upgrader->skin : null;
		$properties = $skin ? get_object_vars( $skin ) : array();
		$api        = isset( $properties['api'] ) && is_object( $properties['api'] ) ? $properties['api'] : null;
		$api_data   = $api ? get_object_vars( $api ) : array();
		$slug       = isset( $api_data['slug'] ) ? sanitize_title( $api_data['slug'] ) : '';
		$type       = isset( $options['type'] ) ? sanitize_key( $options['type'] ) : '';
		if ( '' === $slug ) {
			return;
		}
		$version = isset( $api_data['version'] ) ? sanitize_text_field( $api_data['version'] ) : '';
		if ( 'plugin' === $type ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$plugins = get_plugins( '/' . $slug );
			foreach ( (array) $plugins as $plugin_file => $plugin_data ) {
				unset( $plugin_data );
				$plugin_file = sanitize_text_field( $plugin_file );
				$directory   = dirname( $plugin_file );
				$installed   = '.' === $directory ? sanitize_title( basename( $plugin_file, '.php' ) ) : sanitize_title( $directory );
				if ( $installed !== $slug ) {
					continue;
				}
				self::put(
					array(
						'source_id'      => 'wordpress.org',
						'repo_full_name' => 'wordpress.org/' . $slug,
						'type'           => 'plugin',
						'slug'           => $slug,
						'plugin_file'    => $plugin_file,
						'version'        => $version,
					)
				);
			}
		} elseif ( 'theme' === $type ) {
			$theme = wp_get_theme( $slug );
			if ( $theme->exists() ) {
				self::put(
					array(
						'source_id'      => 'wordpress.org',
						'repo_full_name' => 'wordpress.org/' . $slug,
						'type'           => 'theme',
						'slug'           => $slug,
						'stylesheet'     => $slug,
						'version'        => $version,
					)
				);
			}
		}
	}

	/**
	 * Persist ownership after install or update.
	 *
	 * @param WP_Upgrader $upgrader Upgrader instance.
	 * @param array       $options Upgrade options.
	 * @return void
	 */
	public static function completed( $upgrader, $options ) {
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

		if ( 'install' === ( $options['action'] ?? '' ) ) {
			self::record_wordpress_org_install( $upgrader, $options );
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
