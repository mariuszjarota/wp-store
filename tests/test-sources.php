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
