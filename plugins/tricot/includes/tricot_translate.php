<?php

if (!defined('ABSPATH'))
    exit;

class Tricot_Translate
{
    /** @var Tricot father class */
    private $tricot;
    
    public $translations = array();
    public $media_url_translations = array();
    public $media_ids_translations = array();
    public $new_translations = array();
    
    public $textdomain_no_translations = array();
    
    /**
     * Constructor.
     */
    function __construct(&$tricot)
    {
        $this->tricot = &$tricot;

        add_filter('document_title_parts', array($this, 'translate_document_title_parts'), 10, 1);
        add_filter('gettext', array($this, 'tricot_gettext'), 20, 3);
        add_filter('wp_get_attachment_image_attributes', array($this, 'translate_attachment_image_attributes'), 20, 3);
        add_filter('wp_get_attachment_caption', array($this, 'translate_attachment_caption'), 20, 2);
        add_filter('the_content', array($this, 'translate_attachment_description'), 20, 1);

        // End-of-request safety net : envoie les strings détectées par des
        // intégrations tierces (Gravity Forms, WPForms, Yoast, SEOPress,
        // RankMath, meta:title via SEO plugins, etc.) qui court-circuitent
        // le flow DOM/`check_translations()`. Sans ce hook, les strings
        // détectées par un visiteur anonyme restent en base avec
        // `translated = NULL` jusqu'au prochain passage admin/crawler —
        // provoquant l'effet "la chaîne est dans la liste mais le toggle
        // est off et la traduction est vide".
        add_action('shutdown', array($this, 'flush_pending_translations'), 999);

        // Rattrapage horaire des chaînes détectées mais jamais traduites
        // (timeout, disjoncteur, crédits épuisés, lot non envoyé sur un
        // rendu front). Sans lui, une chaîne restée à NULL n'était reprise
        // que si la page était de nouveau rendue.
        add_action(self::CRON_RETRY, array($this, 'cron_retry_untranslated'));
        add_action('init', array($this, 'ensure_retry_cron_scheduled'));
    }

    /** @var string Hourly retry cron hook. @since 3.13.0 */
    const CRON_RETRY = 'tricot_retry_untranslated';

    /**
     * Schedules the hourly retry of untranslated strings. Idempotent.
     *
     * @since 3.13.0
     * @return void
     */
    function ensure_retry_cron_scheduled()
    {
        if (!wp_next_scheduled(self::CRON_RETRY)) {
            wp_schedule_event(time() + 10 * MINUTE_IN_SECONDS, 'hourly', self::CRON_RETRY);
        }
    }

    /**
     * Returns the IDs of rows never translated, grouped by source (page).
     *
     * Only languages with automatic translation enabled are considered —
     * the App would skip the others anyway.
     *
     * @since 3.13.0
     * @param int $limit Max rows.
     * @param int|null $source_id Restrict to one source.
     * @return array<int, int[]> source_id (0 = unknown) => translation IDs.
     */
    function get_untranslated_ids_by_source($limit = 200, $source_id = null)
    {
        global $wpdb;

        $auto_langs = array();
        foreach ((array) $this->tricot->langues_actives() as $code => $langue) {
            if ($code !== $this->tricot->default_language && !empty($langue['auto'])) {
                $auto_langs[] = $code;
            }
        }
        if (empty($auto_langs)) {
            return array();
        }

        $table = $this->tricot->db->table_translations;
        $locations = $this->tricot->db->table_locations;
        $in_langs = implode(',', array_fill(0, count($auto_langs), '%s'));
        $args = $auto_langs;

        $where_source = '';
        if ($source_id) {
            $where_source = ' AND l.source_id = %d';
            $args[] = (int) $source_id;
        }
        $args[] = (int) $limit;

        // phpcs:ignore
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT t.id, COALESCE(MAX(l.source_id), 0) AS source_id
             FROM {$table} t
             " . ($source_id ? 'INNER' : 'LEFT') . " JOIN {$locations} l ON l.translation_id = t.id
             WHERE (t.translated IS NULL OR t.translated = '')
               AND t.type NOT IN ('link', 'media')
               AND t.lang IN ({$in_langs}){$where_source}
             GROUP BY t.id
             ORDER BY t.id DESC
             LIMIT %d",
            $args
        ), ARRAY_A);

        $grouped = array();
        foreach ((array) $rows as $row) {
            $grouped[(int) $row['source_id']][] = (int) $row['id'];
        }

        return $grouped;
    }

    /**
     * Hourly cron : re-sends untranslated rows to the App, page by page.
     *
     * @since 3.13.0
     * @return void
     */
    function cron_retry_untranslated()
    {
        if (empty($this->tricot->license) || !$this->tricot->license->can('auto') || empty($this->tricot->api)) {
            return;
        }
        if (get_transient('tricot_api_send_down')) {
            return;
        }

        // Ramène d'abord les traductions modifiées dans l'App (portail,
        // admin) : les visites ne renvoient plus les chaînes traduites.
        $this->tricot->api->pull_modified_translations();

        /**
         * Max number of untranslated strings re-sent per cron run.
         *
         * @since 3.13.0
         * @param int $limit Limit.
         */
        $limit = (int) apply_filters('tricot_retry_untranslated_limit', 200);
        $grouped = $this->get_untranslated_ids_by_source($limit);
        if (empty($grouped)) {
            return;
        }

        $this->tricot->debug->log('info', sprintf('Retry untranslated : %d string(s) on %d page(s).',
            array_sum(array_map('count', $grouped)), count($grouped)));

        foreach ($grouped as $source_id => $ids) {
            $this->tricot->api->send_translations($ids, true, null, array(), $source_id ?: null);

            if (get_transient('tricot_api_send_down')) {
                break;
            }
        }
    }

    /**
     * Flush pending new translations to the Tricot App for auto-translation.
     *
     * Called on `shutdown` so every detection path (DOM parsing, Gravity
     * Forms / WPForms / Fluent Forms / Formidable filters, Yoast / SEOPress
     * / RankMath SEO filters, ACF, Divi/Elementor, etc.) converges to a
     * single flush point. Idempotent: if `check_translations()` already
     * sent and cleared the queue, this is a no-op.
     *
     * @return void
     */
    function flush_pending_translations()
    {
        if (empty($this->new_translations)) {
            return;
        }

        // Guards: license must allow automatic translation, and the API
        // object must actually be wired up on this request (some very
        // early failures can shut the plugin down before api is set).
        if (empty($this->tricot->license) || !$this->tricot->license->can('auto')) {
            return;
        }
        if (empty($this->tricot->api)) {
            return;
        }

        $pending = $this->new_translations;
        $this->new_translations = array();

        // Fire and forget. The App's response mutates the local DB rows
        // (translated column) directly via the usual request pipeline.
        $this->tricot->api->send_translations($pending, true, null, array());
    }
    
    function tricot_gettext($translated_text, $text, $domain)
    {
        if (!$this->tricot->can_translate()) {
            return $translated_text;
        }

        // On ne « réserve » la chaîne (pour empêcher le scanner DOM de la
        // retraduire ensuite) QUE si l'i18n natif de WordPress l'a réellement
        // traduite via un .mo pour la langue courante — c.-à-d. quand la
        // sortie diffère du msgid source.
        //
        // Si le thème/plugin n'a pas de .mo pour la langue cible,
        // `$translated_text === $text` : la chaîne source ressort telle
        // quelle et DOIT rester détectable par le scanner DOM. Sinon les
        // libellés de gabarit codés proprement en i18n
        // (`esc_html_e('Le projet', 'mon-theme')`, etc.) ne sont jamais
        // découverts ni traduits sur un thème dépourvu de traductions .mo
        // pour la langue cible — alors même que tout le contenu ACF/DOM
        // voisin, lui, se traduit correctement.
        if (trim($translated_text) !== trim($text)) {
            $this->textdomain_no_translations[trim($translated_text)] = true;
        }

        return $translated_text;
    }
    
    function translate_document_title_parts($title)
    {
        if ($this->tricot->current_language != $this->tricot->default_language) {
            if ($title) {
                foreach ($title as $key => &$value) {
                    $tranlated = $this->string_translate($value, "meta:title", true, $this->tricot->urls->source_id);
                    $value = $tranlated["translated"];
                }
            }
        }
        
        return $title;
    }
    
    /**
     * Liste des types de traduction connus par le plugin.
     *
     * Source de vérité unique — utilisée par la règle de priorité dans
     * `string_translate()` (intégration > DOM) et par le log d'alerte dans
     * `Tricot_API::send_translations()` (détection de typos / nouveaux types
     * non documentés qui partiraient à DeepL sans vetting).
     *
     * @since 3.6.6
     * @return array{dom:string[], url:string[], integration:string[], media:string[]}
     */
    public static function known_types(): array
    {
        return array(
            // Capturés par le scanner DOM générique (`tricot_dom.php`).
            'dom' => array('content', 'content-html', 'innerHTML', 'nodeValue', 'attr', 'image', 'video', 'iframe', 'link', 'meta:image', 'media-attr'),
            // Capturés par le pipeline URL / permalinks (`tricot_url.php`).
            'url' => array('title', 'excerpt', 'attachment'),
            // Capturés par les intégrations tierces dédiées (`tricot/includes/tierce/*.php`).
            'integration' => array('gravityforms', 'wpforms', 'formidable', 'fluentforms', 'woocommerce', 'meta:title', 'meta:description'),
            // Capturés par le pipeline media (attachments).
            'media' => array('media', 'media:title', 'media:alt', 'media:caption', 'media:description'),
        );
    }

    /**
     * True si `$type` appartient à une intégration tierce dédiée (plutôt
     * qu'au scanner DOM générique). Utilisé par la règle de priorité :
     * une capture d'intégration remplace une capture DOM sur le même hash.
     *
     * @since 3.6.6
     */
    public static function is_integration_type($type): bool
    {
        $types = self::known_types();
        return in_array((string) $type, $types['integration'], true);
    }

    /**
     * True si `$type` est reconnu (n'importe quelle catégorie).
     * `Tricot_API::send_translations()` log une alerte quand un row a un
     * type inconnu — détecte typos et régressions silencieuses.
     *
     * @since 3.6.6
     */
    public static function is_known_type($type): bool
    {
        $types = self::known_types();
        foreach ($types as $group) {
            if (in_array((string) $type, $group, true)) {
                return true;
            }
        }
        return false;
    }

    function can_translate_seo($type = null)
    {
        if (!$type) return true;
        if (!in_array($type, ["meta:title", "meta:description"])) return true;

        $automatic_options = $this->tricot->automatic_options();
        if (isset($automatic_options["seo"]) && $automatic_options["seo"]) {
            return true;
        }

        // Legacy crawler compatibility: the old crawler could set a per-run
        // flag to enable SEO capture regardless of the global setting.
        if (isset($_SERVER['HTTP_USER_AGENT']) && $_SERVER['HTTP_USER_AGENT'] == "Mozilla/5.0 (compatible; TricotCrawler/1.0;)") {
            return (bool) get_option('tricot_crawler_seo', false);
        }

        return false;
    }

    function can_translate_media_meta()
    {
        $languages = $this->tricot->langues_actives();

        if (empty($languages) || !is_array($languages)) {
            return false;
        }

        return count($languages) > 1;
    }

    function can_auto_translate_media_meta()
    {
        if (!$this->tricot->license->can("auto")) {
            return false;
        }

        $automatic_options = $this->tricot->automatic_options();
        return !empty($automatic_options["media_meta"]);
    }
    
    function can_translate_source($source_id = null)
    {
        $source_element = $this->tricot->urls->element;

        if ($source_id != null) {
            global $wpdb;
            // phpcs:ignore
            $source = $wpdb->get_row($wpdb->prepare("SELECT element, type FROM {$this->tricot->db->table_sources} WHERE source_id = %d", [$source_id]));
            if (!$source) {
                return false;
            }
            $source_element = $source->element;
            $type = $source->type;
        } elseif ($this->tricot->urls->type) {
            $type = $this->tricot->urls->type;
        } else {
            return false;
        }

        if ($source_element === 'post' && $this->tricot->is_source_post_type_excluded($type)) {
            return false;
        }
        
        $auto = $this->tricot->license->can("auto");
        if (!$auto) {
            return false;
        }
        
        $automatic_options = $this->tricot->automatic_options();
        
        return (isset($automatic_options["post_type"][$type]) && $automatic_options["post_type"][$type]);
    }
    
    /**
     * Upsert a (translation, source) location row. When $position is provided
     * — the string's document order on the page, captured during the DOM scan
     * — it is stored so exports can be ordered by display order. A null
     * position never overwrites a position captured by an earlier scan.
     *
     * Replaces the previous $wpdb->replace(): REPLACE INTO would reset the
     * position column to NULL every time a non-DOM caller (title, excerpt,
     * integrations) re-touched the same string.
     *
     * @since 3.9.0
     */
    private function record_location($translation_id, $source_id, $position = null)
    {
        global $wpdb;
        $table = $this->tricot->db->table_locations;

        if ($position === null) {
            // phpcs:ignore
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$table} (translation_id, source_id) VALUES (%d, %d)
                 ON DUPLICATE KEY UPDATE timestamp = CURRENT_TIMESTAMP",
                $translation_id,
                $source_id
            ));
            return;
        }

        // phpcs:ignore
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (translation_id, source_id, position) VALUES (%d, %d, %d)
             ON DUPLICATE KEY UPDATE position = VALUES(position), timestamp = CURRENT_TIMESTAMP",
            $translation_id,
            $source_id,
            (int) $position
        ));
    }

    /**
     * True si la chaîne est du balisage de shortcode page-builder brut
     * (WPBakery/VC `[vc_*]`, Salient `[nectar_*]`, Divi `[et_pb_*]`, Fusion
     * `[fusion_*]`, etc.) plutôt que du texte lisible à traduire.
     *
     * Détection volontairement conservatrice — un faux négatif ne coûte
     * qu'une chaîne de bruit, un faux positif empêcherait de traduire du vrai
     * contenu, donc on ne cible que des signatures non ambiguës :
     *   - commence par un shortcode fermant `[/…]` ;
     *   - commence par un shortcode ouvrant dont l'identifiant contient un
     *     underscore (convention des builders : vc_, nectar_, et_pb_…) ;
     *   - commence par `[tag attr=…` (shortcode ouvrant avec attributs) ;
     *   - contient un attribut encodé façon WPBakery (`attr= »valeur »`), qui
     *     n'apparaît jamais en prose normale.
     *
     * Une phrase qui contient incidemment `[Note]` ou `[1]` n'est PAS visée.
     *
     * @since 3.13.1
     */
    private function is_shortcode_markup($string)
    {
        if (strpos($string, '[') === false && strpos($string, '»') === false && strpos($string, '«') === false) {
            return false;
        }

        $s = ltrim($string);

        if (strncmp($s, '[/', 2) === 0) {
            return true;
        }
        if (preg_match('/^\[[a-z][a-z0-9]*_[a-z0-9_]*(?:\s|\])/i', $s)) {
            return true;
        }
        if (preg_match('/^\[[a-z][a-z0-9_]*\s+[a-z0-9_]+\s*=/i', $s)) {
            return true;
        }
        // Attribut page-builder avec guillemets encodés (« »/« « ») : signature
        // sans ambiguïté, même en milieu de chaîne.
        if (preg_match('/[a-z0-9_]+\s*=\s*[»«][^»«]*[»«]/iu', $string)) {
            return true;
        }

        return false;
    }

    function string_translate($string, $type = "content", $cache = true, $source_id = null, $position = null)
    {
        if (empty(trim($string))) {
            return ["hash" => "", "translated" => $string];
        }
        
        if (isset($this->textdomain_no_translations[$string])) {
            return ["hash" => "", "translated" => $string];
        }

        // Ne jamais capturer ni traduire du balisage de shortcode brut
        // (WPBakery / Visual Composer / Salient, Divi, Fusion…). Quand du
        // post_content non traité par do_shortcode() arrive dans le flux —
        // champ ACF contenant du contenu page-builder, fragment AJAX brut,
        // contenu mal fermé — des bribes comme
        // « [/vc_column_text][nectar_cta btn_style= »basic »…] » partaient à
        // DeepL : bruit coûteux, chaînes « orphelines » qui s'accumulent, et
        // traduction qui corromprait le shortcode si elle était ré-appliquée.
        if ($this->is_shortcode_markup($string)) {
            return ["hash" => "", "translated" => $string];
        }

        global $wpdb;
        $translated = $string;
        
        $hash = $this->hash($string);

        if ($cache) {
            if (isset($this->translations[$hash])) {
                if ($this->translations[$hash]["translated"]) {
                    $translated = stripcslashes($this->translations[$hash]["translated"]);
                } else {
                    $translated = $this->resolve_glossary_fallback($string);
                }
                $translated = apply_filters("tricot_translate_string", $translated, $hash, $this);
                return ["hash" => $hash, "translated" => $translated];
            }
        }

        // phpcs:ignore
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_translations} WHERE hash = %s AND lang = %s", [$hash, $this->tricot->current_language]), ARRAY_A);
        
        $arg = array("hash" => $hash, "lang" => $this->tricot->current_language, "original" => $string, "type" => $type);
        if ($row !== null) {
            if ($row["translated"] !== null) {
                $translated = stripcslashes($row["translated"]);
            } else {
                $translated = $this->resolve_glossary_fallback($string);
            }
        } else {
            
            if ($this->can_translate_seo($type)) {
                // phpcs:ignore
                $result = $wpdb->insert($this->tricot->db->table_translations, $arg, array("%s", "%s", "%s", "%s", "%s"));
                if ($result === false) {
                    return ["hash" => $hash, "translated" => $string];
                }
                $id = $wpdb->insert_id;

                // Fuzzy match: detect similar validated translations (premium only)
                if ($id && mb_strlen($string) >= 20 && $this->tricot->license->can('translation_memory')) {
                    $this->detect_fuzzy_match($id, $string, $this->tricot->current_language);
                }

                // phpcs:ignore
                $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_translations} WHERE id = %d ", [$id]), ARRAY_A);
            }
        }
        
        if ($row !== null) {

            if ($this->can_translate_seo($type)) {
                if ($type != $row["type"]) {
                    // Règles de priorité sur le `type` quand deux chemins
                    // de capture tombent sur le même hash :
                    //
                    //   1. `title` et `excerpt` ont toujours priorité
                    //      (l'URL pipeline est plus spécifique que le DOM).
                    //
                    //   2. Les types d'intégration tierce (`gravityforms`,
                    //      `wpforms`, etc.) gagnent contre les types DOM
                    //      génériques (`content`, `innerHTML`, `content-html`).
                    //      Raison : l'intégration a un contexte plus précis
                    //      que le scanner DOM (c'est un label de champ, pas
                    //      un bloc de contenu quelconque). Filtrer et éditer
                    //      par `type` dans la validation table devient alors
                    //      pertinent — sans cette règle, la valeur oscillait
                    //      entre `content` et `gravityforms` selon l'ordre
                    //      des hooks d'une requête à l'autre.
                    //
                    //   3. Toute autre transition : on ne touche pas (la
                    //      première capture gagne, évite le ping-pong).
                    $should_update = false;
                    if (in_array($type, array("title", "excerpt"))) {
                        $should_update = true;
                    } elseif (self::is_integration_type($type) && !self::is_integration_type($row["type"])) {
                        $should_update = true;
                    }

                    if ($should_update) {
                        // phpcs:ignore
                        $wpdb->update($this->tricot->db->table_translations, array("type" => $type), array("id" => $row["id"]), array("%s"), array("%d"));

                        if ($row["translated"] !== null && $row["translated"] && $type == "title") {
                            $this->update_slug_translation($row["translated"], $source_id);
                        }
                    }
                }
            }
            
            $this->translations[$hash] = $row;
            // Ne mettre en file d'envoi API QUE les chaînes qui ont réellement
            // besoin d'une traduction (`translated IS NULL`). Avant, chaque
            // ligne rencontrée était ré-enfilée à chaque rendu de page — donc
            // même sans aucun changement, une page vue renvoyait tout son
            // contenu déjà traduit à l'API (« ça traduit en continu »). Une
            // source modifiée prend un nouveau hash = nouvelle ligne NULL, donc
            // elle est bien reprise ; les flux de re-traduction (glossaire,
            // re-soumission manuelle) remettent `translated` à NULL avant de
            // ré-enfiler. Rien à retraduire ne part donc plus inutilement.
            if (!in_array($type, array("media", "link"))) {
                if ($row["translated"] === null && !in_array($row["id"], $this->new_translations)) {
                    $this->new_translations[] = $row["id"];
                }
            }
            
            $location_source_id = $this->tricot->urls->source_id
                ? (int) $this->tricot->urls->source_id
                : (int) $source_id;
            if ($location_source_id) {
                $this->record_location((int) $row["id"], $location_source_id, $position);
            }
            
        }
        
        $translated = apply_filters("tricot_translate_string", $translated, $hash, $this);
        
        return ["hash" => $hash, "translated" => $translated];
    }

    private function resolve_glossary_fallback($string)
    {
        if (!isset($this->tricot->glossary)) {
            return $string;
        }

        $glossary_translation = $this->tricot->glossary->get_exact_match(
            $string,
            $this->tricot->current_language,
            $this->tricot->default_language
        );

        return $glossary_translation !== '' ? $glossary_translation : $string;
    }
    
    
    function update_translations($translations)
    {
        global $wpdb;
        foreach ($translations as $hash => $translation) {
            $target_lang = isset($translation["target_lang"]) ? strtolower($translation["target_lang"]) : '';
            $original = '';

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $original = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT original FROM {$this->tricot->db->table_translations} WHERE hash = %s AND lang = %s LIMIT 1",
                array($hash, $target_lang)
            ));

            $translated_value = isset($translation["translation"]) ? (string) $translation["translation"] : '';
            if ($original !== '' && $target_lang !== '') {
                $translated_value = $this->tricot->glossary->restore_masked_terms($hash, $translated_value, $target_lang);
                $translated_value = $this->tricot->glossary->apply_to_translation(
                    $original,
                    $translated_value,
                    $target_lang,
                    $this->tricot->default_language
                );
                $translation["translation"] = $translated_value;
            }

            $this->tricot->glossary->clear_masked_terms($hash, $target_lang);

            // Preview mode (trial): the app tags translations it generated during the
            // trial with `trial_generated = true`. Mirror that into `trial_flagged` so
            // Tricot can purge (expiration) or unflag (payment) this row later.
            $update_data   = array("translated" => $translation["translation"], "validated" => $translation["validated"]);
            $update_format = array("%s", "%d");
            if (!empty($translation["trial_generated"])) {
                $update_data["trial_flagged"] = 1;
                $update_format[] = "%d";
            }

            // phpcs:ignore
            $wpdb->update(
                $this->tricot->db->table_translations,
                $update_data,
                array("hash" => $hash, "lang" => $target_lang),
                $update_format,
                array("%s", "%s")
            );
            
            
            //Traduire automatiquement le slug
            if (isset($this->translations[$hash]) && empty($this->translations[$hash]["translated"]) && $translation["translation"] && $this->translations[$hash]["type"] == "title") {
                $translation_id = $this->translations[$hash]["id"];
                $original = $this->translations[$hash]["original"];

                // Trouver les sources dont le post_title correspond à ce titre,
                // pour éviter d'assigner le slug à une page qui contient juste ce texte dans son corps.
                // phpcs:ignore
                $source_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT DISTINCT s.source_id FROM {$this->tricot->db->table_sources} s
                     INNER JOIN {$this->tricot->db->table_locations} l ON s.source_id = l.source_id
                     INNER JOIN {$wpdb->prefix}posts p ON s.item_id = p.ID
                     WHERE l.translation_id = %d AND p.post_title = %s",
                    [$translation_id, $original]
                ));

                if (!empty($source_rows)) {
                    foreach ($source_rows as $source_row) {
                        $this->update_slug_translation($translation["translation"], $source_row->source_id);
                    }
                } else {
                    $this->update_slug_translation($translation["translation"], $this->tricot->urls->source_id);
                }
            }
        }
    }
    
    function update_slug_translation($translation, $source_id)
    {
        global $wpdb;
        if (!$source_id) {
            $source_id = $this->tricot->urls->source_id;
        }
        
        $source = $this->tricot->urls->get_source_slug($source_id);
        if ($source && empty($source["slug"])) {
            $slug = sanitize_title($translation);
            if (empty($slug)) {
                $slug = null;
            }
            // phpcs:ignore
            $success = $wpdb->update($this->tricot->db->table_sources, array("slug" => $slug), array("source_id" => $source_id), array("%s"), array("%d"));
        }
    }
    
    function hash($string)
    {
        return hash("sha256", $string);
    }

    /**
     * Detect fuzzy matches against human-validated translations.
     *
     * Searches all validated=1 translations in the same language for similar
     * original strings. Orphaned translations (no source) are included since
     * validated translations often lose their source when the original text changes.
     */
    function detect_fuzzy_match($new_id, $original, $lang)
    {
        global $wpdb;
        $table = $this->tricot->db->table_translations;

        // Search all human-validated translations in the same language
        // phpcs:ignore
        $candidates = $wpdb->get_results($wpdb->prepare(
            "SELECT id, original, translated FROM {$table}
             WHERE lang = %s AND validated = 1 AND id != %d
             ORDER BY timestamp DESC LIMIT 500",
            array($lang, $new_id)
        ), ARRAY_A);

        if (empty($candidates)) {
            return;
        }

        $best_id = null;
        $best_score = 0;
        $threshold = (int) get_option('tricot_tm_threshold', 75);

        foreach ($candidates as $candidate) {
            similar_text($original, $candidate['original'], $percent);
            $score = (int) round($percent);
            if ($score >= $threshold && $score > $best_score) {
                $best_score = $score;
                $best_id = (int) $candidate['id'];
            }
        }

        if ($best_id) {
            // phpcs:ignore
            $wpdb->update(
                $table,
                array('fuzzy_match_id' => $best_id, 'fuzzy_match_score' => $best_score),
                array('id' => $new_id),
                array('%d', '%d'),
                array('%d')
            );
        }
    }

    function media_meta_hash($attachment_id, $field, $string = '')
    {
        return hash("sha256", implode('|', array('media-meta', (int)$attachment_id, $field)));
    }

    function media_meta_type($field)
    {
        return 'media:' . sanitize_key($field);
    }

    function ensure_media_source($attachment_id, $lang = null)
    {
        if (!$lang) {
            $lang = $this->tricot->current_language;
        }

        return $this->tricot->urls->get_source_id((int)$attachment_id, 'attachment', 'attachment', $lang);
    }

    function get_media_meta_row($attachment_id, $field, $lang = null, $original = null)
    {
        global $wpdb;

        if (!$lang) {
            $lang = $this->tricot->current_language;
        }

        if ($original === null) {
            $original = $this->get_media_meta_original($attachment_id, $field);
        }

        $hash = $this->media_meta_hash($attachment_id, $field);
        $type = $this->media_meta_type($field);

        // phpcs:ignore
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_translations} WHERE hash = %s AND lang = %s AND type = %s", [$hash, $lang, $type]), ARRAY_A);
    }

    function get_media_meta_original($attachment_id, $field)
    {
        $attachment_id = (int)$attachment_id;
        switch ($field) {
            case 'title':
                return get_the_title($attachment_id);
            case 'alt':
                return get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
            case 'caption':
                $attachment = get_post($attachment_id);
                return $attachment ? $attachment->post_excerpt : '';
            case 'description':
                $attachment = get_post($attachment_id);
                return $attachment ? $attachment->post_content : '';
        }

        return '';
    }

    function save_media_meta_translation($attachment_id, $field, $lang, $original, $translated = '')
    {
        global $wpdb;

        $attachment_id = (int)$attachment_id;
        $type = $this->media_meta_type($field);
        $hash = $this->media_meta_hash($attachment_id, $field);
        $source_id = $this->ensure_media_source($attachment_id, $lang);
        $row = $this->get_media_meta_row($attachment_id, $field, $lang, $original);

        if ($row) {
            // phpcs:ignore
            $wpdb->update(
                $this->tricot->db->table_translations,
                array(
                    'original' => $original,
                    'translated' => $translated,
                    'validated' => 0,
                ),
                array('id' => $row['id']),
                array('%s', '%s', '%d'),
                array('%d')
            );
            $translation_id = (int)$row['id'];
        } else {
            // phpcs:ignore
            $wpdb->insert(
                $this->tricot->db->table_translations,
                array(
                    'hash' => $hash,
                    'lang' => $lang,
                    'original' => $original,
                    'translated' => $translated,
                    'type' => $type,
                    'validated' => 0,
                ),
                array('%s', '%s', '%s', '%s', '%s', '%d')
            );
            $translation_id = (int)$wpdb->insert_id;
        }

        if ($translation_id && $source_id) {
            // phpcs:ignore
            $wpdb->replace(
                $this->tricot->db->table_locations,
                array(
                    'translation_id' => $translation_id,
                    'source_id' => $source_id,
                ),
                array('%d', '%d')
            );
        }

        return $translation_id;
    }

    function get_media_meta_translation($attachment_id, $field, $original = null, $lang = null)
    {
        if (!$lang) {
            $lang = $this->tricot->current_language;
        }

        if ($original === null) {
            $original = $this->get_media_meta_original($attachment_id, $field);
        }

        if ($original === null || $original === '') {
            return '';
        }

        $row = $this->get_media_meta_row($attachment_id, $field, $lang, $original);
        if ($row && isset($row['translated']) && $row['translated'] !== null && $row['translated'] !== '') {
            return stripcslashes($row['translated']);
        }

        return $original;
    }

    function translate_attachment_image_attributes($attr, $attachment, $size)
    {
        if (!$this->tricot->can_translate() || !$this->can_translate_media_meta()) {
            return $attr;
        }

        if ($this->tricot->current_language == $this->tricot->default_language) {
            return $attr;
        }

        $attachment_id = is_object($attachment) ? (int)$attachment->ID : (int)$attachment;
        if (!$attachment_id) {
            return $attr;
        }

        if (isset($attr['alt']) && $attr['alt'] !== '') {
            $attr['alt'] = $this->get_media_meta_translation($attachment_id, 'alt', $attr['alt']);
        }

        $title = isset($attr['title']) && $attr['title'] !== '' ? $attr['title'] : get_the_title($attachment_id);
        if ($title !== '') {
            $attr['title'] = $this->get_media_meta_translation($attachment_id, 'title', $title);
        }

        return $attr;
    }

    function translate_attachment_caption($caption, $attachment_id)
    {
        if (!$this->tricot->can_translate() || !$this->can_translate_media_meta()) {
            return $caption;
        }

        if ($this->tricot->current_language == $this->tricot->default_language || empty($caption)) {
            return $caption;
        }

        return $this->get_media_meta_translation($attachment_id, 'caption', $caption);
    }

    function translate_attachment_description($content)
    {
        if (!$this->tricot->can_translate() || !$this->can_translate_media_meta()) {
            return $content;
        }

        if (!is_attachment() || $this->tricot->current_language == $this->tricot->default_language) {
            return $content;
        }

        global $post;
        if (!$post || $post->post_type !== 'attachment' || empty($content)) {
            return $content;
        }

        return $this->get_media_meta_translation($post->ID, 'description', $content);
    }
    
    
    /**
     * Whether a URL is relative or points to this site (same host).
     *
     * @since 3.12.0
     */
    private function is_internal_or_relative_url($url)
    {
        $parse = wp_parse_url((string) $url);
        if (empty($parse['host'])) {
            return true; // relative URL
        }
        return $parse['host'] === wp_parse_url(get_home_url(), PHP_URL_HOST);
    }

    /**
     * Whether a URL path ends in a downloadable-file extension we treat as a
     * translatable file (a real file to swap per language), not navigation.
     * The list is filterable via `tricot_translatable_file_extensions`.
     *
     * @since 3.12.0
     */
    private function is_translatable_file_link($url)
    {
        $parse = wp_parse_url((string) $url);
        $path = isset($parse['path']) ? $parse['path'] : '';
        if ($path === '') {
            return false;
        }
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === '') {
            return false;
        }
        $default = array(
            'pdf',
            'doc', 'docx', 'rtf', 'odt', 'txt',
            'xls', 'xlsx', 'ods', 'csv',
            'ppt', 'pptx', 'odp',
            'zip',
        );
        /**
         * File extensions whose internal links are listed as translatable in
         * the Links & Media table.
         *
         * @since 3.12.0
         * @param array $exts Lower-case extensions without the dot.
         */
        $exts = apply_filters('tricot_translatable_file_extensions', $default);
        return in_array($ext, array_map('strtolower', (array) $exts), true);
    }

    function url_translate($url, $lang = null)
    {
        if (!$lang) {
            $lang = $this->tricot->current_language;
        }
        
        $type = "relative";
        
        global $wpdb;
        
        $hash = $this->hash($url);
        
        // phpcs:ignore
        $url_translated = $wpdb->get_var($wpdb->prepare("SELECT translated FROM {$this->tricot->db->table_translations} WHERE hash = %s AND lang = %s AND type = %s AND translated is not null ", [$hash, $lang, "link"]));
        if ($url_translated) {
            return ["translated" => apply_filters("tricot_translate_url", $url_translated, $this), "hash" => $hash, "type" => "translated"];
        }

        // Internal (or relative) links pointing to a DOWNLOADABLE FILE (.pdf,
        // documents, archives…) are not navigation: they are a file the admin
        // may want to swap for a translated copy. Instead of prefixing them
        // with the language path (as we do for internal pages), we register
        // them as editable link entries — exactly like external links — so they
        // appear in the Links & Media table with a manual "translated URL"
        // field. External file links already go through the external branch
        // below unchanged.
        if ($this->is_internal_or_relative_url($url) && $this->is_translatable_file_link($url)) {
            $file_trans = $this->string_translate($url, "link", false);
            $translated = (isset($file_trans["translated"]) && $file_trans["translated"] !== null && $file_trans["translated"] !== '')
                ? $file_trans["translated"]
                : $url;
            return ["translated" => apply_filters("tricot_translate_url", $translated, $this), "hash" => $hash, "type" => "translated"];
        }
        
        //TODO GÉRÉ les path distinct
        
        $translation = $url;
        
        $parse_url = wp_parse_url($url);
        $home_host_url = wp_parse_url(get_home_url(), PHP_URL_HOST);
        
        
        $homepath = preg_quote($this->tricot->urls->homepath, "/");
        
        // $this->tricot->debug->log_debug("url_translate", [$parse_url,$home_host_url,$url,'/^' . preg_quote($this->tricot->current_language , '/'),$homepath], "translate");
        
        //URL Relatif
        if (!isset($parse_url["host"])) {
            if (!preg_match('/^(#|' . $homepath . '#|' . $homepath . '\/#|about:|tel:|mailto:|javacript:|' . $homepath . '\/wp-admin\/|' . $homepath . '\/wp-content\/|' . $homepath . '\/wp-includes\/|\/' . $lang . '\/)/', $url)) {
                $url = preg_replace('/^' . $homepath . '/', '', $url);
                $url = preg_replace('/^\/' . $this->tricot->current_language . '/', '', $url);
                $translation = $this->tricot->urls->homepath . "/" . $lang . $url;
            }
        }
        
        //URL Absolut
        if (isset($parse_url["host"])) {
            
            if ($parse_url["host"] != $home_host_url) {
                $translations = $this->string_translate($translation, "link", false);
                if ($translations["translated"] !== null && $translations["translated"]) {
                    $translation = $translations["translated"];
                    $translation = apply_filters("tricot_translate_url", $translation, $this);
                }
                
                $type = "translated";
                
                return ["translated" => $translation, "hash" => $hash, "type" => $type];
            } else {
                if (isset($parse_url["path"])) {
                    if (!preg_match('/^(' . $homepath . '\/wp-admin\/|' . $homepath . '\/wp-content\/|' . $homepath . '\/wp-includes\/|' . $homepath . '\/' . $lang . '\/)/', $parse_url["path"])) {
                        $translation = get_home_url($url, $parse_url["path"]);
                        
                        $this->tricot->debug->log_debug("url_translate get_home_url", [$translation, $url, $parse_url["path"], $homepath], "translate");
                    } else {
                        if (!preg_match('/^(' . $homepath . '\/wp-content\/uploads\/)/', $parse_url["path"])) {
                            $type = "interne";
                        }
                    }
                } else {
                    $translation = str_replace($parse_url["host"], $parse_url["host"] . "/" . $lang . "/", $url);
                }
                
            }
        }
        
        
        $post_id = url_to_postid($url);
        if (!$post_id) {
            if (get_permalink(get_option('page_for_posts')) == $url) {
                $post_id = get_option('page_for_posts');
            }
        }
        
        if ($post_id !== false && $post_id !== 0) {
            global $wpdb;
            $element = 'post';
            // phpcs:ignore
            $row = $wpdb->get_row($wpdb->prepare("SELECT {$wpdb->prefix}posts.post_name, {$this->tricot->db->table_sources}.slug FROM {$this->tricot->db->table_sources} INNER JOIN {$wpdb->prefix}posts ON {$this->tricot->db->table_sources}.item_id = {$wpdb->prefix}posts.ID  WHERE {$wpdb->prefix}posts.ID = %d AND {$this->tricot->db->table_sources}.element = %s  AND {$this->tricot->db->table_sources}.lang = %s", [$post_id, $element, $this->tricot->current_language]));
            
            if ($row !== null && $row->slug !== null && trim($row->slug)) {
                $translation = str_replace($row->post_name, $row->slug, $translation);
            }
            
            $type = "interne";
        }
        
        $translation = apply_filters("tricot_translate_url", $translation, $this);
        
        return ["translated" => $translation, "hash" => $hash, "type" => $type];
    }
    
    function media_translate($image, $lang = null)
    {
        if (!$lang) {
            $lang = $this->tricot->current_language;
        }
        $translation = $image;
        
        if (isset($this->media_url_translations[$translation])) {
            $translation = $this->media_url_translations[$translation];
        }
        $translation = apply_filters("tricot_translate_image", $translation, $this);
        
        return $translation;
    }
    
    function get_translations()
    {
        global $wpdb;
        $lang = $this->tricot->current_language;
        
        // phpcs:ignore
        $translations = $wpdb->get_results($wpdb->prepare("SELECT {$this->tricot->db->table_translations}.* FROM {$this->tricot->db->table_translations} INNER JOIN    {$this->tricot->db->table_locations} ON {$this->tricot->db->table_translations}.id = {$this->tricot->db->table_locations}.translation_id WHERE source_id = %d AND lang = %s AND type NOT IN ('media')", $this->tricot->urls->source_id, $lang), ARRAY_A);
        
        if ($translations !== null) {
            foreach ($translations as $translation) {
                $this->translations[$translation["hash"]] = $translation;
            }
        }
        
    }
    
    function get_medias()
    {
        global $wpdb;
        $lang = $this->tricot->current_language;
        
        $thumb_sizes = wp_get_registered_image_subsizes();
        
        //TODO Limiter à la source de la page
        // phpcs:ignore
        $medias = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->tricot->db->table_translations} WHERE lang = %s  AND type = %s", $lang, "media"), ARRAY_A);
        
        if ($medias !== null) {
            foreach ($medias as $media) {
                if ($media["translated"] && $media["original"] != $media["translated"]) {
                    $original = wp_get_attachment_url($media["original"]);
                    $translate = wp_get_attachment_url($media["translated"]);
                    
                    if ($original && $translate) {
                        $this->media_url_translations[$original] = $translate;
                        
                        if ($this->tricot->editor->frontend_translator) {
                            $this->media_ids_translations[$media["original"]]["tricot_id"] = $media["id"];
                            $this->media_ids_translations[$media["original"]]["translated_id"] = $media["translated"];
                        }
                        
                        foreach ($thumb_sizes as $size => $size_info) {
                            
                            $original_thumbnail = wp_get_attachment_image_src($media["original"], $size);
                            $translate_thumbnail = wp_get_attachment_image_src($media["translated"], $size);
                            if (isset($original_thumbnail[0]) && isset($translate_thumbnail[0])) {
                                $this->media_url_translations[$original_thumbnail[0]] = $translate_thumbnail[0];
                                
                            }
                            
                        }
                    }
                }
            }
        }
        
    }
    
    
}
