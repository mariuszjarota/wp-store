<?php
defined('ABSPATH')||exit;
final class WP_Store_Crypto{
 private static function key(){if(!function_exists('openssl_encrypt'))return new WP_Error('crypto','OpenSSL required');$s=defined('WP_STORE_ENCRYPTION_KEY')&&WP_STORE_ENCRYPTION_KEY?WP_STORE_ENCRYPTION_KEY:((defined('AUTH_KEY')?AUTH_KEY:'').(defined('SECURE_AUTH_KEY')?SECURE_AUTH_KEY:''));return $s?hash('sha256',$s,true):new WP_Error('key','Define WP_STORE_ENCRYPTION_KEY in wp-config.php');}
 public static function encrypt($v){$k=self::key();if(is_wp_error($k))return $k;try{$iv=random_bytes(12);$tag='';$c=openssl_encrypt((string)$v,'aes-256-gcm',$k,OPENSSL_RAW_DATA,$iv,$tag);return $c===false?new WP_Error('encrypt','Encryption failed'):'v1:'.base64_encode($iv.$tag.$c);}catch(Throwable $e){return new WP_Error('encrypt','Encryption failed');}}
 public static function decrypt($v){$k=self::key();if(is_wp_error($k))return $k;if(strpos((string)$v,'v1:')!==0)return new WP_Error('cipher','Unsupported token');$b=base64_decode(substr($v,3),true);if(!$b||strlen($b)<29)return new WP_Error('cipher','Invalid token');$p=openssl_decrypt(substr($b,28),'aes-256-gcm',$k,OPENSSL_RAW_DATA,substr($b,0,12),substr($b,12,16));return $p===false?new WP_Error('decrypt','Decryption failed'):$p;}
}
