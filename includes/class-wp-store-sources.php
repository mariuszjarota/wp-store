<?php
defined('ABSPATH')||exit;
final class WP_Store_Sources{
 const OPT='wp_store_sources';
 public static function init(){if(false===get_option(self::OPT,false))update_option(self::OPT,array('github-mariuszjarota'=>array('id'=>'github-mariuszjarota','owner'=>'mariuszjarota','label'=>'GitHub — mariuszjarota','enabled'=>true,'token'=>'','repos'=>array())),false);}
 public static function all(){$a=get_option(self::OPT,array());return is_array($a)?$a:array();}
 public static function get($id){$a=self::all();return $a[$id]??null;}
 public static function save($s){$a=self::all();$id=sanitize_key($s['id']??'');if(!$id)return new WP_Error('source','Invalid source');$a[$id]=array_merge($a[$id]??array(),$s);update_option(self::OPT,$a,false);return $a[$id];}
 public static function add($owner){$owner=sanitize_text_field($owner);if(!preg_match('/^[A-Za-z0-9-]{1,39}$/',$owner))return new WP_Error('owner','Invalid GitHub owner');$id='github-'.strtolower($owner);return self::get($id)?:self::save(array('id'=>$id,'owner'=>$owner,'label'=>'GitHub — '.$owner,'enabled'=>true,'token'=>'','repos'=>array()));}
 public static function token($s){if(empty($s['token']))return '';$v=WP_Store_Crypto::decrypt($s['token']);return is_wp_error($v)?'':$v;}
 public static function set_token($id,$token){$s=self::get($id);if(!$s)return new WP_Error('source','Source not found');$e=WP_Store_Crypto::encrypt($token);if(is_wp_error($e))return $e;$s['token']=$e;$s['access']='private';self::save($s);delete_transient('wps_repos_'.md5($id));return true;}
 public static function repos($id,$refresh=false){$s=self::get($id);if(!$s)return new WP_Error('source','Source not found');$k='wps_repos_'.md5($id);if(!$refresh&&false!==($v=get_transient($k)))return $v;$out=array();for($p=1;$p<=10;$p++){$r=WP_Store_GitHub::get('https://api.github.com/users/'.rawurlencode($s['owner']).'/repos?per_page=100&page='.$p.'&sort=updated',$s);if(is_wp_error($r))return $r;foreach($r as $x)if(!empty($x['name'])&&empty($x['archived'])&&!empty($x['html_url']))$out[]=$x;if(count($r)<100)break;}set_transient($k,$out,10*MINUTE_IN_SECONDS);return $out;}
 public static function all_repos(){$out=array();foreach(self::all() as $id=>$s){if(empty($s['enabled']))continue;$rs=self::repos($id);if(is_wp_error($rs))continue;foreach($rs as $r)$out[]=array('source_id'=>$id,'owner'=>$s['owner'],'repo'=>$r['name'],'full'=>$s['owner'].'/'.$r['name'],'private'=>!empty($r['private']),'description'=>$r['description']??'','url'=>$r['html_url']);}return $out;}
}
