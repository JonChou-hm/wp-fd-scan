<?php
namespace StreamerLoft\Core\LiveStatus;
use StreamerLoft\Core\Connection as C;
use StreamerLoft\Core\Providers as P;
if (!defined('ABSPATH')) { exit; }
function admin_link(): string { return add_query_arg(['page'=>'streamerloft-live-status'],admin_url('admin.php')); }
add_action('admin_menu',function(){add_submenu_page('streamerloft',__('Live status', 'streamerloft-core'),__('Live status', 'streamerloft-core'),'manage_options','streamerloft-live-status',__NAMESPACE__.'\admin_page');});
add_action('admin_enqueue_scripts',function($hook){
    if(!str_contains($hook,'streamerloft-live-status'))return;
    wp_enqueue_style('streamerloft-status',STREAMERLOFT_CORE_URL.'assets/status.css',[],\StreamerLoft\Core\VERSION);
    wp_enqueue_script('streamerloft-status-admin',STREAMERLOFT_CORE_URL.'assets/status-admin.js',[],\StreamerLoft\Core\VERSION,true);
});
// Only called after check_admin_referer() in the handler below.
// phpcs:ignore WordPress.Security.NonceVerification.Missing
function post_string(string $key): string { return isset($_POST[$key])&&is_string($_POST[$key])?sanitize_text_field(wp_unslash($_POST[$key])):''; }
function save_credentials(): true|\WP_Error {
    if(!function_exists('sodium_crypto_secretbox'))return new \WP_Error('sodium',__('PHP Sodium is required to store credentials securely.', 'streamerloft-core'));
    $id=post_string('twitch_id');$secret=post_string('twitch_secret');$old=C\credentials();
    if($id||$secret){
        if(!$secret&&$id===$old['client_id'])$secret=$old['secret'];
        if(!preg_match('/^[a-zA-Z0-9]{10,100}$/D',$id)||!preg_match('/^[a-zA-Z0-9]{10,200}$/D',$secret))return new \WP_Error('credentials',__('A new Twitch Client ID needs its matching Secret.', 'streamerloft-core'));
    }
    $saved=(array)get_option('streamerloft_library_credentials',[]);$next=$saved;
    foreach(['youtube_key','kick_id','kick_secret'] as $key){$value=post_string($key);if(!$value)continue;if(!preg_match('/^[A-Za-z0-9_-]{10,250}$/D',$value))return new \WP_Error('credentials',__('Enter valid provider credentials.', 'streamerloft-core'));$next[$key]=C\encrypt($value);}
    if(post_string('kick_id')&&post_string('kick_id')!==P\provider_secret('kick_id')&&!post_string('kick_secret'))return new \WP_Error('credentials',__('A new Kick Client ID needs its matching Secret.', 'streamerloft-core'));
    if($id)update_option('streamerloft_twitch_credentials',['client_id'=>$id,'secret'=>C\encrypt($secret)],false);
    update_option('streamerloft_library_credentials',$next,false);
    // A corrected key must not remain blocked by the previous key's error.
    if($next!==$saved)foreach(['youtube','youtube_search','youtube_other','kick'] as $provider)delete_transient('streamerloft_lib_backoff_'.$provider);
    return true;
}
/** The submitted bar fields, each sanitized; clean() then validates the whole bar. */
function posted_config(): array {
    // Nonce checked by check_admin_referer() in the handler; each value is sanitized below.
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $raw=isset($_POST['config'])&&is_array($_POST['config'])?wp_unslash($_POST['config']):[];
    $text=fn($value)=>is_string($value)?sanitize_text_field($value):'';
    $rows=[];
    foreach(is_array($raw['channels']??null)?$raw['channels']:[] as $row){
        if(!is_array($row))continue;
        $row=['provider'=>$text($row['provider']??''),'channel'=>$text($row['channel']??'')];
        if($row['channel']!=='')$rows[]=$row;
    }
    return ['title'=>$text($raw['title']??''),'channels'=>$rows,'theme'=>$text($raw['theme']??''),'accent'=>$text($raw['accent']??''),'position'=>$text($raw['position']??''),'hide_offline'=>!empty($raw['hide_offline'])];
}
function notice_key(): string { return 'streamerloft_status_notice_'.get_current_user_id(); }
add_action('admin_post_streamerloft_live_status',function(){
    if(!current_user_can('manage_options'))wp_die(esc_html__('Administrator access required.', 'streamerloft-core'),'', ['response'=>403]);
    check_admin_referer('streamerloft_live_status');
    $action=post_string('operation');
    if($action==='credentials')$result=save_credentials();
    elseif($action==='publish'&&post_string('confirm')!=='yes')$result=new \WP_Error('confirm',__('Confirm publishing to change the public website.', 'streamerloft-core'));
    else $result=save(posted_config(),$action,post_string('_wpnonce'));
    set_transient(notice_key(),['text'=>is_wp_error($result)?$result->get_error_message():__('Saved.', 'streamerloft-core'),'error'=>is_wp_error($result)],60);
    wp_safe_redirect(admin_link());exit;
});
function field(string $key,string $label,string $value,string $type='text'): void { ?>
    <label class="sl-status-field"><?php echo esc_html($label); ?><input type="<?php echo esc_attr($type); ?>" name="config[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>"></label><?php
}
function select(string $key,string $label,array $choices,string $value): void { ?>
    <label class="sl-status-field"><?php echo esc_html($label); ?><select name="config[<?php echo esc_attr($key); ?>]">
    <?php foreach($choices as $id=>$name){ ?><option value="<?php echo esc_attr($id); ?>" <?php selected($value,$id); ?>><?php echo esc_html($name); ?></option><?php } ?></select></label><?php
}
function channel_field(int $index, array $row): void { ?>
    <div class="sl-status-channel">
        <label><?php echo esc_html__('Platform', 'streamerloft-core'); ?>
            <select name="config[channels][<?php echo esc_attr((string) $index); ?>][provider]">
                <?php foreach (['twitch' => 'Twitch', 'youtube' => 'YouTube', 'kick' => 'Kick'] as $provider => $label) { ?>
                    <option value="<?php echo esc_attr($provider); ?>" <?php selected($row['provider'], $provider); ?>><?php echo esc_html($label); ?></option>
                <?php } ?>
            </select>
        </label>
        <label><?php echo esc_html__('Channel', 'streamerloft-core'); ?>
            <input name="config[channels][<?php echo esc_attr((string) $index); ?>][channel]" value="<?php echo esc_attr($row['channel']); ?>" required>
        </label>
        <button type="button" class="button" data-status-remove hidden><?php echo esc_html__('Remove channel', 'streamerloft-core'); ?></button>
    </div><?php
}
function admin_page(): void {
    if(!current_user_can('manage_options'))return;
    $value=config(true)??defaults();
    $notice=get_transient(notice_key());delete_transient(notice_key());
    ?><div class="wrap sl-status-admin"><h1><?php echo esc_html__('Live status', 'streamerloft-core'); ?></h1>
    <p><?php echo esc_html__('Show which Twitch, YouTube or Kick channels are live in a block, shortcode or sitewide bar.', 'streamerloft-core'); ?></p>
    <?php if(is_array($notice)){ ?><div class="notice <?php echo empty($notice['error'])?'notice-success':'notice-error'; ?>"><p><?php echo esc_html($notice['text']); ?></p></div><?php } ?>
    <?php do_action('streamerloft_live_status_admin'); ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="streamerloft_live_status"><?php wp_nonce_field('streamerloft_live_status'); ?>
    <?php field('title',__('Bar title', 'streamerloft-core'),$value['title']); ?>
    <fieldset data-status-channels><legend><?php echo esc_html__('Channels', 'streamerloft-core'); ?></legend><p><?php echo esc_html__('Use a channel name or official channel URL. YouTube requires a UC channel ID.', 'streamerloft-core'); ?></p>
        <div data-status-rows><?php foreach ($value['channels'] as $index => $row) { channel_field($index, $row); } ?></div>
        <template><?php channel_field(0, defaults()['channels'][0]); ?></template>
        <button type="button" class="button" data-status-add hidden><?php echo esc_html__('Add channel', 'streamerloft-core'); ?></button>
    </fieldset>
    <div class="sl-status-fields"><?php
    select('theme',__('Theme', 'streamerloft-core'),['dark'=>__('Dark', 'streamerloft-core'),'light'=>__('Light', 'streamerloft-core')],$value['theme']);
    field('accent',__('Accent color', 'streamerloft-core'),$value['accent'],'color');
    select('position',__('Global placement', 'streamerloft-core'),['inline'=>__('Off — use block or shortcode', 'streamerloft-core'),'top'=>__('Top', 'streamerloft-core'),'bottom'=>__('Bottom', 'streamerloft-core')],$value['position']);
    ?></div>
    <p><label><input type="checkbox" name="config[hide_offline]" value="1" <?php checked($value['hide_offline']); ?>> <?php echo esc_html__('Hide when all channels are offline', 'streamerloft-core'); ?></label></p>
    <p><?php echo esc_html__('Publishing a top or bottom bar replaces the current global bar. Draft changes do not affect the website.', 'streamerloft-core'); ?></p>
    <button class="button" name="operation" value="draft"><?php echo esc_html__('Save draft', 'streamerloft-core'); ?></button>
    <p><label><input type="checkbox" name="confirm" value="yes"> <?php echo esc_html__('I confirm publishing these settings on the website.', 'streamerloft-core'); ?></label></p>
    <button class="button button-primary" name="operation" value="publish"><?php echo esc_html__('Publish', 'streamerloft-core'); ?></button> <button class="button" name="operation" value="unpublish" formnovalidate><?php echo esc_html__('Unpublish', 'streamerloft-core'); ?></button>
    </form><p><code>[streamerloft_status]</code></p>
    <?php if(config(true)){ ?><p><a class="button" target="_blank" rel="noopener" href="<?php echo esc_url(preview_link()); ?>"><?php echo esc_html__('Preview saved draft', 'streamerloft-core'); ?></a></p><?php } ?>
    <h2><?php echo esc_html__('Provider connections', 'streamerloft-core'); ?></h2><p><?php echo esc_html__('Your credentials stay encrypted on this WordPress server. Saving connections takes effect immediately. Blank secrets keep the saved value.', 'streamerloft-core'); ?></p>
    <p><a href="https://dev.twitch.tv/console/apps">Twitch</a> · <a href="https://console.cloud.google.com/apis/library/youtube.googleapis.com">YouTube Data API v3</a> · <a href="https://kick.com/settings/developer">Kick</a></p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="streamerloft_live_status"><input type="hidden" name="operation" value="credentials"><?php wp_nonce_field('streamerloft_live_status'); ?>
    <?php foreach(['twitch_id'=>__('Twitch Client ID', 'streamerloft-core'),'twitch_secret'=>__('Twitch Client Secret', 'streamerloft-core'),'youtube_key'=>__('YouTube API key', 'streamerloft-core'),'kick_id'=>__('Kick Client ID', 'streamerloft-core'),'kick_secret'=>__('Kick Client Secret', 'streamerloft-core')] as $key=>$label){
        $present=match($key){'twitch_id'=>C\credentials()['client_id']!=='','twitch_secret'=>C\credentials()['secret']!=='',default=>P\provider_secret($key)!==''}; ?>
        <label class="sl-status-field"><?php echo esc_html($label); ?><input type="<?php echo $key==='twitch_id'?'text':'password'; ?>" name="<?php echo esc_attr($key); ?>" autocomplete="new-password" value="<?php echo $key==='twitch_id'?esc_attr(C\credentials()['client_id']):''; ?>" placeholder="<?php echo esc_attr($present?__('Saved, leave blank to keep', 'streamerloft-core'):__('Not connected', 'streamerloft-core')); ?>"></label><?php } ?>
    <p><button class="button" type="submit"><?php echo esc_html__('Save connections', 'streamerloft-core'); ?></button></p></form>
    <p><?php echo esc_html__('New YouTube broadcasts are discovered hourly. Known streams are checked each minute.', 'streamerloft-core'); ?></p></div><?php
}
/** Nonce-protected private preview of a bar's saved draft; extensions link here with their own slugs. */
function preview_link(string $slug='free'): string { return wp_nonce_url(add_query_arg('streamerloft_status_preview',$slug,home_url('/')),'streamerloft_status_preview'); }
add_action('template_redirect',function(){
    if(!isset($_GET['streamerloft_status_preview']))return;
    if(!current_user_can('manage_options')||!isset($_GET['_wpnonce'])||!is_string($_GET['_wpnonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])),'streamerloft_status_preview'))wp_die(esc_html__('Private preview.', 'streamerloft-core'),'', ['response'=>403]);
    $slug=is_string($_GET['streamerloft_status_preview'])?sanitize_text_field(wp_unslash($_GET['streamerloft_status_preview'])):'';$html=bar_html($slug,true);if($html==='')wp_die(esc_html__('Status bar not found.', 'streamerloft-core'),'', ['response'=>404]);
    nocache_headers();header('X-Robots-Tag: noindex, nofollow');?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head><body><main style="max-width:1100px;margin:48px auto;padding:20px"><h1><?php echo esc_html__('Private preview — saved draft', 'streamerloft-core'); ?></h1><?php echo wp_kses($html,allowed_html()); ?></main><?php remove_all_actions('wp_footer');wp_print_footer_scripts(); ?></body></html><?php exit;
});
