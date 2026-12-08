<?php
declare(strict_types=1);

namespace CheemaForge\Blocks;

use CheemaForge\Rendering\StyleGenerator;

final class ExtraBlocks {
    private bool $has_progress  = false;
    private bool $has_clipboard = false;
    private bool $has_toc       = false;
    private bool $has_modal      = false;
    private bool $has_widgets_js = false;
    private bool $has_mega       = false;

    public function register(): void {
        add_action('init', [$this, 'register_blocks']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_extra_css'], 20);
        add_action('wp_footer', [$this, 'print_extra_scripts'], 26);
    }

    public function register_blocks(): void {
        $map = [
            'cheemaforge/anchor'           => [$this, 'render_anchor'],
            'cheemaforge/shape-divider'    => [$this, 'render_shape_divider'],
            'cheemaforge/highlighted-text' => [$this, 'render_highlighted_text'],
            'cheemaforge/icon-list'        => [$this, 'render_icon_list'],
            'cheemaforge/drop-cap'         => [$this, 'render_drop_cap'],
            'cheemaforge/breadcrumbs'      => [$this, 'render_breadcrumbs'],
            'cheemaforge/reading-progress' => [$this, 'render_reading_progress'],
            'cheemaforge/flip-box'         => [$this, 'render_flip_box'],
            'cheemaforge/modal'            => [$this, 'render_modal'],
            'cheemaforge/copy-clipboard'   => [$this, 'render_copy_clipboard'],
            'cheemaforge/scroll-top'       => [$this, 'render_scroll_top'],
            'cheemaforge/toc'              => [$this, 'render_toc'],
            'cheemaforge/post-content'     => [$this, 'render_post_content'],
            'cheemaforge/featured-image'   => [$this, 'render_featured_image'],
            'cheemaforge/post-excerpt'     => [$this, 'render_post_excerpt'],
            'cheemaforge/post-meta'        => [$this, 'render_post_meta'],
            'cheemaforge/search-form'      => [$this, 'render_search_form'],
            'cheemaforge/archive-title'    => [$this, 'render_archive_title'],
            'cheemaforge/site-tagline'     => [$this, 'render_site_tagline'],
            'cheemaforge/login-form'       => [$this, 'render_login_form'],
            'cheemaforge/whatsapp-btn'     => [$this, 'render_whatsapp_btn'],
            'cheemaforge/phone-btn'        => [$this, 'render_phone_btn'],
            'cheemaforge/business-hours'   => [$this, 'render_business_hours'],
            'cheemaforge/coupon'           => [$this, 'render_coupon'],
            'cheemaforge/lottie'           => [$this, 'render_lottie'],
            'cheemaforge/hotspot'          => [$this, 'render_hotspot'],
            'cheemaforge/qr-code'          => [$this, 'render_qr_code'],
            'cheemaforge/mega-menu'        => [$this, 'render_mega_menu'],
            'cheemaforge/stamp-badge'      => [$this, 'render_stamp_badge'],
            'cheemaforge/overlay-card'     => [$this, 'render_overlay_card'],
            'cheemaforge/arrow-button'     => [$this, 'render_arrow_button'],
            'cheemaforge/filter-pills'     => [$this, 'render_filter_pills'],
            'cheemaforge/header-icons'     => [$this, 'render_header_icons'],
            'cheemaforge/global-widget'    => [$this, 'render_global_widget'],
        ];
        foreach ($map as $name => $cb) {
            register_block_type($name, ['render_callback' => $cb]);
        }
    }

    public function enqueue_extra_css(): void {
        if (!wp_style_is('cheemaforge-frontend', 'enqueued')) {
            return;
        }
        $css = '.cf-drop-cap::first-letter{float:left;font-size:3.2em;line-height:.85;padding-right:10px;font-weight:700;}' .
            '.cf-flip-box{perspective:1000px;min-height:200px;}.cf-flip-inner{position:relative;width:100%;height:100%;min-height:200px;transition:transform .6s;transform-style:preserve-3d;}' .
            '.cf-flip-box:hover .cf-flip-inner{transform:rotateY(180deg);}' .
            '.cf-flip-face{position:absolute;inset:0;backface-visibility:hidden;border-radius:12px;padding:24px;display:flex;flex-direction:column;justify-content:center;border:1px solid #e2e8f0;}' .
            '.cf-flip-front{background:#fff;}.cf-flip-back{background:#0f172a;color:#fff;transform:rotateY(180deg);}' .
            '.cf-reading-bar{position:fixed;top:0;left:0;height:3px;width:0;background:var(--cf-primary,#16a34a);z-index:9999;transition:width .1s linear;}' .
            '.cf-scroll-top{position:fixed;bottom:24px;right:24px;padding:10px 14px;border-radius:999px;background:#0f172a;color:#fff;border:0;cursor:pointer;z-index:999;box-shadow:0 6px 20px rgba(0,0,0,.2);}' .
            '.cf-modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.6);display:none;align-items:center;justify-content:center;z-index:99999;padding:20px;}.cf-modal-backdrop.is-open{display:flex;}' .
            '.cf-modal-box{background:#fff;color:#0f172a;border-radius:12px;max-width:520px;width:100%;padding:28px;position:relative;}' .
            '.cf-icon-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px;}.cf-icon-list li::before{content:"✓";color:var(--cf-primary,#16a34a);font-weight:700;margin-right:8px;}' .
            '.cf-coupon{display:inline-flex;align-items:center;gap:12px;padding:10px 16px;border:2px dashed #16a34a;border-radius:8px;background:#f0fdf4;}' .
            '.cf-hours{display:flex;flex-direction:column;gap:6px;}.cf-hours-row{display:flex;justify-content:space-between;border-bottom:1px solid #e2e8f0;padding-bottom:6px;font-size:14px;}' .
            '.cf-hotspot-wrap{position:relative;display:inline-block;width:100%;}.cf-hotspot-wrap img{width:100%;display:block;border-radius:8px;}' .
            '.cf-hotspot-pin{position:absolute;transform:translate(-50%,-50%);z-index:10;}' .
            '.cf-hotspot-dot{width:28px;height:28px;border-radius:50%;border:2px solid #fff;background:var(--cf-primary,#16a34a);color:#fff;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(0,0,0,.25);}' .
            '.cf-hotspot-tip{position:absolute;bottom:36px;left:50%;transform:translateX(-50%);width:220px;background:#0f172a;color:#fff;padding:10px 12px;border-radius:8px;font-size:12px;display:none;box-shadow:0 10px 24px rgba(0,0,0,.3);z-index:20;}' .
            '.cf-hotspot-pin:hover .cf-hotspot-tip,.cf-hotspot-pin:focus-within .cf-hotspot-tip{display:block;}' .
            '.cf-mega-menu{position:relative;display:inline-block;}.cf-mega-trigger{background:none;border:0;font:inherit;font-weight:600;cursor:pointer;padding:8px 12px;color:inherit;}' .
            '.cf-mega-panel{position:absolute;top:100%;left:0;min-width:540px;background:#fff;color:#0f172a;border:1px solid #e2e8f0;border-radius:10px;padding:20px;box-shadow:0 20px 40px rgba(0,0,0,.12);display:none;gap:20px;z-index:999;}' .
            '.cf-mega-menu:hover .cf-mega-panel,.cf-mega-menu.is-open .cf-mega-panel,.cf-mega-menu:focus-within .cf-mega-panel{display:grid;}' .
            '.cf-mega-col h4{margin:0 0 8px;font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#64748b;}.cf-mega-col a{display:block;padding:4px 0;text-decoration:none;color:inherit;font-size:14px;}.cf-mega-col a:hover{color:var(--cf-primary,#16a34a);}' .
            '@media(max-width:767px){.cf-mega-panel{position:static;min-width:0;grid-template-columns:1fr!important;box-shadow:none;}}' .
            '@keyframes cfSpin{from{transform:rotate(0deg);}to{transform:rotate(360deg);}}' .
            '.cf-stamp{display:inline-flex;align-items:center;justify-content:center;border-radius:50%;position:relative;user-select:none;}' .
            '.cf-stamp.is-spin svg{animation:cfSpin 14s linear infinite;}' .
            '.cf-overlay-card{position:relative;overflow:hidden;border-radius:18px;display:flex;flex-direction:column;justify-content:flex-end;background-size:cover;background-position:center;color:#fff;text-decoration:none;}' .
            '.cf-overlay-card::before{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,.05) 35%,rgba(0,0,0,.72) 100%);pointer-events:none;}' .
            '.cf-overlay-body{position:relative;z-index:2;padding:24px;display:flex;justify-content:space-between;align-items:flex-end;gap:14px;flex-wrap:wrap;}' .
            '.cf-arrow-btn{display:inline-flex;align-items:center;gap:8px;text-decoration:none;font-weight:700;font-size:12px;letter-spacing:.04em;text-transform:uppercase;}' .
            '.cf-arrow-pill{padding:10px 20px;border-radius:999px;display:inline-block;}' .
            '.cf-arrow-circle{width:34px;height:34px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;transition:transform .2s;}' .
            '.cf-arrow-btn:hover .cf-arrow-circle{transform:translateX(3px);}' .
            '.cf-filter-pills{display:flex;flex-wrap:wrap;gap:8px;}.cf-filter-pill{padding:8px 18px;border-radius:999px;border:1px solid #e2e8f0;background:#fff;color:#0f172a;font-size:12px;font-weight:600;text-decoration:none;cursor:pointer;}' .
            '.cf-filter-pill.is-active,.cf-filter-pill:hover{background:#0f172a;color:#fff;border-color:#0f172a;}' .
            '.cf-header-icons{display:inline-flex;align-items:center;gap:14px;}.cf-header-icons a{color:inherit;text-decoration:none;display:inline-flex;align-items:center;gap:4px;font-size:13px;font-weight:600;}.cf-hotspot-dot:focus-visible,.cf-mega-trigger:focus-visible,.cf-scroll-top:focus-visible,.cf-filter-pill:focus-visible,.cf-arrow-btn:focus-visible{outline:2px solid var(--cf-primary,#2563eb);outline-offset:2px;}';
        wp_add_inline_style('cheemaforge-frontend', $css);
    }

    public function print_extra_scripts(): void {
        $cf_extra_js = '';
        if ($this->has_progress) {
            $cf_extra_js .= 'window.addEventListener("scroll",function(){var b=document.querySelector(".cf-reading-bar");if(!b)return;var h=document.documentElement.scrollHeight-window.innerHeight;b.style.width=(h>0?(window.scrollY/h)*100:0)+"%";},{passive:true});';
        }
        if ($this->has_clipboard) {
            $cf_extra_js .= 'document.addEventListener("click",function(e){var b=e.target.closest("[data-cf-copy]");if(!b)return;navigator.clipboard.writeText(b.getAttribute("data-cf-copy")||"").then(function(){var t=b.textContent;b.textContent="Copied!";setTimeout(function(){b.textContent=t;},1600);});});';
        }
        if ($this->has_modal) {
            $cf_extra_js .= 'document.addEventListener("click",function(e){var o=e.target.closest("[data-cf-modal-open]");if(o){var m=document.getElementById(o.getAttribute("data-cf-modal-open"));if(m)m.classList.add("is-open");}if(e.target.closest("[data-cf-modal-close]")||e.target.classList.contains("cf-modal-backdrop")){var box=e.target.closest(".cf-modal-backdrop");if(box)box.classList.remove("is-open");}});document.addEventListener("keydown",function(e){if(e.key==="Escape"){document.querySelectorAll(".cf-modal-backdrop.is-open").forEach(function(m){m.classList.remove("is-open");});}});';
        }
if ($this->has_mega) {
            $cf_extra_js .= 'document.addEventListener("click",function(e){var t=e.target.closest(".cf-mega-trigger");if(t){var m=t.closest(".cf-mega-menu");var o=m.classList.toggle("is-open");t.setAttribute("aria-expanded",o?"true":"false");return;}document.querySelectorAll(".cf-mega-menu.is-open").forEach(function(m){if(!m.contains(e.target)){m.classList.remove("is-open");var b=m.querySelector(".cf-mega-trigger");if(b)b.setAttribute("aria-expanded","false");}});});document.addEventListener("keydown",function(e){if(e.key==="Escape"){document.querySelectorAll(".cf-mega-menu.is-open").forEach(function(m){m.classList.remove("is-open");var b=m.querySelector(".cf-mega-trigger");if(b)b.setAttribute("aria-expanded","false");});}});';
        }
        if ($this->has_widgets_js) {
            $asset_file = CHEEMAFORGE_DIR . 'build/frontend-widgets.asset.php';
            $asset      = is_readable($asset_file) ? require $asset_file : ['dependencies' => [], 'version' => CHEEMAFORGE_VERSION];
            wp_enqueue_script('cheemaforge-frontend-widgets', CHEEMAFORGE_URL . 'build/frontend-widgets.js', $asset['dependencies'], $asset['version'], true);
            wp_print_scripts('cheemaforge-frontend-widgets');
        }
        if ($this->has_toc) {
            $cf_extra_js .= '(function(){document.querySelectorAll(".cf-toc-list").forEach(function(ul){var hs=document.querySelectorAll("main h2,main h3,.entry-content h2,.entry-content h3");if(!hs.length){var empty=document.createElement("li");empty.textContent="No headings found";ul.appendChild(empty);return;}hs.forEach(function(h,i){if(!h.id)h.id="sec-"+i;var li=document.createElement("li");var a=document.createElement("a");a.href="#"+h.id;a.textContent=h.textContent||"";li.appendChild(a);ul.appendChild(li);});});})();';
        }
        if ($cf_extra_js !== '') {
            wp_register_script('cheemaforge-extra-inline', false, [], CHEEMAFORGE_VERSION, true);
            wp_enqueue_script('cheemaforge-extra-inline');
            wp_add_inline_script('cheemaforge-extra-inline', $cf_extra_js);
            wp_print_scripts('cheemaforge-extra-inline');
        }
    }

    private function id_attr(array $attrs): string {
        $id = isset($attrs['cfId']) && is_string($attrs['cfId']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $attrs['cfId']) : '';
        if ($id === '') {
            $id = substr(md5(wp_json_encode($attrs) ?: ''), 0, 8);
        }
        StyleGenerator::collect($id, $attrs);
        return ' id="cf-' . esc_attr($id) . '"';
    }

    public function render_anchor(array $attrs): string {
        $slug = sanitize_title((string) ($attrs['title'] ?? 'section-anchor'));
        return '<div id="' . esc_attr($slug) . '" class="cf-anchor" aria-hidden="true"></div>';
    }

    public function render_shape_divider(array $attrs): string {
        $color = esc_attr((string) ($attrs['lineColor'] ?? '#f8fafc'));
        $shape = (string) ($attrs['shape'] ?? 'wave');
        $path  = match ($shape) {
            'tilt'  => 'M0,0 L1200,120 L1200,120 L0,120 Z',
            'curve' => 'M0,0 Q600,120 1200,0 L1200,120 L0,120 Z',
            default => 'M0,64 C320,128 880,0 1200,64 L1200,120 L0,120 Z',
        };
        return '<div class="cf-shape-divider" aria-hidden="true"' . $this->id_attr($attrs) . ' style="line-height:0;overflow:hidden;"><svg aria-hidden="true" focusable="false" viewBox="0 0 1200 120" preserveAspectRatio="none" style="width:100%;height:60px;display:block;"><path d="' . $path . '" fill="' . $color . '"/></svg></div>';
    }

    private function safe_css_color(string $val, string $fallback): string {
        $v = trim($val);
        return preg_match('/^(#[0-9a-fA-F]{3,8}|(rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\)|[a-zA-Z]{3,20})$/', $v) ? $v : $fallback;
    }

    private function safe_css_size(string $val, string $fallback): string {
        $v = trim($val);
        return preg_match('/^\d+(\.\d+)?(px|rem|em|%|vh|vw)$/', $v) ? $v : $fallback;
    }

    public function render_highlighted_text(array $attrs): string {
        $before = esc_html((string) ($attrs['title'] ?? 'Build'));
        $mark   = esc_html((string) ($attrs['text'] ?? 'faster'));
        $after  = esc_html((string) ($attrs['content'] ?? 'without limits.'));
        $bg     = esc_attr($this->safe_css_color((string) ($attrs['lineColor'] ?? ''), '#bbf7d0'));
        return '<h2 class="cf-highlighted"' . $this->id_attr($attrs) . '>' . $before . ' <mark style="background:' . $bg . ';padding:0 6px;border-radius:4px;">' . $mark . '</mark> ' . $after . '</h2>';
    }

    public function render_icon_list(array $attrs): string {
        $lines = array_filter(array_map('trim', explode("\n", (string) ($attrs['content'] ?? "Fast native blocks\nZero SaaS lock-in\nFull design control"))));
        $lis   = implode('', array_map(static fn($l) => '<li>' . esc_html($l) . '</li>', $lines));
        return '<ul class="cf-icon-list"' . $this->id_attr($attrs) . '>' . $lis . '</ul>';
    }

    public function render_drop_cap(array $attrs): string {
        return '<p class="cf-drop-cap"' . $this->id_attr($attrs) . '>' . wp_kses_post((string) ($attrs['content'] ?? 'Design systems start with clear typography and disciplined spacing.')) . '</p>';
    }

    public function render_breadcrumbs(array $attrs): string {
        $home = '<span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem"><a itemprop="item" href="' . esc_url(home_url('/')) . '"><span itemprop="name">' . esc_html__('Home', 'cheemaforge') . '</span></a><meta itemprop="position" content="1" /></span>';
        $cur  = is_front_page() ? '' : ' <span aria-hidden="true">/</span> <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem"><span itemprop="name" aria-current="page">' . esc_html(get_the_title() ?: wp_get_document_title()) . '</span><meta itemprop="position" content="2" /></span>';
        return '<nav class="cf-breadcrumbs" aria-label="' . esc_attr__('Breadcrumb', 'cheemaforge') . '" itemscope itemtype="https://schema.org/BreadcrumbList"' . $this->id_attr($attrs) . ' style="font-size:13px;">' . $home . $cur . '</nav>';
    }

    public function render_reading_progress(array $attrs): string {
        $this->has_progress = true;
        return '<div class="cf-reading-bar"' . $this->id_attr($attrs) . '></div>';
    }

    public function render_flip_box(array $attrs): string {
        $f = wp_kses_post((string) ($attrs['title'] ?? 'Front Side'));
        $b = wp_kses_post((string) ($attrs['content'] ?? 'Back Side Details'));
        return '<div class="cf-flip-box"' . $this->id_attr($attrs) . '><div class="cf-flip-inner"><div class="cf-flip-face cf-flip-front"><h3 style="margin:0;">' . $f . '</h3></div><div class="cf-flip-face cf-flip-back"><p style="margin:0;">' . $b . '</p></div></div></div>';
    }

    public function render_modal(array $attrs): string {
        $this->has_modal = true;
        $mid = 'cf-modal-' . substr(md5(wp_json_encode($attrs) ?: ''), 0, 8);
        $btn = esc_html((string) ($attrs['text'] ?? 'Open Popup'));
        $ttl = esc_html((string) ($attrs['title'] ?? 'Modal Title'));
        $txt = wp_kses_post((string) ($attrs['content'] ?? 'Popup content goes here.'));
        return '<div' . $this->id_attr($attrs) . '><button type="button" class="cf-button" data-cf-modal-open="' . $mid . '" style="padding:10px 20px;background:var(--cf-primary,#16a34a);color:#fff;border:0;">' . $btn . '</button>' .
            '<div id="' . $mid . '" class="cf-modal-backdrop" role="dialog" aria-modal="true"><div class="cf-modal-box"><button type="button" data-cf-modal-close aria-label="' . esc_attr__('Close dialog', 'cheemaforge') . '" style="position:absolute;top:12px;right:14px;background:none;border:0;font-size:20px;cursor:pointer;">×</button><h3 style="margin:0 0 10px;">' . $ttl . '</h3><div>' . $txt . '</div></div></div></div>';
    }

    public function render_copy_clipboard(array $attrs): string {
        $this->has_clipboard = true;
        $val = esc_attr((string) ($attrs['content'] ?? 'SAVE20'));
        $btn = esc_html((string) ($attrs['text'] ?? 'Copy Code'));
        return '<div' . $this->id_attr($attrs) . ' style="display:inline-flex;align-items:center;gap:8px;"><code>' . esc_html($val) . '</code><button type="button" class="cf-button" data-cf-copy="' . $val . '" style="padding:6px 12px;background:#0f172a;color:#fff;border:0;">' . $btn . '</button></div>';
    }

    public function render_scroll_top(array $attrs): string {
        $lbl = esc_html((string) ($attrs['text'] ?? '↑ Top'));
        return '<button type="button" class="cf-scroll-top"' . $this->id_attr($attrs) . ' onclick="window.scrollTo({top:0,behavior:\'smooth\'})">' . $lbl . '</button>';
    }

    public function render_toc(array $attrs): string {
        $this->has_toc = true;
        $ttl = esc_html((string) ($attrs['title'] ?? 'Table of Contents'));
        return '<nav class="cf-toc"' . $this->id_attr($attrs) . ' style="padding:16px;border:1px solid #e2e8f0;border-radius:8px;"><strong>' . $ttl . '</strong><ul class="cf-toc-list" style="margin:8px 0 0;padding-left:18px;"></ul></nav>';
    }

    public function render_post_content(array $attrs): string {
        return '<div class="cf-post-content"' . $this->id_attr($attrs) . '>' . wpautop(do_blocks(get_the_content())) . '</div>';
    }

    public function render_featured_image(array $attrs): string {
        $post_id = get_queried_object_id() ?: (int) get_the_ID();
        $size    = sanitize_key((string) ($attrs['size'] ?? 'large')) ?: 'large';
        $fit_raw = (string) ($attrs['objectFit'] ?? 'cover');
        $fit     = in_array($fit_raw, ['cover', 'contain', 'fill'], true) ? $fit_raw : 'cover';
        $ratio   = trim((string) ($attrs['aspectRatio'] ?? ''));
        $styles  = ['width:100%', 'display:block', 'object-fit:' . $fit];
        if ($ratio !== '' && preg_match('/^(auto|\d+(\.\d+)?(\s*\/\s*\d+(\.\d+)?)?)$/', $ratio)) {
            $styles[] = 'aspect-ratio:' . $ratio;
        }
        $style_str = implode(';', $styles) . ';';

        $img = $post_id ? get_the_post_thumbnail($post_id, $size, ['style' => $style_str, 'loading' => 'lazy']) : '';
        if ($img === '') {
            $fallback = esc_url((string) ($attrs['fallbackUrl'] ?? ''));
            if ($fallback === '') {
                return '';
            }
            $img = '<img src="' . $fallback . '" alt="" style="' . esc_attr($style_str) . '" loading="lazy" />';
        }

        if (!empty($attrs['linkToPost']) && $post_id) {
            $url = get_permalink($post_id);
            if ($url) {
                $img = '<a href="' . esc_url($url) . '">' . $img . '</a>';
            }
        }

        return '<div class="cf-featured-image"' . $this->id_attr($attrs) . '>' . $img . '</div>';
    }

    public function render_post_excerpt(array $attrs): string {
        return '<p class="cf-post-excerpt"' . $this->id_attr($attrs) . '>' . wp_kses_post(get_the_excerpt()) . '</p>';
    }

    public function render_post_meta(array $attrs): string {
        $meta = sprintf('%s · %s', esc_html(get_the_date()), esc_html(get_the_author()));
        return '<div class="cf-post-meta"' . $this->id_attr($attrs) . ' style="font-size:13px;opacity:.75;">' . $meta . '</div>';
    }

    public function render_search_form(array $attrs): string {
        return '<div class="cf-search-form"' . $this->id_attr($attrs) . '>' . get_search_form(false) . '</div>';
    }

    public function render_archive_title(array $attrs): string {
        return '<h1 class="cf-archive-title"' . $this->id_attr($attrs) . '>' . wp_kses_post(get_the_archive_title()) . '</h1>';
    }

    public function render_site_tagline(array $attrs): string {
        return '<p class="cf-site-tagline"' . $this->id_attr($attrs) . '>' . esc_html(get_bloginfo('description')) . '</p>';
    }

    public function render_login_form(array $attrs): string {
        if (is_user_logged_in()) {
            return '<div class="cf-login-form"' . $this->id_attr($attrs) . '>' . esc_html__('You are logged in.', 'cheemaforge') . ' <a href="' . esc_url(wp_logout_url(home_url('/'))) . '">Log out</a></div>';
        }
        return '<div class="cf-login-form"' . $this->id_attr($attrs) . '>' . wp_login_form(['echo' => false]) . '</div>';
    }

    public function render_whatsapp_btn(array $attrs): string {
        $phone = preg_replace('/[^0-9]/', '', (string) ($attrs['title'] ?? '919999999999'));
        $msg   = rawurlencode((string) ($attrs['content'] ?? 'Hello!'));
        $txt   = esc_html((string) ($attrs['text'] ?? 'Chat on WhatsApp'));
        return '<a class="cf-button"' . $this->id_attr($attrs) . ' href="https://wa.me/' . esc_attr($phone) . '?text=' . $msg . '" target="_blank" rel="noopener noreferrer" style="padding:12px 22px;background:#25D366;color:#fff;font-weight:600;">' . $txt . '</a>';
    }

    public function render_phone_btn(array $attrs): string {
        $phone = preg_replace('/[^0-9+\-]/', '', (string) ($attrs['title'] ?? '+15551234567'));
        $txt   = esc_html((string) ($attrs['text'] ?? 'Call Us Now'));
        return '<a class="cf-button"' . $this->id_attr($attrs) . ' href="tel:' . esc_attr($phone) . '" style="padding:12px 22px;background:#0f172a;color:#fff;font-weight:600;">' . $txt . '</a>';
    }

    public function render_business_hours(array $attrs): string {
        $lines = array_filter(array_map('trim', explode("\n", (string) ($attrs['content'] ?? "Mon–Fri|9:00 AM – 6:00 PM\nSaturday|10:00 AM – 4:00 PM\nSunday|Closed"))));
        $rows  = '';
        foreach ($lines as $l) {
            [$d, $h] = array_pad(explode('|', $l, 2), 2, '');
            $rows .= '<div class="cf-hours-row"><strong>' . esc_html(trim($d)) . '</strong><span>' . esc_html(trim($h)) . '</span></div>';
        }
        return '<div class="cf-hours"' . $this->id_attr($attrs) . '>' . $rows . '</div>';
    }

    public function render_coupon(array $attrs): string {
        $this->has_clipboard = true;
        $code = esc_attr((string) ($attrs['title'] ?? 'WELCOME20'));
        $desc = esc_html((string) ($attrs['content'] ?? '20% off your first order'));
        return '<div class="cf-coupon"' . $this->id_attr($attrs) . '><div><strong>' . esc_html($code) . '</strong><div style="font-size:12px;opacity:.8;">' . $desc . '</div></div><button type="button" class="cf-button" data-cf-copy="' . $code . '" style="padding:6px 12px;background:#16a34a;color:#fff;border:0;">Copy</button></div>';
    }


public function render_lottie(array $attrs): string {
        $url = esc_url((string) ($attrs['url'] ?? ''));
        if ($url === '') {
            return '';
        }
        $this->has_widgets_js = true;
        $h    = $this->safe_css_size((string) ($attrs['height'] ?? ''), '260px');
        $loop = !empty($attrs['loop']) ? '1' : '0';
        $auto = !empty($attrs['autoplay']) ? '1' : '0';
        return sprintf(
            '<div class="cf-lottie"%s data-cf-lottie="%s" data-loop="%s" data-autoplay="%s" style="height:%s;"></div>',
            $this->id_attr($attrs),
            $url,
            $loop,
            $auto,
            esc_attr($h)
        );
    }

    public function render_hotspot(array $attrs): string {
        $img   = esc_url((string) ($attrs['url'] ?? 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MDAiIGhlaWdodD0iNDUwIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjZTJlOGYwIi8+PC9zdmc+'));
        $spots = (!empty($attrs['spots']) && is_array($attrs['spots'])) ? $attrs['spots'] : [
            ['x' => 35, 'y' => 45, 'title' => 'Feature Point', 'content' => 'Click or hover to inspect details.'],
        ];
        $pins = '';
        foreach ($spots as $s) {
            if (!is_array($s)) continue;
            $x   = max(0, min(100, (float) ($s['x'] ?? 50)));
            $y   = max(0, min(100, (float) ($s['y'] ?? 50)));
            $ttl = esc_html((string) ($s['title'] ?? 'Point'));
            $txt = wp_kses_post((string) ($s['content'] ?? ''));
            $pins .= '<div class="cf-hotspot-pin" style="left:' . $x . '%;top:' . $y . '%;"><button type="button" class="cf-hotspot-dot" aria-label="' . $ttl . '">+</button><div class="cf-hotspot-tip"><strong>' . $ttl . '</strong><div style="margin-top:4px;opacity:.85;">' . $txt . '</div></div></div>';
        }
        return '<div class="cf-hotspot-wrap"' . $this->id_attr($attrs) . '><img src="' . $img . '" alt="" loading="lazy" />' . $pins . '</div>';
    }

    public function render_qr_code(array $attrs): string {
        $val = (string) ($attrs['content'] ?? home_url('/'));
        if ($val === '') {
            return '';
        }
        $this->has_widgets_js = true;
        $size = max(80, min(512, (int) ($attrs['size'] ?? 180)));
        $fg   = preg_replace('/[^#a-zA-Z0-9]/', '', (string) ($attrs['fgColor'] ?? '#0f172a')) ?: '#0f172a';
        $bg   = preg_replace('/[^#a-zA-Z0-9]/', '', (string) ($attrs['bgColor'] ?? '#ffffff')) ?: '#ffffff';
        return sprintf(
            '<div class="cf-qr"%s data-cf-qr="%s" data-size="%d" data-fg="%s" data-bg="%s" aria-label="%s" style="display:inline-block;"></div>',
            $this->id_attr($attrs),
            esc_attr($val),
            $size,
            esc_attr($fg),
            esc_attr($bg),
            esc_attr__('QR Code', 'cheemaforge')
        );
    }

    public function render_mega_menu(array $attrs): string {
        $this->has_mega = true;
        $label   = esc_html((string) ($attrs['text'] ?? 'Solutions ▾'));
        $columns = (!empty($attrs['columns']) && is_array($attrs['columns'])) ? $attrs['columns'] : [
            ['heading' => 'Products', 'links' => "Page Builder|#\nHeader Builder|#"],
            ['heading' => 'Resources', 'links' => "Docs|#\nTemplates|#"],
        ];
        $cols = max(1, min(4, count($columns)));
        $body = '';
        foreach ($columns as $col) {
            if (!is_array($col)) continue;
            $hd    = esc_html((string) ($col['heading'] ?? 'Menu'));
            $lines = array_filter(array_map('trim', explode("\n", (string) ($col['links'] ?? ''))));
            $links = '';
            foreach ($lines as $line) {
                [$t, $u] = array_pad(explode('|', $line, 2), 2, '#');
                $links .= '<a href="' . esc_url(trim($u)) . '">' . esc_html(trim($t)) . '</a>';
            }
            $body .= '<div class="cf-mega-col"><h4>' . $hd . '</h4>' . $links . '</div>';
        }
        return '<div class="cf-mega-menu"' . $this->id_attr($attrs) . '><button type="button" class="cf-mega-trigger" aria-expanded="false">' . $label . '</button><div class="cf-mega-panel" style="grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));">' . $body . '</div></div>';
    }


public function render_stamp_badge(array $attrs): string {
        $text = esc_html((string) ($attrs['content'] ?? 'NEW COLLECTION • NEW COLLECTION • '));
        $icon = esc_html((string) ($attrs['text'] ?? '+'));
        $size = max(64, min(180, (int) ($attrs['size'] ?? 88)));
        $bg   = esc_attr($this->safe_css_color((string) ($attrs['bgColor'] ?? ''), '#ffffff'));
        $fg   = esc_attr($this->safe_css_color((string) ($attrs['fgColor'] ?? ''), '#0f172a'));
        $spin = !empty($attrs['spin']) ? ' is-spin' : '';
        $pid  = 'cf-tp-' . substr(md5($text . $size), 0, 6);
        return '<div class="cf-stamp' . $spin . '"' . $this->id_attr($attrs) . ' style="width:' . $size . 'px;height:' . $size . 'px;background:' . $bg . ';color:' . $fg . ';box-shadow:0 6px 20px rgba(0,0,0,.15);">' .
            '<svg viewBox="0 0 100 100" width="' . $size . '" height="' . $size . '"><defs><path id="' . $pid . '" d="M 50,50 m -36,0 a 36,36 0 1,1 72,0 a 36,36 0 1,1 -72,0"/></defs>' .
            '<text font-size="9.5" font-weight="700" letter-spacing="1.8" fill="currentColor"><textPath href="#' . $pid . '">' . $text . '</textPath></text></svg>' .
            '<span style="position:absolute;font-size:18px;font-weight:700;">' . $icon . '</span></div>';
    }

    public function render_overlay_card(array $attrs): string {
        $img   = esc_url((string) ($attrs['url'] ?? 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MDAiIGhlaWdodD0iNDUwIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjMGYxNzJhIi8+PC9zdmc+'));
        $title = wp_kses_post((string) ($attrs['title'] ?? 'SPRING'));
        $sub   = wp_kses_post((string) ($attrs['content'] ?? ''));
        $price = esc_html((string) ($attrs['price'] ?? ''));
        $btn   = esc_html((string) ($attrs['text'] ?? ''));
        $link  = esc_url((string) ($attrs['link'] ?? '#'));
        $h     = $this->safe_css_size((string) ($attrs['height'] ?? ''), '360px');
        $cta   = $btn !== '' ? '<a class="cf-arrow-btn" href="' . $link . '"><span class="cf-arrow-pill" style="background:#fff;color:#0f172a;">' . $btn . '</span><span class="cf-arrow-circle" style="background:#0f172a;color:#fff;">→</span></a>' : '';
        return '<div class="cf-overlay-card"' . $this->id_attr($attrs) . ' style="min-height:' . esc_attr($h) . ';position:relative;overflow:hidden;">' .
            '<img src="' . $img . '" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;" loading="lazy" />' .
            '<div class="cf-overlay-body" style="position:relative;z-index:1;"><div>' .
            ($sub !== '' ? '<div style="font-size:13px;opacity:.9;margin-bottom:4px;">' . $sub . '</div>' : '') .
            '<h3 style="margin:0;font-size:28px;font-weight:800;letter-spacing:-.02em;color:#fff;">' . $title . '</h3>' .
            ($price !== '' ? '<div style="font-size:18px;font-weight:700;margin-top:4px;">' . $price . '</div>' : '') .
            '</div>' . $cta . '</div></div>';
    }

    public function render_arrow_button(array $attrs): string {
        $txt  = esc_html((string) ($attrs['text'] ?? 'Discover More'));
        $url  = esc_url((string) ($attrs['url'] ?? '#'));
        $bg   = esc_attr($this->safe_css_color((string) ($attrs['btnBg'] ?? ''), '#ffffff'));
        $col  = esc_attr($this->safe_css_color((string) ($attrs['btnColor'] ?? ''), '#0f172a'));
        $cbg  = esc_attr($this->safe_css_color((string) ($attrs['circleBg'] ?? ''), '#0f172a'));
        $ccol = esc_attr($this->safe_css_color((string) ($attrs['circleColor'] ?? ''), '#ffffff'));
        return '<a class="cf-arrow-btn"' . $this->id_attr($attrs) . ' href="' . $url . '">' .
            '<span class="cf-arrow-pill" style="background:' . $bg . ';color:' . $col . ';">' . $txt . '</span>' .
            '<span class="cf-arrow-circle" style="background:' . $cbg . ';color:' . $ccol . ';">→</span></a>';
    }

    public function render_filter_pills(array $attrs): string {
        $lines = array_filter(array_map('trim', explode("\n", (string) ($attrs['content'] ?? "All Collections|#\nAccessories|#\nOuterwear|#\nTops|#"))));
        $pills = '';
        foreach (array_values($lines) as $i => $line) {
            [$label, $url] = array_pad(explode('|', $line, 2), 2, '#');
            $cls = $i === 0 ? 'cf-filter-pill is-active' : 'cf-filter-pill';
            $pills .= '<a class="' . $cls . '" href="' . esc_url(trim($url)) . '">' . esc_html(trim($label)) . '</a>';
        }
        return '<div class="cf-filter-pills"' . $this->id_attr($attrs) . '>' . $pills . '</div>';
    }

    public function render_header_icons(array $attrs): string {
        $search  = esc_url(home_url('/?s='));
        $account = esc_url(function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : wp_login_url());
        $cart    = esc_url(function_exists('wc_get_cart_url') ? wc_get_cart_url() : '#');
        $count   = (function_exists('WC') && WC()->cart) ? (int) WC()->cart->get_cart_contents_count() : 0;
        return '<div class="cf-header-icons"' . $this->id_attr($attrs) . '>' .
            '<a href="' . $search . '" aria-label="Search"><svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg></a>' .
            '<a href="' . $account . '" aria-label="Account"><svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></a>' .
            '<a href="' . $cart . '" aria-label="Cart"><svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg><span class="cf-wc-mini-cart-inner">' . $count . '</span></a></div>';
    }


public function render_global_widget(array $attrs): string {
        static $stack = [];
        $gid = absint($attrs['globalId'] ?? 0);
        if (!$gid || in_array($gid, $stack, true)) {
            return '';
        }
        $post = get_post($gid);
        if (!$post || $post->post_type !== 'cheemaforge_template' || $post->post_status !== 'publish') {
            return '';
        }
        $stack[] = $gid;
        $html    = '<div class="cf-global-widget"' . $this->id_attr($attrs) . '>' . do_blocks($post->post_content) . '</div>';
        array_pop($stack);
        return $html;
    }
}