<?php
/**
 * GitHub API and archive transport.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Performs authenticated GitHub API requests and package downloads.
 */
final class WP_Store_GitHub {
	/**
	 * Build headers with validated optional credentials.
	 *
	 * @param array $source GitHub source.
	 * @return array|WP_Error
	 */
	private static function headers( $source ) {
		$headers = array(
			'Accept'               => 'application/vnd.github+json',
			'User-Agent'           => 'WP-Store/' . WP_STORE_VERSION,
			'X-GitHub-Api-Version' => '2022-11-28',
		);
		if ( ! empty( $source['token'] ) ) {
			$token = WP_Store_Sources::token( $source );
			if ( is_wp_error( $token ) || ! is_string( $token ) || '' === $token ) {
				return new WP_Error( 'wp_store_token_decrypt', __( 'The GitHub token cannot be decrypted. Check WP_STORE_ENCRYPTION_KEY.', 'wp-store' ) );
			}
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		return $headers;
	}

	/**
	 * Send a bounded GitHub API GET request.
	 *
	 * @param string $url API URL.
	 * @param array  $source Source credentials.
	 * @return array|WP_Error
	 */
	public static function get( $url, $source ) {
		$headers = self::headers( $source );
		if ( is_wp_error( $headers ) ) {
			return $headers;
		}
		if ( 0 !== strpos( $url, 'https://api.github.com/' ) ) {
			return new WP_Error( 'wp_store_github_url', __( 'Only GitHub API URLs are allowed.', 'wp-store' ) );
		}

		// Stop sending requests while GitHub has explicitly rate-limited this source.
		$source_id     = isset( $source['id'] ) ? sanitize_key( $source['id'] ) : sanitize_key( $source['owner'] ?? 'default' );
		$blocked_until = get_transient( 'wps_github_limit_' . md5( $source_id ) );
		if ( is_numeric( $blocked_until ) && (int) $blocked_until > time() ) {
			return new WP_Error(
				'wp_store_github_rate_limit',
				sprintf(
					/* translators: %s: time when GitHub API access is expected to resume. */
					__( 'GitHub temporarily limited API requests for this source. Cached catalog data will be used; retry after %s.', 'wp-store' ),
					wp_date( get_option( 'time_format' ), (int) $blocked_until )
				)
			);
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 2,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => 5242880,
				'headers'             => $headers,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$status = wp_remote_retrieve_response_code( $response );
		if ( 304 === $status ) {
			return new WP_Error( 'wp_store_github_not_modified', __( 'GitHub returned an unexpected not-modified response.', 'wp-store' ) );
		}
		if ( 403 === $status || 429 === $status ) {
			$remaining = (string) wp_remote_retrieve_header( $response, 'x-ratelimit-remaining' );
			$reset     = absint( wp_remote_retrieve_header( $response, 'x-ratelimit-reset' ) );
			$retry     = absint( wp_remote_retrieve_header( $response, 'retry-after' ) );
			$until     = $retry > 0 ? time() + $retry : ( $reset > time() ? $reset : time() + HOUR_IN_SECONDS );
			if ( '0' === $remaining || 429 === $status || $reset > time() || $retry > 0 ) {
				set_transient( 'wps_github_limit_' . md5( $source_id ), $until, max( 60, $until - time() ) );
			}
			return new WP_Error(
				'wp_store_github_rate_limit',
				sprintf(
					/* translators: %s: time when GitHub API access is expected to resume. */
					__( 'GitHub API rate limit exceeded. Cached data will be used; retry after %s.', 'wp-store' ),
					wp_date( get_option( 'time_format' ), $until )
				)
			);
		}
		if ( 401 === $status ) {
			return new WP_Error( 'wp_store_github_auth', __( 'GitHub rejected the configured token.', 'wp-store' ) );
		}
		if ( 404 === $status ) {
			return new WP_Error( 'wp_store_github_not_found', __( 'GitHub repository or release was not found or is not accessible.', 'wp-store' ) );
		}
		if ( 200 !== $status ) {
			return new WP_Error(
				'wp_store_github_http',
				sprintf(
					/* translators: %d: HTTP response status code. */
					__( 'GitHub returned HTTP status %d.', 'wp-store' ),
					$status
				)
			);
		}
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $decoded ) ? $decoded : new WP_Error( 'wp_store_github_json', __( 'GitHub returned invalid JSON.', 'wp-store' ) );
	}

	/**
	 * Fetch latest release metadata for a repository owned by this source.
	 *
	 * @param array  $source Source credentials.
	 * @param string $full_name Owner/repository.
	 * @return array|WP_Error
	 */
	public static function release( $source, $full_name ) {
		$parts = explode( '/', trim( $full_name, '/' ) );
		if ( 2 !== count( $parts ) || strtolower( $parts[0] ) !== strtolower( $source['owner'] ) ) {
			return new WP_Error( 'wp_store_github_repo', __( 'The repository does not belong to the selected GitHub source.', 'wp-store' ) );
		}
		$url       = sprintf(
			'https://api.github.com/repos/%s/%s/releases/latest',
			rawurlencode( $parts[0] ),
			rawurlencode( $parts[1] )
		);
		$cache_key = 'wps_release_' . md5( strtolower( $full_name ) );
		$stale_key = $cache_key . '_stale';
		$stale     = get_transient( $stale_key );
		$release   = get_transient( $cache_key );
		if ( false !== $release ) {
			return $release;
		}
		$release = self::get( $url, $source );
		if ( is_wp_error( $release ) && 'wp_store_github_not_found' === $release->get_error_code() ) {
			// Many plugin repositories publish version tags without creating GitHub Releases.
			// The catalog already recognizes tags; update delivery must support them too.
			$tags = self::get(
				sprintf(
					'https://api.github.com/repos/%s/%s/tags?per_page=100',
					rawurlencode( $parts[0] ),
					rawurlencode( $parts[1] )
				),
				$source
			);
			if ( ! is_wp_error( $tags ) && is_array( $tags ) ) {
				$latest = '';
				foreach ( $tags as $tag ) {
					$name    = isset( $tag['name'] ) ? (string) $tag['name'] : '';
					$version = ltrim( $name, 'vV' );
					if ( ! preg_match( '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/', $version ) ) {
						continue;
					}
					if ( '' === $latest || version_compare( $version, ltrim( $latest, 'vV' ), '>' ) ) {
						$latest = $name;
					}
				}
				if ( '' !== $latest ) {
					$release = array(
						'tag_name' => $latest,
						'html_url' => 'https://github.com/' . rawurlencode( $parts[0] ) . '/' . rawurlencode( $parts[1] ) . '/releases/tag/' . rawurlencode( $latest ),
						'assets'   => array(),
					);
				}
			}
		}
		if ( ! is_wp_error( $release ) ) {
			set_transient( $cache_key, $release, 15 * MINUTE_IN_SECONDS );
			set_transient( $stale_key, $release, 7 * 24 * HOUR_IN_SECONDS );
			return $release;
		}
		// Preserve the last known release during API outages and rate limits.
		if ( is_array( $stale ) ) {
			return $stale;
		}
		return $release;
	}

	/**
	 * Resolve a release ZIP or authenticated API zipball URL.
	 *
	 * @param array  $source Source credentials.
	 * @param string $full_name Owner/repository.
	 * @param string $tag Optional tag.
	 * @return string|WP_Error
	 */
	public static function package( $source, $full_name, $tag = '' ) {
		$parts = explode( '/', trim( $full_name, '/' ) );
		if ( 2 !== count( $parts ) || strtolower( $parts[0] ) !== strtolower( $source['owner'] ) ) {
			return new WP_Error( 'wp_store_github_repo', __( 'Invalid GitHub repository.', 'wp-store' ) );
		}
		if ( '' === $tag ) {
			$release = self::release( $source, $full_name );
			if ( ! is_wp_error( $release ) && ! empty( $release['tag_name'] ) ) {
				$tag = $release['tag_name'];
			}
		}
		$tag = '' !== $tag ? $tag : 'HEAD';
		return sprintf(
			'https://api.github.com/repos/%s/%s/zipball/%s',
			rawurlencode( $parts[0] ),
			rawurlencode( $parts[1] ),
			rawurlencode( $tag )
		);
	}

	/**
	 * Download a package to a temporary file.
	 *
	 * @param string $url GitHub package URL.
	 * @param array  $source Source credentials.
	 * @return string|WP_Error
	 */
	public static function download( $url, $source ) {
		$headers = self::headers( $source );
		if ( is_wp_error( $headers ) ) {
			return $headers;
		}
		if ( 0 !== strpos( $url, 'https://api.github.com/repos/' ) && 0 !== strpos( $url, 'https://github.com/' ) ) {
			return new WP_Error( 'wp_store_package_url', __( 'The package URL is not an allowed GitHub URL.', 'wp-store' ) );
		}
		$file = wp_tempnam( $url );
		if ( ! $file ) {
			return new WP_Error( 'wp_store_temp_file', __( 'Could not create a temporary package file.', 'wp-store' ) );
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 120,
				'redirection'         => 5,
				'reject_unsafe_urls'  => true,
				'stream'              => true,
				'filename'            => $file,
				'limit_response_size' => 125829120,
				'headers'             => $headers,
			)
		);
		if ( is_wp_error( $response ) ) {
			wp_delete_file( $file );
			return $response;
		}
		$status = wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 || ! is_file( $file ) || 0 === filesize( $file ) ) {
			wp_delete_file( $file );
			return new WP_Error(
				'wp_store_download_failed',
				sprintf(
					/* translators: %d: HTTP response status code. */
					__( 'GitHub package download failed (HTTP %d).', 'wp-store' ),
					$status
				)
			);
		}
		return $file;
	}
}
