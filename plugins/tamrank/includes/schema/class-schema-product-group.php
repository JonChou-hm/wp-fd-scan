<?php
/**
 * A variable product as a ProductGroup with its variants (1.3.15).
 *
 * WooCommerce describes a variable product with one AggregateOffer: a price
 * range and nothing about the sizes or colours on sale. Google's merchant
 * listings read variants from a ProductGroup with hasVariant, one Product and
 * Offer each, all of them on this one page (its single-page form).
 *
 * A product above the limit keeps the node it had. A list cut short would hide
 * variants the page does sell, and the range is still valid for a product snippet.
 *
 * @package TamRank
 * @since   1.3.15
 */

if (!defined('ABSPATH')) {
    exit;
}

class TAMRANK_Schema_Product_Group
{
    /** Most variants a page carries. Each one costs about 0.6 KB of HTML. */
    const MAX_VARIANTS = 200;

    /**
     * Attribute slug to the schema.org property Google accepts in variesBy, in
     * Dutch, English, German and French. Accents are gone from a slug. Breadth
     * and length are two attributes of one size. What is not here stays in the
     * variant's name only.
     */
    const PROPERTIES = array(
        'maat'       => 'size',
        'maten'      => 'size',
        'formaat'    => 'size',
        'afmeting'   => 'size',
        'afmetingen' => 'size',
        'breedte'    => 'size',
        'lengte'     => 'size',
        'size'       => 'size',
        'width'      => 'size',
        'length'     => 'size',
        'grosse'     => 'size',
        'groesse'    => 'size',
        'breite'     => 'size',
        'lange'      => 'size',
        'laenge'     => 'size',
        'taille'     => 'size',
        'largeur'    => 'size',
        'longueur'   => 'size',
        'kleur'      => 'color',
        'kleuren'    => 'color',
        'color'      => 'color',
        'colour'     => 'color',
        'farbe'      => 'color',
        'couleur'    => 'color',
        'materiaal'  => 'material',
        'material'   => 'material',
        'materiau'   => 'material',
        'matiere'    => 'material',
        'patroon'    => 'pattern',
        'pattern'    => 'pattern',
        'muster'     => 'pattern',
        'motif'      => 'pattern',
    );

    /** What the parent's Offer says about the range, not about a variant. */
    const OFFER_RANGE_FIELDS = array(
        '@type'              => true,
        'url'                => true,
        'price'              => true,
        'lowPrice'           => true,
        'highPrice'          => true,
        'offerCount'         => true,
        'priceCurrency'      => true,
        'priceSpecification' => true,
        'priceValidUntil'    => true,
        'availability'       => true,
    );

    /** What only the parent has: an identity a group does not share with a variant. */
    const PRODUCT_ONLY_FIELDS = array(
        'offers'               => true,
        'sku'                  => true,
        'gtin'                 => true,
        'inProductGroupWithID' => true,
    );

    /** @var array Slug to property, as filtered for this build. */
    private $properties = array();

    /** @var array The properties this build's variants differ in, as keys. */
    private $varies = array();

    /** @var array Term names of this build, by taxonomy and slug. */
    private $term_names = array();

    /** @var array Shipping details of this build, by what makes them differ. */
    private $shipping = array();

    /** @var array The nodes this build printed, as the reference to each. */
    private $printed = array();

    /**
     * The node as a ProductGroup, or as it came in.
     *
     * @param array      $node     Product node with its offers, from WooCommerce or TamRank.
     * @param WC_Product $product  The product.
     * @param callable   $shipping Shipping details of one product, null for none.
     * @return array
     */
    public function from_product($node, $product, $shipping)
    {
        if (!$product->is_type('variable') || empty($node['offers'])) {
            return $node;
        }

        /**
         * Filter the most variants a product page lists. Above it the product
         * keeps its price range.
         *
         * @since 1.3.15
         * @param int        $max     Default 200.
         * @param WC_Product $product The product.
         */
        $max = (int) apply_filters('tamrank_product_group_max_variants', self::MAX_VARIANTS, $product);
        $ids = $product->get_visible_children();
        if (empty($ids) || count($ids) > $max) {
            return $node;
        }

        // WooCommerce keeps a list of one Offer, TamRank the Offer itself.
        $parent_offer = isset($node['offers'][0]) ? $node['offers'][0] : $node['offers'];
        $inherited    = array_diff_key($parent_offer, self::OFFER_RANGE_FIELDS);

        // The rate depends on the variant's shipping class, unless someone else
        // set it: what is on the parent and not ours stays as it is.
        if (isset($inherited['shippingDetails']) && call_user_func($shipping, $product) === $inherited['shippingDetails']) {
            unset($inherited['shippingDetails']);
        }

        /**
         * Filter which attribute slug fills which schema.org property. Values:
         * size, color, material or pattern.
         *
         * @since 1.3.15
         * @param array $properties Slug without pa_ to property.
         */
        $this->properties = apply_filters('tamrank_product_group_properties', self::PROPERTIES);
        $this->varies     = array();
        $this->term_names = array();
        $this->shipping   = array();
        $this->printed    = array();

        $variants = array();
        foreach ($this->load($ids) as $variation) {
            $variant = $this->variant($variation, $node['name'], $inherited, $shipping);
            if ($variant) {
                $variants[] = $variant;
            }
        }

        if (!$variants) {
            return $node;
        }

        $group = array_diff_key($node, self::PRODUCT_ONLY_FIELDS);

        $group['@type']          = 'ProductGroup';
        $group['productGroupID'] = $product->get_sku() ? $product->get_sku() : (string) $product->get_id();
        if ($this->varies) {
            $group['variesBy'] = array_map(function ($property) {
                return 'https://schema.org/' . $property;
            }, array_keys($this->varies));
        }
        $group['hasVariant'] = $variants;

        return $group;
    }

    /**
     * The variations with their meta and photos in a few queries.
     *
     * @param int[] $ids Variation IDs.
     * @return WC_Product_Variation[]
     */
    private function load($ids)
    {
        _prime_post_caches($ids, false, true);

        $variations = array_filter(array_map('wc_get_product', $ids));

        _prime_post_caches(array_filter(array_map(function ($variation) {
            return (int) $variation->get_image_id();
        }, $variations)), false, true);

        return $variations;
    }

    /**
     * One variant. Without a price there is no Offer, and Google has no use for
     * a variant without one.
     *
     * @param WC_Product_Variation $variation  The variation.
     * @param string               $group_name The group's name.
     * @param array                $inherited  What the parent's Offer has for every variant.
     * @param callable             $shipping   Shipping details of one product.
     * @return array|null
     */
    private function variant($variation, $group_name, $inherited, $shipping)
    {
        if ('' === $variation->get_price()) {
            return null;
        }

        $values     = array();
        $properties = array();
        foreach ($variation->get_attributes() as $attribute => $value) {
            // Empty: "any" value of this attribute, so it says nothing here.
            if ('' !== (string) $value) {
                $name     = $this->value_name($attribute, $value);
                $values[] = $name;

                $slug = 0 === strpos($attribute, 'pa_') ? substr($attribute, 3) : $attribute;
                if (isset($this->properties[$slug])) {
                    $properties[$this->properties[$slug]][] = $name;
                }
            }
        }

        // get_sku() falls back on the parent, and Google wants an ID per variant.
        $sku = $variation->get_sku('edit');

        $variant = array(
            '@type' => 'Product',
            'sku'   => '' !== (string) $sku ? $sku : (string) $variation->get_id(),
            // WooCommerce's own title leaves the values out from three attributes
            // on, and Google wants a variant's name more specific than the group's.
            'name'  => $values ? $group_name . ' - ' . implode(', ', $values) : $group_name,
        );

        $gtin = $this->gtin($variation);
        if ($gtin) {
            $variant['gtin'] = $gtin;
        }

        $image = wp_get_attachment_url((int) $variation->get_image_id());
        if ($image) {
            $variant['image'] = $image;
        }

        $description = trim(wp_strip_all_tags((string) $variation->get_description()));
        if ('' !== $description) {
            $variant['description'] = $description;
        }

        foreach ($properties as $property => $names) {
            $variant[$property]      = implode('size' === $property ? ' x ' : ', ', $names);
            $this->varies[$property] = true;
        }

        $variant['offers'] = $this->offer($variation, $inherited, $shipping);

        return $variant;
    }

    /**
     * The Offer of one variant.
     *
     * @param WC_Product_Variation $variation The variation.
     * @param array                $inherited What the parent's Offer has for every variant.
     * @param callable             $shipping  Shipping details of one product.
     * @return array
     */
    private function offer($variation, $inherited, $shipping)
    {
        $offer = array(
            '@type'         => 'Offer',
            'url'           => $variation->get_permalink(),
            'price'         => wc_format_decimal(wc_get_price_to_display($variation), wc_get_price_decimals()),
            'priceCurrency' => get_woocommerce_currency(),
            'availability'  => 'https://schema.org/' . $this->availability($variation),
        );

        if ($variation->is_on_sale() && $variation->get_date_on_sale_to()) {
            $offer['priceValidUntil'] = $variation->get_date_on_sale_to()->date('Y-m-d');
        }

        foreach ($inherited as $field => $value) {
            // Only nodes can be shared: a list of plain values stays as it is.
            $is_node       = is_array($value) && (!isset($value[0]) || is_array($value[0]));
            $offer[$field] = $is_node ? $this->once($value, '#' . strtolower($field)) : $value;
        }

        if (!isset($offer['shippingDetails'])) {
            // What makes the rate differ: the class, its tax, being shipped at all.
            $id = '#shipping-' . $variation->get_shipping_class_id();
            if ($variation->get_tax_class()) {
                $id .= '-' . sanitize_title($variation->get_tax_class());
            }
            if ($variation->is_virtual() || $variation->is_downloadable()) {
                $id .= '-none';
            }

            if (!isset($this->shipping[$id])) {
                $this->shipping[$id] = (array) call_user_func($shipping, $variation);
            }
            if ($this->shipping[$id]) {
                $offer['shippingDetails'] = $this->once($this->shipping[$id], $id);
            }
        }

        return $offer;
    }

    /**
     * A node shared by the variants: its first use carries it, every later one
     * points at it. Repeated in full, shipping alone added 234 KB to a page with
     * 150 variants.
     *
     * @param array  $value A node or a list of nodes.
     * @param string $id    Fragment for its @id.
     * @return array
     */
    private function once($value, $id)
    {
        if (isset($this->printed[$id])) {
            return $this->printed[$id];
        }

        $list  = isset($value[0]);
        $nodes = $list ? $value : array($value);

        $references = array();
        foreach ($nodes as $i => $node) {
            $references[$i] = array('@id' => $list ? $id . '-' . $i : $id);
            $nodes[$i]      = $references[$i] + $node;
        }

        $this->printed[$id] = $list ? $references : $references[0];

        return $list ? $nodes : $nodes[0];
    }

    /**
     * What the shop calls this attribute value.
     *
     * @param string $attribute Attribute key.
     * @param string $value     Term slug, or the text of a custom attribute.
     * @return string
     */
    private function value_name($attribute, $value)
    {
        if (!taxonomy_exists($attribute)) {
            return $value;
        }

        if (!isset($this->term_names[$attribute][$value])) {
            $term = get_term_by('slug', $value, $attribute);

            $this->term_names[$attribute][$value] = $term ? wp_specialchars_decode($term->name) : $value;
        }

        return $this->term_names[$attribute][$value];
    }

    /**
     * The variation's own GTIN, under WooCommerce's rule of what counts as one.
     *
     * @param WC_Product_Variation $variation The variation.
     * @return string
     */
    private function gtin($variation)
    {
        if (!method_exists($variation, 'get_global_unique_id')) {
            return '';
        }

        $gtin = preg_replace('/[^0-9]/', '', (string) $variation->get_global_unique_id('edit'));

        return preg_match('/^(\d{8}|\d{12,14})$/', $gtin) ? $gtin : '';
    }

    /**
     * @param WC_Product_Variation $variation The variation.
     * @return string schema.org ItemAvailability.
     */
    private function availability($variation)
    {
        if (!$variation->is_in_stock()) {
            return 'OutOfStock';
        }

        return 'onbackorder' === $variation->get_stock_status() ? 'BackOrder' : 'InStock';
    }
}
