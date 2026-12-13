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
	 * Maximum compressed archive size.
	 *
	 * @var int
	 */
	const MAX_ARCHIVE_SIZE = 104857600;

	/**
	 * Validate archive paths, file types, root and WordPress package metadata.
	 *
	 * @param string $file ZIP file path.
	 * @param string $type Resource type.
	 * @param string $expected_slug Optional expected directory slug.
	 * @param string $expected_plugin_file Optional installed plugin entry file basename.
	 * @return string|WP_Error Root directory name or error.
	 */
	public static function validate( $file, $type = 'plugin', $expected_slug = '', $expected_plugin_file = '' ) {
		if ( ! class_exists( 'ZipArchive' ) || ! is_file( $file ) || ! is_readable( $file ) ) {
			return new WP_Error( 'wp_store_zip_unavailable', __( 'A readable ZIP archive and ZipArchive are required.', 'wp-store' ) );
		}
		$archive_size = filesize( $file );
		if ( false === $archive_size ) {
			return new WP_Error( 'wp_store_zip_unavailable', __( 'The downloaded ZIP archive could not be read.', 'wp-store' ) );
		}
		if ( $archive_size > self::MAX_ARCHIVE_SIZE ) {
			return new WP_Error( 'wp_store_zip_size', __( 'The compressed ZIP archive exceeds 100 MB.', 'wp-store' ) );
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
		$seen_paths    = array();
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
			if ( '' === $normalized || in_array( '..', $segments, true ) || in_array( '.', $segments, true ) || in_array( '', $segments, true ) || '' === $segments[0] || false !== strpos( $normalized, ':' ) ) {
				$error = new WP_Error( 'wp_store_zip_traversal', __( 'The ZIP archive contains a path traversal entry.', 'wp-store' ) );
				break;
			}
						$path_key = strtolower( $normalized );
			if ( isset( $seen_paths[ $path_key ] ) ) {
				$error = new WP_Error( 'wp_store_zip_duplicate', __( 'The ZIP archive contains duplicate or case-colliding paths.', 'wp-store' ) );
				break;
			}
			$is_directory = '/' === substr( $name, -1 );
			if ( ! $is_directory ) {
				foreach ( $seen_paths as $existing_path => $existing_type ) {
					if ( 0 === strpos( $existing_path, $path_key . '/' ) ) {
						$error = new WP_Error( 'wp_store_zip_file_directory_conflict', __( 'A ZIP file entry conflicts with a directory path.', 'wp-store' ) );
						break 2;
					}
				}
			}
			$seen_paths[ $path_key ] = $is_directory ? 'directory' : 'file';
			$roots[ $segments[0] ]   = true;
			$size                    = isset( $stat['size'] ) ? absint( $stat['size'] ) : 0;
			$expanded_size          += $size;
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
				$parent = '';
				foreach ( array_slice( $segments, 0, -1 ) as $segment ) {
					$parent = '' === $parent ? $segment : $parent . '/' . $segment;
					if ( isset( $seen_paths[ strtolower( $parent ) ] ) && 'file' === $seen_paths[ strtolower( $parent ) ] ) {
						$error = new WP_Error( 'wp_store_zip_file_directory_conflict', __( 'A ZIP file entry conflicts with a directory path.', 'wp-store' ) );
						break 2;
					}
				}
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

		foreach ( $files as $name => $index ) {
			if ( preg_match( '/\\.php$/i', $name ) ) {
				$php_source = $archive->getFromIndex( $index );
				if ( ! is_string( $php_source ) ) {
					$error = new WP_Error( 'wp_store_zip_php_read', __( 'A PHP file in the ZIP archive could not be read.', 'wp-store' ) );
					break;
				}
				try {
					token_get_all( $php_source, TOKEN_PARSE );
				} catch ( ParseError $parse_error ) {
					unset( $parse_error );
					$error = new WP_Error( 'wp_store_zip_php_syntax', __( 'The ZIP archive contains a PHP file with invalid syntax.', 'wp-store' ) );
					break;
				}
			}
		}
		if ( null !== $error ) {
			$archive->close();
			return $error;
		}

		$valid_metadata       = false;
		$theme_entry_point    = false;
		$expected_plugin_file = str_replace( '\\', '/', trim( (string) $expected_plugin_file, '/' ) );
		if ( '' !== $expected_plugin_file ) {
			$expected_parts = explode( '/', $expected_plugin_file );
			if ( count( $expected_parts ) > 1 && sanitize_title( $expected_parts[0] ) === $expected_slug ) {
				array_shift( $expected_parts );
			}
			if ( in_array( '..', $expected_parts, true ) || in_array( '.', $expected_parts, true ) || in_array( '', $expected_parts, true ) ) {
				$archive->close();
				return new WP_Error( 'wp_store_zip_plugin_path', __( 'The expected plugin entry file path is invalid.', 'wp-store' ) );
			}
			$expected_plugin_file = implode( '/', $expected_parts );
		}
		$expected_plugin_path = '' !== $expected_plugin_file ? $root . '/' . $expected_plugin_file : '';
		$manifest             = null;
		foreach ( $files as $name => $index ) {
			if ( 'theme' === $type && in_array( $name, array( $root . '/index.php', $root . '/templates/index.html' ), true ) ) {
				$theme_entry_point = true;
			}
			if ( 'plugin' === $type && 1 === substr_count( $name, '/' ) && preg_match( '/^[^\/]+\.php$/i', substr( $name, strlen( $root ) + 1 ) ) ) {
				$contents = $archive->getFromIndex( $index );
				$expected = '' === $expected_plugin_path || $expected_plugin_path === $name;
				if ( $expected && is_string( $contents ) && preg_match( '/^[\s\xEF\xBB\xBF]*<\?php[\s\S]{0,8192}?Plugin Name\s*:/mi', $contents ) ) {
					$valid_metadata = true;
				}
			}
			if ( 'theme' === $type && $root . '/style.css' === $name ) {
				$contents = $archive->getFromIndex( $index );
				if ( is_string( $contents ) && preg_match( '/^[\s\xEF\xBB\xBF]*\/\*[\s\S]{0,8192}?Theme Name\s*:\s*[^ \t\r\n*][\s\S]*?\*\/', $contents ) ) {
					$valid_metadata = true;
				}
			}
			if ( $root . '/wp-store.json' === $name ) {
				$contents = $archive->getFromIndex( $index );
				if ( ! is_string( $contents ) || strlen( $contents ) > 65536 ) {
					$error = new WP_Error( 'wp_store_zip_manifest_size', __( 'The package manifest is missing, unreadable or larger than 64 KB.', 'wp-store' ) );
					break;
				}
				$decoded = json_decode( $contents, true );
				if ( ! is_array( $decoded ) ) {
					$error = new WP_Error( 'wp_store_zip_manifest', __( 'The package manifest is not valid JSON.', 'wp-store' ) );
					break;
				}
				$manifest = $decoded;
			}
		}
		if ( 'theme' === $type && ! $theme_entry_point ) {
			$error = new WP_Error( 'wp_store_zip_theme_structure', __( 'The theme archive must contain index.php or templates/index.html at its root.', 'wp-store' ) );
		}
		$archive->close();

		if ( null !== $error ) {
			return $error;
		}
		if ( ! $valid_metadata ) {
			if ( 'plugin' === $type && '' !== $expected_plugin_file ) {
				return new WP_Error(
					'wp_store_zip_plugin_file',
					sprintf(
						/* translators: %s: installed plugin entry file. */
						__( 'The archive does not contain the installed plugin entry file (%s) with a valid Plugin Name header.', 'wp-store' ),
						$expected_plugin_file
					)
				);
			}
			return new WP_Error( 'wp_store_zip_metadata', __( 'The archive does not contain a valid plugin header or theme style.css.', 'wp-store' ) );
		}
		if ( is_array( $manifest ) ) {
			if ( ! isset( $manifest['type'], $manifest['slug'] ) || ! is_string( $manifest['type'] ) || ! is_string( $manifest['slug'] ) ) {
				return new WP_Error( 'wp_store_zip_manifest_fields', __( 'The package manifest must define string type and slug fields.', 'wp-store' ) );
			}
			if ( $type !== $manifest['type'] ) {
				return new WP_Error( 'wp_store_zip_manifest_type', __( 'The package manifest resource type does not match the selected type.', 'wp-store' ) );
			}
			if ( '' !== $expected_slug && sanitize_title( $manifest['slug'] ) !== $expected_slug ) {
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
		// An update must land in the directory the plugin is installed in. WP Store itself has
		// no manifest entry, so without this a differently named archive root would replace
		// the plugin with a new directory and leave the installed entry file missing.
		if ( isset( $extra['action'], $extra['type'] ) && 'update' === $extra['action'] && 'plugin' === $extra['type'] && ! empty( $extra['plugin'] ) ) {
			$installed_dir = dirname( (string) $extra['plugin'] );
			$self_file     = plugin_basename( dirname( __DIR__ ) . '/wp-store.php' );
			if ( '.' !== $installed_dir && ( $extra['plugin'] === $self_file || ( is_array( $pending ) && ! empty( $pending['slug'] ) ) ) ) {
				if ( ! preg_match( '/^[A-Za-z0-9._-]{1,120}$/', $installed_dir ) ) {
					return new WP_Error( 'wp_store_extract_slug', __( 'The target slug is invalid.', 'wp-store' ) );
				}
				$pending['slug']     = $installed_dir;
				$pending['verbatim'] = true;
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

		// A repository may publish the same plugin under a different PHP entry filename.
		// Validate the repository's discovered entry file, then restore the installed
		// basename before WordPress replaces the existing plugin directory.
		if ( isset( $pending['type'], $pending['repository_plugin_file'], $pending['plugin_file'] ) && 'plugin' === $pending['type'] && '' !== $pending['repository_plugin_file'] && '' !== $pending['plugin_file'] ) {
			$repository_entry = trim( (string) $pending['repository_plugin_file'], '/' );
			if ( 0 !== validate_file( $repository_entry ) ) {
				return new WP_Error( 'wp_store_extract_plugin_path', __( 'Ścieżka głównego pliku wtyczki w repozytorium jest nieprawidłowa.', 'wp-store' ) );
			}
			$repository_path = realpath( trailingslashit( $source_real ) . $repository_entry );
			$source_prefix   = trailingslashit( wp_normalize_path( $source_real ) );
			if ( ! $repository_path || 0 !== strpos( wp_normalize_path( $repository_path ), $source_prefix ) || ! is_file( $repository_path ) ) {
				return new WP_Error( 'wp_store_extract_plugin_file', __( 'W pobranej paczce brakuje wykrytego głównego pliku wtyczki z repozytorium.', 'wp-store' ) );
			}
			$installed_name = basename( (string) $pending['plugin_file'] );
			if ( ! preg_match( '/^[A-Za-z0-9._-]+[.]php$/i', $installed_name ) ) {
				return new WP_Error( 'wp_store_extract_plugin_name', __( 'Nazwa głównego pliku zainstalowanej wtyczki jest nieprawidłowa.', 'wp-store' ) );
			}
			$installed_path = trailingslashit( $source_real ) . $installed_name;
			if ( wp_normalize_path( $repository_path ) !== wp_normalize_path( $installed_path ) ) {
				if ( file_exists( $installed_path ) ) {
					return new WP_Error( 'wp_store_extract_plugin_collision', __( 'Pobrana paczka zawiera już plik o nazwie głównego pliku zainstalowanej wtyczki.', 'wp-store' ) );
				}
				require_once ABSPATH . 'wp-admin/includes/file.php';
				if ( ! WP_Filesystem() ) {
					return new WP_Error( 'wp_store_extract_filesystem', __( 'Nie udało się uruchomić systemu plików WordPressa.', 'wp-store' ) );
				}
				global $wp_filesystem;
				if ( ! $wp_filesystem || ! $wp_filesystem->move( $repository_path, $installed_path, false ) ) {
					return new WP_Error( 'wp_store_extract_plugin_rename', __( 'Nie udało się przywrócić nazwy głównego pliku zainstalowanej wtyczki.', 'wp-store' ) );
				}
			}
		}
		$slug   = ! empty( $pending['verbatim'] ) ? (string) $pending['slug'] : sanitize_title( $pending['slug'] );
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
