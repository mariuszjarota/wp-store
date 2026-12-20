/**
 * Minimal WP_Admin_Bar test double.
 */
class WP_Store_Test_Admin_Bar {
	/** @var array<int,array<string,mixed>> Added admin-bar nodes. */
	public $added = array();

	/**
	 * Retrieve a test node.
	 *
	 * @param string $id Node ID.
	 * @return object|null
	 */
	public function get_node( $id ) {
		return isset( $GLOBALS['wp_store_test_admin_bar_nodes'][ $id ] ) ? $GLOBALS['wp_store_test_admin_bar_nodes'][ $id ] : null;
	}

	/**
	 * Add or replace a test node.
	 *
	 * @param array $args Node arguments.
	 * @return void
	 */
	public function add_node( $args ) {
		$this->added[] = $args;
		$existing = $this->get_node( $args['id'] );
		$GLOBALS['wp_store_test_admin_bar_nodes'][ $args['id'] ] = (object) array_merge(
			$existing ? (array) $existing : array(),
			$args
		);
	}
}
