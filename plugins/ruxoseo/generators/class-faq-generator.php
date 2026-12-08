<?php
/**
 * FAQ Generator Class
 *
 * @package RuxoSEO\Generators
 * @since 16.1.0
 */

namespace RuxoSEO\Generators;

use RuxoSEO\API\AI_Factory;
use RuxoSEO\Security\Sanitizer;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * FAQ Generator class
 *
 * Generates FAQ Schema.org JSON-LD using OpenAI
 */
class FAQ_Generator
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
     * Generate FAQ schema for product
     *
     * @param int $product_id Product ID
     * @return array FAQ Schema.org data
     * @throws \Exception If generation fails
     */
    public function generate($product_id)
    {
        $product = wc_get_product($product_id);

        if (!$product) {
            throw new \Exception('Produsul nu există.');
        }

        // Gather product data
        $product_data = $this->gather_product_data($product);

        // Generate FAQ with OpenAI
        $prompt = $this->build_faq_prompt($product_data);

        try {
            $result = $this->openai->call_with_retry($prompt);

            if (!$result['success']) {
                throw new \Exception($result['error']);
            }

            $response = $result['content'];

            // Parse FAQ from response
            $faq_items = $this->parse_faq_response($response);

            // Build Schema.org structure
            $schema = $this->build_schema($faq_items);

            return $schema;

        } catch (\Throwable $e) {
            // Fallback to template-based FAQ
            return $this->generate_fallback($product_data);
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
        return [
            'name' => $this->sanitizer->sanitize_for_prompt($product->get_name(), 200),
            'description' => $this->sanitizer->sanitize_for_prompt(wp_strip_all_tags($product->get_description()), 3000),
            'short_description' => $this->sanitizer->sanitize_for_prompt(wp_strip_all_tags($product->get_short_description()), 1000),
            'price' => $product->get_price(),
            'categories' => wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'names']),
            'attributes' => $this->get_product_attributes($product)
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
     * Build FAQ prompt for OpenAI
     *
     * @param array $product_data Product data
     * @return string Prompt
     */
    private function build_faq_prompt($product_data)
    {
        // Get Global Settings
        $language = get_option('ruxoseo_global_language', 'ro');
        $store_context = get_option('ruxoseo_store_context', '');
        $custom_instr = get_option('ruxoseo_custom_instructions', '');

        $lang_name = ($language === 'ro') ? 'Română' : 'English';

        $prompt = "Ești un asistent suport clienți pentru un magazin online.\n";
        $prompt .= "LIMBA DE SCRIERE: {$lang_name} (Strict!)\n";

        if (!empty($store_context)) {
            $prompt .= "CONTEXT MAGAZIN: {$store_context}\n";
        }

        if (!empty(trim($custom_instr))) {
            $prompt .= "\nINSTRUCȚIUNI OBLIGATORII DE LA PROPRIETAR (respectă-le):\n{$custom_instr}\n";
        }

        $prompt .= "\n=== PRODUSUL PENTRU CARE GENEREZI FAQ ===\n";
        $prompt .= "Nume produs: {$product_data['name']}\n";

        // Descriere completă (nu trunchiată la 300) — sursa reală de informații
        if (!empty($product_data['description'])) {
            $prompt .= "Descriere completă:\n" . substr($product_data['description'], 0, 4000) . "\n";
        } elseif (!empty($product_data['short_description'])) {
            $prompt .= "Descriere: {$product_data['short_description']}\n";
        }

        // Specificații/atribute — esențiale pentru întrebări specifice
        if (!empty($product_data['attributes']) && is_array($product_data['attributes'])) {
            $attr_parts = [];
            foreach ($product_data['attributes'] as $key => $val) {
                $label = ucfirst(trim(str_replace(['pa_', '_', '-'], ['', ' ', ' '], $key)));
                $v = is_array($val) ? implode(', ', $val) : $val;
                if (!empty($v)) {
                    $attr_parts[] = "{$label}: {$v}";
                }
            }
            if ($attr_parts) {
                $prompt .= "Specificații: " . implode(' | ', $attr_parts) . "\n";
            }
        }

        if (!empty($product_data['categories'])) {
            $prompt .= "Categorii: " . implode(', ', $product_data['categories']) . "\n";
        }

        if ($product_data['price']) {
            $prompt .= "Preț: {$product_data['price']} RON\n";
        }

        $prompt .= "\n=== ANALIZĂ (gândește înainte să scrii) ===\n";
        $prompt .= "Parcurge fiecare specificație și detaliu din descrierea de mai sus și întreabă-te:\n";
        $prompt .= "«Ce ar vrea un client să știe DESPRE ACEST detaliu înainte să cumpere?»\n";
        $prompt .= "Ex: material → «Se poate spăla la mașină?»; dimensiuni → «Se potrivește pentru X?»;\n";
        $prompt .= "compatibilitate → «Funcționează cu Y?». Derivă întrebările din date, nu le inventa.\n";

        $prompt .= "\n=== CE TREBUIE SĂ FACI ===\n";
        $prompt .= "Generează 5 întrebări frecvente REALE, pe care un client le-ar pune despre ACEST produs specific.\n";
        $prompt .= "REGULI STRICTE:\n";
        $prompt .= "- Fiecare întrebare TREBUIE să pornească de la o specificație, un detaliu din descriere sau categoria produsului\n";
        $prompt .= "- Întrebările și răspunsurile trebuie să fie SPECIFICE acestui produs, bazate pe datele de mai sus\n";
        $prompt .= "- Folosește detalii reale din descriere și specificații (dimensiuni, materiale, compatibilitate concrete)\n";
        $prompt .= "- NU pune întrebări generice care s-ar potrivi oricărui produs ('Cât costă livrarea?' e prea generic dacă nu ai info de livrare)\n";
        $prompt .= "- Fiecare răspuns dă informație utilă, concretă, nu evazivă — și se bazează pe datele reale ale produsului\n";
        $prompt .= "- Dacă produsul are specificații tehnice, cel puțin 2 întrebări trebuie să le abordeze\n\n";
        $prompt .= "Format răspuns (fiecare întrebare pe o linie nouă):\n";
        $prompt .= "Q: [întrebarea]\n";
        $prompt .= "A: [răspunsul]\n\n";

        return $prompt;
    }

    /**
     * Parse FAQ response from OpenAI
     *
     * @param string $response OpenAI response
     * @return array FAQ items
     */
    private function parse_faq_response($response)
    {
        $faq_items = [];

        // Split by Q: pattern
        $parts = preg_split('/Q:\s*/i', $response);

        foreach ($parts as $part) {
            if (empty(trim($part))) {
                continue;
            }

            // Split question and answer
            if (preg_match('/^(.+?)\s*A:\s*(.+?)$/is', $part, $matches)) {
                $question = trim($matches[1]);
                $answer = trim($matches[2]);

                if (!empty($question) && !empty($answer)) {
                    $faq_items[] = [
                        'question' => $question,
                        'answer' => $answer
                    ];
                }
            }
        }

        // Ensure we have at least 3 FAQs
        if (count($faq_items) < 3) {
            throw new \Exception('Nu s-au putut genera suficiente întrebări.');
        }

        return array_slice($faq_items, 0, 5); // Max 5 FAQs
    }

    /**
     * Build Schema.org FAQPage structure
     *
     * @param array $faq_items FAQ items
     * @return array Schema.org structure
     */
    private function build_schema($faq_items)
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => []
        ];

        foreach ($faq_items as $item) {
            $schema['mainEntity'][] = [
                '@type' => 'Question',
                'name' => $item['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $item['answer']
                ]
            ];
        }

        return $schema;
    }

    /**
     * Generate fallback FAQ (template-based)
     *
     * @param array $product_data Product data
     * @return array FAQ Schema.org structure
     */
    private function generate_fallback($product_data)
    {
        $name = $product_data['name'];

        $faq_items = [
            [
                'question' => "Ce este {$name}?",
                'answer' => !empty($product_data['short_description'])
                    ? $product_data['short_description']
                    : "Acesta este un produs de calitate disponibil în magazinul nostru."
            ],
            [
                'question' => "Cât costă {$name}?",
                'answer' => $product_data['price']
                    ? "Prețul pentru {$name} este {$product_data['price']} RON."
                    : "Verificați pagina produsului pentru preț actualizat."
            ],
            [
                'question' => "Cum se livrează {$name}?",
                'answer' => "Livrăm {$name} prin curier rapid în toată țara. Livrarea se face în 1-3 zile lucrătoare."
            ],
            [
                'question' => "Există garanție pentru {$name}?",
                'answer' => "Da, {$name} beneficiază de garanție conform legislației în vigoare."
            ],
            [
                'question' => "Cum pot comanda {$name}?",
                'answer' => "Puteți comanda {$name} direct de pe site adăugându-l în coș și finalizând comanda."
            ]
        ];

        return $this->build_schema($faq_items);
    }
}
