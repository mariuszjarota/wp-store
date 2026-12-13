<?php
/**
 * Featured picks selection tests.
 *
 * @package WP_Store
 */

use PHPUnit\Framework\TestCase;

/**
 * The featured section must be transparent, deterministic and not tied to one source.
 */
final class WP_Store_Featured_Test extends TestCase {
	/**
	 * Fixed "current" time so freshness rules are reproducible.
	 */
	const NOW = 1790000000;

	/**
	 * Remove filter overrides configured by a test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wp_store_test_filter_values'] );
	}

	/**
	 * Build a catalog entry as the catalog view hands it to the selection.
	 *
	 * @param array $overrides Fields to change.
	 * @return array
	 */
	private function item( array $overrides = array() ) {
		return array_merge(
			array(
				'name'            => 'Sample',
				'slug'            => 'sample',
				'source'          => 'wordpress.org',
				'version'         => '1.0.0',
				'description'     => 'A sample.',
				'tags'            => array(),
				'installed'       => false,
				'source_order'    => 99,
				'active_installs' => 0,
			),
			$overrides
		);
	}

	/**
	 * ISO date a number of days before the fixed current time.
	 *
	 * @param int $days Days ago.
	 * @return string
	 */
	private function days_ago( $days ) {
		return gmdate( 'Y-m-d\TH:i:s\Z', self::NOW - $days * DAY_IN_SECONDS );
	}

	/**
	 * Slugs of a selection, in order.
	 *
	 * @param array $picks Selection.
	 * @return array
	 */
	private function slugs( array $picks ) {
		return array_column( $picks, 'slug' );
	}

	/**
	 * A plugin in WordPress.org's popularity ranking is featured and says so.
	 *
	 * @return void
	 */
	public function test_popular_wordpress_org_plugin_is_featured_with_install_count() {
		$result = WP_Store_Featured::assess(
			$this->item(
				array(
					'popular'         => true,
					'active_installs' => 200000,
				)
			),
			'plugin',
			self::NOW
		);

		$this->assertSame( 'Popularna wtyczka', $result['label'] );
		$this->assertSame( '200,000+ aktywnych instalacji', $result['detail'] );
		$this->assertSame( array( 'popular' ), $result['signals'] );
		$this->assertSame( WP_Store_Featured::WEIGHT_POPULAR, $result['score'] );
	}

	/**
	 * Without a usable install count the reason still names the ranking it comes from.
	 *
	 * @return void
	 */
	public function test_popular_entry_without_install_count_names_the_ranking() {
		$result = WP_Store_Featured::assess( $this->item( array( 'popular' => true ) ), 'plugin', self::NOW );

		$this->assertSame( 'w rankingu najpopularniejszych WordPress.org', $result['detail'] );
	}

	/**
	 * Themes get theme wording.
	 *
	 * @return void
	 */
	public function test_popular_theme_uses_theme_wording() {
		$result = WP_Store_Featured::assess( $this->item( array( 'popular' => true ) ), 'theme', self::NOW );

		$this->assertSame( 'Popularny motyw', $result['label'] );
	}

	/**
	 * GitHub popularity is judged by stars, with a hard threshold.
	 *
	 * @return void
	 */
	public function test_github_project_needs_enough_stars_to_be_popular() {
		$popular = WP_Store_Featured::assess(
			$this->item(
				array(
					'source' => 'src_a',
					'stars'  => 100,
				)
			),
			'plugin',
			self::NOW
		);
		$below   = WP_Store_Featured::assess(
			$this->item(
				array(
					'source' => 'src_a',
					'stars'  => 99,
				)
			),
			'plugin',
			self::NOW
		);

		$this->assertSame( 'Popularny projekt GitHub', $popular['label'] );
		$this->assertSame( 'gwiazdki na GitHubie: 100', $popular['detail'] );
		$this->assertNull( $below, 'stars below the threshold are not a reason' );
	}

	/**
	 * Stars never make a WordPress.org entry popular: that source has its own measure.
	 *
	 * @return void
	 */
	public function test_stars_are_ignored_for_wordpress_org_entries() {
		$this->assertNull( WP_Store_Featured::assess( $this->item( array( 'stars' => 5000 ) ), 'plugin', self::NOW ) );
	}

	/**
	 * A high average only counts when enough people gave it.
	 *
	 * @return void
	 */
	public function test_high_rating_requires_enough_ratings() {
		$rated   = WP_Store_Featured::assess(
			$this->item(
				array(
					'rating'      => 96,
					'num_ratings' => 30,
				)
			),
			'plugin',
			self::NOW
		);
		$few     = WP_Store_Featured::assess(
			$this->item(
				array(
					'rating'      => 100,
					'num_ratings' => 24,
				)
			),
			'plugin',
			self::NOW
		);
		$average = WP_Store_Featured::assess(
			$this->item(
				array(
					'rating'      => 89,
					'num_ratings' => 500,
				)
			),
			'plugin',
			self::NOW
		);

		$this->assertSame( 'Wysoko oceniana wtyczka', $rated['label'] );
		$this->assertSame( 'ocena 4.8/5, liczba opinii: 30', $rated['detail'] );
		$this->assertNull( $few );
		$this->assertNull( $average );
	}

	/**
	 * Recent updates mark a WordPress.org plugin as maintained, up to and including the limit.
	 *
	 * @return void
	 */
	public function test_recent_update_marks_wordpress_org_plugin_as_maintained() {
		$recent   = WP_Store_Featured::assess( $this->item( array( 'updated_at' => $this->days_ago( 10 ) ) ), 'plugin', self::NOW );
		$boundary = WP_Store_Featured::assess( $this->item( array( 'updated_at' => $this->days_ago( 90 ) ) ), 'plugin', self::NOW );
		$stale    = WP_Store_Featured::assess( $this->item( array( 'updated_at' => $this->days_ago( 91 ) ) ), 'plugin', self::NOW );

		$this->assertSame( 'Aktywnie utrzymywana wtyczka', $recent['label'] );
		$this->assertSame( 'aktualizacja: 10 dni temu', $recent['detail'] );
		$this->assertNotNull( $boundary );
		$this->assertNull( $stale, 'an abandoned project is never featured for maintenance' );
	}

	/**
	 * Today and yesterday read naturally instead of "0 dni temu".
	 *
	 * @return void
	 */
	public function test_update_age_wording_for_today_and_yesterday() {
		$today     = WP_Store_Featured::assess( $this->item( array( 'updated_at' => $this->days_ago( 0 ) ) ), 'plugin', self::NOW );
		$yesterday = WP_Store_Featured::assess( $this->item( array( 'updated_at' => $this->days_ago( 1 ) ) ), 'plugin', self::NOW );

		$this->assertSame( 'aktualizacja: dziś', $today['detail'] );
		$this->assertSame( 'aktualizacja: wczoraj', $yesterday['detail'] );
	}

	/**
	 * WordPress.org reports dates in its own format; they must be understood too.
	 *
	 * @return void
	 */
	public function test_wordpress_org_date_format_is_understood() {
		$date   = gmdate( 'Y-m-d g:ia', self::NOW - 3 * DAY_IN_SECONDS ) . ' GMT';
		$result = WP_Store_Featured::assess( $this->item( array( 'updated_at' => $date ) ), 'plugin', self::NOW );

		$this->assertSame( 'aktualizacja: 3 dni temu', $result['detail'] );
	}

	/**
	 * A GitHub project without a published release cannot be installed by WP Store, so
	 * recent pushes alone do not make it a recommendation.
	 *
	 * @return void
	 */
	public function test_github_project_needs_a_release_to_count_as_maintained() {
		$base = array(
			'source'     => 'src_a',
			'updated_at' => $this->days_ago( 5 ),
		);

		$without = WP_Store_Featured::assess( $this->item( array_merge( $base, array( 'version' => '' ) ) ), 'plugin', self::NOW );
		$with    = WP_Store_Featured::assess( $this->item( array_merge( $base, array( 'version' => 'v1.2.0' ) ) ), 'plugin', self::NOW );

		$this->assertNull( $without );
		$this->assertSame( 'Utrzymywany projekt GitHub', $with['label'] );
		$this->assertSame( 'aktualizacja: 5 dni temu · wydanie v1.2.0', $with['detail'] );
	}

	/**
	 * Dates that cannot be real evidence never qualify an entry.
	 *
	 * @return void
	 */
	public function test_future_missing_and_unreadable_dates_are_not_evidence() {
		foreach ( array( '2099-01-01T00:00:00Z', 'not a date', '', '   ' ) as $date ) {
			$this->assertNull( WP_Store_Featured::assess( $this->item( array( 'updated_at' => $date ) ), 'plugin', self::NOW ), var_export( $date, true ) );
		}
		$this->assertNull( WP_Store_Featured::assess( $this->item(), 'plugin', self::NOW ), 'no date at all' );

		$skew = WP_Store_Featured::assess( $this->item( array( 'updated_at' => gmdate( 'Y-m-d\TH:i:s\Z', self::NOW + HOUR_IN_SECONDS ) ) ), 'plugin', self::NOW );
		$this->assertSame( 'aktualizacja: dziś', $skew['detail'], 'small clock skew is tolerated' );
	}

	/**
	 * Maintainer picks qualify on their own, with a custom or a default label.
	 *
	 * @return void
	 */
	public function test_editorial_pick_qualifies_alone_and_uses_its_label() {
		$custom  = WP_Store_Featured::assess( $this->item(), 'plugin', self::NOW, array( 'sample' => 'Wybor redakcji' ) );
		$default = WP_Store_Featured::assess( $this->item(), 'plugin', self::NOW, array( 'sample' => '' ) );

		$this->assertSame( 'Wybor redakcji', $custom['label'] );
		$this->assertSame( array( 'editorial' ), $custom['signals'] );
		$this->assertSame( WP_Store_Featured::WEIGHT_EDITORIAL, $custom['score'] );
		$this->assertSame( 'Wybór WP Store', $default['label'] );
	}

	/**
	 * A matching need never qualifies an entry by itself.
	 *
	 * @return void
	 */
	public function test_site_need_alone_does_not_qualify() {
		$this->assertNull( WP_Store_Featured::assess( $this->item( array( 'tags' => array( 'security', 'backup' ) ) ), 'plugin', self::NOW ) );
	}

	/**
	 * A matching need sharpens the label and raises the rank of an entry that already qualifies.
	 *
	 * @return void
	 */
	public function test_site_need_sharpens_label_and_rank() {
		$plain    = WP_Store_Featured::assess( $this->item( array( 'popular' => true ) ), 'plugin', self::NOW );
		$security = WP_Store_Featured::assess(
			$this->item(
				array(
					'popular' => true,
					'tags'    => array( 'login', 'security' ),
				)
			),
			'plugin',
			self::NOW
		);
		$backup   = WP_Store_Featured::assess(
			$this->item(
				array(
					'popular' => true,
					'tags'    => array( 'backups' ),
				)
			),
			'plugin',
			self::NOW
		);

		$this->assertSame( 'Polecana do bezpieczeństwa', $security['label'] );
		$this->assertSame( array( 'need:security', 'popular' ), $security['signals'] );
		$this->assertSame( $plain['score'] + WP_Store_Featured::WEIGHT_NEED, $security['score'] );
		$this->assertSame( 'Przydatna do kopii zapasowych', $backup['label'] );
	}

	/**
	 * Themes are not matched against plugin needs.
	 *
	 * @return void
	 */
	public function test_themes_do_not_get_site_need_labels() {
		$result = WP_Store_Featured::assess(
			$this->item(
				array(
					'popular' => true,
					'tags'    => array( 'security' ),
				)
			),
			'theme',
			self::NOW
		);

		$this->assertSame( 'Popularny motyw', $result['label'] );
		$this->assertSame( array( 'popular' ), $result['signals'] );
	}

	/**
	 * An editorial pick still names the need it serves, but its own label comes first.
	 *
	 * @return void
	 */
	public function test_editorial_label_takes_precedence_over_need_label() {
		$result = WP_Store_Featured::assess( $this->item( array( 'tags' => array( 'seo' ) ) ), 'plugin', self::NOW, array( 'sample' => 'Wybor redakcji' ) );

		$this->assertSame( 'Wybor redakcji', $result['label'] );
		$this->assertSame( array( 'editorial', 'need:seo' ), $result['signals'] );
	}

	/**
	 * Entries that cannot be identified or shown are never featured.
	 *
	 * @return void
	 */
	public function test_entries_without_name_or_slug_are_skipped() {
		$this->assertNull(
			WP_Store_Featured::assess(
				$this->item(
					array(
						'popular' => true,
						'name'    => '  ',
					)
				),
				'plugin',
				self::NOW
			)
		);
		$this->assertNull(
			WP_Store_Featured::assess(
				$this->item(
					array(
						'popular' => true,
						'slug'    => '',
					)
				),
				'plugin',
				self::NOW
			)
		);
	}

	/**
	 * The supporting text stays short: at most three facts.
	 *
	 * @return void
	 */
	public function test_detail_lists_at_most_three_facts() {
		$result = WP_Store_Featured::assess(
			$this->item(
				array(
					'source'      => 'src_a',
					'stars'       => 500,
					'rating'      => 98,
					'num_ratings' => 40,
					'updated_at'  => $this->days_ago( 3 ),
					'version'     => '2.0.0',
				)
			),
			'plugin',
			self::NOW
		);

		$this->assertSame( 'gwiazdki na GitHubie: 500 · ocena 4.9/5, liczba opinii: 40 · aktualizacja: 3 dni temu', $result['detail'] );
		$this->assertSame( array( 'popular', 'rated', 'maintained' ), $result['signals'] );
	}

	/**
	 * Nothing is featured merely because it exists.
	 *
	 * @return void
	 */
	public function test_nothing_is_featured_without_a_reason() {
		$candidates = array(
			$this->item( array( 'slug' => 'one' ) ),
			$this->item(
				array(
					'slug'   => 'two',
					'source' => 'src_a',
					'stars'  => 3,
				)
			),
		);

		$this->assertSame( array(), WP_Store_Featured::select( $candidates, 'plugin', 3, self::NOW ) );
		$this->assertSame( array(), WP_Store_Featured::select( array(), 'plugin', 3, self::NOW ) );
	}

	/**
	 * Every pick carries the reason it was chosen.
	 *
	 * @return void
	 */
	public function test_every_pick_carries_a_reason() {
		$picks = WP_Store_Featured::select( array( $this->item( array( 'popular' => true ) ) ), 'plugin', 3, self::NOW );

		$this->assertCount( 1, $picks );
		$this->assertSame( 'Popularna wtyczka', $picks[0]['featured']['label'] );
	}

	/**
	 * The section is never limited to one source: the best entry of each source is
	 * considered before any source gets a second pick.
	 *
	 * @return void
	 */
	public function test_picks_are_spread_across_sources() {
		$candidates = array(
			$this->item(
				array(
					'name'       => 'Alpha',
					'slug'       => 'alpha',
					'source'     => 'src_a',
					'stars'      => 500,
					'updated_at' => $this->days_ago( 5 ),
				)
			),
			$this->item(
				array(
					'name'   => 'Beta',
					'slug'   => 'beta',
					'source' => 'src_a',
					'stars'  => 400,
				)
			),
			$this->item(
				array(
					'name'            => 'Gamma',
					'slug'            => 'gamma',
					'popular'         => true,
					'active_installs' => 1000,
				)
			),
		);

		$this->assertSame( array( 'alpha', 'gamma', 'beta' ), $this->slugs( WP_Store_Featured::select( $candidates, 'plugin', 3, self::NOW ) ) );
		$this->assertSame( array( 'alpha', 'gamma' ), $this->slugs( WP_Store_Featured::select( $candidates, 'plugin', 2, self::NOW ) ) );
	}

	/**
	 * The strongest candidate overall always leads, whatever its source.
	 *
	 * @return void
	 */
	public function test_best_candidate_leads_even_when_it_comes_from_wordpress_org() {
		$candidates = array(
			$this->item(
				array(
					'slug'   => 'github-one',
					'source' => 'src_a',
					'stars'  => 150,
				)
			),
			$this->item(
				array(
					'slug'            => 'org-star',
					'popular'         => true,
					'active_installs' => 900000,
					'rating'          => 98,
					'num_ratings'     => 900,
				)
			),
		);

		$this->assertSame( array( 'org-star', 'github-one' ), $this->slugs( WP_Store_Featured::select( $candidates, 'plugin', 3, self::NOW ) ) );
	}

	/**
	 * Different GitHub publishers are different groups, so one publisher cannot crowd out another.
	 *
	 * @return void
	 */
	public function test_picks_are_spread_across_publishers() {
		$candidates = array(
			$this->item(
				array(
					'slug'   => 'a-one',
					'name'   => 'A One',
					'source' => 'src_a',
					'stars'  => 900,
				)
			),
			$this->item(
				array(
					'slug'   => 'a-two',
					'name'   => 'A Two',
					'source' => 'src_a',
					'stars'  => 800,
				)
			),
			$this->item(
				array(
					'slug'   => 'b-one',
					'name'   => 'B One',
					'source' => 'src_b',
					'stars'  => 200,
				)
			),
		);

		$this->assertSame( array( 'a-one', 'b-one', 'a-two' ), $this->slugs( WP_Store_Featured::select( $candidates, 'plugin', 3, self::NOW ) ) );
	}

	/**
	 * A single source with enough qualifying entries still fills the section.
	 *
	 * @return void
	 */
	public function test_single_source_fills_all_slots() {
		$candidates = array();
		foreach ( array( 'one', 'two', 'three', 'four' ) as $index => $slug ) {
			$candidates[] = $this->item(
				array(
					'slug'   => $slug,
					'name'   => ucfirst( $slug ),
					'source' => 'src_a',
					'stars'  => 500 - $index,
				)
			);
		}

		// Equal scores are ordered by name, never by input position.
		$this->assertSame( array( 'four', 'one', 'three' ), $this->slugs( WP_Store_Featured::select( $candidates, 'plugin', 3, self::NOW ) ) );
	}

	/**
	 * The same plugin offered by two sources is featured once.
	 *
	 * @return void
	 */
	public function test_duplicate_slug_is_featured_once() {
		$candidates = array(
			$this->item(
				array(
					'slug'   => 'twin',
					'source' => 'src_a',
					'stars'  => 500,
				)
			),
			$this->item(
				array(
					'slug'            => 'twin',
					'popular'         => true,
					'active_installs' => 10,
				)
			),
			$this->item(
				array(
					'slug'            => 'other',
					'popular'         => true,
					'active_installs' => 5,
				)
			),
		);

		$slugs = $this->slugs( WP_Store_Featured::select( $candidates, 'plugin', 3, self::NOW ) );
		sort( $slugs );

		$this->assertSame( array( 'other', 'twin' ), $slugs );
	}

	/**
	 * Entries the person has not installed yet are offered before installed ones.
	 *
	 * @return void
	 */
	public function test_not_installed_entries_rank_before_installed_ones() {
		$candidates = array(
			$this->item(
				array(
					'slug'            => 'installed-hit',
					'popular'         => true,
					'active_installs' => 9000000,
					'installed'       => true,
				)
			),
			$this->item(
				array(
					'slug'            => 'new-one',
					'popular'         => true,
					'active_installs' => 1000,
				)
			),
		);

		$this->assertSame( array( 'new-one', 'installed-hit' ), $this->slugs( WP_Store_Featured::select( $candidates, 'plugin', 3, self::NOW ) ) );
	}

	/**
	 * Maintainer picks outrank algorithmic ones.
	 *
	 * @return void
	 */
	public function test_editorial_pick_outranks_popularity() {
		$candidates = array(
			$this->item(
				array(
					'slug'            => 'giant',
					'popular'         => true,
					'active_installs' => 5000000,
				)
			),
			$this->item(
				array(
					'slug' => 'chosen',
					'name' => 'Chosen',
				)
			),
		);

		$picks = WP_Store_Featured::select( $candidates, 'plugin', 3, self::NOW, array( 'chosen' => '' ) );

		$this->assertSame( array( 'chosen', 'giant' ), $this->slugs( $picks ) );
	}

	/**
	 * The same entries give the same picks whatever order they arrive in.
	 *
	 * @return void
	 */
	public function test_selection_is_deterministic_for_equal_candidates() {
		$candidates = array(
			$this->item(
				array(
					'slug'    => 'beta',
					'name'    => 'Beta',
					'popular' => true,
				)
			),
			$this->item(
				array(
					'slug'    => 'alpha',
					'name'    => 'Alpha',
					'popular' => true,
				)
			),
			$this->item(
				array(
					'slug'    => 'gamma',
					'name'    => 'Gamma',
					'popular' => true,
				)
			),
		);

		$expected = array( 'alpha', 'beta', 'gamma' );
		$this->assertSame( $expected, $this->slugs( WP_Store_Featured::select( $candidates, 'plugin', 3, self::NOW ) ) );
		$this->assertSame( $expected, $this->slugs( WP_Store_Featured::select( array_reverse( $candidates ), 'plugin', 3, self::NOW ) ) );
		$this->assertSame( $expected, $this->slugs( WP_Store_Featured::select( array( $candidates[1], $candidates[2], $candidates[0] ), 'plugin', 3, self::NOW ) ) );
	}

	/**
	 * The configured GitHub source order breaks ties between otherwise equal entries.
	 *
	 * @return void
	 */
	public function test_configured_source_order_breaks_ties() {
		$candidates = array(
			$this->item(
				array(
					'slug'         => 'from-b',
					'name'         => 'Aaa',
					'source'       => 'src_b',
					'source_order' => 1,
					'stars'        => 300,
				)
			),
			$this->item(
				array(
					'slug'         => 'from-a',
					'name'         => 'Zzz',
					'source'       => 'src_a',
					'source_order' => 0,
					'stars'        => 300,
				)
			),
		);

		$this->assertSame( array( 'from-a', 'from-b' ), $this->slugs( WP_Store_Featured::select( $candidates, 'plugin', 3, self::NOW ) ) );
	}

	/**
	 * Degenerate input never breaks the page.
	 *
	 * @return void
	 */
	public function test_zero_limit_and_malformed_candidates_are_safe() {
		$valid = $this->item( array( 'popular' => true ) );

		$this->assertSame( array(), WP_Store_Featured::select( array( $valid ), 'plugin', 0, self::NOW ) );
		$this->assertSame( array(), WP_Store_Featured::select( array( $valid ), 'plugin', -4, self::NOW ) );
		$picks = WP_Store_Featured::select( array( null, 'text', 5, $valid ), 'plugin', 3, self::NOW );
		$this->assertSame( array( 'sample' ), $this->slugs( $picks ) );
	}

	/**
	 * Curated picks from the filter are normalized and unusable values dropped.
	 *
	 * @return void
	 */
	public function test_editorial_filter_values_are_normalized() {
		$GLOBALS['wp_store_test_filter_values']['wp_store_featured_editorial'] = array(
			'good-plugin' => '  Editors choice ',
			0             => 'plain-slug',
			5             => 'third',
			'no-label'    => array(),
			''            => 'dropped',
			7             => 123,
		);

		$this->assertSame(
			array(
				'good-plugin' => 'Editors choice',
				'plain-slug'  => '',
				'third'       => '',
				'no-label'    => '',
			),
			WP_Store_Featured::editorial( 'plugin' )
		);
	}

	/**
	 * A filter returning something other than a list disables curation instead of failing.
	 *
	 * @return void
	 */
	public function test_editorial_filter_with_invalid_value_yields_no_picks() {
		$GLOBALS['wp_store_test_filter_values']['wp_store_featured_editorial'] = 'not-an-array';
		$this->assertSame( array(), WP_Store_Featured::editorial( 'plugin' ) );

		unset( $GLOBALS['wp_store_test_filter_values'] );
		$this->assertSame( array(), WP_Store_Featured::editorial( 'theme' ), 'nothing is curated by default' );
	}
}
