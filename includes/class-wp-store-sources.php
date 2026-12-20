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
	 * Layout of cached repository metadata. Bump it to rebuild the cache.
	 *
	 * @var int
	 */
	const META_SCHEMA = 6;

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
		if ( ! is_array( $sources ) ) {
			return array();
		}
		$legacy_priority = false;
		$order           = array();
		$index           = 0;
		foreach ( $sources as $id => &$source ) {
			if ( is_array( $source ) ) {
				if ( array_key_exists( 'priority', $source ) ) {
					$legacy_priority = true;
				}
				$owner    = isset( $source['owner'] ) ? strtolower( (string) $source['owner'] ) : '';
				$priority = isset( $source['priority'] ) ? absint( $source['priority'] ) : ( 'mariuszjarota' === $owner ? 10 : 100 );
				$order[]  = array(
					'id'       => $id,
					'priority' => $priority,
					'index'    => $index,
				);
				unset( $source['priority'] );
			}
			++$index;
		}
		unset( $source );
		if ( $legacy_priority ) {
			usort(
				$order,
				static function ( $left, $right ) {
					$priority_order = $left['priority'] <=> $right['priority'];
					return 0 !== $priority_order ? $priority_order : $left['index'] <=> $right['index'];
				}
			);
			$ordered = array();
			foreach ( $order as $entry ) {
				$ordered[ $entry['id'] ] = $sources[ $entry['id'] ];
			}
			$sources = $ordered + $sources;
			update_option( self::OPT, $sources, false );
		}
		return $sources;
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
		$existing       = isset( $sources[ $id ] ) ? $sources[ $id ] : array();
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
		$enabled = (bool) $enabled;
		if ( 'wordpressorg' === sanitize_key( $id ) ) {
			$settings          = get_option( 'wp_store_settings', array() );
			$settings          = is_array( $settings ) ? $settings : array();
			$settings['wporg'] = $enabled;
			update_option( 'wp_store_settings', $settings, false );
			return array(
				'id'      => 'wordpress.org',
				'label'   => 'WordPress.org',
				'enabled' => $enabled,
			);
		}
		$source = self::get( $id );
		if ( ! $source ) {
			return new WP_Error( 'wp_store_source_missing', __( 'Source not found.', 'wp-store' ) );
		}
		$source['enabled'] = $enabled;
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
		delete_transient( 'wps_catalog_refreshed_' . $hash );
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
	 * Normalize supported GitHub repository references to owner/repository form.
	 *
	 * @param string $repository Repository name or canonical GitHub URL.
	 * @return string
	 */
	public static function normalize_repository_name( $repository ) {
		$repository = trim( (string) $repository );
		if ( 0 === stripos( $repository, 'git@github.com:' ) ) {
			$repository = substr( $repository, strlen( 'git@github.com:' ) );
		} elseif ( preg_match( '#^https?://#i', $repository ) || 0 === stripos( $repository, 'ssh://git@github.com/' ) ) {
			$parts = wp_parse_url( $repository );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) || 'github.com' !== strtolower( $parts['host'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || ( isset( $parts['user'] ) && 'git' !== $parts['user'] ) || isset( $parts['pass'] ) ) {
				return '';
			}
			$repository = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
		}
		$repository = trim( $repository, '/' );
		if ( 4 <= strlen( $repository ) && '.git' === strtolower( substr( $repository, -4 ) ) ) {
			$repository = substr( $repository, 0, -4 );
		}
		$parts = explode( '/', trim( $repository, '/' ) );
		if ( 2 !== count( $parts ) || in_array( $parts[0], array( '.', '..' ), true ) || in_array( $parts[1], array( '.', '..' ), true ) || ! preg_match( '/^[A-Za-z0-9_.-]{1,100}$/', $parts[0] ) || ! preg_match( '/^[A-Za-z0-9_.-]{1,100}$/', $parts[1] ) ) {
			return '';
		}
		return $parts[0] . '/' . $parts[1];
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
		$source    = self::get( $source_id );
		$full_name = self::normalize_repository_name( $full_name );
		$parts     = explode( '/', $full_name );
		if ( ! $source || '' === $full_name || 2 !== count( $parts ) || strtolower( $parts[0] ) !== strtolower( $source['owner'] ) || ! in_array( $type, array( 'plugin', 'theme' ), true ) ) {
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
			'stars'          => isset( $repository['stargazers_count'] ) ? absint( $repository['stargazers_count'] ) : 0,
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
	 * Return configured GitHub sources in their saved display order.
	 *
	 * The option's associative insertion order is the single source-order model.
	 *
	 * @return array
	 */
	public static function ordered() {
		return self::all();
	}

	/**
	 * Persist an intuitive drag-and-drop order without numeric priority values.
	 * Unknown and omitted IDs are ignored and retained sources keep their relative order.
	 *
	 * @param array $ordered_ids Source IDs from highest to lowest precedence.
	 * @return true
	 */
	public static function reorder( $ordered_ids ) {
		$sources = self::all();
		$ordered = array();
		foreach ( (array) $ordered_ids as $id ) {
			$id = sanitize_key( $id );
			if ( isset( $sources[ $id ] ) ) {
				$ordered[ $id ] = $sources[ $id ];
				unset( $sources[ $id ] );
			}
		}
		update_option( self::OPT, $ordered + $sources, false );
		return true;
	}

	/**
	 * Classify only repositories whose contents prove a WordPress resource type.
	 *
	 * Topics and wp-store.json are hints, never proof. Plugins need a PHP entry
	 * file with a valid Plugin Name header; themes need style.css and a classic or block entry point.
	 *
	 * @param array  $repository GitHub repository metadata.
	 * @param array  $root Root directory entries.
	 * @param array  $manifest Decoded wp-store.json manifest.
	 * @param string $style_content Root style.css contents.
	 * @param string $plugin_content Candidate plugin PHP file contents.
	 * @return string plugin, theme or an empty string.
	 */
	public static function classify_repository( $repository, $root = array(), $manifest = array(), $style_content = '', $plugin_content = '' ) {
		unset( $repository );
		$plugin_valid = self::is_valid_plugin_entry( $plugin_content );
		$theme_valid  = self::is_valid_theme_stylesheet( $style_content )
			&& ( ( isset( $root['index.php'] ) && 'file' === $root['index.php'] )
				|| ( isset( $root['templates/index.html'] ) && 'file' === $root['templates/index.html'] ) );

		if ( isset( $manifest['type'] ) && 'plugin' === $manifest['type'] && $plugin_valid ) {
			return 'plugin';
		}
		if ( isset( $manifest['type'] ) && 'theme' === $manifest['type'] && $theme_valid ) {
			return 'theme';
		}
		if ( $plugin_valid ) {
			return 'plugin';
		}
		if ( $theme_valid ) {
			return 'theme';
		}
		return '';
	}

	/**
	 * Validate the actual PHP entry file and its WordPress plugin header.
	 *
	 * @param string $content Candidate PHP file contents.
	 * @return bool
	 */
	public static function is_valid_plugin_entry( $content ) {
		$full_content = (string) $content;
		$content      = substr( $full_content, 0, 8192 );
		$headers      = self::parse_headers( $content, 'plugin' );
		if ( ! preg_match( '/^(?:\xEF\xBB\xBF)?\s*<\?php\b/i', $content )
			|| empty( $headers['name'] )
		) {
			return false;
		}
		try {
			token_get_all( $full_content, TOKEN_PARSE );
		} catch ( ParseError $error ) {
			unset( $error );
			return false;
		}
		return true;
	}

	/**
	 * Validate a non-empty Theme Name header in the root stylesheet.
	 *
	 * @param string $content Root style.css contents.
	 * @return bool
	 */
	public static function is_valid_theme_stylesheet( $content ) {
		$content = substr( (string) $content, 0, 8192 );
		return isset( self::parse_headers( $content, 'theme' )['name'] )
			&& '' !== trim( self::parse_headers( $content, 'theme' )['name'] )
			&& 1 === preg_match( '/\/\*[\s\S]{0,8192}?Theme Name\s*:\s*[^ \t\r\n*][\s\S]*?\*\//i', $content );
	}

	/**
	 * Read standard WordPress plugin or theme headers from file contents.
	 *
	 * Mirrors WordPress' own header parsing: only the first 8 KB are read and a
	 * field must start its line, so a repository needs no manifest to be understood.
	 *
	 * @param string $content File contents (a plugin PHP file or style.css).
	 * @param string $kind    Plugin or theme.
	 * @return array Any of name, description, author, version, requires, requires_php, text_domain, template.
	 */
	public static function parse_headers( $content, $kind = 'plugin' ) {
		$content = str_replace( "\r", "\n", substr( (string) $content, 0, 8192 ) );
		$fields  = array(
			'name'         => 'theme' === $kind ? 'Theme Name' : 'Plugin Name',
			'description'  => 'Description',
			'author'       => 'Author',
			'version'      => 'Version',
			'requires'     => 'Requires at least',
			'requires_php' => 'Requires PHP',
			'text_domain'  => 'Text Domain',
			'template'     => 'Template',
		);
		$headers = array();
		foreach ( $fields as $key => $label ) {
			if ( preg_match( '/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote( $label, '/' ) . ':(.*)$/mi', $content, $match ) ) {
				$value = trim( (string) preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) );
				if ( '' !== $value ) {
					$headers[ $key ] = sanitize_text_field( $value );
				}
			}
		}
		return $headers;
	}

	/**
	 * Whether a path may be served as a repository image.
	 *
	 * @param mixed $path Repository-relative path.
	 * @return bool
	 */
	public static function is_asset_path( $path ) {
		return is_string( $path ) && false === strpos( $path, '..' ) && 1 === preg_match( '#^(?:[A-Za-z0-9_-]+/){0,2}[A-Za-z0-9][A-Za-z0-9._-]{0,80}\.(?:png|jpe?g|gif|svg|webp)$#i', $path );
	}

	/**
	 * List a repository directory through the contents API.
	 *
	 * @param array  $source     GitHub source.
	 * @param array  $repository Slim repository record.
	 * @param string $dir        Directory, empty for the repository root.
	 * @return array|WP_Error Map of repository path to entry type (file or dir).
	 */
	private static function list_dir( $source, $repository, $dir = '' ) {
		$url = 'https://api.github.com/repos/' . rawurlencode( $source['owner'] ) . '/' . rawurlencode( $repository['name'] ) . '/contents';
		if ( '' !== $dir ) {
			$url .= '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $dir ) ) );
		}
		if ( '' !== $repository['default_branch'] ) {
			$url .= '?ref=' . rawurlencode( $repository['default_branch'] );
		}
		$response = WP_Store_GitHub::get( $url, $source );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$entries = array();
		foreach ( $response as $entry ) {
			if ( is_array( $entry ) && isset( $entry['name'], $entry['type'] ) && is_string( $entry['name'] ) ) {
				$entries[ '' !== $dir ? $dir . '/' . $entry['name'] : $entry['name'] ] = (string) $entry['type'];
			}
		}
		return $entries;
	}

	/**
	 * Resolve the immutable Git blob identity of a repository image.
	 *
	 * @param array  $source     GitHub source.
	 * @param array  $repository Slim repository record.
	 * @param string $path       Repository-relative image path.
	 * @return string|false|WP_Error A Git blob SHA, false when missing, or a request error.
	 */
	private static function asset_revision( $source, $repository, $path ) {
		$url      = 'https://api.github.com/repos/' . rawurlencode( $source['owner'] ) . '/' . rawurlencode( $repository['name'] ) . '/contents/' . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
		$branch   = ! empty( $repository['default_branch'] ) ? $repository['default_branch'] : 'HEAD';
		$response = WP_Store_GitHub::get( $url . '?ref=' . rawurlencode( $branch ), $source );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( ! is_array( $response ) || empty( $response['sha'] ) || ! is_string( $response['sha'] ) || 1 !== preg_match( '/^[a-f0-9]{40}$/i', $response['sha'] ) ) {
			return false;
		}
		return strtolower( $response['sha'] );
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
	 * Discover what a repository is from its own files, without any manifest.
	 *
	 * Private repositories are listed first so only files that exist are read. The
	 * plugin header is looked up in {repository}.php and, failing that, in the other
	 * root PHP files, because the main file need not be named after the repository.
	 *
	 * @param array $source     GitHub source.
	 * @param array $repository Slim repository record.
	 * @return array manifest, style, plugin, plugin_file, files and error (a WP_Error when access failed).
	 */
	private static function inspect_repository( $source, $repository ) {
		$result  = array(
			'manifest'    => array(),
			'style'       => '',
			'plugin'      => '',
			'plugin_file' => '',
			'files'       => array(),
			'error'       => null,
		);
		$private = ! empty( $repository['private'] );
		if ( $private ) {
			$listing = self::list_dir( $source, $repository );
			if ( is_wp_error( $listing ) ) {
				$result['error'] = $listing;
				return $result;
			}
			$result['files'] = $listing;
			if ( isset( $listing['assets'] ) && 'dir' === $listing['assets'] ) {
				$assets = self::list_dir( $source, $repository, 'assets' );
				if ( is_array( $assets ) ) {
					$result['files'] += $assets;
				}
			}
		}
		$files = $result['files'];
		$has   = static function ( $path ) use ( $private, $files ) {
			return ! $private || ( isset( $files[ $path ] ) && 'file' === $files[ $path ] );
		};

		if ( $has( 'wp-store.json' ) ) {
			$manifest_text = self::read_file( $source, $repository, 'wp-store.json' );
			$parsed        = is_string( $manifest_text ) ? json_decode( $manifest_text, true ) : null;
			if ( is_array( $parsed ) ) {
				$result['manifest'] = $parsed;
			}
		}
		$explicit = isset( $result['manifest']['type'] ) ? $result['manifest']['type'] : '';

		$style = null;
		if ( 'plugin' !== $explicit && $has( 'style.css' ) ) {
			$style = self::read_file( $source, $repository, 'style.css' );
		}
		$main = $repository['name'] . '.php';
		$php  = null;
		if ( 'theme' !== $explicit && $has( $main ) ) {
			$php = self::read_file( $source, $repository, $main );
		}
		if ( is_wp_error( $style ) && is_wp_error( $php ) ) {
			$result['error'] = $php;
		}
		$result['style'] = is_string( $style ) ? $style : '';
		if ( is_string( $php ) && self::is_valid_plugin_entry( $php ) ) {
			$result['plugin']      = $php;
			$result['plugin_file'] = $main;
		}

		$has_plugin_header = self::is_valid_plugin_entry( $result['plugin'] );
		$has_theme_header  = self::is_valid_theme_stylesheet( $result['style'] );
		if ( ( ! $has_plugin_header || $has_theme_header ) && null === $result['error'] ) {
			if ( ! $private ) {
				$listing = self::list_dir( $source, $repository );
				if ( is_array( $listing ) ) {
					$result['files'] = $listing;
				} elseif ( is_wp_error( $listing ) ) {
					$result['error'] = $listing;
				}
			}
			if ( ! $has_plugin_header && null === $result['error'] ) {
				$read_error = null;
				foreach ( $result['files'] as $path => $kind ) {
					if ( 'file' !== $kind || false !== strpos( $path, '/' ) || '.php' !== substr( $path, -4 ) || in_array( $path, array( $main, 'uninstall.php' ), true ) ) {
						continue;
					}
					$content = self::read_file( $source, $repository, $path );
					if ( is_wp_error( $content ) ) {
						$read_error = $content;
						continue;
					}
					if ( is_string( $content ) && self::is_valid_plugin_entry( $content ) ) {
						$result['plugin']      = $content;
						$result['plugin_file'] = $path;
						break;
					}
				}
				if ( '' === $result['plugin_file'] && is_wp_error( $read_error ) ) {
					$result['error'] = $read_error;
				}
			}
		}
		if ( isset( $result['files']['templates'] ) && 'dir' === $result['files']['templates'] && ! isset( $result['files']['templates/index.html'] ) ) {
			$templates = self::list_dir( $source, $repository, 'templates' );
			if ( is_array( $templates ) ) {
				foreach ( $templates as $path => $kind ) {
					$result['files'][ $path ] = $kind;
				}
			} elseif ( is_wp_error( $templates ) && ! isset( $result['files']['index.php'] ) ) {
				$result['error'] = $templates;
			}
		}
		return $result;
	}

	/**
	 * Describe an access problem so an administrator knows what to change.
	 *
	 * @param array    $repository Slim repository record.
	 * @param WP_Error $error      Error returned by GitHub.
	 * @return string Empty when the error is temporary (rate limits) and not an access problem.
	 */
	private static function diagnostic_message( $repository, $error ) {
		$name = $repository['name'];
		switch ( $error->get_error_code() ) {
			case 'wp_store_github_forbidden':
				/* translators: %s: repository name. */
				return sprintf( __( '%s: GitHub denied access. Grant the token Contents: read for this repository.', 'wp-store' ), $name );
			case 'wp_store_github_auth':
				/* translators: %s: repository name. */
				return sprintf( __( '%s: GitHub rejected the token. Replace it with a valid one.', 'wp-store' ), $name );
			case 'wp_store_github_not_found':
				/* translators: %s: repository name. */
				return sprintf( __( '%s: its files cannot be read. Give the token access to this repository with Metadata: read and Contents: read (or the repository is empty).', 'wp-store' ), $name );
			case 'wp_store_github_rate_limit':
			case 'wp_store_token_decrypt':
				return '';
		}
		/* translators: 1: repository name, 2: error message. */
		return sprintf( __( '%1$s: %2$s', 'wp-store' ), $name, $error->get_error_message() );
	}

	/**
	 * Remember or clear the access problem of one repository.
	 *
	 * @param array         $source     GitHub source.
	 * @param array         $repository Slim repository record.
	 * @param WP_Error|null $error      Error to remember, or null when the repository is readable.
	 * @return void
	 */
	private static function track_diagnostic( $source, $repository, $error ) {
		$key         = 'wps_source_diag_' . md5( $source['id'] );
		$diagnostics = get_transient( $key );
		$diagnostics = is_array( $diagnostics ) ? $diagnostics : array();
		$message     = is_wp_error( $error ) ? self::diagnostic_message( $repository, $error ) : '';
		if ( '' !== $message ) {
			$diagnostics[ $repository['name'] ] = $message;
		} elseif ( ! is_wp_error( $error ) ) {
			unset( $diagnostics[ $repository['name'] ] );
		}
		set_transient( $key, $diagnostics, 30 * DAY_IN_SECONDS );
	}

	/**
	 * Publisher name of a source: the GitHub profile's full name, else the login.
	 *
	 * Reads the cache only, so rendering a page never waits for GitHub; the name is
	 * filled in by the background catalog refresh.
	 *
	 * @param array $source GitHub source.
	 * @return string
	 */
	public static function publisher_name( $source ) {
		$cached = get_transient( 'wps_publisher_' . md5( $source['id'] ) );
		return is_string( $cached ) && '' !== $cached ? $cached : (string) $source['owner'];
	}

	/**
	 * Cache the publisher's profile name for a week.
	 *
	 * A failed lookup is not cached, so the next refresh retries it.
	 *
	 * @param array $source GitHub source.
	 * @return void
	 */
	private static function refresh_publisher( $source ) {
		$key    = 'wps_publisher_' . md5( $source['id'] );
		$cached = get_transient( $key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return;
		}
		$profile = WP_Store_GitHub::get( 'https://api.github.com/users/' . rawurlencode( $source['owner'] ), $source );
		if ( is_wp_error( $profile ) || ! is_array( $profile ) ) {
			return;
		}
		$name = isset( $profile['name'] ) && is_string( $profile['name'] ) ? trim( sanitize_text_field( $profile['name'] ) ) : '';
		set_transient( $key, '' !== $name ? $name : (string) $source['owner'], 7 * DAY_IN_SECONDS );
	}

	/**
	 * Repositories of a source that could not be read, with what to do about it.
	 *
	 * @param string $id Source key.
	 * @return string[] Messages keyed by repository name.
	 */
	public static function diagnostics( $id ) {
		$diagnostics = get_transient( 'wps_source_diag_' . md5( $id ) );
		return is_array( $diagnostics ) ? $diagnostics : array();
	}

	/**
	 * Fetch and cache normalized metadata for a GitHub repository.
	 *
	 * Metadata is rebuilt only when the repository changed on GitHub. A repository
	 * that cannot be read is cached briefly, so fixing the token takes effect soon
	 * and one inaccessible repository never prevents the others from loading.
	 *
	 * @param array $source GitHub source.
	 * @param array $repository Slim repository record.
	 * @param bool  $force      Bypass cached metadata and inspect repository files.
	 * @return array|WP_Error
	 */
	private static function repository_metadata( $source, $repository, $force = false ) {
		$full_name = $source['owner'] . '/' . $repository['name'];
		$cache_key = 'wps_repo_meta_' . md5( strtolower( $full_name ) );
		$cached    = get_transient( $cache_key );
		$signature = $repository['pushed_at'] . '|' . $repository['updated_at'] . '|' . $repository['default_branch'] . '|' . implode( ',', $repository['topics'] ) . '|' . $repository['description'];
		if ( ! $force && is_array( $cached ) && isset( $cached['signature'], $cached['schema'], $cached['valid'] ) && $cached['signature'] === $signature && self::META_SCHEMA === $cached['schema'] ) {
			if ( true === $cached['valid'] ) {
				return $cached;
			}
			return new WP_Error( 'wp_store_repository_unsupported', __( 'This repository does not contain a validated WordPress plugin or theme.', 'wp-store' ) );
		}

		$inspection = self::inspect_repository( $source, $repository );
		$problem    = $inspection['error'];
		self::track_diagnostic( $source, $repository, $problem );
		if ( is_wp_error( $problem ) ) {
			return $problem;
		}
		$manifest       = $inspection['manifest'];
		$style_content  = $inspection['style'];
		$plugin_content = $inspection['plugin'];
		$type           = self::classify_repository( $repository, $inspection['files'], $manifest, $style_content, $plugin_content );
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) {
			set_transient(
				$cache_key,
				array(
					'schema'    => self::META_SCHEMA,
					'valid'     => false,
					'type'      => '',
					'signature' => $signature,
				),
				30 * DAY_IN_SECONDS
			);
			return new WP_Error( 'wp_store_repository_unsupported', __( 'This repository does not contain a validated WordPress plugin or theme.', 'wp-store' ) );
		}
		$headers = self::parse_headers( 'theme' === $type ? $style_content : $plugin_content, $type );

		$candidates = 'theme' === $type
			? array( 'screenshot.png', 'screenshot.jpg', 'assets/icon.svg', 'assets/icon.png', 'assets/logo.svg', 'assets/logo.png' )
			: array( 'assets/icon.svg', 'assets/icon.png', 'assets/logo.svg', 'assets/logo.png', 'assets/icon-256x256.png', 'assets/icon-128x128.png', 'icon.png' );
		if ( ! empty( $manifest['icon'] ) && is_string( $manifest['icon'] ) && self::is_asset_path( ltrim( $manifest['icon'], '/' ) ) ) {
			array_unshift( $candidates, ltrim( $manifest['icon'], '/' ) );
		}
		$image          = '';
		$image_asset    = '';
		$image_revision = '';
		$asset_problem  = false;
		if ( ! empty( $repository['private'] ) ) {
			// A private image cannot be loaded by the browser: it is served by an
			// authenticated endpoint of this plugin, so the token never leaves the server.
			foreach ( $candidates as $icon_path ) {
				if ( isset( $inspection['files'][ $icon_path ] ) && 'file' === $inspection['files'][ $icon_path ] ) {
					$image_revision = self::asset_revision( $source, $repository, $icon_path );
					if ( is_wp_error( $image_revision ) ) {
						$asset_problem = true;
						break;
					}
					if ( false !== $image_revision ) {
						$image_asset = $icon_path;
						break;
					}
					$asset_problem = true;
					break;
				}
			}
		} else {
			$branch = '' !== $repository['default_branch'] ? $repository['default_branch'] : 'HEAD';
			foreach ( array_slice( $candidates, 0, 4 ) as $icon_path ) {
				$found = WP_Store_GitHub::raw( $full_name, $branch, $icon_path, true );
				if ( true === $found ) {
					$image_revision = self::asset_revision( $source, $repository, $icon_path );
					if ( is_wp_error( $image_revision ) ) {
						$asset_problem = true;
						break;
					}
					if ( false !== $image_revision ) {
						$image = add_query_arg(
							array( 'v' => $image_revision ),
							'https://raw.githubusercontent.com/' . rawurlencode( $source['owner'] ) . '/' . rawurlencode( $repository['name'] ) . '/' . rawurlencode( $branch ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $icon_path ) ) )
						);
						break;
					}
					$asset_problem = true;
					break;
				}
			}
		}

		$description = isset( $repository['description'] ) ? $repository['description'] : '';
		if ( '' === $description && ! empty( $manifest['description'] ) && is_string( $manifest['description'] ) ) {
			$description = $manifest['description'];
		}
		if ( '' === $description && ! empty( $headers['description'] ) ) {
			$description = $headers['description'];
		}
		if ( $asset_problem && is_array( $cached ) && ! empty( $cached['valid'] )
			&& isset( $cached['type'], $cached['plugin_file'] )
			&& $cached['type'] === $type
			&& $cached['plugin_file'] === $inspection['plugin_file']
		) {
			// Preserve only the last-known image when GitHub cannot resolve its new
			// revision. Type and entry-file metadata always come from this validation.
			$image          = isset( $cached['image'] ) ? $cached['image'] : '';
			$image_asset    = isset( $cached['image_asset'] ) ? $cached['image_asset'] : '';
			$image_revision = isset( $cached['image_revision'] ) ? $cached['image_revision'] : '';
		}
		$metadata = array(
			'schema'         => self::META_SCHEMA,
			'valid'          => true,
			'type'           => $type,
			'image'          => $image,
			'image_asset'    => $image_asset,
			'image_revision' => $image_revision,
			'name'           => isset( $headers['name'] ) ? $headers['name'] : '',
			'author'         => isset( $headers['author'] ) ? $headers['author'] : '',
			'text_domain'    => isset( $headers['text_domain'] ) ? sanitize_title( $headers['text_domain'] ) : '',
			'template'       => isset( $headers['template'] ) ? sanitize_title( $headers['template'] ) : '',
			'requires'       => isset( $headers['requires'] ) ? $headers['requires'] : '',
			'requires_php'   => isset( $headers['requires_php'] ) ? $headers['requires_php'] : '',
			'plugin_file'    => $inspection['plugin_file'],
			'tags'           => array_slice( array_map( 'sanitize_text_field', $repository['topics'] ), 0, 6 ),
			'description'    => sanitize_text_field( $description ),
			'signature'      => $signature,
		);
		set_transient( $cache_key, $metadata, is_wp_error( $problem ) || $asset_problem ? 15 * MINUTE_IN_SECONDS : 30 * DAY_IN_SECONDS );
		return $metadata;
	}

	/**
	 * Fetch a repository image for the authenticated proxy endpoint.
	 *
	 * Only images in known repositories of an existing source are served, so the
	 * endpoint cannot be used to read arbitrary files or reach other hosts.
	 *
	 * @param string $source_id Source key.
	 * @param string $repo_name Repository name (without owner).
	 * @param string $path      Repository-relative image path.
	 * @param string $revision  Optional Git blob SHA of the selected icon.
	 * @return array|WP_Error mime and data.
	 */
	public static function asset( $source_id, $repo_name, $path, $revision = '' ) {
		$source = self::get( $source_id );
		if ( ! $source ) {
			return new WP_Error( 'wp_store_asset_source', __( 'GitHub source not found.', 'wp-store' ) );
		}
		if ( ! is_string( $repo_name ) || 1 !== preg_match( '/^[A-Za-z0-9_.-]+$/', $repo_name ) || ! self::is_asset_path( $path ) ) {
			return new WP_Error( 'wp_store_asset_path', __( 'Invalid image request.', 'wp-store' ) );
		}
		$repositories = self::repos( $source_id );
		if ( is_wp_error( $repositories ) ) {
			return $repositories;
		}
		$repository = null;
		foreach ( $repositories as $candidate ) {
			if ( is_array( $candidate ) && isset( $candidate['name'] ) && 0 === strcasecmp( (string) $candidate['name'], $repo_name ) ) {
				$repository = $candidate;
				break;
			}
		}
		if ( null === $repository ) {
			return new WP_Error( 'wp_store_asset_repo', __( 'The repository is not part of this source.', 'wp-store' ) );
		}
		$mimes    = array(
			'png'  => 'image/png',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
			'svg'  => 'image/svg+xml',
		);
		$mime     = $mimes[ strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ];
		$revision = is_string( $revision ) && 1 === preg_match( '/^[a-f0-9]{40}$/i', $revision ) ? strtolower( $revision ) : '';
		if ( '' !== $revision ) {
			$catalog = get_transient( 'wps_catalog_' . md5( $source_id ) );
			if ( ! is_array( $catalog ) ) {
				$catalog = get_transient( 'wps_catalog_' . md5( $source_id ) . '_stale' );
			}
			$revision_is_current = false;
			if ( is_array( $catalog ) ) {
				foreach ( $catalog as $catalog_repository ) {
					if ( isset( $catalog_repository['repo'], $catalog_repository['image_asset'], $catalog_repository['image_revision'] )
						&& 0 === strcasecmp( (string) $catalog_repository['repo'], $repo_name )
						&& $catalog_repository['image_asset'] === $path
						&& is_string( $catalog_repository['image_revision'] )
						&& hash_equals( $catalog_repository['image_revision'], $revision )
					) {
						$revision_is_current = true;
						break;
					}
				}
			}
			if ( ! $revision_is_current ) {
				return new WP_Error( 'wp_store_asset_revision', __( 'The requested image revision is not the current repository icon.', 'wp-store' ) );
			}
		}

		$cache_key = 'wps_asset_' . md5( strtolower( $source_id . '|' . $repo_name . '|' . $path . '|' . ( '' !== $revision ? $revision : ( isset( $repository['pushed_at'] ) ? $repository['pushed_at'] : '' ) ) ) );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) && '' !== $cached ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary image cached as Base64 so it survives the options table.
			$data = base64_decode( $cached, true );
			if ( is_string( $data ) && '' !== $data ) {
				return array(
					'mime' => $mime,
					'data' => $data,
				);
			}
		}
		if ( '' !== $revision ) {
			$blob = WP_Store_GitHub::get( 'https://api.github.com/repos/' . rawurlencode( $source['owner'] ) . '/' . rawurlencode( $repository['name'] ) . '/git/blobs/' . $revision, $source );
			if ( is_wp_error( $blob ) ) {
				return $blob;
			}
			if ( ! is_array( $blob ) || 'base64' !== ( isset( $blob['encoding'] ) ? $blob['encoding'] : '' ) || empty( $blob['content'] ) ) {
				return new WP_Error( 'wp_store_asset_missing', __( 'The image revision could not be read.', 'wp-store' ) );
			}
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- GitHub returns binary blob contents as Base64.
			$content = base64_decode( str_replace( "\n", '', $blob['content'] ), true );
		} else {
			$content = self::read_file( $source, $repository, $path );
		}
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( ! is_string( $content ) || '' === $content || strlen( $content ) > 1048576 ) {
			return new WP_Error( 'wp_store_asset_missing', __( 'The image was not found or is larger than 1 MB.', 'wp-store' ) );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary image cached as Base64 so it survives the options table.
		set_transient( $cache_key, base64_encode( $content ), 6 * HOUR_IN_SECONDS );
		return array(
			'mime' => $mime,
			'data' => $content,
		);
	}

	/**
	 * URL of the authenticated image endpoint for a private repository image.
	 *
	 * The URL carries only identifiers; the token stays on the server.
	 *
	 * @param string $source_id Source key.
	 * @param string $repo_name Repository name.
	 * @param string $path      Repository-relative image path.
	 * @param string $revision  Optional Git blob SHA of the selected icon.
	 * @return string
	 */
	public static function asset_url( $source_id, $repo_name, $path, $revision = '' ) {
		return add_query_arg(
			array(
				'action' => 'wp_store_asset',
				'source' => $source_id,
				'repo'   => $repo_name,
				'path'   => $path,
				'v'      => $revision,
			),
			admin_url( 'admin-ajax.php' )
		);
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
	 * Resolve an image for one explicitly mapped GitHub repository.
	 *
	 * The lookup is scoped to the saved source and full repository name. This avoids
	 * accidentally assigning an icon from another source that happens to use the
	 * same plugin or theme slug.
	 *
	 * @param string $source_id Source identifier.
	 * @param string $full_name Owner/repository.
	 * @param string $type      Optional resource type.
	 * @return string
	 */
	public static function repository_image( $source_id, $full_name, $type = '' ) {
		$source = self::get( $source_id );
		$parts  = explode( '/', trim( (string) $full_name, '/' ) );
		if ( ! $source || 2 !== count( $parts ) || 0 !== strcasecmp( $parts[0], $source['owner'] ) || ! in_array( $type, array( '', 'plugin', 'theme' ), true ) ) {
			return '';
		}

		$cache_key = 'wps_catalog_' . md5( $source_id );
		$catalog   = get_transient( $cache_key );
		if ( ! is_array( $catalog ) ) {
			$catalog = get_transient( $cache_key . '_stale' );
		}
		if ( ! is_array( $catalog ) ) {
			return '';
		}

		foreach ( $catalog as $repository ) {
			if ( empty( $repository['full'] ) || 0 !== strcasecmp( (string) $repository['full'], $full_name ) || ( '' !== $type && ( ! isset( $repository['type'] ) || $type !== $repository['type'] ) ) ) {
				continue;
			}
			if ( ! empty( $repository['image_asset'] ) && ! empty( $repository['repo'] ) ) {
				return self::asset_url(
					$source_id,
					$repository['repo'],
					$repository['image_asset'],
					isset( $repository['image_revision'] ) ? $repository['image_revision'] : ''
				);
			}
			return ! empty( $repository['image'] ) && is_string( $repository['image'] ) ? $repository['image'] : '';
		}
		return '';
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
		self::refresh_publisher( $source );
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
			if ( is_wp_error( $metadata ) || empty( $metadata['valid'] ) || ! in_array( isset( $metadata['type'] ) ? $metadata['type'] : '', array( 'plugin', 'theme' ), true ) ) {
				self::prune_cached_repository( $id, $repository['name'] );
				++$processed;
				continue;
			}
			$output[] = array(
				'source_id'       => $id,
				'metadata_schema' => self::META_SCHEMA,
				'owner'           => $source['owner'],
				'repo'            => $repository['name'],
				'full'            => $source['owner'] . '/' . $repository['name'],
				'private'         => ! empty( $repository['private'] ),
				'description'     => $metadata['description'],
				'url'             => $repository['html_url'],
				'type'            => $metadata['type'],
				'version'         => WP_Store_GitHub::latest_version( $source, $source['owner'] . '/' . $repository['name'] ),
				'image'           => $metadata['image'],
				'image_asset'     => isset( $metadata['image_asset'] ) ? $metadata['image_asset'] : '',
				'image_revision'  => isset( $metadata['image_revision'] ) ? $metadata['image_revision'] : '',
				'label'           => isset( $metadata['name'] ) ? $metadata['name'] : '',
				'author'          => isset( $metadata['author'] ) ? $metadata['author'] : '',
				'text_domain'     => isset( $metadata['text_domain'] ) ? $metadata['text_domain'] : '',
				'template'        => isset( $metadata['template'] ) ? $metadata['template'] : '',
				'plugin_file'     => isset( $metadata['plugin_file'] ) ? $metadata['plugin_file'] : '',
				'requires'        => isset( $metadata['requires'] ) ? $metadata['requires'] : '',
				'tags'            => $metadata['tags'],
				'updated_at'      => $repository['pushed_at'],
				// Repository lists cached before stars were kept have no count; treat that as unknown.
				'stars'           => isset( $repository['stars'] ) ? absint( $repository['stars'] ) : 0,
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
	 * Remove one repository from both catalog generations after failed validation.
	 *
	 * This prevents a previously valid cached row from remaining installable when
	 * the repository has changed but its current contents cannot be validated.
	 *
	 * @param string $source_id Source key.
	 * @param string $repo_name Repository name without owner.
	 * @return void
	 */
	private static function prune_cached_repository( $source_id, $repo_name ) {
		$cache_key = 'wps_catalog_' . md5( $source_id );
		foreach ( array( $cache_key, $cache_key . '_stale' ) as $key ) {
			$catalog = get_transient( $key );
			if ( ! is_array( $catalog ) ) {
				continue;
			}
			$filtered = array();
			foreach ( $catalog as $item ) {
				if ( ! isset( $item['repo'] ) || 0 !== strcasecmp( (string) $item['repo'], $repo_name ) ) {
					$filtered[] = $item;
				}
			}
			if ( count( $filtered ) !== count( $catalog ) ) {
				set_transient( $key, $filtered, 30 * DAY_IN_SECONDS );
			}
		}
	}

	/**
	 * Revalidate and update one repository's cached catalog version.
	 *
	 * The catalog itself is intentionally refreshed twice daily, but an installed
	 * resource can be updated between those runs. A newer installed version is a
	 * strong signal that this one repository's release metadata needs checking.
	 *
	 * @param string $source_id Source key.
	 * @param string $full_name Owner/repository.
	 * @param bool   $force     Ignore the short revalidation cooldown.
	 * @return string|false Latest version, or false when it could not be refreshed.
	 */
	public static function refresh_repository_version( $source_id, $full_name, $force = false ) {
		$source = self::get( $source_id );
		$parts  = explode( '/', trim( (string) $full_name, '/' ) );
		if ( ! $source || 2 !== count( $parts ) || 0 !== strcasecmp( $parts[0], $source['owner'] ) ) {
			return false;
		}

		$cooldown_key = 'wps_catalog_version_check_' . md5( strtolower( $source_id . '|' . $full_name ) );
		if ( ! $force && false !== get_transient( $cooldown_key ) ) {
			return false;
		}
		set_transient( $cooldown_key, time(), 10 * MINUTE_IN_SECONDS );

		$version = WP_Store_GitHub::latest_version( $source, $full_name, true );
		if ( ! is_string( $version ) || '' === $version ) {
			return false;
		}

		$cache_key = 'wps_catalog_' . md5( $source_id );
		$catalogs  = array();
		foreach ( array( $cache_key, $cache_key . '_stale' ) as $key ) {
			$catalog = get_transient( $key );
			if ( ! is_array( $catalog ) ) {
				continue;
			}
			foreach ( $catalog as $repository ) {
				if ( isset( $repository['full'], $repository['version'] ) && 0 === strcasecmp( (string) $repository['full'], $full_name )
					&& WP_Store_Release_Parser::is_older_stable_tag( $version, (string) $repository['version'] )
				) {
					// A forced refresh must not replace a higher version already
					// verified by an earlier catalog build.
					$version = (string) $repository['version'];
				}
			}
			$catalogs[ $key ] = $catalog;
		}

		foreach ( $catalogs as $key => $catalog ) {
			$changed = false;
			foreach ( $catalog as &$repository ) {
				if ( isset( $repository['full'] ) && 0 === strcasecmp( (string) $repository['full'], $full_name )
					&& ! WP_Store_Release_Parser::is_older_stable_tag( $version, isset( $repository['version'] ) ? (string) $repository['version'] : '' )
				) {
					$repository['version'] = $version;
					$changed               = true;
				}
			}
			unset( $repository );
			if ( $changed ) {
				set_transient( $key, $catalog, 30 * DAY_IN_SECONDS );
			}
		}

		return $version;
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
				$summary['done'] = false;
				set_transient(
					'wps_source_status_' . md5( $id ),
					array(
						'state'   => 'wp_store_github_rate_limit' === $result->get_error_code() ? 'limited' : 'error',
						'message' => $result->get_error_message(),
						'at'      => time(),
					),
					30 * DAY_IN_SECONDS
				);
				if ( '' === $summary['error'] ) {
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
			set_transient( 'wps_catalog_refreshed_' . md5( $id ), time(), 30 * DAY_IN_SECONDS );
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
	 * Determine whether a GitHub catalog is missing or due for a refresh.
	 *
	 * A recurring WP-Cron event normally refreshes catalogs twice daily. The admin
	 * catalog also checks this marker so a missed or disabled cron run cannot leave
	 * cached entries stale indefinitely when an administrator next opens the catalog.
	 *
	 * @return bool
	 */
	public static function needs_catalog_sync() {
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
				return true;
			}
			foreach ( $catalog as $repository ) {
				if ( ! isset( $repository['metadata_schema'] ) || self::META_SCHEMA !== (int) $repository['metadata_schema'] ) {
					return true;
				}
			}

			$last_refresh = get_transient( 'wps_catalog_refreshed_' . md5( $id ) );
			if ( ! is_numeric( $last_refresh ) || (int) $last_refresh <= time() - 12 * HOUR_IN_SECONDS ) {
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
				if ( ! isset( $repository['metadata_schema'] ) || self::META_SCHEMA !== (int) $repository['metadata_schema']
					|| ! isset( $repository['type'] ) || ! in_array( $repository['type'], array( 'plugin', 'theme' ), true )
					|| empty( $repository['label'] ) || ( 'plugin' === $repository['type'] && empty( $repository['plugin_file'] ) )
				) {
					continue;
				}
				if ( ! empty( $repository['image_asset'] ) && isset( $repository['repo'] ) ) {
					// Resolved on read so a changed site address never leaves stale image URLs cached.
					$repository['image'] = self::asset_url( $id, $repository['repo'], $repository['image_asset'], isset( $repository['image_revision'] ) ? $repository['image_revision'] : '' );
				}
				if ( '' === $type || $type === $repository['type'] ) {
					$output[] = $repository;
				}
			}
		}
		return $output;
	}

	/**
	 * Find configured repositories that identify an installed plugin reliably.
	 *
	 * A repository's discovered main-file path is the strongest identifier. When
	 * paths differ, an exact Plugin Name match must be corroborated by the author
	 * or by the installed/repository slug. Display-name similarity is never used.
	 *
	 * @param string $plugin_file Installed plugin basename.
	 * @param array  $plugin_data Installed plugin header data.
	 * @return array Matching normalized repository rows.
	 */
	public static function plugin_candidates( $plugin_file, $plugin_data ) {
		$plugin_file      = ltrim( (string) $plugin_file, '/' );
		$installed_name   = isset( $plugin_data['Name'] ) ? trim( sanitize_text_field( (string) $plugin_data['Name'] ) ) : '';
		$installed_author = isset( $plugin_data['Author'] ) ? trim( wp_strip_all_tags( (string) $plugin_data['Author'] ) ) : '';
		$installed_slug   = '.' === dirname( $plugin_file )
			? sanitize_title( basename( $plugin_file, '.php' ) )
			: sanitize_title( dirname( $plugin_file ) );
		$candidates       = array();

		foreach ( self::all_repos( 'plugin' ) as $repository ) {
			$repository_file = isset( $repository['plugin_file'] ) ? ltrim( (string) $repository['plugin_file'], '/' ) : '';
			if ( '' === $repository_file || 0 !== validate_file( $repository_file ) ) {
				continue;
			}
			$file_match        = 0 === strcasecmp( $repository_file, $plugin_file );
			$repository_name   = isset( $repository['label'] ) ? trim( sanitize_text_field( (string) $repository['label'] ) ) : '';
			$name_match        = '' !== $installed_name && '' !== $repository_name && 0 === strcasecmp( $repository_name, $installed_name );
			$repository_author = isset( $repository['author'] ) ? trim( wp_strip_all_tags( (string) $repository['author'] ) ) : '';
			$author_match      = '' !== $installed_author && '' !== $repository_author && 0 === strcasecmp( $repository_author, $installed_author );
			$slug_match        = isset( $repository['repo'] ) && sanitize_title( $repository['repo'] ) === $installed_slug;

			if ( ! $file_match && ! ( $name_match && ( $author_match || $slug_match ) ) ) {
				continue;
			}
			$candidates[] = $repository;
		}
		return $candidates;
	}


	/**
	 * Revalidate one selected repository against GitHub's current files.
	 *
	 * The repository listing is refreshed first and metadata-cache reuse is bypassed,
	 * so a stale catalog cannot authorize a repository that has stopped being a valid
	 * WordPress theme. The inspection checks style.css headers and theme structure.
	 *
	 * @param string $source_id Source key.
	 * @param string $repo_full_name Exact owner/repository.
	 * @return array|WP_Error Verified normalized theme repository.
	 */
	public static function verify_theme_repository( $source_id, $repo_full_name ) {
		$source_id      = sanitize_key( $source_id );
		$repo_full_name = self::normalize_repository_name( sanitize_text_field( $repo_full_name ) );
		$source         = self::get( $source_id );
		$parts          = explode( '/', $repo_full_name );
		if ( ! $source || empty( $source['enabled'] ) || 2 !== count( $parts ) || 0 !== strcasecmp( $parts[0], $source['owner'] ) ) {
			return new WP_Error( 'wp_store_theme_source_invalid', __( 'Wybrane źródło GitHub jest niedostępne lub nie należy do niego to repozytorium.', 'wp-store' ) );
		}
		$repositories = self::repos( $source_id, true );
		if ( is_wp_error( $repositories ) ) {
			return $repositories;
		}
		foreach ( $repositories as $repository ) {
			if ( ! isset( $repository['name'] ) || 0 !== strcasecmp( $repository['name'], $parts[1] ) ) {
				continue;
			}
			$metadata = self::repository_metadata( $source, $repository, true );
			if ( is_wp_error( $metadata ) ) {
				return $metadata;
			}
			if ( empty( $metadata['valid'] ) || 'theme' !== $metadata['type'] ) {
				return new WP_Error( 'wp_store_theme_repository_invalid', __( 'Wybrane repozytorium nie zawiera prawidłowego motywu WordPress.', 'wp-store' ) );
			}
			return array(
				'source_id'   => $source_id,
				'repo'        => $repository['name'],
				'full'        => $source['owner'] . '/' . $repository['name'],
				'private'     => ! empty( $repository['private'] ),
				'type'        => 'theme',
				'label'       => isset( $metadata['name'] ) ? $metadata['name'] : '',
				'author'      => isset( $metadata['author'] ) ? $metadata['author'] : '',
				'text_domain' => isset( $metadata['text_domain'] ) ? $metadata['text_domain'] : '',
				'template'    => isset( $metadata['template'] ) ? $metadata['template'] : '',
				'plugin_file' => '',
			);
		}
		return new WP_Error( 'wp_store_theme_repository_missing', __( 'Wybranego repozytorium nie ma już w odświeżonym źródle GitHub.', 'wp-store' ) );
	}

	/**
	 * Find configured GitHub repositories that reliably identify an installed theme.
	 *
	 * Theme identity is matched using the canonical Text Domain when available. A
	 * repository-slug fallback requires exact Theme Name and Author headers too.
	 * Results are suggestions only; ownership changes only after explicit pinning.
	 *
	 * @param string $stylesheet Installed theme stylesheet directory.
	 * @param array  $theme_data Installed theme headers.
	 * @return array Matching validated repositories in configured source order.
	 */
	public static function theme_candidates( $stylesheet, $theme_data ) {
		$candidates = array();
		foreach ( self::all_repos( 'theme' ) as $repository ) {
			if ( self::theme_identity_matches( $stylesheet, $theme_data, $repository ) ) {
				$candidates[] = $repository;
			}
		}
		return $candidates;
	}


	/**
	 * Compare a repository's validated theme headers with an installed theme identity.
	 *
	 * @param string $stylesheet Installed stylesheet directory.
	 * @param array  $theme_data Installed or freshly inspected theme headers.
	 * @param array  $repository Validated repository metadata.
	 * @return bool
	 */
	public static function theme_identity_matches( $stylesheet, $theme_data, $repository ) {
		if ( ! isset( $repository['type'] ) || 'theme' !== $repository['type'] ) {
			return false;
		}
		$stylesheet       = sanitize_title( $stylesheet );
		$installed_name   = isset( $theme_data['Name'] ) ? trim( sanitize_text_field( (string) $theme_data['Name'] ) ) : '';
		$installed_author = isset( $theme_data['Author'] ) ? trim( wp_strip_all_tags( (string) $theme_data['Author'] ) ) : '';
		$installed_domain = isset( $theme_data['TextDomain'] ) ? sanitize_title( (string) $theme_data['TextDomain'] ) : '';
		if ( '' === $installed_domain ) {
			$installed_domain = $stylesheet;
		}
		$repository_name   = isset( $repository['label'] ) ? trim( sanitize_text_field( (string) $repository['label'] ) ) : '';
		$repository_author = isset( $repository['author'] ) ? trim( wp_strip_all_tags( (string) $repository['author'] ) ) : '';
		$repository_domain = isset( $repository['text_domain'] ) ? sanitize_title( (string) $repository['text_domain'] ) : '';
		$name_match        = '' !== $installed_name && '' !== $repository_name && 0 === strcasecmp( $repository_name, $installed_name );
		$author_match      = '' !== $installed_author && '' !== $repository_author && 0 === strcasecmp( $repository_author, $installed_author );
		$domain_match      = '' !== $repository_domain && ( $repository_domain === $installed_domain || $repository_domain === $stylesheet );
		$slug_match        = isset( $repository['repo'] ) && sanitize_title( $repository['repo'] ) === $stylesheet;
		return $name_match && ( $domain_match || ( $slug_match && $author_match ) );
	}

	/**
	 * Verify an installed plugin against the official WordPress.org directory.
	 *
	 * The installed directory slug is the canonical lookup key. Display names and
	 * authors are deliberately not used to guess an identity.
	 *
	 * @param string $plugin_file Installed plugin basename.
	 * @param array  $plugin_data Installed plugin headers.
	 * @param bool   $refresh       Bypass the local cache and query the directory.
	 * @param string $requested_slug Optional exact directory slug supplied by the administrator.
	 * @return array|false|WP_Error Verified directory identity, false for no match.
	 */
	public static function wordpress_org_plugin_candidate( $plugin_file, $plugin_data, $refresh = false, $requested_slug = '' ) {
		$plugin_file = ltrim( (string) $plugin_file, '/' );
		if ( ! function_exists( 'plugins_api' ) && defined( 'ABSPATH' ) ) {
			$plugin_install_file = ABSPATH . 'wp-admin/includes/plugin-install.php';
			if ( is_file( $plugin_install_file ) ) {
				require_once $plugin_install_file;
			}
		}
		if ( '' === $plugin_file || 0 !== validate_file( $plugin_file ) ) {
			return false;
		}
		$directory      = dirname( $plugin_file );
		$requested_slug = (string) preg_replace( '#^WordPress\.org/#i', '', trim( (string) $requested_slug ) );
		if ( '' !== $requested_slug && ( strlen( $requested_slug ) > 191 || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $requested_slug ) ) ) {
			return false;
		}
		$slug = '' !== $requested_slug
			? $requested_slug
			: ( '.' === $directory ? sanitize_title( basename( $plugin_file, '.php' ) ) : sanitize_title( $directory ) );
		if ( '' === $slug || ! function_exists( 'plugins_api' ) ) {
			return false;
		}
		$key    = 'wps_wporg_plugin_' . md5( $slug );
		$cached = get_transient( $key );
		if ( ! $refresh && is_array( $cached ) && isset( $cached['slug'] ) && $cached['slug'] === $slug ) {
			return $cached;
		}
		if ( ! $refresh ) {
			$updates = get_site_transient( 'update_plugins' );
			if ( is_object( $updates ) ) {
				foreach ( array( 'response', 'no_update' ) as $bucket ) {
					if ( isset( $updates->{$bucket} ) && is_array( $updates->{$bucket} ) && isset( $updates->{$bucket}[ $plugin_file ] ) ) {
						$entry = $updates->{$bucket}[ $plugin_file ];
						$entry = is_object( $entry ) ? $entry : (object) $entry;
						if ( isset( $entry->slug ) && sanitize_title( $entry->slug ) === $slug ) {
							$candidate = array(
								'source_id'      => 'wordpress.org',
								'repo_full_name' => 'wordpress.org/' . $slug,
								'full'           => 'wordpress.org/' . $slug,
								'repo'           => $slug,
								'slug'           => $slug,
								'label'          => 'WordPress.org',
							);
							set_transient( $key, $candidate, 12 * HOUR_IN_SECONDS );
							return $candidate;
						}
					}
				}
			}
			// Offer the exact installed directory slug as a manual choice. The POST
			// handler always performs a fresh authoritative API lookup before saving.
			return array(
				'source_id'         => 'wordpress.org',
				'repo_full_name'    => 'wordpress.org/' . $slug,
				'full'              => 'wordpress.org/' . $slug,
				'repo'              => $slug,
				'slug'              => $slug,
				'label'             => 'WordPress.org',
				'manual_assignment' => true,
			);
		}
		$result = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array(
					'sections'     => false,
					'ratings'      => false,
					'downloaded'   => false,
					'downloadlink' => false,
					'tags'         => false,
				),
			)
		);
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'wp_store_wporg_plugin_lookup_failed', __( 'Nie udało się zweryfikować wtyczki w katalogu WordPress.org. Spróbuj ponownie.', 'wp-store' ) );
		}
		if ( ! is_object( $result ) || empty( $result->slug ) || sanitize_title( $result->slug ) !== $slug ) {
			return false;
		}
		$candidate = array(
			'source_id'      => 'wordpress.org',
			'repo_full_name' => 'wordpress.org/' . $slug,
			'full'           => 'wordpress.org/' . $slug,
			'repo'           => $slug,
			'slug'           => $slug,
			'label'          => isset( $result->name ) ? sanitize_text_field( $result->name ) : ( isset( $plugin_data['Name'] ) ? sanitize_text_field( $plugin_data['Name'] ) : $slug ),
		);
		set_transient( $key, $candidate, 12 * HOUR_IN_SECONDS );
		return $candidate;
	}

	/**
	 * Revalidate a selected GitHub theme repository against the live installed theme.
	 *
	 * @param string $source_id Source key submitted by the form.
	 * @param string $repo_full_name Exact owner/repository submitted by the form.
	 * @param string $stylesheet Installed theme stylesheet.
	 * @param array  $theme_data Current installed theme headers.
	 * @return array|WP_Error
	 */
	public static function find_theme_candidate( $source_id, $repo_full_name, $stylesheet, $theme_data ) {
		$source_id      = sanitize_key( $source_id );
		$repo_full_name = self::normalize_repository_name( sanitize_text_field( $repo_full_name ) );
		if ( '' === $repo_full_name ) {
			return new WP_Error( 'wp_store_theme_candidate_invalid', __( 'Wybrane repozytorium nie jest prawidłowym adresem GitHub.', 'wp-store' ) );
		}
		foreach ( self::theme_candidates( $stylesheet, $theme_data ) as $candidate ) {
			if ( isset( $candidate['source_id'], $candidate['full'] ) && $candidate['source_id'] === $source_id && 0 === strcasecmp( $candidate['full'], $repo_full_name ) ) {
				return $candidate;
			}
		}
		// The administrator may explicitly select a different theme repository when
		// discovery is ambiguous or has no reliable identity match. all_repos('theme')
		// contains only repositories whose current catalog metadata validated style.css
		// and the required classic/block theme structure; plugins and generic repos
		// can therefore never enter this manual override path.
		foreach ( self::all_repos( 'theme' ) as $candidate ) {
			if ( isset( $candidate['source_id'], $candidate['full'] ) && $candidate['source_id'] === $source_id && 0 === strcasecmp( $candidate['full'], $repo_full_name ) ) {
				$candidate['manual_assignment'] = true;
				return $candidate;
			}
		}
		return new WP_Error( 'wp_store_theme_candidate_invalid', __( 'Wybrane repozytorium nie jest już zweryfikowanym motywem. Odśwież katalog i spróbuj ponownie.', 'wp-store' ) );
	}

	/**
	 * Verify an installed theme against the official WordPress.org theme directory.
	 *
	 * @param string $stylesheet Installed theme stylesheet.
	 * @param bool   $refresh   Bypass the local cache and revalidate the directory record.
	 * @return array|false Canonical directory identity or false when not verified.
	 */
	public static function wordpress_org_theme_candidate( $stylesheet, $refresh = false ) {
		$stylesheet = sanitize_title( $stylesheet );
		if ( '' === $stylesheet || ! function_exists( 'themes_api' ) ) {
			return false;
		}
		$key    = 'wps_wporg_theme_' . md5( $stylesheet );
		$cached = get_transient( $key );
		if ( ! $refresh ) {
			if ( is_array( $cached ) && isset( $cached['slug'] ) ) {
				return $cached;
			}
			$updates = get_site_transient( 'update_themes' );
			if ( is_object( $updates ) ) {
				$directory_entry = false;
				if ( isset( $updates->response ) && is_array( $updates->response ) && isset( $updates->response[ $stylesheet ] ) ) {
					$directory_entry = $updates->response[ $stylesheet ];
				} elseif ( isset( $updates->no_update ) && is_array( $updates->no_update ) && isset( $updates->no_update[ $stylesheet ] ) ) {
					$directory_entry = $updates->no_update[ $stylesheet ];
				}
				if ( false !== $directory_entry ) {
					$candidate = array(
						'source_id'      => 'wordpress.org',
						'repo_full_name' => 'wordpress.org/' . $stylesheet,
						'full'           => 'wordpress.org/' . $stylesheet,
						'repo'           => $stylesheet,
						'slug'           => $stylesheet,
						'label'          => 'WordPress.org',
					);
					set_transient( $key, $candidate, 12 * HOUR_IN_SECONDS );
					return $candidate;
				}
			}
			return false;
		}
		$result = themes_api(
			'theme_information',
			array(
				'slug'   => $stylesheet,
				'fields' => array(
					'sections'     => false,
					'ratings'      => false,
					'downloaded'   => false,
					'downloadlink' => false,
					'contributors' => false,
					'tags'         => false,
				),
			)
		);
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'wp_store_wporg_theme_lookup_failed', __( 'Nie udało się zweryfikować motywu w katalogu WordPress.org. Spróbuj ponownie.', 'wp-store' ) );
		}
		if ( ! is_object( $result ) || empty( $result->slug ) || sanitize_title( $result->slug ) !== $stylesheet ) {
			return false;
		}
		$candidate = array(
			'source_id'      => 'wordpress.org',
			'repo_full_name' => 'wordpress.org/' . $stylesheet,
			'full'           => 'wordpress.org/' . $stylesheet,
			'repo'           => $stylesheet,
			'slug'           => $stylesheet,
			'label'          => isset( $result->name ) ? sanitize_text_field( $result->name ) : $stylesheet,
		);
		set_transient( $key, $candidate, 12 * HOUR_IN_SECONDS );
		return $candidate;
	}

	/**
	 * Resolve an administrator's selected repository against current plugin identity.
	 *
	 * @param string $source_id Source key submitted by the form.
	 * @param string $repo_full_name Exact owner/repository submitted by the form.
	 * @param string $plugin_file Installed plugin basename.
	 * @param array  $plugin_data Installed plugin header data.
	 * @return array|WP_Error
	 */
	public static function find_plugin_candidate( $source_id, $repo_full_name, $plugin_file, $plugin_data ) {
		$source_id      = sanitize_key( $source_id );
		$repo_full_name = self::normalize_repository_name( sanitize_text_field( $repo_full_name ) );
		if ( '' === $repo_full_name ) {
			return new WP_Error( 'wp_store_plugin_candidate_invalid', __( 'Wybrane repozytorium nie jest prawidłowym adresem GitHub.', 'wp-store' ) );
		}
		foreach ( self::plugin_candidates( $plugin_file, $plugin_data ) as $candidate ) {
			if ( $candidate['source_id'] === $source_id && 0 === strcasecmp( $candidate['full'], $repo_full_name ) ) {
				return $candidate;
			}
		}
		return new WP_Error( 'wp_store_plugin_candidate_invalid', __( 'Wybrane repozytorium nie jest już prawidłowym kandydatem dla tej wtyczki.', 'wp-store' ) );
	}
}
