<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Access {
 const OPT='mpseo_access_roles';
 const CAP_EDIT='mpseo_edit_seo';
 const CAP_MANAGE='mpseo_manage_seo';
 const CAP_REDIRECTS='mpseo_manage_redirects';
 const CAP_AUDIT='mpseo_run_audits';
 const CAP_SETTINGS='mpseo_manage_settings';
 const CAP_AI='mpseo_use_ai';
 static function init(){add_action('admin_init',[__CLASS__,'save']);}
 static function caps(){return [self::CAP_EDIT,self::CAP_MANAGE,self::CAP_REDIRECTS,self::CAP_AUDIT,self::CAP_SETTINGS];}
 static function install(){
  $admin=get_role('administrator'); if($admin) foreach(self::caps() as $c)$admin->add_cap($c);
  self::sync_roles((array)get_option(self::OPT,['administrator']));
 }
 static function sync_roles($selected){
  global $wp_roles; if(!$wp_roles)return;
  foreach($wp_roles->roles as $slug=>$data){$r=get_role($slug);if(!$r)continue;
   if($slug==='administrator'){foreach(self::caps() as $c)$r->add_cap($c);continue;}
   $enabled=in_array($slug,$selected,true);
   foreach([self::CAP_EDIT,self::CAP_MANAGE] as $c){if($enabled)$r->add_cap($c);else$r->remove_cap($c);}
   // Destructive/technical capabilities are intentionally admin-only by default.
   foreach([self::CAP_REDIRECTS,self::CAP_AUDIT,self::CAP_SETTINGS] as $c)$r->remove_cap($c);
  }
 }
 static function allowed(){return current_user_can(self::CAP_EDIT)||current_user_can('manage_options');}
 static function can($cap){return current_user_can($cap)||current_user_can('manage_options');}
 static function save(){if(empty($_POST['mpseo_access_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mpseo_access_nonce'])),'mpseo_access')||!current_user_can(self::CAP_SETTINGS))return;$roles=array_map('sanitize_key',(array)($_POST['mpseo_roles']??[]));$roles=array_values(array_unique(array_filter($roles,function($r){return get_role($r)!==null;})));if(!in_array('administrator',$roles,true))$roles[]='administrator';update_option(self::OPT,$roles);self::sync_roles($roles);add_settings_error('mpseo_access','saved',__('SEO permissions updated.', 'multipify-seo-boost'),'updated');}
 static function page(){if(!self::can(self::CAP_SETTINGS))wp_die(esc_html__('Access denied', 'multipify-seo-boost'));global $wp_roles;$sel=(array)get_option(self::OPT,['administrator']);settings_errors('mpseo_access');echo ('<div class="wrap mpseo"><h1>' . esc_html__('Access & permissions', 'multipify-seo-boost') . '</h1><p>' .  esc_html__('Checked roles can edit SEO metadata and use the editorial tools. Sensitive settings, technical audits and redirects stay reserved for administrators by default.', 'multipify-seo-boost')  . '</p><form method="post">');wp_nonce_field('mpseo_access','mpseo_access_nonce');foreach($wp_roles->roles as $slug=>$r){$locked=$slug==='administrator';echo '<p><label><input type="checkbox" name="mpseo_roles[]" value="'.esc_attr($slug).'" '.checked(in_array($slug,$sel,true),true,false).' '.disabled($locked,true,false).'> '.esc_html($r['name']).($locked?' ' . esc_html__('— always allowed', 'multipify-seo-boost'):'').'</label></p>';if($locked)echo '<input type="hidden" name="mpseo_roles[]" value="administrator">';}submit_button(__('Save permissions', 'multipify-seo-boost'));echo ('</form><h2>' . esc_html__('Multipify SEO Boost capabilities', 'multipify-seo-boost') . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__('Capability', 'multipify-seo-boost') . '</th><th>' . esc_html__('Usage', 'multipify-seo-boost') . '</th></tr></thead><tbody><tr><td><code>').esc_html(self::CAP_EDIT).'</code></td><td>' . esc_html__('Edit SEO fields in the editor', 'multipify-seo-boost') . '</td></tr><tr><td><code>'.esc_html(self::CAP_MANAGE).'</code></td><td>' . esc_html__('Access the SEO editorial tools', 'multipify-seo-boost') . '</td></tr>'.'<tr><td><code>'.esc_html(self::CAP_REDIRECTS).'</code></td><td>' . esc_html__('Manage redirects and 404s', 'multipify-seo-boost') . '</td></tr><tr><td><code>'.esc_html(self::CAP_AUDIT).'</code></td><td>' . esc_html__('Run the technical audits', 'multipify-seo-boost') . '</td></tr><tr><td><code>'.esc_html(self::CAP_SETTINGS).'</code></td><td>' . esc_html__('Edit settings, licenses and connections', 'multipify-seo-boost') . '</td></tr></tbody></table></div>';}
}
