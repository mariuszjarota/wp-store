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
	 * The built-in WP Store mapping resolves its own repository image.
	 *
	 * @return void
	 */
	public function test_self_mapping_resolves_the_wp_store_repository_icon() {
		$GLOBALS['wp_store_test_options']    = array();
		$GLOBALS['wp_store_test_transients'] = array();
		$source                              = WP_Store_Sources::add( 'mariuszjarota' );
		$GLOBALS['wp_store_test_transients'][ 'wps_catalog_' . md5( $source['id'] ) ] = array(
			array(
				'full'  => 'mariuszjarota/wp-store',
				'type'  => 'plugin',
				'image' => 'https://avatars.githubusercontent.com/u/365460294?v=4',
			),
		);

		$this->assertSame(
			'https://avatars.githubusercontent.com/u/365460294?v=4',
			WP_Store_Updater::mapped_icon( WP_Store_Updater::self_mapping() )
		);
	}

	/**
	 * The built-in mapping falls back to the packaged WP Store logo when repository artwork is unavailable.
	 *
	 * @return void
	 */
	public function test_self_mapping_uses_the_bundled_logo_when_repository_image_is_missing() {
		$GLOBALS['wp_store_test_options']    = array();
		$GLOBALS['wp_store_test_transients'] = array();

		$this->assertSame(
			'https://example.test/wp-store/assets/logo.svg',
			WP_Store_Updater::mapped_icon( WP_Store_Updater::self_mapping() )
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
