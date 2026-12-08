<?php
if (!defined('ABSPATH')) exit;
/**
 * Languages.
 * - Source strings are English: any language without a translation falls back to English.
 * - Bundled translations (languages/): French, Spanish, German, Italian, Portuguese (Brazil), Dutch,
 *   Polish, Turkish, Arabic, Russian, Chinese (Simplified), Japanese, Swedish, Romanian, Korean, Indonesian, Ukrainian, Czech, Vietnamese. A regional variant uses its language (fr_CA, fr_BE → fr_FR; es_MX → es_ES;
 *   de_AT, de_DE_formal → de_DE; it_CH → it_IT; pt_PT, pt_AO → pt_BR; nl_BE, nl_NL_formal → nl_NL).
 * - Translations installed by WordPress (wp-content/languages/plugins) take precedence when present.
 * - The admin follows each user's profile language; the front end follows the site language.
 */
class MPSEO_V806_I18n {
 const DOMAIN='multipify-seo-boost';
 static function init(){
  add_action('init',[__CLASS__,'load'],0);
  add_action('change_locale',[__CLASS__,'reload']);
  add_action('admin_enqueue_scripts',[__CLASS__,'scripts'],999);
  add_action('enqueue_block_editor_assets',[__CLASS__,'scripts'],999);
 }
 /** Bundled translation locales. English is the source language. */
 static function bundled(){return ['fr_FR','es_ES','de_DE','it_IT','pt_BR','nl_NL','pl_PL','tr_TR','ar','ru_RU','zh_CN','ja','sv_SE','ro_RO','ko_KR','id_ID','uk','cs_CZ','vi'];}
 static function dir(){return MPSEO_DIR.'languages/';}
 /** Bundled locale to use for $locale, or '' for English. */
 static function pick($locale){
  $locale=(string)$locale;
  if($locale===''||strpos($locale,'en')===0)return '';
  if(is_readable(self::dir().self::DOMAIN.'-'.$locale.'.mo'))return $locale;
  $lang=strtolower((string)strtok($locale,'_'));
  // Traditional Chinese (zh_TW, zh_HK) must not receive the Simplified Chinese translation.
  if($lang==='zh'&&!in_array($locale,['zh_CN','zh_SG'],true))return '';
  foreach(self::bundled() as $l){if($l===$lang||strpos($l,$lang.'_')===0)return $l;}
  return '';
 }
 static function load($locale=null){
  $locale=is_string($locale)&&$locale!==''?$locale:determine_locale();
  $locale=apply_filters('plugin_locale',$locale,self::DOMAIN); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
  $installed=WP_LANG_DIR.'/plugins/'.self::DOMAIN.'-'.$locale.'.mo';
  if(is_readable($installed)&&load_textdomain(self::DOMAIN,$installed,$locale))return;
  $pick=self::pick($locale);
  // Register the file under the current locale (e.g. fr_CA) so WordPress uses it for that locale.
  if($pick!=='')load_textdomain(self::DOMAIN,self::dir().self::DOMAIN.'-'.$pick.'.mo',$locale);
 }
 static function reload($locale){unload_textdomain(self::DOMAIN,true);self::load($locale);}
 /** Translations needed by the plugin's JavaScript, keyed by their English source. */
 static function js_strings(){
  if(!is_textdomain_loaded(self::DOMAIN))return [];
  $all=require MPSEO_DIR.'includes/i18n/js-strings.php';
  $out=[];foreach((array)$all as $en=>$tr){if($tr!==$en)$out[$en]=$tr;}
  return $out;
 }
 /** Registers the JS helper (mpseoT / mpseoTh) and makes every plugin script depend on it. */
 static function scripts(){
  if(is_rtl()&&wp_style_is('mpseo','enqueued')){
   $deps=wp_style_is('mpseo-studio','enqueued')?['mpseo','mpseo-studio']:['mpseo'];
   wp_enqueue_style('mpseo-rtl',plugins_url('assets/rtl.css',MPSEO_FILE),$deps,MPSEO_VERSION);
  }
  global $wp_scripts;
  if(!($wp_scripts instanceof WP_Scripts))return;
  $ours=[];
  foreach((array)$wp_scripts->queue as $h){if(is_string($h)&&strpos($h,'mpseo')===0&&$h!=='mpseo-i18n')$ours[]=$h;}
  if(!$ours)return;
  if(!wp_script_is('mpseo-i18n','registered')){
   wp_register_script('mpseo-i18n',plugins_url('assets/i18n.js',MPSEO_FILE),[],MPSEO_VERSION,false);
   wp_add_inline_script('mpseo-i18n','window.MPSEOL10N='.wp_json_encode((object)self::js_strings(),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP).';','before');
  }
  foreach($ours as $h){$o=$wp_scripts->registered[$h]??null;if($o&&!in_array('mpseo-i18n',(array)$o->deps,true))$o->deps[]='mpseo-i18n';}
 }
}
