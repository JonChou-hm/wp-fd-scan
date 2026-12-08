<?php
declare(strict_types=1);

namespace CheemaForge\Blocks;

use CheemaForge\DesignSystem\FontManager;
use CheemaForge\DesignSystem\GlobalTokens;
use CheemaForge\Rendering\StyleGenerator;

final class BlockRegistry {
    private bool $nav_rendered  = false;
    private bool $anim_rendered = false;
    private bool $form_rendered = false;
    private bool $mag_rendered  = false;
    private bool $cd_rendered   = false;

    public function register(): void {
        add_action('init', [$this, 'register_blocks']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_base_styles']);
        add_action('wp_footer', [$this, 'print_collected_styles'], 20);
        add_action('wp_footer', [$this, 'print_frontend_scripts'], 25);
    }

    public function register_blocks(): void {
        $blocks = [
            'cheemaforge/section'      => [$this, 'render_section'],
            'cheemaforge/container'    => [$this, 'render_container'],
            'cheemaforge/heading'      => [$this, 'render_heading'],
            'cheemaforge/text'         => [$this, 'render_text'],
            'cheemaforge/image'        => [$this, 'render_image'],
            'cheemaforge/button'       => [$this, 'render_button'],
            'cheemaforge/spacer'       => [$this, 'render_spacer'],
            'cheemaforge/divider'      => [$this, 'render_divider'],
            'cheemaforge/icon-box'     => [$this, 'render_icon_box'],
            'cheemaforge/accordion'    => [$this, 'render_accordion'],
            'cheemaforge/video'        => [$this, 'render_video'],
            'cheemaforge/html'         => [$this, 'render_html'],
            'cheemaforge/pricing'      => [$this, 'render_pricing'],
            'cheemaforge/testimonial'  => [$this, 'render_testimonial'],
            'cheemaforge/counter'      => [$this, 'render_counter'],
            'cheemaforge/progress'     => [$this, 'render_progress'],
            'cheemaforge/cta'          => [$this, 'render_cta'],
            'cheemaforge/social-icons' => [$this, 'render_social_icons'],
            'cheemaforge/tabs'         => [$this, 'render_tabs'],
            'cheemaforge/form'         => [$this, 'render_form'],
            'cheemaforge/marquee'      => [$this, 'render_marquee'],
            'cheemaforge/countdown'    => [$this, 'render_countdown'],
            'cheemaforge/before-after' => [$this, 'render_before_after'],
            'cheemaforge/alert'        => [$this, 'render_alert'],
            'cheemaforge/badge'        => [$this, 'render_badge'],
            'cheemaforge/gallery'      => [$this, 'render_gallery'],
            'cheemaforge/team'         => [$this, 'render_team'],
            'cheemaforge/map'          => [$this, 'render_map'],
            'cheemaforge/rating'       => [$this, 'render_rating'],
            'cheemaforge/site-logo'    => [$this, 'render_site_logo'],
            'cheemaforge/nav-menu'     => [$this, 'render_nav_menu'],
            'cheemaforge/copyright'    => [$this, 'render_copyright'],
            'cheemaforge/post-title'   => [$this, 'render_post_title'],
            'cheemaforge/post-grid'    => [$this, 'render_post_grid'],
        ];
        foreach ($blocks as $name => $callback) {
            register_block_type($name, ['render_callback' => $callback]);
        }
    }

    private function page_uses_cheemaforge(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only third-party builder preview detection.
        if (isset($_GET['elementor-preview'])) {
            return false;
        }
        $post = is_singular() ? get_post() : null;
        if ($post && (str_contains($post->post_content, 'wp:cheemaforge/') || get_post_meta($post->ID, '_cf_hide_title', true) === '1')) {
            return true;
        }
        if ($post && get_page_template_slug($post->ID) === 'cheemaforge-canvas') {
            return true;
        }
        $hf_ids = get_posts([
            'post_type'   => 'cheemaforge_hf',
            'post_status' => 'publish',
            'numberposts' => 50,
            'fields'      => 'ids',
        ]);
        foreach ($hf_ids as $hid) {
            if (get_post_meta((int) $hid, '_cf_hf_enabled', true) === '1') {
                return true;
            }
        }
        return false;
    }

    public function enqueue_base_styles(): void {
        if (!$this->page_uses_cheemaforge()) {
            return;
        }
        FontManager::enqueue_google();
        wp_register_style('cheemaforge-frontend', false, [], CHEEMAFORGE_VERSION);
        wp_enqueue_style('cheemaforge-frontend');

        $hide_title_css = '';
        if (is_singular() && get_post_meta(get_queried_object_id(), '_cf_hide_title', true) === '1') {
            $hide_title_css = '.entry-title,.wp-block-post-title,h1.page-title,.page-header{display:none!important;}';
        }

        $base = FontManager::to_css() . GlobalTokens::to_css() . $hide_title_css .
            'body.cheemaforge-canvas{margin:0;font-family:var(--cf-font);color:var(--cf-text);background:var(--cf-bg);}' .
            '.cf-skip-link{position:absolute;left:-9999px;top:0;z-index:100000;background:#0f172a;color:#fff;padding:10px 16px;text-decoration:none;font-weight:600;}.cf-skip-link:focus{left:12px;top:12px;border-radius:6px;}' .
            '.cf-sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;}' .
            '.cf-button:focus-visible,.cf-nav-menu a:focus-visible,.cf-nav-toggle:focus-visible,.cf-accordion summary:focus-visible,.cf-form button:focus-visible,.cf-form input:focus-visible,.cf-form textarea:focus-visible{outline:2px solid var(--cf-primary,#2563eb);outline-offset:2px;}' .
            '.cf-section{width:100%;box-sizing:border-box;overflow-x:clip;}.cf-image{max-width:100%;height:auto;display:block;}.cf-container{box-sizing:border-box;}.cf-section>.cf-container{margin:0 auto;}.cf-divider-el{width:100%;margin:0;box-sizing:border-box;}' .
            '.cf-button{display:inline-block;text-decoration:none;cursor:pointer;border-radius:6px;position:relative;overflow:hidden;transition:transform .22s cubic-bezier(.16,1,.3,1),box-shadow .22s ease,filter .22s ease;}.cf-button[data-cf-hover="lift"]:hover,.cf-button:not([data-cf-hover]):hover{transform:translateY(-3px);box-shadow:0 10px 22px -6px rgba(0,0,0,.3);}.cf-button[data-cf-hover="scale"]:hover{transform:scale(1.05);}.cf-button[data-cf-hover="glow"]:hover{filter:brightness(1.1);box-shadow:0 0 20px rgba(59,130,246,.45);}.cf-button[data-cf-hover="press"]:hover{transform:translateY(2px) scale(.98);}.cf-button[data-cf-hover="none"]:hover{transform:none;box-shadow:none;filter:none;}.cf-button[data-cf-hover="shine"]::after{content:"";position:absolute;top:0;left:-120%;width:70%;height:100%;background:linear-gradient(120deg,transparent,rgba(255,255,255,.35),transparent);transition:left .55s ease;pointer-events:none;}.cf-button[data-cf-hover="shine"]:hover::after{left:130%;}.cf-button[data-cf-hover="bounce"]:hover{animation:cfBtnBounce .45s cubic-bezier(.34,1.56,.64,1);}.cf-button[data-cf-hover="pulse"]:hover{animation:cfBtnPulse .7s ease-out;}.cf-button[data-cf-hover="tilt"]:hover{transform:rotate(-2.5deg) scale(1.03);}.cf-button[data-cf-hover="skew"]:hover{transform:skewX(-8deg);}.cf-button[data-cf-hover="wobble"]:hover{animation:cfBtnWobble .45s ease;}.cf-button[data-cf-hover="float"]:hover{animation:cfBtnFloat 1.2s ease-in-out infinite;}.cf-button[data-cf-hover="slide-right"]:hover{transform:translateX(5px);}.cf-button[data-cf-hover="expand"]:hover{letter-spacing:.08em;transform:scale(1.02);}.cf-button[data-cf-hover="border-pop"]:hover{box-shadow:0 0 0 3px currentColor;transform:translateY(-1px);}.cf-button[data-cf-hover="neon"]:hover{filter:brightness(1.15);box-shadow:0 0 12px rgba(168,85,247,.55),0 0 28px rgba(59,130,246,.35);}@keyframes cfBtnBounce{0%,100%{transform:translateY(0);}40%{transform:translateY(-6px);}70%{transform:translateY(-2px);}}@keyframes cfBtnPulse{0%{box-shadow:0 0 0 0 rgba(59,130,246,.55);}100%{box-shadow:0 0 0 14px rgba(59,130,246,0);}}@keyframes cfBtnWobble{0%,100%{transform:rotate(0);}25%{transform:rotate(-3deg);}50%{transform:rotate(3deg);}75%{transform:rotate(-1.5deg);}}@keyframes cfBtnFloat{0%,100%{transform:translateY(0);}50%{transform:translateY(-5px);}}.cf-button[data-cf-hover="rubber"]:hover{animation:cfBtnRubber .6s ease;}.cf-button[data-cf-hover="jello"]:hover{animation:cfBtnJello .65s ease;}.cf-button[data-cf-hover="heartbeat"]:hover{animation:cfBtnHeart .8s ease-in-out infinite;}.cf-button[data-cf-hover="shake"]:hover{animation:cfBtnShake .4s ease;}.cf-button[data-cf-hover="flip-x"]:hover{transform:perspective(400px) rotateX(18deg);}.cf-button[data-cf-hover="flip-y"]:hover{transform:perspective(400px) rotateY(18deg);}.cf-button[data-cf-hover="sink"]:hover{transform:translateY(3px);}.cf-button[data-cf-hover="pill-morph"]{transition:border-radius .25s ease,transform .22s ease;}.cf-button[data-cf-hover="pill-morph"]:hover{border-radius:999px!important;transform:scale(1.02);}.cf-button[data-cf-hover="shadow-hard"]:hover{transform:translate(-3px,-3px);box-shadow:5px 5px 0 #09090b;}.cf-button[data-cf-hover="spotlight"]::after{content:"";position:absolute;inset:0;background:radial-gradient(circle at center,rgba(255,255,255,.38),transparent 70%);opacity:0;transition:opacity .25s ease;pointer-events:none;}.cf-button[data-cf-hover="spotlight"]:hover::after{opacity:1;}@keyframes cfBtnRubber{0%,100%{transform:scale(1,1);}30%{transform:scale(1.12,.88);}55%{transform:scale(.92,1.08);}75%{transform:scale(1.04,.96);}}@keyframes cfBtnJello{0%,100%{transform:none;}25%{transform:skewX(-10deg) skewY(-4deg);}50%{transform:skewX(8deg) skewY(3deg);}75%{transform:skewX(-4deg);}}@keyframes cfBtnHeart{0%,100%{transform:scale(1);}20%{transform:scale(1.08);}40%{transform:scale(1);}60%{transform:scale(1.06);}}@keyframes cfBtnShake{0%,100%{transform:translateX(0);}25%{transform:translateX(-4px);}50%{transform:translateX(4px);}75%{transform:translateX(-2px);}}' .
            '.cf-header-sticky{position:sticky;top:0;z-index:999;}' .
            '.cf-header-transparent{position:absolute;top:0;left:0;right:0;z-index:999;background:transparent;}' .
            'body.admin-bar .cf-header-sticky,body.admin-bar .cf-header-transparent{top:32px;}@media(max-width:782px){body.admin-bar .cf-header-sticky,body.admin-bar .cf-header-transparent{top:46px;}}' .
            '.cf-section p.cf-text,.cf-section p.cf-copyright,.cf-section .cf-heading{margin:0;}' .
            'button.cf-nav-toggle{display:none!important;background:transparent!important;color:inherit!important;border:1px solid currentColor!important;padding:6px 12px!important;border-radius:6px!important;cursor:pointer;font:inherit;line-height:1.2;}' .
            '.cf-nav-menu>ul{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:24px;align-items:center;}' .
            '.cf-nav-menu li{position:relative;margin:0;padding:0;list-style:none;}' .
            '.cf-nav-menu a{text-decoration:none;color:inherit;font-weight:500;display:inline-block;padding:4px 0;}' .
            '.cf-nav-menu li.menu-item-has-children>a::after{content:" ▾";font-size:.75em;opacity:.7;}' .
            '.cf-nav-menu ul.sub-menu{display:none;position:absolute;top:100%;left:0;min-width:180px;background:#fff;color:#0f172a;border:1px solid #e2e8f0;border-radius:8px;padding:6px 0;box-shadow:0 12px 30px rgba(0,0,0,.12);z-index:1000;list-style:none;margin:0;flex-direction:column;gap:0;align-items:stretch;}' .
            '.cf-nav-menu ul.sub-menu li a{display:block;padding:8px 16px;color:#0f172a;white-space:nowrap;}' .
            '.cf-nav-menu ul.sub-menu li a:hover{background:#f8fafc;color:var(--cf-primary,#16a34a);}' .
            '.cf-nav-menu li:hover>ul.sub-menu,.cf-nav-menu li:focus-within>ul.sub-menu{display:flex;}' .
            '.cf-site-footer .cf-nav-menu>ul{flex-direction:column;align-items:flex-start;gap:8px;}' .
            '.cf-site-footer .cf-nav-menu li.menu-item-has-children>a::after{content:"";}' .
            '.cf-site-footer .cf-nav-menu ul.sub-menu{display:flex;position:static;background:transparent;border:0;box-shadow:none;padding:4px 0 0 12px;color:inherit;min-width:0;}' .
            '.cf-site-footer .cf-nav-menu ul.sub-menu li a{color:inherit;padding:3px 0;opacity:.85;}' .
            '.cf-site-footer .cf-nav-menu ul.sub-menu li a:hover{background:transparent;opacity:1;}' .
            '.cf-icon-box,.cf-pricing,.cf-testimonial,.cf-cta{padding:24px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;}' .
            '.cf-pricing-price{font-size:36px;font-weight:800;margin:12px 0;}.cf-pricing ul{padding-left:18px;margin:12px 0 20px;}' .
            '.cf-progress-track{height:10px;background:#e2e8f0;border-radius:999px;overflow:hidden;margin-top:6px;}.cf-progress-fill{height:100%;background:var(--cf-primary,#16a34a);}' .
            '.cf-social-icons{display:flex;gap:12px;flex-wrap:wrap;}.cf-social-icons a{padding:6px 12px;border:1px solid #cbd5e1;border-radius:6px;text-decoration:none;color:inherit;font-size:13px;}' .
            '.cf-form{display:flex;flex-direction:column;gap:12px;max-width:540px;}.cf-form input,.cf-form textarea{padding:10px 12px;border:1px solid #cbd5e1;border-radius:6px;font:inherit;}.cf-form button{align-self:flex-start;padding:10px 22px;background:var(--cf-primary,#16a34a);color:#fff;border:0;border-radius:6px;cursor:pointer;font-weight:600;}' .
            '.cf-accordion{border:1px solid #e2e8f0;border-radius:8px;padding:14px 18px;background:#fff;}.cf-accordion summary{cursor:pointer;font-weight:600;}' .
            '.cf-badge-pill{display:inline-block;width:fit-content;max-width:100%;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:600;background:#dcfce7;color:#166534;}.cf-post-grid{display:grid;gap:20px;}.cf-post-card{border:1px solid #e2e8f0;border-radius:10px;padding:20px;background:#fff;}.cf-post-card h3{margin:0 0 8px;}.cf-post-card a{text-decoration:none;color:inherit;}' .
            '@media(max-width:767px){.cf-site-header button.cf-nav-toggle{display:inline-flex!important;align-items:center;}.cf-site-header .cf-nav-menu>ul{display:none;flex-direction:column;align-items:flex-start;gap:10px;padding-top:12px;}.cf-site-header .cf-nav-menu.is-open>ul{display:flex;}.cf-site-header .cf-nav-menu ul.sub-menu{position:static;display:flex;box-shadow:none;border:0;background:transparent;padding:4px 0 0 14px;color:inherit;}.cf-site-header .cf-nav-menu ul.sub-menu li a{color:inherit;padding:4px 0;}.cf-post-grid{grid-template-columns:1fr!important;}}' .
            '[data-cf-anim]{opacity:0;transition:opacity .6s ease,transform .6s ease;}[data-cf-anim="slide-up"]{transform:translateY(24px);}[data-cf-anim="zoom"]{transform:scale(.95);}[data-cf-anim="clip-reveal"]{clip-path:inset(0 0 100% 0);transition:clip-path .8s cubic-bezier(.16,1,.3,1),opacity .6s ease;}[data-cf-anim="clip-reveal"].cf-in{clip-path:inset(-15% -10% -25% -10%);}.cf-marquee{overflow:hidden;white-space:nowrap;width:100%;}.cf-marquee-track{display:inline-flex;gap:48px;animation:cfMarquee var(--cf-speed,18s) linear infinite;}@keyframes cfMarquee{from{transform:translateX(0);}to{transform:translateX(-50%);}}@keyframes cf-marquee{0%{transform:translate3d(0,0,0)}100%{transform:translate3d(-50%,0,0)}}.cf-marquee-pause:hover .cf-marquee-track{animation-play-state:paused;}[data-cf-anim].cf-in{opacity:1;transform:none;}' .
            '[data-cf-anim]{transition:opacity var(--cf-anim-dur,.65s) cubic-bezier(.16,1,.3,1),transform var(--cf-anim-dur,.65s) cubic-bezier(.16,1,.3,1),filter var(--cf-anim-dur,.65s) ease,clip-path var(--cf-anim-dur,.8s) cubic-bezier(.16,1,.3,1);transition-delay:var(--cf-anim-delay,0ms);}[data-cf-anim="slide-down"]{transform:translateY(-24px);}[data-cf-anim="slide-left"]{transform:translateX(32px);}[data-cf-anim="slide-right"]{transform:translateX(-32px);}[data-cf-anim="slide-up-big"]{transform:translateY(64px);}[data-cf-anim="slide-down-big"]{transform:translateY(-64px);}[data-cf-anim="zoom-out"]{transform:scale(1.1);}[data-cf-anim="zoom-up"]{transform:translateY(24px) scale(.92);}[data-cf-anim="zoom-down"]{transform:translateY(-24px) scale(.92);}[data-cf-anim="blur-in"]{filter:blur(12px);}[data-cf-anim="blur-up"]{filter:blur(10px);transform:translateY(24px);}[data-cf-anim="flip-x"]{transform:perspective(800px) rotateX(65deg);}[data-cf-anim="flip-y"]{transform:perspective(800px) rotateY(65deg);}[data-cf-anim="flip-left"]{transform:perspective(800px) rotateY(-75deg) translateX(-20px);}[data-cf-anim="flip-right"]{transform:perspective(800px) rotateY(75deg) translateX(20px);}[data-cf-anim="rotate-in"]{transform:rotate(-8deg) scale(.94);}[data-cf-anim="rotate-left"]{transform:rotate(-16deg) translateX(-24px);}[data-cf-anim="rotate-right"]{transform:rotate(16deg) translateX(24px);}[data-cf-anim="skew-up"]{transform:translateY(32px) skewY(4deg);}[data-cf-anim="skew-left"]{transform:translateX(32px) skewX(-8deg);}[data-cf-anim="clip-left"]{clip-path:inset(0 100% 0 0);}[data-cf-anim="clip-right"]{clip-path:inset(0 0 0 100%);}[data-cf-anim="clip-down"]{clip-path:inset(100% 0 0 0);}[data-cf-anim="clip-circle"]{clip-path:circle(0% at 50% 50%);}[data-cf-anim="bounce-in"]{transform:scale(.8);transition:opacity .5s ease,transform .75s cubic-bezier(.34,1.56,.64,1);}[data-cf-anim="bounce-up"]{transform:translateY(40px);transition:opacity .5s ease,transform .75s cubic-bezier(.34,1.56,.64,1);}[data-cf-anim="elastic-in"]{transform:scale(.75) translateY(20px);transition:opacity .5s ease,transform .9s cubic-bezier(.22,1.6,.36,1);}[data-cf-anim="drop-in"]{transform:translateY(-48px) scale(1.04);transition:opacity .45s ease,transform .7s cubic-bezier(.34,1.4,.64,1);}[data-cf-anim="swing-in"]{transform-origin:top center;transform:rotate(-10deg);}[data-cf-anim="float"].cf-in{animation:cfFloat var(--cf-anim-dur,3.5s) ease-in-out var(--cf-anim-delay,0ms) infinite;}[data-cf-anim="pulse-soft"].cf-in{animation:cfPulseSoft var(--cf-anim-dur,2.8s) ease-in-out var(--cf-anim-delay,0ms) infinite;}[data-cf-anim].cf-in{opacity:1;transform:none;filter:none;}[data-cf-anim^="clip-"].cf-in{clip-path:inset(-15% -10% -25% -10%);}[data-cf-anim="letter-reveal"]{opacity:1;}[data-cf-anim="letter-reveal"] .cf-char{display:inline-block;opacity:0;transform:translateY(.35em);transition:opacity var(--cf-anim-dur,.45s) ease,transform var(--cf-anim-dur,.45s) cubic-bezier(.16,1,.3,1);}[data-cf-anim="letter-reveal"].cf-in .cf-char{opacity:1;transform:none;}[data-cf-anim="clip-circle"].cf-in{clip-path:circle(100% at 50% 50%);}@keyframes cfFloat{0%,100%{transform:translateY(0);}50%{transform:translateY(-10px);}}@keyframes cfPulseSoft{0%,100%{transform:scale(1);}50%{transform:scale(1.03);}}@media(prefers-reduced-motion:reduce){[data-cf-anim]{opacity:1!important;transform:none!important;filter:none!important;clip-path:none!important;transition:none!important;animation:none!important;}}';
        wp_add_inline_style('cheemaforge-frontend', $base);
    }

    public function print_collected_styles(): void {
        $css = StyleGenerator::flush_css();
        if ($css !== '') {
            wp_register_style('cheemaforge-block-styles', false, [], CHEEMAFORGE_VERSION);
            wp_add_inline_style('cheemaforge-block-styles', wp_strip_all_tags($css));
            wp_print_styles('cheemaforge-block-styles');
        }
    }

    public function print_frontend_scripts(): void {
        $cf_inline_js = '';
        if ($this->nav_rendered) {
            $cf_inline_js .= 'document.addEventListener("click",function(e){var b=e.target.closest(".cf-nav-toggle");if(!b)return;var n=b.closest(".cf-nav-menu");var o=n.classList.toggle("is-open");b.setAttribute("aria-expanded",o?"true":"false");});';
        }
        if ($this->anim_rendered) {
            $cf_inline_js .= '(function(){var els=document.querySelectorAll("[data-cf-anim]");if(!els.length)return;els.forEach(function(el){var d=el.getAttribute("data-cf-dur");var dl=el.getAttribute("data-cf-delay");if(d)el.style.setProperty("--cf-anim-dur",d);if(dl)el.style.setProperty("--cf-anim-delay",dl);});if(matchMedia("(prefers-reduced-motion:reduce)").matches||!("IntersectionObserver"in window)){els.forEach(function(el){el.classList.add("cf-in");});return;}els.forEach(function(el){if(el.getAttribute("data-cf-anim")==="letter-reveal"&&!el.dataset.cfSplit){el.dataset.cfSplit="1";var idx=0,baseDelay=parseFloat(el.getAttribute("data-cf-delay")||"0")||0;var step=Math.max(15,Math.min(80,(parseFloat(el.getAttribute("data-cf-dur")||"650")||650)/16));var walk=function(node){if(node.nodeType===3){var frag=document.createDocumentFragment();Array.from(node.nodeValue||"").forEach(function(ch){if(/\s/.test(ch)){frag.appendChild(document.createTextNode(ch));}else{var sp=document.createElement("span");sp.className="cf-char";sp.textContent=ch;sp.style.transitionDelay=(baseDelay+idx*step)+"ms";idx++;frag.appendChild(sp);}});node.parentNode.replaceChild(frag,node);}else if(node.nodeType===1&&node.tagName!=="SCRIPT"&&node.tagName!=="STYLE"){Array.from(node.childNodes).forEach(walk);}};walk(el);}});var groups=new Map();els.forEach(function(el){var sec=el.closest(".cf-section")||el;if(!groups.has(sec))groups.set(sec,[]);groups.get(sec).push(el);});var revealGroup=function(sec){(groups.get(sec)||[]).forEach(function(el){el.classList.add("cf-in");});};var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){revealGroup(e.target);io.unobserve(e.target);}});},{threshold:0,rootMargin:"0px 0px -12% 0px"});groups.forEach(function(_,sec){var r=sec.getBoundingClientRect();if(r.top<window.innerHeight*0.9&&r.bottom>0){requestAnimationFrame(function(){revealGroup(sec);});}else{io.observe(sec);}});})();';
        }
if ($this->mag_rendered) {
            $cf_inline_js .= '(function(){if(matchMedia("(prefers-reduced-motion:reduce)").matches)return;document.querySelectorAll("[data-cf-magnetic]").forEach(function(el){el.style.transition="transform .2s cubic-bezier(.16,1,.3,1)";el.addEventListener("mousemove",function(e){var r=el.getBoundingClientRect();var x=(e.clientX-r.left-r.width/2)*0.22;var y=(e.clientY-r.top-r.height/2)*0.22;el.style.transform="translate("+x+"px,"+y+"px)";});el.addEventListener("mouseleave",function(){el.style.transform="";});});})();';
        }
if ($this->cd_rendered) {
            $cf_inline_js .= '(function(){var els=document.querySelectorAll("[data-cf-countdown]");if(!els.length)return;function tick(){var now=Date.now();els.forEach(function(el){var t=Date.parse(el.getAttribute("data-cf-countdown")||"");var out=el.querySelector(".cf-cd-val");if(!out||isNaN(t))return;var diff=Math.max(0,t-now);var d=Math.floor(diff/86400000),h=Math.floor((diff%86400000)/3600000),m=Math.floor((diff%3600000)/60000),s=Math.floor((diff%60000)/1000);out.textContent=d+"d : "+String(h).padStart(2,"0")+"h : "+String(m).padStart(2,"0")+"m : "+String(s).padStart(2,"0")+"s";});}tick();setInterval(tick,1000);})();';
        }
        if ($this->form_rendered) {
            $endpoint = esc_url_raw(rest_url('cheemaforge/v1/form-submit'));
            $nonce    = wp_create_nonce('wp_rest');
            $cf_inline_js .= 'document.addEventListener("submit",function(e){var f=e.target.closest(".cf-form");if(!f)return;e.preventDefault();var msg=f.querySelector(".cf-form-msg");msg.textContent="Sending...";var fd=new FormData(f);fetch(' . wp_json_encode($endpoint) . ',{method:"POST",headers:{"X-WP-Nonce":' . wp_json_encode($nonce) . ',"Content-Type":"application/json"},body:JSON.stringify({fields:Object.fromEntries(fd.entries())})}).then(function(r){return r.json();}).then(function(d){msg.textContent=d.ok?"Message sent!":(d.message||"Failed to send.");if(d.ok)f.reset();}).catch(function(){msg.textContent="Network error.";});});';
        }
        if ($cf_inline_js !== '') {
            wp_register_script('cheemaforge-frontend-inline', false, [], CHEEMAFORGE_VERSION, true);
            wp_enqueue_script('cheemaforge-frontend-inline');
            wp_add_inline_script('cheemaforge-frontend-inline', $cf_inline_js);
            wp_print_scripts('cheemaforge-frontend-inline');
        }
    }

    private function block_attrs(array $attrs): string {
        $id = isset($attrs['cfId']) && is_string($attrs['cfId']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $attrs['cfId']) : '';
        if ($id === '') {
            $id = substr(md5(wp_json_encode($attrs) ?: ''), 0, 8);
        }
        StyleGenerator::collect($id, $attrs);
        $out = ' id="cf-' . esc_attr($id) . '"';
        $anim = (string) ($attrs['animation'] ?? '');
        if (in_array($anim, ['fade', 'slide-up', 'slide-down', 'slide-left', 'slide-right', 'slide-up-big', 'slide-down-big', 'zoom', 'zoom-out', 'zoom-up', 'zoom-down', 'blur-in', 'blur-up', 'flip-x', 'flip-y', 'flip-left', 'flip-right', 'rotate-in', 'rotate-left', 'rotate-right', 'skew-up', 'skew-left', 'clip-reveal', 'clip-left', 'clip-right', 'clip-down', 'clip-circle', 'bounce-in', 'bounce-up', 'elastic-in', 'drop-in', 'swing-in', 'float', 'pulse-soft', 'letter-reveal'], true)) {
            $this->anim_rendered = true;
            $out .= ' data-cf-anim="' . esc_attr($anim) . '"';
            $dur = preg_replace('/[^0-9.a-z]/i', '', (string) ($attrs['animDuration'] ?? ''));
            $del = preg_replace('/[^0-9.a-z]/i', '', (string) ($attrs['animDelay'] ?? ''));
            if ($dur !== '') { $out .= ' data-cf-dur="' . esc_attr($dur) . '"'; }
            if ($del !== '') { $out .= ' data-cf-delay="' . esc_attr($del) . '"'; }
        }
        if (!empty($attrs['magnetic'])) { $this->mag_rendered = true; $out .= ' data-cf-magnetic="1"'; }
        return $out;
    }

    public function render_section(array $attrs, string $content): string {
        $mw = isset($attrs['maxWidth']) && is_string($attrs['maxWidth']) ? preg_replace('/[^a-zA-Z0-9.%-]/', '', $attrs['maxWidth']) : '';
        unset($attrs['maxWidth']);
        $inner = ($mw !== '' && $mw !== '100%') ? '<div style="max-width:' . esc_attr($mw) . ';margin:0 auto;width:100%;">' . $content . '</div>' : $content;
        return '<section class="cf-section"' . $this->block_attrs($attrs) . '>' . $inner . '</section>';
    }
    public function render_container(array $attrs, string $content): string { return '<div class="cf-container"' . $this->block_attrs($attrs) . '>' . $content . '</div>'; }
    public function render_heading(array $attrs): string {
        $raw_level = strtolower((string) ($attrs['level'] ?? 'h2')); if (ctype_digit($raw_level)) { $raw_level = 'h' . $raw_level; } $tag = in_array($raw_level, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true) ? $raw_level : 'h2';
        return sprintf('<%1$s class="cf-heading"%2$s>%3$s</%1$s>', $tag, $this->block_attrs($attrs), wp_kses_post((string) ($attrs['content'] ?? '')));
    }
    public function render_text(array $attrs): string { return '<p class="cf-text"' . $this->block_attrs($attrs) . '>' . wp_kses_post((string) ($attrs['content'] ?? '')) . '</p>'; }
    public function render_image(array $attrs): string {
        $src = esc_url((string) ($attrs['url'] ?? ''));
        return $src === '' ? '' : sprintf('<img class="cf-image"%s src="%s" alt="%s" loading="lazy" decoding="async" />', $this->block_attrs($attrs), $src, esc_attr((string) ($attrs['alt'] ?? '')));
    }
    public function render_button(array $attrs): string {
        return sprintf('<a class="cf-button" data-cf-hover="' . esc_attr((string) ($attrs['hoverEffect'] ?? 'lift')) . '"%s href="%s">%s</a>', $this->block_attrs($attrs), esc_url((string) ($attrs['url'] ?? '#')), esc_html((string) ($attrs['text'] ?? 'Button')));
    }
    public function render_spacer(array $attrs): string {
        $h = preg_replace('/[^0-9a-zA-Z.%]/', '', (string) ($attrs['height'] ?? '40px')) ?: '40px';
        return '<div class="cf-spacer"' . $this->block_attrs($attrs) . ' style="height:' . esc_attr($h) . ';" aria-hidden="true"></div>';
    }
    public function render_divider(array $attrs): string {
        $c = preg_replace('/[^#a-zA-Z0-9(),.\s]/', '', (string) ($attrs['lineColor'] ?? '#cbd5e1')) ?: '#cbd5e1';
        return '<hr class="cf-divider-el"' . $this->block_attrs($attrs) . ' style="border:0;border-top:1px solid ' . esc_attr($c) . ';" />';
    }
    public function render_icon_box(array $attrs): string {
        return '<div class="cf-icon-box"' . $this->block_attrs($attrs) . '><h3 style="margin:0 0 8px;">' . wp_kses_post((string) ($attrs['title'] ?? 'Feature')) . '</h3><p style="margin:0;">' . wp_kses_post((string) ($attrs['content'] ?? '')) . '</p></div>';
    }
    public function render_accordion(array $attrs): string {
        return '<details class="cf-accordion"' . $this->block_attrs($attrs) . ' itemscope itemtype="https://schema.org/Question"><summary itemprop="name">' . esc_html((string) ($attrs['title'] ?? 'Question')) . '</summary><div style="margin-top:8px;" itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer"><div itemprop="text">' . wp_kses_post((string) ($attrs['content'] ?? '')) . '</div></div></details>';
    }
    public function render_video(array $attrs): string {
        $url = esc_url((string) ($attrs['url'] ?? ''));
        if ($url === '') return '';
        $embed = wp_oembed_get($url);
        return $embed ? '<div class="cf-video"' . $this->block_attrs($attrs) . '>' . $embed . '</div>' : '<video class="cf-video"' . $this->block_attrs($attrs) . ' src="' . $url . '" controls style="max-width:100%;"></video>';
    }
    public function render_html(array $attrs): string { return '<div class="cf-html"' . $this->block_attrs($attrs) . '>' . wp_kses_post((string) ($attrs['html'] ?? '')) . '</div>'; }

    public function render_pricing(array $attrs): string {
        $items = array_filter(array_map('trim', explode("\n", (string) ($attrs['content'] ?? ''))));
        $lis   = implode('', array_map(static fn($i) => '<li>' . esc_html($i) . '</li>', $items));
        return '<div class="cf-pricing"' . $this->block_attrs($attrs) . '><h3 style="margin:0;">' . esc_html((string) ($attrs['title'] ?? 'Pro Plan')) . '</h3><div class="cf-pricing-price">' . esc_html((string) ($attrs['price'] ?? '$49/mo')) . '</div><ul>' . $lis . '</ul><a class="cf-button" href="' . esc_url((string) ($attrs['url'] ?? '#')) . '" style="padding:10px 20px;background:var(--cf-primary,#16a34a);color:#fff;">' . esc_html((string) ($attrs['text'] ?? 'Choose Plan')) . '</a></div>';
    }
    public function render_testimonial(array $attrs): string {
        return '<blockquote class="cf-testimonial"' . $this->block_attrs($attrs) . ' style="margin:0;"><p style="margin:0 0 12px;font-style:italic;">"' . wp_kses_post((string) ($attrs['content'] ?? 'Great product!')) . '"</p><footer><strong>' . esc_html((string) ($attrs['title'] ?? 'Alex Rivera')) . '</strong></footer></blockquote>';
    }
    public function render_counter(array $attrs): string {
        return '<div class="cf-counter"' . $this->block_attrs($attrs) . '><div style="font-size:44px;font-weight:800;line-height:1.1;">' . esc_html((string) ($attrs['price'] ?? '10K+')) . '</div><div style="font-size:14px;opacity:.75;margin-top:4px;">' . esc_html((string) ($attrs['title'] ?? 'Active Users')) . '</div></div>';
    }
    public function render_progress(array $attrs): string {
        $pct = max(0, min(100, (int) ($attrs['percent'] ?? 80)));
        $lbl = esc_html((string) ($attrs['title'] ?? 'Performance'));
        return '<div class="cf-progress"' . $this->block_attrs($attrs) . '><div style="display:flex;justify-content:space-between;font-size:13px;font-weight:600;"><span>' . $lbl . '</span><span>' . $pct . '%</span></div><div class="cf-progress-track" role="progressbar" aria-label="' . esc_attr($lbl) . '" aria-valuenow="' . $pct . '" aria-valuemin="0" aria-valuemax="100"><div class="cf-progress-fill" style="width:' . $pct . '%;"></div></div></div>';
    }
    public function render_cta(array $attrs): string {
        return '<div class="cf-cta"' . $this->block_attrs($attrs) . '><h3 style="margin:0 0 8px;">' . wp_kses_post((string) ($attrs['title'] ?? 'Ready to get started?')) . '</h3><p style="margin:0 0 16px;">' . wp_kses_post((string) ($attrs['content'] ?? 'Launch your next project today.')) . '</p><a class="cf-button" href="' . esc_url((string) ($attrs['url'] ?? '#')) . '" style="padding:10px 22px;background:var(--cf-primary,#16a34a);color:#fff;">' . esc_html((string) ($attrs['text'] ?? 'Get Started')) . '</a></div>';
    }
    public function render_social_icons(array $attrs): string {
        $svgs = [
            'twitter'   => '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
            'instagram' => '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor"/></svg>',
            'linkedin'  => '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14m-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75M6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37h2.77z"/></svg>',
            'github'    => '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2A10 10 0 0 0 2 12c0 4.42 2.87 8.17 6.84 9.5.5.08.66-.23.66-.5v-1.69c-2.77.6-3.36-1.34-3.36-1.34-.46-1.16-1.11-1.47-1.11-1.47-.91-.62.07-.6.07-.6 1 .07 1.53 1.03 1.53 1.03.87 1.52 2.34 1.07 2.91.83.09-.65.35-1.09.63-1.34-2.22-.25-4.55-1.11-4.55-4.92 0-1.11.38-2 1.03-2.71-.1-.25-.45-1.29.1-2.64 0 0 .84-.27 2.75 1.02.79-.22 1.65-.33 2.5-.33.85 0 1.71.11 2.5.33 1.91-1.29 2.75-1.02 2.75-1.02.55 1.35.2 2.39.1 2.64.65.71 1.03 1.6 1.03 2.71 0 3.82-2.34 4.66-4.57 4.91.36.31.69.92.69 1.85V21c0 .27.16.59.67.5C19.14 20.16 22 16.42 22 12A10 10 0 0 0 12 2z"/></svg>',
            'youtube'   => '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.5 12 3.5 12 3.5s-7.5 0-9.4.6A3 3 0 0 0 .5 6.2 31.4 31.4 0 0 0 0 12a31.4 31.4 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.1c1.9.6 9.4.6 9.4.6s7.5 0 9.4-.6a3 3 0 0 0 2.1-2.1A31.4 31.4 0 0 0 24 12a31.4 31.4 0 0 0-.5-5.8zM9.6 15.6V8.4l6.3 3.6-6.3 3.6z"/></svg>',
            'facebook'  => '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M22 12a10 10 0 1 0-11.5 9.9v-7H8v-2.9h2.5V9.8c0-2.5 1.5-3.9 3.8-3.9 1.1 0 2.2.2 2.2.2v2.5h-1.3c-1.2 0-1.6.8-1.6 1.6v1.9h2.8l-.4 2.9h-2.4v7A10 10 0 0 0 22 12z"/></svg>',
            'whatsapp'  => '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12.04 2a9.9 9.9 0 0 0-8.48 15.05L2 22l5.12-1.52A9.9 9.9 0 1 0 12.04 2zm5.77 14.08c-.24.68-1.4 1.3-1.94 1.38-.5.08-1.14.11-1.84-.11-.42-.14-.97-.32-1.67-.62-2.94-1.27-4.86-4.24-5-4.44-.15-.2-1.2-1.6-1.2-3.05s.76-2.16 1.03-2.46c.27-.3.59-.37.79-.37h.57c.18 0 .43-.07.67.51.24.59.84 2.04.91 2.19.07.15.12.32.02.52-.1.2-.15.32-.3.5-.15.17-.31.38-.44.51-.15.15-.3.31-.13.61.17.3.77 1.27 1.66 2.06 1.14 1.02 2.1 1.33 2.4 1.48.3.15.47.12.64-.07.17-.2.74-.86.94-1.16.2-.3.39-.25.67-.15.27.1 1.73.82 2.02.97.3.15.49.22.57.34.07.12.07.72-.17 1.4z"/></svg>',
            'website'   => '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
        ];

        $items = [];
        if (!empty($attrs['items']) && is_array($attrs['items'])) {
            $items = $attrs['items'];
        } else {
            $items = [
                ['platform' => 'twitter', 'url' => 'https://x.com', 'customIcon' => ''],
                ['platform' => 'instagram', 'url' => 'https://instagram.com', 'customIcon' => ''],
                ['platform' => 'linkedin', 'url' => 'https://linkedin.com', 'customIcon' => ''],
            ];
        }

        $links = '';
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $plat   = sanitize_key((string) ($it['platform'] ?? 'website'));
            $url    = esc_url((string) ($it['url'] ?? '#'));
            $custom = esc_url((string) ($it['customIcon'] ?? ''));
            $icon   = $custom !== ''
                ? '<img src="' . $custom . '" alt="' . esc_attr($plat) . '" style="width:18px;height:18px;object-fit:contain;display:block;" />'
                : ($svgs[$plat] ?? $svgs['website']);
            $links .= '<a href="' . $url . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr(ucfirst($plat)) . '" style="display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:50%;border:1px solid #e2e8f0;">' . $icon . '</a>';
        }
        return '<div class="cf-social-icons"' . $this->block_attrs($attrs) . '>' . $links . '</div>';
    }
    public function render_tabs(array $attrs): string {
        $pairs = array_filter(array_map('trim', explode("\n", (string) ($attrs['content'] ?? "Overview|Fast, open-source WordPress builder.\nFeatures|Zero bloat, native blocks."))));
        $html  = '';
        foreach ($pairs as $idx => $line) {
            [$t, $body] = array_pad(explode('|', $line, 2), 2, '');
            $open = $idx === 0 ? ' open' : '';
            $html .= '<details class="cf-accordion"' . $open . ' style="margin-bottom:8px;"><summary>' . esc_html(trim($t)) . '</summary><div style="margin-top:8px;">' . wp_kses_post(trim($body)) . '</div></details>';
        }
        return '<div class="cf-tabs-widget"' . $this->block_attrs($attrs) . '>' . $html . '</div>';
    }
public function render_marquee(array $attrs): string {
        $css = '';

        $text           = (string) ($attrs['content'] ?? $attrs['text'] ?? 'CREATE FREELY | BUILD WITHOUT LIMITS |');
        $speed          = max(3, min(120, (int) ($attrs['speed'] ?? 20)));
        $direction      = (($attrs['direction'] ?? 'left') === 'right') ? 'reverse' : 'normal';
        $pause_cls      = !empty($attrs['pauseOnHover']) ? ' cf-marquee-pause' : '';
        $icon_url       = esc_url((string) ($attrs['iconUrl'] ?? ''));
        $size_raw       = trim((string) ($attrs['iconSize'] ?? '18px'));
        $icon_size      = preg_match('/^\d+(\.\d+)?(px|rem|em|%|vh|vw)$/', $size_raw) ? $size_raw : '18px';
        $gap_raw        = trim((string) ($attrs['itemGap'] ?? '12px'));
        $item_gap       = preg_match('/^\d+(\.\d+)?(px|rem|em|%|vh|vw)$/', $gap_raw) ? $gap_raw : '12px';
        $fs_raw         = trim((string) ($attrs['fontSize'] ?? ''));
        $font_size      = preg_match('/^\d+(\.\d+)?(px|rem|em|%|vh|vw)$/', $fs_raw) ? $fs_raw : '';
        $fw_raw         = trim((string) ($attrs['fontWeight'] ?? ''));
        $font_weight    = preg_match('/^(normal|bold|bolder|lighter|[1-9]00)$/', $fw_raw) ? $fw_raw : '';
        $font_style     = in_array((string) ($attrs['fontStyle'] ?? ''), ['normal', 'italic'], true) ? (string) $attrs['fontStyle'] : '';
        $text_transform = in_array((string) ($attrs['textTransform'] ?? ''), ['none', 'uppercase', 'lowercase', 'capitalize'], true) ? (string) $attrs['textTransform'] : '';
        $tc_raw         = trim((string) ($attrs['textColor'] ?? ''));
        $text_color     = preg_match('/^(#[0-9a-fA-F]{3,8}|(rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\)|[a-zA-Z]{3,20})$/', $tc_raw) ? $tc_raw : '';
        $bg_raw         = trim((string) ($attrs['bgColor'] ?? ''));
        $bg_color       = preg_match('/^(#[0-9a-fA-F]{3,8}|(rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\)|[a-zA-Z]{3,20})$/', $bg_raw) ? $bg_raw : '';

        $has_icon = ($icon_url !== '' && str_contains($text, '|'));
        if ($has_icon) {
            $parts = array_values(array_filter(array_map('trim', explode('|', $text)), static fn(string $p): bool => $p !== ''));
            $icon  = '<img src="' . $icon_url . '" alt="" class="cf-marquee-icon" style="width:' . esc_attr($icon_size) . ';height:' . esc_attr($icon_size) . ';object-fit:contain;vertical-align:middle;display:inline-block;margin:0 ' . esc_attr($item_gap) . ';flex-shrink:0;" loading="lazy" />';
            $item_html = implode($icon, array_map('esc_html', $parts)) . $icon;
            $item_pad  = '0';
        } else {
            $item_html = esc_html($text);
            $item_pad  = esc_attr($item_gap);
        }

        $wrap_style = 'overflow:hidden;white-space:nowrap;width:100%;';
        if ($font_size !== '')      { $wrap_style .= 'font-size:' . esc_attr($font_size) . ';'; }
        if ($font_weight !== '')    { $wrap_style .= 'font-weight:' . esc_attr($font_weight) . ';'; }
        if ($font_style !== '')     { $wrap_style .= 'font-style:' . esc_attr($font_style) . ';'; }
        if ($text_transform !== '') { $wrap_style .= 'text-transform:' . esc_attr($text_transform) . ';'; }
        if ($text_color !== '')     { $wrap_style .= 'color:' . esc_attr($text_color) . ';'; }
        if ($bg_color !== '')       { $wrap_style .= 'background:' . esc_attr($bg_color) . ';'; }

        $half  = str_repeat('<span class="cf-marquee-item" style="display:inline-flex;align-items:center;white-space:nowrap;margin:0;gap:0;padding-right:' . $item_pad . ';">' . $item_html . '</span>', 4);
        $track = '<div class="cf-marquee-track" style="display:inline-flex;flex-wrap:nowrap;align-items:center;width:max-content;gap:0;column-gap:0;margin:0;padding:0;animation:cf-marquee ' . $speed . 's linear infinite ' . $direction . ';">' . $half . $half . '</div>';
        return $css . '<div class="cf-marquee' . $pause_cls . '"' . $this->id_attr($attrs) . ' style="' . $wrap_style . '">' . $track . '</div>';
    }
    public function render_form(array $attrs): string {
        $this->form_rendered = true;
        $fields = (!empty($attrs['fields']) && is_array($attrs['fields'])) ? $attrs['fields'] : [
            ['label' => 'Your Name', 'type' => 'text', 'required' => true],
            ['label' => 'Email Address', 'type' => 'email', 'required' => true],
            ['label' => 'Message', 'type' => 'textarea', 'required' => true],
        ];
        $inputs = '';
        foreach ($fields as $f) {
            if (!is_array($f)) continue;
            $lbl  = esc_attr((string) ($f['label'] ?? 'Field'));
            $name = sanitize_key($lbl) ?: 'field';
            $type = in_array($f['type'] ?? 'text', ['text', 'email', 'tel', 'number', 'textarea'], true) ? $f['type'] : 'text';
            $req  = !empty($f['required']) ? ' required' : '';
            $fid = 'cf-f-' . $name . '-' . substr(md5($lbl . $type), 0, 5);
            $inputs .= '<label class="cf-sr-only" for="' . $fid . '">' . $lbl . '</label>';
            if ($type === 'textarea') {
                $inputs .= '<textarea id="' . $fid . '" name="' . $name . '" rows="4" placeholder="' . $lbl . '" aria-label="' . $lbl . '"' . $req . '></textarea>';
            } else {
                $inputs .= '<input id="' . $fid . '" type="' . $type . '" name="' . $name . '" placeholder="' . $lbl . '" aria-label="' . $lbl . '"' . $req . ' />';
            }
        }
        $bg_raw  = trim((string) ($attrs['btnBg'] ?? '#16a34a'));
        $col_raw = trim((string) ($attrs['btnColor'] ?? '#ffffff'));
        $color_re = '/^(#[0-9a-fA-F]{3,8}|(rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\)|[a-zA-Z]{3,20})$/';
        $btnBg   = esc_attr(preg_match($color_re, $bg_raw) ? $bg_raw : '#16a34a');
        $btnCol  = esc_attr(preg_match($color_re, $col_raw) ? $col_raw : '#ffffff');
        $btnTxt = esc_html((string) ($attrs['text'] ?? 'Send Message'));
        $secBtn = '';
        if (!empty($attrs['secondaryText'])) {
            $secBtn = '<a class="cf-button" href="' . esc_url((string) ($attrs['secondaryUrl'] ?? '#')) . '" style="padding:10px 18px;border:1px solid #cbd5e1;color:inherit;">' . esc_html((string) $attrs['secondaryText']) . '</a>';
        }
        return '<form class="cf-form" aria-label="' . esc_attr__('Contact Form', 'cheemaforge') . '"' . $this->block_attrs($attrs) . '>' . $inputs . '<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;"><button type="submit" style="background:' . $btnBg . ';color:' . $btnCol . ';">' . $btnTxt . '</button>' . $secBtn . '</div><div class="cf-form-msg" role="status" aria-live="polite" style="font-size:13px;"></div></form>';
    }

    public function render_countdown(array $attrs): string {
        $this->cd_rendered = true;
        $target = esc_attr((string) ($attrs['targetDate'] ?? '2026-12-31'));
        $label  = esc_html((string) ($attrs['title'] ?? 'Launching Soon'));
        return '<div class="cf-countdown"' . $this->block_attrs($attrs) . ' data-cf-countdown="' . $target . '"><div style="font-size:12px;text-transform:uppercase;letter-spacing:.08em;opacity:.7;margin-bottom:6px;">' . $label . '</div><div class="cf-cd-val" style="font-size:36px;font-weight:800;font-variant-numeric:tabular-nums;">--d : --h : --m : --s</div></div>';
    }

    public function render_before_after(array $attrs): string {
        $b = esc_url((string) ($attrs['beforeUrl'] ?? 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MDAiIGhlaWdodD0iNDUwIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjZTJlOGYwIi8+PC9zdmc+'));
        $a = esc_url((string) ($attrs['afterUrl'] ?? 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MDAiIGhlaWdodD0iNDUwIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjMGYxNzJhIi8+PC9zdmc+'));
        return '<div class="cf-ba-slider"' . $this->block_attrs($attrs) . ' style="--pos:50%;position:relative;overflow:hidden;border-radius:8px;user-select:none;">' .
            '<img src="' . $a . '" alt="After" style="width:100%;display:block;" />' .
            '<img src="' . $b . '" alt="Before" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;clip-path:inset(0 calc(100% - var(--pos)) 0 0);" />' .
            '<div style="position:absolute;top:0;bottom:0;left:var(--pos);width:2px;background:#fff;box-shadow:0 0 8px rgba(0,0,0,.4);pointer-events:none;"></div>' .
            '<input type="range" min="0" max="100" value="50" aria-label="Before and after comparison" oninput="this.parentElement.style.setProperty(\'--pos\',this.value+\'%\')" style="position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:ew-resize;margin:0;" />' .
            '</div>';
    }

    public function render_alert(array $attrs): string {
        $title = esc_html((string) ($attrs['title'] ?? 'Notice'));
        $body  = wp_kses_post((string) ($attrs['content'] ?? 'Important announcement text.'));
        return '<div class="cf-alert"' . $this->block_attrs($attrs) . ' style="padding:14px 18px;border-left:4px solid var(--cf-primary,#16a34a);background:#f8fafc;border-radius:6px;"><strong>' . $title . '</strong><div>' . $body . '</div></div>';
    }

    public function render_badge(array $attrs): string {
        $txt = esc_html((string) ($attrs['text'] ?? 'New Release'));
        return '<span class="cf-badge-pill"' . $this->block_attrs($attrs) . '>' . $txt . '</span>';
    }

    public function render_gallery(array $attrs): string {
        $urls = array_filter(array_map('trim', explode("\n", (string) ($attrs['content'] ?? ''))));
        $cols = max(1, min(6, (int) ($attrs['columns'] ?? 3)));
        $imgs = '';
        foreach ($urls as $u) {
            $src = esc_url($u);
            if ($src !== '') {
                $imgs .= '<img src="' . $src . '" alt="" loading="lazy" style="width:100%;height:220px;object-fit:cover;border-radius:8px;display:block;" />';
            }
        }
        return '<div class="cf-gallery"' . $this->block_attrs($attrs) . ' style="display:grid;grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));gap:12px;">' . $imgs . '</div>';
    }

    public function render_team(array $attrs): string {
        $img  = esc_url((string) ($attrs['url'] ?? 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MDAiIGhlaWdodD0iNDUwIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjZTJlOGYwIi8+PC9zdmc+'));
        $name = esc_html((string) ($attrs['title'] ?? 'Jordan Lee'));
        $role = esc_html((string) ($attrs['content'] ?? 'Lead Designer'));
        return '<div class="cf-team"' . $this->block_attrs($attrs) . ' style="border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;background:#fff;text-align:center;"><img src="' . $img . '" alt="' . $name . '" loading="lazy" style="width:100%;height:240px;object-fit:cover;display:block;" /><div style="padding:16px;"><h3 style="margin:0 0 4px;">' . $name . '</h3><p style="margin:0;opacity:.7;font-size:14px;">' . $role . '</p></div></div>';
    }

    public function render_map(array $attrs): string {
        $loc = trim((string) ($attrs['title'] ?? ''));
        if ($loc === '') {
            return '';
        }
        $q = rawurlencode($loc);
        $h = max(160, min(900, (int) ($attrs['height'] ?? 360)));
        $z = max(1, min(20, (int) ($attrs['zoom'] ?? 14)));
        $t = in_array((string) ($attrs['mapType'] ?? 'm'), ['m', 'k', 'h', 'p'], true) ? (string) $attrs['mapType'] : 'm';
        return '<div class="cf-map"' . $this->block_attrs($attrs) . '><iframe src="https://maps.google.com/maps?q=' . $q . '&z=' . $z . '&t=' . $t . '&output=embed" style="width:100%;height:' . $h . 'px;border:0;border-radius:8px;display:block;" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe></div>';
    }

    public function render_rating(array $attrs): string {
        $score = max(1, min(5, (int) ($attrs['percent'] ?? 5)));
        $stars = str_repeat('★', $score) . str_repeat('☆', 5 - $score);
        $label = esc_html((string) ($attrs['title'] ?? '5.0 / 5.0'));
        return '<div class="cf-rating"' . $this->block_attrs($attrs) . ' style="display:inline-flex;align-items:center;gap:8px;font-size:18px;color:#f59e0b;"><span>' . $stars . '</span><span style="font-size:13px;color:inherit;opacity:.8;">' . $label . '</span></div>';
    }

    public function render_site_logo(array $attrs): string {
        $logo = get_custom_logo();
        return $logo ? '<div class="cf-site-logo"' . $this->block_attrs($attrs) . '>' . $logo . '</div>' : sprintf('<a class="cf-site-logo"%s href="%s" style="font-weight:700;text-decoration:none;color:inherit;">%s</a>', $this->block_attrs($attrs), esc_url(home_url('/')), esc_html(get_bloginfo('name')));
    }
    public function render_nav_menu(array $attrs): string {
        $html = wp_nav_menu(['menu' => (int) ($attrs['menuId'] ?? 0) ?: '', 'container' => false, 'echo' => false, 'fallback_cb' => false]);
        if (!$html) return '';
        $this->nav_rendered = true;
        return '<nav class="cf-nav-menu" aria-label="Navigation"' . $this->block_attrs($attrs) . '><button type="button" class="cf-nav-toggle" aria-expanded="false">Menu</button>' . $html . '</nav>';
    }
    public function render_copyright(array $attrs): string {
        $text = str_replace(['{year}', '{site}'], [gmdate('Y'), get_bloginfo('name')], (string) ($attrs['template'] ?? '© {year} {site}. All rights reserved.'));
        return '<p class="cf-copyright"' . $this->block_attrs($attrs) . '>' . wp_kses_post($text) . '</p>';
    }
    public function render_post_title(array $attrs): string {
        $tag = in_array($attrs['level'] ?? 'h1', ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true) ? $attrs['level'] : 'h1';
        return sprintf('<%1$s class="cf-post-title"%2$s>%3$s</%1$s>', $tag, $this->block_attrs($attrs), esc_html(get_the_title() ?: ''));
    }
    public function render_post_grid(array $attrs): string {
        $count = max(1, min(24, (int) ($attrs['count'] ?? 6)));
        $cols  = max(1, min(6, (int) ($attrs['columns'] ?? 3)));
        $posts = get_posts(['post_type' => 'post', 'post_status' => 'publish', 'numberposts' => $count]);
        $cards = '';
        foreach ($posts as $p) {
            $cards .= '<article class="cf-post-card"><h3><a href="' . esc_url(get_permalink($p) ?: '#') . '">' . esc_html(get_the_title($p)) . '</a></h3><p>' . esc_html(wp_trim_words(wp_strip_all_tags($p->post_excerpt ?: $p->post_content), 20)) . '</p></article>';
        }
        return sprintf('<div class="cf-post-grid"%s style="grid-template-columns:repeat(%d,minmax(0,1fr));">%s</div>', $this->block_attrs($attrs), $cols, $cards ?: '<p>No posts found.</p>');
    }
    private function id_attr(array $attrs): string {
        $id = sanitize_html_class((string) ($attrs['cfId'] ?? ''));
        return $id !== '' ? ' id="cf-' . esc_attr($id) . '"' : '';
    }
}
