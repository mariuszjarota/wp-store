<?php
defined('ABSPATH')||exit;
final class WP_Store_Zip{
 public static function validate($file,$type='plugin'){if(!class_exists('ZipArchive'))return new WP_Error('zip','ZipArchive required');$z=new ZipArchive();if($z->open($file)!==true)return new WP_Error('zip','Invalid ZIP');$roots=array();$size=0;if($z->numFiles<1||$z->numFiles>10000){$z->close();return new WP_Error('zip_count','Invalid ZIP entry count');}for($i=0;$i<$z->numFiles;$i++){$s=$z->statIndex($i);$n=str_replace('\\','/',$s['name']??'');if(!$n||$n[0]==='/'||preg_match('#(^|/)\.\.(/|$)#',$n)||preg_match('/^[A-Za-z]:/',$n)||strpos($n,"\0")!==false){$z->close();return new WP_Error('zip_path','Unsafe ZIP path');}$parts=explode('/',$n);$roots[$parts[0]]=1;$size+=(int)($s['size']??0);if($size>104857600){$z->close();return new WP_Error('zip_size','Expanded ZIP over 100 MB');}$os=0;$attr=0;if($z->getExternalAttributesIndex($i,$os,$attr)&&$os===3&&((($attr>>16)&0170000)===0120000)){$z->close();return new WP_Error('zip_link','Symlinks not allowed');}}if(count($roots)!==1)return new WP_Error('zip_root','ZIP must have one root');$root=(string)key($roots);$valid=false;for($i=0;$i<$z->numFiles;$i++){$entry=$z->statIndex($i);$name=str_replace('\\','/',$entry['name']??'');if($type==='theme'&&$name===$root.'/style.css'){$css=$z->getFromIndex($i);if(is_string($css)&&preg_match('/^\\s*Theme Name\\s*:/mi',$css))$valid=true;}if($type==='plugin'&&preg_match('#^'.preg_quote($root,'#').'/[^/]+\\.php$#i',$name)){$php=$z->getFromIndex($i);if(is_string($php)&&preg_match('/^\\s*Plugin Name\\s*:/mi',$php))$valid=true;}}$z->close();if(!$valid)return new WP_Error('zip_content',$type==='theme'?'ZIP does not contain a valid theme style.css':'ZIP does not contain a plugin PHP header');return $root;}
 public static function normalize($source,$remote,$upgrader,$extra){if(is_wp_error($source)||!is_string($source)||!is_dir($source))return $source;$p=get_transient('wps_pending');if(!is_array($p)){
  $type=sanitize_key($extra['type']??'');
  if(($extra['action']??'')==='update'&&$type==='plugin'&&!empty($extra['plugin'])){
   $m=WP_Store_Manifest::by_file($extra['plugin']);
   if($m)$p=$m;
  }elseif(($extra['action']??'')==='update'&&$type==='theme'&&!empty($extra['theme'])){
   foreach(WP_Store_Manifest::all() as $m)if(($m['type']??'')==='theme'&&($m['stylesheet']??'')===$extra['theme'])$p=$m;
  }
 }
 if(!is_array($p))return $source;$a=realpath($source);$b=realpath($remote);if(!$a||!$b||strpos(wp_normalize_path($a),trailingslashit(wp_normalize_path($b)))!==0)return new WP_Error('path','Unsafe extraction path');$slug=sanitize_title($p['slug']??'');$target=trailingslashit(dirname($a)).$slug;if(!$slug)return new WP_Error('slug','Missing slug');if(wp_normalize_path($a)!==wp_normalize_path($target)){if(file_exists($target)||!@rename($a,$target))return new WP_Error('rename','Cannot normalize directory');return trailingslashit($target);}return trailingslashit($a);}
}
