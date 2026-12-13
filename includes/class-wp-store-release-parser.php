<?php
/**
 * Pure helpers for release discovery.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parses GitHub redirects, rate-limit headers and release assets without any I/O.
 */
final class WP_Store_Release_Parser {
	/**
	 * Normalize a version or Git tag for comparisons.
	 *
	 * GitHub tags commonly use a leading "v", while WordPress plugin headers
	 * normally do not. Remove only that prefix; keep pre-release/build data.
	 *
	 * @param string $version Version or tag.
	 * @return string
	 */
	public static function normalize_version( $version ) {
		$version = trim( (string) $version );
		return (string) preg_replace( '/^[vV](?=\d)/', '', $version );
	}

	/**
	 * Strict SemVer tag test (an optional leading "v" is allowed).
	 *
	 * @param string $name Tag name.
	 * @return bool
	 */
	public static function is_semver_tag( $name ) {
		return 1 === preg_match( '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/', self::normalize_version( $name ) );
	}

	/**
	 * Determine whether a candidate stable tag is older than a known stable tag.
	 *
	 * Non-SemVer labels are not ordered here; callers retain their existing
	 * fallback behavior for branch names and non-versioned tags.
	 *
	 * @param string $candidate Candidate tag.
	 * @param string $current   Previously known tag.
	 * @return bool
	 */
	public static function is_older_stable_tag( $candidate, $current ) {
		return self::is_semver_tag( $candidate )
			&& self::is_semver_tag( $current )
			&& version_compare( self::normalize_version( $candidate ), self::normalize_version( $current ), '<' );
	}

	/**
	 * Pick the highest strict SemVer tag.
	 *
	 * @param array $names Tag names.
	 * @return string Empty string when no tag qualifies.
	 */
	public static function latest_semver_tag( $names ) {
		$latest = '';
		foreach ( (array) $names as $name ) {
			$name = (string) $name;
			if ( ! self::is_semver_tag( $name ) ) {
				continue;
			}
			if ( '' === $latest || version_compare( self::normalize_version( $name ), self::normalize_version( $latest ), '>' ) ) {
				$latest = $name;
			}
		}
		return $latest;
	}

	/**
	 * Extract the release tag from a "releases/latest" redirect location.
	 *
	 * @param string $location  Location header (absolute or relative).
	 * @param string $full_name Optional owner/repository the tag must belong to.
	 * @return string Tag, or an empty string when the location is not a release page.
	 */
	public static function tag_from_location( $location, $full_name = '' ) {
		$path = self::path_of( $location );
		if ( ! preg_match( '#^/([^/]+)/([^/]+)/releases/tag/([^/?\#]+)$#', $path, $match ) ) {
			return '';
		}
		if ( '' !== $full_name && strtolower( $match[1] . '/' . $match[2] ) !== strtolower( $full_name ) ) {
			return '';
		}
		return rawurldecode( $match[3] );
	}

	/**
	 * Decide whether a redirect says the repository has no releases at all.
	 *
	 * @param string $location Location header.
	 * @return bool
	 */
	public static function location_is_release_list( $location ) {
		$path = self::path_of( $location );
		return 1 === preg_match( '#^/[^/]+/[^/]+/releases/?$#', $path );
	}

	/**
	 * Normalize rate-limit headers.
	 *
	 * @param array $headers Lower-case header map.
	 * @return array|null limit, remaining, reset; null when GitHub sent none.
	 */
	public static function rate_limit( $headers ) {
		if ( ! isset( $headers['x-ratelimit-remaining'] ) || '' === (string) $headers['x-ratelimit-remaining'] ) {
			return null;
		}
		return array(
			'limit'     => isset( $headers['x-ratelimit-limit'] ) ? absint( $headers['x-ratelimit-limit'] ) : 0,
			'remaining' => absint( $headers['x-ratelimit-remaining'] ),
			'reset'     => isset( $headers['x-ratelimit-reset'] ) ? absint( $headers['x-ratelimit-reset'] ) : 0,
		);
	}

	/**
	 * Work out how long GitHub asked us to stay away after a 403/429.
	 *
	 * @param int   $status  HTTP status.
	 * @param array $headers Lower-case header map.
	 * @param int   $now     Current timestamp.
	 * @return int Timestamp until which requests must pause; 0 when the response was not a rate limit.
	 */
	public static function cooldown_until( $status, $headers, $now ) {
		if ( 403 !== $status && 429 !== $status ) {
			return 0;
		}
		$remaining = isset( $headers['x-ratelimit-remaining'] ) ? (string) $headers['x-ratelimit-remaining'] : '';
		$reset     = isset( $headers['x-ratelimit-reset'] ) ? absint( $headers['x-ratelimit-reset'] ) : 0;
		$retry     = isset( $headers['retry-after'] ) ? absint( $headers['retry-after'] ) : 0;
		if ( '0' !== $remaining && 429 !== $status && $retry <= 0 ) {
			return 0;
		}
		if ( $retry > 0 ) {
			return $now + $retry;
		}
		return $reset > $now ? $reset : $now + 3600;
	}

	/**
	 * Pause before the last few requests of a window are spent.
	 *
	 * @param array|null $limit   Result of rate_limit().
	 * @param int        $now     Current timestamp.
	 * @param int        $reserve Requests to keep in hand for user-initiated actions.
	 * @return int Timestamp to pause until, or 0.
	 */
	public static function proactive_pause( $limit, $now, $reserve = 5 ) {
		if ( ! is_array( $limit ) || $limit['limit'] <= 0 || $limit['remaining'] > $reserve ) {
			return 0;
		}
		return $limit['reset'] > $now ? $limit['reset'] : 0;
	}

	/**
	 * Choose the installable ZIP among release assets.
	 *
	 * @param array  $assets  Release assets.
	 * @param string $slug    Resource slug.
	 * @param string $version Version without a leading "v".
	 * @param string $prefix  Required download URL prefix.
	 * @return string Download URL or an empty string.
	 */
	public static function pick_package_asset( $assets, $slug, $version, $prefix ) {
		$zips = array();
		foreach ( (array) $assets as $asset ) {
			if ( ! is_array( $asset ) || empty( $asset['name'] ) || empty( $asset['browser_download_url'] ) ) {
				continue;
			}
			$url = (string) $asset['browser_download_url'];
			if ( '.zip' !== strtolower( substr( (string) $asset['name'], -4 ) ) || 0 !== strpos( $url, $prefix ) ) {
				continue;
			}
			if ( isset( $asset['state'] ) && 'uploaded' !== $asset['state'] ) {
				continue;
			}
			if ( isset( $asset['size'] ) && absint( $asset['size'] ) < 1 ) {
				continue;
			}
			$zips[ strtolower( (string) $asset['name'] ) ] = $url;
		}
		foreach ( array( $slug . '-' . $version . '.zip', $slug . '.zip' ) as $wanted ) {
			if ( isset( $zips[ strtolower( $wanted ) ] ) ) {
				return $zips[ strtolower( $wanted ) ];
			}
		}
		return 1 === count( $zips ) ? (string) reset( $zips ) : '';
	}

	/**
	 * Whether release metadata is complete enough to create an update offer.
	 *
	 * @param array    $release Normalized release record.
	 * @param int|null $now Current timestamp for deterministic tests.
	 * @param int      $asset_grace Seconds to wait for a just-published ZIP asset.
	 * @return bool
	 */
	public static function release_is_ready( $release, $now = null, $asset_grace = 120 ) {
		if ( ! is_array( $release ) || empty( $release['tag_name'] ) || empty( $release['assets_loaded'] ) ) {
			return false;
		}
		if ( ! empty( $release['private'] ) || ( isset( $release['visibility'] ) && 'private' === $release['visibility'] ) || 'tags' === ( isset( $release['via'] ) ? $release['via'] : '' ) ) {
			return true;
		}
		$assets    = isset( $release['assets'] ) && is_array( $release['assets'] ) ? $release['assets'] : array();
		$zip_found = false;
		foreach ( $assets as $asset ) {
			if ( ! is_array( $asset ) || empty( $asset['name'] ) || '.zip' !== strtolower( substr( (string) $asset['name'], -4 ) ) ) {
				continue;
			}
			$zip_found = true;
			$uploaded  = ! isset( $asset['state'] ) || 'uploaded' === $asset['state'];
			$has_size  = ! isset( $asset['size'] ) || absint( $asset['size'] ) > 0;
			if ( ! $uploaded || ! $has_size ) {
				return false;
			}
		}
		if ( $zip_found ) {
			return true;
		}
		// GitHub can expose the release/tag before its build ZIP is attached.
		// Avoid publishing a source-archive fallback during this short propagation window.
		if ( empty( $release['published_at'] ) ) {
			return false;
		}
		$published = strtotime( $release['published_at'] );
		$now       = null === $now ? time() : (int) $now;
		return false !== $published && $now - $published >= max( 0, (int) $asset_grace );
	}

	/**
	 * Determine whether incomplete release details should be refreshed.
	 *
	 * @param array    $release  Cached release record.
	 * @param int|null $now      Current timestamp for deterministic tests.
	 * @param int      $cooldown Minimum seconds between detail requests.
	 * @return bool
	 */
	public static function should_refresh_release_details( $release, $now = null, $cooldown = 30 ) {
		$now = null === $now ? time() : (int) $now;
		if ( self::release_is_ready( $release, $now ) ) {
			return false;
		}
		$last_attempt = isset( $release['details_attempt_at'] ) ? (int) $release['details_attempt_at'] : 0;
		return $now - $last_attempt > max( 0, (int) $cooldown );
	}

	/**
	 * Check that a cached release is ready and matches the exact requested tag.
	 *
	 * @param array  $release Cached release record.
	 * @param string $tag     Tag selected during update discovery.
	 * @return bool
	 */
	public static function release_reference_is_ready( $release, $tag ) {
		return is_array( $release )
			&& isset( $release['tag_name'] )
			&& hash_equals( (string) $release['tag_name'], (string) $tag )
			&& self::release_is_ready( $release );
	}

	/**
	 * HTTP statuses that may be transient while GitHub publishes a release package.
	 *
	 * @param int $status HTTP response status.
	 * @return bool
	 */
	public static function retryable_download_status( $status ) {
		return in_array( (int) $status, array( 404, 408, 425, 500, 502, 503, 504 ), true );
	}

	/**
	 * Extract the immutable tag from a supported GitHub package URL.
	 *
	 * @param string $url        Package URL.
	 * @param string $full_name  Expected owner/repository.
	 * @return string
	 */
	public static function tag_from_package_url( $url, $full_name ) {
		$parts = explode( '/', trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) );
		$repo  = '';
		if ( isset( $parts[0] ) && 'repos' === $parts[0] && isset( $parts[1], $parts[2] ) ) {
			$repo = rawurldecode( $parts[1] ) . '/' . rawurldecode( $parts[2] );
			if ( isset( $parts[3], $parts[4] ) && 'zipball' === $parts[3] ) {
				$tag = rawurldecode( $parts[4] );
				return 0 === strcasecmp( $repo, $full_name ) ? $tag : '';
			}
		} elseif ( isset( $parts[0], $parts[1] ) ) {
			$repo = rawurldecode( $parts[0] ) . '/' . rawurldecode( $parts[1] );
			if ( isset( $parts[2], $parts[3], $parts[4], $parts[5] ) && 'archive' === $parts[2] && 'refs' === $parts[3] && 'tags' === $parts[4] ) {
				$tag = rawurldecode( $parts[5] );
				$tag = preg_replace( '/\\.zip$/i', '', $tag );
				return 0 === strcasecmp( $repo, $full_name ) ? $tag : '';
			}
			if ( isset( $parts[2], $parts[3], $parts[4], $parts[5] ) && 'releases' === $parts[2] && 'download' === $parts[3] ) {
				$tag = rawurldecode( $parts[4] );
				return 0 === strcasecmp( $repo, $full_name ) ? $tag : '';
			}
		}
		return '';
	}

	/**
	 * Public source-archive URL; it is served by github.com and is not part of the REST API quota.
	 *
	 * @param string $full_name Owner/repository.
	 * @param string $tag       Tag or HEAD.
	 * @return string
	 */
	public static function archive_url( $full_name, $tag ) {
		$parts = explode( '/', trim( (string) $full_name, '/' ) );
		$base  = 'https://github.com/' . rawurlencode( $parts[0] ) . '/' . rawurlencode( isset( $parts[1] ) ? $parts[1] : '' );
		if ( '' === $tag || 'HEAD' === $tag ) {
			return $base . '/archive/HEAD.zip';
		}
		return $base . '/archive/refs/tags/' . rawurlencode( $tag ) . '.zip';
	}

	/**
	 * Return the path component of a URL or a bare path.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	private static function path_of( $url ) {
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );
		return is_string( $path ) ? $path : '';
	}
}
