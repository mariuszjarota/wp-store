<?php
/**
 * GitHub API and archive transport.
 *
 * Public repositories are inspected through github.com and raw.githubusercontent.com
 * wherever possible, so routine update checks do not consume the REST API quota.
 * The REST API is used for private repositories, for release details when a new
 * version appears, and always with conditional (ETag) requests.
 *
 * @package WP_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Performs GitHub requests, release discovery and package downloads.
 */
final class WP_Store_GitHub {
	/**
	 * Build headers with validated optional credentials.
	 *
	 * @param array $source GitHub source.
	 * @param bool  $auth   Whether to attach the token.
	 * @return array|WP_Error
	 */
	private static function headers( $source, $auth = true ) {
		$headers = array(
			'Accept'               => 'application/vnd.github+json',
			'User-Agent'           => 'WP-Store/' . WP_STORE_VERSION,
			'X-GitHub-Api-Version' => '2022-11-28',
		);
		if ( $auth && ! empty( $source['token'] ) ) {
			$token = WP_Store_Sources::token( $source );
			if ( is_wp_error( $token ) || ! is_string( $token ) || '' === $token ) {
				return new WP_Error( 'wp_store_token_decrypt', __( 'The GitHub token cannot be decrypted. Check WP_STORE_ENCRYPTION_KEY.', 'wp-store' ) );
			}
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		return $headers;
	}

	/**
	 * Stable identifier used for per-source cooldown and quota records.
	 *
	 * @param array $source GitHub source.
	 * @return string
	 */
	private static function source_id( $source ) {
		return isset( $source['id'] ) ? sanitize_key( $source['id'] ) : sanitize_key( isset( $source['owner'] ) ? $source['owner'] : 'default' );
	}

	/**
	 * Collect the few response headers we care about into a lower-case map.
	 *
	 * @param array $response HTTP response.
	 * @return array
	 */
	private static function meta( $response ) {
		$meta = array();
		foreach ( array( 'etag', 'location', 'retry-after', 'x-ratelimit-limit', 'x-ratelimit-remaining', 'x-ratelimit-reset' ) as $name ) {
			$value = wp_remote_retrieve_header( $response, $name );
			if ( is_array( $value ) ) {
				$value = reset( $value );
			}
			if ( is_string( $value ) && '' !== $value ) {
				$meta[ $name ] = $value;
			}
		}
		return $meta;
	}

	/**
	 * Return the time until which a source is paused by GitHub, or 0.
	 *
	 * @param array $source GitHub source.
	 * @return int
	 */
	public static function limited_until( $source ) {
		$blocked_until = get_transient( 'wps_github_limit_' . md5( self::source_id( $source ) ) );
		return is_numeric( $blocked_until ) && (int) $blocked_until > time() ? (int) $blocked_until : 0;
	}

	/**
	 * Last known API quota of a source.
	 *
	 * @param array $source GitHub source.
	 * @return array|null limit, remaining, reset, at.
	 */
	public static function quota( $source ) {
		$quota = get_transient( 'wps_github_quota_' . md5( self::source_id( $source ) ) );
		return is_array( $quota ) ? $quota : null;
	}

	/**
	 * Remember quota headers and pause early instead of burning the last requests.
	 *
	 * @param string $source_id Source identifier.
	 * @param array  $meta      Response header map.
	 * @return void
	 */
	private static function track_quota( $source_id, $meta ) {
		$limit = WP_Store_Release_Parser::rate_limit( $meta );
		if ( ! $limit ) {
			return;
		}
		$limit['at'] = time();
		set_transient( 'wps_github_quota_' . md5( $source_id ), $limit, DAY_IN_SECONDS );
		$until = WP_Store_Release_Parser::proactive_pause( $limit, time() );
		if ( $until > 0 ) {
			set_transient( 'wps_github_limit_' . md5( $source_id ), $until, max( 60, $until - time() ) );
		}
	}

	/**
	 * Send a bounded GitHub API GET request, optionally conditional.
	 *
	 * @param string $url    API URL.
	 * @param array  $source Source credentials.
	 * @param array  $args   Optional: etag (If-None-Match value).
	 * @return array|WP_Error status (200|304), etag, body.
	 */
	public static function request( $url, $source, $args = array() ) {
		$headers = self::headers( $source );
		if ( is_wp_error( $headers ) ) {
			return $headers;
		}
		if ( 0 !== strpos( $url, 'https://api.github.com/' ) ) {
			return new WP_Error( 'wp_store_github_url', __( 'Only GitHub API URLs are allowed.', 'wp-store' ) );
		}
		$source_id = self::source_id( $source );
		$until     = self::limited_until( $source );
		if ( $until > 0 ) {
			return new WP_Error(
				'wp_store_github_rate_limit',
				sprintf(
					/* translators: %s: time when GitHub API access is expected to resume. */
					__( 'GitHub temporarily limited API requests for this source. Cached catalog data will be used; retry after %s.', 'wp-store' ),
					wp_date( get_option( 'time_format' ), $until )
				)
			);
		}
		if ( ! empty( $args['etag'] ) ) {
			$headers['If-None-Match'] = (string) $args['etag'];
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
		$status = (int) wp_remote_retrieve_response_code( $response );
		$meta   = self::meta( $response );
		self::track_quota( $source_id, $meta );
		if ( 304 === $status ) {
			return array(
				'status' => 304,
				'etag'   => isset( $meta['etag'] ) ? $meta['etag'] : (string) ( isset( $args['etag'] ) ? $args['etag'] : '' ),
				'body'   => null,
			);
		}
		if ( 403 === $status || 429 === $status ) {
			$until = WP_Store_Release_Parser::cooldown_until( $status, $meta, time() );
			if ( $until > 0 ) {
				set_transient( 'wps_github_limit_' . md5( $source_id ), $until, max( 60, $until - time() ) );
				return new WP_Error(
					'wp_store_github_rate_limit',
					sprintf(
						/* translators: %s: time when GitHub API access is expected to resume. */
						__( 'GitHub API rate limit exceeded. Cached data will be used; retry after %s.', 'wp-store' ),
						wp_date( get_option( 'time_format' ), $until )
					)
				);
			}
			return new WP_Error( 'wp_store_github_forbidden', __( 'GitHub denied access. Check the token permissions (Metadata: read, Contents: read).', 'wp-store' ) );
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
		if ( ! is_array( $decoded ) ) {
			return new WP_Error( 'wp_store_github_json', __( 'GitHub returned invalid JSON.', 'wp-store' ) );
		}
		return array(
			'status' => 200,
			'etag'   => isset( $meta['etag'] ) ? $meta['etag'] : '',
			'body'   => $decoded,
		);
	}

	/**
	 * Send a bounded GitHub API GET request and return the decoded body.
	 *
	 * @param string $url    API URL.
	 * @param array  $source Source credentials.
	 * @return array|WP_Error
	 */
	public static function get( $url, $source ) {
		$result = self::request( $url, $source );
		return is_wp_error( $result ) ? $result : $result['body'];
	}

	/**
	 * Read a file of a public repository from raw.githubusercontent.com (no API quota, no token).
	 *
	 * @param string $full_name Owner/repository.
	 * @param string $branch    Branch, tag or HEAD.
	 * @param string $path      File path.
	 * @param bool   $head_only Only test for existence.
	 * @return string|bool|null|WP_Error File contents (or true for head_only), null when missing.
	 */
	public static function raw( $full_name, $branch, $path, $head_only = false ) {
		$parts = explode( '/', trim( (string) $full_name, '/' ) );
		if ( 2 !== count( $parts ) ) {
			return new WP_Error( 'wp_store_github_repo', __( 'Invalid GitHub repository.', 'wp-store' ) );
		}
		if ( false !== get_transient( 'wps_github_web_limit' ) ) {
			return new WP_Error( 'wp_store_github_web_limited', __( 'GitHub temporarily limited public requests.', 'wp-store' ) );
		}
		$url  = 'https://raw.githubusercontent.com/' . rawurlencode( $parts[0] ) . '/' . rawurlencode( $parts[1] ) . '/';
		$url .= implode( '/', array_map( 'rawurlencode', explode( '/', '' !== $branch ? $branch : 'HEAD' ) ) ) . '/';
		$url .= implode( '/', array_map( 'rawurlencode', explode( '/', ltrim( (string) $path, '/' ) ) ) );
		$args = array(
			'timeout'             => 10,
			'redirection'         => 0,
			'reject_unsafe_urls'  => true,
			'limit_response_size' => 262144,
			'headers'             => array( 'User-Agent' => 'WP-Store/' . WP_STORE_VERSION ),
		);

		$response = $head_only ? wp_safe_remote_head( $url, $args ) : wp_safe_remote_get( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $status ) {
			return null;
		}
		if ( 429 === $status ) {
			$retry = absint( wp_remote_retrieve_header( $response, 'retry-after' ) );
			set_transient( 'wps_github_web_limit', time(), max( 60, min( HOUR_IN_SECONDS, $retry ) ) );
			return new WP_Error( 'wp_store_github_web_limited', __( 'GitHub temporarily limited public requests.', 'wp-store' ) );
		}
		if ( 200 !== $status ) {
			return new WP_Error( 'wp_store_github_http', sprintf( /* translators: %d: HTTP status. */ __( 'GitHub returned HTTP status %d.', 'wp-store' ), $status ) );
		}
		return $head_only ? true : (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Find the latest release tag of a public repository without using the REST API.
	 *
	 * The URL github.com/OWNER/REPO/releases/latest answers with a redirect to the tag page.
	 *
	 * @param string $full_name Owner/repository.
	 * @return string|WP_Error Tag; empty string when the repository has no release; wp_store_github_not_found when it is not public.
	 */
	private static function probe_latest_tag( $full_name ) {
		$parts = explode( '/', trim( $full_name, '/' ) );
		if ( 2 !== count( $parts ) ) {
			return new WP_Error( 'wp_store_github_repo', __( 'Invalid GitHub repository.', 'wp-store' ) );
		}
		if ( false !== get_transient( 'wps_github_web_limit' ) ) {
			return new WP_Error( 'wp_store_github_web_limited', __( 'GitHub temporarily limited public requests.', 'wp-store' ) );
		}
		$url = 'https://github.com/' . rawurlencode( $parts[0] ) . '/' . rawurlencode( $parts[1] ) . '/releases/latest';
		for ( $hop = 0; $hop < 3; $hop++ ) {
			$response = wp_safe_remote_head(
				$url,
				array(
					'timeout'            => 10,
					'redirection'        => 0,
					'reject_unsafe_urls' => true,
					'headers'            => array( 'User-Agent' => 'WP-Store/' . WP_STORE_VERSION ),
				)
			);
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$status   = (int) wp_remote_retrieve_response_code( $response );
			$location = wp_remote_retrieve_header( $response, 'location' );
			$location = is_array( $location ) ? (string) reset( $location ) : (string) $location;
			if ( 429 === $status ) {
				$retry = absint( wp_remote_retrieve_header( $response, 'retry-after' ) );
				set_transient( 'wps_github_web_limit', time(), max( 60, min( HOUR_IN_SECONDS, $retry ) ) );
				return new WP_Error( 'wp_store_github_web_limited', __( 'GitHub temporarily limited public requests.', 'wp-store' ) );
			}
			if ( 404 === $status ) {
				return new WP_Error( 'wp_store_github_not_found', __( 'GitHub repository or release was not found or is not accessible.', 'wp-store' ) );
			}
			if ( ! in_array( $status, array( 301, 302, 303, 307, 308 ), true ) || '' === $location ) {
				break;
			}
			if ( 0 === strpos( $location, '/' ) ) {
				$location = 'https://github.com' . $location;
			}
			if ( 0 !== strpos( $location, 'https://github.com/' ) ) {
				break;
			}
			$tag = WP_Store_Release_Parser::tag_from_location( $location );
			if ( '' !== $tag ) {
				// A renamed or transferred repository redirects to its new name; the tag is still valid.
				return $tag;
			}
			if ( WP_Store_Release_Parser::location_is_release_list( $location ) ) {
				return '';
			}
			$url = $location;
		}
		return new WP_Error( 'wp_store_github_probe', __( 'GitHub returned an unexpected response.', 'wp-store' ) );
	}

	/**
	 * Cache key of a repository release record.
	 *
	 * @param string $full_name Owner/repository.
	 * @return string
	 */
	private static function release_key( $full_name ) {
		return 'wps_release_' . md5( strtolower( $full_name ) );
	}

	/**
	 * Strip internal bookkeeping from a release record.
	 *
	 * @param array $record Stored record.
	 * @return array
	 */
	private static function public_release( $record ) {
		return array(
			'tag_name'      => isset( $record['tag_name'] ) ? $record['tag_name'] : '',
			'html_url'      => isset( $record['html_url'] ) ? $record['html_url'] : '',
			'assets'        => isset( $record['assets'] ) && is_array( $record['assets'] ) ? $record['assets'] : array(),
			'via'           => isset( $record['via'] ) ? $record['via'] : '',
			'published_at'  => isset( $record['published_at'] ) ? $record['published_at'] : '',
			'notes'         => isset( $record['notes'] ) ? $record['notes'] : '',
			'private'       => isset( $record['visibility'] ) && 'private' === $record['visibility'],
			'assets_loaded' => ! empty( $record['assets_loaded'] ),
			'release_id'    => isset( $record['release_id'] ) ? absint( $record['release_id'] ) : 0,
		);
	}

	/**
	 * Release information that is already cached; never performs a request.
	 *
	 * @param string $full_name Owner/repository.
	 * @return array|null
	 */
	public static function cached_release( $full_name ) {
		$record = get_transient( self::release_key( $full_name ) );
		return is_array( $record ) && ! empty( $record['tag_name'] ) ? self::public_release( $record ) : null;
	}

	/**
	 * Mark a package reference as temporarily unavailable and schedule metadata refresh.
	 *
	 * @param string $full_name Owner/repository.
	 * @param string $tag       Exact release tag used by the failed download.
	 * @return void
	 */
	public static function mark_package_unavailable( $full_name, $tag ) {
		$cache_key = self::release_key( $full_name );
		$record    = get_transient( $cache_key );
		if ( ! is_array( $record ) || empty( $record['tag_name'] ) || ! hash_equals( (string) $record['tag_name'], (string) $tag ) ) {
			return;
		}
		$record['assets']             = array();
		$record['assets_loaded']      = false;
		$record['details_attempt_at'] = time();
		set_transient( $cache_key, $record, 14 * DAY_IN_SECONDS );
	}

	/**
	 * Convert a REST API release into a stored record.
	 *
	 * @param array  $release Decoded API response.
	 * @param array  $base    Previous record.
	 * @param string $etag   Response ETag.
	 * @return array
	 */
	private static function record_from_api( $release, $base, $etag ) {
		if ( ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) ) {
			// Draft and pre-release records are not stable catalog candidates.
			return $base;
		}

		$new_tag = isset( $release['tag_name'] ) ? (string) $release['tag_name'] : '';
		$old_tag = isset( $base['tag_name'] ) ? (string) $base['tag_name'] : '';
		if ( WP_Store_Release_Parser::is_older_stable_tag( $new_tag, $old_tag ) ) {
			// A stale "latest" pointer or out-of-order API response must never
			// replace a previously verified higher stable release.
			$base['checked_at'] = time();
			return $base;
		}

		$assets = array();
		if ( ! empty( $release['assets'] ) && is_array( $release['assets'] ) ) {
			foreach ( array_slice( $release['assets'], 0, 30 ) as $asset ) {
				if ( isset( $asset['name'], $asset['browser_download_url'] ) ) {
					$assets[] = array(
						'name'                 => (string) $asset['name'],
						'browser_download_url' => (string) $asset['browser_download_url'],
						'state'                => isset( $asset['state'] ) ? (string) $asset['state'] : 'uploaded',
						'size'                 => isset( $asset['size'] ) ? absint( $asset['size'] ) : 0,
					);
				}
			}
		}
		$notes = isset( $release['body'] ) && is_string( $release['body'] ) ? trim( wp_strip_all_tags( $release['body'] ) ) : '';
		return array_merge(
			$base,
			array(
				'tag_name'      => (string) $release['tag_name'],
				'release_id'    => isset( $release['id'] ) ? absint( $release['id'] ) : 0,
				'html_url'      => isset( $release['html_url'] ) ? esc_url_raw( (string) $release['html_url'] ) : '',
				'assets'        => $assets,
				'published_at'  => isset( $release['published_at'] ) ? (string) $release['published_at'] : '',
				'notes'         => function_exists( 'mb_substr' ) ? mb_substr( $notes, 0, 1500 ) : substr( $notes, 0, 1500 ),
				'etag'          => $etag,
				'via'           => 'release',
				'assets_loaded' => true,
			)
		);
	}

	/**
	 * Revalidate the latest release of a repository.
	 *
	 * @param array $source Source credentials.
	 * @param array $parts  Owner and repository.
	 * @param array $record Previous record (may be empty).
	 * @param bool  $light       Do not spend an API request on release details for public repositories.
	 * @param bool  $verify_tags Also compare stable tags when revalidating.
	 * @param bool  $strict     Return verification failures instead of stale data.
	 * @return array|WP_Error
	 */
	private static function refresh_release( $source, $parts, $record, $light, $verify_tags = false, $strict = false ) {
		$full_name  = $parts[0] . '/' . $parts[1];
		$now        = time();
		$visibility = isset( $record['visibility'] ) ? $record['visibility'] : '';
		$base       = array_merge(
			array(
				'tag_name'         => '',
				'assets_loaded'    => false,
				'release_probe_at' => 0,
			),
			$record,
			array( 'checked_at' => $now )
		);
		$api_base   = 'https://api.github.com/repos/' . rawurlencode( $parts[0] ) . '/' . rawurlencode( $parts[1] );
		$no_release = false;

		// 1. Public repositories: ask github.com (no REST quota). Private ones are re-tested once a day.
		$probe_due = 'private' !== $visibility || ( $now - (int) ( isset( $record['visibility_at'] ) ? $record['visibility_at'] : 0 ) ) > DAY_IN_SECONDS;
		if ( $probe_due ) {
			$tag = self::probe_latest_tag( $full_name );
			if ( ! is_wp_error( $tag ) ) {
				$base['visibility']    = 'public';
				$base['visibility_at'] = $now;

				// When an installed version proves the catalog stale, compare the
				// repository's stable tags as well as GitHub's "latest release"
				// pointer. A newer tag may exist without being marked as latest.
				if ( $verify_tags ) {
					$tags_result = self::request( $api_base . '/tags?per_page=100', $source );
					if ( is_wp_error( $tags_result ) && $strict ) {
						return $tags_result;
					}
					if ( ! is_wp_error( $tags_result ) && 200 !== $tags_result['status'] && $strict ) {
						return new WP_Error( 'wp_store_github_tags_unverified', __( 'GitHub tags could not be verified.', 'wp-store' ) );
					}
					if ( ! is_wp_error( $tags_result ) && 200 === $tags_result['status'] ) {
						$names = array();
						foreach ( (array) $tags_result['body'] as $tag_item ) {
							if ( isset( $tag_item['name'] ) ) {
								$names[] = (string) $tag_item['name'];
							}
						}
						$latest_tag = WP_Store_Release_Parser::latest_semver_tag( $names );
						if ( '' !== $latest_tag && ( '' === $tag || WP_Store_Release_Parser::is_older_stable_tag( $tag, $latest_tag ) )
							&& ( empty( $base['tag_name'] ) || ! WP_Store_Release_Parser::is_older_stable_tag( $latest_tag, $base['tag_name'] ) )
						) {
							$details = self::request( $api_base . '/releases/tags/' . rawurlencode( $latest_tag ), $source );
							if ( ! is_wp_error( $details ) && 200 === $details['status'] && isset( $details['body']['tag_name'] ) ) {
								if ( ! empty( $details['body']['draft'] ) || ! empty( $details['body']['prerelease'] ) ) {
									return $base;
								}
								return self::record_from_api( $details['body'], $base, $details['etag'] );
							}
							if ( $strict ) {
								return is_wp_error( $details ) ? $details : new WP_Error( 'wp_store_github_release_details', __( 'GitHub release details could not be verified.', 'wp-store' ) );
							}
							return array_merge(
								$base,
								array(
									'tag_name'      => $latest_tag,
									'html_url'      => 'https://github.com/' . $full_name . '/releases/tag/' . rawurlencode( $latest_tag ),
									'assets'        => array(),
									'notes'         => '',
									'published_at'  => '',
									'etag'          => '',
									'via'           => 'tags',
									'assets_loaded' => true,
								)
							);
						}
					}
				}

				if ( WP_Store_Release_Parser::is_older_stable_tag( $tag, $base['tag_name'] ) ) {
					// A stale GitHub "latest" redirect must not regress a verified tag.
					return $base;
				}
				$base['visibility']    = 'public';
				$base['visibility_at'] = $now;
				if ( '' !== $tag && $tag === $base['tag_name'] ) {
					$needs_details = ! $light && WP_Store_Release_Parser::should_refresh_release_details( $base, $now, 30 );
					if ( ! $needs_details ) {
						return $base;
					}
				}
				if ( '' !== $tag ) {
					$base['via'] = 'release';
					if ( $tag !== $base['tag_name'] ) {
						$base = array_merge(
							$base,
							array(
								'tag_name'      => $tag,
								'html_url'      => 'https://github.com/' . $full_name . '/releases/tag/' . rawurlencode( $tag ),
								'assets'        => array(),
								'notes'         => '',
								'published_at'  => '',
								'etag'          => '',
								'assets_loaded' => false,
							)
						);
					}
					if ( $light ) {
						return $base;
					}
					$base['details_attempt_at'] = $now;
					$details                    = self::request( $api_base . '/releases/tags/' . rawurlencode( $tag ), $source );
					if ( ! is_wp_error( $details ) && 200 === $details['status'] && isset( $details['body']['tag_name'] ) ) {
						return self::record_from_api( $details['body'], $base, $details['etag'] );
					}
					if ( $strict ) {
						return is_wp_error( $details ) ? $details : new WP_Error( 'wp_store_github_release_details', __( 'GitHub release details could not be verified.', 'wp-store' ) );
					}
					return $base;
				}
				// Public repository without a GitHub Release: fall through to tags.
				$base['via'] = 'tags';
				$no_release  = true;
			} elseif ( 'wp_store_github_not_found' === $tag->get_error_code() ) {
				$base['visibility']    = 'private';
				$base['visibility_at'] = $now;
				if ( empty( $source['token'] ) ) {
					return $tag;
				}
			} else {
				// Network trouble or a public-request limit: keep the last record rather than spend REST quota.
				return $tag;
			}
		}

		// 2. REST API with conditional requests (a 304 does not count against the quota).
		$tags_only = $no_release || ( 'tags' === ( isset( $base['via'] ) ? $base['via'] : '' ) && $now - (int) $base['release_probe_at'] < 6 * HOUR_IN_SECONDS );
		if ( ! $tags_only ) {
			$base['release_probe_at'] = $now;
			$result                   = self::request( $api_base . '/releases/latest', $source, array( 'etag' => 'release' === ( isset( $base['via'] ) ? $base['via'] : '' ) && isset( $base['etag'] ) ? $base['etag'] : '' ) );
			if ( ! is_wp_error( $result ) ) {
				if ( 304 === $result['status'] ) {
					return $base;
				}
				if ( isset( $result['body']['tag_name'] ) ) {
					return self::record_from_api( $result['body'], $base, $result['etag'] );
				}
			} elseif ( 'wp_store_github_not_found' !== $result->get_error_code() ) {
				return $result;
			}
		}

		// 3. Repositories that only publish version tags.
		$result = self::request( $api_base . '/tags?per_page=100', $source, array( 'etag' => 'tags' === ( isset( $base['via'] ) ? $base['via'] : '' ) && isset( $base['etag'] ) ? $base['etag'] : '' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 304 === $result['status'] ) {
			return $base;
		}
		$names = array();
		foreach ( (array) $result['body'] as $tag_item ) {
			if ( isset( $tag_item['name'] ) ) {
				$names[] = (string) $tag_item['name'];
			}
		}
		$latest = WP_Store_Release_Parser::latest_semver_tag( $names );
		if ( '' === $latest ) {
			return new WP_Error( 'wp_store_github_not_found', __( 'GitHub repository or release was not found or is not accessible.', 'wp-store' ) );
		}
		return array_merge(
			$base,
			array(
				'tag_name'      => $latest,
				'html_url'      => 'https://github.com/' . $full_name . '/releases/tag/' . rawurlencode( $latest ),
				'assets'        => array(),
				'notes'         => '',
				'etag'          => $result['etag'],
				'via'           => 'tags',
				'assets_loaded' => true,
			)
		);
	}

	/**
	 * Fetch latest release metadata for a repository owned by this source.
	 *
	 * Results are cached as a record with a soft lifetime. When it expires the
	 * record is revalidated with a quota-free request instead of being discarded,
	 * and the last known record is served if GitHub is unreachable.
	 *
	 * @param array  $source    Source credentials.
	 * @param string $full_name Owner/repository.
	 * @param bool   $force     Revalidate even when the record is fresh.
	 * @param bool   $light     Version only: skip release details for public repositories.
	 * @param bool   $strict    Return verification failures instead of stale data.
	 * @return array|WP_Error
	 */
	public static function release( $source, $full_name, $force = false, $light = false, $strict = false ) {
		$parts = explode( '/', trim( $full_name, '/' ) );
		if ( 2 !== count( $parts ) || strtolower( $parts[0] ) !== strtolower( $source['owner'] ) ) {
			return new WP_Error( 'wp_store_github_repo', __( 'The repository does not belong to the selected GitHub source.', 'wp-store' ) );
		}
		$cache_key = self::release_key( $full_name );
		$record    = get_transient( $cache_key );
		$record    = is_array( $record ) ? $record : array();
		if ( ! $force && ! empty( $record['none_until'] ) && (int) $record['none_until'] > time() ) {
			return new WP_Error( 'wp_store_github_not_found', __( 'GitHub repository or release was not found or is not accessible.', 'wp-store' ) );
		}
		$ttl     = (int) apply_filters( 'wp_store_release_ttl', 10 * MINUTE_IN_SECONDS, $full_name );
		$fresh   = ! $force && ! empty( $record['tag_name'] ) && time() - (int) ( isset( $record['checked_at'] ) ? $record['checked_at'] : 0 ) < $ttl;
		$pending = ! WP_Store_Release_Parser::release_is_ready( self::public_release( $record ) );
		$recent  = time() - (int) ( isset( $record['details_attempt_at'] ) ? $record['details_attempt_at'] : 0 ) < 30;
		if ( $fresh && ( $light || ! $pending || $recent ) ) {
			return self::public_release( $record );
		}
		$updated = self::refresh_release( $source, $parts, $record, $light, $force, $strict );
		if ( is_wp_error( $updated ) ) {
			if ( $strict ) {
				return $updated;
			}
			if ( 'wp_store_github_not_found' === $updated->get_error_code() && empty( $record['tag_name'] ) ) {
				// Remember "nothing to release" so catalog builds do not ask again for every repository.
				$none = (int) apply_filters( 'wp_store_no_release_ttl', 6 * HOUR_IN_SECONDS, $full_name );
				set_transient( $cache_key, array( 'none_until' => time() + $none ), $none );
			}
			// Preserve the last known release during outages and rate limits.
			return ! empty( $record['tag_name'] ) ? self::public_release( $record ) : $updated;
		}
		set_transient( $cache_key, $updated, 14 * DAY_IN_SECONDS );
		return self::public_release( $updated );
	}

	/**
	 * Latest version string of a repository, without a leading "v".
	 *
	 * @param array  $source    Source credentials.
	 * @param string $full_name Owner/repository.
	 * @param bool   $force     Revalidate even when the cached release is fresh.
	 * @return string
	 */
	public static function latest_version( $source, $full_name, $force = false ) {
		$release = self::release( $source, $full_name, $force, true );
		return is_wp_error( $release ) || empty( $release['tag_name'] ) ? '' : WP_Store_Release_Parser::normalize_version( $release['tag_name'] );
	}

	/**
	 * Resolve a package URL for a tag.
	 *
	 * Public repositories use the github.com archive (no REST quota); private ones
	 * use the authenticated API zipball.
	 *
	 * @param array  $source    Source credentials.
	 * @param string $full_name Owner/repository.
	 * @param string $tag       Optional tag.
	 * @param bool   $require_release_record Require an exact cached release match for update offers.
	 * @return string|WP_Error
	 */
	public static function package( $source, $full_name, $tag = '', $require_release_record = false ) {
		$parts = explode( '/', trim( $full_name, '/' ) );
		if ( 2 !== count( $parts ) || strtolower( $parts[0] ) !== strtolower( $source['owner'] ) ) {
			return new WP_Error( 'wp_store_github_repo', __( 'Invalid GitHub repository.', 'wp-store' ) );
		}
		$record = get_transient( self::release_key( $full_name ) );
		$record = is_array( $record ) ? $record : array();
		if ( '' === $tag ) {
			$release = self::release( $source, $full_name );
			if ( is_wp_error( $release ) || empty( $release['tag_name'] ) ) {
				if ( $require_release_record ) {
					return is_wp_error( $release ) ? $release : new WP_Error( 'wp_store_release_not_ready', __( 'The GitHub release has no installable version reference yet.', 'wp-store' ) );
				}
				// Manual catalog installs may still use the repository's default branch.
				$tag = 'HEAD';
			} else {
				$tag    = (string) $release['tag_name'];
				$record = get_transient( self::release_key( $full_name ) );
				$record = is_array( $record ) ? $record : array();
			}
		}
		// The update path must never resolve a different cached release than the one it offered.
		if ( $require_release_record && ! WP_Store_Release_Parser::release_reference_is_ready( $record, $tag ) ) {
			return new WP_Error( 'wp_store_release_reference_changed', __( 'The GitHub release changed or its package is not ready. Check for updates again before installing.', 'wp-store' ) );
		}
		if ( is_array( $record ) && isset( $record['tag_name'] )
			&& hash_equals( (string) $record['tag_name'], (string) $tag )
			&& ! WP_Store_Release_Parser::release_is_ready( $record )
		) {
			return new WP_Error( 'wp_store_release_not_ready', __( 'The GitHub release metadata is still propagating. No update was offered; check again in a few seconds.', 'wp-store' ) );
		}
		if ( is_array( $record ) && isset( $record['visibility'] ) && 'public' === $record['visibility'] ) {
			return WP_Store_Release_Parser::archive_url( $full_name, $tag );
		}
		return sprintf(
			'https://api.github.com/repos/%s/%s/zipball/%s',
			rawurlencode( $parts[0] ),
			rawurlencode( $parts[1] ),
			rawurlencode( $tag )
		);
	}

	/**
	 * Check a token and return the account it belongs to.
	 *
	 * @param array $source Source with a token.
	 * @return array|WP_Error login (may be empty), quota.
	 */
	public static function verify( $source ) {
		$limit = self::request( 'https://api.github.com/rate_limit', $source );
		if ( is_wp_error( $limit ) ) {
			return $limit;
		}
		$login = '';
		$user  = self::request( 'https://api.github.com/user', $source );
		if ( ! is_wp_error( $user ) && isset( $user['body']['login'] ) ) {
			$login = sanitize_text_field( (string) $user['body']['login'] );
		}
		return array(
			'login' => $login,
			'quota' => self::quota( $source ),
		);
	}

	/**
	 * Download a package to a temporary file.
	 *
	 * The token is only ever sent to api.github.com, never to github.com archive or asset URLs.
	 *
	 * @param string $url    GitHub package URL.
	 * @param array  $source Source credentials.
	 * @param string $type   Resource type for ZIP validation.
	 * @param string $slug                Expected resource slug.
	 * @param string $expected_plugin_file Installed plugin entry file.
	 * @return string|WP_Error
	 */
	public static function download( $url, $source, $type = '', $slug = '', $expected_plugin_file = '' ) {
		$is_api  = 0 === strpos( $url, 'https://api.github.com/' );
		$headers = self::headers( $source, $is_api );
		if ( is_wp_error( $headers ) ) {
			return $headers;
		}
		if ( 0 !== strpos( $url, 'https://api.github.com/repos/' ) && 0 !== strpos( $url, 'https://github.com/' ) ) {
			return new WP_Error( 'wp_store_package_url', __( 'The package URL is not an allowed GitHub URL.', 'wp-store' ) );
		}

		return WP_Store_Package_Retry::run(
			static function ( $attempt ) use ( $url, $headers, $type, $slug, $expected_plugin_file ) {
				unset( $attempt );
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
					return new WP_Error(
						'wp_store_download_transport',
						sprintf(
							/* translators: %s: transport error. */
							__( 'GitHub package request failed: %s', 'wp-store' ),
							$response->get_error_message()
						),
						array( 'retryable' => true )
					);
				}
				$status = (int) wp_remote_retrieve_response_code( $response );
				if ( $status >= 200 && $status < 300 ) {
					if ( ! is_file( $file ) || filesize( $file ) < 1 ) {
						wp_delete_file( $file );
						return new WP_Error(
							'wp_store_download_empty',
							__( 'GitHub returned an empty package response.', 'wp-store' ),
							array(
								'retryable' => true,
								'status'    => $status,
							)
						);
					}
					if ( in_array( $type, array( 'plugin', 'theme' ), true ) ) {
						$valid = WP_Store_Zip::validate( $file, $type, $slug, $expected_plugin_file );
						if ( ! is_wp_error( $valid ) ) {
							return $file;
						}
						wp_delete_file( $file );
						if ( 'wp_store_zip_invalid' === $valid->get_error_code() ) {
							return new WP_Error(
								'wp_store_download_corrupt',
								__( 'GitHub returned an incomplete or corrupt ZIP archive.', 'wp-store' ),
								array(
									'retryable' => true,
									'status'    => $status,
								)
							);
						}
						return $valid;
					}
					return $file;
				}
				wp_delete_file( $file );
				if ( 429 === $status ) {
					$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
					$retry_after = is_scalar( $retry_after ) ? trim( (string) $retry_after ) : '';
					$message     = __( 'GitHub rate-limited the package download. Wait before trying again.', 'wp-store' );
					if ( '' !== $retry_after ) {
						$message .= ' ' . sprintf(
							/* translators: %s: Retry-After header value. */
							__( 'Retry-After: %s.', 'wp-store' ),
							$retry_after
						);
					}
					return new WP_Error( 'wp_store_download_rate_limited', $message );
				}
				return new WP_Error(
					'wp_store_download_failed',
					sprintf(
						/* translators: %d: HTTP response status code. */
						__( 'GitHub package download failed (HTTP %d).', 'wp-store' ),
						$status
					),
					array(
						'retryable' => WP_Store_Release_Parser::retryable_download_status( $status ),
						'status'    => $status,
					)
				);
			},
			WP_Store_Package_Retry::MAX_ATTEMPTS
		);
	}
}
