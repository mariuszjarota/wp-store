<?php
/**
 * Catalog discovery (categories and sorting) tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-core-stubs.php';

/**
 * Covers category filtering, sorting and the parameters passed to WordPress.org.
 */
final class WP_Store_Discovery_Screen_Test extends TestCase {
	/**
	 * Captured output of the last call().
	 *
	 * @var string
	 */
	private $output = '';

	/**
	 * Reset shared state and seed three cached GitHub plugins.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']         = array();
		$GLOBALS['wp_store_test_transients']      = array();
		$GLOBALS['wp_store_test_site_transients'] = array();
		$GLOBALS['wp_store_test_limited_sources'] = array();
		$GLOBALS['wp_store_test_quota']           = array();
		$GLOBALS['wp_store_test_api_args']        = array();
		$GLOBALS['wp_store_test_api_response']    = (object) array(
			'plugins' => array(),
			'info'    => array(
				'pages'   => 3,
				'results' => 70,
			),
		);
		$_GET                                     = array();

		$source = WP_Store_Sources::add( 'ExampleOrg' );
		set_transient(
			'wps_catalog_' . md5( $source['id'] ),
			array(
				$this->repo( $source['id'], 'alpha-forms', 'Alpha Forms', array( 'forms', 'Email' ), 5, '2026-01-01T00:00:00Z' ),
				$this->repo( $source['id'], 'beta-seo', 'Beta SEO', array( 'seo' ), 90, '2026-03-01T00:00:00Z' ),
				$this->repo( $source['id'], 'gamma-mail', 'Gamma Mail', array( 'email' ), 40, '' ),
			)
		);
	}

	/**
	 * Clean request globals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$_GET = array();
	}

	/**
	 * Build a cached GitHub catalog record.
	 *
	 * @param string $source_id Source id.
	 * @param string $repo      Repository name.
	 * @param string $label     Display name.
	 * @param array  $tags      Topics.
	 * @param int    $stars     Stars.
	 * @param string $updated   Last push.
	 * @return array
	 */
	private function repo( $source_id, $repo, $label, $tags, $stars, $updated ) {
		return array(
			'source_id'       => $source_id,
			'metadata_schema' => WP_Store_Sources::META_SCHEMA,
			'owner'           => 'ExampleOrg',
			'repo'            => $repo,
			'full'            => 'ExampleOrg/' . $repo,
			'private'         => false,
			'description'     => 'Opis ' . $label,
			'url'             => 'https://github.com/ExampleOrg/' . $repo,
			'type'            => 'plugin',
			'version'         => '1.0.0',
			'image'           => '',
			'label'           => $label,
			'plugin_file'     => $repo . '/' . $repo . '.php',
			'tags'            => $tags,
			'updated_at'      => $updated,
			'stars'           => $stars,
		);
	}

	/**
	 * Call the catalog view, capturing its output.
	 *
	 * @param string $search Search phrase.
	 * @return void
	 */
	private function render( $search = '' ) {
		$reflection = new ReflectionMethod( 'WP_Store_Views', 'catalog' );
		$reflection->setAccessible( true );
		ob_start();
		$reflection->invokeArgs( null, array( 'plugin', $search ) );
		$this->output = (string) ob_get_clean();
	}

	/**
	 * Names of the rendered GitHub cards in display order.
	 *
	 * @return array
	 */
	private function order() {
		$positions = array();
		foreach ( array( 'Alpha Forms', 'Beta SEO', 'Gamma Mail' ) as $name ) {
			$at = strpos( $this->output, '>' . $name . '<' );
			if ( false !== $at ) {
				$positions[ $at ] = $name;
			}
		}
		ksort( $positions );
		return array_values( $positions );
	}

	/**
	 * Without parameters the saved order is kept and nothing is filtered.
	 *
	 * @return void
	 */
	public function test_default_keeps_saved_order(): void {
		$_GET['source'] = 'github';
		$this->render();
		$this->assertSame( array( 'Alpha Forms', 'Beta SEO', 'Gamma Mail' ), $this->order() );
	}

	/**
	 * Popular sorts by stars and keeps ties in saved order.
	 *
	 * @return void
	 */
	public function test_popular_sorts_by_stars(): void {
		$_GET['source'] = 'github';
		$_GET['sort']   = 'popular';
		$this->render();
		$this->assertSame( array( 'Beta SEO', 'Gamma Mail', 'Alpha Forms' ), $this->order() );
	}

	/**
	 * Recently updated puts entries without a date last.
	 *
	 * @return void
	 */
	public function test_updated_sorts_by_date_with_unknown_last(): void {
		$_GET['source'] = 'github';
		$_GET['sort']   = 'updated';
		$this->render();
		$this->assertSame( array( 'Beta SEO', 'Alpha Forms', 'Gamma Mail' ), $this->order() );
	}

	/**
	 * An unknown sort key falls back to the default.
	 *
	 * @return void
	 */
	public function test_unknown_sort_falls_back_to_recommended(): void {
		$_GET['source'] = 'github';
		$_GET['sort']   = 'drop table';
		$this->render();
		$this->assertSame( array( 'Alpha Forms', 'Beta SEO', 'Gamma Mail' ), $this->order() );
		$this->assertMatchesRegularExpression( '/wps-sortmenu-item is-current" aria-current="true"[^>]*>Polecane/', $this->output );
	}

	/**
	 * Tag filtering is case-insensitive on the GitHub topics.
	 *
	 * @return void
	 */
	public function test_tag_filters_github_entries(): void {
		$_GET['source'] = 'github';
		$_GET['tag']    = 'email';
		$this->render();
		$this->assertSame( array( 'Alpha Forms', 'Gamma Mail' ), $this->order() );
	}

	/**
	 * GitHub categories come from the real topics and not from the curated list.
	 *
	 * @return void
	 */
	public function test_github_categories_come_from_real_topics(): void {
		$_GET['source'] = 'github';
		$this->render();
		$this->assertMatchesRegularExpression( '/wps-cat" href="[^"]*tag=email[^"]*">Email</', $this->output );
		$this->assertStringNotContainsString( 'Bezpieczeństwo', $this->output );
	}

	/**
	 * The combined view offers the curated WordPress.org categories as well.
	 *
	 * @return void
	 */
	public function test_all_sources_offer_curated_categories(): void {
		$this->render();
		$this->assertStringContainsString( 'Bezpieczeństwo', $this->output );
		$this->assertStringContainsString( 'tag=security', $this->output );
	}

	/**
	 * The active tag and sort are sent to WordPress.org; no featured picks in a filtered view.
	 *
	 * @return void
	 */
	public function test_wporg_receives_tag_and_listing(): void {
		$_GET['source'] = 'wordpress.org';
		$_GET['tag']    = 'seo';
		$_GET['sort']   = 'updated';
		$this->render();
		$this->assertSame( 'updated', $GLOBALS['wp_store_test_api_args']['browse'] );
		$this->assertSame( 'seo', $GLOBALS['wp_store_test_api_args']['tag'] );
	}

	/**
	 * A search phrase wins over the browse listing.
	 *
	 * @return void
	 */
	public function test_search_does_not_send_a_browse_listing(): void {
		$_GET['source'] = 'wordpress.org';
		$_GET['sort']   = 'popular';
		$this->render( 'forms' );
		$this->assertArrayNotHasKey( 'browse', $GLOBALS['wp_store_test_api_args'] );
	}

	/**
	 * The WordPress.org client allowlists the listing and sanitizes the tag.
	 *
	 * @return void
	 */
	public function test_catalog_client_allowlists_browse_and_sanitizes_tag(): void {
		WP_Store_Catalog::wporg( 'plugin', '', 1, 24, 'evil', 'SEO Tools!' );
		$this->assertArrayNotHasKey( 'browse', $GLOBALS['wp_store_test_api_args'] );
		$this->assertSame( 'seo-tools', $GLOBALS['wp_store_test_api_args']['tag'] );

		WP_Store_Catalog::wporg( 'theme', '', 1, 24, 'new', 'blog' );
		$this->assertSame( 'new', $GLOBALS['wp_store_test_api_args']['browse'] );
		$this->assertSame( array( 'blog' ), $GLOBALS['wp_store_test_api_args']['tag'] );
	}

	/**
	 * Source links, sort links and pagination keep the other filters.
	 *
	 * @return void
	 */
	public function test_links_keep_tag_and_sort_and_pagination_carries_them(): void {
		$_GET['source'] = 'wordpress.org';
		$_GET['tag']    = 'seo';
		$_GET['sort']   = 'popular';
		$this->render();
		preg_match_all( '/wps-chip[^"]*"[^>]*href="([^"]+source=[^"]+)"/', $this->output, $links );
		$this->assertNotEmpty( $links[1] );
		foreach ( $links[1] as $href ) {
			$this->assertStringContainsString( 'tag=seo', $href );
			$this->assertStringContainsString( 'sort=popular', $href );
		}
		$this->assertMatchesRegularExpression( '/href="[^"]*paged=2[^"]*"/', $this->output );
		preg_match( '/href="([^"]*paged=2[^"]*)"/', $this->output, $next );
		$this->assertStringContainsString( 'tag=seo', $next[1] );
		$this->assertStringContainsString( 'sort=popular', $next[1] );
	}

	/**
	 * A category hiding a GitHub entry never lets WordPress.org offer the same slug.
	 *
	 * @return void
	 */
	public function test_hidden_github_entry_still_owns_its_slug(): void {
		$GLOBALS['wp_store_test_api_response'] = (object) array(
			'plugins' => array(
				(object) array(
					'name' => 'Beta SEO from WP.org',
					'slug' => 'beta-seo',
				),
			),
			'info'    => array(
				'pages'   => 1,
				'results' => 1,
			),
		);
		$_GET['tag']                           = 'email';
		$this->render();
		$this->assertStringNotContainsString( 'Beta SEO from WP.org', $this->output );
	}

	/**
	 * An empty category offers a way back.
	 *
	 * @return void
	 */
	public function test_empty_category_offers_clearing(): void {
		$_GET['source'] = 'github';
		$_GET['tag']    = 'nothing-here';
		$this->render();
		$this->assertStringContainsString( 'Brak wyników w tej kategorii', $this->output );
	}

	/**
	 * Forged values are escaped in the output.
	 *
	 * @return void
	 */
	public function test_forged_tag_is_escaped(): void {
		$_GET['source'] = 'github';
		$_GET['tag']    = '"><script>alert(1)</script>';
		$this->render();
		$this->assertStringNotContainsString( '<script>alert', $this->output );
	}

	/**
	 * The WordPress.org switch survives sanitize_key(), which removes the dot.
	 *
	 * @return void
	 */
	public function test_wordpress_org_source_filter_is_recognized(): void {
		$_GET['source'] = 'wordpress.org';
		$this->render();
		$this->assertStringNotContainsString( 'Alpha Forms', $this->output );
		$this->assertStringContainsString( '<h2>WordPress.org</h2>', $this->output );
		$this->assertMatchesRegularExpression( '/wps-chip is-active" aria-current="true" href="[^"]*">WordPress\.org</', $this->output );
	}

	/**
	 * The synchronisation starts in the shared overlay: PHP only emits a data marker.
	 *
	 * @return void
	 */
	public function test_sync_marker_replaces_the_legacy_overlay(): void {
		$reflection = new ReflectionMethod( 'WP_Store_Views', 'sync_overlay' );
		$reflection->setAccessible( true );
		ob_start();
		$reflection->invoke( null );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'class="wps-sync-boot" hidden data-title="', $html );
		$this->assertStringContainsString( 'data-text="', $html );
		$this->assertStringNotContainsString( 'wps-sync-card', $html );
	}
}
