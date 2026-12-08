<?php
/**
 * Admin page registration + asset enqueue for jsonyo JSON Toolkit.
 *
 * @package Jsonyo
 */

if (!defined('ABSPATH')) {
    exit;
}

class Jsonyo_Admin {

    public function __construct() {
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_filter('plugin_action_links_' . plugin_basename(JSONYO_PLUGIN_FILE), [$this, 'plugin_action_links']);
    }

    /**
     * Register Tools → JSON Toolkit menu page.
     */
    public function register_menu() {
        add_management_page(
            __('JSON Toolkit', 'jsonyo-json-toolkit'),
            __('JSON Toolkit', 'jsonyo-json-toolkit'),
            'manage_options',
            'jsonyo-toolkit',
            [$this, 'render_page']
        );
    }

    /**
     * Enqueue scripts + styles only on our admin page.
     */
    public function enqueue_assets($hook) {
        if ($hook !== 'tools_page_jsonyo-toolkit') {
            return;
        }
        wp_enqueue_script(
            'jsonyo-engine',
            JSONYO_PLUGIN_URL . 'assets/engine.js',
            [],
            JSONYO_VERSION,
            true
        );
        wp_enqueue_script(
            'jsonyo-admin',
            JSONYO_PLUGIN_URL . 'assets/admin.js',
            ['jsonyo-engine'],
            JSONYO_VERSION,
            true
        );
        wp_enqueue_style(
            'jsonyo-admin',
            JSONYO_PLUGIN_URL . 'assets/admin.css',
            [],
            JSONYO_VERSION
        );
    }

    /**
     * Render the admin page shell. JS handles all interactivity.
     */
    public function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'jsonyo-json-toolkit'));
        }
        ?>
        <div class="wrap jy-wrap">
          <header class="jy-head">
            <div class="jy-brand">
              <img class="jy-logo-img" src="<?php echo esc_url(JSONYO_PLUGIN_URL . 'assets/icon.png'); ?>" alt="" width="40" height="40">
              <div>
                <h1 class="jy-wordmark">jsonyo · JSON Toolkit</h1>
                <p class="jy-tagline"><?php esc_html_e('Format · validate · query · stats · diff · minify. Zero data leaves your browser.', 'jsonyo-json-toolkit'); ?></p>
              </div>
            </div>
            <a class="jy-link" href="https://voiddo.com/wordpress/jsonyo/" target="_blank" rel="noopener noreferrer">docs ↗</a>
          </header>

          <nav class="jy-tabs" role="tablist">
            <button class="jy-tab is-active" data-tab="format" role="tab"><?php esc_html_e('format', 'jsonyo-json-toolkit'); ?></button>
            <button class="jy-tab" data-tab="validate" role="tab"><?php esc_html_e('validate', 'jsonyo-json-toolkit'); ?></button>
            <button class="jy-tab" data-tab="query" role="tab"><?php esc_html_e('query', 'jsonyo-json-toolkit'); ?></button>
            <button class="jy-tab" data-tab="diff" role="tab"><?php esc_html_e('diff', 'jsonyo-json-toolkit'); ?></button>
            <button class="jy-tab" data-tab="stats" role="tab"><?php esc_html_e('stats', 'jsonyo-json-toolkit'); ?></button>
          </nav>

          <main class="jy-main">
            <section class="jy-pane is-visible" data-pane="single">
              <div class="jy-toolbar">
                <div class="jy-status" id="status" aria-live="polite"><?php esc_html_e('paste JSON to start', 'jsonyo-json-toolkit'); ?></div>
                <div class="jy-actions">
                  <button class="jy-btn" id="btn-format"><?php esc_html_e('format', 'jsonyo-json-toolkit'); ?></button>
                  <button class="jy-btn jy-btn-ghost" id="btn-minify"><?php esc_html_e('minify', 'jsonyo-json-toolkit'); ?></button>
                  <button class="jy-btn jy-btn-ghost" id="btn-copy"><?php esc_html_e('copy', 'jsonyo-json-toolkit'); ?></button>
                  <button class="jy-btn jy-btn-ghost" id="btn-clear"><?php esc_html_e('clear', 'jsonyo-json-toolkit'); ?></button>
                </div>
              </div>
              <textarea id="input" class="jy-input" spellcheck="false" placeholder='{"paste": "your JSON here"}'></textarea>
              <div class="jy-query-bar" id="query-bar" hidden>
                <label for="query-input" class="jy-query-label">$.</label>
                <input type="text" id="query-input" class="jy-query-input" spellcheck="false" placeholder="users[0].name | items[*].id | ..name">
              </div>
              <div class="jy-breadcrumb" id="breadcrumb" hidden></div>
              <div class="jy-output-wrap">
                <pre class="jy-output" id="output" tabindex="0" aria-live="polite"></pre>
              </div>
            </section>

            <section class="jy-pane" data-pane="diff">
              <div class="jy-toolbar">
                <div class="jy-status" id="diff-status" aria-live="polite"><?php esc_html_e('paste two JSONs to compare', 'jsonyo-json-toolkit'); ?></div>
                <div class="jy-actions">
                  <button class="jy-btn" id="btn-diff"><?php esc_html_e('diff', 'jsonyo-json-toolkit'); ?></button>
                  <button class="jy-btn jy-btn-ghost" id="btn-diff-clear"><?php esc_html_e('clear', 'jsonyo-json-toolkit'); ?></button>
                </div>
              </div>
              <div class="jy-diff-grid">
                <div class="jy-diff-cell">
                  <div class="jy-diff-label">A · <?php esc_html_e('before', 'jsonyo-json-toolkit'); ?></div>
                  <textarea id="diff-a" class="jy-input jy-diff-input" spellcheck="false" placeholder='{"name": "v1"}'></textarea>
                </div>
                <div class="jy-diff-cell">
                  <div class="jy-diff-label">B · <?php esc_html_e('after', 'jsonyo-json-toolkit'); ?></div>
                  <textarea id="diff-b" class="jy-input jy-diff-input" spellcheck="false" placeholder='{"name": "v2"}'></textarea>
                </div>
              </div>
              <div class="jy-output-wrap">
                <pre class="jy-output" id="diff-output" tabindex="0" aria-live="polite"></pre>
              </div>
            </section>
          </main>

          <footer class="jy-foot">
            <span class="jy-foot-meta">v<?php echo esc_html(JSONYO_VERSION); ?> · <?php esc_html_e('zero data leaves your browser', 'jsonyo-json-toolkit'); ?></span>
            <a class="jy-foot-link" href="https://voiddo.com/" target="_blank" rel="noopener noreferrer">vøiddo</a>
          </footer>
        </div>
        <?php
    }

    /**
     * Add a "Open Toolkit" link on the Plugins listing page.
     */
    public function plugin_action_links($links) {
        $url = admin_url('tools.php?page=jsonyo-toolkit');
        $link = '<a href="' . esc_url($url) . '">' . esc_html__('Open Toolkit', 'jsonyo-json-toolkit') . '</a>';
        array_unshift($links, $link);
        return $links;
    }
}
