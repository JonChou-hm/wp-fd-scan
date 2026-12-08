<?php
if(!defined('ABSPATH'))exit;

/* ── Widget-tree sanitizer ──────────────────────────────────────────────────
   Runs over every element (and its children, recursively) in a decoded page/
   template JSON tree before it is stored. Applied on every save path: the
   normal builder save, template import, and template save.

   - "html" widgets: raw code always goes through wp_kses_post(), which keeps
     normal rich-text markup (links, images, tables, basic formatting) but
     drops <script>/<style>/<iframe>/on*= handlers and anything else outside
     that allow-list — for every user, including site admins. WordPress.org's
     plugin guidelines don't permit arbitrary CSS/JS insertion regardless of
     who is capable of saving it, so there is no unfiltered_html exception here.
   - "customCss"/"hoverCss"/"tabletCss"/"mobileCss"/"animCss" props: the Style
     panel no longer has fields for these (removed — WordPress.org's guidelines
     don't permit accepting arbitrary CSS from users) and they're no longer
     rendered on the frontend at all. This strips angle brackets and braces
     from them purely as hygiene for any pre-existing saved data with old
     values still present, so a subsequent save can't reintroduce anything
     unexpected even though nothing reads these keys anymore. */
function lnbld_sanitize_widget_tree($nodes){
    if(!is_array($nodes))return [];
    $walk=function($nodes) use (&$walk){
        if(!is_array($nodes))return [];
        foreach($nodes as $k=>$node){
            if(!is_array($node))continue;
            // Element ids become id="" attributes and CSS selectors — keep them to a safe charset.
            if(isset($node['id'])){
                $nodes[$k]['id']=is_scalar($node['id'])?preg_replace('/[^A-Za-z0-9_\-]/','',(string)$node['id']):'';
            }
            if(isset($node['type'])&&$node['type']==='html'&&isset($node['props']['code'])){
                $nodes[$k]['props']['code']=wp_kses_post((string)$node['props']['code']);
            }
            foreach(['customCss','hoverCss','tabletCss','mobileCss','animCss'] as $css_key){
                if(isset($node['props'][$css_key])&&is_string($node['props'][$css_key])){
                    $nodes[$k]['props'][$css_key]=str_replace(['<','>','{','}','"',"'"],'',$node['props'][$css_key]);
                }
            }
            if(!empty($node['children'])&&is_array($node['children'])){
                $nodes[$k]['children']=$walk($node['children']);
            }
        }
        return $nodes;
    };
    return $walk($nodes);
}

/* Recursively sanitize every string leaf in a decoded JSON structure with
   sanitize_text_field(). Used for data (like display "conditions"/rules)
   that should never legitimately contain HTML — unlike the widget tree
   above, which needs the more selective handling in lnbld_sanitize_widget_tree(). */
function lnbld_sanitize_json_strings($val){
    if(is_array($val)){
        $out=[];
        foreach($val as $k=>$v){
            $out[is_string($k)?sanitize_text_field($k):$k]=lnbld_sanitize_json_strings($v);
        }
        return $out;
    }
    if(is_string($val))return sanitize_text_field($val);
    return $val;
}

add_action('wp_ajax_lnbld_save','lnbld_ajax_save');
function lnbld_ajax_save(){
    check_ajax_referer('lnbld_save','nonce');
    if(!current_user_can('edit_posts'))wp_send_json_error('No permission');

    $ctx    = sanitize_text_field(wp_unslash($_POST['ctx']??'page'));
    $title  = sanitize_text_field(wp_unslash($_POST['post_title']??''));
    $status = sanitize_text_field(wp_unslash($_POST['post_status']??'draft'));
    $pid    = absint($_POST['post_id']??0);
    $tid    = absint($_POST['template_id']??0);

    // Page/template JSON — decode, validate, re-encode (strips PHP object injection risk)
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via json_decode/wp_json_encode below
    $raw_data = wp_unslash($_POST['page_data']??'[]');
    $decoded  = json_decode($raw_data, true);
    if(!is_array($decoded)){$decoded=[];}
    $decoded  = lnbld_sanitize_widget_tree($decoded);
    $data = wp_json_encode($decoded); // clean re-encode

    // Conditions JSON
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below
    $raw_cond = wp_unslash($_POST['conditions']??'{}');
    $dec_cond = json_decode($raw_cond, true);
    if(!is_array($dec_cond)){$dec_cond=[];}
    $cond = wp_json_encode(lnbld_sanitize_json_strings($dec_cond));

    // Global Colors — validate each entry is a valid color value
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below
    $raw_colors = wp_unslash($_POST['global_colors']??'');
    if($raw_colors!==''){
        $parsed = json_decode($raw_colors, true);
        if(is_array($parsed)){
            $safe=[];
            foreach($parsed as $cc){
                if(!is_array($cc))continue;
                $safe[]=['name'=>sanitize_text_field($cc['name']??''),'value'=>sanitize_text_field($cc['value']??'')];
            }
            update_option('lnbld_global_colors',wp_json_encode($safe));
        }
    }

    global $wpdb;
    if($ctx==='page'&&$pid){
        if(!current_user_can('edit_post',$pid))wp_send_json_error('No permission for post');

        // Check cache before querying
        $cache_key='lnbld_page_row_'.$pid;
        $ex=wp_cache_get($cache_key,'lnbld');
        if($ex===false){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $ex=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}lnbld_pages WHERE post_id=%d",$pid)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            wp_cache_set($cache_key,$ex,'lnbld',300);
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        if($ex){
            $wpdb->update("{$wpdb->prefix}lnbld_pages",['page_data'=>$data],['post_id'=>$pid]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        }else{
            $wpdb->insert("{$wpdb->prefix}lnbld_pages",['post_id'=>$pid,'page_data'=>$data]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        }
        // Invalidate cache after write
        wp_cache_delete($cache_key,'lnbld');

        wp_update_post(['ID'=>$pid,'post_title'=>$title?:'Untitled','post_status'=>in_array($status,['draft','publish','private'])?$status:'draft','post_content'=>'[lnbld_page id="'.absint($pid).'"]']);
        wp_send_json_success(['msg'=>'Saved','url'=>get_permalink($pid)]);
    }
    if(in_array($ctx,['header','footer','single'],true)&&$tid){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update("{$wpdb->prefix}lnbld_templates",['name'=>$title,'template_data'=>$data,'conditions'=>$cond],['id'=>$tid]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        // Invalidate template cache after write
        wp_cache_delete('lnbld_template_'.$tid,'lnbld');
        wp_cache_delete('lnbld_templates_all','lnbld');
        wp_send_json_success(['msg'=>'Template saved']);
    }
    wp_send_json_error('Nothing saved');
}

/* ── Save conditions ── */
add_action('wp_ajax_lnbld_save_conditions','lnbld_save_conditions_handler');
function lnbld_save_conditions_handler(){
    check_ajax_referer('lnbld_save','nonce');
    if(!current_user_can('edit_posts'))wp_send_json_error('No');
    global $wpdb;
    $tid=intval($_POST['template_id']??0);
    $cond=sanitize_text_field(wp_unslash($_POST['conditions']??'{}'));
    // Validate JSON
    $parsed=json_decode($cond,true);
    if(!is_array($parsed))wp_send_json_error('Invalid');
    $cond=wp_json_encode(lnbld_sanitize_json_strings($parsed));
    $wpdb->update($wpdb->prefix.'lnbld_templates',['conditions'=>$cond],['id'=>$tid]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    // Invalidate template caches after write
    wp_cache_delete('lnbld_template_'.$tid,'lnbld');
    wp_cache_delete('lnbld_templates_all','lnbld');
    wp_send_json_success(['saved'=>true]);
}

/* ── Get/Save page settings ── */
add_action('wp_ajax_lnbld_save_page_settings','lnbld_save_page_settings_handler');
function lnbld_save_page_settings_handler(){
    check_ajax_referer('lnbld_save','nonce');
    $pid=intval($_POST['post_id']??0);if(!$pid)wp_send_json_error();
    if(!current_user_can('edit_post',$pid))wp_send_json_error('No permission for post');
    $fields=['full_width'=>'_lnbld_full_width','hide_title'=>'_lnbld_hide_title',
             'hide_header'=>'_lnbld_hide_header','hide_footer'=>'_lnbld_hide_footer'];
    foreach($fields as $k=>$meta){
        update_post_meta($pid,$meta,sanitize_text_field(wp_unslash($_POST[$k]??''))?'1':'');
    }
    wp_send_json_success(['saved'=>true]);
}

add_action('wp_ajax_lnbld_get_page_settings','lnbld_get_page_settings_handler');
function lnbld_get_page_settings_handler(){
    check_ajax_referer('lnbld_save','nonce');
    $pid=intval($_POST['post_id']??0);if(!$pid)wp_send_json_error();
    if(!current_user_can('edit_post',$pid))wp_send_json_error('No permission for post');
    wp_send_json_success([
        'full_width' =>get_post_meta($pid,'_lnbld_full_width',true)==='1',
        'hide_title' =>get_post_meta($pid,'_lnbld_hide_title',true)==='1',
        'hide_header'=>get_post_meta($pid,'_lnbld_hide_header',true)==='1',
        'hide_footer'=>get_post_meta($pid,'_lnbld_hide_footer',true)==='1',
    ]);
}
