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
	 * @param mixed  $data    Error data.
	 * @return void
	 */
	/**
	 * Stored error code.
	 *
	 * @var string
	 */
	private $code;

	/**
	 * Stored error messages.
	 *
	 * @var string[]
	 */
	private $messages = array();

	/**
	 * Stored error data.
	 *
	 * @var mixed
	 */
	private $data;

	/**
	 * Construct the test error.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Error data.
	 * @return void
	 */
	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code = $code;
		$this->data = $data;
		if ( '' !== $message ) {
			$this->messages[] = $message;
		}
	}

	/**
	 * Return the stored error message.
	 *
	 * @return string
	 */
	public function get_error_message() {
		return isset( $this->messages[0] ) ? $this->messages[0] : '';
	}

	/**
	 * Return the stored error data.
	 *
	 * @return mixed
	 */
	public function get_error_data() {
		return $this->data;
	}

	/**
	 * Add a further message, as WordPress upgraders do for each failed step.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @return void
	 */
	public function add( $code, $message ) {
		$this->code       = '' === $this->code ? $code : $this->code;
		$this->messages[] = $message;
	}

	/**
	 * Whether the error holds any code or message.
	 *
	 * @return bool
	 */
	public function has_errors() {
		return '' !== $this->code || array() !== $this->messages;
	}

	/**
	 * Return every stored message.
	 *
	 * @return string[]
	 */
	public function get_error_messages() {
		return $this->messages;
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
