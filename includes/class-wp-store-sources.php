<?php
/**
 * GitHub source and repository registry.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores GitHub owners, encrypted credentials and explicit resource mappings.
 */
final class WP_Store_Sources {
	/**
	 * Option name.
	 *
	 * @var string
	 */
	const OPT = 'wp_store_sources';

	/**
	 * Register default source.
	 *
	 * @return void
	 */
	public static function init() {
		if ( false === get_option( self::OPT, false ) ) {
			update_option(
				self::OPT,
				array(
					'github-mariuszjarota' => array(
						'id'       => 'github-mariuszjarota',
						'owner'    => 'mariuszjarota',
						'label'    => 'GitHub — mariuszjarota',
						'priority' => 10,
						'enabled'  => true,
						'token'    => '',
						'repos'    => array(),
					),
				),
				false
			);
		}
		add_action( 'wp_store_refresh_catalogs', array( __CLASS__, 'refresh_catalogs' ) );
		if ( ! wp_next_scheduled( 'wp_store_refresh_catalogs' ) ) {
			wp_schedule_event( time() + 300, 'twicedaily', 'wp_store_refresh_catalogs' );
		}
	}

	/**
	 * Get all sources.
	 *
	 * @return array
	 */
	public static function all() {
		$sources = get_option( self::OPT, array() );
		return is_array( $sources ) ? $sources : array();
	}

	/**
	 * Get a source by its stable key.
	 *
	 * @param string $id Source key.
	 * @return array|null
	 */
	public static function get( $id ) {
		$sources = self::all();
		$id      = sanitize_key( $id );
		return isset( $sources[ $id ] ) && is_array( $sources[ $id ] ) ? $sources[ $id ] : null;
	}

	/**
	 * Save a source.
	 *
	 * @param array $source Source data.
	 * @return array|WP_Error
	 */
	public static function save( $source ) {
		$sources = self::all();
		$id      = isset( $source['id'] ) ? sanitize_key( $source['id'] ) : '';
		if ( '' === $id ) {
			return new WP_Error( 'wp_store_source_invalid', __( 'Invalid source key.', 'wp-store' ) );
		}
		$existing = isset( $sources[ $id ] ) ? $sources[ $id ] : array();
		if ( ! isset( $source['priority'] ) ) {
			$source['priority'] = isset( $existing['priority'] ) ? absint( $existing['priority'] ) : ( 'mariuszjarota' === strtolower( $source['owner'] ?? '' ) ? 10 : 100 );
		}
		$sources[ $id ] = array_merge( $existing, $source, array( 'id' => $id ) );
		update_option( self::OPT, $sources, false );
		return $sources[ $id ];
	}

	/**
	 * Add an owner source without duplicating an existing public source.
	 *
	 * @param string $owner GitHub user or organization.
	 * @return array|WP_Error
	 */
	public static function add( $owner ) {
		$owner = sanitize_text_field( $owner );
		if ( ! preg_match( '/^[A-Za-z0-9-]{1,39}$/', $owner ) ) {
			return new WP_Error( 'wp_store_owner_invalid', __( 'Invalid GitHub owner.', 'wp-store' ) );
		}
		$id       = 'github-' . strtolower( $owner );
		$existing = self::get( $id );
		if ( $existing ) {
			return $existing;
		}
		return self::save(
			array(
				'id'       => $id,
				'owner'    => $owner,
				'label'    => 'GitHub — ' . $owner,
				'priority' => 'mariuszjarota' === strtolower( $owner ) ? 10 : 100,
				'enabled'  => true,
				'token'    => '',
				'repos'    => array(),
			)
		);
	}

	/**
	 * Decrypt the source token.
	 *
	 * @param array $source Source data.
	 * @return string|WP_Error
	 */
	public static function token( $source ) {
		if ( empty( $source['token'] ) ) {
			return '';
		}
		return WP_Store_Crypto::decrypt( $source['token'] );
	}

	/**
	 * Attach or replace a token on an existing owner source.
	 *
	 * @param string $id Source key.
	 * @param string $token GitHub token.
	 * @return true|WP_Error
	 */
	public static function set_token( $id, $token ) {
		$source = self::get( $id );
		$token  = trim( (string) $token );
		if ( ! $source || '' === $token || strlen( $token ) > 512 || preg_match( '/\s/', $token ) ) {
			return new WP_Error( 'wp_store_token_invalid', __( 'Invalid source or token.', 'wp-store' ) );
		}
		$encrypted = WP_Store_Crypto::encrypt( $token );
		if ( is_wp_error( $encrypted ) ) {
			return $encrypted;
		}
		$source['token']  = $encrypted;
		$source['access'] = 'private';
		self::save( $source );
		delete_transient( 'wps_repos_' . md5( $id ) );
		delete_transient( 'wps_repos_' . md5( $id ) . '_stale' );
		delete_transient( 'wps_catalog_' . md5( $id ) );
		delete_transient( 'wps_catalog_' . md5( $id ) . '_stale' );
		return true;
	}

	/**
	 * Add a repository/type mapping using a deterministic unique key.
	 *
	 * Public and private access to the same repository share one mapping; adding a
	 * token changes access to the existing owner source rather than creating a copy.
	 *
	 * @param string $source_id Source key.
	 * @param string $full_name Owner/repository.
	 * @param string $type Plugin or theme.
	 * @return array|WP_Error
	 */
	public static function add_repo( $source_id, $full_name, $type ) {
		$source = self::get( $source_id );
		$parts  = explode( '/', trim( (string) $full_name, '/' ) );
		if ( ! $source || 2 !== count( $parts ) || strtolower( $parts[0] ) !== strtolower( $source['owner'] ) || ! in_array( $type, array( 'plugin', 'theme' ), true ) || ! preg_match( '/^[A-Za-z0-9_.-]{1,100}$/', $parts[1] ) ) {
			return new WP_Error( 'wp_store_repo_invalid', __( 'Invalid repository mapping.', 'wp-store' ) );
		}
		$canonical = strtolower( $parts[0] . '/' . $parts[1] );
		$key       = hash( 'sha256', $source_id . '|' . $canonical . '|' . $type );
		if ( ! isset( $source['repos'] ) || ! is_array( $source['repos'] ) ) {
			$source['repos'] = array();
		}
		$source['repos'][ $key ] = array(
			'key'       => $key,
			'full_name' => $parts[0] . '/' . $parts[1],
			'type'      => $type,
			'slug'      => sanitize_title( $parts[1] ),
		);
		self::save( $source );
		return $source['repos'][ $key ];
	}

	/**
	 * List repositories available to a source, with API pagination.
	 *
	 * @param string $id Source key.
	 * @param bool   $refresh Bypass cache.
	 * @return array|WP_Error
	 */
	public static function repos( $id, $refresh = false ) {
		$source = self::get( $id );
		if ( ! $source ) {
			return new WP_Error( 'wp_store_source_missing', __( 'GitHub source not found.', 'wp-store' ) );
		}
		$cache_key = 'wps_repos_' . md5( $id );
		$stale_key = $cache_key . '_stale';
		$stale     = get_transient( $stale_key );
		if ( ! $refresh ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}
		$repositories = array();
		for ( $page = 1; $page <= 10; $page++ ) {
			$url  = sprintf( 'https://api.github.com/users/%s/repos?per_page=100&page=%d&sort=updated', rawurlencode( $source['owner'] ), $page );
			$data = WP_Store_GitHub::get( $url, $source );
			if ( is_wp_error( $data ) && 'wp_store_github_not_found' === $data->get_error_code() ) {
				$url  = sprintf( 'https://api.github.com/orgs/%s/repos?per_page=100&page=%d&sort=updated', rawurlencode( $source['owner'] ), $page );
				$data = WP_Store_GitHub::get( $url, $source );
			}
			if ( is_wp_error( $data ) ) {
				// Keep the last known-good catalog available during GitHub outages and rate limits.
				if ( is_array( $stale ) ) {
					set_transient( $cache_key, $stale, 5 * 60 );
					return $stale;
				}
				return $data;
			}
			foreach ( $data as $repository ) {
				if ( ! empty( $repository['name'] ) && empty( $repository['archived'] ) && ! empty( $repository['html_url'] ) ) {
					$repositories[] = $repository;
				}
			}
			if ( count( $data ) < 100 ) {
				break;
			}
		}
		set_transient( $cache_key, $repositories, 12 * HOUR_IN_SECONDS );
		// Retain the last successful repository list for outages and API limits.
		set_transient( $stale_key, $repositories, 30 * 24 * HOUR_IN_SECONDS );
		return $repositories;
	}


	/**
	 * Return a stable numeric priority for a source.
	 *
	 * Lower values win collisions. WordPress.org is deliberately last.
	 *
	 * @param string $id Source identifier.
	 * @return int
	 */
	public static function priority( $id ) {
		if ( 'wordpress.org' === $id ) {
			return 9999;
		}
		$source = self::get( $id );
		if ( ! $source ) {
			return 9999;
		}
		if ( isset( $source['priority'] ) ) {
			return absint( $source['priority'] );
		}
		return 'mariuszjarota' === strtolower( $source['owner'] ?? '' ) ? 10 : 100;
	}

	/**
	 * Persist source priorities submitted by an administrator.
	 *
	 * @param array $priorities Source ID => numeric priority.
	 * @return void
	 */
	public static function update_priorities( $priorities ) {
		if ( ! is_array( $priorities ) ) {
			return;
		}
		$sources = self::all();
		foreach ( $sources as $id => $source ) {
			if ( isset( $priorities[ $id ] ) && is_scalar( $priorities[ $id ] ) ) {
				$source['priority'] = min( 9999, max( 1, absint( $priorities[ $id ] ) ) );
				$sources[ $id ]     = $source;
			}
		}
		update_option( self::OPT, $sources, false );
	}

	/**
	 * Return sources ordered by priority, with WordPress.org last.
	 *
	 * @return array
	 */
	public static function ordered() {
		$sources = self::all();
		uasort(
			$sources,
			static function ( $left, $right ) {
				$left_priority  = isset( $left['priority'] ) ? absint( $left['priority'] ) : ( 'mariuszjarota' === strtolower( $left['owner'] ?? '' ) ? 10 : 100 );
				$right_priority = isset( $right['priority'] ) ? absint( $right['priority'] ) : ( 'mariuszjarota' === strtolower( $right['owner'] ?? '' ) ? 10 : 100 );
				return $left_priority <=> $right_priority;
			}
		);
		return $sources;
	}


	/**
	 * Classify a repository using explicit WordPress metadata.
	 *
	 * An explicit manifest wins, followed by repository topics and the WordPress
	 * theme header. Ambiguous repositories are plugins, never themes.
	 *
	 * @param array  $repository GitHub repository metadata.
	 * @param array  $root Root directory entries.
	 * @param array  $manifest Decoded wp-store.json manifest.
	 * @param string $style_content Root style.css contents.
	 * @param string $plugin_content Plugin PHP file contents.
	 * @return string
	 */
	public static function classify_repository( $repository, $root = array(), $manifest = array(), $style_content = '', $plugin_content = '' ) {
		if ( isset( $manifest['type'] ) && in_array( $manifest['type'], array( 'plugin', 'theme' ), true ) ) {
			return $manifest['type'];
		}
		$topics = isset( $repository['topics'] ) && is_array( $repository['topics'] ) ? $repository['topics'] : array();
		if ( in_array( 'wordpress-plugin', $topics, true ) || in_array( 'wp-plugin', $topics, true ) ) {
			return 'plugin';
		}
		if ( preg_match( '/^\\s*Plugin Name\\s*:/mi', $plugin_content ) ) {
			return 'plugin';
		}
		if ( in_array( 'wordpress-theme', $topics, true ) || in_array( 'wp-theme', $topics, true ) ) {
			return 'theme';
		}
		if ( preg_match( '/^\\s*Theme Name\\s*:/mi', $style_content ) ) {
			return 'theme';
		}
		return 'plugin';
	}

	/**
	 * Fetch and cache normalized metadata for a GitHub repository.
	 *
	 * @param array $source GitHub source.
	 * @param array $repository Raw GitHub repository record.
	 * @return array
	 */
	private static function repository_metadata( $source, $repository ) {
		$full_name          = $source['owner'] . '/' . $repository['name'];
		$cache_key          = 'wps_repo_meta_' . md5( strtolower( $full_name ) );
		$stale_key          = $cache_key . '_stale';
		$stale              = get_transient( $stale_key );
		$cached             = get_transient( $cache_key );
		$repository_updated = isset( $repository['updated_at'] ) ? (string) $repository['updated_at'] : '';
		$cache_is_current   = is_array( $cached ) && (
			'' === $repository_updated ||
			( isset( $cached['repository_updated_at'] ) && $cached['repository_updated_at'] === $repository_updated )
		);
		if ( $cache_is_current ) {
			return $cached;
		}

		$branch = ! empty( $repository['default_branch'] ) ? $repository['default_branch'] : 'main';
		$base   = 'https://api.github.com/repos/' . rawurlencode( $source['owner'] ) . '/' . rawurlencode( $repository['name'] );
		$root   = WP_Store_GitHub::get( $base . '/contents?ref=' . rawurlencode( $branch ), $source );
		if ( is_wp_error( $root ) && is_array( $stale ) ) {
			return $stale;
		}
		$files       = array();
		$directories = array();
		if ( is_array( $root ) && ! is_wp_error( $root ) ) {
			foreach ( $root as $entry ) {
				if ( ! isset( $entry['path'], $entry['type'] ) ) {
					continue;
				}
				if ( 'file' === $entry['type'] ) {
					$files[ $entry['path'] ] = $entry;
				} elseif ( 'dir' === $entry['type'] ) {
					$directories[] = $entry['path'];
				}
			}
		}
		if ( in_array( 'assets', $directories, true ) ) {
			$assets = WP_Store_GitHub::get( $base . '/contents/assets?ref=' . rawurlencode( $branch ), $source );
			if ( is_array( $assets ) && ! is_wp_error( $assets ) ) {
				foreach ( $assets as $entry ) {
					if ( isset( $entry['path'], $entry['type'] ) && 'file' === $entry['type'] ) {
						$files[ $entry['path'] ] = $entry;
					}
				}
			}
		}

		$manifest = array();
		if ( isset( $files['wp-store.json'] ) ) {
			$manifest_response = WP_Store_GitHub::get( $base . '/contents/wp-store.json?ref=' . rawurlencode( $branch ), $source );
			if ( is_array( $manifest_response ) && ! empty( $manifest_response['content'] ) && 'base64' === ( $manifest_response['encoding'] ?? '' ) ) {
				$decoded  = base64_decode( str_replace( "\n", '', $manifest_response['content'] ), true );
				$parsed   = is_string( $decoded ) ? json_decode( $decoded, true ) : null;
				$manifest = is_array( $parsed ) ? $parsed : array();
			}
		}

		$style_content  = '';
		$plugin_content = '';
		if ( isset( $files['style.css'] ) ) {
			$style = WP_Store_GitHub::get( $base . '/contents/style.css?ref=' . rawurlencode( $branch ), $source );
			if ( is_array( $style ) && ! empty( $style['content'] ) && 'base64' === ( $style['encoding'] ?? '' ) ) {
				$decoded       = base64_decode( str_replace( "\n", '', $style['content'] ), true );
				$style_content = is_string( $decoded ) ? $decoded : '';
			}
		}

		if ( '' === $plugin_content ) {
			$php_files = array_slice(
				array_filter(
					array_keys( $files ),
					static function ( $path ) {
						return '.php' === strtolower( substr( $path, -4 ) );
					}
				),
				0,
				5
			);
			foreach ( $php_files as $php_file ) {
				$php = WP_Store_GitHub::get( $base . '/contents/' . implode( '/', array_map( 'rawurlencode', explode( '/', $php_file ) ) ) . '?ref=' . rawurlencode( $branch ), $source );
				if ( is_array( $php ) && ! empty( $php['content'] ) && 'base64' === ( $php['encoding'] ?? '' ) ) {
					$decoded        = base64_decode( str_replace( "\n", '', $php['content'] ), true );
					$plugin_content = is_string( $decoded ) ? $decoded : '';
					if ( preg_match( '/^\\s*Plugin Name\\s*:/mi', $plugin_content ) ) {
						break;
					}
				}
			}
		}

		$type    = self::classify_repository( $repository, array_values( $files ), $manifest, $style_content, $plugin_content );
		$release = WP_Store_GitHub::release( $source, $full_name );
		$version = '';
		$image   = '';
		if ( ! is_wp_error( $release ) && is_array( $release ) ) {
			$version = isset( $release['tag_name'] ) ? ltrim( (string) $release['tag_name'], 'vV' ) : '';
			if ( empty( $repository['private'] ) && ! empty( $release['assets'] ) && is_array( $release['assets'] ) ) {
				foreach ( $release['assets'] as $asset ) {
					$asset_url = isset( $asset['browser_download_url'] ) ? (string) $asset['browser_download_url'] : '';
					if ( preg_match( '/\\.(?:png|jpe?g|webp|svg)(?:$|\\?)/i', $asset_url ) ) {
						$image = esc_url_raw( $asset_url );
						break;
					}
				}
			}
		} else {
			$tags = WP_Store_GitHub::get( $base . '/tags?per_page=1', $source );
			if ( is_array( $tags ) && ! empty( $tags[0]['name'] ) ) {
				$version = ltrim( (string) $tags[0]['name'], 'vV' );
			}
		}

		if ( '' === $image && empty( $repository['private'] ) ) {
			foreach ( array( 'assets/icon.svg', 'assets/icon.png', 'icon.svg', 'icon.png', 'assets/logo.svg', 'assets/logo.png' ) as $icon_path ) {
				if ( isset( $files[ $icon_path ] ) ) {
					$image = 'https://raw.githubusercontent.com/' . rawurlencode( $source['owner'] ) . '/' . rawurlencode( $repository['name'] ) . '/' . rawurlencode( $branch ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $icon_path ) ) );
					break;
				}
			}
		}

		$topics = isset( $repository['topics'] ) && is_array( $repository['topics'] ) ? $repository['topics'] : array();
		// A rate limit may interrupt later metadata requests after the root listing.
		$source_id = isset( $source['id'] ) ? sanitize_key( $source['id'] ) : '';
		if ( '' !== $source_id && false !== get_transient( 'wps_github_limit_' . md5( $source_id ) ) && is_array( $stale ) ) {
			return $stale;
		}

		$metadata = array(
			'type'                  => $type,
			'version'               => sanitize_text_field( $version ),
			'image'                 => $image,
			'tags'                  => array_slice( array_map( 'sanitize_text_field', $topics ), 0, 6 ),
			'description'           => isset( $repository['description'] ) ? sanitize_text_field( (string) $repository['description'] ) : '',
			'repository_updated_at' => $repository_updated,
		);
		set_transient( $cache_key, $metadata, 30 * 24 * HOUR_IN_SECONDS );
		set_transient( $stale_key, $metadata, 30 * 24 * HOUR_IN_SECONDS );
		return $metadata;
	}

	/**
	 * Find the highest-priority repository matching a resource slug.
	 *
	 * @param string $slug WordPress plugin or theme slug.
	 * @param string $type Optional resource type.
	 * @return array|null
	 */
	public static function preferred_repo( $slug, $type = '' ) {
		$slug = sanitize_title( $slug );
		foreach ( self::all_repos( $type ) as $repository ) {
			if ( sanitize_title( $repository['repo'] ) === $slug ) {
				return $repository;
			}
		}
		return null;
	}

	/**
	 * Build the normalized catalog for one GitHub source.
	 *
	 * @param array $source GitHub source.
	 * @param bool  $refresh_repository_list Whether to refresh the owner repository list.
	 * @return array|WP_Error
	 */
	private static function build_source_catalog( $source, $refresh_repository_list = false ) {
		$id           = sanitize_key( $source['id'] );
		$repositories = self::repos( $id, $refresh_repository_list );
		if ( is_wp_error( $repositories ) ) {
			return $repositories;
		}
		$output = array();
		foreach ( $repositories as $repository ) {
			if ( empty( $repository['name'] ) || empty( $repository['html_url'] ) ) {
				continue;
			}
			$metadata = self::repository_metadata( $source, $repository );
			$output[] = array(
				'source_id'   => $id,
				'priority'    => self::priority( $id ),
				'owner'       => $source['owner'],
				'repo'        => $repository['name'],
				'full'        => $source['owner'] . '/' . $repository['name'],
				'private'     => ! empty( $repository['private'] ),
				'description' => $metadata['description'],
				'url'         => $repository['html_url'],
				'type'        => $metadata['type'],
				'version'     => $metadata['version'],
				'image'       => $metadata['image'],
				'tags'        => $metadata['tags'],
			);
		}
		return $output;
	}

	/**
	 * Refresh all source catalogs in the background.
	 *
	 * Repository contents are inspected again only when GitHub reports that the
	 * repository itself has changed. Catalog screens never trigger a full refresh.
	 *
	 * @return void
	 */
	public static function refresh_catalogs() {
		foreach ( self::ordered() as $id => $source ) {
			if ( empty( $source['enabled'] ) ) {
				continue;
			}
			$catalog = self::build_source_catalog( $source, true );
			if ( is_wp_error( $catalog ) ) {
				continue;
			}
			$cache_key = 'wps_catalog_' . md5( $id );
			set_transient( $cache_key, $catalog, 30 * 24 * HOUR_IN_SECONDS );
			set_transient( $cache_key . '_stale', $catalog, 30 * 24 * HOUR_IN_SECONDS );
		}
	}

	/**
	 * Determine whether an enabled GitHub source still needs its first catalog build.
	 *
	 * @return bool
	 */
	public static function needs_initial_catalog_sync() {
		foreach ( self::ordered() as $id => $source ) {
			if ( empty( $source['enabled'] ) ) {
				continue;
			}
			$cache_key = 'wps_catalog_' . md5( $id );
			if ( ! is_array( get_transient( $cache_key ) ) && ! is_array( get_transient( $cache_key . '_stale' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Flatten cached repository results across configured sources.
	 *
	 * The first catalog build is performed once. Subsequent page views read only
	 * the local catalog; scheduled refreshes keep it current in the background.
	 *
	 * @param string $type Optional resource type filter.
	 * @return array
	 */
	public static function all_repos( $type = '' ) {
		$output = array();
		foreach ( self::ordered() as $id => $source ) {
			if ( empty( $source['enabled'] ) ) {
				continue;
			}
			$cache_key = 'wps_catalog_' . md5( $id );
			$catalog   = get_transient( $cache_key );
			if ( ! is_array( $catalog ) ) {
				$catalog = get_transient( $cache_key . '_stale' );
			}
			if ( ! is_array( $catalog ) ) {
				continue;
			}
			foreach ( $catalog as $repository ) {
				// Priorities are administrator settings and may change independently of cached metadata.
				$repository['priority'] = self::priority( $id );
				if ( '' === $type || $type === $repository['type'] ) {
					$output[] = $repository;
				}
			}
		}
		usort(
			$output,
			static function ( $left, $right ) {
				return $left['priority'] <=> $right['priority'];
			}
		);
		return $output;
	}
}
