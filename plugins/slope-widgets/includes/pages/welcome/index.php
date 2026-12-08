<?php /* Slope Welcome */
if (!defined('ABSPATH')) {
    exit;
}

?>

<form action="#" id="slp-welcome-form">
    <div class="slope-slp-welcome">
        <h1>
            <?php esc_html_e("Benvenuto in Slope!", "slope-widgets"); ?>
        </h1>
        <h3 class="slp-font-16 slp-font-normal">
            <?php esc_html_e("Ciao e grazie per aver scaricato il nostro plugin.", "slope-widgets"); ?>
            <br>
            <?php esc_html_e('Una volta attivato il plugin vorremmo tenerti aggiornato sulle novità e sulle nuove funzionalità di Slope, software gestionale all in one per hotel.', 'slope-widgets'); ?>
        </h3>

        <div class="slp-settings-container slp-bg-white">
            <div class="slp-row">
                <div class="col-12">
                    <h3>
                        <?php esc_html_e("Nel frattempo dicci qualcosa in più su di te:", "slope-widgets"); ?>
                    </h3>
                </div>
            </div>

            <div class="slp-row">
                <div class="col-12">
                    <label class="slp-radio-title">
                        <input type="radio" name="user-type" value="employee">
                        <?php esc_html_e("Lavoro per la struttura ricettiva", "slope-widgets"); ?>
                    </label>
                </div>
                <div class="col-12">
                    <label class="slp-radio-title">
                        <input type="radio" name="user-type" value="webmaster">
                        <?php esc_html_e("Lavoro per la web agency / Sono il webmaster", "slope-widgets"); ?>
                    </label>
                </div>
                <div class="col-12">
                    <label class="slp-radio-title">
                        <input type="radio" name="user-type" value="other">
                        <?php esc_html_e("Altro", "slope-widgets"); ?>
                    </label>
                </div>
            </div>

            <div class="slp-row">
                <div class="col-12">
                    <label for="email-address-input">
                        Email
                    </label>
                    <input type="email" name="email-address" id="email-address-input" class="slp-select" value="<?php echo esc_attr(get_option('admin_email')); ?>">
                </div>
            </div>

            <div class="slp-row">
                <div class="col-12">
                    <input type="checkbox" id="slope-terms" value="1">
                    <label for="slope-terms">
                        <?php esc_html_e('Dichiaro di aver letto ed accettato l’', 'slope-widgets') ?>
                        <a href="https://www.slope.it/privacy/" target="_blank">
                            <?php esc_html_e('informativa sulla privacy', 'slope-widgets') ?>
                        </a>
                        <?php esc_html_e('ai sensi del Regolamento (UE) 2016/679 per il trattamento dei dati personali ai fini di essere ricontattato.', 'slope-widgets') ?>
                    </label>
                </div>
            </div>
        </div>

        <div id="slp-welcome-button-container">
            <a class="slp-welcome-button slp-cursor-pointer" href="<?php echo esc_url(admin_url('/admin.php?page=slope_settings')) ?>">
                <?php esc_html_e('Salta', 'slope-widgets') ?>
            </a>
            <button disabled name="Submit" type="submit" class="button-primary submit" id="slp-next-button"
                onclick="event.preventDefault(); slopeSendDataAndRedirect('<?php echo esc_url(admin_url('/admin.php?page=slope_settings')); ?>'); checkValidity()">
                <?php esc_attr_e('Avanti', 'slope-widgets'); ?>
                <span class="dashicons dashicons-arrow-right" id="slp-next-button-icon"></span>
            </button>
        </div>

    </div>
</form>
