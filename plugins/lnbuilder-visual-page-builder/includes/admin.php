<?php
if(!defined('ABSPATH'))exit;
// phpcs:disable Generic.PHP.DisallowShortOpenTag.EchoFound -- short echo tags are valid PHP 5.4+ and used throughout this admin template file
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG markup and admin-only HTML are generated internally and safe by construction

/* ── SVG Icons helper (no font dependency) ── */
function lnbld_svg($name,$size=16){
    $icons=[
        'layout'     =>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
        'edit'       =>'<path d="M7 7H6a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h9a2 2 0 0 0 2-2v-1"/><path d="M20.385 6.585a2.1 2.1 0 0 0-2.97-2.97L9 12v3h3l8.385-8.415z"/>',
        'palette'    =>'<path d="M12 21a9 9 0 1 1 0-18c4.97 0 9 3.582 9 8 0 1.06-.474 2.078-1.318 2.828-.844.75-1.989 1.172-3.182 1.172H15a2 2 0 0 0-1 3.75A1.3 1.3 0 0 1 13 21"/><circle cx="7.5" cy="10.5" r="1"/><circle cx="12" cy="7.5" r="1"/><circle cx="16.5" cy="10.5" r="1"/>',
        'player-play'=>'<path d="M7 4v16l13-8z"/>',
        'device-mobile'=>'<rect x="7" y="2" width="10" height="20" rx="2" ry="2"/><line x1="11" y1="18" x2="13" y2="18"/>',
        'settings'   =>'<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'device-desktop'=>'<rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/>',
        'device-tablet'=>'<rect x="5" y="2" width="14" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>',
        'arrow-back-up'=>'<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
        'arrow-forward-up'=>'<path d="M15 14l5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/>',
        'floppy'     =>'<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>',
        'arrow-left' =>'<line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>',
        'eye'        =>'<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'grid-dots'  =>'<circle cx="5" cy="5" r="1"/><circle cx="12" cy="5" r="1"/><circle cx="19" cy="5" r="1"/><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="19" r="1"/><circle cx="12" cy="19" r="1"/><circle cx="19" cy="19" r="1"/>',
        'sitemap'    =>'<rect x="10" y="15" width="4" height="5" rx="1"/><rect x="3" y="15" width="4" height="5" rx="1"/><rect x="17" y="15" width="4" height="5" rx="1"/><rect x="9" y="4" width="6" height="5" rx="1"/><path d="M5 17.5v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3"/><line x1="12" y1="9" x2="12" y2="14"/>',
        'template'   =>'<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/>',
        'search'     =>'<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'home'       =>'<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'grip'       =>'<circle cx="9" cy="5" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="9" cy="19" r="1"/><circle cx="15" cy="5" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="15" cy="19" r="1"/>',
        'chevron-up' =>'<polyline points="18 15 12 9 6 15"/>',
        'chevron-down'=>'<polyline points="6 9 12 15 18 9"/>',
        'copy'       =>'<rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'plus'       =>'<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'x-circle'   =>'<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>',
        'cursor'     =>'<path d="m4 4 7.07 17 2.51-7.39L21 11.07z"/>',
        'drag-drop'  =>'<rect x="3" y="8" width="5" height="5" rx="1"/><path d="M20.5 8.5c0 1.5-1.5 3-3 4.5-1.5-1.5-3-3-3-4.5a3 3 0 0 1 6 0z"/><path d="M17.5 8v9"/><path d="M12.5 15l5 5 5-5"/>',
        'file'       =>'<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
        'trash'      =>'<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'arrow-up'   =>'<line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/>',
        'arrow-down' =>'<line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/>',
    ];
    $paths=$icons[$name]??'<circle cx="12" cy="12" r="10"/>';
    return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$paths.'</svg>';
}

/* ── Early routing ── */
add_action('admin_init','lnbld_route');
function lnbld_route(){
    $pg=sanitize_text_field(wp_unslash($_GET['page']??''));
    if($pg==='lnbld-new-page'){
        if(!current_user_can('edit_posts'))wp_die('No');
        check_admin_referer('lnbld_new_page');
        $id=wp_insert_post(['post_title'=>'New Page','post_status'=>'draft','post_type'=>'page']);
        wp_safe_redirect(admin_url('admin.php?page=lnbld-editor&post_id='.$id.'&ctx=page'));exit;
    }
    if($pg==='lnbld-new-hf'){
        if(!current_user_can('edit_posts'))wp_die('No');
        check_admin_referer('lnbld_new_hf');
        $type=sanitize_text_field(wp_unslash($_GET['type']??'header'));
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $wpdb->insert($wpdb->prefix.'lnbld_templates',['name'=>ucfirst($type).' '.gmdate('d M'),'type'=>$type,'template_data'=>'[]','conditions'=>'{}']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $tid=$wpdb->insert_id;
        wp_safe_redirect(admin_url('admin.php?page=lnbld-editor&template_id='.$tid.'&ctx='.$type));exit;
    }
    if($pg==='lnbld-hf'&&isset($_GET['lnbld_toggle_tpl'])){
        if(!current_user_can('edit_posts'))wp_die('No');
        $tid=intval($_GET['lnbld_toggle_tpl']);
        check_admin_referer('lnbld_toggle_tpl_'.$tid);
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $cur=wp_cache_get('lnbld_template_status_'.$tid,'lnbld');
        if($cur===false){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $cur=$wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}lnbld_templates WHERE id=%d",$tid)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            wp_cache_set('lnbld_template_status_'.$tid,$cur,'lnbld',60);
        }
        if($cur!==null){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->update($wpdb->prefix.'lnbld_templates',['status'=>($cur==='active'?'inactive':'active')],['id'=>$tid]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }
        wp_safe_redirect(admin_url('admin.php?page=lnbld-hf'));exit;
    }

    // ── Template JSON Export (download) ──────────────────────────────────────
    if($pg==='lnbld-hf'&&isset($_GET['lnbld_export_tpl'])){
        if(!current_user_can('edit_posts'))wp_die('No');
        $tid=intval($_GET['lnbld_export_tpl']);
        check_admin_referer('lnbld_export_tpl_'.$tid);
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $tpl=wp_cache_get('lnbld_template_'.$tid,'lnbld');
        if($tpl===false){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $tpl=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}lnbld_templates WHERE id=%d",$tid)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            wp_cache_set('lnbld_template_'.$tid,$tpl,'lnbld',60);
        }
        if(!$tpl)wp_die('Template not found');
        $export=[
            'lnbld_template'=>true,'v'=>1,
            'name'=>$tpl->name,'type'=>$tpl->type,
            'template_data'=>json_decode($tpl->template_data??'[]',true),
            'conditions'=>json_decode($tpl->conditions??'{}',true),
        ];
        $filename='lnbld-tpl-'.sanitize_file_name($tpl->name).'-'.time().'.json';
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="'.esc_attr($filename).'"');
        header('X-Content-Type-Options: nosniff');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo wp_json_encode($export,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// ── Template Import AJAX ──────────────────────────────────────────────────────
add_action('wp_ajax_lnbld_import_template','lnbld_ajax_import_template');
function lnbld_ajax_import_template(){
    check_ajax_referer('lnbld_import_template','nonce');
    if(!current_user_can('edit_posts'))wp_send_json_error('No permission');
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $raw=$_POST['template']??'';
    $obj=json_decode(wp_unslash($raw),true);
    // Accept either marker: "lnbld_template" (files exported by this version
    // onward) or the older "vcb_template" (files exported before the prefix
    // rename, which people may already have saved on their computer).
    if(!$obj||(empty($obj['lnbld_template'])&&empty($obj['vcb_template'])))wp_send_json_error('Invalid template file');
    $name=sanitize_text_field($obj['name']??'Imported Template');
    $type=in_array($obj['type']??'',['header','footer','single'])?$obj['type']:'header';
    $tpl_data=is_array($obj['template_data']??null)?lnbld_sanitize_widget_tree($obj['template_data']):[];
    $data=wp_json_encode($tpl_data);
    $cond=wp_json_encode(is_array($obj['conditions']??null)?lnbld_sanitize_json_strings($obj['conditions']):[]);
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $wpdb->insert($wpdb->prefix.'lnbld_templates',[ // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        'name'=>$name,'type'=>$type,'template_data'=>$data,
        'conditions'=>$cond,'status'=>'inactive',
    ]);
    wp_send_json_success(['id'=>$wpdb->insert_id,'name'=>$name]);
}

/* ── Enqueue media + editor assets ── */
add_action('admin_enqueue_scripts','lnbld_editor_enqueue');
function lnbld_editor_enqueue($hook){
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin page check, no user data processed
    $is_editor=(strpos($hook,'lnbld-editor')!==false)||(sanitize_text_field(wp_unslash($_GET['page']??''))==='lnbld-editor');
    if(!$is_editor) return;
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    wp_enqueue_media();
    // All third-party assets are bundled with the plugin (assets/vendor) — nothing is
    // loaded from a remote CDN, so no visitor/admin request data is sent to third parties.
    wp_enqueue_style('tabler-icons',LNBLD_URL.'assets/vendor/tabler-icons/tabler-icons.min.css',[],'3.31.0');
    wp_enqueue_style('animate-css',LNBLD_URL.'assets/vendor/animate/animate.min.css',[],'4.1.1');
    wp_enqueue_style('swiper-css',LNBLD_URL.'assets/vendor/swiper/swiper-bundle.min.css',[],'11.2.10');
    wp_enqueue_style('lnbld-editor-css',LNBLD_URL.'assets/css/editor.css',[],filemtime(LNBLD_DIR.'assets/css/editor.css'));
    wp_enqueue_script('swiper-js',LNBLD_URL.'assets/vendor/swiper/swiper-bundle.min.js',[],'11.2.10',true);
    wp_enqueue_script('lnbld-editor-js',LNBLD_URL.'assets/js/editor.js',['jquery','swiper-js'],filemtime(LNBLD_DIR.'assets/js/editor.js'),true);
    wp_enqueue_script('lnbld-editor-resize',LNBLD_URL.'assets/js/editor-resize.js',[],filemtime(LNBLD_DIR.'assets/js/editor-resize.js'),true);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $ctx=sanitize_text_field(wp_unslash($_GET['ctx']??'page'));
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin page display
    $pid=intval($_GET['post_id']??0);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $tid=intval($_GET['template_id']??0);
    if($ctx==='page'&&$pid&&!current_user_can('edit_post',$pid))wp_die('No');
    global $wpdb;
    $data='[]';$etitle='';$status='draft';$cond='{}';
    if($ctx==='page'&&$pid){
        $post=get_post($pid);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if($post){$etitle=$post->post_title;$status=$post->post_status;$ck='lnbld_page_data_'.$pid;$row=wp_cache_get($ck,'lnbld');
            if($row===false){ /* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery */ $row=$wpdb->get_var($wpdb->prepare("SELECT page_data FROM {$wpdb->prefix}lnbld_pages WHERE post_id=%d",$pid)); wp_cache_set($ck,$row,'lnbld',60); }
            $data=$row??'[]';}
    }elseif(in_array($ctx,['header','footer','single'])&&$tid){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}lnbld_templates WHERE id=%d",$tid)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if($row){$etitle=$row->name;$data=$row->template_data??'[]';$cond=$row->conditions??'{}';}
    }
    $logoId=get_theme_mod('custom_logo');
    $navMenus=array_map(function($m){
        $rawItems=wp_get_nav_menu_items($m->term_id)??[];
        $items=array_map(fn($it)=>['id'=>$it->ID,'label'=>$it->title,'url'=>$it->url,'parent'=>(int)$it->menu_item_parent,'classes'=>(array)($it->classes??[])],
            is_array($rawItems)?$rawItems:[]);
        return ['id'=>$m->term_id,'slug'=>$m->slug,'name'=>$m->name,'items'=>$items];
    },wp_get_nav_menus()?:[]);
    wp_localize_script('lnbld-editor-js','LNBLD',[
        'ajaxUrl'   =>admin_url('admin-ajax.php'),
        'nonce'     =>wp_create_nonce('lnbld_save'),
        'postId'    =>$pid,'templateId'=>$tid,'ctx'=>$ctx,
        'pageData'  =>$data,'conditions'=>$cond,
        'globalColors'=>get_option('lnbld_global_colors','{"primary":"#6C63FF","secondary":"#FF6584","accent":"#43E97B","text":"#333333","bg":"#ffffff","heading":"","link":"","success":"#22c55e","warning":"#f59e0b","danger":"#ef4444","info":"#3b82f6","dark":"#111827","light":"#f3f4f6"}'),
        'globalCustomColors'=>get_option('lnbld_global_custom_colors','[]'),
        'globalTypography'=>get_option('lnbld_global_typography','{}'),
        'globalButtons'=>wp_json_encode([
            json_decode(get_option('lnbld_global_buttons','{}'),true)??[],
            json_decode(get_option('lnbld_global_buttons_2','{}'),true)??[],
            json_decode(get_option('lnbld_global_buttons_3','{}'),true)??[],
        ]),
        'postTitle' =>$etitle,'postStatus'=>$status,
        'adminUrl'  =>admin_url('admin.php?page=lnbld-builder'),
        'homeUrl'   =>home_url(),'ver'=>LNBLD_VERSION,
        'siteLogoUrl'=>$logoId?wp_get_attachment_image_url($logoId,'medium'):'',
        'siteName'  =>get_bloginfo('name'),
        'navMenus'  =>$navMenus,
    ]);
}

/* ── Hide WP chrome on editor page ── */
add_action('admin_head','lnbld_editor_head_css');
function lnbld_editor_head_css(){
    if(($GLOBALS['current_screen']->id??'')!=='admin_page_lnbld-editor') return;

    // Editor layout CSS — hides WP chrome so the builder fills the viewport
    $editor_layout_css='
    #wpcontent,#wpbody-content{padding:0!important;margin:0!important}
    #adminmenuwrap,#adminmenuback,#wpadminbar,#wpfooter,#screen-meta,#screen-meta-links,.notice,.update-nag,.updated,.error{display:none!important}
    html.wp-toolbar{padding-top:0!important}
    #wpwrap,#wpcontent,#wpbody{height:100vh;overflow:hidden;padding-top:0!important}
    #wpbody-content{min-height:100vh}
    body{overflow:hidden}';
    // lnbld-editor style handle is registered in lnbld_editor_enqueue — attach inline there
    wp_add_inline_style('lnbld-editor',$editor_layout_css);

    // Inject global CSS variables so the editor canvas preview matches the frontend.
    $gc   = json_decode(get_option('lnbld_global_colors', '{}'), true) ?? [];
    $gccu = json_decode(get_option('lnbld_global_custom_colors', '[]'), true) ?? [];
    $vars = '';
    $colorKeys = ['primary','secondary','accent','text','bg','heading','link',
                  'success','warning','danger','info','dark','light'];
    foreach($colorKeys as $k){
        $cv=lnbld_css_color($gc[$k]??'');
        if($cv) $vars .= '--lnbld-'.esc_attr($k).':'.$cv.';';
    }
    foreach($gccu as $cc){
        if(empty($cc['name'])||empty($cc['value'])) continue;
        $cv=lnbld_css_color($cc['value']);
        if(!$cv)continue;
        $vars .= '--lnbld-'.sanitize_title($cc['name']).':'.$cv.';';
    }
    if($vars) wp_add_inline_style('lnbld-editor','#lnbld-canvas,:root{'.$vars.'}');

    // Global typography rules so headings/body fonts match the frontend
    $typo = json_decode(get_option('lnbld_global_typography', '{}'), true) ?? [];
    $tCss = '.lnbld-canvas{';
    $bodyFf=lnbld_css_font($typo['body']['fontFamily']??'');
    if($bodyFf) $tCss.='font-family:'.$bodyFf.',sans-serif;';
    if(!empty($typo['body']['fontSize'])) $tCss.='font-size:'.intval($typo['body']['fontSize']).'px;';
    $bodyCol=lnbld_css_color($typo['body']['color']??'');
    if($bodyCol) $tCss.='color:'.$bodyCol.';';
    $tCss.='}';
    foreach(['h1','h2','h3','h4','h5','h6'] as $ht){
        if(empty($typo[$ht])) continue;
        $t=$typo[$ht];
        $r='.lnbld-canvas '.$ht.',#lnbld-canvas '.$ht.'{';
        $hFf=lnbld_css_font($t['fontFamily']??'');
        if($hFf) $r.='font-family:'.$hFf.',sans-serif;';
        if(!empty($t['fontSize'])) $r.='font-size:'.intval($t['fontSize']).'px;';
        if(!empty($t['fontWeight'])) $r.='font-weight:'.intval($t['fontWeight']).';';
        $hCol=lnbld_css_color($t['color']??'');
        if($hCol) $r.='color:'.$hCol.';';
        $hLh=lnbld_css_val($t['lineHeight']??'');
        if($hLh) $r.='line-height:'.$hLh.';';
        $r.='}';
        $tCss.=$r;
    }
    if(strlen($tCss)>20) wp_add_inline_style('lnbld-editor',$tCss);
}

/* ── Panel resize (drag handles between left / canvas / right columns) ──
   JS lives in assets/js/editor-resize.js, enqueued from lnbld_editor_enqueue(). */

/* ── Editor page callback ── */
function lnbld_editor_page_cb(){
    if(!current_user_can('edit_posts'))wp_die('No');
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $ctx=sanitize_text_field(wp_unslash($_GET['ctx']??'page'));
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin page display
    $pid=intval($_GET['post_id']??0);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $tid=intval($_GET['template_id']??0);
    if($ctx==='page'&&$pid&&!current_user_can('edit_post',$pid))wp_die('No');
    global $wpdb;
    $etitle='';$status='draft';
    if($ctx==='page'&&$pid){$post=get_post($pid);if($post){$etitle=$post->post_title;$status=$post->post_status;}}
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    elseif(in_array($ctx,['header','footer','single'])&&$tid){$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}lnbld_templates WHERE id=%d",$tid));if($row)$etitle=$row->name;} // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $ctx_label=['page'=>'Page Builder','header'=>'Header Builder','footer'=>'Footer Builder','single'=>'Single Post Template'][$ctx]??'Builder';
    // SVG aliases for readability
    $svg=fn($n,$s=16)=>lnbld_svg($n,$s);
    ?>
<div id="app">
<!-- TOPBAR -->
<div id="topbar">
  <div class="tb-logo"><?php echo $svg('layout',20)?><span>LNBuilder</span></div>
  <div class="tb-ctx"><?php echo $svg('file',13)?> <?php echo esc_html($ctx_label)?></div>
  <input id="tb-title" type="text" value="<?php echo esc_attr($etitle)?>" placeholder="Page title…">
  <div class="tb-mid">
    <div class="mode-toggle">
      <button class="mode-btn on" data-m="edit"    data-lnbld-click="setMode" data-lnbld-click-arg="edit"><?php echo $svg('edit',14)?> <span>Edit</span></button>
      <button class="mode-btn"   data-m="preview"  data-lnbld-click="setMode" data-lnbld-click-arg="preview"><?php echo $svg('eye',14)?> <span>Preview</span></button>
    </div>
  </div>
  <div class="tb-right">
    <div class="vp-btns">
      <button class="vp-btn on" data-vp="desktop" data-lnbld-click="setVP" data-lnbld-click-arg="desktop" title="Desktop"><?php echo $svg('device-desktop',18)?></button>
      <button class="vp-btn" data-vp="tablet"  data-lnbld-click="setVP" data-lnbld-click-arg="tablet"  title="Tablet"><?php echo $svg('device-tablet',18)?></button>
      <button class="vp-btn" data-vp="mobile"  data-lnbld-click="setVP" data-lnbld-click-arg="mobile"  title="Mobile"><?php echo $svg('device-mobile',18)?></button>
    </div>
    <div class="tb-sep"></div>
    <button class="vp-btn" data-lnbld-click="undo" title="Undo (Ctrl+Z)"><?php echo $svg('arrow-back-up',18)?></button>
    <button class="vp-btn" data-lnbld-click="redo" title="Redo (Ctrl+Y)"><?php echo $svg('arrow-forward-up',18)?></button>
    <div class="tb-sep"></div>
    <!-- Export / Import -->
    <button class="vp-btn" data-lnbld-click="exportPage" title="Export page as JSON file" style="font-size:10px;font-weight:700;padding:0 8px;width:auto">⬇ Export</button>
    <button class="vp-btn" data-lnbld-click="importSection" title="Import section or full page from JSON" style="font-size:10px;font-weight:700;padding:0 8px;width:auto">⬆ Import</button>
    <div class="tb-sep"></div>
    <?php if($ctx==='page'):?>
    <!-- Page Settings -->
    <div style="position:relative">
      <button class="vp-btn" id="tb-pgsettings-btn" data-lnbld-click="togglePageSettings" title="Page Settings">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
      </button>
      <div id="tb-pgsettings-popup" class="pgsettings-popup" style="display:none">
        <div class="pgsettings-title">Page Settings</div>
        <div class="pgsettings-row" id="pgs-full_width" data-lnbld-click="pgToggle" data-lnbld-click-arg="full_width">
          <div class="pgs-toggle-wrap"><div class="pgs-track"><div class="pgs-thumb"></div></div></div>
          <div class="pgs-info"><span class="pgs-lbl">Full Width</span><span class="pgs-desc">Remove sidebar, expand to full width</span></div>
        </div>
        <div class="pgsettings-row" id="pgs-hide_title" data-lnbld-click="pgToggle" data-lnbld-click-arg="hide_title">
          <div class="pgs-toggle-wrap"><div class="pgs-track"><div class="pgs-thumb"></div></div></div>
          <div class="pgs-info"><span class="pgs-lbl">Hide Page Title</span><span class="pgs-desc">Remove H1 title from theme</span></div>
        </div>
        <div class="pgsettings-row" id="pgs-hide_header" data-lnbld-click="pgToggle" data-lnbld-click-arg="hide_header">
          <div class="pgs-toggle-wrap"><div class="pgs-track"><div class="pgs-thumb"></div></div></div>
          <div class="pgs-info"><span class="pgs-lbl">Hide Theme Header</span><span class="pgs-desc">Hide site header on this page</span></div>
        </div>
        <div class="pgsettings-row" id="pgs-hide_footer" data-lnbld-click="pgToggle" data-lnbld-click-arg="hide_footer">
          <div class="pgs-toggle-wrap"><div class="pgs-track"><div class="pgs-thumb"></div></div></div>
          <div class="pgs-info"><span class="pgs-lbl">Hide Theme Footer</span><span class="pgs-desc">Hide site footer on this page</span></div>
        </div>
        <div class="pgsettings-footer"><button data-lnbld-click="savePageSettings" class="pgs-save-btn">Save Settings</button></div>
      </div>
    </div>
    <select id="tb-status" class="tb-sel">
      <option value="draft"   <?php selected($status,'draft'  )?>>Draft</option>
      <option value="publish" <?php selected($status,'publish')?>>Published</option>
      <option value="private" <?php selected($status,'private')?>>Private</option>
    </select>
    <?php endif;?>
    <button class="tb-btn green" data-lnbld-click="save"><?php echo $svg('floppy',15)?> <span>Save</span></button>
    <a class="tb-btn" href="<?php echo esc_url(admin_url('admin.php?page=lnbld-builder'))?>" title="Back"><?php echo $svg('arrow-left',15)?></a>
  </div>
</div>

<!-- WORKSPACE -->
<div id="workspace">
  <!-- LEFT PANEL -->
  <div id="left-panel">
    <div class="lp-tabs">
      <button class="lp-tab on" data-lt="elems" data-lnbld-click="setLP" data-lnbld-click-arg="elems"><?php echo $svg('grid-dots',18)?><span>Elements</span></button>
      <button class="lp-tab"    data-lt="nav"   data-lnbld-click="setLP" data-lnbld-click-arg="nav"><?php echo $svg('sitemap',18)?><span>Navigator</span></button>
      <button class="lp-tab"    data-lt="tmpl"  data-lnbld-click="setLP" data-lnbld-click-arg="tmpl"><?php echo $svg('template',18)?><span>Templates</span></button>
    </div>
    <div class="lp-pane" id="lp-elems">
      <div class="lp-search"><?php echo $svg('search',15)?><input id="elem-search" placeholder="Search elements…" data-lnbld-input="searchElems" data-lnbld-input-pass="value"></div>
      <div id="elem-list"><?php echo lnbld_elem_panel()?></div>
    </div>
    <div class="lp-pane hidden" id="lp-nav">
      <div class="nav-hint"><?php echo $svg('cursor',14)?> Click elements on canvas</div>
      <div id="nav-tree"></div>
    </div>
    <div class="lp-pane hidden" id="lp-tmpl">
      <div class="tmpl-section-title">Starter Templates</div>
      <?php foreach(['blank'=>'Blank','landing'=>'Landing Page','portfolio'=>'Portfolio','services'=>'Services','about'=>'About Us','contact'=>'Contact'] as $k=>$v):?>
      <button class="tmpl-btn" data-lnbld-click="loadTmpl" data-lnbld-click-arg="<?php echo esc_attr($k)?>"><?php echo $svg('file',14)?> <?php echo esc_html($v)?></button>
      <?php endforeach;?>

      <div class="tmpl-section-title" style="margin-top:20px">Global Colors</div>
      <div id="global-colors-wrap">
        <div class="global-color-row">
          <input class="global-color-name" value="primary" data-lnbld-blur="renameGlobalColor" data-lnbld-blur-arg="primary" data-lnbld-blur-pass="value">
          <input type="color" value="#6C63FF" id="gc_primary" data-lnbld-input="setGlobal" data-lnbld-input-arg="primary" data-lnbld-input-pass="value">
          <input type="text" value="#6C63FF" maxlength="7" data-lnbld-input="ui.gcHex" data-lnbld-input-arg="primary">
          <button data-lnbld-click="removeGlobalColor" data-lnbld-click-arg="primary" class="lnbld-adm-danger-btn">✕</button>
        </div>
        <div class="global-color-row">
          <input class="global-color-name" value="secondary" data-lnbld-blur="renameGlobalColor" data-lnbld-blur-arg="secondary" data-lnbld-blur-pass="value">
          <input type="color" value="#FF6584" id="gc_secondary" data-lnbld-input="setGlobal" data-lnbld-input-arg="secondary" data-lnbld-input-pass="value">
          <input type="text" value="#FF6584" maxlength="7" data-lnbld-input="ui.gcHex" data-lnbld-input-arg="secondary">
          <button data-lnbld-click="removeGlobalColor" data-lnbld-click-arg="secondary" class="lnbld-adm-danger-btn">✕</button>
        </div>
        <div class="global-color-row">
          <input class="global-color-name" value="accent" data-lnbld-blur="renameGlobalColor" data-lnbld-blur-arg="accent" data-lnbld-blur-pass="value">
          <input type="color" value="#43E97B" id="gc_accent" data-lnbld-input="setGlobal" data-lnbld-input-arg="accent" data-lnbld-input-pass="value">
          <input type="text" value="#43E97B" maxlength="7" data-lnbld-input="ui.gcHex" data-lnbld-input-arg="accent">
          <button data-lnbld-click="removeGlobalColor" data-lnbld-click-arg="accent" class="lnbld-adm-danger-btn">✕</button>
        </div>
        <button data-lnbld-click="addGlobalColor" style="width:100%;margin-top:8px;padding:7px;border:1.5px dashed #6C63FF;background:transparent;color:#6C63FF;border-radius:7px;font-size:12px;font-weight:700;cursor:pointer">+ Add Color</button>
      </div>

      <?php if(in_array($ctx,['header','footer','single'])):
        $cond_label=['header'=>'header','footer'=>'footer','single'=>'single post template'][$ctx]??$ctx;
      ?>
      <div class="tmpl-section-title" style="margin-top:20px">Display Conditions</div>
      <div id="conditions-wrap">
        <div class="rp-note" style="margin-bottom:10px">Choose where this <?php echo esc_html($cond_label)?> is shown.<?php echo $ctx==='single'?' Single Post Templates only ever apply to blog posts — never Pages — so rules here narrow down which posts (e.g. a specific Category or Tag) rather than which post type.':''?></div>
        <?php if($ctx==='single'):?>
        <div id="single-tpl-options-wrap" style="margin-bottom:14px"></div>
        <?php endif;?>
        <div id="conditions-include-list"></div>
        <button data-lnbld-click="addCondition" data-lnbld-click-arg="include" class="cond-add-btn">+ Add Include Rule</button>
        <div style="margin-top:12px;font-size:11px;font-weight:700;color:#e24b4a;text-transform:uppercase;letter-spacing:.05em">Exclude (hide on)</div>
        <div id="conditions-exclude-list" style="margin-top:6px"></div>
        <button data-lnbld-click="addCondition" data-lnbld-click-arg="exclude" class="cond-add-btn" style="border-color:#e24b4a;color:#e24b4a">+ Add Exclude Rule</button>
        <button data-lnbld-click="saveConditions" style="width:100%;margin-top:14px;padding:9px;background:#6C63FF;color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:700;cursor:pointer">Save Conditions</button>
      </div>
      <?php endif;?>
    </div>
  </div><!-- /left-panel -->

  <!-- RESIZE HANDLE: left panel ↔ canvas -->
  <div class="lnbld-resize-handle" id="rh-left" title="Drag to resize"></div>

  <!-- CANVAS -->
  <div id="canvas-wrap">
    <div id="canvas-bar">
      <span id="breadcrumb"><?php echo $svg('home',13)?> Canvas</span>
      <div id="canvas-bar-r"><span id="el-count">0 elements</span><span id="save-status"></span></div>
    </div>
    <div id="canvas-scroll">
      <div id="canvas-frame">
        <div id="canvas" class="vp-desktop"
          data-lnbld-dragover="dragOver" data-lnbld-dragover-pass="event" data-lnbld-drop="drop" data-lnbld-drop-pass="event" data-lnbld-dragleave="dragLeave" data-lnbld-dragleave-pass="event"
          data-lnbld-click="canvasClick" data-lnbld-click-pass="event">
          <div id="canvas-empty"><?php echo $svg('drag-drop',48)?><p>Drag elements here to start building</p></div>
        </div>
      </div>
    </div>
  </div><!-- /canvas-wrap -->

  <!-- RESIZE HANDLE: canvas ↔ right panel -->
  <div class="lnbld-resize-handle" id="rh-right" title="Drag to resize"></div>

  <!-- RIGHT PANEL -->
  <div id="right-panel">
    <div class="rp-tabs">
      <button class="rp-tab on"  data-rt="content"    data-lnbld-click="setRP" data-lnbld-click-arg="content"    title="Content"><?php echo $svg('edit',16)?><span>Content</span></button>
      <button class="rp-tab"     data-rt="layout"     data-lnbld-click="setRP" data-lnbld-click-arg="layout"     title="Layout"><?php echo $svg('layout',16)?><span>Layout</span></button>
      <button class="rp-tab"     data-rt="style"      data-lnbld-click="setRP" data-lnbld-click-arg="style"      title="Style"><?php echo $svg('palette',16)?><span>Style</span></button>
      <button class="rp-tab"     data-rt="motion"     data-lnbld-click="setRP" data-lnbld-click-arg="motion"     title="Motion"><?php echo $svg('player-play',16)?><span>Motion</span></button>
      <button class="rp-tab"     data-rt="responsive" data-lnbld-click="setRP" data-lnbld-click-arg="responsive" title="Responsive"><?php echo $svg('device-mobile',16)?><span>Resp</span></button>
      <button class="rp-tab"     data-rt="advanced"   data-lnbld-click="setRP" data-lnbld-click-arg="advanced"   title="Advanced"><?php echo $svg('settings',16)?><span>Adv</span></button>
    </div>
    <div id="rp-body"><div class="no-sel"><?php echo $svg('cursor',36)?><p>Click any element to edit</p></div></div>
  </div>
</div>
</div>
<?php
}

/* ── Admin Menu ── */
add_action('admin_menu','lnbld_menus');
function lnbld_menus(){
    add_menu_page('LNBuilder',__('LNBuilder','lnbuilder-visual-page-builder'),'edit_posts','lnbld-builder','lnbld_dashboard','dashicons-layout',80);
    add_submenu_page('lnbld-builder',__('All Pages','lnbuilder-visual-page-builder'),__('All Pages','lnbuilder-visual-page-builder'),'edit_posts','lnbld-builder','lnbld_dashboard');
    add_submenu_page('lnbld-builder',__('New Page','lnbuilder-visual-page-builder'),__('+ New Page','lnbuilder-visual-page-builder'),'edit_posts','lnbld-new-page','__return_null');
    add_submenu_page('lnbld-builder',__('Theme Templates','lnbuilder-visual-page-builder'),__('Theme Templates','lnbuilder-visual-page-builder'),'edit_posts','lnbld-hf','lnbld_hf_page');
    add_submenu_page('lnbld-builder',__('Global Styles','lnbuilder-visual-page-builder'),'🎨 '.__('Global Styles','lnbuilder-visual-page-builder'),'edit_theme_options','lnbld-global-styles','lnbld_global_styles_page');
    add_submenu_page('lnbld-builder',__('Form Submissions','lnbuilder-visual-page-builder'),__('Form Submissions','lnbuilder-visual-page-builder'),'edit_posts','lnbld-form-submissions','lnbld_submissions_page');
    add_submenu_page('lnbld-builder',__('Settings','lnbuilder-visual-page-builder'),__('Settings','lnbuilder-visual-page-builder'),'manage_options','lnbld-settings','lnbld_settings_page');
    add_submenu_page(null,__('LNBuilder Editor','lnbuilder-visual-page-builder'),__('Editor','lnbuilder-visual-page-builder'),'edit_posts','lnbld-editor','lnbld_editor_page_cb');
    add_submenu_page(null,__('New HF','lnbuilder-visual-page-builder'),__('New HF','lnbuilder-visual-page-builder'),'edit_posts','lnbld-new-hf','__return_null');
}

function lnbld_elem_panel(){
    $cats=[
        'Containers'=>[['container','Container'],['row','Row'],['column','Column'],['grid','Grid'],['flex','Flexbox'],['section','Section'],['divwrap','Div Block']],
        'Multi-Column'=>[['col-2','2 Equal'],['col-3','3 Equal'],['col-4','4 Equal'],['col-12','1/3 + 2/3'],['col-13','¼ + ¾'],['col-31','¾ + ¼']],
        'Heroes & Sliders'=>[['hero','Hero Banner'],['slider','Hero Slider'],['carousel','Carousel'],['logo-slider','Logo Slider'],['testimonial-slider','Testimonials'],['image-slider','Image Slider'],['image-carousel','Image Carousel']],
        'Cards'=>[['img-card','Image Card'],['team-card','Team Card']],
        'Basic Elements'=>[['heading','Heading'],['text','Text'],['button','Button'],['image','Image'],['icon','Icon'],['icon-box','Icon Heading &amp; Description'],['divider','Divider'],['spacer','Spacer'],['list','Icon List'],['quote','Quote'],['badge','Badge']],
        'Media'=>[['video','Video'],['gallery','Gallery'],['audio','Audio'],['map','Map']],
        'Interactive'=>[['tabs','Tabs'],['accordion','Accordion'],['countdown','Countdown'],['progress','Progress'],['counter','Counter']],
        'Navigation'=>[['navbar','Navbar'],['breadcrumb','Breadcrumb'],['social','Social Links']],
        'Forms'=>[['input','Input'],['form','Contact Form'],['newsletter','Newsletter'],['search','Search']],
        'WordPress'=>[['wp-posts','Recent Posts'],['wp-logo','Site Logo']],
        'Single Post Elements'=>[['post-title','Post Title'],['post-featured-image','Featured Image'],['post-meta','Post Meta'],['post-categories','Categories'],['post-tags','Tags'],['post-content','Post Content'],['related-posts','Related Posts']],
    ];
    // Emoji icons as fallback (always render)
    $emoji=['container'=>'▣','row'=>'≡','column'=>'⋮','grid'=>'⊞','flex'=>'⊟','section'=>'▭','divwrap'=>'<>',
        'col-2'=>'||','col-3'=>'|||','col-4'=>'||||','col-12'=>'|⊞','col-13'=>'|⊟','col-31'=>'⊟|',
        'hero'=>'★','slider'=>'▶','carousel'=>'◎','logo-slider'=>'⬡','testimonial-slider'=>'"','image-slider'=>'🖼','image-carousel'=>'▦',
        'heading'=>'H','text'=>'¶','button'=>'⬚','image'=>'⬜','icon'=>'✦','icon-box'=>'❖','divider'=>'—','spacer'=>'↕','list'=>'☰',
        'quote'=>'❝','badge'=>'⬭','video'=>'▷','gallery'=>'⊞','audio'=>'♪','map'=>'◉','tabs'=>'⊟','accordion'=>'☰',
        'countdown'=>'⏱','progress'=>'▬','counter'=>'#','navbar'=>'≡','breadcrumb'=>'›','social'=>'◎',
        'input'=>'▱','form'=>'📋','newsletter'=>'✉','search'=>'🔍','wp-posts'=>'📄','wp-logo'=>'⬡',
        'post-title'=>'T','post-featured-image'=>'🖼','post-meta'=>'◷','post-categories'=>'▤','post-tags'=>'#','post-content'=>'¶','related-posts'=>'▦',
    ];
    $col_presets=['col-2','col-3','col-4','col-12','col-13','col-31'];
    $col_bars=['col-2'=>[[1,1]],'col-3'=>[[1,1,1]],'col-4'=>[[1,1,1,1]],'col-12'=>[[1,2]],'col-13'=>[[1,3]],'col-31'=>[[3,1]]];
    $h='';
    foreach($cats as $cat=>$items){
        $h.='<div class="elem-cat-label">'.$cat.'</div><div class="elem-grid">';
        foreach($items as $it){
            $type=$it[0];$label=$it[1];
            if(in_array($type,$col_presets)){
                $bars=implode('',array_map(fn($r)=>'<div class="col-preview-bar" style="flex:'.$r.'"></div>',$col_bars[$type][0]));
                $h.='<div class="elem-item col-preset-item" draggable="true" data-type="'.$type.'" title="'.$label.'"><div class="col-preview">'.$bars.'</div><span>'.$label.'</span></div>';
            } else {
                $ico=esc_html($emoji[$type]??'•');
                $h.='<div class="elem-item" draggable="true" data-type="'.$type.'" title="'.$label.'"><span class="elem-ico">'.$ico.'</span><span>'.$label.'</span></div>';
            }
        }
        $h.='</div>';
    }
    return $h;
}

/* ── Dashboard ── */
function lnbld_dashboard(){
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    $rows=wp_cache_get('lnbld_pages_list','lnbld');
    if($rows===false){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $rows=$wpdb->get_results("SELECT v.post_id,p.post_title,p.post_status,v.updated_at FROM {$wpdb->prefix}lnbld_pages v LEFT JOIN {$wpdb->posts} p ON p.ID=v.post_id WHERE p.post_status!='trash' ORDER BY v.updated_at DESC"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        wp_cache_set('lnbld_pages_list',$rows,'lnbld',60);
    }
    $total=count($rows);
    $published=count(array_filter($rows,fn($r)=>$r->post_status==='publish'));
    $drafts=$total-$published;
    ?>
<div class="wrap lnbld-admin">

  <!-- Header -->
  <div class="adm-hdr">
    <div class="adm-logo">
      <span class="dashicons dashicons-layout"></span>
      LNBuilder
      <em>v4</em>
    </div>
    <div style="display:flex;gap:8px;align-items:center">
      <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-hf'))?>" class="adm-btn">
        &#9635; <?php esc_html_e('Theme Templates','lnbuilder-visual-page-builder')?>
      </a>
      <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-settings'))?>" class="adm-btn">
        &#9881; <?php esc_html_e('Settings','lnbuilder-visual-page-builder')?>
      </a>
      <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-new-page'),'lnbld_new_page'))?>" class="adm-btn primary">
        + <?php esc_html_e('New Page','lnbuilder-visual-page-builder')?>
      </a>
    </div>
  </div>

  <!-- Stats -->
  <div class="adm-stats">
    <div class="adm-stat-card">
      <div class="adm-stat-icon purple">&#9639;</div>
      <div>
        <div class="adm-stat-val"><?php echo esc_html($total)?></div>
        <div class="adm-stat-lbl"><?php esc_html_e('Total Pages','lnbuilder-visual-page-builder')?></div>
      </div>
    </div>
    <div class="adm-stat-card">
      <div class="adm-stat-icon green">&#10003;</div>
      <div>
        <div class="adm-stat-val"><?php echo esc_html($published)?></div>
        <div class="adm-stat-lbl"><?php esc_html_e('Published','lnbuilder-visual-page-builder')?></div>
      </div>
    </div>
    <div class="adm-stat-card">
      <div class="adm-stat-icon pink">&#9998;</div>
      <div>
        <div class="adm-stat-val"><?php echo esc_html($drafts)?></div>
        <div class="adm-stat-lbl"><?php esc_html_e('Drafts','lnbuilder-visual-page-builder')?></div>
      </div>
    </div>
    <div class="adm-stat-card">
      <div class="adm-stat-icon purple">&#9643;</div>
      <div>
        <?php
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $lnbld_tpl_count=count($wpdb->get_results("SELECT id FROM {$wpdb->prefix}lnbld_templates"));
        ?>
        <div class="adm-stat-val"><?php echo esc_html($lnbld_tpl_count)?></div>
        <div class="adm-stat-lbl"><?php esc_html_e('Templates','lnbuilder-visual-page-builder')?></div>
      </div>
    </div>
  </div>

  <!-- Section header -->
  <div class="adm-section-hdr">
    <div class="adm-section-title"><?php esc_html_e('All Pages','lnbuilder-visual-page-builder')?></div>
    <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-new-page'),'lnbld_new_page'))?>" class="adm-btn primary sm">+ <?php esc_html_e('New Page','lnbuilder-visual-page-builder')?></a>
  </div>

  <?php if(empty($rows)): ?>
  <div class="adm-empty">
    <span class="dashicons dashicons-layout"></span>
    <h2><?php esc_html_e('No pages yet','lnbuilder-visual-page-builder')?></h2>
    <p><?php esc_html_e('Start building by creating your first LNBuilder page.','lnbuilder-visual-page-builder')?></p>
    <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-new-page'),'lnbld_new_page'))?>" class="adm-btn primary">
      + <?php esc_html_e('Create First Page','lnbuilder-visual-page-builder')?>
    </a>
  </div>
  <?php else: ?>
  <div class="adm-grid">
    <?php foreach($rows as $r): ?>
    <div class="adm-card">
      <div class="adm-thumb">
        <span class="dashicons dashicons-admin-page"></span>
      </div>
      <div class="adm-info">
        <div class="adm-title"><?php echo esc_html($r->post_title?:'Untitled Page')?></div>
        <div class="adm-meta">
          <span class="adm-badge <?php echo esc_attr($r->post_status)?>"><?php echo esc_html(ucfirst($r->post_status))?></span>
          <span>Updated <?php echo esc_html(gmdate('M j, Y',strtotime($r->updated_at)))?></span>
        </div>
      </div>
      <div class="adm-actions">
        <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-editor&post_id='.$r->post_id.'&ctx=page'))?>" class="adm-btn sm primary">
          &#9998; Edit
        </a>
        <a href="<?php echo esc_url(get_permalink($r->post_id))?>" class="adm-btn sm" target="_blank">
          &#128279; View
        </a>
        <a href="<?php echo esc_url(admin_url('post.php?post='.$r->post_id.'&action=edit'))?>" class="adm-btn sm" style="margin-left:auto" title="WP Edit">
          WP
        </a>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php
}

/* ── Form Submissions page ── */
function lnbld_submissions_page(){
    global $wpdb;
    $table=$wpdb->prefix.'lnbld_form_submissions';

    // Handle delete
    if(isset($_POST['lnbld_del_submission'])&&check_admin_referer('lnbld_submissions')){
        if(current_user_can('edit_posts')){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->delete($table,['id'=>intval($_POST['lnbld_del_submission'])]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            echo '<div class="notice notice-success"><p>&#10003; Submission deleted.</p></div>';
        }
    }

    // Handle CSV export
    if(isset($_GET['lnbld_export'])&&check_admin_referer('lnbld_export_submissions','_wpnonce')){
        // Table name is built from $wpdb->prefix — not user input. esc_sql() used as extra safety.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        $rows=$wpdb->get_results('SELECT * FROM '.esc_sql($table).' ORDER BY created_at DESC');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=form-submissions-'.gmdate('Y-m-d').'.csv');
        $out=fopen('php://output','w');
        // Pass all CSV args explicitly: omitting $escape is deprecated since PHP 8.4 (still the case in 8.6).
        fputcsv($out,['ID','Form','Page','Submitted At','IP','Data'],',','"','\\');
        foreach($rows as $r){
            $data=json_decode($r->submission,true);
            $flat='';
            if(is_array($data)){
                foreach($data as $k=>$v)$flat.=$k.': '.(is_scalar($v)?$v:wp_json_encode($v))."\n";
            }
            fputcsv($out,[$r->id,$r->form_name,get_the_title($r->post_id),$r->created_at,$r->ip,$flat],',','"','\\');
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose($out);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV sent before this point, exiting cleanly
        wp_die();
    }

    // Filter by form name / post
    $where='1=1';$params=[];
    if(!empty($_GET['post_id'])){
        $where.=' AND post_id=%d';$params[]=intval($_GET['post_id']);
    }

    $perPage=20;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $paged=max(1,intval($_GET['paged']??1));
    $offset=($paged-1)*$perPage;

    // Table name and safe $where clause built from sanitized values above;
    // $table is always $wpdb->prefix.'lnbld_form_submissions'.
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $sqlCount="SELECT COUNT(*) FROM {$table} WHERE {$where}";
    $sqlRows="SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";

    if($params){
        $total=$wpdb->get_var($wpdb->prepare($sqlCount,$params)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows=$wpdb->get_results($wpdb->prepare($sqlRows,array_merge($params,[$perPage,$offset]))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }else{
        $total=$wpdb->get_var($wpdb->prepare($sqlRows,[$perPage,$offset])?:$sqlCount); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $total=$wpdb->get_var($sqlCount); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows=$wpdb->get_results($wpdb->prepare($sqlRows,[$perPage,$offset])); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }
    // phpcs:enable
    $totalPages=max(1,ceil($total/$perPage));
    ?>
<div class="wrap lnbld-admin">
  <div class="adm-hdr">
    <div class="adm-logo">
      <span class="dashicons dashicons-email-alt"></span>
      Form Submissions
    </div>
    <div style="display:flex;gap:8px;align-items:center">
      <a href="<?php echo esc_url(wp_nonce_url(add_query_arg('lnbld_export','1'),'lnbld_export_submissions'))?>" class="adm-btn">
        &#8595; Export CSV
      </a>
      <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-builder'))?>" class="adm-btn">&#8592; Back to Pages</a>
    </div>
  </div>

  <div class="adm-stats">
    <div class="adm-stat-card">
      <div class="adm-stat-icon purple">&#9993;</div>
      <div>
        <div class="adm-stat-val"><?php echo intval($total)?></div>
        <div class="adm-stat-lbl">Total Submissions</div>
      </div>
    </div>
  </div>

  <?php if(empty($rows)): ?>
  <div class="adm-empty">
    <span class="dashicons dashicons-email-alt"></span>
    <h2>No submissions yet</h2>
    <p>Form submissions will appear here once visitors submit a form built with LNBuilder.</p>
  </div>
  <?php else: ?>
  <table class="widefat striped" style="margin:0 32px;width:calc(100% - 64px)">
    <thead>
      <tr>
        <th style="width:60px">ID</th>
        <th>Form</th>
        <th>Page</th>
        <th>Submitted Data</th>
        <th style="width:140px">Date</th>
        <th style="width:120px">IP</th>
        <th style="width:60px"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach($rows as $r):
        $data=json_decode($r->submission,true);
      ?>
      <tr>
        <td>#<?php echo intval($r->id)?></td>
        <td><strong><?php echo esc_html($r->form_name?:'Form')?></strong></td>
        <td>
          <?php if($r->post_id): ?>
            <a href="<?php echo esc_url(get_permalink($r->post_id))?>" target="_blank"><?php echo esc_html(get_the_title($r->post_id))?></a>
          <?php else: ?>
            &mdash;
          <?php endif; ?>
        </td>
        <td>
          <?php if(is_array($data)): ?>
            <div style="max-width:420px">
              <?php foreach($data as $k=>$v): ?>
                <div style="font-size:12px;margin-bottom:2px"><strong><?php echo esc_html($k)?>:</strong> <?php echo esc_html(is_string($v)?(strlen($v)>120?substr($v,0,120).'…':$v):wp_json_encode($v))?></div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            &mdash;
          <?php endif; ?>
        </td>
        <td><?php echo esc_html(gmdate('M j, Y g:ia',strtotime($r->created_at)))?></td>
        <td><?php echo esc_html($r->ip)?></td>
        <td>
          <form method="post" data-lnbld-submit="ui.confirm" data-lnbld-submit-arg="Delete this submission?">
            <?php wp_nonce_field('lnbld_submissions'); ?>
            <button type="submit" name="lnbld_del_submission" value="<?php echo intval($r->id)?>" class="adm-btn sm" style="color:#e24b4a">
              &#128465;
            </button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <?php if($totalPages>1): ?>
  <div style="margin:16px 32px;display:flex;gap:6px">
    <?php for($i=1;$i<=$totalPages;$i++): ?>
      <a href="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo esc_url(add_query_arg('paged',$i))?>" class="adm-btn sm<?php echo $i===$paged?' primary':''?>"><?php echo $i?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>

  <?php endif; ?>
</div>
<?php
}

/* ── Header/Footer/Single Templates page ── */
function lnbld_hf_page(){
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    $headers=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}lnbld_templates WHERE type='header' ORDER BY id DESC"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    $footers=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}lnbld_templates WHERE type='footer' ORDER BY id DESC"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    $singles=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}lnbld_templates WHERE type='single' ORDER BY id DESC"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    ?>
<div class="wrap lnbld-admin">

  <!-- Header -->
  <div class="adm-hdr">
    <div class="adm-logo">
      <span class="dashicons dashicons-layout"></span>
      Theme Templates
    </div>
    <div style="display:flex;gap:8px">
      <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-builder'))?>" class="adm-btn">
        &#8592; All Pages
      </a>
      <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-new-hf&type=header'),'lnbld_new_hf'))?>" class="adm-btn primary">
        + New Header
      </a>
      <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-new-hf&type=footer'),'lnbld_new_hf'))?>" class="adm-btn primary">
        + New Footer
      </a>
      <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-new-hf&type=single'),'lnbld_new_hf'))?>" class="adm-btn primary">
        + New Single Post Template
      </a>
    </div>
  </div>

  <!-- Single Post Templates section -->
  <div class="adm-hf-section">
    <h2>&#9636; Single Post Templates (<?php echo count($singles)?>)</h2>
    <?php if(!get_option('lnbld_single_on','')): ?>
    <div class="notice notice-warning" style="margin:0 0 16px;padding:10px 14px">
      Single Post Templates are currently <strong>off</strong>. Turn on <em>Enable Single Post Templates</em> in
      <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-settings'))?>">Settings</a> for these to replace the post content on the frontend.
    </div>
    <?php endif; ?>
    <?php if(empty($singles)): ?>
    <div style="background:#fff;border:2px dashed #e0e0ea;border-radius:12px;padding:40px;text-align:center;color:#bbb">
      <div class="lnbld-adm-empty-icon">&#9636;</div>
      <div class="lnbld-adm-empty-title">No single post templates yet</div>
      <div class="lnbld-adm-empty-desc">Drag &amp; drop a blog details page — featured image, title, meta, content, tags, related posts — and apply it to all posts or just a category.</div>
      <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-new-hf&type=single'),'lnbld_new_hf'))?>" class="adm-btn primary">+ Create Single Post Template</a>
      <button class="adm-btn" data-lnbld-click="ui.clickTarget" data-lnbld-click-arg="lnbld-tpl-import" style="margin-left:8px">⬆ Import Template</button>
    </div>
    <?php else: ?>
    <div class="adm-grid" style="padding:0;margin:0">
      <?php foreach($singles as $s): ?>
      <div class="adm-card">
        <div class="adm-thumb header-thumb">
          <div style="color:rgba(255,255,255,.3);font-size:40px">&#9636;</div>
        </div>
        <div class="adm-info">
          <div class="adm-title"><?php echo esc_html($s->name)?></div>
          <div class="adm-meta">
            <span class="adm-badge <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo esc_attr($s->status)==='active'?'active':'inactive'?>"><?php echo esc_html(ucfirst($s->status??'draft'))?></span>
            <span>Single Post Template</span>
          </div>
        </div>
        <div class="adm-actions">
          <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-editor&template_id='.$s->id.'&ctx=single'))?>" class="adm-btn sm primary">&#9998; Edit</a>
          <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-hf&lnbld_toggle_tpl='.$s->id),'lnbld_toggle_tpl_'.$s->id))?>" class="adm-btn sm"><?php echo ($s->status??'active')==='active'?'&#9711; Deactivate':'&#9673; Activate'?></a>
          <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-hf&lnbld_export_tpl='.$s->id.'&_wpnonce='.wp_create_nonce('lnbld_export_tpl_'.$s->id)))?>" class="adm-btn sm" title="Download template as JSON">⬇ Export</a>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- Headers section -->
  <div class="adm-hf-section">
    <h2>&#8679; Headers (<?php echo count($headers)?>)</h2>
    <?php if(empty($headers)): ?>
    <div style="background:#fff;border:2px dashed #e0e0ea;border-radius:12px;padding:40px;text-align:center;color:#bbb">
      <div class="lnbld-adm-empty-icon">&#8679;</div>
      <div class="lnbld-adm-empty-title">No headers yet</div>
      <div class="lnbld-adm-empty-desc">Build a custom header to replace your theme's header.</div>
      <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-new-hf&type=header'),'lnbld_new_hf'))?>" class="adm-btn primary">+ Create Header</a>
      <button class="adm-btn" data-lnbld-click="ui.clickTarget" data-lnbld-click-arg="lnbld-tpl-import" style="margin-left:8px">⬆ Import Template</button>
    </div>
    <?php else: ?>
    <div class="adm-grid" style="padding:0;margin:0">
      <?php foreach($headers as $h): ?>
      <div class="adm-card">
        <div class="adm-thumb header-thumb">
          <div style="color:rgba(255,255,255,.3);font-size:40px">&#8679;</div>
        </div>
        <div class="adm-info">
          <div class="adm-title"><?php echo esc_html($h->name)?></div>
          <div class="adm-meta">
            <span class="adm-badge <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo esc_attr($h->status)==='active'?'active':'inactive'?>"><?php echo esc_html(ucfirst($h->status??'draft'))?></span>
            <span>Header Template</span>
          </div>
        </div>
        <div class="adm-actions">
          <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-editor&template_id='.$h->id.'&ctx=header'))?>" class="adm-btn sm primary">&#9998; Edit</a>
          <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-hf&lnbld_toggle_tpl='.$h->id),'lnbld_toggle_tpl_'.$h->id))?>" class="adm-btn sm"><?php echo ($h->status??'active')==='active'?'&#9711; Deactivate':'&#9673; Activate'?></a>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- Footers section -->
  <div class="adm-hf-section">
    <h2>&#8681; Footers (<?php echo count($footers)?>)</h2>
    <?php if(empty($footers)): ?>
    <div style="background:#fff;border:2px dashed #e0e0ea;border-radius:12px;padding:40px;text-align:center;color:#bbb">
      <div class="lnbld-adm-empty-icon">&#8681;</div>
      <div class="lnbld-adm-empty-title">No footers yet</div>
      <div class="lnbld-adm-empty-desc">Build a custom footer to replace your theme's footer.</div>
      <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-new-hf&type=footer'),'lnbld_new_hf'))?>" class="adm-btn primary">+ Create Footer</a>
      <button class="adm-btn" data-lnbld-click="ui.clickTarget" data-lnbld-click-arg="lnbld-tpl-import" style="margin-left:8px">⬆ Import Template</button>
      <input type="file" id="lnbld-tpl-import" accept=".json" style="display:none" data-lnbld-change="ui.importTemplate">
    </div>
    <?php else: ?>
    <div class="adm-grid" style="padding:0;margin:0">
      <?php foreach($footers as $f): ?>
      <div class="adm-card">
        <div class="adm-thumb footer-thumb">
          <div style="color:rgba(255,255,255,.3);font-size:40px">&#8681;</div>
        </div>
        <div class="adm-info">
          <div class="adm-title"><?php echo esc_html($f->name)?></div>
          <div class="adm-meta">
            <span class="adm-badge <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo esc_attr($f->status)==='active'?'active':'inactive'?>"><?php echo esc_html(ucfirst($f->status??'draft'))?></span>
            <span>Footer Template</span>
          </div>
        </div>
        <div class="adm-actions">
          <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-editor&template_id='.$f->id.'&ctx=footer'))?>" class="adm-btn sm primary">&#9998; Edit</a>
          <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=lnbld-hf&lnbld_toggle_tpl='.$f->id),'lnbld_toggle_tpl_'.$f->id))?>" class="adm-btn sm"><?php echo ($f->status??'active')==='active'?'&#9711; Deactivate':'&#9673; Activate'?></a>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

</div>
<?php
}

/* ── Settings ── */
function lnbld_settings_page(){
    if(isset($_POST['lnbld_s'])&&check_admin_referer('lnbld_set')){
        foreach(['lnbld_load_fe','lnbld_hdr_on','lnbld_ftr_on','lnbld_single_on','lnbld_hide_hdr_all','lnbld_hide_ftr_all','lnbld_load_anim']as $k)
            update_option($k,sanitize_text_field(wp_unslash($_POST[$k]??'')));
        echo '<div class="notice notice-success"><p>&#10003; Settings saved successfully.</p></div>';
    }
    ?>
<div class="wrap lnbld-admin">
  <div class="adm-hdr">
    <div class="adm-logo">
      <span class="dashicons dashicons-layout"></span>
      Settings
    </div>
    <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-builder'))?>" class="adm-btn">&#8592; Back to Pages</a>
  </div>

  <h1>Plugin Settings</h1>

  <form method="post" style="padding:0 32px 32px">
    <?php wp_nonce_field('lnbld_set'); ?>
    <table class="form-table">
      <tr>
        <th>Load CSS on Frontend</th>
        <td>
          <label class="lnbld-adm-label-row">
            <input type="checkbox" name="lnbld_load_fe" value="1" <?php checked(get_option('lnbld_load_fe','1'),'1')?>
              class="lnbld-adm-checkbox">
            <span class="lnbld-adm-label-text">Load LNBuilder CSS on frontend pages</span>
          </label>
        </td>
      </tr>
      <tr>
        <th colspan="2" style="padding-top:24px;border-top:1px solid #e0e0ea">
          <div style="font-size:13px;font-weight:700;color:#6C63FF;text-transform:uppercase;letter-spacing:.04em">Global Header &amp; Footer</div>
          <div style="font-size:12px;color:#999;font-weight:400;text-transform:none;letter-spacing:normal;margin-top:4px">Use the two toggles below if you just want the default header/footer gone. Use "Enable Custom Header/Footer" further down only if you're replacing it with one you build in Theme Templates — turning both on for the same one isn't necessary.</div>
        </th>
      </tr>
      <tr>
        <th>Hide Default Header (All Pages)</th>
        <td>
          <label class="lnbld-adm-label-row">
            <input type="checkbox" name="lnbld_hide_hdr_all" value="1" <?php checked(get_option('lnbld_hide_hdr_all',''),'1')?>
              class="lnbld-adm-checkbox">
            <span class="lnbld-adm-label-text">Remove the theme's default header everywhere — home, archives, search, every post and page. No custom header required.</span>
          </label>
        </td>
      </tr>
      <tr>
        <th>Hide Default Footer (All Pages)</th>
        <td>
          <label class="lnbld-adm-label-row">
            <input type="checkbox" name="lnbld_hide_ftr_all" value="1" <?php checked(get_option('lnbld_hide_ftr_all',''),'1')?>
              class="lnbld-adm-checkbox">
            <span class="lnbld-adm-label-text">Remove the theme's default footer everywhere — home, archives, search, every post and page. No custom footer required.</span>
          </label>
        </td>
      </tr>
      <tr>
        <th>Enable Custom Header</th>
        <td>
          <label class="lnbld-adm-label-row">
            <input type="checkbox" name="lnbld_hdr_on" value="1" <?php checked(get_option('lnbld_hdr_on',''),'1')?>
              class="lnbld-adm-checkbox">
            <span class="lnbld-adm-label-text">Replace theme header with LNBuilder header template</span>
          </label>
        </td>
      </tr>
      <tr>
        <th>Enable Custom Footer</th>
        <td>
          <label class="lnbld-adm-label-row">
            <input type="checkbox" name="lnbld_ftr_on" value="1" <?php checked(get_option('lnbld_ftr_on',''),'1')?>
              class="lnbld-adm-checkbox">
            <span class="lnbld-adm-label-text">Replace theme footer with LNBuilder footer template</span>
          </label>
        </td>
      </tr>
      <tr>
        <th>Enable Single Post Templates</th>
        <td>
          <label class="lnbld-adm-label-row">
            <input type="checkbox" name="lnbld_single_on" value="1" <?php checked(get_option('lnbld_single_on',''),'1')?>
              class="lnbld-adm-checkbox">
            <span class="lnbld-adm-label-text">Replace the blog post content with a matching Single Post Template (built in <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-hf'))?>">Theme Templates</a>)</span>
          </label>
        </td>
      </tr>
      <tr>
        <th>Page Load Animation</th>
        <td>
          <select name="lnbld_load_anim" style="border:1px solid #ddd;border-radius:6px;padding:7px 12px;font-size:13px;background:#fff;min-width:200px">
            <option value="">None</option>
            <?php foreach(['fadeIn'=>'Fade In','slideInDown'=>'Slide Down','zoomIn'=>'Zoom In','bounceIn'=>'Bounce In','flipInX'=>'Flip In']as $v=>$l): ?>
            <option value="<?php echo esc_attr($v)?>" <?php selected(get_option('lnbld_load_anim',''),$v)?>><?php echo esc_html($l)?></option>
            <?php endforeach; ?>
          </select>
          <p style="font-size:12px;color:#999;margin:6px 0 0">Applied to all LNBuilder pages on load.</p>
        </td>
      </tr>
    </table>
    <div style="margin-top:24px;padding-top:20px;border-top:1px solid #e0e0ea">
      <input type="submit" name="lnbld_s" class="button button-primary" value="Save Settings">
      <span style="font-size:12px;color:#aaa;margin-left:12px">LNBuilder v4</span>
    </div>
  </form>
</div>
<?php
}

/* ── Admin CSS for dashboard ── */
add_action('admin_enqueue_scripts',function($hook){
    if(strpos($hook,'lnbld')!==false){
        wp_enqueue_style('lnbld-admin',LNBLD_URL.'assets/css/admin.css',[],LNBLD_VERSION);
        wp_enqueue_script('lnbld-admin-import-template',LNBLD_URL.'assets/js/admin-import-template.js',[],LNBLD_VERSION,true);
        wp_localize_script('lnbld-admin-import-template','LNBLDAdmin',[
            'ajaxUrl'      => admin_url('admin-ajax.php'),
            'importNonce'  => wp_create_nonce('lnbld_import_template'),
        ]);
        wp_enqueue_script('lnbld-admin-global-styles',LNBLD_URL.'assets/js/admin-global-styles.js',[],LNBLD_VERSION,true);
        wp_enqueue_script('lnbld-admin-events',LNBLD_URL.'assets/js/admin-events.js',[],LNBLD_VERSION,true);
    }
});
