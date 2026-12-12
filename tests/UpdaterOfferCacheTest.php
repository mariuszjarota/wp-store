<?php
/**
 * Bulk-update regression tests: one repository can ship several resources.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * A cached update offer belongs to one mapping, not to its repository.
 */
final class WP_Store_Updater_Offer_Cache_Test extends TestCase {
	/**
	 * Reset options, transients and the GitHub double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']       = array();
		$GLOBALS['wp_store_test_transients']    = array();
		$GLOBALS['wp_store_test_release_calls'] = 0;
		$GLOBALS['wp_store_test_release']       = array(
			'tag_name' => 'v2.0.0',
			'html_url' => 'https://github.com/mariuszjarota/wp-store/releases/tag/v2.0.0',
			'assets'   => array(
				array(
					'name'                 => 'alpha-2.0.0.zip',
					'browser_download_url' => 'https://github.com/mariuszjarota/wp-store/releases/download/v2.0.0/alpha-2.0.0.zip',
				),
			),
		);
	}

	/**
	 * Fetch an offer through the private method the update flow uses.
	 *
	 * @param array $mapping     Resource mapping.
	 * @param bool  $network     Whether GitHub may be contacted.
	 * @param bool  $force       Ignore the cached offer.
	 * @return array|false
	 */
	private function offer( array $mapping, $network, $force = false ) {
		$method = new ReflectionMethod( 'WP_Store_Updater', 'offer' );
		$method->setAccessible( true );
		return $method->invoke( null, $mapping, $network, $force );
	}

	/**
	 * Two plugins from one repository must not share one cached offer.
	 *
	 * Update All runs every row one after another in one page load. The second
	 * resource of a repository used to be served the first one's cached package,
	 * so its update installed the wrong ZIP and failed.
	 *
	 * @return void
	 */
	public function test_a_second_resource_of_the_same_repository_does_not_reuse_the_first_offer() {
		$alpha = array(
			'source_id'      => '__self',
			'repo_full_name' => 'mariuszjarota/wp-store',
			'type'           => 'plugin',
			'slug'           => 'alpha',
		);
		$beta  = array(
			'source_id'      => '__self',
			'repo_full_name' => 'mariuszjarota/wp-store',
			'type'           => 'plugin',
			'slug'           => 'beta',
		);

		$first = $this->offer( $alpha, true, true );
		$this->assertIsArray( $first );
		$this->assertSame( 'https://github.com/mariuszjarota/wp-store/releases/download/v2.0.0/alpha-2.0.0.zip', $first['package'] );

		$this->assertFalse(
			$this->offer( $beta, false ),
			'beta must not be offered alpha\'s cached package: nothing has been fetched for beta yet'
		);
	}

	/**
	 * The same mapping still reuses its own cached offer.
	 *
	 * @return void
	 */
	public function test_a_mapping_still_reuses_its_own_cached_offer() {
		$alpha = array(
			'source_id'      => '__self',
			'repo_full_name' => 'mariuszjarota/wp-store',
			'type'           => 'plugin',
			'slug'           => 'alpha',
		);

		$this->offer( $alpha, true, true );
		$calls_before = $GLOBALS['wp_store_test_release_calls'];
		$cached       = $this->offer( $alpha, true );

		$this->assertIsArray( $cached );
		$this->assertSame( $calls_before, $GLOBALS['wp_store_test_release_calls'], 'a fresh cached offer must not call GitHub again' );
	}
}
