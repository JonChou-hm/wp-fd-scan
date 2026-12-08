<?php
/**
 * @var bool   $isConnected
 * @var string $homeUrl
 * @var string $appUrl
 * @var string $helpUrl
 */
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.
?>
<div class="maildroppa-topbar">
    <a class="maildroppa-topbar__logo" href="<?php echo esc_url($homeUrl); ?>">
        <img src="<?php echo esc_url(MAILDROPPA_PLUGIN_URL . 'assets/images/maildroppa-logo.png'); ?>" width="147" height="22" alt="<?php echo esc_attr__('Maildroppa', 'maildroppa'); ?>" />
    </a>
    <div class="maildroppa-topbar__actions">
        <?php if ($isConnected) : ?>
            <span class="maildroppa-topbar__status">
                <span class="maildroppa-status-dot is-success" aria-hidden="true"></span>
                <?php echo esc_html__('Connected', 'maildroppa'); ?>
            </span>
        <?php endif; ?>
        <a class="maildroppa-topbar__app-link maildroppa-external-link" href="<?php echo esc_url($appUrl); ?>" target="_blank" rel="noopener noreferrer">
            <?php echo esc_html__('Open Maildroppa', 'maildroppa'); ?>
            <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span>
        </a>
        <a class="button maildroppa-topbar__help" href="<?php echo esc_url($helpUrl); ?>">
            <span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
            <?php echo esc_html__('Help', 'maildroppa'); ?>
        </a>
    </div>
</div>
