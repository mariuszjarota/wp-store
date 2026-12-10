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

		foreach ( array( 'add_source', 'set_token', 'install', 'settings', 'priorities', 'pin_source', 'activate', 'activate_theme', 'delete' ) as $action ) {
			add_action( 'admin_post_wp_store_' . $action, array( __CLASS__, $action ) );
		}
	}

	/**
	 * Register the WP-Store menu.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page( 'WP-Store', 'WP-Store', 'manage_options', 'wp-store', array( __CLASS__, 'page' ), 'dashicons-store', 58 );
	}

	/**
	 * Load admin assets only on the WP-Store page.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_wp-store' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wp-store', WP_STORE_URL . 'assets/admin.css', array(), WP_STORE_VERSION );
		wp_enqueue_script( 'wp-store', WP_STORE_URL . 'assets/admin.js', array(), WP_STORE_VERSION, true );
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
		echo '<div class="wrap wp-store"><div class="wp-store-brand"><img src="' . esc_url( $logo_url ) . '" alt="' . esc_attr__( 'WP-Store', 'wp-store' ) . '" /><div><h1>WP-Store</h1><p>' . esc_html__( 'Katalog wtyczek i motywów WordPress', 'wp-store' ) . '</p></div></div><nav class="nav-tab-wrapper">';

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
		echo '<div class="wp-store-section-heading"><div><h2>' . esc_html__( 'Hierarchia źródeł', 'wp-store' ) . '</h2><p>' . esc_html__( 'Niższy numer oznacza wyższy priorytet. W przypadku kolizji slugu wygrywa źródło z najniższym numerem.', 'wp-store' ) . '</p></div></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wp_store_priorities">';
		wp_nonce_field( 'wp_store_priorities' );
		echo '<table class="widefat striped wp-store-sources"><thead><tr><th>' . esc_html__( 'Źródło', 'wp-store' ) . '</th><th>' . esc_html__( 'Właściciel', 'wp-store' ) . '</th><th>' . esc_html__( 'Priorytet', 'wp-store' ) . '</th><th>' . esc_html__( 'Dostęp', 'wp-store' ) . '</th></tr></thead><tbody>';
		foreach ( $sources as $source ) {
			$access = ! empty( $source['token'] ) ? __( 'Token podłączony', 'wp-store' ) : __( 'Publiczne', 'wp-store' );
			$priority = isset( $source['priority'] ) ? absint( $source['priority'] ) : ( 'mariuszjarota' === strtolower( $source['owner'] ) ? 10 : 100 );
			echo '<tr><td><strong>' . esc_html( $source['label'] ) . '</strong></td><td>' . esc_html( $source['owner'] ) . '</td><td><input type="number" min="1" max="9999" name="priorities[' . esc_attr( $source['id'] ) . ']" value="' . esc_attr( (string) $priority ) . '" class="small-text"></td><td>' . esc_html( $access ) . '</td></tr>';
		}
		echo '<tr><td><strong>WordPress.org</strong></td><td>' . esc_html__( 'Oficjalny katalog', 'wp-store' ) . '</td><td><input type="number" value="9999" class="small-text" disabled></td><td>' . esc_html__( 'Publiczne', 'wp-store' ) . '</td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Zapisz priorytety', 'wp-store' ), 'primary' );
		echo '</form>';
		echo '<h2>' . esc_html__( 'Dodaj konto lub organizację', 'wp-store' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_add_source">';
		wp_nonce_field( 'wp_store_add_source' );
		echo '<input class="regular-text" name="owner" required pattern="[A-Za-z0-9-]+" placeholder="GitHub owner"> ';
		submit_button( __( 'Dodaj źródło', 'wp-store' ), 'primary', 'submit', false );
		echo '</form>';
		echo '<h2>' . esc_html__( 'Podłącz token do istniejącego źródła', 'wp-store' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_set_token">';
		wp_nonce_field( 'wp_store_set_token' );
		echo '<select name="source_id">';
		foreach ( $sources as $source ) {
			echo '<option value="' . esc_attr( $source['id'] ) . '">' . esc_html( $source['label'] ) . '</option>';
		}
		echo '</select> <input type="password" class="regular-text" name="token" autocomplete="new-password" required> ';
		submit_button( __( 'Zapisz token', 'wp-store' ), 'primary', 'submit', false );
		echo '</form><p>' . esc_html__( 'Token fine-grained powinien mieć uprawnienia Metadata: read i Contents: read-only. Token jest przypisywany do istniejącego źródła.', 'wp-store' ) . '</p>';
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

		// These values only filter read-only catalog results.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : 'all';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;

		echo '<h2>' . esc_html( 'theme' === $type ? __( 'Motywy', 'wp-store' ) : __( 'Wtyczki', 'wp-store' ) ) . '</h2>';
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="wp-store">';
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		echo '<input name="s" type="search" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Szukaj', 'wp-store' ) . '">';
		echo '<select name="source">';
		echo '<option value="all">' . esc_html__( 'Wszystkie źródła', 'wp-store' ) . '</option>';
		echo '<option value="wordpress.org" ' . selected( $source, 'wordpress.org', false ) . '>WordPress.org</option>';

		foreach ( WP_Store_Sources::all() as $source_id => $source_data ) {
			echo '<option value="' . esc_attr( $source_id ) . '" ' . selected( $source, $source_id, false ) . '>' . esc_html( $source_data['label'] ) . '</option>';
		}

		echo '</select> ';
		submit_button( __( 'Szukaj', 'wp-store' ), 'secondary', '', false );
		echo '</form><div class="wp-store-grid">';

		if ( 'all' === $source || 'wordpress.org' === $source ) {
			$settings = get_option( 'wp_store_settings', array() );
			if ( ! isset( $settings['wporg'] ) || $settings['wporg'] ) {
				$catalog = WP_Store_Catalog::wporg( $type, $search, $page, 24 );

				if ( is_wp_error( $catalog ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html( $catalog->get_error_message() ) . '</p></div>';
				} else {
					foreach ( $catalog['items'] as $item ) {
						self::card( $item, $type, 'wordpress.org', '' );
					}

					echo '</div><p class="tablenav-pages">';
					echo esc_html(
						sprintf(
							/* translators: 1: current page, 2: total pages, 3: total results. */
							__( 'Strona %1$d z %2$d — wyników: %3$d', 'wp-store' ),
							$catalog['page'],
							$catalog['pages'],
							$catalog['results']
						)
					);
					echo ' ';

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
						echo '<a class="button" href="' . esc_url( $previous_url ) . '">' . esc_html__( 'Poprzednia', 'wp-store' ) . '</a> ';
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

					echo '</p><div class="wp-store-grid">';
				}
			}
		}

		if ( 'all' === $source || 'wordpress.org' !== $source ) {
			foreach ( WP_Store_Sources::all_repos() as $repository ) {
				if ( 'all' !== $source && $source !== $repository['source_id'] ) {
					continue;
				}
				if ( '' !== $search && false === stripos( $repository['repo'] . ' ' . $repository['description'], $search ) ) {
					continue;
				}

				$item = (object) array(
					'name'              => $repository['repo'],
					'slug'              => sanitize_title( $repository['repo'] ),
					'short_description' => $repository['description'],
				);
				self::card( $item, $type, $repository['source_id'], $repository['full'] );
			}
		}

		echo '</div>';
	}

	/**
	 * Render one catalog resource card.
	 *
	 * @param object $item Catalog item.
	 * @param string $type Resource type.
	 * @param string $source Source key.
	 * @param string $repo Full repository name.
	 * @return void
	 */
	private static function card( $item, $type, $source, $repo ) {
		$slug        = sanitize_title( $item->slug ?? $item->name ?? '' );
		$name        = $item->name ?? $slug;
		$description = $item->short_description ?? '';
		$source_name = '' !== $repo ? $repo : $source;

		echo '<article class="wp-store-card">';
		if ( 'mariuszjarota/wp-store' === strtolower( $repo ) ) {
			$logo_url = WP_STORE_URL . 'assets/logo.svg';
			echo '<img class="wp-store-card-logo" src="' . esc_url( $logo_url ) . '" alt="' . esc_attr__( 'WP-Store', 'wp-store' ) . '" />';
		}
		echo '<h3>' . esc_html( $name ) . '</h3>';
		echo '<p>' . esc_html( wp_trim_words( wp_strip_all_tags( $description ), 30 ) ) . '</p>';
		echo '<p class="description">' . esc_html( $source_name ) . '</p>';

		if ( 'wordpress.org' !== $source ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="wp_store_install">';
			echo '<input type="hidden" name="source_id" value="' . esc_attr( $source ) . '">';
			echo '<input type="hidden" name="repo" value="' . esc_attr( $repo ) . '">';
			echo '<input type="hidden" name="type" value="' . esc_attr( $type ) . '">';
			echo '<input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">';
			wp_nonce_field( 'wp_store_install' );
			submit_button( __( 'Zainstaluj', 'wp-store' ), 'primary', 'submit', false );
			echo '</form>';
		} else {
			if ( 'plugin' === $type ) {
				$url = admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $slug ) . '&TB_iframe=true' );
			} else {
				$url = admin_url( 'theme-install.php?theme=' . rawurlencode( $slug ) . '&TB_iframe=true' );
			}
			echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Szczegóły / instalacja', 'wp-store' ) . '</a>';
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

			echo '<tr><td>' . esc_html( $plugin['Name'] ) . '</td><td>' . esc_html__( 'Wtyczka', 'wp-store' ) . '</td><td>' . esc_html( $source ) . '</td><td>';

			if ( ! is_plugin_active( $file ) ) {
				echo '<form class="inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="wp_store_activate">';
				echo '<input type="hidden" name="plugin" value="' . esc_attr( $file ) . '">';
				wp_nonce_field( 'wp_store_activate' );
				submit_button( __( 'Aktywuj', 'wp-store' ), 'secondary', 'submit', false );
				echo '</form> ';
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

			echo '<tr><td>' . esc_html( $theme->get( 'Name' ) ) . '</td><td>' . esc_html__( 'Motyw', 'wp-store' ) . '</td><td>' . esc_html( $source ) . '</td><td>';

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

		echo '<h2>' . esc_html__( 'Aktualizacje', 'wp-store' ) . '</h2>';
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th>WordPress Core</th><td>' . esc_html( (string) $core_count ) . '</td><td><a class="button" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'Sprawdź / zainstaluj', 'wp-store' ) . '</a></td></tr>';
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
				'takeover' => true,
				'wporg'    => true,
			)
		);

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wp_store_settings">';
		wp_nonce_field( 'wp_store_settings' );

		echo '<p><label><input type="checkbox" name="takeover" ' . checked( ! empty( $settings['takeover'] ), true, false ) . '> ' . esc_html__( 'Przejmij natywne ekrany Dodaj wtyczkę / Dodaj motyw', 'wp-store' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="wporg" ' . checked( ! empty( $settings['wporg'] ), true, false ) . '> ' . esc_html__( 'Pokaż katalog WordPress.org', 'wp-store' ) . '</label></p>';

		echo '<hr><h3>' . esc_html__( 'Automatyczne aktualizacje WordPress Core', 'wp-store' ) . '</h3>';
		echo '<p><label><input type="checkbox" name="core_auto_updates" ' . checked( ! empty( $settings['core_auto_updates'] ), true, false ) . '> ' . esc_html__( 'Włącz automatyczne aktualizacje Core', 'wp-store' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="core_major_auto_updates" ' . checked( ! empty( $settings['core_major_auto_updates'] ), true, false ) . '> ' . esc_html__( 'Włącz automatyczne aktualizacje głównych wersji', 'wp-store' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="core_dev_auto_updates" ' . checked( ! empty( $settings['core_dev_auto_updates'] ), true, false ) . '> ' . esc_html__( 'Włącz automatyczne aktualizacje wersji developerskich', 'wp-store' ) . '</label></p>';

		submit_button( __( 'Zapisz', 'wp-store' ) );
		echo '</form>';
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
				'takeover'                => isset( $_POST['takeover'] ),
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
