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
	/**
	 * Stored error code.
	 *
	 * @var string
	 */
	private $code;

	/**
	 * Construct the test error.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @return void
	 */
	public function __construct( $code = '', $message = '' ) {
		unset( $message );
		$this->code = $code;
	}

	/**
	 * Return the error code.
	 *
	 * @return string
	 */
	public function get_error_code() {
		return $this->code;
	}
}
