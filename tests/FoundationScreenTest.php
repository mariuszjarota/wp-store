<?php
/**
 * Foundation (navigation, source switcher, shared components) rendering tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-core-stubs.php';

/**
 * Covers the labelled navigation, the source switcher and shared view components.
 */
final class WP_Store_Foundation_Screen_Test extends TestCase {
	/**
	 * Captured output of the last call().
	 *
	 * @var string
	 */
	private $output = '';

	/**
	 * Reset shared test state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']         = array();
		$GLOBALS['wp_store_test_transients']      = array();
		$GLOBALS['wp_store_test_site_transients'] = array();
		$GLOBALS['wp_store_test_limited_sources'] = array();
		$GLOBALS['wp_store_test_quota']           = array();
		$_GET                                     = array();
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
	 * Call a private view method; its output is captured into $this->output.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed Return value.
	 */
	private function call( $method, $args = array() ) {
		$reflection = new ReflectionMethod( 'WP_Store_Views', $method );
		$reflection->setAccessible( true );
		ob_start();
		$result       = $reflection->invokeArgs( null, $args );
		$this->output = (string) ob_get_clean();
		return $result;
	}

	/**
	 * Every tab belongs to a labelled group.
	 *
	 * @return void
	 */
	public function test_every_navigation_group_has_a_label(): void {
		$groups = $this->call( 'groups' );
		$tabs   = $this->call( 'tabs' );
		foreach ( $tabs as $key => $item ) {
			$this->assertArrayHasKey( $item[2], $groups, 'Tab ' . $key . ' uses an unlabelled group.' );
			$this->assertNotSame( '', $groups[ $item[2] ] );
		}
	}

	/**
	 * Groups are exposed to assistive technology with their visible label.
	 *
	 * @return void
	 */
	public function test_sidebar_renders_labelled_groups_in_order(): void {
		$this->call( 'sidebar', array( 'installed' ) );
		$this->assertSame( 3, substr_count( $this->output, 'role="group"' ) );
		$this->assertSame( substr_count( $this->output, 'role="group"' ), substr_count( $this->output, '<div class="wps-nav-group"' ) );
		$this->assertSame( substr_count( $this->output, '<div class="wps-nav-group"' ), substr_count( $this->output, '</div>' ) - substr_count( $this->output, '<div class="wps-brand">' ) );
		$this->assertMatchesRegularExpression( '/Odkrywaj.*Wtyczki.*Motywy.*Biblioteka.*Zainstalowane.*Aktualizacje.*Zarządzaj.*Źródła.*Ustawienia/s', $this->output );
		$this->assertSame( 1, substr_count( $this->output, 'aria-current="page"' ) );
		$this->assertMatchesRegularExpression( '/is-active" href="[^"]*tab=installed[^"]*" aria-current="page"/', $this->output );
	}

	/**
	 * Group label ids resolve to the elements that carry them.
	 *
	 * @return void
	 */
	public function test_group_labels_reference_existing_ids(): void {
		$this->call( 'sidebar', array( 'plugins' ) );
		preg_match_all( '/aria-labelledby="([^"]+)"/', $this->output, $refs );
		$this->assertCount( 3, $refs[1] );
		foreach ( $refs[1] as $id ) {
			$this->assertStringContainsString( 'id="' . $id . '"', $this->output );
		}
	}

	/**
	 * Errors interrupt assistive technology, other kinds do not.
	 *
	 * @return void
	 */
	public function test_banner_roles_and_escaping(): void {
		$this->call( 'banner', array( 'error', '<script>alert(1)</script>' ) );
		$this->assertStringContainsString( 'role="alert"', $this->output );
		$this->assertStringContainsString( 'is-error', $this->output );
		$this->assertStringNotContainsString( '<script>', $this->output );
		$this->assertStringNotContainsString( 'wps-banner-close', $this->output );

		$this->call( 'banner', array( 'success', 'Gotowe', true ) );
		$this->assertStringContainsString( 'role="status"', $this->output );
		$this->assertStringContainsString( 'wps-banner-close', $this->output );

		$this->call( 'banner', array( 'bogus', 'x' ) );
		$this->assertStringContainsString( 'is-info', $this->output );
		$this->assertStringContainsString( 'role="status"', $this->output );
	}

	/**
	 * The action appears only when both its label and URL are given.
	 *
	 * @return void
	 */
	public function test_empty_state_action_requires_label_and_url(): void {
		$this->call( 'empty_state', array( 'search', 'Brak', 'Opis' ) );
		$this->assertStringContainsString( '<h2>Brak</h2>', $this->output );
		$this->assertStringNotContainsString( 'wps-btn', $this->output );

		$this->call( 'empty_state', array( 'search', 'Brak', 'Opis', 'Dalej', '' ) );
		$this->assertStringNotContainsString( 'wps-btn', $this->output );

		$this->call( 'empty_state', array( 'search', 'Brak', 'Opis', 'Dalej', 'https://example.com/?a=1&b=2' ) );
		$this->assertStringContainsString( 'class="wps-btn wps-btn--update"', $this->output );
		$this->assertStringContainsString( '>Dalej</a>', $this->output );
	}

	/**
	 * With several GitHub publishers the switcher exposes them as a drop-down, not as tabs.
	 *
	 * @return void
	 */
	public function test_github_publishers_are_a_dropdown_inside_the_source_switcher(): void {
		WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Sources::add( 'NorthwindLabs' );
		$_GET['source'] = 'github';
		$this->call( 'catalog', array( 'plugin', '' ) );

		$this->assertStringContainsString( 'wps-srcmenu', $this->output );
		$this->assertStringNotContainsString( 'class="wps-publisher"', $this->output );
		$this->assertStringContainsString( 'Wszystkie źródła GitHub', $this->output );
		$this->assertStringContainsString( 'ExampleOrg', $this->output );
		$this->assertStringContainsString( 'NorthwindLabs', $this->output );
		$this->assertStringNotContainsString( '<details class="wps-menu wps-srcmenu" open', $this->output );
		// Order requested for 2.0: Wszystkie, WordPress.org, GitHub.
		$this->assertMatchesRegularExpression( '/>Wszystkie<\/a>.*>WordPress\.org<\/a>.*GitHub/s', $this->output );
		// The unfiltered entry is the current one.
		$this->assertMatchesRegularExpression( '/wps-srcmenu-item is-current" aria-current="true"[^>]*>Wszystkie źródła GitHub/', $this->output );
	}

	/**
	 * The selected publisher is marked current and only that item.
	 *
	 * @return void
	 */
	public function test_selected_publisher_is_the_only_current_item(): void {
		WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Sources::add( 'NorthwindLabs' );
		$_GET['source']    = 'github';
		$_GET['publisher'] = 'github-northwindlabs';
		$this->call( 'catalog', array( 'plugin', '' ) );

		$this->assertSame( 1, substr_count( $this->output, 'wps-srcmenu-item is-current' ) );
		$this->assertMatchesRegularExpression( '/is-current" aria-current="true"[^>]*publisher=github-northwindlabs[^>]*>NorthwindLabs/', $this->output );
	}

	/**
	 * A forged publisher is ignored and the filter falls back to all GitHub sources.
	 *
	 * @return void
	 */
	public function test_unknown_publisher_falls_back_to_all_github_sources(): void {
		WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Sources::add( 'NorthwindLabs' );
		$_GET['source']    = 'github';
		$_GET['publisher'] = 'github-does-not-exist';
		$this->call( 'catalog', array( 'plugin', '' ) );

		$this->assertMatchesRegularExpression( '/wps-srcmenu-item is-current" aria-current="true"[^>]*>Wszystkie źródła GitHub/', $this->output );
		$this->assertSame( 1, substr_count( $this->output, 'wps-srcmenu-item is-current' ) );
	}

	/**
	 * A single GitHub publisher needs no drop-down.
	 *
	 * @return void
	 */
	public function test_single_github_publisher_stays_a_plain_segment(): void {
		WP_Store_Sources::add( 'ExampleOrg' );
		$_GET['source'] = 'github';
		$this->call( 'catalog', array( 'plugin', '' ) );

		$this->assertStringNotContainsString( 'wps-srcmenu', $this->output );
		$this->assertMatchesRegularExpression( '/wps-chip is-active" aria-current="true" href="[^"]*source=github[^"]*">GitHub<\/a>/', $this->output );
	}

	/**
	 * The publisher drop-down keeps the active search phrase.
	 *
	 * @return void
	 */
	public function test_dropdown_links_keep_the_search_phrase(): void {
		WP_Store_Sources::add( 'ExampleOrg' );
		WP_Store_Sources::add( 'NorthwindLabs' );
		$_GET['source'] = 'github';
		$this->call( 'catalog', array( 'plugin', 'forms' ) );

		preg_match_all( '/wps-srcmenu-item[^"]*"[^>]*href="([^"]+)"/', $this->output, $links );
		$this->assertCount( 3, $links[1] );
		foreach ( $links[1] as $href ) {
			$this->assertStringContainsString( 's=forms', $href );
			$this->assertStringContainsString( 'source=github', $href );
		}
	}
}
