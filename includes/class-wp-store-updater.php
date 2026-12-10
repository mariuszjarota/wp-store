<?php
/**
 * Source-aware update providers and core update policy.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Supplies GitHub updates while protecting mapped resources from WP.org takeover.
 */
final class WP_Store_Updater {
	/**
	 * Register update hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'plugins' ), 99 );
		add_filter( 'pre_set_site_transient_update_themes', array( __CLASS__, 'themes' ), 99 );
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'guard_plugins' ), 99 );
		add_filter( 'site_transient_update_themes', array( __CLASS__, 'guard_themes' ), 99 );
		// Cached update transients may be returned without running pre_set_site_transient_*.
		// Inject GitHub offers on read as well, after source-ownership guards have run.
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'plugins' ), 100 );
		add_filter( 'site_transient_update_themes', array( __CLASS__, 'themes' ), 100 );
		add_filter( 'auto_update_core', array( __CLASS__, 'core_auto_update' ), 99, 2 );
		add_filter( 'allow_minor_auto_core_updates', array( __CLASS__, 'allow_minor_core' ), 99 );
		add_filter( 'allow_major_auto_core_updates', array( __CLASS__, 'allow_major_core' ), 99 );
		add_filter( 'allow_dev_auto_core_updates', array( __CLASS__, 'allow_dev_core' ), 99 );
		add_action( 'admin_notices', array( __CLASS__, 'update_notice' ) );
	}

	/**
	 * Retrieve a valid GitHub release and package URL.
	 *
	 * @param array $mapping Resource mapping.
	 * @return array|false
	 */
	private static function offer( $mapping ) {
		if ( empty( $mapping['source_id'] ) || empty( $mapping['repo_full_name'] ) ) {
			return false;
		}
		$cache_key = 'wps_update_offer_' . md5( $mapping['source_id'] . '|' . strtolower( $mapping['repo_full_name'] ) );
		$cached    = get_transient( $cache_key );
		$stale     = get_transient( $cache_key . '_stale' );
		if ( is_array( $cached ) && ! empty( $cached['version'] ) && ! empty( $cached['package'] ) ) {
			return $cached;
		}
		$source = WP_Store_Sources::get( $mapping['source_id'] );
		if ( ! $source ) {
			return is_array( $stale ) ? $stale : false;
		}
		$release = WP_Store_GitHub::release( $source, $mapping['repo_full_name'] );
		if ( is_wp_error( $release ) || empty( $release['tag_name'] ) ) {
			return is_array( $stale ) ? $stale : false;
		}
		$version = ltrim( (string) $release['tag_name'], 'vV' );
		if ( ! preg_match( '/^\\d+(?:\\.\\d+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', $version ) ) {
			return is_array( $stale ) ? $stale : false;
		}
		$package = WP_Store_GitHub::package( $source, $mapping['repo_full_name'], $release['tag_name'] );
		if ( is_wp_error( $package ) ) {
			return is_array( $stale ) ? $stale : false;
		}
		$offer = array(
			'version' => $version,
			'package' => $package,
			'url'     => isset( $release['html_url'] ) ? $release['html_url'] : '',
		);
		set_transient( $cache_key, $offer, 15 * MINUTE_IN_SECONDS );
		set_transient( $cache_key . '_stale', $offer, 7 * DAY_IN_SECONDS );
		return $offer;
	}
	/**
	 * Build the update offer for WP Store itself.
	 *
	 * WP Store is not stored in its own installed-resource manifest. Its updater
	 * therefore has to register the plugin explicitly or WordPress can never
	 * discover a newer WP Store release.
	 *
	 * @param string $plugin_file Installed plugin basename.
	 * @param string $installed_version Installed version from WordPress' checked transient.
	 * @return object|null
	 */
	private static function self_update_offer( $plugin_file, $installed_version ) {
		$source  = array(
			'owner' => 'mariuszjarota',
			'token' => '',
		);
		$release = WP_Store_GitHub::release( $source, 'mariuszjarota/wp-store' );
		if ( is_wp_error( $release ) || empty( $release['tag_name'] ) ) {
			return null;
		}
		$version = ltrim( (string) $release['tag_name'], 'vV' );
		if ( ! preg_match( '/^\\d+(?:\\.\\d+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', $version ) || version_compare( $version, $installed_version, '<=' ) ) {
			return null;
		}

		$package = '';
		if ( ! empty( $release['assets'] ) && is_array( $release['assets'] ) ) {
			$asset_name = 'wp-store-' . $version . '.zip';
			foreach ( $release['assets'] as $asset ) {
				if ( isset( $asset['name'], $asset['browser_download_url'] ) && $asset_name === $asset['name'] && 0 === strpos( $asset['browser_download_url'], 'https://github.com/mariuszjarota/wp-store/releases/download/' ) ) {
					$package = esc_url_raw( $asset['browser_download_url'] );
					break;
				}
			}
		}
		if ( '' === $package ) {
			$package = WP_Store_GitHub::package( $source, 'mariuszjarota/wp-store', $release['tag_name'] );
			if ( is_wp_error( $package ) ) {
				return null;
			}
		}

		return (object) array(
			'slug'        => 'wp-store',
			'plugin'      => $plugin_file,
			'new_version' => $version,
			'url'         => isset( $release['html_url'] ) ? esc_url_raw( $release['html_url'] ) : 'https://github.com/mariuszjarota/wp-store',
			'package'     => $package,
		);
	}

	/**
	 * Find configured repositories matching installed plugin directory slugs without loading every repository's metadata.
	 *
	 * @param array $plugins Installed plugin headers.
	 * @return array
	 */
	private static function matching_plugin_repositories( $plugins ) {
		$slugs = array();
		foreach ( $plugins as $plugin_file => $plugin_data ) {
			unset( $plugin_data );
			$directory = dirname( $plugin_file );
			$slugs[]   = '.' === $directory ? sanitize_title( basename( $plugin_file, '.php' ) ) : sanitize_title( $directory );
		}
		$slugs        = array_unique( $slugs );
		$repositories = array();
		// Use the normalized local catalog. Update checks must not enumerate GitHub
		// owners or download repository metadata just to match installed plugins.
		foreach ( WP_Store_Sources::all_repos( 'plugin' ) as $item ) {
			if ( ! in_array( sanitize_title( $item['repo'] ), $slugs, true ) ) {
				continue;
			}
			$repositories[] = array(
				'source_id' => $item['source_id'],
				'full'      => $item['full'],
				'repo'      => $item['repo'],
			);
		}
		return $repositories;
	}

	/**
	 * Create source mappings for installed plugins whose directory exactly matches a configured GitHub repository.
	 *
	 * This recovers plugins installed manually or through a local ZIP, which cannot
	 * otherwise receive GitHub updates because no WP-Store install manifest exists.
	 *
	 * @param array $plugins Installed plugin headers keyed by plugin basename.
	 * @param array $repositories Configured GitHub repositories.
	 * @return void
	 */
	public static function map_installed_plugins( $plugins, $repositories ) {
		if ( ! is_array( $plugins ) || ! is_array( $repositories ) ) {
			return;
		}
		$known = array();
		foreach ( WP_Store_Manifest::all() as $mapping ) {
			if ( 'plugin' === $mapping['type'] && ! empty( $mapping['plugin_file'] ) ) {
				$known[ $mapping['plugin_file'] ] = true;
			}
		}
		foreach ( $plugins as $plugin_file => $plugin_data ) {
			if ( isset( $known[ $plugin_file ] ) || 'wp-store/wp-store.php' === $plugin_file ) {
				continue;
			}
			$directory = dirname( $plugin_file );
			$slug      = '.' === $directory ? sanitize_title( basename( $plugin_file, '.php' ) ) : sanitize_title( $directory );
			foreach ( $repositories as $repository ) {
				if ( empty( $repository['source_id'] ) || empty( $repository['full'] ) || empty( $repository['repo'] ) || sanitize_title( $repository['repo'] ) !== $slug ) {
					continue;
				}
				WP_Store_Manifest::put(
					array(
						'source_id'      => $repository['source_id'],
						'repo_full_name' => $repository['full'],
						'type'           => 'plugin',
						'slug'           => $slug,
						'plugin_file'    => $plugin_file,
						'version'        => isset( $plugin_data['Version'] ) ? sanitize_text_field( $plugin_data['Version'] ) : '',
						'source_pinned'  => true,
					)
				);
				$known[ $plugin_file ] = true;
				break;
			}
		}
	}

	/**
	 * Inject plugin update offers.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function plugins( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		$store_plugin_file = plugin_basename( dirname( __DIR__ ) . '/wp-store.php' );
		if ( isset( $transient->checked[ $store_plugin_file ] ) ) {
			unset( $transient->response[ $store_plugin_file ] );
			$self_offer = self::self_update_offer( $store_plugin_file, $transient->checked[ $store_plugin_file ] );
			if ( $self_offer ) {
				$transient->response[ $store_plugin_file ] = $self_offer;
			}
		}

		if ( function_exists( 'get_plugins' ) ) {
			$installed_plugins = get_plugins();
			if ( is_array( $installed_plugins ) ) {
				self::map_installed_plugins( $installed_plugins, self::matching_plugin_repositories( $installed_plugins ) );
			}
		}

		foreach ( WP_Store_Manifest::all() as $mapping ) {
			if ( 'plugin' !== $mapping['type'] || empty( $mapping['plugin_file'] ) || ! isset( $transient->checked[ $mapping['plugin_file'] ] ) ) {
				continue;
			}
			unset( $transient->response[ $mapping['plugin_file'] ] );
			$offer = self::offer( $mapping );
			if ( $offer && version_compare( $offer['version'], $transient->checked[ $mapping['plugin_file'] ], '>' ) ) {
				$transient->response[ $mapping['plugin_file'] ] = (object) array(
					'slug'             => $mapping['slug'],
					'plugin'           => $mapping['plugin_file'],
					'new_version'      => $offer['version'],
					'url'              => $offer['url'],
					'package'          => $offer['package'],
					'_wp_store_source' => true,
				);
			}
		}
		return $transient;
	}

	/**
	 * Inject theme update offers.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function themes( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		foreach ( WP_Store_Manifest::all() as $mapping ) {
			if ( 'theme' !== $mapping['type'] || empty( $mapping['stylesheet'] ) || ! isset( $transient->checked[ $mapping['stylesheet'] ] ) ) {
				continue;
			}
			unset( $transient->response[ $mapping['stylesheet'] ] );
			$offer = self::offer( $mapping );
			if ( $offer && version_compare( $offer['version'], $transient->checked[ $mapping['stylesheet'] ], '>' ) ) {
				$transient->response[ $mapping['stylesheet'] ] = array(
					'theme'            => $mapping['stylesheet'],
					'new_version'      => $offer['version'],
					'url'              => $offer['url'],
					'package'          => $offer['package'],
					'_wp_store_source' => true,
				);
			}
		}
		return $transient;
	}

	/**
	 * Prevent WP.org from replacing a mapped GitHub plugin update.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function guard_plugins( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->response ) ) {
			return $transient;
		}
		foreach ( WP_Store_Manifest::all() as $mapping ) {
			if ( 'plugin' !== $mapping['type'] || 'wordpress.org' === $mapping['source_id'] || empty( $mapping['plugin_file'] ) ) {
				continue;
			}
			$offer = isset( $transient->response[ $mapping['plugin_file'] ] ) ? $transient->response[ $mapping['plugin_file'] ] : null;
			if ( $offer && empty( $offer->_wp_store_source ) ) {
				unset( $transient->response[ $mapping['plugin_file'] ] );
			}
		}
		return $transient;
	}

	/**
	 * Prevent WP.org from replacing a mapped GitHub theme update.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function guard_themes( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->response ) ) {
			return $transient;
		}
		foreach ( WP_Store_Manifest::all() as $mapping ) {
			if ( 'theme' !== $mapping['type'] || 'wordpress.org' === $mapping['source_id'] || empty( $mapping['stylesheet'] ) ) {
				continue;
			}
			$offer = isset( $transient->response[ $mapping['stylesheet'] ] ) ? $transient->response[ $mapping['stylesheet'] ] : null;
			if ( $offer && empty( $offer['_wp_store_source'] ) ) {
				unset( $transient->response[ $mapping['stylesheet'] ] );
			}
		}
		return $transient;
	}

	/**
	 * Apply the explicit WP-Store automatic Core update setting.
	 *
	 * WordPress Core packages remain downloaded from the official WordPress update API.
	 *
	 * @param bool  $update Whether Core should update automatically.
	 * @param array $item Core update data.
	 * @return bool
	 */
	public static function core_auto_update( $update, $item ) {
		unset( $item );
		$settings = get_option( 'wp_store_settings', array() );
		if ( isset( $settings['core_auto_updates'] ) ) {
			return (bool) $settings['core_auto_updates'];
		}
		return $update;
	}

	/**
	 * Preserve or disable minor Core automatic updates.
	 *
	 * @param bool $allow Whether minor updates are allowed.
	 * @return bool
	 */
	public static function allow_minor_core( $allow ) {
		$settings = get_option( 'wp_store_settings', array() );
		return isset( $settings['core_auto_updates'] ) ? (bool) $settings['core_auto_updates'] : $allow;
	}

	/**
	 * Preserve or disable major Core automatic updates.
	 *
	 * @param bool $allow Whether major updates are allowed.
	 * @return bool
	 */
	public static function allow_major_core( $allow ) {
		$settings = get_option( 'wp_store_settings', array() );
		return isset( $settings['core_major_auto_updates'] ) ? (bool) $settings['core_major_auto_updates'] : $allow;
	}

	/**
	 * Preserve or disable development Core automatic updates.
	 *
	 * @param bool $allow Whether development updates are allowed.
	 * @return bool
	 */
	public static function allow_dev_core( $allow ) {
		$settings = get_option( 'wp_store_settings', array() );
		return isset( $settings['core_dev_auto_updates'] ) ? (bool) $settings['core_dev_auto_updates'] : $allow;
	}

	/**
	 * Explain the Core update channel and current policy.
	 *
	 * @return void
	 */
	public static function update_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing; this notice does not change state.
		if ( ! current_user_can( 'update_core' ) || ! isset( $_GET['page'] ) || 'wp-store' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>';
		esc_html_e( 'Aktualizacje WordPress Core są sprawdzane i instalowane przez natywny mechanizm WordPress. WP-Store zarządza zasadami automatycznych aktualizacji Core, a źródła GitHub obsługują wyłącznie przypisane wtyczki i motywy.', 'wp-store' );
		echo '</p></div>';
	}
}
