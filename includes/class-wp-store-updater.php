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
	 * Resolve the icon for a mapped update row, preserving its exact source.
	 *
	 * @param array|null $mapping  Installed resource ownership mapping.
	 * @param string     $fallback Existing WordPress update-offer icon.
	 * @return string
	 */
	public static function mapped_icon( $mapping, $fallback = '' ) {
		if ( is_array( $mapping ) && '__self' === ( isset( $mapping['source_id'] ) ? $mapping['source_id'] : '' ) && ! empty( $mapping['repo_full_name'] ) ) {
			$repo_parts = explode( '/', (string) $mapping['repo_full_name'], 2 );
			$source_id  = 'github-' . strtolower( $repo_parts[0] );
			$image      = WP_Store_Sources::repository_image( $source_id, $mapping['repo_full_name'], isset( $mapping['type'] ) ? $mapping['type'] : '' );
			if ( '' !== $image ) {
				return $image;
			}
			if ( is_string( $fallback ) && '' !== $fallback ) {
				return $fallback;
			}
			return defined( 'WP_STORE_URL' ) ? WP_STORE_URL . 'assets/logo.svg' : '';
		}
		if ( is_array( $mapping ) && ! empty( $mapping['source_id'] ) && 'wordpress.org' !== $mapping['source_id'] && ! empty( $mapping['repo_full_name'] ) ) {
			$image = WP_Store_Sources::repository_image(
				$mapping['source_id'],
				$mapping['repo_full_name'],
				isset( $mapping['type'] ) ? $mapping['type'] : ''
			);
			if ( '' !== $image ) {
				return $image;
			}
		}
		return is_string( $fallback ) ? $fallback : '';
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
	 * Canonical mapping for WP Store's built-in GitHub update source.
	 *
	 * @return array
	 */
	public static function self_mapping() {
		return array(
			'source_id'      => '__self',
			'repo_full_name' => 'mariuszjarota/wp-store',
			'type'           => 'plugin',
			'slug'           => 'wp-store',
			'plugin_file'    => plugin_basename( dirname( __DIR__ ) . '/wp-store.php' ),
		);
	}

	/**
	 * Resolve WP Store's catalog version through the same release resolver as self-updates.
	 *
	 * A short cooldown bounds forced GitHub revalidation when the catalog renders the
	 * featured card, list row and product sheet during the same browsing session.
	 *
	 * @param bool $force Ignore the catalog revalidation cooldown.
	 * @return string Latest verified version, or an empty string when unavailable.
	 */
	public static function self_release_version( $force = false ) {
		$mapping = self::self_mapping();
		$source  = self::source_for( $mapping );
		if ( ! $source ) {
			return '';
		}

		$cooldown_key = 'wps_self_catalog_version_check';
		$cached       = get_transient( $cooldown_key );
		if ( ! $force && is_array( $cached ) && isset( $cached['version'] ) ) {
			return (string) $cached['version'];
		}
		if ( ! $force && false !== $cached ) {
			// Another request is already revalidating this repository.
			return '';
		}

		// Set a short-lived lock before contacting GitHub so concurrent catalog
		// renders cannot create a burst of identical release/tag requests.
		set_transient( $cooldown_key, array( 'checking' => true ), 10 * MINUTE_IN_SECONDS );
		$version = WP_Store_GitHub::latest_version( $source, $mapping['repo_full_name'], true );
		$version = is_string( $version ) ? $version : '';
		set_transient( $cooldown_key, array( 'version' => $version ), 10 * MINUTE_IN_SECONDS );
		return $version;
	}

	/**
	 * Resources whose updates come from GitHub, including WP Store itself.
	 *
	 * @return array
	 */
	private static function watched() {
		$mappings = array( self::self_mapping() );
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
	 * @param float $budget     Seconds available; 0 for no limit.
	 * @param int   $offset     First watched mapping to process in a resumable batch.
	 * @param int   $batch_size Maximum mappings to process; 0 processes all mappings.
	 * @return array Check completion, counts, rate-limit state and sanitized errors.
	 */
	public static function refresh_all( $force = false, $budget = 25.0, $offset = 0, $batch_size = 0 ) {
		$deadline = $budget > 0 ? microtime( true ) + $budget : 0.0;
		$all      = self::watched();
		$total    = count( $all );
		$offset   = max( 0, min( $total, absint( $offset ) ) );
		$batch    = $batch_size > 0 ? array_slice( $all, $offset, absint( $batch_size ) ) : $all;
		$count    = count( $batch );
		$cursor   = 0 === $batch_size && $total > 0 ? absint( get_option( 'wp_store_watch_cursor', 0 ) ) % $total : 0;
		$result   = array(
			'checked'     => 0,
			'available'   => 0,
			'limited'     => false,
			'complete'    => true,
			'total'       => $total,
			'next_offset' => $offset,
			'errors'      => array(),
		);

		for ( $i = 0; $i < $count; $i++ ) {
			if ( $deadline > 0 && microtime( true ) >= $deadline ) {
				$result['complete']    = false;
				$result['next_offset'] = $offset + $i;
				if ( 0 === $batch_size ) {
					$result['errors'][] = array(
						'code'       => 'wp_store_check_timeout',
						'repository' => '',
					);
					update_option( 'wp_store_watch_cursor', ( $cursor + $i ) % max( 1, $total ), false );
					if ( $force ) {
						self::record_check_attempt( $result );
					}
				}
				return $result;
			}

			$mapping = 0 === $batch_size ? $all[ ( $cursor + $i ) % $total ] : $batch[ $i ];
			$source  = self::source_for( $mapping );
			$repo    = isset( $mapping['repo_full_name'] ) ? (string) $mapping['repo_full_name'] : '';

			if ( ! $source ) {
				$result['errors'][] = array(
					'code'       => 'wp_store_source_unavailable',
					'repository' => $repo,
				);
				continue;
			}

			$limited_until = WP_Store_GitHub::limited_until( $source );
			if ( $limited_until > 0 ) {
				$result['limited']  = true;
				$result['errors'][] = array(
					'code'       => 'wp_store_github_rate_limited',
					'repository' => $repo,
				);
				continue;
			}

			$error = null;
			$offer = self::offer( $mapping, true, $force, $error, (bool) $force );
			if ( false !== $error ) {
				$error_code = isset( $error['code'] ) ? $error['code'] : 'wp_store_source_check_failed';
				if ( in_array( $error_code, array( 'wp_store_github_rate_limit', 'wp_store_github_web_limited', 'wp_store_github_rate_limited' ), true ) ) {
					$result['limited'] = true;
				}
				$result['errors'][] = array(
					'code'       => $error_code,
					'repository' => $repo,
				);
				continue;
			}

			++$result['checked'];
			$installed_version = self::installed_version( $mapping );
			if ( $offer && '' !== $installed_version && version_compare( $offer['version'], $installed_version, '>' ) ) {
				++$result['available'];
			}
		}

		$result['next_offset'] = $offset + $count;
		$result['complete']    = 0 === $batch_size || $result['next_offset'] >= $total;
		if ( 0 === $batch_size ) {
			update_option( 'wp_store_watch_cursor', 0, false );
		}
		if ( $force && 0 === $batch_size ) {
			self::record_check_attempt( $result );
			if ( empty( $result['errors'] ) ) {
				update_option( 'wp_store_last_check', time(), false );
			}
		}
		return $result;
	}

	/**
	 * Read the actual installed version for a watched resource.
	 *
	 * WP Store has no manifest row, so its version must come from the plugin header
	 * just like the Installed screen and WordPress update transient.
	 *
	 * @param array $mapping Resource mapping.
	 * @return string
	 */
	private static function installed_version( $mapping ) {
		if ( '__self' === ( isset( $mapping['source_id'] ) ? $mapping['source_id'] : '' ) && ! empty( $mapping['plugin_file'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$plugins = get_plugins();
			return isset( $plugins[ $mapping['plugin_file'] ]['Version'] )
				? (string) $plugins[ $mapping['plugin_file'] ]['Version']
				: '';
		}
		return isset( $mapping['version'] ) ? (string) $mapping['version'] : '';
	}

	/**
	 * Persist the outcome of an automatic or manual check without advancing the
	 * last-successful-check timestamp for failed or incomplete passes.
	 *
	 * @param array $result Check result.
	 * @return void
	 */
	private static function record_check_attempt( $result ) {
		update_option( 'wp_store_last_check_attempt', time(), false );
		update_option( 'wp_store_last_check_result', empty( $result['complete'] ) ? 'incomplete' : ( empty( $result['errors'] ) ? 'success' : 'failed' ), false );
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
	public static function source_for( $mapping ) {
		if ( ! is_array( $mapping ) || empty( $mapping['source_id'] ) ) {
			return null;
		}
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
	 * @param array            $mapping       Resource mapping.
	 * @param bool             $allow_network Whether GitHub may be contacted; false serves caches only.
	 * @param bool             $force         Revalidate even when the cached offer is fresh.
	 * @param array|false|null $error Optional sanitized verification error output.
	 * @param bool             $strict       Do not fall back to stale data after a verification error.
	 * @return array|false
	 */
	private static function offer( $mapping, $allow_network = true, $force = false, &$error = null, $strict = false ) {
		$error = false;
		if ( empty( $mapping['source_id'] ) || empty( $mapping['repo_full_name'] ) ) {
			$error = array( 'code' => 'wp_store_invalid_mapping' );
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
			$error = array( 'code' => 'wp_store_source_unavailable' );
			return ! $strict && self::usable_offer( $stale, $mapping ) ? $stale : false;
		}
		$release = WP_Store_GitHub::release( $source, $mapping['repo_full_name'], $force, false, $strict );
		if ( is_wp_error( $release ) || empty( $release['tag_name'] ) ) {
			$error = array( 'code' => is_wp_error( $release ) ? sanitize_key( $release->get_error_code() ) : 'wp_store_release_unavailable' );
			return ! $strict && self::usable_offer( $stale, $mapping ) ? $stale : false;
		}
		$version = ltrim( (string) $release['tag_name'], 'vV' );
		if ( ! preg_match( '/^\\d+(?:\\.\\d+){1,3}(?:[-+][A-Za-z0-9.-]+)?$/', $version ) ) {
			$error = array( 'code' => 'wp_store_invalid_release_version' );
			return ! $strict && self::usable_offer( $stale, $mapping ) ? $stale : false;
		}
		$package = '';
		if ( empty( $release['private'] ) && ! empty( $release['assets'] ) ) {
			// A release asset is the clean build; fall back to the source archive.
			$package = esc_url_raw( WP_Store_Release_Parser::pick_package_asset( $release['assets'], $mapping['slug'], $version, 'https://github.com/' . $mapping['repo_full_name'] . '/releases/download/' . rawurlencode( (string) $release['tag_name'] ) . '/' ) );
		}
		if ( '' === $package ) {
			$package = WP_Store_GitHub::package( $source, $mapping['repo_full_name'], $release['tag_name'], true );
			if ( is_wp_error( $package ) ) {
				$error = array( 'code' => sanitize_key( $package->get_error_code() ) );
				return ! $strict && self::usable_offer( $stale, $mapping ) ? $stale : false;
			}
			if ( ! is_string( $package ) || '' === $package ) {
				$error = array( 'code' => 'wp_store_package_unavailable' );
				return ! $strict && self::usable_offer( $stale, $mapping ) ? $stale : false;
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
	 * Invalidate WordPress Core's theme update transient after a source assignment changes.
	 *
	 * @return void
	 */
	public static function invalidate_theme_update_cache() {
		delete_site_transient( 'update_themes' );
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

		foreach ( self::watched() as $mapping ) {
			if ( empty( $mapping['plugin_file'] ) || ! isset( $transient->checked[ $mapping['plugin_file'] ] ) ) {
				continue;
			}
			if ( 'plugin' !== $mapping['type'] || 'wordpress.org' === $mapping['source_id'] ) {
				// WordPress Core owns the native WordPress.org update transient and package.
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
				$entry                     = array(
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
				$entry['_wp_store_source'] = true;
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
			if ( 'theme' !== $mapping['type'] || 'wordpress.org' === $mapping['source_id'] || empty( $mapping['stylesheet'] ) || ! isset( $transient->checked[ $mapping['stylesheet'] ] ) ) {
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
		$self_file  = self::self_mapping()['plugin_file'];
		$self_offer = isset( $transient->response[ $self_file ] ) ? (array) $transient->response[ $self_file ] : array();
		if ( ! empty( $self_offer ) && empty( $self_offer['_wp_store_source'] ) ) {
			unset( $transient->response[ $self_file ] );
		}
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
