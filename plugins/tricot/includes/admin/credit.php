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
class Tricot_Credit
{
    
    /**
     * Constructeur
     */
    public function __construct()
    {
        // Rien de spécial à initialiser ici
    }
    
    /**
     * Affiche le tableau de bord
     */
    public function render()
    {
        $this->render_credit_page();
    }
    
    
    private function render_credit_page()
    {
        global $tricot;

        $tricot->api->check_license();

        // Bundles de crédits fetchés à chaque chargement — l'app est la
        // source de vérité (prix/quantité peuvent changer sans redeploy).
        $bundles_data = $tricot->api->fetch_credit_bundles();
        $bundles = is_array($bundles_data) && isset($bundles_data['items']) ? $bundles_data['items'] : array();

        // Notice post-retour Stripe
        $stripe_return = isset($_GET['tricot_credit_purchase']) ? sanitize_key($_GET['tricot_credit_purchase']) : '';
        ?>
        <div class="tricot-wrap">
            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL); ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php esc_html_e('Credit management', 'tricot'); ?></h1>
                <div class="right tricot-header-actions"></div>
            </div>

            <?php if ($stripe_return === 'success'): ?>
                <div class="notice notice-success" style="margin:16px 0;border-radius:8px;">
                    <p style="padding:4px 0;">
                        <?php esc_html_e('Paiement confirmé ! Vos crédits ont été ajoutés à votre licence.', 'tricot'); ?>
                    </p>
                </div>
            <?php elseif ($stripe_return === 'cancelled'): ?>
                <div class="notice notice-info" style="margin:16px 0;border-radius:8px;">
                    <p style="padding:4px 0;">
                        <?php esc_html_e('Paiement annulé. Aucun changement à votre compte.', 'tricot'); ?>
                    </p>
                </div>
            <?php endif; ?>

            <div class="tricot-credits-page">
                <div class="tricot-credits-header">
                    <div class="tricot-credits-count tricot-card  <?php echo esc_attr(($tricot->license->get_credits() == 0)?  "tricot_credit_danger" : (($tricot->license->get_credits() < 1000) ?  "tricot_credit_warning" : "")); ?>">
                        <h2><?php echo esc_html__("Available credits", "tricot") ?></h2>
                        <span><?php echo esc_html($tricot->license->get_credits()) ?></span>
                        <p>(<?php echo esc_html__("number of words you can translate", "tricot") ?>)</p>
                    </div>

                    <div class="tricot-card">
                        <div class="card-content">
                            <div class="card-bulle">
                                <?php
                                $tricot->admin->get_mamie_texte("credit");
                                ?>
                            </div>
                            <div class="card-mami">
                                <img src="<?php echo esc_url(TRICOT_URL); ?>assets/images/tricot-mami-cercle.svg"
                                     class="trico-mami"/>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tricot-card tricot-credits-body">
                    <div class="tricot-add-credits-div">
                        <h2><?php echo esc_html__("Besoin de plus de crédits ?", "tricot") ?></h2>

                        <?php if (!empty($bundles)): ?>
                            <p class="tricot-muted" style="margin-bottom:20px;font-size:13px;color:#555;">
                                <?php esc_html_e('Choisissez un bloc — paiement sécurisé par Stripe, ajout immédiat à votre licence après confirmation.', 'tricot'); ?>
                            </p>
                            <div class="tricot-credit-bundles-row" style="display:flex;flex-wrap:wrap;gap:16px;align-items:stretch;width:100%;">
                                <?php foreach ($bundles as $i => $bundle):
                                    $credits = (int)$bundle['credits'];
                                    $price   = (float)$bundle['price'];
                                    $per_1k  = (float)$bundle['cost_per_1k'];
                                    // La carte du milieu (index 1 si 3 bundles) est mise en avant
                                    $is_featured = (count($bundles) === 3 && $i === 1);
                                ?>
                                    <div class="tricot-credit-bundle-card" style="flex:1 1 0;min-width:200px;background:#fff;border:<?php echo $is_featured ? '2px solid #3b82f6' : '1px solid #e5e7eb'; ?>;border-radius:10px;padding:20px 16px;text-align:center;position:relative;box-shadow:<?php echo $is_featured ? '0 6px 20px -8px rgba(59,130,246,.4)' : '0 1px 3px rgba(0,0,0,.04)'; ?>;transition:transform .15s ease,box-shadow .2s ease;display:flex;flex-direction:column;justify-content:space-between;">
                                        <?php if ($is_featured): ?>
                                            <div style="position:absolute;top:-10px;left:50%;transform:translateX(-50%);background:#3b82f6;color:#fff;font-size:10px;font-weight:700;padding:3px 12px;border-radius:999px;letter-spacing:.5px;">
                                                <?php esc_html_e('POPULAIRE', 'tricot'); ?>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <div style="font-size:26px;font-weight:700;color:#111827;margin-bottom:4px;line-height:1.1;">
                                                <?php echo esc_html(number_format_i18n($credits)); ?>
                                            </div>
                                            <div class="tricot-muted" style="font-size:12px;color:#6b7280;margin-bottom:14px;">
                                                <?php esc_html_e('crédits', 'tricot'); ?>
                                            </div>
                                            <div style="font-size:20px;font-weight:600;color:#111827;margin-bottom:2px;">
                                                <?php echo esc_html(number_format_i18n($price, 2)) . ' $'; ?>
                                            </div>
                                            <div class="tricot-muted" style="font-size:11px;color:#9ca3af;margin-bottom:16px;">
                                                <?php echo esc_html(sprintf(
                                                    /* translators: %s: price per 1000 credits */
                                                    __('%s $ / 1 000 crédits', 'tricot'),
                                                    number_format_i18n($per_1k, 2)
                                                )); ?>
                                            </div>
                                        </div>
                                        <button type="button"
                                                class="tricot-button tricot-buy-credits-btn <?php echo $is_featured ? 'primary' : ''; ?>"
                                                data-credits="<?php echo esc_attr($credits); ?>"
                                                style="width:100%;padding:10px;font-weight:600;"
                                        >
                                            <?php esc_html_e('Acheter', 'tricot'); ?>
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="tricot-buy-credits-status" style="margin-top:14px;font-size:13px;color:#3b82f6;display:none;">
                                <?php esc_html_e('Redirection vers Stripe…', 'tricot'); ?>
                            </div>
                        <?php elseif ($tricot->license->is_in_trial()): ?>
                            <p style="color:#555;font-size:13px;">
                                <?php esc_html_e("L'achat de crédits n'est pas disponible durant votre période d'essai.", 'tricot'); ?>
                            </p>
                            <p class="tricot-muted" style="font-size:12px;color:#6b7280;margin-top:4px;">
                                <?php esc_html_e('Activez votre abonnement pour pouvoir acheter des blocs de crédits supplémentaires.', 'tricot'); ?>
                            </p>
                            <div style="margin-top:12px;">
                                <button type="button" class="tricot-button tricot-trial-upgrade-btn" data-plan="pro">
                                    <?php esc_html_e('Passer à Pro', 'tricot'); ?>
                                </button>
                                <button type="button" class="tricot-button primary tricot-trial-upgrade-btn" data-plan="premium" style="margin-left:8px;">
                                    <?php esc_html_e('Passer à Premium', 'tricot'); ?>
                                </button>
                                <div class="tricot-trial-upgrade-status" style="font-size:12px;margin-top:8px;display:none;opacity:.8;">
                                    <?php esc_html_e('Redirection vers Stripe…', 'tricot'); ?>
                                </div>
                            </div>
                        <?php elseif ($tricot->license->get_plan() === 'free'): ?>
                            <p style="color:#555;font-size:13px;">
                                <?php esc_html_e("L'achat de crédits n'est pas disponible avec un plan gratuit.", 'tricot'); ?>
                            </p>
                            <p class="tricot-muted" style="font-size:12px;color:#6b7280;margin-top:4px;">
                                <?php esc_html_e('Activez un abonnement pour pouvoir acheter des blocs de crédits supplémentaires.', 'tricot'); ?>
                            </p>
                            <div style="margin-top:12px;">
                                <button type="button" class="tricot-button tricot-trial-upgrade-btn" data-plan="pro">
                                    <?php esc_html_e('Passer à Pro', 'tricot'); ?>
                                </button>
                                <button type="button" class="tricot-button primary tricot-trial-upgrade-btn" data-plan="premium" style="margin-left:8px;">
                                    <?php esc_html_e('Passer à Premium', 'tricot'); ?>
                                </button>
                                <div class="tricot-trial-upgrade-status" style="font-size:12px;margin-top:8px;display:none;opacity:.8;">
                                    <?php esc_html_e('Redirection vers Stripe…', 'tricot'); ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <p style="color:#b91c1c;font-size:13px;">
                                <?php esc_html_e('Impossible de charger les offres de crédits. Vérifiez votre connexion et réessayez, ou contactez-nous.', 'tricot'); ?>
                            </p>
                            <a class="tricot-button primary" href="<?php echo esc_url(TRICOT_APP_URL); ?>" target="_blank">
                                <?php echo esc_html__("Purchase a block of credits", "tricot") ?>
                            </a>
                        <?php endif; ?>
                    </div>
                    <hr>
                </div>
            </div>
        </div>

        <script>
        (function(){
            var AJAX_URL = <?php echo wp_json_encode(esc_url_raw(admin_url('admin-ajax.php'))); ?>;
            var NONCE    = <?php echo wp_json_encode(wp_create_nonce('tricot_nonce')); ?>;
            document.addEventListener('click', function(ev){
                var btn = ev.target.closest('.tricot-buy-credits-btn');
                if (!btn) return;
                ev.preventDefault();
                var credits = btn.getAttribute('data-credits');
                var status = document.querySelector('.tricot-buy-credits-status');
                document.querySelectorAll('.tricot-buy-credits-btn').forEach(function(b){
                    b.disabled = true; b.style.opacity = '.6';
                });
                if (status) status.style.display = 'block';
                var body = new FormData();
                body.append('action', 'tricot_buy_credits');
                body.append('security', NONCE);
                body.append('credits', credits);
                fetch(AJAX_URL, { method: 'POST', body: body, credentials: 'same-origin' })
                    .then(function(r){ return r.json(); })
                    .then(function(j){
                        if (j && j.success && j.data && j.data.checkout_url) {
                            window.location.href = j.data.checkout_url;
                        } else {
                            var msg = (j && j.data && j.data.message) || <?php echo wp_json_encode(__('Erreur lors de la création de la session de paiement.', 'tricot')); ?>;
                            if (status) { status.textContent = msg; status.style.color = '#b91c1c'; }
                            document.querySelectorAll('.tricot-buy-credits-btn').forEach(function(b){
                                b.disabled = false; b.style.opacity = '1';
                            });
                        }
                    })
                    .catch(function(){
                        if (status) { status.textContent = <?php echo wp_json_encode(__('Erreur réseau. Veuillez réessayer.', 'tricot')); ?>; status.style.color = '#b91c1c'; }
                        document.querySelectorAll('.tricot-buy-credits-btn').forEach(function(b){
                            b.disabled = false; b.style.opacity = '1';
                        });
                    });
            });
        })();
        </script>

        <div class="tricot-modal"><div class="tricot-modal-content"><span class="tricot-modal-close"><img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/close.svg" class="close"/></span><div class="tricot-modal-body"></div></div></div>
        <?php
    }
}