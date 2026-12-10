<?php
define('ABSPATH', __DIR__ . '/');
function add_action() {}
function add_filter() {}
function get_option($key, $default = false) { return $default; }
function update_option() {}
function sanitize_key($v) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($v)); }
function sanitize_title($v) { return strtolower(trim(preg_replace('/[^a-z0-9]+/', '-', $v), '-')); }
function is_wp_error($v) { return $v instanceof WP_Error; }
class WP_Error { public function __construct($code = '', $message = '') {} }
require dirname(__DIR__) . '/includes/class-wp-store-zip.php';
