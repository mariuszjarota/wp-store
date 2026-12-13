<?php
/**
 * Transparent selection of the featured picks shown above the catalog.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Chooses which catalog entries are featured and records why.
 *
 * An entry is featured only when it satisfies at least one concrete, verifiable
 * rule: a maintainer-curated pick, popularity, a high rating or recent maintenance.
 * Position in a list is never a reason. The same input always produces the same
 * output, and picks are spread across sources and publishers so that no single
 * provider can crowd out the others.
 */
final class WP_Store_Featured {
	/**
	 * Number of picks: one prominent card plus compact rows.
	 */
	const LIMIT = 3;

	/**
	 * A project counts as maintained when it changed within this many days.
	 */
	const MAINTAINED_DAYS = 90;

	/**
	 * Minimum WordPress.org rating (0-100) for "highly rated".
	 */
	const MIN_RATING = 90;

	/**
	 * Minimum number of WordPress.org ratings behind a "highly rated" score.
	 */
	const MIN_RATINGS = 25;

	/**
	 * GitHub stars at which a project counts as popular.
	 */
	const MIN_STARS = 100;

	/**
	 * Ranking weights. A higher total ranks first.
	 */
	const WEIGHT_EDITORIAL  = 100;
	const WEIGHT_POPULAR    = 40;
	const WEIGHT_RATED      = 25;
	const WEIGHT_MAINTAINED = 20;
	const WEIGHT_NEED       = 15;

	/**
	 * Tags that mark a plugin as useful for a common site need, in matching order.
	 *
	 * @return array Need key => tag slugs.
	 */
	private static function needs() {
		return array(
			'security'    => array( 'security', 'firewall', 'malware', 'two-factor', 'login-security' ),
			'backup'      => array( 'backup', 'backups', 'restore' ),
			'performance' => array( 'cache', 'caching', 'performance', 'speed', 'optimization' ),
			'seo'         => array( 'seo', 'sitemap', 'xml-sitemap' ),
			'forms'       => array( 'forms', 'form', 'contact-form', 'contact-forms' ),
		);
	}

	/**
	 * Reason labels for the common site needs.
	 *
	 * @return array Need key => label.
	 */
	private static function need_labels() {
		return array(
			'security'    => __( 'Polecana do bezpieczeństwa', 'wp-store' ),
			'backup'      => __( 'Przydatna do kopii zapasowych', 'wp-store' ),
			'performance' => __( 'Przydatna do wydajności', 'wp-store' ),
			'seo'         => __( 'Przydatna do SEO', 'wp-store' ),
			'forms'       => __( 'Przydatna do formularzy', 'wp-store' ),
		);
	}

	/**
	 * Maintainer-curated picks.
	 *
	 * Sites and distributions can curate picks with the `wp_store_featured_editorial`
	 * filter, which returns either `slug => label` pairs or a plain list of slugs. A
	 * curated slug is featured whenever a matching entry exists in an enabled source.
	 *
	 * @param string $type Plugin or theme.
	 * @return array Normalized slug => label ('' selects the default label).
	 */
	public static function editorial( $type ) {
		$raw   = apply_filters( 'wp_store_featured_editorial', array(), $type );
		$clean = array();
		if ( ! is_array( $raw ) ) {
			return $clean;
		}
		foreach ( $raw as $slug => $label ) {
			if ( is_int( $slug ) ) {
				$key  = is_string( $label ) ? sanitize_title( $label ) : '';
				$text = '';
			} else {
				$key  = sanitize_title( (string) $slug );
				$text = is_string( $label ) ? sanitize_text_field( $label ) : '';
			}
			if ( '' !== $key ) {
				$clean[ $key ] = $text;
			}
		}
		return $clean;
	}

	/**
	 * Parse a GitHub or WordPress.org date into a Unix timestamp.
	 *
	 * @param mixed $value Date string or timestamp.
	 * @return int|null Null when the value is empty or unreadable.
	 */
	private static function timestamp( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return null;
		}
		$time = strtotime( $value );
		return false === $time ? null : $time;
	}

	/**
	 * Match an entry's tags against the common site needs.
	 *
	 * @param array $item Catalog entry.
	 * @return string Need key, or '' when none matches.
	 */
	private static function need_of( $item ) {
		$tags = array();
		foreach ( isset( $item['tags'] ) && is_array( $item['tags'] ) ? $item['tags'] : array() as $tag ) {
			$tags[] = sanitize_title( (string) $tag );
		}
		foreach ( self::needs() as $need => $keywords ) {
			if ( array_intersect( $keywords, $tags ) ) {
				return $need;
			}
		}
		return '';
	}

	/**
	 * Evaluate one entry against the selection rules.
	 *
	 * @param array  $item      Catalog entry.
	 * @param string $type      Plugin or theme.
	 * @param int    $now       Unix time used to judge freshness.
	 * @param array  $editorial Normalized curated picks.
	 * @return array|null label, detail, signals and score; null when no rule applies.
	 */
	public static function assess( $item, $type, $now, $editorial = array() ) {
		$name = isset( $item['name'] ) ? trim( (string) $item['name'] ) : '';
		$slug = isset( $item['slug'] ) ? sanitize_title( (string) $item['slug'] ) : '';
		if ( '' === $name || '' === $slug ) {
			return null;
		}

		$is_theme  = 'theme' === $type;
		$is_github = isset( $item['source'] ) && 'wordpress.org' !== $item['source'];
		$installs  = isset( $item['active_installs'] ) ? max( 0, (int) $item['active_installs'] ) : 0;
		$stars     = isset( $item['stars'] ) ? max( 0, (int) $item['stars'] ) : 0;
		$rating    = isset( $item['rating'] ) ? max( 0, (int) $item['rating'] ) : 0;
		$ratings   = isset( $item['num_ratings'] ) ? max( 0, (int) $item['num_ratings'] ) : 0;
		$version   = isset( $item['version'] ) ? ltrim( trim( (string) $item['version'] ), 'vV' ) : '';

		// Every rule that applies records its label, evidence and weight here.
		$found = array();

		if ( isset( $editorial[ $slug ] ) ) {
			$found['editorial'] = array(
				'label'   => '' !== $editorial[ $slug ] ? $editorial[ $slug ] : __( 'Wybór WP Store', 'wp-store' ),
				'details' => array(),
				'weight'  => self::WEIGHT_EDITORIAL,
			);
		}

		if ( ! empty( $item['popular'] ) ) {
			/* translators: %s: number of active installations. */
			$evidence         = $installs > 0 ? sprintf( __( '%s+ aktywnych instalacji', 'wp-store' ), number_format_i18n( $installs ) ) : __( 'w rankingu najpopularniejszych WordPress.org', 'wp-store' );
			$found['popular'] = array(
				'label'   => $is_theme ? __( 'Popularny motyw', 'wp-store' ) : __( 'Popularna wtyczka', 'wp-store' ),
				'details' => array( $evidence ),
				'weight'  => self::WEIGHT_POPULAR,
			);
		} elseif ( $is_github && $stars >= self::MIN_STARS ) {
			/* translators: %s: number of GitHub stars. */
			$evidence         = sprintf( __( 'gwiazdki na GitHubie: %s', 'wp-store' ), number_format_i18n( $stars ) );
			$found['popular'] = array(
				'label'   => __( 'Popularny projekt GitHub', 'wp-store' ),
				'details' => array( $evidence ),
				'weight'  => self::WEIGHT_POPULAR,
			);
		}

		if ( $rating >= self::MIN_RATING && $ratings >= self::MIN_RATINGS ) {
			/* translators: 1: average rating out of 5, 2: number of ratings. */
			$evidence       = sprintf( __( 'ocena %1$s/5, liczba opinii: %2$s', 'wp-store' ), number_format_i18n( $rating / 20, 1 ), number_format_i18n( $ratings ) );
			$found['rated'] = array(
				'label'   => $is_theme ? __( 'Wysoko oceniany motyw', 'wp-store' ) : __( 'Wysoko oceniana wtyczka', 'wp-store' ),
				'details' => array( $evidence ),
				'weight'  => self::WEIGHT_RATED,
			);
		}

		$updated = self::timestamp( isset( $item['updated_at'] ) ? $item['updated_at'] : '' );
		// A date well in the future is bad data (or clock skew), not proof of maintenance.
		if ( null !== $updated && $updated > $now + DAY_IN_SECONDS ) {
			$updated = null;
		}
		// A GitHub project must also publish releases: that is what WP Store installs and updates from.
		if ( null !== $updated && ( ! $is_github || '' !== $version ) && $now - $updated <= self::MAINTAINED_DAYS * DAY_IN_SECONDS ) {
			$days = max( 0, (int) floor( ( $now - $updated ) / DAY_IN_SECONDS ) );
			if ( 0 === $days ) {
				$evidence = array( __( 'aktualizacja: dziś', 'wp-store' ) );
			} elseif ( 1 === $days ) {
				$evidence = array( __( 'aktualizacja: wczoraj', 'wp-store' ) );
			} else {
				/* translators: %d: number of days since the last update. */
				$evidence = array( sprintf( __( 'aktualizacja: %d dni temu', 'wp-store' ), $days ) );
			}
			if ( $is_github ) {
				/* translators: %s: release version. */
				$evidence[] = sprintf( __( 'wydanie v%s', 'wp-store' ), $version );
				$label      = __( 'Utrzymywany projekt GitHub', 'wp-store' );
			} else {
				$label = $is_theme ? __( 'Aktywnie utrzymywany motyw', 'wp-store' ) : __( 'Aktywnie utrzymywana wtyczka', 'wp-store' );
			}
			$found['maintained'] = array(
				'label'   => $label,
				'details' => $evidence,
				'weight'  => self::WEIGHT_MAINTAINED,
			);
		}

		// Nothing is featured without at least one concrete reason.
		if ( empty( $found ) ) {
			return null;
		}

		// A matching site need sharpens the label and the rank, but never qualifies an entry alone.
		$need = $is_theme ? '' : self::need_of( $item );
		if ( '' !== $need ) {
			$need_labels   = self::need_labels();
			$found['need'] = array(
				'label'   => $need_labels[ $need ],
				'details' => array(),
				'weight'  => self::WEIGHT_NEED,
			);
		}

		$signals = array();
		$details = array();
		$score   = 0;
		$label   = '';
		foreach ( array( 'editorial', 'need', 'popular', 'rated', 'maintained' ) as $kind ) {
			if ( ! isset( $found[ $kind ] ) ) {
				continue;
			}
			$signals[] = 'need' === $kind ? 'need:' . $need : $kind;
			$details   = array_merge( $details, $found[ $kind ]['details'] );
			$score    += $found[ $kind ]['weight'];
			if ( '' === $label ) {
				$label = $found[ $kind ]['label'];
			}
		}

		return array(
			'label'   => $label,
			'detail'  => implode( ' · ', array_slice( $details, 0, 3 ) ),
			'signals' => $signals,
			'score'   => $score,
		);
	}

	/**
	 * Total order of assessed entries.
	 *
	 * Entries that are not installed come first, then a higher score, more active
	 * installations, an earlier configured source, and finally name, slug and input
	 * position, so that the result never depends on sort stability.
	 *
	 * @param array $left  Entry with 'item' and 'index'.
	 * @param array $right Entry with 'item' and 'index'.
	 * @return int
	 */
	private static function compare( $left, $right ) {
		$a = $left['item'];
		$b = $right['item'];

		$a_installed = ! empty( $a['installed'] );
		$b_installed = ! empty( $b['installed'] );
		if ( $a_installed !== $b_installed ) {
			return $a_installed ? 1 : -1;
		}
		if ( $a['featured']['score'] !== $b['featured']['score'] ) {
			return $b['featured']['score'] <=> $a['featured']['score'];
		}
		$a_installs = isset( $a['active_installs'] ) ? (int) $a['active_installs'] : 0;
		$b_installs = isset( $b['active_installs'] ) ? (int) $b['active_installs'] : 0;
		if ( $a_installs !== $b_installs ) {
			return $b_installs <=> $a_installs;
		}
		$a_order = isset( $a['source_order'] ) ? (int) $a['source_order'] : PHP_INT_MAX;
		$b_order = isset( $b['source_order'] ) ? (int) $b['source_order'] : PHP_INT_MAX;
		if ( $a_order !== $b_order ) {
			return $a_order <=> $b_order;
		}
		$by_name = strcasecmp( (string) $a['name'], (string) $b['name'] );
		if ( 0 !== $by_name ) {
			return $by_name;
		}
		$by_slug = strcmp( (string) $a['slug'], (string) $b['slug'] );
		if ( 0 !== $by_slug ) {
			return $by_slug;
		}
		return $left['index'] <=> $right['index'];
	}

	/**
	 * Select the featured picks.
	 *
	 * Candidates are ranked, then dealt out round-robin across their sources, so the
	 * best entry of every source and publisher is considered before any source gets a
	 * second pick. The first pick is always the best-ranked candidate overall.
	 *
	 * @param array  $candidates Catalog entries.
	 * @param string $type       Plugin or theme.
	 * @param int    $limit      Maximum number of picks.
	 * @param int    $now        Unix time used to judge freshness; null for the current time.
	 * @param array  $editorial  Normalized curated picks.
	 * @return array Entries in display order, each with a 'featured' reason record.
	 */
	public static function select( $candidates, $type, $limit = self::LIMIT, $now = null, $editorial = array() ) {
		$now    = null === $now ? time() : (int) $now;
		$limit  = max( 0, (int) $limit );
		$ranked = array();
		foreach ( array_values( (array) $candidates ) as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$assessment = self::assess( $item, $type, $now, $editorial );
			if ( null === $assessment ) {
				continue;
			}
			$item['featured'] = $assessment;
			$ranked[]         = array(
				'item'  => $item,
				'index' => $index,
			);
		}
		usort( $ranked, array( __CLASS__, 'compare' ) );

		$groups = array();
		foreach ( $ranked as $entry ) {
			$group              = isset( $entry['item']['source'] ) ? (string) $entry['item']['source'] : '';
			$groups[ $group ][] = $entry['item'];
		}

		$picks = array();
		$used  = array();
		$taken = 0;
		while ( $taken < $limit && ! empty( $groups ) ) {
			foreach ( array_keys( $groups ) as $group ) {
				if ( $taken >= $limit ) {
					break;
				}
				$pick = null;
				while ( ! empty( $groups[ $group ] ) ) {
					$candidate = array_shift( $groups[ $group ] );
					$slug      = sanitize_title( (string) $candidate['slug'] );
					if ( ! isset( $used[ $slug ] ) ) {
						$used[ $slug ] = true;
						$pick          = $candidate;
						break;
					}
				}
				if ( null !== $pick ) {
					$picks[] = $pick;
					++$taken;
				}
				if ( empty( $groups[ $group ] ) ) {
					unset( $groups[ $group ] );
				}
			}
		}
		return $picks;
	}
}
