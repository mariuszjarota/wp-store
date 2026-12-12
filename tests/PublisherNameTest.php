<?php
/**
 * Publisher display name tests (#49).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * A GitHub publisher is shown by its profile's full name, never only by the handle.
 */
final class WP_Store_Publisher_Name_Test extends TestCase {
	const API = 'https://api.github.com/';

	/**
	 * Reset options, transients and the GitHub double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']         = array();
		$GLOBALS['wp_store_test_transients']      = array();
		$GLOBALS['wp_store_test_transient_ttl']   = array();
		$GLOBALS['wp_store_test_github_response'] = null;
		$GLOBALS['wp_store_test_github_routes']   = array();
		$GLOBALS['wp_store_test_github_requests'] = array();
		$GLOBALS['wp_store_test_github_raw']      = array();
	}

	/**
	 * Leave no routed GitHub state behind for other tests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['wp_store_test_github_routes'] = array();
	}

	/**
	 * Build a catalog for a source whose profile answers with the given response.
	 *
	 * @param mixed $profile Response for the owner's profile.
	 * @return array Source.
	 */
	private function source_with_profile( $profile ) {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Sources::set_scope( $source['id'], 'selected' );
		WP_Store_Sources::include_repo( $source['id'], 'one' );
		$GLOBALS['wp_store_test_github_routes'][ self::API . 'repos/ExampleOrg/one' ] = array(
			'name'           => 'one',
			'html_url'       => 'https://github.com/ExampleOrg/one',
			'private'        => false,
			'default_branch' => 'main',
			'description'    => '',
			'topics'         => array(),
			'updated_at'     => '2026-01-01T00:00:00Z',
			'pushed_at'      => '2026-01-01T00:00:00Z',
		);
		$GLOBALS['wp_store_test_github_routes'][ self::API . 'users/ExampleOrg' ]     = $profile;
		WP_Store_Sources::refresh_catalogs( 0.0, true );
		return WP_Store_Sources::get( $source['id'] );
	}

	/**
	 * The full profile name is used once it has been fetched.
	 *
	 * @return void
	 */
	public function test_profile_full_name_is_used(): void {
		$source = $this->source_with_profile(
			array(
				'login' => 'ExampleOrg',
				'name'  => '  Jan Kowalski ',
			)
		);

		$this->assertSame( 'Jan Kowalski', WP_Store_Sources::publisher_name( $source ) );
	}

	/**
	 * Without a display name the login is a sensible fallback, and it is cached.
	 *
	 * @return void
	 */
	public function test_login_is_the_fallback_without_a_profile_name(): void {
		$source = $this->source_with_profile(
			array(
				'login' => 'ExampleOrg',
				'name'  => null,
			)
		);

		$this->assertSame( 'ExampleOrg', WP_Store_Sources::publisher_name( $source ) );
		$this->assertSame( 7 * DAY_IN_SECONDS, $GLOBALS['wp_store_test_transient_ttl'][ 'wps_publisher_' . md5( $source['id'] ) ] );
	}

	/**
	 * Before the first refresh, or when GitHub fails, nothing is blocked and the
	 * login is shown; the failure is not cached so the next refresh retries.
	 *
	 * @return void
	 */
	public function test_failed_lookup_falls_back_and_is_retried(): void {
		$source = $this->source_with_profile( new WP_Error( 'wp_store_github_not_found', 'nope' ) );

		$this->assertSame( 'ExampleOrg', WP_Store_Sources::publisher_name( $source ) );
		$this->assertArrayNotHasKey( 'wps_publisher_' . md5( $source['id'] ), $GLOBALS['wp_store_test_transients'] );
	}

	/**
	 * A name that is already cached is not requested again on every refresh.
	 *
	 * @return void
	 */
	public function test_cached_name_is_not_requested_again(): void {
		$source = $this->source_with_profile( array( 'name' => 'Jan Kowalski' ) );
		$calls  = count(
			array_filter(
				$GLOBALS['wp_store_test_github_requests'],
				static function ( $url ) {
					return false !== strpos( $url, '/users/ExampleOrg' );
				}
			)
		);

		WP_Store_Sources::refresh_catalogs( 0.0, true );
		$after = count(
			array_filter(
				$GLOBALS['wp_store_test_github_requests'],
				static function ( $url ) {
					return false !== strpos( $url, '/users/ExampleOrg' );
				}
			)
		);

		$this->assertSame( 1, $calls );
		$this->assertSame( $calls, $after );
		$this->assertSame( 'Jan Kowalski', WP_Store_Sources::publisher_name( $source ) );
	}
}
