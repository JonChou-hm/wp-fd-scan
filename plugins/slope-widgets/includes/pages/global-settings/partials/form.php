<?php
if (!defined('ABSPATH')) {
    exit;
}

use SlopeWidgets\Settings\GlobalSettingsProvider;

    $uuid = GlobalSettingsProvider::getEstablishmentId();
    $openLinksOnANewTabAttribute = GlobalSettingsProvider::shouldOpenLinksOnANewTab() ? ' checked="checked" ' : '';
?>

<div class="slp-padding-bottom-24px">
    <p>
        <?php esc_html_e('Slope Widgets funziona con gli shortcode. Se non sai cosa sono e come funzionano, consulta la', 'slope-widgets') ?> <a href="https://wordpress.org/documentation/"><?php esc_html_e('documentazione', 'slope-widgets') ?></a> <?php esc_html_e('di WordPress.', 'slope-widgets') ?>
    </p>
    <p>
        <?php esc_html_e('Se il sito web della tua struttura è multilingua e preferisci mostrare il widget di prenotazione e il booking engine in un\'altra lingua, aggiungi il parametro opzionale lang allo shortcode che inserirai nelle pagine del sito tradotte.', 'slope-widgets') ?>
    </p>
    <p>
        <?php esc_html_e('Le lingue supportate dalla barra delle prenotazioni sono italiano, inglese, francese e tedesco (it, en, fr, de).', 'slope-widgets') ?>
    </p>
    <p>
        <strong><?php esc_html_e('Shortcode supportati:', 'slope-widgets') ?></strong>
    </p>
    <ul>
        <li><strong>[slope-reservations]</strong> <?php esc_html_e('mostra widget e booking engine in base alla lingua del browser del visitatore, o in inglese se la lingua non è supportata.', 'slope-widgets') ?></li>
        <li><strong>[slope-reservations lang=en]</strong> <?php esc_html_e('mostra widget e booking engine sempre in inglese.', 'slope-widgets') ?></li>
        <li><strong>[slope-reservations lang=it]</strong> <?php esc_html_e('mostra widget e booking engine sempre in italiano.', 'slope-widgets') ?></li>
        <li><strong>[slope-reservations lang=fr]</strong> <?php esc_html_e('mostra widget e booking engine sempre in francese.', 'slope-widgets') ?></li>
        <li><strong>[slope-reservations lang=de]</strong> <?php esc_html_e('mostra widget e booking engine sempre in tedesco.', 'slope-widgets') ?></li>
        <li><strong>[slope-promo]</strong> <?php esc_html_e('mostra le promozioni in base alla lingua del browser del visitatore, o in inglese se la lingua non è supportata.', 'slope-widgets') ?></li>
        <li><strong>[slope-promo lang=en]</strong> <?php esc_html_e('mostra le promozioni sempre in inglese.', 'slope-widgets') ?></li>
        <li><strong>[slope-promo lang=it]</strong> <?php esc_html_e('mostra le promozioni sempre in italiano.', 'slope-widgets') ?></li>
        <li><strong>[slope-promo lang=fr]</strong> <?php esc_html_e('mostra le promozioni sempre in francese.', 'slope-widgets') ?></li>
        <li><strong>[slope-promo lang=de]</strong> <?php esc_html_e('mostra le promozioni sempre in tedesco.', 'slope-widgets') ?></li>
    </ul>
</div>
<div class="slp-bg-white slp-settings-container slp-container slp-padding-bottom-24px">
    <div class='slp-row'>
        <div class="col-12">
            <h1 class="slp-padding-0"><?php esc_html_e('Impostazioni Generali', 'slope-widgets'); ?></h1>
        </div>

        <div class="col-3"><?php esc_html_e('ID Struttura Slope', 'slope-widgets'); ?></div>

        <div class="col-9">
            <div class="slp-flex-adaptive-row slp-gap-10px">
                <input id="slope_uuid" name="slope_global_settings[uuid]" size="40" class="slp-margin-bottom-10px" type="text"
                       value="<?php echo esc_attr($uuid); ?>"
                       placeholder="<?php esc_attr_e('Inserisci qui l\'identificativo della tua struttura', 'slope-widgets'); ?>">
                <span>
                    <?php esc_html_e('Hai acquistato Slope ma non hai ancora l\'ID?', 'slope-widgets'); ?>
                    <a href="mailto:info@slope.it?subject=<?php echo urlencode(__('Richiesta ID Struttura da Slope Widgets WP Plugin', 'slope-widgets')); ?>">
                        <?php esc_html_e('Richiedilo ora', 'slope-widgets'); ?>
                    </a>
                </span>
            </div>
        </div>
        <div class="col-3"><?php esc_html_e('Apri il booking engine in una nuova scheda', 'slope-widgets'); ?></div>

        <div class="col-9">
            <input <?php echo esc_attr($openLinksOnANewTabAttribute); ?>
                type="checkbox"
                id="slp-open-new-tab"
                name="slope_global_settings[book_target]"
                value="1">
            <label for="slp-open-new-tab">
                <?php esc_html_e('Selezionando questa casella, il booking engine verrà aperto in una nuova scheda del browser.', 'slope-widgets'); ?>
            </label>
        </div>
    </div>
</div>
