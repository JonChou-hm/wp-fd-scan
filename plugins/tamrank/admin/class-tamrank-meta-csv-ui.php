<?php
/**
 * The CSV meta screen: the card in Settings → Import / Export, and the four
 * endpoints behind it.
 *
 * Sits in the Import/Export tab because that is where the plugin already sends
 * people for a rollback (class-tamrank-onboarding.php:685) and where the
 * migration card lives — one place for "data in, data out".
 *
 * Every endpoint asks the same two questions: is this the nonce, and may this
 * user manage options. The row-level check (edit_post / edit_term) happens per
 * row while planning and again while writing.
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Meta_CSV_UI
{
    const NONCE        = 'tamrank_csv_meta';
    const EXPORT_NONCE = 'tamrank_csv_export';

    public function __construct()
    {
        add_action('admin_init', array($this, 'maybe_stream_export'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_ajax_tamrank_csv_plan', array($this, 'ajax_plan'));
        add_action('wp_ajax_tamrank_csv_run', array($this, 'ajax_run'));
        add_action('wp_ajax_tamrank_csv_rollback', array($this, 'ajax_rollback'));
        add_action('wp_ajax_tamrank_csv_discard', array($this, 'ajax_discard'));
    }

    /**
     * The CSV engine (~80 KB), loaded only where it is used.
     *
     * @return void
     */
    public static function load_engine()
    {
        foreach (array('class-tamrank-meta-fields', 'class-tamrank-meta-csv', 'class-tamrank-meta-csv-export', 'class-tamrank-meta-csv-import') as $file) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/csv/' . $file . '.php';
        }
    }

    /* =====================================================================
     * Assets
     * ================================================================== */

    /**
     * @param string $hook Current admin page hook.
     * @return void
     */
    public function enqueue_assets($hook)
    {
        if (strpos((string) $hook, 'tam-rank-settings') === false || !current_user_can('manage_options')) {
            return;
        }

        wp_enqueue_style(
            'tamrank-meta-csv',
            TAM_RANK_PLUGIN_URL . 'assets/css/tamrank-meta-csv.css',
            array('tam-rank-admin', 'tamrank-variables-late'),
            TAM_RANK_VERSION
        );

        // tam-rank-toast carries window.TamRank.confirm(), the branded dialog the
        // destructive buttons use instead of the browser's confirm box.
        wp_enqueue_script(
            'tamrank-meta-csv',
            TAM_RANK_PLUGIN_URL . 'assets/js/tamrank-meta-csv.js',
            array('tam-rank-toast'),
            TAM_RANK_VERSION,
            true
        );

        wp_localize_script('tamrank-meta-csv', 'tamrankMetaCsv', array(
            'ajaxUrl'     => admin_url('admin-ajax.php'),
            'exportUrl'   => admin_url('admin.php?page=tam-rank-settings'),
            'nonce'       => wp_create_nonce(self::NONCE),
            'exportNonce' => wp_create_nonce(self::EXPORT_NONCE),
            'i18n'        => array(
                'noFile'        => tamrank__('csv_err_no_file', 'Choose a CSV file first.'),
                'reading'       => tamrank__('csv_reading', 'Reading the file…'),
                'running'       => tamrank__('csv_running', 'Importing… %1$s of %2$s'),
                'rollingBack'   => tamrank__('csv_rolling_back', 'Rolling back… %s restored'),
                'networkError'  => tamrank__('rescore_network_error', 'Network error'),
                'genericError'  => tamrank__('rescore_error_occurred', 'An error occurred'),
                'runTitle'      => tamrank__('csv_run_confirm_title', 'Apply these changes?'),
                'runBody'       => tamrank__('csv_run_confirm_body', '%s rows will be updated. A backup is written first, so you can roll this back.'),
                'runBodyOne'    => tamrank__('csv_run_confirm_body_one', '%s row will be updated. A backup is written first, so you can roll this back.'),
                'runLabel'      => tamrank__('csv_run_confirm_label', 'Apply'),
                'rollbackTitle' => tamrank__('csv_rollback_confirm_title', 'Roll back the import?'),
                'rollbackBody'  => tamrank__('csv_rollback_confirm_body', 'Every field the import touched goes back to the value it had before your first import. Anything you changed by hand afterwards is overwritten.'),
                'rollbackLabel' => tamrank__('csv_rollback_confirm_label', 'Roll back'),
                'discardTitle'  => tamrank__('csv_discard_confirm_title', 'Delete the backup?'),
                'discardBody'   => tamrank__('csv_discard_confirm_body', 'The imported values stay as they are. Rolling back is no longer possible after this.'),
                'discardLabel'  => tamrank__('csv_discard_confirm_label', 'Delete backup'),
                'cancel'        => tamrank__('cancel', 'Cancel'),
                'rowsWord'      => tamrank__('csv_rows_word', 'rows'),
                'rollbackDone'  => tamrank__('csv_rollback_done', 'Rolled back — %s items are back in the state from before your first import.'),
                'discardDone'   => tamrank__('csv_discard_done', 'Backup deleted — %s items released. The imported values stay as they are.'),
                'rollbackEmpty' => tamrank__('csv_rollback_empty', 'There is no backup any more. Your next import writes a new one.'),
                'exportShow'    => tamrank__('csv_export_show', 'Show options'),
                'exportHide'    => tamrank__('csv_export_hide', 'Hide options'),
            ),
        ));
    }

    /* =====================================================================
     * Export (direct download, no admin-ajax)
     * ================================================================== */

    /**
     * Stream the export when the settings page is called with the export flag.
     *
     * A direct download instead of an AJAX blob: streaming means the file can be
     * any size without ever living in memory, which is the whole point of not
     * repeating the audit export's LIMIT 200.
     *
     * @return void
     */
    public function maybe_stream_export()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is verified two lines down; this is only the "is this request for us" test.
        if (empty($_GET['tamrank_csv_export'])) {
            return;
        }
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), self::EXPORT_NONCE)) {
            wp_die(esc_html(tamrank__('csv_err_nonce', 'This link has expired. Reload the page and try again.')), 403);
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(tamrank__('csv_err_capability', 'You are not allowed to export SEO data.')), 403);
        }

        self::load_engine();
        $set = (isset($_GET['set']) && $_GET['set'] === 'basic') ? 'basic' : 'all';

        if (!empty($_GET['template'])) {
            TamRank_Meta_CSV_Export::template($set);
            exit;
        }

        $sources    = TamRank_Meta_CSV_Export::available_sources();
        $post_types = isset($_GET['types']) ? array_map('sanitize_key', (array) wp_unslash($_GET['types'])) : array();
        $taxonomies = isset($_GET['taxes']) ? array_map('sanitize_key', (array) wp_unslash($_GET['taxes'])) : array();

        // Only what this install really offers: a hand-written query string may
        // not turn into a read of an arbitrary post type.
        $post_types = array_values(array_intersect($post_types, array_keys($sources['post_types'])));
        $taxonomies = array_values(array_intersect($taxonomies, array_keys($sources['taxonomies'])));

        if (empty($post_types) && empty($taxonomies)) {
            wp_die(esc_html(tamrank__('csv_err_nothing_selected', 'Nothing was selected to export.')), 400);
        }

        TamRank_Meta_CSV_Export::stream($post_types, $taxonomies, $set);
        exit;
    }

    /* =====================================================================
     * AJAX
     * ================================================================== */

    /**
     * Gate every endpoint the same way.
     *
     * @return void
     */
    private function guard()
    {
        check_ajax_referer(self::NONCE, 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => tamrank__('csv_err_capability', 'You are not allowed to export SEO data.')), 403);
        }
        self::load_engine();
    }

    /**
     * Parse the uploaded file and answer with the plan.
     *
     * @return void
     */
    public function ajax_plan()
    {
        $this->guard();

        $content = $this->read_upload();
        if (is_wp_error($content)) {
            wp_send_json_error(array('message' => $content->get_error_message()));
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() at the top of this handler.
        $filename = isset($_FILES['csv_file']['name']) ? sanitize_file_name(wp_unslash($_FILES['csv_file']['name'])) : 'import.csv';

        $plan = TamRank_Meta_CSV_Import::build_plan($content, $filename);
        if (is_wp_error($plan)) {
            wp_send_json_error(array('message' => $plan->get_error_message()));
        }

        TamRank_Meta_CSV_Import::store_plan($plan);

        wp_send_json_success(array(
            'token'   => $plan['token'],
            'changed' => $plan['changed_rows'],
            'total'   => $plan['total_rows'],
            'html'    => $this->render_plan($plan),
        ));
    }

    /**
     * Write one batch of the stored plan.
     *
     * @return void
     */
    public function ajax_run()
    {
        $this->guard();

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified in guard() at the top of this handler.
        $token  = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        $offset = isset($_POST['offset']) ? max(0, (int) $_POST['offset']) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $result = TamRank_Meta_CSV_Import::run_batch($token, $offset);
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        if (!empty($result['done'])) {
            $result['html']    = $this->render_result($result);
            $result['backup']  = TamRank_Meta_CSV_Import::backup_info();
            TamRank_Meta_CSV_Import::forget_plan();
        }

        wp_send_json_success($result);
    }

    /**
     * Restore one batch.
     *
     * @return void
     */
    public function ajax_rollback()
    {
        $this->guard();
        $result = TamRank_Meta_CSV_Import::rollback_batch(true);
        wp_send_json_success($result);
    }

    /**
     * Throw the backup away without restoring.
     *
     * @return void
     */
    public function ajax_discard()
    {
        $this->guard();
        $result = TamRank_Meta_CSV_Import::rollback_batch(false);
        wp_send_json_success($result);
    }

    /**
     * Read the uploaded CSV, with a readable message for every way it can fail.
     *
     * @return string|WP_Error
     */
    private function read_upload()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified in guard() before this method is called.
        if (empty($_FILES['csv_file']) || !is_array($_FILES['csv_file'])) {
            return new WP_Error('no_file', tamrank__('csv_err_no_file', 'Choose a CSV file first.'));
        }

        $error = isset($_FILES['csv_file']['error']) ? (int) $_FILES['csv_file']['error'] : UPLOAD_ERR_NO_FILE;
        $size  = isset($_FILES['csv_file']['size']) ? (int) $_FILES['csv_file']['size'] : 0;
        $name  = isset($_FILES['csv_file']['name']) ? sanitize_file_name(wp_unslash($_FILES['csv_file']['name'])) : '';
        $tmp   = isset($_FILES['csv_file']['tmp_name']) ? sanitize_text_field(wp_unslash($_FILES['csv_file']['tmp_name'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return new WP_Error('too_large', sprintf(
                tamrank__('csv_err_too_large_server', 'This file is larger than this server accepts (%s). Split it into two files, or ask your host to raise the upload limit.'),
                size_format(wp_max_upload_size())
            ));
        }
        if ($error !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
            return new WP_Error('upload', tamrank__('csv_err_upload', 'The file did not arrive completely. Try again.'));
        }
        if ($size > TamRank_Meta_CSV::MAX_BYTES) {
            return new WP_Error('too_large', sprintf(
                tamrank__('csv_err_too_large', 'This file is %1$s. TamRank imports up to %2$s at a time, so the browser does not have to wait on one enormous request. Split it into two files.'),
                size_format($size),
                size_format(TamRank_Meta_CSV::MAX_BYTES)
            ));
        }

        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($extension, array('csv', 'txt'), true)) {
            return new WP_Error('bad_type', tamrank__('csv_err_bad_type', 'Only a .csv file can be imported. Save your spreadsheet as "CSV UTF-8" first.'));
        }

        $content = $this->read_file($tmp);
        if ($content === '') {
            return new WP_Error('unreadable', tamrank__('csv_err_read', 'The uploaded file could not be read.'));
        }

        return $content;
    }

    /* =====================================================================
     * Rendering
     * ================================================================== */

    /**
     * The one CSV card: export, import, and — once a backup exists — roll back.
     *
     * Called from render_import_export_tab() so the whole feature lives in one
     * file and the settings page only says where it goes.
     *
     * @return void
     */
    public static function render_card()
    {
        self::load_engine();
        $sources  = TamRank_Meta_CSV_Export::available_sources();
        $sentinel = TamRank_Meta_Fields::empty_sentinel();
        ?>
        <div class="tr-card tr-csv" id="tr-csv-card">
            <div class="tr-card-header">
                <div>
                    <h2 class="tr-card-title tr-csv-title">
                        <?php tamrank_e('csv_card_title', 'SEO meta as CSV'); ?>
                        <button type="button" class="tr-tooltip-trigger tr-csv-help-btn" id="tr-csv-help-btn" aria-expanded="false" aria-controls="tr-csv-help" aria-label="<?php echo esc_attr(tamrank__('csv_help_title', 'How it works')); ?>">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                        </button>
                    </h2>
                    <p class="tr-card-subtitle">
                        <?php tamrank_e('csv_card_subtitle', 'The SEO fields of your pages, posts, custom post types and taxonomy terms in a spreadsheet.'); ?>
                    </p>
                </div>
            </div>

            <div class="tr-csv-body">

                <!-- How it works: opened by the (i) next to the title
                     (tamrank-meta-csv.js). Text only, so it can stay inline. -->
                <div class="tr-csv-help" id="tr-csv-help" role="region" aria-labelledby="tr-csv-help-title" hidden>
                    <h3 class="tr-csv-help-title" id="tr-csv-help-title"><?php tamrank_e('csv_help_title', 'How it works'); ?></h3>
                    <ol class="tr-csv-help-steps">
                        <li><?php tamrank_e('csv_help_1', 'Download the CSV in step 1.'); ?></li>
                        <li><?php tamrank_e('csv_help_2', 'Open it in a spreadsheet app such as Google Sheets and edit the SEO fields. Leave the id column as it is: TamRank uses it to find the page.'); ?></li>
                        <li><?php tamrank_e('csv_help_3', 'Save it as CSV (UTF-8).'); ?></li>
                        <li><?php tamrank_e('csv_help_4', 'Upload the file in step 2 and click Show the plan. Nothing is written yet.'); ?></li>
                        <li><?php tamrank_e('csv_help_5', 'Check the plan and click Apply.'); ?></li>
                    </ol>
                    <p class="tr-csv-help-note"><?php tamrank_e('csv_help_file', 'The file starts with a few lines beginning with #. They repeat these rules in English for whoever edits the file, also an AI assistant. Keep or delete them: TamRank skips them.'); ?></p>
                    <p class="tr-csv-help-note"><?php tamrank_e('csv_help_note', 'Not happy with the result? Roll back the import and every changed field gets its old value back.'); ?></p>
                </div>

                <!-- Step 1 — export. Folds to its title line once a file is
                     chosen, so step 2 gets the room (tamrank-meta-csv.js). -->
                <section class="tr-csv-step" id="tr-csv-step-export">
                    <div class="tr-csv-step-head">
                        <h3 class="tr-csv-step-title">
                            <span class="tr-csv-step-num">1</span>
                            <?php tamrank_e('csv_step_export', 'Export'); ?>
                        </h3>
                        <button type="button" class="tr-csv-step-toggle" id="tr-csv-export-toggle" aria-expanded="true" aria-controls="tr-csv-export-body" hidden><?php tamrank_e('csv_export_hide', 'Hide options'); ?></button>
                    </div>
                    <div class="tr-csv-step-body" id="tr-csv-export-body">
                    <p class="tr-csv-step-intro"><?php tamrank_e('csv_export_intro', 'Pick what goes into the file. The row count is on screen before you download, so nothing is cut off without saying so.'); ?></p>

                    <div class="tr-csv-cols">
                        <fieldset class="tr-csv-fieldset">
                            <legend><?php tamrank_e('csv_post_types', 'Content types'); ?></legend>
                            <?php foreach ($sources['post_types'] as $slug => $data) : ?>
                                <label class="tr-csv-check">
                                    <input type="checkbox" class="tr-check tr-csv-source" data-kind="types" value="<?php echo esc_attr($slug); ?>" data-count="<?php echo esc_attr($data['count']); ?>" <?php checked(in_array($slug, array('post', 'page'), true)); ?>>
                                    <span><?php echo esc_html($data['label']); ?></span>
                                    <span class="tr-csv-count"><?php echo esc_html(number_format_i18n($data['count'])); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>

                        <fieldset class="tr-csv-fieldset">
                            <legend><?php tamrank_e('csv_taxonomies', 'Taxonomies'); ?></legend>
                            <?php if (empty($sources['taxonomies'])) : ?>
                                <p class="tr-field-hint"><?php tamrank_e('csv_no_taxonomies', 'This site has no public taxonomies.'); ?></p>
                            <?php endif; ?>
                            <?php foreach ($sources['taxonomies'] as $slug => $data) : ?>
                                <label class="tr-csv-check">
                                    <input type="checkbox" class="tr-check tr-csv-source" data-kind="taxes" value="<?php echo esc_attr($slug); ?>" data-count="<?php echo esc_attr($data['count']); ?>">
                                    <span><?php echo esc_html($data['label']); ?></span>
                                    <span class="tr-csv-count"><?php echo esc_html(number_format_i18n($data['count'])); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>

                        <fieldset class="tr-csv-fieldset">
                            <legend><?php tamrank_e('csv_fields_label', 'Fields'); ?></legend>
                            <label class="tr-csv-check tr-csv-check--wrap">
                                <input type="radio" class="tr-radio" name="tr-csv-set" value="all" checked>
                                <span><?php tamrank_e('csv_fields_all', 'All fields'); ?></span>
                            </label>
                            <label class="tr-csv-check tr-csv-check--wrap">
                                <input type="radio" class="tr-radio" name="tr-csv-set" value="basic">
                                <span><?php tamrank_e('csv_fields_basic', 'Title, description and focus keyword only'); ?></span>
                            </label>
                        </fieldset>
                    </div>

                    <div class="tr-csv-actions">
                        <button type="button" class="tr-btn tr-btn--primary" id="tr-csv-export-btn">
                            <?php tamrank_e('csv_download', 'Download CSV'); ?>
                            <span class="tr-csv-total" id="tr-csv-total"></span>
                        </button>
                        <button type="button" class="tr-btn tr-btn--secondary" id="tr-csv-template-btn">
                            <?php tamrank_e('csv_download_template', 'Example file'); ?>
                        </button>
                    </div>
                    </div>
                </section>

                <!-- Step 2 — import -->
                <section class="tr-csv-step">
                    <h3 class="tr-csv-step-title">
                        <span class="tr-csv-step-num">2</span>
                        <?php tamrank_e('csv_step_import', 'Import'); ?>
                    </h3>
                    <p class="tr-csv-step-intro">
                        <?php
                        echo esc_html(sprintf(
                            tamrank__('csv_import_intro', 'Rows are matched on the WordPress id, so a changed slug or permalink makes no difference. An empty cell leaves that field alone; to really empty a field, write %s in the cell. Columns TamRank does not know are ignored, so an export from another SEO plugin can go straight in.'),
                            $sentinel
                        ));
                        ?>
                    </p>

                    <div class="tr-csv-actions">
                        <label class="tr-btn tr-btn--secondary tr-csv-file-btn" for="tr-csv-file">
                            <?php tamrank_e('csv_choose_file', 'Choose file'); ?>
                        </label>
                        <input type="file" id="tr-csv-file" accept=".csv,text/csv,text/plain" class="tr-csv-file-input">
                        <span class="tr-csv-filename" id="tr-csv-filename"></span>
                        <button type="button" class="tr-btn tr-btn--primary" id="tr-csv-plan-btn" disabled>
                            <?php tamrank_e('csv_show_plan', 'Show the plan'); ?>
                        </button>
                    </div>

                    <div class="tr-csv-notice tr-csv-notice--error" id="tr-csv-error" hidden></div>

                    <div id="tr-csv-plan" class="tr-csv-plan" hidden></div>

                    <div id="tr-csv-progress" class="tr-csv-progress" hidden>
                        <div class="tr-csv-bar"><div class="tr-csv-bar-fill" id="tr-csv-bar-fill"></div></div>
                        <p class="tr-field-hint" id="tr-csv-progress-text"></p>
                    </div>

                    <div id="tr-csv-result" class="tr-csv-result" hidden></div>
                </section>

                <?php self::render_rollback_section(); ?>
            </div>
        </div>
        <?php
    }

    /**
     * The rollback part of the CSV card. Always in the DOM, hidden while there
     * is no backup, so a finished import can simply reveal it. It sits inside
     * the same card as export and import: undoing an import belongs to the
     * import, not to a separate panel. The five limits stay one click away
     * instead of filling the screen every time a backup exists.
     *
     * @return void
     */
    public static function render_rollback_section()
    {
        self::load_engine();
        $backup = TamRank_Meta_CSV_Import::backup_info();
        ?>
        <section class="tr-csv-step tr-csv-rollback" id="tr-csv-rollback-card" <?php echo $backup['total'] > 0 ? '' : 'hidden'; ?>>
            <h3 class="tr-csv-step-title">
                <span class="tr-csv-step-num" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg></span>
                <?php tamrank_e('csv_step_rollback', 'Roll back'); ?>
            </h3>
            <p class="tr-csv-step-intro" id="tr-csv-rollback-sub"
                data-template="<?php echo esc_attr(tamrank__('csv_rollback_sub', 'There is backup data for %s items. The backup stays until you use it.')); ?>">
                <?php
                echo esc_html(sprintf(
                    tamrank__('csv_rollback_sub', 'There is backup data for %s items. The backup stays until you use it.'),
                    number_format_i18n($backup['total'])
                ));
                ?>
            </p>

            <details class="tr-csv-limits-toggle">
                <summary><?php tamrank_e('csv_rollback_limits_toggle', 'What rolling back does and does not do'); ?></summary>
                <ul class="tr-csv-limits">
                    <li><?php tamrank_e('csv_rollback_limit_first', 'One import back, not a history. Import twice and rolling back returns everything to the state from before your first import — not to the state in between.'); ?></li>
                    <li><?php tamrank_e('csv_rollback_limit_fields', 'Only the fields an import actually changed. What you edited yourself afterwards in the TamRank box is overwritten with the old value: the backup does not know you were there.'); ?></li>
                    <li><?php tamrank_e('csv_rollback_limit_scope', 'No slugs, no redirects, no pages. The CSV never writes those, so there is nothing to undo there either.'); ?></li>
                    <li><?php tamrank_e('csv_rollback_limit_separate', 'Separate from "Roll back migration" below. Two buttons, two backups: one for the data from your old SEO plugin, this one for your CSV import.'); ?></li>
                    <li><?php tamrank_e('csv_rollback_limit_storage', 'The backup lives in this WordPress install and disappears when you remove TamRank. It is not a site backup — it holds only the SEO fields the import touched.'); ?></li>
                </ul>
            </details>

            <div id="tr-csv-rollback-progress" class="tr-csv-progress" hidden>
                <div class="tr-csv-bar"><div class="tr-csv-bar-fill" id="tr-csv-rollback-fill"></div></div>
                <p class="tr-field-hint" id="tr-csv-rollback-text"></p>
            </div>

            <div class="tr-csv-notice tr-csv-notice--ok" id="tr-csv-rollback-done" hidden></div>

            <div class="tr-csv-actions">
                <button type="button" class="tr-btn tr-btn--destructive" id="tr-csv-rollback-btn">
                    <?php tamrank_e('csv_rollback_btn', 'Roll back import'); ?>
                </button>
                <button type="button" class="tr-btn tr-btn--secondary" id="tr-csv-discard-btn">
                    <?php tamrank_e('csv_discard_btn', 'Delete backup'); ?>
                </button>
            </div>
        </section>
        <?php
    }

    /**
     * Render the plan: the counts first, the reasons underneath, then the first
     * changes as a before/after table.
     *
     * @param array $plan Plan.
     * @return string HTML.
     */
    private function render_plan(array $plan)
    {
        $labels = TamRank_Meta_Fields::labels();
        ob_start();
        ?>
        <h4 class="tr-csv-plan-title"><?php tamrank_e('csv_plan_title', 'What this file would do'); ?></h4>

        <table class="tr-csv-summary">
            <tbody>
                <tr>
                    <td class="tr-csv-num"><?php echo esc_html(number_format_i18n($plan['total_rows'])); ?></td>
                    <td><?php tamrank_e('csv_plan_read', 'rows read'); ?></td>
                </tr>
                <tr class="<?php echo $plan['changed_rows'] > 0 ? 'is-change' : ''; ?>">
                    <td class="tr-csv-num"><?php echo esc_html(number_format_i18n($plan['changed_rows'])); ?></td>
                    <td>
                        <?php tamrank_e('csv_plan_change', 'rows change something'); ?>
                        <?php if (!empty($plan['field_counts'])) : ?>
                            <span class="tr-csv-fieldlist">
                                <?php
                                $parts = array();
                                foreach ($plan['field_counts'] as $column => $count) {
                                    $parts[] = number_format_i18n($count) . ' × ' . (isset($labels[$column]) ? $labels[$column] : $column);
                                }
                                echo esc_html(implode(' · ', $parts));
                                ?>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td class="tr-csv-num"><?php echo esc_html(number_format_i18n($plan['identical'])); ?></td>
                    <td><?php tamrank_e('csv_plan_identical', 'rows are identical — skipped'); ?></td>
                </tr>
                <?php $skipped_total = array_sum($plan['skipped']); ?>
                <tr>
                    <td class="tr-csv-num"><?php echo esc_html(number_format_i18n($skipped_total)); ?></td>
                    <td>
                        <?php tamrank_e('csv_plan_skipped', 'rows skipped'); ?>
                        <?php if ($skipped_total > 0) : ?>
                            <ul class="tr-csv-reasons">
                                <?php
                                $reasons = array(
                                    'no_id'         => tamrank__('csv_skip_no_id', 'no id in the row'),
                                    'not_found'     => tamrank__('csv_skip_not_found', 'that page no longer exists'),
                                    'type_mismatch' => tamrank__('csv_skip_type_mismatch', 'the type does not match — this id is a different kind of content here'),
                                    'no_permission' => tamrank__('csv_skip_no_permission', 'you may not edit that item'),
                                );
                                foreach ($plan['skipped'] as $reason => $count) {
                                    if ($count < 1) {
                                        continue;
                                    }
                                    echo '<li>' . esc_html(number_format_i18n($count) . ' × ' . $reasons[$reason]) . '</li>';
                                }
                                ?>
                            </ul>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <?php
        $notes = array();
        foreach ($plan['alias_columns'] as $foreign => $column) {
            $notes[] = sprintf(
                tamrank__('csv_plan_alias', 'Column "%1$s" is read as %2$s.'),
                $foreign,
                isset($labels[$column]) ? $labels[$column] : $column
            );
        }
        foreach ($plan['unknown_columns'] as $column) {
            $notes[] = sprintf(tamrank__('csv_plan_unknown', 'Column "%s" is not used.'), $column);
        }
        foreach ($plan['invalid_cells'] as $column => $count) {
            $notes[] = sprintf(
                $count === 1
                    ? tamrank__('csv_plan_invalid_one', 'One value in "%2$s" is not a valid value for that field and is left alone.')
                    : tamrank__('csv_plan_invalid', '%1$s values in "%2$s" are not a valid value for that field and are left alone.'),
                number_format_i18n($count),
                isset($labels[$column]) ? $labels[$column] : $column
            );
        }
        foreach ($plan['not_applicable'] as $column => $count) {
            $notes[] = sprintf(
                $count === 1
                    ? tamrank__('csv_plan_not_applicable_one', 'One filled cell in "%2$s" belongs to a row that does not have that field (a term has no secondary keywords, for example) and is left alone.')
                    : tamrank__('csv_plan_not_applicable', '%1$s filled cells in "%2$s" belong to rows that do not have that field (a term has no secondary keywords, for example) and are left alone.'),
                number_format_i18n($count),
                isset($labels[$column]) ? $labels[$column] : $column
            );
        }
        if (!empty($plan['readonly_columns'])) {
            $notes[] = sprintf(
                tamrank__('csv_plan_readonly', 'Read-only columns are never written: %s.'),
                implode(', ', $plan['readonly_columns'])
            );
        }
        ?>
        <?php if (!empty($notes)) : ?>
            <ul class="tr-csv-notes">
                <?php foreach ($notes as $note) : ?>
                    <li><?php echo esc_html($note); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!empty($plan['preview'])) : ?>
            <details class="tr-csv-diff">
                <summary>
                    <?php
                    echo esc_html(sprintf(
                        tamrank__('csv_plan_preview_head', 'Show the first %s changes'),
                        number_format_i18n(count($plan['preview']))
                    ));
                    ?>
                </summary>
                <div class="tr-csv-diff-scroll">
                    <table class="tr-csv-diff-table">
                        <thead>
                            <tr>
                                <th><?php tamrank_e('csv_col_page', 'Page'); ?></th>
                                <th><?php tamrank_e('csv_col_field', 'Field'); ?></th>
                                <th><?php tamrank_e('csv_col_from', 'Now'); ?></th>
                                <th><?php tamrank_e('csv_col_to', 'Becomes'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($plan['preview'] as $row) : ?>
                                <?php $first = true; ?>
                                <?php foreach ($row['fields'] as $field) : ?>
                                    <tr>
                                        <td>
                                            <?php if ($first) : ?>
                                                <span class="tr-csv-label"><?php echo esc_html($row['label']); ?></span>
                                                <span class="tr-csv-meta"><?php echo esc_html($row['type'] . ' #' . $row['id']); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo esc_html($field['label']); ?></td>
                                        <td class="tr-csv-from"><?php echo esc_html($field['from'] === '' ? '—' : $field['from']); ?></td>
                                        <td class="tr-csv-to"><?php echo esc_html($field['to'] === '' ? '—' : $field['to']); ?></td>
                                    </tr>
                                    <?php $first = false; ?>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($plan['changed_rows'] > 0) : ?>
            <div class="tr-csv-actions">
                <button type="button" class="tr-btn tr-btn--primary" id="tr-csv-run-btn" data-rows="<?php echo esc_attr($plan['changed_rows']); ?>">
                    <?php
                    echo esc_html(sprintf(
                        1 === (int) $plan['changed_rows'] ? tamrank__('csv_run_one', 'Apply %s row') : tamrank__('csv_run', 'Apply %s rows'),
                        number_format_i18n($plan['changed_rows'])
                    ));
                    ?>
                </button>
                <span class="tr-field-hint"><?php tamrank_e('csv_run_hint', 'A backup is written before anything changes.'); ?></span>
            </div>
        <?php else : ?>
            <p class="tr-csv-nothing"><?php tamrank_e('csv_nothing_to_do', 'Nothing to do: every row in this file already matches what is stored.'); ?></p>
        <?php endif; ?>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * The one-line result of a finished import.
     *
     * @param array $result Run result.
     * @return string HTML.
     */
    private function render_result(array $result)
    {
        $labels = TamRank_Meta_Fields::labels();
        $fields = isset($result['fields']) && is_array($result['fields']) ? $result['fields'] : array();
        $failed = isset($result['failed']) && is_array($result['failed']) ? $result['failed'] : array();

        ob_start();
        ?>
        <p class="tr-csv-result-line">
            <?php
            echo esc_html(sprintf(
                tamrank__('csv_done', '%s items updated. Rolling back is possible for as long as you keep the backup.'),
                number_format_i18n((int) $result['rows'])
            ));
            ?>
        </p>
        <?php if (!empty($fields)) : ?>
            <p class="tr-field-hint">
                <?php
                $parts = array();
                foreach ($fields as $column => $count) {
                    $parts[] = number_format_i18n($count) . ' × ' . (isset($labels[$column]) ? $labels[$column] : $column);
                }
                echo esc_html(implode(' · ', $parts));
                ?>
            </p>
        <?php endif; ?>
        <?php if (!empty($failed)) : ?>
            <p class="tr-csv-failed">
                <?php
                $parts = array();
                foreach ($failed as $column => $count) {
                    $parts[] = number_format_i18n($count) . ' × ' . (isset($labels[$column]) ? $labels[$column] : $column);
                }
                echo esc_html(sprintf(
                    tamrank__('csv_done_failed', 'Not written: %s. Those values did not survive their own check and were left alone.'),
                    implode(' · ', $parts)
                ));
                ?>
            </p>
        <?php endif; ?>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Read a local file through WP_Filesystem, as wp.org asks.
     *
     * @param string $path Absolute path.
     * @return string
     */
    private function read_file($path)
    {
        global $wp_filesystem;
        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ('direct' === get_filesystem_method()) {
            if (empty($wp_filesystem)) {
                WP_Filesystem();
            }
            if (!empty($wp_filesystem) && is_callable(array($wp_filesystem, 'get_contents'))) {
                $contents = $wp_filesystem->get_contents($path);
                if (is_string($contents)) {
                    return $contents;
                }
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading the PHP upload tmp file on a host where WP_Filesystem is not on the direct method; without this the import would simply be dead there.
        $contents = file_get_contents($path);
        return is_string($contents) ? $contents : '';
    }
}
