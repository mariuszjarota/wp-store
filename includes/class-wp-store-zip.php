<?php
/**
 * ZIP package validation and safe extraction normalization.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Validates untrusted WordPress plugin/theme archives before installation.
 */
final class WP_Store_Zip {
	/**
	 * Maximum archive entry count.
	 *
	 * @var int
	 */
	const MAX_ENTRIES = 10000;

	/**
	 * Maximum expanded archive size.
	 *
	 * @var int
	 */
	const MAX_EXPANDED_SIZE = 104857600;

	/**
	 * Validate archive paths, file types, root and WordPress package metadata.
	 *
	 * @param string $file ZIP file path.
	 * @param string $type Resource type.
	 * @param string $expected_slug Optional expected directory slug.
	 * @return string|WP_Error Root directory name or error.
	 */
	public static function validate( $file, $type = 'plugin', $expected_slug = '' ) {
		if ( ! class_exists( 'ZipArchive' ) || ! is_file( $file ) || ! is_readable( $file ) ) {
			return new WP_Error( 'wp_store_zip_unavailable', __( 'A readable ZIP archive and ZipArchive are required.', 'wp-store' ) );
		}
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) {
			return new WP_Error( 'wp_store_zip_type', __( 'Unsupported package type.', 'wp-store' ) );
		}

		$archive = new ZipArchive();
		if ( true !== $archive->open( $file, ZipArchive::CHECKCONS ) ) {
			return new WP_Error( 'wp_store_zip_invalid', __( 'The ZIP archive is invalid or corrupt.', 'wp-store' ) );
		}

		$roots         = array();
		$expanded_size = 0;
		$files         = array();
		$error         = null;

		// ZipArchive exposes this legacy camelCase property by PHP API design.
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$entry_count = $archive->numFiles;
		if ( $entry_count < 1 || $entry_count > self::MAX_ENTRIES ) {
			$archive->close();
			return new WP_Error( 'wp_store_zip_entries', __( 'The ZIP archive contains an invalid number of entries.', 'wp-store' ) );
		}

		for ( $index = 0; $index < $entry_count; $index++ ) {
			$stat = $archive->statIndex( $index );
			if ( ! is_array( $stat ) || empty( $stat['name'] ) ) {
				$error = new WP_Error( 'wp_store_zip_entry', __( 'The ZIP archive contains an invalid entry.', 'wp-store' ) );
				break;
			}
			$name = (string) $stat['name'];
			if ( false !== strpos( $name, "\0" ) || false !== strpos( $name, '\\' ) || '/' === $name[0] || preg_match( '/^[A-Za-z]:/', $name ) ) {
				$error = new WP_Error( 'wp_store_zip_path', __( 'The ZIP archive contains an absolute or invalid path.', 'wp-store' ) );
				break;
			}
			$normalized = rtrim( $name, '/' );
			$segments   = explode( '/', $normalized );
			if ( '' === $normalized || in_array( '..', $segments, true ) || in_array( '.', $segments, true ) || '' === $segments[0] ) {
				$error = new WP_Error( 'wp_store_zip_traversal', __( 'The ZIP archive contains a path traversal entry.', 'wp-store' ) );
				break;
			}
			$roots[ $segments[0] ] = true;
			$size                  = isset( $stat['size'] ) ? absint( $stat['size'] ) : 0;
			$expanded_size        += $size;
			if ( $expanded_size > self::MAX_EXPANDED_SIZE ) {
				$error = new WP_Error( 'wp_store_zip_size', __( 'The expanded ZIP archive exceeds 100 MB.', 'wp-store' ) );
				break;
			}

			$opsys      = 0;
			$attributes = 0;
			if ( $archive->getExternalAttributesIndex( $index, $opsys, $attributes ) && 3 === $opsys ) {
				$file_type = ( $attributes >> 16 ) & 0170000;
				if ( ! in_array( $file_type, array( 0, 0100000, 0040000 ), true ) ) {
					$error = new WP_Error( 'wp_store_zip_link', __( 'The ZIP archive contains a symbolic link or special file.', 'wp-store' ) );
					break;
				}
			}
			if ( substr( $name, -1 ) !== '/' ) {
				$files[ $normalized ] = $index;
			}
		}

		if ( null === $error && 1 !== count( $roots ) ) {
			$error = new WP_Error( 'wp_store_zip_root', __( 'The ZIP archive must contain exactly one top-level directory.', 'wp-store' ) );
		}
		if ( null !== $error ) {
			$archive->close();
			return $error;
		}

		$root = (string) key( $roots );
		if ( ! preg_match( '/^[A-Za-z0-9._-]{1,120}$/', $root ) ) {
			$archive->close();
			return new WP_Error( 'wp_store_zip_root_name', __( 'The ZIP root directory name is invalid.', 'wp-store' ) );
		}
		$expected_slug = sanitize_title( $expected_slug );
		if ( '' !== $expected_slug && sanitize_title( $root ) !== $expected_slug && 'wp-store' !== $root ) {
			$archive->close();
			return new WP_Error( 'wp_store_zip_slug', __( 'The ZIP root does not match the selected resource slug.', 'wp-store' ) );
		}

		$valid_metadata = false;
		$manifest       = null;
		foreach ( $files as $name => $index ) {
			if ( 'plugin' === $type && 1 === substr_count( $name, '/' ) && preg_match( '/^[^\/]+\.php$/i', substr( $name, strlen( $root ) + 1 ) ) ) {
				$contents = $archive->getFromIndex( $index );
				if ( is_string( $contents ) && preg_match( '/^[\s\xEF\xBB\xBF]*<\?php[\s\S]{0,8192}?Plugin Name\s*:/mi', $contents ) ) {
					$valid_metadata = true;
				}
			}
			if ( 'theme' === $type && $root . '/style.css' === $name ) {
				$contents = $archive->getFromIndex( $index );
				if ( is_string( $contents ) && preg_match( '/^[\s\xEF\xBB\xBF]*\/\*[\s\S]{0,8192}?Theme Name\s*:/mi', $contents ) ) {
					$valid_metadata = true;
				}
			}
			if ( $root . '/wp-store.json' === $name ) {
				$contents = $archive->getFromIndex( $index );
				$decoded  = is_string( $contents ) ? json_decode( $contents, true ) : null;
				if ( ! is_array( $decoded ) ) {
					$error = new WP_Error( 'wp_store_zip_manifest', __( 'The package manifest is not valid JSON.', 'wp-store' ) );
					break;
				}
				$manifest = $decoded;
			}
		}
		$archive->close();

		if ( null !== $error ) {
			return $error;
		}
		if ( ! $valid_metadata ) {
			return new WP_Error( 'wp_store_zip_metadata', __( 'The archive does not contain a valid plugin header or theme style.css.', 'wp-store' ) );
		}
		if ( is_array( $manifest ) ) {
			if ( isset( $manifest['type'] ) && $type !== $manifest['type'] ) {
				return new WP_Error( 'wp_store_zip_manifest_type', __( 'The package manifest resource type does not match the selected type.', 'wp-store' ) );
			}
			if ( '' !== $expected_slug && ! empty( $manifest['slug'] ) && sanitize_title( $manifest['slug'] ) !== $expected_slug ) {
				return new WP_Error( 'wp_store_zip_manifest_slug', __( 'The package manifest slug does not match the selected slug.', 'wp-store' ) );
			}
		}
		return $root;
	}

	/**
	 * Normalize extracted GitHub directory to the mapped WordPress slug.
	 *
	 * @param string|WP_Error $source Extracted source directory.
	 * @param string          $remote Remote package directory.
	 * @param WP_Upgrader     $upgrader Upgrader instance.
	 * @param array           $extra Upgrade metadata.
	 * @return string|WP_Error
	 */
	public static function normalize( $source, $remote, $upgrader, $extra ) {
		unset( $upgrader );
		if ( is_wp_error( $source ) || ! is_string( $source ) || ! is_dir( $source ) ) {
			return $source;
		}
		$pending = get_transient( 'wps_pending' );
		if ( ! is_array( $pending ) && isset( $extra['action'], $extra['type'] ) && 'update' === $extra['action'] ) {
			if ( 'plugin' === $extra['type'] && ! empty( $extra['plugin'] ) ) {
				$pending = WP_Store_Manifest::by_file( $extra['plugin'] );
			} elseif ( 'theme' === $extra['type'] && ! empty( $extra['theme'] ) ) {
				foreach ( WP_Store_Manifest::all() as $item ) {
					if ( 'theme' === $item['type'] && $extra['theme'] === $item['stylesheet'] ) {
						$pending = $item;
						break;
					}
				}
			}
		}
		if ( ! is_array( $pending ) || empty( $pending['slug'] ) ) {
			return $source;
		}
		$source_real = realpath( $source );
		$remote_real = realpath( $remote );
		if ( ! $source_real || ! $remote_real || 0 !== strpos( wp_normalize_path( $source_real ), trailingslashit( wp_normalize_path( $remote_real ) ) ) ) {
			return new WP_Error( 'wp_store_extract_path', __( 'The extracted package path is outside the expected temporary directory.', 'wp-store' ) );
		}
		$slug   = sanitize_title( $pending['slug'] );
		$target = trailingslashit( dirname( $source_real ) ) . $slug;
		if ( '' === $slug ) {
			return new WP_Error( 'wp_store_extract_slug', __( 'The target slug is invalid.', 'wp-store' ) );
		}
		if ( wp_normalize_path( $source_real ) !== wp_normalize_path( $target ) ) {
			if ( file_exists( $target ) ) {
				return new WP_Error( 'wp_store_extract_rename', __( 'The extracted directory could not be normalized safely.', 'wp-store' ) );
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( ! WP_Filesystem() ) {
				return new WP_Error( 'wp_store_extract_filesystem', __( 'The WordPress filesystem could not be initialized.', 'wp-store' ) );
			}
			global $wp_filesystem;
			if ( ! $wp_filesystem || ! $wp_filesystem->move( $source_real, $target, false ) ) {
				return new WP_Error( 'wp_store_extract_rename', __( 'The extracted directory could not be normalized safely.', 'wp-store' ) );
			}
		}
		return trailingslashit( $target );
	}
}
