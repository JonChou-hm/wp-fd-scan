<?php

namespace SoftminalCache\App\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The "Quick question before you go" box on the Plugins screen. Clicking Deactivate on our row opens
 * it; "Skip and deactivate" sends nothing, "Send and deactivate" sends the chosen reason to
 * softminal.com (the same endpoint and reason list as ImageCraft and B2B Suite, so answers compare
 * across Softminal plugins). Nothing is ever sent without that click, and a slow or failed send never
 * keeps the plugin active: the page moves on to the real deactivate link after 2.5 seconds at most.
 *
 * WordPress has no hook before Delete (only uninstall, with no screen), and a plugin must be
 * deactivated before it can be deleted, so this one box covers both.
 */
final class DeactivationSurvey
{
    const ENDPOINT = 'https://softminal.com/wp-json/softminal/v1/feedback';

    /** The slug the Softminal feedback API files answers under. */
    const SLUG = 'softminal-cache';

    /** Must match the Softminal feedback API's list. */
    const REASONS = ['no_longer', 'better_found', 'not_working', 'temporary', 'too_complex', 'other'];

    const MAX_MESSAGE = 2000;

    public function init(): void
    {
        add_action('current_screen', [$this, 'maybeHook']);
    }

    /** @param mixed $screen */
    public function maybeHook($screen): void
    {
        if (!$screen instanceof \WP_Screen || !in_array($screen->id, ['plugins', 'plugins-network'], true)) {
            return;
        }
        if (!current_user_can('activate_plugins')) {
            return;
        }
        add_action('admin_footer', [$this, 'render']);
    }

    /**
     * The answer to send, or null when the reason is not one of ours.
     *
     * @param array<string, mixed> $params
     * @param array{site: string, plugin: string, wp: string, php: string} $env
     * @return array<string, string>|null
     */
    public static function payload(array $params, array $env): ?array
    {
        $reason = is_string($params['reason'] ?? null) ? $params['reason'] : '';
        if (!in_array($reason, self::REASONS, true)) {
            return null;
        }
        $message = is_string($params['message'] ?? null) ? sanitize_textarea_field($params['message']) : '';
        if (function_exists('mb_substr')) {
            $message = mb_substr($message, 0, self::MAX_MESSAGE);
        } else {
            $message = substr($message, 0, self::MAX_MESSAGE);
        }

        return [
            'plugin_slug'    => self::SLUG,
            'action'         => 'deactivate',
            'reason'         => $reason,
            'message'        => $message,
            'site_url'       => $env['site'],
            'plugin_version' => substr($env['plugin'], 0, 32),
            'wp_version'     => substr($env['wp'], 0, 32),
            'php_version'    => substr($env['php'], 0, 32),
        ];
    }

    /** @param array<string, string> $payload True only when softminal.com took it (2xx). */
    public static function send(array $payload): bool
    {
        /**
         * Filters where deactivation feedback goes. Return '' to send nothing.
         *
         * @param string $endpoint
         */
        $endpoint = (string) apply_filters('softminal_cache_feedback_endpoint', self::ENDPOINT);
        if ($endpoint === '' || !wp_http_validate_url($endpoint)) {
            return false;
        }

        $response = wp_remote_post($endpoint, [
            'timeout'    => 5,
            'headers'    => ['Content-Type' => 'application/json'],
            'body'       => (string) wp_json_encode($payload),
            'user-agent' => 'SoftminalCache/' . SOFTMINAL_CACHE_VERSION,
        ]);
        if (is_wp_error($response)) {
            return false;
        }
        $code = (int) wp_remote_retrieve_response_code($response);

        return $code >= 200 && $code < 300;
    }

    /** @return array<int, array{id: string, label: string, placeholder?: string, tip?: string}> */
    private static function reasons(): array
    {
        return [
            ['id' => 'temporary', 'label' => __('I am turning it off for a short time', 'softminal-cache')],
            [
                'id'          => 'not_working',
                'label'       => __('It did not work or broke something', 'softminal-cache'),
                'placeholder' => __('What went wrong? (optional)', 'softminal-cache'),
                'tip'         => __('Tip: Safe Mode turns off all optimisations in one click and keeps the cache working. You can also ask us for help, it is free.', 'softminal-cache'),
            ],
            [
                'id'          => 'better_found',
                'label'       => __('I found a better plugin', 'softminal-cache'),
                'placeholder' => __('Which plugin? (optional)', 'softminal-cache'),
            ],
            [
                'id'          => 'too_complex',
                'label'       => __('I did not know how to use it', 'softminal-cache'),
                'placeholder' => __('What were you trying to do? (optional)', 'softminal-cache'),
            ],
            ['id' => 'no_longer', 'label' => __('I do not need it any more', 'softminal-cache')],
            [
                'id'          => 'other',
                'label'       => __('Something else', 'softminal-cache'),
                'placeholder' => __('Please tell us more (optional)', 'softminal-cache'),
            ],
        ];
    }

    public function render(): void
    {
        wp_register_style('softminal-cache-deactivate', false, [], SOFTMINAL_CACHE_VERSION);
        wp_enqueue_style('softminal-cache-deactivate');
        wp_add_inline_style('softminal-cache-deactivate', self::css());

        wp_register_script('softminal-cache-deactivate', false, [], SOFTMINAL_CACHE_VERSION, true);
        wp_enqueue_script('softminal-cache-deactivate');
        wp_localize_script('softminal-cache-deactivate', 'softminalCacheDeactivate', [
            'plugin'  => SOFTMINAL_CACHE_PLUGIN_BASE,
            'restUrl' => esc_url_raw(rest_url(SOFTMINAL_CACHE_API_NAMESPACE . '/feedback/deactivation')),
            'nonce'   => wp_create_nonce('wp_rest'),
        ]);
        wp_add_inline_script('softminal-cache-deactivate', self::js());

        $support = 'https://support.softminal.com';
        ?>
        <div id="smc-deact" class="smc-deact" hidden>
            <div class="smc-deact__overlay" data-smc-close></div>
            <div class="smc-deact__box" role="dialog" aria-modal="true" aria-labelledby="smc-deact-title">
                <button type="button" class="smc-deact__x" data-smc-close aria-label="<?php echo esc_attr__('Close', 'softminal-cache'); ?>">&times;</button>
                <h2 id="smc-deact-title"><?php echo esc_html__('Quick question before you go', 'softminal-cache'); ?></h2>
                <p class="smc-deact__sub"><?php echo esc_html__('Why are you turning off Softminal Cache? Your answer helps us make it better.', 'softminal-cache'); ?></p>
                <div class="smc-deact__reasons">
                    <?php foreach (self::reasons() as $reason) : ?>
                        <label class="smc-deact__reason">
                            <input type="radio" name="smc_deact_reason" value="<?php echo esc_attr($reason['id']); ?>">
                            <span><?php echo esc_html($reason['label']); ?></span>
                        </label>
                        <?php if (isset($reason['placeholder'])) : ?>
                            <div class="smc-deact__detail" data-for="<?php echo esc_attr($reason['id']); ?>" hidden>
                                <?php if (isset($reason['tip'])) : ?>
                                    <p class="smc-deact__tip"><?php echo esc_html($reason['tip']); ?> <a href="<?php echo esc_url($support); ?>" target="_blank" rel="noopener"><?php echo esc_html__('Get free help', 'softminal-cache'); ?></a></p>
                                <?php endif; ?>
                                <textarea rows="2" maxlength="<?php echo (int) self::MAX_MESSAGE; ?>" placeholder="<?php echo esc_attr($reason['placeholder']); ?>"></textarea>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <p class="smc-deact__privacy"><?php echo esc_html__('"Send" shares your answer, your site address and the WordPress, PHP and plugin versions with softminal.com. "Skip" sends nothing.', 'softminal-cache'); ?></p>
                <div class="smc-deact__actions">
                    <button type="button" class="smc-deact__skip" data-smc-skip><?php echo esc_html__('Skip and deactivate', 'softminal-cache'); ?></button>
                    <button type="button" class="smc-deact__send" data-smc-send disabled><?php echo esc_html__('Send and deactivate', 'softminal-cache'); ?></button>
                </div>
            </div>
        </div>
        <?php
    }

    private static function css(): string
    {
        return <<<'CSS'
.smc-deact{position:fixed;inset:0;z-index:100100;display:flex;align-items:center;justify-content:center;padding:16px}
.smc-deact[hidden]{display:none}
.smc-deact__overlay{position:absolute;inset:0;background:rgba(3,25,17,.55)}
.smc-deact__box{position:relative;width:100%;max-width:480px;max-height:calc(100vh - 32px);overflow:auto;background:#fff;border-radius:16px;padding:28px;box-shadow:0 24px 60px rgba(0,0,0,.25);font-size:14px;color:#14201a}
.smc-deact__box h2{margin:0 28px 6px 0;font-size:19px;line-height:1.3;color:#033b28}
.smc-deact__sub{margin:0 0 16px;color:#4a5a52}
.smc-deact__x{position:absolute;top:14px;right:14px;width:32px;height:32px;border:0;border-radius:8px;background:transparent;font-size:22px;line-height:1;color:#4a5a52;cursor:pointer}
.smc-deact__x:hover{background:#eef4f0}
.smc-deact__reasons{display:flex;flex-direction:column;gap:2px}
.smc-deact__reason{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:10px;cursor:pointer}
.smc-deact__reason:hover{background:#f3f7f4}
.smc-deact__reason input{margin:0}
.smc-deact__detail{padding:2px 10px 8px 36px}
.smc-deact__detail[hidden]{display:none}
.smc-deact__detail textarea{width:100%;border:1px solid #cfdcd4;border-radius:8px;padding:8px 10px;font-size:13px;resize:vertical}
.smc-deact__detail textarea:focus{border-color:#19a672;box-shadow:0 0 0 1px #19a672;outline:0}
.smc-deact__tip{margin:0 0 8px;padding:8px 10px;border-radius:8px;background:#eef8f2;color:#0b5e3d;font-size:13px}
.smc-deact__privacy{margin:14px 0 0;font-size:12px;color:#6b7a72}
.smc-deact__actions{display:flex;justify-content:flex-end;gap:8px;margin-top:18px;flex-wrap:wrap}
.smc-deact__actions button{height:38px;padding:0 16px;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer}
.smc-deact__skip{border:1px solid #cfdcd4;background:#fff;color:#14201a}
.smc-deact__skip:hover{background:#f3f7f4}
.smc-deact__send{border:0;background:#033b28;color:#fff}
.smc-deact__send:hover{background:#0b5e3d}
.smc-deact__send:disabled{opacity:.45;cursor:not-allowed}
body.smc-deact-open{overflow:hidden}
CSS;
    }

    private static function js(): string
    {
        return <<<'JS'
(function () {
    var cfg = window.softminalCacheDeactivate || {};
    var modal = document.getElementById('smc-deact');
    var link = cfg.plugin && document.querySelector('tr[data-plugin="' + cfg.plugin + '"] span.deactivate a');
    if (!modal || !link) { return; }
    var href = link.getAttribute('href');
    var send = modal.querySelector('[data-smc-send]');
    var opener = null;

    function open() {
        opener = document.activeElement;
        modal.hidden = false;
        document.body.classList.add('smc-deact-open');
        var first = modal.querySelector('input[type="radio"]');
        if (first) { first.focus(); }
    }
    function close() {
        modal.hidden = true;
        document.body.classList.remove('smc-deact-open');
        if (opener && opener.focus) { opener.focus(); }
    }
    function go() { window.location.href = href; }

    link.addEventListener('click', function (e) { e.preventDefault(); open(); });
    modal.querySelectorAll('[data-smc-close]').forEach(function (el) {
        el.addEventListener('click', function (e) { e.preventDefault(); close(); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) { close(); }
    });
    modal.querySelectorAll('input[name="smc_deact_reason"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            send.disabled = false;
            modal.querySelectorAll('.smc-deact__detail').forEach(function (d) { d.hidden = true; });
            var detail = modal.querySelector('.smc-deact__detail[data-for="' + radio.value + '"]');
            if (detail) { detail.hidden = false; }
        });
    });
    modal.querySelector('[data-smc-skip]').addEventListener('click', function (e) { e.preventDefault(); go(); });
    send.addEventListener('click', function (e) {
        e.preventDefault();
        var checked = modal.querySelector('input[name="smc_deact_reason"]:checked');
        if (!checked) { return; }
        var box = modal.querySelector('.smc-deact__detail[data-for="' + checked.value + '"] textarea');
        send.disabled = true;
        // Never keep the plugin on because the send is slow or failed.
        var done = false;
        function finish() { if (!done) { done = true; go(); } }
        setTimeout(finish, 2500);
        try {
            fetch(cfg.restUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
                body: JSON.stringify({ reason: checked.value, message: box ? box.value : '' })
            }).then(finish, finish);
        } catch (err) { finish(); }
    });
})();
JS;
    }
}
