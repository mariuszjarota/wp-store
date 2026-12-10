<?php
/**
 * Minimal WP_Error test double.
 *
 * @package WP_Store
 */

/**
 * Represents a WordPress error in isolated unit tests.
 */
class WP_Error {
	/**
	 * Construct the test error.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @return void
	 */
	public function __construct( $code = '', $message = '' ) {
		unset( $code, $message );
	}
}
