<?php
/**
 * Plugin and theme installation integration.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Installs validated GitHub packages through native WordPress upgrader APIs.
 */
final class WP_Store_Installer {
	/**
	 * Register package interception and extraction normalization.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'upgrader_source_selection', array( 'WP_Store_Zip', 'normalize' ), 20, 4 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'pre_download' ), 10, 4 );
	}

	/**
	 * Ensure the upgrader is downloading the exact offer that WordPress selected.
	 *
	 * @param string $type       Plugin or theme.
	 * @param string $identifier Plugin basename or theme stylesheet.
	 * @param string $package    Package URL passed by WordPress.
	 * @param array  $mapping    Installed resource mapping.
	 * @return true|WP_Error
	 */
	private static function validate_update_offer( $type, $identifier, $package, $mapping ) {
		$transient_name = 'plugin' === $type ? 'update_plugins' : 'update_themes';
		$transient      = get_site_transient( $transient_name );
		$offers         = is_object( $transient ) && isset( $transient->response ) ? $transient->response : array();
		$offer          = isset( $offers[ $identifier ] ) ? (array) $offers[ $identifier ] : array();
		$required       = array( 'package', 'new_version', '_wp_store_source_id', '_wp_store_repository', '_wp_store_release_tag', '_wp_store_offer_version' );
		foreach ( $required as $field ) {
			if ( empty( $offer[ $field ] ) ) {
				return new WP_Error( 'wp_store_update_offer_legacy', __( 'This update entry is missing its release reference. Check for updates again before installing.', 'wp-store' ) );
			}
		}
		if ( ! hash_equals( (string) $offer['package'], (string) $package ) ) {
			return new WP_Error( 'wp_store_update_offer_changed', __( 'The update offer changed or expired before the package download started. Check for updates again and retry.', 'wp-store' ) );
		}
		if ( isset( $offer['_wp_store_source_id'] ) && (string) $offer['_wp_store_source_id'] !== (string) $mapping['source_id'] ) {
			return new WP_Error( 'wp_store_update_source_mismatch', __( 'The update package source no longer matches the installed resource mapping. Check for updates again.', 'wp-store' ) );
		}
		if ( isset( $offer['_wp_store_repository'] ) && 0 !== strcasecmp( (string) $offer['_wp_store_repository'], (string) $mapping['repo_full_name'] ) ) {
			return new WP_Error( 'wp_store_update_repo_mismatch', __( 'The update package repository no longer matches the installed resource mapping.', 'wp-store' ) );
		}
		if ( isset( $offer['_wp_store_release_tag'] ) ) {
			$package_tag = WP_Store_Release_Parser::tag_from_package_url( $package, $mapping['repo_full_name'] );
			if ( '' === $package_tag || ! hash_equals( (string) $offer['_wp_store_release_tag'], $package_tag ) ) {
				return new WP_Error( 'wp_store_update_version_mismatch', __( 'The update package does not match the release version selected by WordPress. Check for updates again.', 'wp-store' ) );
			}
		}
		if ( isset( $offer['_wp_store_offer_version'], $offer['new_version'] ) && (string) $offer['_wp_store_offer_version'] !== (string) $offer['new_version'] ) {
			return new WP_Error( 'wp_store_update_version_mismatch', __( 'The update version metadata is inconsistent. Check for updates again.', 'wp-store' ) );
		}
		return true;
	}

	/**
	 * Download and validate every mapped GitHub update package.
	 *
	 * @param bool|WP_Error $reply Existing pre-download result.
	 * @param string        $package Package URL.
	 * @param WP_Upgrader   $upgrader Upgrader instance.
	 * @param array         $hook_extra Upgrade metadata.
	 * @return bool|string|WP_Error
	 */
	public static function pre_download( $reply, $package, $upgrader, $hook_extra ) {
		unset( $upgrader );
		if ( false !== $reply || ! is_string( $package ) ) {
			return $reply;
		}
		$is_api    = 0 === strpos( $package, 'https://api.github.com/repos/' );
		$is_public = 1 === preg_match( '#^https://github\.com/[^/]+/[^/]+/(?:archive|releases/download)/#', $package );
		if ( ! $is_api && ! $is_public ) {
			return $reply;
		}
		$type    = isset( $hook_extra['type'] ) ? sanitize_key( $hook_extra['type'] ) : '';
		$mapping = null;
		if ( 'plugin' === $type && ! empty( $hook_extra['plugin'] ) ) {
			$mapping = WP_Store_Manifest::by_file( $hook_extra['plugin'] );
			if ( ! is_array( $mapping ) && $hook_extra['plugin'] === WP_Store_Updater::self_mapping()['plugin_file'] ) {
				$mapping = WP_Store_Updater::self_mapping();
			}
		} elseif ( 'theme' === $type && ! empty( $hook_extra['theme'] ) ) {
			foreach ( WP_Store_Manifest::all() as $item ) {
				if ( 'theme' === $item['type'] && $hook_extra['theme'] === $item['stylesheet'] ) {
					$mapping = $item;
					break;
				}
			}
		}
		if ( ! is_array( $mapping ) ) {
			return $reply;
		}
		if ( $type !== $mapping['type'] ) {
			return new WP_Error( 'wp_store_update_mapping', __( 'The GitHub update package type does not match the installed resource manifest.', 'wp-store' ) );
		}
		$parts = explode( '/', trim( (string) wp_parse_url( $package, PHP_URL_PATH ), '/' ) );
		if ( $is_api && ( count( $parts ) < 5 || 'repos' !== $parts[0] ) ) {
			return new WP_Error( 'wp_store_update_url', __( 'Invalid GitHub update package URL.', 'wp-store' ) );
		}
		$offset = $is_api ? 1 : 0;
		$repo   = rawurldecode( $parts[ $offset ] ) . '/' . rawurldecode( $parts[ $offset + 1 ] );
		if ( strtolower( $repo ) !== strtolower( $mapping['repo_full_name'] ) ) {
			return new WP_Error( 'wp_store_update_repo', __( 'The update package repository does not match the installed resource manifest.', 'wp-store' ) );
		}
		$offer_valid = self::validate_update_offer( $type, 'plugin' === $type ? $hook_extra['plugin'] : $hook_extra['theme'], $package, $mapping );
		if ( is_wp_error( $offer_valid ) ) {
			return $offer_valid;
		}
		$source = WP_Store_Updater::source_for( $mapping );
		if ( ! $source ) {
			return new WP_Error( 'wp_store_update_source', __( 'The GitHub update source is no longer configured.', 'wp-store' ) );
		}
		$repository_plugin_file = 'plugin' === $type && ! empty( $mapping['repository_plugin_file'] ) ? $mapping['repository_plugin_file'] : ( 'plugin' === $type ? basename( $hook_extra['plugin'] ) : '' );
		$file                   = WP_Store_GitHub::download( $package, $source, $type, $mapping['slug'], $repository_plugin_file );
		if ( is_wp_error( $file ) ) {
			$error_code  = $file->get_error_code();
			$error_data  = $file->get_error_data();
			$not_found   = 'wp_store_download_failed' === $error_code && is_array( $error_data ) && 404 === ( isset( $error_data['status'] ) ? (int) $error_data['status'] : 0 );
			$zip_invalid = 0 === strpos( $error_code, 'wp_store_zip_' ) && ! in_array( $error_code, array( 'wp_store_zip_unavailable', 'wp_store_zip_type' ), true );
			$invalid     = in_array( $error_code, array( 'wp_store_download_corrupt', 'wp_store_download_empty' ), true ) || $zip_invalid;
			if ( $not_found || $invalid ) {
				WP_Store_Updater::invalidate_offer( $mapping );
				$failed_tag = WP_Store_Release_Parser::tag_from_package_url( $package, $mapping['repo_full_name'] );
				if ( '' !== $failed_tag ) {
					WP_Store_GitHub::mark_package_unavailable( $mapping['repo_full_name'], $failed_tag );
				}
			}
		}
		return $file;
	}

	/**
	 * Install a repository package after validating the archive.
	 *
	 * @param string $source_id Source key.
	 * @param string $repo Owner/repository.
	 * @param string $type Plugin or theme.
	 * @param string $slug Destination slug.
	 * @param string $tag Optional release tag.
	 * @return true|WP_Error
	 */
	public static function install( $source_id, $repo, $type, $slug, $tag = '' ) {
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) {
			return new WP_Error( 'wp_store_install_type', __( 'Unsupported resource type.', 'wp-store' ) );
		}
		$capability = 'plugin' === $type ? 'install_plugins' : 'install_themes';
		if ( ! current_user_can( $capability ) ) {
			return new WP_Error( 'wp_store_install_capability', __( 'You are not allowed to install this resource.', 'wp-store' ) );
		}
		$source = WP_Store_Sources::get( $source_id );
		if ( ! $source ) {
			return new WP_Error( 'wp_store_install_source', __( 'The selected GitHub source does not exist.', 'wp-store' ) );
		}
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return new WP_Error( 'wp_store_install_slug', __( 'The destination slug is invalid.', 'wp-store' ) );
		}

		// Resolve the exact repository and resource type against the validated
		// catalog. A forged form submission cannot install an arbitrary project.
		$repository = null;
		foreach ( WP_Store_Sources::all_repos( $type ) as $candidate ) {
			if ( isset( $candidate['source_id'], $candidate['full'], $candidate['repo'] )
				&& $candidate['source_id'] === $source_id
				&& 0 === strcasecmp( $repo, $candidate['full'] )
				&& sanitize_title( $candidate['repo'] ) === $slug
			) {
				$repository = $candidate;
				break;
			}
		}
		if ( ! is_array( $repository ) ) {
			return new WP_Error( 'wp_store_install_repository_invalid', __( 'This GitHub repository is not a validated WordPress plugin or theme in the selected source. Refresh the catalog and try again.', 'wp-store' ) );
		}
		$repository_plugin_file = 'plugin' === $type && ! empty( $repository['plugin_file'] ) ? $repository['plugin_file'] : '';
		if ( 'plugin' === $type && ( '' === $repository_plugin_file || 0 !== validate_file( $repository_plugin_file ) ) ) {
			return new WP_Error( 'wp_store_install_plugin_file', __( 'The validated repository plugin entry file is missing or invalid. Refresh the catalog and try again.', 'wp-store' ) );
		}
		$mapping = WP_Store_Sources::add_repo( $source_id, $repo, $type );
		if ( is_wp_error( $mapping ) ) {
			return $mapping;
		}
		$package = WP_Store_GitHub::package( $source, $repo, $tag );
		if ( is_wp_error( $package ) ) {
			return $package;
		}
		$temp_file = WP_Store_GitHub::download( $package, $source, $type, $slug, $repository_plugin_file );
		if ( is_wp_error( $temp_file ) ) {
			return $temp_file;
		}

		set_transient(
			'wps_pending',
			array(
				'source_id'              => $source_id,
				'repo_full_name'         => $repo,
				'type'                   => $type,
				'slug'                   => $slug,
				'version'                => $tag,
				'repository_plugin_file' => $repository_plugin_file,
			),
			15 * MINUTE_IN_SECONDS
		);

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = 'plugin' === $type ? new Plugin_Upgrader( $skin ) : new Theme_Upgrader( $skin );
		$result   = $upgrader->install(
			$temp_file,
			array(
				'overwrite_package'           => true,
				'clear_destination'           => false,
				'abort_if_destination_exists' => false,
			)
		);
		wp_delete_file( $temp_file );
		if ( is_wp_error( $result ) || ! $result ) {
			delete_transient( 'wps_pending' );
			return is_wp_error( $result ) ? $result : new WP_Error( 'wp_store_install_failed', __( 'WordPress could not install the package.', 'wp-store' ) );
		}
		return true;
	}

	/**
	 * Update an installed plugin or theme through the native upgrader.
	 *
	 * Offers come from the update transient, so GitHub and WordPress.org updates
	 * share one code path. A plugin that was active stays active.
	 *
	 * @param string $type       Plugin or theme.
	 * @param string $identifier Plugin basename or theme stylesheet.
	 * @return true|WP_Error
	 */
	public static function update( $type, $identifier ) {
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) || '' === $identifier || 0 !== validate_file( $identifier ) ) {
			return new WP_Error( 'wp_store_update_type', __( 'Unsupported resource type.', 'wp-store' ) );
		}
		$capability = 'plugin' === $type ? 'update_plugins' : 'update_themes';
		if ( ! current_user_can( $capability ) ) {
			return new WP_Error( 'wp_store_update_capability', __( 'You are not allowed to update this resource.', 'wp-store' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';

		$skin           = new Automatic_Upgrader_Skin();
		$was_active     = false;
		$network_active = false;
		if ( 'plugin' === $type ) {
			$was_active     = is_plugin_active( $identifier );
			$network_active = is_multisite() && is_plugin_active_for_network( $identifier );
			$upgrader       = new Plugin_Upgrader( $skin );
		} else {
			$upgrader = new Theme_Upgrader( $skin );
		}
		self::log( 'update_start', $type, $identifier, $was_active ? 'active' : 'inactive' );
		$result = $upgrader->upgrade( $identifier );

		// The core upgrader deactivates an active plugin before replacing its files and
		// never reactivates it for a non-interactive skin. Restore the state on every
		// outcome, including failed updates, so a plugin is not left switched off.
		$reactivation = true;
		if ( 'plugin' === $type && $was_active ) {
			$reactivation = self::restore_activation( $identifier, $network_active );
		}

		if ( is_wp_error( $result ) ) {
			self::log( 'update_failed', $type, $identifier, $result->get_error_code() );
			return $result;
		}
		if ( ! $result ) {
			$errors = $skin->get_errors();
			self::log( 'update_failed', $type, $identifier, 'upgrade_returned_false' );
			return is_wp_error( $errors ) && $errors->has_errors() ? $errors : new WP_Error( 'wp_store_update_failed', __( 'WordPress could not update the package.', 'wp-store' ) );
		}
		if ( is_wp_error( $reactivation ) ) {
			return $reactivation;
		}
		self::log( 'update_done', $type, $identifier, 'ok' );
		return true;
	}

	/**
	 * Put a plugin back into the active state it had before an update.
	 *
	 * Verifies that the plugin entry file is present and valid first, so a missing
	 * file is reported clearly instead of surfacing as a generic WordPress error.
	 *
	 * @param string $plugin_file    Plugin basename.
	 * @param bool   $network_active Whether it was network-activated.
	 * @return true|WP_Error
	 */
	private static function restore_activation( $plugin_file, $network_active ) {
		if ( is_plugin_active( $plugin_file ) ) {
			return true;
		}
		if ( function_exists( 'wp_clean_plugins_cache' ) ) {
			wp_clean_plugins_cache( false );
		}
		$valid = validate_plugin( $plugin_file );
		if ( is_wp_error( $valid ) ) {
			self::log( 'reactivate_missing', 'plugin', $plugin_file, $valid->get_error_code() );
			return new WP_Error(
				'wp_store_update_missing_files',
				__( 'The plugin files are missing or invalid after the update, so it could not be reactivated. Reinstall the plugin from its latest release.', 'wp-store' )
			);
		}
		$activated = activate_plugin( $plugin_file, '', $network_active, true );
		if ( is_wp_error( $activated ) ) {
			self::log( 'reactivate_failed', 'plugin', $plugin_file, $activated->get_error_code() );
			return $activated;
		}
		self::log( 'reactivated', 'plugin', $plugin_file, 'ok' );
		return true;
	}

	/**
	 * Record an update lifecycle event for diagnosing intermittent failures.
	 *
	 * Fires an action and, with WP_DEBUG_LOG enabled, writes to the debug log.
	 *
	 * @param string $event      Event name.
	 * @param string $type       Plugin or theme.
	 * @param string $identifier Plugin basename or theme stylesheet.
	 * @param string $detail     Short detail without secrets.
	 * @return void
	 */
	private static function log( $event, $type, $identifier, $detail ) {
		/**
		 * Fires for each step of a WP Store update.
		 *
		 * @param string $event      Event name.
		 * @param string $type       Plugin or theme.
		 * @param string $identifier Plugin basename or theme stylesheet.
		 * @param string $detail     Short detail.
		 */
		do_action( 'wp_store_update_event', $event, $type, $identifier, $detail );
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Opt-in diagnostics behind WP_DEBUG_LOG.
			error_log( sprintf( 'WP Store update: %s %s %s (%s)', $event, $type, $identifier, $detail ) );
		}
	}
}
