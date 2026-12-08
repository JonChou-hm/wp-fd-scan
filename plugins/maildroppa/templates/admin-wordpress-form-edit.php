<?php
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page state for loading the selected form.
$formKey = isset($_GET['form_key']) && is_string($_GET['form_key']) ? sanitize_key(wp_unslash((string) $_GET['form_key'])) : '';
$themeFormsUrl = admin_url('admin.php?page=maildroppa-forms&tab=theme');
?>
<div class="wrap maildroppa-admin-wrap" data-maildroppa-page="wordpress-form-edit" data-form-key="<?php echo esc_attr($formKey); ?>">
    <a class="maildroppa-back-link" href="<?php echo esc_url($themeFormsUrl); ?>"><?php echo esc_html__('Theme-styled forms', 'maildroppa'); ?></a>
    <h1 id="maildroppa-wordpress-form-edit-title">
        <?php echo $formKey !== '' ? esc_html__('Edit theme-styled form', 'maildroppa') : esc_html__('Add theme-styled form', 'maildroppa'); ?>
    </h1>
    <hr class="wp-header-end" />

    <div class="maildroppa-narrow">
        <div id="maildroppa-wordpress-form-result" class="maildroppa-result" aria-live="polite"></div>

        <form id="maildroppa-wordpress-form-editor" class="maildroppa-theme-form-editor">
            <input type="hidden" name="key" value="<?php echo esc_attr($formKey); ?>">

            <section class="maildroppa-box maildroppa-theme-form-shortcode" aria-labelledby="maildroppa-wordpress-form-shortcode-title">
                <div class="maildroppa-box__body">
                    <h2 class="maildroppa-box__title" id="maildroppa-wordpress-form-shortcode-title"><?php echo esc_html__('Shortcode', 'maildroppa'); ?></h2>
                    <div class="maildroppa-code-row" <?php if ($formKey === '') : ?>hidden<?php endif; ?>>
                        <code id="maildroppa-wordpress-form-shortcode"><?php echo esc_html('[maildroppa_signup key="' . $formKey . '"]'); ?></code>
                        <button type="button" class="button" id="maildroppa-wordpress-form-shortcode-copy"><?php echo esc_html__('Copy', 'maildroppa'); ?></button>
                    </div>
                    <?php if ($formKey === '') : ?>
                        <p class="description"><?php echo esc_html__('Save this form to get its shortcode.', 'maildroppa'); ?></p>
                    <?php endif; ?>
                </div>
            </section>

            <section class="maildroppa-box" aria-labelledby="maildroppa-wordpress-form-details-title">
                <div class="maildroppa-box__header">
                    <h2 class="maildroppa-box__title" id="maildroppa-wordpress-form-details-title"><?php echo esc_html__('Details', 'maildroppa'); ?></h2>
                </div>
                <div class="maildroppa-box__body maildroppa-theme-form-details">
                    <div class="maildroppa-theme-form-control">
                        <label for="maildroppa-wordpress-form-name">
                            <?php echo esc_html__('Name', 'maildroppa'); ?>
                            <span class="maildroppa-theme-form-control__hint"><?php echo esc_html__('(only you see this)', 'maildroppa'); ?></span>
                        </label>
                        <input type="text" class="regular-text" id="maildroppa-wordpress-form-name" name="name" required>
                    </div>
                    <div class="maildroppa-theme-form-control">
                        <label for="maildroppa-wordpress-form-source"><?php echo esc_html__('Based on Maildroppa form', 'maildroppa'); ?></label>
                        <select class="regular-text" id="maildroppa-wordpress-form-source" name="maildroppaFormId" aria-describedby="maildroppa-wordpress-form-source-help" required>
                            <option value=""><?php echo esc_html__('Select', 'maildroppa'); ?></option>
                        </select>
                        <p class="description" id="maildroppa-wordpress-form-source-help"><?php echo esc_html__('Only inline forms can be used.', 'maildroppa'); ?></p>
                    </div>
                    <div class="maildroppa-theme-form-control">
                        <label for="maildroppa-wordpress-form-headline"><?php echo esc_html__('Headline', 'maildroppa'); ?></label>
                        <input type="text" class="large-text" id="maildroppa-wordpress-form-headline" name="headline">
                    </div>
                    <div class="maildroppa-theme-form-control">
                        <label for="maildroppa-wordpress-form-description"><?php echo esc_html__('Description', 'maildroppa'); ?></label>
                        <textarea class="large-text" rows="3" id="maildroppa-wordpress-form-description" name="description"></textarea>
                    </div>
                    <div class="maildroppa-theme-form-control">
                        <label for="maildroppa-wordpress-form-submit-label"><?php echo esc_html__('Button text', 'maildroppa'); ?></label>
                        <input type="text" class="regular-text maildroppa-theme-form-control__short" id="maildroppa-wordpress-form-submit-label" name="submitLabel">
                    </div>
                    <p class="maildroppa-callout"><?php echo esc_html__('Privacy consent and the post-signup message or redirect use the current Maildroppa form settings at submission time. Consent is evaluated for each visitor.', 'maildroppa'); ?></p>
                </div>
            </section>

            <section class="maildroppa-box" aria-labelledby="maildroppa-wordpress-form-fields-title">
                <div class="maildroppa-box__header">
                    <h2 class="maildroppa-box__title" id="maildroppa-wordpress-form-fields-title"><?php echo esc_html__('Fields', 'maildroppa'); ?></h2>
                    <span class="maildroppa-box__meta"><?php echo esc_html__('Email and all mandatory Maildroppa fields are always included.', 'maildroppa'); ?></span>
                </div>
                <div class="maildroppa-box__body">
                    <div id="maildroppa-wordpress-form-fields-list" class="maildroppa-theme-fields"></div>
                    <div class="maildroppa-theme-fields__add">
                        <label class="screen-reader-text" for="maildroppa-wordpress-field-picker"><?php echo esc_html__('Field', 'maildroppa'); ?></label>
                        <select id="maildroppa-wordpress-field-picker"></select>
                        <button type="button" class="button" id="maildroppa-wordpress-field-add">
                            <?php echo esc_html__('Add field', 'maildroppa'); ?>
                        </button>
                    </div>
                </div>
            </section>

            <p class="submit maildroppa-theme-form-actions">
                <button type="submit" class="button button-primary"><?php echo esc_html__('Save form', 'maildroppa'); ?></button>
                <a href="<?php echo esc_url($themeFormsUrl); ?>"><?php echo esc_html__('Cancel', 'maildroppa'); ?></a>
            </p>
        </form>
    </div>
    <section class="maildroppa-box">
        <div class="maildroppa-box__body">
            <button type="button" class="button" id="maildroppa-theme-preview-button"><?php echo esc_html__('Preview on site', 'maildroppa'); ?></button>
            <p><?php echo esc_html__('The preview uses your unsaved changes. Nothing is published or sent.', 'maildroppa'); ?></p>
            <iframe id="maildroppa-theme-preview-frame" title="<?php echo esc_attr__('Form preview', 'maildroppa'); ?>" style="width:100%;height:600px;border:1px solid #c3c4c7" hidden></iframe>
        </div>
    </section>
</div>
