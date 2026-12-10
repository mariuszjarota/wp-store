<?php
defined('ABSPATH')||exit;
final class WP_Store_Catalog{
 public static function init(){add_action('load-plugin-install.php',array(__CLASS__,'takeover'));add_action('load-theme-install.php',array(__CLASS__,'takeover'));}
 public static function takeover(){$s=get_option('wp_store_settings',array());if(empty($s['takeover']))return;if(isset($_GET['tab'])&&in_array(sanitize_key($_GET['tab']),array('plugin-information','install-plugin'),true))return;if(isset($_GET['theme'])||isset($_GET['browse']))return;$tab=strpos($_SERVER['PHP_SELF']??'','theme-install')!==false?'themes':'plugins';wp_safe_redirect(admin_url('admin.php?page=wp-store&tab='.$tab));exit;}
 public static function wporg($type,$search){if($type==='plugin'){require_once ABSPATH.'wp-admin/includes/plugin-install.php';$r=plugins_api('query_plugins',array('per_page'=>24,'page'=>1,'search'=>$search,'fields'=>array('description'=>true,'sections'=>false)));}else{require_once ABSPATH.'wp-admin/includes/theme.php';$r=themes_api('query_themes',array('per_page'=>24,'page'=>1,'search'=>$search));}return is_wp_error($r)?array():($type==='plugin'?($r->plugins??array()):($r->themes??array()));}
}
