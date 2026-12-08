<?php
if (!defined('ABSPATH')) {
    exit;
}
?>

<img
    class="vounce-logo"
    src="<?php echo esc_url(plugins_url('img/vounceai-logo-white.png', dirname(__FILE__))); ?>"
    alt="<?php esc_attr_e('Vounce AI Logo', 'vounce-ai'); ?>"
/>

<h1>
    <?php echo esc_html(get_admin_page_title()); ?>
</h1>