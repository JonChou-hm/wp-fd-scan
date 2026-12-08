<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_API')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot_API
    {
        /** @var Tricot father class */
        private $tricot;
        
        
        private $api_url = TRICOT_API_URL . "/wp-json/tricot/" . TRICOT_APP_VERSION . "/";

        private $useragent = "tricot-client-1";

        /**
         * When true, send_translations() uses the short front-render timeout
         * even outside a normal page render — set during AJAX/JSON fragment
         * translation so a slow app never blocks a front-facing AJAX response.
         *
         * @since 3.8.0
         */
        public $prefer_short_timeout = false;
        
        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;
        }

        /**
         * Validates a wp_remote_* response and decodes its JSON body.
         *
         * Centralizes the failure modes that were previously silent across
         * the API call sites : transport error (WP_Error), empty body,
         * invalid JSON, non-2xx HTTP status. Every one of them is now
         * logged at `error` level with the endpoint label, so a 429/503
         * from the app or a malformed payload leaves a trace instead of
         * looking like "nothing happened" (translations stuck at NULL,
         * credits charged with no visible result).
         *
         * A non-2xx response carrying a valid JSON body is logged but
         * still RETURNED : several endpoints (license, setup, switch)
         * deliver their error details in the body and the callers handle
         * those codes themselves.
         *
         * @since 3.7.1
         *
         * @param array|WP_Error $res     Raw wp_remote_* return value.
         * @param string         $context Endpoint label for the logs.
         * @return array|null Decoded JSON body, or null when nothing usable came back.
         */
        private function parse_response($res, $context)
        {
            if (is_wp_error($res)) {
                $this->tricot->debug->log('error', "API {$context} : HTTP transport error — " . $res->get_error_message());
                return null;
            }

            $code = (int) wp_remote_retrieve_response_code($res);
            $body = wp_remote_retrieve_body($res);

            if ($body === '' || $body === null) {
                $this->tricot->debug->log('error', "API {$context} : empty response body (HTTP {$code})");
                return null;
            }

            $decoded = json_decode($body, true);
            if (!is_array($decoded)) {
                $this->tricot->debug->log('error', "API {$context} : invalid JSON response (HTTP {$code}) — " . substr($body, 0, 300));
                return null;
            }

            if ($code < 200 || $code >= 300) {
                $message = isset($decoded['message']) && is_string($decoded['message']) ? $decoded['message'] : '';
                $this->tricot->debug->log('error', "API {$context} : HTTP {$code}" . ($message !== '' ? " — {$message}" : ''));
            }

            return $decoded;
        }


        /**
         * Whether the current request is the Tricot detection crawler
         * (loopback render triggered by the indexation).
         *
         * @since 3.13.0
         * @return bool
         */
        public function is_tricot_crawler()
        {
            return isset($_SERVER['HTTP_USER_AGENT'])
                && $_SERVER['HTTP_USER_AGENT'] === "Mozilla/5.0 (compatible; TricotCrawler/1.0;)";
        }

        /**
         * Whether a synchronous API call would block a front-end page render
         * (visitor page view, shutdown hook, AJAX fragment translation).
         *
         * The detection crawler, wp-cron, admin and authenticated AJAX are
         * background contexts : they get the long timeout and batching.
         *
         * @since 3.13.0
         * @return bool
         */
        private function is_front_render()
        {
            if (!empty($this->prefer_short_timeout)) {
                return true;
            }

            return !is_admin()
                && !wp_doing_ajax()
                && !wp_doing_cron()
                && !(function_exists('wp_is_json_request') && wp_is_json_request())
                && !$this->is_tricot_crawler();
        }

        /**
         * Sends translation rows to the App for synchronisation and automatic
         * translation.
         *
         * @param int[]      $ids       Local translation row IDs.
         * @param bool       $auto      Whether the App may auto-translate.
         * @param string|null $synchtime Forced date_modified.
         * @param array      $context   Context per hash.
         * @param int|null   $source_id Source (page) to attach new strings to. Defaults to the current page. @since 3.13.0
         * @return array Translations returned by the App, keyed by hash.
         */
        function send_translations($ids, $auto = false, $synchtime = null, $context = [], $source_id = null)
        {
            if (!$this->tricot->license->can("auto")) {
                return [];
            }

            $is_tricot_crawler = $this->is_tricot_crawler();

            // Disjoncteur : si un envoi précédent a échoué au niveau réseau
            // (timeout, DNS, connexion refusée), on cesse de faire l'appel
            // bloquant à chaque rendu de page pendant quelques minutes. Les
            // chaînes restent `translated = NULL` et sont reprises au prochain
            // passage (cron, visiteur authentifié) une fois le disjoncteur
            // refermé. Sans ça, une app Tricot injoignable fige un worker PHP
            // sur chaque page vue et peut faire tomber tout le site.
            // Le crawler de détection passe outre : il tourne en arrière-plan
            // avec un long délai et c'est précisément lui qui doit rattraper
            // les chaînes restées à NULL.
            if (!$is_tricot_crawler && get_transient('tricot_api_send_down')) {
                $this->tricot->debug->log('warning', 'API send_translations : skipped, circuit breaker open (previous network failure).');
                return [];
            }

            // Throttle globalement les envois déclenchés par des visiteurs
            // anonymes (depuis 3.6.4 la détection est ouverte aux anonymes).
            // Sans ça, un pic de trafic anonyme — bot, crawler malveillant,
            // post qui passe viral — peut déclencher 1000+ appels API en
            // quelques secondes et cramer les crédits + saturer DeepL.
            //
            // Transient de 2 secondes, partagé entre requêtes. Les strings
            // non envoyées restent en base avec `translated = NULL` et seront
            // reprises par :
            //   - le prochain visiteur authentifié (contourne le throttle) ;
            //   - le hook shutdown d'une requête ultérieure ;
            //   - le cron de détection.
            //
            // Admins, crawler Tricot et appels manuels depuis la validation
            // table (qui transitent en AJAX authentifié) contournent tous le
            // throttle — pas de régression sur le flux admin normal.
            // (Appliqué plus bas, une fois qu'on sait qu'il y a quelque chose à
            // envoyer : une page entièrement traduite ne consomme plus le
            // créneau des autres visiteurs.)

            if ($ids) {

                // Defensive: enforce integer IDs before building the IN(...) clause.
                $ids = array_values(array_filter(array_map('intval', (array) $ids)));
                if (empty($ids)) {
                    return [];
                }

                global $wpdb;

                $table = $this->tricot->db->table_translations;
                $tsources = $this->tricot->db->table_sources;

                $where_ids = implode(",", array_fill(0, count($ids), '%d'));

                // Envoie tous les types textuels à l'App pour traduction DeepL.
                //
                // On exclut uniquement `link` (pipeline URL dédié, traité via
                // url_translate()). Toute autre valeur de `type` — content,
                // content-html, title, excerpt, meta:title, meta:description,
                // media:*, gravityforms, wpforms, fluentforms, formidable,
                // woocommerce, et toute intégration tierce future — est du
                // texte qui doit passer par DeepL. L'ancienne whitelist
                // excluait silencieusement les chaînes de Gravity Forms /
                // WPForms / etc., laissant des rangées avec `translated=NULL`
                // en base indéfiniment.
                $is_front_render = $this->is_front_render();

                // Sur un rendu front (visite), on n'envoie que les chaînes à
                // traduire. Les chaînes déjà traduites ne servaient qu'à la
                // synchronisation (~97 % du trafic vers l'App) : elle est
                // assurée par la détection, l'admin, le cron de rattrapage
                // et /sync_translations.
                $only_untranslated = $is_front_render
                    ? " AND (translated IS NULL OR translated = '')"
                    : '';

                // phpcs:ignore
                $translations = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE id in ({$where_ids}) AND type != 'link'{$only_untranslated}", $ids), ARRAY_A);
                if (empty($translations)) {
                    return [];
                }

                if (!is_user_logged_in() && !$is_tricot_crawler && !wp_doing_cron()) {
                    if (get_transient('tricot_anon_send_throttle')) {
                        $this->tricot->debug->log_debug('TRANSLATION SEND THROTTLED (anon)', array('ids' => $ids), 'api');
                        return [];
                    }
                    set_transient('tricot_anon_send_throttle', 1, 2);
                }
                
                $new_source = [];
                $source_id = $source_id ? (int) $source_id : $this->tricot->urls->source_id;
                if (!$source_id && $ids) {
                    // phpcs:ignore
                    $source_id = $wpdb->get_var($wpdb->prepare("SELECT l.source_id FROM {$this->tricot->db->table_locations} l WHERE l.translation_id in ({$where_ids}) ORDER BY l.timestamp DESC LIMIT 1", $ids));
                }
                
                if ($source_id) {
                    $url_ori = $this->tricot->urls->get_source_url_ori($source_id);
                    $url = $this->tricot->urls->get_source_url($source_id);
                    // phpcs:ignore
                    $source = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tsources} WHERE source_id = %d", $source_id));
                    if ($source !== null) {
                        $new_source = array(
                            "element" => $source->element,
                            "item_id" => $source->item_id,
                            "type" => $source->type,
                            "label" => $source->type,
                            "source_lang" => $this->tricot->default_language,
                            "target_lang" => $source->lang,
                            'source_url' => $url_ori,
                            'target_url' => $url,
                            "target_lang_deepl" => $this->tricot->language_deepl($source->lang),
                            "timestamp" => $source->timestamp,
                        );
                    }
                }
                
                
                $send_translations = [];
                $local_glossary_updates = array();
                $unknown_types_seen = array();
                foreach ($translations as $translation) {
                    $local_glossary_update = $this->tricot->glossary->apply_exact_match_to_translation_row($translation);
                    if ($local_glossary_update !== null) {
                        $local_glossary_updates[$local_glossary_update['hash']] = $local_glossary_update;
                        continue;
                    }

                    $url_ori = "";
                    $url = "";
                    $api_type = $translation["type"];

                    // Alerte si un type non répertorié part à l'app. Protège
                    // contre les typos (`woocomerce` au lieu de `woocommerce`)
                    // et signale les régressions silencieuses quand une future
                    // intégration oublie d'ajouter son type dans
                    // `Tricot_Translate::known_types()`. On ne bloque pas l'envoi
                    // — l'exclusion `type != 'link'` reste la seule contrainte
                    // dure, on veut juste que le nouveau type apparaisse quelque
                    // part dans les logs pour audit.
                    if (!Tricot_Translate::is_known_type($api_type) && !isset($unknown_types_seen[$api_type])) {
                        $unknown_types_seen[$api_type] = true;
                        $this->tricot->debug->log('warning',
                            sprintf('API send_translations : unknown type "%s" reaching the app — add it to Tricot_Translate::known_types() or check for a typo.', (string) $api_type)
                        );
                    }
                    
                    
                    $send_translations_line = array(
                        "hash" => $translation["hash"],
                        "string" => $translation["original"],
                        "translation" => stripcslashes($translation["translated"]),
                        "type" => $api_type,
                        "validated" => $translation["validated"],
                        "date_modified" => ($synchtime) ? $synchtime : $translation["timestamp"],
                        "lang_deepl" => $this->tricot->language_deepl($translation["lang"]),
                        "lang" => $translation["lang"],
                    );

                    $masked_string = $this->tricot->glossary->mask_terms_for_api(
                        $translation["hash"],
                        $translation["original"],
                        $translation["lang"],
                        $this->tricot->default_language
                    );

                    if ($masked_string !== (string) $translation["original"]) {
                        $send_translations_line["string"] = $masked_string;
                    }

                    if (isset($context[$translation["hash"]])) {
                        $send_translations_line["context"] = $context[$translation["hash"]];
                    }

                    $glossary_context = $this->tricot->glossary->build_api_context(
                        $translation["original"],
                        $translation["lang"],
                        isset($send_translations_line["context"])
                            ? $send_translations_line["context"]
                            : ''
                    );
                    if (!empty($glossary_context)) {
                        $send_translations_line["context"] = $glossary_context;
                    }

                    // Terminologie « traduire vers X » (source != target) :
                    // toujours envoyée à l'app comme glossaire NATIF DeepL, pour
                    // que la traduction soit grammaticalement intégrée plutôt
                    // qu'un simple remplacement. Les termes « garder verbatim »
                    // (source == target) ne sont PAS ici : ils sont masqués
                    // ci-dessus. Avant 3.14.0, ces termes n'étaient envoyés que
                    // lorsque le masquage n'avait pas mordu — donc le glossaire
                    // natif DeepL n'était presque jamais utilisé.
                    $glossary_terms = $this->tricot->glossary->get_deepl_glossary_terms(
                        $translation["lang"],
                        $this->tricot->default_language
                    );
                    if (!empty($glossary_terms)) {
                        $send_translations_line["glossary_terms"] = $glossary_terms;
                    }
                    
                    
                    $send_translations[] = $send_translations_line;
                }

                if (empty($send_translations)) {
                    return $local_glossary_updates;
                }

                // Chaînes sans traduction en premier : si un lot échoue ou
                // si on n'envoie qu'un lot (rendu front), ce sont elles qui
                // passent. Les chaînes déjà traduites ne servent qu'à la
                // synchronisation.
                usort($send_translations, function ($a, $b) {
                    return (int) ($a["translation"] !== "") - (int) ($b["translation"] !== "");
                });

                /**
                 * Timeout (en secondes) de l'appel de traduction distant.
                 *
                 * @since 3.7.3
                 * @param int  $timeout         Valeur par défaut selon le contexte.
                 * @param bool $is_front_render Vrai si l'appel a lieu pendant un rendu front.
                 */
                $send_timeout = (int) apply_filters(
                    'tricot_api_send_timeout',
                    $is_front_render ? 5 : 60,
                    $is_front_render
                );

                /**
                 * Nombre maximum de chaînes par requête /send. L'App traduit
                 * les chaînes une à une : un lot trop gros dépasse le délai
                 * et toute la page est perdue.
                 *
                 * @since 3.13.0
                 * @param int  $batch_size      Taille de lot.
                 * @param bool $is_front_render Vrai si l'appel a lieu pendant un rendu front.
                 */
                $batch_size = max(1, (int) apply_filters('tricot_api_send_batch_size', $is_front_render ? 25 : 50, $is_front_render));
                $batches = array_chunk($send_translations, $batch_size);

                // Sur un rendu front, un seul lot (le plus prioritaire) pour
                // ne pas multiplier le temps de blocage. Le reste est repris
                // par le cron de rattrapage (Tricot_Translate::cron_retry_untranslated).
                if ($is_front_render) {
                    $batches = array_slice($batches, 0, 1);
                }

                $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
                $all_translations = array();
                $credits = null;
                $batch_count = count($batches);

                foreach ($batches as $batch_index => $batch) {
                    $request_args = array(
                        'license' => $this->tricot->license->get_license(),
                        'domain' => $domain,
                        'source_lang' => $this->tricot->default_language,
                        'auto' => $auto,
                        'strings' => $batch,
                        'version' => TRICOT_VERSION
                    );
                    if ($source_id && $new_source) {
                        $request_args["page"] = $new_source;
                    }

                    $this->tricot->debug->log_debug("TRANSLATION REQUEST API", $request_args, "api");

                    $res = wp_remote_get(esc_url_raw($this->api_url . "send"), array(
                        'method' => 'POST',
                        'body' => json_encode($request_args),
                        'headers' => array(
                            'Content-Type' => 'application/json',
                            'User-Agent' => $this->useragent,
                            'Authorization' => $this->tricot->license->get_api_key(),
                        ),
                        'timeout' => $send_timeout,
                    ));

                    if (is_wp_error($res)) {
                        // Échec réseau (timeout, DNS, refus) : on arme le disjoncteur
                        // pour 5 minutes afin d'épargner les rendus suivants.
                        set_transient('tricot_api_send_down', 1, 5 * MINUTE_IN_SECONDS);
                    } else {
                        delete_transient('tricot_api_send_down');
                    }

                    $updated_translations = $this->parse_response($res, 'send_translations');
                    $this->tricot->debug->log_debug("SEND TRANSLATION RESULT API", $updated_translations, "api");

                    if ($updated_translations === null
                        || (int) wp_remote_retrieve_response_code($res) !== 200
                        || !isset($updated_translations["translations"])) {
                        // Les lots suivants échoueraient de la même façon :
                        // on arrête, les chaînes restent à NULL pour le rattrapage.
                        $this->tricot->debug->log('error', sprintf(
                            'API send_translations : batch %d/%d failed (%d strings), %d batch(es) left for the retry cron.',
                            $batch_index + 1, $batch_count, count($batch), $batch_count - $batch_index - 1
                        ));
                        break;
                    }

                    // L'App (0.12.0+) signale les chaînes non traduites et pourquoi
                    // (crédits, quota DeepL, chaîne sans page…). Elles restent à
                    // NULL et seront reprises par le cron de rattrapage.
                    if (!empty($updated_translations["errors"]) && is_array($updated_translations["errors"])) {
                        $codes = array_count_values(array_map('strval', $updated_translations["errors"]));
                        $this->tricot->debug->log('error', sprintf(
                            'API send_translations : %d string(s) not translated by the App (%s).',
                            count($updated_translations["errors"]),
                            implode(', ', array_map(function ($code, $n) { return "{$code} × {$n}"; }, array_keys($codes), $codes))
                        ));
                    }

                    // Réponse indexée par hash : on fusionne en conservant les
                    // clés (array_merge renumérote les clés numériques).
                    $all_translations = $updated_translations["translations"] + $all_translations;
                    if (isset($updated_translations["credits"])) {
                        $credits = $updated_translations["credits"];
                    }
                }

                if ($all_translations || $credits !== null) {
                    if ($all_translations) {
                        $this->tricot->translate->update_translations($all_translations);

                        /**
                         * Fired when translations received from the App were
                         * saved outside a front-end render (crawler, cron,
                         * admin), so page caches can be purged.
                         *
                         * @since 3.13.0
                         * @param string[] $hashes Hashes of the updated translations.
                         */
                        if (!$is_front_render) {
                            do_action('tricot_translations_received', array_keys($all_translations));
                        }
                    }
                    if ($credits !== null) {
                        $this->tricot->license->update_credits($credits);
                    }
                    if (!empty($local_glossary_updates)) {
                        $all_translations = $all_translations + $local_glossary_updates;
                    }
                    return $all_translations;
                }
            } else {
                $this->tricot->debug->log("error", "API send_translations : No ids found");
            }
            
            return !empty($local_glossary_updates) ? $local_glossary_updates : [];
        }
        
        
        function delete_translations($ids, $id_type = "id")
        {
            if ($ids) {
                global $wpdb;
                $table = $this->tricot->db->table_translations;
                if ($id_type == "hash") {
                    // Defensive: enforce string hashes before building the IN(...) clause.
                    $ids = array_values(array_filter(array_map('sanitize_text_field', (array) $ids), 'strlen'));
                    if (empty($ids)) {
                        return;
                    }
                    $where_ids = implode(",", array_fill(0, count($ids), '%s'));
                    // phpcs:ignore
                    $delete_translations = $wpdb->get_results($wpdb->prepare("SELECT hash, lang FROM {$table} WHERE hash in ({$where_ids}) AND type != 'link'", $ids), ARRAY_A);
                } else {
                    // Defensive: enforce integer IDs before building the IN(...) clause.
                    $ids = array_values(array_filter(array_map('intval', (array) $ids)));
                    if (empty($ids)) {
                        return;
                    }
                    $where_ids = implode(",", array_fill(0, count($ids), '%d'));
                    // phpcs:ignore
                    $delete_translations = $wpdb->get_results($wpdb->prepare("SELECT hash, lang FROM {$table} WHERE id in ({$where_ids}) AND type != 'link'", $ids), ARRAY_A);
                }

                if (empty($delete_translations)) {
                    return;
                }
                
                $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
                $request_args = array(
                    'license' => $this->tricot->license->get_license(),
                    'domain' => $domain,
                    'translations' => $delete_translations,
                );
                
                
                $json = json_encode($request_args);
                
                $res = wp_remote_get(esc_url_raw($this->api_url . "delete"), array(
                    'method' => 'POST',
                    'body' => $json,
                    'headers' => array(
                        'Content-Type' => 'application/json',
                        'User-Agent' => $this->useragent,
                        'Authorization' => $this->tricot->license->get_api_key(),
                    ),
                    'timeout' => 60,
                ));
                
                $reponse = $this->parse_response($res, 'delete_translations');
                $this->tricot->debug->log_debug("DELETE TRANSLATION RESULT API", $reponse, "api");
            }
        }
        
        /**
         * Demande à l'app de vider `translation_auto` pour une liste
         * précise de hashes du domaine.
         *
         * Appelé par `Tricot_Glossary::force_apply_to_existing_translations()`
         * avant la re-soumission de la passe 3. Sans ce flush ciblé, l'app
         * court-circuite sur la valeur cachée et le glossaire ne s'applique
         * pas sur les traductions existantes — c'est le cas classique
         * « j'ajoute un terme, je clique Force apply, rien ne change ».
         *
         * @since 3.6.7
         *
         * @param string[] $hashes Liste de hashes à flusher.
         * @return array|WP_Error {'flushed_count': int} ou WP_Error.
         */
        function flush_app_auto_cache(array $hashes)
        {
            $hashes = array_values(array_filter(array_map('strval', $hashes), 'strlen'));
            if (empty($hashes)) {
                return array('flushed_count' => 0);
            }

            $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
            $request_args = array(
                'license' => $this->tricot->license->get_license(),
                'domain'  => $domain,
                'hashes'  => $hashes,
            );

            $res = wp_remote_post(esc_url_raw($this->api_url . 'flush_auto_cache'), array(
                'body'    => wp_json_encode($request_args),
                'headers' => array(
                    'Content-Type'  => 'application/json',
                    'User-Agent'    => $this->useragent,
                    'Authorization' => $this->tricot->license->get_api_key(),
                ),
                'timeout' => 60,
            ));

            if (is_wp_error($res)) {
                $this->tricot->debug->log('error', 'API flush_app_auto_cache : HTTP transport error — ' . $res->get_error_message());
                return $res;
            }

            $body = $this->parse_response($res, 'flush_app_auto_cache');
            $this->tricot->debug->log_debug('FLUSH APP AUTO CACHE RESULT', $body, 'api');

            return is_array($body) ? $body : array();
        }

        /**
         * Demande à l'app de vider son cache `translation_auto` pour les
         * lignes du domaine contaminées par un placeholder glossaire
         * coincé.
         *
         * Étape obligatoire avant toute re-soumission via `send_translations()`
         * après un nettoyage local — sans ça, `receive_text()` côté app
         * retourne la valeur cachée (qui contient encore le token) sans
         * rappeler DeepL, et le token revient dans la base locale.
         *
         * @since 3.6.5
         *
         * @return array|WP_Error Réponse décodée de l'app (`cleaned_count`,
         *                        `hashes`) ou WP_Error sur échec HTTP.
         */
        function clean_stuck_app_cache()
        {
            $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
            $request_args = array(
                'license' => $this->tricot->license->get_license(),
                'domain'  => $domain,
            );

            $res = wp_remote_post(esc_url_raw($this->api_url . 'clean_stuck_placeholders'), array(
                'body'    => wp_json_encode($request_args),
                'headers' => array(
                    'Content-Type'  => 'application/json',
                    'User-Agent'    => $this->useragent,
                    'Authorization' => $this->tricot->license->get_api_key(),
                ),
                'timeout' => 60,
            ));

            if (is_wp_error($res)) {
                $this->tricot->debug->log('error', 'API clean_stuck_app_cache : HTTP transport error — ' . $res->get_error_message());
                return $res;
            }

            $body = $this->parse_response($res, 'clean_stuck_app_cache');
            $this->tricot->debug->log_debug('CLEAN STUCK APP CACHE RESULT', $body, 'api');

            return is_array($body) ? $body : array();
        }

        function send_active_languages()
        {
            
            $langues_actives = $this->tricot->langues_actives(true);
            
            $languages_supported = $this->tricot->languages_supported();
            $langues = [];
            foreach ($langues_actives as $lang => $langue) {
                if ($languages_supported[$langue["code_type"]]) {
                    $langues[$lang] = array(
                        "default" => $this->tricot->default_language == $lang,
                        "auto" => ($langue["auto"]) ? 1 : 0,
                        'code' => $langue["code_type"],
                    );
                }
            }
            $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
            $request_args = array(
                'license' => $this->tricot->license->get_license(),
                'domain' => $domain,
                'languages' => $langues,
                'version' => TRICOT_VERSION
            );
            
            
            $json = json_encode($request_args);
            
            $res = wp_remote_get(esc_url_raw($this->api_url . "languages"), array(
                'method' => 'POST',
                'body' => $json,
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'User-Agent' => $this->useragent,
                    'Authorization' => $this->tricot->license->get_api_key(),
                ),
                'timeout' => 60,
            ));
            
            $reponse = $this->parse_response($res, 'send_active_languages');
            $this->tricot->debug->log_debug("SEND LANGUAGE RESULT API", $reponse, "api");
        }
        
        
        function check_license($license = null, $api_key = null, $update_key = false)
        {

            if (!$license) {
                $license = $this->tricot->license->get_license();
            }
            if (!$api_key) {
                $api_key = $this->tricot->license->get_api_key();
            }
            if ($license && $api_key) {

                $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
                $request_args = array(
                    'license' => $license,
                    'domain' => $domain,
                    'version' => TRICOT_VERSION
                );

                // Preview mode: piggyback the acknowledgement of any pending
                // trial action the plugin executed since the last call. The
                // server uses these to clear its `*_pending_*` flags.
                $pending_state = get_option('tricot_trial_pending_ack', array());
                if (is_array($pending_state)) {
                    if (!empty($pending_state['purged']))      $request_args['trial_purged']      = 1;
                    if (!empty($pending_state['flag_cleared']))$request_args['trial_flag_cleared']= 1;
                    if (!empty($pending_state['restored']))    $request_args['trial_restored']    = 1;
                }

                $json = json_encode($request_args);

                $res = wp_remote_get(esc_url_raw($this->api_url . "license"), array(
                    'method' => 'POST',
                    'body' => $json,
                    'headers' => array(
                        'Content-Type' => 'application/json',
                        'User-Agent' => $this->useragent,
                        'Authorization' => $api_key,
                    ),
                    'timeout' => 60,
                ));

                $reponse = $this->parse_response($res, 'check_license');
                if ($reponse !== null) {
                    $this->tricot->debug->log_debug("CHECK LICENSE RESULT API", $reponse, "api");
                    if ((int) wp_remote_retrieve_response_code($res) === 200) {

                        if (isset($reponse["valid"]) && $reponse["valid"] === true) {
                            // Plan model described by the API. plan_label /
                            // plan_base / features are present on updated apps
                            // (valid:true); absent on older apps → null leaves
                            // the stored values untouched (no regression).
                            $plan_label = isset($reponse["plan_label"]) ? (string) $reponse["plan_label"] : null;
                            $plan_base  = isset($reponse["plan_base"]) ? (string) $reponse["plan_base"] : null;
                            $plan_features = (isset($reponse["features"]) && is_array($reponse["features"]))
                                ? $reponse["features"]
                                : null;
                            $this->tricot->license->update_plan(
                                sanitize_text_field($reponse["plan"]),
                                $plan_label,
                                $plan_base,
                                $plan_features
                            );
                            $this->tricot->license->update_credits((int)$reponse["credits"]);
                            $this->tricot->license->update_status("valid");

                            // Preview mode: cache the trial window locally so the
                            // admin UI can display a countdown without an extra
                            // round-trip on every page load.
                            $this->tricot->license->update_trial_ends_at(
                                isset($reponse["trial_ends_at"]) ? (string)$reponse["trial_ends_at"] : ''
                            );

                            // Date de fin de licence (subscription_end côté
                            // app). Cachée localement pour affichage sur la
                            // page Activation de la licence.
                            if (isset($reponse["subscription_end"])) {
                                update_option("tricot_subscription_end", (string)$reponse["subscription_end"]);
                            } else {
                                delete_option("tricot_subscription_end");
                            }

                            // React to pending trial actions signalled by the app.
                            // Priority is already resolved server-side: at most one
                            // of these three flags can be true on a given response.
                            $ack = array();
                            if (!empty($reponse["restore_trial_translations"])) {
                                $this->handle_trial_restore();
                                $ack['restored'] = 1;
                            }
                            if (!empty($reponse["clear_trial_flag"])) {
                                $this->handle_trial_clear_flag();
                                $ack['flag_cleared'] = 1;
                            }
                            if (!empty($reponse["purge_trial_translations"])) {
                                $this->handle_trial_purge();
                                $ack['purged'] = 1;
                            }
                            // Stage the ack to be sent with the next /license call.
                            update_option('tricot_trial_pending_ack', $ack ?: array());

                            if ($update_key) {
                                update_option("tricot_license_key", $license);
                                update_option("tricot_api_key", $api_key);
                            }

                            return ["valide" => true, 'credits' => $reponse["credits"]];
                        } else {
                            if (isset($reponse["message"]) && $reponse["message"]) {
                                return ["valide" => false, "message" => $reponse["message"]];
                            }
                        }
                    } else {
                        if (isset($reponse["code"]) && $reponse["code"]) {
                            if (isset($reponse["data"]["domain"])) {
                                $this->tricot->license->update_status($reponse["code"], $reponse["data"]["domain"]);
                            } else {
                                $this->tricot->license->update_status($reponse["code"]);
                            }
                            return ["valide" => false, "message" => $reponse["message"]];
                        }
                    }
                }
            } else {
                if (!$license) {
                    $this->tricot->license->update_status("license_notset");
                } elseif (!$api_key) {
                    $this->tricot->license->update_status("api_notset");
                } else {
                    $this->tricot->license->update_status("invalid");
                }
            }
            return ["valide" => false, "message" => "Une erreur s'est produite lors de l'envoi de l'API"];
        }
        
        
        function setup_license($license)
        {
            if ($license) {
                
                $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
                $request_args = array(
                    'license' => $license,
                    'domain' => $domain,
                    'version' => TRICOT_VERSION
                );
                
                $json = json_encode($request_args);
                
                $res = wp_remote_get(esc_url_raw($this->api_url . "setup"), array(
                    'method' => 'POST',
                    'body' => $json,
                    'headers' => array(
                        'Content-Type' => 'application/json',
                        'User-Agent' => $this->useragent,
                    ),
                    'timeout' => 60,
                ));
                
                $reponse = $this->parse_response($res, 'setup_license');
                if ($reponse !== null) {
                    $this->tricot->debug->log_debug("SETUP LICENCE RESULT API", $reponse, "api");

                    if ((int) wp_remote_retrieve_response_code($res) === 200) {
                        
                        if (isset($reponse["valid"]) && $reponse["valid"] === true) {
                            if ($reponse["api_key"]) {
                                $this->tricot->license->update_plan(sanitize_text_field($reponse["plan"]));
                                $this->tricot->license->update_credits((int)$reponse["credits"]);
                                $this->tricot->license->update_status("valid");
                                update_option("tricot_license_key", $license);
                                update_option("tricot_api_key", $reponse["api_key"]);
                            }
                            
                            return ["valide" => true];
                        } else {
                            if (isset($reponse["message"]) && $reponse["message"]) {
                                return ["valide" => false, "message" => $reponse["message"]];
                            }
                        }
                    } else {
                        if (isset($reponse["code"]) && $reponse["code"]) {
                            if (isset($reponse["data"]["domain"])) {
                                $this->tricot->license->update_status($reponse["code"], $reponse["data"]["domain"]);
                            } else {
                                $this->tricot->license->update_status($reponse["code"]);
                            }
                            return ["valide" => false, "message" => $reponse["message"]];
                        }
                    }
                }
            }
            return ["valide" => false, "message" => "Une erreur s'est produite lors de l'envoi de l'API"];
        }
        
        /**
         * Starts a preview mode (free trial) account. Mirrors setup_free() but sets
         * the server's `trial=true` flag so the license is born with `plan=trial`
         * and a time-boxed credit allowance.
         *
         * @since 3.7.0
         */
        function setup_trial($email, $firstname, $lastname, $company)
        {
            if ($email && $firstname && $lastname && $company) {
                $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
                $request_args = array(
                    'email'     => $email,
                    'firstname' => $firstname,
                    'lastname'  => $lastname,
                    'company'   => $company,
                    'domain'    => $domain,
                    'trial'     => true,
                    'version'   => TRICOT_VERSION
                );

                $json = json_encode($request_args);

                $res = wp_remote_get(esc_url_raw($this->api_url . "free"), array(
                    'method'  => 'POST',
                    'body'    => $json,
                    'headers' => array(
                        'Content-Type' => 'application/json',
                        'User-Agent'   => $this->useragent,
                    ),
                    'timeout' => 60,
                ));

                $reponse = $this->parse_response($res, 'setup_trial');
                if ($reponse !== null) {
                    $this->tricot->debug->log_debug("SETUP TRIAL RESULT API", $reponse, "api");
                    if ((int) wp_remote_retrieve_response_code($res) === 200) {
                        if (isset($reponse["valid"]) && $reponse["valid"] === true) {
                            if (!empty($reponse["api_key"]) && !empty($reponse["license_key"])) {
                                $this->tricot->license->update_plan(sanitize_text_field($reponse["plan"]));
                                $this->tricot->license->update_credits((int)$reponse["credits"]);
                                $this->tricot->license->update_status("valid");
                                $this->tricot->license->update_trial_ends_at(
                                    isset($reponse["trial_ends_at"]) ? (string)$reponse["trial_ends_at"] : ''
                                );
                                update_option("tricot_license_key", $reponse["license_key"]);
                                update_option("tricot_api_key", $reponse["api_key"]);
                            }
                            return ["valide" => true];
                        }

                        if (isset($reponse["message"]) && $reponse["message"]) {
                            return ["valide" => false, "message" => $reponse["message"]];
                        }
                    } else {
                        if (isset($reponse["code"]) && $reponse["code"]) {
                            $this->tricot->license->update_status($reponse["code"]);
                            return ["valide" => false, "code" => $reponse["code"], "message" => $reponse["message"] ?? ''];
                        }
                    }
                }
            }

            return ["valide" => false, "message" => __("An error occurred when contacting the API.", "tricot")];
        }

        /**
         * Récupère la liste des bundles de crédits configurés côté app
         * pour le plan courant de cette licence.
         *
         * @since 3.12.0
         * @return array|false Tableau de bundles ou false.
         */
        function fetch_credit_bundles()
        {
            $license = $this->tricot->license->get_license();
            $api_key = $this->tricot->license->get_api_key();
            if (!$license || !$api_key) return false;

            $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
            $url = add_query_arg(array(
                'license' => $license,
                'domain'  => $domain,
            ), $this->api_url . 'credit_bundles');

            $res = wp_remote_get(esc_url_raw($url), array(
                'headers' => array(
                    'User-Agent'    => $this->useragent,
                    'Authorization' => $api_key,
                ),
                'timeout' => 30,
            ));

            $body = $this->parse_response($res, 'credit_bundles');
            if ($body === null || !isset($body['items'])) return false;

            return $body;
        }

        /**
         * Demande à l'app de créer une session Stripe Checkout pour l'achat
         * d'un bundle de crédits. Renvoie l'URL de checkout.
         *
         * @since 3.12.0
         */
        function request_credit_checkout($credits)
        {
            $credits = max(0, (int)$credits);
            if (!$credits) return false;

            $license = $this->tricot->license->get_license();
            $api_key = $this->tricot->license->get_api_key();
            if (!$license || !$api_key) return false;

            $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
            $return_url = admin_url('admin.php?page=tricot-credit&tricot_credit_purchase=success');
            $cancel_url = admin_url('admin.php?page=tricot-credit&tricot_credit_purchase=cancelled');

            $request_args = array(
                'license'    => $license,
                'domain'     => $domain,
                'credits'    => $credits,
                'return_url' => $return_url,
                'cancel_url' => $cancel_url,
                'version'    => TRICOT_VERSION,
            );

            $res = wp_remote_get(esc_url_raw($this->api_url . 'buy_credits'), array(
                'method'  => 'POST',
                'body'    => wp_json_encode($request_args),
                'headers' => array(
                    'Content-Type'  => 'application/json',
                    'User-Agent'    => $this->useragent,
                    'Authorization' => $api_key,
                ),
                'timeout' => 60,
            ));

            $body = $this->parse_response($res, 'buy_credits');
            if ($body === null || empty($body['checkout_url'])) return false;

            return (string)$body['checkout_url'];
        }

        /**
         * Appelle l'endpoint `/trial_upgrade` de l'app pour créer une session
         * Stripe Checkout pour un upgrade trial → pro/premium. Renvoie l'URL
         * de checkout ou false en cas d'erreur. Le code appelant doit ensuite
         * rediriger le navigateur vers cette URL.
         *
         * @since 3.8.2
         * @param string $plan Plan cible (`pro` ou `premium`).
         * @return string|false URL Stripe Checkout ou false.
         */
        function request_trial_upgrade_checkout($plan)
        {
            $plan = in_array($plan, array('pro', 'premium'), true) ? $plan : 'pro';
            $license = $this->tricot->license->get_license();
            $api_key = $this->tricot->license->get_api_key();
            if (!$license || !$api_key) return false;

            $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
            // Retour au Tableau de validation dans les deux cas (succès
            // OU annulation). Sur succès, maybe_refresh() récupère
            // rapidement le nouveau plan / crédits. Sur annulation,
            // le plugin reste dans son état trial — aucun side-effect.
            $return_url = admin_url('admin.php?page=tricot&tricot_upgrade=1');
            $cancel_url = admin_url('admin.php?page=tricot&tricot_upgrade=cancelled');

            $request_args = array(
                'license'    => $license,
                'domain'     => $domain,
                'plan'       => $plan,
                'return_url' => $return_url,
                'cancel_url' => $cancel_url,
                'version'    => TRICOT_VERSION,
            );

            $res = wp_remote_get(esc_url_raw($this->api_url . 'trial_upgrade'), array(
                'method'  => 'POST',
                'body'    => wp_json_encode($request_args),
                'headers' => array(
                    'Content-Type'  => 'application/json',
                    'User-Agent'    => $this->useragent,
                    'Authorization' => $api_key,
                ),
                'timeout' => 60,
            ));

            $body = $this->parse_response($res, 'trial_upgrade');
            if ($body === null || empty($body['checkout_url'])) return false;

            return (string)$body['checkout_url'];
        }

        /**
         * Purges trial-generated translations from the local tables when the
         * trial has expired server-side without a payment.
         *
         * Contrairement à une suppression « dure », on **conserve la ligne**
         * (hash + original + type + locations) et on vide uniquement le
         * contenu traduit :
         *
         *   - `translated`  → NULL (le front public retombe sur l'original
         *                     via `resolve_glossary_fallback()`, ce qui sert
         *                     bien le texte source et pas une langue vide)
         *   - `suggested`   → NULL (pas de suggestion résiduelle)
         *   - `validated`   → 0    (retour à « non validé / à traduire »)
         *   - `trial_flagged` → 0  (plus sous le contrôle du flag trial —
         *                     la ligne est maintenant une détection normale,
         *                     comme si le plugin venait tout juste de scanner
         *                     la page sans rien traduire)
         *
         * Conséquence visible pour le client :
         *   - Les pages publiques ne servent plus les traductions (elles
         *     affichent l'original, comme un site mono-langue).
         *   - Le tableau de validation admin continue d'afficher les
         *     textes originaux détectés, repassés dans la colonne « à
         *     traduire » — l'utilisateur voit que son site a du contenu
         *     détectable, et peut décider d'acheter pour le re-traduire
         *     ou de traduire manuellement.
         *   - Les `wp_tricot_locations` ne sont pas touchés — le mapping
         *     page ↔ chaîne reste intact, donc les stats et filtres par
         *     page continuent de fonctionner.
         *
         * Si un paiement arrive ensuite pendant la rétention, le flow
         * `/sync_translations` remplit à nouveau `translated` via UPDATE
         * sur la ligne existante (cf. `insert_restored_translations`).
         *
         * @since 3.12.4
         */
        function handle_trial_purge()
        {
            global $wpdb;

            $translations_table = $this->tricot->db->table_translations;

            // Vérifie la présence des colonnes fuzzy_match (ajoutées dans
            // une migration récente — pas encore garanties sur un plugin
            // qui n'a pas encore rechargé son schéma).
            // phpcs:ignore
            $has_fuzzy = (bool) $wpdb->get_var(
                "SHOW COLUMNS FROM {$translations_table} LIKE 'fuzzy_match_id'"
            );
            $fuzzy_sql = $has_fuzzy
                ? ', fuzzy_match_id = NULL, fuzzy_match_score = NULL'
                : '';

            // phpcs:ignore
            $affected = $wpdb->query(
                "UPDATE {$translations_table}
                 SET translated = NULL,
                     suggested = NULL,
                     validated = 0,
                     trial_flagged = 0
                     {$fuzzy_sql}
                 WHERE trial_flagged = 1"
            );

            $this->tricot->debug->log_debug(
                "TRIAL PURGE",
                "soft-purged rows (translations cleared, originals kept): " . (int) $affected,
                "api"
            );
        }

        /**
         * Clears the trial flag on all local translations. Called when a paid
         * conversion happened BEFORE the retention window kicked in on the plugin
         * side — rows are still present locally, we just promote them to permanent.
         *
         * @since 3.7.0
         */
        function handle_trial_clear_flag()
        {
            global $wpdb;
            $table = $this->tricot->db->table_translations;
            // phpcs:ignore
            $wpdb->query("UPDATE {$table} SET trial_flagged = 0 WHERE trial_flagged = 1");

            $this->tricot->debug->log_debug("TRIAL CLEAR FLAG", "trial_flagged cleared", "api");
        }

        /**
         * Restores translations from the app after a payment arrived during the
         * 30-day retention window. The plugin has already purged locally, so we
         * re-fetch everything paginated from the `/sync_translations` endpoint.
         *
         * @since 3.7.0
         */
        function handle_trial_restore()
        {
            $page = 1;
            $per_page = 500;
            $safety_max = 200; // Cap at 200 pages = 100k translations.

            while ($page <= $safety_max) {
                $res = wp_remote_get(esc_url_raw(add_query_arg(
                    array('page' => $page, 'per_page' => $per_page, 'license' => $this->tricot->license->get_license(), 'domain' => wp_parse_url(get_home_url(), PHP_URL_HOST)),
                    $this->api_url . "sync_translations"
                )), array(
                    'headers' => array(
                        'User-Agent'    => $this->useragent,
                        'Authorization' => $this->tricot->license->get_api_key(),
                    ),
                    'timeout' => 60,
                ));

                $body = $this->parse_response($res, 'sync_translations');
                if ($body === null || (int) wp_remote_retrieve_response_code($res) !== 200) {
                    $this->tricot->debug->log_debug("TRIAL RESTORE ERROR", $res, "api");
                    return;
                }

                $rows = $body["translations"] ?? array();
                if (!is_array($rows) || empty($rows)) break;

                $this->insert_restored_translations($rows);

                if (empty($body["has_more"])) break;
                $page++;
            }

            $this->tricot->debug->log_debug("TRIAL RESTORE", "restored pages={$page}", "api");
        }

        /**
         * Pulls the translations modified in the App (portal, admin, other
         * sends) since the last pull and applies them to existing local rows.
         *
         * Since 3.13.0 front-end renders no longer re-send translated strings,
         * which is how App-side edits used to come back. This incremental pull
         * (hourly cron) replaces it. Requires TricotApp 0.13.0+ (`now` cursor);
         * older Apps are detected and skipped.
         *
         * @since 3.13.0
         * @return int Number of local rows updated, -1 on failure.
         */
        function pull_modified_translations()
        {
            $cursor = (string) get_option('tricot_sync_cursor', '');

            // First run : no history to pull (front renders kept things in sync
            // until now), just record the App's clock.
            $since = $cursor !== '' ? $cursor : '9999-12-31 00:00:00';

            // DeepL code (EN-US) => local language code (en).
            $lang_map = array();
            foreach ((array) $this->tricot->langues_actives() as $code => $langue) {
                if ($code !== $this->tricot->default_language) {
                    $lang_map[strtoupper((string) $this->tricot->language_deepl($code))] = $code;
                }
            }

            global $wpdb;
            $table = $this->tricot->db->table_translations;
            $updated_hashes = array();
            $next_cursor = null;
            $page = 1;

            while ($page <= 20) {
                $res = wp_remote_get(esc_url_raw(add_query_arg(
                    array(
                        'page' => $page,
                        'per_page' => 500,
                        'modified_since' => $since,
                        'license' => $this->tricot->license->get_license(),
                        'domain' => wp_parse_url(get_home_url(), PHP_URL_HOST),
                    ),
                    $this->api_url . "sync_translations"
                )), array(
                    'headers' => array(
                        'User-Agent'    => $this->useragent,
                        'Authorization' => $this->tricot->license->get_api_key(),
                    ),
                    'timeout' => 60,
                ));

                $body = $this->parse_response($res, 'sync_translations (pull)');
                if ($body === null || (int) wp_remote_retrieve_response_code($res) !== 200) {
                    return -1;
                }

                // App older than 0.13.0 : ignores modified_since and would return everything.
                if (!isset($body['now'])) {
                    $this->tricot->debug->log('warning', 'API pull_modified_translations : the App does not support incremental sync yet.');
                    return -1;
                }
                if ($next_cursor === null) {
                    $next_cursor = (string) $body['now'];
                }

                foreach ((array) ($body['translations'] ?? array()) as $row) {
                    $deepl = strtoupper((string) ($row['target_lang'] ?? ''));
                    if (empty($row['hash']) || !isset($lang_map[$deepl]) || (string) ($row['translation'] ?? '') === '') {
                        continue;
                    }

                    // Update existing rows only, and only when something changed.
                    // phpcs:ignore
                    $affected = $wpdb->query($wpdb->prepare(
                        "UPDATE {$table} SET translated = %s, validated = %d
                         WHERE hash = %s AND lang = %s
                           AND (translated IS NULL OR translated != %s OR validated != %d)",
                        $row['translation'], !empty($row['validated']) ? 1 : 0,
                        $row['hash'], $lang_map[$deepl],
                        $row['translation'], !empty($row['validated']) ? 1 : 0
                    ));
                    if ($affected) {
                        $updated_hashes[] = $row['hash'];
                    }
                }

                if (empty($body['has_more'])) {
                    break;
                }
                $page++;
            }

            update_option('tricot_sync_cursor', $next_cursor, false);

            if ($updated_hashes) {
                $this->tricot->debug->log('info', sprintf('API pull_modified_translations : %d translation(s) updated from the App.', count($updated_hashes)));
                do_action('tricot_translations_received', $updated_hashes);
            }

            return count($updated_hashes);
        }

        /**
         * Upserts a batch of translations coming from /sync_translations back
         * into the local translations table.
         *
         * Depuis 3.12.3, `handle_trial_purge()` ne supprime plus les lignes
         * mais les vide (translated/suggested/validated = NULL/0). La
         * restauration doit donc privilégier un **UPDATE** sur la ligne
         * existante (identifiée par hash+lang) et n'INSERT que si vraiment
         * aucune ligne ne matche — sinon on créerait des doublons.
         *
         * @since 3.7.0
         */
        private function insert_restored_translations(array $rows)
        {
            global $wpdb;
            $table = $this->tricot->db->table_translations;

            foreach ($rows as $row) {
                if (empty($row['hash']) || empty($row['target_lang'])) continue;

                $hash = $row['hash'];
                $lang = strtolower($row['target_lang']);

                // phpcs:ignore
                $existing_id = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$table} WHERE hash = %s AND lang = %s LIMIT 1",
                    $hash,
                    $lang
                ));

                if ($existing_id > 0) {
                    // phpcs:ignore
                    $wpdb->update(
                        $table,
                        array(
                            'original'      => $row['text'] ?? '',
                            'translated'    => $row['translation'] ?? '',
                            'type'          => $row['type'] ?? 'content',
                            'validated'     => !empty($row['validated']) ? 1 : 0,
                            'trial_flagged' => 0,
                        ),
                        array('id' => $existing_id),
                        array('%s', '%s', '%s', '%d', '%d'),
                        array('%d')
                    );
                } else {
                    $data = array(
                        'hash'          => $hash,
                        'lang'          => $lang,
                        'original'      => $row['text'] ?? '',
                        'translated'    => $row['translation'] ?? '',
                        'type'          => $row['type'] ?? 'content',
                        'validated'     => !empty($row['validated']) ? 1 : 0,
                        'trial_flagged' => 0,
                    );
                    // phpcs:ignore
                    $wpdb->insert($table, $data, array('%s', '%s', '%s', '%s', '%s', '%d', '%d'));
                }
            }
        }

        function setup_free($email, $firstname, $lastname, $company, $plan = '')
        {
            if ($email && $firstname && $lastname && $company) {

                $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
                $request_args = array(
                    'email' => $email,
                    'firstname' => $firstname,
                    'lastname' => $lastname,
                    'company' => $company,
                    'domain' => $domain,
                    'version' => TRICOT_VERSION
                );

                // Achat direct pro/premium : demande à l'app de préparer une
                // session Stripe Checkout en plus de la création du compte.
                // En cas d'annulation Stripe, on ramène l'utilisateur à
                // l'étape 1 du wizard (sélection du plan) plutôt qu'à la
                // page de licence — il reste dans le flux d'onboarding.
                $plan = is_string($plan) ? sanitize_key($plan) : '';
                if (in_array($plan, array('pro', 'premium'), true)) {
                    $request_args['plan']       = $plan;
                    $request_args['return_url'] = admin_url('admin.php?page=tricot-wizard&step=2&tricot_purchase=success');
                    $request_args['cancel_url'] = admin_url('admin.php?page=tricot-wizard&step=1&tricot_purchase=cancelled');
                }

                $json = json_encode($request_args);

                $res = wp_remote_get(esc_url_raw($this->api_url . "free"), array(
                    'method' => 'POST',
                    'body' => $json,
                    'headers' => array(
                        'Content-Type' => 'application/json',
                        'User-Agent' => $this->useragent,
                    ),
                    'timeout' => 60,
                ));


                $reponse = $this->parse_response($res, 'setup_free');
                if ($reponse !== null) {
                    $this->tricot->debug->log_debug("SETUP FREE RESULT API", $reponse, "api");
                    if ((int) wp_remote_retrieve_response_code($res) === 200) {

                        if (isset($reponse["valid"]) && $reponse["valid"] === true) {
                            if ($reponse["api_key"] && $reponse["license_key"]) {
                                $this->tricot->license->update_plan(sanitize_text_field($reponse["plan"]));
                                $this->tricot->license->update_credits((int)$reponse["credits"]);
                                $this->tricot->license->update_status("valid");
                                update_option("tricot_license_key", $reponse["license_key"]);
                                update_option("tricot_api_key", $reponse["api_key"]);
                            }

                            $result = array("valide" => true);
                            // Si l'app a renvoyé une URL Stripe Checkout, on
                            // la propage vers l'appelant (wizard save()) qui
                            // fera la redirection.
                            if (!empty($reponse["checkout_url"])) {
                                $result["checkout_url"] = $reponse["checkout_url"];
                            }
                            return $result;
                        } else {
                            if (isset($reponse["message"]) && $reponse["message"]) {
                                return ["valide" => false, "message" => $reponse["message"]];
                            }
                        }
                    } else {
                        if (isset($reponse["code"]) && $reponse["code"]) {
                            $this->tricot->license->update_status($reponse["code"]);
                            return ["valide" => false, "message" => $reponse["message"]];
                        }
                    }
                }
            }
            return ["valide" => false, "message" => "Une erreur s'est produite lors de l'envoi de l'API"];
        }

        function send_validation_request($order)
        {
            if (empty($order) || !is_array($order)) {
                return array('success' => false, 'message' => __('Missing validation request payload.', 'tricot'));
            }

            $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
            $request_args = array(
                'license' => $this->tricot->license->get_license(),
                'domain' => $domain,
                'version' => TRICOT_VERSION,
                'order' => array(
                    'order_id' => isset($order['order_context']['order_id']) ? $order['order_context']['order_id'] : '',
                    'row_count' => isset($order['row_count']) ? $order['row_count'] : 0,
                    'word_count' => isset($order['word_count']) ? $order['word_count'] : 0,
                    'plan' => isset($order['plan']) ? $order['plan'] : '',
                    'rate' => isset($order['rate']) ? $order['rate'] : 0,
                    'subtotal' => isset($order['subtotal']) ? $order['subtotal'] : 0,
                    'rows' => isset($order['rows']) ? $order['rows'] : array(),
                    'request_args' => isset($order['request_args']) ? $order['request_args'] : array(),
                    'contact' => isset($order['contact']) ? $order['contact'] : array(),
                    'customer_context' => isset($order['customer_context']) ? $order['customer_context'] : array(),
                    'site_context' => isset($order['site_context']) ? $order['site_context'] : array(),
                    'order_context' => isset($order['order_context']) ? $order['order_context'] : array(),
                    'import_access' => isset($order['import_access']) ? $order['import_access'] : array(),
                ),
            );

            $json = wp_json_encode($request_args);

            $res = wp_remote_get(esc_url_raw($this->api_url . 'validation-request'), array(
                'method' => 'POST',
                'body' => $json,
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'User-Agent' => $this->useragent,
                    'Authorization' => $this->tricot->license->get_api_key(),
                ),
                'timeout' => 60,
            ));

            if (is_wp_error($res)) {
                $this->tricot->debug->log('error', 'API validation_request : HTTP transport error — ' . $res->get_error_message());
                return array(
                    'success' => false,
                    'message' => $res->get_error_message(),
                );
            }

            $response_body = $this->parse_response($res, 'validation_request');
            if (!is_array($response_body)) {
                $response_body = array();
            }
            $status_code = isset($res['response']['code']) ? intval($res['response']['code']) : 0;

            if ($status_code >= 200 && $status_code < 300) {
                return array(
                    'success' => true,
                    'message' => isset($response_body['message']) ? $response_body['message'] : __('Validation request sent.', 'tricot'),
                    'data' => $response_body,
                );
            }

            return array(
                'success' => false,
                'message' => isset($response_body['message']) ? $response_body['message'] : __('Unable to send the validation request to the Tricot API.', 'tricot'),
                'data' => $response_body,
            );
        }
        
        function switch_domain($keep)
        {
            
            $domain = wp_parse_url(get_home_url(), PHP_URL_HOST);
            $request_args = array(
                'license' => $this->tricot->license->get_license(),
                'domain' => $domain,
                'keep' => $keep
            );
            
            $json = json_encode($request_args);
            
          //  $this->tricot->debug->log_debug("SWITCH SEND API", $request_args, "api");
            $res = wp_remote_get(esc_url_raw($this->api_url . "switch"), array(
                'method' => 'POST',
                'body' => $json,
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'User-Agent' => $this->useragent,
                    'Authorization' => $this->tricot->license->get_api_key(),
                ),
                'timeout' => 60,
            ));
            
            $reponse = $this->parse_response($res, 'switch_domain');
            if ($reponse !== null) {
                $this->tricot->debug->log_debug("SWITCH RESULT API", $reponse, "api");
                if ((int) wp_remote_retrieve_response_code($res) === 200) {
                    
                    if (isset($reponse["valid"]) && $reponse["valid"] === true) {
                        
                        $this->tricot->license->update_plan(sanitize_text_field($reponse["plan"]));
                        $this->tricot->license->update_credits((int)$reponse["credits"]);
                        $this->tricot->license->update_status("valid");
                        update_option("tricot_registered_domain", $domain);
                        
                        
                        return ["valide" => true];
                    } else {
                        if (isset($reponse["message"]) && $reponse["message"]) {
                            return ["valide" => false, "message" => $reponse["message"]];
                        }
                    }
                }
            }
            
            return ["valide" => false, "message" => "Une erreur s'est produite lors de l'envoi de l'API"];
        }
    }
    
}
