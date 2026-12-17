<?php
/**
 * Installed screen (kind switch and status filter) tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-core-stubs.php';
require_once __DIR__ . '/wp-admin/includes/plugin.php';

/**
 * Covers counts, filter logic and the controls of the Installed screen.
 */
final class WP_Store_Installed_Screen_Test extends TestCase {
	/**
	 * Captured output of the last call().
	 *
	 * @var string
	 */
	private $output = '';

	/**
	 * Reset shared state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['wp_store_test_options']         = array( 'active_plugins' => array( 'a/a.php', 'b/b.php' ) );
		$GLOBALS['wp_store_test_transients']      = array();
		$GLOBALS['wp_store_test_stylesheet']      = 'dark';
		$GLOBALS['wp_store_test_themes']          = array(
			'dark'  => 'Dark',
			'light' => 'Light',
		);
		$GLOBALS['wp_store_test_site_transients'] = array();
		$_GET                                     = array();
	}

	/**
	 * Call a private view method, capturing output.
	 *
	 * @param string $method Method.
	 * @param array  $args   Arguments.
	 * @return mixed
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
	 * Each filter selects exactly what its name says.
	 *
	 * @return void
	 */
	public function test_status_filter_logic(): void {
		$this->assertTrue( $this->call( 'installed_matches', array( '', false, false ) ) );
		$this->assertTrue( $this->call( 'installed_matches', array( 'active', true, false ) ) );
		$this->assertFalse( $this->call( 'installed_matches', array( 'active', false, true ) ) );
		$this->assertTrue( $this->call( 'installed_matches', array( 'inactive', false, false ) ) );
		$this->assertFalse( $this->call( 'installed_matches', array( 'inactive', true, true ) ) );
		$this->assertTrue( $this->call( 'installed_matches', array( 'update', false, true ) ) );
		$this->assertFalse( $this->call( 'installed_matches', array( 'update', true, false ) ) );
	}

	/**
	 * Counts reflect active plugins, themes and the active stylesheet.
	 *
	 * @return void
	 */
	public function test_counts_per_kind_and_status(): void {
		$plugins = array(
			'a/a.php' => array(),
			'b/b.php' => array(),
			'c/c.php' => array(),
		);
		$themes  = array(
			'dark'  => 'Dark',
			'light' => 'Light',
		);
		$GLOBALS['wp_store_test_site_transients']['update_themes'] = (object) array( 'response' => array( 'light' => array( 'new_version' => '2.0.0' ) ) );
		$counts = $this->call( 'installed_counts', array( $plugins, $themes ) );
		$this->assertSame( 3, $counts['plugins']['all'] );
		$this->assertSame( 2, $counts['plugins']['active'] );
		$this->assertSame( 1, $counts['plugins']['inactive'] );
		$this->assertSame( 2, $counts['themes']['all'] );
		$this->assertSame( 1, $counts['themes']['active'] );
		$this->assertSame( 1, $counts['themes']['inactive'] );
		$this->assertSame( 0, $counts['plugins']['update'] );
		$this->assertSame( 1, $counts['themes']['update'] );
	}

	/**
	 * The kind switch marks one current entry and keeps links on the Installed tab.
	 *
	 * @return void
	 */
	public function test_controls_mark_the_current_kind_and_status(): void {
		$counts = array(
			'plugins' => array(
				'all'      => 3,
				'active'   => 2,
				'inactive' => 1,
				'update'   => 0,
			),
			'themes'  => array(
				'all'      => 2,
				'active'   => 1,
				'inactive' => 1,
				'update'   => 0,
			),
		);
		$this->call( 'installed_controls', array( 'themes', 'inactive', $counts ) );
		$this->assertSame( 2, substr_count( $this->output, 'aria-current="true"' ) );
		$this->assertMatchesRegularExpression( '/wps-chip is-active" aria-current="true" href="[^"]*kind=themes[^"]*">Motywy <span class="wps-count">2</', $this->output );
		$this->assertMatchesRegularExpression( '/wps-cat is-active" aria-current="true" href="[^"]*status=inactive[^"]*">Nieaktywne <span class="wps-count">1</', $this->output );
		$this->assertStringContainsString( 'tab=installed', $this->output );
		$this->assertMatchesRegularExpression( '/href="[^"]*kind=themes"[^>]*>Wszystkie/', $this->output );
	}
}
