<?php
namespace SentientAi;

defined('ABSPATH') || exit;

/**
 * First-run setup. Works with no API key: build answers from the site's own
 * content, try them in a preview, switch the chat widget on. An AI key is an
 * optional last step.
 */
class Setup_Wizard {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_setup_page']);
        add_action('admin_init', [__CLASS__, 'maybe_redirect_after_activation']);
        add_action('admin_notices', [__CLASS__, 'setup_notice']);
        add_action('wp_dashboard_setup', [__CLASS__, 'add_dashboard_checklist']);
        add_action('admin_post_sentientai_setup_import', [__CLASS__, 'handle_import']);
        add_action('admin_post_sentientai_setup_remove', [__CLASS__, 'handle_remove']);
        add_action('admin_post_sentientai_setup_widget', [__CLASS__, 'handle_widget']);
        add_action('wp_ajax_sentientai_setup_preview', [__CLASS__, 'ajax_preview']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_preview_script']);
    }

    public static function add_setup_page() {
        // Menu registration now handled by Admin_UI grouped pages
    }

    public static function setup_url($args = []) {
        $url = admin_url('admin.php?page=sentientai-setup-usage&sub_tab=setup');
        return $args ? add_query_arg($args, $url) : $url;
    }

    /**
     * One redirect to the setup screen right after the plugin is activated.
     */
    public static function maybe_redirect_after_activation() {
        if (!get_transient('sentient_ai_do_welcome')) {
            return;
        }
        delete_transient('sentient_ai_do_welcome');
        if (wp_doing_ajax() || is_network_admin() || !current_user_can('manage_options')) {
            return;
        }
        wp_safe_redirect(self::setup_url());
        exit;
    }

    public static function get_setup_status() {
        $has_faqs   = Site_Brain::faq_count() > 0;
        $is_enabled = (bool) get_option('sentient_ai_assistant_enabled');
        $has_key    = Site_Brain::has_any_ai_key();

        return [
            'content'  => $has_faqs,
            'preview'  => (bool) get_option('sentient_ai_setup_previewed'),
            'enabled'  => $is_enabled,
            'api_key'  => $has_key,
            // Done means the chat is live and has something to answer with.
            'all_done' => $is_enabled && ($has_faqs || $has_key),
        ];
    }

    public static function setup_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'sentientai-') === false) {
            return;
        }
        if (isset($_GET['sub_tab']) && 'setup' === sanitize_key(wp_unslash($_GET['sub_tab']))) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return; // Already on the setup screen.
        }

        $status = self::get_setup_status();
        if ($status['all_done']) {
            return;
        }
        ?>
        <div class="notice notice-info is-dismissible" style="border-left-color:#6366f1;">
            <p style="font-size:14px;font-weight:600;margin:10px 0 4px;">
                <?php esc_html_e('Your chatbot is not live yet. It takes about a minute and needs no API key.', 'sentient-ai'); ?>
            </p>
            <p style="margin:4px 0 10px;">
                <a href="<?php echo esc_url(self::setup_url()); ?>" class="button button-primary" style="background:#6366f1;border-color:#6366f1;">
                    <?php esc_html_e('Set up my chatbot', 'sentient-ai'); ?>
                </a>
            </p>
        </div>
        <?php
    }

    public static function add_dashboard_checklist() {
        if (!current_user_can('manage_options')) {
            return;
        }
        wp_add_dashboard_widget(
            'sentientai_setup_checklist',
            __('Sentient AI Setup', 'sentient-ai'),
            [__CLASS__, 'render_dashboard_widget']
        );
    }

    private static function checklist_steps() {
        return [
            'content' => __('Build answers from my site', 'sentient-ai'),
            'preview' => __('Try a question in the preview', 'sentient-ai'),
            'enabled' => __('Turn on the chat widget', 'sentient-ai'),
        ];
    }

    public static function render_dashboard_widget() {
        $status = self::get_setup_status();

        if ($status['all_done']) {
            echo '<p style="color:#10b981;font-weight:600;">' . esc_html__('Your chatbot is live.', 'sentient-ai') . '</p>';
            echo '<p><a href="' . esc_url(self::setup_url()) . '" style="color:#6366f1;text-decoration:none;font-weight:600;">' . esc_html__('View setup →', 'sentient-ai') . '</a></p>';
            return;
        }
        ?>
        <ul style="margin:0;padding:0;">
            <?php foreach (self::checklist_steps() as $key => $label) : ?>
                <li style="list-style:none;padding:6px 0;display:flex;align-items:center;gap:8px;font-size:13px;">
                    <?php if ($status[$key]) : ?>
                        <span style="color:#10b981;font-weight:700;">&#10003;</span>
                        <span style="color:#64748b;text-decoration:line-through;"><?php echo esc_html($label); ?></span>
                    <?php else : ?>
                        <span style="color:#f59e0b;font-weight:700;">&#9679;</span>
                        <strong><?php echo esc_html($label); ?></strong>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <p style="margin:8px 0 0;text-align:right;">
            <a href="<?php echo esc_url(self::setup_url()); ?>" style="color:#6366f1;text-decoration:none;font-weight:600;font-size:13px;">
                <?php esc_html_e('Open setup →', 'sentient-ai'); ?>
            </a>
        </p>
        <?php
    }

    // ---------------------------------------------------------------- actions

    private static function guard($action) {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }
        check_admin_referer($action);
    }

    public static function handle_import() {
        self::guard('sentientai_setup_import');
        $result = Site_Brain::import_site_content();
        wp_safe_redirect(self::setup_url([
            'sai_imported' => (int) $result['created'],
            'sai_skipped'  => (int) $result['skipped'],
        ]));
        exit;
    }

    public static function handle_remove() {
        self::guard('sentientai_setup_remove');
        $removed = Site_Brain::remove_imported();
        wp_safe_redirect(self::setup_url(['sai_removed' => (int) $removed]));
        exit;
    }

    public static function handle_widget() {
        self::guard('sentientai_setup_widget');
        $on = isset($_POST['enable']) && '1' === sanitize_text_field(wp_unslash($_POST['enable']));
        update_option('sentient_ai_assistant_enabled', $on ? 1 : 0);
        wp_safe_redirect(self::setup_url(['sai_widget' => $on ? 'on' : 'off']));
        exit;
    }

    public static function ajax_preview() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('forbidden', 403);
        }
        check_ajax_referer('sentientai_setup_preview', 'nonce');

        $question = isset($_POST['question']) ? sanitize_text_field(wp_unslash($_POST['question'])) : '';
        $match = Site_Brain::match($question);
        update_option('sentient_ai_setup_previewed', 1);

        if ($match) {
            wp_send_json_success([
                'found'      => true,
                'answer'     => $match['content'],
                'source'     => $match['title'],
                'confidence' => $match['confidence'],
            ]);
        }
        wp_send_json_success([
            'found'  => false,
            'answer' => Site_Brain::no_answer_message(),
        ]);
    }

    public static function enqueue_preview_script($hook) {
        if (empty($_GET['page']) || 'sentientai-setup-usage' !== sanitize_key(wp_unslash($_GET['page']))) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        $version = defined('SENTIENTAI_ASSISTANT_VERSION') ? SENTIENTAI_ASSISTANT_VERSION : '1.0';
        wp_register_script('sentientai-setup-preview', '', [], $version, true);
        wp_enqueue_script('sentientai-setup-preview');
        wp_localize_script('sentientai-setup-preview', 'sentientaiSetup', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('sentientai_setup_preview'),
            'asking'  => __('Looking…', 'sentient-ai'),
            'source'  => __('From:', 'sentient-ai'),
        ]);
        $js = <<<'JS'
(function () {
  var form = document.getElementById('sai-preview-form');
  if (!form || typeof sentientaiSetup === 'undefined') { return; }
  var input = document.getElementById('sai-preview-q');
  var out = document.getElementById('sai-preview-out');
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var q = input.value.trim();
    if (!q) { return; }
    out.textContent = sentientaiSetup.asking;
    var body = new URLSearchParams({ action: 'sentientai_setup_preview', nonce: sentientaiSetup.nonce, question: q });
    fetch(sentientaiSetup.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        out.textContent = '';
        var answer = document.createElement('p');
        answer.style.margin = '0 0 6px';
        answer.textContent = (r && r.data && r.data.answer) || '';
        out.appendChild(answer);
        if (r && r.data && r.data.found) {
          var src = document.createElement('p');
          src.style.cssText = 'margin:0;color:#64748b;font-size:12px;';
          src.textContent = sentientaiSetup.source + ' ' + r.data.source;
          out.appendChild(src);
        }
      })
      .catch(function () { out.textContent = ''; });
  });
})();
JS;
        wp_add_inline_script('sentientai-setup-preview', $js);
    }

    // ------------------------------------------------------------------- page

    public static function render_setup_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'sentient-ai'));
        }

        $status        = self::get_setup_status();
        $faq_count     = Site_Brain::faq_count();
        $imported      = Site_Brain::imported_count();
        $settings_url  = admin_url('admin.php?page=sentientai-settings');
        $faqs_url      = admin_url('edit.php?post_type=sentient_ai_faq');
        $logs_url      = admin_url('admin.php?page=sentientai-analytics&sub_tab=logs');
        $post_url      = esc_url(admin_url('admin-post.php'));

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only result flags after a redirect.
        $flag_imported = isset($_GET['sai_imported']) ? absint($_GET['sai_imported']) : null;
        $flag_skipped  = isset($_GET['sai_skipped']) ? absint($_GET['sai_skipped']) : 0;
        $flag_removed  = isset($_GET['sai_removed']) ? absint($_GET['sai_removed']) : null;
        $flag_widget   = isset($_GET['sai_widget']) ? sanitize_key(wp_unslash($_GET['sai_widget'])) : '';
        // phpcs:enable
        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1><?php esc_html_e('Get your chatbot running', 'sentient-ai'); ?></h1>
                    <p><?php esc_html_e('Three steps, about a minute. No account and no API key.', 'sentient-ai'); ?></p>
                </div>
            </div>

            <?php if (null !== $flag_imported) : ?>
                <div class="notice notice-success inline"><p>
                    <?php
                    if ($flag_imported > 0) {
                        /* translators: %d: number of answers created */
                        printf(esc_html(_n('%d answer was built from your site content.', '%d answers were built from your site content.', $flag_imported, 'sentient-ai')), (int) $flag_imported);
                    } else {
                        esc_html_e('Nothing new to add. Your pages already have answers, or they have too little text.', 'sentient-ai');
                    }
                    ?>
                </p></div>
            <?php endif; ?>
            <?php if (null !== $flag_removed) : ?>
                <div class="notice notice-success inline"><p>
                    <?php /* translators: %d: number of answers removed */ printf(esc_html(_n('%d imported answer was removed.', '%d imported answers were removed.', $flag_removed, 'sentient-ai')), (int) $flag_removed); ?>
                </p></div>
            <?php endif; ?>
            <?php if ('on' === $flag_widget) : ?>
                <div class="notice notice-success inline"><p><?php esc_html_e('The chat widget is on. Open your site to see it in the corner of the page.', 'sentient-ai'); ?></p></div>
            <?php elseif ('off' === $flag_widget) : ?>
                <div class="notice notice-success inline"><p><?php esc_html_e('The chat widget is off.', 'sentient-ai'); ?></p></div>
            <?php endif; ?>

            <div class="sai-card">
                <div class="sai-card-hdr"><div>
                    <h2><?php esc_html_e('1. Build answers from your site', 'sentient-ai'); ?></h2>
                    <p><?php esc_html_e('Reads your published pages, posts and products and turns each into an answer the chatbot can give. It runs on your server. Nothing is sent anywhere.', 'sentient-ai'); ?></p>
                </div></div>
                <div class="sai-card-body">
                    <p>
                        <?php
                        /* translators: %d: number of answers */
                        printf(esc_html(_n('You have %d answer.', 'You have %d answers.', $faq_count, 'sentient-ai')), (int) $faq_count);
                        ?>
                        <a href="<?php echo esc_url($faqs_url); ?>"><?php esc_html_e('Review or edit them', 'sentient-ai'); ?></a>
                    </p>
                    <form method="post" action="<?php echo $post_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>" style="display:inline-block;margin-right:8px;">
                        <input type="hidden" name="action" value="sentientai_setup_import" />
                        <?php wp_nonce_field('sentientai_setup_import'); ?>
                        <button type="submit" class="sai-btn sai-btn-primary">
                            <?php echo $faq_count ? esc_html__('Add answers from new content', 'sentient-ai') : esc_html__('Build my chatbot from my site', 'sentient-ai'); ?>
                        </button>
                    </form>
                    <?php if ($imported > 0) : ?>
                        <form method="post" action="<?php echo $post_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" style="display:inline-block;">
                            <input type="hidden" name="action" value="sentientai_setup_remove" />
                            <?php wp_nonce_field('sentientai_setup_remove'); ?>
                            <button type="submit" class="button"><?php esc_html_e('Remove the imported answers', 'sentient-ai'); ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($flag_skipped > 0) : ?>
                        <p style="color:#64748b;font-size:13px;">
                            <?php /* translators: %d: number of items skipped */ printf(esc_html(_n('%d item was skipped because it has too little text.', '%d items were skipped because they have too little text.', $flag_skipped, 'sentient-ai')), (int) $flag_skipped); ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr"><div>
                    <h2><?php esc_html_e('2. Try it', 'sentient-ai'); ?></h2>
                    <p><?php esc_html_e('Ask a question a visitor might ask. You see the same answer they would.', 'sentient-ai'); ?></p>
                </div></div>
                <div class="sai-card-body">
                    <?php if (!$faq_count) : ?>
                        <p style="color:#64748b;"><?php esc_html_e('Build your answers first, then try a question here.', 'sentient-ai'); ?></p>
                    <?php else : ?>
                        <form id="sai-preview-form" style="display:flex;gap:8px;max-width:560px;">
                            <input type="text" id="sai-preview-q" class="regular-text" style="flex:1;" placeholder="<?php esc_attr_e('For example: What are your opening hours?', 'sentient-ai'); ?>" />
                            <button type="submit" class="button button-primary"><?php esc_html_e('Ask', 'sentient-ai'); ?></button>
                        </form>
                        <div id="sai-preview-out" aria-live="polite" style="margin-top:12px;max-width:560px;padding:12px;background:#f8fafc;border-radius:8px;min-height:20px;"></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr"><div>
                    <h2><?php esc_html_e('3. Turn on the chat widget', 'sentient-ai'); ?></h2>
                    <p><?php esc_html_e('Shows a chat button in the corner of every page. You can also place [sentient_ai_chat] on one page instead.', 'sentient-ai'); ?></p>
                </div></div>
                <div class="sai-card-body">
                    <form method="post" action="<?php echo $post_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
                        <input type="hidden" name="action" value="sentientai_setup_widget" />
                        <input type="hidden" name="enable" value="<?php echo $status['enabled'] ? '0' : '1'; ?>" />
                        <?php wp_nonce_field('sentientai_setup_widget'); ?>
                        <?php if ($status['enabled']) : ?>
                            <span class="sai-badge green"><?php esc_html_e('On', 'sentient-ai'); ?></span>
                            <button type="submit" class="button" style="margin-left:8px;"><?php esc_html_e('Turn off', 'sentient-ai'); ?></button>
                        <?php else : ?>
                            <button type="submit" class="sai-btn sai-btn-primary"><?php esc_html_e('Turn on the widget', 'sentient-ai'); ?></button>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <?php if ($status['all_done']) : ?>
                <div class="sai-card" style="border-left:4px solid #10b981;border-radius:12px;">
                    <div class="sai-card-body">
                        <strong><?php esc_html_e('Your chatbot is live.', 'sentient-ai'); ?></strong>
                        <a href="<?php echo esc_url($logs_url); ?>"><?php esc_html_e('See what visitors ask', 'sentient-ai'); ?></a>
                    </div>
                </div>
            <?php endif; ?>

            <div class="sai-card">
                <div class="sai-card-hdr"><div>
                    <h2><?php esc_html_e('Optional: AI-written answers', 'sentient-ai'); ?></h2>
                </div></div>
                <div class="sai-card-body">
                    <p><?php esc_html_e('The chatbot above answers only from your own content. If you want it to write answers in its own words, you can connect an AI provider with your own API key (OpenAI, Claude, Gemini, OpenRouter or Hugging Face). The provider bills you directly, and your visitors\' questions are then sent to that provider. You can skip this.', 'sentient-ai'); ?></p>
                    <p><a href="<?php echo esc_url($settings_url . '&tab=providers'); ?>" class="button">
                        <?php echo $status['api_key'] ? esc_html__('Manage AI provider', 'sentient-ai') : esc_html__('Connect an AI provider', 'sentient-ai'); ?>
                    </a></p>
                </div>
            </div>
        </div>
        <?php
    }
}
