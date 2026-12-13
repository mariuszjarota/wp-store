<?php
/**
 * AJAX coordinator regression tests for manual update checks (#116).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Ensure the resumable manual-check protocol is idempotent and reports partial results.
 */
final class WP_Store_Manual_Update_Check_Coordinator_Test extends TestCase {
	/**
	 * Previously configured database global.
	 *
	 * @var mixed
	 */
	private $previous_wpdb;

	/**
	 * Reset coordinator state between tests.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->previous_wpdb                            = isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null;
		$GLOBALS['wp_store_test_options']               = array();
		$GLOBALS['wp_store_test_transients']            = array();
		$GLOBALS['wp_store_test_filters']               = array();
		$GLOBALS['wp_store_test_user_id']               = 1;
		$GLOBALS['wp_store_test_uuid']                  = 0;
		$GLOBALS['wp_store_test_option_updates']        = array();
		$GLOBALS['wp_store_test_update_data_exception'] = false;
		$GLOBALS['wpdb']                                = new class() {
			/**
			 * Test options table name.
			 *
			 * @var string
			 */
			public $options = 'wp_options';

			/**
			 * Optional callback invoked before a conditional delete.
			 *
			 * @var callable|null
			 */
			public $before_delete = null;

			/**
			 * Optional callback invoked before a conditional update.
			 *
			 * @var callable|null
			 */
			public $before_update = null;

			/**
			 * Conditionally delete an option row in the test store.
			 *
			 * @param string $table Database table.
			 * @param array  $where Where conditions.
			 * @param array  $format Value formats.
			 * @return int|false Number of deleted rows.
			 */
			public function delete( $table, $where, $format = null ) {
				unset( $format );
				if ( is_callable( $this->before_delete ) ) {
					$callback            = $this->before_delete;
					$this->before_delete = null;
					call_user_func( $callback );
				}
				if ( 'wp_options' !== $table || ! isset( $where['option_name'], $where['option_value'] ) ) {
					return false;
				}
				$option_name = $where['option_name'];
				if ( ! array_key_exists( $option_name, $GLOBALS['wp_store_test_options'] ) ) {
					return 0;
				}
				$current_value = $GLOBALS['wp_store_test_options'][ $option_name ];
				$stored_value  = is_array( $current_value ) || is_object( $current_value ) ? serialize( $current_value ) : $current_value;
				if ( $stored_value !== $where['option_value'] ) {
					return 0;
				}
				unset( $GLOBALS['wp_store_test_options'][ $option_name ] );
				return 1;
			}

			/**
			 * Conditionally update an option row in the test store.
			 *
			 * @param string $table Database table.
			 * @param array  $data Replacement values.
			 * @param array  $where Where conditions.
			 * @param array  $format Value formats.
			 * @param array  $where_format Where value formats.
			 * @return int|false Number of updated rows.
			 */
			public function update( $table, $data, $where, $format = null, $where_format = null ) {
				unset( $format, $where_format );
				if ( is_callable( $this->before_update ) ) {
					$callback            = $this->before_update;
					$this->before_update = null;
					call_user_func( $callback );
				}
				if ( 'wp_options' !== $table || ! isset( $where['option_name'], $where['option_value'], $data['option_value'] ) ) {
					return false;
				}
				$option_name = $where['option_name'];
				if ( ! array_key_exists( $option_name, $GLOBALS['wp_store_test_options'] ) ) {
					return 0;
				}
				$current_value = $GLOBALS['wp_store_test_options'][ $option_name ];
				$stored_value  = is_array( $current_value ) || is_object( $current_value ) ? serialize( $current_value ) : $current_value;
				if ( $stored_value !== $where['option_value'] ) {
					return 0;
				}
				$new_value = $data['option_value'];
				if ( is_string( $new_value ) ) {
					$decoded = @unserialize( $new_value, array( 'allowed_classes' => false ) );
					if ( false !== $decoded || 'b:0;' === $new_value ) {
						$new_value = $decoded;
					}
				}
				$GLOBALS['wp_store_test_options'][ $option_name ] = $new_value;
				return 1;
			}
		};
		$_POST = array();
	}

	/**
	 * Restore the database global after this test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ( null === $this->previous_wpdb ) {
			unset( $GLOBALS['wpdb'] );
		} else {
			$GLOBALS['wpdb'] = $this->previous_wpdb;
		}
	}

	/**
	 * Invoke an AJAX handler and capture its JSON response.
	 *
	 * @param callable $callback Handler.
	 * @return WP_Store_Test_Json_Response
	 */
	private function capture_response( $callback ) {
		try {
			$callback();
		} catch ( WP_Store_Test_Json_Response $response ) {
			return $response;
		}
		$this->fail( 'The AJAX handler did not send a JSON response.' );
	}

	/**
	 * A retry after an ambiguous response reattaches to the existing job before cooldown.
	 *
	 * @return void
	 */
	public function test_start_reconnects_to_active_job_before_cooldown(): void {
		$job = array(
			'id'      => 'job-123',
			'user_id' => 1,
			'created' => time(),
			'updated' => time(),
			'stage'   => 'themes',
			'offset'  => 2,
		);
		add_option( 'wp_store_manual_check_job', $job, '', false );
		set_transient( 'wps_manual_check', time(), 60 );

		$response = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_ajax' ) );

		$this->assertTrue( $response->success );
		$this->assertSame( 'job-123', $response->data['job_id'] );
		$this->assertSame( 'themes', $response->data['stage'] );
		$this->assertSame( $job, get_option( 'wp_store_manual_check_job' ) );
	}

	/**
	 * Starting a new check reserves the job record atomically and is safe to retry.
	 *
	 * @return void
	 */
	public function test_start_uses_one_atomic_job_option_and_reuses_it(): void {
		$first = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_ajax' ) );
		$this->assertTrue( $first->success );
		$job_id = $first->data['job_id'];
		$job    = get_option( 'wp_store_manual_check_job' );

		$this->assertSame( $job_id, $job['id'] );
		$this->assertSame( 1, $job['user_id'] );
		$this->assertSame( 'github', $job['stage'] );
		$this->assertFalse( get_option( 'wp_store_manual_check_lock', false ) );

		$retry = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_ajax' ) );
		$this->assertTrue( $retry->success );
		$this->assertSame( $job_id, $retry->data['job_id'] );
	}

	/**
	 * A stale job and its matching step/legacy locks are recovered before a new check starts.
	 *
	 * @return void
	 */
	public function test_start_recovers_stale_job_and_records_incomplete_attempt(): void {
		$stale_job = array(
			'id'      => 'job-stale',
			'user_id' => 1,
			'created' => time() - 181,
			'updated' => time() - 181,
			'stage'   => 'github',
		);
		add_option( 'wp_store_manual_check_job', $stale_job, '', false );
		add_option(
			'wp_store_manual_check_step_lock',
			array(
				'job_id'  => 'job-stale',
				'token'   => 'stale-token',
				'created' => time() - 181,
			),
			'',
			false
		);
		add_option( 'wp_store_manual_check_lock', 'job-stale', '', false );
		update_option( 'wp_store_last_check', 12345 );

		$response = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_ajax' ) );
		$new_job  = get_option( 'wp_store_manual_check_job' );

		$this->assertTrue( $response->success );
		$this->assertNotSame( 'job-stale', $response->data['job_id'] );
		$this->assertSame( $response->data['job_id'], $new_job['id'] );
		$this->assertFalse( get_option( 'wp_store_manual_check_step_lock', false ) );
		$this->assertFalse( get_option( 'wp_store_manual_check_lock', false ) );
		$this->assertSame( 'incomplete', get_option( 'wp_store_last_check_result' ) );
		$this->assertGreaterThan( 0, get_option( 'wp_store_last_check_attempt' ) );
		$this->assertSame( 12345, get_option( 'wp_store_last_check' ) );
	}

	/**
	 * A stale cleanup race must not delete a newer job inserted after the initial read.
	 *
	 * @return void
	 */
	public function test_stale_recovery_does_not_delete_a_replaced_job(): void {
		$stale_job = array(
			'id'      => 'job-stale',
			'user_id' => 1,
			'created' => time() - 181,
			'updated' => time() - 181,
			'stage'   => 'github',
		);
		$new_job   = array(
			'id'      => 'job-new',
			'user_id' => 1,
			'created' => time(),
			'updated' => time(),
			'stage'   => 'plugins',
		);
		add_option( 'wp_store_manual_check_job', $stale_job, '', false );
		$GLOBALS['wpdb']->before_delete = static function () use ( $new_job ) {
			$GLOBALS['wp_store_test_options']['wp_store_manual_check_job'] = $new_job;
		};

		$response = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_ajax' ) );

		$this->assertTrue( $response->success );
		$this->assertSame( 'job-new', $response->data['job_id'] );
		$this->assertSame( $new_job, get_option( 'wp_store_manual_check_job' ) );
		$this->assertFalse( get_option( 'wp_store_last_check_attempt', false ) );
		$this->assertFalse( get_option( 'wp_store_last_check_result', false ) );
	}

	/**
	 * Partial source failures are terminal JSON success, not an HTTP gateway error.
	 *
	 * @return void
	 */
	public function test_partial_final_result_is_json_success_and_preserves_last_success(): void {
		$job_id = 'job-partial';
		add_option(
			'wp_store_manual_check_job',
			array(
				'id'        => $job_id,
				'user_id'   => 1,
				'created'   => time(),
				'updated'   => time(),
				'stage'     => 'finalize',
				'offset'    => 3,
				'checked'   => 2,
				'available' => 1,
				'total'     => 3,
				'limited'   => true,
				'errors'    => array(
					array(
						'repository' => 'ExampleOrg/private',
						'code'       => 'wp_store_github_rate_limit',
					),
				),
			),
			'',
			false
		);
		add_option(
			'wp_store_manual_check_step_lock',
			array(
				'job_id'  => $job_id,
				'token'   => 'old-token',
				'created' => time() - 181,
			),
			'',
			false
		);
		update_option( 'wp_store_last_check', 12345 );
		$_POST['job_id'] = $job_id;

		$response = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_step_ajax' ) );

		$this->assertTrue( $response->success );
		$this->assertSame( 200, $response->status );
		$this->assertTrue( $response->data['done'] );
		$this->assertSame( 'partial', $response->data['status'] );
		$this->assertSame( 12345, get_option( 'wp_store_last_check' ) );
		$this->assertContains( array( 'wp_store_last_check_result', 'partial' ), $GLOBALS['wp_store_test_option_updates'] );
		$this->assertSame( 'partial', $GLOBALS['wp_store_test_options']['wp_store_last_check_result'] ?? null );
		$this->assertSame( 'partial', get_option( 'wp_store_last_check_result' ) );
		$this->assertGreaterThan( 0, get_option( 'wp_store_last_check_attempt' ) );
		$this->assertFalse( get_option( 'wp_store_manual_check_job', false ) );
		$this->assertStringContainsString( 'ExampleOrg/private', $response->data['message'] );
	}

	/**
	 * A successful final result advances the last-successful-check timestamp and clears the job.
	 *
	 * @return void
	 */
	public function test_successful_final_result_records_success_and_clears_job(): void {
		$job_id = 'job-success';
		add_option(
			'wp_store_manual_check_job',
			array(
				'id'        => $job_id,
				'user_id'   => 1,
				'created'   => time(),
				'updated'   => time(),
				'stage'     => 'finalize',
				'offset'    => 1,
				'checked'   => 1,
				'available' => 0,
				'total'     => 1,
				'limited'   => false,
				'errors'    => array(),
			),
			'',
			false
		);
		update_option( 'wp_store_last_check', 12345 );
		$_POST['job_id'] = $job_id;

		$response = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_step_ajax' ) );

		$this->assertTrue( $response->success );
		$this->assertSame( 200, $response->status );
		$this->assertTrue( $response->data['done'] );
		$this->assertSame( 'success', $response->data['status'] );
		$this->assertSame( 'success', get_option( 'wp_store_last_check_result' ) );
		$this->assertGreaterThan( 12345, get_option( 'wp_store_last_check' ) );
		$this->assertFalse( get_option( 'wp_store_manual_check_job', false ) );
		$this->assertFalse( get_option( 'wp_store_manual_check_step_lock', false ) );
	}

	/**
	 * A failed finalization records a failed attempt without changing the last successful timestamp.
	 *
	 * @return void
	 */
	public function test_failed_finalization_records_failure_and_preserves_last_success(): void {
		$job_id = 'job-failed';
		add_option(
			'wp_store_manual_check_job',
			array(
				'id'        => $job_id,
				'user_id'   => 1,
				'created'   => time(),
				'updated'   => time(),
				'stage'     => 'finalize',
				'offset'    => 1,
				'checked'   => 1,
				'available' => 0,
				'total'     => 1,
				'limited'   => false,
				'errors'    => array(),
			),
			'',
			false
		);
		update_option( 'wp_store_last_check', 12345 );
		$GLOBALS['wp_store_test_update_data_exception'] = true;
		$_POST['job_id']                                = $job_id;

		$response = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_step_ajax' ) );

		$this->assertFalse( $response->success );
		$this->assertSame( 500, $response->status );
		$this->assertSame( 'wp_store_check_stage_failed', $response->data['code'] );
		$this->assertSame( 'failed', get_option( 'wp_store_last_check_result' ) );
		$this->assertGreaterThan( 0, get_option( 'wp_store_last_check_attempt' ) );
		$this->assertSame( 12345, get_option( 'wp_store_last_check' ) );
		$this->assertFalse( get_option( 'wp_store_manual_check_job', false ) );
		$this->assertFalse( get_option( 'wp_store_manual_check_step_lock', false ) );
	}

	/**
	 * A stale worker cannot overwrite a job replaced while it was processing a step.
	 *
	 * @return void
	 */
	public function test_step_checkpoint_does_not_overwrite_a_replaced_job(): void {
		$job_id  = 'job-running';
		$job     = array(
			'id'      => $job_id,
			'user_id' => 1,
			'created' => time(),
			'updated' => time(),
			'stage'   => 'plugins',
		);
		$new_job = array(
			'id'      => 'job-replacement',
			'user_id' => 1,
			'created' => time(),
			'updated' => time(),
			'stage'   => 'github',
		);
		add_option( 'wp_store_manual_check_job', $job, '', false );
		$_POST['job_id']                = $job_id;
		$GLOBALS['wpdb']->before_update = static function () use ( $new_job ) {
			$GLOBALS['wp_store_test_options']['wp_store_manual_check_job'] = $new_job;
		};

		$response = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_step_ajax' ) );

		$this->assertFalse( $response->success );
		$this->assertSame( 409, $response->status );
		$this->assertSame( 'wp_store_check_step_lock_lost', $response->data['code'] );
		$this->assertSame( $new_job, get_option( 'wp_store_manual_check_job' ) );
		$this->assertFalse( get_option( 'wp_store_manual_check_step_lock', false ) );
	}

	/**
	 * A completed native plugin step atomically persists the next stage and releases its lease.
	 *
	 * @return void
	 */
	public function test_step_checkpoint_persists_next_stage_with_compare_and_swap(): void {
		$job_id = 'job-progress';
		$job    = array(
			'id'        => $job_id,
			'user_id'   => 1,
			'created'   => time() - 1,
			'updated'   => time() - 1,
			'stage'     => 'plugins',
			'offset'    => 1,
			'checked'   => 1,
			'available' => 0,
			'total'     => 1,
			'limited'   => false,
			'errors'    => array(),
		);
		add_option( 'wp_store_manual_check_job', $job, '', false );
		$_POST['job_id'] = $job_id;

		$response   = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_step_ajax' ) );
		$stored_job = get_option( 'wp_store_manual_check_job' );

		$this->assertTrue( $response->success );
		$this->assertSame( 200, $response->status );
		$this->assertSame( 'themes', $response->data['stage'] );
		$this->assertSame( 'themes', $stored_job['stage'] );
		$this->assertSame( $job_id, $stored_job['id'] );
		$this->assertGreaterThanOrEqual( $job['updated'], $stored_job['updated'] );
		$this->assertFalse( get_option( 'wp_store_manual_check_step_lock', false ) );
	}

	/**
	 * A live step lease prevents a second request from running the same job concurrently.
	 *
	 * @return void
	 */
	public function test_active_step_lease_rejects_duplicate_step_requests(): void {
		$job_id = 'job-active';
		$job    = array(
			'id'      => $job_id,
			'user_id' => 1,
			'created' => time(),
			'updated' => time(),
			'stage'   => 'finalize',
		);
		$lock   = array(
			'job_id'  => $job_id,
			'token'   => 'active-token',
			'created' => time(),
		);
		add_option( 'wp_store_manual_check_job', $job, '', false );
		add_option( 'wp_store_manual_check_step_lock', $lock, '', false );
		$_POST['job_id'] = $job_id;

		$response = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_step_ajax' ) );

		$this->assertFalse( $response->success );
		$this->assertSame( 409, $response->status );
		$this->assertSame( 'wp_store_check_step_in_progress', $response->data['code'] );
		$this->assertSame( $lock, get_option( 'wp_store_manual_check_step_lock' ) );
	}

	/**
	 * An option record belonging to another user cannot be resumed or changed.
	 *
	 * @return void
	 */
	public function test_start_does_not_disclose_another_users_job(): void {
		add_option(
			'wp_store_manual_check_job',
			array(
				'id'      => 'private-job',
				'user_id' => 99,
				'created' => time(),
				'updated' => time(),
				'stage'   => 'github',
			),
			'',
			false
		);

		$response = $this->capture_response( array( 'WP_Store_Admin', 'check_updates_ajax' ) );

		$this->assertFalse( $response->success );
		$this->assertSame( 409, $response->status );
		$this->assertSame( 'private-job', get_option( 'wp_store_manual_check_job' )['id'] );
	}
}
