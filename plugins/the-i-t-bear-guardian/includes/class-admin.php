<?php

if (!defined('ABSPATH')) {
    exit;
}

class TIB_Org_Admin
{
    const PAGE = 'tib-itbear-guardian';
    const PREMIUM = 'tib-itbear-guardian-premium';
    const UPGRADE = 'https://www.theitbear.nz/plugins-and-software/bear-guardian/?guardian=premium';

    public static function hooks()
    {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_post_tib_itbear_toggle', array(__CLASS__, 'toggle'));
        add_action('admin_post_tib_itbear_country', array(__CLASS__, 'save_country'));
        add_action('admin_post_tib_itbear_mail', array(__CLASS__, 'save_mail'));
        add_action('admin_post_tib_itbear_bot', array(__CLASS__, 'save_bot'));
        add_action('admin_post_tib_itbear_release', array(__CLASS__, 'release'));
        add_action('admin_post_tib_itbear_csv', array(__CLASS__, 'csv'));
    }

    public static function menu()
    {
        add_menu_page(
            'The I.T. Bear Guardian',
            'The I.T. Bear Guardian',
            'manage_options',
            self::PAGE,
            array(__CLASS__, 'screen'),
            'dashicons-shield',
            58
        );
        add_submenu_page(
            self::PAGE,
            'The I.T. Bear Guardian',
            'The I.T. Bear Guardian',
            'manage_options',
            self::PAGE,
            array(__CLASS__, 'screen')
        );
        add_submenu_page(
            self::PAGE,
            'Go Premium',
            'Go Premium',
            'manage_options',
            self::PREMIUM,
            array(__CLASS__, 'premium_screen')
        );
    }

    public static function screen()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $data = TIB_Org_Store::all();
        echo '<div class="wrap tib-g">';
        echo '<hr class="wp-header-end">';
        self::notices();
        self::hero('The I.T. Bear Guardian', self::PAGE);
        echo '<section class="tib-g-card"><div class="tib-g-card-body">';
        echo '<h2>Mode</h2>';
        echo '<p><span class="tib-g-mode' . (TIB_Org_Store::enabled() ? ' is-selected' : '') . '">Safety Lite</span></p>';
        echo '<p>The I.T. Bear Guardian uses Safety Lite on this copy. It warns, then blocks, at 12 different pages in 3 minutes.</p>';
        echo '</div></section>';
        self::mail_card($data);
        self::country_card();
        self::bots_card($data);
        echo '<section class="tib-g-card"><div class="tib-g-card-body">';
        self::blocked_table($data);
        self::audit_log($data);
        echo '</div></section>';
        self::pages_script();
        self::list_script();
        self::credit();
        echo '</div>';
    }

    public static function premium_screen()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $cards = array(
            array('Police State, FBI, and Custom.', 'Stricter counts than Safety Lite, including two very fast gaps in a row on FBI and Custom.', 'gauge'),
            array('Whitelisted addresses.', 'The office and a signed-in login are not blocked.', 'pass'),
            array('One group of pages.', 'That group can use a stricter rule than the rest of the site.', 'pages'),
            array('Chosen countries.', 'Block visits from the countries you pick. Google and Bing still stay allowed.', 'globe'),
            array('Named AI crawlers.', 'Refuse GPTBot, ChatGPT-User, ClaudeBot, Google-Extended, PerplexityBot, Bytespider, CCBot, and Amazonbot when the address reverses to that company.', 'robot'),
            array('A block that can end itself.', 'Set a time, and that block lifts when the time is up.', 'clock'),
            array('Protect Contact styles.', 'Soft, pill, and chip looks, fonts, colours, Alt look, and Hard catch that also blocks from the site.', 'pass'),
        );
        echo '<div class="wrap tib-g">';
        echo '<hr class="wp-header-end">';
        self::notices();
        self::hero('Go Premium', self::PREMIUM);
        echo '<h2 class="tib-g-premium-title">What Premium adds</h2>';
        echo '<div class="tib-g-premium-grid">';
        foreach ($cards as $card) {
            echo '<article class="tib-g-premium-card">';
            self::premium_icon($card[2]);
            echo '<p><strong>' . esc_html($card[0]) . '</strong> ' . esc_html($card[1]) . '</p>';
            echo '</article>';
        }
        echo '</div>';
        echo '<p class="tib-g-premium-go"><a class="tib-g-btn" href="' . esc_url(self::UPGRADE) . '" target="_blank" rel="noopener noreferrer">Upgrade to Premium</a></p>';
        self::credit();
        echo '</div>';
    }

    public static function toggle()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Sorry, you are not allowed to do that.');
        }
        check_admin_referer('tib_itbear_toggle');
        $enabled = isset($_POST['enabled']) ? sanitize_text_field(wp_unslash($_POST['enabled'])) : '';
        $back = isset($_POST['back']) ? sanitize_key(wp_unslash($_POST['back'])) : self::PAGE;
        $page = in_array($back, array(self::PAGE, self::PREMIUM), true) ? $back : self::PAGE;
        $on = $enabled === '1';
        TIB_Org_Store::set_enabled($on);
        if ($on) {
            self::back('The I.T. Bear Guardian is active. Safety Lite is on.', $page);
        }
        self::back('The I.T. Bear Guardian is off. Nothing is blocked.', $page);
    }

    public static function save_country()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Sorry, you are not allowed to do that.');
        }
        check_admin_referer('tib_itbear_country');
        $choice = isset($_POST['country_lookup']) ? sanitize_text_field(wp_unslash($_POST['country_lookup'])) : '';
        $on = $choice === '1';
        TIB_Org_Store::set_country_lookup($on);
        self::back($on ? 'Country lookup is on.' : 'Country lookup is off.');
    }

    public static function save_mail()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Sorry, you are not allowed to do that.');
        }
        check_admin_referer('tib_itbear_mail');
        $mail = isset($_POST['mail']) ? wp_unslash((string) $_POST['mail']) : '';
        $mail = sanitize_email($mail);
        if ($mail !== '' && !is_email($mail)) {
            self::back('Enter a valid email, or leave it blank for the site admin email.');
        }
        TIB_Org_Store::set_mail($mail);
        self::back($mail === '' ? 'Block emails go to the site admin email.' : 'Block emails go to ' . $mail . '.');
    }

    public static function save_bot()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Sorry, you are not allowed to do that.');
        }
        $name = isset($_POST['bot']) ? sanitize_text_field(wp_unslash((string) $_POST['bot'])) : '';
        check_admin_referer('tib_itbear_bot_' . $name);
        if (!in_array($name, self::named_bots(), true)) {
            self::back('That bot is not on the list.');
        }
        $data = TIB_Org_Store::all();
        $data['bots'][$name] = empty($_POST['on']) ? 0 : 1;
        TIB_Org_Store::save($data);
        self::back($name . ' updated.');
    }

    public static function release()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Sorry, you are not allowed to do that.');
        }
        $raw = isset($_POST['ip']) ? sanitize_text_field(wp_unslash($_POST['ip'])) : '';
        check_admin_referer('tib_itbear_release_' . $raw);
        $ip = TIB_Org_Store::normalise($raw);
        if ($ip === '') {
            self::back('That address is not valid.');
        }
        TIB_Org_Store::release($ip);
        self::back('Released ' . $ip . '.');
    }

    public static function csv()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Sorry, you are not allowed to do that.');
        }
        check_admin_referer('tib_itbear_csv');
        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename=the-it-bear-guardian-blocked.csv');
        $rows = array(array('When', 'Address', 'Country', 'Pages', 'Mode', 'Gaps', 'Blocks', 'UnBlock status'));
        foreach (TIB_Org_Store::all()['blocked'] as $ip => $row) {
            $paths = isset($row['paths']) && is_array($row['paths']) ? $row['paths'] : array();
            $who = (string) ($row['who'] ?? '');
            $mode = (string) ($row['mode'] ?? '');
            if ($who !== '') {
                $mode .= ' — ' . $who;
            }
            $count = (int) ($row['blocks'] ?? 0);
            $rows[] = array(
                TIB_Org_Store::format_time($row['at'] ?? time()),
                (string) $ip,
                (string) ($row['country'] ?? ''),
                implode(' ', $paths),
                $mode,
                TIB_Org_Store::format_gaps($row['gaps'] ?? array()),
                TIB_Org_Store::blocks_label($count > 0 ? $count : 1),
                'Manual',
            );
        }
        foreach ($rows as $row) {
            $line = self::csv_line($row);
            echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/csv download, not an HTML page.
        }
        exit;
    }

    /**
     * @param string[] $cells
     */
    private static function csv_line(array $cells)
    {
        $out = array();
        foreach ($cells as $cell) {
            $cell = (string) $cell;
            if (strpbrk($cell, ",\"\r\n") !== false) {
                $cell = '"' . str_replace('"', '""', $cell) . '"';
            }
            $out[] = $cell;
        }
        return implode(',', $out) . "\r\n";
    }

    private static function hero($title, $page)
    {
        $logo = plugins_url('assets/guardian-shield.png', TIB_ORG_FILE);
        echo '<header class="tib-g-hero">';
        echo '<img src="' . esc_url($logo) . '" alt="The I.T. Bear Guardian" width="120" height="120">';
        echo '<h1>' . esc_html($title) . '</h1>';
        echo '<div class="tib-g-hero-pills">';
        echo '<a class="tib-g-pill tib-g-go" href="' . esc_url(admin_url('admin.php?page=' . self::PREMIUM)) . '">Go Premium</a>';
        $class = 'tib-g-pill is-basic' . (TIB_Org_Store::enabled() ? '' : ' is-waiting');
        echo '<span class="' . esc_attr($class) . '">Protection: Basic</span>';
        echo '</div>';
        echo '<form method="post" class="tib-g-switch" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tib_itbear_toggle');
        echo '<input type="hidden" name="action" value="tib_itbear_toggle">';
        echo '<input type="hidden" name="back" value="' . esc_attr($page) . '">';
        $on = TIB_Org_Store::enabled();
        echo '<button type="submit" name="enabled" value="0" class="is-off' . ($on ? '' : ' is-selected') . '">Off</button>';
        echo '<button type="submit" name="enabled" value="1" class="is-on' . ($on ? ' is-selected' : '') . '">Active</button>';
        echo '</form>';
        echo '</header>';
    }

    private static function mail_card(array $data)
    {
        $mail = (string) ($data['mail'] ?? '');
        echo '<section class="tib-g-card"><div class="tib-g-card-body">';
        echo '<h2>Mail</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tib_itbear_mail');
        echo '<input type="hidden" name="action" value="tib_itbear_mail">';
        echo '<p><label>Send block emails to<br><input type="email" name="mail" class="regular-text" value="' . esc_attr($mail) . '" placeholder="Leave this blank to use WP admin email"></label></p>';
        echo '<p><button type="submit" class="tib-g-btn">Save</button></p>';
        echo '</form></div></section>';
    }

    private static function country_card()
    {
        $on = TIB_Org_Store::country_lookup();
        echo '<section class="tib-g-card"><div class="tib-g-card-body">';
        echo '<h2>Country name</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tib_itbear_country');
        echo '<input type="hidden" name="action" value="tib_itbear_country">';
        echo '<p><label><input type="checkbox" name="country_lookup" value="1"' . checked($on, true, false) . '> Look up the country when an address is blocked.</label></p>';
        echo '<p>This stays off until you turn it on. The blocked address is then sent to ipwho.is, which returns the country name for the list and the email.</p>';
        echo '<p><button type="submit" class="tib-g-btn">Save</button></p>';
        echo '</form></div></section>';
    }

    private static function bots_card(array $data)
    {
        echo '<section class="tib-g-card"><div class="tib-g-card-body">';
        echo '<h2>Named bots</h2>';
        echo '<p>These only give a name. Anyone can type that name. Turning one off refuses a visit that sends that name.</p>';
        self::bot_grid($data);
        echo '</div></section>';
    }

    private static function bot_grid(array $data)
    {
        $saved = isset($data['bots']) && is_array($data['bots']) ? $data['bots'] : array();
        $tips = self::bot_tips();
        echo '<div class="tib-g-indexers">';
        foreach (self::named_bots() as $name) {
            $tip = isset($tips[$name]) ? $tips[$name] : '';
            $on = !isset($saved[$name]) || !empty($saved[$name]);
            echo '<div class="tib-g-indexer">';
            echo '<span class="tib-g-indexer-name tib-g-tip" tabindex="0" data-tip="' . esc_attr($tip) . '">' . esc_html($name) . '</span>';
            echo '<form method="post" class="tib-g-switch tib-g-switch-live" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('tib_itbear_bot_' . $name);
            echo '<input type="hidden" name="action" value="tib_itbear_bot">';
            echo '<input type="hidden" name="bot" value="' . esc_attr($name) . '">';
            echo '<button type="submit" name="on" value="0" class="is-off' . ($on ? '' : ' is-selected') . '">Off</button>';
            echo '<button type="submit" name="on" value="1" class="is-on' . ($on ? ' is-selected' : '') . '">Active</button>';
            echo '</form></div>';
        }
        echo '</div>';
    }

    /**
     * @return string[]
     */
    public static function named_bots()
    {
        return array(
            'ElevenlabsCrawler',
            'ElevenlabsBot',
            'meta-externalagent',
            'meta-webindexer',
            'cohere-ai',
            'DeepSeekBot',
            'GrokBot',
            'YouBot',
            'AI2Bot',
            'TikTokSpider',
        );
    }

    /**
     * @return array<string,string>
     */
    private static function bot_tips()
    {
        return array(
            'ElevenlabsCrawler' => 'Collects pages that may train ElevenLabs. Turning it off refuses a visit that sends this name.',
            'ElevenlabsBot' => 'Fetches a page a customer added to an ElevenLabs agent. Turning it off stops those agents reading the site. Leave it on if you want that.',
            'meta-externalagent' => 'Meta’s training crawler. Turning it off refuses a visit that sends this name.',
            'meta-webindexer' => 'Builds the index behind Meta AI search. Turning it off can stop Meta finding the site from its own crawl.',
            'cohere-ai' => 'Cohere’s crawler. Turning it off refuses a visit that sends this name.',
            'DeepSeekBot' => 'DeepSeek’s crawler. Turning it off refuses a visit that sends this name.',
            'GrokBot' => 'xAI’s training crawler for Grok. Turning it off refuses a visit that sends this name.',
            'YouBot' => 'You.com’s crawler. Turning it off refuses a visit that sends this name.',
            'AI2Bot' => 'The Allen Institute’s research crawler. Turning it off refuses a visit that sends this name.',
            'TikTokSpider' => 'A ByteDance crawler with no published host. Turning it off refuses a visit that sends this name.',
        );
    }

    private static function blocked_table(array $data)
    {
        echo '<h2>Blocked addresses</h2>';
        $url = wp_nonce_url(admin_url('admin-post.php?action=tib_itbear_csv'), 'tib_itbear_csv');
        echo '<p><a class="tib-g-btn" href="' . esc_url($url) . '">Download CSV</a></p>';
        $blocked = isset($data['blocked']) && is_array($data['blocked']) ? $data['blocked'] : array();
        uasort($blocked, static function ($a, $b) {
            return (int) ($b['at'] ?? 0) <=> (int) ($a['at'] ?? 0);
        });
        if ($blocked === array()) {
            echo '<p>No addresses are blocked.</p>';
            return;
        }
        $off = self::turned_off_names($data);
        echo '<div class="tib-g-list" data-page-size="25">';
        self::filter_row(true);
        echo '<table class="tib-g-table"><thead><tr>';
        echo '<th class="col-when">When</th><th>Address</th><th class="col-country">Country</th>';
        echo '<th class="col-pages">Pages</th><th class="col-mode">Mode</th><th class="col-gaps">Gaps</th>';
        echo '<th class="col-blocks">Blocks</th><th class="col-status">UnBlock Status</th><th></th>';
        echo '</tr></thead><tbody>';
        foreach ($blocked as $ip => $row) {
            if (!is_array($row)) {
                continue;
            }
            $who = (string) ($row['who'] ?? '');
            $count = (int) ($row['blocks'] ?? 0);
            $label = TIB_Org_Store::blocks_label($count > 0 ? $count : 1);
            $data_off = ($who !== '' && in_array($who, $off, true)) ? '1' : '0';
            echo '<tr data-off="' . esc_attr($data_off) . '">';
            self::block_cells((string) $ip, $row, $label);
            echo '<td class="col-status">Manual</td><td>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('tib_itbear_release_' . $ip);
            echo '<input type="hidden" name="action" value="tib_itbear_release">';
            echo '<input type="hidden" name="ip" value="' . esc_attr((string) $ip) . '">';
            echo '<button type="submit" class="tib-g-btn">Release</button>';
            echo '</form></td></tr>';
        }
        echo '</tbody></table>';
        echo '<p class="tib-g-empty" hidden>No lines match.</p>';
        echo '<div class="tib-g-pager"><button type="button" class="tib-g-page" data-dir="-1">Previous</button><span class="tib-g-page-label"></span><button type="button" class="tib-g-page" data-dir="1">Next</button></div>';
        echo '</div>';
    }

    private static function audit_log(array $data)
    {
        $audit = isset($data['audit']) && is_array($data['audit']) ? $data['audit'] : array();
        echo '<details class="tib-g-audit">';
        echo '<summary>Audit log</summary>';
        echo '<p>Blocked and released.</p>';
        if ($audit === array()) {
            echo '<p>Nothing has been recorded yet.</p></details>';
            return;
        }
        usort($audit, static function ($a, $b) {
            return (int) ($b['at'] ?? 0) <=> (int) ($a['at'] ?? 0);
        });
        echo '<div class="tib-g-list" data-page-size="25">';
        self::filter_row(false);
        echo '<table class="tib-g-table"><thead><tr>';
        echo '<th class="col-when">When</th><th>Address</th><th>What happened</th><th class="col-country">Country</th>';
        echo '<th class="col-pages">Pages</th><th class="col-mode">Mode</th><th class="col-blocks">Blocks</th>';
        echo '</tr></thead><tbody>';
        foreach ($audit as $row) {
            if (!is_array($row)) {
                continue;
            }
            $paths = isset($row['paths']) && is_array($row['paths']) ? $row['paths'] : array();
            echo '<tr>';
            echo '<td class="col-when">' . esc_html(TIB_Org_Store::format_time($row['at'] ?? time())) . '</td>';
            echo '<td><code>' . esc_html((string) ($row['ip'] ?? '')) . '</code></td>';
            echo '<td>' . esc_html((string) ($row['what'] ?? '')) . '</td>';
            echo '<td class="col-country">' . esc_html((string) ($row['country'] ?? '')) . '</td>';
            echo '<td class="col-pages">';
            if ($paths === array()) {
                echo '—';
            } else {
                echo '<button type="button" class="tib-g-pages-btn" aria-expanded="false">Pages</button>';
                echo '<ul class="tib-g-paths" hidden>';
                foreach ($paths as $path) {
                    echo '<li>' . esc_html((string) $path) . '</li>';
                }
                echo '</ul>';
            }
            echo '</td>';
            echo '<td class="col-mode">' . esc_html((string) ($row['mode'] ?? ''));
            $who = (string) ($row['who'] ?? '');
            if ($who !== '') {
                echo '<span class="tib-g-who">' . esc_html($who) . '</span>';
            }
            echo '</td>';
            echo '<td class="col-blocks">' . esc_html(TIB_Org_Store::blocks_label((int) ($row['blocks'] ?? 1))) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '<p class="tib-g-empty" hidden>No lines match.</p>';
        echo '<div class="tib-g-pager"><button type="button" class="tib-g-page" data-dir="-1">Previous</button><span class="tib-g-page-label"></span><button type="button" class="tib-g-page" data-dir="1">Next</button></div>';
        echo '</div></details>';
    }

    private static function filter_row($hide_off)
    {
        echo '<div class="tib-g-filters">';
        echo '<input type="search" placeholder="When" aria-label="Filter when">';
        echo '<input type="search" placeholder="Address" aria-label="Filter address">';
        if ($hide_off) {
            echo '<input type="search" placeholder="Country" aria-label="Filter country">';
            echo '<input type="search" placeholder="Pages" aria-label="Filter pages">';
            echo '<input type="search" placeholder="Mode" aria-label="Filter mode">';
            echo '<input type="search" placeholder="Gaps" aria-label="Filter gaps">';
            echo '<input type="search" placeholder="Blocks" aria-label="Filter blocks">';
            echo '<input type="search" placeholder="UnBlock status" aria-label="Filter unblock status">';
            echo '<button type="button" class="tib-g-hide-off" aria-pressed="false">Hide turned off</button>';
        } else {
            echo '<input type="search" placeholder="What happened" aria-label="Filter what happened">';
            echo '<input type="search" placeholder="Country" aria-label="Filter country">';
            echo '<input type="search" placeholder="Pages" aria-label="Filter pages">';
            echo '<input type="search" placeholder="Mode" aria-label="Filter mode">';
            echo '<input type="search" placeholder="Blocks" aria-label="Filter blocks">';
        }
        echo '</div>';
    }

    private static function block_cells($ip, array $row, $blocks_label)
    {
        $paths = isset($row['paths']) && is_array($row['paths']) ? $row['paths'] : array();
        echo '<td class="col-when">' . esc_html(TIB_Org_Store::format_time($row['at'] ?? time())) . '</td>';
        echo '<td><code>' . esc_html((string) $ip) . '</code></td>';
        echo '<td class="col-country">' . esc_html((string) ($row['country'] ?? '')) . '</td>';
        echo '<td class="col-pages">';
        if ($paths === array()) {
            echo '—';
        } else {
            echo '<button type="button" class="tib-g-pages-btn" aria-expanded="false">Pages</button>';
            echo '<ul class="tib-g-paths" hidden>';
            foreach ($paths as $path) {
                echo '<li>' . esc_html((string) $path) . '</li>';
            }
            echo '</ul>';
        }
        echo '</td>';
        echo '<td class="col-mode">' . esc_html((string) ($row['mode'] ?? ''));
        $who = (string) ($row['who'] ?? '');
        if ($who !== '') {
            echo '<span class="tib-g-who">' . esc_html($who) . '</span>';
        }
        echo '</td>';
        echo '<td class="col-gaps">' . esc_html(TIB_Org_Store::format_gaps($row['gaps'] ?? array())) . '</td>';
        echo '<td class="col-blocks">' . esc_html((string) $blocks_label) . '</td>';
    }

    /**
     * @return string[]
     */
    private static function turned_off_names(array $data)
    {
        $off = array();
        $saved = isset($data['bots']) && is_array($data['bots']) ? $data['bots'] : array();
        foreach ($saved as $name => $on) {
            if (!(int) $on) {
                $off[] = (string) $name;
            }
        }
        return $off;
    }

    private static function pages_script()
    {
        self::inline_script('document.querySelectorAll(".tib-g-pages-btn").forEach(function (btn) {
            btn.addEventListener("click", function () {
                var list = btn.parentElement ? btn.parentElement.querySelector(".tib-g-paths") : null;
                if (!list) { return; }
                var open = list.hasAttribute("hidden");
                if (open) { list.removeAttribute("hidden"); } else { list.setAttribute("hidden", "hidden"); }
                btn.setAttribute("aria-expanded", open ? "true" : "false");
            });
        });');
    }

    private static function list_script()
    {
        self::inline_script('document.querySelectorAll(".tib-g-list").forEach(function (list) {
            var size = parseInt(list.getAttribute("data-page-size"), 10) || 25;
            var inputs = [].slice.call(list.querySelectorAll(".tib-g-filters input"));
            var hide = list.querySelector(".tib-g-hide-off");
            var rows = [].slice.call(list.querySelectorAll("tbody tr"));
            var empty = list.querySelector(".tib-g-empty");
            var label = list.querySelector(".tib-g-page-label");
            var page = 0;
            function match(row) {
                if (hide && hide.getAttribute("aria-pressed") === "true" && row.getAttribute("data-off") === "1") { return false; }
                var cells = row.children;
                for (var i = 0; i < inputs.length; i++) {
                    var q = inputs[i].value.trim().toLowerCase();
                    if (!q) { continue; }
                    var text = cells[i] ? cells[i].textContent.toLowerCase() : "";
                    if (text.indexOf(q) === -1) { return false; }
                }
                return true;
            }
            function draw() {
                var shown = rows.filter(match);
                var pages = Math.max(1, Math.ceil(shown.length / size));
                if (page > pages - 1) { page = pages - 1; }
                if (page < 0) { page = 0; }
                rows.forEach(function (row) { row.classList.add("tib-g-skip"); });
                shown.forEach(function (row, i) {
                    if (i >= page * size && i < (page + 1) * size) { row.classList.remove("tib-g-skip"); }
                });
                if (empty) { empty.hidden = shown.length !== 0; }
                if (label) { label.textContent = shown.length ? ("Page " + (page + 1) + " of " + pages) : ""; }
            }
            inputs.forEach(function (input) {
                input.addEventListener("input", function () { page = 0; draw(); });
            });
            if (hide) {
                hide.addEventListener("click", function () {
                    var on = hide.getAttribute("aria-pressed") !== "true";
                    hide.setAttribute("aria-pressed", on ? "true" : "false");
                    page = 0;
                    draw();
                });
            }
            list.querySelectorAll(".tib-g-page").forEach(function (btn) {
                btn.addEventListener("click", function () {
                    page += parseInt(btn.getAttribute("data-dir"), 10) || 0;
                    draw();
                });
            });
            draw();
        });');
    }

    private static function premium_icon($name)
    {
        echo '<span class="tib-g-premium-icon" aria-hidden="true"><svg class="tib-g-premium-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">';
        if ($name === 'gauge') {
            echo '<path d="M5 16.5a7 7 0 0 1 14 0"/><path d="M12 16.5 16.2 11"/><circle cx="12" cy="16.5" r="1.15"/>';
        } elseif ($name === 'pass') {
            echo '<rect x="5" y="4" width="14" height="16" rx="2"/><path d="m8.4 12.1 2.3 2.3 4.9-5.2"/>';
        } elseif ($name === 'pages') {
            echo '<path d="M8 7.2h10v12.2H8z"/><path d="M6.2 5.6h10"/><path d="M6.2 4h10"/><path d="m10.1 12.4 1.5 1.5 3-3.2"/>';
        } elseif ($name === 'globe') {
            echo '<circle cx="12" cy="12" r="8"/><path d="M4 12h16"/><path d="M12 4c2.1 2.3 3.2 5 3.2 8s-1.1 5.7-3.2 8c-2.1-2.3-3.2-5-3.2-8s1.1-5.7 3.2-8z"/>';
        } elseif ($name === 'robot') {
            echo '<rect x="6.2" y="8" width="11.6" height="10" rx="2"/><circle cx="9.6" cy="12.4" r="1"/><circle cx="14.4" cy="12.4" r="1"/><path d="M12 8V5.2"/><circle cx="12" cy="4.3" r=".7"/><path d="M9.2 15.4h5.6"/>';
        } else {
            echo '<circle cx="12" cy="12" r="8"/><path d="M12 8.2V12l2.8 1.8"/>';
        }
        echo '</svg></span>';
    }

    private static function credit()
    {
        echo '<p class="tib-g-credit">Version ' . esc_html(TIB_ORG_VERSION) . ' created by <a href="https://www.theitbear.nz/">The I.T. Bear</a></p>';
    }

    private static function notices()
    {
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, 'tib_itbear_note')) {
            return;
        }
        if (empty($_GET['settings-updated'])) {
            return;
        }
        $message = isset($_GET['tib_note']) ? sanitize_text_field(wp_unslash($_GET['tib_note'])) : '';
        if ($message === '') {
            return;
        }
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($message) . '</p></div>';
    }

    private static function back($message, $page = self::PAGE)
    {
        $url = add_query_arg(
            array(
                'page' => $page,
                'settings-updated' => '1',
                'tib_note' => $message,
                '_wpnonce' => wp_create_nonce('tib_itbear_note'),
            ),
            admin_url('admin.php')
        );
        wp_safe_redirect($url);
        exit;
    }

    public static function assets($hook)
    {
        $hook = (string) $hook;
        if (strpos($hook, self::PAGE) === false) {
            return;
        }
        wp_register_style('the-it-bear-guardian-admin', false, array(), TIB_ORG_VERSION);
        wp_enqueue_style('the-it-bear-guardian-admin');
        wp_add_inline_style('the-it-bear-guardian-admin', self::css());
        wp_register_script('the-it-bear-guardian-admin', false, array(), TIB_ORG_VERSION, true);
        wp_enqueue_script('the-it-bear-guardian-admin');
    }

    private static function inline_script($js)
    {
        wp_add_inline_script('the-it-bear-guardian-admin', $js);
    }

    private static function css()
    {
        return '
            @font-face{font-family:Outfit;font-style:normal;font-weight:700;font-display:swap;src:url("' . esc_url(plugins_url('assets/outfit-latin.woff2', TIB_ORG_FILE)) . '") format("woff2");unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
            @font-face{font-family:Outfit;font-style:normal;font-weight:700;font-display:swap;src:url("' . esc_url(plugins_url('assets/outfit-latin-ext.woff2', TIB_ORG_FILE)) . '") format("woff2");unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF}
            .tib-g h1,.tib-g h2{font-family:Outfit,"Source Sans 3",sans-serif;font-weight:700}
            .tib-g-hero{display:flex;align-items:center;gap:1.25rem;margin:0 0 1.25rem;padding:1rem 1.4rem;border:1px solid rgba(222,134,51,.75);border-radius:22px;color:#fffaf4;background:radial-gradient(circle at 88% 12%,rgba(222,134,51,.28),transparent 20rem),linear-gradient(135deg,#1b1511,#2c211a)}
            .tib-g-hero img{width:120px;height:auto;flex:0 0 auto}
            .tib-g-hero h1{flex:1;margin:0;color:#fffaf4;font-size:clamp(2rem,4vw,3.1rem);line-height:1.05}
            .tib-g-hero-pills{display:flex;align-items:center;gap:.6rem;flex:0 0 auto}
            .tib-g-pill{flex:0 0 auto;padding:.4rem .9rem;border-radius:999px;border:1px solid transparent;font-family:Outfit,"Source Sans 3",sans-serif;font-weight:700;font-size:.95rem;white-space:nowrap}
            .tib-g-pill.is-basic{border-color:#de8633;color:#de8633}
            .tib-g-pill.is-waiting{opacity:.55}
            .tib-g-go{border-color:transparent;color:#fff;font-weight:800;letter-spacing:-.03em;text-decoration:none;text-align:center;background-image:linear-gradient(110deg,#c44a00 0%,#c44a00 35%,#ffd7a8 50%,#e85d04 65%,#c44a00 100%);background-size:220% 100%;animation:tib-g-deal 2.2s linear infinite}
            .tib-g-go:hover,.tib-g-go:focus{color:#fff}
            .tib-g-hero .tib-g-switch{width:min(260px,42%);margin:0}
            .tib-g-card{margin:0 0 1.25rem;padding:1.35rem 1.4rem;border:1px solid rgba(222,134,51,.75);border-radius:22px;color:#fffaf4;background:radial-gradient(circle at 88% 12%,rgba(222,134,51,.28),transparent 20rem),linear-gradient(135deg,#1b1511,#2c211a)}
            .tib-g-card h2{color:#fffaf4}
            .tib-g-card p,.tib-g-points{color:rgba(255,250,244,.84)}
            .tib-g-card input[type=email],.tib-g-card input[type=text],.tib-g-card input[type=search],.tib-g-card input[type=number]{background:rgba(255,250,244,.08);border:1px solid rgba(255,207,156,.35);color:#fffaf4}
            .tib-g-mode{display:inline-block;margin:0;padding:.7rem 1rem;border:1px solid rgba(255,207,156,.45);border-radius:999px;color:#fffaf4;font-size:15px}
            .tib-g-mode.is-selected{background:#de8633;border-color:#de8633;color:#1a1410;font-weight:700}
            .tib-g-switch{display:flex;border:1px solid rgba(255,207,156,.35);border-radius:999px;overflow:hidden}
            .tib-g-switch button{flex:1;margin:0;padding:1rem 1.1rem;border:0;background:transparent;color:rgba(255,250,244,.72);font-size:1.35rem;cursor:pointer}
            .tib-g-switch .is-off.is-selected{background:#9d2c2c;color:#fff}
            .tib-g-switch .is-on.is-selected{background:#1f6b45;color:#fff}
            .tib-g-switch-live{width:100%;margin:0}
            .tib-g-switch-live button{padding:.4rem .25rem;font-size:.8rem}
            .tib-g-indexers{display:grid;grid-template-columns:repeat(auto-fill,minmax(9.5rem,1fr));gap:.85rem;margin:1rem 0}
            .tib-g-indexer{display:flex;flex-direction:column;gap:.4rem;align-items:stretch}
            .tib-g-indexer-name{color:#ffcf9c;font-weight:700;text-align:center}
            .tib-g-tip{position:relative}
            .tib-g-tip:hover::after,.tib-g-tip:focus-within::after{content:attr(data-tip);position:absolute;left:0;top:calc(100% + 8px);z-index:40;width:max-content;max-width:28rem;padding:.6rem .75rem;border:1px solid rgba(255,207,156,.55);border-radius:10px;background:#1a1410;color:#fffaf4;font-family:Outfit,"Source Sans 3",sans-serif;font-size:14px;font-weight:400;line-height:1.4;white-space:normal}
            .tib-g-credit{margin:1.25rem 0 .35rem;padding:.28rem .85rem;border-radius:8px;background:#1b1511;color:#fffaf4;font-size:13px;line-height:1.35}
            .tib-g .tib-g-credit a{color:#ffbd79;font-weight:700;text-decoration:none}
            .tib-g-table{width:100%;border-collapse:collapse;color:#fffaf4}
            .tib-g-table th,.tib-g-table td{padding:.7rem .55rem;border-bottom:1px solid rgba(255,255,255,.13);vertical-align:top;text-align:left}
            .tib-g-table th{color:#ffcf9c}
            .tib-g-table code{color:#ffcf9c}
            .tib-g-who{display:block;margin-top:.2rem;color:#ffcf9c;font-size:.92rem}
            .tib-g-pages-btn{margin:0;padding:0;border:0;background:transparent;color:#ffbd79;font-weight:700;cursor:pointer}
            .tib-g-paths{margin:.35rem 0 0;padding:0;list-style:none}
            .tib-g-paths li{display:block;padding:.15rem 0}
            .tib-g-filters{display:flex;flex-wrap:wrap;gap:.45rem;align-items:center;margin:.2rem 0 .9rem}
            .tib-g-filters input[type=search]{width:8.2rem;max-width:100%;margin:0;padding:.4rem .6rem;border-radius:8px;background:rgba(255,250,244,.08);border:1px solid rgba(255,207,156,.45);color:#fffaf4;font-size:13px;font-family:Outfit,"Source Sans 3",sans-serif}
            .tib-g-filters input[type=search]::placeholder{color:rgba(255,250,244,.62)}
            .tib-g-hide-off,.tib-g-page{margin:0;padding:.4rem .75rem;border-radius:999px;border:1px solid rgba(255,207,156,.55);background:transparent;color:#fffaf4;font-weight:700;font-size:13px;cursor:pointer}
            .tib-g-hide-off[aria-pressed="true"]{background:#de8633;border-color:#de8633;color:#1a1410}
            .tib-g-pager{display:flex;gap:.6rem;align-items:center;margin:.85rem 0 0}
            .tib-g-page-label{color:#ffcf9c}
            .tib-g-skip{display:none}
            details.tib-g-audit{margin-top:1.4rem}
            .tib-g-audit > summary{cursor:pointer;color:#ffcf9c;font-size:1.3em;font-weight:600}
            .tib-g-btn{display:inline-block;background:#de8633;border:1px solid #de8633;border-radius:999px;color:#1a1410;font-weight:700;padding:.45rem .9rem;text-decoration:none;cursor:pointer}
            .tib-g-premium-title{margin:0 0 1rem;color:#1b1511}
            .tib-g-premium-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
            .tib-g-premium-card{display:flex;gap:.85rem;margin:0;padding:1rem 1rem 1rem .95rem;border:1px solid rgba(222,134,51,.75);border-left:4px solid #de8633;border-radius:16px;color:#fffaf4;background:radial-gradient(circle at 88% 12%,rgba(222,134,51,.28),transparent 20rem),linear-gradient(135deg,#1b1511,#2c211a)}
            .tib-g-premium-card p{margin:0;color:rgba(255,250,244,.84)}
            .tib-g-premium-card strong{display:block;margin:0 0 .25rem;color:#fffaf4}
            .tib-g-premium-icon{flex:0 0 auto;display:grid;place-items:center;width:2.4rem;height:2.4rem;border-radius:12px;color:#de8633;background:rgba(222,134,51,.14)}
            .tib-g-premium-svg{width:1.35rem;height:1.35rem}
            .tib-g-premium-go{margin:1.15rem 0 0}
            @media (max-width:782px){.tib-g-hero{flex-wrap:wrap}.tib-g-hero .tib-g-switch{width:100%}.tib-g-premium-grid{grid-template-columns:1fr}}
            @keyframes tib-g-deal{0%{background-position:100% 0}100%{background-position:-120% 0}}
            @media (prefers-reduced-motion:reduce){.tib-g-go{animation:none}}
        ';
    }
}
