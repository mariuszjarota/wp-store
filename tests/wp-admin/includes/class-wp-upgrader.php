<?php
/**
 * WordPress upgrader test doubles.
 *
 * @package WP_Store
 */

foreach ( array( 'automatic-upgrader-skin', 'plugin-upgrader', 'theme-upgrader' ) as $wp_store_test_double ) {
	require_once __DIR__ . '/class-' . $wp_store_test_double . '.php';
}
