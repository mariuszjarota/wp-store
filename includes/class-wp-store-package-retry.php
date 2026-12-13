<?php
/**
 * Bounded retry runner for transient package download failures.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Retries only failures explicitly marked as temporary by the download transport.
 */
final class WP_Store_Package_Retry {
	/**
	 * Maximum number of attempts for one package download.
	 *
	 * @var int
	 */
	const MAX_ATTEMPTS = 3;

	/**
	 * Run a package operation with bounded retries.
	 *
	 * @param callable      $operation Operation receiving the 1-based attempt number.
	 * @param int           $max_attempts Requested maximum attempts.
	 * @param callable|null $delay Optional delay callback, receiving the attempt number.
	 * @return mixed|WP_Error
	 */
	public static function run( $operation, $max_attempts = self::MAX_ATTEMPTS, $delay = null ) {
		if ( ! is_callable( $operation ) ) {
			return new WP_Error( 'wp_store_retry_callback', __( 'The package download operation is invalid.', 'wp-store' ) );
		}
		$max_attempts = max( 1, min( self::MAX_ATTEMPTS, absint( $max_attempts ) ) );
		$result       = false;
		$attempts     = 0;
		for ( $attempt = 1; $attempt <= $max_attempts; $attempt++ ) {
			$attempts = $attempt;
			$result   = call_user_func( $operation, $attempt );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
			$data      = method_exists( $result, 'get_error_data' ) ? $result->get_error_data() : null;
			$retryable = is_array( $data ) && ! empty( $data['retryable'] );
			if ( ! $retryable || $attempt === $max_attempts ) {
				break;
			}
			if ( is_callable( $delay ) ) {
				call_user_func( $delay, $attempt );
			} else {
				usleep( 250000 * $attempt );
			}
		}
		if ( is_wp_error( $result ) ) {
			$data             = method_exists( $result, 'get_error_data' ) ? $result->get_error_data() : null;
			$data             = is_array( $data ) ? $data : array();
			$data['attempts'] = $attempts;
			return new WP_Error(
				$result->get_error_code(),
				sprintf(
					/* translators: 1: original error message, 2: number of attempts. */
					__( '%1$s (after %2$d attempt(s)).', 'wp-store' ),
					$result->get_error_message(),
					$attempts
				),
				$data
			);
		}
		return $result;
	}
}
