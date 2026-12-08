<?php
if (! defined('ABSPATH')) exit;

class FPFHACD_Settings
{

    public static function init()
    {
        add_action('admin_init', array(__CLASS__, 'register_settings'));
        add_action('update_option_fpfhacd_enabled_phrases', array(__CLASS__, 'record_save_time'));
        add_action('add_option_fpfhacd_enabled_phrases',    array(__CLASS__, 'record_save_time'));
        add_action('update_option_fpfhacd_custom_phrases',  array(__CLASS__, 'record_save_time'));
        add_action('update_option_fpfhacd_enabled_hack_phrases', array(__CLASS__, 'record_save_time'));
        add_action('add_option_fpfhacd_enabled_hack_phrases',    array(__CLASS__, 'record_save_time'));
    }

    public static function record_save_time()
    {
        update_option('fpfhacd_settings_saved_ts', time());
    }

    public static function default_phrases()
    {
        return array(
            // ChatGPT / AI HTML artifacts
            'data-testid',
            'data-test-id',
            'data-test',
            'data-turn-id',
            'data-turn',
            'data-scroll-anchor',
            'data-message-id',
            'data-message-author-role',
            'data-message-model-slug',
            'data-turn-start-message',
            'data-start',
            'data-end',
            'data-is-last-node',
            'data-is-only-node',
            // Testing / QA attributes
            'data-qa',
            'data-cy',
            'data-reactroot',
            'data-reactid',
            'data-framer',
            // ChatGPT CSS classes
            'text-token-text-primary',
            'text-token-text-secondary',
            'markdown prose',
            'dark:prose-invert',
            'markdown-new-styling',
            'wrap-break-word',
            'agent-turn',
            'text-message',
            'keyboard-focused:focus-ring',
            'focus-visible:outline-hidden',
            'R6Vx5W_threadScrollVars',
            'has-data-writing-block',
            'pb-25',
            'flex flex-col text-sm',
            '@w-sm/main:',
            '@w-lg/main:',
            '[--thread-content-margin',
            '[--thread-content-max-width',
            'scroll-mt-[calc(var(--header-height)',
            'content-visibility:auto',
            'contain-intrinsic-size',
            // ChatGPT element patterns
            'conversation-turn',
            'data-message-model-slug="gpt',
            // NOTE: bare 'openai', 'gpt-4', 'gpt-5', 'whitespace-pre-wrap', and
            // 'whitespace-normal' were removed from defaults because they appear
            // in ordinary content/themes and caused false positives. They can be
            // re-added as Custom Phrases per-site if needed.
            // Claude (Anthropic) HTML artifacts — verified from real paste captures
            'font-claude-response-body',
            'font-claude-response',
            'font-claude-message',
            'standard-markdown',
            'aria-label="Message actions"',
            'text-text-100',
            'text-text-200',
            'text-text-300',
            'bg-text-200/5',
            'border-border-300',
            'text-danger-000',
            'border-[hsl(var(--border-300)',
            'grid-cols-1 grid [&_>_*]:min-w-0',
            'h-px w-full pointer-events-none',
        );
    }

    public static function common_hack_phrases()
    {
        return array(
            'viagra',
            'cialis',
            'levitra',
            'tramadol',
            'xanax',
            'phentermine',
            'ambien',
            'oxycodone',
            'soma',
            'sildenafil',
            'tadalafil',
            'without prescription',
            'no prescription',
            'online pharmacy',
            'canadian pharmacy',
            'erectile dysfunction',
            'discount meds',
            'cheapest price',
            'online casino',
            'casino bonus',
            'casino',
            'slot gacor',
            'situs slot',
            'judi bola',
            'bandar togel',
            'daftar slot',
            'slot88',
            'sbobet',
            'poker',
            'poker online',
            'free spins',
            'no deposit bonus',
            'link alternatif',
            'maxwin',
            'taruhan',
            'replica',
            'replica watches',
            'replica handbags',
            'cheap jerseys',
            'wholesale jerseys',
            'fake rolex',
            'knockoff designer',
            'write my essay',
            'essay writing service',
            'term paper',
            'do my homework',
            'custom dissertation',
            'plagiarism free',
            'thesis writing help',
            'porn',
            'free porn',
            'xxx',
            'xxx videos',
            'adult dating',
            'cam girls',
            'hookup site',
            'escort service',
            'payday loans',
            'no credit check',
            'cash advance',
            'bad credit loans',
            'forex',
            'forex signals',
            'bitcoin',
            'bitcoin investment',
            'crypto',
            'crypto profit',
            'binary option',
            'binary options',
            'crack',
            'crack download',
            'keygen',
            'serial key',
            'nulled',
            'nulled theme',
            'activation key free',
            'watch full movie online free',
            'streaming ita',
            'warez',
            'backlinks cheap',
            'cheap seo',
            'guest post accepted',
            'sponsored post',
            'dofollow',
            'pbn links',
            'web 2.0 links',
            '激安',
            '通販',
            '送料無料',
            '新品',
            'ブランドコピー',
            '在线赌场',
            '正规平台',
            'eval(base64_decode(',
            'gzinflate(base64_decode(',
            'str_rot13(',
            'preg_replace with /e',
            '@assert($_POST',
            '$_REQUEST[\'cmd\']',
            'create_function(',
            'document.write(unescape(',
            'file_get_contents(\'http://',
            'curl_exec',
            'move_uploaded_file',
            'shell_exec',
            'base64_decode($_',
            'display:none',
            'position:absolute;left:-9999px',
            'visibility:hidden',
            'FilesMan',
            'WSO shell',
        );
    }

    public static function register_settings()
    {
        register_setting('fpfhacd_options', 'fpfhacd_custom_phrases',    array('sanitize_callback' => array(__CLASS__, 'sanitize_phrases')));
        register_setting('fpfhacd_options', 'fpfhacd_enabled_phrases',   array('sanitize_callback' => array(__CLASS__, 'sanitize_array')));
        register_setting('fpfhacd_options', 'fpfhacd_enabled_hack_phrases', array('sanitize_callback' => array(__CLASS__, 'sanitize_array')));
        register_setting('fpfhacd_options', 'fpfhacd_schedule',          array('sanitize_callback' => 'sanitize_text_field'));
        register_setting('fpfhacd_options', 'fpfhacd_schedule_time',     array('sanitize_callback' => 'sanitize_text_field'));
        register_setting('fpfhacd_options', 'fpfhacd_include_drafts',    array('sanitize_callback' => 'absint'));
        register_setting('fpfhacd_options', 'fpfhacd_include_private',   array('sanitize_callback' => 'absint'));
        register_setting('fpfhacd_options', 'fpfhacd_include_elementor', array('sanitize_callback' => 'absint'));
        register_setting('fpfhacd_options', 'fpfhacd_case_sensitive',    array('sanitize_callback' => 'absint'));
        register_setting('fpfhacd_options', 'fpfhacd_exact_match',       array('sanitize_callback' => 'absint'));
        register_setting('fpfhacd_options', 'fpfhacd_batch_size',        array('sanitize_callback' => 'absint'));
    }

    public static function sanitize_phrases($input)
    {
        $lines = explode("\n", $input);
        $lines = array_map('sanitize_text_field', $lines);
        $lines = array_filter($lines);
        return implode("\n", $lines);
    }

    public static function sanitize_array($input)
    {
        if (! is_array($input)) return array();
        return array_map('sanitize_text_field', $input);
    }

    public static function get_active_phrases()
    {
        $defaults = self::default_phrases();
        $enabled  = get_option('fpfhacd_enabled_phrases', $defaults);

        $hack_defaults = self::common_hack_phrases();
        $hack_enabled  = get_option('fpfhacd_enabled_hack_phrases', $hack_defaults);

        $custom   = get_option('fpfhacd_custom_phrases', '');

        if (! is_array($enabled)) $enabled = $defaults;
        if (! is_array($hack_enabled)) $hack_enabled = $hack_defaults;

        $phrases      = array_intersect($defaults, $enabled);
        $hack_phrases = array_intersect($hack_defaults, $hack_enabled);

        // MERGE THEM
        $phrases = array_merge($phrases, $hack_phrases);

        if ($custom) {
            $custom_list = array_filter(array_map('trim', explode("\n", $custom)));
            $phrases     = array_merge($phrases, $custom_list);
        }

        $phrases = array_unique(array_values($phrases));

        // Safety net
        if (empty($phrases)) {
            $phrases = array_merge($defaults, $hack_defaults);
        }

        return $phrases;
    }

    public static function render()
    {
        if (! current_user_can('manage_options')) return;

        $defaults          = self::default_phrases();
        $enabled           = get_option('fpfhacd_enabled_phrases', $defaults);
        $hack_defaults     = self::common_hack_phrases();
        $hack_enabled      = get_option('fpfhacd_enabled_hack_phrases', $hack_defaults);
        $custom_phrases    = get_option('fpfhacd_custom_phrases', '');
        $schedule          = get_option('fpfhacd_schedule', 'disabled');
        $schedule_time     = get_option('fpfhacd_schedule_time', '00:00');
        $include_drafts    = get_option('fpfhacd_include_drafts', 0);
        $include_private   = get_option('fpfhacd_include_private', 0);
        $include_elementor = get_option('fpfhacd_include_elementor', 1);
        $case_sensitive    = get_option('fpfhacd_case_sensitive', 0);
        $exact_match       = get_option('fpfhacd_exact_match', 0);
        $batch_size        = get_option('fpfhacd_batch_size', 50);
        $summary           = FPFHACD_DB::get_summary();
        $last_saved        = (int) get_option('fpfhacd_settings_saved_ts', 0);
?>
        <div class="wrap cps-wrap">
            <h1><span class="dashicons dashicons-search"></span> <?php echo esc_html(FPFHACD_PLUGIN_NAME); ?></h1>
            <?php FPFHACD_Tabs::render('settings'); ?>

            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 'settings-updated' is a redirect flag set by options.php after the Settings API's own nonce check already passed; only used here to conditionally show a notice, not to process input. 
            ?>
            <?php if (isset($_GET['settings-updated'])) : ?>
                <div class="notice notice-success is-dismissible">
                    <p>Settings saved.</p>
                </div>
            <?php endif; ?>

            <div class="cps-summary-bar">
                <div class="cps-stat">
                    <span class="cps-stat-num"><?php echo number_format($summary['total_flags']); ?></span>
                    <span class="cps-stat-lbl">Total Flags</span>
                </div>
                <a class="cps-stat cps-stat-link" href="<?php echo esc_url(admin_url('admin.php?page=fpfhacd-results&view=by_page')); ?>">
                    <span class="cps-stat-num"><?php echo number_format($summary['total_posts']); ?></span>
                    <span class="cps-stat-lbl">Flagged Pages &rarr;</span>
                </a>
                <div class="cps-stat">
                    <span class="cps-stat-num"><?php echo $summary['last_scanned'] ? esc_html(human_time_diff($summary['last_scanned'], time())) . ' ago' : 'Never'; ?></span>
                    <span class="cps-stat-lbl">Last Scan</span>
                </div>
                <div class="cps-stat-action">
                    <button id="cps-run-scan" class="button button-primary button-large">&#9654; Run Scan Now</button>
                    <button id="cps-clear-results" class="button button-secondary">Clear Results</button>
                </div>
            </div>

            <div id="cps-progress-wrap" style="display:none;">
                <div id="cps-progress-bar">
                    <div id="cps-progress-fill"></div>
                </div>
                <p id="cps-progress-status">Ready to scan.</p>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields('fpfhacd_options'); ?>

                <div class="cps-save-bar">
                    <button type="submit" class="button button-primary">Save Settings</button>
                    <span class="cps-saved-note">
                        <?php if ($last_saved) : ?>
                            Last saved <?php echo esc_html(human_time_diff($last_saved, time())); ?> ago
                        <?php else : ?>
                            Not yet saved
                        <?php endif; ?>
                    </span>
                </div>

                <!-- Single column, ordered most-edited first -->
                <div class="cps-single-col">

                    <!-- 1. SCAN OPTIONS -->
                    <div class="cps-card">
                        <h2>Scan Options</h2>
                        <table class="form-table cps-form-table">
                            <tr>
                                <th>Include Drafts</th>
                                <td><label><input type="checkbox" name="fpfhacd_include_drafts" value="1" <?php checked($include_drafts); ?>> Scan draft posts</label></td>
                            </tr>
                            <tr>
                                <th>Include Private</th>
                                <td><label><input type="checkbox" name="fpfhacd_include_private" value="1" <?php checked($include_private); ?>> Scan private pages</label></td>
                            </tr>
                            <tr>
                                <th>Elementor / Meta</th>
                                <td><label><input type="checkbox" name="fpfhacd_include_elementor" value="1" <?php checked($include_elementor); ?>> Scan <code>_elementor_data</code> and postmeta <strong>(recommended)</strong></label></td>
                            </tr>
                            <tr>
                                <th>Case Sensitive</th>
                                <td><label><input type="checkbox" name="fpfhacd_case_sensitive" value="1" <?php checked($case_sensitive); ?>> Case-sensitive matching</label></td>
                            </tr>
                            <tr>
                                <th>Exact Phrase</th>
                                <td><label><input type="checkbox" name="fpfhacd_exact_match" value="1" <?php checked($exact_match); ?>> Match whole words only (no partial matches)</label></td>
                            </tr>
                            <tr>
                                <th>Batch Size</th>
                                <td>
                                    <select name="fpfhacd_batch_size">
                                        <?php foreach (array(25, 50, 100) as $size) : ?>
                                            <option value="<?php echo esc_attr($size); ?>" <?php selected($batch_size, $size); ?>><?php echo esc_html($size); ?> posts per batch</option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description">Lower this if your server times out on large sites.</p>
                                </td>
                            </tr>
                        </table>

                        <h3>Scheduled Scans</h3>
                        <table class="form-table cps-form-table">
                            <tr>
                                <th>Schedule</th>
                                <td>
                                    <select name="fpfhacd_schedule" id="cps-schedule-select">
                                        <option value="disabled" <?php selected($schedule, 'disabled'); ?>>Disabled</option>
                                        <option value="daily_midnight" <?php selected($schedule, 'daily_midnight'); ?>>Daily at midnight</option>
                                        <option value="daily_custom" <?php selected($schedule, 'daily_custom'); ?>>Daily at selected time</option>
                                        <option value="weekly" <?php selected($schedule, 'weekly'); ?>>Weekly</option>
                                    </select>
                                </td>
                            </tr>
                            <tr id="cps-time-row" style="<?php echo $schedule === 'daily_custom' ? '' : 'display:none;'; ?>">
                                <th>Time</th>
                                <td><input type="time" name="fpfhacd_schedule_time" value="<?php echo esc_attr($schedule_time); ?>"></td>
                            </tr>
                        </table>
                    </div>

                    <!-- 2. CUSTOM PHRASES -->
                    <div class="cps-card">
                        <h2>Custom Phrases</h2>
                        <p class="description">One phrase per line. These are always scanned in addition to the checked defaults. Enter any exact text you want to find across the site &mdash; a misspelling, a brand name to standardise, or any phrase to locate.</p>
                        <textarea name="fpfhacd_custom_phrases" rows="8" class="large-text code" placeholder="Type a phrase, catch it everywhere&hellip;"><?php echo esc_textarea($custom_phrases); ?></textarea>
                    </div>

                    <!-- 3. DEFAULT PHRASES -->
                    <div class="cps-card">
                        <h2>Default AI Phrase Checklist <span class="cps-count-badge"><?php echo count($defaults); ?></span></h2>
                        <p class="description">Built-in AI artifact signatures. Uncheck any you don't want to scan for. <strong>Remember to Save</strong> before running a scan.</p>
                        <div class="cps-phrase-controls">
                            <button type="button" class="button button-small" id="cps-enable-all">Enable All</button>
                            <button type="button" class="button button-small" id="cps-disable-all">Disable All</button>
                        </div>

                        <div class="cps-phrase-list">
                            <?php foreach ($defaults as $phrase) :
                                $checked = in_array($phrase, (array) $enabled, true);
                            ?>
                                <label class="cps-phrase-item">
                                    <input type="checkbox" name="fpfhacd_enabled_phrases[]"
                                        value="<?php echo esc_attr($phrase); ?>"
                                        <?php checked($checked); ?>>
                                    <code><?php echo esc_html($phrase); ?></code>
                                </label>
                            <?php endforeach; ?>
                        </div>

                    </div>

                    <!-- 4. HACK PHRASES -->
                    <div class="cps-card">
                        <h2>Hack Phrase Checklist <span class="cps-count-badge"><?php echo count($hack_defaults); ?></span></h2>
                        <p class="description">Built-in common hack/spam signatures. Uncheck any you don't want to scan for. <strong>Remember to Save</strong> before running a scan.</p>

                        <div class="cps-phrase-controls">
                            <button type="button" class="button button-small" id="cps-enable-all-hack">Enable All</button>
                            <button type="button" class="button button-small" id="cps-disable-all-hack">Disable All</button>
                        </div>

                        <div class="cps-phrase-list">
                            <?php foreach ($hack_defaults as $phrase) :
                                $checked = in_array($phrase, (array) $hack_enabled, true);
                            ?>
                                <label class="cps-phrase-item">
                                    <input type="checkbox" name="fpfhacd_enabled_hack_phrases[]"
                                        value="<?php echo esc_attr($phrase); ?>"
                                        <?php checked($checked); ?>>
                                    <code><?php echo esc_html($phrase); ?></code>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                </div>

                <?php submit_button('Save Settings'); ?>
            </form>

            <?php FPFHACD_Support::render_box(); ?>
        </div>
<?php
    }
}
