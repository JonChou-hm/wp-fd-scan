<?php
/**
 * Schema Renderer
 *
 * Renders JSON-LD schema markup in the frontend
 *
 * @package TamRank
 * @subpackage Schema
 */

if (!defined('ABSPATH')) {
    exit;
}

class TAMRANK_Schema_Render {

    /**
     * Load the pinned, isolated HTML parser (includes/vendor/wp-html-api).
     *
     * Until 1.3.13 it was required at the top of this file, so every front-end
     * request carried 587 KB of parser that only the background check of a
     * post and the schema previews use. It now loads where those start: when
     * a response defers its graph (before its output handler is registered,
     * so no handler ever has to include a file) and in front of every parser
     * call, for the callers that do not defer.
     *
     * @since 1.3.14
     */
    public static function laad_html_api() {
        if ( ! class_exists( 'TAMRANK_Vendor_HTML_Processor', false ) ) {
            require_once ( defined( 'TAM_RANK_PLUGIN_PATH' ) ? TAM_RANK_PLUGIN_PATH . 'includes' : dirname( __DIR__ ) ) . '/vendor/wp-html-api/load.php';
        }
    }

    /**
     * Templates manager instance
     *
     * @var TAMRANK_Schema_Templates
     */
    private $templates;

    /**
     * Settings manager instance
     *
     * @var TAMRANK_Schema_Settings
     */
    private $settings;

    /**
     * Detector manager instance
     *
     * @var TAMRANK_Schema_Detector_Manager|null
     */
    private $detector_manager = null;

    /**
     * Ceiling on the number of OfferShippingDetails nodes in one Offer.
     *
     * A shop with fifty zone/country combinations would otherwise turn every
     * product page into a wall of shipping markup. A shorter list is incomplete,
     * never untrue: Google reads a missing destination as unknown, not as
     * "not shipped there".
     */
    const MAX_SHIPPING_DESTINATIONS = 10;

    /**
     * Default placement of a graph that reads the page source (1.3.11), see
     * plaatsing() and the tamrank_schema_placement filter.
     */
    const STANDAARD_PLAATSING = 'head';

    /**
     * Ceiling on the source-proof comparison, in tokens searched and compared:
     * a full candidate costs the source length, a near miss what it shares,
     * searching the tokens no comparison counted. Four times the parser's own
     * work limit, so even the largest parseable source still gets four
     * candidates. Beyond it the source counts as not found (fail closed).
     */
    const MAX_BRONVERGELIJKING = 1000000;

    /**
     * Largest page, in HTML tags (comments not counted), whose content a
     * visitor's response reads for its graph. Proving that source costs time
     * per tag, three times over (the content and the page twice); a very
     * large page takes the same path as tamrank_schema_render_late off: the
     * graph stays, without what it would read from the content. Checked on
     * post_content before the page renders and on the page printed up to
     * wp_footer, see the tamrank_schema_read_max_tags filter (1.3.11).
     */
    const STANDAARD_LEESGRENS = 5000;

    /**
     * Cache voor gerenderde content (voorkomt meerdere HTTP requests)
     *
     * @var array
     */
    private static $rendered_content_cache = array();

    /**
     * Which branch filled $rendered_content_cache, per post. The HTML cache holds
     * no label, and get_leesbron() needs one.
     *
     * @var array
     */
    private static $rendered_label_cache = array();

    /**
     * Read source per post as get_leesbron() returned it: array( html, label ).
     * Its fallback lives only here, never in $rendered_content_cache, so an admin
     * request keeps its self-fetch in get_rendered_content().
     *
     * @var array
     */
    private static $leesbron_cache = array();

    /**
     * The main-loop `the_content` output of this response, per post: the page
     * source exactly as this visitor gets it. Never stored.
     *
     * @since 1.3.11
     * @var array
     */
    private static $vangst = array();

    /**
     * Nesting depth of the_content while a capture is pending.
     *
     * @since 1.3.11
     * @var int
     */
    private static $vangst_diepte = 0;

    /**
     * Which page buffer this response uses: 'core' (WP 6.9+), 'eigen' or ''.
     *
     * @since 1.3.11
     * @var string
     */
    private static $buffer_soort = '';

    /**
     * This response's graph waits for the page to be rendered: false, or where
     * it goes ('head' or 'footer').
     *
     * @since 1.3.11
     * @var string|false
     */
    private static $uitgesteld = false;

    /**
     * Output-buffer level of the page buffer this class opened, 0 when none.
     *
     * @since 1.3.11
     * @var int
     */
    private static $buffer_level = 0;

    /**
     * Footer bytes already flushed from our observer into core's page buffer.
     * Kept only while that observer is open, so an early ob_flush() does not
     * hide the beginning of the article from the later source read.
     *
     * @since 1.3.11
     * @var string
     */
    private static $footer_doorgestuurd = '';

    /**
     * Unique placeholder printed at the requested head or footer position.
     *
     * @since 1.3.11
     * @var string
     */
    private static $plaatshouder = '';

    /**
     * Random hex token inside the placeholder.
     *
     * @since 1.3.11
     * @var string
     */
    private static $plaatshouder_token = '';

    /**
     * The deferred JSON-LD once built (at wp_footer, or on shutdown).
     *
     * @since 1.3.11
     * @var string|null
     */
    private static $klaar = null;

    /**
     * The deferred graph has been printed or placed (it goes out once).
     *
     * @since 1.3.11
     * @var bool
     */
    private static $uitgesteld_geplaatst = false;

    /**
     * The deferred graph is being built right now (render_schema() renders).
     *
     * @since 1.3.11
     * @var bool
     */
    private static $bouwt_uitgesteld = false;

    /**
     * Someone else's buffer lay on top of the page buffer at wp_footer (footer
     * placement left its placeholder there) or still at shutdown: the graph
     * goes into the page when the page buffer itself closes.
     *
     * @since 1.3.11
     * @var bool
     */
    private static $plaats_bij_sluiten = false;

    /**
     * What the built graph read from the page: array( 'html' => the read
     * source ), or null when it read nothing. An output handler places the graph only
     * when this is still in the page it receives.
     *
     * @since 1.3.11
     * @var array|null
     */
    private static $gelezen = null;

    /**
     * The head placeholder left the page buffer before the graph was ready.
     *
     * @since 1.3.11
     * @var bool
     */
    private static $plaatshouder_weg = false;

    /**
     * Where the parse in bron_staat_in() found the placeholder as a real HTML
     * comment in the page it checked: a byte offset, false when it is not
     * there, null when that page could not be parsed.
     *
     * @since 1.3.11
     * @var int|false|null
     */
    private static $echte_plaatshouder = null;

    /**
     * Tag limit of this response for reading the page (0: no limit), see
     * STANDAARD_LEESGRENS.
     *
     * @since 1.3.11
     * @var int
     */
    private static $leesgrens = 0;

    /**
     * The deferred graph read nothing because the page is over the tag limit.
     *
     * @since 1.3.11
     * @var bool
     */
    private static $te_groot = false;

    /**
     * The deferred graph read nothing because the parser could not read the
     * source or the page.
     *
     * @since 1.3.11
     * @var bool
     */
    private static $onleesbaar = false;

    /**
     * The deferred build's graph, waiting for the page to prove its source:
     * array( schema_data, post, graph, entity_id ), else null. Only then does
     * tamrank_schema_graph run, once per request, on the graph that goes out.
     *
     * @since 1.3.12
     * @var array|null
     */
    private static $graaf_wacht = null;

    /**
     * True while bouw_uit_leesbron() renders: render_schema() parks its graph
     * in $graaf_wacht instead of filtering and printing it.
     *
     * @since 1.3.12
     * @var bool
     */
    private static $wacht_op_filter = false;

    /**
     * This request is the background check of the queried post (see
     * TAMRANK_Inhoud_Uitkomst::open_poort()): { proef_id, gewijzigd }, else null.
     * Only then does the late route run; a visitor's response never reads
     * the page.
     *
     * @since 1.3.11
     * @var array|null
     */
    private static $proef = null;

    /**
     * Post ID of the editor's JSON-LD preview that reads as a visitor (see
     * get_schema_preview()), else 0.
     *
     * @since 1.3.12
     * @var int
     */
    private static $voorbeeld_als_bezoeker = 0;

    /**
     * Why the check's render did not take the late route, when it did not.
     *
     * @since 1.3.11
     * @var string
     */
    private static $proef_reden = '';

    /**
     * What the last build of the check's render took from the content, per
     * read site (see uit_inhoud()).
     *
     * @since 1.3.11
     * @var array
     */
    private static $opname = array();

    /**
     * Read source label of the last build of the check's render.
     *
     * @since 1.3.11
     * @var string
     */
    private static $opname_label = '';

    /**
     * The check's graph went into the page, with content, after its proof.
     *
     * @since 1.3.11
     * @var bool
     */
    private static $opname_geplaatst = false;

    /**
     * A visitor's graph is being printed at wp_footer right now.
     *
     * @since 1.3.11
     * @var bool
     */
    private static $bezoek_footer = false;

    /**
     * Flag om recursieve HTTP requests te voorkomen
     *
     * @var bool
     */
    private static $is_fetching_content = false;

    /**
     * Cache per post: draagt de pagina al een FAQPage van theme of andere plugin?
     *
     * @since 1.3.9
     * @var array
     */
    private static $external_faq_cache = array();

    /**
     * Reden waarom de laatst gebouwde FAQPage is overgeslagen (leeg = niet overgeslagen)
     *
     * @since 1.3.9
     * @var string
     */
    private $faq_skip_reason = '';

    /**
     * Per @type de reden waarom de laatste build erover zweeg (leeg = niets overgeslagen)
     *
     * @since 1.3.10
     * @var array
     */
    private $type_skip_reasons = array();

    /**
     * The product list on shop and category pages.
     *
     * @since 1.3.15
     * @var TAMRANK_Schema_Product_List
     */
    private $product_list;

    /**
     * Variable products as a ProductGroup (1.3.15). Built on first use.
     *
     * @var TAMRANK_Schema_Product_Group|null
     */
    private $product_group;

    /**
     * The ProductGroup that replaces WooCommerce's node on this page (1.3.15).
     *
     * @var array|null
     */
    private $woo_product_group = null;

    /**
     * Initialize the renderer
     *
     * @param TAMRANK_Schema_Templates $templates Templates manager
     * @param TAMRANK_Schema_Settings $settings Settings manager
     */
    public function __construct($templates, $settings) {
        $this->templates = $templates;
        $this->settings = $settings;

        // Initialiseer detector manager als beschikbaar
        if ( class_exists( 'TAMRANK_Schema_Detector_Manager' ) ) {
            $this->detector_manager = TAMRANK_Schema_Detector_Manager::krijg_instantie();
        }

        add_action('wp_head', array($this, 'render_schema'), 1);
        add_action('template_redirect', array($this, 'geen_cache_zonder_schema'), 0);

        // A graph that reads the page source is built from this response's own
        // render, never from a stored copy or a second run (1.3.11). The choice
        // is made before the template renders; the_content is captured in the
        // loop; at wp_footer the graph is built from the capture or the page
        // itself and goes to the footer, or into a placeholder in wp_head.
        // shutdown is the fallback for a theme without wp_footer().
        add_action('init', array($this, 'begin_verzoek'), 0);
        add_action('template_redirect', array($this, 'beslis_uitstel'), PHP_INT_MAX);
        add_action('wp_head', array($this, 'open_footerbuffer'), PHP_INT_MAX);
        add_filter('the_content', array($this, 'vang_begin'), PHP_INT_MIN);
        add_filter('the_content', array($this, 'vang_paginabron'), PHP_INT_MAX);
        add_action('wp_footer', array($this, 'bouw_bij_footer'), 0);
        add_action('shutdown', array($this, 'rond_uitgesteld_af'), 0);

        // Since the background check, only that check's own request takes the
        // route above; it stores what it read after every buffer is flushed.
        // A visitor prints its graph in wp_head, or at wp_footer with footer
        // placement, from the stored outcome (TAMRANK_Inhoud_Uitkomst).
        add_action('wp_footer', array($this, 'render_bezoek_footer'), 0);
        add_action('shutdown', array($this, 'sluit_proef'), 1000);

        // The only place that is allowed to look at the whole page: a background
        // job, never a visitor's request. See scan_external_faqpage().
        add_action('tamrank_scan_external_faqpage', array($this, 'scan_external_faqpage'));

        // Same contract, one type wider. See scan_external_schema_types().
        add_action('tamrank_scan_external_schema_types', array($this, 'scan_external_schema_types'));

        // Nothing of anyone else's is touched until the site says so. Only when
        // Product was explicitly taken over does WooCommerce' own Product node
        // step aside, and then only on the page we replace it on.
        if (tamrank_schema_type_is_taken_over('Product')) {
            add_filter('woocommerce_structured_data_product', array($this, 'drop_woocommerce_product_data'), 99, 2);
        }

        // Without a takeover WooCommerce's Product is the one on the page, so
        // what the shop filled in for Google has to travel on Woo's Offer.
        add_filter('woocommerce_structured_data_product_offer', array($this, 'add_merchant_fields_to_woo_offer'), 10, 2);
        add_filter('woocommerce_structured_data_product', array($this, 'extend_woo_product'), 10, 2);

        // Last, so whatever others added to the node goes into the group.
        add_filter('woocommerce_structured_data_product', array($this, 'group_woo_product'), 1000, 2);
        add_action('wp_footer', array($this, 'print_woo_product_group'));

        $this->product_list  = new TAMRANK_Schema_Product_List($this);
    }

    /**
     * A response without our graph (tamrank_skip_schema, our own self-fetch)
     * must never be kept by a page cache or CDN that ignores the query
     * string: it would then serve the page without schema to visitors and
     * Google. Before any output, so the headers still go out (1.3.12).
     *
     * @since 1.3.12
     */
    public function geen_cache_zonder_schema() {
        if ( ! isset( $_GET['tamrank_skip_schema'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection; no state-changing action.
            return;
        }
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress-ecosystem standard constant read by caching plugins; must not be prefixed.
        }
        if ( ! headers_sent() ) {
            nocache_headers();
        }
    }

    /**
     * Laat WooCommerce zijn Product-node weg op de pagina die wij overnemen.
     *
     * Draait alleen als de site 'Product' expliciet heeft overgenomen. Via de
     * filter en niet via remove_action, want dat laatste sloopt ook Woo's
     * BreadcrumbList, WebSite en de review-data die eraan hangt; deze filter
     * raakt precies de ene node die wij vervangen. WC_Structured_Data::set_data()
     * weigert een array zonder @type, dus een lege array laat de node vallen.
     *
     * De vergelijking met de opgevraagde post is er voor de related-products-lus
     * op diezelfde productpagina: die producten vervangen wij niet, dus blijven
     * ze van Woo.
     *
     * @since 1.3.10
     * @param array $markup  Woo's Product-markup.
     * @param mixed $product WC_Product waar de markup bij hoort.
     * @return array
     */
    public function drop_woocommerce_product_data($markup, $product = null) {
        if (!is_singular('product')) {
            return $markup;
        }

        $product_id = (is_object($product) && method_exists($product, 'get_id')) ? (int) $product->get_id() : 0;

        return ($product_id && $product_id === (int) get_queried_object_id()) ? array() : $markup;
    }

    /**
     * The shop's return policy on the business itself (1.3.15).
     *
     * Google's first choice for a policy that holds for most products, and its
     * advice for organization data is the home page. Every other page keeps the
     * node it had; a product page has the policy on its Offer, which Google
     * reads first anyway. Without WooCommerce a stored policy has no shop.
     *
     * @since 1.3.15
     * @param array $entity Entity node, by reference.
     */
    private function add_entity_return_policy(&$entity) {
        if (!is_front_page() || !class_exists('WooCommerce')) {
            return;
        }

        $policy = $this->settings->get_return_policy_schema();
        if ($policy) {
            $entity['hasMerchantReturnPolicy'] = $policy;
        }
    }

    /**
     * MERCH-01 on WooCommerce's own Offer (1.3.15).
     *
     * The type gate keeps TamRank's Product off a product page, so without a
     * takeover add_merchant_fields() never ran. A field Woo or another plugin
     * already set stays theirs. Under a takeover Woo's node is dropped later in
     * the same call, so nothing doubles.
     *
     * @since 1.3.15
     * @param array           $offer   The Offer WooCommerce is about to print.
     * @param WC_Product|null $product The product.
     * @return array
     */
    public function add_merchant_fields_to_woo_offer($offer, $product = null) {
        if (!is_array($offer) || !$this->may_extend_woo_product($product)) {
            return $offer;
        }

        $fields = array();
        $this->add_merchant_fields($fields, $product, true);

        return $offer + $fields;
    }

    /**
     * What a shop leaving Rank Math had on its Product and WooCommerce leaves
     * out, on WooCommerce's own node (1.3.15).
     *
     * @since 1.3.15
     * @param array           $markup  The Product WooCommerce is about to print.
     * @param WC_Product|null $product The product.
     * @return array
     */
    public function extend_woo_product($markup, $product = null) {
        if (!is_array($markup) || !$this->may_extend_woo_product($product)) {
            return $markup;
        }

        $this->add_woo_gallery_and_category($markup, $product);

        // Before WC_Brands, at priority 20: it leaves a brand that is already
        // there alone, and takes over from product_brand when this gave none.
        if (!isset($markup['brand'])) {
            $brand = $this->get_woo_brand($product->get_id(), $this->settings->get_merchant_settings()['brand_taxonomy']);
            if ($brand) {
                $markup['brand'] = $brand;
            }
        }

        return $markup;
    }

    /**
     * A variable product's own page: WooCommerce's node as a ProductGroup (1.3.15).
     *
     * Under a takeover this node is dropped at priority 99 and TamRank's own
     * Product gets the same treatment in add_woo_product_fields(). The scan for
     * other schema reads WooCommerce's page as it is.
     *
     * The group is printed here and not by WooCommerce: its printer HTML-escapes
     * JSON, so the second "&" of a variant's URL would reach a reader as "&amp;"
     * and the page would no longer preselect that variant. An empty array makes
     * WC_Structured_Data::set_data() leave the node out.
     *
     * @since 1.3.15
     * @param array           $markup  The Product WooCommerce is about to print.
     * @param WC_Product|null $product The product.
     * @return array
     */
    public function group_woo_product($markup, $product = null) {
        if (!is_array($markup) || !is_singular('product') || isset($_GET['tamrank_skip_schema']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection; no state-changing action.
            || tamrank_schema_type_is_taken_over('Product') || !$this->may_extend_woo_product($product)) {
            return $markup;
        }

        // A list of related products on this page is not this page's product.
        if ((int) $product->get_id() !== (int) get_queried_object_id()) {
            return $markup;
        }

        $group = $this->group_variants($markup, $product, true);
        if ($group === $markup) {
            return $markup;
        }

        $this->woo_product_group = $group;

        return array();
    }

    /**
     * @since 1.3.15
     */
    public function print_woo_product_group() {
        if ($this->woo_product_group) {
            // Without indentation: 200 variants would double in weight for nobody.
            $this->output_json_ld(array('@context' => 'https://schema.org') + $this->woo_product_group, 0);
        }
    }

    /**
     * @since 1.3.15
     * @param array      $node                Product node with its offers.
     * @param WC_Product $product             The product.
     * @param bool       $needs_delivery_time See add_merchant_fields().
     * @return array The ProductGroup, or the node as it came in.
     */
    private function group_variants($node, $product, $needs_delivery_time) {
        if (null === $this->product_group) {
            $this->product_group = new TAMRANK_Schema_Product_Group();
        }
        return $this->product_group->from_product($node, $product, function ($item) use ($needs_delivery_time) {
            $fields = array();
            $this->add_merchant_fields($fields, $item, $needs_delivery_time);

            return isset($fields['shippingDetails']) ? $fields['shippingDetails'] : null;
        });
    }

    /**
     * The Brand node from a product's first term in a taxonomy.
     *
     * @since 1.3.15
     * @param int    $post_id  Product ID.
     * @param string $taxonomy Taxonomy, '' for none.
     * @return array|null
     */
    private function get_woo_brand($post_id, $taxonomy) {
        if ('' === $taxonomy || !taxonomy_exists($taxonomy)) {
            return null;
        }

        $terms = get_the_terms($post_id, $taxonomy);
        if (empty($terms) || is_wp_error($terms)) {
            return null;
        }

        return array(
            '@type' => 'Brand',
            'name'  => wp_specialchars_decode($terms[0]->name),
        );
    }

    /**
     * The gallery photos behind the main image, and the category path.
     *
     * Rank Math's form: "Parent > Child" of the primary category. A category
     * or an image list someone else already set stays.
     *
     * @since 1.3.15
     * @param array      $node    Product node, by reference.
     * @param WC_Product $product The product.
     */
    private function add_woo_gallery_and_category(&$node, $product) {
        $gallery = array_filter(array_map('wp_get_attachment_url', $product->get_gallery_image_ids()));
        if ($gallery && (!isset($node['image']) || !isset($node['image'][0]) || is_string($node['image']))) {
            $images        = isset($node['image']) ? array($node['image']) : array();
            $node['image'] = array_values(array_unique(array_merge($images, $gallery), SORT_REGULAR));
        }

        if (!isset($node['category'])) {
            $term = tamrank_get_primary_category_term($product->get_id(), 'product_cat');
            // Woo's default category says nothing about the product.
            if ($term && (int) $term->term_id !== (int) get_option('default_product_cat')) {
                $names = array();
                foreach (array_reverse(get_ancestors($term->term_id, 'product_cat', 'taxonomy')) as $parent_id) {
                    $parent = get_term($parent_id, 'product_cat');
                    if ($parent instanceof WP_Term) {
                        $names[] = wp_specialchars_decode($parent->name);
                    }
                }
                $names[]          = wp_specialchars_decode($term->name);
                $node['category'] = implode(' > ', $names);
            }
        }
    }

    /**
     * May TamRank add to the Product WooCommerce prints for this product?
     *
     * Only where TamRank would speak about the page itself: not next to another
     * SEO plugin, and not on a product whose schema is switched off or closed.
     *
     * @since 1.3.15
     * @param mixed $product The product from Woo's filter.
     * @return bool
     */
    private function may_extend_woo_product($product) {
        if (!$product instanceof WC_Product || $this->steps_aside()) {
            return false;
        }

        $post = get_post($product->get_id());

        return $post instanceof WP_Post
            && !$this->is_afgeschermd($post)
            && $this->is_schema_enabled($post->ID)
            && 'geen' !== self::bepaal_bron($post->ID);
    }

    /**
     * Genereer schema preview voor metabox
     * Gebruikt dezelfde logica als de echte schema output
     *
     * With $als_bezoeker (the editor's JSON-LD preview, 1.3.12) the values the
     * graph takes from the page content come from the stored outcome of the
     * background check, the row a visitor's response reads, and the strings are
     * plain text as output_json_ld() prints them. Without a valid row they are
     * computed as before. Without it (the chips) nothing changes.
     *
     * @param WP_Post $post Post object
     * @param string $bron Schema bron (automatisch, handmatig, template)
     * @param bool   $als_bezoeker Show what a visitor's response prints.
     * @return array|null Schema array voor preview
     */
    public function get_schema_preview( $post, $bron = 'automatisch', $als_bezoeker = false ) {
        if ( ! $post ) {
            return null;
        }
        if ( $als_bezoeker ) {
            self::$voorbeeld_als_bezoeker = (int) $post->ID;
            try {
                $schema = $this->get_schema_preview( $post, $bron );
            } finally {
                self::$voorbeeld_als_bezoeker = 0;
            }
            return null === $schema ? null : self::platte_tekst( $schema );
        }

        // Zorg dat detector_manager geïnitialiseerd is
        if ( ! $this->detector_manager && class_exists( 'TAMRANK_Schema_Detector_Manager' ) ) {
            $this->detector_manager = TAMRANK_Schema_Detector_Manager::krijg_instantie();
        }

        $schemas = array();

        // Same composition and finishing as the page output (criterion 12), so
        // the preview carries the publisher reference the visitor gets.
        $entity_id = $this->get_entity_id();

        if ( $bron === 'automatisch' || $bron === 'handmatig' ) {
            $schemas = $this->bouw_automatische_nodes( $post, $entity_id );
        } elseif ( $bron === 'template' ) {
            $template = $this->get_post_template( $post->ID );
            if ( $template ) {
                $page_schema = $this->build_schema( $post, $template );
                if ( ! empty( $page_schema ) ) {
                    $schemas[] = $this->maak_node_af( $page_schema, $post, $entity_id );
                }
            }
        }

        // Next to another SEO plugin the page prints only the types that plugin
        // does not write (render_schema()); the preview and the chips read from
        // here, so they show the same pruned set (1.3.12).
        if ( ! empty( $schemas ) && $this->steps_aside() ) {
            $schemas = tamrank_coexist_prune_graph( $schemas, $entity_id );
        }

        if ( empty( $schemas ) ) {
            return null;
        }

        // Retourneer enkele schema of @graph array
        if ( count( $schemas ) === 1 ) {
            return $schemas[0];
        }

        return array(
            '@context' => 'https://schema.org',
            '@graph'   => $schemas,
        );
    }

    /**
     * Geef de @type's die ECHT in de gerenderde schema-output zitten.
     *
     * Bron-van-waarheid voor de chips in de metabox: de detector beveelt extra
     * schema's aan op score, maar build_extra_schemas() dropt elk type waarvan
     * build_X() null/leeg teruggeeft (bv. HowTo zonder stappen, FAQ zonder Q&A).
     * Wie de chips uit deze lijst voedt, kan nooit een chip tonen zonder
     * bijbehorende JSON-LD. Gebruikt exact dezelfde build als get_schema_preview().
     *
     * @param WP_Post $post Post object
     * @param string  $bron Schema bron (automatisch, handmatig, template)
     * @return array Lijst van @type strings die daadwerkelijk worden geoutput
     */
    public function get_renderable_types( $post, $bron = 'automatisch' ) {
        $preview = $this->get_schema_preview( $post, $bron );
        $types   = array();

        if ( is_array( $preview ) ) {
            if ( isset( $preview['@graph'] ) && is_array( $preview['@graph'] ) ) {
                // Meerdere nodes: verzamel @type uit elke node
                foreach ( $preview['@graph'] as $node ) {
                    if ( is_array( $node ) && isset( $node['@type'] ) && is_string( $node['@type'] ) ) {
                        $types[] = $node['@type'];
                    }
                }
            } elseif ( isset( $preview['@type'] ) && is_string( $preview['@type'] ) ) {
                // get_schema_preview() geeft bij precies één schema de bare node terug
                $types[] = $preview['@type'];
            }
        }

        return array_values( array_unique( $types ) );
    }

    /**
     * Render schema markup in wp_head
     */
    public function render_schema() {
        global $post;

        // A page whose graph reads the page source waits for the template's own
        // render of it instead of rendering the content here a second time.
        if ( ! self::$bouwt_uitgesteld && false !== self::$uitgesteld ) {
            if ( 'head' === self::$uitgesteld ) {
                // Filled with the graph once the page is complete.
                echo '<!-- tamrank-schema:' . esc_html( self::$plaatshouder_token ) . " -->\n";
            }
            return;
        }

        // A visitor's graph with footer placement waits for wp_footer, where
        // render_bezoek_footer() prints it: same spot as before, no buffer.
        if ( ! self::$bouwt_uitgesteld && ! self::$bezoek_footer && $this->bezoek_in_footer() ) {
            return;
        }

        // Skip schema output als we via HTTP request worden aangeroepen voor content parsing
        // Dit voorkomt recursie en dubbele schema output
        if ( isset( $_GET['tamrank_skip_schema'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['tamrank_skip_schema'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection (admin page / OAuth callback / menu detection); no state-changing action to protect.
            return;
        }

        // Check if using Custom JSON-LD instead of standard organization schema
        $entity_type = $this->settings->get_setting('entity_type', 'Organization');

        if ($entity_type === 'Custom') {
            // Output custom JSON-LD only. It stands in for the site entity,
            // which another active SEO plugin already describes.
            if (!$this->steps_aside()) {
                $this->output_global_custom_jsonld();
            }

            // Still add page-specific schemas if on singular post
            $this->render_page_specific_schema($post);

            $product_list = $this->product_list->node();
            if ($product_list) {
                $this->output_json_ld(array('@context' => 'https://schema.org', '@graph' => array($product_list)));
            }
            return;
        }

        // Build schema graph
        $graph = array();

        // The entity node, and the @id every other node points at.
        $entity_id = $this->get_entity_id();
        if ($entity_type === 'LocalBusiness') {
            // Own builder, own @id. Full node on every page since 1.3.17.2
            // (see should_render_full_localbusiness()).
            $entity_schema = $this->settings->get_localbusiness_schema(null, $this->should_render_full_localbusiness());
        } else {
            $entity_schema = $this->settings->get_organization_schema();
            if (!empty($entity_schema)) {
                $entity_schema['@id'] = $entity_id;
            }
        }

        if (!empty($entity_schema)) {
            $this->add_entity_return_policy($entity_schema);
            $graph[] = $entity_schema;
        }

        // Add website schema
        $website_schema = array(
            '@type' => 'WebSite',
            '@id' => home_url('/#website'),
            'url' => home_url(),
            'name' => get_bloginfo('name'),
            'publisher' => array(
                '@id' => $entity_id
            ),
            // The site's language, and the search box a search engine may offer
            // straight in the result. Both are what Yoast puts on this node, and
            // a site that migrates over should not lose them.
            'inLanguage' => get_bloginfo('language') ?: 'nl-NL',
            'potentialAction' => array(
                array(
                    '@type' => 'SearchAction',
                    'target' => array(
                        '@type' => 'EntryPoint',
                        'urlTemplate' => home_url('/') . '?s={search_term_string}',
                    ),
                    'query-input' => array(
                        '@type' => 'PropertyValueSpecification',
                        'valueRequired' => true,
                        'valueName' => 'search_term_string',
                    ),
                ),
            ),
        );

        // Taken-over or chosen website name (1.3.14): name replaces the site
        // title, alternateName only when filled. Read raw from the option so a
        // site without the keys keeps exactly the node it had.
        $tr_global = get_option('tamrank_schema_global_settings', array());
        if (is_array($tr_global)) {
            if (!empty($tr_global['website_name']) && is_string($tr_global['website_name'])) {
                $website_schema['name'] = $tr_global['website_name'];
            }
            if (!empty($tr_global['website_alternate_name']) && is_string($tr_global['website_alternate_name'])) {
                $website_schema['alternateName'] = $tr_global['website_alternate_name'];
            }
        }

        $graph[] = $website_schema;

        // Add page-specific schema if on singular post
        if (is_singular() && isset($post) && !$this->is_afgeschermd($post)) {
            // Check if schema is enabled for this post
            if ($this->is_schema_enabled($post->ID)) {
                // Bepaal de schema bron (gedeeld met de metabox)
                $schema_bron = self::bepaal_bron($post->ID);

                // Bij "geen" bron, voeg geen schema toe
                if ($schema_bron === 'geen') {
                    // Skip page-specific schema
                } elseif ($schema_bron === 'template') {
                    // Template-gebaseerde schema, ook de terugval voor een onbekende bron
                    $template = $this->get_post_template($post->ID);
                    if ($template) {
                        $page_schema = $this->build_schema($post, $template);
                        if (!empty($page_schema)) {
                            $graph[] = $this->maak_node_af($page_schema, $post, $entity_id);
                        }
                    }
                } else {
                    // Automatisch (ook leeg en legacy handmatig): paginanode plus de extra's (FAQ, HowTo, VideoObject)
                    foreach ($this->bouw_automatische_nodes($post, $entity_id) as $node) {
                        $graph[] = $node;
                    }
                }
            }
        }

        // The products on a shop or category page (1.3.15).
        $product_list = $this->product_list->node();
        if ($product_list) {
            $graph[] = $product_list;
        }

        if (empty($graph)) {
            return;
        }

        // Build final schema with @graph
        $schema_data = array(
            '@context' => 'https://schema.org',
            '@graph' => $graph
        );

        // The deferred build waits with the filter until the page proved what
        // it read: a build that is thrown away never reaches the filter.
        if (self::$wacht_op_filter) {
            self::$graaf_wacht = array($schema_data, $post ?? null, $graph, $entity_id);
            return;
        }
        $this->geef_graaf_uit($schema_data, $post ?? null, $graph, $entity_id);
    }

    /**
     * Filter the finished graph, let it step aside next to another SEO plugin,
     * and print it.
     *
     * @since 1.3.12 (split from render_schema())
     * @param array        $schema_data The graph with its @context.
     * @param WP_Post|null $post        The post it is for.
     * @param array        $graph       The nodes before the filter.
     * @param string       $entity_id   The site entity's @id.
     */
    private function geef_graaf_uit($schema_data, $post, $graph, $entity_id) {
        // Allow filtering before output
        $schema_data = apply_filters('tamrank_schema_graph', $schema_data, $post, $graph);

        // Next to another SEO plugin only the types it does not write itself
        // remain (1.3.12). Inline, after the filter, so whatever was added to
        // the graph steps aside the same way; never as a callback on
        // tamrank_schema_graph, which PRO reads as competing output.
        if ($this->steps_aside() && is_array($schema_data) && isset($schema_data['@graph']) && is_array($schema_data['@graph'])) {
            $schema_data['@graph'] = tamrank_coexist_prune_graph($schema_data['@graph'], $entity_id);
            if (empty($schema_data['@graph'])) {
                return;
            }
        }

        // Output JSON-LD
        $this->output_json_ld($schema_data);
    }

    /**
     * Does TamRank leave the overlapping schema to another SEO plugin on this
     * request? See tamrank_coexist_steps_aside().
     *
     * @since 1.3.12
     * @return bool
     */
    private function steps_aside() {
        return function_exists('tamrank_coexist_steps_aside') && tamrank_coexist_steps_aside();
    }

    /**
     * Where a graph that reads the page source goes: 'head' or 'footer'.
     *
     * Footer keeps the wp_footer position; head keeps a position in wp_head.
     * With WordPress' template buffer (WP 6.9+), either placeholder is filled
     * after the other buffer filters. Older versions use our own page buffer.
     * Both build the graph from this response's own render.
     *
     * @since 1.3.11
     * @return string 'head' or 'footer'.
     */
    public function plaatsing() {
        /**
         * Filter where the JSON-LD of a page whose graph reads the rendered page
         * goes: 'footer' (at the wp_footer position) or 'head' (a placeholder in
         * wp_head, filled once the page is complete). Pages that do not read
         * the page source always keep their JSON-LD in wp_head.
         *
         * @since 1.3.11
         * @param string $plaatsing 'head' or 'footer'.
         */
        $plaatsing = apply_filters( 'tamrank_schema_placement', self::STANDAARD_PLAATSING );
        return in_array( $plaatsing, array( 'head', 'footer' ), true ) ? $plaatsing : self::STANDAARD_PLAATSING;
    }

    /**
     * Should this response build its graph from its own render, after it?
     *
     * Only a visitor's singular page whose graph reads the page source, and
     * never a page that is closed to this visitor (no page schema is built).
     *
     * @since 1.3.11
     * @param WP_Post|null $post The queried post.
     * @return bool
     */
    private function stel_uit( $post ) {
        // Only the background check of this post reads the page (1.3.11).
        if ( null === self::$proef ) {
            return false;
        }
        self::$proef_reden = 'geen-pagina';
        if ( is_admin() || ! is_singular() || ! $post instanceof WP_Post || ! $this->is_html_respons() ) {
            return false;
        }
        if ( (int) $post->ID !== (int) get_queried_object_id() ) {
            return false;
        }
        self::$proef_reden = 'uitgezet';
        if ( isset( $_GET['tamrank_skip_schema'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection; no state-changing action.
            return false;
        }

        /**
         * Filter whether a graph that reads the rendered page is built after the
         * page, from this response's own render (default). Returning false keeps
         * the whole graph inside the wp_head callback, as before 1.3.11, but a
         * visitor's response still never reads a stored copy or renders the
         * content a second time: content-derived nodes are then left out.
         *
         * @since 1.3.11
         * @param bool    $laat True to build after the page.
         * @param WP_Post $post The queried post.
         */
        if ( ! apply_filters( 'tamrank_schema_render_late', true, $post ) ) {
            return false;
        }

        /**
         * Filter the largest page, in HTML tags, whose content a visitor's
         * response reads for its graph. Over it, on post_content here or on
         * the page printed up to wp_footer, the graph keeps everything that
         * does not come from the content, as with tamrank_schema_render_late
         * off. 0 or less: no limit.
         *
         * @since 1.3.11
         * @param int     $grens Tag limit.
         * @param WP_Post $post  The queried post.
         */
        self::$leesgrens = max( 0, (int) apply_filters( 'tamrank_schema_read_max_tags', self::STANDAARD_LEESGRENS, $post ) );
        self::$proef_reden = 'te-groot';
        if ( self::te_groot_om_te_lezen( $post->post_content ) ) {
            return false;
        }

        self::$proef_reden = 'afgeschermd';
        if ( $this->is_afgeschermd( $post ) ) {
            return false;
        }
        self::$proef_reden = 'niet-nodig';
        if ( ! $this->leest_paginabron( $post ) ) {
            return false;
        }
        self::$proef_reden = '';
        return true;
    }

    /**
     * Is this HTML over the tag limit of this response? Counts tag openings,
     * not comments: no parse, so the check itself costs next to nothing.
     *
     * @since 1.3.11
     * @param string $html Content or page HTML.
     * @return bool
     */
    private static function te_groot_om_te_lezen( $html ) {
        $html = (string) $html;
        return self::$leesgrens > 0 && substr_count( $html, '<' ) - substr_count( $html, '<!--' ) > self::$leesgrens;
    }

    /**
     * Does a visitor's render of this post read the page source?
     *
     * True when the schema engine was applied, when the effective choice has
     * an extra type built from the content (FAQ, HowTo, video, image), or when
     * the page node has no description of its own and takes it from the content.
     *
     * @since 1.3.11
     * @param WP_Post $post Post object.
     * @return bool
     */
    public function leest_paginabron( WP_Post $post ) {
        $uitkomst = TAMRANK_Schema_Motor::uitkomst( $post->ID );
        if ( ! empty( $uitkomst['motor']['toegepast'] ) ) {
            return true;
        }
        $effectief = $this->detector_manager ? $this->detector_manager->krijg_effectief_schema( $post->ID ) : null;
        if ( $effectief && array_intersect( $effectief->get_extra_types(), array( 'FAQPage', 'HowTo', 'VideoObject', 'ImageObject' ) ) ) {
            return true;
        }
        // Without its own description the page node takes one from the content.
        return '' === (string) get_post_meta( $post->ID, '_tam_rank_meta_description', true );
    }

    /**
     * The content a text field of the graph may be taken from.
     *
     * Outside a visitor's response this is the raw post_content, as always. A
     * visitor's response takes only the read source of this response (its own
     * the_content render or the main content of its own page), and nothing
     * when there is none: the raw content still holds what a membership
     * plugin hides, behind a shortcode or in a restricted block (1.3.11).
     *
     * @since 1.3.11
     * @param WP_Post $post Post object.
     * @return string
     */
    private function tekstbron( $post ) {
        if ( ! $this->is_bezoekersrender() ) {
            return (string) $post->post_content;
        }
        $id = (int) $post->ID;
        if ( ! isset( self::$leesbron_cache[ $id ] ) ) {
            return '';
        }
        $bron = self::$leesbron_cache[ $id ];
        return isset( $bron['publiek_html'] ) ? $bron['publiek_html'] : self::publieke_inhoud( $bron['html'] );
    }

    /**
     * The content a description is taken from: tekstbron(), or in a
     * visitor's response with a thin capture that the main content proves,
     * only that capture (see bouw_uit_leesbron()). A visitor's response that
     * reads the main content of the page without such a capture takes no
     * description from it.
     *
     * @since 1.3.11
     * @param WP_Post $post Post object.
     * @return string
     */
    private function beschrijvingsbron( $post ) {
        $id = (int) $post->ID;
        if ( $this->is_bezoekersrender() && isset( self::$leesbron_cache[ $id ] ) ) {
            $bron = self::$leesbron_cache[ $id ];
            if ( isset( $bron['beschrijving_html'] ) ) {
                return $bron['beschrijving_html'];
            }
            // Without a proven capture the description reads nothing: the main
            // content of the whole page is no description of this post (a
            // template without the_content keeps only the theme around it).
            if ( 'response-body' === $bron['label'] ) {
                return '';
            }
        }
        return $this->tekstbron( $post );
    }

    /**
     * The excerpt a description falls back to.
     *
     * Outside a visitor's response this is get_the_excerpt(), as always. A
     * visitor's response takes it from its own read source only: without a
     * hand-written excerpt get_the_excerpt() renders the raw content through
     * the_content a second time, outside the loop, where a paywall that only
     * cuts the main-loop content shows everything (1.3.11).
     *
     * @since 1.3.11
     * @param WP_Post $post Post object.
     * @return string
     */
    private function samenvatting( $post ) {
        if ( ! $this->is_bezoekersrender() ) {
            return (string) get_the_excerpt( $post );
        }
        return $this->uit_inhoud( $post, 'samenvatting', function () use ( $post ) {
            $tekst = wp_strip_all_tags( preg_replace( '/\[[^\]]*\]/', '', $this->beschrijvingsbron( $post ) ) );
            return wp_trim_words( $tekst, 55, '' );
        } );
    }

    /**
     * One value the graph takes from the page content (a read site).
     *
     * - In the background check's own render, while the deferred graph is
     *   built: computed exactly as before and recorded for the stored outcome.
     * - In a visitor's response for the queried post: the stored value when
     *   the outcome is valid (TAMRANK_Inhoud_Uitkomst::voor()); otherwise the
     *   computation, which without a read source gives what
     *   tamrank_schema_render_late off gives (nothing from the content).
     * - Elsewhere (admin, cron): computed as always.
     *
     * @since 1.3.11
     * @param WP_Post  $post    Post object.
     * @param string   $plek    Name of the read site.
     * @param callable $bereken Computes the value.
     * @return mixed
     */
    private function uit_inhoud( $post, $plek, $bereken ) {
        // The editor's preview reads what the visitor's response reads.
        if ( $post instanceof WP_Post && self::$voorbeeld_als_bezoeker === (int) $post->ID && class_exists( 'TAMRANK_Inhoud_Uitkomst', false ) ) {
            $waarden = TAMRANK_Inhoud_Uitkomst::voor( $post );
            return is_array( $waarden ) && array_key_exists( $plek, $waarden ) ? $waarden[ $plek ] : $bereken();
        }
        if ( ! $post instanceof WP_Post || ! $this->is_bezoekersrender() || (int) $post->ID !== (int) get_queried_object_id() ) {
            return $bereken();
        }
        if ( null !== self::$proef ) {
            if ( ! self::$bouwt_uitgesteld ) {
                return $bereken();
            }
            if ( ! array_key_exists( $plek, self::$opname ) ) {
                self::$opname[ $plek ] = $bereken();
            }
            return self::$opname[ $plek ];
        }
        $waarden = class_exists( 'TAMRANK_Inhoud_Uitkomst', false ) ? TAMRANK_Inhoud_Uitkomst::voor( $post ) : null;
        if ( is_array( $waarden ) && array_key_exists( $plek, $waarden ) ) {
            return $waarden[ $plek ];
        }
        return $bereken();
    }

    /**
     * Note that the check's graph went into the page (called where the graph
     * leaves for the page: plaats_in() and the direct prints).
     *
     * @since 1.3.11
     * @param string $json The graph that went in, '' when none.
     */
    private static function markeer_geplaatst( $json ) {
        if ( null !== self::$proef && '' !== (string) $json ) {
            self::$opname_geplaatst = true;
        }
    }

    /**
     * Should a visitor's graph wait for wp_footer? Only with footer placement,
     * tamrank_schema_render_late on, and for a page whose graph reads the page
     * source, where 1.3.11 put it at wp_footer too. No page is read here.
     *
     * @since 1.3.11
     * @return bool
     */
    private function bezoek_in_footer() {
        if ( null !== self::$proef || is_admin() || ! is_singular() ) {
            return false;
        }
        $doel = get_queried_object();
        if ( ! $doel instanceof WP_Post || 'footer' !== $this->plaatsing() || ! $this->is_html_respons() ) {
            return false;
        }
        /** This filter is documented in stel_uit(). */
        if ( ! apply_filters( 'tamrank_schema_render_late', true, $doel ) ) {
            return false;
        }
        return ! $this->is_afgeschermd( $doel ) && $this->leest_paginabron( $doel );
    }

    /**
     * Footer placement for a visitor: print the graph at wp_footer, directly.
     *
     * @since 1.3.11
     */
    public function render_bezoek_footer() {
        if ( ! $this->bezoek_in_footer() ) {
            return;
        }
        global $post;
        $vorige = $post;
        $post   = get_queried_object(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
        self::$bezoek_footer = true;
        try {
            $this->render_schema();
        } finally {
            self::$bezoek_footer = false;
            $post = $vorige; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restores the value from above.
        }
    }

    /**
     * The background check's render ends: store what it found, on shutdown
     * after WordPress flushed every buffer (priority 1), so never inside an
     * output handler.
     *
     * @since 1.3.11
     */
    public function sluit_proef() {
        if ( null === self::$proef ) {
            return;
        }
        $proef       = self::$proef;
        self::$proef = null;
        $doel        = get_queried_object();
        if ( ! $doel instanceof WP_Post ) {
            return;
        }
        if ( false === self::$uitgesteld ) {
            $status = 'geen';
            $reden  = '' !== self::$proef_reden ? self::$proef_reden : 'bewijs';
        } elseif ( self::$opname_geplaatst && 'none' !== self::$opname_label ) {
            $status = 'ok';
            $reden  = '';
        } else {
            $status = 'geen';
            $reden  = self::$te_groot ? 'te-groot' : ( self::$onleesbaar ? 'onleesbaar' : 'bewijs' );
        }
        TAMRANK_Inhoud_Uitkomst::sluit_proef( $doel, $proef, $status, $reden, 'ok' === $status ? self::begrens_afbeeldingen( self::$opname, $doel ) : array() );
    }

    /**
     * Keep a gallery from costing a page its whole outcome. Only when the row
     * would go over the stored ceiling: keep the first N ImageObjects (30,
     * filterable), and while the row without its copied text is still over
     * it, halve N. The text is shortened after this (binnen_plafond()), so a
     * page that fits now stays exactly as it was.
     *
     * @since 1.3.12
     * @param array   $waarden The check's recorded values.
     * @param WP_Post $post    Post object.
     * @return array
     */
    private static function begrens_afbeeldingen( array $waarden, WP_Post $post ) {
        if ( empty( $waarden['extra_ImageObject'] ) || ! is_array( $waarden['extra_ImageObject'] ) ) {
            return $waarden;
        }
        $max = TAMRANK_Inhoud_Uitkomst::max_bytes();
        // The rest of the row: key, base, generation, check id, status.
        $kop = strlen( TAMRANK_Inhoud_Uitkomst::basis( $post ) ) + 512;
        if ( $kop + strlen( serialize( $waarden ) ) <= $max ) {
            return $waarden;
        }
        /**
         * Filter how many ImageObjects a stored content outcome keeps when the
         * page's outcome would otherwise be too large to keep at all.
         *
         * @since 1.3.12
         * @param int     $aantal Default 30.
         * @param WP_Post $post   Post object.
         */
        $aantal  = max( 0, (int) apply_filters( 'tamrank_schema_max_stored_image_objects', 30, $post ) );
        $beelden = array_values( $waarden['extra_ImageObject'] );
        while ( true ) {
            $waarden['extra_ImageObject'] = array_slice( $beelden, 0, $aantal );
            $zonder_tekst                 = $waarden;
            if ( isset( $zonder_tekst['tekst'] ) && is_string( $zonder_tekst['tekst'] ) ) {
                $zonder_tekst['tekst'] = '';
            }
            if ( 0 === $aantal || $kop + strlen( serialize( $zonder_tekst ) ) <= $max ) {
                return $waarden;
            }
            $aantal = intdiv( $aantal, 2 );
        }
    }

    /**
     * Is this a visitor's front-end response? It reads only its own render,
     * never a stored page source, and never renders the content again.
     *
     * @since 1.3.11
     * @return bool
     */
    private function is_bezoekersrender() {
        return ! is_admin() && did_action( 'template_redirect' ) > 0;
    }

    /**
     * Start of every request: nothing of a previous request may carry over in
     * a PHP worker that is reused.
     *
     * @since 1.3.11
     */
    public function begin_verzoek() {
        self::$rendered_content_cache = array();
        self::$rendered_label_cache   = array();
        self::$leesbron_cache         = array();
        self::$vangst                 = array();
        self::$vangst_diepte          = 0;
        self::$uitgesteld             = false;
        self::$buffer_level           = 0;
        self::$footer_doorgestuurd     = '';
        self::$buffer_soort           = '';
        self::$plaatshouder           = '';
        self::$plaatshouder_token     = '';
        self::$klaar                  = null;
        self::$uitgesteld_geplaatst   = false;
        self::$bouwt_uitgesteld       = false;
        self::$plaatshouder_weg       = false;
        self::$plaats_bij_sluiten     = false;
        self::$gelezen                = null;
        self::$leesgrens              = 0;
        self::$te_groot               = false;
        self::$onleesbaar             = false;
        self::$graaf_wacht            = null;
        self::$wacht_op_filter        = false;
        self::$proef                  = null;
        self::$proef_reden            = '';
        self::$opname                 = array();
        self::$opname_label           = '';
        self::$opname_geplaatst       = false;
        self::$bezoek_footer          = false;
    }

    /**
     * Decide, before the template renders, whether this response builds its
     * graph after the page, and prepare the placement.
     *
     * Deciding here and not in wp_head lets the capture see a block theme's
     * content, which WordPress renders before wp_head.
     *
     * @since 1.3.11
     */
    public function beslis_uitstel() {
        // The gate of the background check: only its own request, with the
        // right one-time token, takes the late route below.
        if ( null === self::$proef && is_singular() && class_exists( 'TAMRANK_Inhoud_Uitkomst', false ) ) {
            $kandidaat = get_queried_object();
            if ( $kandidaat instanceof WP_Post && (int) $kandidaat->ID === (int) get_queried_object_id() ) {
                self::$proef = TAMRANK_Inhoud_Uitkomst::open_poort( $kandidaat );
                if ( null !== self::$proef ) {
                    TAMRANK_Inhoud_Uitkomst::markeer_respons( self::$proef );
                }
            }
        }
        if ( false !== self::$uitgesteld ) {
            return;
        }
        $doel = get_queried_object();
        if ( ! $doel instanceof WP_Post || ! $this->stel_uit( $doel ) ) {
            return;
        }
        self::$uitgesteld         = $this->plaatsing();
        // The parser reads this response's page later, from an output
        // handler; load it now, before any handler is registered.
        self::laad_html_api();
        self::$plaatshouder_token = bin2hex( random_bytes( 8 ) );
        self::$plaatshouder       = '<!-- tamrank-schema:' . self::$plaatshouder_token . ' -->';
        if ( 'head' !== self::$uitgesteld ) {
            return;
        }

        // WordPress 6.9+ buffers the template itself and lets a filter rewrite
        // it; use that buffer instead of stacking a second one on top of it.
        // Last in line: the graph goes into the page as the other filters left it.
        add_filter( 'wp_template_enhancement_output_buffer', array( $this, 'vul_core_buffer' ), PHP_INT_MAX );
        // Since WP 6.9; called by name so older versions (6.0+) skip it cleanly.
        $core_buffer = 'wp_should_output_buffer_template_for_enhancement';
        if ( function_exists( $core_buffer ) && $core_buffer() ) {
            self::$buffer_soort = 'core';
            return;
        }
        remove_filter( 'wp_template_enhancement_output_buffer', array( $this, 'vul_core_buffer' ), PHP_INT_MAX );
        self::$buffer_soort = 'eigen';
        ob_start( array( $this, 'vul_plaatshouder' ) );
        self::$buffer_level = ob_get_level();
    }

    /**
     * Footer placement: buffer the page from the end of wp_head, so the head's
     * styles and scripts are never held back.
     *
     * @since 1.3.11
     */
    public function open_footerbuffer() {
        if ( 'footer' !== self::$uitgesteld || self::$buffer_level > 0 || self::$bouwt_uitgesteld ) {
            return;
        }
        // Core still owns final placement, after its other filters. Keep our
        // lifecycle observer above it: core invokes no filter/action on CLEAN,
        // and skips the HTML filter if the Content-Type changes later.
        self::$buffer_soort = 'eigen';
        foreach ( ob_get_level() > 0 ? ob_get_status( true ) : array() as $status ) {
            if ( isset( $status['name'] ) && false !== strpos( (string) $status['name'], 'wp_finalize_template_enhancement_output_buffer' ) ) {
                self::$buffer_soort = 'core';
                add_filter( 'wp_template_enhancement_output_buffer', array( $this, 'vul_core_buffer' ), PHP_INT_MAX );
                break;
            }
        }
        ob_start( array( $this, 'bewaak_footerbuffer' ) );
        self::$buffer_level = ob_get_level();
    }

    /**
     * Count the_content nesting, so only the outermost call is captured.
     *
     * @since 1.3.11
     * @param string $content Content.
     * @return string Unchanged.
     */
    public function vang_begin( $content ) {
        if ( false !== self::$uitgesteld && ! self::$bouwt_uitgesteld ) {
            self::$vangst_diepte++;
        }
        return $content;
    }

    /**
     * Keep the main-loop `the_content` output of the queried post: the page
     * source exactly as this visitor gets it, held for this response only.
     *
     * Only the outermost call in the loop counts, and of those the longest, so
     * a nested call or an excerpt never becomes the source.
     *
     * @since 1.3.11
     * @param string $content Filtered content.
     * @return string Unchanged.
     */
    public function vang_paginabron( $content ) {
        if ( false === self::$uitgesteld || self::$bouwt_uitgesteld ) {
            return $content;
        }
        $buitenste = 1 === self::$vangst_diepte;
        self::$vangst_diepte = max( 0, self::$vangst_diepte - 1 );
        if ( ! $buitenste || is_admin() || ! is_main_query() || ! in_the_loop() ) {
            return $content;
        }
        $id = (int) get_the_ID();
        if ( $id > 0 && $id === (int) get_queried_object_id() ) {
            $content = (string) $content;
            if ( ! isset( self::$vangst[ $id ] ) || strlen( $content ) > strlen( self::$vangst[ $id ] ) ) {
                self::$vangst[ $id ] = $content;
            }
        }
        return $content;
    }

    /**
     * The content is complete at wp_footer: build the deferred graph here, from
     * the page as printed so far. Core-buffer placement keeps it separate from
     * the page until the final filter; only an unbuffered footer prints it now.
     *
     * @since 1.3.11
     */
    public function bouw_bij_footer() {
        if ( false === self::$uitgesteld || null !== self::$klaar || self::$uitgesteld_geplaatst || self::$plaats_bij_sluiten ) {
            return;
        }
        // The response can have changed since template_redirect/wp_head.
        // Core skips our final HTML filter for other MIME types, so never
        // leave a placeholder in them, even with another buffer on top.
        if ( ! $this->is_html_respons() ) {
            self::$uitgesteld_geplaatst = true;
            return;
        }
        $pagina = $this->lees_eigen_pagina();
        if ( null === $pagina ) {
            // Someone else's buffer lies on top of the page buffer, and what it
            // holds may still be rewritten when it closes. Nothing is built from
            // it here: shutdown reads the page once that buffer is closed.
            // Footer placement keeps its spot here.
            if ( 'footer' === self::$uitgesteld ) {
                self::$plaats_bij_sluiten = true;
                echo self::$plaatshouder . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed HTML comment with a hex token.
            }
            return;
        }
        if ( 'footer' === self::$uitgesteld && 'eigen' === self::$buffer_soort && self::$buffer_level > 0 && ob_get_level() === self::$buffer_level ) {
            ob_end_flush();
            self::$buffer_level = 0;
        }
        self::$klaar = $this->bouw_uitgesteld( $pagina );
        if ( self::$te_groot || ( self::$onleesbaar && null === self::plaatshouder_voor_parserfout( $pagina ) ) ) {
            // Nothing was read, so nothing needs the final page: print the
            // graph here instead of parsing the large page again for the
            // placeholder, which the page buffer then only removes. Also when
            // the parser stops before the placeholder, or before the footer
            // placeholder that would follow: it could never be found there.
            self::$uitgesteld_geplaatst = true;
            self::markeer_geplaatst( self::$klaar );
            echo self::$klaar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD built by output_json_ld().
            return;
        }
        if ( 'footer' === self::$uitgesteld ) {
            if ( 'core' === self::$buffer_soort && $this->paginabuffer_niveau() > 0 ) {
                echo self::$plaatshouder . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed HTML comment with a hex token.
                return;
            }
            self::$uitgesteld_geplaatst = true;
            if ( $this->is_html_respons() ) {
                self::markeer_geplaatst( self::$klaar );
                echo self::$klaar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD built by output_json_ld().
            }
        }
    }

    /**
     * Fallback on shutdown, for a theme without wp_footer() and for a page
     * that had someone else's buffer on top at wp_footer. Runs before
     * WordPress flushes the buffers (priority 1) and closes no buffer that is
     * not its own.
     *
     * @since 1.3.11
     */
    public function rond_uitgesteld_af() {
        if ( false === self::$uitgesteld || self::$uitgesteld_geplaatst ) {
            return;
        }
        // Not a page (another response took over, or no template ran): no graph.
        if ( ! did_action( 'wp_head' ) || ! $this->is_html_respons() ) {
            self::$uitgesteld_geplaatst = true;
            return;
        }
        if ( 'head' === self::$uitgesteld || ( 'core' === self::$buffer_soort && $this->paginabuffer_niveau() > 0 ) ) {
            if ( null === self::$klaar ) {
                $pagina = $this->lees_eigen_pagina();
                if ( null === $pagina ) {
                    // A buffer of someone else's is still open on top: build from it now, place when ours closes.
                    $this->bouw_onder_andermans_buffer();
                    return;
                }
                self::$klaar = $this->bouw_uitgesteld( $pagina );
            }
            // Even after an early head flush, the remaining owned buffer must
            // pass its final source proof. Its handler finds a safe body slot;
            // an already streamed response cannot authorize a cached graph.
            return;
        }

        // Footer placement without wp_footer(), or with someone else's buffer
        // on top at wp_footer: put the graph where wp_footer was, else before </body>.
        if ( 'core' === self::$buffer_soort ) {
            // Core's buffer was closed before the footer, and no footer action
            // placed a graph. The page has already streamed: appending here
            // would put JSON-LD after </html>, without a page to verify it against.
            self::$uitgesteld_geplaatst = true;
            return;
        }
        if ( null === $this->lees_eigen_pagina() ) {
            // A buffer of someone else's is still open on top: build from it now, place when ours closes.
            $this->bouw_onder_andermans_buffer();
            return;
        }
        self::$uitgesteld_geplaatst = true;
        if ( self::$buffer_level > 0 && ob_get_level() === self::$buffer_level ) {
            $pagina      = (string) ob_get_contents();
            self::$klaar = $this->bouw_uitgesteld( $pagina );
            ob_end_clean();
            self::$buffer_level = 0;
            self::markeer_geplaatst( self::$klaar );
            echo self::zet_in( $pagina, self::$klaar ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the page itself plus JSON-LD built by output_json_ld().
            return;
        }
        $json = $this->bouw_uitgesteld( '' );
        self::markeer_geplaatst( $json );
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD built by output_json_ld().
    }

    /**
     * The page printed so far, but only from a buffer that is ours or
     * WordPress' own template buffer and on top. Null when that buffer is
     * still open below someone else's (the page is read when it closes), ''
     * when there is none.
     *
     * @since 1.3.11
     * @return string|null
     */
    private function lees_eigen_pagina() {
        $niveau = $this->paginabuffer_niveau();
        if ( 0 === $niveau ) {
            return '';
        }
        if ( ob_get_level() !== $niveau ) {
            return null;
        }
        $prefix = 'core' === self::$buffer_soort && $niveau === self::$buffer_level ? self::$footer_doorgestuurd : '';
        return $prefix . (string) ob_get_contents();
    }

    /**
     * Find the page buffer even when another buffer lies on top. A theme may
     * have closed it early: do not leave a placeholder for a vanished buffer.
     * Only called outside output handlers.
     *
     * @since 1.3.11
     * @return int Buffer level, or zero when it is no longer open.
     */
    private function paginabuffer_niveau() {
        $stapel = ob_get_level() > 0 ? ob_get_status( true ) : array();
        $niveau = 0;
        foreach ( $stapel as $i => $status ) {
            $naam = isset( $status['name'] ) ? (string) $status['name'] : '';
            // The footer observer, when open, contains the newest page output
            // above core. Once it closes, read core itself again.
            if ( ( $i + 1 === self::$buffer_level && false !== strpos( $naam, __CLASS__ . '::' ) ) || ( 'core' === self::$buffer_soort && false !== strpos( $naam, 'wp_finalize_template_enhancement_output_buffer' ) ) ) {
                $niveau = $i + 1;
            }
        }
        return $niveau;
    }

    /**
     * Someone else's buffer still lies on top of the page buffer at shutdown:
     * build the graph now, outside any output handler, from the buffer on top
     * (the page buffer below it cannot be read without closing that buffer).
     *
     * Never built inside an output handler: PHP forbids output buffering
     * there, so a filter on the graph that buffers would end the request. But
     * that buffer may still rewrite what it holds when it closes, so the graph
     * goes into the page only when the page buffer closes and what was read is
     * still in the page then (bron_staat_in()).
     *
     * @since 1.3.11
     */
    private function bouw_onder_andermans_buffer() {
        self::$klaar              = $this->bouw_uitgesteld( (string) ob_get_contents(), false );
        self::$plaats_bij_sluiten = true;
    }

    /**
     * WordPress' template buffer (6.9+): fill the head or footer placeholder.
     * No WordPress work happens in here; the graph was built before.
     *
     * @since 1.3.11
     * @param string $buffer Whole page.
     * @return string
     */
    public function vul_core_buffer( $buffer ) {
        return $this->plaats_in( (string) $buffer );
    }

    /**
     * Output callback of our own head page buffer (before WP 6.9).
     *
     * @since 1.3.11
     * @param string $buffer Buffer contents.
     * @param int    $phase  PHP_OUTPUT_HANDLER_* bitmask.
     * @return string
     */
    public function vul_plaatshouder( $buffer, $phase ) {
        $buffer = (string) $buffer;
        if ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) {
            // The page was thrown away (another response took over): nothing to place.
            if ( $phase & PHP_OUTPUT_HANDLER_FINAL ) {
                self::$buffer_level         = 0;
                self::$uitgesteld_geplaatst = true;
            }
            return $buffer;
        }
        if ( ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) {
            // Flushed early: the placeholder cannot wait in output that is gone.
            $plek = self::vind_plaatshouder( $buffer );
            if ( $plek ) {
                self::$plaatshouder_weg = true;
                $buffer = substr_replace( $buffer, '', $plek[0], $plek[1] );
            }
            return $buffer;
        }
        self::$buffer_level = 0;
        return $this->plaats_in( $buffer );
    }

    /**
     * Replace the placeholder by the built graph; without the placeholder, put
     * it before </body>. Without a graph yet, only remove the placeholder.
     *
     * The graph was built before this page was final: a buffer that lay on
     * top, or another filter on WordPress' template buffer, may have rewritten
     * it since. So the graph goes in only when what it read is still in this
     * page; otherwise it is left out (fail closed).
     *
     * Runs inside output handlers: string work only, no WordPress filter or
     * action.
     *
     * @since 1.3.11
     * @param string $buffer Page HTML.
     * @return string
     */
    private function plaats_in( $buffer ) {
        $plek = self::vind_plaatshouder( $buffer );
        if ( null === self::$klaar || self::$uitgesteld_geplaatst || ! self::kop_is_html() ) {
            if ( $plek ) {
                self::$plaatshouder_weg = true;
                $buffer = substr_replace( $buffer, '', $plek[0], $plek[1] );
            }
            return $buffer;
        }
        self::$uitgesteld_geplaatst = true;
        $json = self::bron_staat_in( $buffer ) ? self::$klaar : '';
        self::markeer_geplaatst( $json );
        return self::zet_in( $buffer, $json );
    }

    /**
     * Put the graph where the placeholder is a real HTML comment, as the parse
     * in bron_staat_in() of this same page found it; else before </body>. A
     * copy of the marker in a script, attribute, template or other text is
     * left alone. Only a page that could not be parsed, and gets no graph,
     * still loses its first marker as before. String work only.
     *
     * @since 1.3.11
     * @param string $buffer Page HTML, just checked by bron_staat_in().
     * @param string $json   The graph, or '' to only remove the placeholder.
     * @return string
     */
    private static function zet_in( $buffer, $json ) {
        $pos  = self::$echte_plaatshouder;
        $lang = strlen( self::$plaatshouder );
        $plek = is_int( $pos ) && $pos + $lang <= strlen( $buffer ) && 0 === substr_compare( $buffer, self::$plaatshouder, $pos, $lang ) ? array( $pos, "\n" === substr( $buffer, $pos + $lang, 1 ) ? $lang + 1 : $lang ) : null;
        if ( null === $pos && '' === $json ) {
            $plek = self::vind_plaatshouder( $buffer );
        }
        if ( $plek ) {
            return substr_replace( $buffer, $json, $plek[0], $plek[1] );
        }
        $met_graaf = '' !== $json ? self::voeg_voor_body_in( $buffer, $json ) : $buffer;
        if ( $met_graaf === $buffer && null === $pos && '' !== $json ) {
            // The graph found no place in a page that could not be parsed:
            // it loses its first marker, as when there is no graph.
            $plek = self::vind_plaatshouder( $buffer );
            return $plek ? substr_replace( $buffer, '', $plek[0], $plek[1] ) : $buffer;
        }
        return $met_graaf;
    }

    /**
     * Where the placeholder stands in a page: array( position, length ), the
     * line break printed after it included when it is still there (a buffer
     * that rewrote the page may have taken it), or null without placeholder.
     * Only an occurrence in plain markup counts: a copy of the marker in a
     * script, attribute, comment, template, textarea or title is skipped and
     * stays as it is (1.3.12; the same rule zet_in() takes from the parse).
     * String work only, it runs inside output handlers.
     *
     * @since 1.3.11
     * @param string $buffer Page HTML.
     * @return int[]|null
     */
    private static function vind_plaatshouder( $buffer ) {
        if ( '' === self::$plaatshouder ) {
            return null;
        }
        $lengte = strlen( self::$plaatshouder );
        $vanaf  = 0;
        while ( false !== ( $pos = strpos( $buffer, self::$plaatshouder, $vanaf ) ) ) {
            if ( self::staat_in_opmaak( $buffer, $pos ) ) {
                return array( $pos, "\n" === substr( $buffer, $pos + $lengte, 1 ) ? $lengte + 1 : $lengte );
            }
            $vanaf = $pos + $lengte;
        }
        return null;
    }

    /**
     * Does $pos stand in plain markup? Not inside a tag (an attribute value),
     * an open comment, or an element whose text is never markup (script,
     * style, textarea, title) or never shown (template, noscript, ...). Looks
     * back from $pos only; string work, no parse.
     *
     * @since 1.3.12
     * @param string $buffer Page HTML.
     * @param int    $pos    Byte offset.
     * @return bool
     */
    private static function staat_in_opmaak( $buffer, $pos ) {
        $voor = (string) substr( $buffer, 0, $pos );
        // Closed comments, scripts and styles first: what they hold is no markup.
        $kaal = preg_replace( '~<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>~is', '', $voor );
        $voor = null === $kaal ? $voor : $kaal;
        if ( false !== strpos( $voor, '<!--' ) ) {
            return false;
        }
        $open  = strrpos( $voor, '<' );
        $dicht = strrpos( $voor, '>' );
        if ( false !== $open && ( false === $dicht || $open > $dicht ) ) {
            return false;
        }
        foreach ( array( 'script', 'style', 'textarea', 'title', 'template', 'noscript', 'xmp', 'iframe', 'noembed', 'noframes' ) as $element ) {
            $begin = strripos( $voor, '<' . $element );
            $eind  = strripos( $voor, '</' . $element );
            if ( false !== $begin && ( false === $eind || $begin > $eind ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * The final response without the HTML comments and whitespace a cache
     * plugin adds after </html> (WP Super Cache, Breeze, Redis Object Cache).
     * String work on the tail only, no parse: the page itself is unchanged and
     * offsets in it stay the same. Anything else after </html> (an element or
     * text, which a browser puts in the body) leaves the response as it is.
     *
     * @since 1.3.11
     * @param string $html Final page HTML.
     * @return string
     */
    private static function zonder_commentaar_na_html( $html ) {
        $html  = (string) $html;
        $rest  = $html;
        $weg   = false;
        $witte = " \t\n\r\f";
        while ( true ) {
            $rest = rtrim( $rest, $witte );
            if ( '-->' !== substr( $rest, -3 ) ) {
                break;
            }
            $begin = strrpos( $rest, '<!--' );
            if ( false === $begin ) {
                return $html;
            }
            $commentaar = substr( $rest, $begin );
            // One whole comment: it closes only at its own end.
            if ( strpos( $commentaar, '-->', 4 ) !== strlen( $commentaar ) - 3 ) {
                return $html;
            }
            $rest = substr( $rest, 0, $begin );
            $weg  = true;
        }
        if ( ! $weg || ! preg_match( '~</html[ \t\n\r\f]*>\z~i', substr( $rest, -64 ) ) ) {
            return $html;
        }
        return $rest;
    }

    /**
     * Is what the graph read still present in the final response?
     *
     * Compare parsed public text and actual attribute values, never a raw HTML
     * substring that could instead occur in a comment, attribute or template.
     * Existing schema readers may also use inline data, so those dependencies
     * have to survive separately. They cannot replace the public-text proof.
     * No filters, actions, DOM callbacks or output buffering run here.
     *
     * @since 1.3.11
     * @param string $buffer Final page HTML.
     * @return bool
     */
    private static function bron_staat_in( $buffer ) {
        self::$echte_plaatshouder = null;
        $buffer = self::zonder_commentaar_na_html( $buffer );
        if ( null === self::$gelezen ) {
            // Nothing to prove; parse once only to find the real placeholder.
            $pagina = self::html_bewijs( $buffer );
            self::$echte_plaatshouder = null === $pagina ? self::plaatshouder_voor_parserfout( $buffer ) : $pagina['plaatshouder'];
            return true;
        }
        $bron   = array_key_exists( 'bewijs', self::$gelezen ) ? self::$gelezen['bewijs'] : self::html_bewijs( self::$gelezen['html'] );
        if ( isset( self::$gelezen['label'] ) && 'response-body' === self::$gelezen['label'] ) {
            $pagina = self::html_bewijs( self::hoofdinhoud_van( $buffer, self::$echte_plaatshouder ) );
        } else {
            $pagina = self::html_bewijs( $buffer );
            self::$echte_plaatshouder = null === $pagina ? null : $pagina['plaatshouder'];
        }
        if ( null === $bron || null === $pagina ) {
            return false;
        }
        return self::bewijs_dekt( $bron, $pagina );
    }

    /**
     * Does the page evidence hold the source evidence? The comparison of
     * bron_staat_in(), on evidence already parsed.
     *
     * @since 1.3.11
     * @param array $bron   Source evidence.
     * @param array $pagina Page evidence.
     * @return bool
     */
    private static function bewijs_dekt( array $bron, array $pagina ) {
        // Keep TEMPLATE as a conservative source boundary even though visible
        // readers now receive the public projection. An unrelated template
        // outside the selected source does not suppress that source.
        if ( $bron['inert_template'] ) {
            return false;
        }
        if ( '' === $bron['tekst'] && ! $bron['attributen'] ) {
            return false;
        }
        if ( ! self::zelfde_openbare_bron( $bron, $pagina ) ) {
            return false;
        }
        foreach ( array( 'attributen', 'afhankelijkheden' ) as $soort ) {
            foreach ( $bron[ $soort ] as $sleutel => $aanwezig ) {
                if ( ! isset( $pagina[ $soort ][ $sleutel ] ) ) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Where the placeholder stands as a real HTML comment in a page the parser
     * could not read to the end. Every token before the point where it stopped
     * was read exactly as in a page it reads completely, so a placeholder found
     * there is real by the same rule as in lees_html_bewijs(). Only for a graph
     * that read nothing: nothing in it needs this page as proof.
     *
     * @since 1.3.11
     * @param string $buffer Page HTML.
     * @return int|null Byte offset, or null when the parser stopped before it.
     */
    private static function plaatshouder_voor_parserfout( $buffer ) {
        if ( '' === self::$plaatshouder_token ) {
            return null;
        }
        self::laad_html_api();
        try {
            $lezer = TAMRANK_Vendor_HTML_Processor::create_fragment( (string) $buffer );
            if ( null === $lezer ) {
                return null;
            }
            $begin_van = Closure::bind( function () {
                $naam = $this->state->current_token->bookmark_name ?? null;
                return null !== $naam && isset( $this->bookmarks[ $naam ] ) ? $this->bookmarks[ $naam ]->start : null;
            }, $lezer, get_class( $lezer ) );
            $inert = array( 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'XMP', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'NOSCRIPT', 'TEMPLATE' );
            while ( $lezer->next_token() ) {
                if ( '#comment' === $lezer->get_token_type() && 'html' === $lezer->get_namespace() && ! array_intersect( $lezer->get_breadcrumbs(), $inert )
                    && TAMRANK_Vendor_HTML_Processor::COMMENT_AS_HTML_COMMENT === $lezer->get_comment_type() && ' tamrank-schema:' . self::$plaatshouder_token . ' ' === $lezer->get_modifiable_text() ) {
                    return $begin_van();
                }
            }
        } catch ( Exception $fout ) {
            return null;
        }
        return null;
    }

    /**
     * Project HTML tokens into independently comparable source evidence.
     *
     * The bundled WordPress parser handles HTML structure and namespaces:
     * text in a textarea or SVG CDATA cannot swallow a script opening tag.
     * Its classes/data are prefixed and pinned, giving WP 6.0+ the same parser.
     * Templates and other inert contexts never contribute public evidence.
     * Inline dependencies are indexed once by hash instead of searching the
     * entire page again for every block. Unsupported/incomplete input fails
     * closed, without a permissive regex or literal-substring fallback.
     *
     * @since 1.3.11
     * @param string $html Page or source HTML.
     * @param bool $document Preserve full-document HEAD/BODY boundaries for selection.
     * @return array|null Evidence, or null when it cannot be established.
     */
    private static function html_bewijs( $html, $document = false ) {
        try {
            return self::lees_html_bewijs( (string) $html, $document );
        } catch ( Exception $fout ) {
            // The parser throws when its bounded bookmark capacity is reached.
            // Its isolated vendor copy reports that without WordPress hooks.
            return null;
        }
    }

    /**
     * Read source evidence using the parser's own element and namespace stack.
     *
     * Foreign and inert text cannot prove that article text remains in HTML.
     * The parser identifies real HTML integration points within SVG/MathML,
     * so a foreignObject's HTML article still counts. Unsupported tree repairs
     * are rejected by the parser rather than approximated by our own scanner.
     *
     * @param string $html Page or source HTML.
     * @param bool $document Preserve full-document HEAD/BODY boundaries for selection.
     * @return array|null Evidence, or null for unsupported/incomplete input.
     */
    private static function lees_html_bewijs( $html, $document = false ) {
        self::laad_html_api();
        $lezer = $document ? TAMRANK_Vendor_HTML_Processor::create_full_parser( $html ) : TAMRANK_Vendor_HTML_Processor::create_fragment( $html );
        if ( null === $lezer ) {
            return null;
        }
        $tekst = array();
        $publiek = array();
        $volledig = array();
        $structuur = array();
        $witruimte = array();
        $blokgrenzen = array();
        $bloktags = array( 'ADDRESS', 'ARTICLE', 'ASIDE', 'BLOCKQUOTE', 'DIV', 'DL', 'DT', 'DD', 'FIELDSET', 'FIGURE', 'FIGCAPTION', 'FOOTER', 'FORM', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HEADER', 'HR', 'LI', 'MAIN', 'NAV', 'OL', 'P', 'PRE', 'SECTION', 'TABLE', 'TBODY', 'THEAD', 'TFOOT', 'TR', 'TD', 'TH', 'UL' );
        $bewijs = array( 'tekst' => '', 'html' => '', 'structuur' => '', 'elementen' => array(), 'klassen' => array(), 'attributen' => array(), 'afhankelijkheden' => array(), 'inert_template' => false, 'plaatshouder' => false );
        // Byte offset of the current token: the span of the bookmark the parser
        // already holds for it (as get_body_closing_position() reads it). Read only.
        $begin_van = Closure::bind( function () {
            $naam = $this->state->current_token->bookmark_name ?? null;
            return null !== $naam && isset( $this->bookmarks[ $naam ] ) ? $this->bookmarks[ $naam ]->start : null;
        }, $lezer, get_class( $lezer ) );
        $ondoorzichtig = array( 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'XMP', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'NOSCRIPT' );
        $inert = array_merge( $ondoorzichtig, array( 'TEMPLATE' ) );
        $verborgen_vanaf = null; // Depth of the open element with the hidden attribute.
        while ( $lezer->next_token() ) {
            $type = $lezer->get_token_type();
            $pad = $lezer->get_breadcrumbs();
            $vreemd = 'html' !== $lezer->get_namespace();
            // The hidden attribute hides an element and its subtree from the
            // visitor, like an inert tag; until-found stays findable. CSS and
            // script hiding are deliberately not measured (see the README).
            $onzichtbaar = null !== $verborgen_vanaf;
            if ( $onzichtbaar && $lezer->is_tag_closer() && $lezer->get_current_depth() < $verborgen_vanaf ) {
                $verborgen_vanaf = null; // This closer ends the hidden element.
            } elseif ( ! $onzichtbaar && '#tag' === $type && ! $vreemd && ! $lezer->is_tag_closer() ) {
                $waarde = $lezer->get_attribute( 'hidden' );
                $onzichtbaar = true === $waarde || ( is_string( $waarde ) && 'until-found' !== strtolower( $waarde ) );
                if ( $onzichtbaar && $lezer->expects_closer() ) {
                    $verborgen_vanaf = $lezer->get_current_depth();
                }
            }
            // DOM's noscript mode differs from a scripting-enabled browser.
            // Main-content selection already excludes NOSCRIPT; remove its
            // atomic token before passing a full document to that selector.
            // Hidden subtrees never reach that selector either.
            if ( ! $document || ( ! $onzichtbaar && ( 'NOSCRIPT' !== $lezer->get_tag() || 'html' !== $lezer->get_namespace() ) ) ) {
                $volledig[] = $lezer->serialize_token();
            }
            if ( '#tag' !== $type ) {
                $inhoud = $lezer->get_modifiable_text();
                // The placeholder counts only as a real HTML comment outside
                // foreign and inert content, never as text inside a script,
                // attribute value, template, textarea or title.
                if ( '#comment' === $type && false === $bewijs['plaatshouder'] && ! $vreemd && ! array_intersect( $pad, $inert ) && '' !== self::$plaatshouder_token
                    && TAMRANK_Vendor_HTML_Processor::COMMENT_AS_HTML_COMMENT === $lezer->get_comment_type() && ' tamrank-schema:' . self::$plaatshouder_token . ' ' === $inhoud ) {
                    $bewijs['plaatshouder'] = $begin_van() ?? false;
                }
                if ( '#text' === $type && ! $vreemd && ! $onzichtbaar && ! array_intersect( $pad, $inert ) ) {
                    // Preserve spaces at inline boundaries as well as inside text:
                    // removing the space before <strong> changes the read text.
                    $normaal = preg_replace( '/[ \t\n\r\f\v\x{00a0}]+/u', ' ', $inhoud );
                    if ( null === $normaal ) {
                        return null; // Invalid UTF-8 must not erase a source token.
                    }
                    if ( '' !== $normaal ) {
                        $tekst[] = $normaal;
                        if ( '' === trim( $normaal ) ) {
                            $witruimte[ count( $structuur ) ] = true;
                        }
                        $structuur[] = hash( 'sha256', 'text:' . $normaal );
                    }
                    $publiek[] = $lezer->serialize_token();
                } elseif ( '' !== $inhoud && '#doctype' !== $type ) {
                    $sleutel = hash( 'sha256', $type . ':' . self::afhankelijkheid( $inhoud ) );
                    $bewijs['afhankelijkheden'][ $sleutel ] = true;
                    $structuur[] = hash( 'sha256', 'dependency:' . $sleutel );
                }
                continue;
            }
            $tag = $lezer->get_tag();
            $blok = in_array( $tag, $bloktags, true );
            if ( 'PLAINTEXT' === $tag ) {
                return null;
            }
            if ( 'TEMPLATE' === $tag && ! $vreemd ) {
                $bewijs['inert_template'] = true;
            }
            if ( $lezer->is_tag_closer() ) {
                if ( ! $vreemd && ! $onzichtbaar && ! in_array( $tag, $inert, true ) && ! array_intersect( $pad, $inert ) ) {
                    $blokgrenzen[ count( $structuur ) ] = $blok;
                    $structuur[] = hash( 'sha256', 'close:' . $tag );
                    $publiek[] = $lezer->serialize_token() . ( $blok ? "\n" : '' );
                }
                continue;
            }
            array_pop( $pad ); // The current element's ancestors.
            $verborgen = $vreemd || $onzichtbaar || array_intersect( $pad, $inert ) || ( in_array( $tag, $inert, true ) && 'IFRAME' !== $tag );
            $groep = $verborgen ? 'afhankelijkheden' : 'attributen';
            $attributen = array();
            $klassen = array();
            foreach ( $lezer->get_attribute_names_with_prefix( '' ) ?? array() as $naam ) {
                $waarde = $lezer->get_attribute( $naam );
                if ( null === $waarde ) {
                    continue;
                }
                if ( 'class' === strtolower( $naam ) ) {
                    $klassen = preg_split( '/[ \t\n\r\f]+/', trim( (string) $waarde ), -1, PREG_SPLIT_NO_EMPTY );
                    continue;
                }
                // Keep attributes together with their own element. Decoding is
                // done once by the parser; spaces in URLs/captions stay intact.
                $attributen[ strtolower( $naam ) ] = $waarde;
                $bewijs[ $groep ][ hash( 'sha256', serialize( array( strtolower( $naam ), $waarde ) ) ) ] = true;
            }
            ksort( $attributen, SORT_STRING );
            if ( ! $verborgen ) {
                $index = count( $structuur );
                $blokgrenzen[ $index ] = $blok;
                $structuur[] = hash( 'sha256', 'open:' . $tag );
                $bewijs['elementen'][ $index ] = $attributen;
                if ( $klassen ) {
                    $bewijs['klassen'][ $index ] = array_values( array_unique( $klassen ) );
                }
                // An iframe's URL is a legitimate video dependency. Its raw
                // fallback text is never input for excerpt/FAQ/HowTo readers.
                if ( ! in_array( $tag, $inert, true ) ) {
                    $publiek[] = ( $blok ? "\n" : '' ) . $lezer->serialize_token();
                }
            }
            if ( in_array( $tag, $ondoorzichtig, true ) ) {
                $inhoud = self::afhankelijkheid( $lezer->get_modifiable_text(), $tag );
                $sleutel = hash( 'sha256', $tag . ':' . serialize( $attributen ) . ':' . $inhoud );
                $bewijs['afhankelijkheden'][ $sleutel ] = true;
                $structuur[] = hash( 'sha256', 'dependency:' . $sleutel );
            }
        }
        if ( null !== $lezer->get_last_error() || $lezer->paused_at_incomplete_token() ) {
            return null;
        }
        // Block boundaries already separate text in the projection. Ignore only
        // their formatting whitespace; an inline-only separator stays evidence.
        $canoniek = array();
        $elementen = array();
        $klassen = array();
        $laatste = count( $structuur ) - 1;
        foreach ( $structuur as $index => $token ) {
            if ( isset( $witruimte[ $index ] ) && ( 0 === $index || $laatste === $index || ! empty( $blokgrenzen[ $index - 1 ] ) || ! empty( $blokgrenzen[ $index + 1 ] ) ) ) {
                continue;
            }
            $nieuw = count( $canoniek );
            $canoniek[] = $token;
            if ( isset( $bewijs['elementen'][ $index ] ) ) {
                $elementen[ $nieuw ] = $bewijs['elementen'][ $index ];
            }
            if ( isset( $bewijs['klassen'][ $index ] ) ) {
                $klassen[ $nieuw ] = $bewijs['klassen'][ $index ];
            }
        }
        $bewijs['elementen'] = $elementen;
        $bewijs['klassen'] = $klassen;
        $bewijs['tekst'] = implode( ' ', $tekst );
        $bewijs['html'] = implode( '', $publiek );
        $bewijs['canoniek_html'] = implode( '', $volledig );
        $bewijs['structuur'] = implode( '', $canoniek );
        return $bewijs;
    }

    /**
     * Match a contiguous semantic token sequence, including element/attribute
     * relationships. A cache may add/reorder classes on the same element, but
     * cannot move a caption or a required class to an unrelated element.
     *
     * @param array $bron Source evidence.
     * @param array $pagina Final page evidence.
     * @return bool
     */
    private static function zelfde_openbare_bron( array $bron, array $pagina ) {
        if ( '' === $bron['structuur'] ) {
            return false;
        }
        $lengte = strlen( $bron['structuur'] );
        $totaal = strlen( $pagina['structuur'] );
        $eerste = substr( $bron['structuur'], 0, 64 );
        $vanaf  = 0;
        $gedekt = 0;
        $werk   = 0;
        // Repeated identical blocks would make this quadratic: every route
        // counts its tokens against one budget. Each candidate charges the
        // tokens compared from its start, so a near miss that differs late
        // costs what it shares, like a full match; searching charges the
        // tokens it passes over that no comparison has counted yet.
        while ( false !== ( $pos = strpos( $pagina['structuur'], $eerste, $vanaf ) ) ) {
            $werk  += 1 + (int) ( max( 0, $pos - max( $vanaf, $gedekt ) ) / 64 );
            $vanaf  = $pos + 1;
            $gedekt = max( $gedekt, $pos + 64 );
            if ( $werk > self::MAX_BRONVERGELIJKING ) {
                return false;
            }
            if ( 0 !== $pos % 64 ) {
                continue;
            }
            if ( $pos + $lengte > $totaal ) {
                return false;
            }
            // Compare in doubling chunks: a mismatch costs at most twice the
            // tokens it shares, a full match exactly the source length.
            $gelijk = true;
            $klaar  = 64;
            $stap   = 64;
            while ( $klaar < $lengte ) {
                $stap  = min( $stap, $lengte - $klaar );
                $werk  += (int) ( $stap / 64 );
                $gedekt = max( $gedekt, $pos + $klaar + $stap );
                if ( $werk > self::MAX_BRONVERGELIJKING ) {
                    return false;
                }
                if ( 0 !== substr_compare( $pagina['structuur'], substr( $bron['structuur'], $klaar, $stap ), $pos + $klaar, $stap ) ) {
                    $gelijk = false;
                    break;
                }
                $klaar += $stap;
                $stap  *= 2;
            }
            if ( ! $gelijk ) {
                continue;
            }
            $begin = (int) ( $pos / 64 );
            $gelijk = true;
            foreach ( $bron['elementen'] as $index => $attributen ) {
                $aanwezig = $pagina['elementen'][ $begin + $index ] ?? array();
                foreach ( $attributen as $naam => $waarde ) {
                    if ( ! array_key_exists( $naam, $aanwezig ) || $waarde !== $aanwezig[ $naam ] ) {
                        $gelijk = false;
                        break 2;
                    }
                }
            }
            foreach ( $bron['klassen'] as $index => $klassen ) {
                $aanwezig = $pagina['klassen'][ $begin + $index ] ?? array();
                if ( array_diff( $klassen, $aanwezig ) ) {
                    $gelijk = false;
                    break;
                }
            }
            if ( $gelijk ) {
                return true;
            }
        }
        return false;
    }

    /**
     * HTML accepted by visible-content readers, without comments, foreign or
     * inert descendants. This is a read projection; the response is untouched.
     *
     * @param string $html Rendered source.
     * @return string Empty when the parser cannot prove the structure.
     */
    private static function publieke_inhoud( $html ) {
        $bewijs = self::html_bewijs( (string) $html );
        return null === $bewijs ? '' : $bewijs['html'];
    }

    /**
     * Normalize opaque formatting only when it contains no readable video URL.
     * Player metadata is read literally; even one space can change the detected
     * URL. Changed URL-bearing blocks therefore require exact bytes and may
     * conservatively suppress a graph after script/style minification.
     */
    private static function afhankelijkheid( $tekst, $tag = '' ) {
        $tekst = (string) $tekst;
        if ( preg_match( '~https?://|(?:youtube\.com|youtu\.be|vimeo\.com)/|<video\b~i', $tekst ) ) {
            return $tekst;
        }
        $tekst = self::kaal( $tekst );
        return 'STYLE' === $tag ? str_replace( ';}', '}', $tekst ) : $tekst;
    }

    /**
     * Compare tokenizer-decoded text without insignificant whitespace.
     * Do not decode entities twice: literal entity examples remain literal.
     *
     * @since 1.3.11
     * @param string $tekst Decoded token text or attribute value.
     * @return string
     */
    private static function kaal( $tekst ) {
        return str_replace( array( ' ', "\t", "\n", "\r", "\f", "\v", "\xC2\xA0" ), '', (string) $tekst );
    }

    /**
     * Output callback of the footer page buffer: passes everything through and
     * only notes when the page was thrown away, so no graph follows another
     * response.
     *
     * @since 1.3.11
     * @param string $buffer Buffer contents.
     * @param int    $phase  PHP_OUTPUT_HANDLER_* bitmask.
     * @return string
     */
    public function bewaak_footerbuffer( $buffer, $phase ) {
        $buffer = (string) $buffer;
        if ( $phase & PHP_OUTPUT_HANDLER_FINAL ) {
            self::$buffer_level = 0;
            self::$footer_doorgestuurd = '';
        }
        if ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) {
            // ob_clean() keeps this buffer open. Its replacement contents must
            // still be read (or checked against an already prepared graph).
            // Bytes flushed earlier remain in core, so retain that prefix.
            // Only CLEAN|FINAL means this observer's response was discarded.
            if ( $phase & PHP_OUTPUT_HANDLER_FINAL ) {
                self::$uitgesteld_geplaatst = true;
            }
            return $buffer;
        }
        // A late MIME change makes core bypass our final HTML filter. Remove
        // the marker here while the response is still in our observer.
        if ( ! self::kop_is_html() ) {
            self::$uitgesteld_geplaatst = true;
            $plek = self::vind_plaatshouder( $buffer );
            return $plek ? substr_replace( $buffer, '', $plek[0], $plek[1] ) : $buffer;
        }
        if ( 'core' === self::$buffer_soort && ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) {
            // A marker flushed into core cannot be removed here if the MIME
            // changes afterwards. Core can still insert before </body> instead.
            $plek = self::vind_plaatshouder( $buffer );
            if ( $plek ) {
                $buffer = substr_replace( $buffer, '', $plek[0], $plek[1] );
            }
            self::$footer_doorgestuurd .= $buffer;
        }
        if ( $phase & PHP_OUTPUT_HANDLER_FINAL ) {
            if ( 'eigen' === self::$buffer_soort && self::$plaats_bij_sluiten ) {
                // Built while someone else's buffer lay on top; it goes where wp_footer was.
                return $this->plaats_in( $buffer );
            }
        }
        return $buffer;
    }

    /**
     * The content without the document head, for the regex-based builders
     * that read a stored page copy (a whole page) as content (1.3.14).
     *
     * Without it the FAQ builder took a question from a meta description
     * ('uitleg." />') and the image builder an ImageObject from a template
     * string in a head script. Only the head element goes; the body, and the
     * raw post_content after the page, stay as they are. Content without a
     * head (the_content, post_content, a visitor's render) is returned
     * unchanged. The end of the head is found outside comments, scripts and
     * styles, with a strpos scan as in TamRank_Rendered_Source_Store::slim(),
     * so a long head script does not run into the backtrack limit. An
     * unclosed head, comment, script or style leaves the content whole.
     *
     * @since 1.3.14
     * @param string $content Content, possibly a whole page.
     * @return string
     */
    private static function zonder_documentkop( $content ) {
        $content = (string) $content;
        if ( ! preg_match( '~<head(?=[\s>/])[^>]*+>~i', $content, $m, PREG_OFFSET_CAPTURE ) ) {
            return $content;
        }
        $begin = $m[0][1];
        $pos   = $begin + strlen( $m[0][0] );
        while ( preg_match( '~<!--|<(script|style)(?=[\s>/])[^>]*+>|</head\s*>~i', $content, $o, PREG_OFFSET_CAPTURE, $pos ) ) {
            $at = $o[0][1];
            if ( '<!--' === $o[0][0] ) {
                $close = strpos( $content, '-->', $at + 4 );
                if ( false === $close ) {
                    return $content;
                }
                $pos = $close + 3;
                continue;
            }
            if ( empty( $o[1][0] ) ) {
                // </head>.
                return substr( $content, 0, $begin ) . substr( $content, $at + strlen( $o[0][0] ) );
            }
            $tag   = strtolower( $o[1][0] );
            $close = stripos( $content, '</' . $tag, $at + strlen( $o[0][0] ) );
            if ( false === $close ) {
                return $content;
            }
            $pos = $close + 2 + strlen( $tag );
        }

        return $content;
    }

    /**
     * Put a snippet at a proven HTML body boundary, otherwise leave the page alone.
     *
     * @since 1.3.11
     * @param string $pagina  Page HTML.
     * @param string $snippet HTML to insert.
     * @return string
     */
    private static function voeg_voor_body_in( $pagina, $snippet ) {
        if ( '' === $snippet ) {
            return $pagina;
        }
        self::laad_html_api();
        try {
            $lezer = TAMRANK_Vendor_HTML_Processor::create_full_parser( $pagina );
            if ( null === $lezer ) {
                return $pagina;
            }
            while ( $lezer->next_token() ) {
                // Complete parsing before trusting the captured structural slot.
            }
            $pos = $lezer->get_body_closing_position();
            if ( null === $pos && $lezer->is_safe_body_eof() ) {
                $pos = strlen( $pagina );
            }
        } catch ( Exception $fout ) {
            return $pagina;
        }
        return null === $pos ? $pagina : substr_replace( $pagina, $snippet, $pos, 0 );
    }

    /**
     * The main content of this response's own page: no header, footer,
     * navigation, sidebars, widgets or comments.
     *
     * @since 1.3.11
     * @param string         $pagina Page HTML.
     * @param int|false|null $plek   Set to the real placeholder's offset in $pagina (see $echte_plaatshouder).
     * @return string
     */
    private static function hoofdinhoud_van( $pagina, &$plek = null ) {
        $plek = null;
        if ( '' === trim( $pagina ) || ! class_exists( 'DOMDocument', false ) || ! class_exists( 'TAMRANK_Schema_Uitleeslaag', false ) ) {
            return '';
        }
        // Canonicalize with the HTML5 parser before DOM selection so libxml's
        // different recovery rules cannot invent a different source tree. Keep
        // player metadata here; visible-text projection happens after selection.
        $bewijs = self::html_bewijs( $pagina, true );
        if ( null === $bewijs ) {
            return '';
        }
        $plek   = $bewijs['plaatshouder'];
        $pagina = $bewijs['canoniek_html'];
        // Comments and their form are written by visitors, never page content.
        if ( class_exists( 'DOMDocument' ) ) {
            $doc = new DOMDocument();
            tamrank_dom_load_html( $doc, $pagina );
            $xpath = new DOMXPath( $doc );
            $nodes = $xpath->query( '//*[@id="comments" or @id="respond"] | //*[contains(concat(" ", normalize-space(@class), " "), " comments-area ") or contains(concat(" ", normalize-space(@class), " "), " comment-list ") or contains(concat(" ", normalize-space(@class), " "), " commentlist ") or contains(concat(" ", normalize-space(@class), " "), " wp-block-comments ")]' );
            $weg   = $nodes ? iterator_to_array( $nodes ) : array();
            foreach ( $weg as $node ) {
                if ( $node->parentNode ) {
                    $node->parentNode->removeChild( $node );
                }
            }
            $pagina = (string) $doc->saveHTML();
        }
        return TAMRANK_Schema_Uitleeslaag::hoofdinhoud( (string) $pagina );
    }

    /**
     * Build the deferred graph from this response.
     *
     * The captured `the_content` render is the source only when it is found in
     * the page this response printed (a late filter may have changed it);
     * otherwise the main content of that page is. Without either, nothing is
     * read: the graph keeps its organisation, website, page and breadcrumb
     * nodes and leaves out what comes from the content. The same holds when
     * the parser cannot read the source or the page. Nothing is stored and
     * the content is never rendered again.
     *
     * Always called outside an output handler: the graph filters run here.
     *
     * @since 1.3.11
     * @param string|null $pagina The page HTML this response printed, or ''.
     * @param bool        $heel   False when $pagina is only the buffer that lay
     *                            on top of the page buffer: the capture is checked
     *                            against that part, and its main content is read
     *                            only when it holds the page's <body>.
     * @return string The JSON-LD script tag(s), or ''.
     */
    private function bouw_uitgesteld( $pagina, $heel = true ) {
        $pagina = (string) $pagina;
        self::$echte_plaatshouder = null; // Set again by bron_staat_in() below.

        $doel = get_queried_object();
        if ( ! $doel instanceof WP_Post || ! $this->is_html_verzoek() ) {
            return '';
        }
        $id     = (int) $doel->ID;
        $vangst = isset( self::$vangst[ $id ] ) ? self::$vangst[ $id ] : null;
        $in_pagina = null !== $vangst && '' !== $pagina && '' !== trim( $vangst )
            && false !== strpos( $pagina, str_replace( ']]>', ']]&gt;', $vangst ) );

        // A page over the tag limit is not read: the same graph as with
        // tamrank_schema_render_late off, and nothing that needs proof later.
        self::$te_groot = self::te_groot_om_te_lezen( $pagina ) || ( null !== $vangst && self::te_groot_om_te_lezen( $vangst ) );
        if ( self::$te_groot ) {
            $leesbron = array( 'html' => '', 'label' => 'none' );
        } elseif ( $in_pagina && ! tamrank_needs_rendered_source( $doel, $vangst ) ) {
            $leesbron = array( 'html' => $vangst, 'label' => 'the_content' );
        } else {
            $lees_body = $heel || false !== stripos( $pagina, '<body' );
            $plek_body = null;
            $body      = $lees_body ? self::hoofdinhoud_van( $pagina, $plek_body ) : '';
            $leesbron  = '' !== $body ? array( 'html' => $body, 'label' => 'response-body' ) : array( 'html' => '', 'label' => 'none' );
            // The parser could not read the page for its main content: that is
            // "nothing read" too, as on the route below (1.3.12, thin page).
            if ( $lees_body && '' === $body && null === $plek_body && '' !== trim( $pagina ) && class_exists( 'DOMDocument', false ) && class_exists( 'TAMRANK_Schema_Uitleeslaag', false ) ) {
                self::$onleesbaar = true;
            }
        }
        $html = $this->bouw_uit_leesbron( $doel, $leesbron, $in_pagina ? $vangst : null );
        if ( self::$te_groot ) {
            return $this->rond_graaf_af( $html, $doel );
        }
        // Direct footer output does not pass through plaats_in(). Prove the
        // source here as well, before any caller may print the prepared graph.
        // Deferred handlers repeat the proof against the final response.
        if ( self::bron_staat_in( $pagina ) ) {
            return $this->rond_graaf_af( $html, $doel );
        }
        self::$graaf_wacht = null; // Not proven: this graph never reaches the filter.
        // A page the parser cannot read to the end proves nothing, so nothing
        // is read from it: the same graph as with tamrank_schema_render_late
        // off, instead of no graph at all. A source that is not found stays
        // fail closed.
        if ( null === self::$gelezen || null !== self::$echte_plaatshouder || '' === $pagina ) {
            return '';
        }
        self::$onleesbaar = true;
        $html = $this->bouw_uit_leesbron( $doel, array( 'html' => '', 'label' => 'none' ) );
        if ( ! self::bron_staat_in( $pagina ) ) {
            self::$graaf_wacht = null;
            return '';
        }
        return $this->rond_graaf_af( $html, $doel );
    }

    /**
     * Finish the deferred graph that goes out: tamrank_schema_graph runs here,
     * once per request, in the same context as the build.
     *
     * @since 1.3.12
     * @param string  $html What the build printed before its graph.
     * @param WP_Post $doel The queried post.
     * @return string The JSON-LD script tag(s), or ''.
     */
    private function rond_graaf_af( $html, WP_Post $doel ) {
        $wacht             = self::$graaf_wacht;
        self::$graaf_wacht = null;
        if ( null === $wacht ) {
            return $html;
        }
        global $post;
        $vorige = $post;
        $post   = $doel; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
        self::$bouwt_uitgesteld = true;
        ob_start();
        try {
            $this->geef_graaf_uit( $wacht[0], $wacht[1], $wacht[2], $wacht[3] );
        } finally {
            $html .= (string) ob_get_clean();
            self::$bouwt_uitgesteld = false;
            $post = $vorige; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restores the value from above.
        }
        return $html;
    }

    /**
     * Render the deferred graph from one read source of this response.
     *
     * A source the parser cannot read to the end is not read: the graph then
     * leaves out what comes from the content, as with nothing to read.
     *
     * @since 1.3.11
     * @param WP_Post     $doel     The queried post.
     * @param array       $leesbron { html, label } of the source.
     * @param string|null $vangst   The main-loop capture when it is in the page.
     * @return string The JSON-LD script tag(s), or ''.
     */
    private function bouw_uit_leesbron( WP_Post $doel, array $leesbron, $vangst = null ) {
        global $post;
        $id = (int) $doel->ID;

        // One projection feeds every visible-text reader, while explicit video
        // detection may still inspect retained player metadata in the raw source.
        $bewijs = self::html_bewijs( $leesbron['html'] );
        if ( null === $bewijs && '' !== $leesbron['html'] ) {
            self::$onleesbaar = true;
            $leesbron = array( 'html' => '', 'label' => 'none' );
        }
        $leesbron['publiek_html'] = null === $bewijs ? '' : $bewijs['html'];
        // Every build of the check's render starts its own recording.
        self::$opname       = array();
        self::$opname_label = $leesbron['label'];
        // A thin capture is not the source, but it is this visitor's own render
        // of the post: a description comes from it instead of from the whole
        // page (a theme's menu overlay is not page content), when it is part of
        // the main content the final page has to prove.
        if ( null !== $vangst && null !== $bewijs && 'response-body' === $leesbron['label'] ) {
            $eigen = self::html_bewijs( $vangst );
            if ( null !== $eigen && self::bewijs_dekt( $eigen, $bewijs ) ) {
                $leesbron['beschrijving_html'] = $eigen['html'];
            }
        }
        // What an output handler checks against the page it receives (plaats_in()).
        self::$gelezen = '' === $leesbron['html'] ? null : array(
            'html'   => $leesbron['html'],
            'bewijs' => $bewijs,
            'label'  => $leesbron['label'],
        );
        self::vergeet_leesbron( $id );
        self::$rendered_content_cache[ $id ] = $leesbron['html'];
        $this->note_rendered_source( $id, $leesbron['label'] );
        self::$leesbron_cache[ $id ] = $leesbron;

        $vorige = $post;
        $post   = $doel; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
        self::$bouwt_uitgesteld = true;
        self::$wacht_op_filter  = true;
        self::$graaf_wacht      = null;
        ob_start();
        try {
            $this->render_schema();
        } finally {
            $html = (string) ob_get_clean();
            self::$wacht_op_filter  = false;
            self::$bouwt_uitgesteld = false;
            $post = $vorige; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restores the value from above.
        }
        return $html;
    }

    /**
     * Is this response an HTML page? Only then may a graph or placeholder be
     * added to it: never to a feed, sitemap, robots.txt, REST or AJAX answer,
     * an oEmbed, or any response that set a non-HTML Content-Type (the same
     * test WordPress' own template buffer uses).
     *
     * @since 1.3.11
     * @return bool
     */
    private function is_html_respons() {
        return $this->is_html_verzoek() && self::kop_is_html();
    }

    /**
     * Is this request one for an HTML page (no feed, sitemap, REST, AJAX...)?
     *
     * @since 1.3.11
     * @return bool
     */
    private function is_html_verzoek() {
        if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || wp_doing_ajax() || wp_doing_cron() || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
            return false;
        }
        if ( is_feed() || is_robots() || is_embed() || is_trackback() || is_favicon() || '' !== (string) get_query_var( 'sitemap' ) ) {
            return false;
        }
        return ! wp_is_json_request() && ! wp_is_xml_request();
    }

    /**
     * Does the response's Content-Type say HTML? Plain PHP, no WordPress hook,
     * so output handlers may call it.
     *
     * @since 1.3.11
     * @return bool
     */
    private static function kop_is_html() {
        $html_types = array( 'text/html', 'application/xhtml+xml' );
        foreach ( headers_list() as $header ) {
            $delen = explode( ':', strtolower( $header ), 2 );
            if ( 2 === count( $delen ) && 'content-type' === trim( $delen[0] ) ) {
                return in_array( trim( (string) strtok( $delen[1], ';' ), " \t" ), $html_types, true );
            }
        }
        return in_array( strtolower( (string) ini_get( 'default_mimetype' ) ), $html_types, true );
    }

    /**
     * The @id of the site's entity node: what every page node's publisher
     * points at (design (b), shared finishing).
     *
     * One source for render_schema(), render_page_specific_schema() and
     * get_schema_preview(), so the editor preview finishes a node exactly as
     * the visitor gets it (criterion 12). LocalBusiness has its own id;
     * Organization, and any other entity type TamRank builds itself, uses
     * home_url('/#organization'). With a Custom entity the site's own JSON-LD
     * takes the place of the entity node, so there is no id of TamRank's to
     * point at: null, and publisher stays as it was built.
     *
     * @return string|null
     */
    public function get_entity_id() {
        $entity_type = $this->settings->get_setting('entity_type', 'Organization');

        if ($entity_type === 'Custom') {
            return null;
        }

        if ($entity_type === 'LocalBusiness') {
            return $this->settings->get_localbusiness_id();
        }

        return home_url('/#organization');
    }

    /**
     * Finish a built page node the way every output path does.
     *
     * Sets @id to the permalink plus #primary and, when the node carries a
     * publisher and there is an entity node, replaces the publisher by a
     * reference to it. Used for the template node and for the page node of
     * the automatic branch, in the page output and in the preview alike.
     *
     * @param array       $node      Built node.
     * @param WP_Post     $post      Post object.
     * @param string|null $entity_id Result of get_entity_id().
     * @return array The finished node.
     */
    public function maak_node_af(array $node, WP_Post $post, $entity_id) {
        $node['@id'] = get_permalink($post->ID) . '#primary';

        if ($entity_id !== null && isset($node['publisher'])) {
            $node['publisher'] = array('@id' => $entity_id);
        }

        // 1.3.17.2: a web page node is part of the site's WebSite node. Only
        // with an entity node: then render_schema() prints the WebSite
        // (/#website) too. With a Custom entity there is none, and next to
        // another SEO plugin the reference goes with the pruned WebSite
        // (tamrank_coexist_prune_graph()). A value the node already has stays.
        if ($entity_id !== null && isset($node['@type']) && array_intersect((array) $node['@type'], self::PAGINA_TYPES) && !isset($node['isPartOf'])) {
            $node['isPartOf'] = array('@id' => home_url('/#website'));
        }

        return $node;
    }

    /**
     * Web page node types: the ones that get isPartOf (the WebSite) from
     * maak_node_af() and breadcrumb from koppel_broodkruimel(). 1.3.17.2.
     *
     * @var string[]
     */
    const PAGINA_TYPES = array('WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'ItemPage', 'FAQPage', 'ProfilePage', 'QAPage', 'SearchResultsPage',
        'CheckoutPage', 'MedicalWebPage');

    /**
     * The nodes of the automatic branch: the finished page node, then the
     * extra nodes (FAQPage, HowTo, VideoObject, ImageObject, BreadcrumbList).
     *
     * The one place page output and preview compose the automatic branch, so
     * the engine's split reaches both. Same order as before: the page node
     * first, which resets the type gate reasons for the pair.
     *
     * The split (design (m) 3): when the outcome carries an engine version and
     * its winner has a profile, the page node is a page type and never the
     * bare node of default:; an engine application adds the main-subject node
     * and mainEntity on the page node. Every other outcome takes the old way,
     * build_automatic_schema(), one node.
     *
     * @param WP_Post     $post      Post object.
     * @param string|null $entity_id Result of get_entity_id().
     * @return array List of nodes, possibly empty.
     */
    public function bouw_automatische_nodes($post, $entity_id) {
        $nodes = array();

        $motor     = class_exists('TAMRANK_Schema_Motor');
        $route     = $motor ? $this->bepaal_route($post) : array();
        $onderwerp = null;

        if ($motor && TAMRANK_Schema_Motor::splitst($post, $route)) {
            // Same reset as build_automatic_schema(): first of the pair.
            $this->type_skip_reasons = array();
            $paginatype  = $this->motor_paginatype($post, $route);
            $page_schema = $this->skip_type_for_post($post, $paginatype) ? null : $this->build_type_node($post, $paginatype);
        } else {
            $page_schema = $this->build_automatic_schema($post);
        }

        if ($motor) {
            $toepassing = TAMRANK_Schema_Motor::toepassing($post, $route, $this);
            $onderwerp  = $toepassing ? $this->build_hoofdonderwerp_node($post, $toepassing) : null;
        }

        if (!empty($page_schema)) {
            $page_schema = $this->maak_node_af($page_schema, $post, $entity_id);
            if ($onderwerp) {
                $page_schema['mainEntity'] = array('@id' => $onderwerp['@id']);
            }
            $nodes[] = $page_schema;
        }
        if ($onderwerp) {
            $nodes[] = $onderwerp;
        }

        // Filtered (tamrank_extra_schemas), so not trusted to be an array.
        $extra_schemas = $this->build_extra_schemas($post);
        if (!empty($extra_schemas)) {
            foreach ($extra_schemas as $extra_schema) {
                $nodes[] = $extra_schema;
            }
        }

        // A web page points at its breadcrumb when the graph carries one
        // (WebPage.breadcrumb; an article has no such property). 1.3.17.2.
        $nodes = $this->koppel_broodkruimel($nodes);

        return $nodes;
    }

    /**
     * WebPage.breadcrumb: a page node of a web page type gets a reference to
     * the BreadcrumbList of the same graph. A value the node already has stays.
     *
     * @since 1.3.17.2
     * @param array $nodes Nodes of the automatic branch.
     * @return array
     */
    private function koppel_broodkruimel(array $nodes) {
        $kruimel = null;
        foreach ($nodes as $node) {
            if (is_array($node) && isset($node['@type'], $node['@id']) && 'BreadcrumbList' === $node['@type'] && is_string($node['@id'])) {
                $kruimel = $node['@id'];
                break;
            }
        }
        if (null === $kruimel) {
            return $nodes;
        }
        foreach ($nodes as $i => $node) {
            if (is_array($node) && isset($node['@type']) && is_string($node['@type']) && in_array($node['@type'], self::PAGINA_TYPES, true)
                && !empty($node['@id']) && substr((string) $node['@id'], -8) === '#primary' && !isset($node['breadcrumb'])) {
                $nodes[$i]['breadcrumb'] = array('@id' => $kruimel);
                break;
            }
        }
        return $nodes;
    }

    /**
     * Should the current request carry the FULL LocalBusiness node?
     *
     * Always yes since 1.3.17.2. Pages outside output_location used to get a
     * stub (@type, @id, name, url), which validators read as an incomplete
     * LocalBusiness (missing address, logo, contact details). The full node is
     * now rendered wherever TamRank renders the business; output_location stays
     * stored but no longer narrows the output.
     *
     * Kept as a method (not inlined) because TamRank PRO reads it through
     * reflection to rebuild the native graph.
     *
     * @return bool
     */
    private function should_render_full_localbusiness() {
        return true;
    }

    /**
     * Render page-specific schema when using Custom JSON-LD for organization
     *
     * @param WP_Post|null $post Post object
     */
    private function render_page_specific_schema($post) {
        if (!is_singular() || !isset($post) || $this->is_afgeschermd($post)) {
            return;
        }

        if (!$this->is_schema_enabled($post->ID)) {
            return;
        }

        $schema_bron = self::bepaal_bron($post->ID);

        // Skip if no schema wanted
        if ($schema_bron === 'geen') {
            return;
        }

        $graph = array();

        // Null here: the site's own JSON-LD has no node of TamRank's to point
        // at, so maak_node_af() leaves a publisher as the template built it.
        $entity_id = $this->get_entity_id();

        if ($schema_bron === 'template') {
            $template = $this->get_post_template($post->ID);
            if ($template) {
                $page_schema = $this->build_schema($post, $template);
                if (!empty($page_schema)) {
                    $graph[] = $this->maak_node_af($page_schema, $post, $entity_id);
                }
            }
        } else {
            $graph = $this->bouw_automatische_nodes($post, $entity_id);
        }

        if (!empty($graph) && $this->steps_aside()) {
            $graph = tamrank_coexist_prune_graph($graph, $entity_id);
        }

        if (!empty($graph)) {
            $schema_data = array(
                '@context' => 'https://schema.org',
                '@graph' => $graph
            );
            $this->output_json_ld($schema_data);
        }
    }

    /**
     * The schema source of a post, shared by the render and the metabox.
     *
     * Empty and the legacy 'handmatig' are automatic, 'geen' is none and
     * 'template' is the template; any other stored value falls back to the
     * template, as render_schema() always did. The enabled switch is not part
     * of it: the render checks is_schema_enabled() first, the metabox its
     * enabled check.
     *
     * @param int $post_id Post ID.
     * @return string 'geen', 'template' or 'automatisch'.
     */
    public static function bepaal_bron($post_id) {
        $bron = get_post_meta($post_id, 'tamrank_schema_bron', true);
        if (empty($bron) || $bron === 'automatisch' || $bron === 'handmatig') {
            return 'automatisch';
        }
        return $bron === 'geen' ? 'geen' : 'template';
    }

    /**
     * Is this page closed to the current visitor? Then no node is built from
     * it: the visitor sees a password form, so the JSON-LD must not carry the
     * text behind it. The site-wide nodes (entity, WebSite) still render.
     *
     * A post the visitor may not read at all never reaches wp_head as a
     * singular page, so the password is the core case. Membership and
     * paywall plugins can close a page through the filter.
     *
     * @since 1.3.11
     * @param WP_Post $post Post object.
     * @return bool
     */
    private function is_afgeschermd($post) {
        $afgeschermd = post_password_required($post);

        /**
         * Filter whether a page is closed to the current visitor, so that no
         * page-specific schema is built from it.
         *
         * @since 1.3.11
         * @param bool    $afgeschermd True when the page is closed.
         * @param WP_Post $post        Post object.
         */
        return (bool) apply_filters('tamrank_schema_page_is_restricted', $afgeschermd, $post);
    }

    /**
     * Check if schema is enabled for a post
     *
     * @param int $post_id Post ID
     * @return bool Schema enabled
     */
    private function is_schema_enabled($post_id) {
        $enabled = get_post_meta($post_id, 'tamrank_schema_enabled', true);

        // Default to enabled if not set
        if ($enabled === '') {
            $enabled = true;
        }

        return apply_filters('tamrank_schema_enabled', (bool)$enabled, $post_id);
    }

    /**
     * Get the template to use for a post
     *
     * @param int $post_id Post ID
     * @return array|null Template or null
     */
    private function get_post_template($post_id) {
        // Check if post has a specific template assigned
        $template_id = get_post_meta($post_id, 'tamrank_schema_template_id', true);

        if ($template_id) {
            $template = $this->templates->get_template($template_id);
            if ($template) {
                return $template;
            }
        }

        // Otherwise, find first template that supports this post type
        $post_type = get_post_type($post_id);
        $templates = $this->templates->get_templates_for_post_type($post_type);

        if (!empty($templates)) {
            return reset($templates); // Get first template
        }

        return null;
    }

    /**
     * Natural primary schema type for a standard post type. Returns '' for custom
     * post types with no obvious mapping (those may legitimately use a bound
     * template). Keeps a blog post on BlogPosting instead of a generic template.
     *
     * @param string $post_type
     * @return string
     */
    private function base_schema_type_for($post_type) {
        switch ($post_type) {
            case 'post':
                return 'BlogPosting';
            case 'page':
                return 'WebPage';
            case 'product':
                return 'Product';
            default:
                return '';
        }
    }

    /**
     * The page type of the engine's split (design (m) 3): the route type when
     * that is a page type (a migrated or default type such as WebPage), else
     * base_schema_type_for(). A post type without a natural type gets WebPage,
     * the same fallback the route gives an extra-only winner.
     *
     * @param WP_Post $post  Post object.
     * @param array   $route From bepaal_route().
     * @return string
     */
    private function motor_paginatype($post, array $route) {
        if (TAMRANK_Schema_Motor::rol($route['type']) === 'paginatype') {
            return $route['type'];
        }
        $basis = $this->base_schema_type_for($post->post_type);
        return $basis !== '' ? $basis : 'WebPage';
    }

    /**
     * The main-subject node of an engine application (design (m) 3, (o)).
     *
     * @id is the permalink plus '#' and the lowercased type, free next to
     * #primary and the extra nodes. name and url come from the post, the
     * description from the meta description and the image from the featured
     * image; the other fields come from the read layer, which already left out
     * what its source may not give (bron_eis).
     *
     * @param WP_Post $post       Post object.
     * @param array   $toepassing From TAMRANK_Schema_Motor::toepassing().
     * @return array|null Null when there is nothing to render.
     */
    private function build_hoofdonderwerp_node($post, array $toepassing) {
        $lees = isset($toepassing['lees']) && is_array($toepassing['lees']) ? $toepassing['lees'] : array();
        if (empty($lees['kern_leesbaar']) || empty($lees['velden'])) {
            return null;
        }

        // The name: the editor's answer, else the product name when the title
        // is only a plan name ("Pro" on tamrank.com/pro/), else the title
        // (1.3.12, TAMRANK_Schema_Uitleeslaag::productnaam()).
        $url  = get_permalink($post->ID);
        $node = array(
            '@type' => $toepassing['type'],
            '@id'   => $url . '#' . strtolower($toepassing['type']),
            'name'  => !empty($lees['naam']) ? $lees['naam'] : get_the_title($post),
            'url'   => $url,
        );

        $description = get_post_meta($post->ID, '_tam_rank_meta_description', true);
        if (is_string($description) && $description !== '') {
            $node['description'] = $description;
        }
        if (has_post_thumbnail($post->ID)) {
            $node['image'] = get_the_post_thumbnail_url($post->ID, 'full');
        }

        foreach ($lees['velden'] as $veld => $waarde) {
            if ($veld === 'offers') {
                $offers = $this->motor_offers($waarde);
                if ($offers) {
                    $node['offers'] = $offers;
                }
                continue;
            }
            $node[$veld] = $waarde;
        }

        // Answers to the optional questions (C8): the category only comes from
        // an answer; the operating system fills what the content did not give.
        // The operating system is already in the fields when the gate read it
        // as a core field, and a price answer already replaced the read offers
        // (TAMRANK_Schema_Motor::met_antwoord()); the checks below then find
        // them set.
        $antwoorden = TAMRANK_Schema_Motor::antwoorden($post->ID);
        $antwoord   = isset($antwoorden[$toepassing['type']]) && is_array($antwoorden[$toepassing['type']]) ? $antwoorden[$toepassing['type']] : array();
        if (!empty($antwoord['applicationCategory'])) {
            $node['applicationCategory'] = $antwoord['applicationCategory'];
        }
        if (!isset($node['operatingSystem']) && !empty($antwoord['operatingSystem'])) {
            $node['operatingSystem'] = $antwoord['operatingSystem'];
        }

        return $node;
    }

    /**
     * offers of the engine's main subject from its read value (1.3.12). Each
     * price of a reliable list is an Offer, with its billing period as a
     * UnitPriceSpecification; one price, a fallback ("from" price) or an
     * answer is a single Offer. Google's software app docs ask offers.price
     * of every offer and priceCurrency above 0.
     *
     * @param mixed $waarde From TAMRANK_Schema_Uitleeslaag::aanbod() or an answer.
     * @return array|null One Offer, a list of Offers, or null.
     */
    private function motor_offers($waarde) {
        if (!is_array($waarde) || !isset($waarde['price'])) {
            return null;
        }
        $lijst  = !empty($waarde['lijst']) && is_array($waarde['lijst']) ? $waarde['lijst'] : array($waarde);
        $offers = array();
        foreach ($lijst as $prijs) {
            $offer = array('@type' => 'Offer', 'price' => $prijs['price']);
            if (!empty($prijs['priceCurrency'])) {
                $offer['priceCurrency'] = $prijs['priceCurrency'];
            }
            if (!empty($prijs['periode']) && !empty($prijs['priceCurrency'])) {
                $offer['priceSpecification'] = array(
                    '@type'             => 'UnitPriceSpecification',
                    'price'             => $prijs['price'],
                    'priceCurrency'     => $prijs['priceCurrency'],
                    'referenceQuantity' => array(
                        '@type'    => 'QuantitativeValue',
                        'value'    => 1,
                        'unitCode' => $prijs['periode'],
                    ),
                );
            }
            $offers[] = $offer;
        }
        return count($offers) === 1 ? $offers[0] : $offers;
    }

    /**
     * The type gate for the engine's main subject (design (m) 3): the same
     * skip_type_for_post() the page node goes through, reason recorded.
     *
     * @param WP_Post $post Post object.
     * @param string  $type Schema type.
     * @return bool True = stay silent.
     */
    public function poort_zwijgt($post, $type) {
        return $this->skip_type_for_post($post, $type);
    }

    /**
     * What the engine's read layer takes from the content for one type, the
     * editor's answers added (TAMRANK_Schema_Motor::lees_met_antwoord()). The
     * read layer is a read site (see uit_inhoud()): a visitor gets the stored
     * reading; the answers are post meta and are added on the visit.
     *
     * @since 1.3.11
     * @param WP_Post $post Post object.
     * @param string  $type Schema type.
     * @return array|null As TAMRANK_Schema_Uitleeslaag::lees().
     */
    public function motor_lees(WP_Post $post, $type) {
        $lees = $this->uit_inhoud($post, 'motor_' . $type, function () use ($post, $type) {
            return TAMRANK_Schema_Uitleeslaag::lees($post, $type, $this->get_leesbron($post));
        });
        return TAMRANK_Schema_Motor::met_antwoord($post, $type, $lees);
    }

    /**
     * Het paginatype dat een migratie voor deze post overnam
     *
     * `tamrank_schema_type` wordt alleen geschreven door de drie migrators, en
     * alleen als de post nog geen TamRank-schemaconfiguratie had. Het is dus een
     * uitspraak over deze ene pagina, overgenomen uit de plugin waar de site
     * vandaan komt.
     *
     * De waarde gaat rechtstreeks een `@type` in, dus hij moet eruitzien als een
     * schema.org-type. Handgezette meta die dat niet doet valt terug op de rest
     * van de keten in plaats van als rommel in de graph te belanden.
     *
     * @since 1.3.9
     * @param int $post_id Post ID.
     * @return string Type, of een lege string.
     */
    private function migrated_schema_type( $post_id ) {
        $type = get_post_meta( $post_id, 'tamrank_schema_type', true );

        if ( ! is_string( $type ) || '' === $type ) {
            return '';
        }

        return preg_match( '/^[A-Za-z][A-Za-z0-9]*$/', $type ) ? $type : '';
    }

    /**
     * Build automatic/detected schema for a post
     *
     * @param WP_Post $post Post object
     * @return array|null Schema data
     */
    private function build_automatic_schema($post) {
        // Verse build: een reden uit een vorige build mag niet blijven hangen.
        // Dit is in alle drie de renderpaden de eerste van het paar
        // build_automatic_schema() + build_extra_schemas(), dus hier resetten
        // dekt ook de extra's.
        $this->type_skip_reasons = array();

        $route = $this->bepaal_route($post);

        // The two template routes return early, as they always did.
        if ($route['route'] === 'template_id' || $route['route'] === 'posttemplate') {
            return $route['template'] ? $this->gate_page_node($post, $this->build_schema($post, $route['template'])) : null;
        }
        if ($route['type'] === '') {
            return null;
        }

        // De typebrede poort. Staat dit type al op de pagina van een ander, dan
        // zwijgen we erover in plaats van er een tweede naast te zetten. Geen
        // uitwijk naar WebPage: "zwijgen over X" is precies dat, en een node van
        // een ander type is nog steeds een node die de site niet vroeg.
        if ($this->skip_type_for_post($post, $route['type'])) {
            return null;
        }

        // A detector guess of a type the switch below cannot fill: Event and
        // Recipe reach default: (name and url only), LocalBusiness gets the site
        // name and home URL. Rendering that is invalid markup, so the guess
        // falls back to the page type, with the expression bepaal_route() uses
        // for the extra-only types (1.3.12, Sam's decision 10 of 21 sep: only
        // the guess, never a manual pick, a migrated type or a default per post
        // type). After the gate, not before: when someone else owns the guessed
        // type TamRank stays silent and no WebPage appears. The fallback type is
        // asked once more, so a page whose WebPage is someone else's stays silent too.
        $type = $route['type'];
        if ($route['route'] === 'gok' && in_array($type, array('Event', 'Recipe', 'LocalBusiness'), true)) {
            $type = ($post->post_type === 'post') ? 'BlogPosting' : 'WebPage';
            if ($this->skip_type_for_post($post, $type)) {
                return null;
            }
        }

        return $this->build_type_node($post, $type);
    }

    /**
     * The route of the automatic branch: which rung chose the type (design (p)).
     *
     * Exactly the precedence build_automatic_schema() always had, now with the
     * rung named at the place it wins, never derived from empty variables:
     * gok (the detector's outcome), handmatig, gemigreerd, standaard, basis,
     * template_id and posttemplate (the last two carry the template).
     *
     * @param WP_Post $post Post object.
     * @return array {
     *     @type string     $type     Schema type, '' for a template route or without a detector.
     *     @type string     $route    Rung, '' without a detector.
     *     @type array|null $template Template of a template route.
     * }
     */
    public function bepaal_route($post) {
        if (!$this->detector_manager) {
            return array('type' => '', 'route' => '', 'template' => null);
        }

        $effectief   = $this->detector_manager->krijg_effectief_schema($post->ID);
        $schema_type = ($effectief && $effectief->get_main_type()) ? $effectief->get_main_type() : '';
        $route       = $schema_type !== '' ? 'gok' : '';

        // Two rungs above the detector's guess, in this order:
        //
        //   1. tamrank_schema_type - the page type this one post carried in the
        //      SEO plugin it came from. Only the three migrators ever write it
        //      (Yoast, Rank Math, All in One SEO), so it is absent on every site
        //      that never migrated and this rung is dormant there.
        //   2. A default the site set for this whole post type. The detector
        //      reads the page and guesses; this is the site owner stating what
        //      these pages ARE, which is the one thing reading the content can
        //      never tell you. It is what the Yoast migration adopts from
        //      schema-article-type-<pt>, and on a Yoast site that setting is
        //      often the only place the answer lives.
        //
        // A per-post value beats a site-wide one: it says something about THIS
        // page. Both are beaten by anything the editor chose for this post in
        // TamRank itself, a manual pick in the Schema tab or an explicitly
        // assigned template, because that is the more recent and more deliberate
        // statement.
        //
        // The manual test asks both signals. heeft_handmatige_keuze() reads the
        // flag; krijg_bron() catches the post that carries tamrank_schema_bron =
        // handmatig with a stored type but no flag, where the choice is real and
        // already sits in $schema_type. Overwriting that would be exactly the
        // "never overrule a manual choice" this rung must respect.
        $handmatige_keuze = $this->detector_manager->heeft_handmatige_keuze($post->ID)
            || ($effectief && 'handmatig' === $effectief->krijg_bron());

        if ($handmatige_keuze && $schema_type !== '') {
            $route = 'handmatig';
        }

        if (!$handmatige_keuze && !get_post_meta($post->ID, 'tamrank_schema_template_id', true)) {
            $gemigreerd_type = $this->migrated_schema_type($post->ID);
            $default_type    = function_exists('tamrank_get_default_schema_type') ? tamrank_get_default_schema_type($post->post_type) : '';

            if ($gemigreerd_type !== '') {
                $schema_type = $gemigreerd_type;
                $route       = 'gemigreerd';
            } elseif ($default_type !== '') {
                $schema_type = $default_type;
                $route       = 'standaard';
            }
        }

        if ($schema_type === '') {
            // No stored detection (e.g. an older post created before auto-detect,
            // or one detection has not run on yet).
            // 1) An explicitly assigned template is a deliberate per-post choice.
            $explicit_id = get_post_meta($post->ID, 'tamrank_schema_template_id', true);
            if ($explicit_id) {
                $explicit_tpl = $this->templates->get_template($explicit_id);
                if ($explicit_tpl) {
                    return array('type' => '', 'route' => 'template_id', 'template' => $explicit_tpl);
                }
            }
            // 2) Standard content types have a natural primary type — use it so a
            //    blog post always renders BlogPosting, never a generic post-type-
            //    bound template (e.g. a LocalBusiness template bound to 'post').
            $schema_type = $this->base_schema_type_for($post->post_type);
            $route       = 'basis';
            // 3) Custom post types with no natural type: fall back to a bound
            //    template if the site defined one for them.
            if ($schema_type === '') {
                return array('type' => '', 'route' => 'posttemplate', 'template' => $this->get_post_template($post->ID) ?: null);
            }
        }

        // Extra types (FAQ, Video, HowTo, Image) mogen niet als hoofd schema - dit zijn altijd aanvullende schemas
        // Als dit toch is gedetecteerd als hoofd type, fallback naar WebPage of BlogPosting
        $extra_only_types = array('FAQPage', 'VideoObject', 'HowTo', 'ImageObject');
        if (in_array($schema_type, $extra_only_types, true)) {
            // Fallback naar BlogPosting voor posts, WebPage voor pagina's
            $schema_type = ($post->post_type === 'post') ? 'BlogPosting' : 'WebPage';
        }

        return array('type' => $schema_type, 'route' => $route, 'template' => null);
    }

    /**
     * The node of one type as the automatic branch builds it: the switch that
     * was part of build_automatic_schema(), extracted unchanged (design (m)).
     * No gate here; the caller asks skip_type_for_post() first.
     *
     * @param WP_Post $post        Post object.
     * @param string  $schema_type Schema type.
     * @return array The node, without @id.
     */
    private function build_type_node($post, $schema_type) {
        // Bouw basis schema op basis van type
        $schema = array(
            '@type' => $schema_type
        );

        // Voeg basis velden toe afhankelijk van type
        switch ($schema_type) {
            case 'WebPage':
            case 'AboutPage':
            case 'ContactPage':
            case 'CollectionPage':
            case 'ItemPage':
                $schema['name'] = get_the_title($post);
                $schema['url'] = get_permalink($post->ID);

                // Strip shortcodes en HTML tags voor een schone description
                $description = get_post_meta($post->ID, '_tam_rank_meta_description', true);
                if (!$description) {
                    $description = $this->inhoudsbeschrijving($post);
                }
                $schema['description'] = $description;

                // Taal
                $schema['inLanguage'] = get_bloginfo('language') ?: 'nl-NL';

                // When a page was written and when it last changed. Yoast puts
                // both on its WebPage node; without them a migrated page loses
                // the only freshness signal it had.
                $schema['datePublished'] = get_the_date('c', $post);
                $schema['dateModified'] = get_the_modified_date('c', $post);

                if (has_post_thumbnail($post->ID)) {
                    $schema['image'] = $this->get_featured_image_data($post->ID);
                }
                break;

            case 'Article':
            case 'BlogPosting':
            case 'NewsArticle':
                $schema['headline'] = get_the_title($post);
                $schema['url'] = get_permalink($post->ID);
                $schema['datePublished'] = get_the_date('c', $post);
                $schema['dateModified'] = get_the_modified_date('c', $post);
                $schema['author'] = $this->get_author_schema($post);
                $schema['inLanguage'] = get_bloginfo('language') ?: 'nl-NL';

                // How long the piece is. Yoast reports it and Google reads it;
                // an Article without one looks thinner than it is.
                $word_count = $this->get_word_count($post);
                if ($word_count > 0) {
                    $schema['wordCount'] = $word_count;
                }

                // Strip shortcodes en HTML tags voor een schone description
                $description = get_post_meta($post->ID, '_tam_rank_meta_description', true);
                if (!$description) {
                    // Verwijder ALLE shortcodes met regex (inclusief Divi)
                    $description = $this->inhoudsbeschrijving($post);
                }
                $schema['description'] = $description;

                if (has_post_thumbnail($post->ID)) {
                    $schema['image'] = $this->get_featured_image_data($post->ID);
                }
                break;

            case 'Product':
                $schema['name'] = get_the_title($post);
                $schema['url'] = get_permalink($post->ID);
                if (has_post_thumbnail($post->ID)) {
                    $schema['image'] = $this->get_featured_image_data($post->ID);
                }

                // The automatic path shipped a Product with a name, a url and an
                // image and nothing else — no price, no availability, no Offer.
                // The three merchant fields live on the Offer, so without one
                // there is nothing to hang them on and no merchant listing to
                // speak of. The Offer is built from the existing WooCommerce
                // helper, so a site without WooCommerce, or a post type that is
                // not a WooCommerce product, gets exactly what it got before.
                $offer = $this->get_woo_offer($post->ID);
                if ($offer && $offer['price'] !== '' && $offer['price'] !== null) {
                    $schema['offers'] = $offer;
                }

                // A shop that takes Product over must not lose what
                // WooCommerce's own node carried (1.3.14, QA varianten W3).
                $product = function_exists('wc_get_product') ? wc_get_product($post->ID) : null;
                if ($product instanceof WC_Product) {
                    $this->add_woo_product_fields($schema, $product, $post);
                }
                break;

            case 'LocalBusiness':
            case 'Organization':
                $schema['name'] = get_bloginfo('name');
                $schema['url'] = home_url();
                break;

            case 'VideoObject':
                $schema['name'] = get_the_title($post);
                $schema['uploadDate'] = get_the_date('c', $post);

                // Strip shortcodes en HTML tags voor een schone description
                $description = get_post_meta($post->ID, '_tam_rank_meta_description', true);
                if (!$description) {
                    // Verwijder ALLE shortcodes met regex (inclusief Divi)
                    $description = $this->inhoudsbeschrijving($post);
                }
                $schema['description'] = $description;

                // Probeer video URL te extraheren uit content
                foreach ($this->video_uit_inhoud($post) as $veld => $waarde) {
                    $schema[$veld] = $waarde;
                }

                // Fallback thumbnail naar featured image
                if (empty($schema['thumbnailUrl']) && has_post_thumbnail($post->ID)) {
                    $schema['thumbnailUrl'] = get_the_post_thumbnail_url($post->ID, 'full');
                }
                break;

            default:
                $schema['name'] = get_the_title($post);
                $schema['url'] = get_permalink($post->ID);
                break;
        }

        return $schema;
    }

    /**
     * The description a page node takes from its content (30 words), as the
     * three page types build it. A read site, see uit_inhoud().
     *
     * @since 1.3.11
     * @param WP_Post $post Post object.
     * @return string
     */
    private function inhoudsbeschrijving($post) {
        return $this->uit_inhoud($post, 'beschrijving', function () use ($post) {
            // Strip shortcodes en HTML tags voor een schone description
            $clean_content = preg_replace('/\[[^\]]*\]/', '', $this->beschrijvingsbron($post));
            $clean_content = wp_strip_all_tags($clean_content);
            $clean_content = preg_replace('/\s+/', ' ', $clean_content);
            return wp_trim_words(trim($clean_content), 30, '...');
        });
    }

    /**
     * The video fields a VideoObject page node takes from its content, in
     * the order the node gets them. A read site, see uit_inhoud().
     *
     * @since 1.3.11
     * @param WP_Post $post Post object.
     * @return array
     */
    private function video_uit_inhoud($post) {
        return $this->uit_inhoud($post, 'video_hoofd', function () use ($post) {
            $content = $this->tekstbron($post);
            $velden  = array();

            // YouTube
            if (preg_match('/(?:youtube\.com\/(?:embed\/|watch\?v=)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $content, $youtube_match)) {
                $video_id = $youtube_match[1];
                $velden['contentUrl'] = 'https://www.youtube.com/watch?v=' . $video_id;
                $velden['embedUrl'] = 'https://www.youtube.com/embed/' . $video_id;
                $velden['thumbnailUrl'] = 'https://img.youtube.com/vi/' . $video_id . '/maxresdefault.jpg';
            }
            // Vimeo
            elseif (preg_match('/vimeo\.com\/(?:video\/)?(\d+)/', $content, $vimeo_match)) {
                $video_id = $vimeo_match[1];
                $velden['contentUrl'] = 'https://vimeo.com/' . $video_id;
                $velden['embedUrl'] = 'https://player.vimeo.com/video/' . $video_id;
            }
            // HTML5 video: the first one that is no decoration (1.3.17.2).
            else {
                $velden = self::html5_video_velden($content);
            }
            return $velden;
        });
    }

    /**
     * The visible text of the content, for a template that copies it. A read
     * site, see uit_inhoud(); the only stored value that may be shortened.
     *
     * @since 1.3.11
     * @param WP_Post $post Post object.
     * @return string
     */
    private function inhoudstekst($post) {
        return $this->uit_inhoud($post, 'tekst', function () use ($post) {
            return wp_strip_all_tags($this->tekstbron($post));
        });
    }

    /**
     * str_word_count() of the visible text, for a template. A read site.
     *
     * @since 1.3.11
     * @param WP_Post $post Post object.
     * @return int
     */
    private function inhoudstekst_woorden($post) {
        return $this->uit_inhoud($post, 'tekst_woorden', function () use ($post) {
            return str_word_count(wp_strip_all_tags($this->tekstbron($post)));
        });
    }

    /**
     * Build schema data for a post
     *
     * @param WP_Post $post Post object
     * @param array $template Template configuration
     * @return array Schema data
     */
    private function build_schema($post, $template) {
        // Check if this is a custom JSON-LD template
        if ($template['schema_type'] === 'Custom' &&
            !empty($template['custom_jsonld_enabled']) &&
            !empty($template['custom_jsonld_code'])) {

            return $this->build_custom_schema($post, $template);
        }

        $schema = array(
            '@type' => $template['schema_type']
        );

        // Get post overrides
        $overrides = get_post_meta($post->ID, 'tamrank_schema_overrides', true);
        if (!is_array($overrides)) {
            $overrides = array();
        }

        // Build each property based on field mappings
        foreach ($template['field_mappings'] as $property => $mapping) {
            // Check if there's a manual override for this post
            if (isset($overrides[$property]) && !empty($overrides[$property])) {
                $value = $this->maybe_convert_to_nested($overrides[$property], $property);
            } else {
                $value = $this->get_field_value($post, $mapping, $property);
            }

            if (!empty($value)) {
                $schema[$property] = $value;
            }
        }

        // Allow filtering before render
        $schema = apply_filters('tamrank_schema_template_before_render', $schema, $post, $template);

        return $schema;
    }

    /**
     * Build custom JSON-LD schema by replacing template variables
     *
     * @param WP_Post $post Post object
     * @param array $template Template configuration
     * @return array|null Schema data or null on error
     */
    private function build_custom_schema($post, $template) {
        $json_code = $template['custom_jsonld_code'];

        // Get all template variables and their values
        $replacements = $this->get_template_variable_values($post, $json_code);

        // Replace all template variables
        foreach ($replacements as $var => $value) {
            // JSON-escape string values (quotes, backslashes, newlines, control
            // chars) before substituting into the raw JSON template. wp_json_encode()
            // of a string is always wrapped in exactly one outer pair of double
            // quotes, so strip exactly one char on each side with substr() — trim()
            // would over-strip values that legitimately start/end with a quote and
            // break json_decode().
            $escaped_value = is_string($value) ? substr(wp_json_encode($value), 1, -1) : $value;
            $json_code = str_replace($var, $escaped_value, $json_code);
        }

        // Try to decode the JSON
        $schema = json_decode($json_code, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            // Log error but don't break the page
            return null;
        }

        // Remove @context as it will be added at the graph level
        if (isset($schema['@context'])) {
            unset($schema['@context']);
        }

        // Allow filtering
        $schema = apply_filters('tamrank_custom_schema_before_render', $schema, $post, $template);

        return $schema;
    }

    /**
     * Get template variable values for a post
     *
     * @param WP_Post     $post Post object
     * @param string|null $code Template code: the variables read from the
     *                          content are computed only when it uses them
     *                          (a variable it lacks replaces nothing).
     * @return array Variable => value pairs
     */
    private function get_template_variable_values($post, $code = null) {
        $gebruikt = function ($var) use ($code) {
            return null === $code || false !== strpos((string) $code, $var);
        };
        $values = array();

        // Post data
        $values['{{post_title}}'] = get_the_title($post);
        $values['{{post_url}}'] = get_permalink($post->ID);
        $values['{{post_excerpt}}'] = $gebruikt('{{post_excerpt}}') ? $this->samenvatting($post) : '';
        $values['{{post_content}}'] = $gebruikt('{{post_content}}') ? $this->inhoudstekst($post) : '';
        $values['{{post_date}}'] = get_the_date('c', $post);
        $values['{{post_modified}}'] = get_the_modified_date('c', $post);

        // Featured image
        $thumbnail_id = get_post_thumbnail_id($post->ID);
        $values['{{featured_image}}'] = $thumbnail_id ? wp_get_attachment_image_url($thumbnail_id, 'full') : '';

        // Author
        $values['{{author_name}}'] = get_the_author_meta('display_name', $post->post_author);
        $values['{{author_url}}'] = get_author_posts_url($post->post_author);

        // Site data
        $values['{{site_name}}'] = get_bloginfo('name');
        $values['{{site_url}}'] = home_url('/');
        $values['{{site_logo}}'] = $this->settings->get_setting('logo_url') ?: '';

        // Taxonomies
        $categories = get_the_category($post->ID);
        $values['{{category}}'] = !empty($categories) ? $categories[0]->name : '';

        $tags = get_the_tags($post->ID);
        $values['{{tags}}'] = $tags ? implode(', ', wp_list_pluck($tags, 'name')) : '';

        // Calculated
        $values['{{word_count}}'] = $gebruikt('{{word_count}}') ? $this->inhoudstekst_woorden($post) : 0;

        // Meta description
        $values['{{meta_description}}'] = get_post_meta($post->ID, '_tam_rank_meta_description', true) ?: '';

        return $values;
    }

    /**
     * Get value for a field based on mapping configuration
     *
     * @param WP_Post $post Post object
     * @param array $mapping Field mapping configuration
     * @param string $property Property name for nested type detection
     * @return mixed Field value
     */
    private function get_field_value($post, $mapping, $property = '') {
        $source = $mapping['source'] ?? '';

        switch ($source) {
            case 'post_title':
                return get_the_title($post);

            case 'post_url':
                return get_permalink($post->ID);

            case 'meta_description':
                return get_post_meta($post->ID, '_tam_rank_meta_description', true);

            case 'excerpt':
                return $this->samenvatting($post);

            case 'content':
                return $this->inhoudstekst($post);

            case 'content_excerpt':
                return $this->uit_inhoud($post, 'tekst_uittreksel', function () use ($post) {
                    $content = wp_strip_all_tags($this->tekstbron($post));
                    return wp_trim_words($content, 30, '...');
                });

            case 'featured_image':
                return $this->get_featured_image_data($post->ID);

            case 'first_content_image':
                return $this->get_first_content_image($post);

            case 'author_name':
                return $this->get_author_schema($post);

            case 'author_url':
                return get_author_posts_url($post->post_author);

            case 'post_date':
                return get_the_date('c', $post);

            case 'post_modified':
                return get_the_modified_date('c', $post);

            case 'category':
                $categories = get_the_category($post->ID);
                if (!empty($categories)) {
                    return $categories[0]->name;
                }
                return null;

            case 'tags':
                $tags = get_the_tags($post->ID);
                if (!empty($tags)) {
                    return implode(', ', wp_list_pluck($tags, 'name'));
                }
                return null;

            case 'auto_wordcount':
                return $this->inhoudstekst_woorden($post);

            case 'site_url':
                return home_url('/');

            case 'global_organization':
                return $this->organisatie_veld($property);

            case 'global_logo':
                $logo_url = $this->settings->get_setting('logo_url');
                if ($logo_url) {
                    return array(
                        '@type' => 'ImageObject',
                        'url' => $logo_url
                    );
                }
                return null;

            // WooCommerce sources
            case 'woo_price':
                return $this->get_woo_price($post->ID);

            case 'woo_currency':
                return $this->get_woo_currency();

            case 'woo_stock':
                return $this->get_woo_stock_status($post->ID);

            case 'woo_sku':
                return $this->get_woo_sku($post->ID);

            case 'woo_weight':
                return $this->get_woo_weight($post->ID);

            case 'woo_category':
                return $this->get_woo_category($post->ID);

            case 'woo_rating':
                return $this->get_woo_rating($post->ID);

            case 'woo_reviews':
                return $this->get_woo_reviews($post->ID);

            case 'woo_offer':
                return $this->get_woo_offer($post->ID);

            case 'custom_field':
                $meta_key = $mapping['custom_field'] ?? '';
                if ($meta_key) {
                    $value = get_post_meta($post->ID, $meta_key, true);
                    // Handle nested types based on property name
                    return $this->maybe_convert_to_nested($value, $property);
                }
                return null;

            case 'manual':
                $value = $mapping['value'] ?? '';
                // Handle nested types based on property name
                return $this->maybe_convert_to_nested($value, $property);

            default:
                return null;
        }
    }

    /**
     * The value the field source 'global_organization' gives one property.
     *
     * A property that names an organization (publisher, provider, ...) takes
     * the whole node. Every other property takes its own value from the
     * organization settings, or none: until 1.3.12 each of them got the whole
     * node, so a LocalBusiness template put an Organization into its name,
     * address, telephone and sameAs.
     *
     * @since 1.3.12
     * @param string $property Schema property the source is mapped to.
     * @return mixed Value, or null to leave the property out.
     */
    private function organisatie_veld($property) {
        return self::organisatie_waarde($this->settings->get_organization_schema(), $property);
    }

    /**
     * The rule behind organisatie_veld(), shared with the Schema tab preview
     * and the schema audit so all three agree on what the source gives.
     *
     * @since 1.3.12
     * @param array|mixed $organisatie TAMRANK_Schema_Settings::get_organization_schema().
     * @param string      $property    Schema property the source is mapped to.
     * @return mixed Value, or null to leave the property out.
     */
    public static function organisatie_waarde($organisatie, $property) {
        if (!is_array($organisatie)) {
            return null;
        }

        $entiteit = array('publisher', 'provider', 'organizer', 'author', 'hiringOrganization', 'brand', 'manufacturer', 'seller', 'sponsor', 'creator', 'parentOrganization', 'worksFor', 'sourceOrganization');
        if (in_array($property, $entiteit, true)) {
            return $organisatie;
        }

        // Telephone and email live on the contactPoint of the organization node.
        if (($property === 'telephone' || $property === 'email') && !isset($organisatie[$property])) {
            return isset($organisatie['contactPoint'][$property]) ? $organisatie['contactPoint'][$property] : null;
        }

        if ($property === '@type' || $property === '@id' || !isset($organisatie[$property])) {
            return null;
        }
        return $organisatie[$property];
    }

    /**
     * Convert value to nested schema type if needed
     *
     * @param mixed $value Raw value
     * @param string $property Property name
     * @return mixed Converted value
     */
    private function maybe_convert_to_nested($value, $property) {
        if (empty($value)) {
            return $value;
        }

        // Handle nested types based on property name
        switch ($property) {
            case 'brand':
                if (is_string($value)) {
                    return array(
                        '@type' => 'Brand',
                        'name' => $value
                    );
                }
                return $value;

            case 'location':
            case 'jobLocation':
                if (is_string($value)) {
                    // Try to parse as JSON first
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        return $this->build_place_schema($decoded);
                    }
                    // Simple string - use as name
                    return array(
                        '@type' => 'Place',
                        'name' => $value
                    );
                }
                return $value;

            case 'organizer':
            case 'provider':
            case 'hiringOrganization':
            case 'author':
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        return $this->build_organization_schema($decoded);
                    }
                    return array(
                        '@type' => 'Organization',
                        'name' => $value
                    );
                }
                return $value;

            case 'offers':
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        return $this->build_offer_schema($decoded);
                    }
                    // Try to parse as price
                    if (is_numeric($value)) {
                        return array(
                            '@type' => 'Offer',
                            'price' => floatval($value),
                            'priceCurrency' => 'EUR',
                            'availability' => 'https://schema.org/InStock'
                        );
                    }
                }
                return $value;

            case 'aggregateRating':
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        return $this->build_rating_schema($decoded);
                    }
                    // Single number - use as rating value
                    if (is_numeric($value)) {
                        return array(
                            '@type' => 'AggregateRating',
                            'ratingValue' => floatval($value),
                            'bestRating' => 5
                        );
                    }
                }
                return $value;

            case 'address':
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        return $this->build_address_schema($decoded);
                    }
                    return array(
                        '@type' => 'PostalAddress',
                        'streetAddress' => $value
                    );
                }
                return $value;

            case 'geo':
                if (is_string($value)) {
                    // Parse coordinates: "52.3676, 4.9041"
                    $parts = array_map('trim', explode(',', $value));
                    if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
                        return array(
                            '@type' => 'GeoCoordinates',
                            'latitude' => floatval($parts[0]),
                            'longitude' => floatval($parts[1])
                        );
                    }
                }
                return $value;

            case 'nutrition':
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        return $this->build_nutrition_schema($decoded);
                    }
                }
                return $value;

            case 'baseSalary':
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) {
                        return $this->build_salary_schema($decoded);
                    }
                    if (is_numeric($value)) {
                        return array(
                            '@type' => 'MonetaryAmount',
                            'currency' => 'EUR',
                            'value' => array(
                                '@type' => 'QuantitativeValue',
                                'value' => floatval($value),
                                'unitText' => 'YEAR'
                            )
                        );
                    }
                }
                return $value;

            case 'recipeIngredient':
                if (is_string($value)) {
                    // Parse as newline-separated list
                    $ingredients = array_filter(array_map('trim', explode("\n", $value)));
                    if (!empty($ingredients)) {
                        return $ingredients;
                    }
                }
                return $value;

            case 'recipeInstructions':
            case 'step':
                if (is_string($value)) {
                    // Parse as newline-separated steps
                    $steps = array_filter(array_map('trim', explode("\n", $value)));
                    $instructions = array();
                    foreach ($steps as $index => $step) {
                        $instructions[] = array(
                            '@type' => 'HowToStep',
                            'position' => $index + 1,
                            'text' => $step
                        );
                    }
                    if (!empty($instructions)) {
                        return $instructions;
                    }
                }
                return $value;

            case 'sameAs':
                if (is_string($value)) {
                    // Parse as comma-separated URLs
                    $urls = array_filter(array_map('trim', explode(',', $value)));
                    if (!empty($urls)) {
                        return $urls;
                    }
                }
                return $value;

            case 'interactionStatistic':
                if (is_numeric($value)) {
                    return array(
                        '@type' => 'InteractionCounter',
                        'interactionType' => array('@type' => 'WatchAction'),
                        'userInteractionCount' => intval($value)
                    );
                }
                return $value;

            default:
                return $value;
        }
    }

    /**
     * Build Place schema from array
     */
    private function build_place_schema($data) {
        $schema = array('@type' => 'Place');

        if (!empty($data['name'])) {
            $schema['name'] = $data['name'];
        }

        if (!empty($data['address']) || !empty($data['streetAddress'])) {
            $schema['address'] = $this->build_address_schema($data);
        }

        if (!empty($data['latitude']) && !empty($data['longitude'])) {
            $schema['geo'] = array(
                '@type' => 'GeoCoordinates',
                'latitude' => floatval($data['latitude']),
                'longitude' => floatval($data['longitude'])
            );
        }

        return $schema;
    }

    /**
     * Build Organization schema from array
     */
    private function build_organization_schema($data) {
        $schema = array('@type' => 'Organization');

        $fields = array('name', 'url', 'logo', 'telephone', 'email');
        foreach ($fields as $field) {
            if (!empty($data[$field])) {
                $schema[$field] = $data[$field];
            }
        }

        if (!empty($data['address']) || !empty($data['streetAddress'])) {
            $schema['address'] = $this->build_address_schema($data);
        }

        return $schema;
    }

    /**
     * Build Offer schema from array
     */
    private function build_offer_schema($data) {
        $schema = array('@type' => 'Offer');

        if (!empty($data['price'])) {
            $schema['price'] = floatval($data['price']);
        }
        $schema['priceCurrency'] = $data['priceCurrency'] ?? 'EUR';

        if (!empty($data['availability'])) {
            $schema['availability'] = $data['availability'];
        } else {
            $schema['availability'] = 'https://schema.org/InStock';
        }

        if (!empty($data['url'])) {
            $schema['url'] = $data['url'];
        }

        if (!empty($data['validFrom'])) {
            $schema['validFrom'] = $data['validFrom'];
        }

        return $schema;
    }

    /**
     * Build AggregateRating schema from array
     */
    private function build_rating_schema($data) {
        $schema = array('@type' => 'AggregateRating');

        if (!empty($data['ratingValue'])) {
            $schema['ratingValue'] = floatval($data['ratingValue']);
        }
        $schema['bestRating'] = $data['bestRating'] ?? 5;
        $schema['worstRating'] = $data['worstRating'] ?? 1;

        if (!empty($data['ratingCount'])) {
            $schema['ratingCount'] = intval($data['ratingCount']);
        }
        if (!empty($data['reviewCount'])) {
            $schema['reviewCount'] = intval($data['reviewCount']);
        }

        return $schema;
    }

    /**
     * Build PostalAddress schema from array
     */
    private function build_address_schema($data) {
        $schema = array('@type' => 'PostalAddress');

        $fields = array(
            'streetAddress', 'addressLocality', 'addressRegion',
            'postalCode', 'addressCountry'
        );

        foreach ($fields as $field) {
            if (!empty($data[$field])) {
                $schema[$field] = $data[$field];
            }
        }

        // Also check for nested address
        if (!empty($data['address']) && is_string($data['address'])) {
            $schema['streetAddress'] = $data['address'];
        }

        return $schema;
    }

    /**
     * Build NutritionInformation schema from array
     */
    private function build_nutrition_schema($data) {
        $schema = array('@type' => 'NutritionInformation');

        $fields = array(
            'calories', 'carbohydrateContent', 'proteinContent',
            'fatContent', 'fiberContent', 'sodiumContent', 'sugarContent'
        );

        foreach ($fields as $field) {
            if (!empty($data[$field])) {
                $schema[$field] = $data[$field];
            }
        }

        return $schema;
    }

    /**
     * Build MonetaryAmount schema for salary
     */
    private function build_salary_schema($data) {
        $schema = array(
            '@type' => 'MonetaryAmount',
            'currency' => $data['currency'] ?? 'EUR'
        );

        $value_schema = array('@type' => 'QuantitativeValue');

        if (!empty($data['value'])) {
            $value_schema['value'] = floatval($data['value']);
        } elseif (!empty($data['minValue']) && !empty($data['maxValue'])) {
            $value_schema['minValue'] = floatval($data['minValue']);
            $value_schema['maxValue'] = floatval($data['maxValue']);
        }

        $value_schema['unitText'] = $data['unitText'] ?? 'YEAR';

        $schema['value'] = $value_schema;

        return $schema;
    }

    /**
     * WooCommerce: Get product price
     */
    private function get_woo_price($post_id) {
        if (!function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product($post_id);
        if (!$product) {
            return null;
        }

        return $product->get_price();
    }

    /**
     * WooCommerce: Get currency
     */
    private function get_woo_currency() {
        if (!function_exists('get_woocommerce_currency')) {
            return 'EUR';
        }

        return get_woocommerce_currency();
    }

    /**
     * WooCommerce: Get stock status
     */
    private function get_woo_stock_status($post_id) {
        if (!function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product($post_id);
        if (!$product) {
            return null;
        }

        $status = $product->get_stock_status();
        $status_map = array(
            'instock' => 'https://schema.org/InStock',
            'outofstock' => 'https://schema.org/OutOfStock',
            'onbackorder' => 'https://schema.org/BackOrder'
        );

        return $status_map[$status] ?? 'https://schema.org/InStock';
    }

    /**
     * WooCommerce: Get SKU
     */
    private function get_woo_sku($post_id) {
        if (!function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product($post_id);
        if (!$product) {
            return null;
        }

        return $product->get_sku();
    }

    /**
     * WooCommerce: Get weight
     */
    private function get_woo_weight($post_id) {
        if (!function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product($post_id);
        if (!$product) {
            return null;
        }

        $weight = $product->get_weight();
        if ($weight) {
            $unit = get_option('woocommerce_weight_unit', 'kg');
            return $weight . ' ' . $unit;
        }

        return null;
    }

    /**
     * WooCommerce: Get category
     */
    private function get_woo_category($post_id) {
        $terms = get_the_terms($post_id, 'product_cat');
        if (!empty($terms) && !is_wp_error($terms)) {
            return $terms[0]->name;
        }
        return null;
    }

    /**
     * WooCommerce: Get aggregate rating
     */
    private function get_woo_rating($post_id) {
        if (!function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product($post_id);
        if (!$product) {
            return null;
        }

        $rating = $product->get_average_rating();
        $count = $product->get_review_count();

        if ($rating && $count > 0) {
            return array(
                '@type' => 'AggregateRating',
                'ratingValue' => floatval($rating),
                'reviewCount' => intval($count),
                'bestRating' => 5,
                'worstRating' => 1
            );
        }

        return null;
    }

    /**
     * WooCommerce: Get reviews
     */
    private function get_woo_reviews($post_id) {
        $comments = get_comments(array(
            'post_id' => $post_id,
            'status' => 'approve',
            'type' => 'review',
            'number' => 5
        ));

        if (empty($comments)) {
            return null;
        }

        $reviews = array();
        foreach ($comments as $comment) {
            $rating = get_comment_meta($comment->comment_ID, 'rating', true);
            $review = array(
                '@type' => 'Review',
                'author' => array(
                    '@type' => 'Person',
                    'name' => $comment->comment_author
                ),
                'reviewBody' => $comment->comment_content,
                'datePublished' => get_comment_date('c', $comment)
            );

            if ($rating) {
                $review['reviewRating'] = array(
                    '@type' => 'Rating',
                    'ratingValue' => intval($rating),
                    'bestRating' => 5
                );
            }

            $reviews[] = $review;
        }

        return $reviews;
    }

    /**
     * WooCommerce: the product fields WooCommerce's own node carries.
     *
     * Only reached when a site took Product over: WooCommerce's node is then
     * dropped (drop_woocommerce_product_data()) and ours replaces it. Before
     * 1.3.14 ours had a name, url, image and one Offer, so the takeover cost a
     * shop its review stars and the Rich Results Test showed six warnings
     * where WooCommerce's node showed none (QA varianten W3). Each field only
     * when the shop has a value for it:
     *
     *  - description: our meta description, else the short description, else
     *    the text of the product description.
     *  - sku, gtin (WooCommerce's GTIN/UPC/EAN/ISBN field), brand (the
     *    product_brand taxonomy WooCommerce ships since 9.6).
     *  - aggregateRating and up to five rated reviews, as WooCommerce does,
     *    only while ratings are on.
     *  - a variable product whose variations differ in price gets an
     *    AggregateOffer with lowPrice, highPrice and offerCount, like
     *    WooCommerce; one Offer at the lowest price claimed a single price
     *    for a range. The merchant fields on the Offer carry over.
     *
     * @param array      $schema  Product node, by reference.
     * @param WC_Product $product The product.
     * @param WP_Post    $post    The product post.
     */
    private function add_woo_product_fields(&$schema, $product, $post) {
        if (empty($schema['description'])) {
            $description = get_post_meta($post->ID, '_tam_rank_meta_description', true);
            if (!$description) {
                $short       = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(strip_shortcodes((string) $product->get_short_description()))));
                $description = $short !== '' ? $short : $this->inhoudsbeschrijving($post);
            }
            if ($description) {
                $schema['description'] = $description;
            }
        }

        $sku = (string) $product->get_sku();
        if ($sku !== '') {
            $schema['sku'] = $sku;
        }

        if (method_exists($product, 'get_global_unique_id')) {
            $gtin = (string) $product->get_global_unique_id();
            if ($gtin !== '') {
                $schema['gtin'] = $gtin;
            }
        }

        $brand = $this->get_woo_brand($post->ID, $this->settings->get_merchant_settings()['brand_taxonomy']);
        if (!$brand) {
            $brand = $this->get_woo_brand($post->ID, 'product_brand');
        }
        if ($brand) {
            $schema['brand'] = $brand;
        }

        $this->add_woo_gallery_and_category($schema, $product);

        if (function_exists('wc_review_ratings_enabled') && wc_review_ratings_enabled() && $product->get_rating_count() > 0) {
            $rating = $this->get_woo_rating($post->ID);
            if ($rating) {
                $schema['aggregateRating'] = $rating;
            }
            $reviews = array_values(array_filter((array) $this->get_woo_reviews($post->ID), function ($review) {
                return isset($review['reviewRating']);
            }));
            if ($reviews) {
                $schema['review'] = $reviews;
            }
        }

        if (isset($schema['offers']['@type']) && $schema['offers']['@type'] === 'Offer' && $product->is_type('variable')) {
            $prices = $product->get_variation_prices(true);
            if (!empty($prices['price'])) {
                $low  = min($prices['price']);
                $high = max($prices['price']);
                if ((float) $low !== (float) $high) {
                    $aggregate = $schema['offers'];
                    unset($aggregate['price'], $aggregate['priceValidUntil']);
                    $schema['offers'] = array_merge(array(
                        '@type'      => 'AggregateOffer',
                        'lowPrice'   => wc_format_decimal($low, wc_get_price_decimals()),
                        'highPrice'  => wc_format_decimal($high, wc_get_price_decimals()),
                        'offerCount' => count($prices['price']),
                    ), array_diff_key($aggregate, array('@type' => true)));
                }
            }
        }

        $schema = $this->group_variants($schema, $product, false);
    }

    /**
     * WooCommerce: Get full offer schema
     */
    private function get_woo_offer($post_id) {
        if (!function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product($post_id);
        if (!$product) {
            return null;
        }

        $offer = array(
            '@type' => 'Offer',
            'price' => $product->get_price(),
            'priceCurrency' => get_woocommerce_currency(),
            'availability' => $this->get_woo_stock_status($post_id),
            'url' => get_permalink($post_id)
        );

        // Add sale price info if applicable. Only when a real end date exists —
        // the previous version assigned null on a sale without an end date,
        // which shipped "priceValidUntil": null into the markup.
        if ($product->is_on_sale() && $product->get_sale_price() && $product->get_date_on_sale_to()) {
            $offer['priceValidUntil'] = $product->get_date_on_sale_to()->date('Y-m-d');
        }

        $this->add_merchant_fields($offer, $product);

        return $offer;
    }

    /**
     * Attach the merchant listing fields to an Offer node (MERCH-01).
     *
     * shippingDetails, hasMerchantReturnPolicy and itemCondition are the three
     * fields Google asks a webshop for on top of a product snippet. Each one is
     * added only when its source actually holds a value:
     *
     *  - shippingDetails is derived from the shop's own WooCommerce shipping
     *    zones and rates. No zones, no numeric rate, no country: no field.
     *  - hasMerchantReturnPolicy has no WooCommerce source at all and comes
     *    from the schema settings. Not configured: no field.
     *  - itemCondition likewise. WooCommerce has no product condition field, so
     *    a silent default "new" would be TamRank claiming something on the
     *    shop's behalf.
     *
     * @param array      $offer               Offer node, by reference.
     * @param WC_Product $product             The product the caller already loaded.
     * @param bool       $needs_delivery_time Leave shipping out without a delivery time.
     */
    private function add_merchant_fields(&$offer, $product, $needs_delivery_time = false) {
        $merchant = $this->settings->get_merchant_settings();

        if (!empty($merchant['shipping_enabled'])) {
            $shipping = $this->get_woo_shipping_details($product, $merchant, $needs_delivery_time);
            if (!empty($shipping)) {
                // One destination stays a single node; several become a list,
                // which is what Google expects for a multi-country shop.
                $offer['shippingDetails'] = (count($shipping) === 1) ? $shipping[0] : $shipping;
            }
        }

        $return_policy = $this->settings->get_return_policy_schema();
        if ($return_policy) {
            $offer['hasMerchantReturnPolicy'] = $return_policy;
        }

        if ($merchant['item_condition'] !== '') {
            $offer['itemCondition'] = $merchant['item_condition'];
        }
    }

    /**
     * WooCommerce: build OfferShippingDetails nodes from the shop's shipping
     * zones (MERCH-01).
     *
     * The rules below are all "do not claim what the shop did not configure":
     *
     *  - A zone contributes only through location types that carry a country:
     *    'country' (code is the ISO code) and 'state' (code is 'NL:ZH', so the
     *    country is the part before the colon and the region the part after).
     *    'continent' zones carry no ISO country code and 'postcode' zones carry
     *    no country at all, so neither can produce a truthful
     *    shippingDestination. Zone 0 ("Locations not covered by your other
     *    zones") has no locations by definition and is skipped for the same
     *    reason.
     *  - A rate is only usable when it resolves to a plain number for a single
     *    item. A flat_rate cost of '10.00 + [qty] * 2' depends on the order, so
     *    it is skipped rather than guessed at. Free shipping counts as 0 only
     *    when it carries no condition — a "free above 50 euro" rate is not free
     *    for this product.
     *  - Shipping class costs are added the way WooCommerce adds them for a
     *    one-item package (base cost plus this product's class cost), so a shop
     *    that uses shipping classes gets its real number instead of the base.
     *  - Tax follows the shop's own display setting: WooCommerce stores the
     *    shipping cost excluding tax, so with 'incl' display the base-location
     *    shipping tax is added and with 'excl' the stored number is exactly what
     *    the shop shows.
     *
     * @param WC_Product $product             The product, already loaded by the caller.
     * @param array      $merchant            Merchant settings subtree.
     * @param bool       $needs_delivery_time Return nothing without a delivery time.
     * @return array List of OfferShippingDetails nodes (possibly empty).
     */
    private function get_woo_shipping_details($product, $merchant, $needs_delivery_time = false) {
        if (!class_exists('WC_Shipping_Zones') || !$product) {
            return array();
        }

        // A virtual or downloadable product is never shipped, so a shipping
        // rate would be a statement about something that does not happen.
        if ($product->is_virtual() || $product->is_downloadable()) {
            return array();
        }

        // Google needs deliveryTime for the shipping details enhancement, so
        // what is new on Woo's Offer waits for one (1.3.15). TamRank's own Offer
        // under a takeover keeps the rate it always had.
        $delivery_time = $this->build_delivery_time($merchant);
        if (!$delivery_time && $needs_delivery_time) {
            return array();
        }

        $currency = get_woocommerce_currency();
        $nodes    = array();
        $seen     = array();

        foreach ($this->get_woo_shipping_zones() as $zone) {
            if ((int) $zone->get_id() === 0) {
                continue;
            }

            // Destinations first: the zone's locations are already in memory
            // from the batched read, while its shipping methods cost a query
            // per zone. A continent or postcode zone can never produce a
            // destination, so asking it for its rates is wasted work.
            $destinations = $this->get_zone_destinations($zone);
            if (empty($destinations)) {
                continue;
            }

            $rate = $this->get_zone_shipping_rate($zone, $product);
            if ($rate === null) {
                continue;
            }

            foreach ($destinations as $destination) {
                $key = $destination['addressCountry'] . '|' . (isset($destination['addressRegion']) ? $destination['addressRegion'] : '');
                if (isset($seen[$key])) {
                    // First zone wins. A later zone for the same destination is
                    // an override the shop set up for a subset of orders, and
                    // two OfferShippingDetails for one country read as a
                    // contradiction rather than a choice.
                    continue;
                }
                $seen[$key] = true;

                $node = array(
                    '@type'        => 'OfferShippingDetails',
                    'shippingRate' => array(
                        '@type'    => 'MonetaryAmount',
                        'value'    => $rate,
                        'currency' => $currency,
                    ),
                    'shippingDestination' => array_merge(
                        array('@type' => 'DefinedRegion'),
                        $destination
                    ),
                );

                if ($delivery_time) {
                    $node['deliveryTime'] = $delivery_time;
                }

                $nodes[] = $node;

                if (count($nodes) >= self::MAX_SHIPPING_DESTINATIONS) {
                    return $nodes;
                }
            }
        }

        return $nodes;
    }

    /**
     * The shop's shipping zones as objects.
     *
     * WC_Shipping_Zones::get_shipping_zones() is preferred over get_zones():
     * the latter also builds a human-readable location label for every zone,
     * which this renderer never uses and which emits a PHP notice on a zone
     * whose state code WooCommerce no longer knows. Older WooCommerce releases
     * that lack the method fall back to the array API.
     *
     * @return WC_Shipping_Zone[]
     */
    private function get_woo_shipping_zones() {
        if (method_exists('WC_Shipping_Zones', 'get_shipping_zones')) {
            return WC_Shipping_Zones::get_shipping_zones();
        }

        $zones = array();
        foreach (WC_Shipping_Zones::get_zones() as $zone_data) {
            if (isset($zone_data['zone_id'])) {
                $zones[] = new WC_Shipping_Zone((int) $zone_data['zone_id']);
            }
        }
        return $zones;
    }

    /**
     * The ShippingDeliveryTime node, or null when the shop left the times empty.
     *
     * WooCommerce stores no handling or transit time anywhere, so these two
     * come from the schema settings and stay absent until someone fills them in.
     * Google needs a min and a max for each; a half-filled pair is dropped.
     *
     * @param array $merchant Merchant settings subtree.
     * @return array|null
     */
    private function build_delivery_time($merchant) {
        $node = array('@type' => 'ShippingDeliveryTime');

        $pairs = array(
            'handlingTime' => array('handling_time_min', 'handling_time_max'),
            'transitTime'  => array('transit_time_min', 'transit_time_max'),
        );

        foreach ($pairs as $property => $keys) {
            list($min_key, $max_key) = $keys;
            if ($merchant[$min_key] === '' || $merchant[$max_key] === '') {
                continue;
            }
            $min = (int) $merchant[$min_key];
            $max = (int) $merchant[$max_key];
            if ($max < $min) {
                continue;
            }
            $node[$property] = array(
                '@type'    => 'QuantitativeValue',
                'minValue' => $min,
                'maxValue' => $max,
                'unitCode' => 'DAY',
            );
        }

        return count($node) > 1 ? $node : null;
    }

    /**
     * The destinations a shipping zone covers, as DefinedRegion fragments.
     *
     * @param WC_Shipping_Zone $zone Zone.
     * @return array List of arrays with addressCountry and optionally addressRegion.
     */
    private function get_zone_destinations($zone) {
        $destinations = array();
        $locations    = $zone->get_zone_locations();

        // "Limit to specific postcodes" is stored as extra locations of type
        // 'postcode' NEXT TO the country in the same zone, so reading only the
        // country would widen the shop's own rule from a handful of postcodes
        // to the whole country. DefinedRegion cannot express that narrowing
        // here, so the zone is skipped entirely: incomplete is never untrue.
        foreach ($locations as $location) {
            if ($location->type === 'postcode') {
                return array();
            }
        }

        foreach ($locations as $location) {
            if ($location->type === 'country') {
                $country = strtoupper(trim($location->code));
                if (preg_match('/^[A-Z]{2}$/', $country)) {
                    $destinations[] = array('addressCountry' => $country);
                }
                continue;
            }

            if ($location->type === 'state') {
                // WooCommerce stores a state as 'NL:ZH'. Shipping only to one
                // region and saying "we ship to NL" would widen the shop's own
                // rule, so the region always ships along.
                $parts = explode(':', $location->code, 2);
                $country = strtoupper(trim($parts[0]));
                if (count($parts) === 2 && preg_match('/^[A-Z]{2}$/', $country) && trim($parts[1]) !== '') {
                    $destinations[] = array(
                        'addressCountry' => $country,
                        'addressRegion'  => trim($parts[1]),
                    );
                }
            }

            // 'continent' deliberately produces nothing: it carries no ISO
            // country code that DefinedRegion can state. 'postcode' already
            // took the whole zone out above.
        }

        return $destinations;
    }

    /**
     * The lowest shipping rate a customer can actually get in this zone for
     * this single product, or null when no rate resolves to a plain number.
     *
     * @param WC_Shipping_Zone $zone    Zone.
     * @param WC_Product       $product Product.
     * @return float|null
     */
    private function get_zone_shipping_rate($zone, $product) {
        $lowest = null;

        foreach ($zone->get_shipping_methods(true) as $method) {
            $cost = null;

            if ($method->id === 'flat_rate') {
                $cost = $this->resolve_flat_rate_cost($method, $product);
            } elseif ($method->id === 'free_shipping') {
                // 'requires' empty means the WooCommerce method is available
                // without a coupon or a minimum order — see
                // WC_Shipping_Free_Shipping::is_available(), where every other
                // value gates availability on the cart.
                if (trim((string) $method->get_option('requires')) === '') {
                    $cost = 0.0;
                }
            }
            // local_pickup is collection, not shipping, and every other method
            // is a third-party class whose cost model is unknown here.

            if ($cost === null) {
                continue;
            }

            $cost = $this->add_shipping_tax($cost, $method, $product);

            if ($lowest === null || $cost < $lowest) {
                $lowest = $cost;
            }
        }

        return $lowest;
    }

    /**
     * A flat rate's cost for one unit of this product, or null when the cost is
     * a formula rather than a number.
     *
     * @param WC_Shipping_Method $method  Flat rate method instance.
     * @param WC_Product         $product Product.
     * @return float|null
     */
    private function resolve_flat_rate_cost($method, $product) {
        $base = trim((string) $method->get_option('cost'));
        if ($base === '' || !is_numeric($base)) {
            return null;
        }

        $total = (float) $base;

        // WooCommerce adds the shipping class cost on top of the base cost; for
        // a one-item package the 'class' and 'order' cost types land on the same
        // number. See WC_Shipping_Flat_Rate::calculate_shipping().
        $class_id  = $product->get_shipping_class_id();
        $class_key = $class_id ? 'class_cost_' . $class_id : 'no_class_cost';
        $class_cost = trim((string) $method->get_option($class_key, ''));

        if ($class_cost !== '') {
            if (!is_numeric($class_cost)) {
                return null;
            }
            $total += (float) $class_cost;
        }

        // A shop can type a negative cost into the field and WooCommerce takes
        // it, but "we pay you to ship it" is not a price any shop shows. No
        // claim beats a wrong one.
        if ($total < 0) {
            return null;
        }

        return $total;
    }

    /**
     * Add shipping tax when the shop displays prices including tax.
     *
     * WooCommerce stores a shipping cost excluding tax. With
     * woocommerce_tax_display_shop = 'excl' the stored number is exactly what
     * the shop shows, so it ships unchanged. With 'incl' the customer sees the
     * taxed number, and the tax is computed at the shop's base location so the
     * markup does not move with the visitor.
     *
     * The tax CLASS follows the shop the way WC_Tax::get_shipping_tax_rates()
     * does: the woocommerce_shipping_tax_class option wins unless it is left on
     * 'inherit', in which case the class of the items in the package applies —
     * for this one-item package, the class of this product. Always billing the
     * standard rate would claim a shipping price the shop never shows.
     *
     * @param float              $cost    Cost excluding tax.
     * @param WC_Shipping_Method $method  Method instance.
     * @param WC_Product         $product The product this package holds.
     * @return float
     */
    private function add_shipping_tax($cost, $method, $product) {
        if (!function_exists('wc_tax_enabled') || !wc_tax_enabled() || !class_exists('WC_Tax')) {
            return $cost;
        }
        if (get_option('woocommerce_tax_display_shop') !== 'incl') {
            return $cost;
        }
        if ($method->get_option('tax_status') === 'none') {
            return $cost;
        }

        // WC_Tax::get_shipping_tax_rates() reads this option first and only
        // falls back to the package's own class on 'inherit'; 'standard' is
        // stored as the empty class.
        $shipping_class = get_option('woocommerce_shipping_tax_class', 'inherit');
        if ('inherit' === $shipping_class) {
            $tax_class = $product ? $product->get_tax_class() : '';
        } else {
            $tax_class = ('standard' === $shipping_class) ? '' : $shipping_class;
        }

        $base = wc_get_base_location();
        $rates = WC_Tax::find_shipping_rates(array(
            'country'   => isset($base['country']) ? $base['country'] : '',
            'state'     => isset($base['state']) ? $base['state'] : '',
            'postcode'  => '',
            'city'      => '',
            'tax_class' => $tax_class,
        ));

        if (empty($rates)) {
            return $cost;
        }

        $taxes = WC_Tax::calc_shipping_tax($cost, $rates);

        return round($cost + array_sum($taxes), wc_get_price_decimals());
    }

    /**
     * Get featured image data
     *
     * @param int $post_id Post ID
     * @return array|null Image schema
     */
    private function get_featured_image_data($post_id) {
        $thumbnail_id = get_post_thumbnail_id($post_id);

        if (!$thumbnail_id) {
            return null;
        }

        $image_url = wp_get_attachment_image_url($thumbnail_id, 'full');
        $image_data = wp_get_attachment_metadata($thumbnail_id);

        $schema = array(
            '@type' => 'ImageObject',
            'url' => $image_url
        );

        if (isset($image_data['width'])) {
            $schema['width'] = $image_data['width'];
        }

        if (isset($image_data['height'])) {
            $schema['height'] = $image_data['height'];
        }

        return $schema;
    }

    /**
     * Get first image from post content
     *
     * @param WP_Post $post Post object
     * @return array|null Image schema
     */
    private function get_first_content_image($post) {
        return $this->uit_inhoud($post, 'eerste_afbeelding', function () use ($post) {
            preg_match('/<img.+?src=[\'"]([^\'"]+)[\'"].*?>/i', $this->tekstbron($post), $matches);

            if (isset($matches[1])) {
                return array(
                    '@type' => 'ImageObject',
                    'url' => $matches[1]
                );
            }

            return null;
        });
    }

    /**
     * Get author schema
     *
     * @param WP_Post $post Post object
     * @return array Author schema
     */
    private function get_author_schema($post) {
        $author_id = $post->post_author;

        $author = array(
            '@type' => 'Person',
            'name' => get_the_author_meta('display_name', $author_id),
            'url' => get_author_posts_url($author_id)
        );

        // The avatar, when the site has one to show. Gravatar is off on plenty of
        // sites and then get_avatar_url() returns false, so this stays absent
        // rather than pointing at an image that does not load. An imported post
        // with author 0 gets nothing either: Gravatar hands out a placeholder for
        // an address it has never seen, and a made-up face is worse than none.
        if ($author_id && function_exists('get_avatar_url')) {
            $avatar = get_avatar_url($author_id, array('size' => 96));
            if (!empty($avatar)) {
                $author['image'] = array(
                    '@type' => 'ImageObject',
                    'url' => $avatar,
                );
            }
        }

        return $author;
    }

    /**
     * How many words the post holds, shortcodes and markup removed.
     *
     * str_word_count() is ASCII-only, so it splits every accented Dutch word in
     * two. Counting whitespace-separated tokens on the cleaned text is both
     * simpler and right for the languages this plugin ships in.
     *
     * @since 1.3.8.2
     * @param WP_Post $post Post object.
     * @return int
     */
    private function get_word_count($post) {
        return $this->uit_inhoud($post, 'woorden', function () use ($post) {
            $content = preg_replace('/\[[^\]]*\]/', '', $this->tekstbron($post));
            $content = wp_strip_all_tags($content);
            $content = trim(preg_replace('/\s+/', ' ', $content));

            if ('' === $content) {
                return 0;
            }

            return count(preg_split('/\s+/u', $content, -1, PREG_SPLIT_NO_EMPTY));
        });
    }

    /**
     * Output JSON-LD script tag
     *
     * @param array $schema_data Schema data
     */
    private function output_json_ld($schema_data, $format = JSON_PRETTY_PRINT) {
        $schema_data = self::platte_tekst($schema_data);
        $this->schrijf('<script type="application/ld+json">' . "\n" . wp_json_encode($schema_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | $format) . "\n</script>\n");
    }

    /**
     * Turn the HTML text in a graph into plain text, all the way down.
     *
     * get_the_title(), get_bloginfo('name') and term names come back as HTML:
     * wptexturize() makes '&' into '&#038;'. JSON-LD is no HTML, so a reader was
     * left with a literal '&#038;' in name and headline. Decoding cannot open the
     * script element: '<' and '>' still go out as < and > through
     * JSON_HEX_TAG in output_json_ld().
     *
     * @since 1.3.12
     * @param mixed $waarde Graph, node or value.
     * @return mixed
     */
    private static function platte_tekst($waarde) {
        if (is_string($waarde)) {
            return html_entity_decode($waarde, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if (is_array($waarde)) {
            foreach ($waarde as $sleutel => $deel) {
                $waarde[$sleutel] = self::platte_tekst($deel);
            }
        }
        return $waarde;
    }

    /**
     * Print JSON-LD.
     *
     * @since 1.3.11
     * @param string $html Script tag built by this class.
     */
    private function schrijf($html) {
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD script built with wp_json_encode() and JSON_HEX_TAG.
    }

    /**
     * Output global custom JSON-LD when entity type is Custom
     */
    private function output_global_custom_jsonld() {
        // Get custom JSON-LD code
        $custom_code = $this->settings->get_setting('custom_jsonld_code', '');
        if (empty($custom_code)) {
            return;
        }

        // Validate JSON before output
        $decoded = json_decode($custom_code);
        if (json_last_error() !== JSON_ERROR_NONE) {
            // Invalid JSON, log error but don't output
            return;
        }

        // Output the custom JSON-LD
        $this->schrijf('<script type="application/ld+json">' . "\n" . wp_json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP) . "\n</script>\n");
    }

    /**
     * Output debug informatie naar error_log
     *
     * @param string $functie   Naam van de functie
     * @param array  $debug_info Debug informatie
     */
    private function output_debug( $functie, $debug_info ) {
        // Alleen naar error_log schrijven voor debugging (geen HTML output)
    }

    /**
     * Get the source material the extra schemas (FAQ/HowTo/Video/Image) are built from
     *
     * In order, cheapest first:
     *   1. `the_content` - on the vast majority of sites (Avada, Divi and
     *      WPBakery included, as long as the builder is active) this already
     *      renders the shortcodes in full;
     *   2. the page source stored in post meta, written during save_post;
     *   3. only inside a logged-in admin context: a self-fetch of the post's own
     *      permalink.
     *
     * An anonymous front-end request never reaches step 3. A visitor must not
     * wait on a loopback call to this very site, so without a stored source the
     * front end quietly falls back to the `the_content` result.
     *
     * @param WP_Post $post Post object
     * @return string Rendered HTML content
     */
    private function get_rendered_content( $post ) {
        $post_id = $post->ID;

        // Check cache eerst
        if ( isset( self::$rendered_content_cache[ $post_id ] ) ) {
            return self::$rendered_content_cache[ $post_id ];
        }

        // A visitor's response reads only what it rendered itself, captured once
        // in the loop (bouw_uitgesteld() fills the cache). Without it nothing is
        // read: no stored copy and no second render outside the loop (1.3.11).
        if ( $this->is_bezoekersrender() ) {
            self::$rendered_content_cache[ $post_id ] = '';
            $this->note_rendered_source( $post_id, 'none' );
            return '';
        }

        // Voorkom recursieve HTTP requests (als we al bezig zijn met fetchen)
        if ( self::$is_fetching_content ) {
            return $post->post_content;
        }

        // Probeer eerst de normale content filter (werkt voor de meeste builders)
        $content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applying WordPress core 'the_content' filter, not a custom plugin hook

        // Decide on the RENDERED content, not on raw post_content. With the page
        // builder active `the_content` has already expanded the shortcodes, so the
        // rendered content IS the source material and no second copy is needed.
        // Judging the raw content is what made every Avada page fetch itself.
        if ( ! tamrank_needs_rendered_source( $post, $content ) ) {
            self::$rendered_content_cache[ $post_id ] = $content;
            $this->note_rendered_source( $post_id, 'the_content' );
            return $content;
        }

        // The stored page source. save_post writes this meta; the transient is the
        // pre-1.3.9 cache and stays readable until the post is saved again. A
        // visitor's response never reads it: that copy was rendered for someone
        // else, at another time (1.3.11).
        $stored = tamrank_get_rendered_source( $post_id );
        if ( '' !== $stored ) {
            self::$rendered_content_cache[ $post_id ] = $stored;
            $this->note_rendered_source( $post_id, 'stored-meta' );
            return $stored;
        }

        // Nothing stored. Only a logged-in admin context may still fetch; a
        // visitor quietly gets the `the_content` result instead.
        if ( ! $this->may_self_fetch( $post_id ) ) {
            self::$rendered_content_cache[ $post_id ] = $content;
            $this->note_rendered_source( $post_id, 'the_content-fallback' );
            return $content;
        }

        $url = get_permalink( $post_id );
        if ( empty( $url ) ) {
            self::$rendered_content_cache[ $post_id ] = $content;
            $this->note_rendered_source( $post_id, 'the_content-fallback' );
            return $content;
        }

        $rendered_content = $this->fetch_rendered_source( $post_id, $url );
        if ( '' === $rendered_content ) {
            self::$rendered_content_cache[ $post_id ] = $content;
            $this->note_rendered_source( $post_id, 'the_content-fallback' );
            return $content;
        }

        self::$rendered_content_cache[ $post_id ] = $rendered_content;
        $this->note_rendered_source( $post_id, 'self-fetch' );

        return $rendered_content;
    }

    /**
     * The one read source of a page for the schema engine (design (b), D-M2).
     *
     * Follows the first three branches of get_rendered_content() exactly and
     * never fetches: `the_content` when the rendered content is its own source,
     * else the stored page source, else `the_content` as a fallback. Only
     * `the_content` counts as a render source for value fields.
     *
     * @param WP_Post $post Post object.
     * @return array { html: string, label: 'the_content'|'stored-meta'|'the_content-fallback' }
     */
    public function get_leesbron( WP_Post $post ) {
        $post_id = $post->ID;

        if ( isset( self::$leesbron_cache[ $post_id ] ) ) {
            return self::$leesbron_cache[ $post_id ];
        }

        // Take over what get_rendered_content() already decided in this request,
        // as long as it was one of the three branches (a self-fetch is not).
        $label = isset( self::$rendered_label_cache[ $post_id ] ) ? self::$rendered_label_cache[ $post_id ] : '';
        if ( isset( self::$rendered_content_cache[ $post_id ] ) && in_array( $label, array( 'the_content', 'stored-meta', 'the_content-fallback', 'response-body', 'none' ), true ) ) {
            self::$leesbron_cache[ $post_id ] = array( 'html' => self::$rendered_content_cache[ $post_id ], 'label' => $label );
            return self::$leesbron_cache[ $post_id ];
        }

        // A visitor's response: only its own capture (see get_rendered_content()).
        if ( $this->is_bezoekersrender() ) {
            self::$leesbron_cache[ $post_id ] = array( 'html' => '', 'label' => 'none' );
            $this->note_rendered_source( $post_id, 'none' );
            return self::$leesbron_cache[ $post_id ];
        }

        $content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applying WordPress core 'the_content' filter, not a custom plugin hook
        if ( ! tamrank_needs_rendered_source( $post, $content ) ) {
            $leesbron = array( 'html' => $content, 'label' => 'the_content' );
        } else {
            $stored   = tamrank_get_rendered_source( $post_id );
            $leesbron = '' !== $stored
                ? array( 'html' => $stored, 'label' => 'stored-meta' )
                : array( 'html' => $content, 'label' => 'the_content-fallback' );
        }

        // The first two branches are what get_rendered_content() would cache too;
        // an HTML it already cached (a self-fetch) stays.
        if ( 'the_content-fallback' !== $leesbron['label'] && ! isset( self::$rendered_content_cache[ $post_id ] ) ) {
            self::$rendered_content_cache[ $post_id ] = $leesbron['html'];
        }
        $this->note_rendered_source( $post_id, $leesbron['label'] );

        self::$leesbron_cache[ $post_id ] = $leesbron;
        return $leesbron;
    }

    /**
     * Forget the cached read source of a post, so a detection that just stored a
     * fresh page source is not read against the source from before its fetch.
     *
     * @param int $post_id Post ID.
     */
    public static function vergeet_leesbron( $post_id ) {
        unset( self::$rendered_content_cache[ $post_id ], self::$rendered_label_cache[ $post_id ], self::$leesbron_cache[ $post_id ] );
    }

    /**
     * Fetch the page source once more and store it, for the editor's schema
     * preview when it would otherwise read a stale stored copy (1.3.12).
     *
     * Same fetch as get_rendered_content(): only where may_self_fetch() allows
     * it, with the same backoff after a failure. The cached read source is
     * forgotten either way, so the next read takes the fresh copy or, after a
     * failure, the stored one as before.
     *
     * @param WP_Post $post Post object.
     * @return bool Whether a fresh page source was stored.
     */
    public function ververs_opgeslagen_bron( WP_Post $post ) {
        $vers = '';
        $url  = get_permalink( $post->ID );
        if ( $url && $this->may_self_fetch( $post->ID ) ) {
            $vers = $this->fetch_rendered_source( $post->ID, $url );
        }

        self::vergeet_leesbron( $post->ID );

        return '' !== $vers;
    }

    /**
     * May this request fetch the post's own permalink over HTTP?
     *
     * Never from an anonymous front-end request: that loopback is exactly what
     * kept visitors waiting. Only WP-CLI and a logged-in editor in an admin,
     * AJAX or REST context - where the wait lands on the editor, not on a
     * visitor - are allowed to fetch.
     *
     * @param int $post_id Post ID
     * @return bool
     */
    private function may_self_fetch( $post_id ) {
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return true;
        }

        if ( ! is_user_logged_in() || ! current_user_can( 'edit_post', $post_id ) ) {
            return false;
        }

        return is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
    }

    /**
     * Fetch the rendered page and store the result persistently
     *
     * Fails silently: every error returns an empty string, after which the caller
     * falls back to the `the_content` result.
     *
     * @param int    $post_id Post ID
     * @param string $url     Permalink of the post
     * @return string Rendered content, or an empty string
     */
    private function fetch_rendered_source( $post_id, $url ) {
        if ( tamrank_rendered_source_fetch_blocked( $post_id ) ) {
            return '';
        }

        // Zet flag om recursie te voorkomen
        self::$is_fetching_content = true;

        // Voeg een query param toe om onze eigen schema output te skippen bij de HTTP request
        $url = add_query_arg( 'tamrank_skip_schema', '1', $url );

        // HTTP request naar de pagina - via de centrale self-fetch, die de
        // redirectketen op deze host houdt en de responsomvang begrenst.
        $response = tam_rank_self_fetch( $url, array(
            'timeout' => 15,
            'headers' => array(
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ),
            // Voorkom dat WordPress caching interfereert
            'cookies' => array(),
        ) );

        // Reset flag
        self::$is_fetching_content = false;

        // Only a 200 is the page. A coming-soon or maintenance gate (503), a
        // login wall (401/403) or a server error sends a body too, and storing
        // that as the page source fed it to the schema detection and the link
        // graph (1.3.15; same check as TamRank_Schema_Detector).
        if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            tamrank_mark_rendered_source_fetch_failed( $post_id );
            return '';
        }

        $html = wp_remote_retrieve_body( $response );
        // A 200 login screen (private-site plugin, redirect followed) is not
        // the page either (1.3.17).
        if ( empty( $html ) || tam_rank_is_login_screen( $html ) ) {
            tamrank_mark_rendered_source_fetch_failed( $post_id );
            return '';
        }

        // The whole page is in hand exactly here, and the content-area extraction
        // below throws the <script> blocks away. So answer the FAQPage collision
        // question now, for free, instead of paying for a second request.
        tamrank_store_external_faqpage( $post_id, $this->content_has_external_faq_schema( $html ) );

        $rendered_content = $this->extract_content_area( $html );

        // Store it, so from here on the front end only has to read.
        tamrank_store_rendered_source( $post_id, $rendered_content );

        return $rendered_content;
    }

    /**
     * The content area of a whole page: Divi's main area, Elementor's page
     * container, or else the <body> minus scripts and styles.
     *
     * @param string $html Whole page HTML.
     * @return string
     */
    private function extract_content_area( $html ) {
        // Voor Divi: gebruik gewoon de volledige HTML body want het bevat alle gerenderde modules
        // Dit is de meest betrouwbare manier om alle content te krijgen
        $rendered_content = $html;

        // Probeer specifieke content areas te extraheren voor betere prestaties
        // Divi: et-main-area bevat de hoofdcontent
        if ( preg_match( '/<div[^>]*id=["\']et-main-area["\'][^>]*>(.*)/is', $html, $match ) ) {
            // Haal alles tot de footer
            $main_area = $match[1];
            if ( preg_match( '/^(.*?)(?:<footer|<div[^>]*id=["\'](?:footer|et-footer)["\'])/is', $main_area, $footer_match ) ) {
                $rendered_content = $footer_match[1];
            } else {
                $rendered_content = $main_area;
            }
        }
        // Elementor: elementor content area
        elseif ( preg_match( '/<div[^>]*class="[^"]*elementor[^"]*"[^>]*data-elementor-type=["\']wp-page["\'][^>]*>(.*?)<\/div>\s*(?:<footer|$)/is', $html, $match ) ) {
            $rendered_content = $match[1];
        }
        // Algemeen (block/custom-themes): neem de hele <body> minus scripts/styles.
        // Bewust NIET de eerste <article>/<main> pakken — block-themes hebben vaak
        // kleine decoy-<article>'s (bijv. hulp-kaartjes onderaan een FAQ-pagina)
        // die de echte content missen, zoals de <details>-FAQ-accordions. De
        // extra-schema-builders zoeken naar specifieke patronen, dus de bredere
        // body-content schaadt niet maar zorgt wél dat de accordions meekomen.
        else {
            $body_content = $this->extract_body_content( $html );
            if ( ! empty( $body_content ) ) {
                $rendered_content = $body_content;
            }
        }

        return $rendered_content;
    }

    /**
     * Record which source the extra schemas were built from (observability only)
     *
     * @param int    $post_id Post ID
     * @param string $bron    the_content|response-body|none|the_content-fallback|stored-meta|self-fetch
     */
    private function note_rendered_source( $post_id, $bron ) {
        self::$rendered_label_cache[ $post_id ] = $bron;

        /**
         * Fires once the renderer has picked a source for the extra schemas.
         *
         * @since 1.3.9
         * @param int    $post_id Post ID
         * @param string $bron    The chosen source
         */
        do_action( 'tamrank_schema_rendered_source', $post_id, $bron );
    }

    /**
     * Extraheer de <body> uit volledige pagina-HTML, minus scripts/styles/svg.
     *
     * Theme-agnostisch: geen vaste klassenamen. We strippen alleen wat veilig is
     * (script/style/svg/noscript kunnen geen pagina-content over-strippen) en
     * behouden de content-tags (zoals <details>/<summary>) die de schema-builders
     * nodig hebben. Bedoeld voor block/custom-themes waar de content in het
     * template zit i.p.v. in een herkenbare content-container.
     *
     * @param string $html Volledige pagina-HTML
     * @return string Body-HTML of lege string
     */
    private function extract_body_content( $html ) {
        if ( empty( $html ) ) {
            return '';
        }

        if ( preg_match( '/<body\b[^>]*>(.*)<\/body>/is', $html, $body_match ) ) {
            $body = $body_match[1];
        } else {
            $body = $html;
        }

        $body = preg_replace( array(
            '/<script[^>]*>.*?<\/script>/si',
            '/<style[^>]*>.*?<\/style>/si',
            '/<svg[^>]*>.*?<\/svg>/si',
            '/<noscript[^>]*>.*?<\/noscript>/si',
        ), '', $body );

        return trim( (string) $body );
    }


    /**
     * Bouw extra schemas op basis van detectie (FAQ, HowTo, VideoObject, ImageObject)
     *
     * @param WP_Post $post Post object
     * @return array Array van extra schema's
     */
    private function build_extra_schemas( $post ) {
        $extra_schemas = array();
        $debug_info = array();

        // Verse build, dus een reden uit een vorige build mag niet blijven hangen.
        $this->faq_skip_reason = '';

        // Controleer of detector beschikbaar is
        if ( ! $this->detector_manager ) {
            $this->output_debug( 'build_extra_schemas', array( 'error' => 'detector_manager niet beschikbaar' ) );
            return $extra_schemas;
        }

        // Frontend schema rendering is strictly read-only: use the stored
        // detection result. Re-running detection is an authenticated action
        // (the editor's AJAX handler, guarded by current_user_can('edit_post'),
        // and automatic detection on save_post) and must never be reachable from
        // an anonymous front-end request.
        $effectief = $this->detector_manager->krijg_effectief_schema( $post->ID );

        // Debug: log wat we ophalen uit de database
        if ( $effectief ) {
        }

        // Do NOT bail when there is no stored detection: post/page/product always
        // get a BreadcrumbList (SEO best practice, no detection needed), so an
        // undetected post must still reach the BreadcrumbList branch below.
        $extra_types = $effectief ? $effectief->get_extra_types() : array();

        // BreadcrumbList wordt ALTIJD toegevoegd voor posts, pages en products
        // Dit is SEO best practice en hoeft niet gedetecteerd te worden
        if ( tamrank_post_type_has_breadcrumb_schema( $post->post_type ) ) {
            if ( ! in_array( 'BreadcrumbList', $extra_types, true ) ) {
                $extra_types[] = 'BreadcrumbList';
            }
        }

        $debug_info['extra_types'] = $extra_types;

        if ( empty( $extra_types ) ) {
            $this->output_debug( 'build_extra_schemas', array( 'error' => 'geen extra types', 'effectief' => $effectief ? $effectief->naar_array() : null ) );
            return $extra_schemas;
        }

        // Only the content-derived extra types need the (cached) rendered-content
        // self-fetch; a BreadcrumbList-only post (e.g. one without detection) skips
        // the HTTP round-trip entirely.
        $content_extra_types = array( 'FAQPage', 'HowTo', 'VideoObject', 'ImageObject' );
        $combined_content    = '';
        if ( array_intersect( $extra_types, $content_extra_types ) ) {
            // Haal gerenderde content op (met caching - slechts 1 HTTP request per pagina)
            $rendered_content = $this->get_rendered_content( $post );

            // Combineer gerenderde content met ruwe post_content voor betere dekking
            // Dit is belangrijk omdat HTTP requests in lokale omgevingen kunnen falen
            // en sommige patronen (zoals YouTube URLs) ook in shortcodes zitten
            // A visitor's response reads only what it rendered: the raw content
            // still holds what a membership plugin hides from this visitor.
            // So does the editor's preview as a visitor: behind the rendered
            // content the raw intro ran on into the last FAQ answer (1.3.12).
            $ruwe_content     = ( $this->is_bezoekersrender() || self::$voorbeeld_als_bezoeker === (int) $post->ID ) ? '' : $post->post_content;
            $combined_content = $rendered_content . "\n\n" . $ruwe_content;

            $debug_info['ruwe_content_length']     = strlen( $ruwe_content );
            $debug_info['rendered_content_length'] = strlen( $rendered_content );
            $debug_info['combined_content_length'] = strlen( $combined_content );
            $debug_info['ruwe_content_preview']    = substr( $ruwe_content, 0, 500 );
        }

        // What each content type takes from the content: a read site (see
        // uit_inhoud()). The gates below run on the visit itself, on meta, so
        // the check records every extraction before any gate is asked: a
        // later scan answer changes the output without a new check.
        $uit_inhoud = function ( $type ) use ( $post, $combined_content ) {
            return $this->uit_inhoud( $post, 'extra_' . $type, function () use ( $post, $type, $combined_content ) {
                switch ( $type ) {
                    case 'FAQPage':
                        return array(
                            'extern_in_bron' => $this->content_has_external_faq_schema( $combined_content ),
                            'knoop'          => $this->build_faq_schema( $combined_content, $post ),
                        );
                    case 'HowTo':
                        return $this->build_howto_schema( $combined_content, $post );
                    case 'VideoObject':
                        return $this->build_video_schema( $combined_content, $post );
                    case 'ImageObject':
                        return $this->build_image_schemas( $combined_content, $post );
                }
                return null;
            } );
        };
        if ( null !== self::$proef && self::$bouwt_uitgesteld ) {
            foreach ( array_intersect( $extra_types, $content_extra_types ) as $extra_type ) {
                $uit_inhoud( $extra_type );
            }
        }

        foreach ( $extra_types as $extra_type ) {
            // De typebrede poort, met FAQPage als enige uitzondering: die houdt
            // zijn eigen, rijkere route hieronder (blok-marker in post_content
            // plus een eigen achtergrondscan) en zou hier alleen maar een tweede
            // beslisser bijkrijgen over dezelfde vraag.
            if ( 'FAQPage' !== $extra_type && $this->skip_type_for_post( $post, $extra_type ) ) {
                $debug_info['overgeslagen'][ $extra_type ] = $this->type_skip_reasons[ $extra_type ];
                continue;
            }

            switch ( $extra_type ) {
                case 'FAQPage':
                    // Draagt de pagina al een FAQPage van het theme of een andere
                    // plugin, dan zwijgen we. Twee FAQPages met verschillende vragen
                    // naast elkaar is voor Google tegenstrijdige markup, en de partij
                    // die de accordion zelf rendert weet beter wat erin staat.
                    //
                    // Twee bronnen voor dat antwoord, want de content alleen is niet
                    // genoeg: Avada print zijn FAQPage in wp_footer en Yoast/Rank Math
                    // in de <head>, allebei buiten `the_content`. Gemeten op 30 echte
                    // Avada-artikelen: 0 van de 30 zichtbaar in de content, 30 van de
                    // 30 in de volledige pagina. De achtergrondcheck kijkt daarom
                    // eenmalig naar de hele pagina en legt het antwoord vast in post
                    // meta; een bezoeker wacht daar nooit op.
                    // A visitor never queues it (1.3.11): saving queues it, and
                    // the background check runs it first when it is unknown.
                    $externe_faq = tamrank_get_external_faqpage( $post->ID );
                    if ( null === $externe_faq && ! $this->is_bezoekersrender() ) {
                        tamrank_queue_external_faqpage_scan( $post->ID );
                    }

                    // Een Yoast- of Rank Math-FAQ-blok verraadt zichzelf in de ruwe
                    // post_content, en dat is het enige signaal dat we meteen hebben:
                    // die twee printen hun graph in de <head>, dus noch `the_content`
                    // noch de gerenderde content die hierboven staat laat hem zien, en
                    // de achtergrondcheck heeft zijn antwoord de eerste keer nog niet.
                    // Zonder deze regel bouwt TamRank er dus een tweede FAQPage naast,
                    // precies wat de regel hierboven wil voorkomen.
                    if ( $this->content_has_foreign_faq_block( $post->post_content ) ) {
                        $this->faq_skip_reason               = 'faq_block_from_other_plugin';
                        $this->type_skip_reasons['FAQPage']  = $this->faq_skip_reason;
                        $debug_info['faq_overgeslagen']      = $this->faq_skip_reason;
                        break;
                    }

                    $faq = true === $externe_faq ? null : $uit_inhoud( 'FAQPage' );
                    if ( true === $externe_faq || ( is_array( $faq ) && ! empty( $faq['extern_in_bron'] ) ) ) {
                        $this->faq_skip_reason               = 'existing_faqpage_in_source';
                        $this->type_skip_reasons['FAQPage']  = $this->faq_skip_reason;
                        $debug_info['faq_overgeslagen']      = $this->faq_skip_reason;
                        break;
                    }

                    $faq_schema = is_array( $faq ) && isset( $faq['knoop'] ) ? $faq['knoop'] : null;
                    if ( $faq_schema ) {
                        $extra_schemas[] = $faq_schema;
                    }
                    break;

                case 'HowTo':
                    $howto_schema = $uit_inhoud( 'HowTo' );
                    if ( $howto_schema ) {
                        $extra_schemas[] = $howto_schema;
                    }
                    break;

                case 'VideoObject':
                    $video_schema = $uit_inhoud( 'VideoObject' );
                    if ( $video_schema ) {
                        $extra_schemas[] = $video_schema;
                    }
                    break;

                case 'ImageObject':
                    $image_schemas = $uit_inhoud( 'ImageObject' );
                    if ( ! empty( $image_schemas ) ) {
                        foreach ( $image_schemas as $img_schema ) {
                            $extra_schemas[] = $img_schema;
                        }
                    }
                    break;

                case 'BreadcrumbList':
                    $breadcrumb_schema = $this->build_breadcrumb_schema( $post );
                    if ( $breadcrumb_schema ) {
                        $extra_schemas[] = $breadcrumb_schema;
                    }
                    break;
            }
        }

        // Debug output voor build_extra_schemas
        $debug_info['schemas_built'] = array_map( function( $schema ) {
            return isset( $schema['@type'] ) ? $schema['@type'] : 'unknown';
        }, $extra_schemas );
        $this->output_debug( 'build_extra_schemas', $debug_info );

        /**
         * Filter extra schemas voordat ze worden toegevoegd
         *
         * @param array   $extra_schemas Array van extra schema's
         * @param WP_Post $post          Post object
         * @param object  $effectief     Effectieve schema keuze
         */
        return apply_filters( 'tamrank_extra_schemas', $extra_schemas, $post, $effectief );
    }

    /**
     * Bouw FAQPage schema van content
     * Ondersteunt: Divi shortcodes, Divi HTML, Elementor accordions, standaard headings, Vraag/Antwoord patronen
     *
     * @param string  $content Post content
     * @param WP_Post $post    Post object
     * @return array|null FAQPage schema of null
     */
    private function build_faq_schema( $content, $post ) {
        // A visit without a valid stored outcome has nothing to read (only
        // whitespace): no proof is run over it, the result is the same.
        if ( $this->is_bezoekersrender() && '' !== trim( (string) $content ) ) {
            $content = self::publieke_inhoud( $content );
        }
        // A stored page copy is a whole page: its head (meta tags, scripts
        // with template strings) is no content (1.3.14).
        $content = self::zonder_documentkop( $content );
        $faq_items = array();

        // ============================================
        // DIVI SHORTCODE PATRONEN (database opslag)
        // ============================================

        // Patroon 0a: Divi Toggle SHORTCODE met title attribuut
        // Voorbeeld: [et_pb_toggle title="Dit is een vraag?"]Antwoord hier[/et_pb_toggle]
        if ( preg_match_all( '/\[et_pb_toggle[^\]]*title="([^"]+)"[^\]]*\](.*?)\[\/et_pb_toggle\]/is', $content, $matches, PREG_SET_ORDER ) ) {
            foreach ( $matches as $match ) {
                $question = wp_strip_all_tags( trim( $match[1] ) );
                // Strip ALLE shortcodes met regex (inclusief geneste Divi shortcodes)
                $answer   = preg_replace( '/\[[^\]]*\]/', '', $match[2] );
                $answer   = wp_strip_all_tags( trim( $answer ) );
                $answer   = preg_replace( '/\s+/', ' ', $answer );
                $answer   = trim( $answer );

                if ( ! empty( $question ) && ! empty( $answer ) && strlen( $answer ) > 5 ) {
                    $faq_items[] = array(
                        '@type'          => 'Question',
                        'name'           => $question,
                        'acceptedAnswer' => array(
                            '@type' => 'Answer',
                            'text'  => $answer,
                        ),
                    );
                }
            }
        }

        // Patroon 0b: Divi Accordion Item SHORTCODE
        // Voorbeeld: [et_pb_accordion_item title="Vraag?"]Antwoord[/et_pb_accordion_item]
        if ( empty( $faq_items ) ) {
            if ( preg_match_all( '/\[et_pb_accordion_item[^\]]*title="([^"]+)"[^\]]*\](.*?)\[\/et_pb_accordion_item\]/is', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $question = wp_strip_all_tags( trim( $match[1] ) );
                    // Strip ALLE shortcodes met regex (inclusief geneste Divi shortcodes)
                    $answer   = preg_replace( '/\[[^\]]*\]/', '', $match[2] );
                    $answer   = wp_strip_all_tags( trim( $answer ) );
                    $answer   = preg_replace( '/\s+/', ' ', $answer );
                    $answer   = trim( $answer );

                    if ( ! empty( $question ) && ! empty( $answer ) && strlen( $answer ) > 5 ) {
                        $faq_items[] = array(
                            '@type'          => 'Question',
                            'name'           => $question,
                            'acceptedAnswer' => array(
                                '@type' => 'Answer',
                                'text'  => $answer,
                            ),
                        );
                    }
                }
            }
        }

        // ============================================
        // DIVI HTML PATRONEN (gerenderde frontend)
        // ============================================

        // Patroon 1: Divi Toggle/Accordion modules - Meest exacte match
        // Voorbeeld: <h5 class="et_pb_toggle_title">Vraag?</h5><div class="et_pb_toggle_content clearfix">Antwoord</div>
        if ( empty( $faq_items ) ) {
            if ( preg_match_all( '/<h[1-6]\s+class="et_pb_toggle_title"[^>]*>([^<]+)<\/h[1-6]><div\s+class="et_pb_toggle_content[^"]*"[^>]*>(.*?)<\/div>/is', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $question = wp_strip_all_tags( trim( $match[1] ) );
                    $answer   = wp_strip_all_tags( trim( $match[2] ) );

                    if ( ! empty( $question ) && ! empty( $answer ) && strlen( $answer ) > 5 ) {
                        $faq_items[] = array(
                            '@type'          => 'Question',
                            'name'           => $question,
                            'acceptedAnswer' => array(
                                '@type' => 'Answer',
                                'text'  => $answer,
                            ),
                        );
                    }
                }
            }
        }

        // Patroon 1b: Divi Toggle HTML - flexibeler met whitespace en andere attributen
        if ( empty( $faq_items ) ) {
            if ( preg_match_all( '/<h[1-6][^>]*class="[^"]*et_pb_toggle_title[^"]*"[^>]*>(.*?)<\/h[1-6]>\s*<div[^>]*class="[^"]*et_pb_toggle_content[^"]*"[^>]*>(.*?)<\/div>/is', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $question = wp_strip_all_tags( trim( $match[1] ) );
                    $answer   = wp_strip_all_tags( trim( $match[2] ) );

                    if ( ! empty( $question ) && ! empty( $answer ) && strlen( $answer ) > 5 ) {
                        $faq_items[] = array(
                            '@type'          => 'Question',
                            'name'           => $question,
                            'acceptedAnswer' => array(
                                '@type' => 'Answer',
                                'text'  => $answer,
                            ),
                        );
                    }
                }
            }
        }

        // Patroon 1c: Divi Toggle HTML - zoek op class namen los van elkaar (meest flexibel)
        if ( empty( $faq_items ) ) {
            if ( preg_match_all( '/et_pb_toggle_title[^>]*>([^<]+)<\/h[1-6]>.*?et_pb_toggle_content[^>]*>(.*?)<\/div>/is', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $question = wp_strip_all_tags( trim( $match[1] ) );
                    $answer   = wp_strip_all_tags( trim( $match[2] ) );

                    if ( ! empty( $question ) && ! empty( $answer ) && strlen( $answer ) > 5 ) {
                        $faq_items[] = array(
                            '@type'          => 'Question',
                            'name'           => $question,
                            'acceptedAnswer' => array(
                                '@type' => 'Answer',
                                'text'  => $answer,
                            ),
                        );
                    }
                }
            }
        }

        // Patroon 1d: Avada / Fusion Builder. Het FAQ-element en het
        // Accordion/Toggle-element renderen dezelfde markup:
        //   div.fusion-faqs-wrapper (of div.fusion-accordian)
        //     > div.fusion-panel > div.panel-heading > h3.panel-title.toggle > a
        //       > div.fusion-toggle-heading   = de vraag
        //     > div.panel-collapse > div.panel-body.toggle-content = het antwoord
        // Het woord "faq" staat alleen op de wrapper, nooit op het trigger-element,
        // dus patroon 2d (class-gebaseerd) loopt hier straal langs. Zonder dit
        // patroon viel een Avada-pagina terug op de koppen-heuristiek en kreeg de
        // FAQPage de sectiekoppen in plaats van de echte accordion-vragen.
        if ( empty( $faq_items ) ) {
            $faq_items = $this->extract_fusion_faq_items( $content );
        }

        // Patroon 2: Elementor Accordion widgets
        if ( empty( $faq_items ) ) {
            if ( preg_match_all( '/<[^>]*class="[^"]*elementor-tab-title[^"]*"[^>]*>(.*?)<\/[^>]+>\s*<[^>]*class="[^"]*elementor-tab-content[^"]*"[^>]*>(.*?)<\/div>/is', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $question = wp_strip_all_tags( trim( $match[1] ) );
                    $answer   = wp_strip_all_tags( trim( $match[2] ) );

                    if ( ! empty( $question ) && ! empty( $answer ) && strlen( $answer ) > 5 ) {
                        $faq_items[] = array(
                            '@type'          => 'Question',
                            'name'           => $question,
                            'acceptedAnswer' => array(
                                '@type' => 'Answer',
                                'text'  => $answer,
                            ),
                        );
                    }
                }
            }
        }

        // Patroon 2b: HTML5 <details>/<summary> accordions (theme-agnostisch).
        // Dé framework-onafhankelijke FAQ-bouwsteen. De vraag halen we uit de
        // <summary> (specifiek de tekst-run met het vraagteken, zodat nummers of
        // categorie-labels zoals "01" / "GETTING STARTED" ervoor niet meekomen);
        // het antwoord is de rest van het <details>-element.
        if ( empty( $faq_items ) ) {
            if ( preg_match_all( '/<details\b[^>]*>.*?<summary\b[^>]*>(.*?)<\/summary>(.*?)<\/details>/is', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    if ( preg_match( '/([^<>]*\?)/s', $match[1], $vraag_match ) ) {
                        $question = trim( preg_replace( '/\s+/', ' ', $vraag_match[1] ) );
                    } else {
                        $question = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $match[1] ) ) );
                    }

                    $answer = preg_replace( '/\[[^\]]*\]/', '', $match[2] );
                    $answer = wp_strip_all_tags( $answer );
                    $answer = preg_replace( '/\s+/', ' ', $answer );
                    $answer = trim( $answer );

                    if ( ! empty( $question ) && strpos( $question, '?' ) !== false && strlen( $answer ) > 5 ) {
                        $faq_items[] = array(
                            '@type'          => 'Question',
                            'name'           => $question,
                            'acceptedAnswer' => array(
                                '@type' => 'Answer',
                                'text'  => $answer,
                            ),
                        );
                    }
                }
            }
        }

        // Patroon 2c: definitielijst-FAQ (<dt> = vraag, <dd> = antwoord). Vereist
        // een vraagteken zodat een gewone woordenlijst geen FAQ wordt.
        if ( empty( $faq_items ) ) {
            if ( preg_match_all( '/<dt\b[^>]*>(.*?)<\/dt>\s*<dd\b[^>]*>(.*?)<\/dd>/is', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $question = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $match[1] ) ) );

                    $answer = preg_replace( '/\[[^\]]*\]/', '', $match[2] );
                    $answer = wp_strip_all_tags( $answer );
                    $answer = preg_replace( '/\s+/', ' ', $answer );
                    $answer = trim( $answer );

                    if ( ! empty( $question ) && strpos( $question, '?' ) !== false && strlen( $answer ) > 5 ) {
                        $faq_items[] = array(
                            '@type'          => 'Question',
                            'name'           => $question,
                            'acceptedAnswer' => array(
                                '@type' => 'Answer',
                                'text'  => $answer,
                            ),
                        );
                    }
                }
            }
        }

        // Patroon 2d: class-gebaseerde FAQ-accordion (theme-agnostisch, geen
        // <details>). Een trigger-element (button/link/div/heading) met een
        // class die "faq" + een trigger-woord bevat, direct gevolgd door een
        // content-element met "faq" + een content-woord. Dekt hand-gerolde en
        // block-theme accordions zoals `faq-item__trigger` / `faq-item__content`.
        // Cruciaal: doordat de vraag aan een class-gebonden antwoord-element
        // hangt, kan een losse CTA-kop hier nooit binnensluipen.
        if ( empty( $faq_items ) ) {
            if ( preg_match_all( '~<(button|a|div|h[1-6])[^>]*class="[^"]*faq[^"]*(?:trigger|question|header|title|toggle|head)[^"]*"[^>]*>(.*?)</\1>\s*<(div|section|p)[^>]*class="[^"]*faq[^"]*(?:content|answer|body|panel)[^"]*"[^>]*>(.*?)</\3>~is', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    // Vraag: pak de tekst-run met het vraagteken (zodat icon-/label-
                    // markup in de trigger niet meekomt); anders alle tags strippen.
                    if ( preg_match( '/([^<>]*\?)/s', $match[2], $vraag_match ) ) {
                        $question = trim( preg_replace( '/\s+/', ' ', $vraag_match[1] ) );
                    } else {
                        $question = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $match[2] ) ) );
                    }

                    $answer = preg_replace( '/\[[^\]]*\]/', '', $match[4] );
                    $answer = wp_strip_all_tags( $answer );
                    $answer = preg_replace( '/\s+/', ' ', $answer );
                    $answer = trim( $answer );

                    // Zelfde vraagteken-eis als patronen 2b/2c: zonder '?' kan
                    // een sectiekop met faq-classes ("Frequently Asked Questions")
                    // als nep-vraag in het schema belanden.
                    if ( ! empty( $question ) && strpos( $question, '?' ) !== false && strlen( $answer ) > 5 ) {
                        $faq_items[] = array(
                            '@type'          => 'Question',
                            'name'           => $question,
                            'acceptedAnswer' => array(
                                '@type' => 'Answer',
                                'text'  => $answer,
                            ),
                        );
                    }
                }
            }
        }

        // Patroon 3: H2/H3/H4 headings die eindigen met ? — laatste redmiddel.
        // Dit heuristiek heeft geen structureel FAQ-signaal (geen accordion, geen
        // Q/A-koppeling), dus twee harde guards tegen valse positieven zoals een
        // CTA-kop ("Ready to take control of your SEO?"):
        //   (a) CTA-context: sla koppen over die vlak achter een CTA/knop-wrapper
        //       staan (class bevat "cta") — dat is een call-to-action, geen vraag.
        //   (c) Antwoord-kwaliteit: het antwoordblok moet minstens een alinea met
        //       acht of meer woorden bevatten die niet uit links of knoppen bestaat.
        //   (b) Een losse '?'-kop is nooit een FAQ. Vereis 2+ vraag/antwoord-paren,
        //       net als de scorer (bereken_score_faq geeft 0 punten voor 1 vraagkop).
        //       Tellen doen we op UNIEKE vragen: build_extra_schemas() voert deze
        //       methode de gerenderde én de ruwe content na elkaar, dus dezelfde
        //       kop matcht standaard twee keer. Op de ruwe telling haalt één
        //       CTA-kop daardoor alsnog de drempel — precies hoe "Still deciding
        //       whether to switch?" op tamrank.com FAQPage-schema werd.
        if ( empty( $faq_items ) ) {
            if ( preg_match_all( '/<h[2-4][^>]*>([^<]*\?)<\/h[2-4]>/i', $content, $matches, PREG_SET_ORDER ) ) {
                $heading_items = array();
                foreach ( $matches as $match ) {
                    // Zoek het antwoord (content tot de volgende heading)
                    $pos = strpos( $content, $match[0] );
                    if ( $pos === false ) {
                        continue;
                    }

                    // (a) CTA-context guard: een kop direct na een CTA/knop-wrapper
                    // (class ~ "cta") is een call-to-action, geen FAQ-vraag. Het
                    // venster eindigt exact op de kop-positie (lengte = $pos - $start)
                    // zodat het nooit vooruit leest naar een CTA verderop.
                    $lead_start = max( 0, $pos - 250 );
                    $lead_in    = substr( $content, $lead_start, $pos - $lead_start );
                    if ( preg_match( '/class="[^"]*\bcta\b[^"]*"/i', $lead_in ) ) {
                        continue;
                    }

                    $question       = wp_strip_all_tags( $match[1] );
                    $after_question = substr( $content, $pos + strlen( $match[0] ) );

                    // Haal content tot de volgende heading
                    if ( preg_match( '/^(.*?)(?=<h[1-6]|$)/is', $after_question, $answer_match ) ) {
                        // (c) Antwoord-kwaliteit. Een kop telt alleen als vraag als er
                        // een echte alinea onder staat: minstens een <p> die na het
                        // weghalen van links en knoppen acht woorden overhoudt. Een
                        // CTA-blok ("Snel meer zekerheid?" met een rijtje knoppen
                        // eronder) heeft die niet en valt hier af, ook als de wrapper
                        // geen class met "cta" draagt zoals guard (a) verwacht.
                        if ( ! $this->faq_answer_has_paragraph( $answer_match[1] ) ) {
                            continue;
                        }

                        // Strip ALLE shortcodes met regex (inclusief Divi shortcodes)
                        $answer = preg_replace( '/\[[^\]]*\]/', '', $answer_match[1] );
                        // Strip HTML tags
                        $answer = wp_strip_all_tags( $answer );
                        // Normaliseer whitespace (verwijder tabs, newlines, meervoudige spaties)
                        $answer = preg_replace( '/\s+/', ' ', $answer );
                        $answer = trim( $answer );

                        if ( ! empty( $answer ) && strlen( $answer ) > 10 ) {
                            $heading_items[] = array(
                                '@type'          => 'Question',
                                'name'           => $question,
                                'acceptedAnswer' => array(
                                    '@type' => 'Answer',
                                    'text'  => $answer,
                                ),
                            );
                        }
                    }
                }

                // (b) Alleen aannemen als er minstens 2 UNIEKE vraag/antwoord-paren zijn.
                $heading_items = $this->dedupe_faq_items( $heading_items );
                if ( count( $heading_items ) >= 2 ) {
                    $faq_items = $heading_items;
                }
            }
        }

        // Patroon 4: Zoek naar "Vraag:" / "Antwoord:" patronen
        if ( empty( $faq_items ) ) {
            if ( preg_match_all( '/(?:vraag|question)[:\s]+([^<\n]+).*?(?:antwoord|answer)[:\s]+([^<\n]+)/is', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $question = wp_strip_all_tags( trim( $match[1] ) );
                    $answer   = wp_strip_all_tags( trim( $match[2] ) );

                    if ( ! empty( $question ) && ! empty( $answer ) ) {
                        $faq_items[] = array(
                            '@type'          => 'Question',
                            'name'           => $question,
                            'acceptedAnswer' => array(
                                '@type' => 'Answer',
                                'text'  => $answer,
                            ),
                        );
                    }
                }
            }
        }

        // Eén vraag hoort één keer in mainEntity te staan. Google beschouwt een
        // herhaalde Question als ongeldige FAQPage-markup, en herhalen gebeurt
        // hier vanzelf: build_extra_schemas() plakt de gerenderde content en de
        // ruwe post_content achter elkaar, dus content die in post_content staat
        // (het gewone geval) matcht elk patroon twee keer. Dit is de vangnet-stap
        // die daar niet van afhangt: ook een thema dat zijn FAQ twee keer in de
        // HTML zet, levert hierna één set vragen op.
        $faq_items = $this->dedupe_faq_items( $faq_items );

        if ( empty( $faq_items ) ) {
            return null;
        }

        return array(
            '@type'      => 'FAQPage',
            '@id'        => get_permalink( $post->ID ) . '#faq',
            'mainEntity' => $faq_items,
        );
    }

    /**
     * Haal de vraag/antwoord-paren uit Avada's FAQ- en Accordion-element
     *
     * De vraag staat in `div.fusion-toggle-heading`, het antwoord in de
     * eerstvolgende `div...toggle-content`. Dat antwoordblok bevat geneste divs
     * (kolommen, knoppen), dus we tellen de div-diepte uit in plaats van te
     * stoppen bij de eerste `</div>`.
     *
     * @since 1.3.9
     * @param string $content Gerenderde bron.
     * @return array Question-items, in documentvolgorde.
     */
    private function extract_fusion_faq_items( $content ) {
        $items = array();

        if ( stripos( $content, 'fusion-toggle-heading' ) === false ) {
            return $items;
        }

        $found = preg_match_all(
            '~<div\b[^>]*class="[^"]*fusion-toggle-heading[^"]*"[^>]*>(.*?)</div>~is',
            $content,
            $koppen,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE
        );
        if ( ! $found ) {
            return $items;
        }

        $aantal = count( $koppen );
        foreach ( $koppen as $index => $kop ) {
            $question = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $kop[1][0] ) ) );
            if ( $question === '' ) {
                continue;
            }

            // Het antwoord hoort bij deze kop, dus het moet vóór de volgende kop
            // beginnen. Zonder die grens zou de laatste kop het antwoord van een
            // los accordion verderop op de pagina kunnen inpikken.
            $na_kop  = $kop[0][1] + strlen( $kop[0][0] );
            $grens   = ( $index + 1 < $aantal ) ? $koppen[ $index + 1 ][0][1] : strlen( $content );
            $treffer = preg_match(
                '~<div\b[^>]*class="[^"]*\btoggle-content\b[^"]*"[^>]*>~i',
                $content,
                $body,
                PREG_OFFSET_CAPTURE,
                $na_kop
            );
            if ( ! $treffer || $body[0][1] >= $grens ) {
                continue;
            }

            $answer = $this->inner_html_of_div( $content, $body[0][1] );
            $answer = preg_replace( '/\[[^\]]*\]/', '', $answer );
            // Een antwoord met meerdere blokken mag niet aaneengeplakt raken:
            // zonder deze spatie wordt "...aangezegd.</p><p>Zo staat..." tot
            // "aangezegd.Zo staat".
            $answer = preg_replace( '~<br\s*/?>|</(?:p|div|li|h[1-6]|blockquote)>~i', ' ', $answer );
            $answer = wp_strip_all_tags( $answer );
            $answer = trim( preg_replace( '/\s+/', ' ', $answer ) );

            if ( strlen( $answer ) > 5 ) {
                $items[] = array(
                    '@type'          => 'Question',
                    'name'           => $question,
                    'acceptedAnswer' => array(
                        '@type' => 'Answer',
                        'text'  => $answer,
                    ),
                );
            }
        }

        return $items;
    }

    /**
     * Geef de inhoud van het <div> dat op $offset begint, met geneste divs mee
     *
     * Een niet-gulzige `(.*?)</div>` stopt bij de eerste sluittag en kapt daarmee
     * elk antwoord af dat kolommen of knoppen bevat. Deze scanner telt de diepte
     * uit en levert het hele blok.
     *
     * @since 1.3.9
     * @param string $html   HTML-bron.
     * @param int    $offset Positie van de `<` van de opening-tag.
     * @return string Inhoud van het element, of een lege string bij ongebalanceerde HTML.
     */
    private function inner_html_of_div( $html, $offset ) {
        $open_end = strpos( $html, '>', $offset );
        if ( $open_end === false ) {
            return '';
        }

        $start = $open_end + 1;
        $diepte = 1;
        $pos    = $start;
        $lengte = strlen( $html );

        while ( $pos < $lengte && $diepte > 0 ) {
            if ( ! preg_match( '~<div\b|</div\s*>~i', $html, $token, PREG_OFFSET_CAPTURE, $pos ) ) {
                return '';
            }

            $is_open = ( strtolower( substr( $token[0][0], 0, 2 ) ) === '<d' );
            if ( $is_open ) {
                $diepte++;
                $pos = $token[0][1] + strlen( $token[0][0] );
                continue;
            }

            $diepte--;
            if ( $diepte === 0 ) {
                return substr( $html, $start, $token[0][1] - $start );
            }
            $pos = $token[0][1] + strlen( $token[0][0] );
        }

        return '';
    }

    /**
     * Heeft dit antwoordblok een echte alinea, of is het een knoppenblok?
     *
     * De koppen-terugval heeft geen structureel FAQ-signaal, dus hij pikt een
     * CTA-kop met een rijtje knoppen eronder net zo makkelijk op als een echte
     * vraag. Een antwoord telt daarom alleen als er minstens één <p> in staat die
     * na het weghalen van links en knoppen nog acht woorden overhoudt.
     *
     * @since 1.3.9
     * @param string $html Antwoord-HTML zoals die in de bron staat.
     * @return bool
     */
    private function faq_answer_has_paragraph( $html ) {
        if ( ! preg_match_all( '~<p\b[^>]*>(.*?)</p>~is', (string) $html, $alineas ) ) {
            return false;
        }

        foreach ( $alineas[1] as $alinea ) {
            $zonder_knoppen = preg_replace( '~<(a|button)\b[^>]*>.*?</\1>~is', '', $alinea );
            $tekst          = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $zonder_knoppen ) ) );
            if ( $tekst !== '' && str_word_count( $tekst ) >= 8 ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kijk eenmalig naar de HELE pagina en leg vast of iemand anders al een FAQPage levert.
     *
     * Draait uitsluitend uit WP-Cron, nooit uit het verzoek van een bezoeker. Dat
     * is de kern van de zaak: Avada print zijn FAQPage in `wp_footer` en Yoast en
     * Rank Math in de `<head>`, allebei buiten `the_content`, dus de bron die de
     * renderer op de front-end ziet kan de vraag niet beantwoorden. Gemeten op 30
     * echte Avada-artikelen: 0 van de 30 zichtbaar in de content, 30 van de 30 in
     * de volledige pagina.
     *
     * Mislukt de fetch, dan blijft het antwoord onbekend in plaats van "nee": een
     * kapotte loopback mag ons niet stilletjes een dubbele FAQPage laten sturen.
     *
     * @since 1.3.8.2
     * @param int $post_id Post ID.
     */
    public function scan_external_faqpage( $post_id ) {
        $post_id = (int) $post_id;
        $post    = get_post( $post_id );

        if ( ! $post || 'publish' !== $post->post_status ) {
            return;
        }

        $url = get_permalink( $post_id );
        if ( empty( $url ) ) {
            return;
        }

        // tamrank_skip_schema=1 keeps our own graph out of the response, so our
        // own FAQPage can never be mistaken for somebody else's.
        $url = add_query_arg( 'tamrank_skip_schema', '1', $url );

        $response = tam_rank_self_fetch( $url, array(
            'timeout' => 10,
        ) );

        if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            // Leave the answer unknown rather than guess "no". The background
            // sweep looks again before the next check, once the hourly cap has passed.
            return;
        }

        $html = wp_remote_retrieve_body( $response );
        if ( '' === $html ) {
            return;
        }

        tamrank_store_external_faqpage( $post_id, $this->content_has_external_faq_schema( $html ) );
    }

    /**
     * Draagt de ruwe post_content een FAQ-blok van Yoast of Rank Math?
     *
     * Allebei renderen hun FAQPage in de <head>, buiten `the_content` en buiten de
     * gerenderde content die build_extra_schemas ophaalt. De blok-marker in
     * post_content is daarmee het enige signaal dat er meteen is. Dezelfde twee
     * markers waar de detector op r597 op let, zodat detector en renderer over
     * hetzelfde blok praten.
     *
     * @since 1.3.9
     * @param string $post_content Ruwe post_content.
     * @return bool
     */
    private function content_has_foreign_faq_block( $post_content ) {
        $post_content = (string) $post_content;
        if ( '' === $post_content ) {
            return false;
        }

        return 1 === preg_match( '~<!--\s*wp:(yoast-seo|rank-math)/faq~i', $post_content );
    }

    /**
     * Draagt deze bron al een FAQPage-JSON-LD van het theme of een andere plugin?
     *
     * Avada's FAQ-element, Yoast's FAQ-blok, Rank Math en Elementor Pro schrijven
     * hun eigen FAQPage. Een tweede, afwijkende FAQPage van ons ernaast is voor
     * Google tegenstrijdige markup, dus dan zwijgen we. Onze eigen output kan hier
     * niet in zitten: de opgeslagen bron wordt met `tamrank_skip_schema=1` gehaald
     * en `the_content` draagt nooit schema.
     *
     * Dekt alleen wat IN de bron staat. Voor schema dat buiten `the_content` wordt
     * geprint is scan_external_faqpage() de tweede bron van hetzelfde antwoord.
     *
     * @since 1.3.9
     * @param string $content Bron waaruit de extra-schema's gebouwd worden.
     * @return bool
     */
    private function content_has_external_faq_schema( $content ) {
        $content = (string) $content;
        if ( stripos( $content, 'application/ld+json' ) === false || stripos( $content, 'faqpage' ) === false ) {
            return false;
        }

        if ( ! preg_match_all( '~<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $content, $blokken ) ) {
            return false;
        }

        foreach ( $blokken[1] as $blok ) {
            if ( stripos( $blok, 'faqpage' ) === false ) {
                continue;
            }
            $data = json_decode( trim( $blok ), true );
            if ( is_array( $data ) && $this->json_ld_has_type( $data, 'FAQPage' ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Zoek een @type ergens in een gedecodeerde JSON-LD-structuur
     *
     * @since 1.3.9
     * @param mixed  $node   Gedecodeerde JSON-LD (of een deel ervan).
     * @param string $type   Gezocht type.
     * @param int    $diepte Recursiediepte-teller.
     * @return bool
     */
    private function json_ld_has_type( $node, $type, $diepte = 0 ) {
        if ( ! is_array( $node ) || $diepte > 12 ) {
            return false;
        }

        if ( isset( $node['@type'] ) ) {
            foreach ( (array) $node['@type'] as $gevonden ) {
                if ( is_string( $gevonden ) && strcasecmp( $gevonden, $type ) === 0 ) {
                    return true;
                }
            }
        }

        foreach ( $node as $waarde ) {
            if ( is_array( $waarde ) && $this->json_ld_has_type( $waarde, $type, $diepte + 1 ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Waarom is de FAQPage in de laatste build overgeslagen?
     *
     * Lege string = niet overgeslagen. De Schema-tab gebruikt dit om uit te leggen
     * waarom de FAQ-chip ontbreekt.
     *
     * @since 1.3.9
     * @return string
     */
    public function get_faq_skip_reason() {
        return $this->faq_skip_reason;
    }

    /**
     * Per @type de reden waarom de laatste build erover zweeg.
     *
     * Lege array = niets overgeslagen. Het schemapaneel leest dit om uit te
     * leggen waarom een chip ontbreekt en om de overname-knop te tonen.
     *
     * @since 1.3.10
     * @return array type => redencode
     */
    public function get_type_skip_reasons() {
        return $this->type_skip_reasons;
    }

    /**
     * Zet iemand anders dit @type al op deze pagina?
     *
     * De typebrede poort. Geeft de redencode terug waarom TamRank zwijgt, of een
     * lege string als het veld vrij is. Drie trappen, van goedkoop naar duur:
     *
     *   0. De site heeft dit type expliciet overgenomen. Dan schrijven wij hem,
     *      wat er verder ook staat - dat is precies wat de knop betekent.
     *   1. WooCommerce actief plus een productsingle. Dat is een Product-node,
     *      dat is per definitie zo, en het kost geen enkel verzoek om te weten.
     *      De grootste zaak van allemaal is daarmee gratis.
     *   2. Het antwoord van de achtergrondscan over de hele pagina. Die slaapt
     *      volledig op een site zonder andere JSON-LD-bron, dus de site die
     *      alleen TamRank draait betaalt hier niets en verandert niet.
     *
     * Onbekend is nooit "ja": zolang de scan zijn antwoord niet heeft, bouwen we
     * wat we altijd bouwden. Anders zou één kapotte loopback een site stilletjes
     * haar schema kosten.
     *
     * @since 1.3.10
     * @param WP_Post $post            Post object.
     * @param string  $type            Schema type dat we willen zetten.
     * @param bool    $negeer_overname Sla trap 0 over (voor het paneel, dat wil
     *                                 weten WAAROM de knop aan staat).
     * @return string Redencode, of '' als het veld vrij is.
     */
    private function type_claimed_by_other( $post, $type, $negeer_overname = false ) {
        $type = (string) $type;

        if ( '' === $type || ! $post instanceof WP_Post ) {
            return '';
        }

        if ( ! $negeer_overname && tamrank_schema_type_is_taken_over( $type ) ) {
            return '';
        }

        if ( 'Product' === $type && tamrank_woocommerce_owns_product_schema( $post ) ) {
            return 'woocommerce_product_schema';
        }

        if ( ! tamrank_site_has_rival_schema_source() ) {
            return '';
        }

        $gevonden = tamrank_get_external_schema_types( $post->ID );

        if ( null === $gevonden ) {
            // Never queued by a visitor (1.3.11): saving and the background check do it.
            if ( ! $this->is_bezoekersrender() ) {
                tamrank_queue_external_schema_scan( $post->ID );
            }
            return '';
        }

        foreach ( $gevonden as $vreemd ) {
            if ( 0 === strcasecmp( $vreemd, $type ) ) {
                return 'existing_node_on_page';
            }
        }

        return '';
    }

    /**
     * Poortwachter met boekhouding: mag dit type gebouwd worden?
     *
     * Legt de reden vast zodat het paneel hem kan tonen, en geeft true terug als
     * er gezwegen moet worden.
     *
     * @since 1.3.10
     * @param WP_Post $post Post object.
     * @param string  $type Schema type.
     * @return bool True = zwijgen.
     */
    private function skip_type_for_post( $post, $type ) {
        $reden = $this->type_claimed_by_other( $post, $type );

        if ( '' === $reden ) {
            return false;
        }

        $this->type_skip_reasons[ $type ] = $reden;

        return true;
    }

    /**
     * Laat een gebouwde paginanode door de poort.
     *
     * Voor de takken die hun @type pas kennen als de node er al is (een sjabloon
     * dat als terugval optreedt). Zelfde regel, ander moment.
     *
     * @since 1.3.10
     * @param WP_Post    $post Post object.
     * @param array|null $node Gebouwde node.
     * @return array|null De node, of null als iemand anders dit type al zet.
     */
    /**
     * Wie zou dit @type zetten als de site hem niet had overgenomen?
     *
     * Alleen voor het schemapaneel: dat toont bij een overgenomen type wie er
     * normaal aan de beurt was, zodat teruggeven een geinformeerde klik is.
     *
     * @since 1.3.10
     * @param WP_Post $post Post object.
     * @param string  $type Schema type.
     * @return string Redencode, of '' als niemand anders dit type zet.
     */
    public function claim_reason_ignoring_takeover( $post, $type ) {
        return $this->type_claimed_by_other( $post, $type, true );
    }

    private function gate_page_node( $post, $node ) {
        if ( empty( $node ) || ! is_array( $node ) || ! isset( $node['@type'] ) || ! is_string( $node['@type'] ) ) {
            return $node;
        }

        return $this->skip_type_for_post( $post, $node['@type'] ) ? null : $node;
    }

    /**
     * Kijk eenmalig naar de HELE pagina en leg vast welke @types er al van anderen staan.
     *
     * Zusje van scan_external_faqpage(), zelfde contract: uitsluitend uit WP-Cron,
     * nooit uit het verzoek van een bezoeker, en bij een mislukte fetch blijft het
     * antwoord onbekend in plaats van "geen". Wie WooCommerce, Yoast, Rank Math of
     * AIOSEO draait print zijn graph in wp_head of wp_footer, buiten `the_content`;
     * alleen de volledige pagina beantwoordt de vraag dus.
     *
     * @since 1.3.10
     * @param int $post_id Post ID.
     */
    public function scan_external_schema_types( $post_id ) {
        $post_id = (int) $post_id;
        $post    = get_post( $post_id );

        if ( ! $post || 'publish' !== $post->post_status ) {
            return;
        }

        $url = get_permalink( $post_id );
        if ( empty( $url ) ) {
            return;
        }

        // tamrank_skip_schema=1 houdt onze eigen graph uit het antwoord, zodat we
        // onze eigen nodes nooit voor die van een ander aanzien.
        $url = add_query_arg( 'tamrank_skip_schema', '1', $url );

        $response = tam_rank_self_fetch( $url, array(
            'timeout' => 10,
        ) );

        if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            return;
        }

        $html = wp_remote_retrieve_body( $response );
        if ( '' === $html ) {
            return;
        }

        tamrank_store_external_schema_types( $post_id, $this->collect_json_ld_types( $html ) );
    }

    /**
     * Verzamel elk @type uit alle JSON-LD-blokken in een stuk HTML.
     *
     * Zelfde parser als content_has_external_faq_schema(), maar dan verzamelend
     * in plaats van zoekend naar één type.
     *
     * @since 1.3.10
     * @param string $html Bron.
     * @return array Unieke @type-strings.
     */
    public function collect_json_ld_types( $html ) {
        $html  = (string) $html;
        $types = array();

        if ( stripos( $html, 'application/ld+json' ) === false ) {
            return $types;
        }

        if ( ! preg_match_all( '~<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $blokken ) ) {
            return $types;
        }

        foreach ( $blokken[1] as $blok ) {
            $data = json_decode( trim( $blok ), true );
            if ( is_array( $data ) ) {
                $this->gather_json_ld_types( $data, $types );
            }
        }

        return array_values( array_unique( $types ) );
    }

    /**
     * Loop een gedecodeerde JSON-LD-structuur af en verzamel elk @type.
     *
     * @since 1.3.10
     * @param mixed $node   Gedecodeerde JSON-LD (of een deel ervan).
     * @param array $types  Verzamelde types (by reference).
     * @param int   $diepte Recursiediepte-teller.
     */
    private function gather_json_ld_types( $node, &$types, $diepte = 0 ) {
        if ( ! is_array( $node ) || $diepte > 12 ) {
            return;
        }

        if ( isset( $node['@type'] ) ) {
            foreach ( (array) $node['@type'] as $gevonden ) {
                if ( is_string( $gevonden ) && '' !== $gevonden ) {
                    $types[] = $gevonden;
                }
            }
        }

        foreach ( $node as $waarde ) {
            if ( is_array( $waarde ) ) {
                $this->gather_json_ld_types( $waarde, $types, $diepte + 1 );
            }
        }
    }

    /**
     * Draagt deze post al een FAQPage van het theme of een andere plugin?
     *
     * Publiek zodat de Schema-tab kan uitleggen waarom de FAQ-chip ontbreekt.
     * Gebruikt dezelfde bron als de renderer, dus geen extra HTTP-aanroep.
     *
     * @since 1.3.9
     * @param WP_Post $post Post object.
     * @return bool
     */
    public function page_has_external_faq_schema( $post ) {
        if ( ! $post instanceof WP_Post ) {
            return false;
        }

        if ( isset( self::$external_faq_cache[ $post->ID ] ) ) {
            return self::$external_faq_cache[ $post->ID ];
        }

        $bron   = $this->get_rendered_content( $post ) . "\n\n" . ( $this->is_bezoekersrender() ? '' : $post->post_content );
        $result = $this->content_has_external_faq_schema( $bron );

        self::$external_faq_cache[ $post->ID ] = $result;

        return $result;
    }

    /**
     * Houd per vraag alleen het eerste Question-item over.
     *
     * @param array $items Question-items zoals build_faq_schema ze verzamelt.
     * @return array Items zonder herhaalde vragen, oorspronkelijke volgorde.
     */
    private function dedupe_faq_items( $items ) {
        if ( count( $items ) < 2 ) {
            return $items;
        }

        $unique = array();
        $seen   = array();

        foreach ( $items as $item ) {
            $name = isset( $item['name'] ) ? (string) $item['name'] : '';
            $key  = $this->faq_question_key( $name );

            // Levert normaliseren niets op, vergelijk dan op de ruwe tekst. Nooit
            // op een lege sleutel ontdubbelen: dan zou één rare vraag alle andere
            // met dezelfde uitkomst wegvagen.
            if ( '' === $key ) {
                $key = $name;
            }

            if ( isset( $seen[ $key ] ) ) {
                continue;
            }

            $seen[ $key ] = true;
            $unique[]     = $item;
        }

        return $unique;
    }

    /**
     * Vergelijkingssleutel voor een vraag.
     *
     * Twee kopieën van dezelfde vraag zijn zelden teken voor teken gelijk: de
     * gerenderde helft en de ruwe post_content-helft schrijven aanhalingstekens
     * verschillend (`&#8220;` tegenover `"`). Vandaar entiteiten decoderen,
     * typografische aanhalings- en koppeltekens platslaan, witruimte normaliseren
     * en kleine letters. Alleen bedoeld om te vergelijken — wat er in het schema
     * belandt blijft de oorspronkelijke tekst.
     *
     * @param string $question Vraagtekst.
     * @return string Genormaliseerde sleutel.
     */
    private function faq_question_key( $question ) {
        $key = wp_strip_all_tags( (string) $question );
        $key = html_entity_decode( $key, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

        $key = str_replace(
            array( '“', '”', '„', '‟', '«', '»', '‘', '’', '‚', '‛', '–', '—' ),
            array( '"', '"', '"', '"', '"', '"', "'", "'", "'", "'", '-', '-' ),
            $key
        );

        // Een vraag met kapotte UTF-8 laat de /u-variant op null vallen. Terugvallen
        // op de byte-variant in plaats van op een lege sleutel, want een lege sleutel
        // zou het item helemaal uit het schema gooien.
        $collapsed = preg_replace( '/\s+/u', ' ', $key );
        if ( null === $collapsed ) {
            $collapsed = preg_replace( '/\s+/', ' ', $key );
        }

        $key = trim( (string) $collapsed );

        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $key, 'UTF-8' ) : strtolower( $key );
    }

    /**
     * Bouw HowTo schema van content
     *
     * @param string  $content Post content
     * @param WP_Post $post    Post object
     * @return array|null HowTo schema of null
     */
    private function build_howto_schema( $content, $post ) {
        // A visit without a valid stored outcome has nothing to read (only
        // whitespace): no proof is run over it, the result is the same.
        if ( $this->is_bezoekersrender() && '' !== trim( (string) $content ) ) {
            $content = self::publieke_inhoud( $content );
        }
        $steps = array();
        $debug_info = array(
            'content_length' => strlen( $content ),
            'content_preview' => substr( $content, 0, 500 ),
            'methode_gevonden' => null,
            'stappen_gevonden' => 0,
        );

        // Nederlandse en Engelse nummer woorden mapping
        $nummer_woorden = array(
            'een'     => 1,
            'één'     => 1,
            'one'     => 1,
            'first'   => 1,
            'eerste'  => 1,
            'twee'    => 2,
            'two'     => 2,
            'second'  => 2,
            'tweede'  => 2,
            'drie'    => 3,
            'three'   => 3,
            'third'   => 3,
            'derde'   => 3,
            'vier'    => 4,
            'four'    => 4,
            'fourth'  => 4,
            'vierde'  => 4,
            'vijf'    => 5,
            'five'    => 5,
            'fifth'   => 5,
            'vijfde'  => 5,
            'zes'     => 6,
            'six'     => 6,
            'sixth'   => 6,
            'zesde'   => 6,
            'zeven'   => 7,
            'seven'   => 7,
            'seventh' => 7,
            'zevende' => 7,
            'acht'    => 8,
            'eight'   => 8,
            'eighth'  => 8,
            'achtste' => 8,
            'negen'   => 9,
            'nine'    => 9,
            'ninth'   => 9,
            'negende' => 9,
            'tien'    => 10,
            'ten'     => 10,
            'tenth'   => 10,
            'tiende'  => 10,
        );

        // Decode HTML entities zodat "één" correct wordt herkend
        $content = html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

        $woorden_pattern = implode( '|', array_keys( $nummer_woorden ) );

        // METHODE 1: Zoek in de GEHELE content naar stap-patronen (meest betrouwbaar)
        // Dit werkt ongeacht of het Divi, Elementor, of standaard content is
        $plain_content = wp_strip_all_tags( $content );
        $plain_content = html_entity_decode( $plain_content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $plain_content = preg_replace( '/\s+/', ' ', $plain_content );

        $debug_info['plain_content_preview'] = substr( $plain_content, 0, 1000 );

        // Zoek naar "Stap één:", "Stap twee:" etc. met nummer woorden
        // Flexibel patroon: matcht "Stap/Step + nummer" overal, ongeacht wat ervoor staat
        if ( preg_match_all( '/(?:stap|step)\s+(' . $woorden_pattern . ')[\s:]+([^.!?]+)/iu', $plain_content, $matches, PREG_SET_ORDER ) ) {
            $debug_info['methode_gevonden'] = 'METHODE 1a - woorden in plain text';
            $debug_info['regex_matches'] = $matches;
            $gevonden_posities = array(); // Track welke posities al gevonden zijn
            foreach ( $matches as $match ) {
                $nummer_woord = mb_strtolower( trim( $match[1] ) );
                $position = isset( $nummer_woorden[ $nummer_woord ] ) ? $nummer_woorden[ $nummer_woord ] : 0;
                $step_text = trim( $match[2] );
                // Verwijder trailing punt als die er is
                $step_text = rtrim( $step_text, '.' );

                // Skip duplicaat posities (content kan dubbel voorkomen)
                if ( in_array( $position, $gevonden_posities, true ) ) {
                    continue;
                }

                if ( $position > 0 && ! empty( $step_text ) && strlen( $step_text ) > 3 ) {
                    $gevonden_posities[] = $position;
                    $steps[] = array(
                        '@type'    => 'HowToStep',
                        'position' => $position,
                        'text'     => $step_text,
                    );
                }
            }
        }

        // Zoek naar "Stap 1:", "Stap 2:" etc. met cijfers
        if ( empty( $steps ) && preg_match_all( '/(?:stap|step)\s*(\d+)[\s:]+([^.!?]+)/iu', $plain_content, $matches, PREG_SET_ORDER ) ) {
            $debug_info['methode_gevonden'] = 'METHODE 1b - cijfers in plain text';
            $debug_info['regex_matches'] = $matches;
            foreach ( $matches as $match ) {
                $position = intval( $match[1] );
                $step_text = trim( $match[2] );
                $step_text = rtrim( $step_text, '.' );

                if ( $position > 0 && ! empty( $step_text ) && strlen( $step_text ) > 3 ) {
                    $steps[] = array(
                        '@type'    => 'HowToStep',
                        'position' => $position,
                        'text'     => $step_text,
                    );
                }
            }
        }

        // METHODE 2: Divi SHORTCODE patronen als fallback
        if ( empty( $steps ) && preg_match_all( '/\[et_pb_text[^\]]*\](.*?)\[\/et_pb_text\]/is', $content, $shortcode_matches ) ) {
            foreach ( $shortcode_matches[1] as $text_content ) {
                $text_content = html_entity_decode( $text_content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                $clean_text = wp_strip_all_tags( $text_content );

                // Zoek "Stap één:", "Stap twee:" etc. met nummer woorden
                if ( preg_match( '/(?:stap|step)\s+(' . $woorden_pattern . ')[:\.\s]+(.+)/iu', $clean_text, $match ) ) {
                    $nummer_woord = mb_strtolower( trim( $match[1] ) );
                    $position = isset( $nummer_woorden[ $nummer_woord ] ) ? $nummer_woorden[ $nummer_woord ] : 0;
                    $step_text = trim( $match[2] );

                    if ( $position > 0 && ! empty( $step_text ) && strlen( $step_text ) > 3 ) {
                        $steps[] = array(
                            '@type'    => 'HowToStep',
                            'position' => $position,
                            'text'     => $step_text,
                        );
                    }
                }
                // Zoek "Stap 1:", "Stap 2:" etc. met cijfers
                elseif ( preg_match( '/(?:stap|step)\s*(\d+)[:\.\s]+(.+)/iu', $clean_text, $match ) ) {
                    $position = intval( $match[1] );
                    $step_text = trim( $match[2] );

                    if ( $position > 0 && ! empty( $step_text ) && strlen( $step_text ) > 3 ) {
                        $steps[] = array(
                            '@type'    => 'HowToStep',
                            'position' => $position,
                            'text'     => $step_text,
                        );
                    }
                }
            }
        }

        // METHODE 3: Divi gerenderde HTML - et_pb_text_inner divs
        if ( empty( $steps ) && preg_match_all( '/<div[^>]*class="[^"]*et_pb_text_inner[^"]*"[^>]*>(.*?)<\/div>/is', $content, $divi_matches ) ) {

            foreach ( $divi_matches[1] as $text_content ) {
                $text_content = html_entity_decode( $text_content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                $clean_text = wp_strip_all_tags( $text_content );

                // Zoek "Stap één:", "Stap twee:" etc. met nummer woorden
                if ( preg_match( '/(?:stap|step)\s+(' . $woorden_pattern . ')[:\.\s]+(.+)/iu', $clean_text, $match ) ) {
                    $nummer_woord = mb_strtolower( trim( $match[1] ) );
                    $position = isset( $nummer_woorden[ $nummer_woord ] ) ? $nummer_woorden[ $nummer_woord ] : 0;
                    $step_text = trim( $match[2] );

                    if ( $position > 0 && ! empty( $step_text ) && strlen( $step_text ) > 3 ) {
                        $steps[] = array(
                            '@type'    => 'HowToStep',
                            'position' => $position,
                            'text'     => $step_text,
                        );
                    }
                }
                // Zoek "Stap 1:", "Stap 2:" etc. met cijfers
                elseif ( preg_match( '/(?:stap|step)\s*(\d+)[:\.\s]+(.+)/iu', $clean_text, $match ) ) {
                    $position = intval( $match[1] );
                    $step_text = trim( $match[2] );

                    if ( $position > 0 && ! empty( $step_text ) && strlen( $step_text ) > 3 ) {
                        $steps[] = array(
                            '@type'    => 'HowToStep',
                            'position' => $position,
                            'text'     => $step_text,
                        );
                    }
                }
            }
        }

        // Zoek naar genummerde stappen in ordered lists
        if ( empty( $steps ) && preg_match_all( '/<ol[^>]*>(.*?)<\/ol>/is', $content, $ol_matches ) ) {
            foreach ( $ol_matches[1] as $ol_content ) {
                if ( preg_match_all( '/<li[^>]*>(.*?)<\/li>/is', $ol_content, $li_matches ) ) {
                    foreach ( $li_matches[1] as $index => $li_content ) {
                        $step_text = wp_strip_all_tags( $li_content );
                        $step_text = trim( $step_text );

                        if ( ! empty( $step_text ) ) {
                            $steps[] = array(
                                '@type'    => 'HowToStep',
                                'position' => $index + 1,
                                'text'     => $step_text,
                            );
                        }
                    }
                }
            }
        }

        // Strip alle HTML tags en zoek in platte tekst
        if ( empty( $steps ) ) {
            $plain_text = wp_strip_all_tags( $content );
            $plain_text = preg_replace( '/\s+/', ' ', $plain_text ); // Normaliseer whitespace

            // Zoek naar "Stap X:" patronen met cijfers
            if ( preg_match_all( '/(?:stap|step)\s*(\d+)[:\.\s]+([^\.]+\.?)/iu', $plain_text, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $position  = intval( $match[1] );
                    $step_text = trim( $match[2] );

                    if ( ! empty( $step_text ) && strlen( $step_text ) > 3 ) {
                        $steps[] = array(
                            '@type'    => 'HowToStep',
                            'position' => $position,
                            'text'     => $step_text,
                        );
                    }
                }
            }
        }

        // Zoek naar "Stap één:", "Stap twee:" etc. patronen met woorden in platte tekst
        if ( empty( $steps ) ) {
            $plain_text = wp_strip_all_tags( $content );
            $plain_text = preg_replace( '/\s+/', ' ', $plain_text );
            $woorden_pattern = implode( '|', array_keys( $nummer_woorden ) );

            if ( preg_match_all( '/(?:stap|step)\s+(' . $woorden_pattern . ')[:\.\s]+([^\.]+\.?)/iu', $plain_text, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $nummer_woord = mb_strtolower( trim( $match[1] ) );
                    $position = isset( $nummer_woorden[ $nummer_woord ] ) ? $nummer_woorden[ $nummer_woord ] : 0;
                    $step_text = trim( $match[2] );

                    if ( $position > 0 && ! empty( $step_text ) && strlen( $step_text ) > 3 ) {
                        $steps[] = array(
                            '@type'    => 'HowToStep',
                            'position' => $position,
                            'text'     => $step_text,
                        );
                    }
                }
            }
        }

        // Zoek naar "1.", "2.", "3." patronen aan begin van regels of na <br>
        if ( empty( $steps ) ) {
            if ( preg_match_all( '/(?:^|<br\s*\/?>|<p[^>]*>)\s*(\d+)[\.\)]\s*([^<\n]+)/im', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $position  = intval( $match[1] );
                    $step_text = wp_strip_all_tags( trim( $match[2] ) );

                    if ( ! empty( $step_text ) && strlen( $step_text ) > 3 ) {
                        $steps[] = array(
                            '@type'    => 'HowToStep',
                            'position' => $position,
                            'text'     => $step_text,
                        );
                    }
                }
            }
        }

        // Verwijder duplicaten op basis van position
        $unique_steps = array();
        $seen_positions = array();
        foreach ( $steps as $step ) {
            if ( ! in_array( $step['position'], $seen_positions, true ) ) {
                $unique_steps[] = $step;
                $seen_positions[] = $step['position'];
            }
        }
        $steps = $unique_steps;

        // Sorteer steps op position
        if ( ! empty( $steps ) ) {
            usort( $steps, function( $a, $b ) {
                return $a['position'] - $b['position'];
            } );
        }

        // Debug output
        $debug_info['stappen_gevonden'] = count( $steps );
        if ( empty( $debug_info['methode_gevonden'] ) ) {
            $debug_info['methode_gevonden'] = 'GEEN METHODE GEVONDEN';
        }
        $this->output_debug( 'build_howto_schema', $debug_info );

        if ( empty( $steps ) ) {
            return null;
        }

        $howto = array(
            '@type' => 'HowTo',
            '@id'   => get_permalink( $post->ID ) . '#howto',
            'name'  => get_the_title( $post ),
            'step'  => $steps,
        );

        // Voeg beschrijving toe indien beschikbaar
        // Gebruik TamRank meta description als die beschikbaar is, anders excerpt
        $description = get_post_meta( $post->ID, '_tam_rank_meta_description', true );
        if ( empty( $description ) ) {
            $description = $this->samenvatting( $post );
        }
        if ( ! empty( $description ) ) {
            // Strip ALLE shortcodes met regex (inclusief Divi [et_pb_*] die niet geregistreerd zijn in admin)
            // strip_shortcodes() werkt alleen voor geregistreerde shortcodes
            $clean_description = preg_replace( '/\[[^\]]*\]/', '', $description );
            // Strip eventuele overgebleven HTML tags
            $clean_description = wp_strip_all_tags( $clean_description );
            // Normaliseer whitespace
            $clean_description = preg_replace( '/\s+/', ' ', $clean_description );
            $clean_description = trim( $clean_description );

            if ( ! empty( $clean_description ) ) {
                $howto['description'] = $clean_description;
            }
        }

        // Voeg afbeelding toe indien beschikbaar
        $thumbnail_id = get_post_thumbnail_id( $post->ID );
        if ( $thumbnail_id ) {
            $image_url      = wp_get_attachment_image_url( $thumbnail_id, 'full' );
            $howto['image'] = $image_url;
        }

        return $howto;
    }

    /**
     * The first HTML5 <video> in HTML that is no decoration, as VideoObject
     * fields: contentUrl from its <source src> or its own src attribute, and
     * its poster as thumbnailUrl. A decorative <video> (autoplay, muted and
     * loop without controls, a hero background) is no video of the page and is
     * skipped. Same rules as video_in_html() in 1.4.0.
     *
     * @since 1.3.17.2
     * @param string $content HTML.
     * @return array Fields, empty when there is no such video.
     */
    private static function html5_video_velden( $content ) {
        if ( ! preg_match_all( '/<video\b([^>]*)>(.*?)<\/video>/is', (string) $content, $videos, PREG_SET_ORDER ) ) {
            return array();
        }
        foreach ( $videos as $video ) {
            if ( function_exists( 'tamrank_is_decorative_video' ) && tamrank_is_decorative_video( $video[1] ) ) {
                continue;
            }
            $poster = self::video_poster( $video[1] );
            if ( preg_match( '/<source[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $video[2], $bron ) ) {
                return self::video_velden( $bron[1], $poster );
            }
            if ( preg_match( '/(?:^|\s)src=["\']([^"\']+)["\']/i', $video[1], $bron ) ) {
                return self::video_velden( $bron[1], $poster );
            }
        }
        return array();
    }

    /**
     * contentUrl (and thumbnailUrl, when the player gives a poster) of a hosted video.
     * A media fragment of the src (#t=0) is no part of the file's address, so it goes.
     *
     * @since 1.3.17.2
     * @param string $url    The src of the video.
     * @param string $poster The poster, '' for none.
     * @return array
     */
    private static function video_velden( $url, $poster ) {
        $velden = array( 'contentUrl' => self::zonder_fragment( $url ) );
        if ( '' !== $poster ) {
            $velden['thumbnailUrl'] = $poster;
        }
        return $velden;
    }

    /**
     * An address without its #fragment.
     *
     * @since 1.3.17.2
     * @param string $url Address.
     * @return string
     */
    private static function zonder_fragment( $url ) {
        $pos = strpos( (string) $url, '#' );
        return false === $pos ? (string) $url : substr( (string) $url, 0, $pos );
    }

    /**
     * The poster of a <video> as an absolute URL, '' when it has none.
     *
     * @since 1.3.17.2
     * @param string $attributen The attributes of the <video> tag.
     * @return string
     */
    private static function video_poster( $attributen ) {
        if ( ! preg_match( '/(?:^|\s)poster=["\']([^"\']+)["\']/i', (string) $attributen, $m ) ) {
            return '';
        }
        $url = trim( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        if ( 0 === strpos( $url, '//' ) ) {
            $url = set_url_scheme( 'https:' . $url );
        } elseif ( 0 === strpos( $url, '/' ) ) {
            // Root-relative: against the host, not home_url(), which would add
            // the subdirectory of a site that lives in one a second time.
            $url = WP_Http::make_absolute_url( $url, home_url( '/' ) );
        }
        // A page-relative poster (images/poster.jpg) stays out: a guessed
        // address could point at a missing thumbnail.
        return preg_match( '~^https?://~i', $url ) ? $url : '';
    }

    /**
     * Bouw VideoObject schema van content
     *
     * @param string  $content Post content
     * @param WP_Post $post    Post object
     * @return array|null VideoObject schema of null
     */
    private function build_video_schema( $content, $post ) {
        $video_url   = null;
        $embed_url   = null;
        $thumbnail   = null;
        $video_name  = get_the_title( $post );

        // Zoek naar YouTube embeds
        if ( preg_match( '/(?:youtube\.com\/(?:embed\/|watch\?v=)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $content, $youtube_match ) ) {
            $video_id  = $youtube_match[1];
            $video_url = 'https://www.youtube.com/watch?v=' . $video_id;
            $embed_url = 'https://www.youtube.com/embed/' . $video_id;
            $thumbnail = 'https://img.youtube.com/vi/' . $video_id . '/maxresdefault.jpg';
        }

        // Zoek naar Vimeo embeds
        if ( ! $video_url && preg_match( '/vimeo\.com\/(?:video\/)?(\d+)/', $content, $vimeo_match ) ) {
            $video_id  = $vimeo_match[1];
            $video_url = 'https://vimeo.com/' . $video_id;
            $embed_url = 'https://player.vimeo.com/video/' . $video_id;
            // Vimeo thumbnail vereist API call, gebruik featured image als fallback
        }

        // HTML5 video: the first one that is no decoration, without #fragment,
        // with its poster as thumbnail (1.3.17.2).
        if ( ! $video_url ) {
            $html5     = self::html5_video_velden( $content );
            $video_url = isset( $html5['contentUrl'] ) ? $html5['contentUrl'] : null;
            $thumbnail = isset( $html5['thumbnailUrl'] ) ? $html5['thumbnailUrl'] : null;
        }

        if ( ! $video_url ) {
            return null;
        }

        $video = array(
            '@type'       => 'VideoObject',
            '@id'         => get_permalink( $post->ID ) . '#video',
            'name'        => $video_name,
            'contentUrl'  => $video_url,
            'uploadDate'  => get_the_date( 'c', $post ),
        );

        if ( $embed_url ) {
            $video['embedUrl'] = $embed_url;
        }

        // Thumbnail: the found one (host thumbnail or the poster), else the featured image.
        if ( $thumbnail ) {
            $video['thumbnailUrl'] = $thumbnail;
        } else {
            $thumbnail_id = get_post_thumbnail_id( $post->ID );
            if ( $thumbnail_id ) {
                $video['thumbnailUrl'] = wp_get_attachment_image_url( $thumbnail_id, 'full' );
            }
        }
        // Google requires a thumbnail: no VideoObject without one (poster, host thumbnail or featured image).
        if ( empty( $video['thumbnailUrl'] ) ) {
            return null;
        }

        // Beschrijving - strip shortcodes en HTML tags voor een schone description
        $description = get_post_meta( $post->ID, '_tam_rank_meta_description', true );
        if ( empty( $description ) ) {
            $description = $this->samenvatting( $post );
            // Strip ALLE shortcodes met regex (inclusief Divi [et_pb_*] die niet geregistreerd zijn in admin)
            $description = preg_replace( '/\[[^\]]*\]/', '', $description );
            $description = wp_strip_all_tags( $description );
            $description = preg_replace( '/\s+/', ' ', $description );
            $description = trim( $description );
        }
        if ( empty( $description ) ) {
            // Visible text only, even when the URL came from player metadata.
            $description_content = $this->is_bezoekersrender() ? self::publieke_inhoud( $content ) : $content;
            $clean_content = preg_replace( '/\[[^\]]*\]/', '', $description_content );
            $clean_content = wp_strip_all_tags( $clean_content );
            $clean_content = preg_replace( '/\s+/', ' ', $clean_content );
            $description = wp_trim_words( trim( $clean_content ), 30, '...' );
        }
        if ( ! empty( $description ) ) {
            $video['description'] = $description;
        }

        return $video;
    }

    /**
     * Bouw meerdere ImageObject schemas van content
     *
     * @param string  $content Post content (kan gerenderde HTML zijn)
     * @param WP_Post $post    Post object
     * @return array Array van ImageObject schemas (kan leeg zijn)
     */
    private function build_image_schemas( $content, $post ) {
        // A visit without a valid stored outcome has nothing to read (only
        // whitespace): no proof is run over it, the result is the same.
        if ( $this->is_bezoekersrender() && '' !== trim( (string) $content ) ) {
            $content = self::publieke_inhoud( $content );
        }
        // A stored page copy is a whole page: its head (meta tags, scripts
        // with template strings) is no content (1.3.14).
        $content = self::zonder_documentkop( $content );
        $image_schemas = array();
        $found_urls = array(); // Track gevonden URLs om duplicaten te voorkomen
        $debug_info = array(
            'content_length' => strlen( $content ),
            'images_found' => 0,
        );

        // Helper functie om een ImageObject te bouwen
        $build_single_image = function( $url, $alt = '', $width = null, $height = null, $index = 0 ) use ( $post, &$found_urls ) {
            // Skip duplicaten
            if ( in_array( $url, $found_urls, true ) ) {
                return null;
            }
            $found_urls[] = $url;

            // Skip data URLs, icons, kleine afbeeldingen, en externe services
            if ( strpos( $url, 'data:' ) === 0 ) {
                return null;
            }
            if ( preg_match( '/icon|logo|favicon|sprite|placeholder/i', $url ) ) {
                return null;
            }
            // Skip Gravatar en andere avatar/externe services
            if ( preg_match( '/gravatar\.com|avatar|wp-admin|wp-includes/i', $url ) ) {
                return null;
            }

            // Haal attachment metadata op
            $attachment_id = attachment_url_to_postid( $url );
            $bijschrift = '';   // wp_get_attachment_caption()
            $beschrijving = ''; // attachment post_content
            $titel = '';        // attachment title

            if ( $attachment_id ) {
                // Haal width/height als niet beschikbaar
                if ( ! $width || ! $height ) {
                    $image_meta = wp_get_attachment_metadata( $attachment_id );
                    if ( $image_meta ) {
                        $width  = $width ?: ( $image_meta['width'] ?? null );
                        $height = $height ?: ( $image_meta['height'] ?? null );
                    }
                }

                // Haal bijschrift (caption) van attachment
                $bijschrift = wp_get_attachment_caption( $attachment_id );

                // Haal beschrijving (post_content van attachment)
                $attachment_post = get_post( $attachment_id );
                if ( $attachment_post ) {
                    $beschrijving = $attachment_post->post_content;
                    $titel = $attachment_post->post_title;
                }

                // Haal alt-tekst als niet meegegeven
                if ( empty( $alt ) ) {
                    $alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
                }
            }

            // Meta beschrijving als laatste fallback
            $meta_beschrijving = get_post_meta( $post->ID, '_tam_rank_meta_description', true );
            if ( empty( $meta_beschrijving ) ) {
                $meta_beschrijving = $this->samenvatting( $post );
                $meta_beschrijving = preg_replace( '/\[[^\]]*\]/', '', $meta_beschrijving );
                $meta_beschrijving = wp_strip_all_tags( $meta_beschrijving );
                $meta_beschrijving = preg_replace( '/\s+/', ' ', $meta_beschrijving );
                $meta_beschrijving = trim( $meta_beschrijving );
            }

            $image = array(
                '@type'      => 'ImageObject',
                '@id'        => get_permalink( $post->ID ) . '#image-' . ( $index + 1 ),
                'contentUrl' => $url,
            );

            if ( $width ) {
                $image['width'] = intval( $width );
            }
            if ( $height ) {
                $image['height'] = intval( $height );
            }

            // Caption fallback: bijschrift → alt tekst → titel → meta beschrijving
            $caption = '';
            if ( ! empty( $bijschrift ) ) {
                $caption = $bijschrift;
            } elseif ( ! empty( $alt ) ) {
                $caption = $alt;
            } elseif ( ! empty( $titel ) ) {
                $caption = $titel;
            } elseif ( ! empty( $meta_beschrijving ) ) {
                $caption = $meta_beschrijving;
            }

            if ( ! empty( $caption ) ) {
                $image['caption'] = $caption;
            }

            // Description fallback: beschrijving → alt tekst → bijschrift → meta beschrijving
            $description = '';
            if ( ! empty( $beschrijving ) ) {
                $description = $beschrijving;
            } elseif ( ! empty( $alt ) ) {
                $description = $alt;
            } elseif ( ! empty( $bijschrift ) ) {
                $description = $bijschrift;
            } elseif ( ! empty( $meta_beschrijving ) ) {
                $description = $meta_beschrijving;
            }

            if ( ! empty( $description ) ) {
                $image['description'] = $description;
            }

            return $image;
        };

        // METHODE 1: Zoek naar img tags in HTML (gerenderde content)
        if ( preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $content, $img_matches, PREG_SET_ORDER ) ) {
            foreach ( $img_matches as $index => $match ) {
                $url = $match[1];
                $alt = '';
                $width = null;
                $height = null;

                // Haal alt tekst
                if ( preg_match( '/alt=["\']([^"\']*)["\']/', $match[0], $a ) ) {
                    $alt = $a[1];
                }
                // Haal width/height
                if ( preg_match( '/width=["\']?(\d+)["\']?/i', $match[0], $w ) ) {
                    $width = $w[1];
                }
                if ( preg_match( '/height=["\']?(\d+)["\']?/i', $match[0], $h ) ) {
                    $height = $h[1];
                }

                $schema = $build_single_image( $url, $alt, $width, $height, count( $image_schemas ) );
                if ( $schema ) {
                    $image_schemas[] = $schema;
                }
            }
        }

        // METHODE 2: Zoek naar Divi shortcode afbeeldingen
        if ( preg_match_all( '/\[et_pb_image[^\]]*src=["\']([^"\']+)["\'][^\]]*\]/is', $content, $shortcode_matches, PREG_SET_ORDER ) ) {
            foreach ( $shortcode_matches as $match ) {
                $url = $match[1];
                $alt = '';

                // Haal alt tekst uit shortcode
                if ( preg_match( '/alt=["\']([^"\']*)["\']/', $match[0], $a ) ) {
                    $alt = $a[1];
                } elseif ( preg_match( '/title_text=["\']([^"\']*)["\']/', $match[0], $t ) ) {
                    $alt = $t[1];
                }

                $schema = $build_single_image( $url, $alt, null, null, count( $image_schemas ) );
                if ( $schema ) {
                    $image_schemas[] = $schema;
                }
            }
        }

        // METHODE 3: Fallback naar featured image als geen afbeeldingen gevonden
        if ( empty( $image_schemas ) ) {
            $thumbnail_id = get_post_thumbnail_id( $post->ID );
            if ( $thumbnail_id ) {
                $url = wp_get_attachment_image_url( $thumbnail_id, 'full' );
                $image_meta = wp_get_attachment_metadata( $thumbnail_id );
                $width = $image_meta['width'] ?? null;
                $height = $image_meta['height'] ?? null;
                $alt = wp_get_attachment_caption( $thumbnail_id );

                $schema = $build_single_image( $url, $alt, $width, $height, 0 );
                if ( $schema ) {
                    $image_schemas[] = $schema;
                }
            }
        }

        // Debug output
        $debug_info['images_found'] = count( $image_schemas );
        $debug_info['image_urls'] = $found_urls;
        $this->output_debug( 'build_image_schemas', $debug_info );

        return $image_schemas;
    }

    /**
     * Bouw BreadcrumbList schema voor een post
     *
     * De trail zelf wordt NIET hier berekend. Sinds 1.3.7 staat die logica in
     * includes/class-tamrank-breadcrumbs.php en leest de zichtbare breadcrumb
     * ([tamrank_breadcrumb] / tamrank_the_breadcrumbs()) exact dezelfde functie.
     * Deze methode doet nog maar één ding: de gedeelde {label, url}-paren
     * omzetten naar ListItem-objecten.
     *
     * Bouw hier nooit opnieuw een eigen trail. Zodra de zichtbare breadcrumb en
     * dit schema los van elkaar worden berekend, lopen ze uit elkaar en vertelt
     * de BreadcrumbList iets anders aan Google dan wat de bezoeker ziet.
     *
     * @param WP_Post $post Post object
     * @return array|null BreadcrumbList schema of null
     */
    private function build_breadcrumb_schema( $post ) {
        if ( ! $post ) {
            return null;
        }

        // Gedeelde bron; leeg op de homepage (die is de root, dus een trail
        // heeft daar geen betekenis en zou een dubbele "Home"-entry opleveren).
        $trail = function_exists( 'tamrank_get_breadcrumb_trail' )
            ? tamrank_get_breadcrumb_trail( $post )
            : array();

        if ( empty( $trail ) ) {
            return null;
        }

        $breadcrumb_items = array();
        $position         = 1;

        foreach ( $trail as $entry ) {
            $item = array(
                '@type'    => 'ListItem',
                'position' => $position++,
                // Het label is HTML: het komt uit get_the_title() / $term->name en
                // die zijn entiteit-gecodeerd. In de zichtbare breadcrumb klopt dat
                // (esc_html() dubbelcodeert niet, dus de bezoeker leest '&'), maar
                // JSON-LD is geen HTML. Ongedecodeerd las Google hier letterlijk
                // '&#038;' en '&#8217;' in plaats van '&' en een krulaanhalingsteken.
                //
                // Dit is de enige plek die decodeert: de gedeelde trail blijft
                // HTML-tekst voor de HTML-consument, deze consument maakt er platte
                // tekst van. Openbreken van het <script>-blok blijft onmogelijk -
                // dat wordt niet hier maar door JSON_HEX_TAG|JSON_HEX_AMP bij het
                // encoderen afgedekt (regel 1486), dus '<' en '>' gaan als \u003C
                // en \u003E naar buiten.
                'name'     => html_entity_decode( $entry['label'], ENT_QUOTES, get_bloginfo( 'charset' ) ),
            );

            // De laatste crumb is de huidige pagina en krijgt geen 'item'-link,
            // conform Google's richtlijn.
            if ( $entry['url'] !== '' ) {
                $item['item'] = $entry['url'];
            }

            $breadcrumb_items[] = $item;
        }

        // Bouw het BreadcrumbList schema
        $schema = array(
            '@type'           => 'BreadcrumbList',
            '@id'             => get_permalink( $post->ID ) . '#breadcrumb',
            'itemListElement' => $breadcrumb_items,
        );

        // Debug output
        $this->output_debug( 'build_breadcrumb_schema', array(
            'post_id'    => $post->ID,
            'post_type'  => $post->post_type,
            'items'      => count( $breadcrumb_items ),
        ) );

        return $schema;
    }
}
