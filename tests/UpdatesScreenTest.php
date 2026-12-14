<?php
/**
 * Updates screen and storefront card rendering tests (#125).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-core-stubs.php';

/**
 * Covers the Updates status panel, update channels and catalog card statistics.
 */
final class WP_Store_Updates_Screen_Test extends TestCase {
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
	}

	/**
	 * Call a private view method and return its output or return value.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed Return value; output is captured into $this->output.
	 */
	private function call( $method, $args ) {
		$reflection = new ReflectionMethod( 'WP_Store_Views', $method );
		$reflection->setAccessible( true );
		ob_start();
		$result       = $reflection->invokeArgs( null, $args );
		$this->output = (string) ob_get_clean();
		return $result;
	}

	/**
	 * Nothing pending and no failed check is the up-to-date state.
	 *
	 * @return void
	 */
	public function test_status_is_ok_when_nothing_is_pending(): void {
		$status = $this->call( 'update_status', array( 0, '' ) );
		$this->assertSame( 'ok', $status['state'] );
		$this->assertSame( 'Wszystko jest aktualne', $status['title'] );
	}

	/**
	 * Pending updates switch the state and the title carries the exact count.
	 *
	 * @return void
	 */
	public function test_status_is_pending_with_exact_count(): void {
		$one  = $this->call( 'update_status', array( 1, '' ) );
		$many = $this->call( 'update_status', array( 3, 'success' ) );
		$this->assertSame( 'pending', $one['state'] );
		$this->assertStringContainsString( ': 1', $one['title'] );
		$this->assertSame( 'pending', $many['state'] );
		$this->assertStringContainsString( ': 3', $many['title'] );
	}

	/**
	 * A failed, incomplete or partial check must never be presented as "up to date".
	 *
	 * @return void
	 */
	public function test_unhealthy_check_result_is_never_reported_as_up_to_date(): void {
		foreach ( array( 'failed', 'incomplete', 'partial' ) as $result ) {
			$empty   = $this->call( 'update_status', array( 0, $result ) );
			$pending = $this->call( 'update_status', array( 2, $result ) );
			$this->assertSame( 'attention', $empty['state'], $result );
			$this->assertSame( 'attention', $pending['state'], $result );
			$this->assertStringNotContainsString( 'Wszystko jest aktualne', $empty['title'] );
			$this->assertStringContainsString( '(2)', $pending['text'] );
		}
	}

	/**
	 * Invalid pending input is normalized instead of producing a negative count.
	 *
	 * @return void
	 */
	public function test_negative_pending_count_is_treated_as_zero(): void {
		$status = $this->call( 'update_status', array( -4, '' ) );
		$this->assertSame( 'ok', $status['state'] );
	}

	/**
	 * The panel exposes state, manual check, live region and the fallback link.
	 *
	 * @return void
	 */
	public function test_status_panel_renders_actions_and_accessible_live_region(): void {
		$this->call(
			'update_status_panel',
			array(
				array(
					'state' => 'ok',
					'title' => 'Wszystko jest aktualne',
					'text'  => 'Tekst',
				),
				'GitHub pomyślnie sprawdzono 5 min temu.',
			)
		);
		$html = $this->output;

		$this->assertStringContainsString( 'class="wps-status is-ok"', $html );
		$this->assertStringContainsString( 'aria-labelledby="wps-status-title"', $html );
		$this->assertStringContainsString( 'id="wps-status-title"', $html );
		$this->assertStringContainsString( 'wps-check-updates', $html );
		$this->assertStringContainsString( 'role="status" aria-live="polite" aria-atomic="true"', $html );
		$this->assertStringContainsString( 'update-core.php', $html );
		$this->assertStringContainsString( 'GitHub pomyślnie sprawdzono 5 min temu.', $html );
	}

	/**
	 * Every panel state draws a real icon, never an empty badge.
	 *
	 * @return void
	 */
	public function test_every_status_state_renders_a_non_empty_icon(): void {
		foreach ( array( 'ok', 'pending', 'attention' ) as $state ) {
			$this->call(
				'update_status_panel',
				array(
					array(
						'state' => $state,
						'title' => 'T',
						'text'  => 'X',
					),
					'',
				)
			);
			$this->assertMatchesRegularExpression( '/wps-status-icon"[^>]*><svg[^>]*><(path|circle)/', $this->output, $state );
		}
	}

	/**
	 * Untrusted text is escaped in the panel.
	 *
	 * @return void
	 */
	public function test_status_panel_escapes_text(): void {
		$this->call(
			'update_status_panel',
			array(
				array(
					'state' => 'attention',
					'title' => '<script>alert(1)</script>',
					'text'  => 'x',
				),
				'<img src=x>',
			)
		);
		$this->assertStringNotContainsString( '<script>', $this->output );
		$this->assertStringNotContainsString( '<img src=x>', $this->output );
	}

	/**
	 * A healthy public channel shows the public-repository note and no quota bar.
	 *
	 * @return void
	 */
	public function test_channel_card_for_public_source_has_no_quota_bar(): void {
		$source = WP_Store_Sources::add( 'ExampleOrg' );
		$this->call( 'channel_card', array( $source ) );
		$this->assertStringContainsString( 'class="wps-channel is-ok"', $this->output );
		$this->assertStringContainsString( 'ExampleOrg', $this->output );
		$this->assertStringContainsString( 'Działa', $this->output );
		$this->assertStringNotContainsString( 'role="progressbar"', $this->output );
	}

	/**
	 * A reported quota is rendered as a clamped progress bar with real numbers.
	 *
	 * @return void
	 */
	public function test_channel_card_renders_clamped_quota_progress(): void {
		$source = WP_Store_Sources::add( 'QuotaOrg' );
		$GLOBALS['wp_store_test_quota'][ $source['id'] ] = array(
			'remaining' => 4000,
			'limit'     => 5000,
		);
		$this->call( 'channel_card', array( $source ) );
		$this->assertStringContainsString( 'role="progressbar"', $this->output );
		$this->assertStringContainsString( 'aria-valuenow="80"', $this->output );
		$this->assertStringContainsString( 'width:80%', $this->output );

		$GLOBALS['wp_store_test_quota'][ $source['id'] ] = array(
			'remaining' => 9000,
			'limit'     => 5000,
		);
		$this->call( 'channel_card', array( $source ) );
		$this->assertStringContainsString( 'aria-valuenow="100"', $this->output );

		$GLOBALS['wp_store_test_quota'][ $source['id'] ] = array(
			'remaining' => 0,
			'limit'     => 0,
		);
		$this->call( 'channel_card', array( $source ) );
		$this->assertStringNotContainsString( 'role="progressbar"', $this->output );
	}

	/**
	 * A rate-limited channel is flagged as a warning, not as healthy.
	 *
	 * @return void
	 */
	public function test_channel_card_flags_rate_limit(): void {
		$source = WP_Store_Sources::add( 'LimitedOrg' );
		$GLOBALS['wp_store_test_limited_sources'][ $source['id'] ] = time() + 600;
		$this->call( 'channel_card', array( $source ) );
		$this->assertStringContainsString( 'wps-channel is-warn', $this->output );
		$this->assertStringContainsString( 'Limit API', $this->output );
	}

	/**
	 * A failed source status is shown as an error with its escaped message.
	 *
	 * @return void
	 */
	public function test_channel_card_shows_error_status_message(): void {
		$source = WP_Store_Sources::add( 'BrokenOrg' );
		$GLOBALS['wp_store_test_transients'][ 'wps_source_status_' . md5( $source['id'] ) ] = array(
			'state'   => 'error',
			'message' => 'Token <b>wygasł</b>',
		);
		$this->call( 'channel_card', array( $source ) );
		$this->assertStringContainsString( 'wps-channel is-error', $this->output );
		$this->assertStringContainsString( 'Token &lt;b&gt;wygasł&lt;/b&gt;', $this->output );
	}

	/**
	 * Cards show only statistics that the source reports.
	 *
	 * @return void
	 */
	public function test_row_stats_only_contains_reported_values(): void {
		$this->assertSame( array(), $this->call( 'row_stats', array( array() ) ) );
		$zeros = array(
			'rating'          => 0,
			'active_installs' => 0,
			'stars'           => 0,
		);
		$this->assertSame( array(), $this->call( 'row_stats', array( $zeros ) ) );

		$stats = $this->call(
			'row_stats',
			array(
				array(
					'rating'          => 90,
					'num_ratings'     => 1200,
					'active_installs' => 100000,
				),
			)
		);
		$this->assertSame( '★ 4.5 (1,200)', $stats[0] );
		$this->assertStringContainsString( '100,000+', $stats[1] );
		$this->assertCount( 2, $stats );

		$github = $this->call( 'row_stats', array( array( 'stars' => 42 ) ) );
		$this->assertSame( array( '☆ 42' ), $github );
	}

	/**
	 * An out-of-range rating from a malformed API response is ignored.
	 *
	 * @return void
	 */
	public function test_row_stats_ignores_out_of_range_rating(): void {
		$this->assertSame( array(), $this->call( 'row_stats', array( array( 'rating' => 400 ) ) ) );
		$this->assertSame( array(), $this->call( 'row_stats', array( array( 'rating' => -5 ) ) ) );
	}

	/**
	 * Catalog rows render the statistics block only when there are statistics.
	 *
	 * @return void
	 */
	public function test_row_renders_stats_block_only_when_present(): void {
		$item = array(
			'name'        => 'Demo',
			'slug'        => 'demo',
			'author'      => 'Autor',
			'version'     => '1.0.0',
			'description' => 'Opis',
			'image'       => '',
			'tags'        => array(),
			'source'      => 'wordpress.org',
			'repo'        => '',
			'private'     => false,
			'url'         => '',
			'rating'      => 80,
		);
		$this->call( 'row', array( $item, 'plugin' ) );
		$this->assertStringContainsString( 'wps-row-stats', $this->output );
		$this->assertStringContainsString( '★ 4.0', $this->output );

		unset( $item['rating'] );
		$this->call( 'row', array( $item, 'plugin' ) );
		$this->assertStringNotContainsString( 'wps-row-stats', $this->output );
	}
}
