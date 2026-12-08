<?php
if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap">
    <h1>Slope Widgets</h1>
    <?php settings_errors(); ?>
    <form action="options.php" method="post">
        <?php settings_fields('slope_global_settings'); ?>
        <?php do_settings_sections('slope_settings_page'); ?>
        <p class="submit">
            <input name="Submit" type="submit" class="button-primary"
                   value="<?php esc_attr_e('Salva modifiche', 'slope-widgets'); ?>" />
        </p>
    </form>
</div>
