<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_License')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot_License
    {
        /** @var Tricot father class */
        private $tricot;

        private $license_key;
        private $api_key;
        public $status;
        private $plan;
        private $credits;
        /** @var string|null ISO8601 trial end date, empty string outside of trial. */
        private $trial_ends_at;
        /** @var bool Cached preview-mode indicator. */
        private $in_trial;
        /** @var string Human-facing plan label from the API (may be empty). */
        private $plan_label;
        /** @var string Known base plan (free|pro|premium|trial) permissions inherit from. */
        private $plan_base;
        /** @var array<string,bool> Per-action permission overrides from the API. */
        private $plan_features;

        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            $this->license_key = get_option("tricot_license_key");
            $this->api_key = get_option("tricot_api_key");
            $this->plan = get_option("tricot_plan", "free");
            $this->credits = get_option("tricot_credits", 0);
            $this->status = get_option("tricot_license_status", "invalid");
            $this->trial_ends_at = get_option("tricot_trial_ends_at", "");
            $this->in_trial = (bool)get_option("tricot_in_trial", false);
            $this->plan_label = get_option("tricot_plan_label", "");
            $this->plan_base = get_option("tricot_plan_base", "free");
            $this->plan_features = get_option("tricot_plan_features", array());
            if (!is_array($this->plan_features)) {
                $this->plan_features = array();
            }

            add_action('rest_api_init', array($this, 'callback_routes_license'));

            // Daily license refresh so the plugin can receive (and acknowledge)
            // purge_trial_translations / clear_trial_flag even when nobody opens
            // wp-admin. Idempotent; the init hook is a safety net for updates
            // applied in place (activation hook not fired).
            add_action('tricot_daily_license_check', array($this, 'cron_daily_license_check'));
            add_action('init', array($this, 'ensure_daily_license_check_scheduled'));
        }

        function license_valid()
        {
            if (!$this->license_key || !$this->api_key) {
                return false;
            }

            if (!$this->status) {
                $this->tricot->api->check_license();
            }
            switch ($this->status) {
                case "valid":
                    return true;
                case "invalid":
                case "invalid_domain_url":
                    $this->update_plan("free");
                    return true;
                case "api_notset":
                case "license_notset":
                    return false;
                default:
                    return false;
            }

        }

        function license_invalid_message()
        {
            ?>
            <div class="wrap tricot-wrap">
                <h1><?php esc_html_e('Tricot - License required', 'tricot') ?></h1>
                <div class="notice notice-error inline">
                    <p><?php esc_html_e('A valid license is required to access this feature.', 'tricot') ?></p>
                </div>
                <p><a href="<?php echo esc_url(admin_url('admin.php?page=tricot-wizard')); ?>"
                      class="button button-primary"><?php esc_html_e('Activate license', 'tricot') ?></a></p>
            </div>
            <?php
        }

        function get_license()
        {
            if (!$this->license_key) {
                $this->license_key = get_option("tricot_license_key");
            }

            return $this->license_key;
        }


        function get_api_key()
        {
            if (!$this->api_key) {
                $this->api_key = get_option("tricot_api_key");
            }

            return $this->api_key;
        }


        function get_status()
        {
            return $this->status;
        }

        function get_plan()
        {
            if (!$this->plan) {
                $this->plan = get_option("tricot_plan");
            }

            return $this->plan;
        }


        /**
         * Stores the plan the API described. The plan id is NO LONGER
         * whitelisted — any non-empty identifier is accepted (`appsumo` today,
         * custom plans tomorrow); `can()` resolves its permissions via the
         * base plan and per-action overrides. The optional metadata (label,
         * base, features) is only written when provided, so an older app that
         * sends just `plan` leaves it untouched.
         *
         * @since 3.11.0
         * @param string      $plan     Plan identifier (stored via sanitize_key).
         * @param string|null $label    Human-facing label; null = leave unchanged.
         * @param string|null $base     Base plan (free|pro|premium|trial); unknown/absent → free; null = leave unchanged.
         * @param array|null  $features {action: bool} overrides; null = leave unchanged (pass [] to clear).
         */
        function update_plan($plan, $label = null, $base = null, $features = null)
        {
            $plan = sanitize_key((string) $plan);
            if ($plan === '') {
                return; // never store an empty plan id
            }

            update_option("tricot_plan", $plan);
            $this->plan = $plan;

            // "In trial" is still STRICTLY the literal "trial" plan.
            $this->in_trial = ($plan === "trial");
            update_option("tricot_in_trial", $this->in_trial ? 1 : 0);

            if ($label !== null) {
                $label = sanitize_text_field((string) $label);
                update_option("tricot_plan_label", $label);
                $this->plan_label = $label;
            }

            if ($base !== null) {
                $base = sanitize_key((string) $base);
                if (!in_array($base, array("free", "pro", "premium", "trial"), true)) {
                    $base = "free"; // unknown base falls back to the safest tier
                }
                update_option("tricot_plan_base", $base);
                $this->plan_base = $base;
            }

            if ($features !== null) {
                $features = is_array($features) ? $features : array();
                $clean = array();
                foreach ($features as $act => $val) {
                    $clean[sanitize_key((string) $act)] = (bool) $val;
                }
                update_option("tricot_plan_features", $clean);
                $this->plan_features = $clean;
            }
        }

        /**
         * @since 3.11.0
         * @return string Human-facing plan label, or empty string if none.
         */
        function get_plan_label()
        {
            if ($this->plan_label === null) {
                $this->plan_label = get_option("tricot_plan_label", "");
            }
            return $this->plan_label ?: "";
        }

        /**
         * @since 3.11.0
         * @return string Base plan (free|pro|premium|trial) permissions inherit from. Defaults to free.
         */
        function get_plan_base()
        {
            if (!$this->plan_base) {
                $this->plan_base = get_option("tricot_plan_base", "free");
            }
            return $this->plan_base ?: "free";
        }

        /**
         * @since 3.11.0
         * @return array<string,bool> Per-action permission overrides from the API.
         */
        function get_plan_features()
        {
            if (!is_array($this->plan_features)) {
                $this->plan_features = get_option("tricot_plan_features", array());
                if (!is_array($this->plan_features)) {
                    $this->plan_features = array();
                }
            }
            return $this->plan_features;
        }

        /**
         * Effective base tier: known plans map to themselves; unknown/custom
         * plans map to their plan_base. Use this (not the raw plan) whenever a
         * caller needs to reason about premium/pro/free tiers.
         *
         * @since 3.11.0
         * @return string One of free|pro|premium|trial.
         */
        function get_effective_base()
        {
            $plan = $this->get_plan();
            if (in_array($plan, array("free", "pro", "premium", "trial"), true)) {
                return $plan;
            }
            return $this->get_plan_base();
        }

        function is_premium() { return $this->get_effective_base() === 'premium'; }
        function is_pro()     { return $this->get_effective_base() === 'pro'; }
        function is_free()    { return $this->get_effective_base() === 'free'; }

        /**
         * @since 3.7.0
         * @return bool Whether the license is currently in preview mode (free trial).
         *
         * Primary check is the cached `in_trial` flag. Falls back to the trial
         * window being active even if the plan was incorrectly cached as "free"
         * (e.g. if the app's get_plans() doesn't yet include the "trial" key,
         * check_license bounces the plan back to "free" and overwrites the cache).
         */
        function is_in_trial()
        {
            // Depuis v3.10.3, on s'appuie STRICTEMENT sur le plan courant.
            // Un client qui paie pendant son essai voit son plan passer à
            // pro/premium immédiatement ; `subscription_trial_ends_at` reste
            // présent côté app pour servir de borne au trial Stripe (pas de
            // facturation avant cette date), mais la licence n'est plus
            // « en essai » pour Tricot — toutes les features sont débloquées,
            // le bandeau disparaît.
            return $this->in_trial;
        }

        /**
         * Parses a trial date string, handling both the canonical ISO format
         * `Y-m-d H:i:s` (preferred, set after the ACF return_format fix) and
         * the legacy French format `d/m/Y g:i a` (present in DBs that were
         * populated before the fix was deployed).
         *
         * @since 3.8.1
         * @return int|false Unix timestamp or false if unparseable.
         */
        function parse_trial_date($value)
        {
            if (!$value || !is_string($value)) return false;

            // ISO: strtotime handles it directly.
            $ts = strtotime($value);
            if ($ts) return $ts;

            // Legacy French date_time_picker default format.
            $dt = DateTime::createFromFormat('d/m/Y g:i a', strtolower($value));
            if ($dt) return $dt->getTimestamp();

            return false;
        }

        /**
         * Déclenche un `check_license()` contre l'app pour rafraîchir le
         * plan, les crédits et l'état trial dans la DB locale. Throttlé
         * pour éviter les appels redondants en cas de multi-tabs ou de
         * rechargements rapides. 1 appel HTTP par fenêtre de TTL.
         *
         * @since 3.8.2
         * @param int $ttl_seconds Âge max toléré du cache avant refresh.
         */
        function maybe_refresh($ttl_seconds = 60)
        {
            $last = (int)get_option('tricot_license_checked_at', 0);
            if ($last && (time() - $last) < $ttl_seconds) return;

            if (!$this->get_license() || !$this->get_api_key()) return;

            // Marque AVANT l'appel pour couper court aux appels concurrents
            // si check_license prend du temps.
            update_option('tricot_license_checked_at', time());
            $this->tricot->api->check_license();

            // Recharge les propriétés locales en mémoire pour que le reste
            // du cycle de la requête voie les nouvelles valeurs.
            $this->plan          = get_option('tricot_plan', 'free');
            $this->credits       = (int)get_option('tricot_credits', 0);
            $this->status        = get_option('tricot_license_status', 'invalid');
            $this->trial_ends_at = get_option('tricot_trial_ends_at', '');
            $this->in_trial      = (bool)get_option('tricot_in_trial', false);
            $this->plan_label    = get_option('tricot_plan_label', '');
            $this->plan_base     = get_option('tricot_plan_base', 'free');
            $this->plan_features = get_option('tricot_plan_features', array());
            if (!is_array($this->plan_features)) {
                $this->plan_features = array();
            }
        }

        /**
         * Ensures the daily license-check cron event is scheduled. Idempotent
         * via wp_next_scheduled; runs on `init` as a safety net when the
         * activation hook did not fire (plugin updated in place).
         *
         * @since 3.11.0
         */
        public function ensure_daily_license_check_scheduled()
        {
            if (!wp_next_scheduled('tricot_daily_license_check')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tricot_daily_license_check');
            }
        }

        /**
         * Daily cron callback: refresh the license so the plugin receives and
         * acknowledges pending trial actions (purge_trial_translations /
         * clear_trial_flag) even if no admin opens wp-admin. Reuses
         * maybe_refresh() so the existing throttle and the pending-ack
         * piggyback in check_license() apply unchanged.
         *
         * @since 3.11.0
         */
        public function cron_daily_license_check()
        {
            $this->maybe_refresh();
        }

        /**
         * @since 3.7.0
         * @return string Trial end date in ISO8601 / MySQL format, or empty if not in trial.
         */
        function get_trial_ends_at()
        {
            return $this->trial_ends_at ?: "";
        }

        /**
         * @since 3.7.0
         * Updates the trial end date cache (server is source of truth).
         */
        function update_trial_ends_at($ends_at)
        {
            $ends_at = is_string($ends_at) ? $ends_at : "";
            update_option("tricot_trial_ends_at", $ends_at);
            $this->trial_ends_at = $ends_at;
        }

        /**
         * @since 3.7.0
         * @return int Days remaining in the trial, or 0 if not in trial / expired.
         */
        function get_trial_days_remaining()
        {
            if (!$this->is_in_trial() || !$this->trial_ends_at) return 0;
            $ends_ts = $this->parse_trial_date($this->trial_ends_at);
            if (!$ends_ts) return 0;
            return max(0, (int)ceil(($ends_ts - time()) / DAY_IN_SECONDS));
        }

        /**
         * Retourne un libellé humain du temps restant avant la fin de
         * l'essai (ou de la période de grâce), avec granularité
         * adaptée : jours si > 24 h, heures si entre 1 h et 24 h,
         * « moins d'une heure » sous la barre.
         *
         * Évite l'effet trompeur de `get_trial_days_remaining()` qui
         * arrondit au jour supérieur et affiche encore « 1 jour »
         * quand il ne reste qu'une minute.
         *
         * @since 3.12.2
         * @param int|false $override_ts Timestamp explicite à utiliser (sinon trial_ends_at).
         */
        function get_trial_time_remaining_label($override_ts = false)
        {
            $ends_ts = $override_ts !== false ? (int)$override_ts : $this->parse_trial_date($this->trial_ends_at);
            if (!$ends_ts) return '';
            $rem = $ends_ts - time();
            if ($rem <= 0) return __('moins d\'une heure', 'tricot');

            // Affichage en jours quand il reste ≥ 24 h : on arrondit au
            // jour SUPÉRIEUR pour que « 6 j 23 h 59 m » (état normal juste
            // après la création d'un trial de 7 jours) soit affiché comme
            // « 7 jours », pas « 6 jours ».
            // Sous la barre des 24 h on bascule en heures (floor), donc
            // « 1 minute restante » ne redeviendra jamais « 1 jour ».
            if ($rem >= DAY_IN_SECONDS) {
                $days = (int)ceil($rem / DAY_IN_SECONDS);
                return sprintf(_n('%d jour', '%d jours', $days, 'tricot'), $days);
            }
            if ($rem >= HOUR_IN_SECONDS) {
                $hours = (int)floor($rem / HOUR_IN_SECONDS);
                return sprintf(_n('%d heure', '%d heures', $hours, 'tricot'), $hours);
            }
            return __('moins d\'une heure', 'tricot');
        }

        function get_credits()
        {
            if (!$this->credits) {
                $this->credits = get_option("tricot_credits", 0);
            }
            return $this->credits;
        }

        function update_credits($credits)
        {
            update_option("tricot_credits", (int)$credits);
            $this->credits = (int)$credits;
        }

        function update_status($status, $domain = "")
        {
            if (in_array($status, array("valid", "license_notset", "invalid", "invalid_domain_url"))) {
                update_option("tricot_license_status", $status);
                $this->status = $status;

                if (in_array($status, array( "invalid_domain_url")) && $domain) {
                    update_option("tricot_registered_domain", $domain);
                }
            }
        }

        function get_registered_domain() {
            return get_option("tricot_registered_domain", "");
        }
        function get_current_domain() {
            return wp_parse_url(get_home_url(), PHP_URL_HOST);
        }
        function has_domain_changed() {
            $registered = $this->get_registered_domain();
            if (empty($registered)) return false;
            return $registered !== $this->get_current_domain();
        }

        function can($action)
        {
            // Preview mode (trial): offers the full premium experience EXCEPT
            // import/export. The prospect gets to evaluate every feature they
            // would have post-payment; import/export are held back as paid-only
            // because they enable bulk extraction of translation work, which is
            // the abuse vector the trial is designed to avoid.
            $permission = [
                    "import" => ["free" => false, "trial" => false, "pro" => false, "premium" => true],
                    "export" => ["free" => false, "trial" => true, "pro" => false, "premium" => true],
                    "glossary" => ["free" => false, "trial" => true, "pro" => true, "premium" => true],
                    "seo" => ["free" => true, "trial" => true, "pro" => true, "premium" => true],
                    "auto" => ["free" => false, "trial" => true, "pro" => true, "premium" => true],
                    "buy_credit" => ["free" => false, "trial" => true, "pro" => true, "premium" => true],
                    "frontend_editor" => ["free" => false, "trial" => true, "pro" => false, "premium" => true],
                    "domain_language" => ["free" => false, "trial" => true, "pro" => false, "premium" => true],
                    "gravityforms" => ["free" => false, "trial" => true, "pro" => true, "premium" => true],
                    "complianz" => ["free" => false, "trial" => true, "pro" => true, "premium" => true],
                    "woocommerce" => ["free" => false, "trial" => true, "pro" => false, "premium" => true],
                    "translation_memory" => ["free" => false, "trial" => true, "pro" => false, "premium" => true],
            ];

            if ($action == "woocommerce") {
                $active_plugins = apply_filters('active_plugins', get_option('active_plugins'));
                if (!in_array('woocommerce/woocommerce.php', $active_plugins)) {
                    return false;
                }
            }

            $plan = $this->get_plan();

            // Période de grâce trial → pro : si le client a payé Pro
            // PENDANT son essai, il conserve les features du trial (plus
            // généreuses que Pro) jusqu'à la fin de la période d'essai
            // originale. Après `trial_ends_at`, les permissions Pro
            // normales prennent le relais.
            //
            // Ne s'applique pas à Premium (toutes les features sont déjà
            // ouvertes) ni à Free (pas de grâce sans paiement).
            if ($plan === 'pro' && $this->trial_ends_at) {
                $ends_ts = $this->parse_trial_date($this->trial_ends_at);
                if ($ends_ts && $ends_ts > time()) {
                    $plan = 'trial';
                }
            }

            // Resolution priority (highest wins):
            //   1. Per-action override from the API `features` map — if the
            //      action key is explicitly present, its bool decides.
            //   2. The plan's own column in $permission, when the plan id is a
            //      known column (free|trial|pro|premium).
            //   3. Otherwise the plan_base column — unknown/custom plans
            //      (appsumo, …) inherit their permissions from their base.
            //   4. Safety net: unknown action or unknown base → free column.
            $features = $this->get_plan_features();
            if (array_key_exists($action, $features)) {
                return (bool) $features[$action];
            }

            if (!isset($permission[$action])) {
                return false;
            }

            $effective = isset($permission[$action][$plan]) ? $plan : $this->get_plan_base();
            if (!isset($permission[$action][$effective])) {
                $effective = 'free';
            }

            return (bool) $permission[$action][$effective];
        }

        function callback_routes_license()
        {
            $version = '1';
            $namespace = 'tricot/v' . $version;

            // Validate the license and API key
            register_rest_route($namespace, '/activation', array(
                    array(
                            'methods' => WP_REST_Server::EDITABLE,
                            'callback' => array($this, 'callback_inscription_license'),
                            'permission_callback' => array($this, 'permission_callback_inscription_license'),
                            'args' => array(
                                    'license_key' => array(
                                            'required' => true,
                                    ),
                                    'api_key' => array(
                                            'required' => true,
                                    ),
                            ),
                    ),
            ));
        }

        function permission_callback_inscription_license($request)
        {
            $license_key = $request->get_param('license_key');
            $api_key = $request->get_param('api_key');
            if ($license_key && $api_key) {
                $resultat = $this->tricot->api->check_license($license_key, $api_key);
                if ($resultat["valide"]) {
                    return true;
                }
            }
            return false;
        }

        function callback_inscription_license($request)
        {
            $license_key = $request->get_param('license_key');
            $api_key = $request->get_param('api_key');
            if ($license_key && $api_key) {
                update_option("tricot_license_key", $license_key);
                update_option("tricot_api_key", $api_key);
            }

        }

    }

}
