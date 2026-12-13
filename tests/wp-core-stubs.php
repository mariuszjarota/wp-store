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
