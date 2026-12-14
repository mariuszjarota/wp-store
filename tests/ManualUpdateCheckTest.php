<?php
/**
 * Manual GitHub update-check regression tests (#92).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Manual checks must force verification and distinguish failures from no updates.
 */
final class WP_Store_Manual_Update_Check_Test extends TestCase {
	/**
	 * Reset all state used by the updater.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']          = array();
		$GLOBALS['wp_store_test_plugins']          = array();
		$GLOBALS['wp_store_test_transients']       = array();
		$GLOBALS['wp_store_test_site_transients']  = array();
		$GLOBALS['wp_store_test_release_calls']    = 0;
		$GLOBALS['wp_store_test_release_force']    = false;
		$GLOBALS['wp_store_test_release_strict']   = false;
		$GLOBALS['wp_store_test_no_release_until'] = 0;
		$GLOBALS['wp_store_test_limited_sources']  = array();
		$GLOBALS['wp_store_test_release']          = array(
			'tag_name' => 'v2.0.0',
			'html_url' => 'https://github.com/ExampleOrg/sample/releases/tag/v2.0.0',
		);
		$GLOBALS['wp_store_test_user_id']          = 1;
		$GLOBALS['wp_store_test_uuid']             = 0;
		$_POST                                     = array();
	}

	/**
	 * Do not leak test fixtures into other test classes.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['wp_store_test_limited_sources']  = array();
		$GLOBALS['wp_store_test_no_release_until'] = 0;
		$GLOBALS['wp_store_test_release_token']    = '';
	}

	/**
	 * Register one installed GitHub plugin mapping.
	 *
	 * @return array Source.
	 */
	private function install_mapping() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Manifest::put(
			array(
				'source_id'      => $source['id'],
				'repo_full_name' => 'ExampleOrg/sample',
				'type'           => 'plugin',
				'slug'           => 'sample',
				'plugin_file'    => 'sample/sample.php',
				'version'        => '1.0.0',
			)
		);
		return $source;
	}

	/**
	 * A forced manual pass bypasses offer freshness and detects a newly published release.
	 *
	 * @return void
	 */
	public function test_forced_check_bypasses_cached_offer_and_detects_new_release() {
		$source    = $this->install_mapping();
		$cache_key = 'wps_update_offer_' . md5( $source['id'] . '|exampleorg/sample|sample|plugin' );
		set_transient(
			$cache_key,
			array(
				'version'    => '1.5.0',
				'tag'        => 'v1.5.0',
				'source_id'  => $source['id'],
				'repository' => 'ExampleOrg/sample',
				'package'    => 'https://api.github.com/repos/ExampleOrg/sample/zipball/v1.5.0',
			),
			5 * MINUTE_IN_SECONDS
		);

		$result = WP_Store_Updater::refresh_all( true, 0 );

		$this->assertTrue( $result['complete'] );
		$this->assertSame( 1, $result['available'] );
		$this->assertGreaterThanOrEqual( 1, $result['checked'] );
		$this->assertSame( array(), $result['errors'] );
		$this->assertTrue( $GLOBALS['wp_store_test_release_force'] );
		$this->assertTrue( $GLOBALS['wp_store_test_release_strict'] );
		$this->assertGreaterThan( 0, get_option( 'wp_store_last_check', 0 ) );
		$this->assertSame( 'success', get_option( 'wp_store_last_check_result' ) );
	}

	/**
	 * A forced manual check bypasses the cached no-release cooldown.
	 *
	 * @return void
	 */
	public function test_forced_check_bypasses_no_release_cooldown() {
		$this->install_mapping();
		$GLOBALS['wp_store_test_no_release_until'] = time() + 300;

		$result = WP_Store_Updater::refresh_all( true, 0 );

		$this->assertTrue( $result['complete'] );
		$this->assertSame( 1, $result['available'] );
		$this->assertSame( array(), $result['errors'] );
		$this->assertTrue( $GLOBALS['wp_store_test_release_force'] );
	}

	/**
	 * An API failure is not converted into a successful empty update result.
	 *
	 * @return void
	 */
	public function test_source_error_is_reported_without_using_a_stale_offer_or_advancing_last_success() {
		$source = $this->install_mapping();
		update_option( 'wp_store_last_check', 123, false );
		$GLOBALS['wp_store_test_release'] = new WP_Error( 'wp_store_github_rate_limit', 'Sensitive response details must not be exposed.' );
		$cache_key                        = 'wps_update_offer_' . md5( $source['id'] . '|exampleorg/sample|sample|plugin' );
		set_transient(
			$cache_key . '_stale',
			array(
				'version'    => '1.5.0',
				'tag'        => 'v1.5.0',
				'source_id'  => $source['id'],
				'repository' => 'ExampleOrg/sample',
				'package'    => 'https://api.github.com/repos/ExampleOrg/sample/zipball/v1.5.0',
			),
			DAY_IN_SECONDS
		);

		$result = WP_Store_Updater::refresh_all( true, 0 );

		$this->assertTrue( $result['complete'] );
		$this->assertNotEmpty( $result['errors'] );
		$this->assertSame( 'wp_store_github_rate_limit', $result['errors'][0]['code'] );
		$this->assertTrue( $result['limited'], 'an API rate-limit response must set the limited state' );
		$this->assertSame( 123, get_option( 'wp_store_last_check' ) );
		$this->assertSame( 'failed', get_option( 'wp_store_last_check_result' ) );
		$this->assertGreaterThan( 0, get_option( 'wp_store_last_check_attempt', 0 ) );
		$this->assertArrayNotHasKey( 'message', $result['errors'][0] );

		$mapping = WP_Store_Manifest::all()['plugin:sample'];
		$method  = new ReflectionMethod( WP_Store_Updater::class, 'offer' );
		$method->setAccessible( true );
		$error = null;
		$args  = array( $mapping, true, true, &$error, false );
		$this->assertIsArray( $method->invokeArgs( null, $args ), 'Normal runtime checks retain the last-known-good offer.' );
		$error = null;
		$args  = array( $mapping, true, true, &$error, true );
		$this->assertFalse( $method->invokeArgs( null, $args ), 'A manual check must not treat the stale offer as verified.' );
		$this->assertSame( 'wp_store_github_rate_limit', $error['code'] );
	}

	/**
	 * A time-budget cutoff is explicitly incomplete and preserves the successful timestamp.
	 *
	 * @return void
	 */
	public function test_budget_exhaustion_is_incomplete_not_up_to_date() {
		$this->install_mapping();
		update_option( 'wp_store_last_check', 456, false );

		$result = WP_Store_Updater::refresh_all( true, 0.000000001 );

		$this->assertFalse( $result['complete'] );
		$this->assertSame( 'wp_store_check_timeout', $result['errors'][0]['code'] );
		$this->assertSame( 456, get_option( 'wp_store_last_check' ) );
		$this->assertSame( 'incomplete', get_option( 'wp_store_last_check_result' ) );
	}

	/**
	 * Background cache refreshes must not overwrite the last manual-check result.
	 *
	 * @return void
	 */
	public function test_background_refresh_does_not_change_manual_check_timestamp_or_result() {
		$this->install_mapping();
		update_option( 'wp_store_last_check', 789, false );
		update_option( 'wp_store_last_check_result', 'failed', false );

		WP_Store_Updater::refresh_all( false, 0 );

		$this->assertSame( 789, get_option( 'wp_store_last_check' ) );
		$this->assertSame( 'failed', get_option( 'wp_store_last_check_result' ) );
	}

	/**
	 * Manual checks can resume after each bounded source batch without marking
	 * an incomplete scan as successful.
	 *
	 * @return void
	 */
	public function test_manual_check_batches_resume_and_only_finish_after_all_sources() {
		$this->install_mapping();
		update_option( 'wp_store_last_check', 321, false );

		$first = WP_Store_Updater::refresh_all( true, 6.0, 0, 1 );

		$this->assertFalse( $first['complete'] );
		$this->assertSame( 1, $first['next_offset'] );
		$this->assertSame( 2, $first['total'] );
		$this->assertSame( 321, get_option( 'wp_store_last_check' ) );
		$this->assertArrayNotHasKey( 'wp_store_last_check_result', $GLOBALS['wp_store_test_options'] );

		$second = WP_Store_Updater::refresh_all( true, 6.0, $first['next_offset'], 1 );

		$this->assertTrue( $second['complete'] );
		$this->assertSame( 2, $second['next_offset'] );
		$this->assertSame( 2, $second['total'] );
		$this->assertSame( 321, get_option( 'wp_store_last_check' ), 'Batch processing must leave final success recording to the job coordinator.' );
	}

	/**
	 * A configured private-source credential reaches the GitHub layer only in encrypted form.
	 *
	 * @return void
	 */
	public function test_forced_check_keeps_private_source_credentials_out_of_plaintext() {
		$source = $this->install_mapping();
		$token  = 'private-test-token-value';
		$this->assertTrue( WP_Store_Sources::set_token( $source['id'], $token ) );

		$result = WP_Store_Updater::refresh_all( true, 0 );

		$this->assertTrue( $result['complete'] );
		$this->assertSame( array(), $result['errors'] );
		$this->assertNotSame( $token, $GLOBALS['wp_store_test_release_token'] );
		$this->assertNotEmpty( $GLOBALS['wp_store_test_release_token'] );
	}

	/**
	 * A source under rate limit is reported as skipped instead of being counted as checked.
	 *
	 * @return void
	 */
	public function test_rate_limited_source_is_not_counted_as_verified() {
		$source = $this->install_mapping();
		$GLOBALS['wp_store_test_limited_sources'][ $source['id'] ] = time() + 300;

		$result = WP_Store_Updater::refresh_all( true, 0 );

		$this->assertTrue( $result['limited'] );
		$this->assertNotEmpty( $result['errors'] );
		$this->assertSame( 'wp_store_github_rate_limited', $result['errors'][0]['code'] );
		$this->assertSame( 123, get_option( 'wp_store_last_check', 123 ) );
	}
}
