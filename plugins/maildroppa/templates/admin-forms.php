<?php
/**
 * @var Maildroppa\Plugin\Settings              $settings
 * @var string                                 $formsTab
 * @var array<string,array{0:string,1:string}> $formsTabs
 */
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.

$appFormsUrl = untrailingslashit($settings->get_app_base_url()) . '/signup-forms';
?>
<div class="wrap maildroppa-admin-wrap" data-maildroppa-page="<?php echo $formsTab === 'theme' ? 'wordpress-forms' : 'forms'; ?>">
    <h1 class="wp-heading-inline"><?php echo esc_html__('Signup Forms', 'maildroppa'); ?></h1>
    <a class="page-title-action maildroppa-external-link" href="<?php echo esc_url($appFormsUrl); ?>" target="_blank" rel="noopener noreferrer">
        <?php echo esc_html__('Create form in Maildroppa', 'maildroppa'); ?>
        <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span>
    </a>
    <hr class="wp-header-end" />
    <?php
    $maildroppaTabs = $formsTabs;
    $maildroppaActiveTab = $formsTab;
    include MAILDROPPA_PLUGIN_DIR . 'templates/partials/admin-tabs.php';
    ?>

    <?php include MAILDROPPA_PLUGIN_DIR . 'templates/partials/setup-guide.php'; ?>
    <?php include MAILDROPPA_PLUGIN_DIR . 'templates/forms/website-signups.php'; ?>
    <?php if ($formsTab === 'theme') : ?>
        <?php include MAILDROPPA_PLUGIN_DIR . 'templates/forms/theme-forms.php'; ?>
    <?php else : ?>
        <div class="maildroppa-forms-intro">
            <p><?php echo esc_html__('Forms you design in Maildroppa. Each type has its own place: inline forms go into posts, pages and widget areas; popups and sliders can be shown on every page; landing pages have their own link.', 'maildroppa'); ?></p>
            <button type="button" class="button maildroppa-refresh-button" id="maildroppa-hosted-forms-refresh">
                <?php echo esc_html__('Refresh list', 'maildroppa'); ?>
            </button>
        </div>


        <div id="maildroppa-hosted-form-result" class="maildroppa-result" aria-live="polite"></div>

        <ul class="maildroppa-box maildroppa-hosted-forms" id="maildroppa-hosted-forms-list" aria-label="<?php echo esc_attr__('Maildroppa forms', 'maildroppa'); ?>">
            <li class="maildroppa-hosted-forms__status"><?php echo esc_html__('Loading...', 'maildroppa'); ?></li>
        </ul>

        <div class="maildroppa-box maildroppa-empty" id="maildroppa-hosted-forms-empty" hidden>
            <span class="dashicons dashicons-feedback" aria-hidden="true"></span>
            <h2 class="maildroppa-empty__title"><?php echo esc_html__('No forms yet', 'maildroppa'); ?></h2>
            <p class="maildroppa-empty__text"><?php echo esc_html__('Design a signup form in Maildroppa: inline, popup, slider or landing page. Active forms show up here automatically.', 'maildroppa'); ?></p>
            <p class="maildroppa-empty__actions">
                <a class="button button-primary maildroppa-external-link" href="<?php echo esc_url($appFormsUrl); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo esc_html__('Create a form in Maildroppa', 'maildroppa'); ?>
                    <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span>
                </a>
                <button type="button" class="button" id="maildroppa-hosted-forms-check-again"><?php echo esc_html__('Check again', 'maildroppa'); ?></button>
            </p>
        </div>

        <template id="maildroppa-inline-how-to-template">
            <div class="maildroppa-how-to">
                <div class="maildroppa-how-to__item">
                    <h3><?php echo esc_html__('In a post or page', 'maildroppa'); ?></h3>
                    <p>
                        <?php
                        echo wp_kses(
                            sprintf(
                                /* translators: %s: name of the Maildroppa signup form. */
                                __('In the block editor, click <strong>+</strong>, search for <strong>Maildroppa Form</strong> and choose “%s”.', 'maildroppa'),
                                '<span data-how-to-name></span>'
                            ),
                            ['strong' => [], 'span' => ['data-how-to-name' => true]]
                        );
                        ?>
                    </p>
                </div>
                <div class="maildroppa-how-to__item">
                    <h3><?php echo esc_html__('In a sidebar or footer', 'maildroppa'); ?></h3>
                    <p>
                        <?php
                        echo wp_kses(
                            __('Go to <strong>Appearance › Widgets</strong> and add the same block to a widget area. Classic themes use the <strong>Maildroppa Signup Form</strong> widget.', 'maildroppa'),
                            ['strong' => []]
                        );
                        ?>
                    </p>
                    <?php if (current_theme_supports('widgets') && current_user_can('edit_theme_options')) : ?>
                        <a class="button" href="<?php echo esc_url(admin_url('widgets.php')); ?>"><?php echo esc_html__('Open Widgets', 'maildroppa'); ?></a>
                    <?php endif; ?>
                </div>
                <div class="maildroppa-how-to__item">
                    <h3><?php echo esc_html__('With a shortcode', 'maildroppa'); ?></h3>
                    <p><?php echo esc_html__('For classic editors and page builders.', 'maildroppa'); ?></p>
                    <div class="maildroppa-code-row">
                        <code data-how-to-shortcode></code>
                        <button type="button" class="button" data-form-action="copy-shortcode"><?php echo esc_html__('Copy', 'maildroppa'); ?></button>
                    </div>
                </div>
            </div>
        </template>
    <?php endif; ?>
</div>
