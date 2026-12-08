<?php
/**
 * Gestion du tableau de bord principal
 *
 * @package Tricot
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Gère le tableau de bord principal pour la gestion des traductions
 */
class Tricot_Admin_Validation
{

    /**
     * Constructeur
     */
    public function __construct()
    {
        // Rien de spécial à initialiser ici
    }

    /**
     * Retourne le HTML du dashboard
     *
     * @return string HTML du tableau de bord
     */
    public function render()
    {
        global $tricot;

        // Retour depuis Stripe (bandeau d'upgrade) : force un refresh
        // immédiat pour que la page reflète le nouvel état sans devoir
        // attendre la fenêtre de throttle.
        // phpcs:ignore
        $stripe_return = isset($_GET['tricot_upgrade']) ? sanitize_key($_GET['tricot_upgrade']) : '';
        if ($stripe_return) {
            $tricot->license->maybe_refresh(0);
        } else {
            // Rafraîchit plan / crédits / état trial depuis l'app à chaque
            // visite du Tableau de validation (throttlé à 60 s).
            $tricot->license->maybe_refresh(60);
        }

        $auto = $tricot->license->can("auto");

        // Notice post-redirection Stripe
        if ($stripe_return === '1') {
            echo '<div class="notice notice-success" style="margin:16px 20px 0 2px;border-radius:8px;">'
                . '<p style="padding:4px 0;">'
                . esc_html__('Paiement confirmé ! Votre plan a été mis à niveau et vos crédits sont maintenant disponibles.', 'tricot')
                . '</p></div>';
        } elseif ($stripe_return === 'cancelled') {
            echo '<div class="notice notice-info" style="margin:16px 20px 0 2px;border-radius:8px;">'
                . '<p style="padding:4px 0;">'
                . esc_html__('Paiement annulé. Aucun changement à votre compte — vous pouvez réessayer à partir du bandeau en haut de page.', 'tricot')
                . '</p></div>';
        }

        // Bandeau d'information plan free. Le plugin continue de DÉTECTER
        // les strings même sur free (les rows sont insérées dans
        // `wp_tricot_translations` avec `translated = NULL`) — seule la
        // traduction automatique via DeepL est gated. Sans ce bandeau,
        // l'utilisateur free voit son tableau se remplir de lignes vides
        // et ne comprend pas pourquoi rien n'est traduit. Les traductions
        // issues d'un abonnement passé (Pro / Premium / trial) restent
        // servies telles quelles tant que leurs rows n'ont pas été
        // purgées (`trial_flagged` pour les rows trial).
        if (!$auto) {
            echo '<div class="notice notice-info" style="margin:16px 20px 0 2px;border-radius:8px;">'
                . '<p style="padding:4px 0;">'
                . esc_html__('Plan actuel : Free. Tricot continue de détecter tout nouveau contenu sur votre site — les lignes vides ci-dessous attendent qu\'un plan payant active la traduction automatique. Vos traductions existantes (issues d\'un abonnement antérieur ou ajoutées manuellement) restent servies.', 'tricot')
                . '</p></div>';
        }

        ?>
        <div class=" tricot-dashboard tricot-wrap">
            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php esc_html_e('Validation table', 'tricot'); ?></h1>
                <div class="right tricot-header-actions ">
                    <button type="button" id="request-validation-by-tricot" class="tricot-button primary">
                        <i class="material-icons">fact_check</i> <?php esc_html_e('Validate with an expert', 'tricot'); ?>
                    </button>
                    <button type="button"
                            <?php if ($tricot->license->can("export")) { ?>id="export-translations"<?php } ?>
                            class="tricot-button primary <?php if (!$tricot->license->can("export")) { ?>disabled<?php } ?> ">
                        <i class="material-icons">cloud_download</i> <?php esc_html_e('Export', 'tricot'); ?>
                        <?php if (!$tricot->license->can("export")) { ?>
                            <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                                 width="17" height="20.778" viewBox="0 0 17 20.778">
                                <g>
                                    <path d="M13.222,7.65V4.722a4.722,4.722,0,0,0-9.445,0V7.65A4.722,4.722,0,0,0,0,12.278v3.778a4.722,4.722,0,0,0,4.722,4.722h7.555A4.722,4.722,0,0,0,17,16.056V12.278A4.722,4.722,0,0,0,13.222,7.65M5.667,4.722a2.833,2.833,0,0,1,5.667,0V7.556H5.667Zm5.852,8.825-.035.035L8.916,16.1a.959.959,0,0,1-1.322,0L6.375,14.9a.945.945,0,1,1,1.332-1.341l.548.538,1.889-1.889a.945.945,0,0,1,1.336-.005l.005.005a.944.944,0,0,1,.035,1.335"
                                          transform="translate(0)" fill="#91c5fc"/>
                                    <path d="M143.117,271.147l-.035.035-2.569,2.522a.959.959,0,0,1-1.322,0l-1.218-1.2a.945.945,0,1,1,1.332-1.341l.548.538,1.889-1.889a.945.945,0,0,1,1.336-.005l.005.005a.944.944,0,0,1,.035,1.335"
                                          transform="translate(-131.598 -257.6)" fill="#141443"/>
                                </g>
                            </svg>
                        <?php } ?>
                    </button>
                    <button type="button"
                            <?php if ($tricot->license->can("import")) { ?>id="import-translations"<?php } ?>
                            class="tricot-button primary <?php if (!$tricot->license->can("import")) { ?>disabled tricot-locked<?php } ?> "
                            <?php if (!$tricot->license->can("import")) { ?>
                            title="<?php echo esc_attr__('Fonctionnalité Premium — passez à un plan payant pour débloquer l\'importation.', 'tricot'); ?>"
                            <?php } ?>>
                        <i class="material-icons">cloud_upload</i> <?php esc_html_e('Import', 'tricot'); ?>
                        <?php if (!$tricot->license->can("import")) { ?>
                            <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                                 width="17" height="20.778" viewBox="0 0 17 20.778" aria-hidden="true" style="margin-left:6px;vertical-align:middle;">
                                <g>
                                    <path d="M13.222,7.65V4.722a4.722,4.722,0,0,0-9.445,0V7.65A4.722,4.722,0,0,0,0,12.278v3.778a4.722,4.722,0,0,0,4.722,4.722h7.555A4.722,4.722,0,0,0,17,16.056V12.278A4.722,4.722,0,0,0,13.222,7.65M5.667,4.722a2.833,2.833,0,0,1,5.667,0V7.556H5.667Zm5.852,8.825-.035.035L8.916,16.1a.959.959,0,0,1-1.322,0L6.375,14.9a.945.945,0,1,1,1.332-1.341l.548.538,1.889-1.889a.945.945,0,0,1,1.336-.005l.005.005a.944.944,0,0,1,.035,1.335"
                                          transform="translate(0)" fill="#91c5fc"/>
                                    <path d="M143.117,271.147l-.035.035-2.569,2.522a.959.959,0,0,1-1.322,0l-1.218-1.2a.945.945,0,1,1,1.332-1.341l.548.538,1.889-1.889a.945.945,0,0,1,1.336-.005l.005.005a.944.944,0,0,1,.035,1.335"
                                          transform="translate(-131.598 -257.6)" fill="#141443"/>
                                </g>
                            </svg>
                        <?php } ?>
                    </button>
                    <?php if (!$tricot->license->can("import")) echo "<div class='tricot_premium_only'>" . esc_html__("Importation uniquement disponible avec la version", 'tricot') . " <a href='" . esc_url(TRICOT_WP_URL) . "/changementdelicence/' target='_blank'>" . esc_html__('Premium', 'tricot') . "</a></div>"; ?>
                </div>
            </div>

            <div class="translation-summary ">
                <div class="translation-stats-summary  <?php if (!$auto) echo "section-disabled" ?>">
                    <div class="tricot-credits-count tricot-card fullheight <?php echo esc_attr(($tricot->license->get_credits() == 0) ? "tricot_credit_danger" : (($tricot->license->get_credits() < 1000) ? "tricot_credit_warning" : "")); ?>">

                        <h2><?php echo esc_html__("Available credits", "tricot") ?></h2>
                        <span><?php echo esc_html($tricot->license->get_credits()) ?></span>
                        <p>(<?php echo esc_html__("number of words you can translate", "tricot") ?>)</p>
                    </div>
                    <div class="tricot-card fullheight">
                        <div class="card-content">
                            <div class="stat-title"><?php esc_html_e('Validated translations', 'tricot'); ?></div>
                            <div class="stat-value-wrap">
                                <div class="stat-value" id="stat-validated-percentage">0</div>
                                <canvas id="stat-chart-percentage"></canvas>
                            </div>
                            <div></div>
                        </div>
                    </div>
                    <div class="tricot-card">

                        <div class="card-content">
                            <div></div>
                            <div class="stat-value" id="stat-total-strings">0</div>
                            <div class="stat-title"><?php esc_html_e('Total chains', 'tricot'); ?></div>
                            <div></div>
                        </div>
                    </div>

                    <div class="tricot-card">

                        <div class="card-content">
                            <div></div>
                            <div class="stat-value" id="stat-to-validate">0</div>
                            <div class="stat-title"><?php esc_html_e('Chains to be validated', 'tricot'); ?></div>
                            <div></div>
                        </div>
                    </div>
                    <div class="tricot-card">
                        <div class="card-content">
                            <div></div>
                            <div class="stat-value" id="stat-total-pages">0</div>
                            <div class="stat-title"><?php esc_html_e('Pages with translations', 'tricot'); ?></div>
                            <div></div>
                        </div>
                    </div>
                    <div class="tricot-card">
                        <div class="card-content">
                            <div></div>
                            <div class="stat-value" id="stat-original-words">0</div>
                            <div class="stat-title"><?php esc_html_e('Source words', 'tricot'); ?></div>
                            <div></div>
                        </div>
                    </div>
                    <?php if (!$auto) { ?>
                        <div class="pro_only">
                            <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                                 width="27.627" height="33.767" viewBox="0 0 27.627 33.767">
                                <g>
                                    <path d="M21.488,12.432V7.674a7.674,7.674,0,0,0-15.349,0v4.758A7.674,7.674,0,0,0,0,19.953v6.139a7.675,7.675,0,0,0,7.674,7.674H19.953a7.675,7.675,0,0,0,7.674-7.674V19.953a7.674,7.674,0,0,0-6.139-7.521M9.209,7.674a4.6,4.6,0,0,1,9.209,0v4.6H9.209Zm9.51,14.341q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                          transform="translate(0)" fill="#141443"/>
                                    <path d="M146.507,272.156q-.027.029-.056.056l-4.174,4.1a1.559,1.559,0,0,1-2.149,0l-1.98-1.95a1.536,1.536,0,1,1,2.164-2.179l.89.875,3.07-3.07a1.535,1.535,0,0,1,2.171-.009l.009.009a1.535,1.535,0,0,1,.056,2.17"
                                          transform="translate(-127.787 -250.141)" fill="#cbe2fe"/>
                                </g>
                            </svg>
                            <p><?php esc_html_e('Select a paid subscription to access data about your translations.', 'tricot'); ?></p>
                            <a href="<?php echo esc_url(TRICOT_WP_URL . "/changementdelicence/") ?>"
                               target="_blank"><?php esc_html_e('Upgrade to a PRO or PREMIUM subscription', 'tricot'); ?></a>
                        </div>
                    <?php } ?>
                </div>

                <div class="translation-info">
                    <div class="tricot-card">
                        <div class="card-content">
                            <div class="card-bulle">
                                <?php
                                $tricot->admin->get_mamie_texte("validation");
                                ?>
                            </div>
                            <div class="card-mami">
                                <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-mami-cercle.svg"
                                     class="trico-mami"/>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            $tricot->dom->warning_dom_missing();
            ?>
            <div class="tricot-dashboard-header">
                <div class="tricot-card">
                    <div class="card-content">
                        <div class="filters-row">
                            <div class="search-container">
                                <i class="material-icons search-icon">search</i>
                                <input type="search" id="tricot-search"
                                       placeholder="<?php esc_html_e('Search for...', 'tricot'); ?>">
                            </div>

                            <div class="tricot-dropdown">
                                <button class="tricot-button dropdown-toggle" id="column-toggle-button">
                                    <i class="material-icons">view_column</i> <?php esc_html_e('Columns', 'tricot'); ?>
                                </button>
                                <div class="dropdown-content column-toggle-dropdown">
                                    <div class="column-toggle-options">
                                        <h4><?php esc_html_e('Show/hide columns', 'tricot'); ?></h4>

                                        <label class="column-toggle-label">
                                            <input type="checkbox" class="column-toggle" data-column="original" checked>
                                            <?php esc_html_e('Original text', 'tricot'); ?>
                                        </label>

                                        <label class="column-toggle-label">
                                            <input type="checkbox" class="column-toggle" data-column="translated"
                                                   checked>
                                            <?php esc_html_e('Translation', 'tricot'); ?>
                                        </label>

                                        <label class="column-toggle-label">
                                            <input type="checkbox" class="column-toggle" data-column="lang" checked>
                                            <?php esc_html_e('Language', 'tricot'); ?>
                                        </label>

                                        <label class="column-toggle-label">
                                            <input type="checkbox" class="column-toggle" data-column="type" checked>
                                            <?php esc_html_e('Type', 'tricot'); ?>
                                        </label>

                                        <label class="column-toggle-label">
                                            <input type="checkbox" class="column-toggle" data-column="validated"
                                                   checked>
                                            <?php esc_html_e('Validated', 'tricot'); ?>
                                        </label>

                                        <label class="column-toggle-label">
                                            <input type="checkbox" class="column-toggle" data-column="source-url"
                                                   checked>
                                            <?php esc_html_e('URL Source', 'tricot'); ?>
                                        </label>

                                        <label class="column-toggle-label">
                                            <input type="checkbox" class="column-toggle" data-column="date" checked>
                                            <?php esc_html_e('Date', 'tricot'); ?>
                                        </label>

                                        <div class="column-toggle-actions">
                                            <button type="button" id="reset-columns" class="tricot-button text">
                                                <?php esc_html_e('Reset', 'tricot'); ?>
                                            </button>
                                            <button type="button" id="save-columns" class="tricot-button primary">
                                                <?php esc_html_e('Apply', 'tricot'); ?>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="tricot-dropdown">
                                <button class="tricot-button dropdown-toggle" id="filter-button">
                                    <i class="material-icons">filter_list</i> <?php esc_html_e('Filters', 'tricot'); ?>
                                </button>
                                <div class="dropdown-content filter-dropdown">
                                    <div class="filter-group">
                                        <label><?php esc_html_e('Language', 'tricot'); ?></label>
                                        <select id="tricot-filter-lang">
                                            <option value=""><?php esc_html_e('All languages', 'tricot'); ?></option>
                                        </select>
                                    </div>

                                    <div class="filter-group">
                                        <label><?php esc_html_e('Status', 'tricot'); ?></label>
                                        <select id="tricot-filter-validated">
                                            <option value="-1"><?php esc_html_e('All statuses', 'tricot'); ?></option>
                                            <option value="1"><?php esc_html_e('Validated', 'tricot'); ?></option>
                                            <option value="4"><?php esc_html_e('Migrated', 'tricot'); ?></option>
                                            <option value="0"><?php esc_html_e('Not validated', 'tricot'); ?></option>
                                            <option value="2"><?php esc_html_e('Untranslated', 'tricot'); ?></option>
                                        </select>
                                    </div>

                                    <div class="filter-group">
                                        <label><?php esc_html_e('Type', 'tricot'); ?></label>
                                        <select id="tricot-filter-type">
                                            <option value=""><?php esc_html_e('All types', 'tricot'); ?></option>
                                            <?php
                                            // On ne liste que les types effectivement présents dans
                                            // la table des traductions pour éviter de proposer des
                                            // filtres vides (ex : "Fluent Forms" alors que le site
                                            // n'a que du Gravity Forms).
                                            //
                                            // - `content` et `content-html` partagent la même option
                                            //   "Content" (le backend élargit en `IN('content','content-html')`)
                                            //   et "Unified HTML" est un cas spécifique.
                                            // - `meta` regroupe `meta:title` et `meta:description`
                                            //   via un LIKE `meta:%` côté backend.
                                            // - `link` et `media:*` ne sont pas exposés dans ce filtre
                                            //   (ils ont leur propre UI / pipeline).
                                            global $wpdb;
                                            $existing_types_raw = $wpdb->get_col("SELECT DISTINCT type FROM {$tricot->db->table_translations}"); // phpcs:ignore
                                            $existing_types = array_map('strtolower', (array) $existing_types_raw);

                                            $has_meta     = false;
                                            foreach ($existing_types as $t) {
                                                if (strpos($t, 'meta:') === 0) {
                                                    $has_meta = true;
                                                    break;
                                                }
                                            }
                                            $has_content  = in_array('content', $existing_types, true) || in_array('content-html', $existing_types, true);

                                            $type_options = array(
                                                'title'        => array('label' => esc_html__('Title', 'tricot'),           'present' => in_array('title', $existing_types, true)),
                                                'content'      => array('label' => esc_html__('Content', 'tricot'),         'present' => $has_content),
                                                'content-html' => array('label' => esc_html__('Unified HTML', 'tricot'),    'present' => in_array('content-html', $existing_types, true)),
                                                'excerpt'      => array('label' => esc_html__('Excerpt', 'tricot'),         'present' => in_array('excerpt', $existing_types, true)),
                                                'meta'         => array('label' => esc_html__('Meta', 'tricot'),            'present' => $has_meta),
                                                'gravityforms' => array('label' => esc_html__('Gravity Forms', 'tricot'),   'present' => in_array('gravityforms', $existing_types, true)),
                                                'wpforms'      => array('label' => esc_html__('WPForms', 'tricot'),         'present' => in_array('wpforms', $existing_types, true)),
                                                'fluentforms'  => array('label' => esc_html__('Fluent Forms', 'tricot'),    'present' => in_array('fluentforms', $existing_types, true)),
                                                'formidable'   => array('label' => esc_html__('Formidable Forms', 'tricot'),'present' => in_array('formidable', $existing_types, true)),
                                            );
                                            if ($tricot->license->can("woocommerce")) {
                                                $type_options['woocommerce'] = array(
                                                    'label'   => esc_html__('WooCommerce', 'tricot'),
                                                    'present' => in_array('woocommerce', $existing_types, true),
                                                );
                                            }
                                            foreach ($type_options as $value => $opt) {
                                                if (!$opt['present']) continue;
                                                printf(
                                                    '<option value="%1$s">%2$s</option>',
                                                    esc_attr($value),
                                                    esc_html($opt['label'])
                                                );
                                            }
                                            ?>
                                        </select>
                                    </div>

                                    <div class="filter-group">
                                        <label><?php esc_html_e('URL Source', 'tricot'); ?></label>
                                        <select id="tricot-filter-source-url">
                                            <option value=""><?php esc_html_e('All URLs', 'tricot'); ?></option>
                                            <!-- Les options seront remplies par JavaScript -->
                                        </select>
                                    </div>

                                    <?php if ($tricot->license->can('translation_memory')) { ?>
                                    <div class="filter-group">
                                        <label><?php esc_html_e('Translation memory', 'tricot'); ?></label>
                                        <select id="tricot-filter-tm">
                                            <option value=""><?php esc_html_e('All', 'tricot'); ?></option>
                                            <option value="has_match"><?php esc_html_e('With TM match', 'tricot'); ?></option>
                                            <option value="no_match"><?php esc_html_e('Without TM match', 'tricot'); ?></option>
                                        </select>
                                    </div>
                                    <?php } ?>

                                    <div class="filter-actions">
                                        <button type="button" id="filter-clear" class="tricot-button text">
                                            <?php esc_html_e('Reset', 'tricot'); ?>
                                        </button>
                                        <button type="button" id="filter-submit" class="tricot-button primary">
                                            <?php esc_html_e('Apply', 'tricot'); ?>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="tricot-dropdown">
                                <button class="tricot-button dropdown-toggle" id="bulk-actions-button">
                                    <i class="material-icons">playlist_add_check</i> <?php esc_html_e('Actions', 'tricot'); ?>
                                </button>
                                <div class="dropdown-content">
                                    <a href="#" class="bulk-action" data-action="validate">
                                        <i class="material-icons">check_circle</i> <?php esc_html_e('Validate', 'tricot'); ?>
                                    </a>
                                    <a href="#" class="bulk-action" data-action="invalidate">
                                        <i class="material-icons">cancel</i> <?php esc_html_e('Invalidate', 'tricot'); ?>
                                    </a>
                                    <a href="#" class="bulk-action" data-action="delete">
                                        <i class="material-icons">delete</i> <?php esc_html_e('Delete', 'tricot'); ?>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tricot-loader" style="display: none;">
                <div class="tricot-spinner"></div>
                <p class="loading-text"><?php esc_html_e('Loading translations...', 'tricot'); ?></p>
            </div>

            <div class="tricot-card main-card">
                <div class="card-content">
                    <div class="tricot-table-container">
                        <table class="tricot-table">
                            <thead>
                            <tr>
                                <th class="check-column">
                                    <label class="tricot-checkbox">
                                        <input type="checkbox" id="tricot-select-all">
                                        <span class="checkmark"></span>
                                    </label>
                                </th>
                                <th class="column-original sortable" data-column="original">
                                    <div class="th-content">
                                        <?php esc_html_e('Original text', 'tricot'); ?>
                                        <i class="material-icons sort-icon">unfold_more</i>
                                    </div>
                                </th>
                                <th class="column-translated sortable" data-column="translated">
                                    <div class="th-content">
                                        <?php esc_html_e('Translation', 'tricot'); ?>
                                        <i class="material-icons sort-icon">unfold_more</i>
                                    </div>
                                </th>
                                <th class="column-lang sortable" data-column="lang">
                                    <div class="th-content">
                                        <?php esc_html_e('Language', 'tricot'); ?>
                                        <i class="material-icons sort-icon">unfold_more</i>
                                    </div>
                                </th>
                                <th class="column-type sortable" data-column="type">
                                    <div class="th-content">
                                        <?php esc_html_e('Type', 'tricot'); ?>
                                        <i class="material-icons sort-icon">unfold_more</i>
                                    </div>
                                </th>
                                <th class="column-validated sortable" data-column="validated">
                                    <div class="th-content">
                                        <?php esc_html_e('Validated', 'tricot'); ?>
                                        <i class="material-icons sort-icon">unfold_more</i>
                                    </div>
                                </th>
                                <th class="column-source-url sortable" data-column="postid"
                                    title="<?php esc_attr_e('Trier par ordre d\'affichage : regroupé par page, puis selon la position de la chaîne sur la page.', 'tricot'); ?>">
                                    <div class="th-content">
                                        <?php esc_html_e('URL Source', 'tricot'); ?>
                                        <i class="material-icons sort-icon">unfold_more</i>
                                    </div>
                                </th>
                                <th class="column-date sortable" data-column="timestamp">
                                    <div class="th-content">
                                        <?php esc_html_e('Date', 'tricot'); ?>
                                        <i class="material-icons sort-icon">unfold_more</i>
                                    </div>
                                </th>
                                <th class="column-actions">
                                    <div class="th-content">
                                        <?php esc_html_e('Actions', 'tricot'); ?>
                                    </div>
                                </th>
                            </tr>
                            </thead>
                            <tbody id="tricot-translations-list">
                            <tr>
                                <td colspan="9" class="no-results">
                                    <div class="empty-state">
                                        <i class="material-icons">search</i>
                                        <p><?php esc_html_e('Loading translations...', 'tricot'); ?></p>
                                    </div>
                                </td>
                            </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="tricot-pagination-container">
                        <div class="items-count" id="tricot-count-display"></div>

                        <div class="items-per-page">
                            <label for="tricot-per-page"><?php esc_html_e('Lines per page:', 'tricot'); ?></label>
                            <select id="tricot-per-page" class="tricot-select">
                                <option value="20">20</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                                <option value="500">500</option>
                            </select>
                        </div>

                        <div class="pagination-controls">
                            <div class="pagination" id="tricot-pagination"></div>
                        </div>
                    </div>

                    <!-- Template pour les lignes du tableau (utilisé par JavaScript) -->
                    <script type="text/template" id="tricot-row-template">
                        <tr data-id="{{id}}" class="{{row_class}}">
                            <td class="check-column">
                                <label class="tricot-checkbox">
                                    <input type="checkbox" class="tricot-select-item" value="{{id}}">
                                    <span class="checkmark"></span>
                                </label>
                            </td>
                            <td class="column-original">
                                <div class="cell-content">{{original}}</div>
                                {{tm_indicator}}
                                <div class="translation-hints">{{glossary_matches}}</div>
                            </td>
                            <td class="column-translated">
                                <div class="editable-field" data-field="translated" data-id="{{id}}">
                                    <div class="display-text cell-content"><span>{{translated}}</span></div>
                                    <div class="edit-mode" style="display:none;">
                                        <textarea class="edit-control">{{translated}}</textarea>
                                        <div class="edit-actions">
                                            <div>
                                                <i class="material-icons copy-paste-original">content_copy</i>

                                            </div>
                                            <button class="tricot-button text cancel-edit"><?php esc_html_e('Cancel', 'tricot'); ?></button>
                                            <button class="tricot-button primary save-edit"><?php esc_html_e('Save', 'tricot'); ?></button>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="column-lang">
                                <span class="lang-tag">{{lang}}</span>
                            </td>
                            <td class="column-type">
                                <span class="type-tag">{{type_display}}</span>
                            </td>
                            <td class="column-validated">
                                {{validated_control}}
                            </td>
                            <td class="column-source-url">
                                <div class="wrap-source-url">
                                    <a href="{{source_url}}" target="_blank" class="source-url {{url_class}}">
                                        <i class="material-icons">link</i>
                                        <span class="url-text">{{source_url_display}}</span>
                                    </a>
                                    {{locations_count}}
                                </div>
                            </td>
                            <td class="column-date">
                                <div class="date-cell">{{timestamp}}</div>
                            </td>
                            <td class="column-actions">
                                <div class="action-buttons">
                                    <button type="button" class="action-button edit-translation" data-id="{{id}}"
                                            title="<?php esc_html_e('Edit', 'tricot'); ?>">
                                        <i class="material-icons">edit</i>
                                    </button>
                                    <button type="button" class="action-button delete-translation" data-id="{{id}}"
                                            title="<?php esc_html_e('Delete', 'tricot'); ?>">
                                        <i class="material-icons">delete</i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </script>

                    <!-- Template pour la pagination -->
                    <script type="text/template" id="tricot-pagination-template">
                        <button class="pagination-button first-page {{first_disabled}}" aria-label="Première page">
                            <i class="material-icons">first_page</i>
                        </button>
                        <button class="pagination-button prev-page {{prev_disabled}}" aria-label="Page précédente">
                            <i class="material-icons">chevron_left</i>
                        </button>
                        <div class="page-input">
                            <input class="current-page" id="current-page-selector" type="text" value="{{current_page}}"
                                   aria-label="Page courante">
                            <span class="page-separator">sur</span>
                            <span class="total-pages">{{total_pages}}</span>
                        </div>
                        <button class="pagination-button next-page {{next_disabled}}" aria-label="Page suivante">
                            <i class="material-icons">chevron_right</i>
                        </button>
                        <button class="pagination-button last-page {{last_disabled}}" aria-label="Dernière page">
                            <i class="material-icons">last_page</i>
                        </button>
                    </script>
                </div>
            </div>

            <!-- Template pour l'état vide -->
            <script type="text/template" id="tricot-empty-template">
                <tr>
                    <td colspan="9" class="no-results">
                        <div class="empty-state">
                            <i class="material-icons">search</i>
                            <p>{{message}}</p>
                        </div>
                    </td>
                </tr>
            </script>

            <!-- Template pour la notification -->
            <div id="tricot-notification" class="tricot-notification" style="display: none;">
                <div class="notification-content">
                    <i class="material-icons notification-icon">check_circle</i>
                    <span class="notification-message"></span>
                </div>
                <button class="close-notification">
                    <i class="material-icons">close</i>
                </button>
            </div>
        </div>

        <div id="tricot-validation-modal" class="tricot-modal tricot-validation-modal">
            <div class="tricot-modal-content"><span class="tricot-modal-close"><img
                            src="<?php echo esc_url(TRICOT_URL) ?>assets/images/close.svg" class="close"/></span>
                <div class="tricot-modal-body"></div>
            </div>
        </div>

        <?php
    }
}
