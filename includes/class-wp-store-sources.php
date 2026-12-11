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
	 * Register default source and background catalog refresh.
	 *
	 * @return void
	 */
	public static function init() {
		self::ensure_defaults();
		add_action( 'wp_store_refresh_catalogs', array( __CLASS__, 'refresh_catalogs' ) );
		if ( ! wp_next_scheduled( 'wp_store_refresh_catalogs' ) ) {
			wp_schedule_event( time() + 300, 'twicedaily', 'wp_store_refresh_catalogs' );
		}
	}

	/**
	 * Create the default public source on a fresh installation.
	 *
	 * @return void
	 */
	public static function ensure_defaults() {
		if ( false === get_option( self::OPT, false ) ) {
			update_option( self::OPT, array( 'github-mariuszjarota' => self::defaults( 'mariuszjarota' ) ), false );
		}
	}

	/**
	 * Default values of an owner source.
	 *
	 * @param string $owner GitHub user or organization.
	 * @return array
	 */
	private static function defaults( $owner ) {
		return array(
			'id'         => 'github-' . strtolower( $owner ),
			'owner'      => $owner,
			'label'      => 'GitHub — ' . $owner,
			'priority'   => 'mariuszjarota' === strtolower( $owner ) ? 10 : 100,
			'enabled'    => true,
			'token'      => '',
			'repos'      => array(),
			'scope'      => 'all',
			'include'    => array(),
			'created_at' => time(),
		);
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
			$owner              = isset( $source['owner'] ) ? $source['owner'] : ( isset( $existing['owner'] ) ? $existing['owner'] : '' );
			$source['priority'] = isset( $existing['priority'] ) ? absint( $existing['priority'] ) : ( 'mariuszjarota' === strtolower( $owner ) ? 10 : 100 );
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
		$existing = self::get( 'github-' . strtolower( $owner ) );
		if ( $existing ) {
			return $existing;
		}
		return self::save( self::defaults( $owner ) );
	}

	/**
	 * Split an owner, owner/repository or GitHub URL into its parts.
	 *
	 * @param string $input User input.
	 * @return array|WP_Error owner and repo (empty for a whole owner).
	 */
	public static function parse_target( $input ) {
		$value = trim( (string) $input );
		$value = preg_replace( '#^git@github\.com:#i', '', $value );
		$value = preg_replace( '#^(?:https?://)?(?:www\.)?github\.com/#i', '', (string) $value );
		$value = preg_replace( '#\.git$#i', '', trim( (string) $value, '/' ) );
		$parts = array_values( array_filter( explode( '/', (string) $value ), 'strlen' ) );
		if ( empty( $parts ) || ( count( $parts ) > 2 && ! in_array( $parts[2], array( 'tree', 'releases', 'blob' ), true ) ) ) {
			return new WP_Error( 'wp_store_owner_invalid', __( 'Invalid GitHub owner.', 'wp-store' ) );
		}
		if ( ! preg_match( '/^[A-Za-z0-9-]{1,39}$/', $parts[0] ) ) {
			return new WP_Error( 'wp_store_owner_invalid', __( 'Invalid GitHub owner.', 'wp-store' ) );
		}
		$repo = isset( $parts[1] ) ? $parts[1] : '';
		if ( '' !== $repo && ( ! preg_match( '/^[A-Za-z0-9_.-]{1,100}$/', $repo ) || '.' === $repo || '..' === $repo ) ) {
			return new WP_Error( 'wp_store_repo_invalid', __( 'Invalid repository mapping.', 'wp-store' ) );
		}
		return array(
			'owner' => $parts[0],
			'repo'  => $repo,
		);
	}

	/**
	 * Add an owner (all repositories) or a single owner/repository.
	 *
	 * One source exists per owner. A single repository is added to that owner's
	 * source, which then lists only the selected repositories.
	 *
	 * @param string $input Owner, owner/repository or GitHub URL.
	 * @return array|WP_Error source, created, repo.
	 */
	public static function add_target( $input ) {
		$target = self::parse_target( $input );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$id      = 'github-' . strtolower( $target['owner'] );
		$source  = self::get( $id );
		$created = false;
		if ( ! $source ) {
			$source  = self::defaults( $target['owner'] );
			$created = true;
			if ( '' !== $target['repo'] ) {
				$source['scope']   = 'selected';
				$source['include'] = array( $target['repo'] );
			}
			$source = self::save( $source );
		} elseif ( '' !== $target['repo'] && 'selected' === ( isset( $source['scope'] ) ? $source['scope'] : 'all' ) ) {
			$source = self::include_repo( $id, $target['repo'] );
		}
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		return array(
			'source'  => $source,
			'created' => $created,
			'repo'    => $target['repo'],
		);
	}

	/**
	 * Add a repository to a source limited to selected repositories.
	 *
	 * @param string $id   Source key.
	 * @param string $repo Repository name.
	 * @return array|WP_Error
	 */
	public static function include_repo( $id, $repo ) {
		$source = self::get( $id );
		$repo   = trim( (string) $repo );
		if ( ! $source || ! preg_match( '/^[A-Za-z0-9_.-]{1,100}$/', $repo ) || '.' === $repo || '..' === $repo ) {
			return new WP_Error( 'wp_store_repo_invalid', __( 'Invalid repository mapping.', 'wp-store' ) );
		}
		$include = isset( $source['include'] ) && is_array( $source['include'] ) ? $source['include'] : array();
		foreach ( $include as $existing ) {
			if ( strtolower( $existing ) === strtolower( $repo ) ) {
				return $source;
			}
		}
		$include[]         = $repo;
		$source['include'] = array_values( $include );
		self::purge_caches( $id );
		return self::save( $source );
	}

	/**
	 * Remove a repository from a source limited to selected repositories.
	 *
	 * @param string $id   Source key.
	 * @param string $repo Repository name.
	 * @return array|WP_Error
	 */
	public static function exclude_repo( $id, $repo ) {
		$source = self::get( $id );
		if ( ! $source ) {
			return new WP_Error( 'wp_store_source_missing', __( 'GitHub source not found.', 'wp-store' ) );
		}
		$include = array();
		foreach ( isset( $source['include'] ) && is_array( $source['include'] ) ? $source['include'] : array() as $existing ) {
			if ( strtolower( $existing ) !== strtolower( (string) $repo ) ) {
				$include[] = $existing;
			}
		}
		$source['include'] = $include;
		self::purge_caches( $id );
		return self::save( $source );
	}

	/**
	 * Switch a source between all repositories and selected repositories.
	 *
	 * @param string $id    Source key.
	 * @param string $scope all or selected.
	 * @return array|WP_Error
	 */
	public static function set_scope( $id, $scope ) {
		$source = self::get( $id );
		if ( ! $source || ! in_array( $scope, array( 'all', 'selected' ), true ) ) {
			return new WP_Error( 'wp_store_source_invalid', __( 'Invalid source key.', 'wp-store' ) );
		}
		$source['scope'] = $scope;
		self::purge_caches( $id );
		return self::save( $source );
	}

	/**
	 * Enable or disable a source.
	 *
	 * @param string $id      Source key.
	 * @param bool   $enabled Whether the source is active.
	 * @return array|WP_Error
	 */
	public static function set_enabled( $id, $enabled ) {
		$source = self::get( $id );
		if ( ! $source ) {
			return new WP_Error( 'wp_store_source_missing', __( 'GitHub source not found.', 'wp-store' ) );
		}
		$source['enabled'] = (bool) $enabled;
		return self::save( $source );
	}

	/**
	 * Delete a source that no installed resource depends on.
	 *
	 * @param string $id Source key.
	 * @return true|WP_Error
	 */
	public static function remove( $id ) {
		$id      = sanitize_key( $id );
		$sources = self::all();
		if ( ! isset( $sources[ $id ] ) ) {
			return new WP_Error( 'wp_store_source_missing', __( 'GitHub source not found.', 'wp-store' ) );
		}
		$used = 0;
		foreach ( WP_Store_Manifest::all() as $mapping ) {
			if ( isset( $mapping['source_id'] ) && $mapping['source_id'] === $id ) {
				++$used;
			}
		}
		if ( $used > 0 ) {
			return new WP_Error(
				'wp_store_source_in_use',
				sprintf(
					/* translators: %d: number of installed resources. */
					_n(
						'This source delivers updates for %d installed add-on. Change its source in the Installed tab first.',
						'This source delivers updates for %d installed add-ons. Change their source in the Installed tab first.',
						$used,
						'wp-store'
					),
					$used
				)
			);
		}
		self::purge_caches( $id );
		unset( $sources[ $id ] );
		update_option( self::OPT, $sources, false );
		return true;
	}

	/**
	 * Store priorities 10, 20, 30… in the given order.
	 *
	 * @param array $ordered_ids Source keys from the highest to the lowest priority.
	 * @return true
	 */
	public static function reorder( $ordered_ids ) {
		$sources  = self::all();
		$priority = 10;
		foreach ( (array) $ordered_ids as $id ) {
			$id = sanitize_key( $id );
			if ( isset( $sources[ $id ] ) ) {
				$sources[ $id ]['priority'] = $priority;
				$priority                  += 10;
			}
		}
		update_option( self::OPT, $sources, false );
		return true;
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
	 * Drop every cached record of a source.
	 *
	 * @param string $id Source key.
	 * @return void
	 */
	private static function purge_caches( $id ) {
		$hash = md5( $id );
		foreach ( array( 'wps_repos_', 'wps_catalog_' ) as $prefix ) {
			delete_transient( $prefix . $hash );
			delete_transient( $prefix . $hash . '_stale' );
		}
		delete_transient( 'wps_repos_etag_' . $hash );
		delete_transient( 'wps_source_status_' . $hash );
		delete_transient( 'wps_github_limit_' . $hash );
		delete_transient( 'wps_github_quota_' . $hash );
	}

	/**
	 * Attach or replace a token on an existing owner source.
	 *
	 * @param string $id    Source key.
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
		$source['token']      = $encrypted;
		$source['access']     = 'private';
		$source['token_hint'] = substr( $token, -4 );
		$source['token_at']   = time();
		unset( $source['token_login'], $source['token_checked'], $source['owner_type'] );
		self::save( $source );
		self::purge_caches( $id );
		return true;
	}

	/**
	 * Remove the token of a source and return it to public access.
	 *
	 * @param string $id Source key.
	 * @return true|WP_Error
	 */
	public static function clear_token( $id ) {
		$source = self::get( $id );
		if ( ! $source ) {
			return new WP_Error( 'wp_store_source_missing', __( 'GitHub source not found.', 'wp-store' ) );
		}
		$source['token']  = '';
		$source['access'] = 'public';
		unset( $source['token_hint'], $source['token_at'], $source['token_login'], $source['token_checked'], $source['owner_type'] );
		$sources        = self::all();
		$sources[ $id ] = $source;
		update_option( self::OPT, $sources, false );
		self::purge_caches( $id );
		return true;
	}

	/**
	 * Test the stored token and remember which account it belongs to.
	 *
	 * @param string $id Source key.
	 * @return array|WP_Error login and quota.
	 */
	public static function verify_token( $id ) {
		$source = self::get( $id );
		if ( ! $source || empty( $source['token'] ) ) {
			return new WP_Error( 'wp_store_token_invalid', __( 'Invalid source or token.', 'wp-store' ) );
		}
		$result = WP_Store_GitHub::verify( $source );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$source['token_login']   = $result['login'];
		$source['token_checked'] = time();
		self::save( $source );
		return $result;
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
	 * Keep only the repository fields the catalog uses.
	 *
	 * @param array $repository Raw GitHub repository.
	 * @return array|null
	 */
	private static function slim_repository( $repository ) {
		if ( ! is_array( $repository ) || empty( $repository['name'] ) || ! empty( $repository['archived'] ) || empty( $repository['html_url'] ) ) {
			return null;
		}
		return array(
			'name'           => (string) $repository['name'],
			'html_url'       => (string) $repository['html_url'],
			'private'        => ! empty( $repository['private'] ),
			'description'    => isset( $repository['description'] ) ? (string) $repository['description'] : '',
			'topics'         => isset( $repository['topics'] ) && is_array( $repository['topics'] ) ? array_slice( $repository['topics'], 0, 20 ) : array(),
			'default_branch' => isset( $repository['default_branch'] ) ? (string) $repository['default_branch'] : '',
			'updated_at'     => isset( $repository['updated_at'] ) ? (string) $repository['updated_at'] : '',
			'pushed_at'      => isset( $repository['pushed_at'] ) ? (string) $repository['pushed_at'] : '',
		);
	}

	/**
	 * Choose the repository listing endpoint.
	 *
	 * /users/{owner}/repos only returns public repositories, so private repositories
	 * of a personal account need /user/repos and organizations need /orgs/{org}/repos.
	 *
	 * @param array $source GitHub source.
	 * @return string URL without paging parameters.
	 */
	private static function list_url( $source ) {
		$owner = rawurlencode( $source['owner'] );
		$base  = 'https://api.github.com/';
		if ( empty( $source['token'] ) ) {
			return $base . 'users/' . $owner . '/repos?sort=updated';
		}
		$type = isset( $source['owner_type'] ) ? $source['owner_type'] : '';
		if ( '' === $type ) {
			$profile = WP_Store_GitHub::get( $base . 'users/' . $owner, $source );
			$type    = is_array( $profile ) && isset( $profile['type'] ) ? (string) $profile['type'] : '';
			if ( '' !== $type ) {
				$stored               = self::get( $source['id'] );
				$stored['owner_type'] = $type;
				self::save( $stored );
			}
		}
		if ( 'Organization' === $type ) {
			return $base . 'orgs/' . $owner . '/repos?type=all&sort=updated';
		}
		$login = isset( $source['token_login'] ) ? $source['token_login'] : '';
		if ( '' === $login ) {
			$me    = WP_Store_GitHub::get( $base . 'user', $source );
			$login = is_array( $me ) && isset( $me['login'] ) ? (string) $me['login'] : '';
			if ( '' !== $login ) {
				$stored                = self::get( $source['id'] );
				$stored['token_login'] = $login;
				self::save( $stored );
			}
		}
		if ( '' !== $login && strtolower( $login ) === strtolower( $source['owner'] ) ) {
			return $base . 'user/repos?affiliation=owner&visibility=all&sort=updated';
		}
		return $base . 'users/' . $owner . '/repos?sort=updated';
	}

	/**
	 * Fetch the repositories of a source from GitHub.
	 *
	 * @param array      $source   GitHub source.
	 * @param array|null $previous Last known list, reused when GitHub answers 304.
	 * @return array|WP_Error
	 */
	private static function fetch_repositories( $source, $previous ) {
		$hash = md5( $source['id'] );
		if ( isset( $source['scope'] ) && 'selected' === $source['scope'] ) {
			$output = array();
			$error  = null;
			foreach ( isset( $source['include'] ) && is_array( $source['include'] ) ? $source['include'] : array() as $name ) {
				$data = WP_Store_GitHub::get( 'https://api.github.com/repos/' . rawurlencode( $source['owner'] ) . '/' . rawurlencode( $name ), $source );
				if ( is_wp_error( $data ) ) {
					$error = $data;
					continue;
				}
				$slim = self::slim_repository( $data );
				if ( $slim ) {
					$output[] = $slim;
				}
			}
			return empty( $output ) && $error ? $error : $output;
		}

		$url          = self::list_url( $source );
		$etag_record  = get_transient( 'wps_repos_etag_' . $hash );
		$repositories = array();
		for ( $page = 1; $page <= 10; $page++ ) {
			$args = array();
			if ( 1 === $page && is_array( $previous ) && is_array( $etag_record ) && isset( $etag_record['url'], $etag_record['etag'] ) && $etag_record['url'] === $url ) {
				$args['etag'] = $etag_record['etag'];
			}
			$response = WP_Store_GitHub::request( $url . '&per_page=100&page=' . $page, $source, $args );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			if ( 304 === $response['status'] ) {
				// Sorted by update time: an unchanged first page means nothing changed.
				return $previous;
			}
			if ( 1 === $page ) {
				set_transient(
					'wps_repos_etag_' . $hash,
					array(
						'url'  => $url,
						'etag' => $response['etag'],
					),
					30 * DAY_IN_SECONDS
				);
			}
			foreach ( $response['body'] as $repository ) {
				$slim = self::slim_repository( $repository );
				if ( $slim ) {
					$repositories[] = $slim;
				}
			}
			if ( count( $response['body'] ) < 100 ) {
				break;
			}
		}
		return $repositories;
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
		$repositories = self::fetch_repositories( $source, is_array( $stale ) ? $stale : null );
		if ( is_wp_error( $repositories ) ) {
			// Keep the last known-good catalog available during GitHub outages and rate limits.
			if ( is_array( $stale ) ) {
				set_transient( $cache_key, $stale, 5 * MINUTE_IN_SECONDS );
				return $stale;
			}
			return $repositories;
		}
		set_transient( $cache_key, $repositories, 12 * HOUR_IN_SECONDS );
		// Retain the last successful repository list for outages and API limits.
		set_transient( $stale_key, $repositories, 30 * DAY_IN_SECONDS );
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
		return 'mariuszjarota' === strtolower( isset( $source['owner'] ) ? $source['owner'] : '' ) ? 10 : 100;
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
				$left_priority  = isset( $left['priority'] ) ? absint( $left['priority'] ) : ( 'mariuszjarota' === strtolower( isset( $left['owner'] ) ? $left['owner'] : '' ) ? 10 : 100 );
				$right_priority = isset( $right['priority'] ) ? absint( $right['priority'] ) : ( 'mariuszjarota' === strtolower( isset( $right['owner'] ) ? $right['owner'] : '' ) ? 10 : 100 );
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
		unset( $root );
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
	 * Read a repository file: public repositories through raw.githubusercontent.com
	 * (no API quota), private ones through the authenticated contents API.
	 *
	 * @param array  $source     GitHub source.
	 * @param array  $repository Slim repository record.
	 * @param string $path       File path.
	 * @return string|null|WP_Error
	 */
	private static function read_file( $source, $repository, $path ) {
		$branch = '' !== $repository['default_branch'] ? $repository['default_branch'] : 'HEAD';
		if ( empty( $repository['private'] ) ) {
			return WP_Store_GitHub::raw( $source['owner'] . '/' . $repository['name'], $branch, $path );
		}
		$url      = 'https://api.github.com/repos/' . rawurlencode( $source['owner'] ) . '/' . rawurlencode( $repository['name'] ) . '/contents/' . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) ) . '?ref=' . rawurlencode( $branch );
		$response = WP_Store_GitHub::get( $url, $source );
		if ( is_wp_error( $response ) ) {
			return 'wp_store_github_not_found' === $response->get_error_code() ? null : $response;
		}
		if ( ! empty( $response['content'] ) && 'base64' === ( isset( $response['encoding'] ) ? $response['encoding'] : '' ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- GitHub returns file contents Base64 encoded.
			$decoded = base64_decode( str_replace( "\n", '', $response['content'] ), true );
			return is_string( $decoded ) ? $decoded : null;
		}
		return null;
	}

	/**
	 * Fetch and cache normalized metadata for a GitHub repository.
	 *
	 * Metadata is rebuilt only when the repository changed on GitHub.
	 *
	 * @param array $source GitHub source.
	 * @param array $repository Slim repository record.
	 * @return array
	 */
	private static function repository_metadata( $source, $repository ) {
		$full_name = $source['owner'] . '/' . $repository['name'];
		$cache_key = 'wps_repo_meta_' . md5( strtolower( $full_name ) );
		$cached    = get_transient( $cache_key );
		$signature = $repository['pushed_at'] . '|' . $repository['updated_at'] . '|' . implode( ',', $repository['topics'] ) . '|' . $repository['description'];
		if ( is_array( $cached ) && isset( $cached['signature'] ) && $cached['signature'] === $signature ) {
			return $cached;
		}

		$manifest      = array();
		$manifest_text = self::read_file( $source, $repository, 'wp-store.json' );
		if ( is_string( $manifest_text ) ) {
			$parsed   = json_decode( $manifest_text, true );
			$manifest = is_array( $parsed ) ? $parsed : array();
		}
		$style_content  = '';
		$plugin_content = '';
		$explicit       = isset( $manifest['type'] ) && in_array( $manifest['type'], array( 'plugin', 'theme' ), true );
		if ( ! $explicit ) {
			$style = self::read_file( $source, $repository, 'style.css' );
			$php   = self::read_file( $source, $repository, $repository['name'] . '.php' );
			if ( is_wp_error( $style ) && is_wp_error( $php ) && is_array( $cached ) ) {
				return $cached;
			}
			$style_content  = is_string( $style ) ? $style : '';
			$plugin_content = is_string( $php ) ? $php : '';
		}

		$image = '';
		if ( empty( $repository['private'] ) ) {
			$candidates = array( 'assets/icon.svg', 'assets/icon.png', 'assets/logo.svg', 'assets/logo.png', 'icon.png' );
			if ( ! empty( $manifest['icon'] ) && is_string( $manifest['icon'] ) && false === strpos( $manifest['icon'], '..' ) ) {
				array_unshift( $candidates, ltrim( $manifest['icon'], '/' ) );
			}
			$branch = '' !== $repository['default_branch'] ? $repository['default_branch'] : 'HEAD';
			foreach ( array_slice( $candidates, 0, 4 ) as $icon_path ) {
				$found = WP_Store_GitHub::raw( $full_name, $branch, $icon_path, true );
				if ( true === $found ) {
					$image = 'https://raw.githubusercontent.com/' . rawurlencode( $source['owner'] ) . '/' . rawurlencode( $repository['name'] ) . '/' . rawurlencode( $branch ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $icon_path ) ) );
					break;
				}
			}
		}

		$description = isset( $repository['description'] ) ? $repository['description'] : '';
		if ( '' === $description && ! empty( $manifest['description'] ) && is_string( $manifest['description'] ) ) {
			$description = $manifest['description'];
		}
		$metadata = array(
			'type'        => self::classify_repository( $repository, array(), $manifest, $style_content, $plugin_content ),
			'image'       => $image,
			'tags'        => array_slice( array_map( 'sanitize_text_field', $repository['topics'] ), 0, 6 ),
			'description' => sanitize_text_field( $description ),
			'signature'   => $signature,
		);
		set_transient( $cache_key, $metadata, 30 * DAY_IN_SECONDS );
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
	 * @param float $deadline Unix time (microseconds) after which the build pauses; 0 for no limit.
	 * @return array|WP_Error items, complete, processed, total.
	 */
	private static function build_source_catalog( $source, $refresh_repository_list = false, $deadline = 0.0 ) {
		$id           = sanitize_key( $source['id'] );
		$repositories = self::repos( $id, $refresh_repository_list );
		if ( is_wp_error( $repositories ) ) {
			return $repositories;
		}
		$output    = array();
		$processed = 0;
		$total     = count( $repositories );
		foreach ( $repositories as $repository ) {
			if ( $deadline > 0 && microtime( true ) > $deadline ) {
				return array(
					'items'     => $output,
					'complete'  => false,
					'processed' => $processed,
					'total'     => $total,
				);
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
				'version'     => WP_Store_GitHub::latest_version( $source, $source['owner'] . '/' . $repository['name'] ),
				'image'       => $metadata['image'],
				'tags'        => $metadata['tags'],
				'updated_at'  => $repository['pushed_at'],
			);
			++$processed;
		}
		return array(
			'items'     => $output,
			'complete'  => true,
			'processed' => $processed,
			'total'     => $total,
		);
	}

	/**
	 * Health summary of a source, for the Sources screen.
	 *
	 * @param string $id Source key.
	 * @return array|null
	 */
	public static function status( $id ) {
		$status = get_transient( 'wps_source_status_' . md5( $id ) );
		return is_array( $status ) ? $status : null;
	}

	/**
	 * Refresh all source catalogs in the background.
	 *
	 * Repository contents are inspected again only when GitHub reports that the
	 * repository itself has changed. A time budget lets the first build run in
	 * several short requests; finished repositories are served from cache.
	 *
	 * @param float $budget     Seconds available for this call; 0 for no limit.
	 * @param bool  $force_list Refresh each repository list (conditional request).
	 * @return array done, processed, total, error.
	 */
	public static function refresh_catalogs( $budget = 0.0, $force_list = true ) {
		$deadline  = $budget > 0 ? microtime( true ) + (float) $budget : 0.0;
		$summary   = array(
			'done'      => true,
			'processed' => 0,
			'total'     => 0,
			'error'     => '',
		);
		$budget_up = false;
		foreach ( self::ordered() as $id => $source ) {
			if ( empty( $source['enabled'] ) ) {
				continue;
			}
			if ( $budget_up ) {
				$summary['done'] = false;
				continue;
			}
			$result = self::build_source_catalog( $source, $force_list, $deadline );
			if ( is_wp_error( $result ) ) {
				set_transient(
					'wps_source_status_' . md5( $id ),
					array(
						'state'   => 'wp_store_github_rate_limit' === $result->get_error_code() ? 'limited' : 'error',
						'message' => $result->get_error_message(),
						'at'      => time(),
					),
					30 * DAY_IN_SECONDS
				);
				$has_catalog = is_array( get_transient( 'wps_catalog_' . md5( $id ) ) ) || is_array( get_transient( 'wps_catalog_' . md5( $id ) . '_stale' ) );
				if ( ! $has_catalog && '' === $summary['error'] ) {
					$summary['error'] = $result->get_error_message();
				}
				continue;
			}
			$summary['processed'] += $result['processed'];
			$summary['total']     += $result['total'];
			if ( ! $result['complete'] ) {
				$summary['done'] = false;
				$budget_up       = true;
				continue;
			}
			$cache_key = 'wps_catalog_' . md5( $id );
			set_transient( $cache_key, $result['items'], 30 * DAY_IN_SECONDS );
			set_transient( $cache_key . '_stale', $result['items'], 30 * DAY_IN_SECONDS );
			$plugins = 0;
			foreach ( $result['items'] as $item ) {
				if ( 'plugin' === $item['type'] ) {
					++$plugins;
				}
			}
			set_transient(
				'wps_source_status_' . md5( $id ),
				array(
					'state'   => 'ok',
					'message' => '',
					'repos'   => count( $result['items'] ),
					'plugins' => $plugins,
					'themes'  => count( $result['items'] ) - $plugins,
					'at'      => time(),
				),
				30 * DAY_IN_SECONDS
			);
		}
		return $summary;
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
