<?php
if (!defined('ABSPATH')) exit;

class WPMM_Support {

    const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];
    const MAX_MESSAGE = 5000;

    public static function init() {
        add_action('admin_post_wpmm_support_create_ticket', [__CLASS__, 'handle_create_ticket']);
        add_action('admin_post_wpmm_support_reply_ticket', [__CLASS__, 'handle_reply_ticket']);
        add_action('wp_ajax_wpmm_support_chat_poll', [__CLASS__, 'ajax_chat_poll']);
        add_action('wp_ajax_wpmm_support_chat_send', [__CLASS__, 'ajax_chat_send']);
        add_action('wp_ajax_wpmm_support_ticket_poll', [__CLASS__, 'ajax_ticket_poll']);
    }

    public static function clean_id($raw) {
        $id = trim((string) (is_scalar($raw) ? $raw : ''));
        return preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $id) ? $id : '';
    }

    protected static function ticket_id_of($t) {
        if (!is_array($t)) return '';
        foreach (['id', 'ticket_id', 'uuid', '_id'] as $k) if (isset($t[$k]) && self::clean_id($t[$k]) !== '') return self::clean_id($t[$k]);
        return '';
    }

    protected static function when($value) {
        $ts = is_numeric($value) ? (int) $value : strtotime((string) $value);
        if (!$ts) return (string) $value;
        return (time() - $ts < DAY_IN_SECONDS) ? human_time_diff($ts, time()) . ' ago' : wp_date('j M Y, H:i', $ts);
    }

    protected static function can($feature) {
        return class_exists('WPMM_Premium_Gate') && WPMM_Premium_Gate::has_access($feature);
    }

    protected static function back($args = []) {
        wp_safe_redirect(add_query_arg(array_merge(['page' => 'wpmm-dashboard', 'view' => 'support'], $args), admin_url('admin.php')));
        exit;
    }

    protected static function plain_text($raw) {
        $text = wp_check_invalid_utf8((string) $raw, true);
        $text = str_replace("\0", '', $text);
        $text = preg_replace('/[\x01-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
        return str_replace(["\r\n", "\r"], "\n", (string) $text);
    }

    protected static function clean_message($raw) {
        return mb_substr(trim(self::plain_text(wp_unslash((string) $raw))), 0, self::MAX_MESSAGE);
    }

    public static function handle_create_ticket() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_support_create_ticket');
        if (!self::can('support_tickets')) self::back(['support_error' => rawurlencode('Support tickets are available on the Pro and Agency plans.')]);

        $subject  = mb_substr(trim(sanitize_text_field(wp_unslash($_POST['subject'] ?? ''))), 0, 150);
        $message  = self::clean_message(isset($_POST['message']) ? sanitize_text_field(wp_unslash($_POST['message'])) : '');
        $priority = sanitize_key($_POST['priority'] ?? 'normal');
        if (!isset(self::PRIORITIES[$priority])) $priority = 'normal';
        if ($subject === '' || $message === '') self::back(['support_error' => rawurlencode('Please enter a subject and a message.')]);

        $payload = ['subject' => $subject, 'message' => $message, 'priority' => $priority];
        if (!empty($_POST['include_diagnostics'])) {
            $payload['diagnostics'] = [
                'plugin_version' => defined('WPMM_VERSION') ? WPMM_VERSION : '',
                'wp_version'     => get_bloginfo('version'),
                'php_version'    => PHP_VERSION,
                'plan'           => '',
            ];
        }
        $user = wp_get_current_user();
        $payload['contact_name'] = $user->display_name;

        $res = WPMM_License::api_request('/support/tickets/create', $payload);
        if (is_wp_error($res)) self::back(['support_error' => rawurlencode($res->get_error_message())]);
        $id = self::ticket_id_of($res['ticket'] ?? []);
        self::back($id !== '' ? ['ticket' => $id, 'support_created' => 1] : ['support_created' => 1]);
    }

    public static function handle_reply_ticket() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_support_reply_ticket');
        $ticket_id = self::clean_id(sanitize_text_field(wp_unslash($_POST['ticket_id'] ?? '')));
        if (!self::can('support_tickets')) self::back(['support_error' => rawurlencode('Support tickets are available on the Pro and Agency plans.')]);
        $message = self::clean_message(isset($_POST['message']) ? sanitize_text_field(wp_unslash($_POST['message'])) : '');
        if ($ticket_id === '' || $message === '') self::back(['ticket' => $ticket_id, 'support_error' => rawurlencode('Please write a reply.')]);

        $res = WPMM_License::api_request('/support/tickets/reply', ['ticket_id' => $ticket_id, 'message' => $message]);
        if (is_wp_error($res)) self::back(['ticket' => $ticket_id, 'support_error' => rawurlencode($res->get_error_message())]);
        self::back(['ticket' => $ticket_id, 'support_replied' => 1]);
    }

    protected static function chat_plan_guard() {
        if (!self::can('live_chat')) wp_send_json_error(['message' => 'Live chat is available on the Agency plan.', 'locked' => true], 403);
    }

    protected static function shape_messages($messages) {
        $out = [];
        foreach ((array) $messages as $m) {
            if (!is_array($m)) continue;
            $out[] = [
                'id'          => self::clean_id($m['id'] ?? ''),
                'author_type' => in_array(($m['author_type'] ?? ''), ['agent', 'system'], true) ? $m['author_type'] : 'customer',
                'author_name' => sanitize_text_field((string) ($m['author_name'] ?? '')),
                'body'        => mb_substr(self::plain_text($m['body'] ?? ''), 0, self::MAX_MESSAGE * 2),
                'created_at'  => sanitize_text_field((string) ($m['created_at'] ?? '')),
            ];
        }
        return $out;
    }

    public static function ajax_chat_poll() {
        check_ajax_referer('wpmm_support_chat', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Permission denied'], 403);
        self::chat_plan_guard();
        $since = self::clean_id(sanitize_text_field(wp_unslash($_POST['since_id'] ?? '')));
        $res = WPMM_License::api_request('/support/chat/poll', ['since_id' => preg_match('/^\d+$/', $since) ? (int) $since : $since]);
        if (is_wp_error($res)) wp_send_json_error(['message' => $res->get_error_message()], 502);
        wp_send_json_success([
            'messages'     => self::shape_messages($res['messages'] ?? []),
            'agent_online' => !empty($res['agent_online']),
            'chat_status'  => (($res['chat_status'] ?? 'active') === 'ended') ? 'ended' : 'active',
            'agent_name'   => sanitize_text_field((string) ($res['agent_name'] ?? '')),
        ]);
    }

    public static function ajax_ticket_poll() {
        check_ajax_referer('wpmm_support_ticket', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Permission denied'], 403);
        if (!self::can('support_tickets')) wp_send_json_error(['message' => 'Not included in your plan'], 403);
        $ticket_id = self::clean_id(sanitize_text_field(wp_unslash($_POST['ticket_id'] ?? '')));
        if ($ticket_id === '') wp_send_json_error(['message' => 'Missing ticket'], 400);
        $res = WPMM_License::api_request('/support/tickets/get', ['ticket_id' => $ticket_id]);
        if (is_wp_error($res)) wp_send_json_error(['message' => $res->get_error_message()], 502);
        $out = [];
        foreach (self::shape_messages($res['messages'] ?? []) as $m) { $m['when'] = self::when($m['created_at']); $out[] = $m; }
        wp_send_json_success(['messages' => $out, 'status' => sanitize_key($res['ticket']['status'] ?? 'open')]);
    }

    public static function ajax_chat_send() {
        check_ajax_referer('wpmm_support_chat', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Permission denied'], 403);
        self::chat_plan_guard();
        $message = self::clean_message(isset($_POST['message']) ? sanitize_text_field(wp_unslash($_POST['message'])) : '');
        if ($message === '') wp_send_json_error(['message' => 'Empty message'], 400);
        $user = wp_get_current_user();
        $res = WPMM_License::api_request('/support/chat/send', ['message' => $message, 'contact_name' => $user->display_name]);
        if (is_wp_error($res)) wp_send_json_error(['message' => $res->get_error_message()], 502);
        wp_send_json_success(['messages' => self::shape_messages([$res['message'] ?? []])]);
    }

    protected static function status_pill($status) {
        $map = ['open' => '#B58A45', 'pending' => '#E8B04A', 'resolved' => '#4CC38A', 'closed' => '#A39C90'];
        $c = $map[$status] ?? '#A39C90';
        return '<span class="wpmm-s-639c1fd">' . esc_html(ucfirst($status ?: 'open')) . '</span>';
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;

        if (!self::can('support_tickets')) {
            if (class_exists('WPMM_Premium_Gate')) {
                WPMM_Premium_Gate::render_locked('Support', 'Open support tickets with our team on the Pro plan, or get live chat on the Agency plan.', 'support_tickets');
            }
            return;
        }

        if (isset($_GET['support_error'])) echo '<div class="notice notice-error wpmm-s-2280133"><p>' . esc_html(rawurldecode((string) sanitize_text_field(wp_unslash($_GET['support_error'])))) . '</p></div>';
        if (isset($_GET['support_created'])) echo '<div class="notice notice-success wpmm-s-2280133"><p>Ticket created. Our team has been notified and will reply here and by email.</p></div>';
        if (isset($_GET['support_replied'])) echo '<div class="notice notice-success wpmm-s-2280133"><p>Reply sent.</p></div>';

        $has_chat = self::can('live_chat');
        echo '<div class="wpmm-s-5e0e854">';
        echo '<div class="wpmm-s-3f9f96c">';
        $ticket_id = self::clean_id(sanitize_text_field(wp_unslash($_GET['ticket'] ?? '')));
        if ($ticket_id !== '') self::render_ticket($ticket_id); else self::render_tickets();
        echo '</div>';
        if ($has_chat) {
            echo '<div class="wpmm-s-3f9f96c">'; self::render_chat(); echo '</div>';
        }
        echo '</div>';
        if (!$has_chat && class_exists('WPMM_Plans')) {
            // live chat is an add-on service; nothing shown here in the free plugin
        }
    }

    protected static function render_tickets() {
        $res = WPMM_License::api_request('/support/tickets/list');
        $tickets = is_wp_error($res) ? [] : (array) ($res['tickets'] ?? []);
        ?>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title">Your support tickets</div>
            <?php if (is_wp_error($res)): ?>
                <p class="wpmm2-text-secondary"><?php echo esc_html($res->get_error_message()); ?></p>
            <?php elseif (!$tickets): ?>
                <p class="wpmm2-text-secondary">No tickets yet. Open one below and our team will get back to you.</p>
            <?php else: ?>
                <table class="widefat striped wpmm-s-012333e">
                    <thead><tr><th>Subject</th><th>Status</th><th>Priority</th><th>Updated</th></tr></thead>
                    <tbody>
                    <?php foreach ($tickets as $t): $tid = self::ticket_id_of($t); if ($tid === '') continue; ?>
                        <tr>
                            <td><a href="<?php echo esc_url(add_query_arg(['page' => 'wpmm-dashboard', 'view' => 'support', 'ticket' => $tid], admin_url('admin.php'))); ?>"><strong><?php echo esc_html($t['subject'] ?? ''); ?></strong></a><?php if (!empty($t['unread'])): ?> <span class="wpmm-s-e6b72d5">new reply</span><?php endif; ?></td>
                            <td><?php echo wp_kses(self::status_pill(sanitize_key($t['status'] ?? 'open')), WPMM_Kses::allowed()); ?></td>
                            <td><?php echo esc_html(self::PRIORITIES[sanitize_key($t['priority'] ?? 'normal')] ?? 'Normal'); ?></td>
                            <td><?php echo esc_html(self::when($t['updated_at'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="wpmm2-card">
            <div class="wpmm2-card-title">Open a new ticket</div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_support_create_ticket'); ?>
                <input type="hidden" name="action" value="wpmm_support_create_ticket">
                <p><label>Subject<br><input class="wpmm-s-6d56738" type="text" name="subject" maxlength="150" required></label></p>
                <p><label>Priority<br><select name="priority"><?php foreach (self::PRIORITIES as $k => $l): ?><option value="<?php echo esc_attr($k); ?>" <?php selected($k, 'normal'); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?></select></label></p>
                <p><label>How can we help?<br><textarea name="message" rows="6" maxlength="<?php echo (int) self::MAX_MESSAGE; ?>" required style="width:100%;"></textarea></label></p>
                <p><label><input type="checkbox" name="include_diagnostics" value="1" checked> Include plugin, WordPress and PHP versions (no passwords or personal data)</label></p>
                <button type="submit" class="wpmm2-btn wpmm2-btn-primary">Create ticket</button>
            </form>
        </div>
        <?php
    }

    protected static function render_ticket($ticket_id) {
        $res = WPMM_License::api_request('/support/tickets/get', ['ticket_id' => $ticket_id]);
        $back = add_query_arg(['page' => 'wpmm-dashboard', 'view' => 'support'], admin_url('admin.php'));
        echo '<p><a href="' . esc_url($back) . '">&larr; All tickets</a></p>';
        if (is_wp_error($res)) { echo '<div class="wpmm2-card"><p>' . esc_html($res->get_error_message()) . '</p></div>'; return; }
        $t = (array) ($res['ticket'] ?? []);
        $messages = self::shape_messages($res['messages'] ?? []);
        $agent = sanitize_text_field((string) ($t['assigned_agent']['name'] ?? ''));
        ?>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title"><?php echo esc_html($t['subject'] ?? ''); ?> &nbsp;<?php echo wp_kses(self::status_pill(sanitize_key($t['status'] ?? 'open')), WPMM_Kses::allowed()); ?></div>
            <p class="wpmm2-text-muted-sm">Ticket #<?php echo esc_html($ticket_id); ?><?php echo $agent ? ' &middot; handled by ' . esc_html($agent) : ' &middot; waiting for an agent'; ?></p>
            <div id="wpmm-ticket-msgs">
            <?php foreach ($messages as $m): $is_agent = $m['author_type'] === 'agent'; ?>
                <div data-mid="<?php echo esc_attr($m['id']); ?>" style="margin:10px 0;padding:12px 14px;border-radius:10px;<?php echo $is_agent ? 'background:#f1f5f9;' : 'background:#eff6ff;'; ?>">
                    <div class="wpmm-s-712d9e5"><strong class="wpmm-s-5cfb91b"><?php echo esc_html($m['author_name'] ?: ($is_agent ? 'Support' : 'You')); ?></strong><?php echo $is_agent ? ' &middot; Support team' : ''; ?> &middot; <?php echo esc_html(self::when($m['created_at'])); ?></div>
                    <div class="wpmm-s-157d327"><?php echo esc_html($m['body']); ?></div>
                </div>
            <?php endforeach; ?>
            </div>
        <?php ob_start(); ?>
            (function () {
                var box = document.getElementById('wpmm-ticket-msgs'); if (!box) return;
                var tid = <?php echo wp_json_encode($ticket_id); ?>; window.wpmmCurrentTicket = tid;
                var ajax = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, nonce = <?php echo wp_json_encode(wp_create_nonce('wpmm_support_ticket')); ?>;
                function have(id) { return !!box.querySelector('[data-mid="' + (window.CSS && CSS.escape ? CSS.escape(id) : id) + '"]'); }
                function add(m) {
                    var agent = m.author_type === 'agent';
                    var d = document.createElement('div'); d.setAttribute('data-mid', m.id);
                    d.style.cssText = 'margin:10px 0;padding:12px 14px;border-radius:10px;background:' + (agent ? '#f1f5f9' : '#eff6ff') + ';box-shadow:0 0 0 2px rgba(37,99,235,.25);transition:box-shadow 2s;';
                    var h = document.createElement('div'); h.style.cssText = 'font-size:12px;color:#A39C90;margin-bottom:4px;';
                    var n = document.createElement('strong'); n.style.color = '#0f172a'; n.textContent = m.author_name || (agent ? 'Support' : 'You'); h.appendChild(n);
                    h.appendChild(document.createTextNode((agent ? ' \u00b7 Support team' : '') + ' \u00b7 ' + (m.when || '')));
                    var b = document.createElement('div'); b.style.cssText = 'white-space:pre-wrap;word-break:break-word;'; b.textContent = m.body;
                    d.appendChild(h); d.appendChild(b); box.appendChild(d);
                    setTimeout(function () { d.style.boxShadow = 'none'; }, 2500);
                }
                function poll() {
                    if (document.visibilityState === 'hidden') return;
                    var fd = new FormData(); fd.append('action', 'wpmm_support_ticket_poll'); fd.append('nonce', nonce); fd.append('ticket_id', tid);
                    fetch(ajax, {method: 'POST', body: fd, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (r) {
                        if (!r || !r.success) return;
                        (r.data.messages || []).forEach(function (m) { if (m.id && !have(m.id) && m.author_type !== 'system') add(m); });
                    }).catch(function () {});
                }
                setInterval(poll, 15000);
                document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') poll(); });
            })();
            <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
            <?php if (!in_array($t['status'] ?? '', ['closed'], true)): ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:14px;">
                <?php wp_nonce_field('wpmm_support_reply_ticket'); ?>
                <input type="hidden" name="action" value="wpmm_support_reply_ticket">
                <input type="hidden" name="ticket_id" value="<?php echo esc_attr($ticket_id); ?>">
                <textarea name="message" rows="4" maxlength="<?php echo (int) self::MAX_MESSAGE; ?>" required style="width:100%;" placeholder="Write a reply..."></textarea>
                <p><button type="submit" class="wpmm2-btn wpmm2-btn-primary">Send reply</button></p>
            </form>
            <?php endif; ?>
        </div>
        <?php
    }

    protected static function render_chat() {
        $me = wp_get_current_user();
        ?>
        <div id="wpmm-chat" aria-label="Live chat with support">
            <div class="c-head">
                <div class="c-ava"><span id="wpmm-chat-avatar">S</span><i class="c-dot" id="wpmm-chat-dot"></i></div>
                <div><div class="c-name" id="wpmm-chat-agent">Support team</div><div class="c-sub" id="wpmm-chat-status">Connecting...</div></div>
            </div>
            <div class="c-log" id="wpmm-chat-log" aria-live="polite"><div class="c-empty" id="wpmm-chat-empty">Say hello - our team usually replies within a few minutes during working hours.</div></div>
            <div class="c-ended" id="wpmm-chat-ended">This chat has ended. Send a message to start a new chat.</div>
            <form class="c-input" id="wpmm-chat-form">
                <textarea id="wpmm-chat-input" rows="1" maxlength="<?php echo (int) self::MAX_MESSAGE; ?>" placeholder="Type a message"></textarea>
                <button type="submit" class="c-send" id="wpmm-chat-send" aria-label="Send"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg></button>
            </form>
        </div>
        <?php ob_start(); ?>
        (function () {
            var ajax = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, nonce = <?php echo wp_json_encode(wp_create_nonce('wpmm_support_chat')); ?>;
            var myName = <?php echo wp_json_encode($me->display_name); ?>;
            var log = document.getElementById('wpmm-chat-log'), form = document.getElementById('wpmm-chat-form'), input = document.getElementById('wpmm-chat-input');
            var statusEl = document.getElementById('wpmm-chat-status'), agentEl = document.getElementById('wpmm-chat-agent'), dot = document.getElementById('wpmm-chat-dot'), sendBtn = document.getElementById('wpmm-chat-send');
            var lastId = '', seen = {}, busy = false, lastAuthor = null, lastDay = null, lastTs = 0, pending = [];

            function parse(v) { if (!v) return null; var d = new Date(/^\d{4}-\d\d-\d\d \d\d:\d\d/.test(v) && !/[zZ+]/.test(v) ? v.replace(' ', 'T') + 'Z' : v); return isNaN(d) ? null : d; }
            function dayLabel(d) { var t = new Date(); var y = new Date(); y.setDate(t.getDate() - 1);
                if (d.toDateString() === t.toDateString()) return 'Today'; if (d.toDateString() === y.toDateString()) return 'Yesterday';
                return d.toLocaleDateString(undefined, {day: 'numeric', month: 'short', year: d.getFullYear() === t.getFullYear() ? undefined : 'numeric'}); }
            function hhmm(d) { return d ? d.toLocaleTimeString(undefined, {hour: '2-digit', minute: '2-digit'}) : ''; }
            function nearBottom() { return log.scrollHeight - log.scrollTop - log.clientHeight < 80; }

            function bubble(m, opts) {
                opts = opts || {};
                if (m.id && seen[m.id]) return null;
                if (!opts.mine && m.author_type === 'customer') { var pi = pending.indexOf(m.body); if (pi !== -1) { pending.splice(pi, 1); if (m.id) { seen[m.id] = 1; lastId = m.id; } return null; } }
                if (m.id) { seen[m.id] = 1; lastId = m.id; }
                var empty = document.getElementById('wpmm-chat-empty'); if (empty) empty.remove();
                var stick = nearBottom() || opts.mine;
                if (m.author_type === 'system') {
                    var sd = parse(m.created_at) || new Date(), sl = dayLabel(sd);
                    if (sl !== lastDay) { var dd = document.createElement('div'); dd.className = 'c-day'; var ds = document.createElement('span'); ds.textContent = sl; dd.appendChild(ds); log.appendChild(dd); lastDay = sl; }
                    var sys = document.createElement('div'); sys.className = 'c-sys'; var sp2 = document.createElement('span'); sp2.textContent = m.body; sys.appendChild(sp2); log.appendChild(sys);
                    lastAuthor = null; if (stick) log.scrollTop = log.scrollHeight; return null;
                }
                var mine = m.author_type !== 'agent', d = parse(m.created_at) || new Date();
                var dl = dayLabel(d);
                if (dl !== lastDay) { var day = document.createElement('div'); day.className = 'c-day'; var sp = document.createElement('span'); sp.textContent = dl; day.appendChild(sp); log.appendChild(day); lastDay = dl; lastAuthor = null; }
                var who = (mine ? 'me' : 'them') + '|' + (m.author_name || '');
                var first = who !== lastAuthor || (d.getTime() - lastTs) > 5 * 60000;
                lastAuthor = who; lastTs = d.getTime();
                var row = document.createElement('div'); row.className = 'c-row ' + (mine ? 'me' : 'them') + (first ? ' first' : '');
                var b = document.createElement('div'); b.className = 'c-b';
                if (!mine && first) { var n = document.createElement('div'); n.className = 'c-who'; n.textContent = m.author_name || 'Support'; b.appendChild(n); }
                var t = document.createElement('span'); t.textContent = m.body; b.appendChild(t);
                var meta = document.createElement('span'); meta.className = 'c-meta'; meta.textContent = hhmm(d);
                if (mine) { var tk = document.createElement('span'); tk.className = 'tick'; tk.textContent = opts.pending ? '\u25F7' : '\u2713'; meta.appendChild(tk); }
                b.appendChild(meta); row.appendChild(b); log.appendChild(row);
                if (stick) log.scrollTop = log.scrollHeight;
                return {row: row, bubble: b, tick: meta.querySelector('.tick')};
            }
            function post(action, data) {
                var fd = new FormData(); fd.append('action', action); fd.append('nonce', nonce);
                Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
                return fetch(ajax, {method: 'POST', body: fd, credentials: 'same-origin'}).then(function (r) { return r.json(); });
            }
            function poll() {
                if (busy || document.visibilityState === 'hidden') return; busy = true;
                post('wpmm_support_chat_poll', {since_id: lastId}).then(function (r) {
                    if (r && r.success) {
                        (r.data.messages || []).forEach(function (m) { bubble(m); });
                        document.getElementById('wpmm-chat-ended').classList.toggle('on', r.data.chat_status === 'ended');
                        var on = !!r.data.agent_online; dot.classList.toggle('on', on);
                        statusEl.textContent = on ? 'Online' : 'Away - we will reply as soon as we are back';
                        if (r.data.agent_name) { agentEl.textContent = r.data.agent_name; document.getElementById('wpmm-chat-avatar').textContent = r.data.agent_name.charAt(0).toUpperCase(); }
                    } else { statusEl.textContent = (r && r.data && r.data.message) || 'Chat unavailable'; }
                }).catch(function () { statusEl.textContent = 'Connection problem - retrying...'; }).then(function () { busy = false; });
            }
            function grow() { input.style.height = 'auto'; input.style.height = Math.min(120, input.scrollHeight) + 'px'; }
            function send(text, existing) {
                var view = existing || bubble({author_type: 'customer', author_name: myName, body: text, created_at: new Date().toISOString()}, {mine: true, pending: true});
                pending.push(text);
                sendBtn.disabled = true;
                post('wpmm_support_chat_send', {message: text}).then(function (r) {
                    if (r && r.success) {
                        var m = (r.data.messages || [])[0]; if (m && m.id) { seen[m.id] = 1; lastId = m.id; }
                        var pi = pending.indexOf(text); if (pi !== -1) pending.splice(pi, 1);
                        if (view && view.tick) view.tick.textContent = '\u2713'; view.bubble.classList.remove('failed');
                        var rr = view.bubble.querySelector('.c-retry'); if (rr) rr.remove();
                    } else { fail(view, text, (r && r.data && r.data.message) || 'Not sent'); }
                }).catch(function () { fail(view, text, 'Not sent - check your connection'); }).then(function () { sendBtn.disabled = false; });
            }
            function fail(view, text, msg) {
                view.bubble.classList.add('failed'); if (view.tick) view.tick.textContent = '!';
                if (!view.bubble.querySelector('.c-retry')) { var a = document.createElement('span'); a.className = 'c-retry'; a.textContent = msg + ' - tap to retry'; a.addEventListener('click', function () { a.remove(); send(text, view); }); view.bubble.appendChild(a); }
            }
            input.addEventListener('input', grow);
            input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit')); } });
            form.addEventListener('submit', function (e) { e.preventDefault(); var text = input.value.trim(); if (!text) return; input.value = ''; grow(); document.getElementById('wpmm-chat-ended').classList.remove('on'); send(text); });
            poll(); setInterval(poll, 5000);
        })();
        <?php $wpmm_inline = ob_get_clean(); WPMM_Assets::js((string) $wpmm_inline); ?>
        <?php
    }
}
