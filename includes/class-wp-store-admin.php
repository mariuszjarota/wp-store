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
	 * Handle init.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'add_source', 'set_token', 'install', 'settings', 'activate', 'activate_theme', 'delete' ) as $a ) {
			add_action( 'admin_post_wp_store_' . $a, array( __CLASS__, $a ) );
		}}
	/**
	 * Handle menu.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page( 'WP-Store', 'WP-Store', 'manage_options', 'wp-store', array( __CLASS__, 'page' ), 'dashicons-store', 58 );}
	/**
	 * Handle assets.
	 *
	 * @param mixed $h Input value.
	 * @return void
	 */
	public static function assets( $h ) {
		if ( $h === 'toplevel_page_wp-store' ) {
			wp_enqueue_style( 'wp-store', WP_STORE_URL . 'assets/admin.css', array(), WP_STORE_VERSION );
			wp_enqueue_script( 'wp-store', WP_STORE_URL . 'assets/admin.js', array(), WP_STORE_VERSION, true );}}
	/**
	 * Handle guard.
	 *
	 * @param mixed $a Input value.
	 * @param mixed $cap Input value.
	 * @return void
	 */
	private static function guard( $a, $cap = 'manage_options' ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'Insufficient permissions', 'wp-store' ) );
		}check_admin_referer( $a );}
	/**
	 * Handle go.
	 *
	 * @param mixed $tab Input value.
	 * @return void
	 */
	private static function go( $tab ) {
		wp_safe_redirect( admin_url( 'admin.php?page=wp-store&tab=' . $tab . '&updated=1' ) );
		exit;}
	/**
	 * Handle page.
	 *
	 * @return void
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}$tab   = sanitize_key( wp_unslash( $_GET['tab'] ?? 'plugins' ) );
		$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		echo '<div class="wrap wp-store"><h1>WP-Store</h1><nav class="nav-tab-wrapper">';
		foreach ( array(
			'plugins'   => 'Wtyczki',
			'themes'    => 'Motywy',
			'installed' => 'Zainstalowane',
			'updates'   => 'Aktualizacje',
			'sources'   => 'Źródła',
			'settings'  => 'Ustawienia',
		) as $k => $v ) {
			echo '<a class="nav-tab ' . ( $tab === $k ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=wp-store&tab=' . $k ) ) . '">' . esc_html( $v ) . '</a>';
		}echo '</nav>';
		if ( isset( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success"><p>Zapisano.</p></div>';
		}if ( $tab === 'sources' ) {
			self::sources();
		} elseif ( $tab === 'settings' ) {
			self::settings_page();
		} elseif ( $tab === 'installed' ) {
			self::installed();
		} elseif ( $tab === 'updates' ) {
			self::updates_page();
		} else {
			self::catalog( $tab === 'themes' ? 'theme' : 'plugin', $search );
		}
		echo '</div>';}
	/**
	 * Handle sources.
	 *
	 * @return void
	 */
	private static function sources() {
		$all = WP_Store_Sources::all();
		echo '<h2>Źródła GitHub</h2><table class="widefat striped"><thead><tr><th>Źródło</th><th>Właściciel</th><th>Dostęp</th></tr></thead><tbody>';
		foreach ( $all as $s ) {
			echo '<tr><td>' . esc_html( $s['label'] ) . '</td><td>' . esc_html( $s['owner'] ) . '</td><td>' . ( ! empty( $s['token'] ) ? 'Token podłączony' : 'Publiczne' ) . '</td></tr>';
		}echo '</tbody></table><h2>Dodaj konto / organizację</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_add_source">';
		wp_nonce_field( 'wp_store_add_source' );
		echo '<input class="regular-text" name="owner" required pattern="[A-Za-z0-9-]+" placeholder="GitHub owner"> ';
		submit_button( 'Dodaj źródło', 'primary', 'submit', false );
		echo '</form><h2>Podłącz token do istniejącego źródła</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_set_token">';
		wp_nonce_field( 'wp_store_set_token' );
		echo '<select name="source_id">';
		foreach ( $all as $s ) {
			echo '<option value="' . esc_attr( $s['id'] ) . '">' . esc_html( $s['label'] ) . '</option>';
		}echo '</select> <input type="password" class="regular-text" name="token" autocomplete="new-password" required> ';
		submit_button( 'Zapisz token', 'primary', 'submit', false );
		echo '</form><p>Token fine-grained: Contents Read-only. Token rozszerza istniejące źródło bez duplikacji.</p>';}
	/**
	 * Handle catalog.
	 *
	 * @param mixed $type Input value.
	 * @param mixed $search Input value.
	 * @return void
	 */
	private static function catalog( $type, $search ) {
		$tab    = $type === 'theme' ? 'themes' : 'plugins';
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : 'all';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		echo '<h2>' . ( $type === 'theme' ? 'Motywy' : 'Wtyczki' ) . '</h2><form method="get"><input type="hidden" name="page" value="wp-store"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '"><input name="s" type="search" value="' . esc_attr( $search ) . '" placeholder="Szukaj"><select name="source"><option value="all">Wszystkie źródła</option><option value="wordpress.org" ' . selected( $source, 'wordpress.org', false ) . '>WordPress.org</option>';
		foreach ( WP_Store_Sources::all() as $id => $x ) {
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( $source, $id, false ) . '>' . esc_html( $x['label'] ) . '</option>';}
		echo '</select> ';
		submit_button( 'Szukaj', 'secondary', '', false );
		echo '</form><div class="wp-store-grid">';
		if ( $source === 'all' || $source === 'wordpress.org' ) {
			$set = get_option( 'wp_store_settings', array() );
			if ( ! isset( $set['wporg'] ) || $set['wporg'] ) {
				$catalog = WP_Store_Catalog::wporg( $type, $search, $page, 24 );
				if ( is_wp_error( $catalog ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html( $catalog->get_error_message() ) . '</p></div>';} else {
					foreach ( $catalog['items'] as $item ) {
						self::card( $item, $type, 'wordpress.org', '' );}
									echo '</div><p class="tablenav-pages">' . esc_html( sprintf( 'Strona %1$d z %2$d — wyników: %3$d', $catalog['page'], $catalog['pages'], $catalog['results'] ) ) . ' ';
					if ( $catalog['page'] > 1 ) {
							echo '<a class="button" href="' . esc_url(
								add_query_arg(
									array(
										'page'   => 'wp-store',
										'tab'    => $tab,
										's'      => $search,
										'source' => $source,
										'paged'  => $page - 1,
									),
									admin_url( 'admin.php' )
								)
							) . '">Poprzednia</a> ';}
					if ( $catalog['page'] < $catalog['pages'] ) {
							echo '<a class="button" href="' . esc_url(
								add_query_arg(
									array(
										'page'   => 'wp-store',
										'tab'    => $tab,
										's'      => $search,
										'source' => $source,
										'paged'  => $page + 1,
									),
									admin_url( 'admin.php' )
								)
							) . '">Następna</a>';}
									echo '</p><div class="wp-store-grid">';
					}
			}
		}
		if ( $source === 'all' || $source !== 'wordpress.org' ) {
			foreach ( WP_Store_Sources::all_repos() as $r ) {
				if ( $source !== 'all' && $source !== $r['source_id'] ) {
					continue;}
				if ( $search && stripos( $r['repo'] . ' ' . $r['description'], $search ) === false ) {
					continue;}
				$p = (object) array(
					'name'              => $r['repo'],
					'slug'              => sanitize_title( $r['repo'] ),
					'short_description' => $r['description'],
				);
				self::card( $p, $type, $r['source_id'], $r['full'] );
			}
		}
		echo '</div>';
	}
	/**
	 * Handle card.
	 *
	 * @param mixed $p Input value.
	 * @param mixed $type Input value.
	 * @param mixed $source Input value.
	 * @param mixed $repo Input value.
	 * @return void
	 */
	private static function card( $p, $type, $source, $repo ) {
		$slug = sanitize_title( $p->slug ?? $p->name ?? '' );
		echo '<article class="wp-store-card"><h3>' . esc_html( $p->name ?? $slug ) . '</h3><p>' . esc_html( wp_trim_words( wp_strip_all_tags( $p->short_description ?? '' ), 30 ) ) . '</p><p class="description">' . esc_html( $repo ?: $source ) . '</p>';
		if ( $source !== 'wordpress.org' ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_install"><input type="hidden" name="source_id" value="' . esc_attr( $source ) . '"><input type="hidden" name="repo" value="' . esc_attr( $repo ) . '"><input type="hidden" name="type" value="' . esc_attr( $type ) . '"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">';
			wp_nonce_field( 'wp_store_install' );
			submit_button( 'Zainstaluj', 'primary', 'submit', false );
			echo '</form>';
		} else {
			$url = $type === 'plugin' ? admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $slug ) . '&TB_iframe=true' ) : admin_url( 'theme-install.php?theme=' . rawurlencode( $slug ) . '&TB_iframe=true' );
			echo '<a class="button" href="' . esc_url( $url ) . '">Szczegóły / instalacja</a>';
		}echo '</article>';}
	/**
	 * Handle installed.
	 *
	 * @return void
	 */
	private static function installed() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		$plugins = get_plugins();
		$themes  = wp_get_themes();
		echo '<h2>Zainstalowane</h2><table class="widefat striped"><thead><tr><th>Nazwa</th><th>Typ</th><th>Źródło</th><th>Akcje</th></tr></thead><tbody>';
		foreach ( $plugins as $file => $p ) {
			$m = WP_Store_Manifest::by_file( $file );
			echo '<tr><td>' . esc_html( $p['Name'] ) . '</td><td>Wtyczka</td><td>' . esc_html( $m['repo_full_name'] ?? 'Nieprzypisano' ) . '</td><td>';
			if ( ! is_plugin_active( $file ) ) {
				echo '<form class="inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_activate"><input type="hidden" name="plugin" value="' . esc_attr( $file ) . '">';
				wp_nonce_field( 'wp_store_activate' );
				submit_button( 'Aktywuj', 'secondary', 'submit', false );
				echo '</form> ';
			}if ( current_user_can( 'delete_plugins' ) ) {
				echo '<form class="inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_delete"><input type="hidden" name="type" value="plugin"><input type="hidden" name="plugin_file" value="' . esc_attr( $file ) . '">';
				wp_nonce_field( 'wp_store_delete' );
				submit_button( 'Usuń', 'delete', 'submit', false );
				echo '</form>';
			}echo '</td></tr>';
		}foreach ( $themes as $slug => $theme ) {
			$m = null;
			foreach ( WP_Store_Manifest::all() as $x ) {
				if ( ( $x['stylesheet'] ?? '' ) === $slug ) {
					$m = $x;
				}
			}echo '<tr><td>' . esc_html( $theme->get( 'Name' ) ) . '</td><td>Motyw</td><td>' . esc_html( $m['repo_full_name'] ?? 'Nieprzypisano' ) . '</td><td>';
			if ( $slug !== get_stylesheet() && current_user_can( 'switch_themes' ) ) {
				echo '<form class="inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_activate_theme"><input type="hidden" name="theme" value="' . esc_attr( $slug ) . '">';
				wp_nonce_field( 'wp_store_activate_theme' );
				submit_button( 'Aktywuj', 'secondary', 'submit', false );
				echo '</form> ';
			}if ( current_user_can( 'delete_themes' ) ) {
				echo '<form class="inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_delete"><input type="hidden" name="type" value="theme"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">';
				wp_nonce_field( 'wp_store_delete' );
				submit_button( 'Usuń', 'delete', 'submit', false );
				echo '</form>';
			}echo '</td></tr>';
		}echo '</tbody></table>';}
	/**
	 * Handle updates page.
	 *
	 * @return void
	 */
	private static function updates_page() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		$counts     = wp_get_update_data();
		$core       = get_site_transient( 'update_core' );
		$core_count = 0;
		if ( is_object( $core ) && ! empty( $core->updates ) ) {
			foreach ( $core->updates as $update ) {
				if ( isset( $update->response ) && 'upgrade' === $update->response ) {
					++$core_count;}
			}
		}
		echo '<h2>Aktualizacje</h2><table class="widefat striped"><tbody><tr><th>WordPress Core</th><td>' . esc_html( (string) $core_count ) . '</td><td><a class="button" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">Sprawdź / zainstaluj</a></td></tr><tr><th>Wtyczki</th><td>' . esc_html( (string) $counts['counts']['plugins'] ) . '</td><td><a class="button" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">Zarządzaj</a></td></tr><tr><th>Motywy</th><td>' . esc_html( (string) $counts['counts']['themes'] ) . '</td><td><a class="button" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">Zarządzaj</a></td></tr></tbody></table><p>Pakiety Core są pobierane z oficjalnego API WordPress. Aktualizacje wtyczek i motywów przypisanych do GitHub są dostarczane przez WP-Store; instalację wykonuje natywny mechanizm WordPress.</p>';
	}
	/**
	 * Handle settings page.
	 *
	 * @return void
	 */
	private static function settings_page() {
		$s = get_option(
			'wp_store_settings',
			array(
				'takeover' => true,
				'wporg'    => true,
			)
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_store_settings">';
		wp_nonce_field( 'wp_store_settings' );
		echo '<p><label><input type="checkbox" name="takeover" ' . checked( ! empty( $s['takeover'] ), true, false ) . '> Przejmij natywne ekrany Dodaj wtyczkę / Dodaj motyw</label></p><p><label><input type="checkbox" name="wporg" ' . checked( ! empty( $s['wporg'] ), true, false ) . '> Pokaż katalog WordPress.org</label></p>';
		echo '<hr><h3>Automatyczne aktualizacje WordPress Core</h3><p><label><input type="checkbox" name="core_auto_updates" ' . checked( ! empty( $s['core_auto_updates'] ), true, false ) . '> Włącz automatyczne aktualizacje Core</label></p><p><label><input type="checkbox" name="core_major_auto_updates" ' . checked( ! empty( $s['core_major_auto_updates'] ), true, false ) . '> Włącz automatyczne aktualizacje głównych wersji</label></p><p><label><input type="checkbox" name="core_dev_auto_updates" ' . checked( ! empty( $s['core_dev_auto_updates'] ), true, false ) . '> Włącz automatyczne aktualizacje wersji developerskich</label></p>';
		submit_button( 'Zapisz' );
		echo '</form>';}
	/**
	 * Handle add source.
	 *
	 * @return void
	 */
	public static function add_source() {
		self::guard( 'wp_store_add_source' );
		$r = WP_Store_Sources::add( sanitize_text_field( wp_unslash( $_POST['owner'] ?? '' ) ) );
		if ( is_wp_error( $r ) ) {
			wp_die( esc_html( $r->get_error_message() ) );
		}self::go( 'sources' );}
	/**
	 * Handle set token.
	 *
	 * @return void
	 */
	public static function set_token() {
		self::guard( 'wp_store_set_token' );
		$id = sanitize_key( wp_unslash( $_POST['source_id'] ?? '' ) );
		$t  = trim( wp_unslash( $_POST['token'] ?? '' ) );
		if ( ! preg_match( '/^(github_pat_[A-Za-z0-9_]+|gh[pousr]_[A-Za-z0-9_]+)$/', $t ) ) {
			wp_die( esc_html__( 'Invalid token format', 'wp-store' ) );
		}$r = WP_Store_Sources::set_token( $id, $t );
		if ( is_wp_error( $r ) ) {
			wp_die( esc_html( $r->get_error_message() ) );
		}$r = WP_Store_Sources::repos( $id, true );
		if ( is_wp_error( $r ) ) {
			wp_die( esc_html( $r->get_error_message() ) );
		}self::go( 'sources' );}
	/**
	 * Handle install.
	 *
	 * @return void
	 */
	public static function install() {
		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		$cap  = $type === 'theme' ? 'install_themes' : 'install_plugins';
		if ( ! current_user_can( $cap ) ) {
			wp_die( 'Insufficient permissions' );
		}check_admin_referer( 'wp_store_install' );
		$r = WP_Store_Installer::install( sanitize_key( $_POST['source_id'] ?? '' ), sanitize_text_field( wp_unslash( $_POST['repo'] ?? '' ) ), $type, sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) ) );
		if ( is_wp_error( $r ) ) {
			wp_die( esc_html( $r->get_error_message() ) );
		}self::go( $type === 'theme' ? 'themes' : 'plugins' );}
	/**
	 * Handle activate.
	 *
	 * @return void
	 */
	public static function activate() {
		self::guard( 'wp_store_activate', 'activate_plugins' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$f = sanitize_text_field( wp_unslash( $_POST['plugin'] ?? '' ) );
		if ( ! validate_file( $f ) && file_exists( WP_PLUGIN_DIR . '/' . $f ) ) {
			activate_plugin( $f );
		}self::go( 'installed' );}
	/**
	 * Handle activate theme.
	 *
	 * @return void
	 */
	public static function activate_theme() {
		self::guard( 'wp_store_activate_theme', 'switch_themes' );
		$theme = sanitize_key( wp_unslash( $_POST['theme'] ?? '' ) );
		if ( $theme && wp_get_theme( $theme )->exists() ) {
			switch_theme( $theme );
		}self::go( 'installed' );}
	/**
	 * Handle delete.
	 *
	 * @return void
	 */
	public static function delete() {
		self::guard( 'wp_store_delete' );
		$type = sanitize_key( $_POST['type'] ?? '' );
		if ( $type === 'plugin' && current_user_can( 'delete_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$file = sanitize_text_field( wp_unslash( $_POST['plugin_file'] ?? '' ) );
			if ( $file && ! validate_file( $file ) ) {
				if ( is_plugin_active( $file ) ) {
						deactivate_plugins( $file, true );
				}delete_plugins( array( $file ) );
				WP_Store_Manifest::remove_by_file( $file );
			}
		}if ( $type === 'theme' && current_user_can( 'delete_themes' ) ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
			$slug = sanitize_key( wp_unslash( $_POST['slug'] ?? '' ) );
			if ( $slug && $slug !== get_stylesheet() ) {
				delete_theme( $slug );
				WP_Store_Manifest::remove( 'theme', $slug );
			}
		}self::go( 'installed' );}
	/**
	 * Handle settings.
	 *
	 * @return void
	 */
	public static function settings() {
		self::guard( 'wp_store_settings' );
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
		self::go( 'settings' );}
}
