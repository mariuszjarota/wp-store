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
	 * Download private GitHub update packages using the stored source token.
	 *
	 * @param bool|WP_Error $reply Existing pre-download result.
	 * @param string        $package Package URL.
	 * @param WP_Upgrader   $upgrader Upgrader instance.
	 * @param array         $hook_extra Upgrade metadata.
	 * @return bool|WP_Error
	 */
	public static function pre_download( $reply, $package, $upgrader, $hook_extra ) {
		unset( $upgrader, $hook_extra );
		if ( false !== $reply || ! is_string( $package ) || 0 !== strpos( $package, 'https://api.github.com/repos/' ) ) {
			return $reply;
		}
		$path  = wp_parse_url( $package, PHP_URL_PATH );
		$parts = explode( '/', trim( (string) $path, '/' ) );
		if ( count( $parts ) < 5 || 'repos' !== $parts[0] ) {
			return new WP_Error( 'wp_store_private_package', __( 'Invalid private GitHub package URL.', 'wp-store' ) );
		}
		$owner = rawurldecode( $parts[1] );
		$id    = 'github-' . strtolower( $owner );
		$source = WP_Store_Sources::get( $id );
		if ( ! $source ) {
			return new WP_Error( 'wp_store_private_source', __( 'No configured GitHub source matches this package.', 'wp-store' ) );
		}
		return WP_Store_GitHub::download( $package, $source );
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
		$valid = WP_Store_Zip::validate( $temp_file, $type );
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
				'slug'            => $slug,
				'version'         => $tag,
			),
			15 * MINUTE_IN_SECONDS
		);

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = 'plugin' === $type ? new Plugin_Upgrader( $skin ) : new Theme_Upgrader( $skin );
		$result   = $upgrader->install(
			$temp_file,
			array(
				'overwrite_package'       => true,
				'clear_destination'       => false,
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
}
