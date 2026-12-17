<?php
/**
 * App details sheet (payload and markup) tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-core-stubs.php';

/**
 * The details sheet shows what the source reports and never invents data.
 */
final class WP_Store_Details_Screen_Test extends TestCase {
	/**
	 * Reset shared state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']    = array();
		$GLOBALS['wp_store_test_transients'] = array();
		$_GET                                = array();
	}

	/**
	 * Call a private view method.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	private function call( $method, $args = array() ) {
		$reflection = new ReflectionMethod( 'WP_Store_Views', $method );
		$reflection->setAccessible( true );
		ob_start();
		$result = $reflection->invokeArgs( null, $args );
		ob_end_clean();
		return $result;
	}

	/**
	 * A GitHub entry.
	 *
	 * @param array $extra Overrides.
	 * @return array
	 */
	private function item( $extra = array() ) {
		return array_merge(
			array(
				'name'        => 'Beta SEO',
				'slug'        => 'beta-seo',
				'author'      => 'ExampleOrg',
				'version'     => '1.0.0',
				'description' => 'Opis',
				'image'       => '',
				'tags'        => array( 'SEO', 'Contact Form' ),
				'source'      => 'github-exampleorg',
				'repo'        => 'ExampleOrg/beta-seo',
				'private'     => false,
				'url'         => 'https://github.com/ExampleOrg/beta-seo',
				'stars'       => 90,
				'updated_at'  => '2026-03-01T10:00:00Z',
			),
			$extra
		);
	}

	/**
	 * Decode the sheet payload.
	 *
	 * @param array $item Item.
	 * @return array
	 */
	private function payload( $item ) {
		$state = array(
			'installed' => false,
			'version'   => '',
		);
		return json_decode( $this->call( 'sheet_data', array( $item, 'plugin', $state ) ), true );
	}

	/**
	 * GitHub entries report stars and an ISO date; nothing else is made up.
	 *
	 * @return void
	 */
	public function test_github_payload_carries_stars_and_date_only(): void {
		$data = $this->payload( $this->item() );
		$this->assertSame( 90, $data['stars'] );
		$this->assertSame( '2026-03-01', $data['updated'] );
		$this->assertSame( 0, $data['rating'] );
		$this->assertSame( 0, $data['installs'] );
		$this->assertSame( 'github', $data['sourceKind'] );
	}

	/**
	 * A missing or invalid date stays empty so the panel can say "Nie podano".
	 *
	 * @return void
	 */
	public function test_missing_or_invalid_date_is_empty(): void {
		$this->assertSame( '', $this->payload( $this->item( array( 'updated_at' => '' ) ) )['updated'] );
		$this->assertSame( '', $this->payload( $this->item( array( 'updated_at' => 'garbage' ) ) )['updated'] );
	}

	/**
	 * WordPress.org entries keep their own date string and rating figures.
	 *
	 * @return void
	 */
	public function test_wordpress_org_payload_keeps_source_figures(): void {
		$data = $this->payload(
			$this->item(
				array(
					'source'          => 'wordpress.org',
					'repo'            => '',
					'updated'         => '2026-12-01 10:00am GMT',
					'rating'          => 90,
					'num_ratings'     => 120,
					'active_installs' => 400000,
					'stars'           => 0,
				)
			)
		);
		$this->assertSame( 'wordpress.org', $data['sourceKind'] );
		$this->assertSame( '2026-12-01 10:00am GMT', $data['updated'] );
		$this->assertSame( 120, $data['numRatings'] );
		$this->assertSame( 400000, $data['installs'] );
	}

	/**
	 * Tags link to the matching category of the same source.
	 *
	 * @return void
	 */
	public function test_tags_link_to_the_category_in_the_same_source(): void {
		$data = $this->payload( $this->item() );
		$this->assertCount( 2, $data['tags'] );
		$this->assertSame( 'SEO', $data['tags'][0]['label'] );
		$this->assertStringContainsString( 'tag=seo', $data['tags'][0]['url'] );
		$this->assertStringContainsString( 'source=github', $data['tags'][0]['url'] );
		$this->assertStringContainsString( 'tag=contact-form', $data['tags'][1]['url'] );
		$this->assertStringContainsString( 'tab=plugins', $data['tags'][0]['url'] );

		$wporg = $this->payload(
			$this->item(
				array(
					'source' => 'wordpress.org',
					'repo'   => '',
				)
			)
		);
		$this->assertStringContainsString( 'source=wordpress.org', $wporg['tags'][0]['url'] );
	}

	/**
	 * Tags that sanitize to nothing and markup in labels are dropped or stripped.
	 *
	 * @return void
	 */
	public function test_unusable_tags_are_dropped_and_labels_stripped(): void {
		$data = $this->payload( $this->item( array( 'tags' => array( '!!!', '<b>seo</b>' ) ) ) );
		$this->assertCount( 1, $data['tags'] );
		$this->assertSame( 'seo', $data['tags'][0]['label'] );
	}

	/**
	 * The dialog exposes headings for the description, categories and facts.
	 *
	 * @return void
	 */
	public function test_sheet_markup_is_sectioned_and_described(): void {
		$reflection = new ReflectionMethod( 'WP_Store_Views', 'sheet' );
		$reflection->setAccessible( true );
		ob_start();
		$reflection->invoke( null );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'aria-describedby="wps-sheet-desc"', $html );
		$this->assertStringContainsString( '<h3>Opis</h3>', $html );
		$this->assertStringContainsString( '<h3>Kategorie</h3>', $html );
		$this->assertStringContainsString( '<h3>Informacje</h3>', $html );
		$this->assertStringContainsString( 'data-slot="stats"', $html );
		$this->assertStringContainsString( 'id="wps-sheet-desc"', $html );
	}
}
