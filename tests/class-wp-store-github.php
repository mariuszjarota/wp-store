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
	 * Return the configured test release.
	 *
	 * @param array  $source Source.
	 * @param string $full_name Repository.
	 * @return array
	 */
	public static function release( $source, $full_name ) {
		unset( $source, $full_name );
		return $GLOBALS['wp_store_test_release'];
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
