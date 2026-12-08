<?php
if(!defined('ABSPATH')) exit;

function hibuilder_smtp_defaults(){
 return ['enabled'=>'0','host'=>'','port'=>'587','encryption'=>'tls','auth'=>'0','username'=>'','password'=>'','from_email'=>'','from_name'=>'','force_from'=>'0','scope'=>'hibuilder'];
}

function hibuilder_get_smtp_settings(){
 $saved = get_option('hibuilder_smtp_settings', []);
 return array_merge(hibuilder_smtp_defaults(), is_array($saved) ? $saved : []);
}

function hibuilder_smtp_conflicting_plugin(){
 $active = (array) get_option('active_plugins', []);
 if(is_multisite()) $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
 $known = ['wp-mail-smtp/','fluent-smtp/','post-smtp/','easy-wp-smtp/','smtp-mailer/'];
 foreach($active as $plugin){
   foreach($known as $prefix){ if(strpos((string) $plugin, $prefix) === 0) return (string) $plugin; }
 }
 return '';
}

function hibuilder_smtp_should_apply(){
 $settings = hibuilder_get_smtp_settings();
 if($settings['enabled'] !== '1' || hibuilder_smtp_conflicting_plugin() !== '') return false;
 return $settings['scope'] === 'all' || !empty($GLOBALS['hibuilder_sending_email']);
}

add_action('phpmailer_init', function($mailer){
 if(!hibuilder_smtp_should_apply()) return;
 $settings = hibuilder_get_smtp_settings();
 $mailer->isSMTP();
 $mailer->Host = $settings['host'];
 $mailer->Port = absint($settings['port']);
 $mailer->SMTPAuth = $settings['auth'] === '1';
 $mailer->Username = $settings['username'];
 $mailer->Password = $settings['password'];
 $mailer->SMTPSecure = in_array($settings['encryption'], ['tls','ssl'], true) ? $settings['encryption'] : '';
 $mailer->SMTPAutoTLS = $settings['encryption'] !== 'none';
 if($settings['force_from'] === '1' && is_email($settings['from_email'])){
   $mailer->setFrom($settings['from_email'], $settings['from_name'], false);
 }
});

add_action('admin_post_hibuilder_smtp_test', function(){
 check_admin_referer('hibuilder_smtp_test');
 if(!current_user_can('manage_options')) wp_die(esc_html__('You are not allowed to test SMTP.', 'hibuilder'), 403);
 $recipient = sanitize_email(get_option('admin_email'));
 $GLOBALS['hibuilder_sending_email'] = true;
 $sent = wp_mail($recipient, __('HiBuilder SMTP test', 'hibuilder'), __('This test email confirms that HiBuilder can send mail using your saved SMTP configuration.', 'hibuilder'));
 unset($GLOBALS['hibuilder_sending_email']);
 wp_safe_redirect(add_query_arg('hibuilder_smtp_test', $sent ? 'success' : 'failed', admin_url('admin.php?page=hibuilder-settings')));
 exit;
});
