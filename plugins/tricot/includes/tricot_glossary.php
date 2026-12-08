<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('Tricot_Glossary')) {
    class Tricot_Glossary
    {
        /** @var Tricot */
        private $tricot;

        /** @var array<string, array<int, array<string, mixed>>> */
        private $entries_cache = array();

        /** @var array<string, array<string, string>> */
        private $masked_terms_by_hash = array();

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;
        }

        public function get_entries($source_lang = '', $target_lang = '')
        {
            global $wpdb;

            $cache_key = strtolower($source_lang . '|' . $target_lang);
            if (isset($this->entries_cache[$cache_key])) {
                return $this->entries_cache[$cache_key];
            }

            $table = $this->tricot->db->table_glossary;
            $where = array("status = %s");
            $params = array('active');

            if ($source_lang !== '') {
                $where[] = "source_lang = %s";
                $params[] = strtolower($source_lang);
            }

            if ($target_lang !== '') {
                $where[] = "target_lang = %s";
                $params[] = strtolower($target_lang);
            }

            $sql = "SELECT * FROM {$table} WHERE " . implode(' AND ', $where) . " ORDER BY source_term ASC";
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $entries = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
            $this->entries_cache[$cache_key] = $entries ? $entries : array();

            return $this->entries_cache[$cache_key];
        }

        public function add_entry($source_lang, $target_lang, $source_term, $target_term, $notes = '', $case_sensitive = 0)
        {
            global $wpdb;

            $source_term = trim((string) $source_term);
            $target_term = trim((string) $target_term);

            if ($source_term === '' || $target_term === '') {
                return false;
            }

            // Refuse duplicates: two active entries for the same term and
            // language pair fight each other and the winner depends on the
            // alphabetical scan order — silent and confusing for the user.
            if ($this->entry_exists($source_lang, $target_lang, $source_term)) {
                return false;
            }

            $result = $wpdb->insert(
                $this->tricot->db->table_glossary,
                array(
                    'source_lang' => strtolower($source_lang),
                    'target_lang' => strtolower($target_lang),
                    'source_term' => $source_term,
                    'target_term' => $target_term,
                    'notes' => $notes,
                    'case_sensitive' => (int) $case_sensitive,
                    'status' => 'active',
                ),
                array('%s', '%s', '%s', '%s', '%s', '%d', '%s')
            );

            $this->entries_cache = array();

            return $result !== false;
        }

        /**
         * Checks whether an active entry already exists for the same
         * (source_lang, target_lang, source_term) triplet, case-insensitively.
         *
         * @since 3.7.0
         *
         * @param string $source_lang Source language code.
         * @param string $target_lang Target language code.
         * @param string $source_term Source term to look up.
         * @param int    $exclude_id  Entry ID to ignore (used when updating).
         * @return bool
         */
        public function entry_exists($source_lang, $target_lang, $source_term, $exclude_id = 0)
        {
            global $wpdb;

            $sql = "SELECT id FROM {$this->tricot->db->table_glossary}
                    WHERE status = %s AND source_lang = %s AND target_lang = %s
                    AND LOWER(source_term) = LOWER(%s)";
            $params = array('active', strtolower($source_lang), strtolower($target_lang), trim((string) $source_term));

            if ((int) $exclude_id > 0) {
                $sql .= " AND id != %d";
                $params[] = (int) $exclude_id;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            return (int) $wpdb->get_var($wpdb->prepare($sql, $params)) > 0;
        }

        /**
         * Returns a single glossary entry by ID, or null.
         *
         * @since 3.7.0
         *
         * @param int $id Entry ID.
         * @return array<string, mixed>|null
         */
        public function get_entry($id)
        {
            global $wpdb;

            $id = (int) $id;
            if ($id <= 0) {
                return null;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $entry = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM {$this->tricot->db->table_glossary} WHERE id = %d", $id),
                ARRAY_A
            );

            return $entry ? $entry : null;
        }

        /**
         * Updates an existing glossary entry.
         *
         * @since 3.7.0
         *
         * @param int    $id          Entry ID.
         * @param string $source_lang Source language code.
         * @param string $target_lang Target language code.
         * @param string $source_term Source term.
         * @param string $target_term Preferred translation.
         * @param string $notes       Optional notes.
         * @return bool
         */
        public function update_entry($id, $source_lang, $target_lang, $source_term, $target_term, $notes = '')
        {
            global $wpdb;

            $id = (int) $id;
            $source_term = trim((string) $source_term);
            $target_term = trim((string) $target_term);

            if ($id <= 0 || $source_term === '' || $target_term === '') {
                return false;
            }

            if ($this->entry_exists($source_lang, $target_lang, $source_term, $id)) {
                return false;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->update(
                $this->tricot->db->table_glossary,
                array(
                    'source_lang' => strtolower($source_lang),
                    'target_lang' => strtolower($target_lang),
                    'source_term' => $source_term,
                    'target_term' => $target_term,
                    'notes' => $notes,
                ),
                array('id' => $id),
                array('%s', '%s', '%s', '%s', '%s'),
                array('%d')
            );

            $this->entries_cache = array();

            return $result !== false;
        }

        /**
         * Returns a filtered / paginated list of entries for the admin table.
         *
         * @since 3.7.0
         *
         * @param array $args {
         *     @type string $search      Free-text search on source, target and notes.
         *     @type string $target_lang Restrict to one target language.
         *     @type int    $paged       1-based page number.
         *     @type int    $per_page    Rows per page.
         * }
         * @return array {
         *     @type array $entries Rows for the requested page.
         *     @type int   $total   Total rows matching the filters.
         *     @type int   $pages   Total page count.
         * }
         */
        public function get_entries_admin($args = array())
        {
            global $wpdb;

            $defaults = array(
                'search'      => '',
                'target_lang' => '',
                'paged'       => 1,
                'per_page'    => 20,
            );
            $args = wp_parse_args($args, $defaults);

            $table = $this->tricot->db->table_glossary;
            $where = array("status = %s");
            $params = array('active');

            if ($args['target_lang'] !== '') {
                $where[] = "target_lang = %s";
                $params[] = strtolower($args['target_lang']);
            }

            if ($args['search'] !== '') {
                $like = '%' . $wpdb->esc_like($args['search']) . '%';
                $where[] = "(source_term LIKE %s OR target_term LIKE %s OR notes LIKE %s)";
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }

            $where_sql = implode(' AND ', $where);

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params));

            $per_page = max(1, (int) $args['per_page']);
            $paged = max(1, (int) $args['paged']);
            $pages = max(1, (int) ceil($total / $per_page));
            if ($paged > $pages) {
                $paged = $pages;
            }
            $offset = ($paged - 1) * $per_page;

            $params_page = array_merge($params, array($per_page, $offset));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $entries = $wpdb->get_results(
                $wpdb->prepare("SELECT * FROM {$table} WHERE {$where_sql} ORDER BY source_term ASC LIMIT %d OFFSET %d", $params_page),
                ARRAY_A
            );

            return array(
                'entries' => $entries ? $entries : array(),
                'total'   => $total,
                'pages'   => $pages,
            );
        }

        public function delete_entry($id)
        {
            global $wpdb;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $deleted = $wpdb->delete($this->tricot->db->table_glossary, array('id' => (int) $id), array('%d'));
            $this->entries_cache = array();

            return (bool) $deleted;
        }

        public function get_matches($source_text, $target_lang, $source_lang = '')
        {
            $source_text = (string) $source_text;
            if (trim($source_text) === '') {
                return array();
            }

            if ($source_lang === '') {
                $source_lang = $this->tricot->default_language;
            }

            $entries = $this->get_entries($source_lang, $target_lang);
            $matches = array();

            foreach ($entries as $entry) {
                if ($this->term_is_present($source_text, $entry['source_term'])) {
                    $matches[] = array(
                        'id' => (int) $entry['id'],
                        'source_term' => $entry['source_term'],
                        'target_term' => $entry['target_term'],
                        'notes' => $entry['notes'],
                    );
                }
            }

            return $matches;
        }

        public function get_exact_match($source_text, $target_lang, $source_lang = '')
        {
            $matches = $this->get_matches($source_text, $target_lang, $source_lang);

            foreach ($matches as $match) {
                if (self::terms_equal($match['source_term'], $source_text)) {
                    return $match['target_term'];
                }
            }

            return '';
        }

        public function apply_exact_match_to_translation_row($translation)
        {
            global $wpdb;

            $original = isset($translation['original']) ? (string) $translation['original'] : '';
            $lang = isset($translation['lang']) ? (string) $translation['lang'] : '';
            $id = isset($translation['id']) ? (int) $translation['id'] : 0;

            if ($id <= 0 || $original === '' || $lang === '') {
                return null;
            }

            $exact_match = $this->get_exact_match($original, $lang, $this->tricot->default_language);
            if ($exact_match === '') {
                return null;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $updated = $wpdb->update(
                $this->tricot->db->table_translations,
                array(
                    'translated' => $exact_match,
                    'validated' => 0,
                ),
                array('id' => $id),
                array('%s', '%d'),
                array('%d')
            );

            if ($updated === false) {
                return null;
            }

            return array(
                'hash' => isset($translation['hash']) ? (string) $translation['hash'] : '',
                'translation' => $exact_match,
                'validated' => 0,
                'target_lang' => $lang,
            );
        }

        public function build_translation_hints($translation)
        {
            $original = isset($translation['original']) ? (string) $translation['original'] : '';
            $lang = isset($translation['lang']) ? (string) $translation['lang'] : '';

            $glossary_matches = $this->get_matches($original, $lang, $this->tricot->default_language);

            return array(
                'glossary_matches' => $glossary_matches,
            );
        }

        public function build_api_context($original, $lang, $existing_context = '')
        {
            $matches = $this->get_matches($original, $lang, $this->tricot->default_language);
            if (empty($matches)) {
                return $existing_context;
            }

            $glossary_lines = array();
            foreach ($matches as $match) {
                $line = $match['source_term'] . ' => ' . $match['target_term'];
                if (!empty($match['notes'])) {
                    $line .= ' (' . $match['notes'] . ')';
                }
                $glossary_lines[] = $line;
            }

            $glossary_block = "Glossary:\n" . implode("\n", $glossary_lines);
            $existing_context = trim((string) $existing_context);

            if ($existing_context === '') {
                return $glossary_block;
            }

            return $existing_context . "\n\n" . $glossary_block;
        }

        public function get_api_terms($original, $lang, $source_lang = '')
        {
            if ($source_lang === '') {
                $source_lang = $this->tricot->default_language;
            }

            $entries = $this->get_entries($source_lang, $lang);
            if (empty($entries)) {
                return array();
            }

            $terms = array();
            foreach ($entries as $entry) {
                if (!$this->term_is_present($original, $entry['source_term'])) {
                    continue;
                }

                $terms[] = array(
                    'source' => (string) $entry['source_term'],
                    'target' => (string) $entry['target_term'],
                    'notes' => (string) $entry['notes'],
                    'case_sensitive' => false,
                );
            }

            usort($terms, function ($a, $b) {
                return strlen($b['source']) <=> strlen($a['source']);
            });

            return $terms;
        }

        /**
         * Termes de glossaire « traduire vers X » (source != target) pour une
         * paire de langue, destinés au GLOSSAIRE NATIF DeepL côté app.
         *
         * Contrairement à get_api_terms(), on NE filtre PAS par présence dans
         * la chaîne : on renvoie l'ensemble actif de la paire pour que l'app
         * construise un glossaire DeepL stable (même empreinte d'une requête à
         * l'autre = un seul glossaire mis en cache), et DeepL n'applique de
         * toute façon que les termes réellement présents.
         *
         * Les termes « garder verbatim » (source == target) sont exclus : ils
         * sont protégés par le masquage (mask_terms_for_api), jamais confiés au
         * glossaire DeepL. Conséquence voulue : le glossaire DeepL ne contient
         * jamais d'entrée identique (dont le comportement n'est pas garanti).
         *
         * @since 3.14.0
         *
         * @param string $lang        Langue cible.
         * @param string $source_lang Langue source (défaut : langue par défaut).
         * @return array<int, array<string, mixed>>
         */
        public function get_deepl_glossary_terms($lang, $source_lang = '')
        {
            if ($source_lang === '') {
                $source_lang = $this->tricot->default_language;
            }

            $entries = $this->get_entries($source_lang, $lang);
            if (empty($entries)) {
                return array();
            }

            $terms = array();
            foreach ($entries as $entry) {
                $source = trim((string) $entry['source_term']);
                $target = trim((string) $entry['target_term']);

                if ($source === '' || $target === '') {
                    continue;
                }

                // Verbatim (source == target) => masquage, pas glossaire DeepL.
                if (self::terms_equal($source, $target)) {
                    continue;
                }

                $terms[] = array(
                    'source' => $source,
                    'target' => $target,
                    'notes' => (string) $entry['notes'],
                    'case_sensitive' => false,
                );
            }

            usort($terms, function ($a, $b) {
                return strlen($b['source']) <=> strlen($a['source']);
            });

            return $terms;
        }

        public function mask_terms_for_api($hash, $original, $target_lang, $source_lang = '')
        {
            $terms = $this->get_api_terms($original, $target_lang, $source_lang);
            $cache_key = self::mask_cache_key($hash, $target_lang);

            if (empty($terms)) {
                unset($this->masked_terms_by_hash[$cache_key]);
                return (string) $original;
            }

            $masked = (string) $original;
            $replacements = array();
            $index = 1;

            foreach ($terms as $term) {
                $source = isset($term['source']) ? trim((string) $term['source']) : '';
                $target = isset($term['target']) ? (string) $term['target'] : '';

                if ($source === '' || $target === '' || !$this->term_is_present($masked, $source)) {
                    continue;
                }

                // Masquage réservé aux termes « garder verbatim » (source ==
                // target) : nom propre / marque à préserver tel quel, que DeepL
                // ne doit jamais traduire. Les termes « traduire vers X »
                // (source != target) passent par le glossaire natif DeepL
                // (get_deepl_glossary_terms) pour une intégration grammaticale
                // correcte — pas un simple remplacement de sous-chaîne.
                // @since 3.14.0
                if (!self::terms_equal($source, $target)) {
                    continue;
                }

                // Placeholder délibérément dépourvu de sous-chaîne
                // reconnaissable comme mot dans une langue humaine.
                // Anciennement `TRICOTGLOSSARYTOKEN*TRICOT` : « TRICOT »
                // signifie « knitting » en français, DeepL traduisait
                // le placeholder quand la source était en français
                // et cassait la restauration. `XZQTGM*QZX` est du
                // charabia dans toutes les langues DeepL supporte,
                // et le pattern all-caps + chiffre force DeepL à le
                // traiter comme un identifiant à préserver.
                $placeholder = 'XZQTGM' . str_pad((string) $index, 4, '0', STR_PAD_LEFT) . 'QZX';
                $updated = $this->replace_source_term_with_placeholder($masked, $source, $placeholder);

                if ($updated === $masked) {
                    continue;
                }

                $masked = $updated;
                $replacements[$placeholder] = $target;
                $index++;
            }

            if (empty($replacements)) {
                unset($this->masked_terms_by_hash[$cache_key]);
                return (string) $original;
            }

            $this->masked_terms_by_hash[$cache_key] = $replacements;

            return $masked;
        }

        public function restore_masked_terms($hash, $translated, $target_lang = '')
        {
            $translated = (string) $translated;
            $cache_key = self::mask_cache_key($hash, $target_lang);

            if ($translated === '' || empty($this->masked_terms_by_hash[$cache_key])) {
                return $translated;
            }

            // str_ireplace plutôt que strtr : DeepL altère parfois la casse
            // des placeholders (`Xzqtgm0001qzx`), et un strtr sensible à la
            // casse laisse alors le token coincé dans la base — la classe de
            // bug que `clean_stuck_placeholders()` rattrape après coup. Les
            // placeholders sont ASCII pur, str_ireplace est donc sûr ici.
            $restored = $translated;
            foreach ($this->masked_terms_by_hash[$cache_key] as $placeholder => $target) {
                $restored = str_ireplace($placeholder, $target, $restored);
            }

            return $restored;
        }

        public function clear_masked_terms($hash, $target_lang = '')
        {
            $cache_key = self::mask_cache_key($hash, $target_lang);
            unset($this->masked_terms_by_hash[$cache_key]);
        }

        /**
         * Builds the per-(hash, lang) cache key used by the masking cache.
         *
         * Indexing by hash alone is wrong : the same source text has one
         * hash but N target-language translations, each with its OWN
         * term-to-target mapping. Using only $hash means that when
         * `send_translations()` processes the batch for languages ES, EN,
         * DE, KO in sequence, each `mask_terms_for_api()` call overwrites
         * the cache entry — only the last language wins. At restore time,
         * `strtr()` then applies the wrong target to every other language,
         * leaving placeholders intact in the DB (the `XZQTGM****QZX`
         * string visible to users).
         *
         * @param string $hash        Original-string hash shared across languages.
         * @param string $target_lang Target language code (can be empty for
         *                            legacy callers — they all share the same
         *                            "" bucket, which is still per-hash-only).
         * @return string Composite cache key.
         */
        private static function mask_cache_key($hash, $target_lang = '')
        {
            return ((string) $hash) . '|' . strtolower((string) $target_lang);
        }

        public function apply_to_translation($original, $translated, $target_lang, $source_lang = '')
        {
            $translated = (string) $translated;
            if ($translated === '') {
                return $translated;
            }

            $matches = $this->get_matches($original, $target_lang, $source_lang);
            if (empty($matches)) {
                return $translated;
            }

            foreach ($matches as $match) {
                $exact_source = trim((string) $match['source_term']);
                $preferred_target = (string) $match['target_term'];

                if ($exact_source === '') {
                    continue;
                }

                if (self::terms_equal($original, $exact_source)) {
                    return $preferred_target;
                }

                $translated = $this->replace_preserving_boundaries($translated, $exact_source, $preferred_target);
            }

            return $translated;
        }

        /**
         * Réapplique le glossaire à toutes les traductions existantes.
         *
         * Stratégie en trois passes :
         *
         *   1. **Exact match local** — si l'original entier matche un
         *      `source_term` du glossaire (strcasecmp), on remplace
         *      directement `translated` par `target_term`. Zéro appel API,
         *      zéro crédit consommé.
         *
         *   2. **Substitution locale conservative** — pour les entrées
         *      où `source_term` = `target_term` (typiquement les noms de
         *      marque qu'on veut préserver même si DeepL les traduit),
         *      on tente de substituer dans le texte traduit. Inefficace
         *      dès que les termes diffèrent — `apply_to_translation`
         *      retournera la chaîne inchangée, on passe à la passe 3.
         *
         *   3. **Re-traduction via API** — pour toute entrée où le
         *      glossaire contient un terme qui apparaît dans l'original
         *      mais où la passe 2 n'a pas pu aligner la traduction
         *      (source ≠ target, DeepL a déjà remplacé le mot), on
         *      clear `translated` et on re-soumet à `send_translations()`.
         *      Le serveur applique alors le masquage (glossaire
         *      terminologique) et DeepL renvoie une traduction alignée
         *      sur le glossaire.
         *
         * C'est la passe 3 qui corrige le bug principal : l'ancienne
         * implémentation se limitait à la passe 2 et rataient toutes les
         * entrées où source_term et target_term diffèrent (soit 80 %
         * des cas d'usage réel d'un glossaire).
         *
         * La passe 3 consomme des crédits de traduction — c'est
         * acceptable : l'admin vient de cliquer explicitement sur
         * « Appliquer à nouveau aux traductions existantes », il attend
         * une action de fond.
         *
         * @since 3.6.2
         */
        public function force_apply_to_existing_translations($sync_api = true)
        {
            global $wpdb;

            $table = $this->tricot->db->table_translations;
            $default_lang = $this->tricot->default_language;

            // Plafond de sécurité. Avant 3.6.6 la fonction scannait toutes
            // les traductions d'un coup et renvoyait un seul gros batch à
            // l'API — sur un site 10k+ rows, timeout PHP et payload API
            // démesuré. On limite à 500 rows par clic avec flag
            // `more_pending` : l'admin voit combien reste, relance le
            // bouton pour enchaîner. Simple, sans changement de schéma ni
            // job async, suffisant pour les volumes typiques d'un site
            // Tricot (la majorité font < 5000 rows et passent en un clic).
            $chunk_size = (int) apply_filters('tricot_glossary_force_apply_chunk', 500);
            if ($chunk_size < 1) $chunk_size = 500;

            // Curseur d'ID pour enchaîner les batches. Les rows qui ne
            // matchent aucun terme du glossaire sont `continue;`ées sans
            // changement — un simple `LIMIT 500` les ferait revenir au
            // prochain clic sans progression. On avance donc linéairement
            // par `id > last_seen` et on stocke la position entre appels.
            // Remis à zéro automatiquement quand on dépasse le max (fin
            // du scan) pour qu'un prochain « Force apply » reparte propre.
            $cursor = (int) get_option('tricot_glossary_force_apply_cursor', 0);

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $total_pending = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE id > %d
                 AND translated IS NOT NULL
                 AND translated <> ''
                 AND lang <> %s",
                $cursor,
                $default_lang
            ));

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, hash, original, translated, lang, type, validated
                     FROM {$table}
                     WHERE id > %d
                     AND translated IS NOT NULL
                     AND translated <> ''
                     AND lang <> %s
                     ORDER BY id ASC
                     LIMIT %d",
                    $cursor,
                    $default_lang,
                    $chunk_size
                ),
                ARRAY_A
            );

            $updated_local = array();
            $retranslate_ids = array();

            foreach ($rows as $row) {
                $original = (string) $row['original'];
                $lang     = (string) $row['lang'];
                $current  = stripcslashes((string) $row['translated']);

                // Passe 1 : exact match (original complet = source_term)
                $local_row = $this->apply_exact_match_to_translation_row($row);
                if ($local_row !== null) {
                    $updated_local[] = (int) $row['id'];
                    continue;
                }

                // Y a-t-il au moins un terme du glossaire présent dans l'original ?
                $matches = $this->get_matches($original, $lang, $default_lang);
                if (empty($matches)) continue;

                // Passe 2 : substitution conservative (source = target OU
                // DeepL a préservé le mot source — cas des noms de marque)
                $candidate = $this->apply_to_translation($original, $current, $lang, $default_lang);
                if ($candidate !== '' && $candidate !== $current) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->update(
                        $table,
                        array('translated' => $candidate),
                        array('id' => (int) $row['id']),
                        array('%s'),
                        array('%d')
                    );
                    $updated_local[] = (int) $row['id'];
                    continue;
                }

                // Passe 3 : re-traduction via API. On vide `translated` et
                // `validated` et on met la ligne dans la file d'envoi.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update(
                    $table,
                    array('translated' => null, 'validated' => 0),
                    array('id' => (int) $row['id']),
                    array('%s', '%d'),
                    array('%d')
                );
                $retranslate_ids[] = (int) $row['id'];
            }

            // Les locales mises à jour sont re-synchronisées pour que
            // l'app reflète les valeurs corrigées dans la base centrale.
            if ($sync_api && !empty($updated_local)) {
                $this->tricot->api->send_translations($updated_local, false);
            }

            // Les re-traductions partent en auto-trad (flag `auto=true`)
            // — le serveur-app applique le masquage glossaire + DeepL
            // et renvoie les valeurs alignées sur le glossaire.
            //
            // ÉTAPE CRITIQUE (3.6.7) : avant de re-soumettre, on flush le
            // cache `translation_auto` côté app pour ces hashes précis.
            // Sans ça, `receive_text()` court-circuite sur la valeur
            // cachée (ancienne traduction, sans le nouveau terme de
            // glossaire) et la re-traduction est un no-op perceptuel —
            // c'est exactement le bug « j'ajoute un terme au glossaire,
            // je clique Force apply, rien ne change ». Pattern identique
            // à `clean_stuck_placeholders()`, mais ciblé par hash plutôt
            // que par scan LIKE de tout le domaine.
            if ($sync_api && !empty($retranslate_ids)) {
                $retranslate_hashes = array();
                foreach ($rows as $row) {
                    if (in_array((int) $row['id'], $retranslate_ids, true)) {
                        $hash = isset($row['hash']) ? (string) $row['hash'] : '';
                        if ($hash !== '') {
                            $retranslate_hashes[$hash] = true;
                        }
                    }
                }
                if (!empty($retranslate_hashes)) {
                    $this->tricot->api->flush_app_auto_cache(array_keys($retranslate_hashes));
                }
                $this->tricot->api->send_translations($retranslate_ids, true);
            }

            $updated_ids = array_unique(array_merge($updated_local, $retranslate_ids));

            // Avance le curseur au dernier `id` scanné dans ce batch (matché
            // ou non). Si la requête a retourné moins de `chunk_size` lignes,
            // on est au bout du scan — on reset le curseur pour qu'un
            // prochain « Force apply » reparte du début (le glossaire peut
            // avoir été enrichi entre-temps).
            $more_pending = count($rows) >= $chunk_size && $total_pending > $chunk_size;
            if (!empty($rows)) {
                $last_id = (int) end($rows)['id'];
                if ($more_pending) {
                    update_option('tricot_glossary_force_apply_cursor', $last_id, false);
                } else {
                    delete_option('tricot_glossary_force_apply_cursor');
                }
            } else {
                delete_option('tricot_glossary_force_apply_cursor');
            }

            return array(
                'updated_count' => count($updated_ids),
                'updated_ids'   => array_values($updated_ids),
                'local_count'   => count($updated_local),
                'retranslated_count' => count($retranslate_ids),
                'total_pending'      => $total_pending,
                'chunk_size'         => $chunk_size,
                'more_pending'       => $more_pending,
            );
        }

        /**
         * Runs force_apply_to_existing_translations() over SEVERAL chunks in a
         * single request, up to a wall-clock budget. A typical site is drained
         * in one click instead of forcing the admin to press « Force replace »
         * once per 500-row batch. The per-chunk cap (and its API payload
         * ceiling) is unchanged — we just chain the chunks server-side, exactly
         * like the JavaScript does, so the same result is reached whether or
         * not the browser script runs.
         *
         * Returns the same shape as a single chunk (aggregated) so the AJAX
         * progress UI keeps working: `chunk_size` is the number of rows
         * processed across this whole request, `total_pending` is the count at
         * the start of the run, `more_pending` says whether a follow-up click
         * is still needed (only on very large sites).
         *
         * @since 3.11.1
         * @param bool $sync_api Whether to sync/re-translate via the app.
         * @return array
         */
        public function force_apply_run($sync_api = true)
        {
            /**
             * Wall-clock budget (seconds) for one « Force replace » click.
             * The loop checks the elapsed time between chunks, so a single
             * slow chunk may overshoot slightly — never worse than the old
             * one-chunk-per-click behaviour.
             *
             * @since 3.11.1
             */
            $max_seconds    = (int) apply_filters('tricot_glossary_force_apply_max_seconds', 12);
            if ($max_seconds < 1) $max_seconds = 12;
            $max_iterations = (int) apply_filters('tricot_glossary_force_apply_max_iterations', 500);

            $started       = microtime(true);
            $total_updated = 0;
            $processed     = 0;
            $first_total   = null;
            $more          = false;
            $iterations    = 0;

            do {
                $res = $this->force_apply_to_existing_translations($sync_api);

                if ($first_total === null) {
                    $first_total = (int) $res['total_pending'];
                }
                $total_updated += (int) $res['updated_count'];
                $more = !empty($res['more_pending']);
                // Rows handled this chunk: a full chunk when more remain,
                // otherwise whatever was left in this iteration.
                $processed += $more ? (int) $res['chunk_size'] : (int) $res['total_pending'];
                $iterations++;

                if (!$more || $iterations >= $max_iterations) {
                    break;
                }
            } while ((microtime(true) - $started) < $max_seconds);

            return array(
                'updated_count' => $total_updated,
                'total_pending' => $first_total !== null ? $first_total : 0,
                'chunk_size'    => $processed,
                'more_pending'  => $more,
                'iterations'    => $iterations,
            );
        }

        /**
         * Nettoie les placeholders de masquage coincés dans les traductions.
         *
         * Deux signatures sont recherchées :
         *
         *   - `TRICOTGLOSSARYTOKEN…` : ancien placeholder utilisé avant la
         *     3.6.4. DeepL traduisait parfois le suffixe « TRICOT » (=
         *     knitting en français) et le texte restauré laissait fuir le
         *     token dans la base. Les sites translés avant le rename ont
         *     encore ces reliquats que `force_apply_to_existing_translations()`
         *     ne peut pas toujours rattraper (l'entrée glossaire d'origine
         *     peut avoir été supprimée depuis). On matche le préfixe seul,
         *     pas le suffixe, pour attraper aussi les cas où DeepL a mutilé
         *     la fin (`…1KNITTING`, `…1stricken`, etc.).
         *
         *   - `XZQTGM…QZX` : nouveau placeholder. Ne devrait plus rester
         *     coincé depuis le fix de la 3.6.4, mais on nettoie aussi par
         *     précaution au cas où un cache périmé aurait laissé des fuites.
         *
         * `LIKE` plutôt que `REGEXP` : plus portable entre versions MySQL
         * et collations, et attrape les suffixes mutilés que le regex strict
         * `[0-9]+TRICOT` manquerait.
         *
         * Les lignes touchées voient `translated` et `suggested` vidés,
         * `validated` remis à 0, puis sont ré-envoyées à l'API avec
         * `auto=true` pour re-traduction propre. Si la licence `auto` n'est
         * pas active, les lignes restent vides jusqu'à prochaine détection.
         *
         * @since 3.6.5
         *
         * @param bool $sync_api Ré-envoie à l'API pour re-traduction.
         * @return array {
         *     @type int   $cleaned_count Nombre de lignes nettoyées.
         *     @type int[] $cleaned_ids   IDs des lignes nettoyées.
         *     @type bool  $api_triggered L'API auto-trad a été appelée.
         * }
         */
        public function clean_stuck_placeholders($sync_api = true)
        {
            global $wpdb;

            $table = $this->tricot->db->table_translations;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                "SELECT id FROM {$table}
                 WHERE translated LIKE '%TRICOTGLOSSARYTOKEN%'
                    OR translated LIKE '%XZQTGM%QZX%'
                    OR suggested  LIKE '%TRICOTGLOSSARYTOKEN%'
                    OR suggested  LIKE '%XZQTGM%QZX%'",
                ARRAY_A
            );

            if ($this->tricot->debug) {
                $this->tricot->debug->log_debug(
                    'GLOSSARY CLEAN STUCK PLACEHOLDERS',
                    array('found_rows' => is_array($rows) ? count($rows) : 0),
                    'glossary'
                );
            }

            if (empty($rows)) {
                return array(
                    'cleaned_count' => 0,
                    'cleaned_ids'   => array(),
                    'api_triggered' => false,
                );
            }

            $ids = array();
            foreach ($rows as $row) {
                $id = (int) $row['id'];
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update(
                    $table,
                    array(
                        'translated' => null,
                        'suggested'  => null,
                        'validated'  => 0,
                    ),
                    array('id' => $id),
                    array('%s', '%s', '%d'),
                    array('%d')
                );
                $ids[] = $id;
            }

            // Invalide les caches in-process du glossaire — les prochaines
            // re-traductions doivent repartir d'une table fraîche.
            $this->entries_cache = array();
            $this->masked_terms_by_hash = array();

            // Étape critique : demander à l'app de vider son cache
            // `translation_auto` pour les lignes contaminées du domaine.
            // Sans ça, le `send_translations()` qui suit retombe sur la
            // valeur mise en cache côté app (qui contient encore le
            // placeholder coincé) et la ramène dans la base locale —
            // c'est le bug qui faisait croire que le bouton ne faisait
            // rien. Documentation complète dans `Tricot_API::clean_stuck_app_cache()`.
            $app_flush = null;
            if ($sync_api) {
                $app_flush = $this->tricot->api->clean_stuck_app_cache();
            }

            $api_triggered = false;
            if ($sync_api && !empty($ids) && $this->tricot->license->can('auto')) {
                $this->tricot->api->send_translations($ids, true);
                $api_triggered = true;
            }

            return array(
                'cleaned_count'     => count($ids),
                'cleaned_ids'       => $ids,
                'api_triggered'     => $api_triggered,
                'app_cache_cleaned' => is_array($app_flush) && isset($app_flush['cleaned_count'])
                    ? (int) $app_flush['cleaned_count']
                    : null,
            );
        }

        /**
         * Whole-string, case-insensitive, multibyte-safe term comparison.
         *
         * Replaces the previous mix of strcmp() (case-sensitive) and
         * strcasecmp() (ASCII-only) so that "École" and "école" compare
         * equal everywhere the glossary checks for an exact match.
         *
         * @since 3.7.0
         */
        private static function terms_equal($a, $b)
        {
            $a = trim((string) $a);
            $b = trim((string) $b);

            if (function_exists('mb_strtolower')) {
                return mb_strtolower($a, 'UTF-8') === mb_strtolower($b, 'UTF-8');
            }

            return strcasecmp($a, $b) === 0;
        }

        /**
         * Whether $term appears in $text as a whole word.
         *
         * Uses the SAME word-boundary pattern as the replacement helpers.
         * The previous stripos() substring check reported "cat" as present
         * in "catalogue" while the boundary-aware replacement then did
         * nothing : the entry polluted the API context for nothing, and in
         * `force_apply_to_existing_translations()` pass 3 it wiped and
         * re-translated the row on EVERY « Force apply » click — burning
         * credits with no visible change. Detection and replacement must
         * agree on what a match is.
         *
         * The /iu pattern also handles accented case folding (É/é) that
         * byte-based stripos() missed.
         *
         * @since 3.7.0
         */
        private function term_is_present($text, $term)
        {
            $text = (string) $text;
            $term = trim((string) $term);

            if ($term === '') {
                return false;
            }

            $pattern = '/(?<![\pL\pN])' . preg_quote($term, '/') . '(?![\pL\pN])/iu';
            $result = preg_match($pattern, $text);

            if ($result === false) {
                // Invalid UTF-8 input : fall back to the legacy byte check
                // rather than silently reporting "absent".
                return stripos($text, $term) !== false;
            }

            return $result === 1;
        }

        private function replace_preserving_boundaries($translated, $source_term, $target_term)
        {
            if ($translated === '' || $source_term === '') {
                return $translated;
            }

            $pattern = '/(?<![\pL\pN])' . preg_quote($source_term, '/') . '(?![\pL\pN])/iu';
            // Escape backslashes and dollar signs : preg_replace() interprets
            // them as backreferences in the replacement string ("10$ rabais"
            // would otherwise corrupt the output).
            $replacement = str_replace(array('\\', '$'), array('\\\\', '\\$'), (string) $target_term);
            $updated = preg_replace($pattern, $replacement, $translated);

            return is_string($updated) ? $updated : $translated;
        }

        private function replace_source_term_with_placeholder($text, $source_term, $placeholder)
        {
            return $this->replace_preserving_boundaries($text, $source_term, $placeholder);
        }
    }
}
