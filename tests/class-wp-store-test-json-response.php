<?php
/**
 * Test double for WordPress AJAX JSON responses.
 *
 * @package WP_Store
 */

/**
 * Captured JSON response sent by a WordPress AJAX handler.
 */
final class WP_Store_Test_Json_Response extends RuntimeException {
	/**
	 * Whether the response represents success.
	 *
	 * @var bool
	 */
	public $success;

	/**
	 * Response payload.
	 *
	 * @var mixed
	 */
	public $data;

	/**
	 * HTTP status code.
	 *
	 * @var int
	 */
	public $status;

	/**
	 * Create a captured JSON response.
	 *
	 * @param bool  $success Whether the response represents success.
	 * @param mixed $data Response payload.
	 * @param int   $status HTTP status code.
	 */
	public function __construct( $success, $data, $status = 200 ) {
		parent::__construct( 'WordPress JSON response' );
		$this->success = (bool) $success;
		$this->data    = $data;
		$this->status  = (int) $status;
	}
}
