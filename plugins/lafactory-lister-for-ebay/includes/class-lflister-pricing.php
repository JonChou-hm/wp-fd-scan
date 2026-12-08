<?php
/**
 * Pricing engine - markup, rounding, currency.
 */

defined('ABSPATH') || exit;

class LFLISTER_Pricing
{
    /**
     * Calculate eBay price from WC price with template markup/rounding.
     */
    public static function calculate(float $base_price, array $template = []): float
    {
        $markup_type  = $template['price_markup_type']  ?? LFLISTER_Settings::get('price_markup_type', 'none');
        $markup_value = (float)($template['price_markup_value'] ?? LFLISTER_Settings::get('price_markup_value', 0));
        $rounding     = $template['price_rounding'] ?? LFLISTER_Settings::get('price_rounding', 'none');

        // A product without a WooCommerce price has no eBay price either: a
        // fixed markup on 0 would publish the markup alone.
        if ($base_price <= 0) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][pricing] base=%.2f : the product has no price, refused (0.0 returned, item must be skipped)',
                $base_price
            ));
            return 0.0;
        }

        $price = $base_price;

        // Apply markup
        if ($markup_type === 'percent' && $markup_value != 0) {
            $price = $price * (1 + $markup_value / 100);
        } elseif ($markup_type === 'fixed') {
            $price = $price + $markup_value;
        }

        // Apply price rules from DB
        $price = self::apply_price_rules($price);

        // Convert to the eBay site currency BEFORE rounding. The amount is
        // declared in the site currency, so a store in EUR listing on ebay.com
        // must send a USD figure, not the EUR one.
        $converted = self::convert_to_site_currency($price, $template);
        if ($converted === null) {
            // No rate: a store amount labelled with the eBay currency (100 GBP
            // sent as 100 USD) is a wrong price, so there is no price at all.
            return 0.0;
        }
        $price = $converted;

        // Round
        $price = self::round($price, $rounding);

        // A markdown over 100 % or a negative fixed markup larger than the
        // price must not be published at one cent. A non-positive result is a
        // refusal: 0.0 is the value every caller treats as "no price"
        // (build_item_xml refuses the XML, expected_listing_price documents
        // 0.0 as "not computable"). The reason is logged so the refusal is
        // never silent.
        if ($price <= 0) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][pricing] base=%.2f markup=%s %.2f rounding=%s : computed price %.4f <= 0, refused (0.0 returned, item must be skipped)',
                $base_price, (string)$markup_type, $markup_value, (string)$rounding, $price
            ));
            return 0.0;
        }

        return $price;
    }

    /**
     * The only sane range for a markup value, shared by every write path
     * (template save, V1 price rules). A percent markdown of
     * 100 or below yields a zero or negative price ; +1000 and above is a
     * typo, never a pricing policy. Bounds are exclusive on both sides.
     */
    public static function markup_value_is_sane(float $value): bool
    {
        return $value > -100.0 && $value < 1000.0;
    }

    /**
     * Last refusal reason of save_price_rules(), for admin output.
     */
    private static $last_error = '';

    public static function last_error(): string
    {
        return self::$last_error;
    }

    /**
     * Whether lflister_price_rules carries the V2 strategy column, which
     * decides the predicate selecting the V1 rows of the table.
     *
     * The Pricing V2 module (REST lflister/v1/pricing/rules) shares this table
     * and writes scope/scope_value/strategy/status, which only the V2 engine
     * interprets. A V1 row has no strategy and a V1 type (percent/fixed);
     * V2 rows carry a strategy and type 'v2'. Until the V2 columns exist
     * (fresh table, migration not yet run) every row is a V1 row.
     */
    private static function v1_has_v2_columns(): bool
    {
        static $has_v2_columns = null;
        if ($has_v2_columns === null) {
            $has_v2_columns = LFLISTER_DB::column_exists(LFLISTER_DB::table('price_rules'), 'strategy');
        }
        return $has_v2_columns;
    }

    /**
     * Convert a price from the WC store currency to the eBay site currency.
     *
     * Both ends are READ, never guessed: the store currency comes from
     * get_woocommerce_currency(), and the coefficient from the
     * `lflister_currency_rates` option (key = target currency, value = how many
     * target units for 1 unit of the store), overridable through the
     * `lflister_currency_rate` filter. With no rate configured there is no
     * price (null): the store amount labelled with the eBay currency would be
     * a wrong price, and no rate is written into the code.
     */
    private static function convert_to_site_currency(float $price, array $template = []): ?float
    {
        $rate = self::exchange_rate($template);
        if ($rate === null) {
            $pair = self::missing_exchange_rate($template);
            lflister_log(sprintf(
                '[LaFactory Lister WC] No exchange rate %s->%s configured (option lflister_currency_rates or filter lflister_currency_rate): no price computed.',
                $pair[0] ?? '', $pair[1] ?? ''
            ));
            return null;
        }

        return $price * $rate;
    }

    /**
     * Store-to-eBay coefficient: 1.0 when both currencies are the same (or
     * one is unknown), the configured rate otherwise, null when it is missing.
     */
    private static function exchange_rate(array $template = []): ?float
    {
        $target = self::get_currency($template);
        $store  = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '';
        if (!$target || !$store || $target === $store) {
            return 1.0;
        }

        $rates = (array) get_option('lflister_currency_rates', []);
        $rate  = (float) apply_filters('lflister_currency_rate',
                                       (float) ($rates[$target] ?? 0), $store, $target);
        return $rate > 0 ? $rate : null;
    }

    /**
     * The currency pair a template cannot price for want of a rate.
     *
     * @return array{0:string,1:string}|null [store currency, eBay currency], null when nothing is missing
     */
    public static function missing_exchange_rate(array $template = []): ?array
    {
        if (self::exchange_rate($template) !== null) {
            return null;
        }
        return [function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : '', (string) self::get_currency($template)];
    }

    /**
     * The marketplace where the listing is REALLY published.
     *
     * In order of reliability: the row (set by the sync from eBay), then the
     * template. `null` = unknown, and an expected price is not computed on an
     * unknown marketplace since the currency depends on it.
     *
     * A listing can carry a US template while eBay serves it on another site
     * in another currency: judging it on the template would compare prices
     * in the wrong currency and push a wrong price.
     */
    public static function listing_site_id(array $row): ?int
    {
        // site_id 0 (= US) is a VALID value: we test null, never empty().
        if (array_key_exists('listing_site_id', $row) && $row['listing_site_id'] !== null) {
            return (int)$row['listing_site_id'];
        }
        if (array_key_exists('tpl_site_id', $row) && $row['tpl_site_id'] !== null) {
            return (int)$row['tpl_site_id'];
        }
        return null;
    }

    /**
     * The price the listing SHOULD carry today: WooCommerce price, current
     * template markup, price rules, conversion to the currency of the ROW's
     * marketplace, rounding.
     *
     * Goes through self::calculate() - the same function as publishing and
     * revising - so that there are never two definitions of the "right price".
     *
     * @return float  0.0 if the expected price cannot be computed
     */
    public static function expected_listing_price(array $row): float
    {
        $site_id = self::listing_site_id($row);
        if ($site_id === null) {
            return 0.0;
        }
        $base = (float)($row['store_price'] ?? 0);
        if ($base <= 0) {
            return 0.0;
        }
        return self::calculate($base, [
            'template_id'        => (int)($row['template_id'] ?? 0),
            'site_id'            => $site_id,
            // The currency follows the marketplace of the row: we do NOT pass
            // template['currency'], which would win over site_id in
            // get_currency() and price the row in the template's currency.
            'price_markup_type'  => $row['price_markup_type']  ?? 'none',
            'price_markup_value' => $row['price_markup_value'] ?? 0,
            'price_rounding'     => $row['price_rounding']     ?? 'none',
        ]);
    }

    /**
     * Apply price rounding.
     */
    public static function round(float $price, string $rounding): float
    {
        // The markup leaves binary noise (50 * 1.1 = 55.00000000000001,
        // 100 * 1.15 = 114.99999999999999). ceil() and floor() would read that
        // noise as a real fraction (50 +10 % "Ceiling" giving 56.00). Six
        // decimals is far below a cent and far above the noise.
        $price = round($price, 6);
        switch ($rounding) {
            case LFLISTER_ROUND_UP_CENT:
                return ceil(round($price * 100, 6)) / 100;

            case LFLISTER_ROUND_UP_99:
                return floor($price) + 0.99;

            case LFLISTER_ROUND_FLOOR:
                return floor($price);

            case LFLISTER_ROUND_CEIL:
                return ceil($price);

            case LFLISTER_ROUND_NEAREST:
                return round($price);

            case LFLISTER_ROUND_NONE:
            default:
                return round($price, 2);
        }
    }

    /**
     * Apply dynamic price rules from lflister_price_rules table.
     */
    private static function apply_price_rules(float $price): float
    {
        global $wpdb;
        // V1 rows only. A Pricing V2 rule (scope, strategy, status) is applied
        // by the V2 engine alone; read here it would lose its scope and its
        // status, and a draft rule scoped to one product would reprice every
        // listing. The status filter keeps a V1 row paused through the V2
        // screen out of the price; V1 writes status 'active' explicitly.
        // The column probe is cached for the request: calculate() runs once
        // per product of a bulk publish, information_schema must not.
        static $has_status = null;
        if ($has_status === null) {
            $has_status = LFLISTER_DB::column_exists(LFLISTER_DB::table('price_rules'), 'status');
        }
        if (self::v1_has_v2_columns()) {
            if ($has_status) {
                $rules = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}lflister_price_rules WHERE type IN (%s, %s) AND (strategy = %s OR strategy IS NULL) AND (status = %s OR status = %s) ORDER BY priority ASC",
                    'percent', 'fixed', '', '', 'active'
                ), ARRAY_A);
            } else {
                $rules = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}lflister_price_rules WHERE type IN (%s, %s) AND (strategy = %s OR strategy IS NULL) ORDER BY priority ASC",
                    'percent', 'fixed', ''
                ), ARRAY_A);
            }
        } elseif ($has_status) {
            $rules = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_price_rules WHERE type IN (%s, %s) AND (status = %s OR status = %s) ORDER BY priority ASC",
                'percent', 'fixed', '', 'active'
            ), ARRAY_A);
        } else {
            $rules = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_price_rules WHERE type IN (%s, %s) ORDER BY priority ASC",
                'percent', 'fixed'
            ), ARRAY_A);
        }

        if (empty($rules)) {
            return $price;
        }

        foreach ($rules as $rule) {
            // 0 or NULL = no bound. Treating max=0 as a bound would exclude
            // every price and the rule would never apply.
            $min = (float)($rule['min_price'] ?? 0);
            $max = (float)($rule['max_price'] ?? 0);

            if (($min > 0 && $price < $min) || ($max > 0 && $price > $max)) {
                continue;
            }

            if ($rule['type'] === 'percent') {
                $price *= (1 + (float)$rule['value'] / 100);
            } elseif ($rule['type'] === 'fixed') {
                $price += (float)$rule['value'];
            }
        }

        return $price;
    }

    /**
     * Get currency for a template (or global default).
     */
    public static function get_currency(array $template = []): string
    {
        if (!empty($template['currency'])) {
            return $template['currency'];
        }

        $site_id = (int)($template['site_id'] ?? LFLISTER_Settings::get('site_id', 0));
        $site_currency = LFLISTER_Settings::site_currency($site_id);

        return $site_currency ?: LFLISTER_Settings::get('default_currency', 'USD');
    }

    /**
     * CRUD for price rules.
     */
    public static function get_price_rules(): array
    {
        global $wpdb;
        // V1 rows only (same predicate as the engine). Returning V2 rows here
        // would hand them to save_price_rules(), which would rewrite them as
        // V1 percent rules and drop their scope.
        if (self::v1_has_v2_columns()) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_price_rules WHERE type IN (%s, %s) AND (strategy = %s OR strategy IS NULL) ORDER BY priority ASC",
                'percent', 'fixed', ''
            ), ARRAY_A) ?: [];
        }
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_price_rules WHERE type IN (%s, %s) ORDER BY priority ASC",
            'percent', 'fixed'
        ), ARRAY_A) ?: [];
    }

    public static function save_price_rules(array $rules): bool
    {
        global $wpdb;
        $table = LFLISTER_DB::table('price_rules');
        self::$last_error = '';

        // Bound every value BEFORE touching the table. A percent markdown of
        // -100 or below and a fixed markup of +1000 or more never describe a
        // pricing policy. The whole batch is refused (nothing is deleted), so
        // the previous rules stay intact.
        foreach ($rules as $i => $rule) {
            $value = (float)($rule['value'] ?? 0);
            if (!self::markup_value_is_sane($value)) {
                self::$last_error = sprintf(
                    'Price rule #%d ("%s") refused : value %.2f is outside the accepted range (-100, +1000). No rule was saved.',
                    (int)$i + 1, sanitize_text_field((string)($rule['name'] ?? '')), $value
                );
                lflister_log('[LaFactory Lister WC][pricing] ' . self::$last_error);
                return false;
            }
        }

        $has_status = LFLISTER_DB::column_exists($table, 'status');

        // Transactional: DELETE + rollback on failure. A TRUNCATE (DDL,
        // implicit commit) would lose every rule on a crash or a concurrent
        // save.
        $wpdb->query('START TRANSACTION');
        // Only the V1 rows are replaced; the Pricing V2 rules that share the
        // table are untouched by a V1 save.
        if (self::v1_has_v2_columns()) {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}lflister_price_rules WHERE type IN (%s, %s) AND (strategy = %s OR strategy IS NULL)",
                'percent', 'fixed', ''
            ));
        } else {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}lflister_price_rules WHERE type IN (%s, %s)",
                'percent', 'fixed'
            ));
        }

        foreach ($rules as $rule) {
            $min = isset($rule['min_price']) && $rule['min_price'] !== '' ? (float)$rule['min_price'] : null;
            $max = isset($rule['max_price']) && $rule['max_price'] !== '' ? (float)$rule['max_price'] : null;
            $row = [
                'name'      => sanitize_text_field($rule['name'] ?? ''),
                'type'      => in_array($rule['type'] ?? '', ['percent', 'fixed']) ? $rule['type'] : 'percent',
                'value'     => (float)($rule['value'] ?? 0),
                // empty -> NULL (no bound), never a phantom 0.00
                'min_price' => ($min !== null && $min > 0) ? $min : null,
                'max_price' => ($max !== null && $max > 0) ? $max : null,
                'priority'  => (int)($rule['priority'] ?? 0),
            ];
            if ($has_status) {
                // A V1 rule defaults to live, because the column default
                // 'draft' would otherwise silence it in the engine. A status
                // the caller states is kept, so a paused rule stays paused.
                $row['status'] = in_array($rule['status'] ?? '', ['active', 'paused'], true)
                    ? (string)$rule['status']
                    : 'active';
            }
            $ok = $wpdb->insert($table, $row);
            if ($ok === false) {
                self::$last_error = 'Price rules not saved : ' . $wpdb->last_error;
                $wpdb->query('ROLLBACK');
                return false;
            }
        }
        $wpdb->query('COMMIT');
        return true;
    }

    public static function delete_price_rule(int $rule_id): bool
    {
        global $wpdb;
        return (bool)$wpdb->delete(LFLISTER_DB::table('price_rules'), ['rule_id' => $rule_id], ['%d']);
    }
}
