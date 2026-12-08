<?php
/**
 * SEO Generator Class
 *
 * @package RuxoSEO\Generators
 * @since 16.1.0
 */

namespace RuxoSEO\Generators;

use RuxoSEO\API\AI_Factory;
use RuxoSEO\Includes\Logger;
use RuxoSEO\Security\Sanitizer;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * SEO Generator class
 *
 * Generates SEO-optimized titles and descriptions using OpenAI
 */
class SEO_Generator
{
    /**
     * AI Provider instance
     *
     * @var object
     */
    private $openai;

    /**
     * Sanitizer instance
     *
     * @var Sanitizer
     */
    private $sanitizer;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->openai = AI_Factory::get_provider();
        $this->sanitizer = new Sanitizer();
    }

    /**
     * Generate SEO content for post/page/product
     *
     * @param int $post_id Post ID
     * @param array $options Generation options (what to generate)
     * @return array SEO data (title, description)
     * @throws \Exception If generation fails
     */
    public function generate($post_id, $options = [])
    {
        $post = get_post($post_id);
        if (!$post) {
            throw new \Exception('Postarea nu există.');
        }

        // Route based on type
        if ($post->post_type === 'product') {
            return $this->generate_product_seo($post_id, $options);
        } else {
            return $this->generate_post_seo($post);
        }
    }

    /**
     * Generate SEO for Product (legacy wrapper)
     */
    private function generate_product_seo($product_id, $options = [])
    {
        $product = wc_get_product($product_id);

        if (!$product)
            throw new \Exception('Produs invalid.');

        // Gather product data
        $product_data = $this->gather_product_data($product);

        // Generate with OpenAI
        $prompt = $this->build_seo_prompt($product_data, $options);

        return $this->execute_openai($prompt, $product_data);
    }

    /**
     * Generate SEO for Post/Page
     */
    private function generate_post_seo($post)
    {
        $content = $post->post_content;

        // 1. Elementor Compatibility: Extract content from page builder JSON meta
        $elementor_data = get_post_meta($post->ID, '_elementor_data', true);
        if (!empty($elementor_data)) {
            $elementor_content = $this->extract_elementor_text($elementor_data);
            if (!empty($elementor_content)) {
                $content .= "\n" . $elementor_content;
            }
        }

        // 2. Divi Compatibility: Strip shortcode tags but keep content
        if (strpos($content, '[et_pb_') !== false) {
            $content = strip_shortcodes($content);
        }

        // 3. ACF Scanning: Check for ACF fields if function exists
        if (function_exists('get_fields')) {
            $acf_fields = get_fields($post->ID);
            if (!empty($acf_fields)) {
                $acf_content = $this->extract_acf_text($acf_fields);
                if (!empty($acf_content)) {
                    $content .= "\n" . $acf_content;
                }
            }
        }

        $data = [
            'id' => $post->ID,
            'title' => $this->sanitizer->sanitize_for_prompt($post->post_title, 200),
            'content' => $this->sanitizer->sanitize_for_prompt(wp_strip_all_tags($content), 3000),
            'excerpt' => $this->sanitizer->sanitize_for_prompt($post->post_excerpt, 1000),
            'type' => $post->post_type
        ];

        if (empty($data['content'])) {
            throw new \Exception('Conținutul este gol. Scrie ceva înainte de a genera SEO.');
        }

        $prompt = $this->build_post_prompt($data);

        // Execute OpenAI
        try {
            $result = $this->openai->call_with_retry($prompt);
            if (!$result['success'])
                throw new \Exception($result['error']);

            $seo = $this->parse_seo_response($result['content']);
            return $this->validate_seo_data($seo);
        } catch (\Throwable $e) {
            // Fallback
            return [
                'title' => substr($data['title'], 0, 60),
                'description' => substr($data['content'], 0, 155) . '...',
                'focus_keyword' => '',
                'tags' => ''
            ];
        }
    }

    /**
     * Helper to execute OpenAI for products
     */
    private function execute_openai($prompt, $product_data)
    {
        try {
            $result = $this->openai->call_with_retry($prompt);

            if (!$result['success']) {
                Logger::error('AI call failed: ' . $result['error']);
                throw new \Exception($result['error']);
            }

            $response = $result['content'];

            // LOG: raw AI response (primele 1000 caractere)
            Logger::debug('AI raw response (' . strlen($response) . ' chars): ' . substr($response, 0, 1000));

            // Parse response
            $seo_data = $this->parse_seo_response($response);

            // LOG: rezultatul parse-ului
            Logger::debug('Parsed long_desc length: ' . strlen($seo_data['long_desc'] ?? ''));
            Logger::debug('JSON parse error: ' . json_last_error_msg());

            // Validate
            $seo_data = $this->validate_seo_data($seo_data);

            return $seo_data;

        } catch (\Throwable $e) {
            Logger::error('Exception, using fallback: ' . $e->getMessage());
            // Fallback to template-based generation
            return $this->generate_fallback($product_data);
        }
    }

    /**
     * Generate SEO content for category
     *
     * @param WP_Term|array $term Category term object or array ['name' => '...', 'description' => '...']
     * @return array SEO data
     */
    public function generate_category_seo($term)
    {
        if (is_object($term)) {
            $name = $term->name;
            $description = wp_strip_all_tags(term_description($term->term_id));
        } else {
            $name = isset($term['name']) ? $term['name'] : '';
            $description = isset($term['description']) ? $term['description'] : '';
        }

        $name = $this->sanitizer->sanitize_for_prompt($name, 200);
        $description = $this->sanitizer->sanitize_for_prompt($description, 3000);

        if (empty($name)) {
            throw new \Exception('Numele categoriei este necesar.');
        }

        // Build prompt
        $prompt = $this->build_category_prompt($name, $description);

        try {
            $result = $this->openai->call_with_retry($prompt);

            if (!$result['success']) {
                throw new \Exception($result['error']);
            }

            // Parse response
            return $this->parse_category_response($result['content']);

        } catch (\Throwable $e) {
            // Fallback
            return [
                'title' => $name . ' - Produse',
                'description' => 'Vezi gama noastra de ' . $name . '.',
                'focus_keyword' => $name,
                'google_taxonomy_search' => $name
            ];
        }
    }

    /**
     * Gather product data
     *
     * @param \WC_Product $product Product object
     * @return array Product data
     */
    private function gather_product_data($product)
    {
        // Get category IDs and Names
        $cat_ids = $product->get_category_ids();
        $cat_names = [];
        foreach ($cat_ids as $id) {
            $term = get_term($id, 'product_cat');
            if ($term && !is_wp_error($term)) {
                $cat_names[] = $term->name;
            }
        }

        // Pregătim link-ul categoriei principale (URL + tag <a> gata de inserat)
        $cat_link      = '';
        $cat_link_html = '';
        $cat_description = '';
        if (!empty($cat_ids)) {
            $first_cat_url  = get_term_link($cat_ids[0], 'product_cat');
            $first_cat_name = !empty($cat_names) ? $cat_names[0] : '';
            if (!is_wp_error($first_cat_url) && $first_cat_name) {
                $cat_link      = $first_cat_url;
                $cat_link_html = '<a href="' . esc_url($first_cat_url) . '">' . esc_html($first_cat_name) . '</a>';
            }

            // Descrierea categoriei principale: preferăm descrierea SEO generată
            // de plugin (_ruxoseo_description), altfel descrierea standard WordPress.
            $seo_cat_desc = get_term_meta($cat_ids[0], '_ruxoseo_description', true);
            $raw_cat_desc = !empty($seo_cat_desc) ? $seo_cat_desc : term_description($cat_ids[0]);
            $raw_cat_desc = wp_strip_all_tags((string) $raw_cat_desc);
            if (!empty($raw_cat_desc)) {
                $cat_description = $this->sanitizer->sanitize_for_prompt($raw_cat_desc, 800);
            }
        }

        return [
            'id'                => $product->get_id(),
            'name'              => $this->sanitizer->sanitize_for_prompt($product->get_name(), 200),
            // FIX 1: lunga descriere existentă trimisă în prompt ca bază de reescriere
            'description'       => $this->sanitizer->sanitize_for_prompt($product->get_description(), 3000), // HTML păstrat — AI înțelege structura
            'short_description' => $this->sanitizer->sanitize_for_prompt(wp_strip_all_tags($product->get_short_description()), 1000), // plain text ok pentru scurt
            'price'             => $product->get_price(),
            'regular_price'     => $product->get_regular_price(),
            'sale_price'        => $product->get_sale_price(),
            'category_ids'      => $cat_ids,
            'categories'        => $cat_names,
            'cat_link'          => $cat_link,       // URL categoria principală
            'cat_link_html'     => $cat_link_html,  // <a href="...">Categorie</a> gata de inserat
            'cat_description'   => $cat_description, // descrierea categoriei principale (context semantic)
            'tags'              => wp_get_post_terms($product->get_id(), 'product_tag', ['fields' => 'names']),
            'attributes'        => $this->get_product_attributes($product),
            'sku'               => $product->get_sku(),
            'stock_status'      => $product->get_stock_status(),
        ];
    }

    /**
     * Get product attributes
     *
     * @param \WC_Product $product Product object
     * @return array Attributes
     */
    private function get_product_attributes($product)
    {
        $attributes = [];

        foreach ($product->get_attributes() as $attribute) {
            if ($attribute->is_taxonomy()) {
                $terms = wp_get_post_terms($product->get_id(), $attribute->get_name(), ['fields' => 'names']);
                $val = implode(', ', $terms);
            } else {
                $val = implode(', ', (array) $attribute->get_options());
            }
            $attributes[$attribute->get_name()] = $this->sanitizer->sanitize_for_prompt($val, 500);
        }

        return $attributes;
    }

    /**
     * Build SEO prompt for OpenAI
     *
     * @param array $product_data Product data
     * @return string Prompt
     */
    private function build_seo_prompt($product_data, $options = [])
    {
        // Default options (legacy)
        if (empty($options)) {
            $options = ['title', 'desc', 'keyword', 'tags', 'short_desc', 'long_desc'];
        }

        // Get Global Settings
        $language      = get_option('ruxoseo_global_language', 'ro');
        $tone          = get_option('ruxoseo_global_tone', 'professional');
        $store_context = get_option('ruxoseo_store_context', '');
        $custom_instr  = get_option('ruxoseo_custom_instructions', '');
        $example_desc  = get_option('ruxoseo_example_description', '');
        $lang_name     = ($language === 'ro') ? 'Română' : 'English';

        $cat_link_instruction = '';
        if (!empty($product_data['cat_link']) && !empty($product_data['categories'])) {
            $cat_name = $product_data['categories'][0];
            $cat_url  = $product_data['cat_link'];
            $cat_link_instruction = "Include natural în text linkul: <a href=\"{$cat_url}\">{$cat_name}</a>";
        }

        // ── Pregătim datele produsului ────────────────────────────────────────────
        $product_name  = $product_data['name'];
        $product_price = $product_data['price'] ? $product_data['price'] . ' RON' : '';
        $product_cats  = !empty($product_data['categories']) ? implode(', ', $product_data['categories']) : '';
        $product_sku   = !empty($product_data['sku']) ? $product_data['sku'] : '';

        // Atribute formatate: "Material: Bumbac | Culoare: Roșu | Greutate: 120kg"
        $attrs_text = '';
        if (!empty($product_data['attributes'])) {
            $attr_parts = [];
            foreach ($product_data['attributes'] as $key => $val) {
                $label = ucfirst(trim(str_replace(['pa_', '_', '-'], ['', ' ', ' '], $key)));
                $v     = is_array($val) ? implode(', ', $val) : $val;
                if (!empty($v)) $attr_parts[] = "{$label}: {$v}";
            }
            $attrs_text = implode(' | ', $attr_parts);
        }

        $existing_desc  = !empty($product_data['description']) ? $product_data['description'] : '';
        $existing_short = !empty($product_data['short_description']) ? wp_strip_all_tags($product_data['short_description']) : '';
        $has_desc       = !empty(trim(wp_strip_all_tags($existing_desc)));

        // ── PROMPT ───────────────────────────────────────────────────────────────
        //
        // Structură: ROLUL AI → DATELE BRUTE ALE PRODUSULUI → CE SĂ FACĂ → FORMAT
        // Datele produsului sunt prezentate PRIMELE, înainte de orice instrucțiuni,
        // astfel AI-ul le procesează și le înțelege în profunzime înainte să scrie.

        $prompt  = "Ești un specialist SEO cu 10 ani experiență în ecommerce.\n";
        $prompt .= "Misiunea ta: analizează produsul de mai jos și creează conținut SEO profesional\n";
        $prompt .= "care să ajute clienții să înțeleagă produsul și să-l găsească pe Google.\n";
        $prompt .= "Limba: {$lang_name}. Ton: {$tone}.\n";
        if (!empty($store_context)) {
            $prompt .= "Context magazin: {$store_context}\n";
        }

        // ── Instrucțiuni personalizate ale utilizatorului (prioritate maximă) ────
        if (!empty(trim($custom_instr))) {
            $prompt .= "\n=== INSTRUCȚIUNI OBLIGATORII DE LA PROPRIETARUL MAGAZINULUI ===\n";
            $prompt .= "Acestea sunt regulile pe care TREBUIE să le respecți la generare, fără excepție:\n";
            $prompt .= $custom_instr . "\n";
            $prompt .= "=== (respectă fiecare regulă de mai sus) ===\n";
        }

        // ── Exemplu de stil (few-shot): AI-ul imită stilul, nu conținutul ────────
        if (!empty(trim($example_desc))) {
            $example_clean = $this->sanitizer->sanitize_for_prompt(wp_strip_all_tags($example_desc), 2500);
            $prompt .= "\n=== EXEMPLU DE STIL (model de referință) ===\n";
            $prompt .= "Mai jos este o descriere care reprezintă stilul dorit. Imită TONUL, ritmul frazelor,\n";
            $prompt .= "modul de a prezenta beneficiile și structura — dar NU copia conținutul. Produsul de mai jos\n";
            $prompt .= "este diferit; aplică doar felul de a scrie.\n";
            $prompt .= "--- START EXEMPLU ---\n";
            $prompt .= $example_clean . "\n";
            $prompt .= "--- END EXEMPLU ---\n";
        }

        // ── Date brute produs — AI le analizează înainte să scrie ────────────────
        $prompt .= "\n=== PRODUS DE ANALIZAT ===\n";
        $prompt .= "Nume: {$product_name}\n";
        if ($product_price) $prompt .= "Preț: {$product_price}\n";
        if ($product_cats)  $prompt .= "Categorie: {$product_cats}\n";
        if (!empty($product_data['cat_description'])) {
            $prompt .= "Despre categorie (context): {$product_data['cat_description']}\n";
        }
        if ($product_sku)   $prompt .= "SKU: {$product_sku}\n";
        if ($attrs_text)    $prompt .= "Specificații: {$attrs_text}\n";
        if ($existing_short) $prompt .= "Descriere scurtă: {$existing_short}\n";

        if ($has_desc) {
            $prompt .= "\nDescriere existentă (informații sursă — citește-o cu atenție):\n";
            $prompt .= substr($existing_desc, 0, 8000) . "\n";
        }

        // ── Reguli SEO obligatorii (aliniate cu checklist-ul Analiză SEO) ────────
        $prompt .= "\n=== REGULI SEO OBLIGATORII (respectă-le pentru un scor SEO maxim) ===\n";
        $prompt .= "Conținutul generat va fi analizat automat de un checklist SEO. Respectă:\n";
        $prompt .= "1. Cuvântul cheie principal TREBUIE să apară în: titlul SEO (cât mai la început), meta descriere, primul paragraf al descrierii, și în cel puțin un subtitlu <h2> sau <h3>.\n";
        $prompt .= "2. Densitatea cuvântului cheie: folosește-l natural, de 0.5%–2.5% din text (nici prea rar, nici keyword stuffing).\n";
        $prompt .= "3. Titlul SEO: max 60 caractere, cu keyword-ul la început. Include, dacă e natural, un număr sau un cuvânt cu impact (Ghid, Complet, Top).\n";
        $prompt .= "4. Meta descriere: max 155 caractere, include keyword-ul și un call-to-action.\n";
        $prompt .= "5. Descrierea lungă: minim 600 cuvinte pentru un scor bun, structurată cu <h2>/<h3>, paragrafe scurte (sub 120 cuvinte fiecare).\n";
        $prompt .= "6. Include cel puțin un subtitlu <h2> care conține cuvântul cheie.\n";
        $prompt .= "7. Folosește paragrafe scurte și liste <ul>/<li> pentru lizibilitate.\n";

        // ── Pas de raționament: forțăm AI-ul să analizeze înainte să scrie ────────
        $prompt .= "\n=== ANALIZĂ (gândește înainte să scrii) ===\n";
        $prompt .= "Înainte de a genera conținutul, analizează mental acest produs specific:\n";
        $prompt .= "1. Ce TIP de produs este și la ce folosește concret?\n";
        $prompt .= "2. CINE este clientul ideal pentru el (pe baza categoriei, prețului și specificațiilor)?\n";
        $prompt .= "3. Ce BENEFICII REALE rezultă din fiecare specificație? (ex: «material bumbac» → «confortabil, respirabil, potrivit purtării zilnice»). Transformă fiecare atribut tehnic într-un beneficiu pentru client.\n";
        $prompt .= "4. Ce l-ar face pe acest client să cumpere ACEST produs și nu altul?\n";
        $prompt .= "Folosește aceste concluzii în tot conținutul. NU scrie această analiză în răspuns — doar aplic-o.\n";
        $prompt .= "Fiecare afirmație pe care o scrii trebuie să fie ancorată în datele reale de mai sus, niciodată clișee generice.\n";

        // ── Ce face un specialist SEO cu aceste date ──────────────────────────────
        $prompt .= "\n=== CE TREBUIE SĂ FACI ===\n";

        if (in_array('title', $options)) {
            $prompt .= "SEO TITLE: Identifică keyword-ul principal al acestui produs și scrie un titlu\n";
            $prompt .= "  atractiv de max 60 caractere care include keyword-ul natural.\n";
        }

        if (in_array('desc', $options)) {
            $prompt .= "META DESCRIPTION: Scrie un rezumat de max 155 caractere care descrie\n";
            $prompt .= "  beneficiul principal al acestui produs specific și include un call-to-action.\n";
        }

        if (in_array('keyword', $options)) {
            $prompt .= "KEYWORD: Identifică cuvântul cheie principal pe care un cumpărător l-ar căuta\n";
            $prompt .= "  pe Google pentru a găsi exact acest produs (1-3 cuvinte).\n";
        }

        if (in_array('tags', $options)) {
            $prompt .= "TAGS: Listează 10-15 cuvinte cheie secundare și long-tail relevante\n";
            $prompt .= "  pentru acest produs specific.\n";
        }

        if (in_array('short_desc', $options)) {
            $prompt .= "SHORT DESCRIPTION: Scrie 2-3 paragrafe HTML concise care conving rapid\n";
            $prompt .= "  clientul să cumpere. Evidențiază cu <strong> beneficiile cheie ale\n";
            $prompt .= "  acestui produs specific. Fără informații generice.\n";
        }

        if (in_array('long_desc', $options)) {
            // Calculăm numărul de cuvinte din descrierea originală ca referință minimă
            $existing_plain = wp_strip_all_tags($existing_desc);
            $existing_wc    = str_word_count($existing_plain);
            $min_words      = max(300, $existing_wc); // cel puțin 300, sau cât a scris utilizatorul

            if ($has_desc) {
                $prompt .= "LONG DESCRIPTION: Rescrie și îmbunătățește descrierea EXISTENTĂ a acestui produs.\n";
                $prompt .= "  REGULI STRICTE:\n";
                $prompt .= "  - Pornești de la descrierea existentă și o extinzi, nu o înlocuiești cu text generic\n";
                $prompt .= "  - Păstrează TOATE informațiile specifice din original (nu inventa, nu șterge detalii)\n";
                $prompt .= "  - Adaugă structură HTML, context SEO și beneficii suplimentare\n";
                $prompt .= "  - Descrierea originală are {$existing_wc} cuvinte — tu trebuie să scrii MINIM {$min_words} cuvinte\n";
                $prompt .= "  - Folosește <h2>, <h3>, <p>, <ul>, <li>, <strong>\n";
                $prompt .= "  - FĂRĂ secțiune FAQ\n";
            } else {
                $prompt .= "LONG DESCRIPTION: Scrie o descriere profesională HTML completă despre acest produs.\n";
                $prompt .= "  - Explică CE ESTE produsul și PENTRU CINE este potrivit\n";
                $prompt .= "  - Descrie beneficiile concrete bazate pe specificații\n";
                $prompt .= "  - Minim {$min_words} cuvinte\n";
                $prompt .= "  - Folosește <h2>, <h3>, <p>, <ul>, <li>, <strong>\n";
                $prompt .= "  - FĂRĂ secțiune FAQ\n";
            }
            if (!empty($cat_link_instruction)) {
                $prompt .= "  - Include natural: {$cat_link_instruction}\n";
            }
        }

        // ── Format răspuns ────────────────────────────────────────────────────────
        $prompt .= "\n=== FORMAT RĂSPUNS ===\n";
        $prompt .= "Returnează EXCLUSIV un obiect JSON valid.\n";
        $prompt .= "REGULI CRITICE pentru JSON:\n";
        $prompt .= "- Zero text în afara JSON-ului\n";
        $prompt .= "- Zero markdown, zero ```\n";
        $prompt .= "- Ghilimelele din HTML (ex: href=\"...\") trebuie escapate ca \\\" în string-ul JSON\n";
        $prompt .= "- Newline-urile din valori trebuie escapate ca \\n\n";
        $prompt .= "- Nu folosi ghilimele simple (') în locul celor duble (\") în JSON\n\n";
        $prompt .= "{\n";

        $fields = [];
        if (in_array('title', $options))      $fields[] = '  "title": ""';
        if (in_array('desc', $options))       $fields[] = '  "description": ""';
        if (in_array('keyword', $options))    $fields[] = '  "keyword": ""';
        if (in_array('tags', $options))       $fields[] = '  "tags": ""';
        if (in_array('short_desc', $options)) $fields[] = '  "short_desc": ""';
        if (in_array('long_desc', $options))  $fields[] = '  "long_desc": ""';

        $prompt .= implode(",\n", $fields) . "\n";
        $prompt .= "}\n";

        return $prompt;
    }

    /**
     * Build Post/Page Prompt
     */
    private function build_post_prompt($data)
    {
        $language = get_option('ruxoseo_global_language', 'ro');
        $tone = get_option('ruxoseo_global_tone', 'professional');
        $lang_name = ($language === 'ro') ? 'Română' : 'English';

        $prompt = "Ești expert SEO. Optimizăm un Articol/Pagină.\n";
        $prompt .= "LIMBA: {$lang_name}\n";
        $prompt .= "TON: {$tone}\n";

        $prompt .= "\nTitlu: {$data['title']}\n";
        $prompt .= "Conținut (snippet): " . substr($data['content'], 0, 1000) . "\n"; // Limit context

        $prompt .= "\nSarcini:\n";
        $prompt .= "1. Titlu SEO (max 60 chars, atractiv)\n";
        $prompt .= "2. Meta Descriere (max 160 chars, rezumat)\n";
        $prompt .= "3. Cuvânt Cheie Principal\n";
        $prompt .= "4. 5-8 Tag-uri relevante\n";
        $prompt .= "5. Link Intern: Sugerează un loc unde am putea pune un link intern (doar textul ancorei).\n";

        $prompt .= "\nFormat:\n";
        $prompt .= "TITLE: ...\n";
        $prompt .= "DESCRIPTION: ...\n";
        $prompt .= "KEYWORD: ...\n";
        $prompt .= "TAGS: ...\n";

        return $prompt;
    }

    /**
     * Build Category SEO Prompt
     *
     * @param string $name Category Name
     * @param string $description Current Description
     * @return string Prompt
     */
    private function build_category_prompt($name, $description)
    {
        $language = get_option('ruxoseo_global_language', 'ro');
        $tone = get_option('ruxoseo_global_tone', 'professional');
        $store_context = get_option('ruxoseo_store_context', '');
        $lang_name = ($language === 'ro') ? 'Română' : 'English';

        $prompt = "Ești expert SEO. Optimizăm o Categorie de Produse pentru un magazin online.\n";
        $prompt .= "LIMBA: {$lang_name}\n";
        $prompt .= "TON: {$tone}\n";
        if (!empty($store_context)) {
            $prompt .= "CONTEXT: {$store_context}\n";
        }

        $prompt .= "\nCategorie: {$name}\n";
        if (!empty($description)) {
            $prompt .= "Descriere actuală: {$description}\n";
        }

        $prompt .= "\nSarcini:\n";
        $prompt .= "1. Titlu SEO (max 60 chars)\n";
        $prompt .= "2. Meta Descriere (max 160 chars)\n";
        $prompt .= "3. Cuvânt Cheie Principal\n";
        $prompt .= "4. Un termen de căutare pentru Google Product Taxonomy (în engleză, ex: 'Apparel', 'Pet Supplies'). Voi căuta acest termen într-o listă fixă.\n";

        $prompt .= "\nFormat:\n";
        $prompt .= "TITLE: ...\n";
        $prompt .= "DESCRIPTION: ...\n";
        $prompt .= "KEYWORD: ...\n";
        $prompt .= "TAXONOMY_SEARCH: ...\n";

        return $prompt;
    }

    /**
     * Parse SEO response from OpenAI
     *
     * Robust parser: handles broken JSON caused by unescaped quotes/newlines in HTML fields.
     *
     * @param string $response OpenAI response
     * @return array Parsed SEO data
     */
    private function parse_seo_response($response)
    {
        // 1. Curăță markdown code blocks
        $json_str = trim($response);
        $json_str = preg_replace('/^```(?:json)?\s*/i', '', $json_str);
        $json_str = preg_replace('/```\s*$/i', '', $json_str);
        $json_str = trim($json_str);

        // 2. Dacă nu pornește cu {, extrage primul bloc JSON
        if (substr(ltrim($json_str), 0, 1) !== '{') {
            if (preg_match('/\{.*\}/s', $json_str, $match)) {
                $json_str = $match[0];
            }
        }

        // 3. Încearcă decode direct
        $data = json_decode($json_str, true);
        if ($data && json_last_error() === JSON_ERROR_NONE) {
            return $this->map_parsed_data($data);
        }

        // 4. JSON spart — cel mai probabil din cauza ghilimelelor neescapate în HTML
        //    Strategia: extragem fiecare câmp cu regex, câmp cu câmp
        $fields = ['title', 'description', 'keyword', 'tags', 'short_desc', 'long_desc'];
        $extracted = [];

        foreach ($fields as $field) {
            // Caută "field": "...valoare..." — valoarea poate conține orice, inclusiv ghilimele HTML
            // Folosim un regex care extrage tot între primul " după : și ultimul " înainte de virgulă/}
            if (preg_match('/"' . preg_quote($field, '/') . '"\s*:\s*"(.*?)(?:"\s*[,}])/s', $json_str, $m)) {
                $extracted[$field] = $m[1];
            } else {
                // Fallback: extrage valoarea fără limitator de final (câmp la finalul JSON-ului)
                if (preg_match('/"' . preg_quote($field, '/') . '"\s*:\s*"(.*)/s', $json_str, $m)) {
                    // Curăță de trailing " și }
                    $val = preg_replace('/"\s*\}?\s*$/', '', $m[1]);
                    $extracted[$field] = $val;
                }
            }
        }

        // Dacă am extras cel puțin title sau long_desc, considerăm că am reușit
        if (!empty($extracted['title']) || !empty($extracted['long_desc'])) {
            Logger::debug('JSON spart — reparat cu regex fallback. Fields: ' . implode(',', array_keys($extracted)));
            return $this->map_parsed_data($extracted);
        }

        // 5. Dacă și regex-ul a eșuat, log și returnează gol (fallback-ul din execute_openai va prelua)
        Logger::error('parse_seo_response: Nu s-a putut parsa JSON. Raw (500 chars): ' . substr($json_str, 0, 500));
        return [
            'title'         => '',
            'description'   => '',
            'focus_keyword' => '',
            'tags'          => '',
            'short_desc'    => '',
            'long_desc'     => ''
        ];
    }

    /**
     * Map raw parsed array to standard keys
     */
    private function map_parsed_data($data)
    {
        return [
            'title'         => isset($data['title'])       ? trim($data['title'])       : '',
            'description'   => isset($data['description']) ? trim($data['description']) : '',
            'focus_keyword' => isset($data['keyword'])     ? trim($data['keyword'])     : '',
            'tags'          => isset($data['tags'])        ? trim($data['tags'])        : '',
            'short_desc'    => isset($data['short_desc'])  ? $data['short_desc']        : '',
            'long_desc'     => isset($data['long_desc'])   ? $data['long_desc']         : '',
        ];
    }

    /**
     * Parse category response
     */
    private function parse_category_response($response)
    {
        $title = '';
        if (preg_match('/TITLE:\s*(.+?)(?:\n|$)/i', $response, $matches)) {
            $title = trim($matches[1]);
        }

        $description = '';
        if (preg_match('/DESCRIPTION:\s*(.+?)(?:\n|$)/is', $response, $matches)) {
            $description = trim($matches[1]);
        }

        $keyword = '';
        if (preg_match('/KEYWORD:\s*(.+?)(?:\n|$)/i', $response, $matches)) {
            $keyword = trim($matches[1]);
        }

        $search = '';
        if (preg_match('/TAXONOMY_SEARCH:\s*(.+?)(?:\n|$)/i', $response, $matches)) {
            $search = trim($matches[1]);
        }

        return [
            'title' => $title,
            'description' => $description,
            'focus_keyword' => $keyword,
            'google_taxonomy_search' => $search
        ];
    }

    /**
     * Validate SEO data
     *
     * @param array $seo_data SEO data
     * @return array Validated SEO data
     */
    private function validate_seo_data($seo_data)
    {
        // Default values for missing keys
        $seo_data['title'] = isset($seo_data['title']) ? $seo_data['title'] : '';
        $seo_data['description'] = isset($seo_data['description']) ? $seo_data['description'] : '';

        // Validate title length
        if (strlen($seo_data['title']) > 70) {
            $seo_data['title'] = substr($seo_data['title'], 0, 67) . '...';
        }

        // Validate description length
        if (strlen($seo_data['description']) > 165) {
            $seo_data['description'] = substr($seo_data['description'], 0, 162) . '...';
        }

        // Ensure not empty
        if (empty($seo_data['title'])) {
            $seo_data['title'] = 'Titlu SEO Generat';
        }

        if (empty($seo_data['description'])) {
            $seo_data['description'] = 'Descriere SEO generată automat.';
        }

        return $seo_data;
    }

    /**
     * Generate fallback SEO — folosește descrierea ORIGINALĂ a produsului, nu text generic
     *
     * @param array $product_data Product data
     * @return array SEO data
     */
    private function generate_fallback($product_data)
    {
        $name     = $product_data['name'];
        $category = !empty($product_data['categories']) ? $product_data['categories'][0] : 'Produse';

        // Title fallback
        $title = $name . ' - Cumpără Online';
        if (strlen($title) > 60) {
            $title = substr($name, 0, 45) . ' - Cumpără Online';
        }

        // Description fallback
        $description = "Descoperă {$name}";
        if ($product_data['price']) {
            $description .= " la prețul de {$product_data['price']} RON";
        }
        $description .= ". Livrare rapidă, garanție, suport clienți. Comandă acum!";
        if (strlen($description) > 160) {
            $description = substr($description, 0, 157) . '...';
        }

        // Category link
        $cat_link_html = '';
        if (!empty($product_data['category_ids'])) {
            $cat_id  = $product_data['category_ids'][0];
            $cat_url = get_term_link($cat_id, 'product_cat');
            if (!is_wp_error($cat_url)) {
                $cat_link_html = "<p>Vezi mai multe produse din categoria <a href=\"{$cat_url}\">{$category}</a>.</p>";
            }
        }

        // ── Long desc: folosim descrierea ORIGINALĂ a produsului, nu template generic ──
        $original_desc = !empty($product_data['description']) ? $product_data['description'] : '';
        $original_plain = wp_strip_all_tags($original_desc);

        if (!empty(trim($original_plain))) {
            // Avem descriere originală — o convertim în HTML structurat de bază
            // Împărțim în paragrafe după linii goale
            $paragraphs = preg_split('/\n\s*\n/', trim($original_plain));
            $long_desc  = "<h2>{$name}</h2>\n";
            foreach ($paragraphs as $para) {
                $para = trim($para);
                if (empty($para)) continue;
                // Detectăm liste (linii care încep cu *, -, •)
                if (preg_match('/^[\*\-•]\s+/m', $para)) {
                    $items = preg_split('/\n/', $para);
                    $long_desc .= "<ul>\n";
                    foreach ($items as $item) {
                        $item = trim(preg_replace('/^[\*\-•]\s*/', '', $item));
                        if (!empty($item)) {
                            $long_desc .= "  <li>{$item}</li>\n";
                        }
                    }
                    $long_desc .= "</ul>\n";
                } else {
                    $long_desc .= "<p>{$para}</p>\n";
                }
            }
            $long_desc .= $cat_link_html;

            // Short desc: primul paragraf din original
            $first_para   = !empty($paragraphs[0]) ? trim($paragraphs[0]) : $name;
            $short_desc   = "<p>" . esc_html(substr($first_para, 0, 300)) . "</p>";

        } else {
            // Fără descriere originală — folosim template minimal (mai bun decât genericul anterior)
            $attrs_text = '';
            if (!empty($product_data['attributes'])) {
                $attr_parts = [];
                foreach ($product_data['attributes'] as $key => $val) {
                    $label = ucfirst(trim(str_replace(['pa_', '_', '-'], ['', ' ', ' '], $key)));
                    $v     = is_array($val) ? implode(', ', $val) : $val;
                    if (!empty($v)) $attr_parts[] = "<li><strong>{$label}:</strong> {$v}</li>";
                }
                if ($attr_parts) {
                    $attrs_text = "<h3>Specificații</h3><ul>" . implode('', $attr_parts) . "</ul>";
                }
            }
            $long_desc  = "<h2>{$name}</h2><p>Descoperă {$name} — disponibil acum în magazinul nostru online.</p>{$attrs_text}{$cat_link_html}";
            $short_desc = "<p><strong>{$name}</strong> este disponibil la prețul de {$product_data['price']} RON. Comandă acum!</p>";
        }

        Logger::error('generate_fallback activat pentru produsul: ' . $name . ' — AI a eșuat sau JSON invalid.');

        return [
            'title'         => $title,
            'description'   => $description,
            'focus_keyword' => mb_strtolower($name),
            'tags'          => mb_strtolower($category),
            'short_desc'    => $short_desc,
            'long_desc'     => $long_desc,
        ];
    }

    /**
     * Recursively extract text from Elementor data
     *
     * @param string|array $data Elementor JSON string or decoded array
     * @return string Extracted text
     */
    private function extract_elementor_text($data)
    {
        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        if (!is_array($data)) {
            return '';
        }

        $text_content = [];
        $text_keys = ['editor', 'title', 'html', 'content', 'text', 'description', 'caption', 'subtitle', 'sub_title'];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveArrayIterator($data),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $key => $value) {
            if (in_array($key, $text_keys, true) && is_string($value) && !empty(trim($value))) {
                $text_content[] = trim($value);
            }
        }

        return implode("\n", $text_content);
    }

    /**
     * Recursively extract text from ACF fields
     *
     * @param mixed $fields ACF fields array or value
     * @return string Extracted text
     */
    private function extract_acf_text($fields)
    {
        if (empty($fields)) {
            return '';
        }

        if (is_string($fields)) {
            return trim($fields);
        }

        if (!is_array($fields)) {
            return '';
        }

        $text_content = [];
        foreach ($fields as $key => $value) {
            // Ignore common ACF internal properties or metadata fields
            if (is_string($key) && (strpos($key, '_') === 0 || $key === 'ID' || $key === 'url' || $key === 'filename')) {
                continue;
            }

            if (is_string($value)) {
                $trimmed = trim($value);
                // Basic check to avoid adding short strings that look like numeric IDs or color codes
                if (!empty($trimmed) && !is_numeric($trimmed) && strpos($trimmed, '#') !== 0) {
                    $text_content[] = $trimmed;
                }
            } elseif (is_array($value)) {
                $nested = $this->extract_acf_text($value);
                if (!empty($nested)) {
                    $text_content[] = $nested;
                }
            }
        }

        return implode("\n", $text_content);
    }
}

