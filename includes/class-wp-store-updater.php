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
		// Inject GitHub offers on read as well, but only from local caches: a page view must
		// never wait for GitHub. The background watcher keeps those caches fresh.
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'cached_plugins' ), 100 );
		add_filter( 'site_transient_update_themes', array( __CLASS__, 'cached_themes' ), 100 );
		add_filter( 'auto_update_core', array( __CLASS__, 'core_auto_update' ), 99, 2 );
		add_filter( 'allow_minor_auto_core_updates', array( __CLASS__, 'allow_minor_core' ), 99 );
		add_filter( 'allow_major_auto_core_updates', array( __CLASS__, 'allow_major_core' ), 99 );
		add_filter( 'allow_dev_auto_core_updates', array( __CLASS__, 'allow_dev_core' ), 99 );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- The interval is an administrator setting (minimum 10 minutes).
		add_action( 'wp_store_check_releases', array( __CLASS__, 'watch' ) );
		self::schedule();
	}

	/**
	 * Rebuild WordPress update transients after a completed WP-Store update.
	 *
	 * Clearing both caches forces WordPress to compare the newly installed
	 * plugin/theme versions with current WordPress.org and WP-Store offers.
	 *
	 * @return void
	 */
	public static function refresh_after_update() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';

		wp_clean_plugins_cache( true );
		wp_clean_themes_cache( true );
		wp_update_plugins();
		wp_update_themes();
	}

	/**
	 * Best icon URL of a plugin update offer, or an empty string.
	 *
	 * Only HTTPS images are used; the caller falls back to a letter glyph.
	 *
	 * @param object|array $offer Update offer from the update_plugins transient.
	 * @return string
	 */
	public static function offer_icon( $offer ) {
		$offer = (array) $offer;
		$icons = isset( $offer['icons'] ) ? (array) $offer['icons'] : array();
		foreach ( array( 'svg', '2x', '1x', 'default' ) as $size ) {
			if ( ! empty( $icons[ $size ] ) && is_string( $icons[ $size ] ) && 0 === strpos( $icons[ $size ], 'https://' ) ) {
				return $icons[ $size ];
			}
		}
		return '';
	}

	/**
	 * Background check interval chosen in the settings, in seconds.
	 *
	 * @return int
	 */
	public static function interval() {
		$settings = get_option( 'wp_store_settings', array() );
		$minutes  = is_array( $settings ) && isset( $settings['check_interval'] ) ? absint( $settings['check_interval'] ) : 15;
		return in_array( $minutes, array( 10, 15, 30, 60 ), true ) ? $minutes * MINUTE_IN_SECONDS : 15 * MINUTE_IN_SECONDS;
	}

	/**
	 * Whether background release checks are enabled.
	 *
	 * @return bool
	 */
	public static function background_enabled() {
		$settings = get_option( 'wp_store_settings', array() );
		return ! is_array( $settings ) || ! array_key_exists( 'background_checks', $settings ) || ! empty( $settings['background_checks'] );
	}

	/**
	 * Register the watcher interval.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		$schedules['wp_store_watch'] = array(
			'interval' => self::interval(),
			'display'  => __( 'WP Store release watcher', 'wp-store' ),
		);
		return $schedules;
	}

	/**
	 * Keep the watcher event in line with the settings.
	 *
	 * @return void
	 */
	public static function schedule() {
		$next = wp_next_scheduled( 'wp_store_check_releases' );
		if ( self::background_enabled() && ! $next ) {
			wp_schedule_event( time() + 120, 'wp_store_watch', 'wp_store_check_releases' );
		} elseif ( ! self::background_enabled() && $next ) {
			wp_clear_scheduled_hook( 'wp_store_check_releases' );
		}
	}

	/**
	 * Resources whose updates come from GitHub, including WP Store itself.
	 *
	 * @return array
	 */
	private static function watched() {
		$mappings = array(
			array(
				'source_id'      => '__self',
				'repo_full_name' => 'mariuszjarota/wp-store',
				'type'           => 'plugin',
				'slug'           => 'wp-store',
				'plugin_file'    => plugin_basename( dirname( __DIR__ ) . '/wp-store.php' ),
			),
		);
		foreach ( WP_Store_Manifest::all() as $mapping ) {
			if ( ! empty( $mapping['source_id'] ) && 'wordpress.org' !== $mapping['source_id'] && ! empty( $mapping['repo_full_name'] ) ) {
				$mappings[] = $mapping;
			}
		}
		return $mappings;
	}

	/**
	 * Revalidate every GitHub-delivered resource.
	 *
	 * Public repositories are checked through github.com and the others with
	 * conditional requests, so a pass normally costs no REST API quota at all.
	 *
	 * @param bool  $force   Ignore cache lifetimes.
	 * @param float $budget  Seconds available; 0 for no limit.
	 * @return array checked, available, limited.
	 */
	public static function refresh_all( $force = false, $budget = 25.0 ) {
		$deadline = $budget > 0 ? microtime( true ) + $budget : 0.0;
		$result   = array(
			'checked'   => 0,
			'available' => 0,
			'limited'   => false,
		);
		$targets  = self::watched();
		$count    = count( $targets );
		$cursor   = $count > 0 ? absint( get_option( 'wp_store_watch_cursor', 0 ) ) % $count : 0;
		for ( $i = 0; $i < $count; $i++ ) {
			if ( $deadline > 0 && microtime( true ) > $deadline ) {
				update_option( 'wp_store_watch_cursor', ( $cursor + $i ) % $count, false );
				return $result;
			}
			$mapping = $targets[ ( $cursor + $i ) % $count ];
			$source  = self::source_for( $mapping );
			if ( $source && WP_Store_GitHub::limited_until( $source ) > 0 ) {
				$result['limited'] = true;
				continue;
			}
			$offer = self::offer( $mapping, true, $force );
			++$result['checked'];
			if ( $offer && ! empty( $mapping['version'] ) && version_compare( $offer['version'], $mapping['version'], '>' ) ) {
				++$result['available'];
			}
		}
		update_option( 'wp_store_watch_cursor', 0, false );
		update_option( 'wp_store_last_check', time(), false );
		return $result;
	}

	/**
	 * Cron callback.
	 *
	 * @return void
	 */
	public static function watch() {
		if ( self::background_enabled() ) {
			self::refresh_all( false );
		}
	}

	/**
	 * Resolve the source of a mapping; WP Store itself always uses its public repository.
	 *
	 * @param array $mapping Resource mapping.
	 * @return array|null
	 */
	private static function source_for( $mapping ) {
		if ( '__self' === $mapping['source_id'] ) {
			return array(
				'id'    => '__self',
				'owner' => 'mariuszjarota',
				'token' => '',
			);
		}
		return WP_Store_Sources::get( $mapping['source_id'] );
	}

	/**
	 * Validate a cached offer before it is exposed to WordPress.
	 *
	 * Old cache entries without an immutable tag/source reference are deliberately
	 * rejected so an upgrade cannot fall back to a moving HEAD archive.
	 *
	 * @param mixed $offer   Cached offer.
	 * @param array $mapping Resource mapping.
	 * @return bool
	 */
	private static function usable_offer( $offer, $mapping ) {
		if ( ! is_array( $offer ) || empty( $offer['version'] ) || empty( $offer['package'] ) || empty( $offer['tag'] ) || empty( $offer['source_id'] ) || empty( $offer['repository'] ) ) {
			return false;
		}
		if ( (string) $offer['source_id'] !== (string) $mapping['source_id'] || 0 !== strcasecmp( (string) $offer['repository'], (string) $mapping['repo_full_name'] ) ) {
			return false;
		}
		$package_tag = WP_Store_Release_Parser::tag_from_package_url( $offer['package'], $mapping['repo_full_name'] );
		return '' !== $package_tag && hash_equals( (string) $offer['tag'], $package_tag );
	}

	/**
	 * Retrieve a valid GitHub release and package URL.
	 *
	 * @param array $mapping       Resource mapping.
	 * @param bool  $allow_network Whether GitHub may be contacted; false serves caches only.
	 * @param bool  $force         Revalidate even when the cached offer is fresh.
	 * @return array|false
	 */
	private static function offer( $mapping, $allow_network = true, $force = false ) {
		if ( empty( $mapping['source_id'] ) || empty( $mapping['repo_full_name'] ) ) {
			return false;
		}
		// One repository can deliver several resources. Keying the offer by the
		// repository alone let the second resource of a repository read the
		// first one's cached package during a bulk update, so it installed the
		// wrong ZIP and failed. The slug and type identify the resource.
		$resource  = isset( $mapping['slug'] ) ? strtolower( (string) $mapping['slug'] ) : '';
		$resource .= '|' . ( isset( $mapping['type'] ) ? (string) $mapping['type'] : '' );
		$cache_key = 'wps_update_offer_' . md5( $mapping['source_id'] . '|' . strtolower( $mapping['repo_full_name'] ) . '|' . $resource );
		$cached    = get_transient( $cache_key );
		$stale     = get_transient( $cache_key . '_stale' );
		if ( ! $force && self::usable_offer( $cached, $mapping ) ) {
			return $cached;
		}
		if ( ! $allow_network ) {
			return self::usable_offer( $stale, $mapping ) ? $stale : false;
		}
		$source = self::source_for( $mapping );
		if ( ! $source ) {
			return self::usable_offer( $stale, $mapping ) ? $stale : false;
		}
		$release = WP_Store_GitHub::release( $source, $mapping['repo_full_name'], $force );
		if ( is_wp_error( $release ) || empty( $release['tag_name'] ) ) {
			return self::usable_offer( $stale, $mapping ) ? $stale : false;
		}
		$version = ltrim( (string) $release['tag_name'], 'vV' );
		if ( ! preg_match( '/^\\d+(?:\\.\\d+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', $version ) ) {
			return self::usable_offer( $stale, $mapping ) ? $stale : false;
		}
		$package = '';
		if ( empty( $release['private'] ) && ! empty( $release['assets'] ) ) {
			// A release asset is the clean build; fall back to the source archive.
			$package = esc_url_raw( WP_Store_Release_Parser::pick_package_asset( $release['assets'], $mapping['slug'], $version, 'https://github.com/' . $mapping['repo_full_name'] . '/releases/download/' . rawurlencode( (string) $release['tag_name'] ) . '/' ) );
		}
		if ( '' === $package ) {
			$package = WP_Store_GitHub::package( $source, $mapping['repo_full_name'], $release['tag_name'], true );
			if ( is_wp_error( $package ) ) {
				return self::usable_offer( $stale, $mapping ) ? $stale : false;
			}
		}
		$offer = array(
			'version'    => $version,
			'tag'        => (string) $release['tag_name'],
			'release_id' => isset( $release['release_id'] ) ? absint( $release['release_id'] ) : 0,
			'source_id'  => (string) $mapping['source_id'],
			'repository' => (string) $mapping['repo_full_name'],
			'package'    => $package,
			'url'        => isset( $release['html_url'] ) ? $release['html_url'] : '',
			'notes'      => isset( $release['notes'] ) ? $release['notes'] : '',
		);
		set_transient( $cache_key, $offer, 5 * MINUTE_IN_SECONDS );
		set_transient( $cache_key . '_stale', $offer, 7 * DAY_IN_SECONDS );
		return $offer;
	}

	/**
	 * Invalidate an offer after GitHub confirms its package is missing or unusable.
	 *
	 * @param array $mapping Resource mapping.
	 * @return void
	 */
	public static function invalidate_offer( $mapping ) {
		if ( empty( $mapping['source_id'] ) || empty( $mapping['repo_full_name'] ) ) {
			return;
		}
		$resource  = isset( $mapping['slug'] ) ? strtolower( (string) $mapping['slug'] ) : '';
		$resource .= '|' . ( isset( $mapping['type'] ) ? (string) $mapping['type'] : '' );
		$cache_key = 'wps_update_offer_' . md5( $mapping['source_id'] . '|' . strtolower( $mapping['repo_full_name'] ) . '|' . $resource );
		delete_transient( $cache_key );
		delete_transient( $cache_key . '_stale' );
	}

	/**
	 * Update offer for a resource, from local caches only.
	 *
	 * @param array $mapping Resource mapping.
	 * @return array|false
	 */
	public static function cached_offer( $mapping ) {
		return self::offer( $mapping, false );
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
	 * Inject plugin update offers (WordPress is running its own update check).
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function plugins( $transient ) {
		return self::inject_plugins( $transient, true );
	}

	/**
	 * Inject plugin update offers when the cached transient is read; local caches only.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function cached_plugins( $transient ) {
		return self::inject_plugins( $transient, false );
	}

	/**
	 * Inject theme update offers (WordPress is running its own update check).
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function themes( $transient ) {
		return self::inject_themes( $transient, true );
	}

	/**
	 * Inject theme update offers when the cached transient is read; local caches only.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function cached_themes( $transient ) {
		return self::inject_themes( $transient, false );
	}

	/**
	 * Add GitHub plugin offers to an update transient.
	 *
	 * @param object $transient     Update transient.
	 * @param bool   $allow_network Whether GitHub may be contacted.
	 * @return object
	 */
	private static function inject_plugins( $transient, $allow_network ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		if ( $allow_network && function_exists( 'get_plugins' ) ) {
			$installed_plugins = get_plugins();
			if ( is_array( $installed_plugins ) ) {
				self::map_installed_plugins( $installed_plugins, self::matching_plugin_repositories( $installed_plugins ) );
			}
		}

		foreach ( self::watched() as $mapping ) {
			if ( empty( $mapping['plugin_file'] ) || ! isset( $transient->checked[ $mapping['plugin_file'] ] ) ) {
				continue;
			}
			if ( 'plugin' !== $mapping['type'] ) {
				continue;
			}
			$offer = self::offer( $mapping, $allow_network );
			if ( ! $offer && ! $allow_network ) {
				$existing = isset( $transient->response[ $mapping['plugin_file'] ] ) ? (array) $transient->response[ $mapping['plugin_file'] ] : array();
				if ( ! empty( $existing['_wp_store_source'] ) ) {
					unset( $transient->response[ $mapping['plugin_file'] ] );
				}
				continue;
			}
			unset( $transient->response[ $mapping['plugin_file'] ] );
			if ( $offer && version_compare( $offer['version'], $transient->checked[ $mapping['plugin_file'] ], '>' ) ) {
				$entry = array(
					'slug'                    => $mapping['slug'],
					'plugin'                  => $mapping['plugin_file'],
					'new_version'             => $offer['version'],
					'url'                     => $offer['url'],
					'package'                 => $offer['package'],
					'_wp_store_source_id'     => $offer['source_id'],
					'_wp_store_repository'    => $offer['repository'],
					'_wp_store_release_tag'   => $offer['tag'],
					'_wp_store_release_id'    => $offer['release_id'],
					'_wp_store_offer_version' => $offer['version'],
				);
				if ( '__self' !== $mapping['source_id'] ) {
					$entry['_wp_store_source'] = true;
				}
				$transient->response[ $mapping['plugin_file'] ] = (object) $entry;
			}
		}
		return $transient;
	}

	/**
	 * Add GitHub theme offers to an update transient.
	 *
	 * @param object $transient     Update transient.
	 * @param bool   $allow_network Whether GitHub may be contacted.
	 * @return object
	 */
	private static function inject_themes( $transient, $allow_network ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		foreach ( self::watched() as $mapping ) {
			if ( 'theme' !== $mapping['type'] || empty( $mapping['stylesheet'] ) || ! isset( $transient->checked[ $mapping['stylesheet'] ] ) ) {
				continue;
			}
			$offer = self::offer( $mapping, $allow_network );
			if ( ! $offer && ! $allow_network ) {
				$existing = isset( $transient->response[ $mapping['stylesheet'] ] ) ? (array) $transient->response[ $mapping['stylesheet'] ] : array();
				if ( ! empty( $existing['_wp_store_source'] ) ) {
					unset( $transient->response[ $mapping['stylesheet'] ] );
				}
				continue;
			}
			unset( $transient->response[ $mapping['stylesheet'] ] );
			if ( $offer && version_compare( $offer['version'], $transient->checked[ $mapping['stylesheet'] ], '>' ) ) {
				$transient->response[ $mapping['stylesheet'] ] = array(
					'theme'                   => $mapping['stylesheet'],
					'new_version'             => $offer['version'],
					'url'                     => $offer['url'],
					'package'                 => $offer['package'],
					'_wp_store_source'        => true,
					'_wp_store_source_id'     => $offer['source_id'],
					'_wp_store_repository'    => $offer['repository'],
					'_wp_store_release_tag'   => $offer['tag'],
					'_wp_store_release_id'    => $offer['release_id'],
					'_wp_store_offer_version' => $offer['version'],
				);
			}
		}
		return $transient;
	}

	/**
	 * Plugin files that must not receive WordPress.org updates.
	 *
	 * @return string[]
	 */
	public static function blocked() {
		$blocked = get_option( 'wp_store_blocked_plugins', array() );
		return is_array( $blocked ) ? array_values( array_filter( array_map( 'strval', $blocked ) ) ) : array();
	}

	/**
	 * Block or allow WordPress.org updates for one installed plugin.
	 *
	 * @param string $plugin_file Plugin basename.
	 * @param bool   $block       Whether to block WordPress.org updates.
	 * @return void
	 */
	public static function set_blocked( $plugin_file, $block ) {
		$list = array_diff( self::blocked(), array( $plugin_file ) );
		if ( $block ) {
			$list[] = $plugin_file;
		}
		update_option( 'wp_store_blocked_plugins', array_values( $list ), false );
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
		// Plugins the administrator marked as their own never take WordPress.org updates,
		// even when a different plugin on WordPress.org happens to share the slug.
		foreach ( self::blocked() as $blocked_file ) {
			$blocked_offer = isset( $transient->response[ $blocked_file ] ) ? $transient->response[ $blocked_file ] : null;
			if ( $blocked_offer && empty( $blocked_offer->_wp_store_source ) ) {
				unset( $transient->response[ $blocked_file ] );
			}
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
}
