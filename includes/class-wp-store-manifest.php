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
	 * Normalize the installed resource identity used by manifest comparisons.
	 *
	 * @param array $mapping Resource mapping.
	 * @return string
	 */
	private static function resource_file( $mapping ) {
		if ( ! isset( $mapping['type'] ) || 'plugin' !== $mapping['type'] ) {
			return isset( $mapping['stylesheet'] ) ? trim( (string) $mapping['stylesheet'] ) : '';
		}

		$file  = isset( $mapping['plugin_file'] ) ? (string) $mapping['plugin_file'] : '';
		$file  = function_exists( 'wp_normalize_path' ) ? wp_normalize_path( $file ) : str_replace( chr( 92 ), '/', $file );
		$file  = ltrim( $file, '/' );
		$parts = array();
		foreach ( explode( '/', $file ) as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				return $file;
			}
			$parts[] = $part;
		}
		return implode( '/', $parts );
	}

	/**
	 * Determine whether a conflicting manifest entry still owns an installed resource.
	 *
	 * A missing plugin file is a stale manifest record and may be reclaimed. When the
	 * filesystem cannot be checked, fail closed and preserve the existing owner.
	 *
	 * @param array $mapping Resource mapping.
	 * @return bool
	 */
	private static function resource_exists( $mapping ) {
		$file = self::resource_file( $mapping );
		if ( '' === $file || ! isset( $mapping['type'] ) ) {
			return true;
		}
		if ( 'plugin' === $mapping['type'] ) {
			if ( defined( 'WP_PLUGIN_DIR' ) ) {
				if ( function_exists( 'validate_file' ) && 0 !== validate_file( $file ) ) {
					return true;
				}
				return is_file( trailingslashit( WP_PLUGIN_DIR ) . $file );
			}
			if ( function_exists( 'get_plugins' ) ) {
				return array_key_exists( $file, (array) get_plugins() );
			}
			return true;
		}
		if ( function_exists( 'wp_get_theme' ) ) {
			$theme = wp_get_theme( $file );
			return is_object( $theme ) && $theme->exists();
		}
		return true;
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
		$mapping['repo_full_name'] = WP_Store_Sources::normalize_repository_name( $mapping['repo_full_name'] );
		if ( ! in_array( $mapping['type'], array( 'plugin', 'theme' ), true ) || '' === $mapping['repo_full_name'] ) {
			return new WP_Error( 'wp_store_manifest_invalid', __( 'Invalid resource mapping.', 'wp-store' ) );
		}
		$mapping['slug'] = sanitize_title( $mapping['slug'] );
		$key             = $mapping['type'] . ':' . $mapping['slug'];
		$items           = self::all();
		if ( isset( $items[ $key ]['repo_full_name'] ) && 0 === strcasecmp( $items[ $key ]['repo_full_name'], $mapping['repo_full_name'] ) ) {
			$mapping['repo_full_name'] = $items[ $key ]['repo_full_name'];
		}
		$new_resource_file = self::resource_file( $mapping );

		// Reconcile this installed file's previous slug before checking the destination key.
		foreach ( $items as $existing_key => $existing_mapping ) {
			if ( ! isset( $existing_mapping['type'] ) || $existing_mapping['type'] !== $mapping['type'] ) {
				continue;
			}
			if ( '' !== $new_resource_file && self::resource_file( $existing_mapping ) === $new_resource_file && $existing_key !== $key ) {
				unset( $items[ $existing_key ] );
			}
		}
		if ( isset( $items[ $key ] ) ) {
			$existing_mapping = $items[ $key ];
			$existing_file    = self::resource_file( $existing_mapping );
			if ( $existing_file !== $new_resource_file ) {
				if ( '' !== $existing_file && ! self::resource_exists( $existing_mapping ) ) {
					// The old plugin/theme was removed; its orphaned key must not block reassignment.
					unset( $items[ $key ] );
				} else {
					$owner = '' !== $existing_file ? $existing_file : __( 'nieznany plik', 'wp-store' );
					return new WP_Error(
						'wp_store_manifest_conflict',
						sprintf(
							/* translators: %s: installed plugin or theme file that owns the identifier. */
							__( 'Inny zainstalowany zasób (%s) korzysta już z tego identyfikatora repozytorium.', 'wp-store' ),
							sanitize_text_field( $owner )
						)
					);
				}
			}
		}
		$new_mapping = array_merge(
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
		if ( isset( $items[ $key ] ) && $items[ $key ] === $new_mapping ) {
			return true;
		}
		$items[ $key ] = $new_mapping;
		$updated       = update_option( 'wp_store_manifest', $items, false );
		if ( false === $updated && self::all() !== $items ) {
			return new WP_Error( 'wp_store_manifest_save_failed', __( 'Nie udało się zapisać przypisania źródła. Spróbuj ponownie.', 'wp-store' ) );
		}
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
		$identity = self::resource_file(
			array(
				'type'        => 'plugin',
				'plugin_file' => $plugin_file,
			)
		);
		if ( '' === $identity ) {
			return;
		}
		$items   = self::all();
		$changed = false;
		foreach ( $items as $key => $mapping ) {
			if ( isset( $mapping['type'] ) && 'plugin' === $mapping['type'] && self::resource_file( $mapping ) === $identity ) {
				unset( $items[ $key ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( 'wp_store_manifest', $items, false );
		}
	}

	/**
	 * Find a plugin mapping by its plugin file.
	 *
	 * @param string $plugin_file Plugin basename.
	 * @return array|null
	 */
	public static function by_file( $plugin_file ) {
		$identity = self::resource_file(
			array(
				'type'        => 'plugin',
				'plugin_file' => $plugin_file,
			)
		);
		if ( '' === $identity ) {
			return null;
		}
		foreach ( self::all() as $mapping ) {
			if ( isset( $mapping['type'] ) && 'plugin' === $mapping['type'] && self::resource_file( $mapping ) === $identity ) {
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
