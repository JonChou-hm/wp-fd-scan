<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_DOM')) {
    /**
     * Class of the Tricot DOM.
     */
    class Tricot_DOM
    {
        /** @var Tricot father class */
        private $tricot;

        /** @var DOM content */
        private $dom_content;

        /** content_type of generated response */
        public $response_content_type;

        /** Tracks whether a JSON payload was actually modified, so an
         *  untouched response is returned byte-for-byte (no {} → [] drift). */
        private $json_fragment_changed = false;

        public $node_to_translate = [];

        public $node_date = [];


        const SKIP_TAGS = array("style", "script", "link");

        const ATOMIC_HTML_CLASSES = array(
                'tricot-translate-html',
                'tricot-unified-string'
        );

        const INLINE_TEXT_TAGS = array(
                'a',
                'abbr',
                'b',
                'br',
                'cite',
                'code',
                'em',
                'i',
                'mark',
                'small',
                'span',
                'strong',
                'sub',
                'sup',
                'u'
        );

        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            add_filter("language_attributes", array($this, 'set_lang_attr'), 1, 2);
            add_shortcode('tricot_notranslate', array($this, 'notranslate_shortcode'));
            add_shortcode('tricot_unified_html', array($this, 'unified_html_shortcode'));
            add_shortcode('tricot_atomic_html', array($this, 'unified_html_shortcode'));

            if (extension_loaded('dom')) {
                add_action('init', array($this, 'process_page_init'), 0);
            }

        }

        function process_page_init()
        {
            if (!(is_admin())) {
                $transtation_capture = get_option('tricot_transtation_capture', false);
                if (version_compare($GLOBALS['wp_version'], '6.9', '>=') && $transtation_capture) {
                    add_filter('wp_template_enhancement_output_buffer', array($this, 'process_page'), 10, 1);
                } else {
                    ob_start(array($this, "process_page")); //, 0, PHP_OUTPUT_HANDLER_FLUSHABLE
                }
                return;
            }

            // Front-end content delivered through admin-ajax.php (dynamic
            // listings, "load more", filtered views, page-builder widgets)
            // never reaches the buffer above: admin-ajax runs in an is_admin()
            // context. For actions EXPLICITLY opted-in via the
            // `tricot_allow_ajax_request` filter, we buffer the AJAX response
            // and translate it as an HTML fragment (or JSON payload).
            //
            // The whitelist is empty by default, so nothing changes unless a
            // site or an integration opts a specific action in — and Tricot's
            // own actions are never processed.
            if (wp_doing_ajax()) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
                if ($action !== '' && strpos($action, 'tricot_') !== 0) {
                    $allowed = (array) apply_filters('tricot_allow_ajax_request', array(), $action);
                    if (in_array($action, $allowed, true)) {
                        ob_start(array($this, 'process_ajax_response'));
                    }
                }
            }
        }

        function warning_dom_missing()
        {
            if (!extension_loaded('dom')) { ?>
                <div class="notice notice-warning tricot-notice">
                    <h3 class="tricot-warning"><i
                                class="material-icons">warning</i> <?php echo esc_html__("PHP extension missing", "tricot") ?>
                    </h3>
                    <p><?php echo esc_html__("The PHP DOM extension is not enabled on this server. This extension is required for translations to work properly.", "tricot") ?></p>
                </div>
            <?php }
        }

        /**
         * Shortcode for non-translatable content
         *
         * @param array $atts Shortcode attributes
         * @param string $content Shortcode content
         * @return string Processed content
         */
        public function notranslate_shortcode($atts, $content = null)
        {
            if (null === $content) {
                return '';
            }

            $atts = shortcode_atts(array(
                    'type' => 'div', // container element type
                    'class' => '',    // additional classes
                    'style' => ''     // inline styles
            ), $atts);

            $element_type = in_array($atts['type'], array('div', 'span', 'p')) ? $atts['type'] : 'div';
            $additional_class = !empty($atts['class']) ? ' ' . esc_attr($atts['class']) : '';
            $style = !empty($atts['style']) ? ' style="' . esc_attr($atts['style']) . '"' : '';

            return '<' . $element_type . ' class="' . TRICOT_NOTRANSLATE_CLASS . $additional_class . '"' . $style . '>'
                    . do_shortcode($content)
                    . '</' . $element_type . '>';
        }

        /**
         * Shortcode for unified HTML translation blocks on the frontend.
         *
         * @param array $atts Shortcode attributes.
         * @param string|null $content Shortcode content.
         * @return string
         */
        public function unified_html_shortcode($atts, $content = null)
        {
            if (null === $content) {
                return '';
            }

            $atts = shortcode_atts(array(
                    'type' => 'span',
                    'class' => '',
            ), $atts);

            $element_type = in_array($atts['type'], array('div', 'span'), true) ? $atts['type'] : 'span';
            $additional_class = implode(' ', array_filter(array_map('sanitize_html_class', preg_split('/\s+/', (string)$atts['class']))));

            return tricot_wrap_unified_html(do_shortcode($content), array(
                    'tag' => $element_type,
                    'class' => $additional_class,
            ));
        }


        function end_page_process()
        {


        }

        function set_lang_attr($lang)
        {
            if (is_admin())
                return $lang;

            return 'lang="' . $this->tricot->current_language . '"';
        }

        function process_page($buffer)
        {

            if (!$this->tricot->can_translate()) {
                return $buffer;
            }

            $this->dom_content = new DOMDocument('1.0', 'UTF-8');
            libxml_use_internal_errors(true);
            $this->response_content_type = $this->get_response_content_type();

            $retour = "html";

            //TODO Mettre vrai si DEBUG actif
            if ($this->tricot->debug->get_debug_level() == 'show_debug') {
                $retour = "log";
            }

            //check content-type, need to be html or json, we don't process other types now
            if (!in_array($this->response_content_type, ["json", "html"])) {
                return $buffer;
            }

            switch ($this->response_content_type) {
                case "json":
                    $buffer = $this->process_json($buffer);
                    break;
                case "html":

                    $buffer = $this->process_html($buffer, $retour);
                    break;
            }

            return $buffer;
        }


        function process_html($html, $return = "html")
        {
            $this->dom_content->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NODEFDTD | LIBXML_SCHEMA_CREATE);
            libxml_clear_errors();
            $this->dom_content->normalizeDocument();
            $this->restore_escaped_unified_html_wrappers();

            //mark blocks for exlusion
            $xpath = new DOMXPath($this->dom_content);
            $result = $xpath->query("//*[contains(concat(\" \", normalize-space(@class), \" \"), \" " . TRICOT_NOTRANSLATE_CLASS . " \") or
                                              contains(concat(\" \", normalize-space(@class), \" \"), \" widget_meta \") or
                                              contains(concat(\" \", normalize-space(@id), \" \"), \" wpadminbar \") ]");
            foreach ($result as $node) {
                $node->setAttribute(TRICOT_EXCLUDE_TRANSLATION, TRICOT_NOTRANSLATE_CLASS);
            }

            if ($this->tricot->tierce->gravityforms) {
                $resultgf = $xpath->query("//*[contains(concat(\" \", normalize-space(@class), \" \"), \" gform_wrapper \")]");
                foreach ($resultgf as $node) {
                    $node->setAttribute(TRICOT_EXCLUDE_TRANSLATION, TRICOT_NOTRANSLATE_CLASS);
                }
            }

            $this->search_head($this->dom_content->getElementsByTagName('head')->item(0));

            //Phase 1 :Rechercher les chaînes à traduire
            $this->search_translations($this->dom_content->getElementsByTagName('body')->item(0), 0);

            //Phase 2 : Vérifier et retourner les chaines traduites
            $this->check_translations();

            //Phase 3 : Appliquer les traductions
            $this->apply_translations();

            do_action("tricot_after_translations");

            // Marque la source comme "vue récemment" pour que l'admin ait
            // une trace claire du dernier passage de détection, et pour que
            // le cron d'indexation sache cette page est active.
            //
            // Anciennement réservé aux admins et au crawler Tricot ; ouvert
            // désormais aux visiteurs anonymes pour cohérence avec l'envoi
            // automatique (check_translations) qui lui aussi est ouvert aux
            // anonymes. Peut être restreint aux admins via la constante
            // TRICOT_ADMIN_ONLY_AUTO_TRANSLATE.
            $admin_only = defined('TRICOT_ADMIN_ONLY_AUTO_TRANSLATE') && TRICOT_ADMIN_ONLY_AUTO_TRANSLATE;
            $is_trusted_caller = is_user_logged_in()
                    || (isset($_SERVER['HTTP_USER_AGENT']) && $_SERVER['HTTP_USER_AGENT'] === "Mozilla/5.0 (compatible; TricotCrawler/1.0;)");
            if ($this->tricot->license->can("auto") && ($admin_only ? $is_trusted_caller : true)) {
                global $wpdb;

                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update(
                        $this->tricot->db->table_sources,
                        array(
                                'timestamp' => date_i18n("Y-m-d H:i:s"),
                        ),
                        array(
                                'source_id' => $this->tricot->urls->source_id,
                        ),
                        array(
                                '%s',
                        ),
                        array(
                                '%d',
                        )
                );
            }
            switch ($return) {
                case "log":
                    return $this->tricot->debug->show_log();
                    break;
                case "stats":
                    return array(
                            'status' => 'complete',
                            'percentage' => 0,
                            'translated_strings' => 0,
                            'validated_strings' => 0,
                            'total_strings' => 0,
                            'error_message' => '',
                            'last_check' => current_time('mysql'),
                            'missing_strings' => array()
                    );
                    break;
            }

            return str_replace('<?xml encoding="UTF-8">', '', $this->dom_content->saveHTML($this->dom_content));

        }

        /**
         * Output-buffer callback for opted-in admin-ajax responses. Routes the
         * payload to the JSON or HTML-fragment translator. Fail-safe: on any
         * doubt the original buffer is returned untouched.
         *
         * @since 3.8.0
         */
        function process_ajax_response($buffer)
        {
            if (!is_string($buffer) || $buffer === '') {
                return $buffer;
            }

            $this->maybe_resolve_ajax_language();
            if (!$this->tricot->can_translate()) {
                return $buffer;
            }

            $type = $this->get_response_content_type();
            if ($type === "json") {
                return $this->process_json($buffer);
            }

            // admin-ajax defaults to text/html when no Content-Type is set.
            return $this->translate_html_fragment($buffer);
        }

        /**
         * Translate the HTML-bearing string values of a JSON payload, leaving
         * the structure and all non-HTML data (ids, prices, urls, booleans)
         * untouched. The response is re-encoded only if something actually
         * changed, so an untouched payload is returned byte-for-byte.
         *
         * @since 3.8.0
         */
        function process_json($buffer)
        {
            $data = json_decode($buffer, true);
            if (!is_array($data)) {
                // Scalars, or not valid JSON: never risk corrupting it.
                return $buffer;
            }

            $this->json_fragment_changed = false;
            $data = $this->translate_json_html_values($data);

            if (!$this->json_fragment_changed) {
                return $buffer;
            }

            $encoded = wp_json_encode($data);
            return is_string($encoded) ? $encoded : $buffer;
        }

        /**
         * Recursively walk a decoded JSON value; translate only string values
         * that actually contain HTML markup (dynamic listing fragments). Plain
         * data strings are left intact.
         *
         * @since 3.8.0
         */
        private function translate_json_html_values($value)
        {
            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    $value[$key] = $this->translate_json_html_values($item);
                }
                return $value;
            }

            if (is_string($value) && $value !== '' && preg_match('#<[a-z!/][^>]*>#i', $value)) {
                $translated = $this->translate_html_fragment($value);
                if ($translated !== $value) {
                    $this->json_fragment_changed = true;
                }
                return $translated;
            }

            return $value;
        }

        /**
         * Resolve the current language from the front-end cookie when we are in
         * an AJAX context and no language has been set yet (admin-ajax.php does
         * not run parse_request, so define_current_language() never fires).
         * Scoped to fragment translation so it never broadens behavior for
         * ordinary admin-ajax requests.
         *
         * @since 3.8.0
         */
        private function maybe_resolve_ajax_language()
        {
            if ($this->tricot->current_language) {
                return;
            }
            if (!function_exists('wp_doing_ajax') || !wp_doing_ajax()) {
                return;
            }
            if (empty($_COOKIE['tricot_current_langue'])) {
                return;
            }

            $lang = sanitize_key(wp_unslash($_COOKIE['tricot_current_langue']));
            $langues = $this->tricot->langues_actives();
            if (!isset($langues[$lang])) {
                return;
            }

            $this->tricot->current_language = $lang;
            if (!defined('TRICOT_CURRENT_LANG')) {
                define('TRICOT_CURRENT_LANG', $lang);
            }
        }

        /**
         * Translate a standalone HTML fragment (an admin-ajax / JSON payload,
         * not a full document) without wrapping it in <html><body>.
         *
         * The fragment is loaded inside a sentinel <div> with
         * LIBXML_HTML_NOIMPLIED so libxml does not synthesise a document
         * skeleton; after translation only the sentinel's inner content is
         * serialised back. Multi-root fragments, void elements and UTF-8 are
         * preserved. Reuses the same detection/translation phases as full-page
         * processing, but WITHOUT the source-timestamp write and the
         * `tricot_after_translations` action (those belong to real page views).
         *
         * Fail-safe: the original string is returned untouched on any parse
         * failure.
         *
         * @since 3.8.0
         * @param string $html Raw HTML fragment.
         * @return string Translated fragment (or the original on any failure).
         */
        public function translate_html_fragment($html)
        {
            $this->maybe_resolve_ajax_language();

            if (!is_string($html) || trim($html) === '' || !extension_loaded('dom') || !$this->tricot->can_translate()) {
                return $html;
            }

            $previous_doc = $this->dom_content;
            $previous_nodes = $this->node_to_translate;
            $this->node_to_translate = array();

            $this->dom_content = new DOMDocument('1.0', 'UTF-8');
            libxml_use_internal_errors(true);
            $sentinel = 'tricot-fragment-root';
            $loaded = $this->dom_content->loadHTML(
                '<?xml encoding="UTF-8"><div id="' . $sentinel . '">' . $html . '</div>',
                LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED | LIBXML_SCHEMA_CREATE
            );
            libxml_clear_errors();

            $wrapper = $loaded ? $this->dom_content->getElementById($sentinel) : null;
            if (!$wrapper) {
                // Restore state and bail without touching the payload.
                $this->dom_content = $previous_doc;
                $this->node_to_translate = $previous_nodes;
                return $html;
            }

            // Honour notranslate blocks inside the fragment.
            $xpath = new DOMXPath($this->dom_content);
            $excluded = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " ' . TRICOT_NOTRANSLATE_CLASS . ' ")]', $wrapper);
            foreach ($excluded as $node) {
                $node->setAttribute(TRICOT_EXCLUDE_TRANSLATION, TRICOT_NOTRANSLATE_CLASS);
            }

            $this->search_translations($wrapper, 0);
            // Force the short API timeout: this runs inside an AJAX/JSON
            // response, a slow app must never block it.
            $this->tricot->api->prefer_short_timeout = true;
            $this->check_translations();
            $this->tricot->api->prefer_short_timeout = false;
            $this->apply_translations();

            $out = '';
            foreach ($wrapper->childNodes as $child) {
                $out .= $this->dom_content->saveHTML($child);
            }

            // Restore any outer processing state.
            $this->dom_content = $previous_doc;
            $this->node_to_translate = $previous_nodes;

            return ($out === '') ? $html : $out;
        }


        function search_head($head)
        {
            if (!isset($head)) {
                return;
            }
            $attrexclude = "";
            if (in_array($head->nodeName, self::SKIP_TAGS)) {
                return;
            }
            if ($head->hasChildNodes()) {
                $head->normalize();

                if (($attrexclude = $head->getAttribute(TRICOT_EXCLUDE_TRANSLATION)) && (strpos($attrexclude, TRICOT_NOTRANSLATE_CLASS) !== false)) return;
                $children = $head->childNodes;
                for ($counter = 0; $counter < $children->length; $counter++) {
                    $node = $children->item($children->length - ($counter + 1));
                    if (isset($node->tagName) && $node->tagName) {
                        if ($node->tagName == "meta") {
                            $property = $node->getAttribute("property");
                            if ($property) {
                                switch ($property) {
                                    case "og:image":
                                    case "og:image:secure_url":
                                    case "twitter:image":
                                        $value = $node->getAttribute("content");
                                        if ($value) {
                                            $this->node_to_translate[] = array("type" => "meta:image", "node" => $node, "value" => $value, "translated" => null);
                                        }
                                        break;
                                }
                            }
                        }
                    }
                }
            }


        }

        function search_translations($node, $n)
        {
            $attrexclude = "";
            if (in_array($node->nodeName, self::SKIP_TAGS)) {
                return;
            }

            //handle classic node

            if (isset($node->tagName) && $node->tagName) {

                if ($node->tagName == "a") {
                    $value = $node->getAttribute("href");

                    if ($value) {
                        $this->node_to_translate[] = array("type" => "link", "node" => $node, "value" => $value, "translated" => null);
                    }


                    $elementor_lightbox_title = $node->getAttribute("data-elementor-lightbox-title");
                    if ($elementor_lightbox_title !== '') {
                        if ($this->tricot->translate->can_translate_media_meta() && $this->tricot->current_language != $this->tricot->default_language) {
                            $image_url = $node->getAttribute("href");
                            if ($image_url !== '') {
                                $image_url = \preg_replace('/\-\d+x\d+\.(jpe?g|png|gif|webp)$/', '.$1', $value);
                                $attachment_id = $this->get_attachment_id_from_media_url($image_url);
                                if ($attachment_id) {
                                    $node->setAttribute("data-elementor-lightbox-title", $this->tricot->translate->get_media_meta_translation($attachment_id, 'title', $elementor_lightbox_title));
                                }
                            }
                        }
                    }

                }
                if ($node->tagName == "div") {

                    $data_content = $node->getAttribute("data-content");
                    if ($data_content) {
                        $this->node_to_translate[] = array("type" => "attr", "attr" => "data-content", "node" => $node, "value" => $data_content, "translated" => null);
                    }
                    $data_button_label = $node->getAttribute("data-button-label");
                    if ($data_button_label) {
                        $this->node_to_translate[] = array("type" => "attr", "attr" => "data-button-label", "node" => $node, "value" => $data_button_label, "translated" => null);
                    }
                }
                if ($node->tagName == "img") {

                    $value = $node->getAttribute("src");
                    if ($value) {
                        $this->node_to_translate[] = array("type" => "image", "node" => $node, "value" => $value, "translated" => null);
                    }
                    if ($this->tricot->translate->can_translate_media_meta() && $this->tricot->current_language != $this->tricot->default_language) {

                        $image_url = \preg_replace('/\-\d+x\d+\.(jpe?g|png|gif|webp)$/', '.$1', $value);
                        $attachment_id = $this->get_attachment_id_from_media_url($image_url);
                        if ($attachment_id) {
                            $alt = $node->getAttribute("alt");
                            if ($alt !== '') {
                                $node->setAttribute("alt", $this->tricot->translate->get_media_meta_translation($attachment_id, 'alt', $alt));
                            }
                            $title = $node->getAttribute("title");
                            if ($title !== '') {
                                $node->setAttribute("title", $this->tricot->translate->get_media_meta_translation($attachment_id, 'title', $title));
                            }

                        }
                    }
                }
                if ($node->tagName == "video") {
                    $value = $node->getAttribute("src");
                    if ($value) {
                        $this->node_to_translate[] = array("type" => "video", "node" => $node, "value" => $value, "translated" => null);
                    }
                }

                foreach ($this->get_media_attribute_translations($node) as $media_translation) {
                    $this->node_to_translate[] = $media_translation;
                }

                if ($node->tagName == "iframe") {
                    $value = $node->getAttribute("src");
                    if ($value) {
                        $this->node_to_translate[] = array("type" => "iframe", "node" => $node, "value" => $value, "translated" => null);
                    }
                }

                if ($node->tagName == "input") {
                    $type = $node->getAttribute("type");
                    $placeholder = $node->getAttribute("placeholder");
                    if ($placeholder) {
                        $this->node_to_translate[] = array("type" => "attr", "attr" => "placeholder", "node" => $node, "value" => $placeholder, "translated" => null);
                    }
                    /*
                    $arialabel = $node->getAttribute("aria-label");
                    if ($arialabel) {
                        $this->node_to_translate[] = array("type" => "attr", "attr" => "aria-label", "node" => $node, "value" => $arialabel, "translated" => null);
                    }
*/

                    switch ($type) {
                        case "button":
                        case "submit":
                            $value = $node->getAttribute("value");
                            if ($value) {
                                $this->node_to_translate[] = array("type" => "attr", "attr" => "value", "node" => $node, "value" => $value, "translated" => null);
                            }

                            break;
                    }

                }
                if ($node->tagName == "textarea") {
                    $type = $node->getAttribute("type");
                    $placeholder = $node->getAttribute("placeholder");
                    if ($placeholder) {
                        $this->node_to_translate[] = array("type" => "attr", "attr" => "placeholder", "node" => $node, "value" => $placeholder, "translated" => null);
                    }
                    return $node;
                }

                if ($this->should_translate_node_as_html($node)) {
                    $value = trim($this->get_inner_html($node));
                    $validate_value = trim(wp_strip_all_tags($value));

                    if (!empty($validate_value) && str_word_count($validate_value) > 0) {
                        $this->node_to_translate[] = array(
                                "type" => "innerHTML",
                                "translation_type" => "content-html",
                                "node" => $node,
                                "value" => $value,
                                "translated" => null,
                                "context" => trim($node->textContent)
                        );
                    }

                    return $node;
                }
            }

            if ($node->hasChildNodes()) {
                $node->normalize();

                if (($attrexclude = $node->getAttribute(TRICOT_EXCLUDE_TRANSLATION)) && (strpos($attrexclude, TRICOT_NOTRANSLATE_CLASS) !== false)) return;
                $children = $node->childNodes;
                for ($counter = 0; $counter < $children->length; $counter++) {
                    $child = $children->item($children->length - ($counter + 1));
                    $this->search_translations($child, $n++);
                }
            } elseif ($node->nodeType == XML_TEXT_NODE) {
                $params = [];
                $isdate = false;
                $value = $this->trim_HTML_string($node->nodeValue, $params, $isdate);
                $validate_value = $this->validate_HTML_string($value, $params);

                if (!empty($validate_value) && strlen(trim($validate_value)) && str_word_count($validate_value) > 0) {
                    if (isset($node->parentElement) && isset($node->parentElement->tagName) && in_array($node->parentElement->tagName, ["a", "strong", "em", "span", "b", "i", "code"])
                            && isset($node->parentElement->parentElement) && isset($node->parentElement->parentElement->tagName) && !in_array($node->parentElement->parentElement->tagName, ["body",])) {

                        $context = (isset($node->parentElement->parentElement) && isset($node->parentElement->parentElement->textContent) && !empty($node->parentElement->parentElement->textContent) && trim($node->parentElement->parentElement->textContent) !== trim($node->nodeValue)) ? trim($node->parentElement->parentElement->textContent) : "";
                    } else {
                        $context = (isset($node->parentElement) && isset($node->parentElement->textContent) && !empty($node->parentElement->textContent) && trim($node->parentElement->textContent) !== trim($node->nodeValue)) ? trim($node->parentElement->textContent) : "";
                    }
                    //$this->tricot->debug->log_debug("À TRADUIRE (" . str_word_count($value) . ")", ["value" => $value, "context" => $context], "dom-" . $n);

                    $this->node_to_translate[] = array("type" => "nodeValue", "node" => $node, "value" => $value, "translated" => null, "params" => $params, "context" => $context);
                } elseif ($isdate) {
                    $this->node_date[] = array("type" => "nodeValue", "node" => $node, "value" => $value, "params" => $params);
                }
            } elseif ($node->nodeType == XML_CDATA_SECTION_NODE) {
                return;
            }

            return $node;
        }

        function check_translations()
        {
            // Qui peut déclencher un envoi à l'App pour traduction automatique
            // des strings nouvellement détectées ?
            //
            // Historique : réservé aux admins (is_user_logged_in) et au crawler
            // Tricot. Conséquence : les strings rendues uniquement à des
            // visiteurs anonymes (ex : formulaires Gravity Forms / WPForms,
            // meta:title via SEO, blocs conditionnels) restaient bloquées en
            // base avec translated=NULL tant qu'un admin ne visitait pas la
            // page. Les utilisateurs voyaient le form en langue source.
            //
            // Par défaut, on autorise maintenant aussi les visiteurs anonymes :
            // la traduction se fait lors de la première visite publique de la
            // page, sans attendre un admin. Le coût supplémentaire est borné
            // (un appel API par page "fraîche" seulement — ensuite cache).
            //
            // Pour restaurer l'ancien comportement restrictif (admins + crawler
            // uniquement), définir dans wp-config.php :
            //   define('TRICOT_ADMIN_ONLY_AUTO_TRANSLATE', true);
            $admin_only = defined('TRICOT_ADMIN_ONLY_AUTO_TRANSLATE') && TRICOT_ADMIN_ONLY_AUTO_TRANSLATE;
            $is_trusted_caller = is_user_logged_in()
                    || (isset($_SERVER['HTTP_USER_AGENT']) && $_SERVER['HTTP_USER_AGENT'] === "Mozilla/5.0 (compatible; TricotCrawler/1.0;)");
            $send_to_translation = $this->tricot->translate->can_translate_source()
                    && ($admin_only ? $is_trusted_caller : true);
            $context = [];
            if ($this->node_to_translate) {
                // Document-order position of each text string on the page,
                // persisted with its location so exports can be sorted by
                // display order. node_to_translate is filled in DOM order by
                // search_translations().
                $position = 0;
                foreach ($this->node_to_translate as &$traduction) {
                    switch ($traduction["type"]) {
                        //
                        case "nodeValue":
                        case "attr":
                        case "innerHTML":
                            $translation_type = isset($traduction["translation_type"]) ? $traduction["translation_type"] : "content";
                            $position++;
                            $string_translate = $this->tricot->translate->string_translate($traduction["value"], $translation_type, !$send_to_translation, null, $position);
                            $traduction["translated"] = $string_translate["translated"];
                            $traduction["hash"] = $string_translate["hash"];
                            if (isset($traduction["context"]) && $traduction["context"]) {
                                $context[$string_translate["hash"]] = $traduction["context"];
                            }

                            break;
                        case "link":
                            $url_translate = $this->tricot->translate->url_translate($traduction["value"]);
                            $traduction["translated"] = $url_translate["translated"];
                            if ($this->tricot->editor->frontend_translator) {
                                if ($url_translate["type"] != "interne") {
                                    $traduction["node"]->setAttribute("tricot", "");
                                    $traduction["node"]->setAttribute("original", $traduction["value"]);
                                    $traduction["node"]->setAttribute("hash", $url_translate["hash"]);
                                }
                            }
                            break;
                        case "video":
                        case "iframe":
                            $url_translate = $this->tricot->translate->url_translate($traduction["value"]);
                            $traduction["translated"] = $url_translate["translated"];
                            // On préserve le hash pour que `apply_translations()`
                            // puisse poser les markers frontend-editor sur la
                            // node — sinon admin ne peut pas éditer l'URL en
                            // cliquant.
                            $traduction["hash"] = $url_translate["hash"];
                            break;
                        case "meta:image":
                        case "image":
                            $traduction["translated"] = $this->tricot->translate->media_translate($traduction["value"]);
                            break;
                        case "media-attr":
                            $traduction["translated"] = $this->translate_media_attribute_value($traduction);
                            break;
                    }
                }
            }

            if ($send_to_translation) {
                if ($this->tricot->translate->new_translations) {
                    $updated_translations = $this->tricot->api->send_translations($this->tricot->translate->new_translations, true, null, $context);
                    // Vider la file après envoi pour éviter un double envoi
                    // par le hook shutdown `flush_pending_translations()`.
                    $this->tricot->translate->new_translations = array();
                    if ($updated_translations) {
                        if ($this->node_to_translate) {
                            foreach ($this->node_to_translate as &$traduction) {
                                switch ($traduction["type"]) {
                                    case "nodeValue":
                                    case "innerHTML":
                                        $translation_type = isset($traduction["translation_type"]) ? $traduction["translation_type"] : "content";
                                        $string_translate = $this->tricot->translate->string_translate($traduction["value"], $translation_type, false);
                                        $traduction["translated"] = $string_translate["translated"];
                                        break;
                                }
                            }
                            unset($traduction);
                        }
                    }
                }
            }


        }

        function apply_translations()
        {
            if ($this->node_to_translate) {
                foreach ($this->node_to_translate as $traduction) {
                    if ($traduction["translated"] !== null) {
                        switch ($traduction["type"]) {
                            case "nodeValue":
                                $newNode = null;
                                if ($this->tricot->editor->frontend_translator) {
                                    $newNode = $this->dom_content->createElement('tricot');
                                    $newNode->setAttribute("hash", $traduction["hash"]);
                                }

                                $value = $traduction["node"]->nodeValue;
                                if ($traduction["translated"] !== null && $traduction["translated"]) {
                                    $found = 0;

                                    $value = $traduction["translated"];
                                    $value = html_entity_decode($value);
                                    if (isset($traduction["params"]) && $traduction["params"]) {
                                        foreach ($traduction["params"] as $i => $param) {
                                            $value = str_replace("{" . ($i + 1) . "}", $param, $value);
                                        }
                                    }
                                }

                                if ($this->tricot->editor->frontend_translator && $newNode) {
                                    $newNode->appendChild($this->dom_content->createTextNode($value));
                                    $nodeCass = "";
                                    if (substr($traduction["node"]->nodeValue, 0, 1) === " ") {
                                        $nodeCass .= " spacebefore";
                                    }
                                    if (substr($traduction["node"]->nodeValue, -1, 1) === " ") {
                                        $nodeCass .= " spaceafter";
                                    }
                                    if ($nodeCass) {
                                        $newNode->setAttribute("class", $nodeCass);
                                    }
                                    if ($NextSiblingReference = $traduction["node"]->nextSibling) {
                                        $traduction["node"]->parentNode->insertBefore($newNode, $NextSiblingReference);
                                    } else {
                                        $traduction["node"]->parentNode->appendChild($newNode);
                                    }

                                    $traduction["node"]->parentNode->removeChild($traduction["node"]);

                                } elseif ($traduction["translated"] !== null && $traduction["translated"]) {
                                    if (substr($traduction["node"]->nodeValue, 0, 1) === " ") {
                                        $value = " " . $value;
                                    }
                                    if (substr($traduction["node"]->nodeValue, -1, 1) === " ") {
                                        $value = $value . " ";
                                    }
                                    $traduction["node"]->nodeValue = $value;

                                }


                                break;
                            case "attr":
                                if ($traduction["translated"] !== null && $traduction["translated"]) {
                                    $traduction["node"]->setAttribute($traduction["attr"], $traduction["translated"]);

                                    if ($this->tricot->editor->frontend_translator) {
                                        $traduction["node"]->setAttribute("tricot-" . $traduction["attr"], $traduction["hash"]);
                                        $traduction["node"]->setAttribute("tricot-attr", $traduction["attr"]);
                                    }
                                }
                                break;
                            case "innerHTML":
                                if ($traduction["translated"] !== null && $traduction["translated"]) {
                                    $value = html_entity_decode($traduction["translated"], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                                    $value = $this->normalize_translated_html($value);
                                    $this->set_inner_html($traduction["node"], $value);
                                }
                                if ($this->tricot->editor->frontend_translator) {
                                    $traduction["node"]->setAttribute("data-tricot-editor", "html");
                                    $traduction["node"]->setAttribute("hash", $traduction["hash"]);
                                }
                                break;
                            case "link":
                                $traduction["node"]->setAttribute("href", $traduction["translated"]);
                                break;
                            case "video":
                            case "iframe":
                                $traduction["node"]->setAttribute("src", $traduction["translated"]);
                                // Marquage frontend editor depuis 3.6.8 :
                                // permet à l'admin d'éditer l'URL d'une
                                // vidéo / iframe traduite en cliquant
                                // dessus, comme pour les liens externes.
                                // L'éditeur JS reconnaît les attributs
                                // `tricot` + `original` + `hash` pour
                                // afficher le tooltip d'édition.
                                if ($this->tricot->editor->frontend_translator && !empty($traduction["hash"])) {
                                    $traduction["node"]->setAttribute("tricot", "");
                                    $traduction["node"]->setAttribute("original", $traduction["value"]);
                                    $traduction["node"]->setAttribute("hash", $traduction["hash"]);
                                }
                                break;
                            case "image":
                                // Ne remplacer src — et ne retirer srcset/sizes —
                                // QUE si l'image est RÉELLEMENT remplacée dans
                                // cette langue. Avant, srcset était retiré même
                                // quand l'image ne changeait pas : le navigateur
                                // retombait alors sur src et affichait des images
                                // plus petites en langue traduite (responsive cassé).
                                // @since 3.14.0
                                $image_replaced = ($traduction["translated"] !== null
                                    && $traduction["translated"] !== ''
                                    && $traduction["translated"] !== $traduction["value"]);

                                if ($image_replaced) {
                                    $traduction["node"]->setAttribute("src", $traduction["translated"]);
                                    // L'ancien srcset/sizes décrit les tailles de
                                    // l'image d'origine et ne correspond plus à la
                                    // nouvelle image. (Régénérer un srcset propre
                                    // pour l'image traduite reste un TODO.)
                                    $traduction["node"]->removeAttribute("srcset");
                                    $traduction["node"]->removeAttribute("sizes");
                                }

                                if ($this->tricot->editor->frontend_translator) {
                                    $image_url = \preg_replace('/\-\d+x\d+\.(jpe?g|png|gif)$/', '.$1', $traduction["value"]);
                                    $original_id = $this->get_attachment_id_from_media_url($image_url);

                                    if ($original_id) {
                                        $traduction["node"]->setAttribute("tricot", "");
                                        if (isset($this->tricot->translate->media_ids_translations[$original_id]) && isset($this->tricot->translate->media_ids_translations[$original_id]["tricot_id"])) {
                                            $traduction["node"]->setAttribute("tricot_id", $this->tricot->translate->media_ids_translations[$original_id]["tricot_id"]);
                                        }
                                        $traduction["node"]->setAttribute("original", $traduction["value"]);
                                        $traduction["node"]->setAttribute("original_id", $original_id);
                                        if ($traduction["translated"] && $traduction["translated"] != $traduction["value"]) {
                                            $translated_id = $this->get_attachment_id_from_media_url($traduction["translated"]);
                                            if ($original_id) {
                                                $traduction["node"]->setAttribute("translated_id", $translated_id);
                                            }
                                        }
                                    }
                                }

                                break;
                            case "meta:image":
                                $traduction["node"]->setAttribute("content", $traduction["translated"]);
                                break;
                            case "media-attr":
                                $traduction["node"]->setAttribute($traduction["attr"], $traduction["translated"]);
                                $this->apply_frontend_media_attributes($traduction);
                                break;
                        }
                    }

                }
            }


            if ($this->node_date) {
                foreach ($this->node_date as $traduction) {
                    switch ($traduction["type"]) {
                        case "nodeValue":
                            $value = $traduction["value"];
                            if (isset($traduction["params"]) && $traduction["params"]) {

                                foreach ($traduction["params"] as $i => $param) {
                                    $value = str_replace("{" . ($i + 1) . "}", $param, $value);
                                }
                            }
                            $traduction["node"]->nodeValue = str_replace($traduction["value"], $value, $traduction["node"]->nodeValue, $found);
                            if (!$found) {
                                $traduction["node"]->nodeValue = $value;
                            }
                    }
                }
            }
        }


        private
        function get_response_content_type()
        {

            foreach (headers_list() as $header) {
                if (stripos($header, 'Content-Type:') !== false) {
                    if (stripos($header, 'html') !== false) {
                        return "html";
                    } elseif (stripos($header, 'json') !== false) {
                        return "json";
                    }
                }
            }
            return false;
        }

        private
        function trim_HTML_string($string, &$params, &$isdate = false)
        {
            $i = 1;
            /*
            $string = preg_replace_callback('/([a-zA-Z0-9._-]+@[a-zA-Z0-9._-]+\.[a-zA-Z0-9_-]+)/', function ($m) use (&$i, &$params) {
                $params[] = $m[0];
                return '%' . ($i++) . '$s';
            }, $string);
            */
            /*
            $string = preg_replace_callback('/1?\(?([0-9]{3})\)?[-.\s]?([0-9]{3})[-.\s]?([0-9]{4})/', function ($m) use (&$i, &$params) {
                $params[] = $m[0];
                return '%' . ($i++) . '$s';
            }, $string);
            */
            $string = preg_replace_callback('/[:\s]([0-9]{3})[-.\s]([0-9]{3})[-.\s]?([0-9]{3})[.\s]/', function ($m) use (&$i, &$params) {
                $params[] = $m[0];
                return ' {' . ($i++) . '}';
            }, $string);

            $string = preg_replace_callback('/([a-zA-Z]{4})[\s]([0-9]{4})[\s]?([0-9]{4})/', function ($m) use (&$i, &$params) {
                $params[] = $m[0];
                return '{' . ($i++) . '}';
            }, $string);

            $string = preg_replace_callback('/([0-9]{4})[-.\s]([0-9]{4})[-.\s]?([0-9]{4})[-.\s]?([0-9]{4})/', function ($m) use (&$i, &$params) {
                $params[] = $m[0];
                return '{' . ($i++) . '}';
            }, $string);


            $date_formats = array(
                    'Y-m-d' => '/\d{4}[-\/]\d{1,2}[-\/]\d{1,2}/',
                    'd-m-Y' => '/\d{1,2}[-\/]\d{1,2}[-\/]\d{4}/',
                    'd/m/Y' => '/\d{1,2}\/\d{1,2}\/\d{4}/',
                    'm/d/Y' => '/\d{1,2}\/\d{1,2}\/\d{4}/',
                    'Y/m/d' => '/\d{4}\/\d{1,2}\/\d{1,2}/',
                    'd.m.Y' => '/\d{1,2}\.\d{1,2}\.\d{4}/',
                    'j F Y' => '/\d{1,2}\s+[a-zA-Zéû]+\s+\d{4}/',
                    'F j, Y' => '/[a-zA-Z]+\s+\d{1,2},?\s+\d{4}/',
            );
            foreach ($date_formats as $format => $regex_date) {
                $string = preg_replace_callback($regex_date, function ($m) use (&$i, &$params, &$isdate, $format) {
                    $date_en = $m[0];
                    if ($this->tricot->default_language == "fr") {
                        $month_fr = array('janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre');
                        $month_en = array("january", "february", "march", "april", "may", "june", "july", "august", "september", "october", "november", "december");
                        $date_en = str_replace($month_fr, $month_en, strtolower($date_en));
                    }
                    $datetime = strtotime($date_en);
                    if ($datetime) { // && date_i18n($format, $datetime) == $m[0]
                        $params[] = $this->tricot->tricot_date($datetime, $format);

                        $isdate = true;
                    } else {
                        $params[] = $m[0];
                    }

                    return '{' . ($i++) . '}';
                }, $string);

            }


            $string = preg_replace_callback('/\b(?:\d{1,2}[:hH]\d{2}(?:\s?(?:min|minutes))?|\d{1,2}[:hH]?(?:\s?(?:AM|PM|am|pm))|\d{1,2}\s?(?:h)(?:\s?\d{1,2})?)\b/', function ($m) use (&$i, &$params, &$isdate) {
                $time_short = str_replace(["h"], ":", strtolower($m[0]));
                $datetime = strtotime(date_i18n("Y-m-d") . " " . $time_short);
                if ($datetime) {
                    $params[] = $this->tricot->tricot_time($datetime);
                    $isdate = true;
                } else {
                    $params[] = $m[0];
                }

                return '{' . ($i++) . '}';

            }, $string);

            /*
            $string = preg_replace_callback('/([0-9]{4})/', function ($m) use (&$i, &$params) {
                if ((int)$m[0] >= 1000 && (int)$m[0] <= 3000) {
                    $params[] = $m[0];
                    $this->tricot->debug->log_debug("IS YEAR?????", $m, "dom");
                    return '%' . ($i++) . '$d';
                } else {
                    $params[] = $m[0];
                }
            }, $string);
            */
            //  if ($params) {
            //  $this->tricot->debug->log_debug("IS ?????", [$params, "date" => $isdate, "string" => $string], "dom");

            // }


            // $node["params"] = $params;

            // --- Masque générique des nombres restants (compteurs, montants,
            // temps relatifs…). Sans ça, « 3 commentaires » et « 5 commentaires »
            // étaient deux chaînes distinctes : chaque valeur partait en
            // traduction (crédits) et s'accumulait en base. On neutralise le
            // nombre en {n} — une seule chaîne à traduire quelle que soit la
            // valeur — et on restaure le vrai nombre à l'affichage via $params
            // (même contrat que les masques date/heure ci-dessus). Couvre aussi
            // le churn numérique des temps relatifs : « il y a {n} jours »,
            // « {n} days ago ».
            //
            // Prudence (lookbehind/lookahead) :
            //   - on ne touche pas aux nombres collés à des lettres (3D, MP3,
            //     H264…), qui portent un sens ;
            //   - on ne re-masque pas les placeholders {n} déjà posés par les
            //     masques précédents.
            // Les décimaux / séparateurs (4,5 — 10,000 — 3.12.1) sont traités
            // en premier pour rester groupés en un seul placeholder.
            $string = preg_replace_callback('/(?<![\p{L}\d{])\d+(?:[.,]\d+)+(?![\p{L}\d}])/u', function ($m) use (&$i, &$params) {
                $params[] = $m[0];
                return '{' . ($i++) . '}';
            }, $string);

            $string = preg_replace_callback('/(?<![\p{L}\d{])\d+(?![\p{L}\d}])/u', function ($m) use (&$i, &$params) {
                $params[] = $m[0];
                return '{' . ($i++) . '}';
            }, $string);

            $search = array(
                    '/\>[^\S ]+/s',     // strip whitespaces after tags, except space
                    '/[^\S ]+\</s',     // strip whitespaces before tags, except space
                    '/(\s)+/s'
            );

            $replace = array(
                    '>',
                    '<',
                    '\\1'
            );

            $content = preg_replace($search, $replace, $string);

            $content = trim($content);

            return $content;
        }

        private function restore_escaped_unified_html_wrappers()
        {
            $xpath = new DOMXPath($this->dom_content);
            $text_nodes = $xpath->query("//text()[contains(., 'data-tricot-unified') and (contains(., '<span') or contains(., '<div'))]");

            if (!$text_nodes || $text_nodes->length === 0) {
                return;
            }

            foreach ($text_nodes as $text_node) {
                if (!($text_node instanceof DOMText) || !$text_node->parentNode) {
                    continue;
                }

                $raw_html = trim((string)$text_node->nodeValue);
                if (!$this->is_escaped_unified_wrapper_string($raw_html)) {
                    continue;
                }

                $fragment = $this->dom_content->createDocumentFragment();
                if (@$fragment->appendXML($raw_html)) {
                    $text_node->parentNode->replaceChild($fragment, $text_node);
                    continue;
                }

                $wrapper = new DOMDocument('1.0', 'UTF-8');
                libxml_use_internal_errors(true);
                $wrapper->loadHTML('<?xml encoding="UTF-8"><div id="tricot-restored-wrapper">' . $raw_html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
                libxml_clear_errors();

                $container = $wrapper->getElementById('tricot-restored-wrapper');
                if (!$container) {
                    continue;
                }

                while ($container->firstChild) {
                    $text_node->parentNode->insertBefore($this->dom_content->importNode($container->firstChild, true), $text_node);
                    $container->removeChild($container->firstChild);
                }

                $text_node->parentNode->removeChild($text_node);
            }
        }

        private function is_escaped_unified_wrapper_string($value)
        {
            if (!is_string($value) || $value === '') {
                return false;
            }

            if (strpos($value, 'data-tricot-unified') === false || strpos($value, 'tricot-translate-html') === false) {
                return false;
            }

            return (bool)preg_match('/^<(span|div)\b[^>]*data-tricot-unified=(["\'])1\2[^>]*>.*<\/\1>$/is', $value);
        }


        private function validate_HTML_string($string, &$params)
        {
            if ($params) {
                foreach ($params as $i => $param) {

                    $string = str_replace("{" . ($i + 1) . "}", "", $string);
                }
            }

            return $string;
        }

        private function should_translate_node_as_html($node)
        {
            if (!($node instanceof DOMElement)) {
                return false;
            }

            if (!$node->hasChildNodes()) {
                return false;
            }

            $attrexclude = $node->getAttribute(TRICOT_EXCLUDE_TRANSLATION);
            if ($attrexclude && strpos($attrexclude, TRICOT_NOTRANSLATE_CLASS) !== false) {
                return false;
            }

            $classes = apply_filters('tricot_translate_as_html_classes', self::ATOMIC_HTML_CLASSES, $node, $this);
            if (!is_array($classes) || empty($classes)) {
                return false;
            }

            foreach ($classes as $class_name) {
                $class_name = trim((string)$class_name);
                if ($class_name !== '' && $this->node_has_class($node, $class_name)) {
                    return true;
                }
            }

            if ($node->hasAttribute('data-tricot-unified') && $node->getAttribute('data-tricot-unified') === '1') {
                return true;
            }

            if ($this->should_translate_inline_styled_text_as_html($node)) {
                return true;
            }

            return (bool)apply_filters('tricot_translate_node_as_html', false, $node, $this);
        }

        private function should_translate_inline_styled_text_as_html($node)
        {
            // Kill-switch admin : si l'option est désactivée, on ne fait
            // jamais de regroupement automatique. Chaque élément inline
            // stylé est alors traduit séparément. Utile quand un thème ou
            // un builder produit beaucoup de structures où le regroupement
            // casse plus qu'il n'aide.
            if (!get_option('tricot_group_formatted_sentences', true)) {
                return false;
            }

            if (!($node instanceof DOMElement) || !$node->hasChildNodes()) {
                return false;
            }

            $text_content = trim(wp_strip_all_tags($node->textContent));
            if ($text_content === '' || str_word_count($text_content) === 0) {
                return false;
            }

            // PROSE vs STRUCTURE : l'heuristique « texte avec style inline »
            // est conçue pour préserver le contexte d'une PHRASE dont un
            // mot a un style particulier (ex. « Bienvenue chez <span
            // style=color:red>Tricot</span> aujourd'hui »). Le signal
            // distinctif d'une phrase est la présence d'au moins un
            // **nœud texte direct** entre ou autour des éléments inline.
            //
            // Sans ce check, l'heuristique attrape aussi des widgets
            // structurels (prix, stats, compteurs) composés uniquement de
            // `<span>` l'un après l'autre, où fragmenter donne un meilleur
            // résultat que d'envoyer le tout au traducteur (qui peut
            // réordonner les tokens ou modifier les chiffres).
            //
            // Exemple type du problème : un widget de prix Nectar/Salient
            //   <div><span>15</span><span style="font-size:0.4em">$ / mois</span></div>
            // Aucun texte direct dans le <div> → structure, pas prose
            // → ne pas unifier, laisser fragmenter.
            if (!$this->has_direct_nonempty_text_node($node)) {
                return false;
            }

            $has_inline_style = false;
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    if (!$this->node_is_inline_text_container($child)) {
                        return false;
                    }

                    if ($this->node_or_descendants_have_style_attribute($child)) {
                        $has_inline_style = true;
                    }
                }
            }

            return $has_inline_style;
        }

        /**
         * True si le nœud a au moins un nœud enfant de type TEXT_NODE
         * dont le contenu (après trim) n'est pas vide. Sert à distinguer
         * une PHRASE (texte entrecoupé d'éléments inline) d'une
         * STRUCTURE (éléments seulement, pas de prose).
         *
         * @since 3.6.2
         */
        private function has_direct_nonempty_text_node($node)
        {
            if (!($node instanceof DOMElement) || !$node->hasChildNodes()) {
                return false;
            }
            foreach ($node->childNodes as $child) {
                if ($child->nodeType === XML_TEXT_NODE
                        && trim((string)$child->nodeValue) !== '') {
                    return true;
                }
            }
            return false;
        }

        private function node_is_inline_text_container($node)
        {
            if (!($node instanceof DOMElement)) {
                return true;
            }

            if (!in_array(strtolower($node->tagName), self::INLINE_TEXT_TAGS, true)) {
                return false;
            }

            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && !$this->node_is_inline_text_container($child)) {
                    return false;
                }
            }

            return true;
        }

        private function node_or_descendants_have_style_attribute($node)
        {
            if (!($node instanceof DOMElement)) {
                return false;
            }

            if ($node->hasAttribute('style') && trim((string)$node->getAttribute('style')) !== '') {
                return true;
            }

            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && $this->node_or_descendants_have_style_attribute($child)) {
                    return true;
                }
            }

            return false;
        }

        private function node_has_class($node, $class_name)
        {
            $classes = ' ' . trim((string)$node->getAttribute('class')) . ' ';
            return strpos($classes, ' ' . $class_name . ' ') !== false;
        }

        private function get_inner_html($node)
        {
            $html = '';

            foreach ($node->childNodes as $child) {
                $html .= $this->dom_content->saveHTML($child);
            }

            return $html;
        }

        private function set_inner_html($node, $html)
        {
            while ($node->firstChild) {
                $node->removeChild($node->firstChild);
            }

            $fragment = $this->dom_content->createDocumentFragment();
            $html = $this->normalize_translated_html($html);

            if ($html !== '' && @$fragment->appendXML($html)) {
                $node->appendChild($fragment);
                return;
            }

            $wrapper = new DOMDocument('1.0', 'UTF-8');
            libxml_use_internal_errors(true);
            $wrapper->loadHTML('<?xml encoding="UTF-8"><div id="tricot-html-wrapper">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            libxml_clear_errors();

            $container = $wrapper->getElementById('tricot-html-wrapper');
            if (!$container) {
                $node->appendChild($this->dom_content->createTextNode($html));
                return;
            }

            while ($container->firstChild) {
                $node->appendChild($this->dom_content->importNode($container->firstChild, true));
                $container->removeChild($container->firstChild);
            }
        }

        private function normalize_translated_html($html)
        {
            $html = (string)$html;

            $html = preg_replace('/<tricot-br\s*\/>/i', '<br/>', $html);
            $html = preg_replace('/<tricot-br>\s*<\/tricot-br>/i', '<br/>', $html);
            $html = preg_replace('/<tricot-br>/i', '<br/>', $html);
            $html = preg_replace('/<\/tricot-br>/i', '', $html);
            $html = preg_replace('/<br\s*>/i', '<br/>', $html);

            return $html;
        }

        private function style_contains_media_background($style)
        {
            return !empty($this->extract_background_image_urls($style));
        }

        private function extract_background_image_urls($style)
        {
            $style = (string)$style;
            $urls = array();

            if (!preg_match_all('/(?:^|;)\s*background(?:-image)?\s*:\s*([^;]+)/i', $style, $background_matches)) {
                return $urls;
            }

            foreach ($background_matches[1] as $background_value) {
                if (!preg_match_all('/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i', $background_value, $url_matches)) {
                    continue;
                }

                foreach ($url_matches[2] as $url) {
                    $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($url === '' || strpos($url, 'data:') === 0) {
                        continue;
                    }

                    $urls[] = $url;
                }
            }

            return array_values(array_unique($urls));
        }

        private function translate_style_media_backgrounds($style)
        {
            $translated_style = (string)$style;

            foreach ($this->extract_background_image_urls($style) as $url) {
                $translated_url = $this->tricot->translate->media_translate($url);
                if ($translated_url && $translated_url !== $url) {
                    $translated_style = str_replace($url, $translated_url, $translated_style);
                }
            }

            return $translated_style;
        }

        private function apply_frontend_media_attributes($traduction)
        {
            if (!$this->tricot->editor->frontend_translator) {
                return;
            }

            $original_url = isset($traduction['media_original']) ? $traduction['media_original'] : '';
            if (empty($original_url)) {
                return;
            }

            $original_id = $this->get_attachment_id_from_media_url($original_url);
            if (!$original_id) {
                return;
            }

            $translated_url = !empty($traduction["translated"])
                    ? $this->extract_media_url_from_attribute($traduction["attr"], $traduction["translated"])
                    : '';

            $node = $traduction["node"];
            $node->setAttribute("tricot-media", $traduction["attr"]);
            $node->setAttribute("tricot", "");
            $node->setAttribute("tricot-media-original-url", $original_url);
            $node->setAttribute("tricot-media-translated-url", $translated_url ? $translated_url : $original_url);
            $node->setAttribute("original", $original_url);
            $node->setAttribute("original_id", $original_id);

            if (isset($this->tricot->translate->media_ids_translations[$original_id]["tricot_id"])) {
                $node->setAttribute("tricot_id", $this->tricot->translate->media_ids_translations[$original_id]["tricot_id"]);
            }

            if ($translated_url && $translated_url !== $original_url) {
                $translated_id = $this->get_attachment_id_from_media_url($translated_url);
                if ($translated_id) {
                    $node->setAttribute("translated_id", $translated_id);
                }
            } else {
                $node->removeAttribute("translated_id");
            }
        }

        private function get_media_attribute_translations($node)
        {
            $translations = array();

            if (!$node->hasAttributes()) {
                return $translations;
            }

            foreach ($node->attributes as $attribute) {
                $attribute_name = $attribute->nodeName;
                $attribute_value = $attribute->nodeValue;
                if (!$attribute_value) {
                    continue;
                }

                $media_url = $this->extract_media_url_from_attribute($attribute_name, $attribute_value);
                if (!$media_url) {
                    continue;
                }

                $translations[] = array(
                        "type" => "media-attr",
                        "attr" => $attribute_name,
                        "node" => $node,
                        "value" => $attribute_value,
                        "translated" => null,
                        "media_original" => $media_url
                );
            }

            return $translations;
        }

        private function extract_media_url_from_attribute($attribute_name, $attribute_value)
        {
            $attribute_name = strtolower((string)$attribute_name);
            $attribute_value = (string)$attribute_value;

            if ($attribute_name === 'style') {
                $urls = $this->extract_background_image_urls($attribute_value);
                return !empty($urls) ? $urls[0] : null;
            }

            if (!$this->is_media_attribute_name($attribute_name)) {
                return null;
            }

            foreach ($this->extract_urls_from_text($attribute_value) as $url) {
                if ($this->get_attachment_id_from_media_url($url)) {
                    return $url;
                }
            }

            return null;
        }

        private function is_media_attribute_name($attribute_name)
        {
            return (bool)preg_match('/(?:^|[-_:])(bg|background|image|img|parallax)(?:[-_:]|$)/i', (string)$attribute_name);
        }

        private function extract_urls_from_text($text)
        {
            $text = (string)$text;
            $urls = array();

            if (preg_match_all('/url\(\s*([\'\"]?)([^\'\")]+)\1\s*\)/i', $text, $url_matches)) {
                foreach ($url_matches[2] as $url) {
                    $urls[] = $url;
                }
            }

            if (preg_match_all('#https?://[^\s"\')]+#i', $text, $plain_matches)) {
                foreach ($plain_matches[0] as $url) {
                    $urls[] = $url;
                }
            }

            $normalized = array();
            foreach ($urls as $url) {
                $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($url === '' || strpos($url, 'data:') === 0) {
                    continue;
                }
                $normalized[] = $url;
            }

            return array_values(array_unique($normalized));
        }

        private function translate_media_attribute_value($traduction)
        {
            $original_value = isset($traduction["value"]) ? (string)$traduction["value"] : '';
            $original_url = isset($traduction["media_original"]) ? (string)$traduction["media_original"] : '';

            if ($original_url === '') {
                return $original_value;
            }

            $translated_url = $this->tricot->translate->media_translate($original_url);

            if (!$translated_url || $translated_url === $original_url) {
                return $original_value;
            }

            return str_replace($original_url, $translated_url, $original_value);
        }

        private static $attachment_id_cache = array();

        private function get_attachment_id_from_media_url($url)
        {
            $url = trim(html_entity_decode((string)$url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($url === '' || strpos($url, 'data:') === 0) {
                return 0;
            }

            if (isset(self::$attachment_id_cache[$url])) {
                return self::$attachment_id_cache[$url];
            }

            $url_without_query = preg_replace('/([?#]).*$/', '', $url);
            $normalized_url = preg_replace('/\-\d+x\d+\.(jpe?g|png|gif|webp|avif)$/i', '.$1', $url_without_query);
            $attachment_id = attachment_url_to_postid($normalized_url);

            if (!$attachment_id) {
                $attachment_id = attachment_url_to_postid($url_without_query);
            }

            self::$attachment_id_cache[$url] = (int)$attachment_id;
            return self::$attachment_id_cache[$url];
        }


    }
}
