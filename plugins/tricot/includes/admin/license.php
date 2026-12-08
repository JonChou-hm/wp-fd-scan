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
class Tricot_License_Page
{

    private $alerte_message;
    private $notice_type;
    /**
     * Constructeur
     */
    public function __construct()
    {
    }
    
    public function save()
    {
        global $tricot;
        // phpcs:ignore
        if (isset($_POST['activate_license']) &&
            check_admin_referer('tricot_license_nonce', 'tricot_license_nonce')) {
            $license_key = isset($_POST['license_key']) ? sanitize_text_field(wp_unslash($_POST['license_key'])) : null;
            $api_key = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : null;
            if ($license_key && $api_key) {
                $resultat = $tricot->api->check_license($license_key, $api_key, true);
                if ($resultat["valide"]) {
                    wp_safe_redirect(admin_url("/admin.php?page=tricot-license&notice=license_updated"));
                    exit;
                } else {
                    $this->alerte_message = $resultat["message"];
                    $this->notice_type = "error";
                }
                
            }
        } else if (isset($_POST['update_api_key']) && check_admin_referer('tricot_license_nonce', 'tricot_license_nonce')) {
            if (isset($_POST['api_key']) && $api_key = sanitize_text_field(wp_unslash($_POST['api_key']))) {
                
                $resultat = $tricot->api->check_license($tricot->license->get_license(), true);
                if ($resultat["valide"]) {
                    wp_safe_redirect(admin_url("/admin.php?page=tricot-license&notice=apikey_updated"));
                    exit;
                } else {
                    $this->alerte_message = $resultat["message"];
                    $this->notice_type = "error";
                }
                
            }
        } else if (isset($_POST['deactivate_license']) && check_admin_referer('tricot_license_nonce', 'tricot_license_nonce')) {
            
            delete_option("tricot_license_key");
            delete_option("tricot_api_key");
            $tricot->license->update_status("license_notset");
            $tricot->license->update_plan("free");
            wp_safe_redirect(admin_url("/admin.php?page=tricot-wizard"));
            exit;
            
        } else {
            $tricot->api->check_license();
        }

        if (isset($_POST['confirm_domain_change']) &&
            check_admin_referer('tricot_domain_change_nonce', 'tricot_domain_change_nonce')) {
            $change_type = sanitize_text_field($_POST['change_type']);
            if (in_array($change_type, ['production', 'migration'])) {
                $keep = $change_type == 'production';
                $resultat = $tricot->api->switch_domain($keep);

                if ($resultat["valide"]) {
                    wp_safe_redirect(admin_url("/admin.php?page=tricot-license&notice=domain_changed"));
                    exit;
                } else {
                    $this->alerte_message = $resultat["message"];
                    $this->notice_type = "error";
                }
            }

        }

    }


    /**
     * Retourne le HTML du dashboard
     *
     * @return string HTML du tableau de bord
     */
    public function render()
    {
        global $tricot;
        $to_update = [];
        
        //Only for scan translation
        
        $this->notice_type = "success";
        $this->alerte_message = "";
        // phpcs:ignore
        if (isset($_GET["notice"])) {
            // phpcs:ignore
            switch ($_GET["notice"]) {
                case "apikey_desactivated":
                    $this->alerte_message = __('API key has been deactivated', 'tricot');
                    break;
                case "apikey_updated":
                    $this->alerte_message = __('API key successfully modified', 'tricot');
                    break;
                case "license_updated":
                    $this->alerte_message = __('The license has been successfully activated', 'tricot');
                    break;
            }
        }
        
        
        $status = ["valid" => "Active", "license_notset" => "Licence non enregistré", "api_notset" => "API non enregistré", "invalid" => "Invalid", "invalid_domain_url" => "Invalid domain"];
        
        $license_key = $tricot->license->get_license();
        $api_key = $tricot->license->get_api_key();
        $plan = $tricot->license->get_plan();
        $license_status = in_array($tricot->license->status, array_keys($status)) ? $tricot->license->status : 'invalid';
        // $license_info = array("status"=>"active", "date_expiry" => date_i18n("Y-m-d", strtotime("+1year")));
        
        ?>
        <div class="tricot-wrap ">
            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php esc_html_e('License activation', 'tricot'); ?> - <?php esc_html_e('Tricot', 'tricot'); ?></h1>
                <div class="right tricot-header-actions"></div>
            </div>

            <?php

            // Dans render(), après la vérification du statut
            //if ($license_status === 'invalid_domain_url' || $tricot->license->has_domain_changed())
            // {
             $this->render_domain_change_form();
            //}

            ?>
            <div class="tricot-license-page">
                <div class="tricot-card">
                    
                    <?php if (isset($this->alerte_message) && $this->alerte_message) { ?>

                        <div class="notice notice-<?php echo esc_attr($this->notice_type); ?>">
                            <?php echo esc_html($this->alerte_message); ?>
                        </div>
                    
                    <?php } ?>


                    <form id="form_license" method="post" action="">
                        <?php wp_nonce_field('tricot_license_nonce', 'tricot_license_nonce'); ?>
                        <table class="form-table">
                            <tbody>
                            <tr>
                                <th scope="row"><?php echo esc_html__("License key", "tricot") ?></th>
                                <td>
                                    <input type="text" name="license_key"
                                           class="regular-text" <?php if ($tricot->license->status != "license_notset") { ?> readonly <?php } ?>
                                           value="<?php echo esc_attr($license_key) ?>">
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php echo esc_html__("API key", "tricot") ?></th>
                                <td>
                                    <input type="text" name="api_key"
                                           class="regular-text"
                                           value="<?php echo esc_attr($api_key) ?>">
                                    
                                    <?php if ($tricot->license->status != "license_notset") { ?>
                                        <input type="submit" class="tricot-button primary" name="update_api_key"
                                               value="<?php echo esc_html__("Update", "tricot") ?>"/>
                                    
                                    <?php } ?>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php echo esc_html__("License status", "tricot") ?></th>
                                <td>
                                  <span class="license-status <?php echo esc_attr($license_status) ?>">
                                      <?php echo esc_html($status[$license_status]) ?>
                                  </span>
                                  <?php
                                  // Affichage de la date d'expiration à côté
                                  // du badge statut. Servie par l'endpoint
                                  // `/license` côté app (subscription_end)
                                  // et cachée dans `tricot_subscription_end`.
                                  $subscription_end = get_option('tricot_subscription_end', '');
                                  if ($subscription_end && $license_status === 'valid'):
                                      $end_ts = strtotime($subscription_end);
                                      if ($end_ts): ?>
                                      <span style="margin-left:12px;font-size:13px;color:#6b7280;">
                                          <?php
                                          printf(
                                              /* translators: %s: expiration date */
                                              esc_html__('Expire le %s', 'tricot'),
                                              esc_html(date_i18n(get_option('date_format'), $end_ts))
                                          );
                                          ?>
                                      </span>
                                  <?php endif; endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php echo esc_html__("Plan", "tricot") ?></th>
                                <td>
                                    <?php
                                    // Prefer the API-provided label (covers
                                    // custom/unknown plans like « Client »).
                                    // Fall back to the known-plan switch.
                                    $plan_label = $tricot->license->get_plan_label();
                                    if ($plan_label !== '') {
                                        echo esc_html($plan_label);
                                    } else {
                                        switch ($plan) {
                                            case "free":
                                                echo esc_html__("free", "tricot");
                                                break;
                                            case "pro":
                                                echo esc_html__("pro", "tricot");
                                                break;
                                            case "premium":
                                                echo esc_html__("premium", "tricot");
                                                break;
                                            case "trial":
                                                echo esc_html__("trial", "tricot");
                                                break;
                                            default:
                                                echo esc_html__("free", "tricot");
                                                break;
                                        }
                                    }
                                    ?>
                                </td>
                            </tr>
                            </tbody>
                        </table>
                        
                        <?php
                        /*
                        if (!empty($license_info) && ($license_status == 'valid' || $license_status == 'expired')) : ?>
                            <div class="license-info">
                                <h3><?php echo esc_html__("License information", "tricot") ?></h3>
                                
                                <?php if (isset($license_info['date_expiry'])) : ?>
                                    <div class="license-info-item">
                                        <span class="license-info-label"><?php echo esc_html__("Expiry date:", "tricot") ?></span>
                                        <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($license_info['date_expiry']))); ?>
                                    </div>
                                <?php endif; ?>
                                
                                
                                <?php if (isset($license_info['status'])) : ?>
                                    <div class="license-info-item">
                                        <span class="license-info-label"><?php echo esc_html__("Status", "tricot") ?></span>
                                        <?php
                                        switch ($license_info['status']) {
                                            case 'active':
                                                echo 'Active';
                                                break;
                                            case 'expired':
                                                echo 'Expirée';
                                                break;
                                            case 'blocked':
                                                echo 'Bloquée';
                                                break;
                                            default:
                                                echo esc_html($license_info['status']);
                                        }
                                        ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (isset($license_info['max_allowed_domains']) && $license_info['max_allowed_domains'] > 0) : ?>
                                    <div class="license-info-item">
                                        <span class="license-info-label"><?php echo esc_html__("Number of allowed sites:", "tricot") ?></span>
                                        <?php echo (int)$license_info['max_allowed_domains']; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif;
                        */
                        ?>

                        <div class="submit">
                            <?php if ($license_status !== 'valid' && $license_status !== 'expired' && $license_status !== 'invalid') : ?>
                                <input type="submit" class="tricot-button primary" name="activate_license"
                                       value="<?php echo esc_html__("Activate the license", "tricot") ?>"/>
                            <?php elseif ($license_status == 'invalid') : ?>
                                <input type="submit" class="tricot-button primary" name="activate_license"
                                       value="<?php echo esc_html__("Validate the license", "tricot") ?>"/>
                                <input type="submit" class="tricot-button" name="deactivate_license"
                                       value="<?php echo esc_html__("Deactivate the license", "tricot") ?>"/>
                            <?php else : ?>
                                <input type="submit" class="tricot-button" name="deactivate_license"
                                       value="<?php echo esc_html__("Deactivate the license", "tricot") ?>"/>
                                <a class="tricot-button primary"
                                   href="<?php echo esc_url(TRICOT_APP_URL); ?>"
                                   target="_blank"
                                   style="margin-left:8px;"
                                   rel="noopener noreferrer">
                                    <?php echo esc_html__('Mettre à niveau ma licence', 'tricot'); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($license_status == 'expired') : ?>
                            <p>
                                <a href="<?php echo esc_url(TRICOT_WP_URL) ?>" class="tricot-button primary"
                                   target="_blank"><?php echo esc_html__("Renew your license", "tricot") ?></a>
                            </p>
                            <p class="description">
                                <?php echo esc_html__("Your license has expired. The plugin will continue to work, but you will no longer receive updates.", "tricot") ?>
                            </p>
                        <?php endif; ?>
                    </form>
                </div>

                <div class="tricot-card">
                    <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/forme-mauve.svg" class="license-svg"/>
                    <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/forme-orange.svg" class="license-svg"/>
                    <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/forme-cian.svg" class="license-svg"/>
                    <div class="card-bulle">
                        <?php echo esc_html__("The early bird catches the best translations!", "tricot") ?>
                    </div>
                    <div class="card-mami">
                        <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-mami-cercle.svg"
                             class="trico-mami"/>
                    </div>
                </div>
            </div>
        </div>
        <?php
        
    }


    private function render_domain_change_form() {
        global $tricot;

        if ($tricot->license->status !== 'invalid_domain_url' &&
            !$tricot->license->has_domain_changed()) {
            return;
        }

        $old_domain = $tricot->license->get_registered_domain();
        $current_domain = $tricot->license->get_current_domain();
        ?>
        <div  class="tricot-domain-change">
        <div class="tricot-card ">
            <div class="notice notice-warning">
                <p><strong><?php esc_html_e('Domain change detected', 'tricot'); ?></strong></p>
                <p><?php printf(
                    esc_html__('Registered domain: %s', 'tricot'),
                    '<code>' . esc_html($old_domain) . '</code>'
                ); ?></p>
                <p><?php printf(
                    esc_html__('Current domain: %s', 'tricot'),
                    '<code>' . esc_html($current_domain) . '</code>'
                ); ?></p>
            </div>

            <form method="post" action="">
                <?php wp_nonce_field('tricot_domain_change_nonce','tricot_domain_change_nonce'); ?>

                <h3><?php esc_html_e('What type of change is this?', 'tricot'); ?></h3>

                <div class="option-group">
                    <label>
                        <input type="radio" name="change_type" value="production" checked>
                        <strong><?php esc_html_e('Production deployment', 'tricot');  ?></strong>
                        <p class="description"><?php esc_html_e('Moving from development/staging to production environment', 'tricot'); ?></p>
                    </label>
                </div>

                <div class="option-group">
                    <label>
                        <input type="radio" name="change_type" value="migration">
                        <strong><?php esc_html_e('Domain migration', 'tricot'); ?></strong>
                        <p class="description"><?php esc_html_e('Changing the site domain name', 'tricot'); ?></p>
                    </label>
                </div>

                <div class="submit">
                    <input type="submit" name="confirm_domain_change"
                           class="tricot-button primary"
                           value="<?php esc_html_e('Confirm domain change', 'tricot'); ?>">
                </div>
            </form>
        </div>
        </div>
        <?php
    }
}