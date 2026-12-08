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
class Tricot_Wizard_Page
{
    
    private $step = 1;
    private $max_step = 1;
    private $automatic_options;
    
    private $switcher_options;
    
    private $alerte_message;
    private $notice_type = "success";
    
    /**
     * Constructeur
     */
    public function __construct()
    {
        
        global $tricot;
        if (!$tricot->license->license_valid()) {
            $this->step = 1;
            $this->max_step = 1;
        } else {
            $this->max_step = get_option('tricot_wizard_max_step', 2);
            // phpcs:ignore
            if (isset($_POST['step'])) {
                // phpcs:ignore
                $step = (int)sanitize_text_field(wp_unslash($_POST['step']));
            } else {
                // phpcs:ignore
                $step = (isset($_GET['step'])) ? (int)sanitize_text_field(wp_unslash($_GET['step'])) : null;
            }
            if (isset($step) && ($step <= $this->max_step || ($step == 6 && $this->max_step == 5)) && $step >= 1) {
                $this->step = $step;
            } else {
                $this->step = $this->max_step;
            }
        }
    }
    
    
    public function save()
    {
        global $tricot;
        switch ($this->step) {
            case 1:
                $resultat = null;
                // phpcs:ignore
                if (isset($_POST["free"])) {
                    // phpcs:ignore
                    $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : null;
                    // phpcs:ignore
                    $firstname = isset($_POST['firstname']) ? sanitize_text_field(wp_unslash($_POST['firstname'])) : null;
                    // phpcs:ignore
                    $lastname = isset($_POST['lastname']) ? sanitize_text_field(wp_unslash($_POST['lastname'])) : null;
                    // phpcs:ignore
                    $company = isset($_POST['company']) ? sanitize_text_field(wp_unslash($_POST['company'])) : null;

                    // Preview mode: the "Essai gratuit 7 jours" button posts `trial=1`.
                    // phpcs:ignore
                    $purchase = isset($_POST['purchase']) ? sanitize_key(wp_unslash($_POST['purchase'])) : '';
                    if (isset($_POST["trial"]) && (int)$_POST["trial"] === 1) {
                        $resultat = $tricot->api->setup_trial($email, $firstname, $lastname, $company);
                    } elseif (in_array($purchase, array('pro', 'premium'), true)) {
                        // Achat direct d'un plan payant : l'app crée le compte
                        // et renvoie une URL Stripe Checkout vers laquelle on
                        // redirige. La licence (en free par défaut) est déjà
                        // enregistrée localement ; le webhook Stripe l'upgrade
                        // en pro/premium à la confirmation du paiement.
                        $resultat = $tricot->api->setup_free($email, $firstname, $lastname, $company, $purchase);
                    } else {
                        $resultat = $tricot->api->setup_free($email, $firstname, $lastname, $company);
                    }
                } else {
                    // phpcs:ignore
                    $license_key = isset($_POST['license_key']) ? sanitize_text_field(wp_unslash($_POST['license_key'])) : null;
                    if ($license_key) {
                        if (!$tricot->license->license_valid()) {
                            $resultat = $tricot->api->setup_license($license_key);
                        } else {
                            $resultat = $tricot->api->check_license($license_key, null, true);
                        }
                        
                    }
                }
                
                if ($resultat && $resultat["valide"]) {
                    if ($this->max_step <= 1) {
                        update_option('tricot_wizard_max_step', 2);
                    }
                    // Achat direct : si l'app a renvoyé une URL Stripe
                    // Checkout, on y redirige le client avant l'étape 2.
                    // Le retour de Stripe pointera vers step=2 (configuré
                    // dans setup_free() via return_url).
                    if (!empty($resultat['checkout_url'])) {
                        wp_redirect($resultat['checkout_url']);
                        exit;
                    }
                    wp_safe_redirect(admin_url("admin.php?page=tricot-wizard&step=2"));
                    exit;
                } else {
                    $this->alerte_message = $resultat["message"];
                    $this->notice_type = "error";
                }
                
                break;
            case 2:
                
                $active_languages = $tricot->langues_actives();
                $languages_supported = $tricot->languages_supported();
                // sanatized in loop
                // phpcs:ignore
                $languages = isset($_POST['languages']) ? $_POST['languages'] : null;
                
                if ($languages) {
                    $save_active_languages = [];
                    $save_active_languages[$tricot->default_language] = $active_languages[$tricot->default_language];
                    
                    // phpcs:ignore
                    foreach ($languages as $code) {
                        $code = sanitize_text_field(wp_unslash($code));
                        $support_lang = $languages_supported[$code];
                        if (isset($support_lang) && $support_lang) {
                            $lang = $support_lang["code"];
                            if (isset($active_languages[$lang])) {
                                $save_active_languages[$lang] = $active_languages[$lang];
                            } else {
                                $save_active_languages[$lang] = array(
                                    "native_name" => $support_lang["name"],
                                    "name" => $support_lang["oname"],
                                    "locale" => $support_lang["locale"],
                                    "date_format" => $support_lang["date_format"],
                                    "time_format" => $support_lang["time_format"],
                                    "code_type" => $code,
                                    "public" => true,
                                    "auto" => false);
                            }
                        } else {
                            if (isset($active_languages[$code])) {
                                $save_active_languages[$code] = $active_languages[$code];
                            }
                        }
                        
                        
                    }
                    
                    
                    update_option('tricot_active_languages', $save_active_languages);
                    $tricot->langues_actives(true);
                    flush_rewrite_rules(false);
                    $tricot->api->send_active_languages();
                    $tricot->admin->install_language_and_load_textdomain();
                    
                    if ($this->max_step <= 2) {
                        update_option('tricot_wizard_max_step', 3);
                    }
                    wp_safe_redirect(admin_url("admin.php?page=tricot-wizard&step=3"));
                    exit;
                } else {
                    $this->alerte_message = __("Please select a language", "tricot");
                    $this->notice_type = "error";
                }
                exit;
                break;
            case 3:
                
                $auto = $tricot->license->can("auto");
                
                // phpcs:ignore
                $is_auto = isset($_POST['auto_lang']);
                
                $active_languages = $tricot->langues_actives();
                $languages_supported = $tricot->languages_supported();
                if ($active_languages) {
                    foreach ($active_languages as $code => &$lang) {
                        $support_lang = $languages_supported[$lang["code_type"]];
                        if (isset($support_lang) && $support_lang && $tricot->default_language != $code) {
                            $lang["auto"] = $is_auto;
                        }
                    }
                }
                update_option('tricot_active_languages', $active_languages);
                $tricot->api->send_active_languages();
                
                //Validation inside if
                // phpcs:ignore
                if ($_POST["automatic_options"]) {
                    // phpcs:ignore
                    $automatic_options = $_POST["automatic_options"];
                    $this->automatic_options = array();
                    
                    $this->automatic_options["post_type"]["post"] = isset($automatic_options["post_type"]) && in_array("post", $automatic_options["post_type"]) && $auto;
                    $this->automatic_options["post_type"]["page"] = isset($automatic_options["post_type"]) && in_array("page", $automatic_options["post_type"]) && $auto;
                    
                    $custom_post_types = get_post_types(array(
                        'public' => true,
                        '_builtin' => false
                    ), 'names');
                    
                    foreach ($tricot->ui_excluded_post_types() as $excluded) {
                        unset($custom_post_types[$excluded]);
                    }
                    foreach ($custom_post_types as $post_type) {
                        $this->automatic_options["post_type"][$post_type] = isset($automatic_options["post_type"]) && in_array($post_type, $automatic_options["post_type"]) && $auto;
                    }
                    $this->automatic_options["seo"] = isset($automatic_options['seo']) && $auto;
                    update_option('tricot_automatic_options', $this->automatic_options);
                    
                }
                if ($this->max_step <= 3) {
                    update_option('tricot_wizard_max_step', 4);
                }
                wp_safe_redirect(admin_url("admin.php?page=tricot-wizard&step=4"));
                exit;
                break;
            case 4:
                $this->switcher_options = get_option('tricot_language_switcher_options', array());

                // phpcs:ignore
                if (isset($_POST["language_switcher_options"]["floating_options"])) {
                    // phpcs:ignore
                    $posted_floating = $_POST["language_switcher_options"]["floating_options"];

                    $existing_floating = isset($this->switcher_options['floating_options']) ? $this->switcher_options['floating_options'] : array();

                    $existing_floating['enabled'] = !empty($posted_floating['enabled']);

                    $allowed_positions = array('top-left', 'top-right', 'bottom-left', 'bottom-right');
                    $existing_floating['position'] = isset($posted_floating['position']) && in_array($posted_floating['position'], $allowed_positions, true)
                        ? sanitize_text_field($posted_floating['position']) : 'bottom-right';

                    $allowed_styles = array('flag_only', 'flag_name', 'name');
                    $existing_floating['display_style'] = isset($posted_floating['display_style']) && in_array($posted_floating['display_style'], $allowed_styles, true)
                        ? sanitize_text_field($posted_floating['display_style']) : 'flag_name';

                    $this->switcher_options['floating_options'] = $existing_floating;
                    update_option('tricot_language_switcher_options', $this->switcher_options);
                }
                
                if ($this->max_step <= 4) {
                    update_option('tricot_wizard_max_step', 5);
                }
                wp_safe_redirect(admin_url("admin.php?page=tricot-wizard&step=5"));
                exit;
                break;
            case 5:
                wp_safe_redirect(admin_url("admin.php?page=tricot-wizard&step=6&start_manual_detection=1"));
                exit;
                break;
        }
        
    }
    
    public function render()
    {
        global $tricot;
        ?>
        <div class="tricot-wrap"><?php
        $this->steps_header();
        
        switch ($this->step) {
            case 1:
                // phpcs:ignore
                if (isset($_GET["free"]) && !$tricot->license->license_valid()) {
                    $this->stepfree();
                } else {
                    $this->step1();
                }
                break;
            case 2:
                $this->step2();
                break;
            case 3:
                $this->step3();
                break;
            case 4:
                $this->step4();
                break;
            case 5:
                $this->step5();
                break;
            case 6:
                $this->step6();
                break;
        }
        ?></div><?php
    }
    
    public function steps_header()
    {
        global $tricot;
        ?>
        <div class="tricot-steps">
            <a href="<?php echo esc_html(admin_url("admin.php?page=tricot-wizard&step=1")); ?>"
               class="step step1 active">
                <div class="check"><i class="material-icons">check</i></div>
                <div class="line"></div>
                <h3><?php esc_html_e('Activate your license', 'tricot'); ?></h3>
            </a>
            <a <?php if ($this->max_step >= 2) { ?> href="<?php echo esc_html(admin_url("admin.php?page=tricot-wizard&step=2")); ?>" <?php } ?>
                    class="step step2 <?php if ($this->step >= 2) { ?> active <?php } ?>  <?php if ($this->max_step < 2) { ?> disable <?php } ?>">
                <div class="check"><i class="material-icons">check</i></div>
                <div class="line"></div>
                <h3><?php esc_html_e('Select a language', 'tricot'); ?></h3>
            </a>
            <a <?php if ($this->max_step >= 3) { ?>  href="<?php echo esc_html(admin_url("admin.php?page=tricot-wizard&step=3")); ?>" <?php } ?>
                    class="step step3 <?php if ($this->step >= 3) { ?> active <?php } ?> <?php if ($this->max_step < 3) { ?> disable <?php } ?>">
                <div class="check"><i class="material-icons">check</i></div>
                <div class="line"></div>
                <h3><?php esc_html_e('Configure translation', 'tricot'); ?></h3>
            </a>
            <a <?php if ($this->max_step >= 4) { ?>  href="<?php echo esc_html(admin_url("admin.php?page=tricot-wizard&step=4")); ?>" <?php } ?>
                    class="step step4 <?php if ($this->step >= 4) { ?> active <?php } ?> <?php if ($this->max_step < 4) { ?> disable <?php } ?>">
                <div class="check"><i class="material-icons">check</i></div>
                <div class="line"></div>
                <h3><?php esc_html_e('Display a language selector', 'tricot'); ?></h3>
            </a>
            <a <?php if ($this->max_step >= 5) { ?>  href="<?php echo esc_html(admin_url("admin.php?page=tricot-wizard&step=5")); ?>" <?php } ?>
                    class="step step5 <?php if ($this->step >= 5) { ?> active <?php } ?> <?php if ($this->max_step < 5) { ?>  disable <?php } ?>">
                <div class="check"><i class="material-icons">check</i></div>
                <div class="line"></div>
                <h3><?php esc_html_e('Start the detection process', 'tricot'); ?></h3>
            </a>
        </div>

        <?php
            $tricot->dom->warning_dom_missing();
       ?>
        
        <?php if (isset($this->alerte_message) && $this->alerte_message) { ?>

        <div class="notice notice-<?php echo esc_attr($this->notice_type); ?>">
            <?php echo esc_html($this->alerte_message); ?>
        </div>
    
    <?php } ?>
        
        <?php
        
    }
    
    
    public function stepfree()
    {
        global $tricot;
        $license_key = $tricot->license->get_license();

        // Période d'essai : quand l'utilisateur arrive ici via `?trial=1`,
        // l'intention primaire est l'essai — on pré-remplit le champ caché
        // pour que le bouton par défaut crée un compte d'essai. Sinon
        // fallback sur le plan free.
        // phpcs:ignore
        $is_trial_intent = isset($_GET['trial']) && $_GET['trial'] === '1';
        // Achat direct Pro/Premium depuis le wizard : création du compte
        // + redirection Stripe Checkout en un seul flow.
        // phpcs:ignore
        $purchase_intent = isset($_GET['purchase']) ? sanitize_key($_GET['purchase']) : '';
        if (!in_array($purchase_intent, array('pro', 'premium'), true)) $purchase_intent = '';

        if ($purchase_intent) {
            $title = $purchase_intent === 'premium'
                ? __('Acheter le plan Premium', 'tricot')
                : __('Acheter le plan Pro', 'tricot');
        } else {
            $title = $is_trial_intent
                ? __('Démarrer votre période d\'essai de 7 jours', 'tricot')
                : __('Créer votre compte gratuit et obtenir votre clé de licence', 'tricot');
        }
        ?>
        <div class="tricot-card tricot-wizard-page tricot-wizard-step-free">

            <form class="content" id="form_wizard_step_free" method="post" action="">
                <?php wp_nonce_field('tricot_wizard_nonce', 'tricot_wizard_nonce'); ?>
                <h2><?php echo esc_html($title) ?></h2>

                <?php if ($is_trial_intent): ?>
                    <div style="background:rgba(59,130,246,.08);border-left:4px solid #3b82f6;padding:10px 14px;border-radius:4px;margin-bottom:16px;font-size:13px;">
                        <strong><?php esc_html_e('Période d\'essai de 7 jours', 'tricot'); ?></strong> —
                        <?php esc_html_e('3 000 crédits de traduction et toutes les fonctionnalités premium. Aucune carte de crédit requise. Les traductions seront retirées à la fin de l\'essai si vous ne passez pas à un plan payant.', 'tricot'); ?>
                    </div>
                <?php elseif ($purchase_intent): ?>
                    <div style="background:rgba(16,185,129,.08);border-left:4px solid #10b981;padding:10px 14px;border-radius:4px;margin-bottom:16px;font-size:13px;">
                        <strong>
                            <?php echo $purchase_intent === 'premium'
                                ? esc_html__('Plan Premium', 'tricot')
                                : esc_html__('Plan Pro', 'tricot'); ?>
                        </strong> —
                        <?php esc_html_e('Créez votre compte ci-dessous. Vous serez ensuite redirigé vers Stripe pour compléter le paiement. Votre licence s\'active automatiquement et vous revenez directement à l\'étape suivante du wizard.', 'tricot'); ?>
                    </div>
                <?php endif; ?>

                <div class="form-field">
                    <label for="email"><?php echo esc_html__("Email", "tricot") ?> *</label>
                    <input type="text" name="email" id="email" required
                           class="regular-text">
                </div>

                <div class="flex-content">
                    <div class="col-content form-field">
                        <label for="firstname"><?php echo esc_html__("First Name", "tricot") ?> *</label>
                        <input type="text" name="firstname" id="firstname" required
                               class="regular-text">
                    </div>
                    <div class="col-content form-field">
                        <label for="lastname"><?php echo esc_html__("Last Name", "tricot") ?> *</label>
                        <input type="text" name="lastname" id="lastname" required
                               class="regular-text">
                    </div>
                </div>
                <div class="form-field">
                    <label for="company"><?php echo esc_html__("Company name", "tricot") ?> *</label>
                    <input type="text" name="company" id="company" required
                           class="regular-text">
                </div>
                <hr>

                <div class="submit">
                    <div><?php echo esc_html__("* Required fields", "tricot") ?></div>
                    <input type="hidden" name="step" value="1">
                    <input type="hidden" name="free" value="1">
                    <input type="hidden" name="trial" id="tricot-trial-field" value="<?php echo $is_trial_intent ? '1' : '0'; ?>">
                    <input type="hidden" name="purchase" value="<?php echo esc_attr($purchase_intent); ?>">

                    <?php if ($purchase_intent): ?>
                        <input type="submit"
                               class="tricot-button primary"
                               value="<?php echo esc_attr(sprintf(
                                   /* translators: %s: plan name */
                                   __('Continuer vers le paiement %s', 'tricot'),
                                   ucfirst($purchase_intent)
                               )); ?>"/>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=tricot-wizard&step=1&free=1&trial=1')); ?>"
                           style="margin-left:10px;font-size:12px;">
                            <?php esc_html_e('Ou essayer gratuitement 7 jours', 'tricot'); ?>
                        </a>
                    <?php elseif ($is_trial_intent): ?>
                        <input type="submit"
                               class="tricot-button primary"
                               value="<?php echo esc_attr__("Démarrer ma période d'essai de 7 jours", "tricot") ?>"/>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=tricot-wizard&step=1&free=1')); ?>"
                           style="margin-left:10px;font-size:12px;"
                           onclick="document.getElementById('tricot-trial-field').value='0';">
                            <?php esc_html_e('Ou continuer avec le plan gratuit (sans IA)', 'tricot'); ?>
                        </a>
                    <?php else: ?>
                        <input type="submit"
                               class="tricot-button primary"
                               name="tricot_start_trial"
                               value="<?php echo esc_attr__("Démarrer la période d'essai de 7 jours", "tricot") ?>"
                               onclick="document.getElementById('tricot-trial-field').value='1';"/>
                        <input type="submit" class="tricot-button"
                               value="<?php echo esc_attr__("Continuer avec le plan gratuit", "tricot") ?>"/>
                    <?php endif; ?>
                </div>
            </form>
            <div class="sidebar">
                <div class="card-bulle">
                    <h3><?php echo esc_html__("Essayez Tricot pendant 7 jours", "tricot") ?></h3>
                    <p><?php echo esc_html__("Démarrez une période d'essai de 7 jours avec 3 000 crédits de traduction. Vos traductions seront visibles sur votre site pendant l'essai. Passez à un plan payant avant la fin pour les conserver.", "tricot") ?></p>
                    <p><small><?php echo esc_html__("Sinon, le plan gratuit vous permet d'entrer vos traductions manuellement (pas de crédits, pas d'IA).", "tricot") ?></small></p>
                </div>
                <div class="card-mami">
                    <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-mami.svg"
                         class="tricot-mami"/>
                </div>
            </div>
        </div>
        <?php

    }
    
    public function step1()
    {
        global $tricot;
        $license_key = $tricot->license->get_license();
        
        ?>
        <div class="tricot-card tricot-wizard-page tricot-wizard-step-1">

            <form class="content" id="form_wizard_step1" method="post" action="">
                <?php wp_nonce_field('tricot_wizard_nonce', 'tricot_wizard_nonce'); ?>
                <h2><?php echo esc_html__("Log in", "tricot") ?>
                    <br/><?php echo esc_html__("to activate Tricot", "tricot") ?></h2>
                <div class="form-field">
                    <label for="license_key"><?php echo esc_html__("License key", "tricot") ?></label>
                    <input type="text" name="license_key" id="license_key" required
                           class="regular-text"
                           value="<?php echo esc_attr($license_key) ?>">
                </div>
                <div class="submit">
                    <input type="hidden" name="step" value="1">
                    <input type="submit" class="tricot-button primary"
                           value="<?php echo esc_html__("Continue", "tricot") ?>"/>
                </div>
            </form>
            
            <?php if (true) { //!$tricot->license->license_valid() ?>
                <div class="sidebar">
                    <div>
                        <h2><?php esc_html_e('Don\'t have a license yet?', 'tricot'); ?>
                            <br/><?php esc_html_e('Choose a plan', 'tricot'); ?></h2>
                        <p><?php esc_html_e('Plans that are easy to understand,', 'tricot'); ?>
                            <br/><?php esc_html_e('with no surprises or complicated calculations.', 'tricot'); ?></p>
                    </div>
                    <div class="plans">
                        <div class="plan selected" data-plan="pro">
                            <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/pro.png" class="trico-pro">
                            <div><?php esc_html_e('PRO', 'tricot'); ?></div>
                            <div class="price">
                                <?php esc_html_e('$240+tax/year', 'tricot'); ?><br/>
                                <small><?php esc_html_e('+ 3 000 crédits de traduction gratuits', 'tricot'); ?></small>
                            </div>
                            <div class="check"><i class="material-icons">check</i></div>
                        </div>
                        <div class="plan" data-plan="premium">
                            <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/premium.png" class="trico-premium">
                            <div><?php esc_html_e('PREMIUM', 'tricot'); ?></div>
                            <div class="price">
                                <?php esc_html_e('$480+tax/year', 'tricot'); ?><br/>
                                <small><?php esc_html_e('+ 70,000 free translation credits', 'tricot'); ?></small>
                            </div>
                            <div class="check"><i class="material-icons">check</i></div>
                        </div>

                    </div>
                    <div class="btns_sidebar">
                        <a class="more-details" href="<?php echo esc_url(TRICOT_WP_URL) ?>"
                           target="_blank"><?php esc_html_e('More details', 'tricot'); ?></a>
                        <button type="button" class="tricot-button primary"
                                id="btn-select-plan"><?php esc_html_e('Get this plan', 'tricot'); ?></button>
                    </div>

                    <?php
                    // Période d'essai : met en avant l'essai gratuit comme
                    // voie primaire "try before you buy" entre les plans
                    // payants et le lien plan free limité.
                    ?>
                    <div class="trial-cta" style="margin-top:20px;padding:16px;border:2px solid #3b82f6;border-radius:8px;background:rgba(59,130,246,.05);text-align:center;">
                        <div style="font-weight:600;font-size:15px;margin-bottom:4px;">
                            <?php esc_html_e('Essayez Tricot gratuitement pendant 7 jours', 'tricot'); ?>
                        </div>
                        <div style="font-size:12px;color:#555;margin-bottom:10px;">
                            <?php esc_html_e('3 000 crédits de traduction et toutes les fonctionnalités premium. Aucune carte de crédit requise.', 'tricot'); ?>
                        </div>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=tricot-wizard&step=1&free=1&trial=1')) ?>"
                           class="tricot-button primary" style="background:#3b82f6;border-color:#3b82f6;">
                            <?php esc_html_e('Démarrer ma période d\'essai de 7 jours', 'tricot'); ?>
                        </a>
                    </div>

                    <div class="free-plan" style="margin-top:12px;">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=tricot-wizard&step=1&free=1')) ?>"><?php esc_html_e('Continuer avec la version limitée (sans IA)', 'tricot'); ?></a>
                    </div>
                </div>
            <?php } ?>
        </div>
        <?php

    }
    
    public function step2()
    {
        global $tricot;
        $languages_supported = $tricot->languages_supported();
        $langues_actives = $tricot->langues_actives();
        ?>
        <div class="tricot-card tricot-wizard-page tricot-wizard-step-2">
            <form id="form_wizard_step2" method="post" action="">
                <?php wp_nonce_field('tricot_wizard_nonce', 'tricot_wizard_nonce'); ?>
                <div class="section">
                    <div class="content">
                        <h2><?php echo esc_html__("Add a translation language", "tricot") ?></h2>
                        <p><?php echo esc_html__("Detected source language:", "tricot") ?> <span
                                    class="current_language"><?php echo esc_html($langues_actives[$tricot->default_language]["native_name"]); ?></span>
                        </p>
                        <p class="tricot-hint"><?php
                            printf(
                                /* translators: %s: link to WordPress general settings */
                                esc_html__('Wrong language? Update your site language in %s.', 'tricot'),
                                '<a href="' . esc_url(admin_url('options-general.php')) . '">' . esc_html__('Settings > General', 'tricot') . '</a>'
                            );
                        ?></p>

                        <div class="form-field">
                            <label for="language"><?php echo esc_html__("Select one or more target languages", "tricot") ?></label>
                            <select name="languages[]" id="languages" required multiple="multiple">
                                
                                <?php
                                if ($languages_supported) {
                                    foreach ($languages_supported as $lang => $langue) {
                                        if ($tricot->default_language != $langue["code"] && $langue["show"] && $lang != "other") {
                                            $langue_name = $langue["name"];
                                            if ($langue["extra"]) {
                                                $langue_name .= " (" . $langue["extra"] . ")";
                                            }
                                            if ($langue["oname"]) {
                                                $langue_name .= " (" . $langue["oname"] . ")";
                                            }
                                            ?>
                                            <option value="<?php echo esc_attr($lang); ?>" <?php echo (isset($langues_actives[$langue["code"]]) && $langues_actives[$langue["code"]]["code_type"] == $lang) ? "selected" : ""; ?>><?php echo esc_html($langue_name) ?></option>
                                            <?php
                                        }
                                    }
                                    if ($langues_actives) {
                                        foreach ($langues_actives as $lang => $langue) {
                                            if (!isset($languages_supported[$langue["code_type"]])) {
                                                ?>
                                                <option value="<?php echo esc_attr($lang); ?>"
                                                        selected><?php echo esc_html($langue["name"]) ?></option>
                                                <?php
                                            }
                                        }
                                    }
                                }
                                ?>
                            </select>
                        </div>
                    </div>
                    <div class="sidebar">
                        <div class="card-bulle">
                            <h3><?php echo esc_html__("Select the languages into which you want to translate your site.", "tricot") ?></h3>
                            <p><?php echo esc_html__("Your current content will be available in each selected target language. You can add more languages later from the Tricot settings.", "tricot") ?></p>
                        </div>
                        <div class="card-mami">
                            <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-mami-cercle.svg"
                                 class="trico-mami"/>
                        </div>
                    </div>
                </div>
                <div class="wizard-submit">
                    <a href="<?php echo esc_html(admin_url("admin.php?page=tricot-wizard&step=1")); ?>"
                       class="tricot-button secondary"> <?php echo esc_html__("Back", "tricot") ?></a>
                    <input type="hidden" name="step" value="2">
                    <input type="submit" class="tricot-button primary"
                           value="<?php echo esc_html__("Continue", "tricot") ?>"/>
                </div>
            </form>
        </div>
        <?php
    }
    
    public function step3()
    {
        global $tricot;
        $this->automatic_options = $tricot->automatic_options();
        $auto = $tricot->license->can("auto");
        $first_run = !get_option('tricot_automatic_options', false);
        ?>
        <div class="tricot-card tricot-wizard-page tricot-wizard-step-3">
            <form id="form_wizard_step3" method="post" action="">
                <?php wp_nonce_field('tricot_wizard_nonce', 'tricot_wizard_nonce'); ?>
                <div class="section">
                    <div class="content">
                        <h2><?php echo esc_html__("Select the types of content to translate automatically", "tricot") ?></h2>
                        <p><b><?php echo esc_html__("Automatic translation", "tricot") ?></b><br/>
                            <?php echo esc_html__("With the PRO and PREMIUM subscriptions, Tricot generates an automatic translation of your content as soon as it is detected.", "tricot") ?>
                        </p>
                        <p><?php echo esc_html__("The translation will be performed automatically for the selected content and languages.", "tricot") ?></p>
                        <br/>
                        <div class="option-group">
                            <label class="tricot-switch">
                                <input type="checkbox" name="auto_lang"
                                       class="tricot-checkbox tricot-atuo"
                                       value="post" <?php if (!$auto) echo "disabled" ?>
                                    <?php checked($auto, true); ?>>
                                <span class="slider round"></span>
                            </label>
                            <span class="text"><b><?php esc_html_e('Enable automatic translation', 'tricot'); ?></b><br/><?php esc_html_e('This feature uses your credits', 'tricot'); ?></span>
                        </div>
                    </div>
                    <div class="sidebar <?php if (!$auto) echo "section-disabled checked" ?>">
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
                                <p><?php esc_html_e('Enjoy the full power of Tricot by upgrading to a paid subscription', 'tricot'); ?></p>
                                <a href="<?php echo esc_url(TRICOT_WP_URL . "/changementdelicence/") ?>"
                                   target="_blank"><?php esc_html_e('Upgrade to a PRO or PREMIUM subscription', 'tricot'); ?></a>
                            </div>
                        <?php } ?>
                        <h3><?php echo esc_html__("Types of content to be translated automatically", "tricot") ?></h3>
                        <div class="option-group">
                            <label class="tricot-switch">
                                <input type="checkbox" name="automatic_options[post_type][]"
                                       class="tricot-checkbox tricot-post-type"
                                       value="post" <?php if (!$auto) echo "disabled checked" ?>
                                    <?php checked(($first_run && $auto) || (isset($this->automatic_options['post_type']['post']) && $auto && $this->automatic_options['post_type']['post']), true); ?>>
                                <span class="slider round"></span>
                            </label>
                            <span class="text"><?php esc_html_e('Articles', 'tricot'); ?></span>
                        </div>

                        <div class="option-group">
                            <label class="tricot-switch">
                                <input type="checkbox" name="automatic_options[post_type][]"
                                       class="tricot-checkbox tricot-post-type"
                                       value="page" <?php if (!$auto) echo "disabled checked" ?>
                                    <?php checked(($first_run && $auto) || (isset($this->automatic_options['post_type']['page']) && $auto && $this->automatic_options['post_type']['page']), true); ?>>
                                <span class="slider round"></span>
                            </label>
                            <span class="text"><?php esc_html_e('Pages', 'tricot'); ?></span>
                        </div>
                        <?php $custom_post_types = get_post_types(array(
                            'public' => true,
                            '_builtin' => false
                        ), 'names');
                        
                        foreach ($tricot->ui_excluded_post_types() as $excluded) {
                            unset($custom_post_types[$excluded]);
                        }
                        foreach ($custom_post_types as $post_type) {
                            $postType = get_post_type_object($post_type);
                            
                            
                            if ($postType) {
                                $type = esc_html($postType->labels->name);
                            } else {
                                $type = esc_html($post_type);
                            }
                            ?>
                            <div class="option-group">
                                <label class="tricot-switch">
                                    <input type="checkbox" name="automatic_options[post_type][]"
                                           class="tricot-checkbox tricot-post-type"
                                           value="<?php echo esc_attr($post_type) ?>" <?php if (!$auto) echo "disabled checked" ?>
                                        <?php checked(($first_run && $auto) || (isset($this->automatic_options['post_type'][$post_type]) && $auto && $this->automatic_options['post_type'][$post_type]), true); ?>>
                                    <span class="slider round"></span>
                                </label>
                                <span class="text"><?php echo esc_html($type) ?></span>
                            </div>
                        <?php } ?>
                        <div class="option-group">
                            <label class="tricot-switch">
                                <input type="checkbox" name="automatic_options[seo]"
                                       class="tricot-checkbox tricot-post-type"
                                       value="seo" <?php if (!$auto) echo "disabled checked" ?>
                                    <?php checked(($first_run && $auto) || (!empty($this->automatic_options['seo']) && $auto), true); ?>
                                >
                                <span class="slider round"></span>
                            </label>
                            <span class="text"><?php esc_html_e('SEO content', 'tricot'); ?></span>
                        </div>
                    </div>
                </div>
                <div class="wizard-submit">
                    <a href="<?php echo esc_html(admin_url("admin.php?page=tricot-wizard&step=2")); ?>"
                       class="tricot-button secondary"> <?php echo esc_html__("Back", "tricot") ?></a>
                    <input type="hidden" name="step" value="3">
                    <input type="submit" class="tricot-button primary"
                           value="<?php echo esc_html__("Continue", "tricot") ?>"/>
                </div>
            </form>
        </div>
        <?php
    }
    
    public function step4()
    {
        global $tricot;

        $this->switcher_options = get_option('tricot_language_switcher_options', array());
        $floating = isset($this->switcher_options['floating_options']) ? $this->switcher_options['floating_options'] : array();
        $floating_enabled = !empty($floating['enabled']);
        $floating_position = isset($floating['position']) ? $floating['position'] : 'bottom-right';
        $floating_display = isset($floating['display_style']) ? $floating['display_style'] : 'flag_name';
        ?>
        <div class="tricot-card tricot-wizard-page tricot-wizard-step-4">
            <form id="form_wizard_step4" method="post" action="">
                <?php wp_nonce_field('tricot_wizard_nonce', 'tricot_wizard_nonce'); ?>
                <div class="section">
                    <div class="content">
                        <h2><?php echo esc_html__("Language selector display options", "tricot") ?></h2>
                        <p><?php echo esc_html__("You can always change the language selector in the settings later.", "tricot") ?></p>
                    </div>
                    <div class="sidebar">
                        <div class="flex-content options-section">
                            <div class="col-content">
                                <h3><?php echo esc_html__('Floating language selector', 'tricot'); ?></h3>
                                <div class="option-group">
                                    <label class="tricot-switch">
                                        <input type="checkbox"
                                               id="floating-wizard-enabled"
                                               name="language_switcher_options[floating_options][enabled]"
                                               value="1"
                                            <?php checked($floating_enabled); ?>>
                                        <span class="slider round"></span>
                                    </label>
                                    <span class="text"><?php esc_html_e('Enable floating language selector', 'tricot'); ?></span>
                                </div>
                            </div>
                        </div>

                        <div id="floating-wizard-options" <?php echo $floating_enabled ? '' : 'style="display:none;"'; ?>>
                            <hr/>
                            <div class="flex-content options-section">
                                <div class="col-content">
                                    <h3><?php echo esc_html__('Position', 'tricot'); ?></h3>
                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="radio"
                                                   name="language_switcher_options[floating_options][position]"
                                                   value="top-left"
                                                <?php checked($floating_position, 'top-left'); ?>>
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('Top left', 'tricot'); ?></span>
                                    </div>
                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="radio"
                                                   name="language_switcher_options[floating_options][position]"
                                                   value="top-right"
                                                <?php checked($floating_position, 'top-right'); ?>>
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('Top right', 'tricot'); ?></span>
                                    </div>
                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="radio"
                                                   name="language_switcher_options[floating_options][position]"
                                                   value="bottom-left"
                                                <?php checked($floating_position, 'bottom-left'); ?>>
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('Bottom left', 'tricot'); ?></span>
                                    </div>
                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="radio"
                                                   name="language_switcher_options[floating_options][position]"
                                                   value="bottom-right"
                                                <?php checked($floating_position, 'bottom-right'); ?>>
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('Bottom right', 'tricot'); ?></span>
                                    </div>
                                </div>

                                <div class="col-content">
                                    <h3><?php echo esc_html__('Display style', 'tricot'); ?></h3>
                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="radio"
                                                   name="language_switcher_options[floating_options][display_style]"
                                                   value="flag_name"
                                                <?php checked($floating_display, 'flag_name'); ?>>
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('Flag + name', 'tricot'); ?></span>
                                    </div>
                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="radio"
                                                   name="language_switcher_options[floating_options][display_style]"
                                                   value="flag_only"
                                                <?php checked($floating_display, 'flag_only'); ?>>
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('Flag only', 'tricot'); ?></span>
                                    </div>
                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="radio"
                                                   name="language_switcher_options[floating_options][display_style]"
                                                   value="name"
                                                <?php checked($floating_display, 'name'); ?>>
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php esc_html_e('Name only', 'tricot'); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
                <div class="wizard-submit">
                    <a href="<?php echo esc_html(admin_url("admin.php?page=tricot-wizard&step=3")); ?>"
                       class="tricot-button secondary"> <?php echo esc_html__("Back", "tricot") ?></a>
                    <input type="hidden" name="step" value="4">
                    <input type="submit" class="tricot-button primary"
                           value="<?php echo esc_html__("Continue", "tricot") ?>"/>
                </div>
            </form>
        </div>
        <?php
    }
    
    public function step5()
    {
        ?>
        <div class="tricot-card tricot-wizard-page tricot-wizard-step-5">
            <form id="form_wizard_step5" method="post" action="">
                <?php wp_nonce_field('tricot_wizard_nonce', 'tricot_wizard_nonce'); ?>
                <div class="section">
                    <div class="content">
                        <h2><?php echo esc_html__("Well done! Tricot is now configured!", "tricot") ?></h2>
                        <div class="card-mami">
                            <div class="card-bulle"><?php echo esc_html__("This is where the magic happens!", "tricot") ?></div>
                            <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-mami-cercle.svg"
                                 class="trico-mami"/>

                        </div>
                        <p><?php echo esc_html__("To be added to the validation table and enable automatic translation, your website content must be discovered.", "tricot") ?></p>
                    </div>
                </div>
                <div class="wizard-submit">
                    <a href="<?php echo esc_html(admin_url("admin.php?page=tricot-wizard&step=4")); ?>"
                       class="tricot-button secondary"> <?php echo esc_html__("Back", "tricot") ?></a>
                    <input type="hidden" name="step" value="5">
                    <input type="submit" class="tricot-button primary"
                           value="<?php echo esc_html__("Start the detection process", "tricot") ?>"/>
                </div>
            </form>
        </div>
        <?php
    }
    
    
    public function step6()
    {
        
        ?>
        <div class="tricot-card tricot-wizard-page tricot-wizard-step-6">
            <div class="section">
                <div class="content">
                    <h2><?php echo esc_html__("Detection of content in progress", "tricot") ?></h2>
                    <div class="progression-scan">

                        <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-logo.svg" class="trico-logo"/>

                        <canvas id="progression-percentage"></canvas>
                    </div>
                    <p><?php echo esc_html__("This step may take a few minutes.", "tricot") ?></p>
                    <p><?php echo esc_html__("Once Tricot has finished detecting your content, it will all be displayed in the validation table.", "tricot") ?></p>
                    <p><?php echo esc_html__("If you have enabled automatic translation, the AI will have generated translated content in the selected languages.", "tricot") ?></p>
                    <p><?php echo esc_html__("Great!", "tricot") ?></p>
                    <p><b><?php echo esc_html__("Detection will continue even if you close this page.", "tricot") ?></b>
                    </p>
                    <a href="<?php echo esc_html(admin_url("admin.php?page=tricot")); ?>"
                                     class="tricot-button primary"> <?php echo esc_html__("Validation table", "tricot") ?></a>
                </div>
            </div>
        </div>
        <?php
    }
    
    
}
