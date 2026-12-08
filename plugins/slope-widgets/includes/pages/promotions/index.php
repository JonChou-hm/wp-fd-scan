<?php
if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap">
    <script>
        window.addEventListener('load', function() {
            activate_page_style_promotions();
        });
    </script>
    <h1>Slope Promotions</h1>
    <div>
        <div>
            <p><?php esc_html_e('Personalizza il nuovo widget delle promozioni di Slope. Usa lo ', 'slope-widgets'); ?>
                <strong>shortcode [slope-promo]</strong>
                <?php esc_html_e('per inserirlo dove vuoi!', 'slope-widgets'); ?>
            </p>

            <p>
                <?php esc_html_e('Per modificare il tuo ID struttura ', 'slope-widgets'); ?>
                <a href="?page=slope_settings"><?php esc_html_e('clicca qui', 'slope-widgets'); ?></a>.
            </p>
        </div>
    </div>
    <?php settings_errors(); ?>
    <form action="options.php" method="post">
        <h2 class="nav-tab-wrapper">
            <a id='style_page_promotions_select' href='#' class='nav-tab' onclick='activate_page_style_promotions()'>
                <?php esc_attr_e('Stile', 'slope-widgets') ?>
            </a>
            <a id='layout_page_promotions_select' href='#' class='nav-tab' onclick='activate_page_layout_promotions()'>
                <?php esc_attr_e('Layout', 'slope-widgets') ?>
            </a>
        </h2>
        <?php settings_fields('slope_promo'); ?>
        <?php do_settings_sections('slope_promo_page'); ?>
        <p class="submit">
            <input name="Submit" type="submit" class="button-primary"
                   value="<?php esc_attr_e('Salva modifiche', 'slope-widgets'); ?>" />
        </p>
    </form>
</div>
