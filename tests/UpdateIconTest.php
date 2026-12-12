<?php
/**
 * Update list icon tests (#38).
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * Update offers carry icons that the update list must pick safely.
 */
final class WP_Store_Update_Icon_Test extends TestCase {
	/**
	 * The sharpest available HTTPS icon wins.
	 *
	 * @return void
	 */
	public function test_best_https_icon_is_chosen(): void {
		$offer = (object) array(
			'icons' => array(
				'1x'      => 'https://ps.w.org/x/icon-128.png',
				'2x'      => 'https://ps.w.org/x/icon-256.png',
				'default' => 'https://s.w.org/default.png',
			),
		);

		$this->assertSame( 'https://ps.w.org/x/icon-256.png', WP_Store_Updater::offer_icon( $offer ) );
		$this->assertSame(
			'https://ps.w.org/x/icon.svg',
			WP_Store_Updater::offer_icon(
				array(
					'icons' => array(
						'svg' => 'https://ps.w.org/x/icon.svg',
						'2x'  => 'https://ps.w.org/x/a.png',
					),
				)
			)
		);
	}

	/**
	 * Insecure or missing icons fall back to the letter glyph (empty string).
	 *
	 * @return void
	 */
	public function test_unsafe_or_missing_icons_are_ignored(): void {
		$this->assertSame(
			'',
			WP_Store_Updater::offer_icon(
				(object) array(
					'icons' => array(
						'1x' => 'http://insecure.example/i.png',
						'2x' => 'javascript:alert(1)',
					),
				)
			)
		);
		$this->assertSame( '', WP_Store_Updater::offer_icon( (object) array() ) );
		$this->assertSame( '', WP_Store_Updater::offer_icon( array( 'icons' => 'not-an-array' ) ) );
	}
}
