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
		unset( $url, $source );
		return $GLOBALS['wp_store_test_github_response'];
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
		unset( $url, $source, $args );
		$response = $GLOBALS['wp_store_test_github_response'];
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
	 * @param bool   $force Force revalidation.
	 * @return array|WP_Error
	 */
	public static function release( $source, $full_name, $force = false ) {
		unset( $source, $full_name, $force );
		$GLOBALS['wp_store_test_release_calls'] = ( isset( $GLOBALS['wp_store_test_release_calls'] ) ? $GLOBALS['wp_store_test_release_calls'] : 0 ) + 1;
		return $GLOBALS['wp_store_test_release'];
	}

	/**
	 * Return the version of the configured release.
	 *
	 * @param array  $source Source.
	 * @param string $full_name Repository.
	 * @return string
	 */
	public static function latest_version( $source, $full_name ) {
		$release = self::release( $source, $full_name );
		return is_wp_error( $release ) ? '' : ltrim( $release['tag_name'], 'vV' );
	}

	/**
	 * Sources are never rate limited in tests.
	 *
	 * @param array $source Source.
	 * @return int
	 */
	public static function limited_until( $source ) {
		unset( $source );
		return 0;
	}

	/**
	 * No quota is known in tests.
	 *
	 * @param array $source Source.
	 * @return null
	 */
	public static function quota( $source ) {
		unset( $source );
		return null;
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
