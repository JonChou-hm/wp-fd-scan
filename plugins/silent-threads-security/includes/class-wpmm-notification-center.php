<?php
if (!defined('ABSPATH')) exit;

class WPMM_Notification_Center {

    const SEEN_META = 'wpmm_bell_seen_at';
    const MAX_ITEMS = 15;

    public static function init() {
        add_action('wp_ajax_wpmm_bell_fetch', [__CLASS__, 'ajax_fetch']);
        add_action('wp_ajax_wpmm_bell_seen', [__CLASS__, 'ajax_seen']);
        add_action('admin_footer', [__CLASS__, 'render_global_poller']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_styles']);
    }

    protected static function split_message($text, $max) {
        $text = (string) $text;
        if (mb_strlen($text) <= $max) return [$text, ''];
        if (preg_match('/^(.{20,' . $max . '}?[.!?])\s+(.*)$/us', $text, $m)) return [$m[1], trim($m[2])];
        $cut = mb_substr($text, 0, $max);
        $bp = strrpos($cut, ' '); // a space is one byte, so convert its byte offset to characters
        $sp = $bp === false ? false : mb_strlen(substr($cut, 0, $bp));
        if ($sp !== false && $sp > 20) $cut = mb_substr($cut, 0, $sp);
        return [rtrim($cut, " ,;:-") . '...', trim(mb_substr($text, mb_strlen($cut)))];
    }

    protected static function clip($text, $max) {
        $text = (string) $text;
        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 3)) . '...' : $text;
    }

    protected static function to_ts($value) {
        if (is_numeric($value)) return (int) $value;
        $t = strtotime((string) $value);
        return $t ? $t : 0;
    }

    protected static function security_items() {
        global $wpdb;
        $table = $wpdb->prefix . 'wpmm_activity_log';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return [];
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, target, details, created_at FROM {$table} WHERE action = %s AND created_at >= %s ORDER BY id DESC LIMIT 10",
            'alert_sent', gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS)
        ), ARRAY_A);
        $items = [];
        foreach ((array) $rows as $r) {
            $msg = trim((string) $r['details']);
            [$head, $rest] = self::split_message($msg, 90);
            $items[] = [
                'id'      => 'sec-' . (int) $r['id'],
                'type'    => 'security',
                'title'   => $head,
                'preview' => $rest !== '' ? self::clip($rest, 140) : '',
                'url'     => admin_url('admin.php?page=wpmm-dashboard&view=activity-log'),
                'time'    => self::to_ts($r['created_at'] . ' UTC'),
            ];
        }
        return $items;
    }

    protected static function support_items() {
        if (!class_exists('WPMM_Premium_Gate') || !WPMM_Premium_Gate::has_access('support_tickets')) return [];
        $cached = get_transient('wpmm_bell_remote');
        if (is_array($cached)) return $cached;

        $res = WPMM_License::api_request('/support/notifications', ['since' => time() - 7 * DAY_IN_SECONDS]);
        $items = [];
        if (!is_wp_error($res)) {
            foreach ((array) ($res['notifications'] ?? []) as $n) {
                if (!is_array($n)) continue;
                $type = ($n['type'] ?? '') === 'chat_message' ? 'chat_message' : 'ticket_reply';
                $ticket = class_exists('WPMM_Support') ? WPMM_Support::clean_id($n['ticket_id'] ?? '') : '';
                $url = admin_url('admin.php?page=wpmm-dashboard&view=support' . ($type === 'ticket_reply' && $ticket !== '' ? '&ticket=' . rawurlencode($ticket) : ''));
                $items[] = [
                    'id'      => 'srv-' . sanitize_key((string) ($n['id'] ?? wp_rand())),
                    'type'    => $type,
                    'title'   => mb_substr(sanitize_text_field((string) ($n['title'] ?? ($type === 'chat_message' ? 'New chat message' : 'New reply on your ticket'))), 0, 120),
                    'preview' => mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', wp_check_invalid_utf8((string) ($n['preview'] ?? ''), true)), 0, 160),
                    'url'     => $url,
                    'time'    => self::to_ts($n['created_at'] ?? 0),
                ];
            }
        }
        if (is_wp_error($res) || !isset($res['notifications']) || !is_array($res['notifications'])) $items = self::fallback_support_items();
        set_transient('wpmm_bell_remote', $items, 15);
        return $items;
    }


    protected static function fallback_support_items() {
        $items = [];
        $list = WPMM_License::api_request('/support/tickets/list');
        if (!is_wp_error($list)) {
            foreach ((array) ($list['tickets'] ?? []) as $t) {
                if (!is_array($t) || empty($t['unread'])) continue;
                $id = '';
                foreach (['id', 'ticket_id', 'uuid', '_id'] as $k) if (isset($t[$k]) && WPMM_Support::clean_id($t[$k]) !== '') { $id = WPMM_Support::clean_id($t[$k]); break; }
                if ($id === '') continue;
                $items[] = [
                    'id'      => 'tk-' . $id . '-' . sanitize_key((string) ($t['updated_at'] ?? '')),
                    'type'    => 'ticket_reply',
                    'title'   => 'New reply on: ' . mb_substr(sanitize_text_field((string) ($t['subject'] ?? 'your ticket')), 0, 90),
                    'preview' => 'Open the ticket to read and reply.',
                    'url'     => admin_url('admin.php?page=wpmm-dashboard&view=support&ticket=' . rawurlencode($id)),
                    'time'    => self::to_ts($t['updated_at'] ?? 0),
                ];
            }
        }
        if (class_exists('WPMM_Premium_Gate') && WPMM_Premium_Gate::has_access('live_chat')) {
            $chat = WPMM_License::api_request('/support/chat/poll', ['since_id' => 0]);
            if (!is_wp_error($chat)) {
                $agent_msgs = array_filter((array) ($chat['messages'] ?? []), function ($m) { return is_array($m) && ($m['author_type'] ?? '') === 'agent'; });
                foreach (array_slice(array_values($agent_msgs), -5) as $m) {
                    $t = self::to_ts($m['created_at'] ?? 0);
                    if ($t && $t < time() - 7 * DAY_IN_SECONDS) continue;
                    $items[] = [
                        'id'      => 'ch-' . WPMM_Support::clean_id($m['id'] ?? md5(($m['body'] ?? '') . ($m['created_at'] ?? ''))),
                        'type'    => 'chat_message',
                        'title'   => 'New message from ' . mb_substr(sanitize_text_field((string) ($m['author_name'] ?? 'Support')), 0, 60),
                        'preview' => mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', wp_check_invalid_utf8((string) ($m['body'] ?? ''), true)), 0, 160),
                        'url'     => admin_url('admin.php?page=wpmm-dashboard&view=support'),
                        'time'    => $t,
                    ];
                }
            }
        }
        return $items;
    }

    public static function ajax_fetch() {
        check_ajax_referer('wpmm_bell', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Permission denied'], 403);

        $items = array_merge(self::support_items(), self::security_items());
        usort($items, function ($a, $b) { return $b['time'] <=> $a['time']; });
        $items = array_slice($items, 0, self::MAX_ITEMS);

        $seen = (int) get_user_meta(get_current_user_id(), self::SEEN_META, true);
        $unread = 0;
        foreach ($items as &$it) {
            $it['unread'] = $it['time'] > $seen;
            if ($it['unread']) $unread++;
            $it['ago'] = $it['time'] ? human_time_diff($it['time'], time()) . ' ago' : '';
        }
        unset($it);
        wp_send_json_success(['items' => $items, 'unread' => $unread]);
    }

    public static function ajax_seen() {
        check_ajax_referer('wpmm_bell', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Permission denied'], 403);
        update_user_meta(get_current_user_id(), self::SEEN_META, time());
        wp_send_json_success();
    }

    protected static function print_toast_runtime() {
        static $done = false;
        if ($done) return;
        $done = true;
        ?>
        <?php ob_start(); ?>
        (function () {
            if (window.wpmmAnnounce) return;
            var tags = {ticket_reply: 'Ticket', chat_message: 'Live chat', security: 'Security'};
            var wrap = document.createElement('div'); wrap.id = 'wpmm-toasts'; wrap.className = 'wpmm-toasts'; document.body.appendChild(wrap);
            function seenIds() { try { return JSON.parse(localStorage.getItem('wpmm_bell_toasted') || '[]'); } catch (e) { return []; } }
            function remember(ids) { try { localStorage.setItem('wpmm_bell_toasted', JSON.stringify(ids.slice(-200))); } catch (e) {} }
            function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; }
            function toast(it) {
                var t = el('a', 'wpmm-toast wpmm-type-' + (it.type || 'other')); t.href = it.url;
                var head = el('div', 'wpmm-toast-head'); head.appendChild(el('span', 'wpmm-toast-tag', tags[it.type] || 'Update'));
                var x = el('span', 'wpmm-toast-close', '\u00d7'); x.setAttribute('aria-label', 'Dismiss');
                x.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); t.remove(); }); head.appendChild(x);
                t.appendChild(head); t.appendChild(el('div', 'wpmm-toast-title', it.title)); t.appendChild(el('div', 'wpmm-toast-preview', it.preview || '')); t.appendChild(el('div', 'wpmm-toast-open', 'Open \u2192'));
                while (wrap.children.length >= 3) wrap.removeChild(wrap.firstChild);
                wrap.appendChild(t);
                requestAnimationFrame(function () { t.classList.add('is-in'); });
                setTimeout(function () { t.classList.remove('is-in'); setTimeout(function () { t.remove(); }, 300); }, 9000);
            }
            window.wpmmAnnounce = function (items) {
                var seen = seenIds(), cur = window.wpmmCurrentTicket || '', fresh = (items || []).filter(function (it) { return it.unread && it.type !== 'security' && seen.indexOf(it.id) === -1 && !(cur && it.type === 'ticket_reply' && it.url.indexOf('ticket=' + encodeURIComponent(cur)) !== -1); });
                fresh.slice(0, 3).reverse().forEach(toast);
                if (fresh.length) remember(seen.concat(fresh.map(function (it) { return it.id; })));
            };
        })();
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }

    public static function enqueue_styles() {
        if (current_user_can('manage_options')) wp_enqueue_style('wpmm-notify', WPMM_PLUGIN_URL . 'assets/v3-notify.css', [], WPMM_VERSION);
    }

    public static function render_global_poller() {
        if (!current_user_can('manage_options')) return;
        if ((isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '') === 'wpmm-dashboard') return;
        if (!class_exists('WPMM_Premium_Gate') || !WPMM_Premium_Gate::has_access('support_tickets')) return;
        self::print_toast_runtime();
        ?>
        <?php ob_start(); ?>
        (function () {
            var ajax = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, nonce = <?php echo wp_json_encode(wp_create_nonce('wpmm_bell')); ?>;
            function refresh() {
                var fd = new FormData(); fd.append('action', 'wpmm_bell_fetch'); fd.append('nonce', nonce);
                fetch(ajax, {method: 'POST', body: fd, credentials: 'same-origin'}).then(function (r) { return r.json(); })
                    .then(function (r) { if (r && r.success && window.wpmmAnnounce) window.wpmmAnnounce(r.data.items); }).catch(function () {});
            }
            refresh();
            setInterval(function () { if (document.visibilityState !== 'hidden') refresh(); }, 45000);
            document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') refresh(); });
        })();
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }

    public static function render_bell() {
        self::print_toast_runtime();
        ?>
        <button type="button" class="wpmm2-header-bell wpmm-bell" id="wpmm-bell" aria-haspopup="true" aria-expanded="false" aria-controls="wpmm-bell-panel" aria-label="Notifications">
            <?php echo wp_kses(WPMM_Icons::get('bell', 19), WPMM_Kses::allowed()); ?>
            <span class="wpmm-bell-count" id="wpmm-bell-count" hidden></span>
        </button>
        <div class="wpmm-bell-panel" id="wpmm-bell-panel" role="dialog" aria-label="Notifications" hidden>
            <div class="wpmm-bell-panel-head">Notifications</div>
            <div class="wpmm-bell-list" id="wpmm-bell-list"></div>
        </div>
        <?php ob_start(); ?>
        (function () {
            var bell = document.getElementById('wpmm-bell'), panel = document.getElementById('wpmm-bell-panel'), list = document.getElementById('wpmm-bell-list'), count = document.getElementById('wpmm-bell-count');
            if (!bell || !panel) return;
            document.body.appendChild(panel);
            var ajax = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, nonce = <?php echo wp_json_encode(wp_create_nonce('wpmm_bell')); ?>;
            var tags = {ticket_reply: 'Ticket', chat_message: 'Live chat', security: 'Security'};
            function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; }
            function post(action) { var fd = new FormData(); fd.append('action', action); fd.append('nonce', nonce); return fetch(ajax, {method: 'POST', body: fd, credentials: 'same-origin'}).then(function (r) { return r.json(); }); }
            function render(data) {
                var n = data.unread || 0;
                count.hidden = !n; count.textContent = n > 9 ? '9+' : String(n);
                list.textContent = '';
                if (!data.items || !data.items.length) { list.appendChild(el('div', 'wpmm-bell-empty', 'You\'re all caught up.')); return; }
                data.items.forEach(function (it) {
                    var a = el('a', 'wpmm-bell-item wpmm-type-' + (it.type || 'other') + (it.unread ? ' is-unread' : '')); a.href = it.url;
                    var top = el('div', 'wpmm-bell-item-top'); top.appendChild(el('span', 'wpmm-bell-tag', tags[it.type] || 'Update')); top.appendChild(el('span', 'wpmm-bell-ago', it.ago || ''));
                    a.appendChild(top); a.appendChild(el('div', 'wpmm-bell-title', it.title)); if (it.preview) a.appendChild(el('div', 'wpmm-bell-preview', it.preview));
                    list.appendChild(a);
                });
            }
            function place() {
                var r = bell.getBoundingClientRect(), w = Math.min(380, window.innerWidth - 24);
                panel.style.width = w + 'px';
                panel.style.top = Math.round(r.bottom + 10) + 'px';
                // Fixed-height panel (480px, less on short windows); the list scrolls inside it.
                panel.style.maxHeight = Math.max(200, Math.min(480, Math.round(window.innerHeight - r.bottom - 22))) + 'px';
                panel.style.left = Math.round(Math.max(12, Math.min(r.right - w + 14, window.innerWidth - w - 12))) + 'px';
            }
            function isOpen() { return !panel.hidden; }
            function toggle(open) {
                panel.hidden = !open; bell.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open) { place(); if (!count.hidden) post('wpmm_bell_seen').then(function () { count.hidden = true; }); }
            }
            function refresh() { post('wpmm_bell_fetch').then(function (r) { if (r && r.success) { render(r.data); window.wpmmAnnounce(r.data.items); } }).catch(function () {}); }
            bell.addEventListener('click', function (e) { e.stopPropagation(); toggle(!isOpen()); });
            document.addEventListener('click', function (e) { if (isOpen() && !panel.contains(e.target) && !bell.contains(e.target)) toggle(false); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && isOpen()) { toggle(false); bell.focus(); } });
            window.addEventListener('resize', function () { if (isOpen()) place(); });
            window.addEventListener('scroll', function () { if (isOpen()) place(); }, {passive: true});
            refresh(); setInterval(function () { if (document.visibilityState !== 'hidden') refresh(); }, 45000);
            document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') refresh(); });
        })();
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }
}
