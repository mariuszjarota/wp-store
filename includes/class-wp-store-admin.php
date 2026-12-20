<?php
/**
 * WP-Store administration actions.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the administration page and handles its actions.
 */
final class WP_Store_Admin {
	/**
	 * Registered top-level WP-Store menu slug.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'wp-store';

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		// Late priority so submenu pages other plugins add under Plugins are already registered.
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );

		$ajax = array(
			'install'            => 'install_ajax',
			'update'             => 'update_ajax',
			'refresh_updates'    => 'refresh_updates_ajax',
			'activate'           => 'activate_ajax',
			'verify_token'       => 'verify_token_ajax',
			'check_updates'      => 'check_updates_ajax',
			'check_updates_step' => 'check_updates_step_ajax',
			'sync_catalog'       => 'sync_catalog_ajax',
			'priorities'         => 'priorities',
			'asset'              => 'asset_ajax',
		);
		foreach ( $ajax as $action => $callback ) {
			add_action( 'wp_ajax_wp_store_' . $action, array( __CLASS__, $callback ) );
		}

		$actions = array(
			'add_source',
			'set_token',
			'clear_token',
			'toggle_source',
			'source_scope',
			'source_repo',
			'remove_source',
			'install',
			'settings',
			'priorities',
			'pin_source',
			'discover_plugin',
			'discover_theme',
			'block_wporg',
			'activate',
			'activate_theme',
			'toggle_plugin',
			'delete',
		);
		foreach ( $actions as $action ) {
			add_action( 'admin_post_wp_store_' . $action, array( __CLASS__, $action ) );
		}
	}

	/**
	 * Register the admin-bar integration on both frontend and backend requests.
	 *
	 * This hook is initialized separately from the dashboard-only administration hooks.
	 *
	 * @return void
	 */
	public static function init_admin_bar() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar_menu' ), 999 );
	}

	/**
	 * Route the core Plugins admin-bar item to WP-Store while preserving a native route.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar WordPress admin-bar instance.
	 * @return void
	 */
	public static function admin_bar_menu( $wp_admin_bar ) {
		if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'get_node' ) || ! method_exists( $wp_admin_bar, 'add_node' ) ) {
			return;
		}

		// The WP-Store page requires manage_options; do not redirect users who can only
		// manage plugins to a screen they are not authorized to open.
		if ( ! current_user_can( 'activate_plugins' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$plugins_node = $wp_admin_bar->get_node( 'plugins' );
		if ( ! is_object( $plugins_node ) ) {
			return;
		}

		// Preserve core/third-party node metadata while changing only its destination.
		$plugins_args         = get_object_vars( $plugins_node );
		$plugins_args['href'] = self::page_url();
		$wp_admin_bar->add_node( $plugins_args );

		// Keep the native screen deliberately reachable without redirecting plugins.php.
		if ( ! $wp_admin_bar->get_node( 'wp-store-native-plugins' ) ) {
			$wp_admin_bar->add_node(
				array(
					'parent' => isset( $plugins_node->parent ) && '' !== $plugins_node->parent ? $plugins_node->parent : 'site-name',
					'id'     => 'wp-store-native-plugins',
					'title'  => __( 'Natywne wtyczki', 'wp-store' ),
					'href'   => admin_url( 'plugins.php' ),
				)
			);
		}
	}

	/**
	 * Build the canonical URL for the registered WP-Store admin page.
	 *
	 * @return string
	 */
	private static function page_url() {
		return add_query_arg( array( 'page' => self::MENU_SLUG ), admin_url( 'admin.php' ) );
	}

	/**
	 * Replace the native Plugins menu with WP Store.
	 *
	 * @return void
	 */
	public static function menu() {
		$foreign = self::foreign_plugin_submenus();
		remove_menu_page( 'plugins.php' );
		add_menu_page(
			__( 'Wtyczki', 'wp-store' ),
			__( 'Wtyczki', 'wp-store' ),
			'manage_options',
			self::MENU_SLUG,
			array( __CLASS__, 'page' ),
			'dashicons-admin-plugins',
			65
		);
		// Keep pages other plugins registered under Plugins reachable from the sidebar.
		// add_submenu_page() re-checks each capability, so only permitted users see them.
		foreach ( $foreign as $item ) {
			add_submenu_page( 'wp-store', $item['page_title'], $item['menu_title'], $item['capability'], $item['slug'], '' );
		}
	}

	/**
	 * Submenu entries other plugins registered under the native Plugins menu.
	 *
	 * WordPress keeps $submenu['plugins.php'] after the top-level entry is removed,
	 * so the entries can be read and their pages keep working at plugins.php?page=slug.
	 * WordPress' own entries are skipped; labels, capabilities and order are preserved.
	 *
	 * @return array[] Items with page_title, menu_title, capability and slug.
	 */
	private static function foreign_plugin_submenus() {
		global $submenu;
		if ( ! is_array( $submenu ) || empty( $submenu['plugins.php'] ) || ! is_array( $submenu['plugins.php'] ) ) {
			return array();
		}
		$native = array( 'plugins.php', 'plugin-install.php', 'plugin-editor.php', 'wp-store' );
		$items  = array();
		foreach ( $submenu['plugins.php'] as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry[0] ) || empty( $entry[1] ) || empty( $entry[2] ) ) {
				continue;
			}
			$slug = (string) $entry[2];
			if ( in_array( $slug, $native, true ) ) {
				continue;
			}
			// A registered page is addressed by its slug; a file or URL is used as it is.
			$is_page = false === strpos( $slug, '.php' ) && false === strpos( $slug, '://' ) && false === strpos( $slug, '?' );
			$items[] = array(
				'page_title' => isset( $entry[3] ) ? (string) $entry[3] : (string) $entry[0],
				'menu_title' => (string) $entry[0],
				'capability' => (string) $entry[1],
				'slug'       => $is_page ? 'plugins.php?page=' . $slug : $slug,
			);
		}
		return $items;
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
		add_thickbox();
		wp_enqueue_style( 'wp-store', WP_STORE_URL . 'assets/admin.css', array( 'thickbox' ), WP_STORE_VERSION );
		wp_enqueue_script( 'wp-store-operations', WP_STORE_URL . 'assets/operations.js', array(), WP_STORE_VERSION, true );
		wp_enqueue_script( 'wp-store', WP_STORE_URL . 'assets/admin.js', array( 'wp-store-operations' ), WP_STORE_VERSION, true );
		wp_localize_script(
			'wp-store',
			'WPStoreAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wp_store_ajax' ),
				'native'  => admin_url( 'update-core.php' ),
				'i18n'    => array(
					'get'              => __( 'Pobierz', 'wp-store' ),
					'installing'       => __( 'Instalowanie…', 'wp-store' ),
					'installed'        => __( 'Zainstalowano', 'wp-store' ),
					'failed'           => __( 'Operacja nie powiodła się.', 'wp-store' ),
					'activate'         => __( 'Aktywuj', 'wp-store' ),
					'active'           => __( 'Aktywna', 'wp-store' ),
					'updating'         => __( 'Aktualizowanie…', 'wp-store' ),
					'updated'          => __( 'Zaktualizowano', 'wp-store' ),
					'refreshFailed'    => __( 'Aktualizacja zakończyła się, ale nie udało się odświeżyć listy i licznika. Odśwież ekran ręcznie.', 'wp-store' ),
					'update'           => __( 'Aktualizuj', 'wp-store' ),
					'checking'         => __( 'Sprawdzanie…', 'wp-store' ),
					'checked'          => __( 'Sprawdzanie zakończone.', 'wp-store' ),
					/* translators: 1: checked sources, 2: total sources. */
					'checkProgress'    => __( 'Sprawdzono %1$s z %2$s źródeł…', 'wp-store' ),
					'opWorking'        => __( 'Trwa operacja', 'wp-store' ),
					'opClose'          => __( 'Zamknij', 'wp-store' ),
					'opCancel'         => __( 'Anuluj', 'wp-store' ),
					'opFailed'         => __( 'Operacja nie powiodła się.', 'wp-store' ),
					'opBusy'           => __( 'Inna operacja jest w toku. Poczekaj na jej zakończenie.', 'wp-store' ),
					/* translators: 1: completed steps, 2: total steps. */
					'opStep'           => __( 'Krok %1$s z %2$s', 'wp-store' ),
					'opInstall'        => __( 'Instalacja', 'wp-store' ),
					'opInstalling'     => __( 'Pobieranie i instalowanie pakietu…', 'wp-store' ),
					/* translators: %s: item name. */
					'opUpdate'         => __( 'Aktualizacja: %s', 'wp-store' ),
					'opUpdating'       => __( 'Aktualizowanie, nie zamykaj tej strony…', 'wp-store' ),
					'opUpdateAll'      => __( 'Aktualizowanie wszystkich', 'wp-store' ),
					'checkNow'         => __( 'Sprawdź teraz', 'wp-store' ),
					/* translators: 1: processed repositories, 2: total repositories. */
					'syncing'          => __( 'Pobrano %1$s z %2$s repozytoriów', 'wp-store' ),
					/* translators: %s: seconds until the next automatic retry. */
					'retryIn'          => __( 'Ponowienie za %s s…', 'wp-store' ),
					'syncRetry'        => __( 'Spróbuj teraz', 'wp-store' ),
					'syncFailed'       => __( 'Nie udało się pobrać katalogu GitHub.', 'wp-store' ),
					'saved'            => __( 'Zapisano kolejność.', 'wp-store' ),
					/* translators: %s: GitHub login. */
					'tokenOk'          => __( 'Połączono jako %s', 'wp-store' ),
					'version'          => __( 'Wersja', 'wp-store' ),
					'author'           => __( 'Autor', 'wp-store' ),
					'source'           => __( 'Źródło', 'wp-store' ),
					'featured'         => __( 'Dlaczego polecana', 'wp-store' ),
					'installs'         => __( 'Instalacje', 'wp-store' ),
					'rating'           => __( 'Ocena', 'wp-store' ),
					'tested'           => __( 'Testowane do', 'wp-store' ),
					'requires'         => __( 'Wymaga WP', 'wp-store' ),
					'updatedOn'        => __( 'Aktualizacja', 'wp-store' ),
					'privateRepo'      => __( 'Prywatne repozytorium', 'wp-store' ),
					'openRepo'         => __( 'Otwórz stronę projektu', 'wp-store' ),
					'noDesc'           => __( 'Brak opisu.', 'wp-store' ),
					'notGiven'         => __( 'Nie podano', 'wp-store' ),
					'installedVersion' => __( 'Zainstalowana wersja', 'wp-store' ),
					'githubStars'      => __( 'Gwiazdki', 'wp-store' ),
					'ratings'          => __( 'ocen', 'wp-store' ),
					'fromWporg'        => __( 'WordPress.org', 'wp-store' ),
					'fromGithub'       => __( 'GitHub', 'wp-store' ),
					'native'           => __( 'Otwórz natywny ekran aktualizacji WordPress', 'wp-store' ),
					/* translators: 1: number of updated items, 2: number of failed items. */
					'bulkResult'       => __( 'Zaktualizowano: %1$s, nie powiodło się: %2$s', 'wp-store' ),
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
			wp_die( esc_html__( 'Insufficient permissions.', 'wp-store' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Remember a message for the next WP Store screen.
	 *
	 * @param string $type    success or error.
	 * @param string $message Message.
	 * @return void
	 */
	private static function flash( $type, $message ) {
		set_transient(
			'wps_flash_' . get_current_user_id(),
			array(
				'type'    => 'error' === $type ? 'error' : 'success',
				'message' => wp_strip_all_tags( (string) $message ),
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Read and clear the pending flash message of the current user.
	 *
	 * @return array|null
	 */
	public static function take_flash() {
		$key   = 'wps_flash_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( false === $flash ) {
			return null;
		}
		delete_transient( $key );
		return is_array( $flash ) ? $flash : null;
	}

	/**
	 * Store a flash message and return to a WP-Store tab.
	 *
	 * @param string $tab     Destination tab.
	 * @param string $message Optional success message.
	 * @param string $error   Optional error message; wins over the success message.
	 * @return void
	 */
	private static function go( $tab, $message = '', $error = '' ) {
		if ( '' !== $error ) {
			self::flash( 'error', $error );
		} elseif ( '' !== $message ) {
			self::flash( 'success', $message );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=wp-store&tab=' . sanitize_key( $tab ) ) );
		exit;
	}

	/**
	 * Render the WP-Store application.
	 *
	 * @return void
	 */
	public static function page() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation value.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'plugins';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search value.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		WP_Store_Views::render( $tab, $search );
	}

	/**
	 * Read a POST field as plain text.
	 *
	 * @param string $key Field name.
	 * @return string
	 */
	private static function post( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify the nonce first.
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Read a GitHub token from POST; the value is validated by a strict pattern.
	 *
	 * @return string
	 */
	private static function post_token() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified by the caller; the token is validated with a strict pattern.
		return isset( $_POST['token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['token'] ) ) ) : '';
	}

	/**
	 * Whether a string looks like a GitHub token.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	private static function valid_token( $token ) {
		return (bool) preg_match( '/^(github_pat_[A-Za-z0-9_]+|gh[pousr]_[A-Za-z0-9_]+)$/', $token );
	}

	/**
	 * Add a source from an owner, repository or URL, with an optional token.
	 *
	 * @return void
	 */
	public static function add_source() {
		self::guard();
		check_admin_referer( 'wp_store_add_source' );

		$token = self::post_token();
		if ( '' !== $token && ! self::valid_token( $token ) ) {
			self::go( 'sources', '', __( 'Nieprawidłowy format tokenu GitHub.', 'wp-store' ) );
		}
		$result = WP_Store_Sources::add_target( self::post( 'target' ) );
		if ( is_wp_error( $result ) ) {
			self::go( 'sources', '', $result->get_error_message() );
		}
		$id = $result['source']['id'];
		if ( '' !== $token ) {
			$stored = WP_Store_Sources::set_token( $id, $token );
			if ( is_wp_error( $stored ) ) {
				self::go( 'sources', '', $stored->get_error_message() );
			}
			WP_Store_Sources::verify_token( $id );
		}
		WP_Store_Sources::refresh_catalogs( 15, true );
		self::go(
			'sources',
			$result['created']
				/* translators: %s: GitHub owner. */
				? sprintf( __( 'Dodano źródło %s.', 'wp-store' ), $result['source']['owner'] )
				/* translators: %s: GitHub owner. */
				: sprintf( __( 'Źródło %s już istnieje — zaktualizowano ustawienia.', 'wp-store' ), $result['source']['owner'] )
		);
	}

	/**
	 * Attach an encrypted token to an existing source.
	 *
	 * @return void
	 */
	public static function set_token() {
		self::guard();
		check_admin_referer( 'wp_store_set_token' );

		$token     = self::post_token();
		$source_id = sanitize_key( self::post( 'source_id' ) );
		if ( ! self::valid_token( $token ) ) {
			self::go( 'sources', '', __( 'Nieprawidłowy format tokenu GitHub.', 'wp-store' ) );
		}
		$result = WP_Store_Sources::set_token( $source_id, $token );
		if ( is_wp_error( $result ) ) {
			self::go( 'sources', '', $result->get_error_message() );
		}
		$check = WP_Store_Sources::verify_token( $source_id );
		if ( is_wp_error( $check ) ) {
			self::go( 'sources', '', __( 'Token zapisano, ale GitHub go nie zaakceptował: ', 'wp-store' ) . $check->get_error_message() );
		}
		WP_Store_Sources::refresh_catalogs( 15, true );
		/* translators: %s: GitHub login. */
		self::go( 'sources', sprintf( __( 'Token podłączony (%s).', 'wp-store' ), $check['login'] ) );
	}

	/**
	 * Remove a source token.
	 *
	 * @return void
	 */
	public static function clear_token() {
		self::guard();
		check_admin_referer( 'wp_store_clear_token' );
		$result = WP_Store_Sources::clear_token( sanitize_key( self::post( 'source_id' ) ) );
		if ( is_wp_error( $result ) ) {
			self::go( 'sources', '', $result->get_error_message() );
		}
		self::go( 'sources', __( 'Token został usunięty.', 'wp-store' ) );
	}

	/**
	 * Enable or disable a source.
	 *
	 * @return void
	 */
	public static function toggle_source() {
		self::guard();
		check_admin_referer( 'wp_store_toggle_source' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$result = WP_Store_Sources::set_enabled( sanitize_key( self::post( 'source_id' ) ), isset( $_POST['enabled'] ) );
		self::go( 'sources', is_wp_error( $result ) ? '' : __( 'Zapisano.', 'wp-store' ), is_wp_error( $result ) ? $result->get_error_message() : '' );
	}

	/**
	 * Change whether a source lists all or selected repositories.
	 *
	 * @return void
	 */
	public static function source_scope() {
		self::guard();
		check_admin_referer( 'wp_store_source_scope' );
		$id     = sanitize_key( self::post( 'source_id' ) );
		$result = WP_Store_Sources::set_scope( $id, self::post( 'scope' ) );
		if ( ! is_wp_error( $result ) ) {
			WP_Store_Sources::refresh_catalogs( 15, true );
		}
		self::go( 'sources', is_wp_error( $result ) ? '' : __( 'Zapisano.', 'wp-store' ), is_wp_error( $result ) ? $result->get_error_message() : '' );
	}

	/**
	 * Add or remove a repository of a selected-repositories source.
	 *
	 * @return void
	 */
	public static function source_repo() {
		self::guard();
		check_admin_referer( 'wp_store_source_repo' );
		$id   = sanitize_key( self::post( 'source_id' ) );
		$repo = self::post( 'repo' );
		if ( 'remove' === self::post( 'op' ) ) {
			$result = WP_Store_Sources::exclude_repo( $id, $repo );
		} else {
			$result = WP_Store_Sources::include_repo( $id, $repo );
		}
		if ( ! is_wp_error( $result ) ) {
			WP_Store_Sources::refresh_catalogs( 15, true );
		}
		self::go( 'sources', is_wp_error( $result ) ? '' : __( 'Zapisano.', 'wp-store' ), is_wp_error( $result ) ? $result->get_error_message() : '' );
	}

	/**
	 * Remove a source that no installed resource depends on.
	 *
	 * @return void
	 */
	public static function remove_source() {
		self::guard();
		check_admin_referer( 'wp_store_remove_source' );
		$result = WP_Store_Sources::remove( sanitize_key( self::post( 'source_id' ) ) );
		self::go( 'sources', is_wp_error( $result ) ? '' : __( 'Źródło zostało usunięte.', 'wp-store' ), is_wp_error( $result ) ? $result->get_error_message() : '' );
	}

	/**
	 * Install a GitHub plugin or theme (non-JavaScript fallback).
	 *
	 * @return void
	 */
	public static function install() {
		$type = sanitize_key( self::post( 'type' ) );
		self::guard( 'plugin' === $type ? 'install_plugins' : 'install_themes' );
		check_admin_referer( 'wp_store_install' );

		$result = WP_Store_Installer::install( sanitize_key( self::post( 'source_id' ) ), self::post( 'repo' ), $type, sanitize_title( self::post( 'slug' ) ) );
		$tab    = 'theme' === $type ? 'themes' : 'plugins';
		if ( is_wp_error( $result ) ) {
			self::go( $tab, '', $result->get_error_message() );
		}
		self::go( $tab, __( 'Dodatek został zainstalowany.', 'wp-store' ) );
	}

	/**
	 * Build the GitHub catalog in short steps so no request blocks for long.
	 *
	 * @return void
	 */
	public static function sync_catalog_ajax() {
		check_ajax_referer( 'wp_store_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Brak uprawnień do synchronizacji katalogu.', 'wp-store' ) ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
		if ( $step > 0 && ! WP_Store_Sources::needs_catalog_sync() ) {
			wp_send_json_success(
				array(
					'done'      => true,
					'processed' => 0,
					'total'     => 0,
				)
			);
		}
		$summary = WP_Store_Sources::refresh_catalogs( 20, 0 === $step );
		if ( '' !== $summary['error'] ) {
			wp_send_json_error( array( 'message' => $summary['error'] ), 502 );
		}
		wp_send_json_success(
			array(
				'done'      => (bool) $summary['done'],
				'processed' => (int) $summary['processed'],
				'total'     => (int) $summary['total'],
			)
		);
	}

	/**
	 * Install a GitHub package through the asynchronous interface.
	 *
	 * @return void
	 */
	public static function install_ajax() {
		check_ajax_referer( 'wp_store_install', '_wpnonce' );
		$type       = sanitize_key( self::post( 'type' ) );
		$capability = 'plugin' === $type ? 'install_plugins' : 'install_themes';
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) || ! current_user_can( $capability ) ) {
			wp_send_json_error( array( 'message' => __( 'Brak uprawnień do instalacji tego dodatku.', 'wp-store' ) ), 403 );
		}
		$result = WP_Store_Installer::install( sanitize_key( self::post( 'source_id' ) ), self::post( 'repo' ), $type, sanitize_title( self::post( 'slug' ) ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'message' => __( 'Dodatek został poprawnie zainstalowany.', 'wp-store' ) ) );
	}

	/**
	 * Update one plugin or theme through the native upgrader.
	 *
	 * @return void
	 */
	public static function update_ajax() {
		check_ajax_referer( 'wp_store_ajax', 'nonce' );
		$type = sanitize_key( self::post( 'type' ) );
		$file = self::post( 'file' );
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) || ! current_user_can( 'plugin' === $type ? 'update_plugins' : 'update_themes' ) ) {
			wp_send_json_error( array( 'message' => __( 'Brak uprawnień do aktualizacji.', 'wp-store' ) ), 403 );
		}
		// The upgrader may print notices or skin output. Anything echoed before the JSON
		// reply makes it unparseable, which the browser can only report generically.
		ob_start();
		$result = WP_Store_Installer::update( $type, $file );
		ob_end_clean();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => self::error_summary( $result ),
					'code'    => sanitize_key( (string) $result->get_error_code() ),
					'file'    => $file,
				),
				400
			);
		}
		wp_send_json_success(
			array(
				'message' => __( 'Zaktualizowano.', 'wp-store' ),
				'file'    => $file,
			)
		);
	}

	/**
	 * Refresh update transients and return the current Updates screen markup.
	 *
	 * @return void
	 */
	public static function refresh_updates_ajax() {
		check_ajax_referer( 'wp_store_ajax', 'nonce' );
		if ( ! current_user_can( 'update_plugins' ) && ! current_user_can( 'update_themes' ) && ! current_user_can( 'update_core' ) ) {
			wp_send_json_error( array( 'message' => __( 'Brak uprawnień do odświeżania aktualizacji.', 'wp-store' ) ), 403 );
		}

		WP_Store_Updater::refresh_after_update();
		ob_start();
		WP_Store_Views::render( 'updates', '' );
		$html = ob_get_clean();
		if ( ! is_string( $html ) || false === strpos( $html, 'id="wps-root"' ) ) {
			wp_send_json_error( array( 'message' => __( 'Nie udało się odświeżyć widoku aktualizacji.', 'wp-store' ) ), 500 );
		}
		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Serve a private repository image through the server-side token.
	 *
	 * The browser only ever sees this URL, never the token. Access needs a logged-in
	 * administrator, and WP_Store_Sources::asset() accepts only known repositories
	 * and image paths. The request changes no state, so no nonce is involved.
	 *
	 * @return void
	 */
	public static function asset_ajax() {
		if ( ! current_user_can( 'install_plugins' ) && ! current_user_can( 'install_themes' ) ) {
			status_header( 403 );
			exit;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only image request; it changes no state.
		$source   = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';
		$repo     = isset( $_GET['repo'] ) ? sanitize_text_field( wp_unslash( $_GET['repo'] ) ) : '';
		$path     = isset( $_GET['path'] ) ? sanitize_text_field( wp_unslash( $_GET['path'] ) ) : '';
		$revision = isset( $_GET['v'] ) ? sanitize_text_field( wp_unslash( $_GET['v'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$asset = WP_Store_Sources::asset( $source, $repo, $path, $revision );
		if ( is_wp_error( $asset ) ) {
			status_header( 404 );
			exit;
		}
		header( 'Content-Type: ' . $asset['mime'] );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, max-age=3600' );
		header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox" );
		echo $asset['data']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary image data with a fixed image content type.
		exit;
	}

	/**
	 * Describe a WP_Error for the administrator without leaking credentials.
	 *
	 * Upgraders often report several messages (download, unpack, copy); all of
	 * them are kept so the failing step is visible.
	 *
	 * @param WP_Error $error Error to describe.
	 * @return string
	 */
	public static function error_summary( $error ) {
		$messages = array();
		foreach ( (array) $error->get_error_messages() as $message ) {
			$message = trim( wp_strip_all_tags( (string) $message ) );
			if ( '' !== $message && ! in_array( $message, $messages, true ) ) {
				$messages[] = $message;
			}
		}
		$text = empty( $messages ) ? __( 'Operacja nie powiodła się.', 'wp-store' ) : implode( ' — ', $messages );
		return self::redact( $text );
	}

	/**
	 * Remove GitHub tokens and authorization headers from diagnostic text.
	 *
	 * @param string $text Text that may contain secrets.
	 * @return string
	 */
	public static function redact( $text ) {
		$text = preg_replace( '/(?:github_pat_|gh[pousr]_)[A-Za-z0-9_]+/', '[token]', (string) $text );
		$text = preg_replace( '/(Bearer|token)\s+[A-Za-z0-9._\-]{8,}/i', '$1 [token]', (string) $text );
		return (string) $text;
	}

	/**
	 * Activate, deactivate or switch an installed resource.
	 *
	 * @return void
	 */
	public static function activate_ajax() {
		check_ajax_referer( 'wp_store_ajax', 'nonce' );
		$type  = sanitize_key( self::post( 'type' ) );
		$file  = self::post( 'file' );
		$state = '0' !== self::post( 'state' );
		if ( '' === $file || 0 !== validate_file( $file ) ) {
			wp_send_json_error( array( 'message' => __( 'Nieprawidłowy zasób.', 'wp-store' ) ), 400 );
		}
		if ( 'plugin' === $type ) {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'wp-store' ) ), 403 );
			}
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			if ( ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
				wp_send_json_error( array( 'message' => __( 'Nieprawidłowy plik wtyczki.', 'wp-store' ) ), 400 );
			}
			if ( $state ) {
				$result = activate_plugin( $file );
				if ( is_wp_error( $result ) ) {
					wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
				}
			} else {
				deactivate_plugins( $file );
			}
		} elseif ( 'theme' === $type ) {
			if ( ! current_user_can( 'switch_themes' ) || ! wp_get_theme( $file )->exists() ) {
				wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'wp-store' ) ), 403 );
			}
			switch_theme( $file );
		} else {
			wp_send_json_error( array( 'message' => __( 'Nieprawidłowy zasób.', 'wp-store' ) ), 400 );
		}
		wp_send_json_success( array( 'state' => $state ) );
	}

	/**
	 * Test the token of a source against GitHub.
	 *
	 * @return void
	 */
	public static function verify_token_ajax() {
		check_ajax_referer( 'wp_store_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'wp-store' ) ), 403 );
		}
		$result = WP_Store_Sources::verify_token( sanitize_key( self::post( 'source_id' ) ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'login' => (string) $result['login'] ) );
	}

	/**
	 * Delete an option only while its persisted value still matches the expected lease.
	 *
	 * WordPress has no compare-and-delete option API. A conditional wpdb delete
	 * prevents an expired worker from deleting a newer job or step lease.
	 *
	 * @param string $option_name    Option name.
	 * @param mixed  $expected_value Value previously read from the option.
	 * @return bool Whether the exact option value was deleted.
	 */
	private static function delete_option_if_unchanged( $option_name, $expected_value ) {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! isset( $wpdb->options ) || ! method_exists( $wpdb, 'delete' ) ) {
			return false;
		}

		$option_value = function_exists( 'maybe_serialize' )
			? maybe_serialize( $expected_value )
			: ( is_array( $expected_value ) || is_object( $expected_value ) ? serialize( $expected_value ) : $expected_value );
		$deleted      = $wpdb->delete(
			$wpdb->options,
			array(
				'option_name'  => $option_name,
				'option_value' => $option_value,
			),
			array( '%s', '%s' )
		);

		if ( 1 !== $deleted ) {
			return false;
		}

		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option_name, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}

		return true;
	}

	/**
	 * Update an option only if its persisted value still matches the expected job.
	 *
	 * @param string $option_name    Option name.
	 * @param mixed  $expected_value Value previously read from the option.
	 * @param mixed  $new_value      Replacement option value.
	 * @return bool Whether the exact previous value was replaced.
	 */
	private static function update_option_if_unchanged( $option_name, $expected_value, $new_value ) {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! isset( $wpdb->options ) || ! method_exists( $wpdb, 'update' ) ) {
			return false;
		}

		$serialize = static function ( $value ) {
			return function_exists( 'maybe_serialize' )
				? maybe_serialize( $value )
				: ( is_array( $value ) || is_object( $value ) ? serialize( $value ) : $value );
		};
		$updated   = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => $serialize( $new_value ) ),
			array(
				'option_name'  => $option_name,
				'option_value' => $serialize( $expected_value ),
			),
			array( '%s' ),
			array( '%s', '%s' )
		);

		if ( 1 !== $updated ) {
			return false;
		}

		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option_name, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}

		return true;
	}

	/**
	 * Revalidate GitHub releases now and refresh the native update transients.
	 *
	 * Throttled so repeated clicks cannot hammer GitHub.
	 *
	 * @return void
	 */
	public static function check_updates_ajax() {
		check_ajax_referer( 'wp_store_ajax', 'nonce' );
		if ( ! current_user_can( 'update_plugins' ) || ! current_user_can( 'update_themes' ) ) {
			wp_send_json_error( array( 'message' => __( 'Brak uprawnień do sprawdzania aktualizacji.', 'wp-store' ) ), 403 );
		}

		$job_key = 'wp_store_manual_check_job';
		$job     = get_option( $job_key, false );
		$now     = time();

		// The job row itself is the atomic lease. Retrying start after a lost
		// response reconnects to that row instead of creating parallel work.
		if ( is_array( $job ) && ! empty( $job['id'] ) && isset( $job['user_id'], $job['updated'] ) ) {
			$age = max( 0, $now - absint( $job['updated'] ) );
			if ( $age <= 180 && get_current_user_id() === (int) $job['user_id'] ) {
				wp_send_json_success(
					array(
						'job_id' => (string) $job['id'],
						'stage'  => isset( $job['stage'] ) ? (string) $job['stage'] : 'github',
					)
				);
			}
			if ( $age > 180 ) {
				// Re-read before expiry cleanup; a newer job must never be deleted.
				$latest_job = get_option( $job_key, false );
				if ( is_array( $latest_job ) && $latest_job === $job && 180 < $now - absint( $latest_job['updated'] ) ) {
					if ( self::delete_option_if_unchanged( $job_key, $job ) ) {
						update_option( 'wp_store_last_check_attempt', $now, false );
						update_option( 'wp_store_last_check_result', 'incomplete', false );
					}
					$stale_step = get_option( 'wp_store_manual_check_step_lock', false );
					if ( is_array( $stale_step ) && isset( $stale_step['job_id'] ) && $stale_step['job_id'] === $job['id'] ) {
						self::delete_option_if_unchanged( 'wp_store_manual_check_step_lock', $stale_step );
					}
				}
			}
		}

		// Migrate/clean the lock left by the older two-option implementation.
		$legacy_lock = get_option( 'wp_store_manual_check_lock', false );
		if ( false !== $legacy_lock ) {
			$legacy_job = get_option( $job_key, false );
			if ( ! is_array( $legacy_job ) || empty( $legacy_job['id'] ) || $legacy_lock !== $legacy_job['id'] ) {
				self::delete_option_if_unchanged( 'wp_store_manual_check_lock', $legacy_lock );
			}
		}

		$job = get_option( $job_key, false );
		if ( is_array( $job ) && ! empty( $job['id'] ) ) {
			if ( isset( $job['user_id'], $job['updated'] ) && get_current_user_id() === (int) $job['user_id'] && 180 >= $now - absint( $job['updated'] ) ) {
				wp_send_json_success(
					array(
						'job_id' => (string) $job['id'],
						'stage'  => isset( $job['stage'] ) ? (string) $job['stage'] : 'github',
					)
				);
			}
			wp_send_json_error(
				array(
					'code'        => 'wp_store_check_in_progress',
					'retry_after' => 2,
					'message'     => __( 'Kontrola aktualizacji nadal trwa. Łączę z istniejącą kontrolą.', 'wp-store' ),
				),
				409
			);
		}

		$throttle   = 'wps_manual_check';
		$last_start = get_transient( $throttle );
		if ( false !== $last_start ) {
			$retry_after = max( 1, 60 - ( $now - absint( $last_start ) ) );
			wp_send_json_error(
				array(
					'code'        => 'wp_store_check_throttled',
					'retry_after' => $retry_after,
					'message'     => sprintf(
						/* translators: %s: seconds until another manual check is allowed. */
						__( 'Kontrola została niedawno uruchomiona. Spróbuj ponownie za %s s.', 'wp-store' ),
						$retry_after
					),
				),
				429
			);
		}

		$job_id = wp_generate_uuid4();
		$job    = array(
			'id'        => $job_id,
			'user_id'   => get_current_user_id(),
			'created'   => $now,
			'updated'   => $now,
			'stage'     => 'github',
			'offset'    => 0,
			'checked'   => 0,
			'available' => 0,
			'total'     => 0,
			'limited'   => false,
			'errors'    => array(),
		);

		// add_option is an atomic insert into wp_options. Only one concurrent
		// starter can reserve the job key; the other callers re-read that job.
		if ( ! add_option( $job_key, $job, '', false ) ) {
			$existing_job = get_option( $job_key, false );
			if ( is_array( $existing_job ) && ! empty( $existing_job['id'] ) && isset( $existing_job['user_id'] ) && get_current_user_id() === (int) $existing_job['user_id'] ) {
				wp_send_json_success(
					array(
						'job_id' => (string) $existing_job['id'],
						'stage'  => isset( $existing_job['stage'] ) ? (string) $existing_job['stage'] : 'github',
					)
				);
			}
			wp_send_json_error(
				array(
					'code'        => 'wp_store_check_in_progress',
					'retry_after' => 2,
					'message'     => __( 'Kontrola aktualizacji właśnie się uruchamia. Ponawiam połączenie.', 'wp-store' ),
				),
				409
			);
		}
		set_transient( $throttle, $now, 60 );
		wp_send_json_success(
			array(
				'job_id' => $job_id,
				'stage'  => 'github',
			)
		);
	}

	/**
	 * Advance one bounded step of a manual update-check job.
	 *
	 * Every request checks at most one GitHub mapping or performs one native
	 * WordPress plugin/theme refresh. The browser polls between requests so a
	 * large installation never holds one PHP-FPM worker for the whole scan.
	 *
	 * @return void
	 * @throws RuntimeException When the persisted job contains an unknown stage.
	 * @throws Throwable When the JSON response is emitted by a test transport.
	 */
	public static function check_updates_step_ajax() {
		check_ajax_referer( 'wp_store_ajax', 'nonce' );
		if ( ! current_user_can( 'update_plugins' ) || ! current_user_can( 'update_themes' ) ) {
			wp_send_json_error( array( 'message' => __( 'Brak uprawnień do sprawdzania aktualizacji.', 'wp-store' ) ), 403 );
		}

		$job_id          = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		$job_key         = 'wp_store_manual_check_job';
		$job             = get_option( $job_key, false );
		$current_user_id = get_current_user_id();
		if ( '' === $job_id || ! is_array( $job ) || empty( $job['id'] ) || ! isset( $job['user_id'], $job['updated'] ) || ! hash_equals( (string) $job['id'], $job_id ) || (int) $job['user_id'] !== $current_user_id ) {
			wp_send_json_error(
				array(
					'code'    => 'wp_store_check_job_invalid',
					'message' => __( 'Kontrola aktualizacji wygasła lub należy do innego użytkownika. Uruchom ją ponownie.', 'wp-store' ),
				),
				404
			);
		}
		$original_job = $job;
		if ( 180 < time() - absint( $job['updated'] ) ) {
			wp_send_json_error(
				array(
					'code'        => 'wp_store_check_job_expired',
					'retry_after' => 1,
					'message'     => __( 'Kontrola aktualizacji wygasła i zostanie bezpiecznie uruchomiona ponownie.', 'wp-store' ),
				),
				409
			);
		}

		$step_lock_key = 'wp_store_manual_check_step_lock';
		$step_lock     = get_option( $step_lock_key, false );
		if ( is_array( $step_lock ) && isset( $step_lock['created'] ) && 180 < time() - absint( $step_lock['created'] ) ) {
			$latest_step_lock = get_option( $step_lock_key, false );
			if ( $latest_step_lock === $step_lock ) {
				self::delete_option_if_unchanged( $step_lock_key, $step_lock );
			}
		}
		$step_token = wp_generate_uuid4();
		if ( ! add_option(
			$step_lock_key,
			array(
				'job_id'  => $job_id,
				'token'   => $step_token,
				'created' => time(),
			),
			'',
			false
		) ) {
			wp_send_json_error(
				array(
					'code'        => 'wp_store_check_step_in_progress',
					'retry_after' => 2,
					'message'     => __( 'Poprzedni etap kontroli nadal trwa. Kontynuuję po jego zakończeniu.', 'wp-store' ),
				),
				409
			);
		}

		$stage         = isset( $job['stage'] ) ? $job['stage'] : 'github';
		$step_deadline = microtime( true ) + 10.0;
		$timer         = static function ( $args ) use ( $step_deadline ) {
			if ( is_array( $args ) ) {
				$remaining       = max( 0.1, $step_deadline - microtime( true ) );
				$args['timeout'] = max( 0.1, min( 5.0, $remaining, isset( $args['timeout'] ) ? (float) $args['timeout'] : 5.0 ) );
			}
			return $args;
		};
		add_filter( 'http_request_args', $timer, 999 );
		$response_sent = false;

		try {
			if ( 'github' === $stage ) {
				$result            = WP_Store_Updater::refresh_all( true, 10.0, absint( $job['offset'] ), 1 );
				$job['checked']   += absint( $result['checked'] );
				$job['available'] += absint( $result['available'] );
				$job['total']      = absint( $result['total'] );
				$job['limited']    = ! empty( $job['limited'] ) || ! empty( $result['limited'] );
				$job['errors']     = array_merge( $job['errors'], isset( $result['errors'] ) && is_array( $result['errors'] ) ? $result['errors'] : array() );
				$job['offset']     = isset( $result['next_offset'] ) ? absint( $result['next_offset'] ) : absint( $job['offset'] ) + 1;
				$job['updated']    = time();
				if ( ! empty( $result['complete'] ) ) {
					$job['stage'] = 'plugins';
				}
			} elseif ( 'plugins' === $stage ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				require_once ABSPATH . 'wp-admin/includes/update.php';
				wp_clean_plugins_cache( true );
				wp_update_plugins();
				$job['stage'] = 'themes';
			} elseif ( 'themes' === $stage ) {
				require_once ABSPATH . 'wp-admin/includes/theme.php';
				require_once ABSPATH . 'wp-admin/includes/update.php';
				wp_clean_themes_cache( true );
				wp_update_themes();
				$job['stage'] = 'finalize';
			} elseif ( 'finalize' !== $stage ) {
				throw new RuntimeException( 'Unknown manual update-check stage.' );
			}

			$held_step_lock = get_option( $step_lock_key, array() );
			if ( ! is_array( $held_step_lock ) || ! isset( $held_step_lock['token'] ) || ! hash_equals( $step_token, (string) $held_step_lock['token'] ) ) {
				$response_sent = true;
				wp_send_json_error(
					array(
						'code'        => 'wp_store_check_step_lock_lost',
						'retry_after' => 2,
						'message'     => __( 'Etap kontroli wygasł. Bezpiecznie ponawiam sprawdzanie.', 'wp-store' ),
					),
					409
				);
			}

			if ( 'finalize' !== $job['stage'] ) {
				$job['updated'] = time();
				if ( ! self::update_option_if_unchanged( $job_key, $original_job, $job ) ) {
					self::delete_option_if_unchanged( $step_lock_key, $held_step_lock );
					$response_sent = true;
					wp_send_json_error(
						array(
							'code'        => 'wp_store_check_step_lock_lost',
							'retry_after' => 2,
							'message'     => __( 'Kontrola została przejęta przez nowsze żądanie. Bezpiecznie ponawiam etap.', 'wp-store' ),
						),
						409
					);
				}
				$held_step_lock = get_option( $step_lock_key, array() );
				if ( is_array( $held_step_lock ) && isset( $held_step_lock['token'] ) && hash_equals( $step_token, (string) $held_step_lock['token'] ) ) {
					self::delete_option_if_unchanged( $step_lock_key, $held_step_lock );
				}
				$response_sent = true;
				wp_send_json_success(
					array(
						'job_id'   => $job_id,
						'stage'    => $job['stage'],
						'checked'  => absint( $job['checked'] ),
						'total'    => absint( $job['total'] ),
						'progress' => 'github' === $job['stage'] ? ( $job['total'] > 0 ? min( 100, (int) floor( 100 * $job['offset'] / $job['total'] ) ) : 100 ) : ( 'plugins' === $job['stage'] ? 90 : 95 ),
					)
				);
			}

			$counts      = wp_get_update_data();
			$errors      = isset( $job['errors'] ) && is_array( $job['errors'] ) ? $job['errors'] : array();
			$finished_at = time();
			update_option( 'wp_store_last_check_attempt', $finished_at, false );
			update_option( 'wp_store_last_check_result', empty( $errors ) ? 'success' : 'partial', false );
			if ( empty( $errors ) ) {
				update_option( 'wp_store_last_check', $finished_at, false );
			}
			$held_step_lock = get_option( $step_lock_key, array() );
			if ( is_array( $held_step_lock ) && isset( $held_step_lock['token'] ) && hash_equals( $step_token, (string) $held_step_lock['token'] ) ) {
				self::delete_option_if_unchanged( $step_lock_key, $held_step_lock );
			}
			$current_job = get_option( $job_key, false );
			if ( is_array( $current_job ) && isset( $current_job['id'] ) && $current_job['id'] === $job_id ) {
				self::delete_option_if_unchanged( $job_key, $original_job );
			}
			$legacy_lock = get_option( 'wp_store_manual_check_lock', false );
			if ( $legacy_lock === $job_id ) {
				self::delete_option_if_unchanged( 'wp_store_manual_check_lock', $legacy_lock );
			}

			$response = array(
				'done'      => true,
				'status'    => empty( $errors ) ? 'success' : 'partial',
				'plugins'   => isset( $counts['counts']['plugins'] ) ? absint( $counts['counts']['plugins'] ) : 0,
				'themes'    => isset( $counts['counts']['themes'] ) ? absint( $counts['counts']['themes'] ) : 0,
				'checked'   => absint( $job['checked'] ),
				'total'     => absint( $job['total'] ),
				'available' => absint( $job['available'] ),
				'limited'   => ! empty( $job['limited'] ),
				'errors'    => $errors,
			);
			if ( ! empty( $errors ) ) {
				$failed_sources = array();
				foreach ( $errors as $source_error ) {
					$repository       = isset( $source_error['repository'] ) ? sanitize_text_field( $source_error['repository'] ) : '';
					$code             = isset( $source_error['code'] ) ? sanitize_key( $source_error['code'] ) : 'unknown_error';
					$failed_sources[] = '' !== $repository ? $repository . ' (' . $code . ')' : $code;
				}
				$response['message'] = sprintf(
					/* translators: %s: comma-separated repository names and safe error codes. */
					__( 'Kontrola zakończona z błędami źródeł: %s. Poprawne wyniki zostały zachowane; sprawdź konfigurację źródeł i limity API.', 'wp-store' ),
					implode( ', ', array_slice( array_unique( $failed_sources ), 0, 5 ) )
				);
				$response_sent = true;
				wp_send_json_success( $response );
			}
			$response_sent = true;
			wp_send_json_success( $response );
		} catch ( Throwable $exception ) {
			// WordPress terminates after sending JSON. Test doubles may throw to
			// capture that response; never mistake response delivery for a stage failure.
			if ( $response_sent ) {
				throw $exception;
			}
			error_log( '[WP Store] Manual update-check stage ' . sanitize_key( $stage ) . ' failed: ' . get_class( $exception ) );
			$held_step_lock = get_option( $step_lock_key, array() );
			$owns_step_lock = is_array( $held_step_lock ) && isset( $held_step_lock['token'] ) && hash_equals( $step_token, (string) $held_step_lock['token'] );
			if ( $owns_step_lock ) {
				$failed_at = time();
				update_option( 'wp_store_last_check_attempt', $failed_at, false );
				update_option( 'wp_store_last_check_result', 'failed', false );
				self::delete_option_if_unchanged( $step_lock_key, $held_step_lock );
				$latest_job = get_option( $job_key, false );
				if ( is_array( $latest_job ) && isset( $latest_job['id'] ) && $latest_job['id'] === $job_id ) {
					self::delete_option_if_unchanged( $job_key, $original_job );
				}
				$legacy_lock = get_option( 'wp_store_manual_check_lock', false );
				if ( $legacy_lock === $job_id ) {
					self::delete_option_if_unchanged( 'wp_store_manual_check_lock', $legacy_lock );
				}
				wp_send_json_error(
					array(
						'code'    => 'wp_store_check_stage_failed',
						'message' => __( 'Nie udało się wykonać etapu kontroli aktualizacji. Uruchom sprawdzanie ponownie.', 'wp-store' ),
					),
					500
				);
			}
			wp_send_json_error(
				array(
					'code'        => 'wp_store_check_step_lock_lost',
					'retry_after' => 2,
					'message'     => __( 'Etap kontroli został przejęty przez nowsze żądanie. Kontynuuj sprawdzanie.', 'wp-store' ),
				),
				409
			);
		} finally {
			remove_filter( 'http_request_args', $timer, 999 );
		}
	}

	/**
	 * Toggle an installed plugin (non-JavaScript fallback).
	 *
	 * @return void
	 */
	public static function toggle_plugin() {
		self::guard( 'activate_plugins' );
		check_admin_referer( 'wp_store_toggle_plugin' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugin_file = self::post( 'plugin' );
		if ( 0 !== validate_file( $plugin_file ) || ! file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
			self::go( 'installed', '', __( 'Nieprawidłowy plik wtyczki.', 'wp-store' ) );
		}
		if ( is_plugin_active( $plugin_file ) ) {
			deactivate_plugins( $plugin_file );
		} else {
			$result = activate_plugin( $plugin_file );
			if ( is_wp_error( $result ) ) {
				self::go( 'installed', '', $result->get_error_message() );
			}
		}
		self::go( 'installed' );
	}

	/**
	 * Activate an installed plugin (non-JavaScript fallback).
	 *
	 * @return void
	 */
	public static function activate() {
		self::guard( 'activate_plugins' );
		check_admin_referer( 'wp_store_activate' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugin_file = self::post( 'plugin' );
		if ( 0 === validate_file( $plugin_file ) && file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
			$result = activate_plugin( $plugin_file );
			if ( is_wp_error( $result ) ) {
				self::go( 'installed', '', $result->get_error_message() );
			}
		}
		self::go( 'installed' );
	}

	/**
	 * Activate an installed theme (non-JavaScript fallback).
	 *
	 * @return void
	 */
	public static function activate_theme() {
		self::guard( 'switch_themes' );
		check_admin_referer( 'wp_store_activate_theme' );
		$theme = sanitize_key( self::post( 'theme' ) );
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
		$type = sanitize_key( self::post( 'type' ) );

		if ( 'plugin' === $type && current_user_can( 'delete_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$plugin_file = self::post( 'plugin_file' );
			if ( WP_Store_Updater::self_mapping()['plugin_file'] === $plugin_file ) {
				self::go( 'installed', '', __( 'WP Store nie może usunąć samego siebie.', 'wp-store' ) );
			}
			if ( '' !== $plugin_file && 0 === validate_file( $plugin_file ) ) {
				if ( is_plugin_active( $plugin_file ) ) {
					deactivate_plugins( $plugin_file, true );
				}
				$deleted = delete_plugins( array( $plugin_file ) );
				if ( true !== $deleted ) {
					self::go( 'installed', '', is_wp_error( $deleted ) ? $deleted->get_error_message() : __( 'Nie udało się usunąć wtyczki.', 'wp-store' ) );
				}
				WP_Store_Manifest::remove_by_file( $plugin_file );
			}
		}

		if ( 'theme' === $type && current_user_can( 'delete_themes' ) ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
			$slug = self::post( 'slug' );
			if ( '' === $slug || 0 !== validate_file( $slug ) || get_stylesheet() === $slug || get_template() === $slug ) {
				self::go( 'installed', '', __( 'Nie można usunąć aktywnego motywu ani jego motywu nadrzędnego.', 'wp-store' ) );
			}
			$deleted = delete_theme( $slug );
			if ( true !== $deleted ) {
				self::go( 'installed', '', is_wp_error( $deleted ) ? $deleted->get_error_message() : __( 'Nie udało się usunąć motywu.', 'wp-store' ) );
			}
			WP_Store_Manifest::remove( 'theme', sanitize_title( $slug ) );
		}
		self::go( 'installed', __( 'Usunięto.', 'wp-store' ) );
	}

	/**
	 * Save the configured source order.
	 *
	 * @return void
	 */
	public static function priorities() {
		self::guard();
		check_admin_referer( 'wp_store_priorities' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- IDs are sanitized by reorder(); nonce verified above.
		$source_order = isset( $_POST['source_order'] ) && is_array( $_POST['source_order'] ) ? wp_unslash( $_POST['source_order'] ) : array();
		WP_Store_Sources::reorder( $source_order );
		if ( wp_doing_ajax() ) {
			wp_send_json_success();
		}
		self::go( 'sources', __( 'Zapisano kolejność źródeł.', 'wp-store' ) );
	}

	/**
	 * Pin an installed plugin or theme to a selected GitHub source.
	 *
	 * @return void
	 */
	public static function pin_source() {
		self::guard();
		check_admin_referer( 'wp_store_pin_source' );
		$type           = sanitize_key( self::post( 'type' ) );
		$target         = self::post( 'target' );
		$target_parts   = explode( '|', $target, 2 );
		$source_id      = 'wordpressorg' === sanitize_key( $target_parts[0] ) ? 'wordpress.org' : sanitize_key( $target_parts[0] );
		$repo           = isset( $target_parts[1] ) && '' !== $target_parts[1] ? sanitize_text_field( $target_parts[1] ) : self::post( 'repo' );
		$installed_file = '' !== self::post( 'plugin_file' ) ? self::post( 'plugin_file' ) : self::post( 'stylesheet' );
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) || '' === $installed_file ) {
			self::go( 'installed', '', __( 'Nieprawidłowy zasób.', 'wp-store' ) );
		}

		if ( 'plugin' === $type ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			if ( 0 !== validate_file( $installed_file ) || ! file_exists( WP_PLUGIN_DIR . '/' . $installed_file ) ) {
				self::go( 'installed', '', __( 'Zainstalowany plik wtyczki nie istnieje.', 'wp-store' ) );
			}
			$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $installed_file, false, false );
			if ( 'wordpress.org' === $source_id ) {
				$selected_repository = WP_Store_Sources::wordpress_org_plugin_candidate( $installed_file, $plugin_data, true, $repo );
				if ( is_wp_error( $selected_repository ) ) {
					self::go( 'installed', '', $selected_repository->get_error_message() );
				}
				$expected_slug = sanitize_title( (string) preg_replace( '#^wordpress\.org/#i', '', $repo ) );
				if ( ! is_array( $selected_repository ) || empty( $selected_repository['slug'] ) || $selected_repository['slug'] !== $expected_slug ) {
					self::go( 'installed', '', __( 'Nie udało się potwierdzić tej wtyczki w katalogu WordPress.org. Źródło nie zostało zmienione.', 'wp-store' ) );
				}
			} else {
				$selected_repository = WP_Store_Sources::find_plugin_candidate( $source_id, $repo, $installed_file, $plugin_data );
				if ( is_wp_error( $selected_repository ) ) {
					self::go( 'installed', '', $selected_repository->get_error_message() );
				}
			}
		} else {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
			if ( 0 !== validate_file( $installed_file ) ) {
				self::go( 'installed', '', __( 'Nieprawidłowy identyfikator zainstalowanego motywu.', 'wp-store' ) );
			}
			$theme = wp_get_theme( $installed_file );
			if ( ! $theme->exists() ) {
				self::go( 'installed', '', __( 'Zainstalowany motyw nie istnieje.', 'wp-store' ) );
			}
			if ( 'wordpress.org' === $source_id ) {
				$org_candidate = WP_Store_Sources::wordpress_org_theme_candidate( $installed_file, true );
				if ( is_wp_error( $org_candidate ) ) {
					self::go( 'installed', '', $org_candidate->get_error_message() );
				}
				if ( ! is_array( $org_candidate ) || 0 !== strcasecmp( $org_candidate['repo_full_name'], $repo ) ) {
					self::go( 'installed', '', __( 'Nie udało się potwierdzić tego motywu w katalogu WordPress.org. Źródło nie zostało zmienione.', 'wp-store' ) );
				}
				$selected_repository = $org_candidate;
			} else {
				$theme_data          = array(
					'Name'       => $theme->get( 'Name' ),
					'Author'     => $theme->get( 'Author' ),
					'TextDomain' => $theme->get( 'TextDomain' ),
				);
				$verified_repository = WP_Store_Sources::verify_theme_repository( $source_id, $repo );
				if ( is_wp_error( $verified_repository ) ) {
					self::go( 'installed', '', $verified_repository->get_error_message() );
				}
				$selected_repository = $verified_repository;
				if ( ! WP_Store_Sources::theme_identity_matches( $installed_file, $theme_data, $verified_repository ) ) {
					$selected_repository['manual_assignment'] = true;
				}
			}
		}
		if ( ! $selected_repository ) {
			self::go( 'installed', '', __( 'Wybrane repozytorium nie jest dostępne lub nie przeszło walidacji.', 'wp-store' ) );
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
		if ( 'plugin' === $type && is_array( $mapping ) && 'wordpress.org' !== $mapping['source_id'] && sanitize_title( $selected_repository['repo'] ) !== $mapping['slug'] ) {
			self::go( 'installed', '', __( 'Wybrane repozytorium ma inny slug niż przypisany zasób.', 'wp-store' ) );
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
				$mapping['plugin_file'] = $installed_file;
				$mapping['version']     = isset( $plugin_data['Version'] ) ? $plugin_data['Version'] : '';
			} else {
				$theme = wp_get_theme( $installed_file );
				if ( ! $theme->exists() ) {
					self::go( 'installed', '', __( 'Zainstalowany motyw nie istnieje.', 'wp-store' ) );
				}
				$mapping['stylesheet'] = $installed_file;
				$mapping['version']    = $theme->get( 'Version' );
			}
		}
		$result = self::persist_pinned_source( $mapping, $selected_repository );
		if ( is_wp_error( $result ) ) {
			self::go( 'installed', '', $result->get_error_message() );
		}
		self::go( 'installed', __( 'Źródło aktualizacji zostało przypięte.', 'wp-store' ) );
	}

	/**
	 * Persist a verified repository assignment and invalidate its cached update offer.
	 *
	 * @param array $mapping             Existing or newly built installed-resource mapping.
	 * @param array $selected_repository Verified GitHub repository candidate.
	 * @return true|WP_Error
	 */
	private static function persist_pinned_source( $mapping, $selected_repository ) {
		$mapping['slug']                   = sanitize_title( $selected_repository['repo'] );
		$mapping['repository_plugin_file'] = isset( $selected_repository['plugin_file'] ) ? sanitize_text_field( $selected_repository['plugin_file'] ) : '';
		$mapping['source_id']              = $selected_repository['source_id'];
		$mapping['repo_full_name']         = $selected_repository['full'];
		$mapping['source_pinned']          = true;
		$result                            = WP_Store_Manifest::put( $mapping );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		WP_Store_Updater::invalidate_offer( $mapping );
		if ( 'plugin' === $mapping['type'] ) {
			wp_clean_plugins_cache( true );
		} elseif ( 'theme' === $mapping['type'] ) {
			WP_Store_Updater::invalidate_theme_update_cache();
		}
		return true;
	}

	/**
	 * Refresh configured GitHub catalogs so an administrator can retry plugin discovery.
	 *
	 * @return void
	 */
	public static function discover_plugin() {
		self::guard();
		check_admin_referer( 'wp_store_discover_plugin' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugin_file = self::post( 'plugin_file' );
		if ( '' === $plugin_file || 0 !== validate_file( $plugin_file ) || ! file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
			self::go( 'installed', '', __( 'Nieprawidłowy plik zainstalowanej wtyczki.', 'wp-store' ) );
		}
		$result = WP_Store_Sources::refresh_catalogs( 15, true );
		if ( ! $result['done'] ) {
			$error = '' !== $result['error'] ? $result['error'] : __( 'Nie udało się odświeżyć wszystkich źródeł. Spróbuj ponownie.', 'wp-store' );
			self::go( 'installed', '', $error );
		}
		self::go( 'installed', __( 'Katalogi GitHub zostały odświeżone. Ponownie otwórz menu wtyczki, aby sprawdzić kandydatów.', 'wp-store' ) );
	}

	/**
	 * Refresh configured GitHub catalogs so an administrator can retry theme discovery.
	 *
	 * @return void
	 */
	public static function discover_theme() {
		self::guard();
		check_admin_referer( 'wp_store_discover_theme' );
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		$stylesheet = self::post( 'stylesheet' );
		if ( '' === $stylesheet || 0 !== validate_file( $stylesheet ) || ! wp_get_theme( $stylesheet )->exists() ) {
			self::go( 'installed', '', __( 'Nieprawidłowy plik zainstalowanego motywu.', 'wp-store' ) );
		}
		$result = WP_Store_Sources::refresh_catalogs( 15, true );
		if ( ! $result['done'] ) {
			$error = '' !== $result['error'] ? $result['error'] : __( 'Nie udało się odświeżyć wszystkich źródeł. Spróbuj ponownie.', 'wp-store' );
			self::go( 'installed', '', $error );
		}
		$org_candidate = WP_Store_Sources::wordpress_org_theme_candidate( $stylesheet, true );
		if ( is_wp_error( $org_candidate ) ) {
			self::go( 'installed', '', $org_candidate->get_error_message() );
		}
		self::go( 'installed', __( 'Katalogi GitHub i WordPress.org zostały sprawdzone. Ponownie otwórz menu motywu, aby wybrać źródło.', 'wp-store' ) );
	}

	/**
	 * Mark an installed plugin as the administrator's own: no WordPress.org updates.
	 *
	 * @return void
	 */
	public static function block_wporg() {
		self::guard( 'update_plugins' );
		check_admin_referer( 'wp_store_block_wporg' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugin_file = self::post( 'plugin_file' );
		$block       = 'allow' !== self::post( 'op' );
		$tab         = 'updates' === self::post( 'back' ) ? 'updates' : 'installed';
		if ( '' === $plugin_file || 0 !== validate_file( $plugin_file ) || ! file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
			self::go( $tab, '', __( 'Nieprawidłowy plik wtyczki.', 'wp-store' ) );
		}
		WP_Store_Updater::set_blocked( $plugin_file, $block );
		if ( $block ) {
			// Drop the offer that is already stored so it disappears immediately.
			$transient = get_site_transient( 'update_plugins' );
			if ( is_object( $transient ) && isset( $transient->response[ $plugin_file ] ) && empty( $transient->response[ $plugin_file ]->_wp_store_source ) ) {
				unset( $transient->response[ $plugin_file ] );
				set_site_transient( 'update_plugins', $transient );
			}
		}
		self::go( $tab, $block ? __( 'Wtyczka nie będzie aktualizowana z WordPress.org.', 'wp-store' ) : __( 'Aktualizacje z WordPress.org zostały przywrócone.', 'wp-store' ) );
	}

	/**
	 * Save WP-Store settings.
	 *
	 * @return void
	 */
	public static function settings() {
		self::guard();
		check_admin_referer( 'wp_store_settings' );

		$interval = absint( self::post( 'check_interval' ) );
		if ( ! in_array( $interval, array( 10, 15, 30, 60 ), true ) ) {
			$interval = 15;
		}
		$existing_settings = get_option( 'wp_store_settings', array() );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified above; checkbox presence only.
		update_option(
			'wp_store_settings',
			array(
				'wporg'                   => ! array_key_exists( 'wporg', (array) $existing_settings ) || ! empty( $existing_settings['wporg'] ),
				'core_auto_updates'       => isset( $_POST['core_auto_updates'] ),
				'core_major_auto_updates' => isset( $_POST['core_major_auto_updates'] ),
				'core_dev_auto_updates'   => isset( $_POST['core_dev_auto_updates'] ),
				'background_checks'       => isset( $_POST['background_checks'] ),
				'check_interval'          => $interval,
			),
			false
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		wp_clear_scheduled_hook( 'wp_store_check_releases' );
		WP_Store_Updater::schedule();
		self::go( 'settings', __( 'Zapisano ustawienia.', 'wp-store' ) );
	}
}
