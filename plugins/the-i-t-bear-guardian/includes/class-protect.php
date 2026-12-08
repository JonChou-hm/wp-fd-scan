<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Protect Contact for the WordPress.org zip.
 * Free path only: reveal, Match + free templates, Soft catch.
 * Premium look / Alt / Hard are described in copy with Upgrade link — not shipped as locked UI.
 */
class TIB_Org_Protect
{
    const OPTION_KEY = 'protect';
    const UPGRADE = 'https://www.theitbear.nz/plugins-and-software/bear-guardian/?guardian=premium';

    public static function hooks()
    {
        add_action('admin_menu', array(__CLASS__, 'menu'), 20);
        add_action('admin_post_tib_itbear_protect', array(__CLASS__, 'save'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'admin_assets'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'front_assets'));
        add_action('rest_api_init', array(__CLASS__, 'rest'));
        add_shortcode('tib_show', array(__CLASS__, 'shortcode'));
    }

    public static function defaults()
    {
        return array(
            'email' => '',
            'phone' => '',
            'whatsapp' => '',
            'email_show' => 'both',
            'phone_show' => 'both',
            'whatsapp_show' => 'both',
            'email_label' => 'Reveal email',
            'phone_label' => 'Reveal phone',
            'whatsapp_label' => 'Reveal WhatsApp',
            'template' => 'match',
            'catch_on' => 1,
            'catch_honeypot' => 1,
            'catch_too_fast' => 1,
            'catch_spray' => 1,
            'catch_repeat' => 1,
            'catch_fast_ms' => 400,
            'catch_spray_s' => 8,
            'catch_repeat_n' => 4,
            'catch_repeat_m' => 10,
            'soft_stops' => 0,
        );
    }

    public static function free_templates()
    {
        return array(
            'match' => 'Match page',
            'underline' => 'Text link',
            'outline' => 'Outline button',
            'solid' => 'Solid button',
        );
    }

    public static function get()
    {
        $data = TIB_Org_Store::all();
        $row = isset($data[self::OPTION_KEY]) && is_array($data[self::OPTION_KEY]) ? $data[self::OPTION_KEY] : array();
        return array_merge(self::defaults(), $row);
    }

    public static function save_data(array $row)
    {
        $data = TIB_Org_Store::all();
        $data[self::OPTION_KEY] = $row;
        TIB_Org_Store::save($data);
    }

    public static function menu()
    {
        add_submenu_page(
            TIB_Org_Admin::PAGE,
            'Protect Contact',
            'Protect Contact',
            'manage_options',
            'tib-itbear-protect',
            array(__CLASS__, 'screen')
        );
    }

    public static function admin_assets($hook)
    {
        if (strpos((string) $hook, 'tib-itbear-protect') === false) {
            return;
        }
        $dir = TIB_ORG_DIR . 'assets/';
        $url = trailingslashit(plugins_url('assets', TIB_ORG_FILE));
        $ver_front = TIB_ORG_VERSION . '.' . (string) @filemtime($dir . 'protect-front.css');
        $ver_admin = TIB_ORG_VERSION . '.' . (string) @filemtime($dir . 'protect-admin.css');
        $ver_js = TIB_ORG_VERSION . '.' . (string) @filemtime($dir . 'protect-admin.js');
        wp_enqueue_style('tib-org-protect-front', $url . 'protect-front.css', array(), $ver_front);
        wp_enqueue_style('tib-org-protect-admin', $url . 'protect-admin.css', array('tib-org-protect-front'), $ver_admin);
        wp_enqueue_script('tib-org-protect-admin', $url . 'protect-admin.js', array(), $ver_js, true);
    }

    public static function front_assets()
    {
        $p = self::get();
        if ($p['email'] === '' && $p['phone'] === '' && $p['whatsapp'] === '') {
            return;
        }
        $dir = TIB_ORG_DIR . 'assets/';
        $url = trailingslashit(plugins_url('assets', TIB_ORG_FILE));
        $ver_css = TIB_ORG_VERSION . '.' . (string) @filemtime($dir . 'protect-front.css');
        $ver_js = TIB_ORG_VERSION . '.' . (string) @filemtime($dir . 'protect-front.js');
        wp_enqueue_style('tib-org-protect', $url . 'protect-front.css', array(), $ver_css);
        wp_enqueue_script('tib-org-protect', $url . 'protect-front.js', array(), $ver_js, true);
        wp_localize_script('tib-org-protect', 'tibProtect', array(
            'rest' => esc_url_raw(rest_url('tib-itbear/v1/protect/reveal')),
            'nonce' => wp_create_nonce('wp_rest'),
        ));
    }

    public static function rest()
    {
        register_rest_route('tib-itbear/v1', '/protect/reveal', array(
            'methods' => 'POST',
            'permission_callback' => '__return_true',
            'callback' => array(__CLASS__, 'reveal'),
        ));
    }

    public static function reveal(WP_REST_Request $request)
    {
        $type = sanitize_key((string) $request->get_param('type'));
        $elapsed = max(0, (int) $request->get_param('elapsed_ms'));
        $honeypot = !empty($request->get_param('honeypot'));
        $ip = TIB_Org_Gate::client_ip();
        if ($ip === '') {
            $ip = isset($_SERVER['REMOTE_ADDR']) ? TIB_Org_Store::normalise((string) $_SERVER['REMOTE_ADDR']) : '';
        }

        if (self::soft_stopped($ip)) {
            return new WP_REST_Response(array('ok' => false, 'reason' => 'cool'), 429);
        }
        if (is_user_logged_in()) {
            return self::payload_for($type);
        }

        $p = self::get();
        if (empty($p['catch_on'])) {
            return self::payload_for($type);
        }

        $trip = '';
        if ($honeypot || $type === 'trap') {
            if (!empty($p['catch_honeypot'])) {
                $trip = 'honeypot';
            }
        } elseif (!empty($p['catch_too_fast']) && $elapsed > 0 && $elapsed < (int) $p['catch_fast_ms']) {
            $trip = 'too_fast';
        } elseif (in_array($type, array('email', 'phone', 'whatsapp'), true)) {
            if (!empty($p['catch_spray']) && self::spray_hit($ip, $type, (int) $p['catch_spray_s'])) {
                $trip = 'spray';
            } elseif (!empty($p['catch_repeat']) && self::repeat_hit($ip, $type, (int) $p['catch_repeat_n'], (int) $p['catch_repeat_m'])) {
                $trip = 'repeat';
            }
        } else {
            return new WP_REST_Response(array('ok' => false, 'reason' => 'type'), 400);
        }

        if ($trip !== '') {
            self::apply_trip($ip);
            return new WP_REST_Response(array('ok' => false, 'reason' => 'caught', 'signal' => $trip), 403);
        }

        if (in_array($type, array('email', 'phone', 'whatsapp'), true)) {
            self::note_reveal($ip, $type, (int) $p['catch_spray_s'], (int) $p['catch_repeat_m']);
        }

        return self::payload_for($type);
    }

    private static function payload_for($type)
    {
        $p = self::get();
        if ($type === 'email' && $p['email'] !== '') {
            return array('ok' => true, 'href' => 'mailto:' . $p['email'], 'label' => $p['email']);
        }
        if ($type === 'phone' && $p['phone'] !== '') {
            $tel = preg_replace('/[^\d+]/', '', $p['phone']);
            return array('ok' => true, 'href' => 'tel:' . $tel, 'label' => $p['phone']);
        }
        if ($type === 'whatsapp' && $p['whatsapp'] !== '') {
            $num = preg_replace('/\D+/', '', $p['whatsapp']);
            return array('ok' => true, 'href' => 'https://wa.me/' . $num, 'label' => $p['whatsapp']);
        }
        return new WP_REST_Response(array('ok' => false, 'reason' => 'empty'), 404);
    }

    private static function soft_key($ip)
    {
        return 'tib_org_prot_soft_' . md5($ip);
    }

    private static function soft_stopped($ip)
    {
        return $ip !== '' && (bool) get_transient(self::soft_key($ip));
    }

    private static function spray_key($ip)
    {
        return 'tib_org_prot_spray_' . md5($ip);
    }

    private static function repeat_key($ip, $type)
    {
        return 'tib_org_prot_rep_' . md5($ip . '|' . $type);
    }

    private static function note_reveal($ip, $type, $spray_s, $repeat_m)
    {
        if ($ip === '') {
            return;
        }
        $spray = get_transient(self::spray_key($ip));
        if (!is_array($spray)) {
            $spray = array();
        }
        $spray[$type] = time();
        set_transient(self::spray_key($ip), $spray, max(1, $spray_s));
        $n = (int) get_transient(self::repeat_key($ip, $type));
        set_transient(self::repeat_key($ip, $type), $n + 1, max(60, $repeat_m * MINUTE_IN_SECONDS));
    }

    private static function spray_hit($ip, $type, $spray_s)
    {
        $spray = get_transient(self::spray_key($ip));
        if (!is_array($spray)) {
            return false;
        }
        $now = time();
        $fresh = array();
        foreach ($spray as $t => $at) {
            if (($now - (int) $at) <= $spray_s) {
                $fresh[$t] = (int) $at;
            }
        }
        if (isset($fresh[$type])) {
            return false;
        }
        return count($fresh) >= 1;
    }

    private static function repeat_hit($ip, $type, $n, $m)
    {
        $count = (int) get_transient(self::repeat_key($ip, $type));
        return $count + 1 >= max(2, $n);
    }

    private static function apply_trip($ip)
    {
        if ($ip === '') {
            return;
        }
        set_transient(self::soft_key($ip), 1, HOUR_IN_SECONDS);
        $p = self::get();
        $p['soft_stops'] = (int) ($p['soft_stops'] ?? 0) + 1;
        self::save_data($p);
    }

    public static function shortcode($atts)
    {
        $atts = shortcode_atts(array('type' => 'email'), $atts, 'tib_show');
        $type = sanitize_key((string) $atts['type']);
        if (!in_array($type, array('email', 'phone', 'whatsapp'), true)) {
            return '';
        }
        $p = self::get();
        if ($p[$type] === '') {
            return '';
        }
        self::front_assets();
        return self::render_control($type, $p, false);
    }

    public static function render_control($type, array $p, $preview)
    {
        $show = (string) ($p[$type . '_show'] ?? 'both');
        $label = (string) ($p[$type . '_label'] ?? 'Reveal');
        $template = (string) ($p['template'] ?? 'match');
        if (!isset(self::free_templates()[$template])) {
            $template = 'match';
        }
        $classes = array('tib-pc', 'tib-pc--' . $template, 'tib-pc--m');
        $classes[] = ($template === 'match') ? 'tib-pc--match' : 'tib-pc--custom';
        $style = '';
        if ($template !== 'match') {
            $style = '--tib-pc-color:#1a1410;--tib-pc-text:' . ($template === 'solid' ? '#ffffff' : '#1a1410') . ';--tib-pc-color-after:#1a1410;color:' . ($template === 'solid' ? '#ffffff' : '#1a1410');
        }
        $symbol = self::symbol_svg($type);
        $inner = '';
        if ($show === 'symbol' || $show === 'both') {
            $inner .= '<span class="tib-pc__icon" aria-hidden="true">' . $symbol . '</span>';
        }
        if ($show === 'text' || $show === 'both') {
            $inner .= '<span class="tib-pc__text">' . esc_html($label) . '</span>';
        }
        if ($inner === '') {
            $inner = '<span class="tib-pc__text">' . esc_html($label) . '</span>';
        }
        $attrs = ' class="' . esc_attr(implode(' ', $classes)) . '"';
        if ($style !== '') {
            $attrs .= ' style="' . esc_attr($style) . '"';
        }
        if ($preview) {
            return '<span' . $attrs . ' data-tib-preview="1">' . $inner . '</span>';
        }
        $html = '<button type="button" data-tib-protect="' . esc_attr($type) . '"' . $attrs . ' aria-expanded="false">' . $inner . '</button>';
        static $trap = false;
        if (!$trap) {
            $trap = true;
            $html .= '<button type="button" class="tib-pc-trap" data-tib-protect="trap" data-tib-honeypot="1" tabindex="-1" aria-hidden="true">.</button>';
        }
        return $html;
    }

    private static function symbol_svg($type)
    {
        if ($type === 'email') {
            return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 7 9-7"/></svg>';
        }
        if ($type === 'whatsapp') {
            return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 3a8 8 0 0 0-6.9 12.1L4 21l6-1.1A8 8 0 1 0 12 3z"/><path d="M9.5 10.5c.5 1.5 1.5 2.5 3 3l1.2-.6 1.3.7"/></svg>';
        }
        return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M6 3h3l2 5-2 1a10 10 0 0 0 5 5l1-2 5 2v3a2 2 0 0 1-2 2A13 13 0 0 1 4 5a2 2 0 0 1 2-2z"/></svg>';
    }

    public static function save()
    {
        if (!current_user_can('manage_options') || !check_admin_referer('tib_itbear_protect')) {
            wp_die('Not allowed.');
        }
        $p = self::get();
        foreach (array('email', 'phone', 'whatsapp') as $key) {
            $raw = isset($_POST[$key]) ? wp_unslash((string) $_POST[$key]) : '';
            $p[$key] = ($key === 'email') ? sanitize_email($raw) : sanitize_text_field($raw);
            $show = isset($_POST[$key . '_show']) ? sanitize_key((string) wp_unslash($_POST[$key . '_show'])) : 'both';
            $p[$key . '_show'] = in_array($show, array('symbol', 'text', 'both'), true) ? $show : 'both';
            $p[$key . '_label'] = sanitize_text_field(isset($_POST[$key . '_label']) ? wp_unslash((string) $_POST[$key . '_label']) : $p[$key . '_label']);
        }
        $template = isset($_POST['template']) ? sanitize_key((string) wp_unslash($_POST['template'])) : 'match';
        $p['template'] = isset(self::free_templates()[$template]) ? $template : 'match';
        $p['catch_on'] = isset($_POST['catch_on']) ? 1 : 0;
        $p['catch_honeypot'] = isset($_POST['catch_honeypot']) ? 1 : 0;
        $p['catch_too_fast'] = isset($_POST['catch_too_fast']) ? 1 : 0;
        $p['catch_spray'] = isset($_POST['catch_spray']) ? 1 : 0;
        $p['catch_repeat'] = isset($_POST['catch_repeat']) ? 1 : 0;
        self::save_data($p);
        wp_safe_redirect(admin_url('admin.php?page=tib-itbear-protect&saved=1'));
        exit;
    }

    public static function screen()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $p = self::get();
        $titles = array('email' => 'Email', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp');
        echo '<div class="wrap tib-g tib-pc-admin">';
        echo '<hr class="wp-header-end">';
        if (isset($_GET['saved'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Saved.</p></div>';
        }
        echo '<div class="tib-pc-hero"><h1>Protect Contact</h1>';
        echo '<p class="tib-pc-hero__lede">People click to reveal your email, phone, or WhatsApp. ';
        echo self::tip(
            'How this stops spam',
            'A bot that only reads the page HTML never sees your real address — it is not in the first paint. A person clicks (or taps) to reveal it. Catch the Bots can also stop grabs that look like a machine (too fast, spraying contacts, honeypot traps). Soft stops more reveals; Premium can block that address from the whole site.'
        );
        echo ' Match page, text link, outline, and solid are included. Soft, pill, chip, fonts, colours, Alt look, and Hard catch are in <a href="' . esc_url(self::UPGRADE) . '" target="_blank" rel="noopener noreferrer">Bear Guardian Premium</a>.</p></div>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="tib-pc-form" id="tib-pc-form">';
        wp_nonce_field('tib_itbear_protect');
        echo '<input type="hidden" name="action" value="tib_itbear_protect">';

        $template = isset(self::free_templates()[$p['template']]) ? $p['template'] : 'match';
        echo '<section class="tib-pc-stage" aria-label="Live preview">';
        echo '<div class="tib-pc-stage__bar"><strong>Live preview</strong><span class="tib-pc-stage__hint">Before and After for each contact.</span></div>';
        echo '<div class="tib-pc-stage__grid" data-tib-stage data-tib-template="' . esc_attr($template) . '">';
        foreach (array('email', 'phone', 'whatsapp') as $type) {
            $show_mode = in_array($p[$type . '_show'], array('symbol', 'text', 'both'), true) ? $p[$type . '_show'] : 'both';
            $has_value = ($p[$type] !== '');
            $preview_one = $p;
            $preview_one[$type . '_show'] = 'both';
            echo '<article class="tib-pc-box" data-type="' . esc_attr($type) . '" data-show="' . esc_attr($show_mode) . '"' . ($has_value ? '' : ' hidden') . '>';
            echo '<header class="tib-pc-box__title">' . esc_html($titles[$type]) . '</header>';
            echo '<div class="tib-pc-box__row"><span class="tib-pc-box__label">Before</span>' . self::render_control($type, $preview_one, true) . '</div>';
            $after_classes = 'tib-pc tib-pc--revealed tib-pc--' . $template . ' tib-pc--m ' . (($template === 'match') ? 'tib-pc--match' : 'tib-pc--custom');
            echo '<div class="tib-pc-box__row"><span class="tib-pc-box__label">After</span>';
            echo '<a class="' . esc_attr($after_classes) . '" data-tib-after="1" href="#">' . esc_html($has_value ? $p[$type] : '') . '</a></div></article>';
        }
        echo '<p class="tib-pc-stage__empty"' . (($p['email'] !== '' || $p['phone'] !== '' || $p['whatsapp'] !== '') ? ' hidden' : '') . '>Add an email, phone, or WhatsApp below to preview.</p>';
        echo '</div>';
        echo '<div class="tib-pc-stage__templates" aria-label="Template designs">';
        echo '<p class="tib-pc-stage__templates-label">Template designs</p><div class="tib-pc-stage__templates-row">';
        foreach (self::free_templates() as $key => $label) {
            if ($key === 'match') {
                continue;
            }
            echo '<span class="tib-pc tib-pc--' . esc_attr($key) . ' tib-pc--m tib-pc-stage__sample">' . esc_html($label) . '</span>';
        }
        echo '</div>';
        echo '<p class="tib-pc-stage__templates-note">Soft, pill, and chip are in Bear Guardian Premium.</p>';
        echo '</div></section>';

        echo '<section class="tib-pc-card"><h2>Contacts</h2><div class="tib-pc-contacts">';
        foreach ($titles as $key => $label) {
            $ready = $p[$key] !== '';
            echo '<div class="tib-pc-contact' . ($ready ? ' is-ready' : '') . '">';
            echo '<div class="tib-pc-contact__head"><strong>' . esc_html($label) . '</strong><span>' . ($ready ? 'Ready' : 'Empty') . '</span></div>';
            echo '<p><label>Value<br><input type="text" class="widefat" name="' . esc_attr($key) . '" value="' . esc_attr($p[$key]) . '"></label></p>';
            echo '<p class="tib-pc-contact__show">Show as ';
            foreach (array('symbol' => 'Symbol', 'text' => 'Text', 'both' => 'Both') as $v => $lab) {
                echo '<label><input type="radio" name="' . esc_attr($key) . '_show" value="' . esc_attr($v) . '"' . checked($p[$key . '_show'], $v, false) . '> ' . esc_html($lab) . '</label>';
            }
            echo '</p>';
            echo '<p><label>Words<br><input type="text" class="widefat" name="' . esc_attr($key) . '_label" value="' . esc_attr($p[$key . '_label']) . '"></label></p>';
            echo '</div>';
        }
        echo '</div></section>';

        echo '<section class="tib-pc-card"><h2>Look</h2>';
        echo '<h3>CTA / button templates</h3><div class="tib-pc-gallery" data-gallery="template">';
        foreach (self::free_templates() as $key => $label) {
            echo '<label class="tib-pc-tile' . ($template === $key ? ' is-selected' : '') . '">';
            echo '<input type="radio" name="template" value="' . esc_attr($key) . '"' . checked($template, $key, false) . '>';
            echo '<span class="tib-pc-tile__preview"><span class="tib-pc tib-pc--' . esc_attr($key) . ' tib-pc--m" style="color:#1a1410">Reveal phone</span></span>';
            echo '<span class="tib-pc-tile__name">' . esc_html($label) . '</span></label>';
        }
        echo '</div>';
        echo '<p class="tib-pc-upgrade">Soft, pill, and chip templates, fonts, colours, Alt look, and Hard catch are in Bear Guardian Premium. <a class="tib-g-pill tib-g-go" href="' . esc_url(self::UPGRADE) . '" target="_blank" rel="noopener noreferrer">Upgrade to Premium</a></p>';
        echo '</section>';

        echo '<section class="tib-pc-card"><h2>Shortcodes for the site</h2>';
        echo '<p>Paste where the plain email or phone used to sit.</p><ul class="tib-pc-codes">';
        foreach (array('email', 'phone', 'whatsapp') as $type) {
            $code = '[tib_show type="' . $type . '"]';
            echo '<li><code>' . esc_html($code) . '</code> <button type="button" class="button tib-pc-copy" data-copy="' . esc_attr($code) . '">Copy</button></li>';
        }
        echo '</ul></section>';

        $catch_on = !empty($p['catch_on']);
        echo '<section class="tib-pc-card tib-pc-catch">';
        echo '<div class="tib-pc-catch__head">';
        echo '<h2 class="tib-pc-catch__title">Catch the Bots ' . self::tip(
            'Catch the Bots',
            'Turns on the machine checks below. When Off, people can still reveal contacts, but none of these traps run.'
        ) . '</h2>';
        echo '<label class="tib-pc-switch"><input type="checkbox" name="catch_on" id="tib-pc-catch-on" value="1"' . checked($catch_on, true, false) . '>';
        echo '<span class="tib-pc-switch__ui" aria-hidden="true"></span><span class="tib-pc-switch__text" data-on="On" data-off="Off">' . ($catch_on ? 'On' : 'Off') . '</span></label>';
        echo '</div>';
        echo '<p class="tib-pc-catch__lede">If something grabs contacts like a machine, stop more reveals. Soft catch is included. Site-wide Hard block is Premium.</p>';
        echo '<div class="tib-pc-catch__grid' . ($catch_on ? '' : ' is-off') . '" data-catch-grid>';

        echo '<div class="tib-pc-catch__cell">';
        echo '<div class="tib-pc-catch__cell-top"><strong>Honeypot ' . self::tip('Honeypot', 'A hidden control people never see. If something clicks it, treat that as a bot and stop further reveals.') . '</strong>';
        echo '<label class="tib-pc-switch tib-pc-switch--sm"><input type="checkbox" name="catch_honeypot" value="1"' . checked(!empty($p['catch_honeypot']), true, false) . '><span class="tib-pc-switch__ui"></span></label></div></div>';

        echo '<div class="tib-pc-catch__cell">';
        echo '<div class="tib-pc-catch__cell-top"><strong>Too fast ' . self::tip('Too fast', 'If the reveal happens sooner than a person could reasonably click after the page loads, stop further reveals.') . '</strong>';
        echo '<label class="tib-pc-switch tib-pc-switch--sm"><input type="checkbox" name="catch_too_fast" value="1"' . checked(!empty($p['catch_too_fast']), true, false) . '><span class="tib-pc-switch__ui"></span></label></div>';
        echo '<p class="tib-pc-catch__hint">Under ' . (int) $p['catch_fast_ms'] . ' ms</p></div>';

        echo '<div class="tib-pc-catch__cell">';
        echo '<div class="tib-pc-catch__cell-top"><strong>Spray ' . self::tip('Spray', 'If the same visitor grabs more than one contact type in a short window (email then phone, etc.), stop further reveals.') . '</strong>';
        echo '<label class="tib-pc-switch tib-pc-switch--sm"><input type="checkbox" name="catch_spray" value="1"' . checked(!empty($p['catch_spray']), true, false) . '><span class="tib-pc-switch__ui"></span></label></div>';
        echo '<p class="tib-pc-catch__hint">Within ' . (int) $p['catch_spray_s'] . ' s</p></div>';

        echo '<div class="tib-pc-catch__cell">';
        echo '<div class="tib-pc-catch__cell-top"><strong>Repeat ' . self::tip('Repeat', 'If the same contact is revealed too many times from one address in a set window, stop further reveals.') . '</strong>';
        echo '<label class="tib-pc-switch tib-pc-switch--sm"><input type="checkbox" name="catch_repeat" value="1"' . checked(!empty($p['catch_repeat']), true, false) . '><span class="tib-pc-switch__ui"></span></label></div>';
        echo '<p class="tib-pc-catch__hint">' . (int) $p['catch_repeat_n'] . ' × / ' . (int) $p['catch_repeat_m'] . ' min</p></div>';

        echo '<div class="tib-pc-catch__cell tib-pc-catch__cell--wide"><p class="tib-pc-upgrade">Free stops further contact reveals. Premium can add the address to Blocked addresses. <a class="tib-g-pill tib-g-go" href="' . esc_url(self::UPGRADE) . '" target="_blank" rel="noopener noreferrer">Upgrade to Premium</a></p></div>';
        echo '</div>';
        if ((int) $p['soft_stops'] > 0) {
            echo '<p class="description">Reveals stopped for ' . (int) $p['soft_stops'] . ' catch' . ((int) $p['soft_stops'] === 1 ? '' : 'es') . ' so far.</p>';
        }
        echo '</section>';

        echo '<p class="tib-pc-save-row"><button type="submit" class="button button-primary">Save</button></p>';
        echo '</form></div>';
    }

    private static function tip($label, $text)
    {
        return '<span class="tib-pc-tip" tabindex="0" role="button" aria-label="' . esc_attr($label) . '">'
            . '<span class="tib-pc-tip__i" aria-hidden="true">i</span>'
            . '<span class="tib-pc-tip__bubble" role="tooltip">' . esc_html($text) . '</span>'
            . '</span>';
    }
}
