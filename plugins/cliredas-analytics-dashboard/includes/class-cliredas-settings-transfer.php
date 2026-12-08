<?php
/**
 * Manual transfer of portable Client Report settings.
 *
 * @package ClientReportingDashboard
 */

defined('ABSPATH') || exit;

/** Preview and apply the allow-listed settings on the destination site. */
final class CLIREDAS_Settings_Transfer
{
    const FORMAT = 'cliredas-settings';
    const VERSION = 1;
    const MAX_BYTES = 16 * 1024;
    const EXPORT_ACTION = 'cliredas_export_settings';
    const PREVIEW_ACTION = 'cliredas_preview_settings';
    const APPLY_ACTION = 'cliredas_apply_settings';

    /**
     * Preview or upload error for this page request only.
     *
     * @var array|WP_Error|null
     */
    private $preview;

    public function __construct()
    {
        add_action('load-settings_page_' . CLIREDAS_Settings::SETTINGS_PAGE_SLUG, array($this, 'load_preview'));
        add_action('cliredas_settings_tools', array($this, 'render'));
        add_action('admin_post_' . self::EXPORT_ACTION, array($this, 'export'));
        add_action('admin_post_' . self::APPLY_ACTION, array($this, 'apply'));
    }

    private static function settings_url()
    {
        return admin_url('options-general.php?page=' . CLIREDAS_Settings::SETTINGS_PAGE_SLUG) . '#cliredas-settings-transfer';
    }

    private static function allowed()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'cliredas-analytics-dashboard'), '', array('response' => 403));
        }
    }

    private static function is_post()
    {
        return isset($_SERVER['REQUEST_METHOD']) && 'POST' === $_SERVER['REQUEST_METHOD'];
    }

    private static function require_nonce($action, $field)
    {
        $nonce = self::posted($field);
        if (! wp_verify_nonce(sanitize_text_field($nonce), $action)) {
            wp_die(esc_html__('This request expired or could not be verified. Return to Client Report Settings and try again.', 'cliredas-analytics-dashboard'), '', array('response' => 403));
        }
    }

    /** Read one scalar after the handler has checked the request and capability. */
    private static function posted($key)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Callers verify nonces or validate exact allow-listed values.
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }

    private static function editor_access($settings)
    {
        return ! empty($settings['allow_editors']);
    }

    /** Build the file from the explicit portability allow-list. */
    private static function export_json()
    {
        return wp_json_encode(array(
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'settings' => array('allow_editors' => self::editor_access(CLIREDAS_Credential_Store::instance()->get_raw())),
        ), JSON_PRETTY_PRINT);
    }

    public function export()
    {
        self::require_nonce(self::EXPORT_ACTION, 'cliredas_export_settings_nonce');
        self::allowed();
        if (! self::is_post()) {
            wp_die(esc_html__('Use the export button in Client Report Settings.', 'cliredas-analytics-dashboard'), '', array('response' => 405));
        }

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="cliredas-settings.json"');
        header('X-Content-Type-Options: nosniff');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment with fixed keys and a boolean, encoded above.
        echo self::export_json() . "\n";
        exit;
    }

    /** Load the preview on the existing settings screen without saving the upload. */
    public function load_preview()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Route to the preview form before verifying its nonce.
        if (! self::is_post() || ! isset($_GET['cliredas_transfer_preview'])) {
            return;
        }
        self::require_nonce(self::PREVIEW_ACTION, 'cliredas_preview_settings_nonce');
        self::allowed();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above. Only PHP's upload metadata is passed to the bounded reader.
        $uploaded = $_FILES['cliredas_settings_file'] ?? null;
        $proposed = self::read_upload($uploaded);
        $this->preview = is_wp_error($proposed) ? $proposed : array(
            'current' => self::editor_access(CLIREDAS_Credential_Store::instance()->get_raw()),
            'proposed' => $proposed,
        );
    }

    private static function read_upload($file)
    {
        if (is_array($file) && in_array($file['error'] ?? null, array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true)) {
            return self::size_error();
        }

        if (! is_array($file) || UPLOAD_ERR_OK !== ($file['error'] ?? null) || ! isset($file['tmp_name'], $file['size'])
            || ! is_string($file['tmp_name']) || ! is_int($file['size']) || ! is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('cliredas_transfer_upload', __('Choose a settings JSON file and upload it again.', 'cliredas-analytics-dashboard'));
        }
        if ($file['size'] > self::MAX_BYTES) {
            return self::size_error();
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- Verified PHP upload, with a hard byte limit and safe read-error feedback.
        $json = @file_get_contents($file['tmp_name'], false, null, 0, self::MAX_BYTES + 1);
        if (false === $json) {
            return new WP_Error('cliredas_transfer_read', __('The uploaded file could not be read. Try uploading it again.', 'cliredas-analytics-dashboard'));
        }
        return self::decode($json);
    }

    private static function size_error()
    {
        return new WP_Error('cliredas_transfer_size', __('Choose a settings file of 16 KiB or less.', 'cliredas-analytics-dashboard'));
    }

    /** Decode the versioned file and return only its proposed access value. */
    private static function decode($json)
    {
        if (strlen($json) > self::MAX_BYTES) {
            return self::size_error();
        }
        $file = json_decode($json, false, 8);
        if (JSON_ERROR_NONE !== json_last_error() || ! $file instanceof stdClass) {
            return new WP_Error('cliredas_transfer_json', __('Choose a valid JSON settings file.', 'cliredas-analytics-dashboard'));
        }
        if (self::FORMAT !== ($file->format ?? null)) {
            return new WP_Error('cliredas_transfer_format', __('Choose a JSON file exported from Client Report Settings.', 'cliredas-analytics-dashboard'));
        }
        if (self::VERSION !== ($file->version ?? null)) {
            return new WP_Error('cliredas_transfer_version', __('This settings file uses an unsupported version. Export it again from a compatible version of Cliredas.', 'cliredas-analytics-dashboard'));
        }
        if (3 !== count(get_object_vars($file)) || ! isset($file->settings) || ! $file->settings instanceof stdClass
            || 1 !== count(get_object_vars($file->settings)) || ! is_bool($file->settings->allow_editors ?? null)) {
            return new WP_Error('cliredas_transfer_fields', __('The file must contain only the supported Editor access setting as a JSON boolean.', 'cliredas-analytics-dashboard'));
        }
        return $file->settings->allow_editors;
    }

    private static function apply_nonce_action($current, $proposed)
    {
        return self::APPLY_ACTION . ':' . get_current_blog_id() . ':' . (int) $current . ':' . (int) $proposed;
    }

    public function apply()
    {
        self::require_nonce(self::APPLY_ACTION, 'cliredas_apply_settings_nonce');
        self::allowed();
        if (! self::is_post()) {
            wp_die(esc_html__('Use the confirmation form in Client Report Settings.', 'cliredas-analytics-dashboard'), '', array('response' => 405));
        }
        $current = self::posted('cliredas_transfer_current');
        $proposed = self::posted('cliredas_transfer_proposed');
        if (! in_array($current, array('0', '1'), true) || ! in_array($proposed, array('0', '1'), true) || $current === $proposed) {
            wp_die(esc_html__('Preview the settings file again before applying it.', 'cliredas-analytics-dashboard'), '', array('response' => 400));
        }
        self::require_nonce(self::apply_nonce_action($current, $proposed), 'cliredas_confirm_settings_nonce');
        if ('1' !== self::posted('cliredas_transfer_confirm')) {
            wp_die(esc_html__('Confirm the access change before applying it.', 'cliredas-analytics-dashboard'), '', array('response' => 400));
        }

        $result = self::save('1' === $current, '1' === $proposed);
        $url = add_query_arg(array(
            'cliredas_transfer_result' => $result,
            'cliredas_transfer_nonce' => wp_create_nonce('cliredas_transfer_result:' . $result),
        ), self::settings_url());
        wp_safe_redirect($url, 303);
        exit;
    }

    /** Patch the raw row so a transfer cannot rewrite credentials or other fields. */
    private static function save($current, $proposed)
    {
        for ($attempt = 0; $attempt < 3; ++$attempt) {
            $key = CLIREDAS_Settings::OPTION_KEY;
            CLIREDAS_Local_Store::invalidate($key);
            $old = get_option($key, false);
            if (false !== $old && ! is_array($old)) {
                return 'failed';
            }
            $current_access = self::editor_access($old);
            if ($current !== $current_access) {
                return 'stale';
            }
            $replacement = is_array($old) ? $old : array();
            $replacement['allow_editors'] = (int) $proposed;
            if (false === $old ? CLIREDAS_Local_Store::insert_settings_if_missing($replacement)
                : CLIREDAS_Local_Store::compare_and_swap($key, $old, $replacement)) {
                return 'saved';
            }
        }
        return 'failed';
    }

    public function render()
    {
        if (! current_user_can('manage_options')) {
            return;
        }
        $endpoint = admin_url('admin-post.php');
        $preview_url = add_query_arg('cliredas_transfer_preview', '1', self::settings_url());
        ?>
        <section id="cliredas-settings-transfer" aria-labelledby="cliredas-settings-transfer-heading">
            <h3 id="cliredas-settings-transfer-heading"><?php echo esc_html__('Settings import and export', 'cliredas-analytics-dashboard'); ?></h3>
            <p id="cliredas-settings-transfer-help"><?php echo esc_html__('The JSON file carries the Editor access setting. Review the proposed change before applying it to this site.', 'cliredas-analytics-dashboard'); ?></p>
            <?php $this->render_result(); ?>
            <form method="post" action="<?php echo esc_url($endpoint); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::EXPORT_ACTION); ?>">
                <?php wp_nonce_field(self::EXPORT_ACTION, 'cliredas_export_settings_nonce'); ?>
                <?php submit_button(__('Export settings', 'cliredas-analytics-dashboard'), 'secondary'); ?>
            </form>
            <form method="post" action="<?php echo esc_url($preview_url); ?>" enctype="multipart/form-data">
                <?php wp_nonce_field(self::PREVIEW_ACTION, 'cliredas_preview_settings_nonce'); ?>
                <label for="cliredas-settings-file"><?php echo esc_html__('Settings JSON file', 'cliredas-analytics-dashboard'); ?></label>
                <input type="file" id="cliredas-settings-file" name="cliredas_settings_file" accept=".json,application/json" required aria-describedby="cliredas-settings-transfer-help">
                <?php submit_button(__('Preview import', 'cliredas-analytics-dashboard'), 'secondary'); ?>
            </form>
            <?php $this->render_preview($endpoint); ?>
        </section>
        <?php
    }

    private function render_preview($endpoint)
    {
        if (is_wp_error($this->preview)) {
            echo '<p role="alert">' . esc_html($this->preview->get_error_message()) . '</p>';
            return;
        }
        if (null === $this->preview) {
            return;
        }
        $current = $this->preview['current'];
        $proposed = $this->preview['proposed'];
        ?>
        <table class="widefat striped">
            <caption class="screen-reader-text"><?php echo esc_html__('Editor access import preview', 'cliredas-analytics-dashboard'); ?></caption>
            <thead><tr><th scope="col"><?php echo esc_html__('Current Editor access', 'cliredas-analytics-dashboard'); ?></th><th scope="col"><?php echo esc_html__('Proposed Editor access', 'cliredas-analytics-dashboard'); ?></th></tr></thead>
            <tbody><tr><td><?php echo esc_html(self::access_label($current)); ?></td><td><?php echo esc_html(self::access_label($proposed)); ?></td></tr></tbody>
        </table>
        <?php if ($current === $proposed) : ?>
            <p role="status"><?php echo esc_html__('No changes needed.', 'cliredas-analytics-dashboard'); ?></p>
        <?php else : ?>
            <form method="post" action="<?php echo esc_url($endpoint); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::APPLY_ACTION); ?>">
                <input type="hidden" name="cliredas_transfer_current" value="<?php echo esc_attr((int) $current); ?>">
                <input type="hidden" name="cliredas_transfer_proposed" value="<?php echo esc_attr((int) $proposed); ?>">
                <?php wp_nonce_field(self::APPLY_ACTION, 'cliredas_apply_settings_nonce'); ?>
                <?php wp_nonce_field(self::apply_nonce_action($current, $proposed), 'cliredas_confirm_settings_nonce', false); ?>
                <p><label><input type="checkbox" name="cliredas_transfer_confirm" value="1" required> <?php echo esc_html__('I confirm this change to Editor access on this site.', 'cliredas-analytics-dashboard'); ?></label></p>
                <?php submit_button(__('Apply access change', 'cliredas-analytics-dashboard'), 'primary', 'submit', false); ?>
                <a href="<?php echo esc_url(self::settings_url()); ?>"><?php echo esc_html__('Cancel import', 'cliredas-analytics-dashboard'); ?></a>
            </form>
        <?php endif; ?>
        <?php
    }

    private static function access_label($enabled)
    {
        return $enabled ? __('Enabled', 'cliredas-analytics-dashboard') : __('Disabled', 'cliredas-analytics-dashboard');
    }

    private function render_result()
    {
        if (! isset($_GET['cliredas_transfer_result'], $_GET['cliredas_transfer_nonce'])
            || ! is_string($_GET['cliredas_transfer_result']) || ! is_string($_GET['cliredas_transfer_nonce'])) {
            return;
        }
        $code = sanitize_key(wp_unslash($_GET['cliredas_transfer_result']));
        if (! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['cliredas_transfer_nonce'])), 'cliredas_transfer_result:' . $code)) {
            return;
        }
        $messages = array(
            'saved' => __('Editor access updated.', 'cliredas-analytics-dashboard'),
            'stale' => __('Editor access changed since the preview. Upload the file again to review the current setting.', 'cliredas-analytics-dashboard'),
            'failed' => __('Editor access could not be saved. Reload Settings and try the import again.', 'cliredas-analytics-dashboard'),
        );
        if (isset($messages[$code])) {
            echo '<p role="status">' . esc_html($messages[$code]) . '</p>';
        }
    }
}
