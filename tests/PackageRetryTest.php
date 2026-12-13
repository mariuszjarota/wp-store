<?php
/**
 * Bounded package retry tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Covers retry limits and permanent failure handling.
 */
final class WP_Store_Package_Retry_Test extends TestCase {
	/**
	 * Retry transient errors and stop immediately after a successful operation.
	 *
	 * @return void
	 */
	public function test_retry_runner_stops_after_success_within_the_attempt_limit() {
		$attempts = 0;
		$delays   = array();
		$result   = WP_Store_Package_Retry::run(
			static function ( $attempt ) use ( &$attempts ) {
				++$attempts;
				if ( 3 > $attempt ) {
					return new WP_Error( 'temporary', 'Temporary package failure.', array( 'retryable' => true ) );
				}
				return '/tmp/wp-store-package.zip';
			},
			3,
			static function ( $attempt ) use ( &$delays ) {
				$delays[] = $attempt;
			}
		);

		$this->assertSame( '/tmp/wp-store-package.zip', $result );
		$this->assertSame( 3, $attempts );
		$this->assertSame( array( 1, 2 ), $delays );
	}

	/**
	 * Stop after the hard maximum even if the caller requests more attempts.
	 *
	 * @return void
	 */
	public function test_retry_runner_never_exceeds_three_attempts() {
		$attempts = 0;
		$result   = WP_Store_Package_Retry::run(
			static function () use ( &$attempts ) {
				++$attempts;
				return new WP_Error( 'temporary', 'Package is not ready.', array( 'retryable' => true ) );
			},
			10,
			static function () {}
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 3, $attempts );
		$this->assertSame( 3, $result->get_error_data()['attempts'] );
		$this->assertStringContainsString( 'after 3 attempt(s)', $result->get_error_message() );
	}

	/**
	 * Permanent failures are not retried.
	 *
	 * @return void
	 */
	public function test_retry_runner_does_not_retry_permanent_errors() {
		$attempts = 0;
		$result   = WP_Store_Package_Retry::run(
			static function () use ( &$attempts ) {
				++$attempts;
				return new WP_Error( 'rate_limited', 'Wait before retrying.', array( 'retryable' => false ) );
			},
			3,
			static function () {}
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 1, $attempts );
	}
}
