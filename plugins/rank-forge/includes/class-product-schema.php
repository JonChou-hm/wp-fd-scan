<?php
/**
 * Rank Forge: what the Product markup says beyond the price.
 *
 * RANKFORGE_Schema::generate builds the Product node of a product page; this
 * class adds the parts Google's product documentation recommends:
 *
 * brand the brand term of the product, else its `brand` attribute,
 * else the default brand of the settings, else nothing
 * gtin8/12/13/14 the "GTIN, UPC, EAN, or ISBN" field of WooCommerce 9.2+
 * mpn the MPN field this class adds next to the SKU, else the
 * `mpn` attribute of the product
 * priceValidUntil the end of the sale, else the end of next year
 * shippingDetails, hasMerchantReturnPolicy
 * from the settings only, and only a complete block
 *
 * Nothing is guessed: a value that is not on the product or in the settings is
 * not printed, and shipping zones of WooCommerce are not read.
 *
 * Settings live under option `rankforge_product_schema` (all strings, '' when
 * not set, except the boolean `ship_free`):
 * return_country, return_days, return_method (mail|store|kiosk),
 * return_fees (free|customer),
 * ship_country, ship_free, ship_rate, ship_currency,
 * handling_min, handling_max, transit_min, transit_max (days)
 * The default brand is the option `rankforge_brand_name`.
 *
 * @package RankForge
 */

if (!defined('ABSPATH')) exit;

class RANKFORGE_Product_Schema {

    const OPTION       = 'rankforge_product_schema';
    const BRAND_OPTION = 'rankforge_brand_name';
    const MPN_META     = '_rankforge_mpn';

    /** Brand taxonomies: WooCommerce 9.6+ (and the WooCommerce Brands extension), Perfect Brands, YITH Brands. */
    const BRAND_TAXONOMIES = ['product_brand', 'pwb-brand', 'yith_product_brand'];

    const RETURN_METHODS = [
        'mail'  => 'https://schema.org/ReturnByMail',
        'store' => 'https://schema.org/ReturnInStore',
        'kiosk' => 'https://schema.org/ReturnAtKiosk',
    ];

    const RETURN_FEES = [
        'free'     => 'https://schema.org/FreeReturn',
        'customer' => 'https://schema.org/ReturnFeesCustomerResponsibility',
    ];

    /** ISO 3166-1 alpha-2, 249 codes: the countries accepted on save when WooCommerce is not there to list them. */
    const ISO_COUNTRIES =
        'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS ' .
        'BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE ' .
        'EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM ' .
        'HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC ' .
        'LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA ' .
        'NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW ' .
        'SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO ' .
        'TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW';

    /** The longest return window and the longest handling or delivery time that are printed, in days. */
    const MAX_RETURN_DAYS   = 365;
    const MAX_SHIPPING_DAYS = 90;

    /** @var int|null The moment the markup is built for; tests set it. */
    public static $now = null;

    /** The MPN field on the product screen of WooCommerce (both hooks fire only there). */
    public static function register_hooks(): void {
        add_action('woocommerce_product_options_sku', [__CLASS__, 'render_mpn_field']);
        add_action('woocommerce_admin_process_product_object', [__CLASS__, 'save_mpn_field']);
    }

    public static function defaults(): array {
        return [
            'return_country' => '',
            'return_days'    => '',
            'return_method'  => '',
            'return_fees'    => '',
            'ship_country'   => '',
            'ship_free'      => false,
            'ship_rate'      => '',
            'ship_currency'  => '',
            'handling_min'   => '',
            'handling_max'   => '',
            'transit_min'    => '',
            'transit_max'    => '',
        ];
    }

    /** The stored settings, cleaned again on the way out: the option may have been written by other code. */
    public static function settings(): array {
        return self::sanitize_settings(get_option(self::OPTION, []));
    }

    /**
 * Only values that can go into the markup as they are: a two-letter
 * country, a three-letter currency, whole days within the limit of their
 * field, a plain decimal rate with at most two decimals, a known method.
 * Anything else becomes '' and leaves its block incomplete.
 *
 * @param mixed $in
 * @param bool $known_countries_only Also check a country against the list of WooCommerce, or the ISO list without it (when saving).
 */
    public static function sanitize_settings($in, bool $known_countries_only = false): array {
        $in   = is_array($in) ? $in : [];
        $out  = self::defaults();
        $text = static function ($key) use ($in) {
            return isset($in[$key]) && is_scalar($in[$key]) ? trim((string) $in[$key]) : '';
        };

        $known_countries = $known_countries_only ? self::known_country_codes() : [];
        foreach (['return_country', 'ship_country'] as $key) {
            $code = strtoupper($text($key));
            if (preg_match('/^[A-Z]{2}$/', $code) && (!$known_countries || isset($known_countries[$code]))) {
                $out[$key] = $code;
            }
        }

        $days = self::days($text('return_days'), 1, self::MAX_RETURN_DAYS);
        if ($days !== '') {
            $out['return_days'] = $days;
        }
        if (isset(self::RETURN_METHODS[$text('return_method')])) {
            $out['return_method'] = $text('return_method');
        }
        if (isset(self::RETURN_FEES[$text('return_fees')])) {
            $out['return_fees'] = $text('return_fees');
        }

        $out['ship_free'] = !empty($in['ship_free']);
        // A plain amount: digits, and after a point or a comma at most two decimals. "1,500" and "1.500" could be one and a
        // half or fifteen hundred, so they are not stored.
        if (preg_match('/^(\d*)(?:[.,](\d{1,2}))?$/', $text('ship_rate'), $m) && ($m[1] !== '' || isset($m[2]))) {
            $out['ship_rate'] = (ltrim($m[1], '0') !== '' ? ltrim($m[1], '0') : '0') . (isset($m[2]) ? '.' . $m[2] : '');
        }
        $currency = strtoupper($text('ship_currency'));
        if (preg_match('/^[A-Z]{3}$/', $currency)) {
            $out['ship_currency'] = $currency;
        }
        foreach (['handling_min', 'handling_max', 'transit_min', 'transit_max'] as $key) {
            $out[$key] = self::days($text($key), 0, self::MAX_SHIPPING_DAYS);
        }
        return $out;
    }

    /**
 * Store what the Settings screen sent. The caller has checked the nonce
 * and the capability. A request without the card's fields changes nothing.
 *
 * @param array $post $_POST
 */
    public static function save_from_post(array $post): void {
        if (isset($post[self::BRAND_OPTION]) && is_scalar($post[self::BRAND_OPTION])) {
            update_option(self::BRAND_OPTION, sanitize_text_field(wp_unslash((string) $post[self::BRAND_OPTION])));
        }
        if (isset($post[self::OPTION]) && is_array($post[self::OPTION])) {
            update_option(self::OPTION, self::sanitize_settings(wp_unslash($post[self::OPTION]), true));
        }
    }

    /**
 * Whole days as a string, or '' when the value is not a whole number from
 * $min to $max. The digits are counted before the number is made, so a
 * huge number cannot overflow into a small one.
 */
    private static function days(string $value, int $min, int $max): string {
        if (!preg_match('/^\d{1,5}$/', $value)) {
            return '';
        }
        $number = (int) $value;
        return $number >= $min && $number <= $max ? (string) $number : '';
    }

    /** Country codes a country is checked against on save: the list of WooCommerce, else the built-in ISO list. */
    public static function known_country_codes(): array {
        $list = self::countries();
        return $list ? $list : array_fill_keys(explode(' ', self::ISO_COUNTRIES), true);
    }

    /** Country code => name from WooCommerce, or when WooCommerce is not there to ask. */
    public static function countries(): array {
        if (!function_exists('WC')) {
            return [];
        }
        $wc = WC();
        if (!is_object($wc) || empty($wc->countries) || !is_callable([$wc->countries, 'get_countries'])) {
            return [];
        }
        $list = $wc->countries->get_countries();
        return is_array($list) ? $list : [];
    }

    private static function plain($value): string {
        return trim(html_entity_decode(is_scalar($value) ? (string) $value : '', ENT_QUOTES, 'UTF-8'));
    }

    /**
 * The brand of a product: its brand term, else its `brand` attribute (a
 * global `pa_brand` or one typed on the product), else the default brand
 * of the settings. '' when there is none: the name of the site is not a brand.
 *
 * @param int $post_id
 * @param object|null $wc_product
 */
    public static function brand_name($post_id, $wc_product = null): string {
        $taxonomies = apply_filters('rankforge_product_brand_taxonomies', self::BRAND_TAXONOMIES, $post_id);
        foreach ((array) $taxonomies as $taxonomy) {
            if (!is_string($taxonomy) || !taxonomy_exists($taxonomy)) {
                continue;
            }
            $terms = get_the_terms($post_id, $taxonomy);
            if (is_array($terms) && $terms) {
                $name = self::plain(reset($terms)->name ?? '');
                if ($name !== '') {
                    return $name;
                }
            }
        }
        if (is_object($wc_product) && is_callable([$wc_product, 'get_attribute'])) {
            $first = self::attribute_value($wc_product, 'brand');
            if ($first !== '') {
                return $first;
            }
        }
        return self::plain(get_option(self::BRAND_OPTION, ''));
    }

    /**
 * The GTIN of WooCommerce under the property of its length, as
 * ['gtin13' => '4006381333931'], or when the field is empty, missing
 * (WooCommerce before 9.2) or not 8, 12, 13 or 14 digits once hyphens and
 * spaces are taken out.
 *
 * @param object|null $wc_product
 */
    public static function gtin($wc_product): array {
        if (!is_object($wc_product) || !is_callable([$wc_product, 'get_global_unique_id'])) {
            return [];
        }
        $digits = preg_replace('/[\s-]+/', '', (string) $wc_product->get_global_unique_id());
        if (!preg_match('/^(\d{8}|\d{12,14})$/', (string) $digits)) {
            return [];
        }
        return ['gtin' . strlen($digits) => $digits];
    }

    /**
 * @param int $post_id
 * @param object|null $wc_product
 */
    public static function mpn($post_id, $wc_product = null): string {
        $own = self::plain(get_post_meta($post_id, self::MPN_META, true));
        if ($own !== '') {
            return $own;
        }
        if (is_object($wc_product) && is_callable([$wc_product, 'get_attribute'])) {
            return self::attribute_value($wc_product, 'mpn');
        }
        return '';
    }

    /**
 * One value of a product attribute. WooCommerce joins the values of a text
 * attribute with " | " (a comma belongs to the value: "Tyco, Inc."), and
 * Google takes one brand and one MPN, so the first value is used.
 *
 * @param object $wc_product Has get_attribute.
 */
    private static function attribute_value($wc_product, string $name): string {
        foreach (explode('|', (string) $wc_product->get_attribute($name)) as $value) {
            $value = self::plain($value);
            if ($value !== '') {
                return $value;
            }
        }
        return '';
    }

    /**
 * The date the price holds until: the end of the running sale when it has
 * one ahead, else 31 December of next year, which is what WooCommerce
 * itself, Yoast and Rank Math print. Google only asks that the date is not
 * in the past, and this one never is: it moves with the calendar.
 *
 * @param object|null $wc_product
 */
    public static function price_valid_until($wc_product = null): string {
        $now = self::$now !== null ? (int) self::$now : time();
        if (
            is_object($wc_product)
            && is_callable([$wc_product, 'is_on_sale']) && is_callable([$wc_product, 'get_date_on_sale_to'])
            && $wc_product->is_on_sale()
        ) {
            $to        = $wc_product->get_date_on_sale_to();
            $timestamp = is_object($to) && is_callable([$to, 'getTimestamp']) ? (int) $to->getTimestamp() : 0;
            if ($timestamp >= $now) {
                $date = function_exists('wp_date') ? wp_date('Y-m-d', $timestamp) : false;
                return $date ? $date : gmdate('Y-m-d', $timestamp);
            }
        }
        return ((int) gmdate('Y', $now) + 1) . '-12-31';
    }

    /**
 * OfferShippingDetails, or null until the block is complete: a country, a
 * cost in the currency of the price (or "free"), handling and delivery
 * days from-to. Google wants the currency of the cost to be the currency
 * of the offer, so a cost saved in another currency prints no block at all;
 * free shipping is a rate of 0 in the currency of the price whatever
 * currency is saved.
 *
 * @param array $s Settings as settings returns them.
 * @param string $offer_currency Currency of the price of the offer (its `priceCurrency`).
 */
    public static function shipping_details(array $s, string $offer_currency): ?array {
        $free     = !empty($s['ship_free']);
        $currency = strtoupper(trim($offer_currency));
        if ($s['ship_country'] === '' || !preg_match('/^[A-Z]{3}$/', $currency)) {
            return null;
        }
        if (!$free && ($s['ship_rate'] === '' || $s['ship_currency'] !== $currency)) {
            return null;
        }
        $time = [];
        foreach (['handling' => 'handlingTime', 'transit' => 'transitTime'] as $key => $property) {
            $min = $s[$key . '_min'];
            $max = $s[$key . '_max'];
            if ($min === '' || $max === '' || (int) $max < (int) $min) {
                return null;
            }
            $time[$property] = ['@type' => 'QuantitativeValue', 'minValue' => (int) $min, 'maxValue' => (int) $max, 'unitCode' => 'DAY'];
        }
        return [
            '@type'               => 'OfferShippingDetails',
            'shippingRate'        => ['@type' => 'MonetaryAmount', 'value' => $free ? '0' : $s['ship_rate'], 'currency' => $currency],
            'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => $s['ship_country']],
            'deliveryTime'        => ['@type' => 'ShippingDeliveryTime'] + $time,
        ];
    }

    /**
 * MerchantReturnPolicy, or null until the block is complete: a country,
 * the days, the method and who pays for the return.
 *
 * @param array $s Settings as settings returns them.
 */
    public static function return_policy(array $s): ?array {
        if ($s['return_country'] === '' || $s['return_days'] === '' || $s['return_method'] === '' || $s['return_fees'] === '') {
            return null;
        }
        return [
            '@type'                => 'MerchantReturnPolicy',
            'applicableCountry'    => $s['return_country'],
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays'   => (int) $s['return_days'],
            'returnMethod'         => self::RETURN_METHODS[$s['return_method']],
            'returnFees'           => self::RETURN_FEES[$s['return_fees']],
        ];
    }

    /**
 * Whether the shop's own shipping and return terms apply to the product:
 * not to one sold on another site (external) and not to one that does not
 * need shipping (virtual; a downloadable product that is not virtual is
 * shipped, WooCommerce says so).
 *
 * @param object|null $wc_product
 */
    private static function is_shipped_by_the_shop($wc_product): bool {
        if (!is_object($wc_product)) {
            return true;
        }
        if (is_callable([$wc_product, 'is_type']) && $wc_product->is_type('external')) {
            return false;
        }
        return !is_callable([$wc_product, 'needs_shipping']) || (bool) $wc_product->needs_shipping();
    }

    /**
 * Add the GTIN, the MPN and, to an offer that has a price, the price date
 * and the shipping and return terms.
 *
 * @param array $prod Product node from RANKFORGE_Schema::generate.
 * @param int $post_id
 * @param object|null $wc_product
 */
    public static function extend(array $prod, $post_id, $wc_product = null): array {
        $prod += self::gtin($wc_product);
        $mpn = self::mpn($post_id, $wc_product);
        if ($mpn !== '') {
            $prod['mpn'] = $mpn;
        }
        if (empty($prod['offers']) || !is_array($prod['offers'])) {
            return $prod;
        }
        $prod['offers']['priceValidUntil'] = self::price_valid_until($wc_product);
        if (self::is_shipped_by_the_shop($wc_product)) {
            $settings = self::settings();
            $shipping = self::shipping_details($settings, (string) ($prod['offers']['priceCurrency'] ?? ''));
            if ($shipping) {
                $prod['offers']['shippingDetails'] = $shipping;
            }
            $returns = self::return_policy($settings);
            if ($returns) {
                $prod['offers']['hasMerchantReturnPolicy'] = $returns;
            }
        }
        return $prod;
    }

    // -- the card on the Settings screen (Search Appearance) --

    public static function render_settings_card(): void {
        $s          = self::settings();
        $name       = static function ($key) {
            return self::OPTION . '[' . $key . ']';
        };
        $currency   = function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : '';
        // The currency of the price of a product of this shop (without WooCommerce: the option, as in the markup).
        $price_currency = $currency !== '' ? $currency : (string) get_option('woocommerce_currency', 'USD');
        $status     = static function ($block, $complete) {
            $label = $complete
                ? __('Printed on product pages.', 'rank-forge')
                : __('Not printed yet: fill in every field of this block.', 'rank-forge');
            printf(
                '<span data-rf-block="%s" data-rf-complete="%s" style="margin-left:8px;font-size:13px;font-weight:400;color:%s;">%s</span>',
                esc_attr($block),
                esc_attr($complete ? '1' : '0'),
                esc_attr($complete ? '#15803d' : '#64748b'),
                esc_html($label)
            );
        };
        $days_field = static function ($key) use ($s, $name) {
            printf(
                '<input type="number" class="sf-input" name="%s" value="%s" min="0" max="%d" step="1" style="width:80px;">',
                esc_attr($name($key)),
                esc_attr($s[$key]),
                (int) self::MAX_SHIPPING_DAYS
            );
        };
        $options    = static function (array $choices, $current) {
            echo '<option value="">' . esc_html__('Select…', 'rank-forge') . '</option>';
            foreach ($choices as $value => $label) {
                printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($current, $value, false), esc_html($label));
            }
        };
        $country    = static function ($key) use ($s, $name, $options) {
            $countries = self::countries();
            if ($countries) {
                echo '<select class="sf-select" name="' . esc_attr($name($key)) . '">';
                $options($countries, $s[$key]);
                echo '</select>';
                return;
            }
            printf(
                '<input type="text" class="sf-input" name="%s" value="%s" maxlength="2" placeholder="US" style="width:80px;text-transform:uppercase;">',
                esc_attr($name($key)),
                esc_attr($s[$key])
            );
        };
        $heading    = 'margin:20px 0 10px;font-size:14px;font-weight:600;color:#1e293b;';
        ?>
        <div class="sf-card" data-sf-tab="search">
            <div class="sf-card-head"><span class="dashicons dashicons-cart"></span><h2><?php esc_html_e('Product Markup', 'rank-forge'); ?></h2></div>
            <div class="sf-card-body">
                <p style="margin:0 0 12px;font-size:14px;color:#64748b;">
                    <?php esc_html_e('Extra details for the Product structured data of your products. Returns and shipping are printed only when every field of the block is filled in, and only for products you ship yourself (not for virtual or external products).', 'rank-forge'); ?>
                </p>
                <label class="sf-label"><?php esc_html_e('Default brand', 'rank-forge'); ?></label>
                <input type="text" class="sf-input" name="<?php echo esc_attr(self::BRAND_OPTION); ?>" value="<?php echo esc_attr((string) get_option(self::BRAND_OPTION, '')); ?>" maxlength="120" style="max-width:320px;">
                <p style="margin:6px 0 0;font-size:13px;color:#64748b;"><?php esc_html_e('Used for products that have no brand of their own (a brand of the WooCommerce Brands list or a "brand" attribute). Leave empty to print no brand for them.', 'rank-forge'); ?></p>

                <h3 style="<?php echo esc_attr($heading); ?>"><?php esc_html_e('Returns', 'rank-forge'); ?><?php $status('returns', self::return_policy($s) !== null); ?></h3>
                <div class="sf-grid3">
                    <div>
                        <label class="sf-label"><?php esc_html_e('Country', 'rank-forge'); ?></label>
                        <?php $country('return_country'); ?>
                    </div>
                    <div>
                        <label class="sf-label"><?php esc_html_e('Return window, days', 'rank-forge'); ?></label>
                        <input type="number" class="sf-input" name="<?php echo esc_attr($name('return_days')); ?>" value="<?php echo esc_attr($s['return_days']); ?>" min="1" max="<?php echo (int) self::MAX_RETURN_DAYS; ?>" step="1" style="width:80px;">
                    </div>
                    <div>
                        <label class="sf-label"><?php esc_html_e('Return method', 'rank-forge'); ?></label>
                        <select class="sf-select" name="<?php echo esc_attr($name('return_method')); ?>">
                            <?php $options(['mail' => __('By mail', 'rank-forge'), 'store' => __('In store', 'rank-forge'), 'kiosk' => __('At a kiosk', 'rank-forge')], $s['return_method']); ?>
                        </select>
                    </div>
                    <div>
                        <label class="sf-label"><?php esc_html_e('Return shipping', 'rank-forge'); ?></label>
                        <select class="sf-select" name="<?php echo esc_attr($name('return_fees')); ?>">
                            <?php $options(['free' => __('Free', 'rank-forge'), 'customer' => __('Paid by the customer', 'rank-forge')], $s['return_fees']); ?>
                        </select>
                    </div>
                </div>

                <h3 style="<?php echo esc_attr($heading); ?>"><?php esc_html_e('Shipping', 'rank-forge'); ?><?php $status('shipping', self::shipping_details($s, $price_currency) !== null); ?></h3>
                <div class="sf-grid3">
                    <div>
                        <label class="sf-label"><?php esc_html_e('Country', 'rank-forge'); ?></label>
                        <?php $country('ship_country'); ?>
                    </div>
                    <div>
                        <label class="sf-label"><?php esc_html_e('Shipping cost', 'rank-forge'); ?></label>
                        <input type="text" class="sf-input" name="<?php echo esc_attr($name('ship_rate')); ?>" value="<?php echo esc_attr($s['ship_rate']); ?>" inputmode="decimal" placeholder="4.99" style="width:90px;">
                        <input type="text" class="sf-input" name="<?php echo esc_attr($name('ship_currency')); ?>" value="<?php echo esc_attr($s['ship_currency'] !== '' ? $s['ship_currency'] : $currency); ?>" maxlength="3" placeholder="USD" aria-label="<?php esc_attr_e('Currency', 'rank-forge'); ?>" style="width:70px;text-transform:uppercase;">
                        <label style="display:flex;align-items:center;gap:6px;font-size:14px;padding-top:7px;">
                            <input type="checkbox" name="<?php echo esc_attr($name('ship_free')); ?>" value="1" <?php checked(!empty($s['ship_free'])); ?>>
                            <?php esc_html_e('Free shipping', 'rank-forge'); ?>
                        </label>
                        <p style="margin:6px 0 0;font-size:13px;color:#64748b;"><?php esc_html_e('The shipping cost is printed only for products priced in this currency; free shipping is printed for all.', 'rank-forge'); ?></p>
                    </div>
                    <div>
                        <label class="sf-label"><?php esc_html_e('Handling time, days (from, to)', 'rank-forge'); ?></label>
                        <?php $days_field('handling_min'); ?> <?php $days_field('handling_max'); ?>
                        <label class="sf-label" style="margin-top:10px;"><?php esc_html_e('Delivery time, days (from, to)', 'rank-forge'); ?></label>
                        <?php $days_field('transit_min'); ?> <?php $days_field('transit_max'); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    // -- the MPN field on the product screen (Inventory, next to the SKU) --

    public static function render_mpn_field(): void {
        global $product_object;
        if (!function_exists('woocommerce_wp_text_input')) {
            return;
        }
        $value = is_object($product_object) && is_callable([$product_object, 'get_meta'])
            ? (string) $product_object->get_meta(self::MPN_META, true, 'edit')
            : '';
        woocommerce_wp_text_input([
            'id'          => self::MPN_META,
            'value'       => $value,
            'label'       => __('MPN', 'rank-forge'),
            'desc_tip'    => true,
            'description' => __('Manufacturer part number. Rank Forge prints it in the Product structured data.', 'rank-forge'),
        ]);
    }

    /**
 * WooCommerce saves the product right after this hook. It has checked its
 * own nonce and the capability before calling; both are checked again here.
 *
 * @param object $product WC_Product
 */
    public static function save_mpn_field($product): void {
        if (!is_object($product) || !isset($_POST[self::MPN_META], $_POST['woocommerce_meta_nonce'])) {
            return;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['woocommerce_meta_nonce'])), 'woocommerce_save_data')) {
            return;
        }
        if (!is_callable([$product, 'get_id']) || !current_user_can('edit_post', $product->get_id())) {
            return;
        }
        $mpn = sanitize_text_field(wp_unslash($_POST[self::MPN_META]));
        if ($mpn === '') {
            $product->delete_meta_data(self::MPN_META);
        } else {
            $product->update_meta_data(self::MPN_META, $mpn);
        }
    }
}
