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
		set_transient( $cache_key, $repositories, 10 * MINUTE_IN_SECONDS );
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
	 * Find the highest-priority repository matching a resource slug.
	 *
	 * @param string $slug WordPress plugin or theme slug.
	 * @return array|null
	 */
	public static function preferred_repo( $slug ) {
		$slug = sanitize_title( $slug );
		foreach ( self::all_repos() as $repository ) {
			if ( sanitize_title( $repository['repo'] ) === $slug ) {
				return $repository;
			}
		}
		return null;
	}

	/**
	 * Flatten repository results across configured sources.
	 *
	 * @return array
	 */
	public static function all_repos() {
		$output = array();
		foreach ( self::all() as $id => $source ) {
			if ( empty( $source['enabled'] ) ) {
				continue;
			}
			$repositories = self::repos( $id );
			if ( is_wp_error( $repositories ) ) {
				continue;
			}
			foreach ( $repositories as $repository ) {
				$output[] = array(
					'source_id'   => $id,
					'priority'    => self::priority( $id ),
					'owner'       => $source['owner'],
					'repo'        => $repository['name'],
					'full'        => $source['owner'] . '/' . $repository['name'],
					'private'     => ! empty( $repository['private'] ),
					'description' => isset( $repository['description'] ) ? $repository['description'] : '',
					'url'         => $repository['html_url'],
					'avatar'      => isset( $repository['owner']['avatar_url'] ) ? esc_url_raw( $repository['owner']['avatar_url'] ) : '',
				);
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
