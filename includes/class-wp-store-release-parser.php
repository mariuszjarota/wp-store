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
	 * Strict SemVer tag test (an optional leading "v" is allowed).
	 *
	 * @param string $name Tag name.
	 * @return bool
	 */
	public static function is_semver_tag( $name ) {
		return 1 === preg_match( '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/', ltrim( (string) $name, 'vV' ) );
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
			if ( '' === $latest || version_compare( ltrim( $name, 'vV' ), ltrim( $latest, 'vV' ), '>' ) ) {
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
	 * @param array $release Normalized release record.
	 * @return bool
	 */
	public static function release_is_ready( $release ) {
		return is_array( $release )
			&& ! empty( $release['tag_name'] )
			&& ! empty( $release['assets_loaded'] );
	}

	/**
	 * HTTP statuses that may be transient while GitHub publishes a release package.
	 *
	 * @param int $status HTTP response status.
	 * @return bool
	 */
	public static function retryable_download_status( $status ) {
		return in_array( (int) $status, array( 404, 408, 425, 429, 500, 502, 503, 504 ), true );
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
