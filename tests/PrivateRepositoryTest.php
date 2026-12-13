<?php
/**
 * Private GitHub repository discovery tests (#40).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * A private repository is understood from standard WordPress headers alone.
 */
final class WP_Store_Private_Repository_Test extends TestCase {
	const API = 'https://api.github.com/repos/ExampleOrg/';

	/**
	 * Reset options, transients and the GitHub double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']         = array();
		$GLOBALS['wp_store_test_transients']      = array();
		$GLOBALS['wp_store_test_transient_ttl']   = array();
		$GLOBALS['wp_store_test_github_response'] = null;
		$GLOBALS['wp_store_test_github_routes']   = array();
		$GLOBALS['wp_store_test_github_requests'] = array();
		$GLOBALS['wp_store_test_github_raw']      = array();
		$GLOBALS['wp_store_test_release']         = array(
			'tag_name' => 'v1.2.0',
			'html_url' => 'https://github.com/ExampleOrg/x/releases/tag/v1.2.0',
		);
	}

	/**
	 * Leave no routed GitHub state behind for other tests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['wp_store_test_github_routes'] = array();
	}

	/**
	 * A raw GitHub repository record.
	 *
	 * @param string $name    Repository name.
	 * @param bool   $private Whether it is private.
	 * @return array
	 */
	private function repo( $name, $private = true ) {
		return array(
			'name'           => $name,
			'html_url'       => 'https://github.com/ExampleOrg/' . $name,
			'private'        => $private,
			'default_branch' => 'main',
			'description'    => '',
			'topics'         => array(),
			'updated_at'     => '2026-01-01T00:00:00Z',
			'pushed_at'      => '2026-01-01T00:00:00Z',
		);
	}

	/**
	 * A contents API directory listing.
	 *
	 * @param array $entries Name => file|dir.
	 * @return array
	 */
	private function listing( array $entries ) {
		$list = array();
		foreach ( $entries as $name => $type ) {
			$list[] = array(
				'name' => $name,
				'type' => $type,
			);
		}
		return $list;
	}

	/**
	 * A contents API file response.
	 *
	 * @param string $text File contents.
	 * @return array
	 */
	private function file( $text ) {
		return array(
			'content'  => base64_encode( $text ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test fixture mimics the GitHub API.
			'encoding' => 'base64',
			'sha'      => sha1( 'blob ' . strlen( $text ) . "\0" . $text ),
		);
	}

	/**
	 * Create a source limited to the given repositories, with GitHub routes.
	 *
	 * @param array $repos Repository name => route map (relative to the repository URL).
	 * @return array Source.
	 */
	private function source_with( array $repos ) {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Sources::set_scope( $source['id'], 'selected' );
		foreach ( $repos as $name => $routes ) {
			WP_Store_Sources::include_repo( $source['id'], $name );
			$GLOBALS['wp_store_test_github_routes'][ self::API . $name ] = $routes['repo'];
			foreach ( $routes['routes'] as $suffix => $response ) {
				$GLOBALS['wp_store_test_github_routes'][ self::API . $name . $suffix ] = $response;
			}
		}
		return WP_Store_Sources::get( $source['id'] );
	}

	/**
	 * Build the catalog and return its items keyed by repository.
	 *
	 * @param array $source Source.
	 * @return array
	 */
	private function catalog( array $source ) {
		WP_Store_Sources::refresh_catalogs( 0.0, true );
		$items  = array();
		$stored = isset( $GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] ) ? $GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] : array();
		foreach ( $stored as $item ) {
			$items[ $item['repo'] ] = $item;
		}
		return $items;
	}

	/**
	 * The repository star count is carried into the catalog, where the featured picks use it.
	 * Records cached before the field existed must still load, with zero stars.
	 *
	 * @return void
	 */
	public function test_star_count_flows_into_the_catalog_item() {
		$header                   = "<?php\n/**\n * Plugin Name: Starred App\n * Version: 1.0.0\n */\n";
		$repo                     = $this->repo( 'starred' );
		$repo['stargazers_count'] = 245;
		$plain                    = $this->repo( 'plain' );
		$routes                   = array(
			'/contents?ref=main'         => $this->listing( array( 'app.php' => 'file' ) ),
			'/contents/app.php?ref=main' => $this->file( $header ),
		);
		$source                   = $this->source_with(
			array(
				'starred' => array(
					'repo'   => $repo,
					'routes' => $routes,
				),
				'plain'   => array(
					'repo'   => $plain,
					'routes' => $routes,
				),
			)
		);

		$items = $this->catalog( $source );

		$this->assertSame( 245, $items['starred']['stars'] );
		$this->assertSame( 0, $items['plain']['stars'], 'a repository without a star count is treated as zero' );
	}

	/**
	 * Standard plugin headers are enough: no manifest, and the main file is found
	 * even though it is not named after the repository.
	 *
	 * @return void
	 */
	public function test_private_plugin_is_discovered_from_headers_without_a_manifest() {
		$header = "<?php\n/**\n * Plugin Name: Biuro App\n * Description: Leads and offers.\n * Author: Dobry Elektryk\n * Version: 1.4.0\n * Requires at least: 6.5\n * Requires PHP: 7.4\n */\n";
		$source = $this->source_with(
			array(
				'de-biuro' => array(
					'repo'   => $this->repo( 'de-biuro' ),
					'routes' => array(
						'/contents?ref=main'               => $this->listing(
							array(
								'biuro-app.php' => 'file',
								'index.php'     => 'file',
								'assets'        => 'dir',
							)
						),
						'/contents/assets?ref=main'        => $this->listing( array( 'icon.svg' => 'file' ) ),
						'/contents/biuro-app.php?ref=main' => $this->file( $header ),
					),
				),
			)
		);

		$items = $this->catalog( $source );

		$this->assertArrayHasKey( 'de-biuro', $items );
		$item = $items['de-biuro'];
		$this->assertSame( 'plugin', $item['type'] );
		$this->assertTrue( $item['private'] );
		$this->assertSame( 'Biuro App', $item['label'] );
		$this->assertSame( 'Dobry Elektryk', $item['author'] );
		$this->assertSame( '6.5', $item['requires'] );
		$this->assertSame( 'Leads and offers.', $item['description'] );
		$this->assertSame( '1.2.0', $item['version'], 'the version still comes from the GitHub release' );
		foreach ( $GLOBALS['wp_store_test_github_requests'] as $url ) {
			$this->assertStringNotContainsString( 'wp-store.json', $url, 'a manifest must never be required' );
		}
	}

	/**
	 * A private theme is recognised from style.css and uses screenshot.png as image.
	 *
	 * @return void
	 */
	public function test_private_theme_uses_style_header_and_screenshot() {
		$style  = "/*\nTheme Name: De Motyw\nAuthor: Mariusz\nVersion: 2.0.0\nRequires at least: 6.4\n*/\n";
		$source = $this->source_with(
			array(
				'de-motyw' => array(
					'repo'   => $this->repo( 'de-motyw' ),
					'routes' => array(
						'/contents?ref=main'           => $this->listing(
							array(
								'style.css'      => 'file',
								'index.php'      => 'file',
								'screenshot.png' => 'file',
							)
						),
						'/contents/style.css?ref=main' => $this->file( $style ),
						'/contents/index.php?ref=main' => $this->file( "<?php\n// Theme entry point.\n" ),
						'/contents/screenshot.png?ref=main' => $this->file( 'PNGDATA' ),
					),
				),
			)
		);

		$item = $this->catalog( $source )['de-motyw'];

		$this->assertSame( 'theme', $item['type'] );
		$this->assertSame( 'De Motyw', $item['label'] );
		$this->assertSame( 'screenshot.png', $item['image_asset'] );
	}

	/**
	 * The icon of a private repository is served by the authenticated endpoint;
	 * the URL carries identifiers only and never a token.
	 *
	 * @return void
	 */
	public function test_private_icon_uses_the_proxy_url_without_secrets() {
		$source = $this->source_with(
			array(
				'de-cennik' => array(
					'repo'   => $this->repo( 'de-cennik' ),
					'routes' => array(
						'/contents?ref=main'               => $this->listing(
							array(
								'de-cennik.php' => 'file',
								'assets'        => 'dir',
							)
						),
						'/contents/assets?ref=main'        => $this->listing( array( 'icon.png' => 'file' ) ),
						'/contents/assets/icon.png?ref=main' => $this->file( 'PNGDATA' ),
						'/contents/de-cennik.php?ref=main' => $this->file( "<?php\n/* Plugin Name: Cennik */\n" ),
					),
				),
			)
		);
		$this->catalog( $source );

		$items = WP_Store_Sources::all_repos( 'plugin' );

		$this->assertCount( 1, $items );
		$this->assertStringStartsWith( 'https://example.test/wp-admin/admin-ajax.php?action=wp_store_asset', $items[0]['image'] );
		$this->assertStringContainsString( 'repo=de-cennik', $items[0]['image'] );
		$this->assertStringNotContainsString( 'raw.githubusercontent.com', $items[0]['image'] );
		$this->assertStringNotContainsString( 'token', strtolower( $items[0]['image'] ) );
		$this->assertStringContainsString( 'v=', $items[0]['image'], 'private asset URLs must identify the exact blob revision' );
	}

	/**
	 * Losing access to one repository must not hide the others, and the reason
	 * must say which permission to grant.
	 *
	 * @return void
	 */
	public function test_an_inaccessible_repository_does_not_block_the_others() {
		$source = $this->source_with(
			array(
				'de-ok'     => array(
					'repo'   => $this->repo( 'de-ok' ),
					'routes' => array(
						'/contents?ref=main'           => $this->listing( array( 'de-ok.php' => 'file' ) ),
						'/contents/de-ok.php?ref=main' => $this->file( "<?php\n/* Plugin Name: OK */\n" ),
					),
				),
				'de-denied' => array(
					'repo'   => $this->repo( 'de-denied' ),
					'routes' => array(
						'/contents?ref=main' => new WP_Error( 'wp_store_github_forbidden', 'denied' ),
					),
				),
			)
		);

		$items       = $this->catalog( $source );
		$diagnostics = WP_Store_Sources::diagnostics( $source['id'] );

		$this->assertArrayHasKey( 'de-ok', $items );
		$this->assertSame( 'OK', $items['de-ok']['label'] );
		$this->assertArrayNotHasKey( 'de-denied', $items, 'a repository that cannot be validated must not remain an install offer' );
		$this->assertArrayHasKey( 'de-denied', $diagnostics );
		$this->assertStringContainsString( 'Contents: read', $diagnostics['de-denied'] );
		$this->assertArrayNotHasKey( 'de-ok', $diagnostics );
	}

	/**
	 * A missing token permission is reported for a repository GitHub hides (404).
	 *
	 * @return void
	 */
	public function test_hidden_repository_contents_are_explained() {
		$source = $this->source_with(
			array(
				'de-hidden' => array(
					'repo'   => $this->repo( 'de-hidden' ),
					'routes' => array(),
				),
			)
		);

		$this->catalog( $source );
		$diagnostics = WP_Store_Sources::diagnostics( $source['id'] );

		$this->assertStringContainsString( 'Metadata: read and Contents: read', $diagnostics['de-hidden'] );
	}

	/**
	 * Fixing the token takes effect on the next sync because failed inspections
	 * are not cached as usable repository metadata.
	 *
	 * @return void
	 */
	public function test_failed_inspection_is_retried_and_the_warning_clears() {
		$source = $this->source_with(
			array(
				'de-fix' => array(
					'repo'   => $this->repo( 'de-fix' ),
					'routes' => array(
						'/contents?ref=main' => new WP_Error( 'wp_store_github_forbidden', 'denied' ),
					),
				),
			)
		);
		$this->catalog( $source );
		$key = 'wps_repo_meta_' . md5( 'exampleorg/de-fix' );
		$this->assertArrayNotHasKey( $key, $GLOBALS['wp_store_test_transients'], 'failed inspections must not cache stale metadata' );
		$this->assertNotEmpty( WP_Store_Sources::diagnostics( $source['id'] ) );

		// The administrator grants Contents: read; the short cache expires.
		unset( $GLOBALS['wp_store_test_transients'][ $key ] );
		$GLOBALS['wp_store_test_github_routes'][ self::API . 'de-fix/contents?ref=main' ]            = $this->listing( array( 'de-fix.php' => 'file' ) );
		$GLOBALS['wp_store_test_github_routes'][ self::API . 'de-fix/contents/de-fix.php?ref=main' ] = $this->file( "<?php\n/* Plugin Name: Fixed */\n" );

		$items = $this->catalog( $source );

		$this->assertSame( 'Fixed', $items['de-fix']['label'] );
		$this->assertSame( array(), WP_Store_Sources::diagnostics( $source['id'] ) );
		$this->assertSame( 30 * DAY_IN_SECONDS, $GLOBALS['wp_store_test_transient_ttl'][ $key ] );
	}

	/**
	 * Public repositories keep working as before: raw files, direct image URL.
	 *
	 * @return void
	 */
	public function test_public_repository_regression() {
		$GLOBALS['wp_store_test_github_raw'] = array(
			'ExampleOrg/pub-plugin/pub-plugin.php'  => "<?php\n/* Plugin Name: Public Plugin\n * Author: Someone */\n",
			'ExampleOrg/pub-plugin/assets/icon.svg' => '<svg/>',
		);
		$source                              = $this->source_with(
			array(
				'pub-plugin' => array(
					'repo'   => $this->repo( 'pub-plugin', false ),
					'routes' => array(),
				),
			)
		);

		$icon_content = '<svg/>';
		$icon_sha     = sha1( 'blob ' . strlen( $icon_content ) . "\0" . $icon_content );
		$GLOBALS['wp_store_test_github_routes'][ self::API . 'pub-plugin/contents/assets/icon.svg?ref=main' ] = $this->file( $icon_content );
		$item = $this->catalog( $source )['pub-plugin'];

		$this->assertSame( 'plugin', $item['type'] );
		$this->assertSame( 'Public Plugin', $item['label'] );
		$this->assertSame( 'Someone', $item['author'] );
		$this->assertSame( 'https://raw.githubusercontent.com/ExampleOrg/pub-plugin/main/assets/icon.svg?v=' . $icon_sha, $item['image'] );
		$this->assertSame( $icon_sha, $item['image_revision'] );
		$this->assertSame( '', $item['image_asset'] );
		$this->assertSame( array(), WP_Store_Sources::diagnostics( $source['id'] ) );
	}

	/**
	 * Header parsing follows WordPress' rules.
	 *
	 * @return void
	 */
	public function test_header_parser_reads_standard_fields() {
		$headers = WP_Store_Sources::parse_headers( "<?php\n/**\n * Plugin Name: My Plugin\n * Plugin URI: https://example.com\n * Author: Jane Doe\n * Author URI: https://jane.example\n * Version: 3.1.4\n * Requires at least: 6.5\n * Requires PHP: 8.0 */\n" );

		$this->assertSame( 'My Plugin', $headers['name'] );
		$this->assertSame( 'Jane Doe', $headers['author'], 'Author URI must not be mistaken for Author' );
		$this->assertSame( '3.1.4', $headers['version'] );
		$this->assertSame( '6.5', $headers['requires'] );
		$this->assertSame( '8.0', $headers['requires_php'] );
		$this->assertArrayNotHasKey( 'description', $headers );
		$this->assertSame( array(), WP_Store_Sources::parse_headers( 'no headers here' ) );
		$this->assertSame( 'Skin', WP_Store_Sources::parse_headers( "/*\nTheme Name: Skin\n*/", 'theme' )['name'] );
	}

	/**
	 * Only plain image paths may be requested through the proxy.
	 *
	 * @return void
	 */
	public function test_asset_paths_are_restricted_to_images() {
		foreach ( array( 'assets/icon.svg', 'assets/icon-256x256.png', 'screenshot.jpg', 'assets/img/logo.webp' ) as $path ) {
			$this->assertTrue( WP_Store_Sources::is_asset_path( $path ), $path );
		}
		foreach ( array( '../wp-config.php', 'assets/../secret.png', 'wp-store.json', 'assets/icon.php', '/etc/passwd', 'a/b/c/d.png', 'assets/icon.png%00.php', '' ) as $path ) {
			$this->assertFalse( WP_Store_Sources::is_asset_path( $path ), $path );
		}
		$this->assertFalse( WP_Store_Sources::is_asset_path( null ) );
	}

	/**
	 * The proxy serves images of listed repositories and nothing else.
	 *
	 * @return void
	 */
	public function test_asset_proxy_serves_only_known_repositories_and_images() {
		$source = $this->source_with(
			array(
				'de-img' => array(
					'repo'   => $this->repo( 'de-img' ),
					'routes' => array(
						'/contents/assets/icon.png?ref=main' => $this->file( 'PNGDATA' ),
					),
				),
			)
		);
		WP_Store_Sources::repos( $source['id'], true );

		$asset = WP_Store_Sources::asset( $source['id'], 'de-img', 'assets/icon.png' );
		$this->assertIsArray( $asset );
		$this->assertSame( 'image/png', $asset['mime'] );
		$this->assertSame( 'PNGDATA', $asset['data'] );

		$this->assertInstanceOf( 'WP_Error', WP_Store_Sources::asset( $source['id'], 'other-repo', 'assets/icon.png' ), 'a repository outside the source' );
		$this->assertInstanceOf( 'WP_Error', WP_Store_Sources::asset( $source['id'], 'de-img', 'wp-config.php' ), 'not an image path' );
		$this->assertInstanceOf( 'WP_Error', WP_Store_Sources::asset( $source['id'], '../de-img', 'assets/icon.png' ), 'a traversal in the repository name' );
		$this->assertInstanceOf( 'WP_Error', WP_Store_Sources::asset( 'missing', 'de-img', 'assets/icon.png' ), 'an unknown source' );
	}

	/**
	 * A second request is answered from the cache without calling GitHub again.
	 *
	 * @return void
	 */
	public function test_asset_proxy_caches_images() {
		$source = $this->source_with(
			array(
				'de-img' => array(
					'repo'   => $this->repo( 'de-img' ),
					'routes' => array(
						'/contents/assets/icon.png?ref=main' => $this->file( 'PNGDATA' ),
					),
				),
			)
		);
		WP_Store_Sources::repos( $source['id'], true );
		WP_Store_Sources::asset( $source['id'], 'de-img', 'assets/icon.png' );
		$calls = count( $GLOBALS['wp_store_test_github_requests'] );

		$again = WP_Store_Sources::asset( $source['id'], 'de-img', 'assets/icon.png' );

		$this->assertSame( 'PNGDATA', $again['data'] );
		$this->assertSame( $calls, count( $GLOBALS['wp_store_test_github_requests'] ) );
	}

	/**
	 * An image that cannot be read reports a clear error instead of empty output.
	 *
	 * @return void
	 */
	public function test_asset_proxy_reports_missing_images() {
		$source = $this->source_with(
			array(
				'de-img' => array(
					'repo'   => $this->repo( 'de-img' ),
					'routes' => array(),
				),
			)
		);
		WP_Store_Sources::repos( $source['id'], true );

		$this->assertInstanceOf( 'WP_Error', WP_Store_Sources::asset( $source['id'], 'de-img', 'assets/icon.png' ) );
	}
	/**
	 * Revisioned private images read the exact Git blob and use revision-scoped caching.
	 *
	 * @return void
	 */
	public function test_revisioned_private_asset_reads_and_caches_the_exact_blob() {
		$content  = 'PNG-REVISION-ONE';
		$revision = sha1( 'blob ' . strlen( $content ) . "\0" . $content );
		$source   = $this->source_with(
			array(
				'de-img' => array(
					'repo'   => $this->repo( 'de-img' ),
					'routes' => array(),
				),
			)
		);
		WP_Store_Sources::repos( $source['id'], true );
		set_transient(
			'wps_catalog_' . md5( $source['id'] ),
			array(
				array(
					'repo'           => 'de-img',
					'full'           => 'ExampleOrg/de-img',
					'image_asset'    => 'assets/icon.png',
					'image_revision' => $revision,
				),
			),
			DAY_IN_SECONDS
		);
		$GLOBALS['wp_store_test_github_routes'][ self::API . 'de-img/git/blobs/' . $revision ] = $this->file( $content );

		$asset = WP_Store_Sources::asset( $source['id'], 'de-img', 'assets/icon.png', $revision );
		$this->assertIsArray( $asset );
		$this->assertSame( $content, $asset['data'] );
		$calls = count( $GLOBALS['wp_store_test_github_requests'] );

		$again = WP_Store_Sources::asset( $source['id'], 'de-img', 'assets/icon.png', $revision );
		$this->assertSame( $content, $again['data'] );
		$this->assertSame( $calls, count( $GLOBALS['wp_store_test_github_requests'] ) );

		$new_content  = 'PNG-REVISION-TWO';
		$new_revision = sha1( 'blob ' . strlen( $new_content ) . "\0" . $new_content );
		set_transient(
			'wps_catalog_' . md5( $source['id'] ),
			array(
				array(
					'repo'           => 'de-img',
					'full'           => 'ExampleOrg/de-img',
					'image_asset'    => 'assets/icon.png',
					'image_revision' => $new_revision,
				),
			),
			DAY_IN_SECONDS
		);
		$GLOBALS['wp_store_test_github_routes'][ self::API . 'de-img/git/blobs/' . $new_revision ] = $this->file( $new_content );
		$updated = WP_Store_Sources::asset( $source['id'], 'de-img', 'assets/icon.png', $new_revision );
		$this->assertSame( $new_content, $updated['data'], 'a changed blob must never reuse the previous revision cache' );

		$this->assertInstanceOf(
			'WP_Error',
			WP_Store_Sources::asset( $source['id'], 'de-img', 'assets/icon.png', str_repeat( 'a', 40 ) ),
			'A revision that is not the selected icon must not be served.'
		);
	}

	/**
	 * A changed repository push produces a new icon revision; an unchanged push reuses metadata.
	 *
	 * @return void
	 */
	public function test_public_icon_revision_changes_only_when_the_repository_changes() {
		$repo                                = $this->repo( 'pub-icon', false );
		$GLOBALS['wp_store_test_github_raw'] = array(
			'ExampleOrg/pub-icon/pub-icon.php'    => "<?php\n/* Plugin Name: Public Icon */\n",
			'ExampleOrg/pub-icon/assets/icon.svg' => '<svg>one</svg>',
		);
		$GLOBALS['wp_store_test_github_routes'][ self::API . 'pub-icon/contents/assets/icon.svg?ref=main' ] = $this->file( '<svg>one</svg>' );
		$source = $this->source_with(
			array(
				'pub-icon' => array(
					'repo'   => $repo,
					'routes' => array(),
				),
			)
		);

		$first     = $this->catalog( $source )['pub-icon'];
		$first_sha = sha1( 'blob ' . strlen( '<svg>one</svg>' ) . "\0<svg>one</svg>" );
		$this->assertStringContainsString( 'v=' . $first_sha, $first['image'] );

		$before = count(
			array_filter(
				$GLOBALS['wp_store_test_github_requests'],
				static function ( $url ) {
					return false !== strpos( $url, '/contents/assets/icon.svg?ref=main' );
				}
			)
		);
		$this->catalog( $source );
		$unchanged = count(
			array_filter(
				$GLOBALS['wp_store_test_github_requests'],
				static function ( $url ) {
					return false !== strpos( $url, '/contents/assets/icon.svg?ref=main' );
				}
			)
		);
		$this->assertSame( $before, $unchanged, 'unchanged repository metadata must not re-fetch the icon blob identity' );

		$repo['pushed_at'] = '2026-01-02T00:00:00Z';
		$GLOBALS['wp_store_test_github_routes'][ self::API . 'pub-icon' ]                                   = $repo;
		$GLOBALS['wp_store_test_github_raw']['ExampleOrg/pub-icon/assets/icon.svg']                         = '<svg>two</svg>';
		$GLOBALS['wp_store_test_github_routes'][ self::API . 'pub-icon/contents/assets/icon.svg?ref=main' ] = $this->file( '<svg>two</svg>' );

		$updated     = $this->catalog( $source )['pub-icon'];
		$updated_sha = sha1( 'blob ' . strlen( '<svg>two</svg>' ) . "\0<svg>two</svg>" );
		$this->assertNotSame( $first['image'], $updated['image'] );
		$this->assertStringContainsString( 'v=' . $updated_sha, $updated['image'] );
	}

	/**
	 * A temporary GitHub failure while resolving a new revision keeps the last good icon metadata.
	 *
	 * @return void
	 */
	public function test_asset_revision_failure_preserves_last_known_good_metadata() {
		$header                  = "<?php\n/* Plugin Name: Cached Icon */\n";
		$source                  = $this->source_with(
			array(
				'de-img' => array(
					'repo'   => $this->repo( 'de-img' ),
					'routes' => array(
						'/contents?ref=main'            => $this->listing(
							array(
								'de-img.php' => 'file',
								'assets'     => 'dir',
							)
						),
						'/contents/assets?ref=main'     => $this->listing( array( 'icon.png' => 'file' ) ),
						'/contents/de-img.php?ref=main' => $this->file( $header ),
						'/contents/assets/icon.png?ref=main' => new WP_Error( 'wp_store_github_http', 'temporary failure' ),
					),
				),
			)
		);
		$repository              = $this->repo( 'de-img' );
		$old_signature           = $repository['pushed_at'] . '|' . $repository['updated_at'] . '|' . $repository['default_branch'] . '|' . implode( ',', $repository['topics'] ) . '|' . $repository['description'];
		$repository['pushed_at'] = '2026-01-02T00:00:00Z';
		$old_revision            = str_repeat( 'a', 40 );
		$old_metadata            = array(
			'schema'         => WP_Store_Sources::META_SCHEMA,
			'valid'          => true,
			'signature'      => $old_signature,
			'type'           => 'plugin',
			'image'          => '',
			'image_asset'    => 'assets/icon.png',
			'image_revision' => $old_revision,
			'name'           => 'Cached Icon',
			'author'         => '',
			'requires'       => '',
			'requires_php'   => '',
			'plugin_file'    => 'de-img.php',
			'tags'           => array(),
			'description'    => '',
		);
		set_transient( 'wps_repo_meta_' . md5( 'exampleorg/de-img' ), $old_metadata, 30 * DAY_IN_SECONDS );

		$method   = new ReflectionMethod( WP_Store_Sources::class, 'repository_metadata' );
		$metadata = $method->invoke( null, $source, $repository );

		$this->assertSame( $old_revision, $metadata['image_revision'] );
		$this->assertSame( 'assets/icon.png', $metadata['image_asset'] );
	}

	/**
	 * Repositories without a usable image keep the documented fallback in mapped rows.
	 *
	 * @return void
	 */
	public function test_missing_repository_icon_uses_the_update_row_fallback() {
		$source = $this->source_with(
			array(
				'de-no-icon' => array(
					'repo'   => $this->repo( 'de-no-icon' ),
					'routes' => array(
						'/contents?ref=main' => $this->listing( array( 'de-no-icon.php' => 'file' ) ),
						'/contents/de-no-icon.php?ref=main' => $this->file( "<?php\n/* Plugin Name: No Icon */\n" ),
					),
				),
			)
		);
		$this->catalog( $source );

		$this->assertSame( '', WP_Store_Sources::repository_image( $source['id'], 'ExampleOrg/de-no-icon', 'plugin' ) );
		$this->assertSame(
			'https://fallback.example/icon.png',
			WP_Store_Updater::mapped_icon(
				array(
					'source_id'      => $source['id'],
					'repo_full_name' => 'ExampleOrg/de-no-icon',
					'type'           => 'plugin',
				),
				'https://fallback.example/icon.png'
			)
		);
	}
	/**
	 * Do not offer a private repository candidate when GitHub denies access to
	 * its contents; accessible repositories from the same source remain usable.
	 *
	 * @return void
	 */
	public function test_plugin_discovery_excludes_private_repositories_without_contents_access() {
		$header = "<?php\n/*\nPlugin Name: WP Security\nAuthor: Mariusz Jarota\nVersion: 1.5.14\n*/\n";
		$source = $this->source_with(
			array(
				'security-suite'      => array(
					'repo'   => $this->repo( 'security-suite' ),
					'routes' => array(
						'/contents?ref=main'               => $this->listing( array( 'repo-main.php' => 'file' ) ),
						'/contents/repo-main.php?ref=main' => $this->file( $header ),
					),
				),
				'inaccessible-plugin' => array(
					'repo'   => $this->repo( 'inaccessible-plugin' ),
					'routes' => array(
						'/contents?ref=main' => new WP_Error( 'wp_store_github_forbidden', 'contents access denied' ),
					),
				),
			)
		);
		$this->catalog( $source );

		$candidates = WP_Store_Sources::plugin_candidates(
			'wp-security/wp-security.php',
			array(
				'Name'   => 'WP Security',
				'Author' => 'Mariusz Jarota',
			)
		);

		$this->assertCount( 1, $candidates );
		$this->assertSame( 'ExampleOrg/security-suite', $candidates[0]['full'] );
		$this->assertSame( 'repo-main.php', $candidates[0]['plugin_file'] );
	}
	/**
	 * Discover a valid plugin entry file beyond the first six root PHP files.
	 *
	 * @return void
	 */
	public function test_plugin_discovery_scans_all_root_php_files() {
		$files  = array();
		$routes = array();
		foreach ( array( 'one.php', 'two.php', 'three.php', 'four.php', 'five.php', 'six.php', 'seven.php', 'repo-main.php' ) as $file ) {
			$files[ $file ]                               = 'file';
			$routes[ '/contents/' . $file . '?ref=main' ] = $this->file(
				'repo-main.php' === $file
					? "<?php\n/*\nPlugin Name: Discovered Plugin\nAuthor: Example Author\n*/\n"
					: "<?php\n// Internal library file.\n"
			);
		}
		$routes['/contents?ref=main'] = $this->listing( $files );
		$source                       = $this->source_with(
			array(
				'large-plugin' => array(
					'repo'   => $this->repo( 'large-plugin' ),
					'routes' => $routes,
				),
			)
		);
		$this->catalog( $source );

		$repositories = WP_Store_Sources::all_repos( 'plugin' );
		$this->assertCount( 1, $repositories );
		$this->assertSame( 'repo-main.php', $repositories[0]['plugin_file'] );
		$this->assertSame( 'Discovered Plugin', $repositories[0]['label'] );
	}

	/**
	 * Discover a block theme through its nested templates/index.html entry point.
	 *
	 * @return void
	 */
	public function test_block_theme_discovery_reads_nested_template_entry_point() {
		$routes = array(
			'/contents?ref=main'           => $this->listing(
				array(
					'style.css' => 'file',
					'templates' => 'dir',
				)
			),
			'/contents/style.css?ref=main' => $this->file( "/*\nTheme Name: Nested Block Theme\n*/\n" ),
			'/contents/templates?ref=main' => $this->listing( array( 'index.html' => 'file' ) ),
		);
		$source = $this->source_with(
			array(
				'block-theme' => array(
					'repo'   => $this->repo( 'block-theme' ),
					'routes' => $routes,
				),
			)
		);
		$this->catalog( $source );

		$themes = WP_Store_Sources::all_repos( 'theme' );
		$this->assertCount( 1, $themes );
		$this->assertSame( 'Nested Block Theme', $themes[0]['label'] );
		$this->assertSame( 'theme', $themes[0]['type'] );
	}
}
