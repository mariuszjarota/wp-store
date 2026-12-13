<?php
/**
 * Updates notification badge regression tests (#88).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Ensure the Updates badge reflects the current pending-update count.
 */
final class WP_Store_Update_Badge_Test extends TestCase {
	/**
	 * Render the badge through the same helper used by the sidebar.
	 *
	 * @param int $count Pending updates.
	 * @return string
	 */
	private function render_badge( $count ) {
		$method = new ReflectionMethod( 'WP_Store_Views', 'update_badge' );
		$method->setAccessible( true );
		ob_start();
		$method->invoke( null, $count );
		return (string) ob_get_clean();
	}

	/**
	 * A zero count must not produce a notification element.
	 *
	 * @return void
	 */
	public function test_zero_updates_hide_the_badge(): void {
		$this->assertSame( '', $this->render_badge( 0 ) );
	}

	/**
	 * A positive count is displayed accurately and accessibly.
	 *
	 * @return void
	 */
	public function test_positive_update_count_is_displayed(): void {
		$badge = $this->render_badge( 3 );

		$this->assertStringContainsString( 'class="wps-badge"', $badge );
		$this->assertStringContainsString( 'Dostępne aktualizacje: 3', $badge );
		$this->assertStringContainsString( '>3</b>', $badge );
	}

	/**
	 * The badge disappears again when the count returns to zero.
	 *
	 * @return void
	 */
	public function test_badge_tracks_count_changes_back_to_zero(): void {
		$this->assertNotSame( '', $this->render_badge( 2 ) );
		$this->assertSame( '', $this->render_badge( 0 ) );
	}

	/**
	 * Negative input is normalized to zero and never shown.
	 *
	 * @return void
	 */
	public function test_negative_count_is_not_displayed(): void {
		$this->assertSame( '', $this->render_badge( -1 ) );
	}
}
