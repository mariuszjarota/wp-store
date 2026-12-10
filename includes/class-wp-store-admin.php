<?php
/**
 * WP-Store administration screens and actions.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers catalog, source, settings and lifecycle administration.
 */
final class WP_Store_Admin {
	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_wp_store_install', array( __CLASS__, 'install_ajax' ) );
		add_action( 'wp_ajax_wp_store_check_updates', array( __CLASS__, 'check_updates_ajax' ) );
		add_action( 'wp_ajax_wp_store_sync_catalog', array( __CLASS__, 'sync_catalog_ajax' ) );

		foreach ( array( 'add_source', 'set_token', 'install', 'settings', 'priorities', 'pin_source', 'activate', 'activate_theme', 'toggle_plugin', 'delete' ) as $action ) {
			add_action( 'admin_post_wp_store_' . $action, array( __CLASS__, $action ) );
		}
	}

	/**
	 * Replace the native Add Plugins screen with the WP Store catalog.
	 * Keep the Plugins parent and every other plugin submenu intact.
	 *
	 * @return void
	 */
	public static function menu() {
		global $menu;

		// Replace the native Installed Plugins and Add Plugin destinations with WP Store.
		remove_submenu_page( 'plugins.php', 'plugins.php' );
		remove_submenu_page( 'plugins.php', 'plugin-install.php' );

		// Make the top-level Plugins item open the catalog directly.
		foreach ( $menu as $key => $item ) {
			if ( isset( $item[2] ) && 'plugins.php' === $item[2] ) {
				$menu[ $key ][2] = admin_url( 'admin.php?page=wp-store' );
				break;
			}
		}

		add_submenu_page( 'plugins.php', __( 'WP Store', 'wp-store' ), __( 'WP Store', 'wp-store' ), 'manage_options', 'wp-store', array( __CLASS__, 'page' ) );
	}

	/**
	 * Load admin assets only on the WP-Store page.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( 'plugins_page_wp-store' !== $hook ) {
			return;
		}
		add_thickbox();
		wp_enqueue_style( 'wp-store', WP_STORE_URL . 'assets/admin.css', array( 'thickbox' ), WP_STORE_VERSION );
		wp_enqueue_script( 'wp-store', WP_STORE_URL . 'assets/admin.js', array(), WP_STORE_VERSION, true );
		wp_localize_script(
			'wp-store',
			'WPStoreAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wp_store_ajax' ),
				'i18n'    => array(
					'installing' => __( 'Instalowanie…', 'wp-store' ),
					'installed'  => __( 'Zainstalowano', 'wp-store' ),
					'failed'     => __( 'Nie udało się zainstalować dodatku.', 'wp-store' ),
					'checking'   => __( 'Sprawdzanie aktualizacji…', 'wp-store' ),
					'checked'    => __( 'Sprawdzanie zakończone.', 'wp-store' ),
				),
			)
		);
	}

	/**
	 * Enforce a capability before an admin action.
	 *
	 * @param string $capability Required capability.
	 * @return void
	 */
	private static function guard( $capability = 'manage_options' ) {
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'wp-store' ) );
		}
	}

	/**
	 * Redirect to a WP-Store tab.
	 *
	 * @param string $tab Destination tab.
	 * @return void
	 */
	private static function go( $tab ) {
		wp_safe_redirect( admin_url( 'admin.php?page=wp-store&tab=' . sanitize_key( $tab ) . '&updated=1' ) );
		exit;
	}

	/**
	 * Render the WP-Store application.
	 *
	 * @return void
	 */
	public static function page() {
		self::guard();

		// Read-only navigation and search values; no state is changed by these GET parameters.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'plugins';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		$logo_url = WP_STORE_URL . 'assets/logo.svg';
		echo '<div class="wrap wp-store"><div class="wp-store-brand"><img src="' . esc_url( $logo_url ) . '" alt="' . esc_attr__( 'WP Store', 'wp-store' ) . '" /><div><h1>WP Store</h1><p>' . esc_html__( 'Katalog wtyczek i motywów WordPress', 'wp-store' ) . '</p></div></div><nav class="nav-tab-wrapper">';

		$tabs = array(
			'plugins'   => __( 'Wtyczki', 'wp-store' ),
			'themes'    => __( 'Motywy', 'wp-store' ),
			'installed' => __( 'Zainstalowane', 'wp-store' ),
			'updates'   => __( 'Aktualizacje', 'wp-store' ),
			'sources'   => __( 'Źródła', 'wp-store' ),
			'settings'  => __( 'Ustawienia', 'wp-store' ),
		);

		foreach ( $tabs as $key => $label ) {
			$class = $tab === $key ? 'nav-tab-active' : '';
			echo '<a class="nav-tab ' . esc_attr( $class ) . '" href="' . esc_url( admin_url( 'admin.php?page=wp-store&tab=' . $key ) ) . '">' . esc_html( $label ) . '</a>';
		}

		// This parameter only controls a static confirmation notice.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Zapisano.', 'wp-store' ) . '</p></div>';
		}

		if ( in_array( $tab, array( 'plugins', 'themes' ), true ) && WP_Store_Sources::needs_initial_catalog_sync() ) {
			echo '<div class="wp-store-sync-overlay" role="status" aria-live="polite" aria-busy="true"><div class="wp-store-sync-dialog"><span class="wp-store-sync-spinner" aria-hidden="true"></span><h2>' . esc_html__( 'Pobieranie danych z GitHub…', 'wp-store' ) . '</h2><p>' . esc_html__( 'Przygotowujemy katalog. To może chwilę potrwać.', 'wp-store' ) . '</p><p class="wp-store-sync-error" hidden></p><button type="button" class="button button-primary wp-store-sync-retry" hidden>' . esc_html__( 'Spróbuj ponownie', 'wp-store' ) . '</button></div></div>';
		}

		if ( 'sources' === $tab ) {
			self::sources();
		} elseif ( 'settings' === $tab ) {
			self::settings_page();
		} elseif ( 'installed' === $tab ) {
			self::installed();
		} elseif ( 'updates' === $tab ) {
			self::updates_page();
		} else {
			self::catalog( 'themes' === $tab ? 'theme' : 'plugin', $search );
		}

		echo '</div>';
	}

	/**
	 * Render GitHub sources and token configuration.
	 *
	 * @return void
	 */
	private static function sources() {
		$sources = WP_Store_Sources::ordered();
		echo '<section class="wp-store-source-section"><div class="wp-store-section-heading"><div><h2>' . esc_html__( 'Hierarchia źródeł', 'wp-store' ) . '</h2><p>' . esc_html__( 'Niższy numer oznacza wyższy priorytet. W przypadku kolizji slugu wygrywa źródło z najniższym numerem.', 'wp-store' ) . '</p></div></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wp_store_priorities">';
		wp_nonce_field( 'wp_store_priorities' );
		echo '<table class="widefat striped wp-store-sources"><thead><tr><th>' . esc_html__( 'Źródło', 'wp-store' ) . '</th><th>' . esc_html__( 'Właściciel', 'wp-store' ) . '</th><th>' . esc_html__( 'Priorytet', 'wp-store' ) . '</th><th>' . esc_html__( 'Dostęp', 'wp-store' ) . '</th></tr></thead><tbody>';
		foreach ( $sources as $source ) {
			$access   = ! empty( $source['token'] ) ? __( 'Token podłączony', 'wp-store' ) : __( 'Publiczne', 'wp-store' );
			$priority = isset( $source['priority'] ) ? absint( $source['priority'] ) : ( 'mariuszjarota' === strtolower( $source['owner'] ) ? 10 : 100 );
			echo '<tr><td><strong>' . esc_html( $source['label'] ) . '</strong></td><td>' . esc_html( $source['owner'] ) . '</td><td><input type="number" min="1" max="9999" name="priorities[' . esc_attr( $source['id'] ) . ']" value="' . esc_attr( (string) $priority ) . '" class="small-text"></td><td>' . esc_html( $access ) . '</td></tr>';
		}
		echo '<tr><td><strong>WordPress.org</strong></td><td>' . esc_html__( 'Oficjalny katalog', 'wp-store' ) . '</td><td><input type="number" value="9999" class="small-text" disabled></td><td>' . esc_html__( 'Publiczne', 'wp-store' ) . '</td></tr>';
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'WordPress.org ma stały priorytet 9999 i jest zawsze ostatnim źródłem. Dzięki temu katalog GitHub ma pierwszeństwo przy kolizji slugów, a WordPress.org pozostaje bezpiecznym źródłem zapasowym.', 'wp-store' ) . '</p>';
		submit_button( __( 'Zapisz priorytety', 'wp-store' ), 'primary' );
		echo '</form></section>';
		echo '<section class="wp-store-source-section"><h2>' . esc_html__( 'Dodaj konto lub organizację', 'wp-store' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_add_source">';
		wp_nonce_field( 'wp_store_add_source' );
		echo '<input class="regular-text" name="owner" required pattern="[A-Za-z0-9-]+" placeholder="GitHub owner"> ';
		submit_button( __( 'Dodaj źródło', 'wp-store' ), 'primary', 'submit', false );
		echo '</form></section>';
		echo '<section class="wp-store-source-section"><h2>' . esc_html__( 'Podłącz token do istniejącego źródła', 'wp-store' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_set_token">';
		wp_nonce_field( 'wp_store_set_token' );
		echo '<select name="source_id">';
		foreach ( $sources as $source ) {
			echo '<option value="' . esc_attr( $source['id'] ) . '">' . esc_html( $source['label'] ) . '</option>';
		}
		echo '</select> <input type="password" class="regular-text" name="token" autocomplete="new-password" required> ';
		submit_button( __( 'Zapisz token', 'wp-store' ), 'primary', 'submit', false );
		echo '</form><p>' . esc_html__( 'Token fine-grained powinien mieć uprawnienia Metadata: read i Contents: read-only. Token jest przypisywany do istniejącego źródła.', 'wp-store' ) . '</p></section>';
	}

	/**
	 * Render the plugin or theme catalog.
	 *
	 * @param string $type Resource type.
	 * @param string $search Search phrase.
	 * @return void
	 */
	private static function catalog( $type, $search ) {
		$tab = 'theme' === $type ? 'themes' : 'plugins';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only catalog filter.
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : 'all';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$page       = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$settings   = get_option( 'wp_store_settings', array() );
		$seen_slugs = array();

		echo '<div class="wp-store-catalog-heading"><div><h2>' . esc_html( 'theme' === $type ? __( 'Motywy', 'wp-store' ) : __( 'Wtyczki', 'wp-store' ) ) . '</h2><p>' . esc_html__( 'Odkrywaj, instaluj i aktualizuj zasoby z wybranych źródeł.', 'wp-store' ) . '</p></div></div>';
		echo '<form class="wp-store-search" method="get"><input type="hidden" name="page" value="wp-store"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		echo '<input name="s" type="search" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Szukaj wtyczek i motywów…', 'wp-store' ) . '">';
		echo '<select name="source"><option value="all">' . esc_html__( 'Wszystkie źródła', 'wp-store' ) . '</option>';
		foreach ( WP_Store_Sources::ordered() as $source_id => $source_data ) {
			echo '<option value="' . esc_attr( $source_id ) . '" ' . selected( $source, $source_id, false ) . '>' . esc_html( $source_data['label'] ) . '</option>';
		}
		echo '<option value="wordpress.org" ' . selected( $source, 'wordpress.org', false ) . '>WordPress.org</option></select>';
		submit_button( __( 'Szukaj', 'wp-store' ), 'primary', '', false );
		echo '</form><div class="wp-store-grid">';

		// Render the local GitHub catalog first because its configured priority wins slug collisions.
		// Catalog pages must never trigger repository enumeration or metadata downloads.
		if ( 'wordpress.org' !== $source ) {
			foreach ( WP_Store_Sources::all_repos( $type ) as $repository ) {
				if ( 'all' !== $source && $source !== $repository['source_id'] ) {
					continue; }
				$slug = sanitize_title( $repository['repo'] );
				if ( isset( $seen_slugs[ $slug ] ) ) {
					continue; }
				if ( '' !== $search && false === stripos( $repository['repo'] . ' ' . $repository['description'], $search ) ) {
					continue; }
				$seen_slugs[ $slug ] = $repository['source_id'];
				$item                = (object) array(
					'name'              => $repository['repo'],
					'slug'              => $slug,
					'author'            => $repository['owner'],
					'version'           => $repository['version'] ?? '',
					'short_description' => $repository['description'],
					'image'             => $repository['image'] ?? '',
					'tags'              => $repository['tags'] ?? array(),
				);
				self::card( $item, $type, $repository['source_id'], $repository['full'], $repository['priority'] ?? 100 );
			}
		}

		if ( ( 'all' === $source || 'wordpress.org' === $source ) && ( ! isset( $settings['wporg'] ) || $settings['wporg'] ) ) {
			$catalog = WP_Store_Catalog::wporg( $type, $search, $page, 24 );
			if ( is_wp_error( $catalog ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $catalog->get_error_message() ) . '</p></div>';
			} else {
				foreach ( $catalog['items'] as $item ) {
					if ( 'all' === $source && isset( $seen_slugs[ $item->slug ] ) ) {
						continue; }
					self::card( $item, $type, 'wordpress.org', '', 9999 );
				}
				echo '</div><div class="wp-store-pagination"><span>' . esc_html(
					sprintf(
							/* translators: 1: current page, 2: total pages, 3: total results. */
						__( 'Strona %1$d z %2$d — wyników: %3$d', 'wp-store' ),
						$catalog['page'],
						$catalog['pages'],
						$catalog['results']
					)
				) . '</span>';
				if ( $catalog['page'] > 1 ) {
					$previous_url = add_query_arg(
						array(
							'page'   => 'wp-store',
							'tab'    => $tab,
							's'      => $search,
							'source' => $source,
							'paged'  => $page - 1,
						),
						admin_url( 'admin.php' )
					);
					echo '<a class="button" href="' . esc_url( $previous_url ) . '">' . esc_html__( 'Poprzednia', 'wp-store' ) . '</a>';
				}
				if ( $catalog['page'] < $catalog['pages'] ) {
					$next_url = add_query_arg(
						array(
							'page'   => 'wp-store',
							'tab'    => $tab,
							's'      => $search,
							'source' => $source,
							'paged'  => $page + 1,
						),
						admin_url( 'admin.php' )
					);
					echo '<a class="button" href="' . esc_url( $next_url ) . '">' . esc_html__( 'Następna', 'wp-store' ) . '</a>';
				}
				echo '</div><div class="wp-store-grid">';
			}
		}
		echo '</div>';
	}

	/**
	 * Render a normalized plugin or theme card.
	 *
	 * @param object $item Normalized catalog item.
	 * @param string $type Resource type.
	 * @param string $source Source identifier.
	 * @param string $repo Full GitHub repository name.
	 * @param int    $priority Source priority.
	 * @return void
	 */
	private static function card( $item, $type, $source, $repo, $priority = 9999 ) {
		$slug        = sanitize_title( $item->slug ?? $item->name ?? '' );
		$name        = ! empty( $item->name ) ? $item->name : $slug;
		$description = $item->short_description ?? '';
		$author      = $item->author ?? '';
		$version     = $item->version ?? '';
		$image       = $item->image ?? '';
		$source_name = '' !== $repo ? $repo : $source;
		$installed   = false;
		if ( 'plugin' === $type ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
			$installed_plugins = get_plugins();
			foreach ( $installed_plugins as $plugin_file => $plugin_data ) {
				$plugin_slug = sanitize_title( dirname( $plugin_file ) );
				if ( '.' === $plugin_slug ) {
					$plugin_slug = sanitize_title( basename( $plugin_file, '.php' ) );
				}
				if ( $slug === $plugin_slug ) {
					$installed = true;
					break;
				}
			}
		} else {
			if ( ! function_exists( 'wp_get_theme' ) ) {
				require_once ABSPATH . 'wp-admin/includes/theme.php'; }
			$installed_theme = wp_get_theme( $slug );
			$installed       = $installed_theme->exists();
		}
		$tags = isset( $item->tags ) && is_array( $item->tags ) ? array_slice( $item->tags, 0, 4 ) : array();

		echo '<article class="wp-store-card">';
		echo '<div class="wp-store-card-top">';
		if ( '' !== $image ) {
			echo '<img class="wp-store-card-icon" src="' . esc_url( $image ) . '" alt="" loading="lazy">';
		} else {
			echo '<span class="wp-store-card-icon wp-store-card-placeholder" aria-hidden="true"><span class="dashicons ' . esc_attr( 'theme' === $type ? 'dashicons-art' : 'dashicons-admin-plugins' ) . '"></span></span>';
		}
		echo '<div class="wp-store-card-title"><h3>' . esc_html( $name ) . '</h3>';
		if ( '' !== $author ) {
			echo '<p class="wp-store-card-author">' . esc_html( wp_strip_all_tags( $author ) ) . '</p>'; }
		echo '</div><span class="wp-store-source-badge">' . esc_html( $source_name ) . '</span></div>';
		echo '<p class="wp-store-card-description">' . esc_html( wp_trim_words( wp_strip_all_tags( $description ), 26 ) ) . '</p>';
		echo '<div class="wp-store-card-meta">';
		if ( '' !== $version ) {
			echo '<span>' . esc_html__( 'Wersja', 'wp-store' ) . ' ' . esc_html( $version ) . '</span>'; }
		if ( ! empty( $item->active_installs ) ) {
			echo '<span>' . esc_html( number_format_i18n( $item->active_installs ) ) . '+ ' . esc_html__( 'instalacji', 'wp-store' ) . '</span>'; }
		if ( ! empty( $item->rating ) ) {
			echo '<span class="wp-store-rating">★ ' . esc_html( number_format_i18n( $item->rating / 20, 1 ) ) . '/5</span>'; }
		echo '<span class="wp-store-priority">' . esc_html__( 'Priorytet', 'wp-store' ) . ': ' . esc_html( (string) $priority ) . '</span></div>';
		if ( ! empty( $tags ) ) {
			echo '<div class="wp-store-tags">';
			foreach ( $tags as $tag ) {
				echo '<span>' . esc_html( $tag ) . '</span>'; }
			echo '</div>';
		}
		if ( $installed ) {
			echo '<p class="wp-store-installed"><span class="dashicons dashicons-yes-alt"></span> ' . esc_html__( 'Zainstalowano', 'wp-store' ) . '</p>'; }
		if ( 'wordpress.org' === $source ) {
			if ( 'plugin' === $type ) {
				$url = admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $slug ) . '&TB_iframe=true&width=780&height=650' );
			} else {
				$url = admin_url( 'theme-install.php?theme=' . rawurlencode( $slug ) . '&TB_iframe=true&width=780&height=650' );
			}
			echo '<a class="button button-primary thickbox wp-store-card-action" href="' . esc_url( $url ) . '">' . esc_html__( 'Szczegóły / instalacja', 'wp-store' ) . '</a>';
		} elseif ( $installed ) {
			echo '<button type="button" class="button wp-store-card-action" disabled>' . esc_html__( 'Zainstalowano', 'wp-store' ) . '</button>';
		} else {
			echo '<form class="wp-store-install-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-resource-name="' . esc_attr( $name ) . '"><input type="hidden" name="action" value="wp_store_install">';
			echo '<input type="hidden" name="source_id" value="' . esc_attr( $source ) . '"><input type="hidden" name="repo" value="' . esc_attr( $repo ) . '">';
			echo '<input type="hidden" name="type" value="' . esc_attr( $type ) . '"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">';
			wp_nonce_field( 'wp_store_install' );
			submit_button( __( 'Zainstaluj', 'wp-store' ), 'primary', 'submit', false );
			echo '<div class="wp-store-install-progress" hidden aria-live="polite"><div class="wp-store-progress-track"><span></span></div><p>' . esc_html__( 'Przygotowywanie bezpiecznego pakietu…', 'wp-store' ) . '</p></div><p class="wp-store-install-error" role="alert" hidden></p>';
			echo '</form>';
		}
		echo '</article>';
	}

	/**
	 * Render installed plugins and themes with lifecycle actions.
	 *
	 * @return void
	 */
	private static function installed() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';

		$plugins = get_plugins();
		$themes  = wp_get_themes();

		echo '<h2>' . esc_html__( 'Zainstalowane', 'wp-store' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th>Nazwa</th><th>Typ</th><th>Źródło</th><th>Akcje</th></tr></thead><tbody>';

		foreach ( $plugins as $file => $plugin ) {
			$mapping = WP_Store_Manifest::by_file( $file );
			$source  = $mapping['repo_full_name'] ?? __( 'Nieprzypisano', 'wp-store' );
			if ( ! is_array( $mapping ) ) {
				$plugin_slug = sanitize_title( dirname( $file ) );
				if ( '.' === $plugin_slug ) {
					$plugin_slug = sanitize_title( basename( $file, '.php' ) ); }
				$preferred = WP_Store_Sources::preferred_repo( $plugin_slug, 'plugin' );
				if ( $preferred ) {
					$source = $preferred['full']; }
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The helper returns fixed form markup with escaped dynamic values.
			echo '<tr><td>' . esc_html( $plugin['Name'] ) . '</td><td>' . esc_html__( 'Wtyczka', 'wp-store' ) . '</td><td>' . esc_html( $source ) . self::pin_source_form( $mapping, 'plugin', $file ) . '</td><td>';

			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<form class="wp-store-plugin-toggle-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_toggle_plugin"><input type="hidden" name="plugin" value="' . esc_attr( $file ) . '">';
				wp_nonce_field( 'wp_store_toggle_plugin' );
				echo '<label class="wp-store-inline-toggle"><span>' . esc_html( is_plugin_active( $file ) ? __( 'Aktywna', 'wp-store' ) : __( 'Nieaktywna', 'wp-store' ) ) . '</span><input type="checkbox" ' . checked( is_plugin_active( $file ), true, false ) . ' onchange="this.form.submit()"><span class="wp-store-switch" aria-hidden="true"></span></label></form> ';
			}

			if ( current_user_can( 'delete_plugins' ) ) {
				echo '<form class="inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="wp_store_delete">';
				echo '<input type="hidden" name="type" value="plugin">';
				echo '<input type="hidden" name="plugin_file" value="' . esc_attr( $file ) . '">';
				wp_nonce_field( 'wp_store_delete' );
				submit_button( __( 'Usuń', 'wp-store' ), 'delete', 'submit', false );
				echo '</form>';
			}

			echo '</td></tr>';
		}

		foreach ( $themes as $slug => $theme ) {
			$mapping = null;
			foreach ( WP_Store_Manifest::all() as $item ) {
				if ( ( $item['stylesheet'] ?? '' ) === $slug ) {
					$mapping = $item;
					break;
				}
			}
			$source = $mapping['repo_full_name'] ?? __( 'Nieprzypisano', 'wp-store' );
			if ( ! is_array( $mapping ) ) {
				$preferred = WP_Store_Sources::preferred_repo( $slug, 'theme' );
				if ( $preferred ) {
					$source = $preferred['full']; }
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The helper returns fixed form markup with escaped dynamic values.
			echo '<tr><td>' . esc_html( $theme->get( 'Name' ) ) . '</td><td>' . esc_html__( 'Motyw', 'wp-store' ) . '</td><td>' . esc_html( $source ) . self::pin_source_form( $mapping, 'theme', $slug ) . '</td><td>';

			if ( get_stylesheet() !== $slug && current_user_can( 'switch_themes' ) ) {
				echo '<form class="inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="wp_store_activate_theme">';
				echo '<input type="hidden" name="theme" value="' . esc_attr( $slug ) . '">';
				wp_nonce_field( 'wp_store_activate_theme' );
				submit_button( __( 'Aktywuj', 'wp-store' ), 'secondary', 'submit', false );
				echo '</form> ';
			}

			if ( current_user_can( 'delete_themes' ) ) {
				echo '<form class="inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="wp_store_delete">';
				echo '<input type="hidden" name="type" value="theme">';
				echo '<input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">';
				wp_nonce_field( 'wp_store_delete' );
				submit_button( __( 'Usuń', 'wp-store' ), 'delete', 'submit', false );
				echo '</form>';
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}


	/**
	 * Render an explicit source pin selector for a managed installed resource.
	 *
	 * @param array|null $mapping Existing source mapping.
	 * @param string     $type Resource type.
	 * @param string     $installed_file Plugin file or theme stylesheet.
	 * @return string
	 */
	private static function pin_source_form( $mapping, $type, $installed_file ) {
		if ( ! is_array( $mapping ) ) {
			$slug = 'plugin' === $type ? sanitize_title( dirname( $installed_file ) ) : sanitize_title( $installed_file );
			if ( '.' === $slug || '' === $slug ) {
				$slug = sanitize_title( basename( $installed_file, '.php' ) );
			}
			$preferred = WP_Store_Sources::preferred_repo( $slug, $type );
			if ( ! $preferred ) {
				return ''; }
			$mapping = array(
				'source_id'      => $preferred['source_id'],
				'repo_full_name' => $preferred['full'],
				'slug'           => $slug,
				'type'           => $type,
				'source_pinned'  => false,
			);
		}
		$options        = '';
		$current_source = $mapping['source_id'];
		$current_repo   = $mapping['repo_full_name'];
		foreach ( WP_Store_Sources::all_repos( $type ) as $repository ) {
			if ( sanitize_title( $repository['repo'] ) !== $mapping['slug'] ) {
				continue; }
			$selected = selected( $current_source, $repository['source_id'], false );
			$options .= '<option value="' . esc_attr( $repository['source_id'] ) . '" data-repo="' . esc_attr( $repository['full'] ) . '" ' . $selected . '>' . esc_html( $repository['full'] ) . '</option>';
		}
		if ( '' === $options ) {
			return ''; }
		$field = 'plugin' === $type ? 'plugin_file' : 'stylesheet';
		return '<form class="wp-store-pin-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_pin_source"><input type="hidden" name="type" value="' . esc_attr( $type ) . '"><input type="hidden" name="' . esc_attr( $field ) . '" value="' . esc_attr( $installed_file ) . '"><input type="hidden" name="repo" value="' . esc_attr( $current_repo ) . '"><input type="hidden" name="source_id" value="' . esc_attr( $current_source ) . '"><select name="target" aria-label="' . esc_attr__( 'Przypnij źródło', 'wp-store' ) . '">' . $options . '</select>';
		$form_nonce = wp_nonce_field( 'wp_store_pin_source', '_wpnonce', true, false );
		return $form_nonce . '<button type="submit" class="button button-small">' . esc_html__( 'Zmień źródło', 'wp-store' ) . '</button></form>';
	}

	/**
	 * Render update counts and native WordPress update links.
	 *
	 * @return void
	 */
	private static function updates_page() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/update.php';
		$counts     = wp_get_update_data();
		$core       = get_site_transient( 'update_core' );
		$core_count = 0;

		if ( is_object( $core ) && ! empty( $core->updates ) ) {
			foreach ( $core->updates as $update ) {
				if ( isset( $update->response ) && 'upgrade' === $update->response ) {
					++$core_count;
				}
			}
		}

		$plugin_count = isset( $counts['counts']['plugins'] ) ? absint( $counts['counts']['plugins'] ) : 0;
		$theme_count  = isset( $counts['counts']['themes'] ) ? absint( $counts['counts']['themes'] ) : 0;

		echo '<div class="wp-store-updates-heading"><div><h2>' . esc_html__( 'Aktualizacje', 'wp-store' ) . '</h2><p>' . esc_html__( 'Zarządzaj aktualizacjami dodatków i WordPress Core z jednego miejsca.', 'wp-store' ) . '</p></div><button type="button" class="button button-primary wp-store-check-updates">' . esc_html__( 'Sprawdź aktualizacje', 'wp-store' ) . '</button></div><div class="wp-store-update-status" aria-live="polite"></div>';
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th>WordPress Core</th><td>' . esc_html( (string) $core_count ) . '</td><td><a class="button" href="' . esc_url( admin_url( 'update-core.php?wp-store-native=1' ) ) . '">' . esc_html__( 'Sprawdź / zainstaluj', 'wp-store' ) . '</a></td></tr>';
		echo '<tr><th>' . esc_html__( 'Wtyczki', 'wp-store' ) . '</th><td>' . esc_html( (string) $plugin_count ) . '</td><td><a class="button" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'Zarządzaj', 'wp-store' ) . '</a></td></tr>';
		echo '<tr><th>' . esc_html__( 'Motywy', 'wp-store' ) . '</th><td>' . esc_html( (string) $theme_count ) . '</td><td><a class="button" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'Zarządzaj', 'wp-store' ) . '</a></td></tr>';
		echo '</tbody></table>';
		echo '<p>' . esc_html__( 'Pakiety Core są pobierane z oficjalnego API WordPress. Aktualizacje wtyczek i motywów przypisanych do GitHub są dostarczane przez WP-Store; instalację wykonuje natywny mechanizm WordPress.', 'wp-store' ) . '</p>';
	}

	/**
	 * Render WP-Store settings.
	 *
	 * @return void
	 */
	private static function settings_page() {
		$settings = get_option(
			'wp_store_settings',
			array(
				'wporg' => true,
			)
		);

		echo '<section class="wp-store-settings-intro"><h2>' . esc_html__( 'Preferencje sklepu', 'wp-store' ) . '</h2><p>' . esc_html__( 'Zarządzaj źródłami katalogu i zachowaniem automatycznych aktualizacji.', 'wp-store' ) . '</p></section>';
		echo '<form class="wp-store-settings-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wp_store_settings">';
		wp_nonce_field( 'wp_store_settings' );

		echo '<section class="wp-store-setting-group"><div><h3>' . esc_html__( 'Źródła katalogu', 'wp-store' ) . '</h3><p>' . esc_html__( 'Wybierz, z których katalogów pobierać dostępne dodatki.', 'wp-store' ) . '</p></div>';
		self::toggle_field( 'wporg', __( 'Katalog WordPress.org', 'wp-store' ), __( 'Pokazuj oficjalne wtyczki i motywy w wynikach wyszukiwania.', 'wp-store' ), ! empty( $settings['wporg'] ) );
		echo '</section>';

		echo '<section class="wp-store-setting-group"><div><h3>' . esc_html__( 'Automatyczne aktualizacje WordPress', 'wp-store' ) . '</h3><p>' . esc_html__( 'Te ustawienia dotyczą wyłącznie WordPress Core. Wtyczki i motywy zachowują własne ustawienia aktualizacji.', 'wp-store' ) . '</p></div>';
		self::toggle_field( 'core_auto_updates', __( 'Automatyczne aktualizacje Core', 'wp-store' ), __( 'Pozwól WordPressowi automatycznie instalować aktualizacje Core.', 'wp-store' ), ! empty( $settings['core_auto_updates'] ) );
		self::toggle_field( 'core_major_auto_updates', __( 'Główne wersje WordPress', 'wp-store' ), __( 'Zezwalaj również na automatyczne aktualizacje głównych wydań.', 'wp-store' ), ! empty( $settings['core_major_auto_updates'] ) );
		self::toggle_field( 'core_dev_auto_updates', __( 'Wersje developerskie', 'wp-store' ), __( 'Zezwalaj na automatyczne aktualizacje wersji rozwojowych.', 'wp-store' ), ! empty( $settings['core_dev_auto_updates'] ) );
		echo '</section>';
		submit_button( __( 'Zapisz ustawienia', 'wp-store' ), 'primary wp-store-save-settings' );
		echo '</form>';
	}

	/**
	 * Render an accessible switch control.
	 *
	 * @param string $name Setting key.
	 * @param string $label Visible label.
	 * @param string $description Supporting description.
	 * @param bool   $enabled Current value.
	 * @return void
	 */
	private static function toggle_field( $name, $label, $description, $enabled ) {
		echo '<label class="wp-store-setting-row"><span class="wp-store-setting-copy"><strong>' . esc_html( $label ) . '</strong><small>' . esc_html( $description ) . '</small></span><input class="wp-store-switch-input" type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $enabled, true, false ) . '><span class="wp-store-switch" aria-hidden="true"></span></label>';
	}

	/**
	 * Add a GitHub owner source.
	 *
	 * @return void
	 */
	public static function add_source() {
		self::guard();
		check_admin_referer( 'wp_store_add_source' );

		$owner  = sanitize_text_field( wp_unslash( $_POST['owner'] ?? '' ) );
		$result = WP_Store_Sources::add( $owner );

		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}

		self::go( 'sources' );
	}

	/**
	 * Attach an encrypted token to an existing owner source.
	 *
	 * @return void
	 */
	public static function set_token() {
		self::guard();
		check_admin_referer( 'wp_store_set_token' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- GitHub tokens are validated by the strict token format regex below.
		$token     = trim( sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) ) );
		$source_id = sanitize_key( wp_unslash( $_POST['source_id'] ?? '' ) );

		if ( ! preg_match( '/^(github_pat_[A-Za-z0-9_]+|gh[pousr]_[A-Za-z0-9_]+)$/', $token ) ) {
			wp_die( esc_html__( 'Invalid token format.', 'wp-store' ) );
		}

		$result = WP_Store_Sources::set_token( $source_id, $token );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}

		$repositories = WP_Store_Sources::repos( $source_id, true );
		if ( is_wp_error( $repositories ) ) {
			wp_die( esc_html( $repositories->get_error_message() ) );
		}

		self::go( 'sources' );
	}

	/**
	 * Install a GitHub plugin or theme.
	 *
	 * @return void
	 */
	public static function install() {
		self::guard( 'plugin' === sanitize_key( wp_unslash( $_POST['type'] ?? '' ) ) ? 'install_plugins' : 'install_themes' );
		check_admin_referer( 'wp_store_install' );

		$type      = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		$source_id = sanitize_key( wp_unslash( $_POST['source_id'] ?? '' ) );
		$repo      = sanitize_text_field( wp_unslash( $_POST['repo'] ?? '' ) );
		$slug      = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );

		$result = WP_Store_Installer::install( $source_id, $repo, $type, $slug );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}

		self::go( 'theme' === $type ? 'themes' : 'plugins' );
	}

	/**
	 * Build the initial GitHub catalog without blocking the WordPress page request.
	 *
	 * @return void
	 */
	public static function sync_catalog_ajax() {
		check_ajax_referer( 'wp_store_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Brak uprawnień do synchronizacji katalogu.', 'wp-store' ) ), 403 );
		}
		if ( ! WP_Store_Sources::needs_initial_catalog_sync() ) {
			wp_send_json_success();
		}
		WP_Store_Sources::refresh_catalogs();
		if ( WP_Store_Sources::needs_initial_catalog_sync() ) {
			wp_send_json_error( array( 'message' => __( 'Nie udało się pobrać katalogu GitHub. Sprawdź połączenie i spróbuj ponownie.', 'wp-store' ) ), 502 );
		}
		wp_send_json_success();
	}

	/**
	 * Install a GitHub package through the asynchronous store interface.
	 *
	 * @return void
	 */
	public static function install_ajax() {
		check_ajax_referer( 'wp_store_install', '_wpnonce' );
		$type       = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		$source_id  = sanitize_key( wp_unslash( $_POST['source_id'] ?? '' ) );
		$repo       = sanitize_text_field( wp_unslash( $_POST['repo'] ?? '' ) );
		$slug       = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
		$capability = 'plugin' === $type ? 'install_plugins' : 'install_themes';
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) || ! current_user_can( $capability ) ) {
			wp_send_json_error( array( 'message' => __( 'Brak uprawnień do instalacji tego dodatku.', 'wp-store' ) ), 403 );
		}
		$result = WP_Store_Installer::install( $source_id, $repo, $type, $slug );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'message' => __( 'Dodatek został poprawnie zainstalowany.', 'wp-store' ) ) );
	}

	/**
	 * Force a fresh check of WordPress.org and mapped GitHub releases.
	 *
	 * @return void
	 */
	public static function check_updates_ajax() {
		check_ajax_referer( 'wp_store_ajax', 'nonce' );
		if ( ! current_user_can( 'update_plugins' ) || ! current_user_can( 'update_themes' ) ) {
			wp_send_json_error( array( 'message' => __( 'Brak uprawnień do sprawdzania aktualizacji.', 'wp-store' ) ), 403 );
		}
		foreach ( WP_Store_Manifest::all() as $mapping ) {
			if ( ! empty( $mapping['repo_full_name'] ) ) {
				delete_transient( 'wps_release_' . md5( strtolower( $mapping['repo_full_name'] ) ) );
			}
		}
		delete_site_transient( 'update_plugins' );
		delete_site_transient( 'update_themes' );
		require_once ABSPATH . 'wp-admin/includes/update.php';
		wp_update_plugins();
		wp_update_themes();
		$counts = wp_get_update_data();
		wp_send_json_success(
			array(
				'plugins' => isset( $counts['counts']['plugins'] ) ? absint( $counts['counts']['plugins'] ) : 0,
				'themes'  => isset( $counts['counts']['themes'] ) ? absint( $counts['counts']['themes'] ) : 0,
				'message' => __( 'Sprawdzanie aktualizacji zakończone.', 'wp-store' ),
			)
		);
	}

	/**
	 * Toggle an installed plugin's activation state.
	 *
	 * @return void
	 */
	public static function toggle_plugin() {
		self::guard( 'activate_plugins' );
		check_admin_referer( 'wp_store_toggle_plugin' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugin_file = sanitize_text_field( wp_unslash( $_POST['plugin'] ?? '' ) );
		if ( 0 !== validate_file( $plugin_file ) || ! file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
			wp_die( esc_html__( 'Nieprawidłowy plik wtyczki.', 'wp-store' ) );
		}
		if ( is_plugin_active( $plugin_file ) ) {
			deactivate_plugins( $plugin_file );
		} else {
			$result = activate_plugin( $plugin_file );
			if ( is_wp_error( $result ) ) {
				wp_die( esc_html( $result->get_error_message() ) );
			}
		}
		self::go( 'installed' );
	}

	/**
	 * Activate an installed plugin.
	 *
	 * @return void
	 */
	public static function activate() {
		self::guard( 'activate_plugins' );
		check_admin_referer( 'wp_store_activate' );

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugin_file = sanitize_text_field( wp_unslash( $_POST['plugin'] ?? '' ) );

		if ( 0 === validate_file( $plugin_file ) && file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
			activate_plugin( $plugin_file );
		}

		self::go( 'installed' );
	}

	/**
	 * Activate an installed theme.
	 *
	 * @return void
	 */
	public static function activate_theme() {
		self::guard( 'switch_themes' );
		check_admin_referer( 'wp_store_activate_theme' );

		$theme = sanitize_key( wp_unslash( $_POST['theme'] ?? '' ) );
		if ( '' !== $theme && wp_get_theme( $theme )->exists() ) {
			switch_theme( $theme );
		}

		self::go( 'installed' );
	}

	/**
	 * Delete an installed plugin or theme.
	 *
	 * @return void
	 */
	public static function delete() {
		self::guard();
		check_admin_referer( 'wp_store_delete' );

		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );

		if ( 'plugin' === $type && current_user_can( 'delete_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$plugin_file = sanitize_text_field( wp_unslash( $_POST['plugin_file'] ?? '' ) );

			if ( '' !== $plugin_file && 0 === validate_file( $plugin_file ) ) {
				if ( is_plugin_active( $plugin_file ) ) {
					deactivate_plugins( $plugin_file, true );
				}
				delete_plugins( array( $plugin_file ) );
				WP_Store_Manifest::remove_by_file( $plugin_file );
			}
		}

		if ( 'theme' === $type && current_user_can( 'delete_themes' ) ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
			$slug = sanitize_key( wp_unslash( $_POST['slug'] ?? '' ) );

			if ( '' !== $slug && get_stylesheet() !== $slug ) {
				delete_theme( $slug );
				WP_Store_Manifest::remove( 'theme', $slug );
			}
		}

		self::go( 'installed' );
	}


	/**
	 * Save numeric priorities for configured sources.
	 *
	 * @return void
	 */
	public static function priorities() {
		self::guard();
		check_admin_referer( 'wp_store_priorities' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Values are normalized with absint in update_priorities().
		$priorities = isset( $_POST['priorities'] ) && is_array( $_POST['priorities'] ) ? wp_unslash( $_POST['priorities'] ) : array();
		WP_Store_Sources::update_priorities( $priorities );
		self::go( 'sources' );
	}

	/**
	 * Pin an installed plugin or theme to a selected GitHub source.
	 *
	 * @return void
	 */
	public static function pin_source() {
		self::guard();
		check_admin_referer( 'wp_store_pin_source' );
		$type           = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		$source_id      = sanitize_key( wp_unslash( $_POST['target'] ?? '' ) );
		$repo           = sanitize_text_field( wp_unslash( $_POST['repo'] ?? '' ) );
		$installed_file = sanitize_text_field( wp_unslash( $_POST['plugin_file'] ?? $_POST['stylesheet'] ?? '' ) );
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) || '' === $installed_file ) {
			wp_die( esc_html__( 'Nieprawidłowy zasób.', 'wp-store' ) );
		}

		$selected_repository = null;
		foreach ( WP_Store_Sources::all_repos( $type ) as $candidate ) {
			if ( $candidate['source_id'] === $source_id && $candidate['full'] === $repo ) {
				$selected_repository = $candidate;
				break;
			}
		}
		if ( ! $selected_repository ) {
			wp_die( esc_html__( 'Wybrane repozytorium nie jest dostępne w tym źródle.', 'wp-store' ) );
		}

		$mapping = 'plugin' === $type ? WP_Store_Manifest::by_file( $installed_file ) : null;
		if ( 'theme' === $type ) {
			foreach ( WP_Store_Manifest::all() as $candidate_mapping ) {
				if ( 'theme' === $candidate_mapping['type'] && $candidate_mapping['stylesheet'] === $installed_file ) {
					$mapping = $candidate_mapping;
					break;
				}
			}
		}
		if ( is_array( $mapping ) && sanitize_title( $selected_repository['repo'] ) !== $mapping['slug'] ) {
			wp_die( esc_html__( 'Wybrane repozytorium ma inny slug niż zainstalowany zasób.', 'wp-store' ) );
		}
		if ( ! is_array( $mapping ) ) {
			$mapping = array(
				'type'        => $type,
				'slug'        => sanitize_title( $selected_repository['repo'] ),
				'plugin_file' => '',
				'stylesheet'  => '',
				'version'     => '',
			);
			if ( 'plugin' === $type ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				if ( 0 !== validate_file( $installed_file ) || ! file_exists( WP_PLUGIN_DIR . '/' . $installed_file ) ) {
					wp_die( esc_html__( 'Zainstalowany plik wtyczki nie istnieje.', 'wp-store' ) );
				}
				$plugin_data            = get_plugin_data( WP_PLUGIN_DIR . '/' . $installed_file, false, false );
				$mapping['plugin_file'] = $installed_file;
				$mapping['version']     = isset( $plugin_data['Version'] ) ? $plugin_data['Version'] : '';
			} else {
				$theme = wp_get_theme( $installed_file );
				if ( ! $theme->exists() ) {
					wp_die( esc_html__( 'Zainstalowany motyw nie istnieje.', 'wp-store' ) );
				}
				$mapping['stylesheet'] = $installed_file;
				$mapping['version']    = $theme->get( 'Version' );
			}
		}
		$mapping['source_id']      = $source_id;
		$mapping['repo_full_name'] = $repo;
		$mapping['source_pinned']  = true;
		$result                    = WP_Store_Manifest::put( $mapping );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		self::go( 'installed' );
	}

	/**
	 * Save WP-Store settings.
	 *
	 * @return void
	 */
	public static function settings() {
		self::guard();
		check_admin_referer( 'wp_store_settings' );

		update_option(
			'wp_store_settings',
			array(
				'wporg'                   => isset( $_POST['wporg'] ),
				'core_auto_updates'       => isset( $_POST['core_auto_updates'] ),
				'core_major_auto_updates' => isset( $_POST['core_major_auto_updates'] ),
				'core_dev_auto_updates'   => isset( $_POST['core_dev_auto_updates'] ),
			),
			false
		);

		self::go( 'settings' );
	}
}
