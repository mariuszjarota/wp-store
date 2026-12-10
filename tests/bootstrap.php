<?php
/**
 * Minimal WordPress test doubles.
 *
 * @package WP_Store
 */
define('ABSPATH', __DIR__ . '/');
/**
 * Provide a WordPress test stub.
 *
 * @return mixed
 */
function add_action() {}
/**
 * Provide a WordPress test stub.
 *
 * @return mixed
 */
function add_filter() {}
/**
 * Provide a WordPress test stub.
 *
 * @return mixed
 */
function get_option($key, $default = false) { return $default; }
/**
 * Provide a WordPress test stub.
 *
 * @return mixed
 */
function update_option() {}
/**
 * Provide a WordPress test stub.
 *
 * @return mixed
 */
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_key($v) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($v)); }
/**
 * Provide a WordPress test stub.
 *
 * @return mixed
 */
function sanitize_title($v) { return strtolower(trim(preg_replace('/[^a-z0-9]+/', '-', $v), '-')); }
/**
 * Provide a WordPress test stub.
 *
 * @return mixed
 */
function is_wp_error($v) { return $v instanceof WP_Error; }
require dirname(__DIR__) . '/includes/class-wp-store-zip.php';
require dirname(__DIR__) . '/includes/class-wp-store-sources.php';

require __DIR__ . '/class-wp-error-stub.php';
