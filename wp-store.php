<?php
/**
 * Plugin Name: WP-Store
 * Description: Menedżer źródeł i aktualizacji wtyczek oraz motywów.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Mariusz Jarota
 * Author URI: https://www.mariuszjarota.pl
 * License: GPL-2.0-or-later
 * Text Domain: wp-store
 */
defined('ABSPATH') || exit;
define('WP_STORE_VERSION','0.1.0');
final class WP_Store {
 const SOURCES='wp_store_sources'; const SETTINGS='wp_store_settings';
 private static $instance; private $updater;
 public static function instance(){return self::$instance?:self::$instance=new self();}
 public function init(){
  if(null===get_option(self::SOURCES,null)) add_option(self::SOURCES,[['id'=>'github-mariuszjarota','type'=>'github','owner'=>'mariuszjarota','label'=>'GitHub — mariuszjarota','enabled'=>true]],'',false);
  if(false===get_option(self::SETTINGS,false)) add_option(self::SETTINGS,['disable_wporg_browse'=>false,'wporg_source_enabled'=>true],'',false);
  $this->updater=new WP_Store_Updater($this); $this->updater->hooks();
  if(is_admin()){(new WP_Store_Admin($this))->hooks();}
 }
 public function sources(){ $v=get_option(self::SOURCES,[]); return is_array($v)?$v:[]; }
 public function settings(){ $v=get_option(self::SETTINGS,[]); return is_array($v)?$v:[]; }
 public function source($id){foreach($this->sources() as $s){if(isset($s['id'])&&hash_equals((string)$s['id'],(string)$id))return $s;}return null;}
}
final class WP_Store_Crypto {
 private static function key(){
  if(!function_exists('openssl_encrypt'))return new WP_Error('crypto','OpenSSL jest wymagany.');
  if(defined('WP_STORE_ENCRYPTION_KEY')&&WP_STORE_ENCRYPTION_KEY)$secret=WP_STORE_ENCRYPTION_KEY;
  elseif(defined('AUTH_KEY')&&defined('SECURE_AUTH_KEY'))$secret=AUTH_KEY.SECURE_AUTH_KEY;
  else return new WP_Error('key','Ustaw WP_STORE_ENCRYPTION_KEY w wp-config.php.');
  return hash('sha256',$secret,true);
 }
 public static function encrypt($plain){
  $key=self::key();if(is_wp_error($key))return $key;
  try{$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt((string)$plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag);return false===$cipher?new WP_Error('encrypt','Szyfrowanie nie powiodło się.'):'v1:'.base64_encode($iv.$tag.$cipher);}
  catch(Exception $e){return new WP_Error('encrypt','Nie można wygenerować IV.');}
 }
 public static function decrypt($value){
  $key=self::key();if(is_wp_error($key))return $key;
  if(0!==strpos((string)$value,'v1:'))return new WP_Error('cipher','Nieobsługiwany format tokenu.');
  $raw=base64_decode(substr($value,3),true);if(false===$raw||strlen($raw)<29)return new WP_Error('cipher','Uszkodzony token.');
  $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
  return false===$plain?new WP_Error('decrypt','Nie można odszyfrować tokenu.'): $plain;
 }
}
final class WP_Store_GitHub {
 private $owner;private $token;
 public function __construct($owner,$token=''){$this->owner=sanitize_user($owner,true);$this->token=(string)$token;}
 public function latest($repo){
  $repo=sanitize_text_field($repo);if(!preg_match('/^[A-Za-z0-9_.-]+$/',$repo))return new WP_Error('repo','Nieprawidłowa nazwa repozytorium.');
  $url='https://api.github.com/repos/'.rawurlencode($this->owner).'/'.rawurlencode($repo).'/releases/latest';
  $args=['timeout'=>15,'redirection'=>0,'reject_unsafe_urls'=>true,'limit_response_size'=>2097152,'headers'=>['Accept'=>'application/vnd.github+json','X-GitHub-Api-Version'=>'2022-11-28','User-Agent'=>'WP-Store/'.WP_STORE_VERSION]];
  if($this->token)$args['headers']['Authorization']='Bearer '.$this->token;
  $r=wp_safe_remote_get($url,$args);if(is_wp_error($r))return $r;
  $code=wp_remote_retrieve_response_code($r);if(403===$code||429===$code)return new WP_Error('rate','Limit API GitHub — spróbuj później.');
  if(200!==$code)return new WP_Error('http',sprintf('GitHub API HTTP %d.',$code));
  $data=json_decode(wp_remote_retrieve_body($r),true);return is_array($data)?$data:new WP_Error('json','Nieprawidłowy JSON GitHub.');
 }
 public static function zip($release){
  foreach(($release['assets']??[]) as $asset){$url=$asset['browser_download_url']??'';$name=$asset['name']??'';
   if(preg_match('/\.zip$/i',$name)&&'wp-store-package.zip'!==$name&&preg_match('#^https://github\.com/[^/]+/[^/]+/releases/download/#',$url))return esc_url_raw($url);
  }return '';
 }
}
final class WP_Store_Updater {
 private $app;
 public function __construct($app){$this->app=$app;}
 public function hooks(){
  add_filter('pre_set_site_transient_update_plugins',[$this,'plugins']);
  add_filter('pre_set_site_transient_update_themes',[$this,'themes']);
  add_filter('upgrader_source_selection',[$this,'source_selection'],10,4);
  add_filter('install_plugins_tabs',[$this,'tabs']);add_filter('install_themes_tabs',[$this,'tabs']);
  // Intentionally do not block api.wordpress.org globally: that breaks core-adjacent
  // services, translations and (in particular) native theme update checks.
 }
 private function release($meta,$type){
  if(empty($meta['source_id'])||empty($meta['repo']))return false;
  $s=$this->app->source($meta['source_id']);if(!$s||empty($s['owner'])||empty($s['enabled']))return false;
  $token='';if(!empty($s['token'])){$d=WP_Store_Crypto::decrypt($s['token']);if(!is_wp_error($d))$token=$d;}
  $key='wp_store_rel_'.md5($s['owner'].'/'.$meta['repo'].':'.$type);$cached=get_transient($key);if(false!==$cached)return $cached;
  $r=(new WP_Store_GitHub($s['owner'],$token))->latest($meta['repo']);if(!is_wp_error($r))set_transient($key,$r,HOUR_IN_SECONDS);return $r;
 }
 private function version($r){$v=ltrim((string)($r['tag_name']??''),'vV');return preg_match('/^\d+(\.\d+){1,3}([+-][A-Za-z0-9.-]+)?$/',$v)?$v:'';}
 public function plugins($t){
  if(!is_object($t)||empty($t->checked))return $t;
  $map=get_option('wp_store_plugin_map',[]);if(!is_array($map))return $t;
  foreach($map as $file=>$meta){if(!isset($t->checked[$file]))continue;$r=$this->release($meta,'plugin');if(is_wp_error($r)||!$r)continue;
   $v=$this->version($r);$zip=WP_Store_GitHub::zip($r);if($v&&$zip&&version_compare($v,$t->checked[$file],'>'))$t->response[$file]=(object)['slug'=>dirname($file),'plugin'=>$file,'new_version'=>$v,'url'=>esc_url_raw($r['html_url']??''),'package'=>$zip];
  }return $t;
 }
 public function themes($t){
  if(!is_object($t)||empty($t->checked))return $t;
  $map=get_option('wp_store_theme_map',[]);if(!is_array($map))return $t;
  foreach($map as $slug=>$meta){if(!isset($t->checked[$slug]))continue;$r=$this->release($meta,'theme');if(is_wp_error($r)||!$r)continue;
   $v=$this->version($r);$zip=WP_Store_GitHub::zip($r);if($v&&$zip&&version_compare($v,$t->checked[$slug],'>'))$t->response[$slug]=['theme'=>$slug,'new_version'=>$v,'url'=>esc_url_raw($r['html_url']??''),'package'=>$zip];
  }return $t;
 }
 public function source_selection($source,$remote,$upgrader,$extra){
  if(!is_string($source)||!is_string($remote))return $source;
  $s=realpath($source);$r=realpath($remote);if(!$s||!$r)return $source;
  if(0!==strpos(wp_normalize_path($s),trailingslashit(wp_normalize_path($r))))return new WP_Error('wp_store_path','Nieprawidłowa ścieżka rozpakowanego archiwum.');
  return $source;
 }
 public function tabs($tabs){$s=$this->app->settings();if(!empty($s['disable_wporg_browse'])){unset($tabs['search'],$tabs['featured'],$tabs['popular'],$tabs['recommended'],$tabs['favorites']);$tabs['wp-store']=__('WP-Store','wp-store');}return $tabs;}
}
final class WP_Store_Admin {
 private $app;
 public function __construct($app){$this->app=$app;}
 public function hooks(){add_action('admin_menu',[$this,'menu']);add_action('admin_post_wp_store_add_source',[$this,'add_source']);add_action('admin_post_wp_store_token',[$this,'token']);add_action('admin_post_wp_store_settings',[$this,'settings']);}
 public function menu(){add_menu_page('WP-Store','WP-Store','manage_options','wp-store',[$this,'page'],'dashicons-store',58);}
 public function page(){
  if(!current_user_can('manage_options'))wp_die(esc_html__('Brak uprawnień.','wp-store'));$sources=$this->app->sources();$settings=$this->app->settings();?>
  <div class="wrap"><h1>WP-Store</h1><p><?php esc_html_e('Zarządzanie źródłami GitHub i aktualizacjami.','wp-store');?></p>
  <h2><?php esc_html_e('Źródła','wp-store');?></h2><table class="widefat striped"><thead><tr><th>Źródło</th><th>Właściciel</th><th>Dostęp</th></tr></thead><tbody>
  <?php foreach($sources as $s):?><tr><td><?php echo esc_html($s['label']??$s['id']);?></td><td><?php echo esc_html($s['owner']??'—');?></td><td><?php echo !empty($s['token'])?esc_html__('Token zapisany','wp-store'):esc_html__('Publiczne','wp-store');?></td></tr><?php endforeach;?></tbody></table>
  <h2><?php esc_html_e('Dodaj konto GitHub','wp-store');?></h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="wp_store_add_source"><?php wp_nonce_field('wp_store_add_source');?><input name="owner" class="regular-text" required pattern="[A-Za-z0-9-]+" placeholder="username lub organization"><?php submit_button(__('Dodaj źródło','wp-store'));?></form>
  <h2><?php esc_html_e('Token prywatnych repozytoriów','wp-store');?></h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="wp_store_token"><?php wp_nonce_field('wp_store_token');?><select name="source_id" required><?php foreach($sources as $s):?><option value="<?php echo esc_attr($s['id']);?>"><?php echo esc_html($s['label']??$s['id']);?></option><?php endforeach;?></select> <input type="password" name="token" class="regular-text" autocomplete="new-password" required><?php submit_button(__('Zapisz token','wp-store'));?></form>
  <h2><?php esc_html_e('Katalogi','wp-store');?></h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="wp_store_settings"><?php wp_nonce_field('wp_store_settings');?><label><input type="checkbox" name="disable_wporg_browse" value="1" <?php checked(!empty($settings['disable_wporg_browse']));?>> <?php esc_html_e('Ukryj zakładki katalogu WP.org (nie blokuje aktualizacji)','wp-store');?></label><?php submit_button(__('Zapisz','wp-store'));?></form>
  <div class="notice notice-warning inline"><p><?php esc_html_e('Wersja 0.1.0 jest fundamentem technicznym. Pełny katalog i instalacja ZIP nie są jeszcze dostępne.','wp-store');?></p></div></div><?php
 }
 private function guard($action){if(!current_user_can('manage_options'))wp_die(esc_html__('Brak uprawnień.','wp-store'));check_admin_referer($action);}
 private function done(){wp_safe_redirect(admin_url('admin.php?page=wp-store&updated=1'));exit;}
 public function add_source(){
  $this->guard('wp_store_add_source');$owner=isset($_POST['owner'])?sanitize_text_field(wp_unslash($_POST['owner'])):'';
  if(!preg_match('/^[A-Za-z0-9-]{1,39}$/',$owner))wp_die(esc_html__('Nieprawidłowy właściciel GitHub.','wp-store'));
  $id='github-'.strtolower($owner);$list=$this->app->sources();$found=false;
  foreach($list as &$s){if(($s['id']??'')===$id){$s['enabled']=true;$found=true;break;}}unset($s);
  if(!$found)$list[]=['id'=>$id,'type'=>'github','owner'=>$owner,'label'=>'GitHub — '.$owner,'enabled'=>true];
  update_option(WP_Store::SOURCES,$list,false);$this->done();
 }
 public function token(){
  $this->guard('wp_store_token');$id=isset($_POST['source_id'])?sanitize_key(wp_unslash($_POST['source_id'])):'';$token=isset($_POST['token'])?trim(wp_unslash($_POST['token'])):'';
  if(!preg_match('/^(github_pat_[A-Za-z0-9_]+|gh[pousr]_[A-Za-z0-9_]+)$/',$token))wp_die(esc_html__('Nieprawidłowy format tokenu.','wp-store'));
  $encrypted=WP_Store_Crypto::encrypt($token);if(is_wp_error($encrypted))wp_die(esc_html($encrypted->get_error_message()));
  $list=$this->app->sources();$found=false;foreach($list as &$s){if(($s['id']??'')===$id){$s['token']=$encrypted;$found=true;break;}}unset($s);
  if(!$found)wp_die(esc_html__('Nie znaleziono źródła.','wp-store'));update_option(WP_Store::SOURCES,$list,false);$this->done();
 }
 public function settings(){
  $this->guard('wp_store_settings');$s=$this->app->settings();$s['disable_wporg_browse']=isset($_POST['disable_wporg_browse']);update_option(WP_Store::SETTINGS,$s,false);$this->done();
 }
}
add_action('plugins_loaded',static function(){WP_Store::instance()->init();});
