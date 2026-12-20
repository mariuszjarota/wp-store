<?php
/**
 * WP-Store administration views (App Store inspired interface).
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the catalog, installed, updates, sources and settings screens.
 */
final class WP_Store_Views {
	/**
	 * Per-request lookup of installed plugins and themes.
	 *
	 * @var array
	 */
	private static $index = array();

	/**
	 * Tabs: key => label, icon, group.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'plugins'   => array( __( 'Wtyczki', 'wp-store' ), 'plugins', 1 ),
			'themes'    => array( __( 'Motywy', 'wp-store' ), 'themes', 1 ),
			'installed' => array( __( 'Zainstalowane', 'wp-store' ), 'installed', 2 ),
			'updates'   => array( __( 'Aktualizacje', 'wp-store' ), 'updates', 2 ),
			'sources'   => array( __( 'Źródła', 'wp-store' ), 'sources', 3 ),
			'settings'  => array( __( 'Ustawienia', 'wp-store' ), 'settings', 3 ),
		);
	}

	/**
	 * Navigation group labels, keyed by the group number used in tabs().
	 *
	 * @return array
	 */
	private static function groups() {
		return array(
			1 => __( 'Odkrywaj', 'wp-store' ),
			2 => __( 'Biblioteka', 'wp-store' ),
			3 => __( 'Zarządzaj', 'wp-store' ),
		);
	}

	/**
	 * SVG icon paths (24x24 grid, stroke based).
	 *
	 * @return array
	 */
	private static function icons() {
		return array(
			'plugins'   => '<path d="M12 3 4.5 7v10L12 21l7.5-4V7z"/><path d="M4.5 7 12 11l7.5-4M12 11v10"/>',
			'themes'    => '<path d="M19 4.5 9.5 14"/><path d="M9.5 14c-2.6-.4-4.5 1.2-4.5 3.6 0 1.1-.7 2-1.6 2.4 3.4.8 8.1.4 8.6-3.1"/><path d="m14.5 9 .9.9"/>',
			'installed' => '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.8 2.8L16.5 9.5"/>',
			'updates'   => '<path d="M20 12a8 8 0 1 1-2.4-5.7"/><path d="M20 4v4.5h-4.5"/>',
			'sources'   => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
			'settings'  => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
			'search'    => '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>',
			'check'     => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
			'grip'      => '<circle cx="9" cy="6" r="1.2"/><circle cx="15" cy="6" r="1.2"/><circle cx="9" cy="12" r="1.2"/><circle cx="15" cy="12" r="1.2"/><circle cx="9" cy="18" r="1.2"/><circle cx="15" cy="18" r="1.2"/>',
			'lock'      => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
			'key'       => '<circle cx="8" cy="15" r="4"/><path d="m11 12 8-8M16 7l2.5 2.5M14 9l2 2"/>',
			'more'      => '<circle cx="5" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="19" cy="12" r="1.4"/>',
			'up'        => '<path d="m6 14 6-6 6 6"/>',
			'down'      => '<path d="m6 10 6 6 6-6"/>',
			'close'     => '<path d="M6 6l12 12M18 6 6 18"/>',
			'alert'     => '<path d="M12 3.5 2.8 19.5h18.4z"/><path d="M12 10v4.5M12 17.2v.1"/>',
			'github'    => '<circle cx="6" cy="6" r="2.2"/><circle cx="6" cy="18" r="2.2"/><circle cx="18" cy="9" r="2.2"/><path d="M6 8.2v7.6M18 11.2c0 3-3 3.3-6 3.6-2.5.3-4 .8-5.4 1.7"/>',
			'wordpress' => '<circle cx="12" cy="12" r="9"/><path d="M4 9.5h4.2M7 9.5l3.8 9.3 2.7-6.8M13.5 12 11 9.5h6.5"/>',
		);
	}

	/**
	 * Output an inline icon. The markup is a static developer-defined constant.
	 *
	 * @param string $name  Icon name.
	 * @param string $class Extra CSS class.
	 * @return void
	 */
	private static function icon( $name, $class = '' ) {
		$icons = self::icons();
		$paths = isset( $icons[ $name ] ) ? $icons[ $name ] : '';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup; only the class name is dynamic and it is escaped.
		echo '<svg class="wps-i ' . esc_attr( $class ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
	}

	/**
	 * Two gradient colors derived from a name, for icons and hero cards.
	 *
	 * @param string $seed Seed text.
	 * @return string Inline custom properties.
	 */
	private static function palette( $seed ) {
		$hue = abs( crc32( strtolower( (string) $seed ) ) ) % 360;
		return '--wps-g1:hsl(' . $hue . ' 72% 56%);--wps-g2:hsl(' . ( ( $hue + 38 ) % 360 ) . ' 78% 44%)';
	}

	/**
	 * First letter of a name, upper-cased.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function initial( $name ) {
		$name = trim( (string) $name );
		if ( '' === $name ) {
			return '•';
		}
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : strtoupper( substr( $name, 0, 1 ) );
	}

	/**
	 * Output an app icon: artwork when available, otherwise a gradient glyph.
	 *
	 * @param string $name  Resource name.
	 * @param string $image Image URL.
	 * @param string $class Extra class.
	 * @return void
	 */
	private static function app_icon( $name, $image, $class = '' ) {
		if ( '' !== $image ) {
			echo '<span class="wps-icon ' . esc_attr( $class ) . '"><img src="' . esc_url( $image ) . '" alt="" loading="lazy" decoding="async"></span>';
			return;
		}
		echo '<span class="wps-icon wps-icon--glyph ' . esc_attr( $class ) . '" style="' . esc_attr( self::palette( $name ) ) . '" aria-hidden="true">' . esc_html( self::initial( $name ) ) . '</span>';
	}

	/**
	 * Build a link to a WP Store screen.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	private static function url( $args ) {
		return add_query_arg( array_merge( array( 'page' => 'wp-store' ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Number of pending updates by type.
	 *
	 * @return array
	 */
	private static function update_counts() {
		if ( ! function_exists( 'wp_get_update_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}
		$data = wp_get_update_data();
		return array(
			'plugins' => isset( $data['counts']['plugins'] ) ? absint( $data['counts']['plugins'] ) : 0,
			'themes'  => isset( $data['counts']['themes'] ) ? absint( $data['counts']['themes'] ) : 0,
			'core'    => isset( $data['counts']['wordpress'] ) ? absint( $data['counts']['wordpress'] ) : 0,
		);
	}

	/**
	 * Resolve an installed plugin's authoritative update mapping.
	 *
	 * WP Store uses a built-in mapping rather than a persisted manifest entry.
	 *
	 * @param string $plugin_file Installed plugin basename.
	 * @return array|null
	 */
	private static function plugin_update_mapping( $plugin_file ) {
		$self_mapping = WP_Store_Updater::self_mapping();
		if ( isset( $self_mapping['plugin_file'] ) && $plugin_file === $self_mapping['plugin_file'] ) {
			return $self_mapping;
		}
		return WP_Store_Manifest::by_file( $plugin_file );
	}

	/**
	 * Build the Updates row from the installed header and the selected update offer.
	 *
	 * @param string $plugin_file Installed plugin basename.
	 * @param object $offer       WordPress update transient offer.
	 * @param array  $installed   Installed plugin header data.
	 * @return array
	 */
	private static function plugin_update_row( $plugin_file, $offer, $installed ) {
		$mapping          = self::plugin_update_mapping( $plugin_file );
		$cached           = is_array( $mapping ) ? WP_Store_Updater::cached_offer( $mapping ) : false;
		$is_self_mapping  = is_array( $mapping ) && '__self' === $mapping['source_id'];
		$is_github_update = ! empty( $offer->_wp_store_source ) || $is_self_mapping;

		return array(
			'type'    => 'plugin',
			'file'    => $plugin_file,
			'name'    => $installed['Name'],
			'from'    => $installed['Version'],
			'to'      => isset( $offer->new_version ) ? (string) $offer->new_version : '',
			'source'  => self::source_label( $mapping, $is_github_update ? 'GitHub' : 'WordPress.org' ),
			'url'     => isset( $offer->url ) ? (string) $offer->url : '',
			'notes'   => is_array( $cached ) && ! empty( $cached['notes'] ) ? $cached['notes'] : '',
			'icon'    => WP_Store_Updater::mapped_icon( $mapping, WP_Store_Updater::offer_icon( $offer ) ),
			'compat'  => self::compat( $offer ),
			'preview' => '',
		);
	}

	/**
	 * Build the stable index key for one configured GitHub repository.
	 *
	 * @param string $source_id Source identifier.
	 * @param string $repo_full_name Canonical owner/repository.
	 * @return string
	 */
	private static function repository_index_key( $source_id, $repo_full_name ) {
		return '__wp_store_repo_' . md5( strtolower( trim( (string) $source_id ) . '|' . trim( (string) $repo_full_name ) ) );
	}

	/**
	 * Lookup of installed resources by slug and canonical source identity.
	 *
	 * @param string $type Plugin or theme.
	 * @return array
	 */
	private static function installed_index( $type ) {
		if ( isset( self::$index[ $type ] ) ) {
			return self::$index[ $type ];
		}
		$map     = array();
		$plugins = array();
		if ( 'plugin' === $type ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$updates  = get_site_transient( 'update_plugins' );
			$response = is_object( $updates ) && ! empty( $updates->response ) ? (array) $updates->response : array();
			$plugins  = get_plugins();
			foreach ( $plugins as $file => $data ) {
				$slug = '.' === dirname( $file ) ? sanitize_title( basename( $file, '.php' ) ) : sanitize_title( dirname( $file ) );
				if ( isset( $map[ $slug ] ) ) {
					continue;
				}
				$map[ $slug ] = array(
					'file'    => $file,
					'active'  => is_plugin_active( $file ),
					'update'  => isset( $response[ $file ] ),
					'version' => isset( $data['Version'] ) ? $data['Version'] : '',
				);
			}
			// Preserve the exact self plugin file even if another root-level plugin
			// produces the same derived slug and wins the normal slug index.
			$self_file = WP_Store_Updater::self_mapping()['plugin_file'];
			if ( isset( $plugins[ $self_file ] ) ) {
				$map['__wp_store_self'] = array(
					'file'    => $self_file,
					'active'  => is_plugin_active( $self_file ),
					'update'  => isset( $response[ $self_file ] ),
					'version' => isset( $plugins[ $self_file ]['Version'] ) ? $plugins[ $self_file ]['Version'] : '',
				);
			}
		} else {
			$updates  = get_site_transient( 'update_themes' );
			$response = is_object( $updates ) && ! empty( $updates->response ) ? (array) $updates->response : array();
			foreach ( wp_get_themes() as $stylesheet => $theme ) {
				$map[ sanitize_title( $stylesheet ) ] = array(
					'file'    => $stylesheet,
					'active'  => get_stylesheet() === $stylesheet,
					'update'  => isset( $response[ $stylesheet ] ),
					'version' => (string) $theme->get( 'Version' ),
				);
			}
		}

		// Explicit manifest ownership is indexed by the exact source/repository pair.
		// The repository slug remains a display alias only; it is not proof of ownership.
		$resource_mappings = WP_Store_Manifest::all();
		if ( 'plugin' === $type ) {
			// WP Store has a built-in updater mapping rather than a persisted manifest entry.
			$resource_mappings[] = WP_Store_Updater::self_mapping();
		}
		foreach ( $resource_mappings as $mapping ) {
			if ( ! isset( $mapping['type'] ) || $type !== $mapping['type'] ) {
				continue;
			}
			$identifier = 'plugin' === $type
				? ( isset( $mapping['plugin_file'] ) ? $mapping['plugin_file'] : '' )
				: ( isset( $mapping['stylesheet'] ) ? $mapping['stylesheet'] : '' );
			$repo_parts = explode( '/', isset( $mapping['repo_full_name'] ) ? $mapping['repo_full_name'] : '' );
			if ( '' === $identifier || 2 !== count( $repo_parts ) ) {
				continue;
			}
			$matched_entry = null;
			foreach ( $map as $entry ) {
				if ( isset( $entry['file'] ) && $entry['file'] === $identifier ) {
					$matched_entry = $entry;
					$repo_slug     = sanitize_title( $repo_parts[1] );
					if ( ! isset( $map[ $repo_slug ] ) || $map[ $repo_slug ]['file'] === $identifier ) {
						$map[ $repo_slug ] = $entry;
					}
					break;
				}
			}
			if ( is_array( $matched_entry ) && ! empty( $mapping['source_id'] ) && ! empty( $mapping['repo_full_name'] ) ) {
				$map[ self::repository_index_key( $mapping['source_id'], $mapping['repo_full_name'] ) ] = array_merge(
					$matched_entry,
					array( 'source_pinned' => true )
				);
			}
		}

		// Reuse provider discovery rules for unassigned installations. This
		// index is built once per request, so catalog rows do not rescan every plugin.
		if ( 'plugin' === $type ) {
			foreach ( $plugins as $file => $data ) {
				$entry   = array(
					'file'    => $file,
					'active'  => is_plugin_active( $file ),
					'update'  => isset( $response[ $file ] ),
					'version' => isset( $data['Version'] ) ? $data['Version'] : '',
				);
				$mapping = WP_Store_Manifest::by_file( $file );
				foreach ( WP_Store_Sources::plugin_candidates( $file, $data ) as $candidate ) {
					if ( empty( $candidate['source_id'] ) || empty( $candidate['full'] ) ) {
						continue;
					}
					$repo_key = self::repository_index_key( $candidate['source_id'], $candidate['full'] );
					if ( is_array( $mapping ) ) {
						$is_current_mapping = isset( $mapping['source_id'], $mapping['repo_full_name'] )
							&& $mapping['source_id'] === $candidate['source_id']
							&& 0 === strcasecmp( $mapping['repo_full_name'], $candidate['full'] );
						if ( $is_current_mapping ) {
							$candidate_entry = array_merge( $entry, array( 'source_pinned' => true ) );
						} elseif ( isset( $mapping['source_id'] ) && 'wordpress.org' === $mapping['source_id'] ) {
							// An administrator may explicitly move a WordPress.org install to GitHub.
							$candidate_entry = array_merge( $entry, array( 'source_candidate' => true ) );
						} else {
							$candidate_entry = array_merge( $entry, array( 'source_conflict' => true ) );
						}
					} else {
						$candidate_entry = array_merge( $entry, array( 'source_candidate' => true ) );
					}
					if ( ! isset( $map[ $repo_key ] ) ) {
						$map[ $repo_key ] = $candidate_entry;
						continue;
					}
					if ( isset( $map[ $repo_key ]['file'] ) && $map[ $repo_key ]['file'] === $file ) {
						if ( ! empty( $candidate_entry['source_pinned'] ) ) {
							$map[ $repo_key ] = $candidate_entry;
						}
						continue;
					}
					// A persisted mapping is authoritative over another discovered candidate.
					if ( ! empty( $map[ $repo_key ]['source_pinned'] ) ) {
						continue;
					}
					if ( ! empty( $candidate_entry['source_pinned'] ) ) {
						$map[ $repo_key ] = $candidate_entry;
						continue;
					}
					$map[ $repo_key ] = array(
						'file'             => '',
						'active'           => false,
						'update'           => false,
						'version'          => '',
						'source_ambiguous' => true,
					);
				}

				// Use a canonical slug in WordPress core's current update offers to
				// suggest WordPress.org ownership. This never writes the manifest.
				$plugin_slug   = '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file );
				$org_candidate = WP_Store_Sources::wordpress_org_plugin_candidate( $plugin_slug, false, $updates );
				if ( is_array( $org_candidate ) ) {
					$org_key = self::repository_index_key( $org_candidate['source_id'], $org_candidate['repo_full_name'] );
					if ( ! isset( $map[ $org_key ] ) ) {
						$org_entry = array_merge( $entry, array( 'source_candidate' => true ) );
						if ( is_array( $mapping ) && isset( $mapping['source_id'] ) && 'wordpress.org' === $mapping['source_id'] ) {
							$org_entry['source_pinned'] = true;
							unset( $org_entry['source_candidate'] );
						}
						$map[ $org_key ] = $org_entry;
					}
				}
			}
		}

		self::$index[ $type ] = $map;
		return $map;
	}
	/**
	 * Render the whole WP Store application.
	 *
	 * @param string $tab    Active tab.
	 * @param string $search Search phrase.
	 * @return void
	 */
	public static function render( $tab, $search ) {
		$tabs = self::tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'plugins';
		}
		echo '<div class="wrap wp-store wps" id="wps-root"><hr class="wp-header-end">';
		echo '<a class="wps-skip" href="#wps-main">' . esc_html__( 'Przejdź do treści', 'wp-store' ) . '</a>';
		echo '<div class="wps-shell">';
		self::sidebar( $tab );
		echo '<main class="wps-main" id="wps-main" tabindex="-1">';
		echo '<div class="wps-toasts" role="status" aria-live="polite"></div>';
		self::flash();

		if ( 'sources' === $tab ) {
			self::sources();
		} elseif ( 'settings' === $tab ) {
			self::settings();
		} elseif ( 'installed' === $tab ) {
			self::installed();
		} elseif ( 'updates' === $tab ) {
			self::updates();
		} else {
			self::catalog( 'themes' === $tab ? 'theme' : 'plugin', $search );
		}
		echo '</main></div>';

		if ( in_array( $tab, array( 'plugins', 'themes' ), true ) && WP_Store_Sources::needs_catalog_sync() ) {
			self::sync_overlay();
		}
		self::sheet();
		echo '</div>';
	}

	/**
	 * One-time flash message set by an administrative action.
	 *
	 * @return void
	 */
	private static function flash() {
		$flash = WP_Store_Admin::take_flash();
		if ( ! is_array( $flash ) || empty( $flash['message'] ) ) {
			return;
		}
		self::banner( 'error' === $flash['type'] ? 'error' : 'success', $flash['message'], true );
	}

	/**
	 * Inline status banner. Errors are announced assertively, other kinds politely.
	 *
	 * @param string $kind        One of error, success, info.
	 * @param string $message     Plain-text message (escaped here).
	 * @param bool   $dismissible Whether to render the close button.
	 * @return void
	 */
	private static function banner( $kind, $message, $dismissible = false ) {
		$kind = in_array( $kind, array( 'error', 'success', 'info' ), true ) ? $kind : 'info';
		echo '<div class="wps-banner is-' . esc_attr( $kind ) . '" role="' . ( 'error' === $kind ? 'alert' : 'status' ) . '"><span>' . esc_html( $message ) . '</span>';
		if ( $dismissible ) {
			echo '<button type="button" class="wps-banner-close" aria-label="' . esc_attr__( 'Zamknij', 'wp-store' ) . '">';
			self::icon( 'close' );
			echo '</button>';
		}
		echo '</div>';
	}

	/**
	 * Empty state with an icon, title, explanation and an optional action link.
	 *
	 * @param string $icon  Icon key.
	 * @param string $title Heading.
	 * @param string $text  Explanation.
	 * @param string $label Optional action label.
	 * @param string $url   Optional action URL.
	 * @return void
	 */
	private static function empty_state( $icon, $title, $text, $label = '', $url = '' ) {
		echo '<div class="wps-empty">';
		self::icon( $icon, 'wps-empty-icon' );
		echo '<h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $text ) . '</p>';
		if ( '' !== $label && '' !== $url ) {
			echo '<a class="wps-btn wps-btn--update" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div>';
	}

	/**
	 * Left navigation.
	 *
	 * @param string $tab Active tab.
	 * @return void
	 */
	private static function sidebar( $tab ) {
		$counts = self::update_counts();
		$badge  = $counts['plugins'] + $counts['themes'] + $counts['core'];

		echo '<aside class="wps-sidebar"><div class="wps-brand"><img class="wps-brand-logo" src="' . esc_url( WP_STORE_URL . 'assets/logo.svg' ) . '" alt=""><span class="wps-brand-name">WP Store</span></div>';
		echo '<nav class="wps-nav" aria-label="WP Store">';
		$group  = 0;
		$labels = self::groups();
		foreach ( self::tabs() as $key => $item ) {
			if ( $item[2] !== $group ) {
				if ( $group > 0 ) {
					echo '</div>';
				}
				$group = $item[2];
				echo '<div class="wps-nav-group" role="group" aria-labelledby="wps-nav-group-' . esc_attr( (string) $group ) . '"><span class="wps-nav-label" id="wps-nav-group-' . esc_attr( (string) $group ) . '">' . esc_html( isset( $labels[ $group ] ) ? $labels[ $group ] : '' ) . '</span>';
			}
			$active = $tab === $key;
			echo '<a class="wps-nav-item' . ( $active ? ' is-active' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => $key ) ) ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '>';
			self::icon( $item[1] );
			echo '<span>' . esc_html( $item[0] ) . '</span>';
			if ( 'updates' === $key ) {
				self::update_badge( $badge );
			}
			echo '</a>';
		}
		if ( $group > 0 ) {
			echo '</div>';
		}
		echo '</nav></aside>';
	}

	/**
	 * Render the Updates notification only when updates are available.
	 *
	 * @param int $count Number of pending updates.
	 * @return void
	 */
	private static function update_badge( $count ) {
		$count = max( 0, (int) $count );
		if ( 0 === $count ) {
			return;
		}

		/* translators: %d: Number of available updates. */
		echo '<b class="wps-badge" aria-label="' . esc_attr( sprintf( __( 'Dostępne aktualizacje: %d', 'wp-store' ), $count ) ) . '">' . esc_html( (string) $count ) . '</b>';
	}

	/**
	 * Marker that starts the catalog synchronisation in the shared operation overlay.
	 *
	 * @return void
	 */
	private static function sync_overlay() {
		$initial = WP_Store_Sources::needs_initial_catalog_sync();
		$title   = $initial ? __( 'Pobieranie katalogu z GitHub…', 'wp-store' ) : __( 'Odświeżanie katalogu GitHub…', 'wp-store' );
		$copy    = $initial
			? __( 'Przygotowujemy Twoje źródła. Dzięki temu kolejne wizyty będą natychmiastowe.', 'wp-store' )
			: __( 'Sprawdzamy źródła i pobieramy najnowsze wersje. Synchronizacja nie wymaga ręcznego czyszczenia pamięci podręcznej.', 'wp-store' );
		// Rendered by the shared operation overlay (assets/operations.js); this node only carries the copy.
		echo '<div class="wps-sync-boot" hidden data-title="' . esc_attr( $title ) . '" data-text="' . esc_attr( $copy ) . '"></div>';
	}

	/**
	 * Product page sheet; filled by JavaScript.
	 *
	 * @return void
	 */
	private static function sheet() {
		echo '<dialog class="wps-sheet" id="wps-sheet" aria-labelledby="wps-sheet-name" aria-describedby="wps-sheet-desc"><div class="wps-sheet-inner">';
		echo '<button type="button" class="wps-sheet-close" data-wps-close aria-label="' . esc_attr__( 'Zamknij', 'wp-store' ) . '">';
		self::icon( 'close' );
		echo '</button>';
		echo '<header class="wps-sheet-head"><div data-slot="icon"></div><div class="wps-sheet-title"><h2 id="wps-sheet-name" data-slot="name"></h2><p data-slot="author"></p><p class="wps-sheet-badge" data-slot="badge"></p><div class="wps-sheet-action" data-slot="action"></div></div></header>';
		echo '<ul class="wps-sheet-stats" data-slot="stats"></ul>';
		echo '<section class="wps-sheet-section"><h3>' . esc_html__( 'Opis', 'wp-store' ) . '</h3><p class="wps-sheet-desc" id="wps-sheet-desc" data-slot="desc"></p></section>';
		echo '<section class="wps-sheet-section" data-slot="tagsection"><h3>' . esc_html__( 'Kategorie', 'wp-store' ) . '</h3><div class="wps-tags" data-slot="tags"></div></section>';
		echo '<section class="wps-sheet-section"><h3>' . esc_html__( 'Informacje', 'wp-store' ) . '</h3><dl class="wps-facts" data-slot="facts"></dl></section>';
		echo '<p class="wps-sheet-links" data-slot="links"></p>';
		echo '</div></dialog>';
	}

	/**
	 * Large page title.
	 *
	 * @param string $title    Title.
	 * @param string $subtitle Subtitle.
	 * @param string $actions  Pre-escaped action markup (static buttons only).
	 * @return void
	 */
	private static function head( $title, $subtitle, $actions = '' ) {
		echo '<header class="wps-pagehead"><div><h1 class="wps-title">' . esc_html( $title ) . '</h1><p class="wps-subtitle">' . esc_html( $subtitle ) . '</p></div>';
		if ( '' !== $actions ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Callers pass static, already escaped button markup.
			echo '<div class="wps-pagehead-actions">' . $actions . '</div>';
		}
		echo '</header>';
	}

	/**
	 * Render the plugin or theme catalog.
	 *
	 * @param string $type   Resource type.
	 * @param string $search Search phrase.
	 * @return void
	 */
	private static function catalog( $type, $search ) {
		$tab = 'theme' === $type ? 'themes' : 'plugins';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only catalog filter.
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : 'all';
		// sanitize_key() drops the dot of the WordPress.org identifier, so restore it.
		$source = 'wordpressorg' === $source ? 'wordpress.org' : $source;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$page     = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$settings = get_option( 'wp_store_settings', array() );
		$wporg_on = ! isset( $settings['wporg'] ) || $settings['wporg'];

		// Sources are providers (GitHub, WordPress.org); GitHub accounts are publishers
		// inside the GitHub provider, never top-level tabs.
		$github = array();
		foreach ( WP_Store_Sources::ordered() as $source_id => $source_data ) {
			if ( ! empty( $source_data['enabled'] ) ) {
				$github[ $source_id ] = $source_data;
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only catalog filter.
		$publisher = isset( $_GET['publisher'] ) ? sanitize_key( wp_unslash( $_GET['publisher'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only catalog filter.
		$tag = isset( $_GET['tag'] ) ? sanitize_title( wp_unslash( $_GET['tag'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only catalog sorting.
		$sort = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : '';
		$sort = isset( self::sort_options()[ $sort ] ) ? $sort : 'recommended';
		if ( isset( $github[ $source ] ) ) {
			// Links from before the GitHub tab pointed at one account.
			$publisher = $source;
			$source    = 'github';
		}
		if ( 'github' !== $source || ! isset( $github[ $publisher ] ) ) {
			$publisher = '';
		}

		self::head(
			'theme' === $type ? __( 'Motywy', 'wp-store' ) : __( 'Wtyczki', 'wp-store' ),
			'' !== $search
				/* translators: %s: search phrase. */
				? sprintf( __( 'Wyniki dla „%s”', 'wp-store' ), $search )
				: __( 'Odkrywaj, instaluj i aktualizuj dodatki z wybranych źródeł.', 'wp-store' )
		);

		// Toolbar: source chips on the left, search on the right.
		echo '<div class="wps-toolbar">';
		echo '<div class="wps-chips wps-seg" role="group" aria-label="' . esc_attr__( 'Źródło', 'wp-store' ) . '">';
		$chip = static function ( $key, $label ) use ( $tab, $search, $source, $tag, $sort ) {
			echo '<a class="wps-chip' . ( $source === $key ? ' is-active' : '' ) . '"' . ( $source === $key ? ' aria-current="true"' : '' ) . ' href="' . esc_url(
				self::url(
					self::filter_args(
						array(
							'tab'    => $tab,
							's'      => $search,
							'source' => $key,
						),
						$tag,
						$sort
					)
				)
			) . '">' . esc_html( $label ) . '</a>';
		};
		$chip( 'all', __( 'Wszystkie', 'wp-store' ) );
		if ( $wporg_on ) {
			$chip( 'wordpress.org', 'WordPress.org' );
		}
		if ( ! empty( $github ) ) {
			if ( count( $github ) > 1 ) {
				// GitHub is one provider; its publishers are an optional drop-down, never extra tabs.
				$base = self::filter_args(
					array(
						'tab'    => $tab,
						's'      => $search,
						'source' => 'github',
					),
					$tag,
					$sort
				);
				echo '<details class="wps-menu wps-srcmenu"><summary class="wps-chip' . ( 'github' === $source ? ' is-active' : '' ) . '" aria-haspopup="true">GitHub';
				self::icon( 'down' );
				echo '</summary><div class="wps-menu-pop wps-srcmenu-pop"><span class="wps-srcmenu-label">' . esc_html__( 'Źródła GitHub', 'wp-store' ) . '</span>';
				$option = static function ( $id, $label, $current ) use ( $base ) {
					$args = $base;
					if ( '' !== $id ) {
						$args['publisher'] = $id;
					}
					echo '<a class="wps-srcmenu-item' . ( $current ? ' is-current' : '' ) . '"' . ( $current ? ' aria-current="true"' : '' ) . ' href="' . esc_url( self::url( $args ) ) . '">' . esc_html( $label ) . '</a>';
				};
				$option( '', __( 'Wszystkie źródła GitHub', 'wp-store' ), 'github' === $source && '' === $publisher );
				foreach ( $github as $source_id => $source_data ) {
					$option( $source_id, WP_Store_Sources::publisher_name( $source_data ), 'github' === $source && $publisher === $source_id );
				}
				echo '</div></details>';
			} else {
				$chip( 'github', 'GitHub' );
			}
		}
		echo '</div>';
		// Search belongs to the catalog it filters, not global navigation. It sits at the
		// right of the toolbar as one compact, pill-shaped control.
		echo '<form class="wps-search wps-catalog-search" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" role="search"><input type="hidden" name="page" value="wp-store"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		self::icon( 'search' );
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr( 'theme' === $type ? __( 'Szukaj motywów', 'wp-store' ) : __( 'Szukaj wtyczek', 'wp-store' ) ) . '" aria-label="' . esc_attr( 'theme' === $type ? __( 'Szukaj motywów do instalacji', 'wp-store' ) : __( 'Szukaj wtyczek do instalacji', 'wp-store' ) ) . '" autocomplete="off">';
		if ( '' !== $search ) {
			echo '<a class="wps-search-clear" href="' . esc_url( self::url( array( 'tab' => $tab ) ) ) . '" aria-label="' . esc_attr__( 'Wyczyść wyszukiwanie', 'wp-store' ) . '">' . esc_html__( 'Wyczyść', 'wp-store' ) . '</a>';
		}
		echo '<button type="submit" class="wps-search-go">' . esc_html__( 'Szukaj', 'wp-store' ) . '</button></form>';
		echo '</div>';

		$seen        = array();
		$items       = array();
		$github_tags = array();
		if ( 'wordpress.org' !== $source ) {
			foreach ( WP_Store_Sources::all_repos( $type ) as $repository ) {
				if ( '' !== $publisher && $publisher !== $repository['source_id'] ) {
					continue;
				}
				$slug = sanitize_title( $repository['repo'] );
				if ( isset( $seen[ $slug ] ) ) {
					continue;
				}
				$label = ! empty( $repository['label'] ) ? $repository['label'] : $repository['repo'];
				if ( '' !== $search && false === stripos( $repository['repo'] . ' ' . $label . ' ' . $repository['description'], $search ) ) {
					continue;
				}
				$seen[ $slug ] = $repository['source_id'];
				$item_tags     = isset( $repository['tags'] ) && is_array( $repository['tags'] ) ? $repository['tags'] : array();
				foreach ( $item_tags as $item_tag ) {
					$tag_slug = sanitize_title( (string) $item_tag );
					if ( '' !== $tag_slug && ! isset( $github_tags[ $tag_slug ] ) ) {
						$github_tags[ $tag_slug ] = array(
							'label' => (string) $item_tag,
							'count' => 0,
						);
					}
					if ( '' !== $tag_slug ) {
						++$github_tags[ $tag_slug ]['count'];
					}
				}
				$items[] = array(
					'name'        => $label,
					'slug'        => $slug,
					'author'      => ! empty( $repository['author'] ) ? $repository['author'] : ( isset( $github[ $repository['source_id'] ] ) ? WP_Store_Sources::publisher_name( $github[ $repository['source_id'] ] ) : $repository['owner'] ),
					'requires'    => isset( $repository['requires'] ) ? $repository['requires'] : '',
					'version'     => isset( $repository['version'] ) ? $repository['version'] : '',
					'description' => $repository['description'],
					'image'       => isset( $repository['image'] ) ? $repository['image'] : '',
					'tags'        => isset( $repository['tags'] ) ? $repository['tags'] : array(),
					'source'      => $repository['source_id'],
					'repo'        => $repository['full'],
					'private'     => ! empty( $repository['private'] ),
					'url'         => isset( $repository['url'] ) ? $repository['url'] : '',
					'stars'       => isset( $repository['stars'] ) ? (int) $repository['stars'] : 0,
					'updated_at'  => isset( $repository['updated_at'] ) ? $repository['updated_at'] : '',
				);
			}
		}

		// Slugs stay claimed by GitHub even when a category hides the entry, so the
		// WordPress.org fallback never offers a second copy of a GitHub-owned package.
		if ( '' !== $tag ) {
			$items = array_values(
				array_filter(
					$items,
					static function ( $item ) use ( $tag ) {
						foreach ( (array) $item['tags'] as $item_tag ) {
							if ( sanitize_title( (string) $item_tag ) === $tag ) {
								return true;
							}
						}
						return false;
					}
				)
			);
		}
		$items = self::sort_items( $items, $sort );

		$categories = self::categories( $type, $source, $wporg_on, $github_tags, $tag );
		self::filter_bar( $tab, $search, $source, $publisher, $tag, $sort, $categories );

		$shown = 0;
		if ( 1 === $page && '' === $search && '' === $tag && 'recommended' === $sort ) {
			self::featured( $type, self::featured_picks( $type, $items, $seen, $source, $github, $wporg_on ) );
		}
		if ( ! empty( $items ) ) {
			echo '<section class="wps-section"><div class="wps-section-head"><h2>GitHub</h2><span>' . esc_html( (string) count( $items ) ) . '</span></div><div class="wps-grid">';
			foreach ( $items as $item ) {
				self::row( $item, $type );
				++$shown;
			}
			echo '</div></section>';
		}

		if ( $wporg_on && ( 'all' === $source || 'wordpress.org' === $source ) ) {
			$browse  = '' === $search ? array(
				'popular' => 'popular',
				'updated' => 'updated',
			) : array();
			$catalog = WP_Store_Catalog::wporg( $type, $search, $page, 24, isset( $browse[ $sort ] ) ? $browse[ $sort ] : '', $tag );
			echo '<section class="wps-section"><div class="wps-section-head"><h2>WordPress.org</h2></div>';
			if ( is_wp_error( $catalog ) ) {
				self::banner( 'error', $catalog->get_error_message() );
			} else {
				echo '<div class="wps-grid">';
				foreach ( $catalog['items'] as $entry ) {
					if ( 'all' === $source && isset( $seen[ $entry->slug ] ) ) {
						continue;
					}
					self::row( self::wporg_item( $entry ), $type );
					++$shown;
				}
				echo '</div>';
				self::pagination( $catalog, $tab, $search, $source, $page, self::filter_args( array(), $tag, $sort ) );
			}
			echo '</section>';
		}
		if ( 0 === $shown && '' !== $tag ) {
			self::empty_state(
				'search',
				__( 'Brak wyników w tej kategorii', 'wp-store' ),
				__( 'Wybierz inną kategorię albo wyczyść filtr.', 'wp-store' ),
				__( 'Wszystkie kategorie', 'wp-store' ),
				self::url(
					self::filter_args(
						array(
							'tab'    => $tab,
							's'      => $search,
							'source' => $source,
						),
						'',
						$sort
					)
				)
			);
		} elseif ( 0 === $shown ) {
			self::empty_state(
				'search',
				__( 'Nic nie znaleziono', 'wp-store' ),
				__( 'Zmień wyszukiwanie lub dodaj kolejne źródło w zakładce Źródła.', 'wp-store' ),
				__( 'Zarządzaj źródłami', 'wp-store' ),
				self::url( array( 'tab' => 'sources' ) )
			);
		}
	}

	/**
	 * Sorting choices of the catalog.
	 *
	 * Only orderings that every source can honour are offered: GitHub entries are
	 * ordered here from their stars and update date, WordPress.org entries by the
	 * matching WordPress.org listing.
	 *
	 * @return array Key => label.
	 */
	private static function sort_options() {
		return array(
			'recommended' => __( 'Polecane', 'wp-store' ),
			'popular'     => __( 'Popularne', 'wp-store' ),
			'updated'     => __( 'Ostatnio aktualizowane', 'wp-store' ),
		);
	}

	/**
	 * Curated WordPress.org tags offered as categories.
	 *
	 * @param string $type Resource type.
	 * @return array Tag slug => label.
	 */
	private static function category_labels( $type ) {
		if ( 'theme' === $type ) {
			return array(
				'blog'              => __( 'Blog', 'wp-store' ),
				'e-commerce'        => __( 'Sklep', 'wp-store' ),
				'portfolio'         => __( 'Portfolio', 'wp-store' ),
				'news'              => __( 'Wiadomości', 'wp-store' ),
				'photography'       => __( 'Fotografia', 'wp-store' ),
				'education'         => __( 'Edukacja', 'wp-store' ),
				'full-site-editing' => __( 'Edycja witryny', 'wp-store' ),
			);
		}
		return array(
			'seo'          => __( 'SEO', 'wp-store' ),
			'security'     => __( 'Bezpieczeństwo', 'wp-store' ),
			'cache'        => __( 'Wydajność', 'wp-store' ),
			'backup'       => __( 'Kopie zapasowe', 'wp-store' ),
			'contact-form' => __( 'Formularze', 'wp-store' ),
			'ecommerce'    => __( 'Sklep', 'wp-store' ),
			'analytics'    => __( 'Statystyki', 'wp-store' ),
			'email'        => __( 'E-mail', 'wp-store' ),
			'gallery'      => __( 'Galerie', 'wp-store' ),
			'social'       => __( 'Social media', 'wp-store' ),
		);
	}

	/**
	 * Categories offered for the current source filter.
	 *
	 * WordPress.org contributes its curated tags, GitHub contributes the topics that
	 * its repositories really carry (most common first). The active tag always stays
	 * visible so it can be switched off.
	 *
	 * @param string $type        Resource type.
	 * @param string $source      Source filter.
	 * @param bool   $wporg_on    Whether WordPress.org is enabled.
	 * @param array  $github_tags GitHub topics: slug => label and count.
	 * @param string $active      Active tag slug.
	 * @return array Slug => label.
	 */
	private static function categories( $type, $source, $wporg_on, $github_tags, $active ) {
		$categories = array();
		if ( $wporg_on && 'github' !== $source ) {
			$categories = self::category_labels( $type );
		}
		if ( 'wordpress.org' !== $source ) {
			uasort(
				$github_tags,
				static function ( $a, $b ) {
					return $b['count'] <=> $a['count'];
				}
			);
			foreach ( array_slice( $github_tags, 0, 8, true ) as $slug => $data ) {
				if ( ! isset( $categories[ $slug ] ) ) {
					$categories[ $slug ] = $data['label'];
				}
			}
		}
		if ( '' !== $active && ! isset( $categories[ $active ] ) ) {
			$categories[ $active ] = isset( $github_tags[ $active ] ) ? $github_tags[ $active ]['label'] : $active;
		}
		return $categories;
	}

	/**
	 * Add the non-default category and sorting to catalog link arguments.
	 *
	 * @param array  $args Link arguments.
	 * @param string $tag  Tag slug.
	 * @param string $sort Sort key.
	 * @return array
	 */
	private static function filter_args( $args, $tag, $sort ) {
		if ( '' !== $tag ) {
			$args['tag'] = $tag;
		}
		if ( 'recommended' !== $sort ) {
			$args['sort'] = $sort;
		}
		return $args;
	}

	/**
	 * Order GitHub entries; ties keep the saved source order.
	 *
	 * @param array  $items Catalog entries.
	 * @param string $sort  Sort key.
	 * @return array
	 */
	private static function sort_items( $items, $sort ) {
		if ( 'recommended' === $sort || count( $items ) < 2 ) {
			return $items;
		}
		$indexed = array();
		foreach ( array_values( $items ) as $position => $item ) {
			$indexed[] = array( $position, $item );
		}
		usort(
			$indexed,
			static function ( $a, $b ) use ( $sort ) {
				if ( 'popular' === $sort ) {
					$cmp = (int) $b[1]['stars'] <=> (int) $a[1]['stars'];
				} else {
					$cmp = (int) strtotime( (string) $b[1]['updated_at'] ) <=> (int) strtotime( (string) $a[1]['updated_at'] );
				}
				return 0 !== $cmp ? $cmp : $a[0] <=> $b[0];
			}
		);
		return array_column( $indexed, 1 );
	}

	/**
	 * Category chips and the sort menu above the catalog lists.
	 *
	 * @param string $tab        Tab.
	 * @param string $search     Search phrase.
	 * @param string $source     Source filter.
	 * @param string $publisher  GitHub publisher filter.
	 * @param string $tag        Active tag slug.
	 * @param string $sort       Active sort key.
	 * @param array  $categories Slug => label.
	 * @return void
	 */
	private static function filter_bar( $tab, $search, $source, $publisher, $tag, $sort, $categories ) {
		$base = array(
			'tab'    => $tab,
			's'      => $search,
			'source' => $source,
		);
		if ( '' !== $publisher ) {
			$base['publisher'] = $publisher;
		}
		echo '<div class="wps-filterbar">';
		if ( ! empty( $categories ) ) {
			echo '<div class="wps-cats" role="group" aria-label="' . esc_attr__( 'Kategorie', 'wp-store' ) . '">';
			echo '<a class="wps-cat' . ( '' === $tag ? ' is-active' : '' ) . '"' . ( '' === $tag ? ' aria-current="true"' : '' ) . ' href="' . esc_url( self::url( self::filter_args( $base, '', $sort ) ) ) . '">' . esc_html__( 'Wszystkie', 'wp-store' ) . '</a>';
			foreach ( $categories as $slug => $label ) {
				echo '<a class="wps-cat' . ( $tag === $slug ? ' is-active' : '' ) . '"' . ( $tag === $slug ? ' aria-current="true"' : '' ) . ' href="' . esc_url( self::url( self::filter_args( $base, $slug, $sort ) ) ) . '">' . esc_html( $label ) . '</a>';
			}
			echo '</div>';
		}
		$options = self::sort_options();
		echo '<details class="wps-menu wps-sortmenu"><summary class="wps-chip" aria-haspopup="true"><span class="wps-sort-key">' . esc_html__( 'Sortuj:', 'wp-store' ) . '</span> ' . esc_html( $options[ $sort ] );
		self::icon( 'down' );
		echo '</summary><div class="wps-menu-pop wps-sortmenu-pop"><span class="wps-sortmenu-label">' . esc_html__( 'Sortowanie', 'wp-store' ) . '</span>';
		foreach ( $options as $key => $label ) {
			echo '<a class="wps-sortmenu-item' . ( $sort === $key ? ' is-current' : '' ) . '"' . ( $sort === $key ? ' aria-current="true"' : '' ) . ' href="' . esc_url( self::url( self::filter_args( $base, $tag, $key ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div></details></div>';
	}

	/**
	 * WordPress.org pagination.
	 *
	 * @param array  $catalog Normalized catalog response.
	 * @param string $tab     Tab.
	 * @param string $search  Search phrase.
	 * @param string $source  Source filter.
	 * @param int    $page    Current page.
	 * @param array  $extra   Additional query arguments kept across pages (category, sort).
	 * @return void
	 */
	private static function pagination( $catalog, $tab, $search, $source, $page, $extra = array() ) {
		echo '<div class="wps-pagination"><span>' . esc_html(
			sprintf(
				/* translators: 1: current page, 2: total pages, 3: total results. */
				__( 'Strona %1$d z %2$d — wyników: %3$d', 'wp-store' ),
				$catalog['page'],
				$catalog['pages'],
				$catalog['results']
			)
		) . '</span>';
		$args = array_merge(
			array(
				'tab'    => $tab,
				's'      => $search,
				'source' => $source,
			),
			$extra
		);
		if ( $catalog['page'] > 1 ) {
			echo '<a class="wps-btn wps-btn--soft" href="' . esc_url( self::url( array_merge( $args, array( 'paged' => $page - 1 ) ) ) ) . '">' . esc_html__( 'Poprzednia', 'wp-store' ) . '</a>';
		}
		if ( $catalog['page'] < $catalog['pages'] ) {
			echo '<a class="wps-btn wps-btn--soft" href="' . esc_url( self::url( array_merge( $args, array( 'paged' => $page + 1 ) ) ) ) . '">' . esc_html__( 'Następna', 'wp-store' ) . '</a>';
		}
		echo '</div>';
	}

	/**
	 * Install state of a catalog item.
	 *
	 * GitHub plugins are matched by exact source/repository identity and the
	 * repository discovery rules, not by a potentially colliding directory slug.
	 *
	 * @param array  $item Catalog item.
	 * @param string $type Resource type.
	 * @return array installed, file, active, update.
	 */
	private static function state( $item, $type ) {
		$index = self::installed_index( $type );
		$slug  = sanitize_title( isset( $item['slug'] ) ? $item['slug'] : '' );

		// WP Store's ownership is exact: never claim another provider's same-slug entry.
		if ( 'plugin' === $type && isset( $item['repo'] ) && 0 === strcasecmp( trim( (string) $item['repo'] ), 'mariuszjarota/wp-store' ) ) {
			$self_file = WP_Store_Updater::self_mapping()['plugin_file'];
			foreach ( $index as $entry ) {
				if ( isset( $entry['file'] ) && $self_file === $entry['file'] ) {
					return array_merge( array( 'installed' => true ), $entry );
				}
			}
			return array(
				'installed' => false,
				'file'      => '',
				'active'    => false,
				'update'    => false,
				'version'   => '',
			);
		}

		if ( 'plugin' === $type && ! empty( $item['source'] ) && 'wordpress.org' !== $item['source'] && ! empty( $item['repo'] ) ) {
			$repo_key = self::repository_index_key( $item['source'], $item['repo'] );
			if ( isset( $index[ $repo_key ] ) ) {
				$entry = $index[ $repo_key ];
				if ( ! empty( $entry['source_ambiguous'] ) ) {
					return array_merge( array( 'installed' => false ), $entry );
				}
				return array_merge( array( 'installed' => true ), $entry );
			}
			// Preserve the exact self-repository guard: a different GitHub
			// repository must not inherit WP Store's built-in updater installation.
			if ( 'wp-store' === $slug && isset( $index[ $slug ]['file'] )
				&& WP_Store_Updater::self_mapping()['plugin_file'] === $index[ $slug ]['file']
			) {
				return array(
					'installed' => false,
					'file'      => '',
					'active'    => false,
					'update'    => false,
					'version'   => '',
				);
			}
			// A same-slug installation without matching identity is a collision,
			// not permission to install a second copy over an unrelated plugin.
			if ( isset( $index[ $slug ] ) ) {
				return array(
					'installed'     => false,
					'file'          => $index[ $slug ]['file'],
					'active'        => false,
					'update'        => false,
					'version'       => isset( $index[ $slug ]['version'] ) ? $index[ $slug ]['version'] : '',
					'slug_conflict' => true,
				);
			}
			return array(
				'installed' => false,
				'file'      => '',
				'active'    => false,
				'update'    => false,
				'version'   => '',
			);
		}

		if ( isset( $index[ $slug ] ) ) {
			$entry = $index[ $slug ];
			if ( 'plugin' === $type && 'wordpress.org' === ( isset( $item['source'] ) ? $item['source'] : '' ) ) {
				$mapping = WP_Store_Manifest::by_file( $entry['file'] );
				if ( is_array( $mapping ) && isset( $mapping['source_id'] ) && 'wordpress.org' !== $mapping['source_id'] ) {
					return array_merge(
						array(
							'installed'       => true,
							'source_conflict' => true,
						),
						$entry
					);
				}
			}
			return array_merge( array( 'installed' => true ), $entry );
		}
		return array(
			'installed' => false,
			'file'      => '',
			'active'    => false,
			'update'    => false,
			'version'   => '',
		);
	}
	/**
	 * Primary action control of an item.
	 *
	 * @param array  $item  Catalog item.
	 * @param string $type  Resource type.
	 * @param array  $state Install state.
	 * @return void
	 */
	private static function action( $item, $type, $state ) {
		if ( ! empty( $state['source_ambiguous'] ) ) {
			echo '<span class="wps-state" data-wps-primary>' . esc_html__( 'Niejednoznaczna instalacja — sprawdź Zainstalowane', 'wp-store' ) . '</span>';
			return;
		}
		if ( ! empty( $state['source_conflict'] ) ) {
			echo '<span class="wps-state" data-wps-primary>' . esc_html__( 'Zainstalowana z innego źródła', 'wp-store' ) . '</span>';
			return;
		}
		if ( ! empty( $state['slug_conflict'] ) ) {
			echo '<span class="wps-state" data-wps-primary>' . esc_html__( 'Konflikt identyfikacji — sprawdź Zainstalowane', 'wp-store' ) . '</span>';
			return;
		}
		if ( ! empty( $state['source_candidate'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				echo '<span class="wps-state" data-wps-primary>' . esc_html__( 'Zainstalowana', 'wp-store' ) . '</span>';
				return;
			}
			echo '<form class="wps-pin-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_pin_source"><input type="hidden" name="type" value="plugin"><input type="hidden" name="plugin_file" value="' . esc_attr( $state['file'] ) . '"><input type="hidden" name="target" value="' . esc_attr( $item['source'] . '|' . $item['repo'] ) . '">';
			wp_nonce_field( 'wp_store_pin_source' );
			echo '<button type="submit" class="wps-btn wps-btn--soft" data-wps-primary>' . esc_html__( 'Przypisz źródło aktualizacji', 'wp-store' ) . '</button></form>';
			return;
		}
		if ( $state['installed'] ) {
			if ( ! empty( $state['source_pinned'] ) && isset( $item['version_status'] ) && 'available' === $item['version_status'] && empty( $state['update'] ) ) {
				if ( current_user_can( 'update_plugins' ) && current_user_can( 'update_themes' ) ) {
					echo '<button type="button" class="wps-btn wps-btn--soft wps-check-updates" data-wps-primary>' . esc_html__( 'Sprawdź aktualizacje', 'wp-store' ) . '</button>';
				} else {
					echo '<span class="wps-state" data-wps-primary>' . esc_html__( 'Dostępna aktualizacja — sprawdź w Aktualizacje', 'wp-store' ) . '</span>';
				}
				return;
			}
			$data = ' data-type="' . esc_attr( $type ) . '" data-file="' . esc_attr( $state['file'] ) . '"';
			if ( $state['update'] ) {
				echo '<button type="button" class="wps-btn wps-btn--update" data-wps-primary data-wps-action="update"' . $data . '>' . esc_html__( 'Aktualizuj', 'wp-store' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $data is built from escaped attributes above.
			} elseif ( $state['active'] ) {
				echo '<span class="wps-state" data-wps-primary>';
				self::icon( 'check' );
				echo esc_html( 'theme' === $type ? __( 'Aktywny', 'wp-store' ) : __( 'Aktywna', 'wp-store' ) ) . '</span>';
			} else {
				echo '<button type="button" class="wps-btn wps-btn--get" data-wps-primary data-wps-action="activate"' . $data . '>' . esc_html__( 'Aktywuj', 'wp-store' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $data is built from escaped attributes above.
			}
			return;
		}
		if ( 'wordpress.org' === $item['source'] ) {
			if ( 'plugin' === $type ) {
				$url = admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $item['slug'] ) . '&TB_iframe=true&width=780&height=650' );
			} else {
				$url = admin_url( 'theme-install.php?theme=' . rawurlencode( $item['slug'] ) . '&TB_iframe=true&width=780&height=650' );
			}
			echo '<a class="wps-btn wps-btn--get thickbox" data-wps-primary href="' . esc_url( $url ) . '">' . esc_html__( 'Pobierz', 'wp-store' ) . '</a>';
			return;
		}
		echo '<form class="wps-install-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-resource-name="' . esc_attr( $item['name'] ) . '"><input type="hidden" name="action" value="wp_store_install">';
		echo '<input type="hidden" name="source_id" value="' . esc_attr( $item['source'] ) . '"><input type="hidden" name="repo" value="' . esc_attr( $item['repo'] ) . '">';
		echo '<input type="hidden" name="type" value="' . esc_attr( $type ) . '"><input type="hidden" name="slug" value="' . esc_attr( $item['slug'] ) . '">';
		wp_nonce_field( 'wp_store_install' );
		echo '<button type="submit" class="wps-btn wps-btn--get" data-wps-primary>' . esc_html__( 'Pobierz', 'wp-store' ) . '</button><p class="wps-form-error" role="alert" hidden></p></form>';
	}

	/**
	 * Data attribute consumed by the product sheet.
	 *
	 * @param array  $item  Catalog item.
	 * @param string $type  Resource type.
	 * @param array  $state Install state.
	 * @return string
	 */
	private static function sheet_data( $item, $type, $state ) {
		$source_label   = 'wordpress.org' === $item['source'] ? 'WordPress.org' : $item['repo'];
		$version_status = isset( $item['version_status'] ) ? (string) $item['version_status'] : '';
		$payload        = array(
			'name'               => $item['name'],
			'author'             => wp_strip_all_tags( (string) $item['author'] ),
			'version'            => (string) $item['version'],
			'versionStatus'      => $version_status,
			'versionStatusLabel' => 'installed' === $version_status ? __( 'Zainstalowana', 'wp-store' ) : ( 'available' === $version_status ? __( 'W repozytorium', 'wp-store' ) : '' ),
			'installedVersion'   => ! empty( $state['installed'] ) && isset( $state['version'] ) ? (string) $state['version'] : '',
			'description'        => wp_strip_all_tags( (string) $item['description'] ),
			'tags'               => self::sheet_tags( $item, $type ),
			'source'             => $source_label,
			'sourceKind'         => 'wordpress.org' === $item['source'] ? 'wordpress.org' : 'github',
			'private'            => ! empty( $item['private'] ),
			'url'                => isset( $item['url'] ) ? (string) $item['url'] : '',
			'installs'           => isset( $item['active_installs'] ) ? (int) $item['active_installs'] : 0,
			'rating'             => isset( $item['rating'] ) ? (int) $item['rating'] : 0,
			'numRatings'         => isset( $item['num_ratings'] ) ? (int) $item['num_ratings'] : 0,
			'stars'              => isset( $item['stars'] ) ? (int) $item['stars'] : 0,
			'tested'             => isset( $item['tested'] ) ? (string) $item['tested'] : '',
			'requires'           => isset( $item['requires'] ) ? (string) $item['requires'] : '',
			'updated'            => self::updated_label( $item ),
			'installed'          => $state['installed'],
			'kind'               => $type,
			'image'              => (string) $item['image'],
			'palette'            => self::palette( $item['name'] ),
			'initial'            => self::initial( $item['name'] ),
		);
		if ( ! empty( $item['featured']['label'] ) ) {
			$payload['featured'] = $item['featured']['label'] . ( ! empty( $item['featured']['detail'] ) ? ' — ' . $item['featured']['detail'] : '' );
		}
		return (string) wp_json_encode( $payload );
	}

	/**
	 * Date of the last update as the source reports it; empty when it reports none.
	 *
	 * WordPress.org sends a ready display string, GitHub an ISO push timestamp.
	 *
	 * @param array $item Catalog item.
	 * @return string
	 */
	private static function updated_label( $item ) {
		if ( ! empty( $item['updated'] ) ) {
			return wp_strip_all_tags( (string) $item['updated'] );
		}
		$time = ! empty( $item['updated_at'] ) ? strtotime( (string) $item['updated_at'] ) : false;
		return false !== $time && $time > 0 ? gmdate( 'Y-m-d', $time ) : '';
	}

	/**
	 * Tags of the details panel, each linking to that category in the same source.
	 *
	 * @param array  $item Catalog item.
	 * @param string $type Resource type.
	 * @return array List of label and url.
	 */
	private static function sheet_tags( $item, $type ) {
		$tab  = 'theme' === $type ? 'themes' : 'plugins';
		$out  = array();
		$tags = isset( $item['tags'] ) && is_array( $item['tags'] ) ? $item['tags'] : array();
		foreach ( array_slice( $tags, 0, 8 ) as $label ) {
			$slug = sanitize_title( (string) $label );
			if ( '' === $slug ) {
				continue;
			}
			$out[] = array(
				'label' => wp_strip_all_tags( (string) $label ),
				'url'   => self::url(
					array(
						'tab'    => $tab,
						'source' => 'wordpress.org' === $item['source'] ? 'wordpress.org' : 'github',
						'tag'    => $slug,
					)
				),
			);
		}
		return $out;
	}

	/**
	 * Resolve a plugin row's state without allowing a slug collision to shadow WP Store.
	 *
	 * @param string $plugin_file Installed plugin basename.
	 * @param string $slug        Derived plugin slug.
	 * @param array  $state       Installed plugin index.
	 * @return array
	 */
	private static function installed_plugin_state( $plugin_file, $slug, $state ) {
		$self_mapping = WP_Store_Updater::self_mapping();
		$key          = $plugin_file === $self_mapping['plugin_file'] ? '__wp_store_self' : $slug;
		return isset( $state[ $key ] ) ? $state[ $key ] : array(
			'update' => false,
			'active' => false,
		);
	}

	/**
	 * Reconcile a catalog version with the installed resource version.
	 *
	 * When installed code is newer than cached GitHub metadata, revalidate that
	 * repository once per cooldown and never render the stale lower version as
	 * the version available from the catalog.
	 *
	 * @param array $item  Catalog item.
	 * @param array $state Installed resource state.
	 * @return array
	 */
	private static function reconcile_item_version( $item, $state ) {
		$catalog_version   = isset( $item['version'] ) ? (string) $item['version'] : '';
		$installed_version = ! empty( $state['installed'] ) && isset( $state['version'] ) ? (string) $state['version'] : '';
		if ( '' === $installed_version ) {
			return $item;
		}

		$is_self_repository   = isset( $item['repo'] ) && 0 === strcasecmp( trim( (string) $item['repo'] ), 'mariuszjarota/wp-store' );
		$normalized_installed = WP_Store_Release_Parser::normalize_version( $installed_version );
		$normalized_catalog   = WP_Store_Release_Parser::normalize_version( $catalog_version );
		$needs_refresh        = $is_self_repository || '' === $catalog_version || $normalized_installed !== $normalized_catalog;
		if ( $needs_refresh ) {
			if ( $is_self_repository ) {
				// Reconcile self metadata even when it equals the installed version,
				// so a newer release cannot remain hidden behind an equal stale cache.
				$refreshed = WP_Store_Updater::self_release_version();
			} elseif ( ! empty( $item['source'] ) && 'wordpress.org' !== $item['source'] && ! empty( $item['repo'] ) ) {
				$refreshed = WP_Store_Sources::refresh_repository_version( $item['source'], $item['repo'] );
			} else {
				$refreshed = false;
			}
			if ( is_string( $refreshed ) && '' !== $refreshed ) {
				$catalog_version = $refreshed;
			}
		}

		if ( '' === $catalog_version || version_compare( WP_Store_Release_Parser::normalize_version( $installed_version ), WP_Store_Release_Parser::normalize_version( $catalog_version ), '>=' ) ) {
			$item['version']        = $installed_version;
			$item['version_status'] = 'installed';
		} else {
			$item['version']        = $catalog_version;
			$item['version_status'] = 'available';
		}
		return $item;
	}

	/**
	 * Catalog entry of a WordPress.org record, in the shape rows and the product sheet render.
	 *
	 * @param object $entry Normalized WordPress.org record.
	 * @return array
	 */
	private static function wporg_item( $entry ) {
		return array(
			'name'            => $entry->name,
			'slug'            => $entry->slug,
			'author'          => $entry->author,
			'version'         => $entry->version,
			'description'     => $entry->short_description,
			'image'           => $entry->image,
			'tags'            => $entry->tags,
			'source'          => 'wordpress.org',
			'repo'            => '',
			'private'         => false,
			'url'             => $entry->homepage,
			'active_installs' => $entry->active_installs,
			'rating'          => $entry->rating,
			'num_ratings'     => $entry->num_ratings,
			'tested'          => $entry->tested,
			'requires'        => $entry->requires,
			'updated'         => $entry->last_updated,
			'updated_at'      => $entry->last_updated,
		);
	}

	/**
	 * Choose the featured picks from every source the current filter includes.
	 *
	 * GitHub entries come from the saved catalog; WordPress.org entries come from its
	 * popularity ranking. In the combined view a WordPress.org entry never competes with
	 * a GitHub entry of the same slug, exactly like in the lists below, so a pick always
	 * offers the same package the list would.
	 *
	 * @param string $type     Resource type.
	 * @param array  $items    GitHub entries for the current filter, in saved source order.
	 * @param array  $seen     Slugs claimed by GitHub entries.
	 * @param string $source   Source filter: all, github or wordpress.org.
	 * @param array  $github   Enabled GitHub sources in saved order.
	 * @param bool   $wporg_on Whether WordPress.org is enabled.
	 * @return array Picks in display order, each with a 'featured' reason.
	 */
	private static function featured_picks( $type, $items, $seen, $source, $github, $wporg_on ) {
		$order      = array_flip( array_keys( $github ) );
		$candidates = array();
		foreach ( $items as $item ) {
			$state                = self::state( $item, $type );
			$item['installed']    = ! empty( $state['installed'] );
			$item['source_order'] = isset( $order[ $item['source'] ] ) ? $order[ $item['source'] ] : count( $order );
			$candidates[]         = $item;
		}

		if ( $wporg_on && ( 'all' === $source || 'wordpress.org' === $source ) ) {
			$popular = WP_Store_Catalog::wporg_popular( $type );
			// A failed ranking only means fewer candidates; the WordPress.org list reports its own errors.
			foreach ( is_wp_error( $popular ) ? array() : $popular as $entry ) {
				if ( 'all' === $source && isset( $seen[ $entry->slug ] ) ) {
					continue;
				}
				$item                 = self::wporg_item( $entry );
				$state                = self::state( $item, $type );
				$item['popular']      = true;
				$item['installed']    = ! empty( $state['installed'] );
				$item['source_order'] = count( $order );
				$candidates[]         = $item;
			}
		}

		return WP_Store_Featured::select( $candidates, $type, WP_Store_Featured::LIMIT, time(), WP_Store_Featured::editorial( $type ) );
	}

	/**
	 * Why an entry is featured, followed by where it comes from.
	 *
	 * @param array $item Catalog entry with a 'featured' reason.
	 * @return string
	 */
	private static function featured_evidence( $item ) {
		$parts = array();
		if ( ! empty( $item['featured']['detail'] ) ) {
			$parts[] = $item['featured']['detail'];
		}
		if ( 'wordpress.org' === $item['source'] ) {
			$parts[] = 'WordPress.org';
		} else {
			$parts[] = '' !== (string) $item['repo'] ? 'GitHub: ' . $item['repo'] : 'GitHub';
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Featured section: one prominent card and compact rows for the remaining picks.
	 *
	 * @param string $type  Resource type.
	 * @param array  $picks Picks from featured_picks().
	 * @return void
	 */
	private static function featured( $type, $picks ) {
		if ( empty( $picks ) ) {
			return;
		}
		$title = 'theme' === $type ? __( 'Polecane motywy', 'wp-store' ) : __( 'Polecane wtyczki', 'wp-store' );
		echo '<section class="wps-featured" aria-label="' . esc_attr( $title ) . '">';
		self::hero( array_shift( $picks ), $type );
		if ( ! empty( $picks ) ) {
			echo '<div class="wps-grid wps-picks">';
			foreach ( $picks as $item ) {
				self::row( $item, $type );
			}
			echo '</div>';
		}
		echo '</section>';
	}

	/**
	 * Prominent featured card; its eyebrow states why the entry is featured.
	 *
	 * @param array  $item Catalog entry with a 'featured' reason.
	 * @param string $type Resource type.
	 * @return void
	 */
	private static function hero( $item, $type ) {
		$state = self::state( $item, $type );
		$item  = self::reconcile_item_version( $item, $state );
		echo '<section class="wps-hero" style="' . esc_attr( self::palette( $item['name'] ) ) . '" data-wps-app="' . esc_attr( self::sheet_data( $item, $type, $state ) ) . '" tabindex="0" role="button" aria-label="' . esc_attr( $item['name'] ) . '">';
		echo '<div class="wps-hero-copy"><span class="wps-eyebrow">' . esc_html( isset( $item['featured']['label'] ) ? $item['featured']['label'] : '' ) . '</span><h2>' . esc_html( $item['name'] ) . '</h2>';
		echo '<p class="wps-hero-desc">' . esc_html( wp_trim_words( wp_strip_all_tags( (string) $item['description'] ), 22 ) ) . '</p>';
		echo '<p class="wps-hero-why">' . esc_html( self::featured_evidence( $item ) ) . '</p><div class="wps-hero-action">';
		self::action( $item, $type, $state );
		echo '</div></div>';
		self::app_icon( $item['name'], $item['image'], 'wps-icon--hero' );
		echo '</section>';
	}

	/**
	 * Marketplace statistics a source actually reports; nothing is estimated or invented.
	 *
	 * @param array $item Catalog item.
	 * @return string[] Display strings (rating, installs, stars).
	 */
	private static function row_stats( $item ) {
		$stats = array();
		$rate  = isset( $item['rating'] ) ? (int) $item['rating'] : 0;
		$count = isset( $item['num_ratings'] ) ? (int) $item['num_ratings'] : 0;
		if ( $rate > 0 && $rate <= 100 ) {
			$text = '★ ' . number_format_i18n( $rate / 20, 1 );
			if ( $count > 0 ) {
				$text .= ' (' . number_format_i18n( $count ) . ')';
			}
			$stats[] = $text;
		}
		$installs = isset( $item['active_installs'] ) ? (int) $item['active_installs'] : 0;
		if ( $installs > 0 ) {
			/* translators: %s: number of active installations. */
			$stats[] = sprintf( __( '%s+ instalacji', 'wp-store' ), number_format_i18n( $installs ) );
		}
		$stars = isset( $item['stars'] ) ? (int) $item['stars'] : 0;
		if ( $stars > 0 ) {
			$stats[] = '☆ ' . number_format_i18n( $stars );
		}
		return $stats;
	}

	/**
	 * Catalog row.
	 *
	 * @param array  $item Catalog item.
	 * @param string $type Resource type.
	 * @return void
	 */
	private static function row( $item, $type ) {
		$state = self::state( $item, $type );
		$item  = self::reconcile_item_version( $item, $state );
		$meta  = array();
		if ( '' !== (string) $item['author'] ) {
			$meta[] = wp_strip_all_tags( (string) $item['author'] );
		}
		if ( '' !== (string) $item['version'] ) {
			$meta[] = 'v' . WP_Store_Release_Parser::normalize_version( $item['version'] );
		}
		if ( isset( $item['version_status'] ) && 'installed' === $item['version_status'] ) {
			$meta[] = __( 'Zainstalowana', 'wp-store' );
		} elseif ( isset( $item['version_status'] ) && 'available' === $item['version_status'] ) {
			$meta[] = __( 'W repozytorium', 'wp-store' );
		}
		$stats = self::row_stats( $item );
		echo '<article class="wps-row" data-wps-app="' . esc_attr( self::sheet_data( $item, $type, $state ) ) . '" tabindex="0">';
		self::app_icon( $item['name'], $item['image'] );
		echo '<div class="wps-row-body"><h3 class="wps-row-title">' . esc_html( $item['name'] ) . '</h3>';
		echo '<p class="wps-row-sub">' . esc_html( implode( ' · ', $meta ) ) . '</p>';
		if ( ! empty( $stats ) ) {
			echo '<p class="wps-row-stats">';
			foreach ( $stats as $stat ) {
				echo '<span class="wps-stat">' . esc_html( $stat ) . '</span>';
			}
			echo '</p>';
		}
		if ( ! empty( $item['featured']['label'] ) ) {
			echo '<p class="wps-row-why"><span class="wps-chip-static">' . esc_html( $item['featured']['label'] ) . '</span>' . esc_html( self::featured_evidence( $item ) ) . '</p>';
		}
		echo '<p class="wps-row-desc">' . esc_html( wp_trim_words( wp_strip_all_tags( (string) $item['description'] ), 20 ) ) . '</p></div>';
		echo '<div class="wps-row-action">';
		self::action( $item, $type, $state );
		echo '</div></article>';
	}

	/**
	 * Render the Installed-page warning for resources without assigned sources.
	 *
	 * @param array $unassigned Resources that need source assignment.
	 * @return void
	 */
	private static function render_unassigned_notice( $unassigned ) {
		$unassigned_plugins = array_filter(
			$unassigned,
			function ( $resource ) {
				return isset( $resource['type'] ) && 'plugin' === $resource['type'];
			}
		);
		if ( empty( $unassigned_plugins ) ) {
			return;
		}

		$count = count( $unassigned_plugins );
		echo '<div class="wps-callout is-danger" role="alert" aria-live="polite"><div>';
		echo '<strong>' . esc_html__( 'Wymagane przypisanie źródła aktualizacji', 'wp-store' ) . '</strong>';
		/* translators: %d: number of installed plugins without an update source. */
		echo '<span>' . sprintf( esc_html__( 'Liczba wtyczek bez przypisanego źródła: %d. Mogą nie otrzymywać aktualizacji zarządzanych przez WP Store.', 'wp-store' ), absint( $count ) ) . '</span>';
		echo '<ul class="wps-unassigned-links">';
		foreach ( $unassigned_plugins as $resource ) {
			/* translators: %s: resource type (plugin or theme). */
			$type_label = 'plugin' === $resource['type'] ? __( 'wtyczka', 'wp-store' ) : __( 'motyw', 'wp-store' );
			echo '<li><a href="' . esc_url(
				self::url(
					array(
						'tab'  => 'installed',
						'kind' => 'plugin' === $resource['type'] ? 'plugins' : 'themes',
					)
				) . '#' . $resource['id']
			) . '">' . esc_html( $resource['name'] . ' (' . $type_label . ')' ) . '</a></li>';
		}
		echo '</ul></div></div>';
	}

	/**
	 * Render the source assignment status shared by plugin and theme rows.
	 *
	 * @param array|null $warning Unassigned resource details, if applicable.
	 * @param string     $source  Assigned source label.
	 * @return void
	 */
	private static function render_source_status( $warning, $source ) {
		if ( $warning ) {
			echo '<span class="wps-source-warning" role="status">' . esc_html__( 'Nieprzypisano', 'wp-store' ) . '</span>';
			return;
		}

		echo esc_html( $source );
	}

	/**
	 * Resolve the user-facing label for an explicitly assigned update source.
	 *
	 * WordPress.org is a provider label, not a repository identity. GitHub
	 * assignments retain their canonical owner/repository identifier.
	 *
	 * @param array|null $mapping Ownership mapping.
	 * @param string     $fallback Label used when no source is assigned.
	 * @return string
	 */
	private static function source_label( $mapping, $fallback ) {
		if ( ! is_array( $mapping ) ) {
			return (string) $fallback;
		}

		if ( isset( $mapping['source_id'] ) && 'wordpress.org' === $mapping['source_id'] ) {
			return __( 'WordPress.org', 'wp-store' );
		}

		return ! empty( $mapping['repo_full_name'] ) ? (string) $mapping['repo_full_name'] : (string) $fallback;
	}

	/**
	 * Resolve an installed plugin label without conflating source and update policy.
	 *
	 * @param array|null $mapping Explicit source ownership.
	 * @param bool       $blocked Whether WordPress.org updates are disabled by the administrator.
	 * @return string
	 */
	private static function installed_plugin_source_label( $mapping, $blocked ) {
		if ( is_array( $mapping ) && ! empty( $mapping['source_id'] ) && ! empty( $mapping['repo_full_name'] ) ) {
			return self::source_label( $mapping, __( 'Nieprzypisano', 'wp-store' ) );
		}

		return $blocked ? __( 'Własna wtyczka', 'wp-store' ) : __( 'Nieprzypisano', 'wp-store' );
	}

	/**
	 * Determine whether a manifest entry contains explicit source ownership.
	 *
	 * WordPress.org is a valid owner too; a missing GitHub mapping alone is not
	 * sufficient to classify a resource as unresolved when another origin is saved.
	 *
	 * @param array|null $mapping Resource ownership mapping.
	 * @param array      $sources Available configured sources.
	 * @return bool
	 */
	private static function has_source_assignment( $mapping, $sources ) {
		if ( ! is_array( $mapping ) || empty( $mapping['source_id'] ) || empty( $mapping['repo_full_name'] ) ) {
			return false;
		}

		$source_id  = (string) $mapping['source_id'];
		$repository = strtolower( trim( (string) $mapping['repo_full_name'] ) );
		if ( 'wordpress.org' === $source_id ) {
			return 0 === strpos( $repository, 'wordpress.org/' );
		}

		// A persisted GitHub mapping is not usable when its publisher has been removed.
		// Disabled publishers remain valid because they are still present in the registry.
		return isset( $sources[ $source_id ] ) && is_array( $sources[ $source_id ] );
	}

	/**
	 * Build the current list of installed resources without explicit source ownership.
	 *
	 * Administrator-marked user-owned plugins and WP Store itself are excluded.
	 * The list is deliberately computed from live installed resources and the
	 * authoritative manifest on every render; it is never cached in a transient.
	 *
	 * @param array  $plugins   Installed plugin data keyed by plugin file.
	 * @param array  $themes    Installed theme names keyed by stylesheet.
	 * @param string $self_file WP Store's own plugin file.
	 * @return array
	 */
	private static function unassigned_resources( $plugins, $themes, $self_file ) {
		$unassigned = array();
		$blocked    = WP_Store_Updater::blocked();
		$manifest   = WP_Store_Manifest::all();
		$sources    = WP_Store_Sources::all();

		foreach ( $plugins as $file => $plugin ) {
			if ( $file === $self_file || in_array( $file, $blocked, true ) ) {
				continue;
			}
			if ( self::has_source_assignment( WP_Store_Manifest::by_file( $file ), $sources ) ) {
				continue;
			}
			$unassigned[] = array(
				'type' => 'plugin',
				'file' => $file,
				'name' => isset( $plugin['Name'] ) ? $plugin['Name'] : basename( $file ),
				'id'   => 'wps-unassigned-plugin-' . md5( $file ),
			);
		}

		foreach ( $themes as $stylesheet => $theme_name ) {
			$mapping = null;
			foreach ( $manifest as $candidate ) {
				if ( isset( $candidate['type'], $candidate['stylesheet'] )
					&& 'theme' === $candidate['type']
					&& $candidate['stylesheet'] === $stylesheet
				) {
					$mapping = $candidate;
					break;
				}
			}
			if ( self::has_source_assignment( $mapping, $sources ) ) {
				continue;
			}
			$unassigned[] = array(
				'type' => 'theme',
				'file' => $stylesheet,
				'name' => '' !== (string) $theme_name ? (string) $theme_name : $stylesheet,
				'id'   => 'wps-unassigned-theme-' . md5( $stylesheet ),
			);
		}

		return $unassigned;
	}

	/**
	 * Installed plugins and themes.
	 *
	 * @return void
	 */
	private static function installed() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		self::head( __( 'Zainstalowane', 'wp-store' ), __( 'Zarządzaj wtyczkami i motywami oraz źródłem ich aktualizacji.', 'wp-store' ) );

		$self_mapping = WP_Store_Updater::self_mapping();
		$self_file    = $self_mapping['plugin_file'];
		$plugins      = get_plugins();
		$themes       = wp_get_themes();
		$theme_names  = array();
		foreach ( $themes as $stylesheet => $theme ) {
			$theme_names[ $stylesheet ] = (string) $theme->get( 'Name' );
		}
		$unassigned       = self::unassigned_resources( $plugins, $theme_names, $self_file );
		$unassigned_index = array();
		foreach ( $unassigned as $resource ) {
			$unassigned_index[ $resource['type'] . ':' . $resource['file'] ] = $resource;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view filter.
		$kind = isset( $_GET['kind'] ) && 'themes' === sanitize_key( wp_unslash( $_GET['kind'] ) ) ? 'themes' : 'plugins';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view filter.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$status = in_array( $status, array( 'active', 'inactive', 'update' ), true ) ? $status : '';

		self::render_unassigned_notice( $unassigned );

		$counts = self::installed_counts( $plugins, $themes );
		self::installed_controls( $kind, $status, $counts );

		if ( 0 === $counts[ $kind ][ '' === $status ? 'all' : $status ] ) {
			self::empty_state(
				'search',
				__( 'Nic do pokazania', 'wp-store' ),
				__( 'Żadna pozycja nie spełnia wybranego filtra.', 'wp-store' ),
				__( 'Pokaż wszystkie', 'wp-store' ),
				self::url(
					array(
						'tab'  => 'installed',
						'kind' => $kind,
					)
				)
			);
		}

		if ( 'plugins' === $kind && $counts['plugins'][ '' === $status ? 'all' : $status ] > 0 ) {
			echo '<section class="wps-group"><h2 class="wps-group-title screen-reader-text">' . esc_html__( 'Wtyczki', 'wp-store' ) . '</h2><ul class="wps-list">';
		}
		foreach ( 'plugins' === $kind ? $plugins : array() as $file => $plugin ) {
			$mapping    = self::plugin_update_mapping( $file );
			$slug       = '.' === dirname( $file ) ? sanitize_title( basename( $file, '.php' ) ) : sanitize_title( dirname( $file ) );
			$is_blocked = in_array( $file, WP_Store_Updater::blocked(), true );
			$source     = self::installed_plugin_source_label( $mapping, $is_blocked );
			if ( $file === $self_file ) {
				// WP Store updates itself from its own release through a built-in mapping.
				$source = 'mariuszjarota/wp-store';
			}
			$image = is_array( $mapping ) ? WP_Store_Updater::mapped_icon( $mapping ) : '';
			if ( ! is_array( $mapping ) ) {
				$preferred = WP_Store_Sources::preferred_repo( $slug, 'plugin' );
				$image     = $preferred && isset( $preferred['image'] ) ? $preferred['image'] : '';
			}
			$state = self::installed_index( 'plugin' );
			$info  = self::installed_plugin_state( $file, $slug, $state );
			if ( ! self::installed_matches( $status, is_plugin_active( $file ), ! empty( $info['update'] ) ) ) {
				continue;
			}
			$warning = isset( $unassigned_index[ 'plugin:' . $file ] ) ? $unassigned_index[ 'plugin:' . $file ] : null;
			$row_id  = $warning ? $warning['id'] : '';
			echo '<li class="wps-list-row' . ( $warning ? ' is-unassigned' : '' ) . '"' . ( $warning ? ' id="' . esc_attr( $row_id ) . '"' : '' ) . '>';
			self::app_icon( $plugin['Name'], $image, 'wps-icon--sm' );
			echo '<div class="wps-list-body"><strong>' . esc_html( $plugin['Name'] ) . '</strong><span>v' . esc_html( $plugin['Version'] ) . ' · ';
			self::render_source_status( $warning, $source );
			echo '</span></div><div class="wps-list-controls">';
			if ( ! empty( $info['update'] ) && current_user_can( 'update_plugins' ) ) {
				echo '<button type="button" class="wps-btn wps-btn--update" data-wps-action="update" data-type="plugin" data-file="' . esc_attr( $file ) . '">' . esc_html__( 'Aktualizuj', 'wp-store' ) . '</button>';
			}
			if ( current_user_can( 'activate_plugins' ) && $file !== $self_file ) {
				echo '<label class="wps-switch" title="' . esc_attr__( 'Aktywna', 'wp-store' ) . '"><input type="checkbox" data-wps-action="toggle" data-type="plugin" data-file="' . esc_attr( $file ) . '" ' . checked( is_plugin_active( $file ), true, false ) . '><span aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( $plugin['Name'] ) . '</span></label>';
			}
			self::overflow_menu( 'plugin', $file, $mapping, $slug, $file === $self_file );
			echo '</div></li>';
		}
		if ( 'plugins' === $kind && $counts['plugins'][ '' === $status ? 'all' : $status ] > 0 ) {
			echo '</ul></section>';
		}

		if ( 'themes' === $kind && $counts['themes'][ '' === $status ? 'all' : $status ] > 0 ) {
			echo '<section class="wps-group"><h2 class="wps-group-title screen-reader-text">' . esc_html__( 'Motywy', 'wp-store' ) . '</h2><ul class="wps-list">';
		}
		foreach ( 'themes' === $kind ? $themes : array() as $stylesheet => $theme ) {
			$mapping = null;
			foreach ( WP_Store_Manifest::all() as $item ) {
				if ( isset( $item['type'], $item['stylesheet'] ) && 'theme' === $item['type'] && $item['stylesheet'] === $stylesheet ) {
					$mapping = $item;
					break;
				}
			}
			$source = self::source_label( $mapping, __( 'Nieprzypisano', 'wp-store' ) );
			if ( ! is_array( $mapping ) ) {
				$preferred = WP_Store_Sources::preferred_repo( $stylesheet, 'theme' );
				if ( $preferred ) {
					$source = $preferred['full'];
				}
			}
			$state  = self::installed_index( 'theme' );
			$key    = sanitize_title( $stylesheet );
			$info   = isset( $state[ $key ] ) ? $state[ $key ] : array(
				'update' => false,
				'active' => false,
			);
			$active = get_stylesheet() === $stylesheet;
			$image  = is_array( $mapping ) ? WP_Store_Updater::mapped_icon( $mapping, (string) $theme->get_screenshot() ) : '';
			if ( ! is_array( $mapping ) ) {
				$preferred = WP_Store_Sources::preferred_repo( $stylesheet, 'theme' );
				$image     = $preferred && isset( $preferred['image'] ) ? $preferred['image'] : (string) $theme->get_screenshot();
			}
			if ( ! self::installed_matches( $status, $active, ! empty( $info['update'] ) ) ) {
				continue;
			}
			$warning = isset( $unassigned_index[ 'theme:' . $stylesheet ] ) ? $unassigned_index[ 'theme:' . $stylesheet ] : null;
			echo '<li class="wps-list-row' . ( $warning ? ' is-unassigned' : '' ) . '"' . ( $warning ? ' id="' . esc_attr( $warning['id'] ) . '"' : '' ) . '>';
			self::app_icon( (string) $theme->get( 'Name' ), $image, 'wps-icon--sm' );
			echo '<div class="wps-list-body"><strong>' . esc_html( (string) $theme->get( 'Name' ) ) . '</strong><span>v' . esc_html( (string) $theme->get( 'Version' ) ) . ' · ';
			self::render_source_status( $warning, $source );
			echo '</span></div><div class="wps-list-controls">';
			if ( ! empty( $info['update'] ) && current_user_can( 'update_themes' ) ) {
				echo '<button type="button" class="wps-btn wps-btn--update" data-wps-action="update" data-type="theme" data-file="' . esc_attr( $stylesheet ) . '">' . esc_html__( 'Aktualizuj', 'wp-store' ) . '</button>';
			}
			if ( $active ) {
				echo '<span class="wps-state">';
				self::icon( 'check' );
				echo esc_html__( 'Aktywny', 'wp-store' ) . '</span>';
			} elseif ( current_user_can( 'switch_themes' ) ) {
				echo '<button type="button" class="wps-btn wps-btn--soft" data-wps-action="activate" data-type="theme" data-file="' . esc_attr( $stylesheet ) . '">' . esc_html__( 'Aktywuj', 'wp-store' ) . '</button>';
			}
			self::overflow_menu( 'theme', $stylesheet, $mapping, $key, $active );
			echo '</div></li>';
		}
		if ( 'themes' === $kind && $counts['themes'][ '' === $status ? 'all' : $status ] > 0 ) {
			echo '</ul></section>';
		}
	}

	/**
	 * Whether a resource passes the status filter of the Installed screen.
	 *
	 * @param string $status Filter: empty, active, inactive or update.
	 * @param bool   $active Whether the resource is active.
	 * @param bool   $update Whether an update is available.
	 * @return bool
	 */
	private static function installed_matches( $status, $active, $update ) {
		if ( 'active' === $status ) {
			return $active;
		}
		if ( 'inactive' === $status ) {
			return ! $active;
		}
		if ( 'update' === $status ) {
			return $update;
		}
		return true;
	}

	/**
	 * Count installed resources per kind and status filter.
	 *
	 * @param array $plugins Installed plugins keyed by file.
	 * @param array $themes  Installed themes keyed by stylesheet.
	 * @return array kind => (all, active, inactive, update).
	 */
	private static function installed_counts( $plugins, $themes ) {
		$counts = array(
			'plugins' => array(
				'all'      => 0,
				'active'   => 0,
				'inactive' => 0,
				'update'   => 0,
			),
			'themes'  => array(
				'all'      => 0,
				'active'   => 0,
				'inactive' => 0,
				'update'   => 0,
			),
		);
		$tally  = static function ( $kind, $active, $update ) use ( &$counts ) {
			++$counts[ $kind ]['all'];
			++$counts[ $kind ][ $active ? 'active' : 'inactive' ];
			if ( $update ) {
				++$counts[ $kind ]['update'];
			}
		};
		$state  = self::installed_index( 'plugin' );
		foreach ( array_keys( $plugins ) as $file ) {
			$slug = '.' === dirname( $file ) ? sanitize_title( basename( $file, '.php' ) ) : sanitize_title( dirname( $file ) );
			$info = self::installed_plugin_state( $file, $slug, $state );
			$tally( 'plugins', is_plugin_active( $file ), ! empty( $info['update'] ) );
		}
		$state = self::installed_index( 'theme' );
		foreach ( array_keys( $themes ) as $stylesheet ) {
			$key = sanitize_title( $stylesheet );
			$tally( 'themes', get_stylesheet() === $stylesheet, ! empty( $state[ $key ]['update'] ) );
		}
		return $counts;
	}

	/**
	 * Plugin/theme switcher and status filter of the Installed screen.
	 *
	 * @param string $kind   plugins or themes.
	 * @param string $status Active status filter.
	 * @param array  $counts Result of installed_counts().
	 * @return void
	 */
	private static function installed_controls( $kind, $status, $counts ) {
		echo '<div class="wps-toolbar"><div class="wps-chips wps-seg" role="group" aria-label="' . esc_attr__( 'Rodzaj', 'wp-store' ) . '">';
		foreach ( array(
			'plugins' => __( 'Wtyczki', 'wp-store' ),
			'themes'  => __( 'Motywy', 'wp-store' ),
		) as $key => $label ) {
			echo '<a class="wps-chip' . ( $kind === $key ? ' is-active' : '' ) . '"' . ( $kind === $key ? ' aria-current="true"' : '' ) . ' href="' . esc_url(
				self::url(
					array(
						'tab'  => 'installed',
						'kind' => $key,
					)
				)
			) . '">' . esc_html( $label ) . ' <span class="wps-count">' . esc_html( (string) $counts[ $key ]['all'] ) . '</span></a>';
		}
		echo '</div></div>';
		echo '<div class="wps-cats wps-cats--static" role="group" aria-label="' . esc_attr__( 'Status', 'wp-store' ) . '">';
		foreach ( array(
			''         => array( 'all', __( 'Wszystkie', 'wp-store' ) ),
			'active'   => array( 'active', __( 'Aktywne', 'wp-store' ) ),
			'inactive' => array( 'inactive', __( 'Nieaktywne', 'wp-store' ) ),
			'update'   => array( 'update', __( 'Do aktualizacji', 'wp-store' ) ),
		) as $filter => $def ) {
			$args = array(
				'tab'  => 'installed',
				'kind' => $kind,
			);
			if ( '' !== $filter ) {
				$args['status'] = $filter;
			}
			echo '<a class="wps-cat' . ( $status === $filter ? ' is-active' : '' ) . '"' . ( $status === $filter ? ' aria-current="true"' : '' ) . ' href="' . esc_url( self::url( $args ) ) . '">' . esc_html( $def[1] ) . ' <span class="wps-count">' . esc_html( (string) $counts[ $kind ][ $def[0] ] ) . '</span></a>';
		}
		echo '</div>';
	}

	/**
	 * Per-row overflow menu: change the update source and delete.
	 *
	 * @param string     $type      Plugin or theme.
	 * @param string     $file      Plugin file or stylesheet.
	 * @param array|null $mapping   Ownership mapping.
	 * @param string     $slug      Resource slug.
	 * @param bool       $protected Whether deletion is blocked.
	 * @return void
	 */
	private static function overflow_menu( $type, $file, $mapping, $slug, $protected ) {
		$can_delete = ! $protected && current_user_can( 'plugin' === $type ? 'delete_plugins' : 'delete_themes' );
		$options    = '';
		$current    = self::has_source_assignment( $mapping, WP_Store_Sources::all() ) ? $mapping : array();
		$candidates = array();
		if ( empty( $current ) && 'plugin' === $type && current_user_can( 'manage_options' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			if ( 0 === validate_file( $file ) && file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
				$plugin_data   = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
				$candidates    = WP_Store_Sources::plugin_candidates( $file, $plugin_data );
				$plugin_slug   = '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file );
				$org_candidate = WP_Store_Sources::wordpress_org_plugin_candidate( $plugin_slug );
				if ( is_array( $org_candidate ) ) {
					$candidates[] = $org_candidate;
				}
			}
		} elseif ( 'theme' === $type && current_user_can( 'manage_options' ) ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
			$theme = wp_get_theme( $file );
			if ( $theme->exists() ) {
				$theme_data           = array(
					'Name'       => $theme->get( 'Name' ),
					'Author'     => $theme->get( 'Author' ),
					'TextDomain' => $theme->get( 'TextDomain' ),
				);
				$candidates           = WP_Store_Sources::theme_candidates( $file, $theme_data );
				$matched_repositories = array();
				foreach ( $candidates as $candidate ) {
					$matched_repositories[ strtolower( $candidate['source_id'] . '|' . $candidate['full'] ) ] = true;
				}
				foreach ( WP_Store_Sources::all_repos( 'theme' ) as $repository ) {
					$key = strtolower( $repository['source_id'] . '|' . $repository['full'] );
					if ( ! isset( $matched_repositories[ $key ] ) ) {
						$repository['manual_assignment'] = true;
						$candidates[]                    = $repository;
					}
				}
				$org_candidate = WP_Store_Sources::wordpress_org_theme_candidate( $file );
				if ( is_array( $org_candidate ) ) {
					$candidates[] = $org_candidate;
				}
			}
		}
		foreach ( $candidates as $repository ) {
			if ( empty( $repository['source_id'] ) ) {
				continue;
			}
			$full = ! empty( $repository['repo_full_name'] ) ? $repository['repo_full_name'] : ( isset( $repository['full'] ) ? $repository['full'] : '' );
			if ( '' === $full ) {
				continue;
			}
			$is_current = isset( $current['source_id'], $current['repo_full_name'] )
				&& $current['source_id'] === $repository['source_id']
				&& 0 === strcasecmp( $current['repo_full_name'], $full );
			$label      = 'wordpress.org' === $repository['source_id'] ? 'WordPress.org' : $full;
			if ( ! empty( $repository['manual_assignment'] ) ) {
				$label .= ' — ' . __( 'wybór ręczny', 'wp-store' );
			}
			$options .= '<option value="' . esc_attr( $repository['source_id'] . '|' . $full ) . '" ' . selected( $is_current, true, false ) . '>' . esc_html( $label ) . '</option>';
		}
		if ( empty( $current ) && 1 < count( $candidates ) && '' !== $options ) {
			$options = '<option value="" selected disabled>' . esc_html__( 'Wybierz repozytorium...', 'wp-store' ) . '</option>' . $options;
		}
		$can_block    = 'plugin' === $type && ! $protected && current_user_can( 'update_plugins' );
		$can_assign   = empty( $current ) && current_user_can( 'manage_options' ) && in_array( $type, array( 'plugin', 'theme' ), true );
		$can_discover = 'theme' === $type && current_user_can( 'manage_options' );
		if ( '' === $options && empty( $candidates ) && ! $can_delete && ! $can_block && ! $can_assign && ! $can_discover ) {
			return;
		}
		echo '<details class="wps-menu"><summary aria-label="' . esc_attr__( 'Więcej', 'wp-store' ) . '">';
		self::icon( 'more' );
		echo '</summary><div class="wps-menu-pop">';
		if ( '' !== $options ) {
			$field        = 'plugin' === $type ? 'plugin_file' : 'stylesheet';
			$assigning    = empty( $current );
			$form_label   = $assigning ? __( 'Przypisz repozytorium aktualizacji', 'wp-store' ) : __( 'Źródło aktualizacji', 'wp-store' );
			$button_label = $assigning ? __( 'Przypisz', 'wp-store' ) : __( 'Zapisz źródło', 'wp-store' );
			echo '<form class="wps-pin-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><label>' . esc_html( $form_label ) . '</label>';
			echo '<input type="hidden" name="action" value="wp_store_pin_source"><input type="hidden" name="type" value="' . esc_attr( $type ) . '"><input type="hidden" name="' . esc_attr( $field ) . '" value="' . esc_attr( $file ) . '">';
			wp_nonce_field( 'wp_store_pin_source' );
			echo '<select name="target" required>' . $options . '</select><button type="submit" class="wps-btn wps-btn--soft">' . esc_html( $button_label ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Options are escaped when built above.
		} elseif ( 'plugin' === $type && empty( $current ) && current_user_can( 'manage_options' ) ) {
			echo '<p class="wps-menu-item">' . esc_html__( 'Nie znaleziono automatycznie pasującego źródła aktualizacji. Możesz wybrać WordPress.org lub wykryte repozytorium GitHub.', 'wp-store' ) . '</p>';
			$discover_action = 'plugin' === $type ? 'wp_store_discover_plugin' : 'wp_store_discover_theme';
			$discover_field  = 'plugin' === $type ? 'plugin_file' : 'stylesheet';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $discover_action ) . '"><input type="hidden" name="' . esc_attr( $discover_field ) . '" value="' . esc_attr( $file ) . '">';
			wp_nonce_field( 'plugin' === $type ? 'wp_store_discover_plugin' : 'wp_store_discover_theme' );
			echo '<button type="submit" class="wps-menu-item">' . esc_html__( 'Ponów wykrywanie repozytoriów', 'wp-store' ) . '</button></form>';
		}
		if ( $can_discover ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_discover_theme"><input type="hidden" name="stylesheet" value="' . esc_attr( $file ) . '">';
			wp_nonce_field( 'wp_store_discover_theme' );
			echo '<button type="submit" class="wps-menu-item">' . esc_html__( 'Odśwież wykrywanie i sprawdź WordPress.org', 'wp-store' ) . '</button></form>';
		}
		if ( $can_block ) {
			$is_blocked = in_array( $file, WP_Store_Updater::blocked(), true );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_block_wporg"><input type="hidden" name="plugin_file" value="' . esc_attr( $file ) . '"><input type="hidden" name="op" value="' . esc_attr( $is_blocked ? 'allow' : 'block' ) . '">';
			wp_nonce_field( 'wp_store_block_wporg' );
			echo '<button type="submit" class="wps-menu-item">' . esc_html( $is_blocked ? __( 'Przywróć aktualizacje z WordPress.org', 'wp-store' ) : __( 'To moja wtyczka — nie aktualizuj z WordPress.org', 'wp-store' ) ) . '</button></form>';
		}
		if ( $can_delete ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-confirm="' . esc_attr__( 'Na pewno usunąć ten dodatek?', 'wp-store' ) . '"><input type="hidden" name="action" value="wp_store_delete"><input type="hidden" name="type" value="' . esc_attr( $type ) . '">';
			echo '<input type="hidden" name="' . esc_attr( 'plugin' === $type ? 'plugin_file' : 'slug' ) . '" value="' . esc_attr( $file ) . '">';
			wp_nonce_field( 'wp_store_delete' );
			echo '<button type="submit" class="wps-menu-danger">' . esc_html__( 'Usuń', 'wp-store' ) . '</button></form>';
		}
		echo '</div></details>';
	}

	/**
	 * Short compatibility note from an update offer (tested WP version, minimum PHP).
	 *
	 * @param object|array $offer Update offer.
	 * @return string
	 */
	private static function compat( $offer ) {
		$offer = (array) $offer;
		$parts = array();
		if ( ! empty( $offer['tested'] ) ) {
			/* translators: %s: WordPress version the update was tested with. */
			$parts[] = sprintf( __( 'testowane z WP %s', 'wp-store' ), (string) $offer['tested'] );
		}
		if ( ! empty( $offer['requires_php'] ) ) {
			/* translators: %s: minimum PHP version. */
			$parts[] = sprintf( __( 'PHP %s+', 'wp-store' ), (string) $offer['requires_php'] );
		}
		return implode( ', ', $parts );
	}

	/**
	 * The pending WordPress Core update, if the user may apply it.
	 *
	 * @return object|null
	 */
	private static function core_offer() {
		if ( ! current_user_can( 'update_core' ) ) {
			return null;
		}
		if ( ! function_exists( 'get_core_updates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}
		foreach ( (array) get_core_updates() as $candidate ) {
			if ( is_object( $candidate ) && isset( $candidate->response ) && in_array( $candidate->response, array( 'upgrade', 'development' ), true ) ) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * WordPress Core row. The update itself runs in WordPress' own handler, which
	 * keeps its filesystem credentials, maintenance mode and locking safeguards.
	 *
	 * @param object $offer Core update offer.
	 * @return void
	 */
	private static function core_row( $offer ) {
		$new   = isset( $offer->current ) ? (string) $offer->current : '';
		$notes = array( get_bloginfo( 'version' ) . ' → ' . $new, 'WordPress.org' );
		if ( ! empty( $offer->php_version ) ) {
			/* translators: %s: minimum PHP version. */
			$notes[] = sprintf( __( 'PHP %s+', 'wp-store' ), (string) $offer->php_version );
		}
		if ( ! empty( $offer->mysql_version ) ) {
			/* translators: %s: minimum MySQL version. */
			$notes[] = sprintf( __( 'MySQL %s+', 'wp-store' ), (string) $offer->mysql_version );
		}
		echo '<section class="wps-group"><h2 class="wps-group-title">WordPress</h2><ul class="wps-list"><li class="wps-list-row wps-core-row">';
		self::app_icon( 'WordPress', '', 'wps-icon--sm' );
		echo '<div class="wps-list-body"><strong>' . esc_html__( 'WordPress Core', 'wp-store' ) . '</strong><span>' . esc_html( implode( ' · ', $notes ) ) . '</span></div><div class="wps-list-controls">';
		echo '<form method="post" action="' . esc_url( admin_url( 'update-core.php?action=do-core-upgrade' ) ) . '" data-confirm="' . esc_attr__( 'Zaktualizować WordPress? Zalecamy wcześniejszą kopię zapasową.', 'wp-store' ) . '">';
		wp_nonce_field( 'upgrade-core' );
		echo '<input type="hidden" name="version" value="' . esc_attr( $new ) . '"><input type="hidden" name="locale" value="' . esc_attr( isset( $offer->locale ) ? (string) $offer->locale : '' ) . '">';
		echo '<button type="submit" name="upgrade" class="wps-btn wps-btn--update">' . esc_html__( 'Aktualizuj WordPress', 'wp-store' ) . '</button></form>';
		echo '</div></li></ul><p class="wps-footnote">' . esc_html__( 'Core nie jest częścią „Aktualizuj wszystko” — jego aktualizacja przebiega w oficjalnym mechanizmie WordPress z trybem konserwacji.', 'wp-store' ) . '</p></section>';
	}

	/**
	 * Pending updates and update health.
	 *
	 * @return void
	 */
	private static function updates() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		$last         = absint( get_option( 'wp_store_last_check', 0 ) );
		$last_attempt = absint( get_option( 'wp_store_last_check_attempt', 0 ) );
		$check_result = (string) get_option( 'wp_store_last_check_result', '' );

		$subtitle = $last > 0
			/* translators: %s: time since the last successful check, e.g. "5 minutes". */
			? sprintf( __( 'GitHub pomyślnie sprawdzono %s temu.', 'wp-store' ), human_time_diff( $last ) )
			: __( 'Źródła GitHub są sprawdzane w tle.', 'wp-store' );
		if ( in_array( $check_result, array( 'failed', 'incomplete', 'partial' ), true ) && $last_attempt > 0 ) {
			$subtitle .= ' ' . sprintf(
				/* translators: 1: check result, 2: time since the attempt. */
				__( 'Ostatnia próba zakończyła się: %1$s (%2$s temu).', 'wp-store' ),
				'partial' === $check_result ? __( 'częściowym wynikiem', 'wp-store' ) : ( 'incomplete' === $check_result ? __( 'niekompletna', 'wp-store' ) : __( 'błędem weryfikacji', 'wp-store' ) ),
				human_time_diff( $last_attempt )
			);
		}

		self::head( __( 'Aktualizacje', 'wp-store' ), __( 'Wtyczki, motywy i WordPress w jednym miejscu.', 'wp-store' ) );

		$rows    = array();
		$plugins = get_site_transient( 'update_plugins' );
		if ( is_object( $plugins ) && ! empty( $plugins->response ) ) {
			$installed = get_plugins();
			foreach ( (array) $plugins->response as $file => $offer ) {
				if ( ! isset( $installed[ $file ] ) ) {
					continue;
				}
				$rows[] = self::plugin_update_row( $file, $offer, $installed[ $file ] );
			}
		}
		$themes = get_site_transient( 'update_themes' );
		if ( is_object( $themes ) && ! empty( $themes->response ) ) {
			foreach ( (array) $themes->response as $stylesheet => $offer ) {
				$theme = wp_get_theme( $stylesheet );
				if ( ! $theme->exists() ) {
					continue;
				}
				$offer   = (array) $offer;
				$mapping = null;
				foreach ( WP_Store_Manifest::all() as $candidate ) {
					if ( 'theme' === $candidate['type'] && isset( $candidate['stylesheet'] ) && $stylesheet === $candidate['stylesheet'] ) {
						$mapping = $candidate;
						break;
					}
				}
				$rows[] = array(
					'type'    => 'theme',
					'file'    => $stylesheet,
					'name'    => (string) $theme->get( 'Name' ),
					'from'    => (string) $theme->get( 'Version' ),
					'to'      => isset( $offer['new_version'] ) ? (string) $offer['new_version'] : '',
					'source'  => self::source_label( $mapping, ! empty( $offer['_wp_store_source'] ) ? 'GitHub' : 'WordPress.org' ),
					'url'     => isset( $offer['url'] ) ? (string) $offer['url'] : '',
					'notes'   => '',
					'icon'    => WP_Store_Updater::mapped_icon( $mapping, (string) $theme->get_screenshot() ),
					'compat'  => self::compat( $offer ),
					'preview' => '',
				);
			}
		}

		$core    = self::core_offer();
		$pending = count( $rows ) + ( null === $core ? 0 : 1 );
		self::update_status_panel( self::update_status( $pending, $check_result ), $subtitle );
		if ( null !== $core ) {
			self::core_row( $core );
		}

		if ( $pending > 0 && ! empty( $rows ) ) {
			echo '<section class="wps-group"><div class="wps-section-head"><h2 class="wps-group-title">' . esc_html__( 'Dostępne aktualizacje', 'wp-store' ) . '</h2>';
			if ( count( $rows ) > 1 ) {
				echo '<button type="button" class="wps-btn wps-btn--update wps-update-all">' . esc_html__( 'Aktualizuj wszystko', 'wp-store' ) . '</button>';
			}
			echo '</div><ul class="wps-list">';
			foreach ( $rows as $row ) {
				echo '<li class="wps-list-row wps-update-row">';
				self::app_icon( $row['name'], $row['icon'], 'wps-icon--sm' );
				echo '<div class="wps-list-body"><strong>' . esc_html( $row['name'] ) . '</strong><span>' . esc_html( $row['from'] . ' → ' . $row['to'] . ' · ' . $row['source'] . ( '' !== $row['compat'] ? ' · ' . $row['compat'] : '' ) ) . '</span>';
				if ( '' !== $row['notes'] ) {
					echo '<details class="wps-notes"><summary>' . esc_html__( 'Co nowego', 'wp-store' ) . '</summary><p>' . esc_html( $row['notes'] ) . '</p></details>';
				}
				echo '</div><div class="wps-list-controls">';
				if ( '' !== $row['url'] ) {
					echo '<a class="wps-link" href="' . esc_url( $row['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Szczegóły', 'wp-store' ) . '</a>';
				}
				if ( 'plugin' === $row['type'] && 'WordPress.org' === $row['source'] && current_user_can( 'update_plugins' ) ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-confirm="' . esc_attr__( 'Ta wtyczka nie będzie już dostawać aktualizacji z WordPress.org. Kontynuować?', 'wp-store' ) . '"><input type="hidden" name="action" value="wp_store_block_wporg"><input type="hidden" name="plugin_file" value="' . esc_attr( $row['file'] ) . '"><input type="hidden" name="op" value="block"><input type="hidden" name="back" value="updates">';
					wp_nonce_field( 'wp_store_block_wporg' );
					echo '<button type="submit" class="wps-link" title="' . esc_attr__( 'Wtyczka o tym samym slugu na WordPress.org to inny projekt niż Twój', 'wp-store' ) . '">' . esc_html__( 'To moja wtyczka', 'wp-store' ) . '</button></form>';
				}
				echo '<button type="button" class="wps-btn wps-btn--update" data-wps-action="update" data-type="' . esc_attr( $row['type'] ) . '" data-file="' . esc_attr( $row['file'] ) . '">' . esc_html__( 'Aktualizuj', 'wp-store' ) . '</button></div></li>';
			}
			echo '</ul></section>';
		}

		// Health of the GitHub connection.
		echo '<section class="wps-group"><h2 class="wps-group-title">' . esc_html__( 'Kanały aktualizacji', 'wp-store' ) . '</h2><ul class="wps-channels">';
		$interval = (int) ( WP_Store_Updater::interval() / MINUTE_IN_SECONDS );
		foreach ( WP_Store_Sources::ordered() as $source ) {
			self::channel_card( $source );
		}
		echo '</ul><p class="wps-footnote">' . esc_html(
			sprintf(
				/* translators: %d: minutes between background checks. */
				__( 'W tle sprawdzamy wydania co %d min. Publiczne repozytoria są odpytywane przez github.com, a pozostałe zapytaniami warunkowymi (ETag), które nie zużywają limitu.', 'wp-store' ),
				$interval
			)
		) . '</p></section>';
	}

	/**
	 * Classify the Updates screen into one presentation state.
	 *
	 * The state comes only from the live pending count and the recorded result of the
	 * last manual or background check; nothing is inferred from elapsed time.
	 *
	 * @param int    $pending      Number of pending update rows (including Core).
	 * @param string $check_result Result of the last check: failed, incomplete, partial or empty.
	 * @return array state, title and text.
	 */
	private static function update_status( $pending, $check_result ) {
		$pending = max( 0, (int) $pending );
		if ( in_array( $check_result, array( 'failed', 'incomplete', 'partial' ), true ) ) {
			return array(
				'state' => 'attention',
				'title' => __( 'Nie udało się w pełni sprawdzić aktualizacji', 'wp-store' ),
				'text'  => $pending > 0
					/* translators: %d: number of pending updates. */
					? sprintf( __( 'Znane aktualizacje (%d) są poniżej, ale lista może być niekompletna. Spróbuj sprawdzić ponownie.', 'wp-store' ), $pending )
					: __( 'Lista może być niekompletna. Spróbuj sprawdzić ponownie albo użyj natywnego ekranu WordPress.', 'wp-store' ),
			);
		}
		if ( $pending > 0 ) {
			return array(
				'state' => 'pending',
				/* translators: %d: number of pending updates. */
				'title' => sprintf( _n( 'Dostępna aktualizacja: %d', 'Dostępne aktualizacje: %d', $pending, 'wp-store' ), $pending ),
				'text'  => __( 'Zaktualizuj wybrane pozycje poniżej lub wszystkie naraz.', 'wp-store' ),
			);
		}
		return array(
			'state' => 'ok',
			'title' => __( 'Wszystko jest aktualne', 'wp-store' ),
			'text'  => __( 'Nowe wersje pojawią się tutaj automatycznie.', 'wp-store' ),
		);
	}

	/**
	 * Status panel of the Updates screen: state, manual check, live progress and fallback route.
	 *
	 * @param array  $status   Result of update_status().
	 * @param string $subtitle Last-check sentence.
	 * @return void
	 */
	private static function update_status_panel( $status, $subtitle ) {
		$icon = 'ok' === $status['state'] ? 'installed' : ( 'attention' === $status['state'] ? 'alert' : 'updates' );
		echo '<section class="wps-status is-' . esc_attr( $status['state'] ) . '" aria-labelledby="wps-status-title">';
		echo '<span class="wps-status-icon" aria-hidden="true">';
		self::icon( $icon );
		echo '</span><div class="wps-status-copy"><h2 id="wps-status-title" class="wps-status-title">' . esc_html( $status['title'] ) . '</h2>';
		echo '<p class="wps-status-text">' . esc_html( $status['text'] ) . '</p>';
		echo '<p class="wps-status-meta">' . esc_html( $subtitle ) . '</p>';
		echo '<p class="wps-status-live" role="status" aria-live="polite" aria-atomic="true"></p></div>';
		echo '<div class="wps-status-actions"><button type="button" class="wps-btn wps-btn--update wps-check-updates">' . esc_html__( 'Sprawdź teraz', 'wp-store' ) . '</button>';
		if ( current_user_can( 'update_core' ) || current_user_can( 'update_plugins' ) || current_user_can( 'update_themes' ) ) {
			echo '<a class="wps-link" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'Natywny ekran aktualizacji WordPress', 'wp-store' ) . '</a>';
		}
		echo '</div></section>';
	}

	/**
	 * One update channel (GitHub source) with its health and API quota.
	 *
	 * @param array $source Source.
	 * @return void
	 */
	private static function channel_card( $source ) {
		$quota  = WP_Store_GitHub::quota( $source );
		$limit  = WP_Store_GitHub::limited_until( $source );
		$status = WP_Store_Sources::status( $source['id'] );
		$state  = 'ok';
		$label  = __( 'Działa', 'wp-store' );
		if ( $limit > 0 ) {
			$state = 'warn';
			$label = __( 'Limit API', 'wp-store' );
		} elseif ( is_array( $status ) && isset( $status['state'] ) && 'ok' !== $status['state'] ) {
			$state = 'error';
			$label = __( 'Błąd', 'wp-store' );
		}
		echo '<li class="wps-channel is-' . esc_attr( $state ) . '"><span class="wps-icon wps-icon--sm wps-icon--plain">';
		self::icon( 'github' );
		echo '</span><div class="wps-channel-body"><strong>' . esc_html( $source['owner'] ) . '</strong><span>';
		if ( $limit > 0 ) {
			/* translators: %s: time until GitHub API access resumes. */
			echo esc_html( sprintf( __( 'Limit GitHub API — wznowienie za %s', 'wp-store' ), human_time_diff( time(), $limit ) ) );
		} elseif ( is_array( $status ) && isset( $status['state'], $status['message'] ) && 'ok' !== $status['state'] ) {
			echo esc_html( (string) $status['message'] );
		} elseif ( $quota ) {
			/* translators: 1: remaining requests, 2: request limit. */
			echo esc_html( sprintf( __( 'Limit API: pozostało %1$d z %2$d', 'wp-store' ), $quota['remaining'], $quota['limit'] ) );
		} else {
			esc_html_e( 'Publiczne repozytoria są sprawdzane bez zużycia limitu API.', 'wp-store' );
		}
		echo '</span>';
		if ( $quota && $quota['limit'] > 0 ) {
			$ratio = (int) round( 100 * $quota['remaining'] / $quota['limit'] );
			$ratio = max( 0, min( 100, $ratio ) );
			echo '<div class="wps-progress wps-channel-quota" role="progressbar" aria-label="' . esc_attr__( 'Pozostały limit API', 'wp-store' ) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( (string) $ratio ) . '"><span style="width:' . esc_attr( (string) $ratio ) . '%"></span></div>';
		}
		echo '</div><span class="wps-chip-static' . ( 'ok' === $state ? ' is-private' : ' is-warn' ) . '">' . esc_html( $label ) . '</span></li>';
	}

	/**
	 * Configured sources and provider controls.
	 *
	 * @return void
	 */
	private static function sources() {
		$sources = WP_Store_Sources::ordered();
		self::head( __( 'Źródła', 'wp-store' ), __( 'Zarządzaj źródłami w jednym miejscu. Przeciągnij źródła GitHub, aby ustawić kolejność rozstrzygania identycznych slugów.', 'wp-store' ) );

		// Encryption key status.
		$has_key = defined( 'WP_STORE_ENCRYPTION_KEY' ) && WP_STORE_ENCRYPTION_KEY;
		if ( ! $has_key ) {
			echo '<div class="wps-callout is-warning"><div><strong>' . esc_html__( 'Ustaw własny klucz szyfrowania tokenów', 'wp-store' ) . '</strong><span>' . esc_html__( 'Dodaj do wp-config.php:', 'wp-store' ) . ' <code>define( \'WP_STORE_ENCRYPTION_KEY\', \'długi-losowy-sekret\' );</code></span></div></div>';
		}

		echo '<form id="wps-source-order-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_priorities">';
		wp_nonce_field( 'wp_store_priorities' );
		echo '</form>';

		echo '<ol class="wps-sources" data-wps-reorder>';
		foreach ( $sources as $source ) {
			self::source_card( $source );
		}
		self::wordpress_org_source_card();
		echo '</ol>';
		echo '<p class="wps-footnote">' . esc_html__( 'Kolejność źródeł GitHub jest zapisywana automatycznie. WordPress.org pozostaje na końcu listy, aby nie przejmować identycznych slugów projektów GitHub.', 'wp-store' ) . '</p>';

		// Add source.
		echo '<section class="wps-panel"><h2>' . esc_html__( 'Dodaj źródło', 'wp-store' ) . '</h2><p>' . esc_html__( 'Wpisz konto lub organizację GitHub (cały katalog) albo konkretne repozytorium, np. owner/repo lub adres URL. Dla prywatnych repozytoriów podaj token.', 'wp-store' ) . '</p>';
		echo '<form class="wps-add-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_add_source">';
		wp_nonce_field( 'wp_store_add_source' );
		echo '<input class="wps-input" name="target" required placeholder="owner  •  owner/repo  •  https://github.com/owner/repo" autocomplete="off" spellcheck="false">';
		echo '<input class="wps-input" type="password" name="token" autocomplete="new-password" placeholder="' . esc_attr__( 'Token (opcjonalnie — prywatne repozytoria)', 'wp-store' ) . '">';
		echo '<button type="submit" class="wps-btn wps-btn--update">' . esc_html__( 'Dodaj', 'wp-store' ) . '</button></form>';
		echo '<p class="wps-footnote">' . esc_html__( 'Token fine-grained: Metadata (read) i Contents (read-only). Jest szyfrowany AES-256-GCM i nigdy nie jest wyświetlany.', 'wp-store' ) . '</p></section>';
	}

	/**
	 * WordPress.org provider row in the unified source list.
	 *
	 * @return void
	 */
	private static function wordpress_org_source_card() {
		$settings = get_option( 'wp_store_settings', array() );
		$enabled  = ! array_key_exists( 'wporg', (array) $settings ) || ! empty( $settings['wporg'] );
		$post     = esc_url( admin_url( 'admin-post.php' ) );
		echo '<li class="wps-source' . ( $enabled ? '' : ' is-disabled' ) . ' is-fixed" data-id="wordpress.org"><div class="wps-source-main"><span class="wps-source-lock">';
		self::icon( 'lock' );
		echo '</span><span class="wps-icon wps-icon--sm wps-icon--plain">';
		self::icon( 'WordPress' );
		echo '</span><div class="wps-source-title"><strong>WordPress.org</strong><span>' . esc_html__( 'Oficjalny katalog wtyczek i motywów', 'wp-store' ) . '</span></div>';
		echo '<form class="wps-inline-form" method="post" action="' . $post . '"><input type="hidden" name="action" value="wp_store_toggle_source"><input type="hidden" name="source_id" value="wordpress.org">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $post is an escaped URL.
		wp_nonce_field( 'wp_store_toggle_source' );
		echo '<label class="wps-switch" title="' . esc_attr__( 'Włącz katalog WordPress.org', 'wp-store' ) . '"><input type="checkbox" name="enabled" value="1" data-autosubmit ' . checked( $enabled, true, false ) . '><span aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Katalog WordPress.org', 'wp-store' ) . '</span></label></form></div></li>';
	}

	/**
	 * One source in the sortable list.
	 *
	 * @param array $source   Source.
	 * @return void
	 */
	private static function source_card( $source ) {
		$id      = $source['id'];
		$enabled = ! empty( $source['enabled'] );
		$has_key = ! empty( $source['token'] );
		$scope   = isset( $source['scope'] ) ? $source['scope'] : 'all';
		$status  = WP_Store_Sources::status( $id );
		$quota   = WP_Store_GitHub::quota( $source );
		$limited = WP_Store_GitHub::limited_until( $source );
		$post    = esc_url( admin_url( 'admin-post.php' ) );

		echo '<li class="wps-source' . ( $enabled ? '' : ' is-disabled' ) . '" data-id="' . esc_attr( $id ) . '"><div class="wps-source-main">';
		echo '<span class="wps-source-grip" data-wps-grip title="' . esc_attr__( 'Przeciągnij, aby zmienić kolejność', 'wp-store' ) . '">';
		self::icon( 'grip' );
		echo '</span>';
		self::app_icon( $source['owner'], '', 'wps-icon--sm' );
		echo '<div class="wps-source-title"><strong>' . esc_html( $source['owner'] ) . '</strong><span>';
		echo esc_html( 'selected' === $scope ? sprintf( /* translators: %d: number of selected repositories. */ _n( 'Wybrane repozytorium: %d', 'Wybrane repozytoria: %d', count( (array) $source['include'] ), 'wp-store' ), count( (array) $source['include'] ) ) : __( 'Wszystkie repozytoria', 'wp-store' ) );
		if ( is_array( $status ) && 'ok' === $status['state'] ) {
			echo esc_html( sprintf( /* translators: 1: plugin count, 2: theme count. */ __( ' · %1$d wtyczek, %2$d motywów', 'wp-store' ), $status['plugins'], $status['themes'] ) );
		}
		echo '</span></div><div class="wps-source-chips">';
		echo '<span class="wps-chip-static ' . ( $has_key ? 'is-private' : '' ) . '">';
		self::icon( $has_key ? 'key' : 'github' );
		echo esc_html( $has_key ? __( 'Token', 'wp-store' ) : __( 'Publiczne', 'wp-store' ) ) . '</span>';
		$diagnostics = WP_Store_Sources::diagnostics( $id );
		if ( ! empty( $diagnostics ) ) {
			/* translators: %d: number of repositories the token cannot read. */
			echo '<span class="wps-chip-static is-warn" title="' . esc_attr( implode( ' ', $diagnostics ) ) . '">' . esc_html( sprintf( __( 'Brak dostępu: %d', 'wp-store' ), count( $diagnostics ) ) ) . '</span>';
		}
		if ( $limited > 0 ) {
			echo '<span class="wps-chip-static is-warn">' . esc_html__( 'Limit API', 'wp-store' ) . '</span>';
		} elseif ( is_array( $status ) && 'ok' !== $status['state'] ) {
			echo '<span class="wps-chip-static is-warn" title="' . esc_attr( $status['message'] ) . '">' . esc_html__( 'Błąd', 'wp-store' ) . '</span>';
		}
		echo '</div>';
		echo '<div class="wps-source-move"><button type="button" data-wps-move="-1" aria-label="' . esc_attr__( 'Wyżej', 'wp-store' ) . '">';
		self::icon( 'up' );
		echo '</button><button type="button" data-wps-move="1" aria-label="' . esc_attr__( 'Niżej', 'wp-store' ) . '">';
		self::icon( 'down' );
		echo '</button></div>';
		echo '<form class="wps-inline-form" method="post" action="' . $post . '"><input type="hidden" name="action" value="wp_store_toggle_source"><input type="hidden" name="source_id" value="' . esc_attr( $id ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $post is an escaped URL.
		wp_nonce_field( 'wp_store_toggle_source' );
		echo '<label class="wps-switch" title="' . esc_attr__( 'Włączone', 'wp-store' ) . '"><input type="checkbox" name="enabled" value="1" data-autosubmit ' . checked( $enabled, true, false ) . '><span aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Włączone', 'wp-store' ) . '</span></label></form>';
		echo '</div>';

		// Manage panel.
		echo '<details class="wps-source-manage"><summary>' . esc_html__( 'Zarządzaj', 'wp-store' ) . '</summary><div class="wps-source-body">';

		// Repositories the token cannot read, and what to change.
		if ( ! empty( $diagnostics ) ) {
			echo '<div class="wps-field"><h3>' . esc_html__( 'Brak dostępu do repozytoriów', 'wp-store' ) . '</h3><ul class="wps-diag">';
			foreach ( $diagnostics as $message ) {
				echo '<li>' . esc_html( $message ) . '</li>';
			}
			echo '</ul></div>';
		}

		// Token.
		echo '<div class="wps-field"><h3>' . esc_html__( 'Token prywatny', 'wp-store' ) . '</h3>';
		if ( $has_key ) {
			$hint  = isset( $source['token_hint'] ) ? '•••• ' . $source['token_hint'] : '••••';
			$login = isset( $source['token_login'] ) && '' !== $source['token_login'] ? ' · ' . $source['token_login'] : '';
			echo '<p class="wps-token-line"><code>' . esc_html( $hint ) . '</code><span>' . esc_html( __( 'zaszyfrowany', 'wp-store' ) . $login ) . '</span></p>';
		} else {
			echo '<p class="wps-muted">' . esc_html__( 'Brak tokenu — dostępne tylko publiczne repozytoria.', 'wp-store' ) . '</p>';
		}
		echo '<form class="wps-inline-form" method="post" action="' . $post . '"><input type="hidden" name="action" value="wp_store_set_token"><input type="hidden" name="source_id" value="' . esc_attr( $id ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $post is an escaped URL.
		wp_nonce_field( 'wp_store_set_token' );
		echo '<input class="wps-input" type="password" name="token" required autocomplete="new-password" placeholder="github_pat_…"><button type="submit" class="wps-btn wps-btn--soft">' . esc_html( $has_key ? __( 'Zastąp token', 'wp-store' ) : __( 'Podłącz token', 'wp-store' ) ) . '</button></form>';
		if ( $has_key ) {
			echo '<div class="wps-token-actions"><button type="button" class="wps-btn wps-btn--soft" data-wps-action="verify-token" data-source="' . esc_attr( $id ) . '">' . esc_html__( 'Sprawdź połączenie', 'wp-store' ) . '</button>';
			echo '<form method="post" action="' . $post . '" data-confirm="' . esc_attr__( 'Usunąć token tego źródła?', 'wp-store' ) . '"><input type="hidden" name="action" value="wp_store_clear_token"><input type="hidden" name="source_id" value="' . esc_attr( $id ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $post is an escaped URL.
			wp_nonce_field( 'wp_store_clear_token' );
			echo '<button type="submit" class="wps-btn wps-btn--ghost-danger">' . esc_html__( 'Usuń token', 'wp-store' ) . '</button></form><span class="wps-verify-result" aria-live="polite"></span></div>';
		}
		if ( $quota ) {
			$ratio = $quota['limit'] > 0 ? round( 100 * $quota['remaining'] / $quota['limit'] ) : 0;
			echo '<div class="wps-quota"><div class="wps-progress"><span style="width:' . esc_attr( (string) $ratio ) . '%"></span></div><small>' . esc_html( sprintf( /* translators: 1: remaining requests, 2: limit. */ __( 'Limit API: %1$d / %2$d', 'wp-store' ), $quota['remaining'], $quota['limit'] ) ) . '</small></div>';
		}
		echo '</div>';

		// Scope and repositories.
		echo '<div class="wps-field"><h3>' . esc_html__( 'Repozytoria', 'wp-store' ) . '</h3>';
		echo '<form class="wps-inline-form" method="post" action="' . $post . '"><input type="hidden" name="action" value="wp_store_source_scope"><input type="hidden" name="source_id" value="' . esc_attr( $id ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $post is an escaped URL.
		wp_nonce_field( 'wp_store_source_scope' );
		echo '<select class="wps-input" name="scope" data-autosubmit><option value="all" ' . selected( $scope, 'all', false ) . '>' . esc_html__( 'Wszystkie repozytoria właściciela', 'wp-store' ) . '</option><option value="selected" ' . selected( $scope, 'selected', false ) . '>' . esc_html__( 'Tylko wybrane repozytoria', 'wp-store' ) . '</option></select></form>';
		if ( 'selected' === $scope ) {
			echo '<ul class="wps-repo-list">';
			foreach ( (array) $source['include'] as $repo ) {
				echo '<li><span>' . esc_html( $source['owner'] . '/' . $repo ) . '</span><form method="post" action="' . $post . '"><input type="hidden" name="action" value="wp_store_source_repo"><input type="hidden" name="op" value="remove"><input type="hidden" name="source_id" value="' . esc_attr( $id ) . '"><input type="hidden" name="repo" value="' . esc_attr( $repo ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $post is an escaped URL.
				wp_nonce_field( 'wp_store_source_repo' );
				echo '<button type="submit" class="wps-link" aria-label="' . esc_attr__( 'Usuń repozytorium', 'wp-store' ) . '">' . esc_html__( 'Usuń', 'wp-store' ) . '</button></form></li>';
			}
			echo '</ul><form class="wps-inline-form" method="post" action="' . $post . '"><input type="hidden" name="action" value="wp_store_source_repo"><input type="hidden" name="op" value="add"><input type="hidden" name="source_id" value="' . esc_attr( $id ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $post is an escaped URL.
			wp_nonce_field( 'wp_store_source_repo' );
			echo '<input class="wps-input" name="repo" required placeholder="' . esc_attr__( 'nazwa-repozytorium', 'wp-store' ) . '" autocomplete="off" spellcheck="false"><button type="submit" class="wps-btn wps-btn--soft">' . esc_html__( 'Dodaj repozytorium', 'wp-store' ) . '</button></form>';
		}
		echo '</div>';

		// Danger zone.
		echo '<div class="wps-field wps-field--danger"><form method="post" action="' . $post . '" data-confirm="' . esc_attr__( 'Usunąć to źródło?', 'wp-store' ) . '"><input type="hidden" name="action" value="wp_store_remove_source"><input type="hidden" name="source_id" value="' . esc_attr( $id ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $post is an escaped URL.
		wp_nonce_field( 'wp_store_remove_source' );
		echo '<button type="submit" class="wps-btn wps-btn--ghost-danger">' . esc_html__( 'Usuń źródło', 'wp-store' ) . '</button></form></div>';
		echo '</div></details></li>';
	}

	/**
	 * Settings, grouped like iOS Settings.
	 *
	 * @return void
	 */
	private static function settings() {
		$settings = get_option( 'wp_store_settings', array() );
		self::head( __( 'Ustawienia', 'wp-store' ), __( 'Zarządzaj katalogami i sprawdzaniem aktualizacji.', 'wp-store' ) );

		echo '<form class="wps-settings" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_settings">';
		wp_nonce_field( 'wp_store_settings' );

		$interval = isset( $settings['check_interval'] ) ? absint( $settings['check_interval'] ) : 15;
		echo '<section class="wps-group"><h2 class="wps-group-title">' . esc_html__( 'Aktualizacje GitHub', 'wp-store' ) . '</h2><div class="wps-card">';
		self::toggle_field( 'background_checks', __( 'Sprawdzaj w tle', 'wp-store' ), __( 'Wykrywaj nowe wydania bez otwierania panelu. Publiczne repozytoria nie zużywają limitu API.', 'wp-store' ), ! array_key_exists( 'background_checks', (array) $settings ) || ! empty( $settings['background_checks'] ) );
		echo '<label class="wps-setting-row"><span class="wps-setting-copy"><strong>' . esc_html__( 'Częstotliwość', 'wp-store' ) . '</strong><small>' . esc_html__( 'Jak często sprawdzać nowe wersje.', 'wp-store' ) . '</small></span><select class="wps-input wps-input--compact" name="check_interval">';
		foreach ( array( 10, 15, 30, 60 ) as $minutes ) {
			/* translators: %d: minutes. */
			echo '<option value="' . esc_attr( (string) $minutes ) . '" ' . selected( $interval, $minutes, false ) . '>' . esc_html( sprintf( __( 'Co %d min', 'wp-store' ), $minutes ) ) . '</option>';
		}
		echo '</select></label></div></section>';

		echo '<section class="wps-group"><h2 class="wps-group-title">' . esc_html__( 'WordPress Core', 'wp-store' ) . '</h2><div class="wps-card">';
		self::toggle_field( 'core_auto_updates', __( 'Automatyczne aktualizacje Core', 'wp-store' ), __( 'Pozwól WordPressowi automatycznie instalować aktualizacje Core.', 'wp-store' ), ! empty( $settings['core_auto_updates'] ) );
		self::toggle_field( 'core_major_auto_updates', __( 'Główne wersje WordPress', 'wp-store' ), __( 'Zezwalaj również na automatyczne aktualizacje głównych wydań.', 'wp-store' ), ! empty( $settings['core_major_auto_updates'] ) );
		self::toggle_field( 'core_dev_auto_updates', __( 'Wersje developerskie', 'wp-store' ), __( 'Zezwalaj na automatyczne aktualizacje wersji rozwojowych.', 'wp-store' ), ! empty( $settings['core_dev_auto_updates'] ) );
		echo '</div><p class="wps-footnote">' . esc_html__( 'Pakiety Core zawsze pochodzą z oficjalnego kanału WordPress.', 'wp-store' ) . '</p></section>';

		echo '<button type="submit" class="wps-btn wps-btn--update">' . esc_html__( 'Zapisz ustawienia', 'wp-store' ) . '</button></form>';
	}

	/**
	 * Accessible switch row.
	 *
	 * @param string $name        Setting key.
	 * @param string $label       Visible label.
	 * @param string $description Supporting description.
	 * @param bool   $enabled     Current value.
	 * @return void
	 */
	private static function toggle_field( $name, $label, $description, $enabled ) {
		echo '<label class="wps-setting-row"><span class="wps-setting-copy"><strong>' . esc_html( $label ) . '</strong><small>' . esc_html( $description ) . '</small></span><span class="wps-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $enabled, true, false ) . '><span aria-hidden="true"></span></span></label>';
	}
}
