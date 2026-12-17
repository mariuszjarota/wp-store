<?php
/**
 * Minimal WordPress core function doubles for the update tests.
 *
 * @package WP_Store
 */

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Grant every capability in tests.
	 *
	 * @return bool
	 */
	function current_user_can() {
		return true;
	}
}
if ( ! function_exists( 'validate_file' ) ) {
	/**
	 * Accept every path in tests.
	 *
	 * @return int
	 */
	function validate_file() {
		return 0;
	}
}
if ( ! function_exists( 'is_multisite' ) ) {
	/**
	 * Single-site tests.
	 *
	 * @return bool
	 */
	function is_multisite() {
		return false;
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	/**
	 * Preserve URLs in rendered markup assertions.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function esc_url( $url ) {
		return (string) $url;
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * Preserve attribute values in rendered markup assertions.
	 *
	 * @param string $text Attribute value.
	 * @return string
	 */
	function esc_attr( $text ) {
		return (string) $text;
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	/**
	 * Return untranslated labels in rendered markup assertions.
	 *
	 * @param string $text   Text.
	 * @param string $domain Translation domain.
	 * @return string
	 */
	function esc_html__( $text, $domain = 'default' ) {
		unset( $domain );
		return (string) $text;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	/**
	 * Ignore actions in tests.
	 *
	 * @return void
	 */
	function do_action() {}
}
if ( ! function_exists( 'esc_html_e' ) ) {
	/**
	 * Echo untranslated labels in rendered markup assertions.
	 *
	 * @param string $text   Text.
	 * @param string $domain Translation domain.
	 * @return void
	 */
	function esc_html_e( $text, $domain = 'default' ) {
		unset( $domain );
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test double echoes static test labels.
	}
}
if ( ! function_exists( 'human_time_diff' ) ) {
	/**
	 * Deterministic relative time in tests.
	 *
	 * @param int $from From timestamp.
	 * @param int $to   To timestamp.
	 * @return string
	 */
	function human_time_diff( $from, $to = 0 ) {
		return (string) max( 1, (int) round( abs( ( $to ? $to : time() ) - $from ) / 60 ) ) . ' min';
	}
}
if ( ! function_exists( 'esc_attr__' ) ) {
	/**
	 * Return untranslated attribute labels in rendered markup assertions.
	 *
	 * @param string $text   Text.
	 * @param string $domain Translation domain.
	 * @return string
	 */
	function esc_attr__( $text, $domain = 'default' ) {
		unset( $domain );
		return (string) $text;
	}
}
if ( ! function_exists( 'get_stylesheet' ) ) {
	/**
	 * Active theme stylesheet configured by a test case.
	 *
	 * @return string
	 */
	function get_stylesheet() {
		return isset( $GLOBALS['wp_store_test_stylesheet'] ) ? (string) $GLOBALS['wp_store_test_stylesheet'] : 'twentytwentyfive';
	}
}
if ( ! function_exists( 'wp_get_themes' ) ) {
	/**
	 * Installed themes configured by a test case (stylesheet => name).
	 *
	 * @return array
	 */
	function wp_get_themes() {
		$themes = array();
		$names  = isset( $GLOBALS['wp_store_test_themes'] ) && is_array( $GLOBALS['wp_store_test_themes'] ) ? $GLOBALS['wp_store_test_themes'] : array();
		foreach ( $names as $stylesheet => $name ) {
			$themes[ $stylesheet ] = new class( $name ) {
				/**
				 * Theme name.
				 *
				 * @var string
				 */
				private $name;

				/**
				 * Constructor.
				 *
				 * @param string $name Theme name.
				 */
				public function __construct( $name ) {
					$this->name = $name;
				}

				/**
				 * Theme header value.
				 *
				 * @param string $header Header.
				 * @return string
				 */
				public function get( $header ) {
					return 'Name' === $header ? $this->name : '1.0.0';
				}
			};
		}
		return $themes;
	}
}
