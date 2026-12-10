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

		foreach ( array( 'add_source', 'set_token', 'install', 'settings', 'activate', 'activate_theme', 'delete' ) as $action ) {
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
		$sources = WP_Store_Sources::all();

		echo '<h2>' . esc_html__( 'Źródła GitHub', 'wp-store' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th>Źródło</th><th>Właściciel</th><th>Dostęp</th></tr></thead><tbody>';

		foreach ( $sources as $source ) {
			$access = ! empty( $source['token'] ) ? __( 'Token podłączony', 'wp-store' ) : __( 'Publiczne', 'wp-store' );
			echo '<tr><td>' . esc_html( $source['label'] ) . '</td><td>' . esc_html( $source['owner'] ) . '</td><td>' . esc_html( $access ) . '</td></tr>';
		}

		echo '</tbody></table>';
		echo '<h2>' . esc_html__( 'Dodaj konto lub organizację', 'wp-store' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wp_store_add_source">';
		wp_nonce_field( 'wp_store_add_source' );
		echo '<input class="regular-text" name="owner" required pattern="[A-Za-z0-9-]+" placeholder="GitHub owner"> ';
		submit_button( __( 'Dodaj źródło', 'wp-store' ), 'primary', 'submit', false );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Podłącz token do istniejącego źródła', 'wp-store' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wp_store_set_token">';
		wp_nonce_field( 'wp_store_set_token' );
		echo '<select name="source_id">';

		foreach ( $sources as $source ) {
			echo '<option value="' . esc_attr( $source['id'] ) . '">' . esc_html( $source['label'] ) . '</option>';
		}

		echo '</select> <input type="password" class="regular-text" name="token" autocomplete="new-password" required> ';
		submit_button( __( 'Zapisz token', 'wp-store' ), 'primary', 'submit', false );
		echo '</form>';
		echo '<p>' . esc_html__( 'Użyj tokenu fine-grained z dostępem Contents: Read-only. Token jest przypisywany do istniejącego właściciela, bez tworzenia duplikatu źródła.', 'wp-store' ) . '</p>';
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
