<?php
if(!defined('ABSPATH'))exit;

/* ── CSS Collector ── 
   Shortcodes run AFTER wp_head, so we collect CSS and output it at wp_footer
   via wp_add_inline_style (attached to the lnbld-frontend handle).
   If wp_footer has also passed, we fall back to echo in the content (should not happen). */
if(!function_exists('lnbld_add_css')){
    function lnbld_add_css($css){
        if(!$css||!trim($css))return;
        if(!isset($GLOBALS['lnbld_collected_css']))$GLOBALS['lnbld_collected_css']='';
        $GLOBALS['lnbld_collected_css'].=$css;
        // Hook once to output at wp_footer via wp_add_inline_style
        static $hooked=false;
        if(!$hooked){$hooked=true;
            add_action('wp_footer',function(){
                if(!empty($GLOBALS['lnbld_collected_css'])){
                    if(wp_style_is('lnbld-frontend','done')){
                        // wp_footer has already printed styles once. Register a
                        // fresh inline-only handle and have WordPress itself
                        // print it via wp_print_styles() with explicit handles
                        // (which always prints immediately, bypassing the
                        // "already done" check) instead of hand-rolling a raw
                        // <style> tag ourselves.
                        if(!wp_style_is('lnbld-dyn-css','registered')){
                            wp_register_style('lnbld-dyn-css',false,[],LNBLD_VERSION); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
                        }
                        wp_add_inline_style('lnbld-dyn-css',$GLOBALS['lnbld_collected_css']);
                        wp_print_styles('lnbld-dyn-css');
                    }else{
                        wp_add_inline_style('lnbld-frontend',$GLOBALS['lnbld_collected_css']);
                    }
                    $GLOBALS['lnbld_collected_css']='';
                }
            },5);
        }
    }
}

/* lnbld_sc()'s return value deliberately isn't run through wp_kses_post() or
   a custom KSES allow-list — tested directly against WordPress core's actual
   kses implementation and confirmed to strip <form>/<select>/<svg>/<iframe>
   entirely (breaking Form, Map, and Video widgets) and to silently filter
   safe CSS properties (box-shadow, inset, outline, CSS custom properties
   like --lnbld-form-accent) out of every style="" attribute. See the longer
   note on lnbld_maybe_override_single_content() in includes/hf.php for the
   full explanation — the same reasoning applies here. Every dynamic value is
   escaped individually at the point it's inserted instead. */
add_shortcode('lnbld_page','lnbld_sc');
/* "vcb_page" is kept registered permanently as a backward-compatibility
   alias: every page ever built with this plugin has the literal text
   [vcb_page id="..."] saved in its wp_posts.post_content, and deregistering
   this tag would turn every one of those pages into raw shortcode text
   instead of the rendered page. New pages are written using [lnbld_page]
   (see lnbld_ajax_save() in includes/ajax.php); this tag only exists to keep
   already-published content working. */
add_shortcode('vcb_page','lnbld_sc');

/* Critical visibility CSS — must be in <head> before body renders.
   Register a minimal handle and attach via wp_add_inline_style. */
add_action('wp_enqueue_scripts',function(){
    // Register a tiny inline-only style handle (no file needed)
    if(!wp_style_is('lnbld-toggle','registered')){
        wp_register_style('lnbld-toggle',false,[],LNBLD_VERSION); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
        wp_enqueue_style('lnbld-toggle');
        wp_add_inline_style('lnbld-toggle',
            '.lnbld-tabs .lnbld-tab-panel{display:none}'.
            '.lnbld-tabs .lnbld-tab-panel.lnbld-active{display:block}'.
            '.lnbld-accordion .lnbld-acc-body{display:none}'.
            '.lnbld-accordion .lnbld-acc-body.lnbld-open{display:block}'
        );
    }
},1);
function lnbld_sc($a){
    $a=shortcode_atts(['id'=>0,'hide_title'=>'','full_width'=>'','hide_header'=>'','hide_footer'=>''],$a);
    $pid=intval($a['id']);if(!$pid)return'';

    // Guard against a page rendering its own [vcb_page] shortcode from
    // inside itself (most commonly via a "Post Content" element dropped
    // onto a page that's itself built with the visual builder — see the
    // 'post-content' case below, which already avoids this directly;
    // this is a defense-in-depth backstop for any other path that could
    // cause the same thing, so it fails safely instead of recursing
    // until PHP runs out of memory).
    static $rendering=[];
    if(in_array($pid,$rendering,true)){
        if(!current_user_can('edit_posts'))return'';
        return '<div style="padding:14px;background:#fff8e1;border:1px solid #ffe082;border-radius:8px;color:#7a5c00;font-size:13px;margin:8px 0">⚠️ This page is trying to display itself from inside itself, so rendering stopped here to avoid a crash. If you have a "Post Content" element on this page, remove it — that element is meant for Single Post Templates, not regular pages.</div>';
    }
    $rendering[]=$pid;
    try{

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    // Try object cache first to avoid repeat DB hit on same request/page
    $cache_key='lnbld_page_data_'.$pid;
    $d=wp_cache_get($cache_key,'lnbld');
    if($d===false){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $d=$wpdb->get_var($wpdb->prepare("SELECT page_data FROM {$wpdb->prefix}lnbld_pages WHERE post_id=%d",$pid)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        wp_cache_set($cache_key,$d,'lnbld',60);
    }
    if(!$d)return'';
    $els=json_decode($d,true);if(!is_array($els))return'';

    // Page-level options from post meta OR shortcode attribute
    $hide_title =!empty($a['hide_title'])||get_post_meta($pid,'_lnbld_hide_title',true)==='1';
    $full_width  =!empty($a['full_width'])||get_post_meta($pid,'_lnbld_full_width',true)==='1';

    // Always enqueue — bundled locally under assets/vendor, no remote CDN requests.
    wp_enqueue_style('lnbld-tabler',LNBLD_URL.'assets/vendor/tabler-icons/tabler-icons.min.css',[],'3.31.0');
    wp_enqueue_style('lnbld-swiper',LNBLD_URL.'assets/vendor/swiper/swiper-bundle.min.css',[],'11.2.10');
    wp_enqueue_style('animate-css',LNBLD_URL.'assets/vendor/animate/animate.min.css',[],'4.1.1');
    wp_enqueue_style('lnbld-fe',LNBLD_URL.'assets/css/frontend.css',[],LNBLD_VERSION);
    wp_enqueue_script('lnbld-swiper',LNBLD_URL.'assets/vendor/swiper/swiper-bundle.min.js',[],'11.2.10',true);
    // lnbld-fe loads independently — tabs/accordion/gallery/lightbox need NO external deps.
    // Swiper sliders check for window.Swiper at runtime (after lnbld-swiper may or may not have loaded).
    wp_enqueue_script('lnbld-fe',LNBLD_URL.'assets/js/frontend.js',[],LNBLD_VERSION,true);

    $GLOBALS['lnbld_slider_inits']=[];
    $GLOBALS['lnbld_forms']=[];
    $page_class='lnbld-page'.($full_width?' lnbld-page-full':'');
    $html='<div class="'.$page_class.'">'.lnbld_render_tree($els).'</div>';

    // Inject page-level CSS overrides
    $page_css='';
    if($hide_title){
        $page_css.='.entry-title,.page-title,.post-title,.wp-block-post-title,header.entry-header,.entry-header,.page-header,.ast-blog-single-element.entry-header{display:none!important}';
    }
    if($full_width){
        $page_css.='
        #secondary,aside,.widget-area,#sidebar,.sidebar,.ast-sidebar-wrap{display:none!important}
        #page,#content,#primary,main,#main,.site-main,.content-area,.site-content,
        .ast-container,.wp-site-blocks,.is-layout-constrained
        {width:100%!important;max-width:100%!important;padding-left:0!important;padding-right:0!important;margin-left:0!important;margin-right:0!important;float:none!important;box-sizing:border-box!important}
        .entry-content,.page-content,article,.post,.page,.hentry,.ast-article-single
        {padding:0!important;margin:0!important;max-width:100%!important;width:100%!important}
        .lnbld-page{width:100%!important;max-width:100%!important}';
    }

    $resp_css=lnbld_build_responsive_css($els);
    $all_css=($page_css?:'').($resp_css?:'');
    if($all_css){
        // Use wp_add_inline_style instead of raw <style> tag
        if(!wp_style_is('lnbld-frontend','registered')&&!wp_style_is('lnbld-frontend','enqueued')){
            // Not registered yet (e.g. the shortcode ran before wp_enqueue_scripts
            // fired, such as via do_shortcode() outside the normal page
            // lifecycle) — register+enqueue it now so wp_add_inline_style()
            // below has a real handle to attach to.
            wp_enqueue_style('lnbld-frontend',LNBLD_URL.'assets/css/frontend.css',[],LNBLD_VERSION);
        }
        wp_add_inline_style('lnbld-frontend',$all_css);
    }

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
    return $html;
    }catch(\Throwable $e){
        if(defined('WP_DEBUG') && WP_DEBUG){
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated behind WP_DEBUG, only ever logs this plugin's own caught exceptions
            error_log('[LNBuilder] Frontend render error on post '.$pid.': '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
            if(function_exists('wp_debug_backtrace_summary')){
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log,WordPress.PHP.DevelopmentFunctions.error_log_wp_debug_backtrace_summary -- gated behind WP_DEBUG, diagnostic only
                error_log('[LNBuilder] Render trace: '.wp_debug_backtrace_summary());
            }
        }
        return current_user_can('edit_posts')
            ? '<div style="padding:14px;background:#fff3cd;border:1px solid #ffe69c;color:#664d03;border-radius:8px;font-size:13px">LNBuilder could not render this page. Check the WordPress debug log for the exact widget error.</div>'
            : '';
    }finally{
        array_pop($rendering);
    }
}

/* Sanitize a value before it is concatenated directly into a raw CSS block
   (as opposed to an HTML attribute, where esc_attr() is the correct tool).
   Only characters that can legitimately appear in a box-model dimension list
   (e.g. "10px 20px 0 5%") are allowed; anything else — in particular the
   `{ } ; ' " ( )` characters an attacker would need to break out of the
   enclosing selector and inject unrelated CSS rules or markup — is dropped. */
function lnbld_css_val($v){
    $v=(string)$v;
    if(!preg_match('/^[0-9a-zA-Z%.\-\s,\/]*$/',$v))return '';
    return trim($v);
}

/* Validate a color value before it is concatenated directly into a raw CSS
   block. Accepts hex (#fff/#ffffff/#ffffffff), rgb()/rgba()/hsl()/hsla()
   with numeric arguments, a CSS variable reference (var(--x)), or a short
   run of letters (covers named colors like "transparent"/"currentColor"/
   "red"). Anything that doesn't match — in particular the characters an
   attacker would need to break out of the declaration — is dropped. */
function lnbld_css_color($v){
    $v=trim((string)$v);
    if($v==='')return '';
    if(preg_match('/^#[0-9a-fA-F]{3,8}$/',$v))return $v;
    if(preg_match('/^[a-zA-Z]+$/',$v))return $v; // named colors / keywords
    if(preg_match('/^(rgb|rgba|hsl|hsla)\(\s*[0-9]{1,3}\s*,\s*[0-9]{1,3}%?\s*,\s*[0-9]{1,3}%?\s*(,\s*(0|1|0?\.[0-9]+)\s*)?\)$/',$v))return $v;
    if(preg_match('/^var\(--[a-zA-Z0-9\-]+\)$/',$v))return $v;
    return '';
}

/* Validate a value against a fixed allow-list of CSS keywords (e.g.
   text-transform, text-decoration, border-style). Returns '' — meaning
   "omit this declaration" — for anything not in the list, rather than
   trying to escape it. */
function lnbld_css_kw($v,$allowed){
    $v=trim((string)$v);
    return in_array($v,$allowed,true)?$v:'';
}

/* Validate a composite free-text CSS declaration value: a "border" shorthand
   ("2px solid #6C63FF"), box-shadow / text-shadow, a gradient, or a filter
   ("blur(4px) brightness(1.2)"). These need only letters, digits, spaces and
   the punctuation  # % . , ( ) + - /  — so the value is checked against
   exactly that allow-list and REJECTED (returns '') if it contains anything
   else. That excludes, by construction, every character used to break out of
   a declaration, a rule block, a comment, or the surrounding style="" attribute
   ( ; { } " ' < > \ : @ * = ). Function-call syntax is still possible with
   the allowed characters, so anything that can load a resource or run script
   (url(), image(), image-set(), src(), element(), paint(), cross-fade(),
   expression(), javascript:, vbscript:, behavior/-moz-binding, progid) is
   rejected as well. */
function lnbld_css_free($v){
    $v=trim((string)$v);
    if($v==='')return '';
    if(!preg_match('~^[A-Za-z0-9 #%.,()+\-/]+$~',$v))return '';
    if(preg_match('~\b(?:url|image|image-set|src|element|paint|cross-fade|expression)\s*\(|javascript|vbscript|behaviou?r|binding|progid~i',$v))return '';
    return $v;
}

/* Build a CSS url() value from a user-supplied URL for use inside a style
   attribute (or, with $in_attr=false, inside a CSS block). Only http(s) and
   relative URLs are accepted, and every character that could end an unquoted
   url() token or begin a new declaration is percent-encoded, so a URL such as
   "x);background:url(javascript:..." can never break out of the url(). Returns
   "none" when the URL isn't acceptable. */
function lnbld_css_url($u,$in_attr=true){
    $u=esc_url_raw((string)$u,['http','https']);
    // Same allow-list as lnbld_safe_redirect_url(), independent of core's protocol handling:
    // no control characters / whitespace / backslashes; then either absolute http(s) or
    // protocol-relative, or a relative URL with no colon before its first / ? or #.
    if($u===''||preg_match('~[\x00-\x20\x7f\\\\]~',$u))return 'none';
    if(!preg_match('~^(https?:)?//~i',$u)&&!preg_match('~^[^:/?#]*([/?#]|$)~',$u))return 'none';
    $u=str_replace(['\\','"',"'",'(',')',';',' ','<','>','{','}'],['%5C','%22','%27','%28','%29','%3B','%20','%3C','%3E','%7B','%7D'],$u);
    if($in_attr)$u=str_replace('&','&amp;',$u);
    return "url('".$u."')";
}

/* Validate a URL that will be navigated to by script (e.g. the Form widget's
   "redirect after submit" URL, which frontend.js assigns to
   window.location.href). esc_url_raw() alone is not enough context: this
   URL is executed as a navigation target, so anything with a scheme other
   than http/https (javascript:, data:, vbscript:, ...) must be dropped
   entirely — otherwise a saved value like javascript:... becomes stored XSS
   for every visitor who submits the form. Relative URLs (/thanks) and
   http(s) URLs are allowed; everything else returns ''. */
function lnbld_safe_redirect_url($u){
    $u=trim((string)$u);
    if($u==='')return '';
    $u=esc_url_raw($u,['http','https']);
    if($u==='')return '';
    // Allow-list check that does not depend on core's protocol handling.
    // Browsers ignore tabs/newlines inside a URL scheme ("java<TAB>script:"
    // still runs as javascript:), so control characters, whitespace and
    // backslashes are rejected outright rather than trying to recognise every
    // disguise.
    if(preg_match('~[\x00-\x20\x7f\\\\]~',$u))return '';
    // Absolute http(s) or protocol-relative URL.
    if(preg_match('~^(https?:)?//~i',$u))return $u;
    // Relative URL: no colon before the first / ? or #, so it cannot carry a scheme.
    if(preg_match('~^[^:/?#]*([/?#]|$)~',$u))return $u;
    return '';
}

/* Validate a latitude/longitude value used inside a Google Maps embed URL
   query string. Rejects anything that isn't a plain decimal number within
   the valid coordinate range, falling back to 0 — a value containing "&" or
   other URL-structural characters could otherwise inject additional query
   parameters into the maps URL even though esc_attr() alone would make it
   safe as *HTML*. */
function lnbld_geo_coord($v,$max){
    $v=(string)$v;
    if(!preg_match('/^-?\d{1,3}(\.\d+)?$/',$v))return '0';
    $f=floatval($v);
    if($f<-$max||$f>$max)return '0';
    return $v;
}

/* Validate a font-family value (e.g. "Open Sans", Poppins, sans-serif).
   Allows letters, digits, spaces, hyphens, commas, and straight/curly
   quotes — enough for any legitimate font-stack — and drops everything
   else, in particular the characters needed to break out of the
   declaration. */
function lnbld_css_font($v){
    $v=(string)$v;
    if(!preg_match('/^[0-9a-zA-Z\-\s,\'"]*$/',$v))return '';
    return trim($v);
}

/* ── Responsive CSS generator ── */
function lnbld_build_responsive_css($els,$out=''){
    if(!is_array($els))return $out;
    foreach($els as $el){
        if(!is_array($el))continue;
        $p=is_array($el['props']??null)?$el['props']:[];$id=$el['id']??'';
        if(empty($id))continue;
        $sel='.lnbld-el-'.esc_attr($id);
        // Typography rules must reach the inner tag that carries the inline
        // font-size (e.g. the <h2> of a heading), not just the wrapper div.
        $innerMap=['heading'=>'>*','text'=>'>div','button'=>' .lnbld-btn-el','badge'=>'>span','quote'=>' blockquote p',
            'list'=>' .lnbld-il','counter'=>'>div>div:first-child','post-title'=>'>*'];
        $etype=is_string($el['type']??null)?$el['type']:'';
        $tsel=isset($innerMap[$etype])?$sel.','.$sel.$innerMap[$etype]:$sel;

        // Helper: emit responsive rules for a CSS property
        $resp=function($prop,$arr,$unit='') use(&$out,$sel){
            if(empty($arr)||!is_array($arr))return;
            if(!empty($arr['desktop']))$out.=$sel.'{'.$prop.':'.floatval($arr['desktop']).$unit.'!important}';
            if(!empty($arr['tablet']))$out.='@media(max-width:1024px){'.$sel.'{'.$prop.':'.floatval($arr['tablet']).$unit.'!important}}';
            if(!empty($arr['mobile']))$out.='@media(max-width:767px){'.$sel.'{'.$prop.':'.floatval($arr['mobile']).$unit.'!important}}';
        };
        $resp_str=function($prop,$arr) use(&$out,$sel){
            if(empty($arr)||!is_array($arr))return;
            if(!empty($arr['desktop'])){$v=lnbld_css_val($arr['desktop']);if($v!=='')$out.=$sel.'{'.$prop.':'.$v.'!important}';}
            if(!empty($arr['tablet'])){$v=lnbld_css_val($arr['tablet']);if($v!=='')$out.='@media(max-width:1024px){'.$sel.'{'.$prop.':'.$v.'!important}}';}
            if(!empty($arr['mobile'])){$v=lnbld_css_val($arr['mobile']);if($v!=='')$out.='@media(max-width:767px){'.$sel.'{'.$prop.':'.$v.'!important}}';}
        };

        // ── Font size (px) ──
        $rf=$p['respFont']??[];$funit=lnbld_css_val($p['fontSizeUnit']??'px');
        if(!is_array($rf))$rf=[];
        $funit='px'; // the Responsive panel's font-size inputs are labelled "px"
        if(!empty($rf['desktop']))$out.=$tsel.'{font-size:'.floatval($rf['desktop']).$funit.'!important}';
        if(!empty($rf['tablet']))$out.='@media(max-width:1024px){'.$tsel.'{font-size:'.floatval($rf['tablet']).$funit.'!important}}';
        if(!empty($rf['mobile']))$out.='@media(max-width:767px){'.$tsel.'{font-size:'.floatval($rf['mobile']).$funit.'!important}}';

        // ── Line height ──
        $rlh=$p['respLineHeight']??[];$lhunit=lnbld_css_val($p['lineHeightUnit']??'');
        if(!empty($rlh['desktop']))$out.=$tsel.'{line-height:'.floatval($rlh['desktop']).$lhunit.'!important}';
        if(!empty($rlh['tablet']))$out.='@media(max-width:1024px){'.$tsel.'{line-height:'.floatval($rlh['tablet']).$lhunit.'!important}}';
        if(!empty($rlh['mobile']))$out.='@media(max-width:767px){'.$tsel.'{line-height:'.floatval($rlh['mobile']).$lhunit.'!important}}';

        // ── Letter spacing ──
        $rls=$p['respLetterSpacing']??[];$lsunit=lnbld_css_val($p['letterSpacingUnit']??'px');
        if(!empty($rls['desktop']))$out.=$tsel.'{letter-spacing:'.floatval($rls['desktop']).$lsunit.'!important}';
        if(!empty($rls['tablet']))$out.='@media(max-width:1024px){'.$tsel.'{letter-spacing:'.floatval($rls['tablet']).$lsunit.'!important}}';
        if(!empty($rls['mobile']))$out.='@media(max-width:767px){'.$tsel.'{letter-spacing:'.floatval($rls['mobile']).$lsunit.'!important}}';

        // ── Alignment ──
        $ra=$p['respAlign']??[];
        if(!empty($ra['desktop']))$out.=$sel.'{text-align:'.lnbld_css_val($ra['desktop']).'!important}';
        if(!empty($ra['tablet']))$out.='@media(max-width:1024px){'.$sel.'{text-align:'.lnbld_css_val($ra['tablet']).'!important}}';
        if(!empty($ra['mobile']))$out.='@media(max-width:767px){'.$sel.'{text-align:'.lnbld_css_val($ra['mobile']).'!important}}';

        // ── Width ──
        $rw=$p['respWidth']??[];
        if(!empty($rw['desktop']))$out.=$sel.'{width:'.lnbld_css_val($rw['desktop']).'!important}';
        if(!empty($rw['tablet']))$out.='@media(max-width:1024px){'.$sel.'{width:'.lnbld_css_val($rw['tablet']).'!important;flex:none!important}}';
        if(!empty($rw['mobile']))$out.='@media(max-width:767px){'.$sel.'{width:'.lnbld_css_val($rw['mobile']).'!important;flex:none!important}}';

        // ── Height ──
        $rh=$p['respHeight']??[];$hunit=lnbld_css_val($p['heightUnit']??'px');
        if(!empty($rh['desktop']))$out.=$sel.'{min-height:'.floatval($rh['desktop']).$hunit.'!important}';
        if(!empty($rh['tablet']))$out.='@media(max-width:1024px){'.$sel.'{min-height:'.floatval($rh['tablet']).$hunit.'!important}}';
        if(!empty($rh['mobile']))$out.='@media(max-width:767px){'.$sel.'{min-height:'.floatval($rh['mobile']).$hunit.'!important}}';

        // ── Padding ──
        $rpad=$p['respPad']??[];
        $resp_str('padding',$rpad);

        // ── Margin ──
        $rm=$p['respMargin']??[];
        $resp_str('margin',$rm);

        // ── Gap (for row/grid/flex) ──
        $rg=$p['respGap']??[];$gunit=lnbld_css_val($p['gapUnit']??'px');
        if(!empty($rg['desktop']))$out.=$sel.'{gap:'.floatval($rg['desktop']).$gunit.'!important}';
        if(!empty($rg['tablet']))$out.='@media(max-width:1024px){'.$sel.'{gap:'.floatval($rg['tablet']).$gunit.'!important}}';
        if(!empty($rg['mobile']))$out.='@media(max-width:767px){'.$sel.'{gap:'.floatval($rg['mobile']).$gunit.'!important}}';

        // ── Grid columns ──
        $rc=$p['respCols']??[];
        if(!empty($rc['tablet']))$out.='@media(max-width:1024px){'.$sel.'{grid-template-columns:repeat('.intval($rc['tablet']).',1fr)!important}}';
        if(!empty($rc['mobile']))$out.='@media(max-width:767px){'.$sel.'{grid-template-columns:repeat('.intval($rc['mobile']).',1fr)!important}}';

        // ── Universal wrapper: responsive padding ──
        $rwp=$p['respWrapPad']??[];
        if(!empty($rwp['desktop']))$out.=$sel.'{padding:'.lnbld_css_val($rwp['desktop']).'!important;box-sizing:border-box!important}';
        if(!empty($rwp['tablet']))$out.='@media(max-width:1024px){'.$sel.'{padding:'.lnbld_css_val($rwp['tablet']).'!important;box-sizing:border-box!important}}';
        if(!empty($rwp['mobile']))$out.='@media(max-width:767px){'.$sel.'{padding:'.lnbld_css_val($rwp['mobile']).'!important;box-sizing:border-box!important}}';

        // ── Universal wrapper: responsive margin ──
        $rwm=$p['respWrapMar']??[];
        if(!empty($rwm['desktop']))$out.=$sel.'{margin:'.lnbld_css_val($rwm['desktop']).'!important}';
        if(!empty($rwm['tablet']))$out.='@media(max-width:1024px){'.$sel.'{margin:'.lnbld_css_val($rwm['tablet']).'!important}}';
        if(!empty($rwm['mobile']))$out.='@media(max-width:767px){'.$sel.'{margin:'.lnbld_css_val($rwm['mobile']).'!important}}';

        // ── Slider title/subtitle responsive sizes ──
        $rts=$p['respTitleSize']??[];
        if(!empty($rts['tablet']))$out.='@media(max-width:1024px){'.$sel.' h1{'.'font-size:'.floatval($rts['tablet']).'px!important}}';
        if(!empty($rts['mobile']))$out.='@media(max-width:767px){'.$sel.' h1{'.'font-size:'.floatval($rts['mobile']).'px!important}}';
        $rss=$p['respSubSize']??[];
        if(!empty($rss['tablet']))$out.='@media(max-width:1024px){'.$sel.' p{'.'font-size:'.floatval($rss['tablet']).'px!important}}';
        if(!empty($rss['mobile']))$out.='@media(max-width:767px){'.$sel.' p{'.'font-size:'.floatval($rss['mobile']).'px!important}}';

        // Recurse children
        if(!empty($el['children']))$out=lnbld_build_responsive_css($el['children'],$out);
    }
    return $out;
}

/* ══════════════════════════════════════════════════════════════════════
   NAVBAR WALKERS
   LNBLD_Nav_Walker     → desktop nav: dropdowns + mega menu
   LNBLD_Mobile_Nav_Walker → mobile accordion list with expand/collapse
   ══════════════════════════════════════════════════════════════════════ */
if(!class_exists('LNBLD_Nav_Walker')){
class LNBLD_Nav_Walker extends Walker_Nav_Menu{
    private $p=[];
    // Track whether the current depth-0 parent has the 'lnbld-mega' class so
    // start_lvl() can wrap its children in a mega-panel div instead of a
    // regular dropdown <ul>.
    private $mega=false;
    public function __construct($props=[]){$this->p=$props;}

    public function start_el(&$output,$data_object,$depth=0,$args=null,$current_object_id=0){
        $item=$data_object;
        $cls=empty($item->classes)?[]:(array)$item->classes;
        $hasCh=in_array('menu-item-has-children',$cls)||(!empty($args->walker->has_children));
        $isMega=in_array('lnbld-mega',$cls);
        if($depth===0)$this->mega=$isMega;

        $tc=esc_attr($this->p['textColor']??'#ffffff');
        $dtc=lnbld_css_color($this->p['dropdownTextColor']??$this->p['textColor']??'#ffffff')?:'#ffffff';
        $lw=esc_attr($this->p['linkWeight']??'500');
        $ls=intval($this->p['linkSize']??15);
        $lf=esc_attr($this->p['linkFontFamily']??'inherit');

        $liCls='lnbld-menu-item';
        if($hasCh)$liCls.=$isMega?' lnbld-mega-item':' lnbld-has-dropdown';

        // Inline position:relative is mandatory on depth-0 <li> so the
        // absolutely-positioned dropdown is anchored to it. Without this
        // inline style, any theme CSS like "ul li { position:static }"
        // would override the class-based rule and break the layout.
        $liSt=$depth===0?'position:relative;list-style:none':'list-style:none';
        $output.='<li class="'.$liCls.'" style="'.$liSt.'">';

        if($depth===0){
            $st="color:{$tc};text-decoration:none;font-weight:{$lw};font-size:{$ls}px;font-family:{$lf};".
                "display:flex;align-items:center;gap:3px;white-space:nowrap;cursor:pointer";
        } else {
            $st="color:{$dtc};text-decoration:none;font-size:14px;font-family:{$lf};".
                "display:block;padding:9px 18px;white-space:nowrap;transition:background .15s";
        }
        $href=esc_url(!empty($item->url)&&$item->url!=='#'?$item->url:'#');
        $output.='<a href="'.$href.'" class="lnbld-menu-link" style="'.$st.'">'.esc_html($item->title??'');
        if($hasCh&&$depth===0){
            $output.='<svg class="lnbld-dd-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:10px;height:10px;flex-shrink:0;transition:transform .2s"><polyline points="6 9 12 15 18 9"/></svg>';
        }
        $output.='</a>';
    }

    public function end_el(&$output,$data_object,$depth=0,$args=null){
        $output.='</li>';
    }

    public function start_lvl(&$output,$depth=0,$args=null){
        $dbg=esc_attr($this->p['dropdownBg']??'#111827');
        if($depth===0&&$this->mega){
            // Mega panel: full-width, anchored to .lnbld-navbar (position:relative).
            // Only structural/positioning properties are inline — visibility is
            // controlled by the CSS .lnbld-mega-item:hover rule.
            $output.='<div class="lnbld-mega-panel" style="'.
                'position:absolute;top:100%;left:0;right:0;z-index:9999;'.
                'background:'.$dbg.';border-radius:0 0 8px 8px;'.
                'box-shadow:0 8px 32px rgba(0,0,0,.25)">';
            $output.='<div class="lnbld-mega-inner"><ul class="lnbld-mega-col">';
        } else {
            // Regular dropdown: anchored to <li> (which has position:relative inline).
            // top:100% (NOT calc(100% + Npx)) so there is NO gap between the <li>
            // bottom and the dropdown top — a gap causes mouseleave to fire on the
            // <li> when the mouse moves into the gap, hiding the dropdown instantly.
            // Visual spacing is given by padding-top:8px inside the dropdown itself.
            // Visibility controlled by CSS .lnbld-menu-item:hover rule — NOT inline —
            // because CSS :hover cannot override inline opacity/visibility.
            $output.='<ul class="lnbld-dropdown" style="'.
                'position:absolute;top:100%;left:0;z-index:9999;'.
                'list-style:none;margin:0;padding:8px 0;min-width:200px;'.
                'border-radius:8px;box-shadow:0 8px 32px rgba(0,0,0,.25);'.
                'background:'.$dbg.'">';
        }
    }

    public function end_lvl(&$output,$depth=0,$args=null){
        if($depth===0&&$this->mega){
            $output.='</ul></div></div>';
            $this->mega=false;
        } else {
            $output.='</ul>';
        }
    }
}
}

if(!class_exists('LNBLD_Mobile_Nav_Walker')){
class LNBLD_Mobile_Nav_Walker extends Walker_Nav_Menu{
    private $p=[];
    public function __construct($props=[]){$this->p=$props;}

    public function start_el(&$output,$data_object,$depth=0,$args=null,$current_object_id=0){
        $item=$data_object;
        $cls=empty($item->classes)?[]:(array)$item->classes;
        // WordPress always adds menu-item-has-children — most reliable check.
        $hasCh=in_array('menu-item-has-children',$cls);
        $tc=esc_attr($this->p['textColor']??'#ffffff');
        $lf=esc_attr($this->p['linkFontFamily']??'inherit');
        $lw=esc_attr($this->p['linkWeight']??'500');
        $ls=$depth===0?intval($this->p['linkSize']??15):13;
        $opacity=$depth===0?1:0.85;

        $liCls='lnbld-mob-item'.($hasCh?' lnbld-mob-has-ch':'');
        $output.='<li class="'.$liCls.'">';

        // Left padding grows with depth for visual hierarchy
        $paddingLeft=20+$depth*18;
        $st="color:{$tc};text-decoration:none;font-weight:{$lw};font-size:{$ls}px;font-family:{$lf};".
            "display:flex;align-items:center;justify-content:space-between;".
            "padding:13px 20px 13px {$paddingLeft}px;opacity:{$opacity}";

        $href=esc_url(!empty($item->url)&&$item->url!=='#'?$item->url:'javascript:void(0)');
        $output.='<a href="'.$href.'" class="lnbld-mob-link" style="'.$st.'">'.esc_html($item->title??'');
        if($hasCh){
            $output.='<svg class="lnbld-mob-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" '.
                'style="width:14px;height:14px;flex-shrink:0;transition:transform .3s ease;margin-left:8px">'.
                '<polyline points="6 9 12 15 18 9"/></svg>';
        }
        $output.='</a>';
    }

    public function end_el(&$output,$data_object,$depth=0,$args=null){
        $output.='</li>';
    }

    public function start_lvl(&$output,$depth=0,$args=null){
        // overflow:hidden + max-height:0 → JS animates max-height for slide effect
        $output.='<ul class="lnbld-mob-sub" style="list-style:none;margin:0;padding:0;'.
            'overflow:hidden;max-height:0;transition:max-height .3s ease">';
    }

    public function end_lvl(&$output,$depth=0,$args=null){
        $output.='</ul>';
    }
}
}

/* ── Tree renderer ── */
function lnbld_render_tree($els){
    if(!is_array($els)||empty($els))return '';
    $out='';
    foreach($els as $el){
        if(!is_array($el))continue;
        $out.=lnbld_render_el($el);
    }
    return $out;
}

function lnbld_render_el($el){
    if(!is_array($el))return '';
    $t=is_string($el['type']??'')?$el['type']:'';
    $p=is_array($el['props']??null)?$el['props']:[];
    $children=is_array($el['children']??null)?$el['children']:[];
    // The element id ends up in id="" attributes and in CSS selectors (#id{...}),
    // so it is restricted to characters that can't break out of either.
    $id=is_scalar($el['id']??null)?preg_replace('/[^A-Za-z0-9_\-]/','',(string)$el['id']):'';
    if($id==='')$id=uniqid('n');

    // Motion attributes
    $anim=$p['motion']['entrance']??'';$delay=$p['motion']['delay']??0;$dur=$p['motion']['duration']??800;
    $da=($anim&&$anim!=='none')?' data-lnbld-anim="'.esc_attr($anim).'" data-lnbld-delay="'.intval($delay).'" data-lnbld-dur="'.intval($dur).'"':'';

    // Responsive visibility classes
    $cls='lnbld-el lnbld-el-'.esc_attr($id);
    if(!empty($p['responsive']['hd']))$cls.=' lnbld-hd';
    if(!empty($p['responsive']['ht']))$cls.=' lnbld-ht';
    if(!empty($p['responsive']['hm']))$cls.=' lnbld-hm';
    if(!empty($p['cssClass']))$cls.=' '.esc_attr($p['cssClass']);
    $id_attr=!empty($p['cssId'])?' id="'.esc_attr($p['cssId']).'"':'';

    // Inline effects
    $el_st='';
    if(!empty($p['opacity'])&&$p['opacity']!=1)$el_st.='opacity:'.floatval($p['opacity']).';';
    if(!empty($p['zIndex']))$el_st.='z-index:'.intval($p['zIndex']).';position:relative;';
    if(!empty($p['cursor']))$el_st.='cursor:'.lnbld_css_kw($p['cursor'],['auto','default','pointer','not-allowed','grab','grabbing','zoom-in','zoom-out','crosshair','text','wait','help','move','none']).';';
    if(!empty($p['cssFilter']))$el_st.='filter:'.lnbld_css_free($p['cssFilter']).';';
    if(!empty($p['mixBlend']))$el_st.='mix-blend-mode:'.lnbld_css_kw($p['mixBlend'],['normal','multiply','screen','overlay','darken','lighten','color-dodge','color-burn','hard-light','soft-light','difference','exclusion','hue','saturation','color','luminosity']).';';
    if(!empty($p['overflow']))$el_st.='overflow:'.lnbld_css_kw($p['overflow'],['visible','hidden','scroll','auto','clip']).';';

    // ── Universal wrapper spacing & background (available on every element) ──
    if(!empty($p['wrapPad']))$el_st.='padding:'.lnbld_css_val($p['wrapPad']).';box-sizing:border-box;';
    if(!empty($p['wrapMar']))$el_st.='margin:'.lnbld_css_val($p['wrapMar']).';';
    // Layout elements (container/row/column/…) paint their own background +
    // overlay on their inner box, so the wrapper must not tint it a second time.
    $isLayoutEl=in_array($t,['container','section','divwrap','row','column','grid','flex'],true);
    $el_st.=lnbld_bg_css($p,'wrapBg','wrapBgImg','wrapBgSize','wrapBgPos','wrapBgGrad',!$isLayoutEl);
    // A column's wrapper is the actual flex item inside its row, so the
    // column's width/ratio must live here (not only on the inner .lnbld-col),
    // otherwise the wrapper's width:100% makes every column wrap onto its own line.
    if($t==='column'){
        $cw=lnbld_css_val($p['width']??'1')?:'1';
        $el_st=(is_numeric($cw)&&floatval($cw)>0
            ?'flex:'.floatval($cw).' 1 0%;width:auto;min-width:0;'
            :'flex:0 0 auto;width:'.$cw.';max-width:100%;min-width:0;').$el_st;
        $cls.=' lnbld-col-wrap';
    }
    if(!empty($p['wrapRadius']))$el_st.='border-radius:'.lnbld_css_val($p['wrapRadius']).';overflow:hidden;';
    if(!empty($p['wrapBorder']))$el_st.='border:'.lnbld_css_color($p['wrapBorder']).';';

    $inner=lnbld_widget_html($el,$t,$p,$children,$id);

    // ── Responsive Block Alignment CSS ──────────────────────────────────────
    $ra=$p['respAlign']??[];
    $rba=$p['respBlockAlign']??[];
    $elSel='.lnbld-el-'.esc_attr($id);
    // Target wrapper AND children so inline styles on inner divs are also overridden
    $txSel=$elSel.',.lnbld-el-'.esc_attr($id).' *';
    $alignCss='';
    $baMap=['left'=>'0 auto 0 0','center'=>'0 auto','right'=>'0 0 0 auto'];

    // Desktop — output only when explicitly set
    if(!empty($ra['desktop']))$alignCss.=$txSel.'{text-align:'.lnbld_css_kw($ra['desktop'],['left','center','right','justify']).'!important}';
    if(!empty($rba['desktop']))$alignCss.=$elSel.'{display:block;width:100%;max-width:fit-content;margin:'.lnbld_css_val($baMap[$rba['desktop']]??'0').'!important}';

    // Tablet ≤ 1024px
    $tCss='';
    if(!empty($ra['tablet']))$tCss.=$txSel.'{text-align:'.lnbld_css_kw($ra['tablet'],['left','center','right','justify']).'!important}';
    if(!empty($rba['tablet']))$tCss.=$elSel.'{display:block;width:100%;max-width:fit-content;margin:'.lnbld_css_val($baMap[$rba['tablet']]??'0').'!important}';
    if($tCss)$alignCss.='@media(max-width:1024px){'.$tCss.'}';

    // Mobile ≤ 767px
    $mCss='';
    if(!empty($ra['mobile']))$mCss.=$txSel.'{text-align:'.lnbld_css_kw($ra['mobile'],['left','center','right','justify']).'!important}';
    if(!empty($rba['mobile']))$mCss.=$elSel.'{display:block;width:100%;max-width:fit-content;margin:'.lnbld_css_val($baMap[$rba['mobile']]??'0').'!important}';
    if($mCss)$alignCss.='@media(max-width:767px){'.$mCss.'}';

    $wrap='<div class="'.esc_attr($cls).'"'.$id_attr.($el_st?' style="'.$el_st.'"':'').$da.'>'.
        (lnbld_add_css($alignCss)?'':''). // lnbld_add_css returns null
        $inner.'</div>';

    // Per-element free-form CSS fields (customCss/hoverCss/tabletCss/mobileCss/
    // animCss) have been removed. WordPress.org's guidelines don't permit
    // plugins to accept arbitrary custom CSS from users, so these fields no
    // longer exist in the Style panel and their values (if any remain saved
    // in old page data) are no longer read or rendered. Use the dedicated,
    // validated style controls (colors, spacing, typography, etc.) instead.
    return $wrap;
}

/* ── Dimension helper ── */
/* ── Shared helper: scoped CSS for Swiper arrow + bullet colors ── */
function lnbld_slider_controls_css($swiperId,$p){
    $arrowColor   = lnbld_css_color($p['arrowColor']   ?? '#ffffff')?:'#ffffff';
    $arrowBg      = lnbld_css_color($p['arrowBg']      ?? 'rgba(0,0,0,.35)')?:'rgba(0,0,0,.35)';
    $arrowHoverBg = lnbld_css_color($p['arrowHoverBg'] ?? 'rgba(0,0,0,.6)')?:'rgba(0,0,0,.6)';
    $bulletColor  = lnbld_css_color($p['bulletColor']  ?? 'rgba(255,255,255,.5)')?:'rgba(255,255,255,.5)';
    $bulletActive = lnbld_css_color($p['bulletActive'] ?? '#ffffff')?:'#ffffff';
    $arrowIcon    = $p['arrowIcon'] ?? 'chevron';
    $bulletStyle  = $p['bulletStyle'] ?? 'circle';
    $icons = [
        'chevron'=>['next'=>'›','prev'=>'‹'],
        'arrow'=>['next'=>'→','prev'=>'←'],
        'angle'=>['next'=>'❯','prev'=>'❮'],
        'caret'=>['next'=>'⌄','prev'=>'⌃'],
        'double'=>['next'=>'»','prev'=>'«']
    ];
    $icon = $icons[$arrowIcon] ?? $icons['chevron'];
    // CSS content values are controlled by a fixed allow-list above.
    $nextIcon = esc_attr($icon['next']);
    $prevIcon = esc_attr($icon['prev']);
    $id='#'.esc_attr($swiperId);
    $bulletShape='';
    switch($bulletStyle){
        case 'square': $bulletShape='border-radius:3px;width:9px;height:9px;'; break;
        case 'line':   $bulletShape='border-radius:3px;width:22px;height:4px;'; break;
        case 'ring':   $bulletShape='background:transparent;border:2px solid '.$bulletColor.';width:9px;height:9px;'; break;
        default:       $bulletShape='border-radius:50%;width:10px;height:10px;';
    }
    $activeShape='';
    if($bulletStyle==='ring') $activeShape='background:'.$bulletActive.';border-color:'.$bulletActive.';';
    $scoped=
        $id.' .swiper-button-next,'.$id.' .swiper-button-prev{'.
            'color:'.$arrowColor.' !important;background:'.$arrowBg.' !important;--swiper-navigation-color:'.$arrowColor.';width:40px;height:40px;border-radius:50%;'.
            'transition:background .2s,color .2s,transform .2s;}'.
        $id.' .swiper-button-next:hover,'.$id.' .swiper-button-prev:hover{background:'.$arrowHoverBg.' !important;color:'.$arrowColor.' !important}'.
        $id.' .swiper-button-next::after{content:"'.$nextIcon.'" !important;font-family:Arial,sans-serif;font-size:22px;font-weight:700;line-height:1;color:'.$arrowColor.' !important}'.
        $id.' .swiper-button-prev::after{content:"'.$prevIcon.'" !important;font-family:Arial,sans-serif;font-size:22px;font-weight:700;line-height:1;color:'.$arrowColor.' !important}'.
        $id.' .swiper-pagination-bullet{'.$bulletShape.'background:'.$bulletColor.' !important;border-color:'.$bulletColor.' !important;opacity:1 !important;transition:background .2s,border-color .2s,transform .2s}'.
        $id.' .swiper-pagination-bullet-active{background:'.$bulletActive.' !important;border-color:'.$bulletActive.' !important;transform:scale(1.3);'.$activeShape.'}';
    lnbld_add_css($scoped);
    return '';
}

function lnbld_dim($p,$key,$default=''){
    $val=$p[$key]??'';
    $unit=lnbld_css_val($p[$key.'Unit']??'px')?:'px';
    if($val===''||$val===null||$val===false)return $default;
    if(is_numeric($val))return floatval($val).$unit;
    return lnbld_css_val($val)?:$default;
}

/* ── Background helpers ──────────────────────────────────────────────────
   Apply an opacity (0–100) to an already-validated color. Hex and rgb()/
   rgba() are converted to rgba() directly; anything else (named colors,
   var(--x)) falls back to color-mix(). */
function lnbld_color_alpha($c,$opacity){
    $a=max(0,min(100,floatval($opacity)))/100;
    if(preg_match('/^#([0-9a-fA-F]{3,8})$/',$c,$m)){
        $h=$m[1];
        if(strlen($h)===3||strlen($h)===4)$h=preg_replace('/(.)/','$1$1',$h);
        $r=hexdec(substr($h,0,2));$g=hexdec(substr($h,2,2));$b=hexdec(substr($h,4,2));
        if(strlen($h)===8)$a*=hexdec(substr($h,6,2))/255;
        return 'rgba('.$r.','.$g.','.$b.','.round($a,3).')';
    }
    if(preg_match('/^rgba?\(\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*(?:,\s*([0-9.]+)\s*)?\)$/',$c,$m)){
        $base=isset($m[4])&&$m[4]!==''?floatval($m[4]):1;
        return 'rgba('.intval($m[1]).','.intval($m[2]).','.intval($m[3]).','.round($a*$base,3).')';
    }
    return 'color-mix(in srgb,'.$c.' '.round($a*100).'%,transparent)';
}

/* Background overlay layer (props bgOverlay + bgOverlayOpacity). Rendered as
   the top background-image layer, so it tints the element's own background
   color/image but never covers its content. */
function lnbld_overlay_layer($p){
    $c=lnbld_css_color($p['bgOverlay']??'');
    if($c==='')return '';
    $op=(isset($p['bgOverlayOpacity'])&&$p['bgOverlayOpacity']!=='')?$p['bgOverlayOpacity']:50;
    $tint=lnbld_color_alpha($c,$op);
    return 'linear-gradient('.$tint.','.$tint.')';
}

/* Build background declarations for an element: color, optional gradient,
   optional image, optional overlay. Returns '' when nothing is set. */
function lnbld_bg_css($p,$colorKey='bg',$imgKey='bgImage',$sizeKey='bgSize',$posKey='bgPos',$gradKey='',$withOverlay=true){
    $st='';
    $color=lnbld_css_color($p[$colorKey]??'');
    if($color!=='')$st.='background-color:'.$color.';';
    $layers=[];$sizes=[];$posns=[];
    $ov=$withOverlay?lnbld_overlay_layer($p):'';
    if($ov){$layers[]=$ov;$sizes[]='100% 100%';$posns[]='0 0';}
    if(!empty($p[$imgKey])){
        $u=lnbld_css_url($p[$imgKey]);
        if($u!=='none'){
            $layers[]=$u;
            $sizes[]=lnbld_css_kw($p[$sizeKey]??'cover',['cover','contain','auto'])?:'cover';
            $posns[]=lnbld_css_kw($p[$posKey]??'center',['center','top','bottom','left','right','top left','top right','bottom left','bottom right','center top','center bottom'])?:'center';
        }
    }
    if($gradKey&&!empty($p[$gradKey])){
        $gr=lnbld_css_free($p[$gradKey]);
        if($gr!==''&&preg_match('/^(repeating-)?(linear|radial|conic)-gradient\(/i',$gr)){$layers[]=$gr;$sizes[]='100% 100%';$posns[]='0 0';}
        elseif($gr!==''&&$color===''){$c2=lnbld_css_color($gr);if($c2!=='')$st.='background-color:'.$c2.';';}
    }
    if($layers){
        $st.='background-image:'.implode(',',$layers).';';
        $st.='background-size:'.implode(',',$sizes).';';
        $st.='background-position:'.implode(',',$posns).';';
        $st.='background-repeat:no-repeat;';
    }
    return $st;
}

/* Sanitize a Tabler icon class list ("ti-star" or "ti ti-star"). */
function lnbld_icon_class($v,$default='ti-star'){
    $v=trim(preg_replace('/[^a-zA-Z0-9\- ]/','',(string)$v));
    $v=trim(preg_replace('/(^|\s)ti(\s|$)/',' ',$v));
    return $v!==''?$v:$default;
}

/* ══════════════════════════════════════════════════════════
   FORM RENDERING (Elementor-style form widget)
   ══════════════════════════════════════════════════════════ */

/* Build a stable, safe HTML "name" attribute for a field */
function lnbld_field_name($f,$i){
    if(!empty($f['id']))return 'field_'.preg_replace('/[^a-zA-Z0-9_\-]/','',$f['id']);
    $label=$f['label']??('field_'.$i);
    return 'field_'.strtolower(preg_replace('/[^a-zA-Z0-9]+/','-',trim($label)));
}

/* Render a single field's markup (label + control) */
function lnbld_render_form_field($f,$i,$p,$formUid=''){
    $borderColor=(lnbld_css_color($p['inputBorder']??'#dddddd')?:'#dddddd');
    $inputRadius=intval($p['inputRadius']??7);
    $labelColor=(lnbld_css_color($p['labelColor']??'#555555')?:'#555555');
    $ftype=$f['type']??'text';
    $name=lnbld_field_name($f,$i);
    $label=$f['label']??'';
    $placeholder=esc_attr($f['placeholder']??'');
    $required=!empty($f['required'])?' required':'';
    $width=intval($f['width']??100);
    $widthTablet=intval($f['widthTablet']??$width); // inherits desktop if not set
    // Mobile: full width unless explicitly set — side-by-side fields are
    // too cramped on a phone screen.
    $widthMobile=(isset($f['widthMobile'])&&$f['widthMobile']!=='')?intval($f['widthMobile']):100;
    if($widthTablet<=0)$widthTablet=$width;if($widthMobile<=0)$widthMobile=100;
    $baseStyle='width:100%;border:1px solid '.$borderColor.';border-radius:'.$inputRadius.'px;padding:9px 13px;font-size:13px;font-family:inherit;box-sizing:border-box';

    $fullWidthTypes=['hidden'];
    $effWidth=in_array($ftype,$fullWidthTypes)?100:$width;
    $effTablet=in_array($ftype,$fullWidthTypes)?100:$widthTablet;
    $effMobile=in_array($ftype,$fullWidthTypes)?100:$widthMobile;

    // Build a unique CSS class for responsive widths if tablet/mobile differ from desktop
    $hasRespWidth=($effTablet!==$effWidth||$effMobile!==$effTablet);
    $fUid='lnbld-fw-'.($formUid!==''?$formUid.'-':'').esc_attr($f['id']??$i);
    $wrapStyle='margin:0;flex:0 0 '.$effWidth.'%;max-width:'.$effWidth.'%;box-sizing:border-box;padding:0 7px;';
    // Prepend responsive style if needed
    $respCss='';
    if($hasRespWidth){
        $respCss='.'.esc_attr($fUid).'{flex:0 0 '.$effWidth.'%!important;max-width:'.$effWidth.'%!important}'.
            '@media(max-width:1024px){.'.esc_attr($fUid).'{flex:0 0 '.$effTablet.'%!important;max-width:'.$effTablet.'%!important}}'.
            '@media(max-width:767px){.'.esc_attr($fUid).'{flex:0 0 '.$effMobile.'%!important;max-width:'.$effMobile.'%!important}}'.
            '';
    }

    if($ftype==='hidden'){
        return '<input type="hidden" name="'.esc_attr($name).'" value="'.esc_attr($f['defaultValue']??'').'">';
    }

    lnbld_add_css($respCss);
    $o='<div style="'.$wrapStyle.'" class="lnbld-form-field lnbld-form-field-'.esc_attr($ftype).($hasRespWidth?' '.esc_attr($fUid):'').'">';

    if($ftype!=='checkbox'){
        $o.='<label for="'.esc_attr($name).'" style="display:block;font-size:13px;font-weight:600;color:'.$labelColor.';margin-bottom:5px">'.esc_html($label).
            (!empty($f['required'])?'<span style="color:#e24b4a;margin-left:2px">*</span>':'').'</label>';
    }

    switch($ftype){
        case 'textarea':
            $o.='<textarea id="'.esc_attr($name).'" name="'.esc_attr($name).'" rows="'.intval($f['rows']??4).'" placeholder="'.$placeholder.'"'.$required.' style="'.$baseStyle.';resize:vertical"></textarea>';
            break;

        case 'select':
            $opts=$f['options']??[];
            $o.='<select id="'.esc_attr($name).'" name="'.esc_attr($name).'"'.$required.' style="'.$baseStyle.';background:#fff">';
            $o.='<option value="">'.($placeholder?:'Select...').'</option>';
            foreach($opts as $opt)$o.='<option value="'.esc_attr($opt).'">'.esc_html($opt).'</option>';
            $o.='</select>';
            break;

        case 'radio':
            $opts=$f['options']??['Option 1','Option 2'];
            $o.='<div style="display:flex;flex-direction:column;gap:6px">';
            foreach($opts as $oi=>$opt){
                $optId=esc_attr($name).'_'.$oi;
                $o.='<label for="'.$optId.'" style="display:flex;align-items:center;gap:8px;font-size:13px;color:#444;cursor:pointer"><input type="radio" id="'.$optId.'" name="'.esc_attr($name).'" value="'.esc_attr($opt).'"'.($oi===0?$required:'').' style="width:15px;height:15px"> '.esc_html($opt).'</label>';
            }
            $o.='</div>';
            break;

        case 'checkbox':
            $o.='<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;color:#444"><input type="checkbox" id="'.esc_attr($name).'" name="'.esc_attr($name).'" value="1"'.$required.' style="width:16px;height:16px"> '.esc_html($f['checkLabel']??$label).
                (!empty($f['required'])?'<span style="color:#e24b4a;margin-left:2px">*</span>':'').'</label>';
            break;

        case 'date':
        case 'time':
        case 'number':
        case 'url':
        case 'password':
        case 'email':
        case 'tel':
        case 'text':
            $o.='<input type="'.esc_attr($ftype).'" id="'.esc_attr($name).'" name="'.esc_attr($name).'" placeholder="'.$placeholder.'"'.$required.' style="'.$baseStyle.'">';
            break;

        default:
            $o.='<input type="text" id="'.esc_attr($name).'" name="'.esc_attr($name).'" placeholder="'.$placeholder.'"'.$required.' style="'.$baseStyle.'">';
    }

    $o.='</div>';
    return $o;
}

/* Render the full form widget, including multi-step navigation and the
   wrapper attributes consumed by the frontend AJAX submit handler. */
function lnbld_render_form($p,$id){
    // Build the structured field list, falling back to the legacy
    // `fields` label array (pre-upgrade saved pages) if fieldDefs is absent.
    $fieldDefs=$p['fieldDefs']??null;
    if(!is_array($fieldDefs)||empty($fieldDefs)){
        $legacy=is_array($p['fields']??null)?$p['fields']:['Name','Email','Message'];
        $fieldDefs=[];
        foreach($legacy as $i=>$f){
            $fieldDefs[]=[
                'id'=>'f'.($i+1),
                'label'=>$f,
                'type'=>($f==='Message'?'textarea':($f==='Email'?'email':($f==='Phone'?'tel':'text'))),
                'width'=>100,
                'required'=>false,
            ];
        }
    }

    $br=intval($p['formRadius']??12);
    $formBg=(lnbld_css_color($p['formBg']??'#fafafa')?:'#fafafa');
    $btnBg=(lnbld_css_color($p['btnBg']??'#6C63FF')?:'#6C63FF');
    $btnColor=(lnbld_css_color($p['btnColor']??'#ffffff')?:'#ffffff');
    $btnRadius=intval($p['btnRadius']??8);
    $btnAlign=lnbld_css_kw($p['btnAlign']??'left',['left','center','right'])?:'left';
    $btnFullWidth=!empty($p['btnFullWidth']);
    $btnText=esc_html($p['btnText']??'Submit');
    $fieldGap=intval($p['fieldGap']??14);
    $btnSizePad=['sm'=>'8px 20px','md'=>'12px 32px','lg'=>'15px 40px'][$p['btnSize']??'md']??'12px 32px';
    $stepActiveBg=lnbld_css_color($p['stepActiveBg']??$p['btnBg']??'#6C63FF')?:'#6C63FF';
    $btnHoverBg=(lnbld_css_color($p['btnHoverBg']??'')?:'');
    $btnHoverColor=(lnbld_css_color($p['btnHoverColor']??'')?:'');

    // A form is "multi-step" as soon as the toggle is on and at least one
    // step is configured. Previously this required count(steps) > 1, which
    // meant turning the toggle on (which starts with a single step) had no
    // visible effect at all — the form silently rendered as single-step.
    $stepsEnabled=!empty($p['stepsEnabled'])&&is_array($p['steps']??null)&&count($p['steps'])>0;
    $steps=$stepsEnabled?$p['steps']:[['id'=>'step1','name'=>'Step 1','icon'=>'','fieldIds'=>array_map(function($f){return $f['id']??'';},$fieldDefs)]];

    // Form unique id + nonce for AJAX submission
    $formUid=esc_attr($id);
    $nonce=wp_create_nonce('lnbld_form_'.$formUid);
    $formName=esc_attr($p['formName']??($p['title']??'Form'));

    if($btnHoverBg||$btnHoverColor){
        $formBtnHc='';
        if($btnHoverBg)$formBtnHc.='background:'.$btnHoverBg.'!important;';
        if($btnHoverColor)$formBtnHc.='color:'.$btnHoverColor.'!important;';
        lnbld_add_css('#lnbld-form-'.$formUid.' .lnbld-form-next:hover,#lnbld-form-'.$formUid.' .lnbld-form-submit:hover{'.$formBtnHc.'}');
    }else{
        lnbld_add_css('#lnbld-form-'.$formUid.' .lnbld-form-next:hover,#lnbld-form-'.$formUid.' .lnbld-form-submit:hover{opacity:.85}');
    }

    $o='<div class="lnbld-form-wrap" id="lnbld-form-'.$formUid.'" data-form-id="'.$formUid.'" data-form-name="'.$formName.'" data-post-id="'.intval(get_the_ID()).'" data-nonce="'.esc_attr($nonce).'" style="background:'.$formBg.';border:1px solid #eee;border-radius:'.$br.'px;padding:28px;position:relative;--lnbld-form-accent:'.$stepActiveBg.'">';

    if(!empty($p['title']))$o.='<h3 style="font-size:20px;font-weight:700;margin:0 0 20px;color:'.(lnbld_css_color($p['titleColor']??'#111111')?:'#111111').'">'.esc_html($p['title']).'</h3>';

    $o.='<form class="lnbld-form" novalidate>';

    // Step progress indicators (only meaningful with 2+ steps, but harmless with 1)
    if($stepsEnabled&&count($steps)>1){
        $o.='<div class="lnbld-form-steps-nav">';
        foreach($steps as $si=>$st){
            $icon=trim($st['icon']??'');
            $o.='<div class="lnbld-form-step-indicator'.($si===0?' active':'').'" data-step-indicator="'.$si.'">'.
                ($icon?'<i class="ti '.esc_attr($icon).'" style="margin-right:6px;vertical-align:-2px"></i>':'').
                esc_html($st['name']??('Step '.($si+1))).'</div>';
        }
        $o.='</div>';
    }

    // Index fieldDefs by id for step lookups
    $byId=[];
    foreach($fieldDefs as $i=>$f)$byId[$f['id']??('f'.($i+1))]=['def'=>$f,'i'=>$i];

    // Safety net: any field not assigned to ANY step (e.g. newly-added fields,
    // or steps created before fields existed) is appended to the first step
    // so it's never silently dropped from the form.
    if($stepsEnabled&&count($steps)>0){
        $assigned=[];
        foreach($steps as $st)foreach(($st['fieldIds']??[]) as $fid)$assigned[$fid]=true;
        $unassigned=[];
        foreach($byId as $fid=>$x)if(!isset($assigned[$fid]))$unassigned[]=$fid;
        if($unassigned){
            $steps[0]['fieldIds']=array_merge($steps[0]['fieldIds']??[],$unassigned);
        }
    }

    foreach($steps as $si=>$st){
        $stepClass='lnbld-form-step'.($si===0?' active':'');
        $o.='<div class="'.$stepClass.'" data-step="'.$si.'">';
        $o.='<div style="display:flex;flex-wrap:wrap;margin:0 -7px;gap:'.$fieldGap.'px 0">';
        $fieldIds=$st['fieldIds']??[];
        // If no explicit assignment (legacy/non-step forms), include all fields in step 0
        if(empty($fieldIds)&&!$stepsEnabled){
            foreach($fieldDefs as $i=>$f)$o.=lnbld_render_form_field($f,$i,$p,$formUid);
        }else{
            foreach($fieldIds as $fid){
                if(isset($byId[$fid]))$o.=lnbld_render_form_field($byId[$fid]['def'],$byId[$fid]['i'],$p,$formUid);
            }
        }
        $o.='</div>';

        // Per-step navigation buttons
        $o.='<div style="margin-top:18px;text-align:'.$btnAlign.'">';
        $btnWidthSt=$btnFullWidth?'width:100%;':'';
        if($stepsEnabled){
            if($si>0){
                $o.='<button type="button" class="lnbld-form-back" style="'.$btnWidthSt.'padding:'.$btnSizePad.';background:#e9e9f2;color:#555;border:none;border-radius:'.$btnRadius.'px;font-size:15px;font-weight:700;cursor:pointer;font-family:inherit;margin-right:8px">Back</button>';
            }
            if($si<count($steps)-1){
                $o.='<button type="button" class="lnbld-form-next" style="'.$btnWidthSt.'padding:'.$btnSizePad.';background:'.$btnBg.';color:'.$btnColor.';border:none;border-radius:'.$btnRadius.'px;font-size:15px;font-weight:700;cursor:pointer;font-family:inherit">Next</button>';
            }else{
                $o.='<button type="submit" class="lnbld-form-submit" style="'.$btnWidthSt.'padding:'.$btnSizePad.';background:'.$btnBg.';color:'.$btnColor.';border:none;border-radius:'.$btnRadius.'px;font-size:15px;font-weight:700;cursor:pointer;font-family:inherit;transition:opacity .15s">'.$btnText.'</button>';
            }
        }else{
            $o.='<button type="submit" class="lnbld-form-submit" style="'.$btnWidthSt.'padding:'.$btnSizePad.';background:'.$btnBg.';color:'.$btnColor.';border:none;border-radius:'.$btnRadius.'px;font-size:15px;font-weight:700;cursor:pointer;font-family:inherit;transition:opacity .15s">'.$btnText.'</button>';
        }
        $o.='</div>';
        $o.='</div>'; // .lnbld-form-step
    }

    $o.='</form>';

    // Message containers (populated by frontend.js on submit)
    $o.='<div class="lnbld-form-msg success" data-msg="success">'.esc_html($p['successMessage']??'Your message has been sent successfully.').'</div>';
    $o.='<div class="lnbld-form-msg error" data-msg="error">'.esc_html($p['errorMessage']??'Please fill in all required fields correctly.').'</div>';

    $o.='</div>'; // .lnbld-form-wrap

    // Register this form for AJAX wiring (collected and inlined as JS config,
    // and also stashed server-side so the AJAX handler can validate/process
    // the submission using the same field/email/action configuration).
    if(!isset($GLOBALS['lnbld_forms']))$GLOBALS['lnbld_forms']=[];
    $formConfig=[
        'id'=>$formUid,
        'postId'=>intval(get_the_ID()),
        'name'=>$p['formName']??($p['title']??'Form'),
        'fieldDefs'=>$fieldDefs,
        'redirect'=>!empty($p['redirectEnabled'])?lnbld_safe_redirect_url($p['redirectUrl']??''):'',
        'successMessage'=>$p['successMessage']??'Your message has been sent successfully.',
        'errorMessage'=>$p['errorMessage']??'Please fill in all required fields correctly.',
    ];
    $GLOBALS['lnbld_forms'][]=['id'=>$formUid,'redirect'=>$formConfig['redirect']];

    // Persist the full config for this form id so lnbld_handle_form_submission()
    // can look it up by id+post without trusting client-supplied field config.
    set_transient('lnbld_form_cfg_'.$formUid, array_merge($formConfig,[
        'emailEnabled'=>$p['emailEnabled']??true,
        'emailTo'=>$p['emailTo']??'{admin_email}',
        'emailCc'=>$p['emailCc']??'',
        'emailBcc'=>$p['emailBcc']??'',
        'emailSubject'=>$p['emailSubject']??'New submission from {form_name}',
        'emailReplyTo'=>$p['emailReplyTo']??'',
        'emailFrom'=>$p['emailFrom']??'',
        'autoReplyEnabled'=>$p['autoReplyEnabled']??false,
        'autoReplyTo'=>$p['autoReplyTo']??'{field:email}',
        'autoReplySubject'=>$p['autoReplySubject']??'Thanks for contacting us',
        'autoReplyMessage'=>$p['autoReplyMessage']??'',
        'storeSubmissions'=>$p['storeSubmissions']??true,
    ]), 12 * HOUR_IN_SECONDS);

    return $o;
}



/* ── Widget HTML ── */
function lnbld_widget_html($el,$t,$p,$children,$id){
    switch($t){
        /* ── CONTAINERS ── */
        case 'container':
        case 'section':
        case 'divwrap':
            // Color + image + gradient + overlay (see lnbld_bg_css()).
            $st=lnbld_bg_css($p,'bg','bgImage','bgSize','bgPos','bgGradient');
            if(!empty($p['padding']))$st.='padding:'.lnbld_css_val($p['padding']).';';
            if(!empty($p['margin']))$st.='margin:'.lnbld_css_val($p['margin']).';';
            if(!empty($p['maxWidth']))$st.='max-width:'.lnbld_css_val($p['maxWidth']).';margin-left:auto;margin-right:auto;';
            // minHeight from new prop (e.g. "200px", "50vh"), fall back to legacy height prop
            if(!empty($p['minHeight']))$st.='min-height:'.lnbld_css_val($p['minHeight']).';';
            elseif(!empty($p['height'])){$h=lnbld_dim($p,'height');if($h)$st.='min-height:'.$h.';';}
            if(!empty($p['maxHeight']))$st.='max-height:'.lnbld_css_val($p['maxHeight']).';';
            if(!empty($p['boxShadow']))$st.='box-shadow:'.lnbld_css_free($p['boxShadow']).';';
            if(!empty($p['borderRadius']))$st.='border-radius:'.lnbld_css_val($p['borderRadius']).';';
            if(!empty($p['border']))$st.='border:'.lnbld_css_free($p['border']).';';
            if(!empty($p['overflow']))$st.='overflow:'.lnbld_css_kw($p['overflow'],['visible','hidden','scroll','auto','clip']).';';
            $hasContent=!empty($children)&&count($children)>0;
            $containerClass=$hasContent?'lnbld-container':'lnbld-container lnbld-empty';
            return '<div class="'.esc_attr($containerClass).'" style="'.$st.'">'.lnbld_render_tree($children).'</div>';

        case 'row':
            $uid='r'.esc_attr($id);
            $st='display:flex;';
            $st.='flex-wrap:'.lnbld_css_kw($p['wrap']??'wrap',['nowrap','wrap','wrap-reverse']).';';
            $st.='gap:'.lnbld_dim($p,'gap','20px').';';
            $st.='align-items:'.(lnbld_css_kw($p['align']??'flex-start',['flex-start','center','flex-end','stretch','baseline'])?:'flex-start').';';
            $st.='justify-content:'.lnbld_css_kw($p['justify']??'flex-start',['flex-start','center','flex-end','space-between','space-around','space-evenly']).';';
            if(!empty($p['padding']))$st.='padding:'.lnbld_css_val($p['padding']).';';
            $st.=lnbld_bg_css($p);
            if(!empty($p['boxShadow']))$st.='box-shadow:'.lnbld_css_free($p['boxShadow']).';';
            if(!empty($p['borderRadius']))$st.='border-radius:'.lnbld_css_val($p['borderRadius']).';';
            if(!empty($p['border']))$st.='border:'.lnbld_css_free($p['border']).';';
            if(!empty($p['minHeight']))$st.='min-height:'.lnbld_css_val($p['minHeight']).';';
            elseif(!empty($p['height'])&&$p['height']!=='auto'){$h=lnbld_dim($p,'height');if($h)$st.='min-height:'.$h.';';}
            // Responsive column count. Uses the same breakpoints as every other
            // widget (tablet ≤1024px, mobile ≤767px) and subtracts the row's
            // real gap so N columns always fit on one line.
            $colsT=intval($p['colsTablet']??0); // 0 = same as desktop
            $colsM=max(1,intval($p['colsMobile']??1)); // default: stack on mobile
            $rowGap=lnbld_dim($p,'gap','20px');
            $colBasis=function($n) use($rowGap){
                return $n<=1?'100%':'calc((100% - '.($n-1).' * '.$rowGap.') / '.$n.')';
            };
            $colSel='#lnbldr-'.$uid.'>.lnbld-el';
            $respRowCss='';
            if($colsT>0){
                $b=$colBasis($colsT);
                $respRowCss.='@media(max-width:1024px){#lnbldr-'.$uid.'{flex-wrap:wrap!important}'.$colSel.'{flex:0 0 '.$b.'!important;max-width:'.$b.'!important;min-width:0!important}}';
            }
            $b=$colBasis($colsM);
            $respRowCss.='@media(max-width:767px){#lnbldr-'.$uid.'{flex-wrap:wrap!important}'.$colSel.'{flex:0 0 '.$b.'!important;max-width:'.$b.'!important;min-width:0!important}}';
            lnbld_add_css($respRowCss);
    $prefix='';
            return $prefix.'<div id="lnbldr-'.$uid.'" class="lnbld-row" style="'.$st.'">'.lnbld_render_tree($children).'</div>';

        case 'column':
            $w=lnbld_css_val($p['width']??'1')?:'1';
            // Convert flex ratio to percentage for proper responsive behaviour
            if(is_numeric($w)&&floatval($w)<=4&&floatval($w)>0){
                $pct=round(floatval($w)/(floatval($w)),2); // keep ratio
                $st='flex:'.floatval($w).';min-width:0;';
            } else {
                $st='flex:1;min-width:0;';
                if(is_numeric($w))$st='flex:'.floatval($w).';min-width:0;';
                else $st='width:'.$w.';min-width:0;';
            }
            $st.='box-sizing:border-box;';
            $st.='padding:'.(lnbld_css_val($p['padding']??'0')?:'0').';';
            $st.=lnbld_bg_css($p);
            if(!empty($p['boxShadow']))$st.='box-shadow:'.lnbld_css_free($p['boxShadow']).';';
            if(!empty($p['valign']))$st.='align-self:'.lnbld_css_kw($p['valign'],['auto','flex-start','center','flex-end','stretch','baseline']).';';
            if(!empty($p['borderRadius']))$st.='border-radius:'.lnbld_css_val($p['borderRadius']).';';
            if(!empty($p['border']))$st.='border:'.lnbld_css_free($p['border']).';';
            if(!empty($p['minHeight']))$st.='min-height:'.lnbld_css_val($p['minHeight']).';';
            elseif(!empty($p['height'])&&$p['height']!=='auto'){$h=lnbld_dim($p,'height');if($h)$st.='min-height:'.$h.';';}
            return '<div class="lnbld-col" style="'.$st.'">'.lnbld_render_tree($children).'</div>';

        case 'grid':
            $gridId='lnbldg_'.esc_attr($id);
            $st='display:grid;';
            $st.='grid-template-columns:repeat('.max(1,intval($p['cols']??3)).',minmax(0,1fr));';
            $st.='gap:'.lnbld_dim($p,'gap','16px').';';
            if(!empty($p['padding']))$st.='padding:'.lnbld_css_val($p['padding']).';';
            $st.=lnbld_bg_css($p);
            if(!empty($p['boxShadow']))$st.='box-shadow:'.lnbld_css_free($p['boxShadow']).';';
            if(!empty($p['borderRadius']))$st.='border-radius:'.lnbld_css_val($p['borderRadius']).';';
            if(!empty($p['border']))$st.='border:'.lnbld_css_free($p['border']).';';
            $h=lnbld_dim($p,'height');if($h)$st.='min-height:'.$h.';';
            // Per-device column counts (Style → Responsive Columns)
            $gT=intval($p['colsTablet']??0);$gM=intval($p['colsMobile']??0);
            $gCss='';
            if($gT>0)$gCss.='@media(max-width:1024px){#'.$gridId.'{grid-template-columns:repeat('.$gT.',minmax(0,1fr))!important}}';
            if($gM>0)$gCss.='@media(max-width:767px){#'.$gridId.'{grid-template-columns:repeat('.$gM.',minmax(0,1fr))!important}}';
            lnbld_add_css($gCss);
            return '<div id="'.$gridId.'" class="lnbld-grid" style="'.$st.'">'.lnbld_render_tree($children).'</div>';

        case 'flex':
            $st='display:flex;';
            $st.='flex-direction:'.lnbld_css_kw($p['direction']??'row',['row','column','row-reverse','column-reverse']).';';
            $st.='flex-wrap:'.lnbld_css_kw($p['wrap']??'wrap',['nowrap','wrap','wrap-reverse']).';';
            $st.='align-items:'.(lnbld_css_kw($p['align']??'stretch',['flex-start','center','flex-end','stretch','baseline'])?:'flex-start').';';
            $st.='justify-content:'.lnbld_css_kw($p['justify']??'flex-start',['flex-start','center','flex-end','space-between','space-around','space-evenly']).';';
            $st.='gap:'.lnbld_dim($p,'gap','16px').';';
            if(!empty($p['padding']))$st.='padding:'.lnbld_css_val($p['padding']).';';
            $st.=lnbld_bg_css($p);
            if(!empty($p['boxShadow']))$st.='box-shadow:'.lnbld_css_free($p['boxShadow']).';';
            if(!empty($p['borderRadius']))$st.='border-radius:'.lnbld_css_val($p['borderRadius']).';';
            if(!empty($p['border']))$st.='border:'.lnbld_css_free($p['border']).';';
            $h=lnbld_dim($p,'height');if($h)$st.='min-height:'.$h.';';
            return '<div class="lnbld-flex" style="'.$st.'">'.lnbld_render_tree($children).'</div>';

        /* ── HERO ── */
        case 'hero':
            $heroId='lnbldhero_'.esc_attr($id);
            $h=lnbld_dim($p,'height','100vh');
            $hT=!empty($p['heightTablet'])?intval($p['heightTablet']).lnbld_css_val($p['heightTabletUnit']??'vh'):'70vh';
            $hM=!empty($p['heightMobile'])?intval($p['heightMobile']).lnbld_css_val($p['heightMobileUnit']??'vh'):'50vh';
            $tSzD=lnbld_dim($p,'titleSize','52px');
            $tSzT=!empty($p['titleSizeTablet'])?intval($p['titleSizeTablet']).lnbld_css_val($p['titleSizeTabletUnit']??'px'):'36px';
            $tSzM=!empty($p['titleSizeMobile'])?intval($p['titleSizeMobile']).lnbld_css_val($p['titleSizeMobileUnit']??'px'):'28px';
            $sSzD=lnbld_dim($p,'subSize','20px');
            $sSzT=!empty($p['subSizeTablet'])?intval($p['subSizeTablet']).(lnbld_css_val($p['subSizeTabletUnit']??'px')?:'px'):'18px';
            $sSzM=!empty($p['subSizeMobile'])?intval($p['subSizeMobile']).(lnbld_css_val($p['subSizeMobileUnit']??'px')?:'px'):'16px';
            $bgSt=!empty($p['bgImage'])
                ? 'background:'.lnbld_css_url($p['bgImage']).' center/cover no-repeat;'
                : 'background:'.(lnbld_css_color($p['bgColor']??'#1a1a2e')?:'#1a1a2e').';';
            $align=lnbld_css_kw($p['align']??'center',['left','center','right','justify'])?:'center';
            $ovOpacity=isset($p['overlayOpacity'])?max(0,min(100,floatval($p['overlayOpacity'])))/100:0.5;
            $btnGap=lnbld_css_val($p['btnGap']??'12px')?:'12px';
            $btn1='';$btn2='';
            if(!empty($p['btnText'])){
                $tgt1=!empty($p['btnNewTab'])?' target="_blank" rel="noopener noreferrer"':'';
                $btn1='<a href="'.esc_url($p['btnLink']??'#').'"'.$tgt1.' class="lnbld-btn-el lnbld-hero-btn1" style="background:'.(lnbld_css_color($p['btnBg']??'#6C63FF')?:'#6C63FF').';color:'.(lnbld_css_color($p['btnColor']??'#fff')?:'#fff').';padding:'.lnbld_css_free($p['btnPadding']??'13px 34px').';border-radius:'.intval($p['btnRadius']??8).'px;font-size:16px;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:8px">'.esc_html($p['btnText']).'</a>';
                if(!empty($p['btnHoverBg'])||!empty($p['btnHoverColor'])){
                    $hc='';
                    if(!empty($p['btnHoverBg']))$hc.='background:'.lnbld_css_color($p['btnHoverBg']).'!important;';
                    if(!empty($p['btnHoverColor']))$hc.='color:'.lnbld_css_color($p['btnHoverColor']).'!important;';
                    lnbld_add_css('#'.$heroId.' .lnbld-hero-btn1:hover{'.$hc.'}');
                }
            }
            if(!empty($p['btn2Text'])){
                $tgt2=!empty($p['btn2NewTab'])?' target="_blank" rel="noopener noreferrer"':'';
                $btn2Bg=!empty($p['btn2Style'])&&$p['btn2Style']==='outline'?'transparent':(lnbld_css_color($p['btn2Bg']??'rgba(255,255,255,0.15)')?:'rgba(255,255,255,0.15)');
                $btn2Border=!empty($p['btn2Style'])&&$p['btn2Style']==='outline'?'2px solid '.(lnbld_css_color($p['btn2BorderColor']??'#ffffff')?:'#ffffff'):'2px solid transparent';
                $btn2='<a href="'.esc_url($p['btn2Link']??'#').'"'.$tgt2.' class="lnbld-btn-el lnbld-hero-btn2" style="background:'.$btn2Bg.';color:'.(lnbld_css_color($p['btn2Color']??'#ffffff')?:'#ffffff').';padding:'.lnbld_css_free($p['btnPadding']??'13px 34px').';border-radius:'.intval($p['btnRadius']??8).'px;font-size:16px;font-weight:700;text-decoration:none;border:'.$btn2Border.';display:inline-flex;align-items:center;gap:8px">'.esc_html($p['btn2Text']).'</a>';
                if(!empty($p['btn2HoverBg'])||!empty($p['btn2HoverColor'])){
                    $hc2='';
                    if(!empty($p['btn2HoverBg']))$hc2.='background:'.lnbld_css_color($p['btn2HoverBg']).'!important;';
                    if(!empty($p['btn2HoverColor']))$hc2.='color:'.lnbld_css_color($p['btn2HoverColor']).'!important;';
                    lnbld_add_css('#'.$heroId.' .lnbld-hero-btn2:hover{'.$hc2.'}');
                }
            }
            $btnHtml='';
            if($btn1||$btn2){
                $btnHtml='<div style="display:flex;flex-wrap:wrap;gap:'.$btnGap.';justify-content:'.($align==='center'?'center':($align==='right'?'flex-end':'flex-start')).';margin-top:8px">'.$btn1.$btn2.'</div>';
            }
            $respCss='
                #'.$heroId.'{min-height:'.$h.'}
                @media(max-width:1024px){#'.$heroId.'{min-height:'.$hT.'}}
                @media(max-width:767px){#'.$heroId.'{min-height:'.$hM.'}}
                #'.$heroId.' .lnbld-hero-title{font-size:'.$tSzD.'}
                @media(max-width:1024px){#'.$heroId.' .lnbld-hero-title{font-size:'.$tSzT.'}}
                @media(max-width:767px){#'.$heroId.' .lnbld-hero-title{font-size:'.$tSzM.'}}
                #'.$heroId.' .lnbld-hero-sub{font-size:'.$sSzD.'}
                @media(max-width:1024px){#'.$heroId.' .lnbld-hero-sub{font-size:'.$sSzT.'}#'.$heroId.' .lnbld-hero-inner{padding:48px 28px!important}}
                @media(max-width:767px){#'.$heroId.' .lnbld-hero-sub{font-size:'.$sSzM.'}#'.$heroId.' .lnbld-hero-inner{padding:40px 18px!important}}
            ';
            lnbld_add_css($respCss);
            return
                '<div id="'.$heroId.'" class="lnbld-hero" style="'.$bgSt.'position:relative;display:flex;align-items:'.(lnbld_css_kw($p['vAlign']??'center',['flex-start','center','flex-end','stretch'])?:'center').';width:100%;box-sizing:border-box">'.
                '<div style="position:absolute;inset:0;background:'.(lnbld_css_color($p['overlayBg']??'rgba(0,0,0,.5)')?:'rgba(0,0,0,.5)').';opacity:'.lnbld_css_val($ovOpacity).';pointer-events:none"></div>'.
                '<div class="lnbld-hero-inner" style="position:relative;z-index:2;width:100%;max-width:'.(lnbld_css_val($p['maxWidth']??'1000px')?:'1000px').';margin:0 auto;padding:60px 32px;text-align:'.$align.';box-sizing:border-box">'.
                '<h1 class="lnbld-hero-title" style="color:'.(lnbld_css_color($p['titleColor']??'#fff')?:'#fff').';font-weight:'.(lnbld_css_kw($p['titleWeight']??'800',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'800').';margin:0 0 16px;line-height:1.2;font-family:'.lnbld_css_font($p['titleFontFamily']??'inherit').'">'.esc_html($p['title']??'').'</h1>'.
                '<p class="lnbld-hero-sub" style="color:'.(lnbld_css_color($p['subColor']??'rgba(255,255,255,.85)')?:'rgba(255,255,255,.85)').';margin:0 0 28px;font-family:'.lnbld_css_font($p['subFontFamily']??'inherit').'">'.esc_html($p['subtitle']??'').'</p>'.
                $btnHtml.
                '</div></div>';

        /* ── SLIDERS ── */
        case 'slider':
            $sid='lnblds_'.esc_attr($id);
            $slides=$p['slides']??[];
            $h=lnbld_dim($p,'height','100vh');
            $hT=(lnbld_css_val($p['heightTablet']??$p['height']??'70')?:'70').(lnbld_css_val($p['heightTabletUnit']??$p['heightUnit']??'vh')?:'vh');
            $hM=(lnbld_css_val($p['heightMobile']??$p['height']??'60')?:'60').(lnbld_css_val($p['heightMobileUnit']??$p['heightUnit']??'vh')?:'vh');
            // Responsive title/subtitle font sizes
            $tSzD=lnbld_dim($p,'titleSize','52px');
            $tSzT=!empty($p['titleSizeTablet'])?intval($p['titleSizeTablet']).lnbld_css_val($p['titleSizeTabletUnit']??'px'):'36px';
            $tSzM=!empty($p['titleSizeMobile'])?intval($p['titleSizeMobile']).lnbld_css_val($p['titleSizeMobileUnit']??'px'):'28px';
            $sSzD=lnbld_dim($p,'subSize','20px');
            $sSzT=!empty($p['subSizeTablet'])?intval($p['subSizeTablet']).lnbld_css_val($p['subSizeTabletUnit']??'px'):'16px';
            $sSzM=!empty($p['subSizeMobile'])?intval($p['subSizeMobile']).lnbld_css_val($p['subSizeMobileUnit']??'px'):'14px';
            if(!empty($p['btnHoverBg'])||!empty($p['btnHoverColor'])){
                $hc1='';
                if(!empty($p['btnHoverBg']))$hc1.='background:'.lnbld_css_color($p['btnHoverBg']).'!important;';
                if(!empty($p['btnHoverColor']))$hc1.='color:'.lnbld_css_color($p['btnHoverColor']).'!important;';
                lnbld_add_css('#'.$sid.' .lnbld-slider-btn1:hover{'.$hc1.'}');
            }
            if(!empty($p['btn2HoverBg'])||!empty($p['btn2HoverColor'])){
                $hc2='';
                if(!empty($p['btn2HoverBg']))$hc2.='background:'.lnbld_css_color($p['btn2HoverBg']).'!important;';
                if(!empty($p['btn2HoverColor']))$hc2.='color:'.lnbld_css_color($p['btn2HoverColor']).'!important;';
                lnbld_add_css('#'.$sid.' .lnbld-slider-btn2:hover{'.$hc2.'}');
            }
            // Scoped responsive CSS
            $respCss='
                #'.$sid.'{height:'.$h.'}
                @media(max-width:1024px){#'.$sid.'{height:'.$hT.'}}
                @media(max-width:767px){#'.$sid.'{height:'.$hM.'}}
                #'.$sid.' h1.lnbld-sl-title{font-size:'.$tSzD.'}
                @media(max-width:1024px){#'.$sid.' h1.lnbld-sl-title{font-size:'.$tSzT.'}}
                @media(max-width:767px){#'.$sid.' h1.lnbld-sl-title{font-size:'.$tSzM.'}}
                #'.$sid.' p.lnbld-sl-sub{font-size:'.$sSzD.'}
                @media(max-width:1024px){#'.$sid.' p.lnbld-sl-sub{font-size:'.$sSzT.'}}
                @media(max-width:767px){#'.$sid.' p.lnbld-sl-sub{font-size:'.$sSzM.'}#'.$sid.' .lnbld-sl-inner{padding:28px 18px!important}}
            ';
            $html='<div class="swiper lnbld-slider" id="'.$sid.'"><div class="swiper-wrapper">';
            foreach($slides as $s){
                $bgSt=!empty($s['bgImage'])
                    ?'background:'.lnbld_css_url($s['bgImage']).' center/cover no-repeat;'
                    :'background:'.(lnbld_css_color($s['bgColor']??'#1a1a2e')?:'#1a1a2e').';';
                $titleColor=(lnbld_css_color($p['titleColor']??'#ffffff')?:'#ffffff');
                $subColor=(lnbld_css_color($p['subColor']??'rgba(255,255,255,0.9)')?:'rgba(255,255,255,0.9)');
                $btnBg=(lnbld_css_color($p['btnBg']??'#6C63FF')?:'#6C63FF');
                $btnTextColor=(lnbld_css_color($p['btnTextColor']??'#ffffff')?:'#ffffff');
                $btnRadius=intval($p['btnRadius']??8);
                $btnPadding=lnbld_css_free($p['btnPadding']??'13px 34px');
                $titleWeight=lnbld_css_kw($p['titleWeight']??'800',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'800';
                $titleFF=lnbld_css_font($p['titleFontFamily']??'inherit')?:'inherit';
                $subFF=lnbld_css_font($p['subFontFamily']??'inherit')?:'inherit';
                $btnGap=lnbld_css_val($p['btnGap']??'12px')?:'12px';
                // Button 1
                $b1=!empty($s['btnText'])
                    ?'<a href="'.esc_url($s['btnLink']??'#').'" class="lnbld-btn-el lnbld-slider-btn1" style="background:'.$btnBg.';color:'.$btnTextColor.';padding:'.$btnPadding.';border-radius:'.$btnRadius.'px;font-size:16px;font-weight:700;text-decoration:none;display:inline-flex;align-items:center">'.esc_html($s['btnText']).'</a>'
                    :'';
                // Button 2
                $b2='';
                if(!empty($s['btn2Text'])){
                    $b2Bg=!empty($s['btn2Style'])&&$s['btn2Style']==='outline'?'transparent':(lnbld_css_color($s['btn2Bg']??'rgba(255,255,255,0.15)')?:'rgba(255,255,255,0.15)');
                    $b2Border=!empty($s['btn2Style'])&&$s['btn2Style']==='outline'?'2px solid '.(lnbld_css_color($s['btn2BorderColor']??'#fff')?:'#fff'):'2px solid transparent';
                    $b2='<a href="'.esc_url($s['btn2Link']??'#').'" class="lnbld-btn-el lnbld-slider-btn2" style="background:'.$b2Bg.';color:'.(lnbld_css_color($s['btn2Color']??'#fff')?:'#fff').';padding:'.$btnPadding.';border-radius:'.$btnRadius.'px;font-size:16px;font-weight:700;text-decoration:none;border:'.$b2Border.';display:inline-flex;align-items:center">'.esc_html($s['btn2Text']).'</a>';
                }
                $btnsHtml=($b1||$b2)
                    ?'<div style="display:flex;flex-wrap:wrap;gap:'.$btnGap.';justify-content:center;margin-top:8px">'.$b1.$b2.'</div>'
                    :'';
                $ovColor=lnbld_css_color($s['overlayColor']??$s['overlay']??'rgba(0,0,0,.5)')?:'rgba(0,0,0,.5)';
                $ovOpacity=isset($s['overlayOpacity'])?max(0,min(100,floatval($s['overlayOpacity'])))/100:0.6;
                $html.='<div class="swiper-slide" style="'.$bgSt.'position:relative;display:flex;align-items:center;justify-content:center">'.
                    '<div style="position:absolute;inset:0;background:'.$ovColor.';opacity:'.lnbld_css_val($ovOpacity).'"></div>'.
                    '<div class="lnbld-sl-inner" style="position:relative;z-index:2;text-align:center;padding:40px;max-width:900px;width:100%;box-sizing:border-box">'.
                    '<h1 class="lnbld-sl-title" style="color:'.$titleColor.';font-weight:'.$titleWeight.';margin:0 0 16px;line-height:1.2;font-family:'.($titleFF!=='inherit'?$titleFF.',sans-serif':'inherit').'">'.esc_html($s['title']??'').'</h1>'.
                    '<p class="lnbld-sl-sub" style="color:'.$subColor.';margin:0 0 28px;font-family:'.($subFF!=='inherit'?$subFF.',sans-serif':'inherit').'">'.esc_html($s['subtitle']??'').'</p>'.
                    $btnsHtml.
                    '</div></div>';
            }
            $html.='</div><div class="swiper-button-next"></div><div class="swiper-button-prev"></div><div class="swiper-pagination"></div></div>';
            $effect=in_array($p['effect']??'slide',['slide','fade','coverflow'])?$p['effect']:'slide';
            $GLOBALS['lnbld_slider_inits'][]=[
                'id'=>$sid,'type'=>'slider',
                'opts'=>['effect'=>$effect,'loop'=>($p['loop']??true)?true:false,
                    'autoplay'=>($p['autoplay']??true)?['delay'=>intval($p['speed']??4000)]:false,
                    'pagination'=>['el'=>'.swiper-pagination','clickable'=>true],
                    'navigation'=>['nextEl'=>'.swiper-button-next','prevEl'=>'.swiper-button-prev']]
            ];
            lnbld_add_css($respCss);
            return lnbld_slider_controls_css($sid,$p).$html;

        case 'carousel':
            $cid='lnbldc_'.esc_attr($id);
            $items=$p['items']??[];$spv=intval($p['slidesPerView']??3);
            $cardBg=(lnbld_css_color($p['cardBg']??'#ffffff')?:'#ffffff');
            $cardBorder=(lnbld_css_color($p['cardBorder']??'#e8e8f0')?:'#e8e8f0');
            $cardRadius=intval($p['cardRadius']??12);
            $titleColor=(lnbld_css_color($p['titleColor']??'#111111')?:'#111111');
            $titleFs=intval($p['titleFontSize']??16);
            $textColor=(lnbld_css_color($p['textColor']??'#666666')?:'#666666');
            $textFs=intval($p['textFontSize']??14);
            $spb=intval($p['spaceBetween']??24);
            $html='<div class="swiper lnbld-carousel" id="'.$cid.'"><div class="swiper-wrapper">';
            foreach($items as $it){
                $html.='<div class="swiper-slide"><div style="border:1px solid '.$cardBorder.';border-radius:'.$cardRadius.'px;overflow:hidden;background:'.$cardBg.';height:100%">'.
                    (!empty($it['img'])?'<img src="'.esc_url($it['img']).'" style="width:100%;height:200px;object-fit:cover">':'<div style="height:200px;background:#f0efff;display:flex;align-items:center;justify-content:center"><i class="ti ti-photo" style="font-size:40px;color:#ccc"></i></div>').
                    '<div style="padding:18px"><h3 style="font-size:'.$titleFs.'px;font-weight:700;margin:0 0 8px;color:'.$titleColor.'">'.esc_html($it['title']??'').'</h3><p style="font-size:'.$textFs.'px;color:'.$textColor.';line-height:1.6;margin:0">'.esc_html($it['text']??'').'</p></div></div></div>';
            }
            $html.='</div><div class="swiper-button-next"></div><div class="swiper-button-prev"></div><div class="swiper-pagination"></div></div>';
            $GLOBALS['lnbld_slider_inits'][]=[
                'id'=>$cid,'type'=>'carousel',
                'opts'=>['slidesPerView'=>$spv,'spaceBetween'=>$spb,'loop'=>true,
                    'autoplay'=>($p['autoplay']??false)?['delay'=>3000]:false,
                    'breakpoints'=>[0=>['slidesPerView'=>1],640=>['slidesPerView'=>min(2,$spv)],1024=>['slidesPerView'=>$spv]],
                    'pagination'=>['el'=>'.swiper-pagination','clickable'=>true],
                    'navigation'=>['nextEl'=>'.swiper-button-next','prevEl'=>'.swiper-button-prev']]
            ];
            return lnbld_slider_controls_css($cid,$p).$html;

        case 'logo-slider':
            $lid='lnbldl_'.esc_attr($id);$logos=$p['logos']??[];
            $h_logo=lnbld_dim($p,'height','60px');
            $w_logo=lnbld_dim($p,'width','160px');
            $html='<div class="lnbld-logo-slider-wrap" style="padding:'.(lnbld_css_val($p['padding']??'40px 0')?:'40px 0').';background:'.(lnbld_css_color($p['bg']??'#fff')?:'#fff').'">'.
                '<div class="swiper lnbld-logo-slider" id="'.$lid.'"><div class="swiper-wrapper">';
            if(!empty($logos)){
                $logoOpacity=max(0,min(1,floatval($p['opacity']??0.7)));
                $logoGrayscale=max(0,min(100,intval($p['grayscale']??100)));
                lnbld_add_css('#'.$lid.' .lnbld-logo-img{opacity:'.$logoOpacity.';filter:grayscale('.$logoGrayscale.'%);transition:all .3s}');
                lnbld_add_css('#'.$lid.' .lnbld-logo-img:hover{opacity:1;filter:grayscale(0%)}');
                foreach($logos as $l)
                    $html.='<div class="swiper-slide" style="display:flex;align-items:center;justify-content:center"><img class="lnbld-logo-img" src="'.esc_url($l).'" style="width:'.$w_logo.';max-width:100%;height:'.$h_logo.';object-fit:contain"></div>';
            } else {
                for($i=1;$i<=6;$i++)$html.='<div class="swiper-slide" style="display:flex;align-items:center;justify-content:center"><div style="height:50px;background:#f0f0f5;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#ccc;padding:0 28px;font-size:12px;font-weight:700;white-space:nowrap">Logo '.$i.'</div></div>';
            }
            $html.='</div><div class="swiper-button-next"></div><div class="swiper-button-prev"></div><div class="swiper-pagination"></div></div></div>';
            $GLOBALS['lnbld_slider_inits'][]=[
                'id'=>$lid,'type'=>'logo',
                'opts'=>['slidesPerView'=>max(1,intval($p['slidesPerView']??5)),'spaceBetween'=>max(0,intval($p['spaceBetween']??40)),'loop'=>true,'speed'=>3000,
                    'autoplay'=>['delay'=>0,'disableOnInteraction'=>false],
                    'breakpoints'=>[0=>['slidesPerView'=>min(2,max(1,intval($p['slidesPerView']??5)))],640=>['slidesPerView'=>min(3,max(1,intval($p['slidesPerView']??5)))],1024=>['slidesPerView'=>max(1,intval($p['slidesPerView']??5))]],
                    'pagination'=>['el'=>'.swiper-pagination','clickable'=>true],
                    'navigation'=>['nextEl'=>'.swiper-button-next','prevEl'=>'.swiper-button-prev']]
            ];
            return lnbld_slider_controls_css($lid,$p).$html;

        case 'testimonial-slider':
            $tid='lnbldt_'.esc_attr($id);$reviews=$p['reviews']??[];$cols=intval($p['cols']??2);
            $cardBg=(lnbld_css_color($p['cardBg']??'#ffffff')?:'#ffffff');
            $cardBorder=(lnbld_css_color($p['cardBorder']??'#e8e8f0')?:'#e8e8f0');
            $cardRadius=intval($p['cardRadius']??14);
            $reviewColor=(lnbld_css_color($p['reviewColor']??'#444444')?:'#444444');
            $reviewFs=intval($p['reviewFontSize']??15);
            $nameColor=(lnbld_css_color($p['nameColor']??'#111111')?:'#111111');
            $roleColor=(lnbld_css_color($p['roleColor']??'#999999')?:'#999999');
            $starColor=(lnbld_css_color($p['starColor']??'#FFD700')?:'#FFD700');
            $autoSpeed=intval($p['autoplaySpeed']??4000);
            $html='<div class="lnbld-testimonial-section" style="padding:'.(lnbld_css_val($p['padding']??'48px 24px')?:'48px 24px').';background:'.(lnbld_css_color($p['bg']??'#f9f9f9')?:'#f9f9f9').'">'.
                '<div class="swiper lnbld-testimonials" id="'.$tid.'"><div class="swiper-wrapper">';
            foreach($reviews as $r){
                $stars=str_repeat('<span style="color:'.$starColor.'">★</span>',intval($r['rating']??5));
                $initials=strtoupper(substr($r['name']??'?',0,1));
                $html.='<div class="swiper-slide"><div style="background:'.$cardBg.';border:1px solid '.$cardBorder.';border-radius:'.$cardRadius.'px;padding:28px;height:100%">'.
                    '<div style="font-size:22px;margin-bottom:14px;line-height:1">'.$stars.'</div>'.
                    '<p style="font-style:italic;color:'.$reviewColor.';font-size:'.$reviewFs.'px;line-height:1.7;margin:0 0 20px">"'.esc_html($r['text']??'').'"</p>'.
                    '<div style="display:flex;align-items:center;gap:12px">'.
                    '<div>'.(!empty($r['avatar'])?'<img src="'.esc_url($r['avatar']).'" style="width:48px;height:48px;border-radius:50%;object-fit:cover">':'<div style="width:48px;height:48px;border-radius:50%;background:#6C63FF;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:18px">'.$initials.'</div>').'</div>'.
                    '<div><strong style="display:block;font-size:15px;color:'.$nameColor.'">'.esc_html($r['name']??'').'</strong><span style="font-size:13px;color:'.$roleColor.'">'.esc_html($r['role']??'').'</span></div>'.
                    '</div></div></div>';
            }
            $html.='</div><div class="swiper-button-next"></div><div class="swiper-button-prev"></div><div class="lnbld-tes-pagination swiper-pagination" id="pag_'.$tid.'"></div></div></div>';
            $GLOBALS['lnbld_slider_inits'][]=[
                'id'=>$tid,'type'=>'testimonial','pagId'=>'pag_'.$tid,
                'opts'=>['slidesPerView'=>$cols,'spaceBetween'=>24,'loop'=>true,
                    'autoplay'=>['delay'=>$autoSpeed],
                    'breakpoints'=>[0=>['slidesPerView'=>1],768=>['slidesPerView'=>$cols]],
                    'pagination'=>['el'=>'#pag_'.$tid,'clickable'=>true],
                    'navigation'=>['nextEl'=>'.swiper-button-next','prevEl'=>'.swiper-button-prev']]
            ];
            return lnbld_slider_controls_css($tid,$p).$html;

        case 'image-carousel':
            $icid='lnbldic_'.esc_attr($id);$imgs=$p['images']??[];
            $icspv=max(1,intval($p['slidesPerView']??3));
            $icgap=max(0,intval($p['spaceBetween']??20));
            $icbr=intval($p['borderRadius']??0);
            $icw=lnbld_dim($p,'imageWidth','100%');
            $ich=lnbld_dim($p,'imageHeight','260px');
            $lightbox=($p['lightbox']??false)!==false&&($p['lightbox']??false)!=='false';
            $html='<div class="swiper lnbld-image-carousel" id="'.$icid.'"><div class="swiper-wrapper">';
            if(!empty($imgs)){
                foreach($imgs as $idx=>$img){
                    $imgTag='<img src="'.esc_url($img).'" alt="" loading="lazy" style="display:block;width:'.$icw.';height:'.$ich.';max-width:100%;object-fit:cover;border-radius:'.$icbr.'px">';
                    $media=$lightbox
                        ? '<a href="'.esc_url($img).'" class="lnbld-lb-item lnbld-image-carousel-lb" data-gid="'.$icid.'" data-idx="'.intval($idx).'" aria-label="Open image '.(intval($idx)+1).'" style="display:block;max-width:100%;line-height:0;cursor:zoom-in">'.$imgTag.'</a>'
                        : $imgTag;
                    $html.='<div class="swiper-slide" style="display:flex;align-items:center;justify-content:center">'.$media.'</div>';
                }
            } else {
                for($i=1;$i<=4;$i++)$html.='<div class="swiper-slide"><div style="width:'.$icw.';max-width:100%;height:'.$ich.';background:#eef0f6;border-radius:'.$icbr.'px;display:flex;align-items:center;justify-content:center;color:#aaa;font-size:18px;font-weight:600">Image '.$i.'</div></div>';
            }
            $html.='</div><div class="swiper-button-next"></div><div class="swiper-button-prev"></div><div class="swiper-pagination"></div></div>';
            $GLOBALS['lnbld_slider_inits'][]=[
                'id'=>$icid,'type'=>'image-carousel',
                'opts'=>['slidesPerView'=>$icspv,'spaceBetween'=>$icgap,'loop'=>($p['loop']??true)?true:false,
                    'autoplay'=>($p['autoplay']??false)?['delay'=>3000,'disableOnInteraction'=>false]:false,
                    'breakpoints'=>[0=>['slidesPerView'=>1,'spaceBetween'=>$icgap],640=>['slidesPerView'=>min(2,$icspv),'spaceBetween'=>$icgap],1024=>['slidesPerView'=>$icspv,'spaceBetween'=>$icgap]],
                    'pagination'=>['el'=>'.swiper-pagination','clickable'=>true],
                    'navigation'=>['nextEl'=>'.swiper-button-next','prevEl'=>'.swiper-button-prev']]
            ];
            return lnbld_slider_controls_css($icid,$p).$html;

        case 'image-slider':
            $iid='lnbldi_'.esc_attr($id);$imgs=$p['images']??[];
            $h=lnbld_dim($p,'height','500px');$effect=$p['effect']??'slide';$br=intval($p['borderRadius']??0);
            $html='<div class="swiper lnbld-image-slider" id="'.$iid.'" style="height:'.$h.';border-radius:'.$br.'px;overflow:hidden"><div class="swiper-wrapper">';
            if(!empty($imgs)){
                foreach($imgs as $img)$html.='<div class="swiper-slide"><img src="'.esc_url($img).'" style="width:100%;height:100%;object-fit:cover"></div>';
            } else {
                foreach(['#e8eaf6','#fce4ec','#e8f5e9'] as $i=>$c)
                    $html.='<div class="swiper-slide"><div style="width:100%;height:100%;background:'.$c.';display:flex;align-items:center;justify-content:center;color:#aaa;font-size:18px;font-weight:600">Slide '.($i+1).'</div></div>';
            }
            $html.='</div><div class="swiper-button-next"></div><div class="swiper-button-prev"></div><div class="swiper-pagination"></div></div>';
            $GLOBALS['lnbld_slider_inits'][]=[
                'id'=>$iid,'type'=>'image',
                'opts'=>['effect'=>$effect,'loop'=>true,'autoplay'=>['delay'=>3500],
                    'pagination'=>['el'=>'.swiper-pagination','clickable'=>true],
                    'navigation'=>['nextEl'=>'.swiper-button-next','prevEl'=>'.swiper-button-prev']]
            ];
            return lnbld_slider_controls_css($iid,$p).$html;

        /* ── BASIC ELEMENTS ── */
        case 'heading':
            $tag=in_array($p['tag']??'h2',['h1','h2','h3','h4','h5','h6'])?$p['tag']:'h2';
            $fs=lnbld_dim($p,'fontSize','32px');
            $st='font-size:'.$fs.';';
            $st.='color:'.(lnbld_css_color($p['color']??'#111')?:'#111').';';
            $st.='text-align:'.(lnbld_css_kw($p['align']??'left',['left','center','right','justify'])?:'left').';';
            $st.='font-weight:'.(lnbld_css_kw($p['fontWeight']??'700',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'400').';';
            $st.='margin:'.(lnbld_css_val($p['margin']??'0 0 16px')?:'0 0 16px').';';
            $st.='line-height:'.(lnbld_css_val($p['lineHeight']??'1.2')?:'1.2').';';
            if(!empty($p['fontFamily'])&&$p['fontFamily']!=='inherit')$st.='font-family:'.lnbld_css_font($p['fontFamily']).';';
            if(!empty($p['textTransform']))$st.='text-transform:'.lnbld_css_kw($p['textTransform'],['none','uppercase','lowercase','capitalize']).';';
            if(!empty($p['letterSpacing']))$st.='letter-spacing:'.lnbld_css_val($p['letterSpacing']).';';
            if(!empty($p['padding']))$st.='padding:'.lnbld_css_val($p['padding']).';';
            if(!empty($p['textShadow']))$st.='text-shadow:'.lnbld_css_free($p['textShadow']).';';
            // Headings allow basic inline formatting: em, strong, a, span
            $txt=wp_kses($p['text']??'',['em'=>[],'strong'=>[],'span'=>['style'=>true,'class'=>true],'a'=>['href'=>true,'title'=>true,'target'=>true],'br'=>[],'i'=>['class'=>true]]);
            // Auto-scale very large px headings on tablet/mobile unless the user
            // set their own per-device size (Responsive → Font Size).
            $hrf=is_array($p['respFont']??null)?$p['respFont']:[];
            if(($p['fontSizeUnit']??'px')==='px'&&is_numeric($p['fontSize']??'')){
                $hpx=floatval($p['fontSize']);
                $caps=['h1'=>[44,32],'h2'=>[36,28],'h3'=>[28,22]];
                if(isset($caps[$tag])){
                    $hSel='.lnbld-el-'.esc_attr($id).'>'.$tag;
                    if(empty($hrf['tablet'])&&$hpx>$caps[$tag][0])lnbld_add_css('@media(max-width:1024px){'.$hSel.'{font-size:'.$caps[$tag][0].'px!important}}');
                    if(empty($hrf['mobile'])&&$hpx>$caps[$tag][1])lnbld_add_css('@media(max-width:767px){'.$hSel.'{font-size:'.$caps[$tag][1].'px!important}}');
                }
            }
            return '<'.$tag.' style="'.$st.'">'.$txt.'</'.$tag.'>';

        case 'text':
            $fs=lnbld_dim($p,'fontSize','16px');
            $st='font-size:'.$fs.';';
            $st.='color:'.(lnbld_css_color($p['color']??'#444')?:'#444').';';
            $st.='text-align:'.(lnbld_css_kw($p['align']??'left',['left','center','right','justify'])?:'left').';';
            $st.='line-height:'.(lnbld_css_val($p['lineHeight']??'1.7')?:'1.7').';';
            $st.='margin:'.(lnbld_css_val($p['margin']??'0 0 16px')?:'0 0 16px').';';
            if(!empty($p['fontFamily'])&&$p['fontFamily']!=='inherit')$st.='font-family:'.lnbld_css_font($p['fontFamily']).';';
            if(!empty($p['textTransform']))$st.='text-transform:'.lnbld_css_kw($p['textTransform'],['none','uppercase','lowercase','capitalize']).';';
            if(!empty($p['letterSpacing']))$st.='letter-spacing:'.lnbld_css_val($p['letterSpacing']).';';
            if(!empty($p['padding']))$st.='padding:'.lnbld_css_val($p['padding']).';';
            $raw=$p['text']??'';
            $content=do_shortcode(wp_kses_post($raw));
            if(!preg_match('#<(?:p|div|ul|ol|li|h[1-6]|blockquote|pre|br)[^>]*>#i',$content)){
                $content=nl2br($content);
            }
            return '<div style="'.$st.'">'.$content.'</div>';

        case 'button':
            $fs=lnbld_dim($p,'fontSize','15px');$br=lnbld_dim($p,'borderRadius','8px');
            $bg=(lnbld_css_color($p['bg']??'#6C63FF')?:'#6C63FF');
            $clr=(lnbld_css_color($p['color']??'#fff')?:'#fff');
            $hoverBg=(lnbld_css_color($p['hoverBg']??'')?:'');
            $hoverClr=(lnbld_css_color($p['hoverColor']??'')?:'');
            $iconColor=(lnbld_css_color($p['iconColor']??'')?:'');
            $iconHoverColor=(lnbld_css_color($p['iconHoverColor']??'')?:'');
            $uid='btn_'.esc_attr($id);
            $btnSt='display:inline-flex;align-items:center;justify-content:center;';
            $btnSt.='background:'.$bg.';color:'.$clr.';';
            $btnSt.='padding:'.(lnbld_css_val($p['padding']??'11px 28px')?:'11px 28px').';';
            $btnSt.='border-radius:'.$br.';font-size:'.$fs.';';
            $btnSt.='font-weight:'.(lnbld_css_kw($p['fontWeight']??'600',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'400').';';
            $btnSt.='text-decoration:none;cursor:pointer;transition:background .2s,color .2s,opacity .2s;';
            if(!empty($p['fontFamily'])&&$p['fontFamily']!=='inherit')$btnSt.='font-family:'.lnbld_css_font($p['fontFamily']).';';
            if(!empty($p['border']))$btnSt.='border:'.lnbld_css_free($p['border']).';';
            else $btnSt.='border:none;';
            if(!empty($p['textTransform']))$btnSt.='text-transform:'.lnbld_css_kw($p['textTransform'],['none','uppercase','lowercase','capitalize']).';';
            if(!empty($p['width'])&&$p['width']==='full')$btnSt.='width:100%;';
            // Hover via scoped style
            $hoverCss='';
            if($hoverBg)$hoverCss.='background:'.$hoverBg.'!important;';
            if($hoverClr)$hoverCss.='color:'.$hoverClr.'!important;';
            if(!$hoverBg&&!$hoverClr)$hoverCss='opacity:.85;';
            lnbld_add_css('#'.$uid.':hover{'.$hoverCss.'}');
            // Icon color needs its own scoped rule (both normal and hover states)
            // since it can differ from the button's own text color.
            if($iconColor)lnbld_add_css('#'.$uid.' .lnbld-btn-icon{color:'.$iconColor.'!important}');
            if($iconHoverColor)lnbld_add_css('#'.$uid.':hover .lnbld-btn-icon{color:'.$iconHoverColor.'!important}');
    $styleTag='';
            $inner=esc_html($p['text']??'Button');
            if(!empty($p['icon']))$inner='<i class="ti ti-'.esc_attr($p['icon']).' lnbld-btn-icon" style="margin-right:6px"></i>'.$inner;
            $align=lnbld_css_kw($p['align']??'left',['left','center','right','justify'])?:'left';
            $wrapSt='text-align:'.$align.';';
            if(!empty($p['width'])&&$p['width']==='full')$wrapSt='display:block;';
            $target=($p['target']??'_self')==='_blank'?' target="_blank" rel="noopener"':'';
            return $styleTag.'<div style="'.$wrapSt.'"><a id="'.esc_attr($uid).'" href="'.esc_url($p['link']??'#').'"'.$target.' class="lnbld-btn lnbld-btn-el" style="'.$btnSt.'">'.$inner.'</a></div>';

        case 'image':
            if(empty($p['src'])&&empty($p['beforeSrc'])&&$p['widget']!=='flip')return '<div class="lnbld-img-empty" style="min-height:120px;background:#f0f0f5;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#ccc;font-size:13px">No image selected</div>';
            $h=lnbld_dim($p,'height','');$br=lnbld_dim($p,'borderRadius','0px');
            $widget=$p['widget']??'standard';

            // ── Flip widget ──
            if($widget==='flip'){
                $fh=lnbld_dim($p,'height','280px');$fw=lnbld_dim($p,'width','100%');
                $dir=$p['flipDir']??'horizontal';
                $flipAxis=$dir==='vertical'?'rotateX':'rotateY';
                $uid='flip_'.esc_attr($id);
                return '<div class="lnbld-flip-card" id="'.$uid.'" style="width:'.$fw.';height:'.$fh.';perspective:1000px;cursor:pointer">'.
                    '<div class="lnbld-flip-inner" style="position:relative;width:100%;height:100%;transform-style:preserve-3d;transition:transform 0.6s ease">'.
                    '<div class="lnbld-flip-front" style="position:absolute;inset:0;backface-visibility:hidden;-webkit-backface-visibility:hidden;border-radius:'.$br.';overflow:hidden">'.
                    (!empty($p['src'])?'<img src="'.esc_url($p['src']).'" alt="'.esc_attr($p['alt']??'').'" style="width:100%;height:100%;object-fit:'.(lnbld_css_kw($p['objectFit']??'cover',['cover','contain','fill','none','scale-down'])?:'cover').'">':'<div style="width:100%;height:100%;background:'.(lnbld_css_color($p['frontBg']??'#6C63FF')?:'#6C63FF').';display:flex;align-items:center;justify-content:center;color:#fff;font-size:20px;font-weight:700">'.esc_html($p['frontText']??'Front').'</div>').
                    '</div>'.
                    '<div class="lnbld-flip-back" style="position:absolute;inset:0;backface-visibility:hidden;-webkit-backface-visibility:hidden;transform:'.$flipAxis.'(180deg);background:'.(lnbld_css_color($p['backBg']??'#1a1a2e')?:'#1a1a2e').';border-radius:'.$br.';overflow:hidden;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;text-align:center">'.
                    (!empty($p['backSrc'])?'<img src="'.esc_url($p['backSrc']).'" alt="" style="width:100%;height:100%;object-fit:cover;position:absolute;inset:0">':'').
                    '<div style="position:relative;z-index:2;color:'.(lnbld_css_color($p['backColor']??'#ffffff')?:'#ffffff').'">'.
                    (!empty($p['backTitle'])?'<h3 style="font-size:20px;font-weight:800;margin:0 0 10px">'.esc_html($p['backTitle']).'</h3>':'').
                    (!empty($p['backText'])?'<p style="font-size:14px;opacity:.85;margin:0 0 16px;line-height:1.6">'.esc_html($p['backText']).'</p>':'').
                    (!empty($p['backBtnText'])?'<a href="'.esc_url($p['backBtnLink']??'#').'" style="background:'.(lnbld_css_color($p['backBtnBg']??'#6C63FF')?:'#6C63FF').';color:#fff;padding:10px 24px;border-radius:6px;text-decoration:none;font-weight:700;font-size:14px">'.esc_html($p['backBtnText']).'</a>':'').
                    '</div></div></div></div>'.
                    lnbld_add_css('#'.$uid.'.flipped .lnbld-flip-inner{transform:'.$flipAxis.'(180deg)}');
            }

            // ── Before/After widget ──
            if($widget==='before-after'){
                $uid2='ba_'.esc_attr($id);$fh=lnbld_dim($p,'height','400px');
                return '<div class="lnbld-before-after" id="'.$uid2.'" style="position:relative;overflow:hidden;border-radius:'.$br.';height:'.$fh.';user-select:none">'.
                    '<div class="lnbld-ba-after" style="position:absolute;inset:0"><img src="'.esc_url($p['afterSrc']??'').'" alt="After" style="width:100%;height:100%;object-fit:cover"></div>'.
                    '<div class="lnbld-ba-before" style="position:absolute;inset:0;overflow:hidden;width:50%"><img src="'.esc_url($p['beforeSrc']??'').'" alt="Before" style="width:100%;height:100%;object-fit:cover;min-width:'.lnbld_css_val($p['width']??'100%').';position:absolute;left:0;top:0"></div>'.
                    '<div class="lnbld-ba-handle" style="position:absolute;top:0;bottom:0;left:50%;transform:translateX(-50%);width:40px;display:flex;flex-direction:column;align-items:center;justify-content:center;cursor:ew-resize;z-index:10">'.
                    '<div style="width:3px;height:100%;background:'.(lnbld_css_color($p['handleColor']??'#ffffff')?:'#ffffff').';opacity:.9"></div>'.
                    '<div style="position:absolute;width:40px;height:40px;border-radius:50%;background:'.(lnbld_css_color($p['handleColor']??'#ffffff')?:'#ffffff').';display:flex;align-items:center;justify-content:center;box-shadow:0 2px 12px rgba(0,0,0,.3);font-size:16px;color:'.(lnbld_css_color($p['handleIconColor']??'#333')?:'#333').'">◁▷</div>'.
                    '</div>'.
                    (!empty($p['beforeLabel'])?'<div style="position:absolute;top:16px;left:16px;background:rgba(0,0,0,.6);color:#fff;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:700;z-index:5">'.esc_html($p['beforeLabel']).'</div>':'').
                    (!empty($p['afterLabel'])?'<div style="position:absolute;top:16px;right:16px;background:rgba(0,0,0,.6);color:#fff;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:700;z-index:5">'.esc_html($p['afterLabel']).'</div>':'').
                    '</div>';
            }

            // ── Standard image ──
            $st='width:100%;display:block;object-fit:'.(lnbld_css_kw($p['objectFit']??'cover',['cover','contain','fill','none','scale-down'])?:'cover').';border-radius:'.$br.';';
            if($h)$st.='height:'.$h.';';
            // Flip transforms
            $transform='';
            if(!empty($p['flipH']))$transform.='scaleX(-1) ';
            if(!empty($p['flipV']))$transform.='scaleY(-1) ';
            if($transform)$st.='transform:'.trim($transform).';';
            return '<img src="'.esc_url($p['src']??'').'" alt="'.esc_attr($p['alt']??'').'" style="'.$st.'">';

        case 'divider':
            return '<hr style="border:none;border-top:'.intval($p['thickness']??2).'px '.(lnbld_css_kw($p['style']??'solid',['solid','dashed','dotted','double','none'])?:'solid').' '.(lnbld_css_color($p['color']??'#e5e5e5')?:'#e5e5e5').';margin:'.(lnbld_css_val($p['margin']??'20px 0')?:'20px 0').'">';

        case 'spacer':
            return '<div style="height:'.lnbld_dim($p,'height','40px').'"></div>';

        case 'shortcode':
            $code=trim($p['code']??'');
            if(empty($code))return '<div style="padding:12px;border:1px dashed #ddd;border-radius:6px;color:#aaa;font-size:12px;text-align:center">Enter a shortcode in the Content panel</div>';
            // apply_filters('the_content') runs do_shortcode PLUS every plugin
            // filter hooked to the_content (many plugins ONLY work this way).
            // do_shortcode() alone misses those hooks which is why shortcodes
            // that depend on them showed raw text before.
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- re-invoking WP core's own the_content filter, not a hook this plugin defines
            $output=apply_filters('the_content',$code);
            // If the output equals the raw input, the shortcode was never processed
            if(trim($output)===trim($code)||trim($output)==='<p>'.trim($code).'</p>'){
                return '<div style="padding:12px;border:1px solid #ffe58f;border-radius:6px;background:#fffbe6;color:#875500;font-size:13px">'.
                    '⚠️ Shortcode not processed: <code>'.esc_html($code).'</code><br>'.
                    '<small style="opacity:.7">Make sure the plugin providing this shortcode is active.</small>'.
                    '</div>';
            }
            return $output;

        case 'html':
            // The raw code is always run through wp_kses_post() at save time in
            // lnbld_sanitize_widget_tree() (includes/ajax.php), for every user —
            // there is no capability-based exception. <script>/<style>/<iframe>/
            // on*= handlers and anything else outside wp_kses_post()'s allow-list
            // is stripped before it ever reaches the database, so this is not an
            // arbitrary-script-insertion vector.
            // Filtered again at render time (not just at save time): a saved
            // page/template row written before the save-time filter existed,
            // or written by any path that skipped it, must never be able to
            // put a <script>/event-handler into the page. wp_kses_post() is
            // idempotent, so already-clean content passes through unchanged.
            $code=wp_kses_post((string)($p['code']??''));
            if(empty(trim($code)))return'';
            // Process any embedded shortcodes
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized on save; see note above
            return do_shortcode($code);

        case 'icon':
            $sz=lnbld_dim($p,'size','32px');
            $url=esc_url($p['url']??'');
            $target=!empty($p['newTab'])?' target="_blank" rel="noopener noreferrer"':'';
            $iconColor=lnbld_css_color($p['color']??'#6C63FF')?:'#6C63FF';
            $inner='<i class="ti '.esc_attr($p['icon']??'ti-star').'" style="font-size:'.$sz.';color:'.$iconColor.'"></i>';
            if($url)$inner='<a href="'.$url.'"'.$target.' style="display:inline-block;line-height:1;text-decoration:none;color:inherit">'.$inner.'</a>';
            return '<div style="text-align:'.(lnbld_css_kw($p['align']??'center',['left','center','right','justify'])?:'left').'">'.$inner.'</div>';

        case 'audio':
            $src=esc_url($p['src']??'');
            if(!$src)return'';
            $audAttrs='';
            if(!empty($p['controls'])||!isset($p['controls']))$audAttrs.=' controls';
            if(!empty($p['autoplay']))$audAttrs.=' autoplay';
            if(!empty($p['loop']))$audAttrs.=' loop';
            if(!empty($p['muted']))$audAttrs.=' muted';
            $audId='lnbldau_'.esc_attr($id);
            $audColor=lnbld_css_color($p['color']??'#6C63FF')?:'#6C63FF';
            lnbld_add_css('#'.$audId.' audio{width:100%;accent-color:'.$audColor.'}');
            return '<div id="'.$audId.'"><audio src="'.$src.'"'.$audAttrs.'></audio></div>';

        case 'input':
            $inpId='lnbldin_'.esc_attr($id);
            $inpType=in_array($p['type']??'text',['text','email','tel','url','number','password','search'],true)?$p['type']:'text';
            $borderColor=lnbld_css_color($p['borderColor']??'#dddddd')?:'#dddddd';
            $focusColor=lnbld_css_color($p['focusColor']??'#6C63FF')?:'#6C63FF';
            $labelColor=lnbld_css_color($p['labelColor']??'#333333')?:'#333333';
            $inpFf=lnbld_css_font($p['fontFamily']??'');
            lnbld_add_css('#'.$inpId.' input:focus{border-color:'.$focusColor.'!important;outline:none;box-shadow:0 0 0 3px '.$focusColor.'22}');
            return '<div id="'.$inpId.'">'.
                (!empty($p['label'])?'<label style="display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:'.$labelColor.'">'.esc_html($p['label']).'</label>':'').
                '<input type="'.esc_attr($inpType).'" name="'.esc_attr($p['name']??'field_'.$id).'" placeholder="'.esc_attr($p['placeholder']??'').'"'.(!empty($p['required'])?' required':'').' style="width:100%;border:1px solid '.$borderColor.';border-radius:7px;padding:9px 13px;font-size:14px;box-sizing:border-box'.($inpFf?';font-family:'.$inpFf.',sans-serif':'').'">'.
                '</div>';

        case 'quote':
            $fs=lnbld_dim($p,'fontSize','18px');
            return '<blockquote style="background:'.(lnbld_css_color($p['bg']??'#f5f4ff')?:'#f5f4ff').';border-left:4px solid '.(lnbld_css_color($p['borderColor']??'#6C63FF')?:'#6C63FF').';padding:20px 24px;margin:0;border-radius:6px"><p style="font-style:italic;font-size:'.$fs.';color:'.(lnbld_css_color($p['color']??'#333')?:'#333').';margin:0 0 10px">"'.esc_html($p['text']??'').'"</p><cite style="color:#999;font-size:13px">— '.esc_html($p['author']??'').'</cite></blockquote>';

        case 'badge':
            $fs=lnbld_dim($p,'fontSize','12px');
            return '<span style="display:inline-block;background:'.(lnbld_css_color($p['bg']??'#6C63FF')?:'#6C63FF').';color:'.(lnbld_css_color($p['color']??'#fff')?:'#fff').';padding:'.(lnbld_css_val($p['padding']??'4px 14px')?:'4px 14px').';border-radius:'.(lnbld_css_val($p['borderRadius']??'20px')?:'20px').';font-size:'.$fs.';font-weight:700">'.esc_html($p['text']??'Badge').'</span>';

        /* ── ICON LIST ──
           Items are either plain strings (lists saved by older versions) or
           objects {text, icon, link, newTab}. Markers are rendered as real
           elements (not list-style) so they work in vertical and inline layout. */
        case 'list':
            $lid='lnbldil_'.esc_attr($id);
            $raw=$p['items']??['Item'];
            if(is_string($raw))$raw=preg_split('/\r\n|\r|\n/',trim($raw));
            if(!is_array($raw)||empty($raw))$raw=['Item'];
            $style=lnbld_css_kw($p['style']??'disc',['icon','disc','circle','square','decimal','none'])?:'disc';
            $defIcon=lnbld_icon_class($p['icon']??'ti-circle-check','ti-circle-check');
            $jMap=['left'=>'flex-start','center'=>'center','right'=>'flex-end'];
            $layD=($p['layout']??'vertical')==='inline'?'inline':'vertical';
            $layT=lnbld_css_kw($p['layoutTablet']??'',['vertical','inline'])?:$layD;
            $layM=lnbld_css_kw($p['layoutMobile']??'',['vertical','inline'])?:$layT;
            $alD=lnbld_css_kw($p['align']??'left',['left','center','right'])?:'left';
            $alT=lnbld_css_kw($p['alignTablet']??'',['left','center','right'])?:$alD;
            $alM=lnbld_css_kw($p['alignMobile']??'',['left','center','right'])?:$alT;
            $color=lnbld_css_color($p['color']??'#444444')?:'#444444';
            $hover=lnbld_css_color($p['hoverColor']??'');
            $iconColor=lnbld_css_color($p['iconColor']??'#6C63FF')?:'#6C63FF';
            $iconHover=lnbld_css_color($p['iconHoverColor']??'');
            $fs=lnbld_dim($p,'fontSize','16px');
            $ff=lnbld_css_font($p['fontFamily']??'inherit');
            $fw=lnbld_css_kw((string)($p['fontWeight']??'400'),['300','400','500','600','700','800'])?:'400';
            $iconSize=lnbld_dim($p,'iconSize','18px');
            $iconGap=max(0,intval($p['iconGap']??10));
            $spacing=max(0,intval($p['spacing']??8));
            $inlineGap=max(0,intval($p['inlineGap']??24));
            $valign=($p['iconAlign']??'center')==='top'?'flex-start':'center';
            $divider=!empty($p['divider'])&&$p['divider']!=='false';
            $divColor=lnbld_css_color($p['dividerColor']??'#e5e5e5')?:'#e5e5e5';

            // Container rules for one layout mode (re-emitted per breakpoint).
            $layRules=function($mode,$align) use($lid,$jMap,$spacing,$inlineGap,$divider,$divColor){
                $j=$jMap[$align]??'flex-start';
                if($mode==='inline'){
                    $r='#'.$lid.'{flex-direction:row;flex-wrap:wrap;align-items:center;justify-content:'.$j.';column-gap:'.$inlineGap.'px;row-gap:'.$spacing.'px}';
                    $r.='#'.$lid.' .lnbld-il-item,#'.$lid.' .lnbld-il-link{justify-content:flex-start}';
                    if($divider)$r.='#'.$lid.' .lnbld-il-item+.lnbld-il-item{border-top:0;padding-top:0;border-left:1px solid '.$divColor.';padding-left:'.$inlineGap.'px}';
                }else{
                    // Rows span the full width (so dividers line up); alignment moves the content inside each row
                    $r='#'.$lid.'{flex-direction:column;flex-wrap:nowrap;align-items:stretch;justify-content:flex-start;column-gap:0;row-gap:'.$spacing.'px}';
                    $r.='#'.$lid.' .lnbld-il-item,#'.$lid.' .lnbld-il-link{justify-content:'.$j.'}';
                    if($divider)$r.='#'.$lid.' .lnbld-il-item+.lnbld-il-item{border-left:0;padding-left:0;border-top:1px solid '.$divColor.';padding-top:'.$spacing.'px}';
                }
                // Text alignment follows the block alignment so wrapped lines line up
                $r.='#'.$lid.' .lnbld-il-text{text-align:'.$align.'}';
                return $r;
            };
            $css='#'.$lid.'{list-style:none;margin:0;padding:0;display:flex;color:'.$color.';font-size:'.$fs.';font-weight:'.$fw.';'.($ff&&$ff!=='inherit'?'font-family:'.$ff.',sans-serif;':'').'}'.
                '#'.$lid.' .lnbld-il-item{margin:0;padding:0;line-height:1.6;max-width:100%;list-style:none}'.
                '#'.$lid.' .lnbld-il-item,#'.$lid.' .lnbld-il-link{display:flex;align-items:'.$valign.';gap:'.$iconGap.'px}'.
                '#'.$lid.' .lnbld-il-link{color:inherit;text-decoration:none;transition:color .2s}'.
                '#'.$lid.' .lnbld-il-icon{flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;min-width:1em;line-height:1.6;font-size:'.$iconSize.';color:'.$iconColor.';transition:color .2s}'.
                '#'.$lid.' .lnbld-il-text{min-width:0;overflow-wrap:anywhere}'.
                ($hover?'#'.$lid.' .lnbld-il-link:hover,#'.$lid.' .lnbld-il-link:focus-visible{color:'.$hover.'}':'').
                ($iconHover?'#'.$lid.' .lnbld-il-link:hover .lnbld-il-icon{color:'.$iconHover.'}':'').
                $layRules($layD,$alD);
            if($layT!==$layD||$alT!==$alD)$css.='@media(max-width:1024px){'.$layRules($layT,$alT).'}';
            if($layM!==$layT||$alM!==$alT)$css.='@media(max-width:767px){'.$layRules($layM,$alM).'}';
            lnbld_add_css($css);

            $markers=['disc'=>'•','circle'=>'○','square'=>'▪'];
            $inlineTags=['strong'=>[],'em'=>[],'b'=>[],'i'=>['class'=>true],'span'=>['class'=>true,'style'=>true],'br'=>[],'small'=>[],'mark'=>[]];
            $li='';$n=0;
            foreach($raw as $it){
                $item=is_array($it)?$it:['text'=>(string)$it];
                $text=(string)($item['text']??'');
                if(trim($text)==='')continue;
                $n++;
                $link=!empty($item['link'])?esc_url($item['link']):'';
                if($style==='icon'){
                    $ic=!empty($item['icon'])?lnbld_icon_class($item['icon'],$defIcon):$defIcon;
                    $marker='<i class="ti '.esc_attr($ic).' lnbld-il-icon" aria-hidden="true"></i>';
                }elseif($style==='decimal'){
                    $marker='<span class="lnbld-il-icon" aria-hidden="true">'.$n.'.</span>';
                }elseif(isset($markers[$style])){
                    $marker='<span class="lnbld-il-icon" aria-hidden="true">'.$markers[$style].'</span>';
                }else $marker='';
                // A linked item can't contain another <a>, so only inline tags are kept there.
                $body=$marker.'<span class="lnbld-il-text">'.($link?wp_kses($text,$inlineTags):wp_kses_post($text)).'</span>';
                if($link){
                    $tgt=!empty($item['newTab'])&&$item['newTab']!=='false'?' target="_blank" rel="noopener noreferrer"':'';
                    $body='<a class="lnbld-il-link" href="'.$link.'"'.$tgt.'>'.$body.'</a>';
                }
                $li.='<li class="lnbld-il-item">'.$body.'</li>';
            }
            $tag=$style==='decimal'?'ol':'ul';
            return '<'.$tag.' id="'.$lid.'" class="lnbld-list-widget lnbld-il lnbld-il-'.$layD.'">'.$li.'</'.$tag.'>';

        /* ── ICON HEADING & DESCRIPTION (icon box) ── */
        case 'icon-box':
            $ib='lnbldib_'.esc_attr($id);
            $jMap=['left'=>'flex-start','center'=>'center','right'=>'flex-end'];
            $pos=lnbld_css_kw($p['iconPosition']??'top',['top','left','right'])?:'top';
            $posT=lnbld_css_kw($p['iconPositionTablet']??'',['top','left','right'])?:$pos;
            $posM=lnbld_css_kw($p['iconPositionMobile']??'',['top','left','right'])?:$posT;
            $alD=lnbld_css_kw($p['align']??'center',['left','center','right'])?:'center';
            $alT=lnbld_css_kw($p['alignTablet']??'',['left','center','right'])?:$alD;
            $alM=lnbld_css_kw($p['alignMobile']??'',['left','center','right'])?:$alT;
            $vAl=($p['iconVAlign']??'top')==='middle'?'center':'flex-start';
            $view=lnbld_css_kw($p['iconView']??'stacked',['default','stacked','framed'])?:'stacked';
            $shape=lnbld_css_kw($p['iconShape']??'circle',['circle','rounded','square'])?:'circle';
            $shapeR=['circle'=>'50%','rounded'=>'14px','square'=>'0'][$shape];
            $iSize=max(8,floatval($p['iconSize']??40));
            $iSizeT=!empty($p['iconSizeTablet'])?max(8,floatval($p['iconSizeTablet'])):0;
            $iSizeM=!empty($p['iconSizeMobile'])?max(8,floatval($p['iconSizeMobile'])):0;
            $iPad=max(0,floatval($p['iconPadding']??18));
            $iColor=lnbld_css_color($p['iconColor']??'#6C63FF')?:'#6C63FF';
            $iBg=lnbld_css_color($p['iconBg']??'#f0efff')?:'#f0efff';
            $iHover=lnbld_css_color($p['iconHoverColor']??'');
            $iHoverBg=lnbld_css_color($p['iconHoverBg']??'');
            $gap=max(0,intval($p['iconSpacing']??18));
            $ff=lnbld_css_font($p['fontFamily']??'inherit');$ffSt=$ff&&$ff!=='inherit'?'font-family:'.$ff.',sans-serif;':'';
            $tTag=(string)($p['titleTag']??'h3');
            if(!in_array($tTag,['h2','h3','h4','h5','h6','div','p'],true))$tTag='h3';
            $tSize=lnbld_dim($p,'titleSize','22px');
            $tSizeT=!empty($p['titleSizeTablet'])?floatval($p['titleSizeTablet']).'px':'';
            $tSizeM=!empty($p['titleSizeMobile'])?floatval($p['titleSizeMobile']).'px':'';
            $tColor=lnbld_css_color($p['titleColor']??'#111111')?:'#111111';
            $tHover=lnbld_css_color($p['titleHoverColor']??'');
            $tWeight=lnbld_css_kw((string)($p['titleWeight']??'700'),['400','500','600','700','800','900'])?:'700';
            $tSpace=max(0,intval($p['titleSpacing']??10));
            $dSize=lnbld_dim($p,'descSize','15px');
            $dSizeT=!empty($p['descSizeTablet'])?floatval($p['descSizeTablet']).'px':'';
            $dSizeM=!empty($p['descSizeMobile'])?floatval($p['descSizeMobile']).'px':'';
            $dColor=lnbld_css_color($p['descColor']??'#666666')?:'#666666';
            $dLh=lnbld_css_val($p['descLineHeight']??'1.7')?:'1.7';
            $boxBg=lnbld_css_color($p['boxBg']??'');
            $boxPad=lnbld_css_val($p['boxPadding']??'')?:'0';
            $boxPadM=lnbld_css_val($p['boxPaddingMobile']??'');
            $boxRad=max(0,intval($p['boxRadius']??0));
            $boxBorder=lnbld_css_free($p['boxBorder']??'');
            $boxShadow=lnbld_css_free($p['boxShadow']??'');
            $boxHoverShadow=lnbld_css_free($p['boxHoverShadow']??'');
            $anim=lnbld_css_kw($p['hoverAnim']??'none',['none','lift','grow'])?:'none';

            $dirOf=function($ps){return $ps==='left'?'row':($ps==='right'?'row-reverse':'column');};
            $layout=function($ps,$al) use($ib,$dirOf,$jMap,$vAl){
                $r='#'.$ib.'{flex-direction:'.$dirOf($ps).';text-align:'.$al.';align-items:'.($ps==='top'?$jMap[$al]:$vAl).'}';
                // Side layouts: content block stretches, icon keeps its size
                $r.='#'.$ib.' .lnbld-ib-content{'.($ps==='top'?'width:100%':'flex:1 1 auto;width:auto').'}';
                return $r;
            };
            $boxed=$view!=='default';
            $iconBox=function($sz) use($ib,$boxed,$iPad){
                $outer=$boxed?($sz+2*$iPad):$sz;
                return '#'.$ib.' .lnbld-ib-icon{width:'.$outer.'px;height:'.$outer.'px}#'.$ib.' .lnbld-ib-icon i{font-size:'.$sz.'px}';
            };
            $css='#'.$ib.'{display:flex;gap:'.$gap.'px;box-sizing:border-box;'.$ffSt.
                    ($boxBg?'background-color:'.$boxBg.';':'').'padding:'.$boxPad.';border-radius:'.$boxRad.'px;'.
                    ($boxBorder?'border:'.$boxBorder.';':'').($boxShadow?'box-shadow:'.$boxShadow.';':'').
                    'transition:transform .25s,box-shadow .25s}'.
                '#'.$ib.' .lnbld-ib-icon{flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;color:'.$iColor.';text-decoration:none;transition:color .2s,background-color .2s,border-color .2s,transform .25s;'.
                    ($view==='stacked'?'background-color:'.$iBg.';border-radius:'.$shapeR.';':'').
                    ($view==='framed'?'border:2px solid currentColor;border-radius:'.$shapeR.';':'').'}'.
                '#'.$ib.' .lnbld-ib-icon i{line-height:1;color:inherit}'.
                '#'.$ib.' .lnbld-ib-content{min-width:0}'.
                '#'.$ib.' .lnbld-ib-title{margin:0 0 '.$tSpace.'px;padding:0;font-size:'.$tSize.';font-weight:'.$tWeight.';color:'.$tColor.';line-height:1.3;'.$ffSt.'}'.
                '#'.$ib.' .lnbld-ib-title a{color:inherit;text-decoration:none;transition:color .2s}'.
                '#'.$ib.' .lnbld-ib-desc{margin:0;font-size:'.$dSize.';color:'.$dColor.';line-height:'.$dLh.';overflow-wrap:anywhere}'.
                '#'.$ib.' .lnbld-ib-desc p{margin:0 0 .6em}#'.$ib.' .lnbld-ib-desc p:last-child{margin-bottom:0}'.
                ($iHover?'#'.$ib.':hover .lnbld-ib-icon{color:'.$iHover.'}':'').
                ($iHoverBg&&$view==='stacked'?'#'.$ib.':hover .lnbld-ib-icon{background-color:'.$iHoverBg.'}':'').
                ($tHover?'#'.$ib.':hover .lnbld-ib-title{color:'.$tHover.'}':'').
                ($anim==='lift'?'#'.$ib.':hover{transform:translateY(-6px)}':'').
                ($anim==='grow'?'#'.$ib.':hover .lnbld-ib-icon{transform:scale(1.1)}':'').
                ($boxHoverShadow?'#'.$ib.':hover{box-shadow:'.$boxHoverShadow.'}':'').
                $layout($pos,$alD).$iconBox($iSize);
            $tab='';
            if($posT!==$pos||$alT!==$alD)$tab.=$layout($posT,$alT);
            if($iSizeT)$tab.=$iconBox($iSizeT);
            if($tSizeT)$tab.='#'.$ib.' .lnbld-ib-title{font-size:'.$tSizeT.'}';
            if($dSizeT)$tab.='#'.$ib.' .lnbld-ib-desc{font-size:'.$dSizeT.'}';
            if($tab)$css.='@media(max-width:1024px){'.$tab.'}';
            $mob='';
            if($posM!==$posT||$alM!==$alT)$mob.=$layout($posM,$alM);
            if($iSizeM)$mob.=$iconBox($iSizeM);
            if($tSizeM)$mob.='#'.$ib.' .lnbld-ib-title{font-size:'.$tSizeM.'}';
            if($dSizeM)$mob.='#'.$ib.' .lnbld-ib-desc{font-size:'.$dSizeM.'}';
            if($boxPadM)$mob.='#'.$ib.'{padding:'.$boxPadM.'}';
            if($mob)$css.='@media(max-width:767px){'.$mob.'}';
            lnbld_add_css($css);

            $link=!empty($p['link'])?esc_url($p['link']):'';
            $tgt=$link&&!empty($p['newTab'])&&$p['newTab']!=='false'?' target="_blank" rel="noopener noreferrer"':'';
            $wholeBox=$link&&!empty($p['linkBox'])&&$p['linkBox']!=='false';
            $iconCls=lnbld_icon_class($p['icon']??'ti-rocket','ti-rocket');
            $iconInner='<i class="ti '.esc_attr($iconCls).'" aria-hidden="true"></i>';
            $titleTxt=wp_kses($p['title']??'',['strong'=>[],'em'=>[],'span'=>['class'=>true],'br'=>[]]);
            $desc=wp_kses_post((string)($p['description']??''));
            if($desc!==''&&!preg_match('#<(?:p|div|ul|ol|li|h[1-6]|blockquote|br)[^>]*>#i',$desc))$desc=nl2br($desc);
            // Link the icon + title individually, or the whole box (no nested <a>).
            $iconHtml=($link&&!$wholeBox)
                ?'<a class="lnbld-ib-icon" href="'.$link.'"'.$tgt.' tabindex="-1" aria-hidden="true">'.$iconInner.'</a>'
                :'<span class="lnbld-ib-icon">'.$iconInner.'</span>';
            $titleHtml=$titleTxt!==''
                ?'<'.$tTag.' class="lnbld-ib-title">'.(($link&&!$wholeBox)?'<a href="'.$link.'"'.$tgt.'>'.$titleTxt.'</a>':$titleTxt).'</'.$tTag.'>'
                :'';
            $descHtml=$desc!==''?'<div class="lnbld-ib-desc">'.($wholeBox?wp_kses($desc,['strong'=>[],'em'=>[],'b'=>[],'i'=>['class'=>true],'span'=>['class'=>true],'br'=>[],'p'=>[]]):$desc).'</div>':'';
            $inner=$iconHtml.'<div class="lnbld-ib-content">'.$titleHtml.$descHtml.'</div>';
            return $wholeBox
                ?'<a id="'.$ib.'" class="lnbld-icon-box" href="'.$link.'"'.$tgt.' style="text-decoration:none;color:inherit">'.$inner.'</a>'
                :'<div id="'.$ib.'" class="lnbld-icon-box">'.$inner.'</div>';

        case 'social':
            $links=$p['links']??[['icon'=>'ti-brand-twitter','url'=>'#'],['icon'=>'ti-brand-facebook','url'=>'#']];
            $sz=lnbld_dim($p,'size','24px');
            $out='<div style="text-align:'.(lnbld_css_kw($p['align']??'center',['left','center','right','justify'])?:'left').'">';
            foreach($links as $l)$out.='<a href="'.esc_url($l['url']??'#').'" class="lnbld-social-link" style="margin:0 8px;color:'.(lnbld_css_color($p['color']??'#6C63FF')?:'#6C63FF').';display:inline-block;text-decoration:none"><i class="ti '.esc_attr($l['icon']??'ti-star').'" style="font-size:'.$sz.'"></i></a>';
            return $out.'</div>';

        case 'navbar':
            $links=$p['links']??[];
            $bg=(lnbld_css_color($p['bg']??'#1a1a2e')?:'#1a1a2e');
            $tc=(lnbld_css_color($p['textColor']??'#ffffff')?:'#ffffff');
            $fullWidth=!empty($p['fullWidth']);
            $mobileAnim=esc_attr($p['mobileAnim']??'slide');
            $innerSt='display:flex;align-items:center;justify-content:space-between;width:100%'.
                ($fullWidth?'':';max-width:1200px;margin:0 auto');

            // Logo
            if(!empty($p['logoImage'])){
                $logoInner='<img src="'.esc_url($p['logoImage']).'" alt="'.esc_attr(get_bloginfo('name')).
                    '" style="display:block;width:'.intval($p['logoWidth']??120).'px;height:auto">';
            } else {
                $logoInner='<span style="font-weight:800;font-size:'.intval($p['logoFontSize']??20).
                    'px;color:'.$tc.';font-family:'.lnbld_css_font($p['logoFontFamily']??'inherit').'">'.
                    esc_html($p['logo']??'Site').'</span>';
            }
            $logoHtml='<a href="'.esc_url(home_url('/')).'" class="lnbld-nav-logo" '.
                'style="text-decoration:none;flex-shrink:0;display:flex;align-items:center">'.
                $logoInner.'</a>';

            // ── Desktop menu ──────────────────────────────────────────────────
            $useWpMenu=!empty($p['wpMenu']);
            if($useWpMenu){
                $desktopMenu=wp_nav_menu([
                    'menu'       =>$p['wpMenu'],
                    'container'  =>false,
                    'items_wrap' =>'<ul class="lnbld-navbar-ul" style="display:flex;align-items:center;'.
                                   'list-style:none;margin:0;padding:0;gap:'.intval($p['linkGap']??28).'px">%3$s</ul>',
                    'walker'     =>new LNBLD_Nav_Walker($p),
                    'echo'       =>false,
                    'fallback_cb'=>false,
                ]);
                $desktopLinksHtml=$desktopMenu?:'';
            } else {
                // Manual links (no dropdown support)
                $litems=implode('',array_map(fn($l)=>
                    '<li class="lnbld-menu-item"><a href="'.esc_url($l['url']??'#').'" class="lnbld-menu-link" '.
                    'style="color:'.$tc.';text-decoration:none;font-weight:'.(lnbld_css_kw($p['linkWeight']??'500',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'500').
                    ';font-size:'.intval($p['linkSize']??15).'px;font-family:'.lnbld_css_font($p['linkFontFamily']??'inherit').
                    ';white-space:nowrap">'.esc_html($l['label']??'').'</a></li>',
                $links));
                $desktopLinksHtml='<ul class="lnbld-navbar-ul" style="display:flex;align-items:center;list-style:none;'.
                    'margin:0;padding:0;gap:'.intval($p['linkGap']??28).'px">'.$litems.'</ul>';
            }

            // ── Mobile menu ───────────────────────────────────────────────────
            $mobileBg=lnbld_css_color(!empty($p['mobileBg'])?$p['mobileBg']:($p['bg']??'#1a1a2e'))?:'#1a1a2e';
            if($useWpMenu){
                $mobileMenu=wp_nav_menu([
                    'menu'       =>$p['wpMenu'],
                    'container'  =>false,
                    'items_wrap' =>'<ul class="lnbld-mob-list" style="list-style:none;margin:0;padding:0">%3$s</ul>',
                    'walker'     =>new LNBLD_Mobile_Nav_Walker($p),
                    'echo'       =>false,
                    'fallback_cb'=>false,
                ]);
                $mobileListHtml=$mobileMenu?:'';
            } else {
                $mobItems=implode('',array_map(fn($l)=>
                    '<li style="border-bottom:1px solid rgba(255,255,255,.08)">'.
                    '<a href="'.esc_url($l['url']??'#').'" style="display:block;color:'.$tc.
                    ';text-decoration:none;font-weight:'.(lnbld_css_kw($p['linkWeight']??'500',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'500').
                    ';font-size:'.intval($p['linkSize']??15).'px;padding:13px 20px">'.
                    esc_html($l['label']??'').'</a></li>',
                $links));
                $mobileListHtml='<ul class="lnbld-mob-list" style="list-style:none;margin:0;padding:0">'.$mobItems.'</ul>';
            }

            // ── Off-screen (off-canvas) menu + hamburger breakpoint ───────────
            $navType=lnbld_css_kw($p['mobileType']??'dropdown',['dropdown','offscreen-left','offscreen-right'])?:'dropdown';
            $navBp=lnbld_css_kw($p['menuBreakpoint']??'mobile',['mobile','tablet','always'])?:'mobile';
            if($navType!=='dropdown'){
                $offDir=$navType==='offscreen-left'?'left':'right';
                $offW=max(200,min(600,intval($p['drawerWidth']??300)));
                $offClose='<button type="button" class="lnbld-offscreen-close" aria-label="Close menu" '.
                    'style="position:absolute;top:14px;'.($offDir==='left'?'right':'left').':14px;background:none;border:none;cursor:pointer;padding:8px;color:'.$tc.';line-height:0">'.
                    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:24px;height:24px" aria-hidden="true">'.
                    '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>';
                $offLogo=!empty($p['drawerShowLogo'])&&$p['drawerShowLogo']!=='false'
                    ?'<div class="lnbld-offscreen-logo" style="padding:0 20px 18px">'.$logoHtml.'</div>':'';
                $mobilePanel=
                    '<div class="lnbld-offscreen-backdrop" style="display:none"></div>'.
                    '<div class="lnbld-mobile-menu lnbld-offscreen lnbld-offscreen-'.$offDir.'" role="dialog" aria-modal="true" aria-label="Menu" '.
                        'style="background:'.$mobileBg.';width:'.$offW.'px">'.
                        $offClose.$offLogo.$mobileListHtml.
                    '</div>';
            }else{
                $mobilePanel='<div class="lnbld-mobile-menu" style="display:none;background:'.$mobileBg.'">'.$mobileListHtml.'</div>';
            }

            return
            '<nav class="lnbld-navbar lnbld-nav-bp-'.$navBp.($fullWidth?' lnbld-navbar-fw':'').'" '.
                'data-mobile-anim="'.$mobileAnim.'" data-mobile-type="'.esc_attr($navType).'" '.
                'style="background:'.$bg.';padding:'.(lnbld_css_val($p['padding']??'14px 24px')?:'14px 24px').';'.
                'position:relative;box-sizing:border-box;width:100%">'.

                '<div class="lnbld-navbar-inner" style="'.$innerSt.'">'.
                    $logoHtml.
                    $desktopLinksHtml.
                    '<button class="lnbld-nav-toggle" aria-label="Open menu" aria-expanded="false" '.
                        'style="background:none;border:none;cursor:pointer;padding:6px;flex-shrink:0;line-height:1">'.
                        '<span class="lnbld-hamburger" style="--hc:'.(lnbld_css_color($p['textColor']??'#ffffff')?:'#ffffff').'">'.
                            '<span></span><span></span><span></span>'.
                        '</span>'.
                    '</button>'.
                '</div>'.

                $mobilePanel.

            '</nav>';

        case 'progress':
            return '<div style="padding:8px 0">'.
                '<div style="display:flex;justify-content:space-between;font-size:13px;font-weight:600;color:#444;margin-bottom:8px"><span>'.esc_html($p['label']??'Progress').'</span><span>'.intval($p['value']??80).'%</span></div>'.
                '<div style="height:'.intval($p['height']??8).'px;background:'.(lnbld_css_color($p['bg']??'#f0f0f0')?:'#f0f0f0').';border-radius:99px;overflow:hidden">'.
                '<div style="height:100%;width:'.intval($p['value']??80).'%;background:'.(lnbld_css_color($p['color']??'#6C63FF')?:'#6C63FF').';border-radius:99px"></div>'.
                '</div></div>';

        case 'counter':
            $fs=lnbld_dim($p,'fontSize','48px');
            return '<div style="text-align:center;padding:20px"><div style="font-size:'.$fs.';font-weight:800;color:'.(lnbld_css_color($p['color']??'#6C63FF')?:'#6C63FF').'">'.intval($p['value']??0).esc_html($p['suffix']??'+').'</div><div style="font-size:14px;color:#888;margin-top:8px">'.esc_html($p['label']??'').'</div></div>';

        case 'tabs':
            $tabId='lnbldtab_'.esc_attr($id);
            $items=$p['items']??[];
            if(empty($items))return '';
            $activeColor=(lnbld_css_color($p['activeColor']??'#6C63FF')?:'#6C63FF');
            $tabColor=(lnbld_css_color($p['tabColor']??'#555555')?:'#555555');
            $tabBg=(lnbld_css_color($p['tabBg']??'transparent')?:'transparent');
            $tabBorderRadius=intval($p['tabBorderRadius']??8);
            $activeBg=(lnbld_css_color($p['activeBg']??'#f0efff')?:'#f0efff');
            $activeUnderline=lnbld_css_color($p['activeUnderline']??$activeColor)?:$activeColor;
            $activeUnderlineW=intval($p['activeUnderlineWidth']??3);
            $fw=lnbld_css_kw($p['fontWeight']??'600',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'600';
            $lt=lnbld_css_val($p['letterSpacing']??'');
            $tt=lnbld_css_kw($p['textTransform']??'none',['none','uppercase','lowercase','capitalize'])?:'none';
            $ff=lnbld_css_font($p['fontFamily']??'inherit');
            $ffSt=$ff&&$ff!=='inherit'?'font-family:'.$ff.',sans-serif;':'';
            $fsD=lnbld_dim($p,'fontSize','14px');
            $fsT=!empty($p['fontSizeTablet'])?intval($p['fontSizeTablet']).lnbld_css_val($p['fontSizeTabletUnit']??'px'):'13px';
            $fsM=!empty($p['fontSizeMobile'])?intval($p['fontSizeMobile']).lnbld_css_val($p['fontSizeMobileUnit']??'px'):'12px';
            $panelBg=(lnbld_css_color($p['panelBg']??'#ffffff')?:'#ffffff');
            $panelPad=(lnbld_css_val($p['panelPadding']??'20px')?:'20px');
            $panelBorder=lnbld_css_free($p['panelBorder']??'1px solid #eeeeee');
            $panelRadius=intval($p['panelRadius']??0);
            $contentColor=(lnbld_css_color($p['contentColor']??'#333333')?:'#333333');
            $cfSz=lnbld_dim($p,'contentFontSize','15px');
            $tabBorderW=intval($p['tabBorderWidth']??0);
            $tabBorderCol=(lnbld_css_color($p['tabBorderColor']??'#dddddd')?:'#dddddd');
            $borderCSS=$tabBorderW>0?'border:'.$tabBorderW.'px solid '.$tabBorderCol.';':'';
            lnbld_add_css(
                '#'.$tabId.' .lnbld-tab-btns{display:flex;flex-wrap:wrap;border-bottom:'.$activeUnderlineW.'px solid #eee;margin-bottom:0}'.
                '#'.$tabId.' .lnbld-tab-btn{border:none;cursor:pointer;padding:10px 20px;font-size:'.$fsD.';font-weight:'.$fw.';color:'.$tabColor.';background:'.$tabBg.';'.$borderCSS.'border-radius:'.$tabBorderRadius.'px '.$tabBorderRadius.'px 0 0;border-bottom:none;transition:all .2s;'.$ffSt.($lt?'letter-spacing:'.$lt.';':'').($tt&&$tt!=='none'?'text-transform:'.$tt.';':'').'}'.
                '#'.$tabId.' .lnbld-tab-btn.lnbld-active{color:'.$activeColor.';background:'.$activeBg.';border-bottom:'.$activeUnderlineW.'px solid '.$activeUnderline.'}'.
                '#'.$tabId.' .lnbld-tab-btn:hover:not(.lnbld-active){color:'.$activeColor.'}'.
                '#'.$tabId.' .lnbld-tab-panel{display:none;background:'.$panelBg.';padding:'.$panelPad.';border:'.$panelBorder.';border-top:none;border-radius:0 0 '.$panelRadius.'px '.$panelRadius.'px;color:'.$contentColor.';font-size:'.$cfSz.'}'.
                '#'.$tabId.' .lnbld-tab-panel.lnbld-active{display:block}'.
                '@media(max-width:1024px){#'.$tabId.' .lnbld-tab-btn{font-size:'.$fsT.'}}'.
                '@media(max-width:767px){#'.$tabId.' .lnbld-tab-btn{font-size:'.$fsM.';padding:8px 12px}#'.$tabId.' .lnbld-tab-panel{padding:14px}}'
            );
            $btns='<div class="lnbld-tab-btns">';
            $panels='<div class="lnbld-tab-panels">';
            foreach($items as $ti=>$item){
                $label=esc_html($item['label']??('Tab '.($ti+1)));
                $content=wp_kses_post($item['content']??$item['body']??'');
                $active=$ti===0;
                $btns.='<button class="lnbld-tab-btn'.($active?' lnbld-active':'').'" data-target="'.esc_attr($tabId.'_p'.$ti).'" style="outline:none" aria-selected="'.($active?'true':'false').'">'.$label.'</button>';
                $panels.='<div id="'.esc_attr($tabId.'_p'.$ti).'" class="lnbld-tab-panel'.($active?' lnbld-active':'').'">'.$content.'</div>';
            }
            $btns.='</div>';$panels.='</div>';
            return '<div id="'.esc_attr($tabId).'" class="lnbld-tabs" role="tablist">'.$btns.$panels.'</div>';

        case 'accordion':
            $accId='lnbldacc_'.esc_attr($id);
            $items=$p['items']??[];
            if(empty($items))return '';
            // Accordion behavior: 'single' closes other items when one opens;
            // 'multiple' allows any number of items to remain open at once.
            $accMode=($p['accordionMode']??'single')==='multiple'?'multiple':'single';
            $headerColor=(lnbld_css_color($p['headerColor']??'#333333')?:'#333333');
            $headerBg=(lnbld_css_color($p['headerBg']??'#fafafa')?:'#fafafa');
            $borderColor=(lnbld_css_color($p['borderColor']??'#e8e8f0')?:'#e8e8f0');
            $br=intval($p['borderRadius']??8);
            $iconColor=(lnbld_css_color($p['iconColor']??'#666666')?:'#666666');
            $activeColor=(lnbld_css_color($p['activeColor']??'#6C63FF')?:'#6C63FF');
            $activeBg=(lnbld_css_color($p['activeBg']??'#f0efff')?:'#f0efff');
            $activeBorderColor=lnbld_css_color($p['activeBorderColor']??$activeColor);
            $activeIconColor=lnbld_css_color($p['activeIconColor']??$activeColor);
            $ff=lnbld_css_font($p['fontFamily']??'inherit');
            $ffSt=$ff&&$ff!=='inherit'?'font-family:'.$ff.',sans-serif;':'';
            $fw=lnbld_css_kw($p['fontWeight']??'700',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'700';
            $lt=lnbld_css_val($p['letterSpacing']??'');
            $tt=lnbld_css_kw($p['textTransform']??'none',['none','uppercase','lowercase','capitalize'])?:'none';
            $fsD=lnbld_dim($p,'fontSize','15px');
            $fsT=!empty($p['fontSizeTablet'])?intval($p['fontSizeTablet']).lnbld_css_val($p['fontSizeTabletUnit']??'px'):'14px';
            $fsM=!empty($p['fontSizeMobile'])?intval($p['fontSizeMobile']).lnbld_css_val($p['fontSizeMobileUnit']??'px'):'13px';
            $bodyBg=(lnbld_css_color($p['bodyBg']??'#ffffff')?:'#ffffff');
            $bodyColor=(lnbld_css_color($p['bodyColor']??'#555555')?:'#555555');
            $bodyPad=lnbld_css_free($p['bodyPadding']??'16px 18px');
            $bodyBorderColor=lnbld_css_color($p['bodyBorderColor']??$activeColor);
            $cfSz=lnbld_dim($p,'contentFontSize','15px');
            $lh=(lnbld_css_val($p['lineHeight']??'1.7')?:'1.7');
            lnbld_add_css(
                '#'.$accId.' .lnbld-acc-hdr{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;cursor:pointer;font-size:'.$fsD.';font-weight:'.$fw.';color:'.$headerColor.';'.$ffSt.($lt?'letter-spacing:'.$lt.';':'').($tt&&$tt!=='none'?'text-transform:'.$tt.';':'').'background:'.$headerBg.';border:1px solid '.$borderColor.';border-radius:'.$br.'px;margin-bottom:4px;transition:all .2s;user-select:none}'.
                '#'.$accId.' .lnbld-acc-hdr .lnbld-acc-icon{font-size:18px;font-weight:300;transition:transform .25s;flex-shrink:0;color:'.$iconColor.'}'.
                '#'.$accId.' .lnbld-acc-hdr:hover,#'.$accId.' .lnbld-acc-hdr.lnbld-open{color:'.$activeColor.';background:'.$activeBg.';border-color:'.$activeBorderColor.'}'.
                '#'.$accId.' .lnbld-acc-hdr.lnbld-open{border-radius:'.$br.'px '.$br.'px 0 0;margin-bottom:0}'.
                '#'.$accId.' .lnbld-acc-hdr.lnbld-open .lnbld-acc-icon{transform:rotate(180deg);color:'.$activeIconColor.'}'.
                '#'.$accId.' .lnbld-acc-body{display:none;padding:'.$bodyPad.';background:'.$bodyBg.';border:1px solid '.$bodyBorderColor.';border-top:none;border-radius:0 0 '.$br.'px '.$br.'px;color:'.$bodyColor.';font-size:'.$cfSz.';line-height:'.$lh.';margin-bottom:4px}'.
                '#'.$accId.' .lnbld-acc-body.lnbld-open{display:block}'.
                '@media(max-width:1024px){#'.$accId.' .lnbld-acc-hdr{font-size:'.$fsT.'}}'.
                '@media(max-width:767px){#'.$accId.' .lnbld-acc-hdr{font-size:'.$fsM.'}}'
            );
            $o='<div id="'.esc_attr($accId).'" class="lnbld-accordion" data-accordion-mode="'.esc_attr($accMode).'">';
            foreach($items as $ai=>$item){
                $label=esc_html($item['label']??$item['title']??('Item '.($ai+1)));
                $content=wp_kses_post($item['content']??$item['body']??'');
                $open=$ai===0;
                $o.='<div class="lnbld-acc-item">'.
                    '<div class="lnbld-acc-hdr'.($open?' lnbld-open':'').'" role="button" tabindex="0" aria-expanded="'.($open?'true':'false').'">'.
                        '<span>'.$label.'</span><span class="lnbld-acc-icon">▾</span>'.
                    '</div>'.
                    '<div class="lnbld-acc-body'.($open?' lnbld-open':'').'">'.$content.'</div>'.
                '</div>';
            }
            return $o.'</div>';


        case 'form':
            return lnbld_render_form($p,$id);

        /* ══════════════════════════════════════════════════════
           DYNAMIC POST ELEMENTS — built for Single Post templates.
           These read the post currently being viewed via standard
           WordPress template tags, so they show real data on an
           actual single post (and just reflect the current page's
           own data if used elsewhere).
           ══════════════════════════════════════════════════════ */
        case 'post-title':
            $tag=in_array($p['tag']??'h1',['h1','h2','h3','h4','h5','h6','p','div'])?($p['tag']??'h1'):'h1';
            $ptId='lnbldpt_'.esc_attr($id);
            $szD=lnbld_dim($p,'fontSize','32px');
            $szT=!empty($p['fontSizeTablet'])?intval($p['fontSizeTablet']).lnbld_css_val($p['fontSizeTabletUnit']??'px'):'26px';
            $szM=!empty($p['fontSizeMobile'])?intval($p['fontSizeMobile']).lnbld_css_val($p['fontSizeMobileUnit']??'px'):'22px';
            lnbld_add_css('#'.$ptId.'{font-size:'.$szD.'}@media(max-width:1024px){#'.$ptId.'{font-size:'.$szT.'}}@media(max-width:767px){#'.$ptId.'{font-size:'.$szM.'}}');
            $ff=lnbld_css_font($p['fontFamily']??'inherit');
            $title=get_the_title();
            $st='margin:0;font-weight:'.(lnbld_css_kw($p['fontWeight']??'800',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'400').';color:'.(lnbld_css_color($p['color']??'#111111')?:'#111111').';';
            $st.='text-align:'.(lnbld_css_kw($p['align']??'left',['left','center','right','justify'])?:'left').';line-height:'.(lnbld_css_val($p['lineHeight']??'1.25')?:'1.25').';';
            if($ff&&$ff!=='inherit')$st.='font-family:'.$ff.',sans-serif;';
            $inner=!empty($p['linkToPost'])?'<a href="'.esc_url(get_permalink()).'" style="color:inherit;text-decoration:none">'.esc_html($title).'</a>':esc_html($title);
            return '<'.$tag.' id="'.$ptId.'" style="'.$st.'">'.$inner.'</'.$tag.'>';

        case 'post-featured-image':
            $size=esc_attr($p['size']??'large');
            $ar=lnbld_css_val($p['aspectRatio']??'16/9')?:'16/9';
            $fit=lnbld_css_kw($p['objectFit']??'cover',['cover','contain','fill','none','scale-down'])?:'cover';
            $br=intval($p['borderRadius']??8);
            $link=!empty($p['linkToPost']);

            // Resolve post ID robustly — the content filter might run in a context
            // where get_the_ID() returns 0 if the global $post was reset.
            $pid=get_the_ID();
            if(!$pid){global $post;$pid=intval($post->ID??0);}

            $wrapSt='width:100%;position:relative;overflow:hidden;border-radius:'.$br.'px;';
            // aspect-ratio establishes height; the inner img uses position:absolute+inset
            // so height:100% always works regardless of browser support for the combo.
            $wrapSt.='aspect-ratio:'.$ar.';background:#e8e8ee;';

            if(!$pid||!has_post_thumbnail($pid)){
                // Post has no featured image — collapse for site visitors,
                // show a clear, visible message for editors.
                if(!current_user_can('edit_posts'))return'';
                return '<div style="'.$wrapSt.'display:flex;align-items:center;justify-content:center">'.
                    '<div style="text-align:center;color:#888;font-size:13px;padding:20px">'.
                        '<div style="font-size:36px;margin-bottom:8px">🖼</div>'.
                        '<div style="font-weight:600">No featured image</div>'.
                        '<div style="font-size:11px;margin-top:4px;opacity:.7">Set one in the post editor → Featured Image</div>'.
                    '</div></div>';
            }

            // Get the URL directly so we control the img markup completely
            $url=get_the_post_thumbnail_url($pid,$size)?:get_the_post_thumbnail_url($pid,'full');
            if(!$url){
                if(!current_user_can('edit_posts'))return'';
                return '<div style="'.$wrapSt.'display:flex;align-items:center;justify-content:center;color:#999;font-size:13px">Image file not found</div>';
            }
            $alt=esc_attr(get_the_title($pid));
            // position:absolute + inset:0 fills the aspect-ratio container reliably
            $imgTag='<img src="'.esc_url($url).'" alt="'.$alt.'" '.
                'style="position:absolute;inset:0;width:100%;height:100%;object-fit:'.$fit.';display:block" '.
                'loading="eager" decoding="auto">';
            $inner='<div style="'.$wrapSt.'">'.$imgTag.'</div>';
            return $link?'<a href="'.esc_url(get_permalink($pid)).'" style="display:block">'.$inner.'</a>':$inner;

        case 'post-meta':
            $parts=[];
            if($p['showAuthor']??true)$parts[]='<span><i class="ti ti-user" style="margin-right:4px;vertical-align:-2px"></i>'.esc_html(get_the_author()).'</span>';
            if($p['showDate']??true)$parts[]='<span><i class="ti ti-calendar" style="margin-right:4px;vertical-align:-2px"></i>'.esc_html(get_the_date()).'</span>';
            if(!empty($p['showCategory'])){
                $cats=get_the_category();
                if($cats)$parts[]='<span><i class="ti ti-folder" style="margin-right:4px;vertical-align:-2px"></i>'.esc_html($cats[0]->name).'</span>';
            }
            if(!empty($p['showReadTime'])){
                $wc=str_word_count(wp_strip_all_tags(get_the_content()));
                $mins=max(1,round($wc/200));
                $parts[]='<span><i class="ti ti-clock" style="margin-right:4px;vertical-align:-2px"></i>'.$mins.' min read</span>';
            }
            if(!$parts)return'';
            $sep=esc_html($p['separator']??'•');
            $st='display:flex;flex-wrap:wrap;gap:14px;align-items:center;font-size:'.lnbld_dim($p,'fontSize','13px').';color:'.(lnbld_css_color($p['color']??'#888888')?:'#888888').';';
            return '<div style="'.$st.'">'.implode('<span style="color:#ccc">'.$sep.'</span>',$parts).'</div>';

        case 'post-categories':
            $cats=get_the_category();
            if(!$cats)return'';
            $bg=(lnbld_css_color($p['bg']??'#6C63FF')?:'#6C63FF');$col=(lnbld_css_color($p['color']??'#ffffff')?:'#ffffff');
            $brC=intval($p['borderRadius']??20);$fsC=lnbld_dim($p,'fontSize','12px');
            $o='<div style="display:flex;flex-wrap:wrap;gap:'.intval($p['gap']??8).'px">';
            foreach($cats as $cat)$o.='<a href="'.esc_url(get_category_link($cat)).'" style="background:'.$bg.';color:'.$col.';font-size:'.$fsC.';padding:5px 14px;border-radius:'.$brC.'px;text-decoration:none;font-weight:600">'.esc_html($cat->name).'</a>';
            return $o.'</div>';

        case 'post-tags':
            $tags=get_the_tags();
            if(!$tags)return'';
            $bg=(lnbld_css_color($p['bg']??'#f0efff')?:'#f0efff');$col=(lnbld_css_color($p['color']??'#6C63FF')?:'#6C63FF');
            $brT=intval($p['borderRadius']??6);$fsT=lnbld_dim($p,'fontSize','12px');
            $o='<div style="display:flex;flex-wrap:wrap;align-items:center;gap:'.intval($p['gap']??8).'px">';
            if(!empty($p['prefix']))$o.='<span style="font-size:'.$fsT.';color:#999;font-weight:600">'.esc_html($p['prefix']).'</span>';
            foreach($tags as $tag)$o.='<a href="'.esc_url(get_tag_link($tag)).'" style="background:'.$bg.';color:'.$col.';font-size:'.$fsT.';padding:4px 12px;border-radius:'.$brT.'px;text-decoration:none">#'.esc_html($tag->name).'</a>';
            return $o.'</div>';

        case 'post-content':
            global $post;
            $rawContent=$post->post_content??'';
            // If this post/page's own content IS a [vcb_page] shortcode,
            // it's built entirely with the visual builder and has no
            // separate "post content" to show — attempting to render it
            // would just try to display the page inside itself. This
            // element is meant for Single Post Templates applied to
            // posts with normal written content, not builder-made pages.
            if(has_shortcode($rawContent,'vcb_page')){
                // Logged-in editors get the explanation; regular visitors
                // just see nothing here instead of internal builder text.
                if(!current_user_can('edit_posts'))return'';
                return '<div style="padding:14px;background:#f7f7fb;border:1px dashed #ddd;border-radius:8px;color:#999;font-size:13px;text-align:center">This page doesn\'t have separate "post content" to show — it\'s built entirely with the page builder. The Post Content element is meant for Single Post Templates, not regular pages.</div>';
            }
            /* Run the normal content pipeline (shortcodes, embeds, blocks,
               wpautop) while preventing recursive re-entry into our own
               single-template override filter on 'the_content'. */
            remove_filter('the_content','lnbld_safe_maybe_override_single_content',20);
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- re-invoking WP core's own the_content filter, not a hook this plugin defines
            $renderedContent=apply_filters('the_content',$rawContent);
            add_filter('the_content','lnbld_safe_maybe_override_single_content',20);
            $pcId='lnbldpc_'.esc_attr($id);
            $szD=lnbld_dim($p,'fontSize','16px');$szT=!empty($p['fontSizeTablet'])?intval($p['fontSizeTablet']).lnbld_css_val($p['fontSizeTabletUnit']??'px'):'15px';$szM=!empty($p['fontSizeMobile'])?intval($p['fontSizeMobile']).lnbld_css_val($p['fontSizeMobileUnit']??'px'):'14px';
            $ff=lnbld_css_font($p['fontFamily']??'inherit');
            $hCol=(lnbld_css_color($p['headingColor']??'#111111')?:'#111111');$lCol=(lnbld_css_color($p['linkColor']??'#6C63FF')?:'#6C63FF');
            lnbld_add_css('#'.$pcId.'{font-size:'.$szD.'}@media(max-width:1024px){#'.$pcId.'{font-size:'.$szT.'}}@media(max-width:767px){#'.$pcId.'{font-size:'.$szM.'}}#'.$pcId.' h1,#'.$pcId.' h2,#'.$pcId.' h3,#'.$pcId.' h4,#'.$pcId.' h5,#'.$pcId.' h6{color:'.$hCol.'}#'.$pcId.' a{color:'.$lCol.'}');
            $stC='color:'.(lnbld_css_color($p['color']??'#333333')?:'#333333').';line-height:'.(lnbld_css_val($p['lineHeight']??'1.8')?:'1.8').';text-align:'.(lnbld_css_kw($p['align']??'left',['left','center','right','justify'])?:'left').';';
            if($ff&&$ff!=='inherit')$stC.='font-family:'.$ff.',sans-serif;';
            if(!empty($p['maxWidth']))$stC.='max-width:'.lnbld_css_val($p['maxWidth']).';margin-left:auto;margin-right:auto;';
            return '<div id="'.$pcId.'" class="lnbld-post-content" style="'.$stC.'">'.$renderedContent.'</div>';

        case 'related-posts':
            $rpCount=intval($p['count']??6);
            $rpCols=intval($p['cols']??3);
            $rpImgH=intval($p['imgHeight']??160);
            $rpId='rp_'.esc_attr($id);

            // Resolve current post ID robustly (same defensive check as featured-image)
            $rpMainId=get_the_ID();
            if(!$rpMainId){global $post;$rpMainId=intval($post->ID??0);}

            // Query: try category-matched first, then tag, then recent
            $catIds=$rpMainId?wp_get_post_categories($rpMainId):[];
            $tagIds=$rpMainId?wp_get_post_tags($rpMainId,['fields'=>'ids']):[];
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
            $rpArgs=['post_type'=>get_post_type($rpMainId)?:'post','posts_per_page'=>$rpCount,'post_status'=>'publish','post__not_in'=>[$rpMainId],'orderby'=>'date','order'=>'DESC'];
            if($catIds)$rpArgs['category__in']=$catIds;
            elseif($tagIds)$rpArgs['tag__in']=$tagIds;
            $rq=new WP_Query($rpArgs);
            if(!$rq->have_posts()){
                wp_reset_postdata();
                unset($rpArgs['category__in'],$rpArgs['tag__in']);
                $rq=new WP_Query($rpArgs);
            }
            if(!$rq->have_posts()){wp_reset_postdata();return'';}

            $rpHeading=esc_html($p['heading']??'Related Posts');
            $o=!empty($p['heading'])?'<h3 style="font-size:22px;font-weight:700;margin:0 0 18px;color:'.(lnbld_css_color($p['titleColor']??'#111111')?:'#111111').'">'.$rpHeading.'</h3>':'';

            // Swiper slider: 1 slide on mobile, 2 on tablet, $rpCols on desktop.
            // Using swiper-slide so it behaves as a grid on desktop and an actual
            // scrollable slider on tablet/mobile without any JavaScript breakpoint
            // switching — Swiper's built-in breakpoints handle it natively.
            $o.='<div class="swiper lnbld-related-slider" id="'.$rpId.'"><div class="swiper-wrapper">';
            while($rq->have_posts()){$rq->the_post();
                $relPid=get_the_ID();
                // Get URL directly so we control the img markup with position:absolute
                // which fills its container reliably across all browsers.
                $tUrl=get_the_post_thumbnail_url($relPid,'medium_large')?:get_the_post_thumbnail_url($relPid,'full');
                $imgHtml=$tUrl
                    ?'<div style="position:relative;width:100%;height:'.$rpImgH.'px;overflow:hidden;flex-shrink:0">'.
                      '<img src="'.esc_url($tUrl).'" alt="'.esc_attr(get_the_title()).'" '.
                      'style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block" loading="eager"></div>'
                    :'<div style="width:100%;height:'.$rpImgH.'px;background:linear-gradient(135deg,#f0efff,#e8e8f8);'.
                      'display:flex;align-items:center;justify-content:center;color:#ccc;font-size:32px;flex-shrink:0">📷</div>';
                $o.='<div class="swiper-slide" style="height:auto">'.
                    '<a href="'.esc_url(get_permalink()).'" style="display:flex;flex-direction:column;text-decoration:none;'.
                        'border:1px solid '.(lnbld_css_color($p['cardBorder']??'#eeeeee')?:'#eeeeee').';border-radius:10px;overflow:hidden;'.
                        'background:'.(lnbld_css_color($p['cardBg']??'#ffffff')?:'#ffffff').';height:100%">'.
                    $imgHtml.
                    '<div style="padding:14px;flex:1">'.
                    '<h4 style="font-size:15px;font-weight:700;margin:0 0 6px;color:'.(lnbld_css_color($p['cardTitleColor']??'#111111')?:'#111111').';line-height:1.4">'.esc_html(get_the_title()).'</h4>'.
                    (($p['showDate']??true)?'<div style="font-size:12px;color:#aaa">'.esc_html(get_the_date()).'</div>':'').
                    '</div></a></div>';
            }
            wp_reset_postdata();

            $o.='</div>'.// end .swiper-wrapper
                '<div class="swiper-button-next"></div>'.
                '<div class="swiper-button-prev"></div>'.
                '<div class="swiper-pagination" style="position:static;margin-top:16px"></div>'.
            '</div>';

            $GLOBALS['lnbld_slider_inits'][]=[
                'id'=>$rpId,'type'=>'related_posts',
                'opts'=>[
                    'slidesPerView'=>1,'spaceBetween'=>16,
                    'breakpoints'=>[
                        0   =>['slidesPerView'=>1,'spaceBetween'=>12],
                        640 =>['slidesPerView'=>2,'spaceBetween'=>20],
                        1024=>['slidesPerView'=>$rpCols,'spaceBetween'=>24]
                    ],
                    'pagination'=>['el'=>'.swiper-pagination','clickable'=>true,'type'=>'bullets'],
                    'navigation'=>['nextEl'=>'.swiper-button-next','prevEl'=>'.swiper-button-prev']
                ]
            ];
            return lnbld_slider_controls_css($rpId,$p).$o;

        case 'newsletter':
            $nlId='lnbldnl_'.esc_attr($id);
            if(!empty($p['btnHoverBg'])||!empty($p['btnHoverColor'])){
                $nlHc='';
                if(!empty($p['btnHoverBg']))$nlHc.='background:'.lnbld_css_color($p['btnHoverBg']).'!important;';
                if(!empty($p['btnHoverColor']))$nlHc.='color:'.lnbld_css_color($p['btnHoverColor']).'!important;';
                lnbld_add_css('#'.$nlId.' .lnbld-nl-btn:hover{'.$nlHc.'}');
            }else{
                lnbld_add_css('#'.$nlId.' .lnbld-nl-btn:hover{opacity:.85}');
            }
            lnbld_add_css('@media(max-width:767px){#'.$nlId.'{padding:28px 18px!important}#'.$nlId.' .lnbld-nl-row{flex-direction:column}#'.$nlId.' .lnbld-nl-btn{width:100%}}');
            return '<div id="'.$nlId.'" class="lnbld-newsletter" style="background:'.(lnbld_css_color($p['bg']??'#f5f4ff')?:'#f5f4ff').';border-radius:12px;padding:40px;text-align:center;box-sizing:border-box">'.
                '<h3 style="font-size:24px;font-weight:800;margin:0 0 8px">'.esc_html($p['title']??'Stay Updated').'</h3>'.
                '<p style="color:#666;margin:0 0 20px">'.esc_html($p['subtitle']??'').'</p>'.
                '<div class="lnbld-nl-row" style="display:flex;max-width:440px;margin:0 auto;gap:8px">'.
                '<input type="email" placeholder="'.esc_attr($p['placeholder']??'Your email').'" style="flex:1;min-width:0;border:1px solid #ddd;border-radius:8px;padding:11px 14px;font-size:14px;box-sizing:border-box">'.
                '<button class="lnbld-nl-btn" style="background:#6C63FF;color:#fff;border:none;border-radius:8px;padding:11px 20px;font-weight:700;cursor:pointer;white-space:nowrap;font-family:inherit;transition:background .2s,color .2s,opacity .2s">'.esc_html($p['btnText']??'Subscribe').'</button>'.
                '</div></div>';

        case 'video':
            $vidUrl=esc_url($p['url']??'');
            $vidHost=$vidUrl?wp_parse_url($vidUrl,PHP_URL_HOST):'';
            $vidHost=$vidHost?strtolower(preg_replace('/^www\./','',$vidHost)):'';
            // Restrict the iframe src to known video-embed providers rather
            // than accepting any URL — this is a page-builder widget for
            // embedding video, not a general-purpose iframe embed tool.
            $vidAllowedHosts=['youtube.com','youtube-nocookie.com','player.vimeo.com','vimeo.com','fast.wistia.net','wistia.net','wistia.com','loom.com','dailymotion.com','player.twitch.tv'];
            $vidHostOk=$vidHost&&in_array($vidHost,$vidAllowedHosts,true);
            return '<div style="aspect-ratio:'.(lnbld_css_val($p['aspectRatio']??'16/9')?:'16/9').';background:#000;border-radius:8px;overflow:hidden">'.
                ($vidHostOk?'<iframe src="'.$vidUrl.'" style="width:100%;height:100%;border:none" allowfullscreen></iframe>':'<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:#fff"><i class="ti ti-player-play" style="font-size:56px;opacity:.5"></i></div>').
                '</div>';

        case 'gallery':
            $gid='lnbldgal_'.esc_attr($id);
            $cols  =max(1,intval($p['cols']      ??3));
            $colsT =max(1,intval($p['colsTablet'] ??2));
            $colsM =max(1,intval($p['colsMobile'] ??1));
            $gap   =intval($p['gap']         ??12);
            $br    =intval($p['borderRadius'] ??6);
            $lightbox=($p['lightbox']??true)!==false&&($p['lightbox']??true)!=='false';
            $ratio =$p['imageRatio']??'1:1';
            $aspectMap=['1:1'=>'1/1','4:3'=>'4/3','16:9'=>'16/9','3:4'=>'3/4'];
            $aspectCss=isset($aspectMap[$ratio])?'aspect-ratio:'.$aspectMap[$ratio].';':'height:auto;';

            // Responsive grid CSS (no inline style tag)
            lnbld_add_css('#'.$gid.'{display:grid;grid-template-columns:repeat('.$cols.',1fr);gap:'.$gap.'px}'.
                '@media(max-width:1024px){#'.$gid.'{grid-template-columns:repeat('.$colsT.',1fr)}}'.
                '@media(max-width:767px){#'.$gid.'{grid-template-columns:repeat('.$colsM.',1fr)}}');

            $imgs=$p['images']??[];
            if(empty($imgs)||!is_array($imgs))return '';

            $items='';
            foreach($imgs as $idx=>$img){
                if(!$img)continue;
                $imgTag='<img src="'.esc_url($img).'" alt="" loading="lazy" style="width:100%;'.$aspectCss.'object-fit:cover;border-radius:'.$br.'px;display:block">';
                if($lightbox){
                    // frontend.js attaches click → lightbox. data-gid + data-idx are all that's needed.
                    $items.='<a href="'.esc_url($img).'" class="lnbld-lb-item" data-gid="'.esc_attr($gid).'" data-idx="'.intval($idx).'" style="display:block;overflow:hidden;border-radius:'.$br.'px;cursor:zoom-in" aria-label="View image '.($idx+1).'">'.$imgTag.'</a>';
                }else{
                    $items.='<div style="overflow:hidden;border-radius:'.$br.'px">'.$imgTag.'</div>';
                }
            }
            return '<div id="'.esc_attr($gid).'" class="lnbld-gallery">'.$items.'</div>';

        case 'map':
            $h=lnbld_dim($p,'height','300px');
            $lat=lnbld_geo_coord($p['lat']??'40.7128',90);
            $lng=lnbld_geo_coord($p['lng']??'-74.0060',180);
            return '<iframe src="https://maps.google.com/maps?q='.$lat.','.$lng.'&z=14&output=embed" style="width:100%;height:'.$h.';border:none;border-radius:8px"></iframe>';

        case 'img-card':
            $icId='lnbldic_'.esc_attr($id);
            $cardLink=!empty($p['cardLink'])?$p['cardLink']:'';
            $cardTgt=!empty($p['cardNewTab'])?' target="_blank" rel="noopener noreferrer"':'';
            $btnText=esc_html($p['btnText']??'');
            $btnLink=esc_url($p['btnLink']??'#');
            $btnTgt=!empty($p['btnNewTab'])?' target="_blank" rel="noopener noreferrer"':'';
            $btnBg=(lnbld_css_color($p['btnBg']??'#6C63FF')?:'#6C63FF');$btnCol=(lnbld_css_color($p['btnColor']??'#fff')?:'#fff');
            $btnRad=intval($p['btnRadius']??8);
            $btnStyle=$p['btnStyle']??'filled';
            $btnSt='display:inline-flex;align-items:center;padding:10px 22px;border-radius:'.$btnRad.'px;font-size:14px;font-weight:700;text-decoration:none;transition:background .2s,color .2s,opacity .2s;';
            if($btnStyle==='outline')$btnSt.='background:transparent;color:'.$btnBg.';border:2px solid '.$btnBg.';';
            elseif($btnStyle==='ghost')$btnSt.='background:transparent;color:'.$btnBg.';border:none;';
            else $btnSt.='background:'.$btnBg.';color:'.$btnCol.';border:none;';
            if(!empty($p['btnHoverBg'])||!empty($p['btnHoverColor'])){
                $icHc='';
                if(!empty($p['btnHoverBg']))$icHc.='background:'.lnbld_css_color($p['btnHoverBg']).'!important;';
                if(!empty($p['btnHoverColor']))$icHc.='color:'.lnbld_css_color($p['btnHoverColor']).'!important;';
                lnbld_add_css('#'.$icId.' .lnbld-ic-btn:hover{'.$icHc.'}');
            }else{
                lnbld_add_css('#'.$icId.' .lnbld-ic-btn:hover{opacity:.85}');
            }
            $placement=$p['imagePlacement']??'top';
            $imgH=intval($p['imageHeight']??200);
            $imgHtml='';
            if(!empty($p['image']))$imgHtml='<img src="'.esc_url($p['image']).'" alt="'.esc_attr($p['imageAlt']??'').'" style="width:100%;height:'.$imgH.'px;object-fit:cover;display:block">';
            // Font family
            $ff=lnbld_css_font($p['fontFamily']??'inherit');$ffSt=$ff&&$ff!=='inherit'?'font-family:'.$ff.',sans-serif;':'';
            // Responsive title size
            $tSzD=lnbld_dim($p,'titleSize','20px');$tSzT=!empty($p['titleSizeTablet'])?intval($p['titleSizeTablet']).'px':'18px';$tSzM=!empty($p['titleSizeMobile'])?intval($p['titleSizeMobile']).'px':'16px';
            $respCss='#'.$icId.' .lnbldic-title{font-size:'.$tSzD.'}@media(max-width:1024px){#'.$icId.' .lnbldic-title{font-size:'.$tSzT.'}}@media(max-width:767px){#'.$icId.' .lnbldic-title{font-size:'.$tSzM.'}}'.
                // Side-image layout stacks (image on top) on phones
                '@media(max-width:767px){#'.$icId.' .lnbldic-side{flex-direction:column!important}#'.$icId.' .lnbldic-side>.lnbldic-media{width:100%!important}}';
            $pad=intval($p['padding']??24);
            $content='<div style="padding:'.$pad.'px;'.$ffSt.'">'.
                (!empty($p['badge'])?'<div style="display:inline-block;background:'.(lnbld_css_color($p['badgeBg']??'rgba(108,99,255,.1)')?:'rgba(108,99,255,.1)').';color:'.(lnbld_css_color($p['badgeColor']??'#6C63FF')?:'#6C63FF').';font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;margin-bottom:10px">'.esc_html($p['badge']).'</div>':'').
                '<div class="lnbldic-title" style="font-weight:700;color:'.(lnbld_css_color($p['titleColor']??'#111')?:'#111').';margin-bottom:8px;line-height:1.3">'.esc_html($p['title']??'').'</div>'.
                '<div style="font-size:'.lnbld_dim($p,'textSize','15px').';color:'.(lnbld_css_color($p['textColor']??'#555')?:'#555').';margin-bottom:16px;line-height:1.6">'.esc_html($p['text']??'').'</div>'.
                (!empty($btnText)&&!$cardLink?'<a href="'.$btnLink.'"'.$btnTgt.' class="lnbld-ic-btn" style="'.$btnSt.'">'.esc_html($p['btnText']).'</a>':'').
                '</div>';
            if($placement==='left'||$placement==='right'){
                $sideImg=!empty($p['image'])?'<img src="'.esc_url($p['image']).'" alt="'.esc_attr($p['imageAlt']??'').'" style="width:100%;height:100%;min-height:'.$imgH.'px;object-fit:cover;display:block">':'';
                $inner='<div class="lnbldic-side" style="display:flex;flex-direction:'.($placement==='left'?'row':'row-reverse').'">'.
                    ($sideImg?'<div class="lnbldic-media" style="flex:0 0 auto;width:40%">'.$sideImg.'</div>':'').
                    '<div style="flex:1;min-width:0">'.$content.'</div></div>';
            }elseif($placement==='bottom'){
                $inner='<div>'.$content.$imgHtml.'</div>';
            }else{
                $inner='<div>'.$imgHtml.$content.'</div>';
            }
            $cardSt='background:'.(lnbld_css_color($p['cardBg']??'#fff')?:'#fff').';border-radius:'.intval($p['cardRadius']??12).'px;overflow:hidden;box-shadow:'.lnbld_css_free($p['cardShadow']??'0 4px 20px rgba(0,0,0,.08)').';display:block;text-decoration:none;color:inherit;';
            lnbld_add_css($respCss);
            return ($cardLink
                ?'<a id="'.$icId.'" href="'.esc_url($cardLink).'"'.$cardTgt.' style="'.$cardSt.'">'.$inner.'</a>'
                :'<div id="'.$icId.'" style="'.$cardSt.'">'.$inner.'</div>');

        case 'team-card':
            $tcId='lnbldtc_'.esc_attr($id);
            $shape=$p['imgShape']??'circle';$radius=$shape==='circle'?'50%':($shape==='rounded'?'12px':'0');
            $ff=lnbld_css_font($p['fontFamily']??'inherit');$ffSt=$ff&&$ff!=='inherit'?'font-family:'.$ff.',sans-serif;':'';
            $socials=$p['socialLinks']??[];
            $socMap=['facebook'=>['ti-brand-facebook','#1877F2'],'instagram'=>['ti-brand-instagram','#E1306C'],
                'twitter'=>['ti-brand-x','#1DA1F2'],'linkedin'=>['ti-brand-linkedin','#0A66C2'],
                'youtube'=>['ti-brand-youtube','#FF0000'],'tiktok'=>['ti-brand-tiktok','#000000'],
                'pinterest'=>['ti-brand-pinterest','#E60023'],'whatsapp'=>['ti-brand-whatsapp','#25D366'],
                'email'=>['ti-mail','#555555'],'phone'=>['ti-phone','#555555'],
                'website'=>['ti-world','#555555'],'github'=>['ti-brand-github','#333333']];
            $socialHtml='';
            foreach($socials as $s){
                $pl=$s['platform']??'website';$url=$s['url']??'#';
                $ico=$socMap[$pl][0]??'ti-world';$clr=$socMap[$pl][1]??'#6C63FF';
                $socialHtml.='<a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer" style="display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;border-radius:50%;background:'.(lnbld_css_color($p['socialBg']??'rgba(108,99,255,.1)')?:'rgba(108,99,255,.1)').';color:'.$clr.';text-decoration:none" title="'.esc_attr($pl).'"><i class="ti '.esc_attr($ico).'" style="font-size:17px"></i></a>';
            }
            $cardBg=(lnbld_css_color($p['cardBg']??'#fff')?:'#fff');$cardRad=intval($p['cardRadius']??16);$cardShadow=lnbld_css_free($p['cardShadow']??'0 4px 20px rgba(0,0,0,.08)');
            // Build card HTML
            $cardInner=
                (!empty($p['photo'])?'<img src="'.esc_url($p['photo']).'" alt="'.esc_attr($p['name']??'').'" style="width:100px;height:100px;border-radius:'.$radius.';object-fit:cover;margin-bottom:16px;display:inline-block">':
                '<div style="width:100px;height:100px;border-radius:'.$radius.';background:#e8e8f0;display:inline-flex;align-items:center;justify-content:center;margin-bottom:16px;color:#bbb;font-size:40px;"><i class="ti ti-user"></i></div>').
                '<div style="font-size:'.lnbld_dim($p,'nameSize','18px').';font-weight:700;color:'.(lnbld_css_color($p['nameColor']??'#111')?:'#111').';margin-bottom:4px;'.$ffSt.'">'.esc_html($p['name']??'').'</div>'.
                '<div style="font-size:14px;color:'.(lnbld_css_color($p['roleColor']??'#6C63FF')?:'#6C63FF').';margin-bottom:10px;font-weight:600;'.$ffSt.'">'.esc_html($p['role']??'').'</div>'.
                '<div style="font-size:14px;color:'.(lnbld_css_color($p['textColor']??'#555')?:'#555').';margin-bottom:16px;line-height:1.6;'.$ffSt.'">'.esc_html($p['bio']??'').'</div>'.
                ($socialHtml?'<div style="display:flex;gap:8px;justify-content:center;margin-bottom:12px">'.$socialHtml.'</div>':'').
                (!empty($p['lightbox'])&&$p['lightbox']?'<div style="font-size:12px;color:#aaa;cursor:pointer">Click for full profile ↓</div>':'');
            // Lightbox modal
            $modal='';
            if(!empty($p['lightbox'])&&$p['lightbox']){
                $modal='<div id="modal-'.$tcId.'" class="lnbld-tc-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:99999;align-items:center;justify-content:center;padding:20px">'.
                    '<div class="lnbld-tc-modal-box" style="background:#fff;border-radius:20px;max-width:520px;width:100%;padding:40px;text-align:center;position:relative;max-height:90vh;overflow-y:auto;box-sizing:border-box">'.
                    '<button type="button" class="lnbld-tc-close" data-modal="modal-'.$tcId.'" style="position:absolute;top:12px;right:16px;background:none;border:none;font-size:24px;cursor:pointer;color:#888">×</button>'.
                    (!empty($p['photo'])?'<img src="'.esc_url($p['photo']).'" style="width:120px;height:120px;border-radius:'.$radius.';object-fit:cover;margin-bottom:16px;display:inline-block">':'').
                    '<div style="font-size:22px;font-weight:800;color:#111;margin-bottom:4px;'.$ffSt.'">'.esc_html($p['name']??'').'</div>'.
                    '<div style="font-size:14px;color:'.(lnbld_css_color($p['roleColor']??'#6C63FF')?:'#6C63FF').';margin-bottom:16px;font-weight:600;'.$ffSt.'">'.esc_html($p['role']??'').'</div>'.
                    '<div style="font-size:15px;color:#444;line-height:1.7;text-align:left;margin-bottom:20px;'.$ffSt.'">'.nl2br(esc_html(!empty($p['fullBio'])?$p['fullBio']:($p['bio']??''))).'</div>'.
                    (!empty($p['email'])?'<div style="margin-bottom:8px"><a href="mailto:'.esc_attr($p['email']).'" style="color:#6C63FF;text-decoration:none"><i class="ti ti-mail"></i> '.esc_html($p['email']).'</a></div>':'').
                    (!empty($p['phone'])?'<div style="margin-bottom:16px"><a href="tel:'.esc_attr($p['phone']).'" style="color:#6C63FF;text-decoration:none"><i class="ti ti-phone"></i> '.esc_html($p['phone']).'</a></div>':'').
                    ($socialHtml?'<div style="display:flex;gap:10px;justify-content:center">'.$socialHtml.'</div>':'').
                    '</div></div>';
            }
            $cardTriggerClass=!empty($p['lightbox'])&&$p['lightbox']?' lnbld-tc-trigger':'';
            $cardDataModal=!empty($p['lightbox'])&&$p['lightbox']?' data-modal="modal-'.$tcId.'"':'';
            return '<div id="'.$tcId.'" class="lnbld-team-card'.$cardTriggerClass.'" style="background:'.$cardBg.';border-radius:'.$cardRad.'px;overflow:hidden;box-shadow:'.$cardShadow.';text-align:center;padding:32px 24px;cursor:'.(!empty($p['lightbox'])&&$p['lightbox']?'pointer':'default').'"'.$cardDataModal.'>'.
                $cardInner.'</div>'.$modal;

        case 'search':
            return '<div style="display:flex;border:1px solid #ddd;border-radius:8px;overflow:hidden">'.
                '<input type="search" placeholder="Search…" style="flex:1;border:none;padding:10px 14px;font-size:14px;outline:none">'.
                '<button style="background:#6C63FF;color:#fff;border:none;padding:10px 16px;cursor:pointer"><i class="ti ti-search"></i></button></div>';

        case 'breadcrumb':
            return '<div style="display:flex;align-items:center;gap:6px;font-size:13px;color:#888">'.
                '<a href="'.home_url().'" style="color:#888;text-decoration:none">Home</a>'.
                '<i class="ti ti-chevron-right" style="font-size:14px"></i>'.
                '<span style="color:#6C63FF">'.get_the_title().'</span></div>';

        case 'countdown':
            $bg=lnbld_css_color($p['bg']??'#1a1a2e')?:'#1a1a2e';$col=lnbld_css_color($p['color']??'#fff')?:'#fff';$target=$p['target']??'2026-01-01';
            $uid='cd_'.esc_attr($id);
            lnbld_add_css(
                '@media(max-width:1024px){#'.$uid.'-w{padding:24px!important}#'.$uid.' .lnbld-cd-box{padding:14px 16px!important}#'.$uid.' .lnbld-cd-num{font-size:34px!important}}'.
                '@media(max-width:767px){#'.$uid.'-w{padding:18px 12px!important}#'.$uid.'{gap:8px!important}#'.$uid.' .lnbld-cd-box{flex:1 1 0;min-width:0!important;padding:12px 6px!important}#'.$uid.' .lnbld-cd-num{font-size:26px!important}}'
            );
            $o='<div id="'.$uid.'-w" style="background:'.$bg.';padding:32px;text-align:center;border-radius:12px;box-sizing:border-box">'.
                '<div class="lnbld-countdown" data-target="'.esc_attr($target).'" style="display:flex;justify-content:center;gap:16px" id="'.$uid.'">';
            foreach(['Days','Hours','Mins','Secs'] as $l)
                $o.='<div class="lnbld-cd-box" style="background:rgba(255,255,255,.1);border-radius:10px;padding:16px 24px;min-width:80px;box-sizing:border-box"><div class="lnbld-cd-num" style="font-size:40px;font-weight:800;color:'.$col.'">00</div><div style="font-size:12px;color:rgba(255,255,255,.6);margin-top:4px">'.$l.'</div></div>';
            $o.='</div></div>';
            // Countdown ticking is handled by the delegated .lnbld-countdown
            // initializer in assets/js/frontend.js (reads data-target).
            return $o;

        case 'wp-posts':
            $uid='lnbldp_'.esc_attr($id);
            $count=intval($p['count']??6);
            $countTablet=intval($p['countTablet']??4);
            $countMobile=intval($p['countMobile']??2);
            $cols=intval($p['cols']??3);
            $colsTablet=intval($p['colsTablet']??2);
            $colsMobile=intval($p['colsMobile']??1);
            $view=$p['postView']??'grid';
            $postType=$p['postType']??'post';
            $orderby=$p['orderby']??'date';
            $order=$p['order']??'DESC';
            $catId=intval($p['catId']??0);
            $tagSlug=sanitize_text_field($p['tagSlug']??'');
            $showImg=!isset($p['showImage'])||$p['showImage']!==false;
            $showDate=!isset($p['showDate'])||$p['showDate']!==false;
            $showExcerpt=!isset($p['showExcerpt'])||$p['showExcerpt']!==false;
            $showCat=$p['showCat']??false;
            $showReadMore=$p['showReadMore']??true;
            $readMoreText=esc_html($p['readMoreText']??'Read More');
            $imgHeight=intval($p['imgHeight']??200);
            $excerptLen=intval($p['excerptLen']??20);
            $cardBg=(lnbld_css_color($p['cardBg']??'#ffffff')?:'#ffffff');
            $cardBorder=(lnbld_css_color($p['cardBorder']??'#eeeeee')?:'#eeeeee');
            $cardRadius=intval($p['cardRadius']??10);
            $titleColor=(lnbld_css_color($p['titleColor']??'#111111')?:'#111111');
            $textColor=(lnbld_css_color($p['textColor']??'#555555')?:'#555555');
            $accentColor=(lnbld_css_color($p['accentColor']??'#6C63FF')?:'#6C63FF');
            // Typography
            $titleFontSize=intval($p['titleFontSize']??16);
            $titleFontSizeTablet=intval($p['titleFontSizeTablet']??15);
            $titleFontSizeMobile=intval($p['titleFontSizeMobile']??14);
            $excerptFontSize=intval($p['excerptFontSize']??13);
            $excerptFontSizeMobile=intval($p['excerptFontSizeMobile']??12);
            // Google Fonts
            $titleFont=sanitize_text_field($p['titleFont']??'');
            $bodyFont=sanitize_text_field($p['bodyFont']??'');
            if($titleFont){
                $titleFontSlug=urlencode($titleFont);
                // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion,PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent
                wp_enqueue_style('lnbldgf_title_'.$uid,'https://fonts.googleapis.com/css2?family='.str_replace(' ','+',$titleFont).':wght@400;600;700;800&display=swap',[],null);
            }
            if($bodyFont&&$bodyFont!==$titleFont){
                // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion,PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent
                wp_enqueue_style('lnbldgf_body_'.$uid,'https://fonts.googleapis.com/css2?family='.str_replace(' ','+',$bodyFont).':wght@400;500&display=swap',[],null);
            }
            $titleFF=$titleFont?lnbld_css_font($titleFont).',sans-serif':'inherit';
            $bodyFF=$bodyFont?lnbld_css_font($bodyFont).',sans-serif':'inherit';

            // ── Scoped responsive CSS ──────────────────────────────────────
            lnbld_add_css(
                // Grid columns per breakpoint
                '#'.$uid.'.lnbld-posts-grid{grid-template-columns:repeat('.$cols.',1fr)!important}'.
                '#'.$uid.'.lnbld-posts-masonry{column-count:'.$cols.'!important}'.
                // Title/excerpt font sizes (desktop)
                '#'.$uid.' .lnbld-pc-title{font-size:'.$titleFontSize.'px;font-family:'.$titleFF.'}'.
                '#'.$uid.' .lnbld-pc-excerpt{font-size:'.$excerptFontSize.'px;font-family:'.$bodyFF.'}'.
                '#'.$uid.' .lnbld-pc-date,#'.$uid.' .lnbld-pc-cat{font-family:'.$bodyFF.'}'.
                // Responsive count: hide excess cards
                '@media(max-width:1024px){'.
                  '#'.$uid.'.lnbld-posts-grid{grid-template-columns:repeat('.$colsTablet.',1fr)!important}'.
                  '#'.$uid.'.lnbld-posts-masonry{column-count:'.$colsTablet.'!important}'.
                  '#'.$uid.' .lnbld-pc-title{font-size:'.$titleFontSizeTablet.'px}'.
                  '#'.$uid.' .lnbld-post-card:nth-child(n+'.(($countTablet+1)).'){display:none!important}'.
                '}'.
                '@media(max-width:767px){'.
                  '#'.$uid.'.lnbld-posts-grid{grid-template-columns:repeat('.$colsMobile.',1fr)!important}'.
                  '#'.$uid.'.lnbld-posts-masonry{column-count:'.$colsMobile.'!important}'.
                  '#'.$uid.' .lnbld-pc-title{font-size:'.$titleFontSizeMobile.'px}'.
                  '#'.$uid.' .lnbld-pc-excerpt{font-size:'.$excerptFontSizeMobile.'px}'.
                  '#'.$uid.' .lnbld-post-card:nth-child(n+'.(($countMobile+1)).'){display:none!important}'.
                  // List view: stack thumbnail above text on phones
                  '#'.$uid.' .lnbld-post-list{flex-direction:column!important}'.
                  '#'.$uid.' .lnbld-post-list>.lnbld-pc-thumb,#'.$uid.' .lnbld-post-list>div:first-child{width:100%!important;min-width:0!important}'.
                  '#'.$uid.' .lnbld-post-list .lnbld-pc-thumb img{height:'.$imgHeight.'px!important}'.
                '}'.
            '');

            $args=['post_type'=>$postType,'posts_per_page'=>$count,'post_status'=>'publish','orderby'=>$orderby,'order'=>$order];
            if($catId)$args['cat']=$catId;
            if($tagSlug)$args['tag']=$tagSlug;
            $q=new WP_Query($args);

            if(!$q->have_posts())return '<div style="padding:20px;color:#aaa;text-align:center;border:1px dashed #ddd;border-radius:8px">No posts found.</div>';

            $posts=[];
            while($q->have_posts()){$q->the_post();
                $posts[]=[
                    'id'=>get_the_ID(),'title'=>get_the_title(),'url'=>get_the_permalink(),
                    'thumb'=>get_the_post_thumbnail_url(null,'medium_large'),
                    'date'=>get_the_date(),'excerpt'=>wp_trim_words(get_the_excerpt(),$excerptLen),
                    'cats'=>get_the_category_list(', '),
                    'author'=>get_the_author(),
                ];
            }
            wp_reset_postdata();

            // ── Card builder ──
            lnbld_add_css(
                '#'.$uid.' .lnbld-post-card{transition:box-shadow .25s,transform .25s}'.
                '#'.$uid.' .lnbld-post-card:hover{box-shadow:0 8px 32px rgba(0,0,0,.13)!important;transform:translateY(-2px)}'.
                '#'.$uid.' .lnbld-pc-thumb{transition:transform .3s}'.
                '#'.$uid.' .lnbld-pc-thumb:hover img{transform:scale(1.05)}'.
                '#'.$uid.' .lnbld-pc-title a{transition:color .2s}'.
                '#'.$uid.' .lnbld-pc-title a:hover{color:'.$accentColor.'!important}'.
                '#'.$uid.' .lnbld-pc-readmore{transition:text-decoration-color .2s}'.
                '#'.$uid.' .lnbld-pc-readmore:hover{text-decoration:underline!important}'
            );
            $card=function($post) use($showImg,$showDate,$showExcerpt,$showCat,$showReadMore,$readMoreText,$imgHeight,$cardBg,$cardBorder,$cardRadius,$titleColor,$textColor,$accentColor,$view,$titleFF,$bodyFF){
                $img=$post['thumb']??'';
                $isListView=$view==='list';
                $wrap='<div class="lnbld-post-card lnbld-post-'.$view.'" style="background:'.$cardBg.';border:1px solid '.$cardBorder.';border-radius:'.$cardRadius.'px;overflow:hidden;box-shadow:0 2px 16px rgba(0,0,0,.07);'.($isListView?'display:flex;align-items:stretch;':'').'height:100%">';
                if($showImg){
                    $imgSt=$isListView?'width:200px;min-width:200px;':'width:100%;';
                    if($img){
                        $wrap.='<a href="'.esc_url($post['url']).'" class="lnbld-pc-thumb" style="display:block;'.$imgSt.'flex-shrink:0;overflow:hidden"><img src="'.esc_url($img).'" alt="'.esc_attr($post['title']).'" style="width:100%;height:'.($isListView?'100%':$imgHeight.'px').';object-fit:cover;display:block"></a>';
                    } else {
                        $wrap.='<div style="'.$imgSt.'height:'.($isListView?'120':$imgHeight).'px;background:linear-gradient(135deg,#f5f4ff 0%,#ede9ff 100%);display:flex;align-items:center;justify-content:center;flex-shrink:0"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#c5c0e8" stroke-width="1.5"><rect x="2" y="6" width="20" height="14" rx="2"/><circle cx="12" cy="13" r="3"/><path d="M8 6V5a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v1"/></svg></div>';
                    }
                }
                $wrap.='<div style="padding:18px;flex:1;display:flex;flex-direction:column">';
                if($showCat&&$post['cats'])$wrap.='<div class="lnbld-pc-cat" style="font-size:11px;font-weight:700;color:'.$accentColor.';margin-bottom:8px;text-transform:uppercase;letter-spacing:.04em">'.$post['cats'].'</div>';
                $wrap.='<h3 class="lnbld-pc-title" style="font-weight:700;margin:0 0 8px;line-height:1.4;font-family:'.$titleFF.'"><a href="'.esc_url($post['url']).'" style="color:'.$titleColor.';text-decoration:none">'.esc_html($post['title']).'</a></h3>';
                if($showDate)$wrap.='<div class="lnbld-pc-date" style="font-size:12px;color:#aaa;margin-bottom:10px;display:flex;align-items:center;gap:6px;font-family:'.$bodyFF.'"><span>📅</span>'.esc_html($post['date']).'</div>';
                if($showExcerpt)$wrap.='<p class="lnbld-pc-excerpt" style="color:'.$textColor.';line-height:1.7;margin:0 0 14px;flex:1;font-family:'.$bodyFF.'">'.esc_html($post['excerpt']).'</p>';
                if($showReadMore)$wrap.='<a href="'.esc_url($post['url']).'" class="lnbld-pc-readmore" style="display:inline-flex;align-items:center;gap:5px;color:'.$accentColor.';font-size:13px;font-weight:700;text-decoration:none;margin-top:auto;font-family:'.$bodyFF.'">'.$readMoreText.' →</a>';
                $wrap.='</div></div>';
                return $wrap;
            };

            // ── Grid view ──
            if($view==='grid'){
                $o='<div class="lnbld-posts-grid" id="'.$uid.'" style="display:grid;gap:24px">';
                foreach($posts as $post)$o.=$card($post);
                return $o.'</div>';
            }

            // ── List view ──
            if($view==='list'){
                $o='<div class="lnbld-posts-list" id="'.$uid.'" style="display:flex;flex-direction:column;gap:20px">';
                foreach($posts as $post)$o.=$card($post);
                return $o.'</div>';
            }

            // ── Masonry view ──
            if($view==='masonry'){
                $o='<div class="lnbld-posts-masonry" id="'.$uid.'" style="gap:24px">';
                foreach($posts as $post)$o.='<div style="break-inside:avoid;margin-bottom:24px">'.$card($post).'</div>';
                return $o.'</div>';
            }

            // ── Slider view ── (responsive via Swiper breakpoints)
            if($view==='slider'){
                $slid='lnbldps_'.esc_attr($id);
                $spv=max(1,min($cols,count($posts)));
                // Outer wrapper carries $uid so the scoped <style> rules above
                // can target `.lnbld-pc-title` etc inside this slider.
                // The INNER .swiper div carries $slid — that is what
                // LNBLDSliders uses to initialise Swiper via getElementById($slid).
                // Previously both used $uid, so Swiper looked for #lnbldps_xxx
                // but the element had id="lnbldp_xxx" → Swiper never started.
                $o=
                    '<div id="'.$uid.'" class="lnbld-posts-slider-wrap" style="position:relative">'.
                        '<div class="swiper lnbld-posts-slider" id="'.$slid.'">'.
                            '<div class="swiper-wrapper">';
                foreach($posts as $post)$o.='<div class="swiper-slide" style="height:auto">'.$card($post).'</div>';
                $o.=        '</div>'.
                            '<div class="swiper-button-next"></div>'.
                            '<div class="swiper-button-prev"></div>'.
                            '<div class="swiper-pagination" style="margin-top:16px;position:relative"></div>'.
                        '</div>'.
                    '</div>';
                $GLOBALS['lnbld_slider_inits'][]=[
                    'id'=>$slid,'type'=>'posts_slider',
                    'opts'=>[
                        'slidesPerView'=>$spv,'spaceBetween'=>24,
                        'loop'=>count($posts)>$spv,
                        'autoplay'=>($p['autoplay']??false)?['delay'=>4000]:false,
                        'breakpoints'=>[
                            0   =>['slidesPerView'=>max(1,$colsMobile),'spaceBetween'=>12],
                            640 =>['slidesPerView'=>max(1,min($colsTablet,count($posts))),'spaceBetween'=>18],
                            1024=>['slidesPerView'=>$spv,'spaceBetween'=>24]
                        ],
                        'pagination'=>['el'=>'.swiper-pagination','clickable'=>true,'type'=>'bullets'],
                        'navigation'=>['nextEl'=>'.swiper-button-next','prevEl'=>'.swiper-button-prev']
                    ]
                ];
                return lnbld_slider_controls_css($slid,$p).$o;
            }
            return '';

        case 'wp-logo':
            $align=lnbld_css_kw($p['align']??'left',['left','center','right','justify'])?:'left';
            $wSt=!empty($p['width'])?'max-width:'.intval($p['width']).'px;':'';
            $containerSt='text-align:'.$align.';'.($wSt?$wSt:'');

            // Priority 1: custom uploaded image
            if(!empty($p['customImage'])){
                $link=esc_url(!empty($p['logoLink'])?$p['logoLink']:home_url('/'));
                return '<div style="'.$containerSt.'display:inline-block">'.
                    '<a href="'.$link.'" style="text-decoration:none;display:inline-block">'.
                        '<img src="'.esc_url($p['customImage']).'" alt="'.esc_attr(get_bloginfo('name')).'" '.
                            'style="display:block;max-width:100%;height:auto">'.
                    '</a></div>';
            }
            // Priority 2: WP custom logo (Appearance > Customize > Site Identity)
            if(($p['useWpLogo']??true)&&get_theme_mod('custom_logo')){
                return '<div style="'.$containerSt.'">'.(get_custom_logo()?:'').'</div>';
            }
            // Priority 3: logo text fallback
            $text=!empty($p['logoText'])?$p['logoText']:get_bloginfo('name');
            $link=esc_url(!empty($p['logoLink'])?$p['logoLink']:home_url('/'));
            $tSt='font-weight:800;font-size:'.intval($p['logoTextSize']??24).'px;'.
                 'color:'.(lnbld_css_color($p['logoTextColor']??'#ffffff')?:'#ffffff').';'.
                 'font-family:'.lnbld_css_font($p['logoFontFamily']??'inherit');
            return '<div style="'.$containerSt.'">'.
                '<a href="'.$link.'" style="text-decoration:none">'.
                    '<span style="'.$tSt.'">'.esc_html($text).'</span>'.
                '</a></div>';

        case 'nav-menu':
            $tc=(lnbld_css_color($p['textColor']??'#ffffff')?:'#ffffff');
            $mobileBg=lnbld_css_color($p['mobileBg']??'#1a1a2e')?:'#1a1a2e';
            $hc=lnbld_css_color($p['hamburgerColor']??$p['textColor']??'#ffffff')?:'#ffffff';
            $mobileType=$p['mobileType']??'dropdown';
            $mobileAnim=esc_attr($p['mobileAnim']??'slide');
            $useWpMenu=!empty($p['wpMenu']);
            // Where the hamburger replaces the links: phones only, tablet+phone, or every device
            $nmBpCls=' lnbld-nm-bp-'.(lnbld_css_kw($p['menuBreakpoint']??'mobile',['mobile','tablet','always'])?:'mobile');

            // Desktop menu
            if($useWpMenu){
                $deskHtml=wp_nav_menu([
                    'menu'       =>$p['wpMenu'],
                    'container'  =>false,
                    'items_wrap' =>'<ul class="lnbld-nm-ul" style="display:flex;align-items:center;list-style:none;margin:0;padding:0;gap:'.intval($p['linkGap']??28).'px">%3$s</ul>',
                    'walker'     =>new LNBLD_Nav_Walker($p),
                    'echo'       =>false,
                    'fallback_cb'=>false,
                ])?:'';
            } else {
                $litems=implode('',array_map(fn($l)=>
                    '<li class="lnbld-menu-item" style="position:relative;list-style:none">'.
                    '<a href="'.esc_url($l['url']??'#').'" class="lnbld-menu-link" style="color:'.$tc.';text-decoration:none;'.
                    'font-weight:'.(lnbld_css_kw($p['linkWeight']??'500',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'500').';font-size:'.intval($p['linkSize']??15).'px;'.
                    'font-family:'.lnbld_css_font($p['linkFontFamily']??'inherit').';white-space:nowrap">'.esc_html($l['label']??'').'</a></li>',
                $p['links']??[]));
                $deskHtml='<ul class="lnbld-nm-ul" style="display:flex;align-items:center;list-style:none;margin:0;padding:0;gap:'.intval($p['linkGap']??28).'px">'.$litems.'</ul>';
            }

            // Hamburger button
            $hamBtn='<button class="lnbld-nm-toggle" aria-label="Open menu" aria-expanded="false" '.
                'style="display:none;background:none;border:none;cursor:pointer;padding:6px;line-height:1;flex-shrink:0">'.
                '<span class="lnbld-hamburger" style="--hc:'.$hc.'">'.
                    '<span></span><span></span><span></span>'.
                '</span></button>';

            if($mobileType==='fullscreen'){
                // Full-screen overlay: links fill the viewport, centered
                $overlayBg=lnbld_css_color($p['overlayBg']??$mobileBg)?:$mobileBg;
                $otc=lnbld_css_color($p['overlayTextColor']??$p['textColor']??'#ffffff')?:'#ffffff';
                $ols=intval($p['overlayLinkSize']??28);
                $fsProps=array_merge($p,['textColor'=>$otc,'linkSize'=>$ols]);
                if($useWpMenu){
                    $fsHtml=wp_nav_menu([
                        'menu'       =>$p['wpMenu'],
                        'container'  =>false,
                        'items_wrap' =>'<ul class="lnbld-nm-fs-list" style="list-style:none;margin:0;padding:0">%3$s</ul>',
                        'walker'     =>new LNBLD_Mobile_Nav_Walker($fsProps),
                        'echo'       =>false,
                        'fallback_cb'=>false,
                    ])?:'';
                } else {
                    $fsItems=implode('',array_map(fn($l)=>
                        '<li><a href="'.esc_url($l['url']??'#').'" '.
                        'style="display:block;color:'.$otc.';text-decoration:none;font-weight:600;'.
                        'font-size:'.$ols.'px;padding:16px 0;text-align:center;'.
                        'border-bottom:1px solid rgba(255,255,255,.08)">'.esc_html($l['label']??'').'</a></li>',
                    $p['links']??[]));
                    $fsHtml='<ul class="lnbld-nm-fs-list" style="list-style:none;margin:0;padding:0">'.$fsItems.'</ul>';
                }
                $closeBtn='<button class="lnbld-nm-close" aria-label="Close menu" '.
                    'style="position:absolute;top:20px;right:20px;background:none;border:none;cursor:pointer;padding:8px;color:'.$otc.'">'.
                    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:28px;height:28px">'.
                        '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>'.
                    '</svg></button>';
                return
                '<div class="lnbld-nav-menu'.$nmBpCls.'" data-mobile-type="fullscreen">'.
                    $deskHtml.
                    $hamBtn.
                    '<div class="lnbld-nm-overlay" style="display:none;position:fixed;inset:0;z-index:99999;'.
                        'background:'.$overlayBg.';flex-direction:column;align-items:center;justify-content:center">'.
                        $closeBtn.
                        '<div class="lnbld-nm-fs-content" style="width:100%;max-width:480px;padding:0 24px;box-sizing:border-box">'.
                            $fsHtml.
                        '</div>'.
                    '</div>'.
                '</div>';
            }

            // Slide-left / Slide-right drawer
            if($mobileType==='slide-left'||$mobileType==='slide-right'){
                $drawerBg=lnbld_css_color($p['overlayBg']??$mobileBg)?:$mobileBg;
                $dtc=lnbld_css_color($p['overlayTextColor']??$p['textColor']??'#ffffff')?:'#ffffff';
                $dls=intval($p['overlayLinkSize']??18);
                $drawerW=intval($p['drawerWidth']??280);
                $drawerProps=array_merge($p,['textColor'=>$dtc,'linkSize'=>$dls]);
                $dir=$mobileType==='slide-left'?'left':'right';

                if($useWpMenu){
                    $drawerHtml=wp_nav_menu([
                        'menu'       =>$p['wpMenu'],
                        'container'  =>false,
                        'items_wrap' =>'<ul class="lnbld-nm-fs-list" style="list-style:none;margin:0;padding:0">%3$s</ul>',
                        'walker'     =>new LNBLD_Mobile_Nav_Walker($drawerProps),
                        'echo'       =>false,
                        'fallback_cb'=>false,
                    ])?:'';
                } else {
                    $dItems=implode('',array_map(fn($l)=>
                        '<li style="border-bottom:1px solid rgba(255,255,255,.08)">'.
                        '<a href="'.esc_url($l['url']??'#').'" style="display:block;color:'.$dtc.';text-decoration:none;'.
                        'font-weight:600;font-size:'.$dls.'px;padding:14px 20px">'.
                        esc_html($l['label']??'').'</a></li>',
                    $p['links']??[]));
                    $drawerHtml='<ul class="lnbld-nm-fs-list" style="list-style:none;margin:0;padding:0">'.$dItems.'</ul>';
                }

                $closeX=$mobileType==='slide-right'?'left:16px':'right:16px';
                $closeBtnD='<button class="lnbld-nm-close" aria-label="Close menu" '.
                    'style="position:absolute;top:16px;'.$closeX.';background:none;border:none;cursor:pointer;padding:8px;color:'.$dtc.'">'.
                    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:24px;height:24px">'.
                        '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>'.
                    '</svg></button>';

                return
                '<div class="lnbld-nav-menu'.$nmBpCls.'" data-mobile-type="'.esc_attr($mobileType).'" data-drawer-width="'.esc_attr($drawerW).'">'.
                    $deskHtml.
                    $hamBtn.
                    // Backdrop (click to close)
                    '<div class="lnbld-nm-backdrop" style="display:none;position:fixed;inset:0;z-index:99997;background:rgba(0,0,0,.5);backdrop-filter:blur(2px)"></div>'.
                    // Drawer panel
                    '<div class="lnbld-nm-drawer lnbld-nm-drawer-'.esc_attr($dir).'" '.
                        'style="position:fixed;top:0;'.lnbld_css_kw($dir,['left','right']).':0;height:100%;width:'.lnbld_css_val($drawerW).'px;'.
                        'background:'.$drawerBg.';z-index:99998;'.
                        'overflow-y:auto;overflow-x:hidden;-webkit-overflow-scrolling:touch;'.
                        'transform:translateX('.($dir==='left'?'-':'').'100%);'.
                        'transition:transform .35s cubic-bezier(.4,0,.2,1);'.
                        'display:flex;flex-direction:column;padding:60px 0 32px;box-sizing:border-box">'.
                        $closeBtnD.
                        $drawerHtml.
                    '</div>'.
                '</div>';
            }

            // Slide-down panel (default)
            if($useWpMenu){
                $mobHtml=wp_nav_menu([
                    'menu'       =>$p['wpMenu'],
                    'container'  =>false,
                    'items_wrap' =>'<ul class="lnbld-nm-mob-list" style="list-style:none;margin:0;padding:0">%3$s</ul>',
                    'walker'     =>new LNBLD_Mobile_Nav_Walker($p),
                    'echo'       =>false,
                    'fallback_cb'=>false,
                ])?:'';
            } else {
                $mobItems=implode('',array_map(fn($l)=>
                    '<li style="border-bottom:1px solid rgba(255,255,255,.08)">'.
                    '<a href="'.esc_url($l['url']??'#').'" style="display:block;color:'.$tc.';text-decoration:none;'.
                    'font-weight:'.(lnbld_css_kw($p['linkWeight']??'500',['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'])?:'500').';font-size:'.intval($p['linkSize']??15).'px;padding:14px 24px">'.
                    esc_html($l['label']??'').'</a></li>',
                $p['links']??[]));
                $mobHtml='<ul class="lnbld-nm-mob-list" style="list-style:none;margin:0;padding:0">'.$mobItems.'</ul>';
            }
            return
            '<div class="lnbld-nav-menu'.$nmBpCls.'" data-mobile-type="dropdown" data-mobile-anim="'.$mobileAnim.'">'.
                $deskHtml.
                $hamBtn.
                '<div class="lnbld-nm-panel" style="display:none;background:'.$mobileBg.'">'.
                    $mobHtml.
                '</div>'.
            '</div>';

        default:
            return '';
    }
}
