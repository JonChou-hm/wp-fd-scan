<?php
if(!defined('ABSPATH'))exit;

/* ── Metabox: Launch editor + page options ── */
add_action('add_meta_boxes','lnbld_add_metaboxes');
function lnbld_add_metaboxes(){
    add_meta_box('lnbld-launch','LNBuilder','lnbld_metabox_html',['page','post'],'side','high');
}

function lnbld_metabox_html($post){
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $has=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}lnbld_pages WHERE post_id=%d",$post->ID));
    $url=admin_url('admin.php?page=lnbld-editor&post_id='.$post->ID.'&ctx=page');
    $fw  =get_post_meta($post->ID,'_lnbld_full_width',true);
    $ht  =get_post_meta($post->ID,'_lnbld_hide_title',true);
    $hh  =get_post_meta($post->ID,'_lnbld_hide_header',true);
    $hf  =get_post_meta($post->ID,'_lnbld_hide_footer',true);
    wp_nonce_field('lnbld_metabox','lnbld_metabox_nonce');
    ?>
    <div class="lnbld-mb-wrap">
      <div class="lnbld-mb-launch">
        <?php if($has):?>
        <div class="lnbld-mb-status"><span class="lnbld-mb-dot"></span> LNBuilder content active</div>
        <?php endif;?>
        <a href="<?php echo esc_url($url)?>" class="lnbld-mb-btn"><?php echo $has?'✏️ Edit with LNBuilder':'🚀 Open LNBuilder'?></a>
      </div>
      <div class="lnbld-mb-divider"></div>
      <div class="lnbld-mb-label">Page Options</div>
      <label class="lnbld-mb-toggle">
        <input type="checkbox" name="lnbld_full_width" value="1" <?php echo checked($fw,'1',false)?>>
        <div class="lnbld-mb-toggle-track"><div class="lnbld-mb-toggle-thumb"></div></div>
        <span>Full Width (no sidebar)</span>
      </label>
      <label class="lnbld-mb-toggle">
        <input type="checkbox" name="lnbld_hide_title" value="1" <?php echo checked($ht,'1',false)?>>
        <div class="lnbld-mb-toggle-track"><div class="lnbld-mb-toggle-thumb"></div></div>
        <span>Hide Page Title</span>
      </label>
      <label class="lnbld-mb-toggle">
        <input type="checkbox" name="lnbld_hide_header" value="1" <?php echo checked($hh,'1',false)?>>
        <div class="lnbld-mb-toggle-track"><div class="lnbld-mb-toggle-thumb"></div></div>
        <span>Hide Theme Header</span>
      </label>
      <label class="lnbld-mb-toggle">
        <input type="checkbox" name="lnbld_hide_footer" value="1" <?php echo checked($hf,'1',false)?>>
        <div class="lnbld-mb-toggle-track"><div class="lnbld-mb-toggle-thumb"></div></div>
        <span>Hide Theme Footer</span>
      </label>
    </div>
    <?php
    if(!wp_style_is('lnbld-metabox','registered')){
        wp_register_style('lnbld-metabox',false,[],LNBLD_VERSION); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
        wp_enqueue_style('lnbld-metabox');
        wp_add_inline_style('lnbld-metabox',
            '.lnbld-mb-wrap{font-family:-apple-system,sans-serif;font-size:13px}'.
            '.lnbld-mb-launch{text-align:center;padding:4px 0 8px}'.
            '.lnbld-mb-status{background:#f0fdf4;border:1px solid #86efac;border-radius:6px;padding:5px 10px;font-size:11px;font-weight:600;color:#166534;display:flex;align-items:center;gap:6px;margin-bottom:8px;justify-content:center}'.
            '.lnbld-mb-dot{width:7px;height:7px;border-radius:50%;background:#22c55e;flex-shrink:0}'.
            '.lnbld-mb-btn{display:block;padding:9px 14px;background:#6C63FF;color:#fff!important;border-radius:8px;text-decoration:none!important;font-size:13px;font-weight:700;text-align:center;transition:background .15s}'.
            '.lnbld-mb-btn:hover{background:#5750e3}'.
            '.lnbld-mb-divider{height:1px;background:#f0f0f5;margin:12px 0}'.
            '.lnbld-mb-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#aaa;margin-bottom:10px}'.
            '.lnbld-mb-toggle{display:flex;align-items:center;gap:10px;margin-bottom:10px;cursor:pointer;padding:6px 8px;border-radius:7px;transition:background .12s}'.
            '.lnbld-mb-toggle:hover{background:#f7f7fb}'.
            '.lnbld-mb-toggle input{display:none}'.
            '.lnbld-mb-toggle-track{width:36px;height:20px;background:#ddd;border-radius:10px;position:relative;flex-shrink:0;transition:background .2s}'.
            '.lnbld-mb-toggle-thumb{width:16px;height:16px;background:#fff;border-radius:50%;position:absolute;top:2px;left:2px;transition:left .2s;box-shadow:0 1px 3px rgba(0,0,0,.2)}'.
            '.lnbld-mb-toggle input:checked~.lnbld-mb-toggle-track{background:#6C63FF}'.
            '.lnbld-mb-toggle input:checked~.lnbld-mb-toggle-track .lnbld-mb-toggle-thumb{left:18px}'.
            '.lnbld-mb-toggle span{font-size:12px;color:#444;font-weight:500}'
        );
    }
}

/* ── Save metabox ── */
add_action('save_post','lnbld_save_metabox');
function lnbld_save_metabox($post_id){
    if(!isset($_POST['lnbld_metabox_nonce']))return;
    $lnbldNonce=sanitize_text_field(wp_unslash($_POST['lnbld_metabox_nonce']));
    if(!wp_verify_nonce($lnbldNonce,'lnbld_metabox'))return;
    if(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE)return;
    if(!current_user_can('edit_post',$post_id))return;
    foreach(['lnbld_full_width'=>'_lnbld_full_width','lnbld_hide_title'=>'_lnbld_hide_title',
             'lnbld_hide_header'=>'_lnbld_hide_header','lnbld_hide_footer'=>'_lnbld_hide_footer'] as $pk=>$mk){
        update_post_meta($post_id,$mk,isset($_POST[$pk])?'1':'');
    }
}

/* ══════════════════════════════════════════════════════
   FRONTEND PAGE OPTIONS — Applied at priority 1
   ══════════════════════════════════════════════════════ */
add_action('template_redirect','lnbld_apply_page_options',1);
function lnbld_apply_page_options(){
    if(!is_singular())return;
    $pid=get_the_ID();
    $hide_title =get_post_meta($pid,'_lnbld_hide_title',true)==='1';
    $hide_header=get_post_meta($pid,'_lnbld_hide_header',true)==='1';
    $hide_footer=get_post_meta($pid,'_lnbld_hide_footer',true)==='1';
    $full_width =get_post_meta($pid,'_lnbld_full_width',true)==='1';
    if(!$hide_title&&!$hide_header&&!$hide_footer&&!$full_width)return;

    // Header/footer hiding is shared with Single Post Templates and the
    // sitewide Settings toggle (see includes/hf.php) so all three stay
    // in sync with one nuclear-CSS implementation.
    lnbld_apply_hide_header_footer($hide_header,$hide_footer);

    /* ── Body class (full width / title only — header/footer handled above) ── */
    add_filter('body_class',function($c) use($full_width,$hide_title){
        if($full_width) $c[]='lnbld-full-width';
        if($hide_title) $c[]='lnbld-no-title';
        return $c;
    });

    /* ── CSS: nuclear selectors covering all major themes ── */
    add_action('wp_head',function() use($full_width,$hide_title,$pid){
        $page_opt_css='';

        // ── Full Width: target every possible theme wrapper ──
        if($full_width){
            $page_opt_css.='
            body.lnbld-full-width #secondary,
            body.lnbld-full-width aside,
            body.lnbld-full-width .widget-area,
            body.lnbld-full-width #sidebar,
            body.lnbld-full-width .sidebar,
            body.lnbld-full-width .ast-sidebar-wrap,
            body.lnbld-full-width .elementor-location-header~* .sidebar
            {display:none!important}

            body.lnbld-full-width,
            body.lnbld-full-width #page,
            body.lnbld-full-width #content,
            body.lnbld-full-width #primary,
            body.lnbld-full-width main,
            body.lnbld-full-width #main,
            body.lnbld-full-width .site-main,
            body.lnbld-full-width .content-area,
            body.lnbld-full-width .site-content,
            body.lnbld-full-width .ast-container,
            body.lnbld-full-width .wp-site-blocks,
            body.lnbld-full-width .is-layout-constrained
            {width:100%!important;max-width:100%!important;padding-left:0!important;padding-right:0!important;margin-left:0!important;margin-right:0!important;float:none!important;box-sizing:border-box!important}

            body.lnbld-full-width .entry-content,
            body.lnbld-full-width .page-content,
            body.lnbld-full-width article,
            body.lnbld-full-width .post,
            body.lnbld-full-width .page,
            body.lnbld-full-width .hentry,
            body.lnbld-full-width .ast-article-single
            {padding:0!important;margin:0!important;max-width:100%!important;width:100%!important}

            body.lnbld-full-width .lnbld-page{width:100%!important;max-width:100%!important}
            ';
        }

        // ── Hide Title ──
        if($hide_title){
            $page_opt_css.='
            body.lnbld-no-title .entry-title,
            body.lnbld-no-title .page-title,
            body.lnbld-no-title .post-title,
            body.lnbld-no-title h1.title,
            body.lnbld-no-title .wp-block-post-title,
            body.lnbld-no-title header.entry-header,
            body.lnbld-no-title .page-header,
            body.lnbld-no-title .ast-page-builder-template .entry-header,
            body.lnbld-no-title .entry-header .entry-title
            {display:none!important}
            ';
            // Also filter the_title in PHP
            add_filter('the_title',function($t) use($pid){
                return (is_singular()&&get_the_ID()==$pid&&in_the_loop())?''  :$t;
            });
        }

        if($page_opt_css) wp_add_inline_style('lnbld-frontend',$page_opt_css);
    },1);// priority 1 = very early, before theme styles
}
