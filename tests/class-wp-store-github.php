<?php
/**
 * GitHub API test double for updater tests.
 *
 * @package WP_Store
 */

/**
 * Deterministic GitHub release provider for unit tests.
 */
class WP_Store_GitHub {
	/**
	 * Return a configured API response for source registry tests.
	 *
	 * @param string $url API URL.
	 * @param array  $source Source.
	 * @return array|WP_Error
	 */
	public static function get( $url, $source ) {
		unset( $source );
		$GLOBALS['wp_store_test_github_requests'][] = $url;
		if ( ! empty( $GLOBALS['wp_store_test_github_routes'] ) ) {
			// Routed mode: an exact URL map; anything unlisted is not accessible.
			return array_key_exists( $url, $GLOBALS['wp_store_test_github_routes'] )
				? $GLOBALS['wp_store_test_github_routes'][ $url ]
				: new WP_Error( 'wp_store_github_not_found', 'not found' );
		}
		return $GLOBALS['wp_store_test_github_response'];
	}

	/**
	 * Read a file of a public repository from a configured map (path => contents).
	 *
	 * @param string $full_name Owner/repository.
	 * @param string $branch    Branch.
	 * @param string $path      File path.
	 * @param bool   $head_only Only test for existence.
	 * @return string|bool|null
	 */
	public static function raw( $full_name, $branch, $path, $head_only = false ) {
		unset( $branch );
		$files = isset( $GLOBALS['wp_store_test_github_raw'] ) ? $GLOBALS['wp_store_test_github_raw'] : array();
		$key   = $full_name . '/' . $path;
		if ( ! isset( $files[ $key ] ) ) {
			return null;
		}
		return $head_only ? true : $files[ $key ];
	}

	/**
	 * Conditional-request variant of get().
	 *
	 * @param string $url API URL.
	 * @param array  $source Source.
	 * @param array  $args Options.
	 * @return array|WP_Error
	 */
	public static function request( $url, $source, $args = array() ) {
		unset( $args );
		$response = self::get( $url, $source );
		return is_wp_error( $response ) ? $response : array(
			'status' => 200,
			'etag'   => '"etag"',
			'body'   => $response,
		);
	}

	/**
	 * Return the configured test release and count the call.
	 *
	 * @param array  $source Source.
	 * @param string $full_name Repository.
	 * @param bool   $force  Force revalidation.
	 * @param bool   $light  Version-only lookup.
	 * @param bool   $strict Do not return stale data after a verification error.
	 * @return array|WP_Error
	 */
	public static function release( $source, $full_name, $force = false, $light = false, $strict = false ) {
		unset( $full_name, $light );
		$GLOBALS['wp_store_test_release_token']  = isset( $source['token'] ) ? (string) $source['token'] : '';
		$GLOBALS['wp_store_test_release_calls']  = ( isset( $GLOBALS['wp_store_test_release_calls'] ) ? $GLOBALS['wp_store_test_release_calls'] : 0 ) + 1;
		$GLOBALS['wp_store_test_release_force']  = (bool) $force;
		$GLOBALS['wp_store_test_release_strict'] = (bool) $strict;
		if ( ! $force && ! empty( $GLOBALS['wp_store_test_no_release_until'] ) && time() < $GLOBALS['wp_store_test_no_release_until'] ) {
			return new WP_Error( 'wp_store_github_not_found', 'No release is cached yet.' );
		}
		return $GLOBALS['wp_store_test_release'];
	}

	/**
	 * Return the version of the configured release.
	 *
	 * @param array  $source Source.
	 * @param string $full_name Repository.
	 * @param bool   $force Force revalidation.
	 * @return string
	 */
	public static function latest_version( $source, $full_name, $force = false ) {
		$GLOBALS['wp_store_test_latest_version_force'] = (bool) $force;
		$release                                       = self::release( $source, $full_name );
		return is_wp_error( $release ) ? '' : ltrim( $release['tag_name'], 'vV' );
	}

	/**
	 * Capture validated package downloads without making network requests.
	 *
	 * @param string $url Package URL.
	 * @param array  $source GitHub source.
	 * @param string $type Resource type.
	 * @param string $slug Resource slug.
	 * @param string $expected_plugin_file Expected plugin entry file.
	 * @return string|WP_Error
	 */
	public static function download( $url, $source, $type = '', $slug = '', $expected_plugin_file = '' ) {
		$GLOBALS['wp_store_test_downloads'][] = array(
			'url'                  => $url,
			'source'               => $source,
			'type'                 => $type,
			'slug'                 => $slug,
			'expected_plugin_file' => $expected_plugin_file,
		);
		return isset( $GLOBALS['wp_store_test_download_result'] ) ? $GLOBALS['wp_store_test_download_result'] : '/tmp/wp-store-test-package.zip';
	}

	/**
	 * Sources are never rate limited in tests.
	 *
	 * @param array $source Source.
	 * @return int
	 */
	public static function limited_until( $source ) {
		$id = isset( $source['id'] ) ? (string) $source['id'] : '';
		return isset( $GLOBALS['wp_store_test_limited_sources'][ $id ] ) ? (int) $GLOBALS['wp_store_test_limited_sources'][ $id ] : 0;
	}

	/**
	 * No quota is known in tests unless one is configured for the source.
	 *
	 * @param array $source Source.
	 * @return array|null
	 */
	public static function quota( $source ) {
		$id = isset( $source['id'] ) ? (string) $source['id'] : '';
		return isset( $GLOBALS['wp_store_test_quota'][ $id ] ) ? $GLOBALS['wp_store_test_quota'][ $id ] : null;
	}

	/**
	 * Return a deterministic test package URL.
	 *
	 * @param array  $source Source.
	 * @param string $full_name Repository.
	 * @param string $tag Release tag.
	 * @return string
	 */
	public static function package( $source, $full_name, $tag = '' ) {
		unset( $source );
		return 'https://api.github.com/repos/' . $full_name . '/zipball/' . $tag;
	}
}
