<?php
/**
 * Non-interactive upgrader skin test double.
 *
 * @package WP_Store
 */

/**
 * Non-interactive upgrader skin double.
 */
class Automatic_Upgrader_Skin {
	/**
	 * Return collected errors.
	 *
	 * @return WP_Error
	 */
	public function get_errors() {
		return new WP_Error();
	}
}
