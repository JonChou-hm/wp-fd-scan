<?php
if(!defined('ABSPATH'))exit;

/* ── Output global styles on every frontend page ── */
add_action('wp_head','lnbld_safe_output_global_styles',5);
function lnbld_safe_output_global_styles(){try{lnbld_output_global_styles();}catch(\Throwable $e){lnbld_runtime_error_log('global-styles',$e);}}
function lnbld_output_global_styles(){
    $typo=lnbld_json_array_option('lnbld_global_typography',[]);
    $btn=lnbld_json_array_option('lnbld_global_buttons',[]);
    $link=lnbld_json_array_option('lnbld_global_links',[]);
    $bg=lnbld_json_array_option('lnbld_global_bg',[]);
    $gc=lnbld_json_array_option('lnbld_global_colors',['primary'=>'#6C63FF','secondary'=>'#FF6584','accent'=>'#43E97B','text'=>'#333333','bg'=>'#ffffff']);

    // Helper: build font-family stack and enqueue Google Font if needed
    $ffStack=function($ff){
        $ff=lnbld_css_font($ff);
        if(empty($ff)||$ff==='inherit')return null;
        // System fonts don't need enqueuing
        $system=['Arial','Helvetica','Georgia','Times New Roman','Trebuchet MS','Verdana','Tahoma','Courier New','system-ui'];
        $isSystem=array_filter($system,function($s)use($ff){return stripos($ff,$s)!==false;});
        if(!$isSystem){
            $encoded=str_replace(' ','+',$ff);
            // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion,PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent
            wp_enqueue_style('lnbld-gf-'.sanitize_title($ff),'https://fonts.googleapis.com/css2?family='.$encoded.':wght@300;400;500;600;700;800&display=swap',[],null);
        }
        return $ff.',sans-serif';
    };

    // 3 button styles from Global Styles
    $btnStyles=[
        'lnbld-btn'  =>lnbld_json_array_option('lnbld_global_buttons',[]),
        'lnbld-btn-2'=>lnbld_json_array_option('lnbld_global_buttons_2',[]),
        'lnbld-btn-3'=>lnbld_json_array_option('lnbld_global_buttons_3',[]),
    ];

    $css='/* ── CSS Variables from Global Colors ── */
:root{';
    // All 13 system colors as CSS variables
    $allColorKeys=['primary','secondary','accent','text','bg','heading','link','success','warning','danger','info','dark','light'];
    foreach($allColorKeys as $k){
        $cv=lnbld_css_color($gc[$k]??'');
        if($cv)$css.='--lnbld-'.esc_attr($k).':'.$cv.';';
    }
    // Custom user-defined colors
    $customColors=lnbld_json_array_option('lnbld_global_custom_colors',[]);
    foreach($customColors as $cc){
        if(empty($cc['name'])||empty($cc['value']))continue;
        $cv=lnbld_css_color($cc['value']);
        if(!$cv)continue;
        $varKey='--lnbld-'.sanitize_title($cc['name']);
        $css.=esc_attr($varKey).':'.$cv.';';
    }
    // Font-family variables from Global Typography
    $typoVarMap=['body'=>'ff-body','p'=>'ff-paragraph','h1'=>'ff-h1','h2'=>'ff-h2','h3'=>'ff-h3','h4'=>'ff-h4'];
    foreach($typoVarMap as $tag=>$varName){
        $ff=lnbld_css_font($typo[$tag]['fontFamily']??'');
        if(!empty($ff)&&$ff!=='inherit'){
            $enqueued=$ffStack($ff);
            $css.='--lnbld-'.esc_attr($varName).':'.$ff.',sans-serif;';
        }
    }
    $css.='}'; // end previous block
    $css.=' /* lnbld-global-typography */ ';

    // ── Typography ──
    $tags=['body','p','h1','h2','h3','h4','h5','h6'];
    $textTransformAllowed=['none','uppercase','lowercase','capitalize'];
    foreach($tags as $tag){
        if(empty($typo[$tag]))continue;
        $t=$typo[$tag];
        $sel=($tag==='body'||$tag==='p')?$tag:$tag.',.lnbld-'.$tag;
        $decl='';
        if(!empty($t['fontFamily'])&&$t['fontFamily']!=='inherit'){
            $ff=$ffStack($t['fontFamily']);if($ff)$decl.='font-family:'.$ff.';';
        }
        if(!empty($t['fontSize'])){$u=lnbld_css_val($t['fontSizeUnit']??'px')?:'px';$decl.='font-size:'.intval($t['fontSize']).$u.'!'.'important;';}
        if(!empty($t['fontWeight']))$decl.='font-weight:'.intval($t['fontWeight']).';';
        $tc=lnbld_css_color($t['color']??'');
        if($tc&&$tc!=='#000000')$decl.='color:'.$tc.';';
        $lh=lnbld_css_val($t['lineHeight']??'');if($lh)$decl.='line-height:'.$lh.';';
        $ls=lnbld_css_val($t['letterSpacing']??'');if($ls)$decl.='letter-spacing:'.$ls.';';
        $tt=lnbld_css_kw($t['textTransform']??'',$textTransformAllowed);if($tt)$decl.='text-transform:'.$tt.';';
        if($decl)$css.=$sel.'{'.$decl.'}';
        // Responsive sizes
        $u=lnbld_css_val($t['fontSizeUnit']??'px')?:'px';
        if(!empty($t['fontSizeTablet']))$css.='@media(max-width:1024px){'.$sel.'{font-size:'.intval($t['fontSizeTablet']).$u.'!important}}';
        if(!empty($t['fontSizeMobile']))$css.='@media(max-width:767px){'.$sel.'{font-size:'.intval($t['fontSizeMobile']).$u.'!important}}';
    }

    // ── 3 Button Styles ──
    foreach($btnStyles as $bClass=>$gb){
        if(empty(array_filter($gb)))continue;
        $sel='.'.$bClass.',[class*="'.$bClass.' "],[class*=" '.$bClass.'"]';
        $bDecl='';
        $btnBg=lnbld_css_color($gb['bg']??'');if($btnBg)$bDecl.='background:'.$btnBg.';';
        $col=lnbld_css_color($gb['color']??'');if($col)$bDecl.='color:'.$col.';';
        if(!empty($gb['borderRadius']))$bDecl.='border-radius:'.intval($gb['borderRadius']).'px;';
        $pad=lnbld_css_val($gb['padding']??'');if($pad)$bDecl.='padding:'.$pad.';';
        if(!empty($gb['borderStyle'])&&$gb['borderStyle']!=='none'){
            // New structured controls (width/style/color) — no free-text CSS entry involved.
            $btnBw=absint($gb['borderWidth']??0);
            $btnBs=lnbld_css_kw($gb['borderStyle'],['none','solid','dashed','dotted','double'])?:'none';
            $btnBc=lnbld_css_color($gb['borderColor']??'')?:'transparent';
            if($btnBw>0&&$btnBs!=='none')$bDecl.='border:'.$btnBw.'px '.$btnBs.' '.$btnBc.';';
        }elseif(!empty($gb['border'])){
            // Backward compatibility: a site that saved its Global Styles
            // before the border field was split into structured controls
            // still has the old combined value in its stored option. Keep
            // honoring it (read-only — the admin form no longer writes this
            // key) until the site is re-saved with the new controls.
            $bdr=lnbld_css_free($gb['border']);if($bdr)$bDecl.='border:'.$bdr.';';
        }
        if(!empty($gb['fontFamily'])&&$gb['fontFamily']!=='inherit'){
            $ff=$ffStack($gb['fontFamily']);if($ff)$bDecl.='font-family:'.$ff.';';
        }
        $fw=lnbld_css_val($gb['fontWeight']??'');if($fw)$bDecl.='font-weight:'.$fw.';';
        if(!empty($gb['fontSize']))$bDecl.='font-size:'.intval($gb['fontSize']).'px;';
        $btt=lnbld_css_kw($gb['textTransform']??'',$textTransformAllowed);if($btt)$bDecl.='text-transform:'.$btt.';';
        if($bDecl)$css.=$sel.'{'.$bDecl.'}';
        $hDecl='';
        $hbg=lnbld_css_color($gb['hoverBg']??'');if($hbg)$hDecl.='background:'.$hbg.';';
        $hcol=lnbld_css_color($gb['hoverColor']??'');if($hcol)$hDecl.='color:'.$hcol.';';
        if($hDecl)$css.=$sel.':hover{'.$hDecl.'}';
    }

    // ── Links ──
    if(!empty(array_filter($link))){
        $lc=lnbld_css_color($link['color']??'');if($lc)$css.='a{color:'.$lc.';}';
        $lhc=lnbld_css_color($link['hoverColor']??'');if($lhc)$css.='a:hover{color:'.$lhc.';}';
        $ld=lnbld_css_kw($link['decoration']??'',['none','underline','overline','line-through']);
        if($ld)$css.='a{text-decoration:'.$ld.';}';
    }

    // ── Site background ──
    if(!empty(array_filter($bg))){
        $bDecl='';
        $bc=lnbld_css_color($bg['color']??'');if($bc)$bDecl.='background-color:'.$bc.';';
        if(!empty($bg['image'])){
            $bDecl.='background-image:'.lnbld_css_url($bg['image'],false).';';
            $bsz=lnbld_css_kw($bg['size']??'cover',['cover','contain','auto']);
            $bDecl.='background-size:'.($bsz?:'cover').';';
            $bpos=lnbld_css_kw($bg['position']??'center',['center','top','bottom','left','right','top left','top right','bottom left','bottom right']);
            $bDecl.='background-position:'.($bpos?:'center').';';
            $bDecl.='background-repeat:no-repeat;background-attachment:fixed;';
        }
        if($bDecl)$css.='body{'.$bDecl.'}';
    }

    // Output accumulated global-styles CSS via wp_add_inline_style (no raw <style> tag)
    if(strlen($css)>0) wp_add_inline_style('lnbld-frontend',rtrim($css,'}').'');
}

/* ── Frontend head ── */
add_action('wp_head','lnbld_safe_fe_head');
function lnbld_safe_fe_head(){try{lnbld_fe_head();}catch(\Throwable $e){lnbld_runtime_error_log('frontend-head',$e);}}
function lnbld_fe_head(){
    $anim=get_option('lnbld_load_anim','');
    if($anim){
        $anim_css='.lnbld-page{animation:'.esc_attr($anim).' .6s both}';
        if(function_exists('lnbld_add_css'))lnbld_add_css($anim_css);
        elseif(wp_style_is('lnbld-frontend','enqueued'))wp_add_inline_style('lnbld-frontend',$anim_css);
    }
    if(get_option('lnbld_load_fe','1')==='1'){
        // Use wp_enqueue_style for all stylesheets (avoids NonEnqueuedStylesheet warning)
        wp_enqueue_style('lnbld-frontend',LNBLD_URL.'assets/css/frontend.css',[],LNBLD_VERSION);
        // Tabler icons — bundled locally under assets/vendor, no remote CDN request.
        wp_enqueue_style('lnbld-tabler-icons',LNBLD_URL.'assets/vendor/tabler-icons/tabler-icons.min.css',[],'3.31.0');
        // frontend.js in footer — available on header/footer templates too
        wp_enqueue_script('lnbld-fe',LNBLD_URL.'assets/js/frontend.js',[],LNBLD_VERSION,true);
    }
}

/* ── Frontend footer: animations + motion ── */
add_action('wp_footer','lnbld_safe_fe_foot');
function lnbld_safe_fe_foot(){try{lnbld_fe_foot();}catch(\Throwable $e){lnbld_runtime_error_log('frontend-footer',$e);}}
function lnbld_fe_foot(){
    wp_add_inline_script('lnbld-fe','(function(){var io=new IntersectionObserver(function(es){es.forEach(function(e){if(!e.isIntersecting)return;var el=e.target,a=el.dataset.lnbldAnim,d=el.dataset.lnbldDelay||0,u=el.dataset.lnbldDur||800;setTimeout(function(){el.style.animationDuration=u+"ms";el.style.opacity="";el.classList.add("animate__animated","animate__"+a);},+d);io.unobserve(el);});},{threshold:.1});document.querySelectorAll("[data-lnbld-anim]").forEach(function(el){el.style.opacity="0";io.observe(el);});})();');
}

/* ══════════════════════════════════════════════════════
   CONDITION SYSTEM — Header / Footer / Page display
   ══════════════════════════════════════════════════════ */

/**
 * Check if a condition set matches current page
 * conditions JSON: {
 *   include: [{type:'all'|'front_page'|'singular'|'post_type'|'page_id'|'category'|'tag'|'author'|'404'|'search', value:''}],
 *   exclude: [{type:..., value:...}]
 * }
 */
function lnbld_check_conditions($conditions_json){
    $c=json_decode($conditions_json,true);
    if(empty($c)||(!isset($c['include'])&&!isset($c['exclude'])))return true;// no conditions = show everywhere

    $include=$c['include']??[];
    $exclude=$c['exclude']??[];

    // Check excludes first
    foreach($exclude as $rule){
        if(lnbld_rule_matches($rule))return false;
    }
    // If no include rules, show everywhere (minus excluded)
    if(empty($include))return true;
    // Check includes
    foreach($include as $rule){
        if(lnbld_rule_matches($rule))return true;
    }
    return false;
}

function lnbld_rule_matches($rule){
    $type=$rule['type']??'all';
    $val=$rule['value']??'';
    switch($type){
        case 'all':         return true;
        case 'front_page':  return is_front_page();
        case 'blog_index':  return is_home()&&!is_front_page();
        case 'singular':    return is_singular();
        case 'post':        return is_singular('post');
        case 'page':        return is_singular('page');
        case 'page_id':     return is_page($val)||get_the_ID()==intval($val);
        case 'post_id':     return get_the_ID()==intval($val);
        case 'post_type':   return is_singular($val)||is_post_type_archive($val);
        case 'category':    return is_category($val)||($val&&has_category($val));
        case 'tag':         return is_tag($val)||($val&&has_tag($val));
        case 'author':      return is_author($val);
        case 'search':      return is_search();
        case '404':         return is_404();
        case 'archive':     return is_archive();
        case 'date':        return is_date();
        case 'logged_in':   return is_user_logged_in();
        case 'logged_out':  return !is_user_logged_in();
        default:            return false;
    }
}

/* ── Header injection ── */
add_action('wp_body_open','lnbld_safe_inject_header',1);
function lnbld_safe_inject_header(){try{lnbld_inject_header();}catch(\Throwable $e){lnbld_runtime_error_log('header',$e);}}
// Fallback for themes without wp_body_open
add_action('lnbld_header','lnbld_safe_inject_header');

function lnbld_inject_header(){
    if(!get_option('lnbld_hdr_on',''))return;
    // Always enqueue frontend.js when a custom header is shown.
    // wp_enqueue_script deduplicates by handle so calling it here AND in
    // lnbld_fe_head is safe — it will only print once, in wp_footer.
    if(get_option('lnbld_load_fe','1')==='1'){
        wp_enqueue_script('lnbld-fe',LNBLD_URL.'assets/js/frontend.js',[],LNBLD_VERSION,true);
    }
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    $templates=wp_cache_get('lnbld_templates_header','lnbld');
    if($templates===false){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $templates=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}lnbld_templates WHERE type='header' AND status='active' ORDER BY id ASC"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        wp_cache_set('lnbld_templates_header',$templates,'lnbld',120);
    }
    foreach($templates as $tpl){
        $conditions=$tpl->conditions??'{}';
        if(!lnbld_check_conditions($conditions))continue;
        $data=json_decode($tpl->template_data??'[]',true);
        if(!is_array($data))continue;
        echo '<header id="lnbld-custom-header" class="lnbld-header-wrap">';
        ob_start();
        $els=$data;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lnbld_render_el returns sanitized builder HTML
        foreach($els as $el)echo lnbld_render_el($el);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ob_get_clean returns sanitized builder output
        echo ob_get_clean();
        echo '</header>';
        break;// first matching header wins
    }
}

/* ── Footer injection ── */
add_action('wp_footer','lnbld_safe_inject_footer',1);
function lnbld_safe_inject_footer(){try{lnbld_inject_footer();}catch(\Throwable $e){lnbld_runtime_error_log('footer',$e);}}

function lnbld_inject_footer(){
    if(!get_option('lnbld_ftr_on',''))return;
    if(get_option('lnbld_load_fe','1')==='1'){
        wp_enqueue_script('lnbld-fe',LNBLD_URL.'assets/js/frontend.js',[],LNBLD_VERSION,true);
    }
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    $templates=wp_cache_get('lnbld_templates_footer','lnbld');
    if($templates===false){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $templates=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}lnbld_templates WHERE type='footer' AND status='active' ORDER BY id ASC"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        wp_cache_set('lnbld_templates_footer',$templates,'lnbld',120);
    }
    foreach($templates as $tpl){
        $conditions=$tpl->conditions??'{}';
        if(!lnbld_check_conditions($conditions))continue;
        $data=json_decode($tpl->template_data??'[]',true);
        if(!is_array($data))continue;
        echo '<footer id="lnbld-custom-footer" class="lnbld-footer-wrap">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lnbld_render_el returns sanitized builder HTML
        foreach($data as $el)echo lnbld_render_el($el);
        echo '</footer>';
        break;
    }
}

/* ── Theme header/footer removal when custom templates are active ── */
add_action('template_redirect','lnbld_safe_maybe_remove_theme_hf',1);
function lnbld_safe_maybe_remove_theme_hf(){try{lnbld_maybe_remove_theme_hf();}catch(\Throwable $e){lnbld_runtime_error_log('theme-hf',$e);}}
function lnbld_maybe_remove_theme_hf(){
    // Only act when a custom header/footer template is actually enabled.
    // Run on template_redirect (not after_setup_theme) so is_singular(),
    // is_front_page() etc. are available, and so the body_class filter
    // fires at the right time.
    $hideHdr=(bool)get_option('lnbld_hdr_on','');
    $hideFtr=(bool)get_option('lnbld_ftr_on','');
    if(!$hideHdr&&!$hideFtr)return;
    lnbld_apply_hide_header_footer($hideHdr,$hideFtr);
}

/* ══════════════════════════════════════════════════════
   SHARED: hide theme header/footer
   Used by per-page Page Settings, per-template Single Post
   Template options, and the sitewide Settings toggle below —
   one implementation instead of three copies drifting apart.
   ══════════════════════════════════════════════════════ */
function lnbld_apply_hide_header_footer($hideHeader,$hideFooter){
    if(!$hideHeader&&!$hideFooter)return;

    // 1. Body class via PHP filter (works when theme calls body_class())
    add_filter('body_class',function($c) use($hideHeader,$hideFooter){
        if($hideHeader)$c[]='lnbld-no-header';
        if($hideFooter)$c[]='lnbld-no-footer';
        return $c;
    });

    // 2. Block/FSE theme support: remove header/footer template parts from rendering
    add_filter('render_block',function($content,$block) use($hideHeader,$hideFooter){
        $name=$block['blockName']??'';
        if($name==='core/template-part'){
            $slug=$block['attrs']['slug']??'';
            $area=$block['attrs']['area']??'';
            if($hideHeader&&(strpos($slug,'header')!==false||$area==='header'))return '';
            if($hideFooter&&(strpos($slug,'footer')!==false||$area==='footer'))return '';
        }
        return $content;
    },10,2);

    // 3. Known theme action hooks removal
    if($hideHeader){
        remove_action('astra_header','astra_header_markup');
        remove_action('generate_header','generate_construct_header');
        remove_action('ocean_header','oceanwp_header');
    }

    // 4. CSS — both body-class-scoped selectors AND direct element targeting
    //    (handles themes that skip body_class, using an early-firing inline
    //     <style> in <head> so there's zero flash of the theme header/footer)
    add_action('wp_head',function() use($hideHeader,$hideFooter){
        $lnbld_hide_hf_css='';
        if($hideHeader){
            $lnbld_hide_hf_css.='
            body.lnbld-no-header #masthead,body.lnbld-no-header .site-header,
            body.lnbld-no-header header.site-header,body.lnbld-no-header #header,
            body.lnbld-no-header .ast-site-header-wrap,body.lnbld-no-header .main-header-bar-wrap,
            body.lnbld-no-header .main-header-bar,body.lnbld-no-header [class*="site-header"],
            body.lnbld-no-header [id*="site-header"],body.lnbld-no-header .elementor-location-header,
            body.lnbld-no-header .oceanwp-mobile-menu-icon,body.lnbld-no-header #top-header,
            body.lnbld-no-header .gp-site-header,body.lnbld-no-header .kadence-header,
            body.lnbld-no-header #hfp-header,body.lnbld-no-header #ast-mobile-header
            {display:none!important}
            body.lnbld-no-header{padding-top:0!important}
            body.lnbld-no-header #page,body.lnbld-no-header #page-wrap{padding-top:0!important;margin-top:0!important}
            html body > header:not(#lnbld-custom-header):not(.lnbld-header-wrap),
            html body #page > header:not(#lnbld-custom-header),
            html body #wrapper > header:not(#lnbld-custom-header),
            html body #site-wrapper > header:not(#lnbld-custom-header){display:none!important}';
        }
        if($hideFooter){
            $lnbld_hide_hf_css.='
            body.lnbld-no-footer #colophon,body.lnbld-no-footer .site-footer,
            body.lnbld-no-footer footer.site-footer,body.lnbld-no-footer #footer,
            body.lnbld-no-footer .footer,body.lnbld-no-footer .ast-site-footer,
            body.lnbld-no-footer [class*="site-footer"],body.lnbld-no-footer [id*="site-footer"],
            body.lnbld-no-footer .elementor-location-footer,body.lnbld-no-footer .footer-widgets,
            body.lnbld-no-footer .gp-site-footer,body.lnbld-no-footer #hfp-footer{display:none!important}
            html body > footer:not(#lnbld-custom-footer):not(.lnbld-footer-wrap),
            html body #page > footer:not(#lnbld-custom-footer),
            html body #wrapper > footer:not(#lnbld-custom-footer){display:none!important}';
        }
        if($lnbld_hide_hf_css) wp_add_inline_style('lnbld-frontend',$lnbld_hide_hf_css);

        // JS fallback: add the body class immediately on DOMContentLoaded,
        // covering themes that never call body_class() in their <body> tag.
        $cls=trim(($hideHeader?'lnbld-no-header ':'').($hideFooter?'lnbld-no-footer':''));
        wp_add_inline_script('lnbld-fe','(function(){function a(){document.body.classList.add("'.esc_js($cls).'".split(" ").filter(Boolean));}if(document.body)a();else document.addEventListener("DOMContentLoaded",a);})();');
    },1);
}

/* ── Sitewide kill-switch: hide the theme's default header/footer on
   EVERY page (home, archives, search, singular — everything), with no
   custom header/footer template required. Independent of "Enable
   Custom Header/Footer" below, which is for replacing it with one you
   build; this is just for removing it outright. ── */
add_action('template_redirect','lnbld_safe_hide_default_hf_sitewide',1);
function lnbld_safe_hide_default_hf_sitewide(){try{lnbld_hide_default_hf_sitewide();}catch(\Throwable $e){lnbld_runtime_error_log('sitewide-hf',$e);}}
function lnbld_hide_default_hf_sitewide(){
    lnbld_apply_hide_header_footer(
        get_option('lnbld_hide_hdr_all','')==='1',
        get_option('lnbld_hide_ftr_all','')==='1'
    );
}

/* ══════════════════════════════════════════════════════
   SINGLE POST TEMPLATES — drag-and-drop blog detail pages
   ══════════════════════════════════════════════════════ */

/* Work out which Single Post Template (if any) applies to the current
   request, and cache it for the rest of the request. This runs at
   template_redirect priority 1 — BEFORE the theme calls get_header() —
   because Hide Theme Header has to act before the header is printed;
   doing this matching later, inside 'the_content', would be too late
   for that part (the_content runs deep inside the loop, well after the
   theme has already output its header). */
add_action('template_redirect','lnbld_safe_resolve_single_template',1);
function lnbld_safe_resolve_single_template(){try{lnbld_resolve_single_template();}catch(\Throwable $e){lnbld_runtime_error_log('single-template-resolve',$e);}}
function lnbld_resolve_single_template(){
    $GLOBALS['lnbld_matched_single_tpl']=null;
    if(!get_option('lnbld_single_on',''))return;
    // Single Post Templates only ever apply to actual blog posts — never
    // to Pages, even if a template's own Display Conditions are left
    // empty/default (which would otherwise mean "show everywhere," and
    // is exactly what was hijacking regular Pages like Home/About).
    if(!is_singular('post'))return;
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    $templates=wp_cache_get('lnbld_templates_single','lnbld');
    if($templates===false){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $templates=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}lnbld_templates WHERE type='single' AND status='active' ORDER BY id ASC"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        wp_cache_set('lnbld_templates_single',$templates,'lnbld',120);
    }
    foreach($templates as $tpl){
        if(!lnbld_check_conditions($tpl->conditions??'{}'))continue;
        $data=json_decode($tpl->template_data??'[]',true);
        if(!is_array($data)||empty($data))continue;
        $GLOBALS['lnbld_matched_single_tpl']=$tpl;
        break;// first matching template wins
    }
    $tpl=$GLOBALS['lnbld_matched_single_tpl'];
    if(!$tpl)return;

    $opts=json_decode($tpl->conditions??'{}',true)?:[];
    lnbld_apply_hide_header_footer(!empty($opts['hideHeader']),!empty($opts['hideFooter']));
}

/* Replace the post body with the template resolved above, reusing the
   same builder engine as Header/Footer. Runs on 'the_content' so the
   theme's normal post wrapper, sidebar and comments still render
   around it (only the header/footer hiding had to happen earlier). */
add_filter('the_content','lnbld_safe_maybe_override_single_content',20);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wraps lnbld_maybe_override_single_content(), see its own note below
function lnbld_safe_maybe_override_single_content($content){try{return lnbld_maybe_override_single_content($content);}catch(\Throwable $e){lnbld_runtime_error_log('single-template-content',$e);return $content;}}
/* This callback's return value deliberately isn't run through wp_kses_post()
   or a custom KSES allow-list — this was tested directly against WordPress
   core's actual kses implementation (not assumed) and confirmed to cause
   real regressions: wp_kses_post() strips <form>, <select>, and <svg>
   entirely (breaking every Form widget, every dropdown field, and every SVG
   icon), strips <iframe> entirely (breaking the Map and Video widgets), and —
   less obviously — filters the *contents* of every style="" attribute
   against an internal safe-CSS-properties list that silently drops
   properties this builder relies on, including CSS custom properties like
   --lnbld-form-accent (used for the multi-step form's active-step color),
   box-shadow, inset, and outline. None of that would surface as a visible
   error; it would just silently degrade every page on the site. Instead,
   every dynamic value is escaped individually at the point it's inserted
   (esc_attr()/esc_html()/esc_url() throughout lnbld_render_el() and friends
   in includes/shortcode.php), and the one place that accepts free-form
   markup — the HTML widget — is sanitized with wp_kses_post() at save time
   in lnbld_sanitize_widget_tree() (includes/ajax.php), for every user, with
   no capability-based exception. */
function lnbld_maybe_override_single_content($content){
    if(!is_singular()||!in_the_loop()||!is_main_query())return $content;
    $tpl=$GLOBALS['lnbld_matched_single_tpl']??null;
    if(!$tpl)return $content;
    $data=json_decode($tpl->template_data??'[]',true);
    if(!is_array($data)||empty($data))return $content;

    // Same asset pipeline as the page builder, so any slider, carousel
    // or form widget dropped into this template still works.
    // Bundled locally under assets/vendor — no remote CDN requests.
    wp_enqueue_style('lnbld-tabler',LNBLD_URL.'assets/vendor/tabler-icons/tabler-icons.min.css',[],'3.31.0');
    wp_enqueue_style('lnbld-swiper',LNBLD_URL.'assets/vendor/swiper/swiper-bundle.min.css',[],'11.2.10');
    wp_enqueue_style('animate-css',LNBLD_URL.'assets/vendor/animate/animate.min.css',[],'4.1.1');
    wp_enqueue_style('lnbld-fe',LNBLD_URL.'assets/css/frontend.css',[],LNBLD_VERSION);
    wp_enqueue_script('lnbld-swiper',LNBLD_URL.'assets/vendor/swiper/swiper-bundle.min.js',[],'11.2.10',true);
    wp_enqueue_script('lnbld-fe',LNBLD_URL.'assets/js/frontend.js',[],LNBLD_VERSION,true);

    $GLOBALS['lnbld_slider_inits']=[];
    $GLOBALS['lnbld_forms']=[];

    // Hide the theme's own title/featured image/meta/tags so the
    // dynamic elements inside the template are the only thing shown
    $hide_css='.entry-title,.page-title,.post-title,.wp-block-post-title,
        header.entry-header,.entry-header,
        .entry-meta,.posted-on,.byline,.entry-footer .posted-on,
        .post-thumbnail,.entry-thumbnail,.wp-post-image,.featured-image,.ast-featured-img,
        .entry-tags,.entry-categories,.tags-links,.cat-links
        {display:none!important}';
    if(function_exists('lnbld_add_css'))lnbld_add_css($hide_css);
    elseif(wp_style_is('lnbld-frontend','enqueued'))wp_add_inline_style('lnbld-frontend',$hide_css);
    $html='<div class="lnbld-page lnbld-single-template">'.lnbld_render_tree($data).'</div>';

    if(!empty($GLOBALS['lnbld_slider_inits'])){
        wp_add_inline_script('lnbld-fe','window.LNBLDSliders='.wp_json_encode($GLOBALS['lnbld_slider_inits'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
    }
    if(!empty($GLOBALS['lnbld_forms'])){
        wp_add_inline_script('lnbld-fe',
            'window.LNBLDForms='.wp_json_encode($GLOBALS['lnbld_forms'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';'.
            'window.LNBLDFormAjax={url:'.wp_json_encode(admin_url('admin-ajax.php')).',action:"lnbld_submit_form"};',
            'before'
        );
    }
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see note above the function signature
    return $html;
}
