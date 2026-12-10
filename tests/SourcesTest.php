<?php
/**
 * GitHub source registry unit tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests source and repository deduplication.
 */
final class WP_Store_Sources_Test extends TestCase {
	/**
	 * Reset option state before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options'] = array();
	}

	/**
	 * Reuse the same source key for repeated public/private source registration.
	 *
	 * @return void
	 */
	public function test_owner_source_is_deduplicated() {
		$first  = WP_Store_Sources::add( 'ExampleOrg' );
		$second = WP_Store_Sources::add( 'exampleorg' );
		$this->assertSame( 'github-exampleorg', $first['id'] );
		$this->assertSame( $first['id'], $second['id'] );
		$this->assertCount( 1, WP_Store_Sources::all() );
	}

	/**
	 * Give the primary owner the default highest priority and WordPress.org last.
	 *
	 * @return void
	 */
	public function test_default_source_priorities_and_ordering() {
		$primary = WP_Store_Sources::add( 'mariuszjarota' );
		$other   = WP_Store_Sources::add( 'ExampleOrg' );
		$this->assertSame( 10, WP_Store_Sources::priority( $primary['id'] ) );
		$this->assertSame( 100, WP_Store_Sources::priority( $other['id'] ) );
		$this->assertSame( 9999, WP_Store_Sources::priority( 'wordpress.org' ) );
		$this->assertSame( $primary['id'], array_key_first( WP_Store_Sources::ordered() ) );
	}

	/**
	 * Persist administrator-selected source priorities.
	 *
	 * @return void
	 */
	public function test_source_priorities_can_be_updated() {
		$primary = WP_Store_Sources::add( 'mariuszjarota' );
		$other   = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Sources::update_priorities(
			array(
				$primary['id'] => 250,
				$other['id']   => 5,
			)
		);
		$this->assertSame( 250, WP_Store_Sources::priority( $primary['id'] ) );
		$this->assertSame( 5, WP_Store_Sources::priority( $other['id'] ) );
		$this->assertSame( $other['id'], array_key_first( WP_Store_Sources::ordered() ) );
	}


	/**
	 * Deduplicate by stable source key, owner/repository and resource type.
	 *
	 * @return void
	 */
	public function test_repository_mapping_is_deduplicated_per_type() {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$plugin = WP_Store_Sources::add_repo( $source['id'], 'ExampleOrg/PrivateRepo', 'plugin' );
		$again  = WP_Store_Sources::add_repo( $source['id'], 'exampleorg/privaterepo', 'plugin' );
		$theme  = WP_Store_Sources::add_repo( $source['id'], 'ExampleOrg/PrivateRepo', 'theme' );
		$this->assertSame( $plugin['key'], $again['key'] );
		$this->assertNotSame( $plugin['key'], $theme['key'] );
		$this->assertCount( 2, WP_Store_Sources::get( $source['id'] )['repos'] );
	}
}
