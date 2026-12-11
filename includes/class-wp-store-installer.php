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
		$source = WP_Store_Sources::get( $mapping['source_id'] );
		if ( ! $source ) {
			return new WP_Error( 'wp_store_update_source', __( 'The GitHub update source is no longer configured.', 'wp-store' ) );
		}
		$file = WP_Store_GitHub::download( $package, $source );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$valid = WP_Store_Zip::validate( $file, $type, $mapping['slug'] );
		if ( is_wp_error( $valid ) ) {
			wp_delete_file( $file );
			return $valid;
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
		$mapping = WP_Store_Sources::add_repo( $source_id, $repo, $type );
		if ( is_wp_error( $mapping ) ) {
			return $mapping;
		}
		$package = WP_Store_GitHub::package( $source, $repo, $tag );
		if ( is_wp_error( $package ) ) {
			return $package;
		}
		$temp_file = WP_Store_GitHub::download( $package, $source );
		if ( is_wp_error( $temp_file ) ) {
			return $temp_file;
		}
		$valid = WP_Store_Zip::validate( $temp_file, $type, $slug );
		if ( is_wp_error( $valid ) ) {
			wp_delete_file( $temp_file );
			return $valid;
		}

		set_transient(
			'wps_pending',
			array(
				'source_id'      => $source_id,
				'repo_full_name' => $repo,
				'type'           => $type,
				'slug'           => $slug,
				'version'        => $tag,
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

		$skin = new Automatic_Upgrader_Skin();
		if ( 'plugin' === $type ) {
			$was_active = is_plugin_active( $identifier );
			$upgrader   = new Plugin_Upgrader( $skin );
		} else {
			$was_active = false;
			$upgrader   = new Theme_Upgrader( $skin );
		}
		$result = $upgrader->upgrade( $identifier );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! $result ) {
			$errors = $skin->get_errors();
			return is_wp_error( $errors ) && $errors->has_errors() ? $errors : new WP_Error( 'wp_store_update_failed', __( 'WordPress could not update the package.', 'wp-store' ) );
		}
		if ( 'plugin' === $type && $was_active && ! is_plugin_active( $identifier ) ) {
			$activated = activate_plugin( $identifier, '', false, true );
			if ( is_wp_error( $activated ) ) {
				return $activated;
			}
		}
		return true;
	}
}
