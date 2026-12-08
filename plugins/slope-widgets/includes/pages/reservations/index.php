<?php
if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap">
    <h1>Slope Reservations</h1>
    <?php settings_errors(); ?>
    <div>
        <div>
            <p><?php esc_html_e('Personalizza il widget di prenotazione di Slope. Usa lo ', 'slope-widgets'); ?>
                <strong>shortcode [slope-reservations]</strong>
                <?php esc_html_e('per inserirlo dove vuoi!', 'slope-widgets'); ?>
            </p>
            <p>
                <?php esc_html_e('Per modificare il tuo ID struttura ', 'slope-widgets'); ?>
                <a href="?page=slope_settings"><?php esc_html_e('clicca qui', 'slope-widgets'); ?></a>.
            </p>
        </div>
    </div>
    <form id="slope-widget-container" action="options.php" method="post">
        <?php settings_fields('slope_options'); ?>
        <?php do_settings_sections('slope_reservations_page'); ?>
        <p class="submit">
            <input name="Submit" type="submit" class="button-primary"
                   value="<?php esc_attr_e('Salva modifiche', 'slope-widgets'); ?>" />
        </p>
    </form>
</div>
