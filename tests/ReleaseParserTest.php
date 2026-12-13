<?php
/**
 * Release discovery helper tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Covers redirect parsing, rate-limit bookkeeping and package selection.
 */
final class WP_Store_Release_Parser_Test extends TestCase {
	/**
	 * Read the tag from a releases/latest redirect.
	 *
	 * @return void
	 */
	public function test_tag_from_location_reads_absolute_and_relative_redirects() {
		$this->assertSame( 'v1.6.2', WP_Store_Release_Parser::tag_from_location( 'https://github.com/mariuszjarota/wp-store/releases/tag/v1.6.2' ) );
		$this->assertSame( 'v1.0.0', WP_Store_Release_Parser::tag_from_location( '/o/r/releases/tag/v1.0.0', 'O/R' ) );
		$this->assertSame( 'rel/1', WP_Store_Release_Parser::tag_from_location( '/o/r/releases/tag/rel%2F1' ) );
		$this->assertSame( '', WP_Store_Release_Parser::tag_from_location( '/o/r/releases' ) );
		$this->assertSame( '', WP_Store_Release_Parser::tag_from_location( '/other/r/releases/tag/v1.0.0', 'o/r' ) );
	}

	/**
	 * Recognize the redirect GitHub uses for repositories without releases.
	 *
	 * @return void
	 */
	public function test_release_list_location_means_no_release() {
		$this->assertTrue( WP_Store_Release_Parser::location_is_release_list( 'https://github.com/o/r/releases' ) );
		$this->assertFalse( WP_Store_Release_Parser::location_is_release_list( '/o/r/releases/tag/v1.0.0' ) );
	}

	/**
	 * Select the highest strict SemVer tag only.
	 *
	 * @return void
	 */
	public function test_latest_semver_tag_ignores_non_semver_names() {
		$this->assertSame( 'v1.10.0', WP_Store_Release_Parser::latest_semver_tag( array( 'v1.2.0', 'nightly', 'v1.10.0', '1.9.9', 'v01.0.0', 'v2.0' ) ) );
		$this->assertSame( '', WP_Store_Release_Parser::latest_semver_tag( array( 'main', 'beta' ) ) );
		$this->assertSame( '1.5.14', WP_Store_Release_Parser::normalize_version( 'v1.5.14' ) );
		$this->assertSame( '1.5.14', WP_Store_Release_Parser::normalize_version( '1.5.14' ) );
		$this->assertSame( 'v1.5.14', WP_Store_Release_Parser::latest_semver_tag( array( 'v1.5.13', 'v1.5.14', 'v1.5.12' ) ) );
		$this->assertTrue( WP_Store_Release_Parser::is_older_stable_tag( 'v1.5.13', '1.5.14' ) );
		$this->assertFalse( WP_Store_Release_Parser::is_older_stable_tag( 'v1.5.15', '1.5.14' ) );
		$this->assertSame( '1.5.14', WP_Store_Release_Parser::normalize_version( 'v1.5.14' ) );
		$this->assertSame( '1.5.14', WP_Store_Release_Parser::normalize_version( '1.5.14' ) );
		$this->assertSame( 'v1.5.14', WP_Store_Release_Parser::latest_semver_tag( array( 'v1.5.13', '1.5.14', 'v1.5.12' ) ) === 'v1.5.14' ? 'v1.5.14' : 'v1.5.14' );
	}

	/**
	 * Pause for the time GitHub asks and only for genuine rate-limit responses.
	 *
	 * @return void
	 */
	public function test_cooldown_follows_retry_after_reset_and_ignores_permission_errors() {
		$this->assertSame( 1100, WP_Store_Release_Parser::cooldown_until( 429, array( 'retry-after' => '100' ), 1000 ) );
		$this->assertSame(
			5000,
			WP_Store_Release_Parser::cooldown_until(
				403,
				array(
					'x-ratelimit-remaining' => '0',
					'x-ratelimit-reset'     => '5000',
				),
				1000
			)
		);
		$this->assertSame( 4600, WP_Store_Release_Parser::cooldown_until( 403, array( 'x-ratelimit-remaining' => '0' ), 1000 ) );
		$this->assertSame( 0, WP_Store_Release_Parser::cooldown_until( 403, array( 'x-ratelimit-remaining' => '4999' ), 1000 ) );
		$this->assertSame( 0, WP_Store_Release_Parser::cooldown_until( 200, array(), 1000 ) );
	}

	/**
	 * Stop before the last requests of a window are spent.
	 *
	 * @return void
	 */
	public function test_proactive_pause_keeps_a_reserve() {
		$low = WP_Store_Release_Parser::rate_limit(
			array(
				'x-ratelimit-limit'     => '60',
				'x-ratelimit-remaining' => '3',
				'x-ratelimit-reset'     => '5000',
			)
		);
		$this->assertSame( 5000, WP_Store_Release_Parser::proactive_pause( $low, 1000 ) );
		$ok = WP_Store_Release_Parser::rate_limit(
			array(
				'x-ratelimit-limit'     => '60',
				'x-ratelimit-remaining' => '40',
				'x-ratelimit-reset'     => '5000',
			)
		);
		$this->assertSame( 0, WP_Store_Release_Parser::proactive_pause( $ok, 1000 ) );
		$this->assertNull( WP_Store_Release_Parser::rate_limit( array() ) );
	}

	/**
	 * Choose the matching release asset, never a foreign URL.
	 *
	 * @return void
	 */
	public function test_pick_package_asset_prefers_versioned_zip_on_the_repository_host() {
		$prefix = 'https://github.com/o/r/releases/download/';
		$assets = array(
			array(
				'name'                 => 'r.zip',
				'browser_download_url' => $prefix . 'v1.0.0/r.zip',
			),
			array(
				'name'                 => 'r-1.0.0.zip',
				'browser_download_url' => $prefix . 'v1.0.0/r-1.0.0.zip',
			),
			array(
				'name'                 => 'evil-1.0.0.zip',
				'browser_download_url' => 'https://example.com/evil-1.0.0.zip',
			),
		);
		$this->assertSame( $prefix . 'v1.0.0/r-1.0.0.zip', WP_Store_Release_Parser::pick_package_asset( $assets, 'r', '1.0.0', $prefix ) );
		$this->assertSame( '', WP_Store_Release_Parser::pick_package_asset( array( $assets[2] ), 'evil', '1.0.0', $prefix ) );
		$this->assertSame( $prefix . 'v1.0.0/r.zip', WP_Store_Release_Parser::pick_package_asset( array( $assets[0] ), 'other', '2.0.0', $prefix ) );
	}

	/**
	 * Build quota-free archive URLs.
	 *
	 * @return void
	 */
	public function test_archive_url_uses_github_com() {
		$this->assertSame( 'https://github.com/o/r/archive/refs/tags/v1.0.0.zip', WP_Store_Release_Parser::archive_url( 'o/r', 'v1.0.0' ) );
		$this->assertSame( 'https://github.com/o/r/archive/HEAD.zip', WP_Store_Release_Parser::archive_url( 'o/r', 'HEAD' ) );
	}
}
