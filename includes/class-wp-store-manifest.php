<?php
defined('ABSPATH')||exit;
final class WP_Store_Manifest{
 public static function all(){$a=get_option('wp_store_manifest',array());return is_array($a)?$a:array();}
 public static function put($m){foreach(array('source_id','repo_full_name','type','slug') as $k)if(empty($m[$k]))return new WP_Error('manifest','Missing '.$k);if(!in_array($m['type'],array('plugin','theme'),true))return new WP_Error('manifest','Invalid type');$a=self::all();$a[$m['type'].':'.sanitize_title($m['slug'])]=array_merge(array('plugin_file'=>'','stylesheet'=>'','version'=>''),$m);update_option('wp_store_manifest',$a,false);return true;}
 public static function by_file($f){foreach(self::all() as $m)if(($m['type']??'')==='plugin'&&($m['plugin_file']??'')===$f)return $m;return null;}
 public static function protected($type){$a=array();foreach(self::all() as $m)if(($m['type']??'')===$type&&($m['source_id']??'')!=='wordpress.org')$a[]=sanitize_title($m['slug']);return array_unique($a);}
 public static function init(){add_action('upgrader_process_complete',array(__CLASS__,'completed'),10,2);}
 public static function completed($u,$o){$p=get_transient('wps_pending');if(!is_array($p)||($o['action']??'')!=='install')return;if(($p['type']??'')==='plugin'){require_once ABSPATH.'wp-admin/includes/plugin.php';$fs=get_plugins('/'.sanitize_title($p['slug']));$p['plugin_file']=$fs?sanitize_text_field(key($fs)):'';}else $p['stylesheet']=sanitize_title($p['slug']);self::put($p);delete_transient('wps_pending');}
}
