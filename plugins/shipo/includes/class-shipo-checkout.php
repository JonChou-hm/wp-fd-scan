<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Handles checkout modifications
 */
class Shipo_Checkout {

    /**
     * Shipo address IDs captured from customer meta before
     * sync_store_api_address_to_shipo_meta can clear them.
     * Populated at priority 5, consumed at priority 10.
     *
     * @var array
     */
    private $captured_checkout_ids = array();

    /**
     * Constructor
     */
    public function __construct() {
        add_action('init', array($this, 'register_blocks_checkout_fields'));

        // Force the Block Checkout (and the underlying WC settings) to treat
        // the billing/shipping phone as a required field. The Blocks Checkout
        // reads these stored options when deciding whether to render the
        // phone input with the "(optional)" suffix or as a required field, so
        // overriding them with `pre_option_*` is enough on the markup side.
        add_filter('pre_option_woocommerce_checkout_phone_field', array($this, 'force_phone_field_required'));
        add_filter('pre_option_woocommerce_checkout_shipping_phone_field', array($this, 'force_phone_field_required'));

        // WooCommerce uses the country locale for Blocks field rendering and
        // Store API validation. Romanian postal codes can be resolved by Shipo.
        add_filter('woocommerce_get_country_locale', array($this, 'make_romanian_postcode_optional'));

        // Customize checkout fields
        add_filter('woocommerce_checkout_fields', array($this, 'customize_checkout_fields'), 99);
        add_filter('woocommerce_checkout_fields', array($this, 'add_checkout_fields'));
        add_filter('woocommerce_checkout_posted_data', array($this, 'sync_classic_checkout_sector'));
        add_filter('default_checkout_shipping_address_2', array($this, 'restore_classic_address_note'), 10, 2);
        
        // Update customer data when order is updated
        add_action('woocommerce_checkout_update_order_review', array($this, 'update_customer_data'));
        
        // Modify shipping label
        add_filter('woocommerce_cart_shipping_method_full_label', array($this, 'modify_shipping_label'), 10, 2);

        // Save custom address fields
        add_action('woocommerce_checkout_create_order', array($this, 'save_custom_address_fields_to_order'), 10, 2);

        // WooCommerce formats only its standard address fields, so include
        // the saved sector when an order address is displayed.
        add_filter('woocommerce_order_formatted_billing_address', array($this, 'add_billing_sector_to_formatted_address'), 10, 2);
        add_filter('woocommerce_order_formatted_shipping_address', array($this, 'add_shipping_sector_to_formatted_address'), 10, 2);
        add_action('woocommerce_order_details_after_customer_address', array($this, 'display_classic_sector_in_order_address'), 20, 2);

        // Add shipping address field for each product
        add_action('woocommerce_product_options_shipping', array($this, 'add_shipping_address_field'), 10);

        // Save shipping address for each product
        add_action('woocommerce_process_product_meta', array($this, 'save_shipping_address_field'), 10, 2);

        add_action('woocommerce_checkout_order_processed', array($this, 'shipo_process_order'), 10, 3);
        add_action('woocommerce_checkout_order_processed', array($this, 'clear_declared_value_session'), 20, 1);

        add_action('woocommerce_checkout_process', array($this, 'shipo_validate_locker_selection'));
        add_action('woocommerce_after_checkout_validation', array($this, 'validate_declared_value_checkout'), 20, 2);

        add_action('woocommerce_thankyou', array($this, 'shipo_display_shipping_details_thankyou'), 20);

        // Show free delivery message
        add_action('woocommerce_review_order_after_order_total', array($this, 'shipo_display_free_shipping'));

        add_action('woocommerce_store_api_cart_update_customer_from_request', array($this, 'update_customer_data_from_store_api'), 10, 2);

        // Capture IDs at priority 5 BEFORE sync clears them at priority 10.
        add_action('woocommerce_store_api_checkout_update_customer_from_request', array($this, 'capture_checkout_ids'), 5, 2);
        add_action('woocommerce_store_api_checkout_update_customer_from_request', array($this, 'update_customer_data_from_store_api'), 10, 2);
        add_action('woocommerce_store_api_checkout_update_customer_from_request', array($this, 'sync_blocks_customer_sector'), 20, 2);
        add_action('woocommerce_store_api_checkout_update_order_from_request', array($this, 'validate_block_checkout'), 5, 2);
        add_action('woocommerce_store_api_checkout_update_order_from_request', array($this, 'save_block_checkout_fields_to_order'), 10, 2);
        add_action('woocommerce_store_api_checkout_order_processed', array($this, 'shipo_process_order'), 10, 1);
        add_action('woocommerce_store_api_checkout_order_processed', array($this, 'clear_blocks_checkout_runtime_data'), 20, 1);
        add_action('woocommerce_store_api_checkout_order_processed', array($this, 'clear_declared_value_session'), 20, 1);

        // Belt-and-suspenders: explicitly copy rate meta_data onto the order
        // shipping line item. Block Checkout occasionally drops these.
        add_action('woocommerce_checkout_create_order_shipping_item', array($this, 'copy_shipping_rate_meta_to_order_item'), 10, 4);

        // A Shipo API quote gets a new ID whenever WooCommerce recalculates
        // the cart. Restore the user's chosen service while the new package
        // rates are still being assembled, before WooCommerce falls back to
        // the first available option.
        add_filter('woocommerce_package_rates', array($this, 'restore_shipping_rate'), 1000, 2);
    }

    /**
     * Select the fresh equivalent of the rate chosen in checkout.
     *
     * Both Classic and Blocks can receive a new Shipo quote ID after a cart
     * recalculation. At this point `$rates` contains the new IDs and
     * WooCommerce has not yet chosen its fallback, so restoring by the
     * service's stable identity is safe.
     *
     * @param array $rates   Rates generated for the current package.
     * @param array $package Current shipping package.
     *
     * @return array
     */
    public function restore_shipping_rate($rates, $package) {
        if (!WC()->session || empty($rates) || !is_array($rates)) {
            return $rates;
        }

        $intent = $this->get_persisted_shipping_rate_intent();
        if (
            $intent['courier_slug'] === '' ||
            $intent['delivery_recipient'] === ''
        ) {
            return $rates;
        }

        $matched_rate = null;
        $best_score   = 0;
        $ambiguous    = false;

        foreach ($rates as $rate) {
            if (!is_a($rate, 'WC_Shipping_Rate')) {
                continue;
            }

            $score = $this->get_shipping_rate_intent_match_score($rate, $intent);
            if ($score === 0) {
                continue;
            }

            if ($score > $best_score) {
                $matched_rate = $rate;
                $best_score   = $score;
                $ambiguous    = false;
                continue;
            }

            if ($score === $best_score) {
                $ambiguous = true;
            }
        }

        // Never guess between services with the same courier/recipient pair.
        // Their label is part of the saved intent precisely to avoid choosing
        // a different FedEx/Sameday service after a recalculation.
        if (!$matched_rate || $ambiguous) {
            return $rates;
        }

        $previous_rate_id = $intent['rate_id'];
        $fresh_rate_id    = (string) $matched_rate->get_id();
        $package_key      = $this->get_shipping_package_key($rates, $package);
        $chosen_methods   = (array) WC()->session->get('chosen_shipping_methods', array());

        $chosen_methods[$package_key] = $fresh_rate_id;
        WC()->session->set('chosen_shipping_methods', $chosen_methods);
        WC()->session->set('shipo_intended_rate_id', $fresh_rate_id);

        $intent['rate_id'] = $fresh_rate_id;
        WC()->session->set('shipo_intended_rate_intent', $intent);

        // Keep a locker associated with the same service valid after its
        // quote receives a fresh ID; otherwise the Blocks UI would correctly
        // see a rate mismatch and discard the selected locker.
        $locker_rate_id = (string) WC()->session->get('shipo_locker_rate_id', '');
        if (
            $locker_rate_id !== '' &&
            $previous_rate_id !== '' &&
            $this->shipping_rate_ids_match($locker_rate_id, $previous_rate_id)
        ) {
            WC()->session->set('shipo_locker_rate_id', $fresh_rate_id);
        }

        return $rates;
    }

    /**
     * Fetch the stable selected-rate identity from the request-scoped session
     * or, when the Store API begins a new request, its checkout transient.
     *
     * Customer meta is intentionally not used here: writing customer meta for
     * every rate choice makes the customer dirty and can itself cause another
     * shipping recalculation.
     *
     * @return array<string, string>
     */
    private function get_persisted_shipping_rate_intent() {
        $intent = WC()->session ? WC()->session->get('shipo_intended_rate_intent', array()) : array();

        if (!is_array($intent) || empty($intent)) {
            $transient_key = $this->get_shipo_transient_key();
            $checkout_data = $transient_key ? get_transient($transient_key) : array();
            $intent = is_array($checkout_data) && isset($checkout_data['shipo_intended_rate_intent'])
                ? $checkout_data['shipo_intended_rate_intent']
                : array();
        }

        if (!is_array($intent)) {
            $intent = array();
        }

        return array(
            'rate_id'            => isset($intent['rate_id']) ? (string) $intent['rate_id'] : '',
            'courier_slug'       => isset($intent['courier_slug']) ? sanitize_key($intent['courier_slug']) : '',
            'delivery_recipient' => isset($intent['delivery_recipient']) ? sanitize_key($intent['delivery_recipient']) : '',
            'label'              => isset($intent['label']) ? sanitize_text_field($intent['label']) : '',
        );
    }

    /**
     * Score a fresh WC rate against the persisted checkout selection.
     *
     * @param WC_Shipping_Rate     $rate   Fresh candidate rate.
     * @param array<string, string> $intent Persisted choice identity.
     *
     * @return int Zero means the rate must not be selected.
     */
    private function get_shipping_rate_intent_match_score($rate, $intent) {
        $meta_data = $rate->get_meta_data();
        $courier_slug = isset($meta_data['courier_slug']) ? sanitize_key($meta_data['courier_slug']) : '';
        $recipient = isset($meta_data['delivery_recipient']) ? sanitize_key($meta_data['delivery_recipient']) : '';

        if (
            $courier_slug !== $intent['courier_slug'] ||
            $recipient !== $intent['delivery_recipient']
        ) {
            return 0;
        }

        $label = $this->normalize_romanian_text($rate->get_label());
        $expected_label = $this->normalize_romanian_text($intent['label']);

        // The courier + recipient combination identifies a delivery family;
        // an exact label uniquely identifies its service inside that family.
        return $expected_label !== '' && $label === $expected_label ? 2 : 1;
    }

    /**
     * Resolve the index used by WooCommerce for the package being filtered.
     * The standard storefront has a single package, but matching an existing
     * chosen rate lets this remain correct when a store splits the cart.
     *
     * @param array $rates   Current package rates.
     * @param array $package Current package, currently kept for hook parity.
     *
     * @return int|string
     */
    private function get_shipping_package_key($rates, $package) {
        $chosen_methods = (array) WC()->session->get('chosen_shipping_methods', array());

        foreach ($chosen_methods as $package_key => $chosen_rate_id) {
            foreach ($rates as $rate) {
                if (
                    is_a($rate, 'WC_Shipping_Rate') &&
                    $this->shipping_rate_ids_match($chosen_rate_id, $rate->get_id())
                ) {
                    return $package_key;
                }
            }
        }

        return isset($package['package_id']) ? $package['package_id'] : 0;
    }

    /**
     * Copy Shipo rate meta_data (rate_id / courier_slug / delivery_recipient)
     * onto the order shipping line item.
     *
     * @param WC_Order_Item_Shipping $item          Order shipping item.
     * @param string                 $package_key   Package id.
     * @param array                  $package       Shipping package.
     * @param WC_Order               $order         Order being created.
     *
     * @return void
     */
    public function copy_shipping_rate_meta_to_order_item($item, $package_key, $package, $order) {
        if (!is_a($item, 'WC_Order_Item_Shipping')) {
            return;
        }

        if (strpos((string) $item->get_method_id(), 'shipo') !== 0) {
            return;
        }

        $rate = isset($package['rates'][$item->get_method_id() . ':' . $item->get_instance_id()])
            ? $package['rates'][$item->get_method_id() . ':' . $item->get_instance_id()]
            : null;

        if (!is_a($rate, 'WC_Shipping_Rate')) {
            // Try matching by rate id directly when instance is missing.
            foreach ((array) ($package['rates'] ?? array()) as $candidate) {
                if (is_a($candidate, 'WC_Shipping_Rate') && $candidate->get_id() === $item->get_method_id()) {
                    $rate = $candidate;
                    break;
                }
            }
        }

        if (!is_a($rate, 'WC_Shipping_Rate')) {
            return;
        }

        $meta_data = $rate->get_meta_data();
        $expected  = array('rate_id', 'courier_slug', 'delivery_recipient');

        foreach ($expected as $key) {
            if (!isset($meta_data[$key]) || '' === $meta_data[$key]) {
                continue;
            }
            if ('' === (string) $item->get_meta($key)) {
                $item->add_meta_data($key, $meta_data[$key], true);
            }
        }
    }
    
    /**
     * Remove default checkout fields
     */
    public function customize_checkout_fields($fields) {
        // unset($fields['billing']['billing_country']);
        // unset($fields['billing']['billing_state']);
        // Keep WooCommerce's city input for addresses outside Romania.
        unset($fields['billing']['billing_address_1']);
        unset($fields['billing']['billing_address_2']);

        // unset($fields['shipping']['shipping_state']);
        unset($fields['shipping']['shipping_address_1']);

        // Classic checkout validates the fields in this array separately from
        // the country locale used by Blocks.
        foreach (array('billing', 'shipping') as $scope) {
            $postcode_key = $scope . '_postcode';
            if (isset($fields[$scope][$postcode_key])) {
                $fields[$scope][$postcode_key]['required'] = false;
            }
        }

        // Keep WooCommerce's native state fields as the visible county
        // selectors. This preserves taxes and shipping-zone compatibility,
        // while the Shipo locality field becomes an explicit dependent select.
        foreach (array('billing', 'shipping') as $scope) {
            $state_key = $scope . '_state';
            $is_romanian = 'RO' === $this->get_checkout_country($scope);

            if (isset($fields[$scope][$scope . '_city'])) {
                $fields[$scope][$scope . '_city']['required'] = !$is_romanian;
            }

            if ($is_romanian && !empty($fields[$scope][$state_key])) {
                $fields[$scope][$state_key]['label'] = __('Județ', 'shipo');
                $fields[$scope][$state_key]['placeholder'] = __('Selectează județul', 'shipo');
                $fields[$scope][$state_key]['required'] = true;
                $fields[$scope][$state_key]['class'] = array('form-row-first', 'shipo-county-field');
                $fields[$scope][$state_key]['priority'] = 24;
            }
        }

        return $fields;
    }

    private function get_checkout_country($scope) {
        $key = $scope . '_country';
        $country = WC()->checkout()->get_value($key);

        return $country ? sanitize_text_field($country) : 'RO';
    }

    /**
     * Extract city and county from a "City, County" string.
     *
     * @param string $value Selected city value.
     * @return array<string, string>
     */
    private function extract_city_and_county($value) {
        $parts = array_map('trim', explode(',', (string) $value, 2));
        $city = isset($parts[0]) ? $parts[0] : '';
        $county = isset($parts[1]) ? $parts[1] : '';

        if ($county === '' && $this->normalize_romanian_text($city) === 'bucuresti') {
            $county = $city;
        }

        return array(
            'city' => $city,
            'county' => $county,
        );
    }

    /**
     * Normalize Romanian text so county matching works with or without diacritics.
     *
     * @param string $value Text to normalize.
     * @return string
     */
    private function normalize_romanian_text($value) {
        $value = remove_accents((string) $value);

        if (function_exists('mb_strtolower')) {
            $value = mb_strtolower($value, 'UTF-8');
        } else {
            $value = strtolower($value);
        }

        $value = preg_replace('/\b(judetul|judet|jud|municipiul|municipiu|mun|county|state)\b/u', ' ', $value);
        $value = str_replace(array('/', '-', ',', '.', '(', ')'), ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value);

        return trim($value);
    }

    /**
     * Resolve the Romanian WooCommerce state code from a county label.
     *
     * @param string $county County/state label.
     * @return string
     */
    private function get_romanian_state_code($county) {
        $normalized_county = $this->normalize_romanian_text($county);

        if ($normalized_county === '' || !function_exists('WC') || !WC()->countries) {
            return '';
        }

        $states = WC()->countries->get_states('RO');

        if (empty($states) || !is_array($states)) {
            return '';
        }

        foreach ($states as $state_code => $state_name) {
            $normalized_state_name = $this->normalize_romanian_text($state_name);

            if ($normalized_county === $normalized_state_name || $normalized_county === strtolower((string) $state_code)) {
                return (string) $state_code;
            }
        }

        foreach ($states as $state_code => $state_name) {
            $normalized_state_name = $this->normalize_romanian_text($state_name);

            if (strpos($normalized_state_name, $normalized_county) !== false || strpos($normalized_county, $normalized_state_name) !== false) {
                return (string) $state_code;
            }
        }

        return '';
    }

    /**
     * Resolve a browser selection against the bundled locality catalog.
     *
     * @param string $city_id Shipo city id.
     * @param string $label   Canonical city label.
     * @param string $state   WooCommerce state code or label.
     * @return array|false
     */
    private function resolve_selected_locality($city_id, $label = '', $state = '') {
        $locality = Shipo_Localities::resolve($city_id, $label);

        if (false === $locality) {
            return false;
        }

        if (trim((string) $state) === '') {
            return $locality;
        }

        $expected_state = $this->get_romanian_state_code($locality['county']);
        $received_state = sanitize_text_field((string) $state);
        $resolved_received_state = $this->get_romanian_state_code($received_state);

        if (
            $expected_state !== ''
            && $expected_state !== $received_state
            && $expected_state !== $resolved_received_state
        ) {
            return false;
        }

        return $locality;
    }

    /**
     * Resolve the selected Blocks locality, recovering from an outdated Shipo
     * ID only when the current native city and selected county identify one
     * catalog record. This can happen for logged-in customers whose previous
     * address is captured by WooCommerce while a new address is being saved.
     *
     * @param string $city_id Shipo city id.
     * @param string $city    Native Blocks city value.
     * @param string $state   WooCommerce state code or label.
     * @return array|false
     */
    private function resolve_block_selected_locality($city_id, $city, $state) {
        $city = trim(sanitize_text_field((string) $city));
        // Native account/order addresses use Sector N for invoicing, while
        // the courier catalog has one Bucuresti locality for all six sectors.
        if (preg_match('/^sector\s+[1-6]$/i', $city) && 'B' === $this->get_romanian_state_code($state)) {
            return $this->resolve_selected_locality('16404', '', $state);
        }
        $locality = $this->resolve_selected_locality($city_id, $city, $state);

        if ($locality !== false) {
            return $locality;
        }

        $state = sanitize_text_field((string) $state);

        if ($city === '' || $state === '') {
            return false;
        }

        $county = $state;

        $woocommerce = function_exists('WC') ? WC() : null;

        if ($woocommerce && $woocommerce->countries) {
            $states = $woocommerce->countries->get_states('RO');

            if (is_array($states) && !empty($states[$state])) {
                $county = $states[$state];
            }
        }

        $locality = Shipo_Localities::find_by_label($city, $county);

        return $locality === false
            ? false
            : $this->resolve_selected_locality($locality['id'], $locality['label'], $state);
    }

    /**
     * Check whether a native WooCommerce city value represents the locality
     * already selected through Shipo's dependent selector.
     *
     * Blocks may submit the short native city name ("Ploiesti") while Shipo
     * persists the canonical catalog label ("Ploiesti, Prahova"). The
     * catalog ID keeps that comparison strict without discarding a valid
     * selection during a later Store API address update.
     *
     * @param string $city_id       Shipo city ID already persisted for the scope.
     * @param string $city          Native Blocks city value.
     * @param string $selected_city Canonical Shipo city label, when available.
     * @return bool
     */
    private function native_city_matches_selected_locality($city_id, $city, $selected_city = '') {
        $city = trim((string) $city);
        $selected_city = trim((string) $selected_city);

        if ($city === '') {
            return false;
        }

        $normalized_city = $this->normalize_romanian_text($city);

        if ('16404' === (string) $city_id && preg_match('/^sector\s+[1-6]$/i', $city)) {
            return true;
        }

        if ($selected_city !== '') {
            $normalized_selected_city = $this->normalize_romanian_text($selected_city);

            if ($normalized_city === $normalized_selected_city) {
                return true;
            }

            // Catalog labels are stored as "Localitate, Județ". This covers
            // Blocks' normal short-city payload without decoding the catalog
            // JSON on every Store API address update.
            $selected_short_name = trim((string) strtok($selected_city, ','));
            if (
                $selected_short_name !== '' &&
                $normalized_city === $this->normalize_romanian_text($selected_short_name)
            ) {
                return true;
            }
        }

        // Keep the catalog as the strict fallback for formats that do not
        // follow the usual "Localitate, Județ" label convention.
        return false !== Shipo_Localities::resolve($city_id, $city);
    }


    /**
     * Force the WooCommerce phone-field option to "required".
     *
     * Hooked into `pre_option_woocommerce_checkout_phone_field` and
     * `pre_option_woocommerce_checkout_shipping_phone_field`. Returning a
     * non-false value short-circuits the option read, so the Block Checkout
     * (and any other consumer that asks WC whether the phone is optional or
     * required) always sees `required`. This keeps the input from being
     * rendered with the "(optional)" suffix in the billing/shipping address
     * blocks.
     *
     * @param mixed $value Original (filtered) option value, ignored.
     *
     * @return string Always `required`.
     */
    public function force_phone_field_required($value) {
        return 'required';
    }

    /**
     * Allow an empty Romanian postcode in Blocks and Store API checkout.
     *
     * @param array $locale WooCommerce address settings by country.
     * @return array
     */
    public function make_romanian_postcode_optional($locale) {
        if (isset($locale['RO'])) {
            $locale['RO']['postcode']['required'] = false;
        }

        return $locale;
    }

    /**
     * Whether a resolved city should be treated as Bucuresti.
     *
     * Bucuresti is the only Romanian city that uses sectors, so the Block
     * Checkout shows the sector field only for it. We treat either a matching
     * city name (case-insensitive, accepts "Bucuresti, ...") or the Shipo
     * city id "16404" as authoritative.
     *
     * @param string $city_name City label (e.g. "Bucuresti, Sector 1").
     * @param string $city_id   Shipo city id (e.g. "16404").
     *
     * @return bool
     */
    public function is_bucharest_city($city_name, $city_id) {
        if ('' !== (string) $city_id && '16404' === (string) $city_id) {
            return true;
        }

        if ('' === (string) $city_name) {
            return false;
        }

        return false !== strpos($this->normalize_romanian_text($city_name), 'bucuresti');
    }

    /**
     * Map Bucuresti's sector to the standard city read by invoice integrations.
     * Keep the canonical locality in Shipo metadata for courier requests.
     */
    private function get_native_checkout_city($city, $sector, $country) {
        if (
            'RO' === $country &&
            $this->is_bucharest_city($city, '') &&
            in_array((string) $sector, array('1', '2', '3', '4', '5', '6'), true)
        ) {
            return 'Sector ' . $sector;
        }

        return 'RO' === $country ? $this->extract_city_and_county($city)['city'] : $city;
    }

    /**
     * Build the native address lines without changing the split courier fields.
     */
    private function get_classic_address_lines($data, $scope) {
        $street = sanitize_text_field($data[$scope . '_shipo_street'] ?? '');
        $number = sanitize_text_field($data[$scope . '_shipo_street_number'] ?? '');
        $details = array();
        foreach (array('building' => 'Bl.', 'entrance' => 'Sc.', 'floor' => 'Et.', 'apartment' => 'Ap.') as $field => $label) {
            $value = sanitize_text_field($data[$scope . '_shipo_' . $field] ?? '');
            if ('' !== $value) {
                $details[] = $label . ' ' . $value;
            }
        }

        $note = sanitize_text_field($data[$scope . '_address_2'] ?? '');
        if ('' !== $note) {
            $details = array_merge($details, preg_split('/\s*,\s*/', $note));
        }

        return array(
            'address_1' => trim($street . ' ' . $number),
            'address_2' => implode(', ', array_unique($details)),
        );
    }

    /**
     * The visible Classic second line is free text. Remove the saved Shipo
     * components from its initial value; the separate controls own those.
     */
    public function restore_classic_address_note($value, $key) {
        if (!is_string($value) || 'shipping_address_2' !== $key || !is_a(WC()->customer, 'WC_Customer')) {
            return $value;
        }

        $saved = array();
        foreach (array('building', 'entrance', 'floor', 'apartment') as $field) {
            // Match WC_Checkout::get_value(): logged-in defaults come from
            // the account, while guest defaults come from the session.
            $saved['shipping_shipo_' . $field] = is_user_logged_in()
                ? get_user_meta(get_current_user_id(), 'shipping_shipo_' . $field, true)
                : WC()->customer->get_meta('shipping_shipo_' . $field, true);
        }
        $structured = $this->get_classic_address_lines($saved, 'shipping');
        if ('' === $structured['address_2']) {
            return $value;
        }

        $parts = preg_split('/\s*,\s*/', $value);
        return implode(', ', array_diff($parts, explode(', ', $structured['address_2'])));
    }

    /**
     * Normalize Classic Checkout before WooCommerce saves customer/order data.
     */
    public function sync_classic_checkout_sector($data) {
        foreach (array('billing', 'shipping') as $scope) {
            if (array_key_exists($scope . '_shipo_street', $data)) {
                foreach ($this->get_classic_address_lines($data, $scope) as $key => $value) {
                    $data[$scope . '_' . $key] = $value;
                }
            }
            $country = isset($data[$scope . '_country']) ? $data[$scope . '_country'] : '';
            if ('RO' !== $country) {
                continue;
            }

            $locality = $this->resolve_selected_locality(
                $data[$scope . '_shipo_city_id'] ?? '',
                $data[$scope . '_shipo_city'] ?? '',
                $data[$scope . '_state'] ?? ''
            );
            if (false === $locality) {
                continue;
            }

            $data[$scope . '_city'] = $this->get_native_checkout_city(
                $locality['label'], $data[$scope . '_shipo_city_sector'] ?? '', $country
            );
        }

        return $data;
    }

    /**
     * Populate native customer addresses after Blocks persists additional fields.
     * WooCommerce saves the customer after this checkout hook returns.
     */
    public function sync_blocks_customer_sector($customer, $request) {
        if (!is_a($customer, 'WC_Customer')) {
            return;
        }

        foreach (array('billing', 'shipping') as $scope) {
            $address = $request->get_param($scope . '_address');
            if ('shipping' === $scope && !is_array($address)) {
                $address = $request->get_param('billing_address');
            }
            if (!is_array($address) || 'RO' !== ($address['country'] ?? '')) {
                continue;
            }

            $city = sanitize_text_field($address['city'] ?? '');
            $locality = $this->resolve_block_selected_locality(
                $customer->get_meta($scope . '_shipo_city_id', true), $city, $address['state'] ?? ''
            );
            if (false === $locality) {
                continue;
            }

            $sector = $address['shipo/city_sector'] ?? $this->get_blocks_address_field_value($customer, $scope, 'shipo/city_sector');
            $native_city = $this->get_native_checkout_city($locality['label'], sanitize_text_field($sector), 'RO');
            if ($native_city !== $locality['label']) {
                $customer->{'set_' . $scope . '_city'}($native_city);
            }
        }
    }

    /**
     * Register the extra address field used by Checkout Blocks.
     *
     * @return void
     */
    public function register_blocks_checkout_fields() {
        static $registered = false;
        if ($registered || !function_exists('woocommerce_register_additional_checkout_field')) {
            return;
        }
        
        woocommerce_register_additional_checkout_field(array(
            'id'         => 'shipo/city_sector',
            'label'      => __('Sector', 'shipo'),
            'location'   => 'address',
            'type'       => 'select',
            'required'   => false,
            'index'      => 250,
            'attributes' => array(
                'data-shipo-field' => 'city-sector',
            ),
            'options'    => array(
                array(
                    'value' => '1',
                    'label' => __('Sector 1', 'shipo'),
                ),
                array(
                    'value' => '2',
                    'label' => __('Sector 2', 'shipo'),
                ),
                array(
                    'value' => '3',
                    'label' => __('Sector 3', 'shipo'),
                ),
                array(
                    'value' => '4',
                    'label' => __('Sector 4', 'shipo'),
                ),
                array(
                    'value' => '5',
                    'label' => __('Sector 5', 'shipo'),
                ),
                array(
                    'value' => '6',
                    'label' => __('Sector 6', 'shipo'),
                ),
            ),
        ));

        // Checkout Blocks stores "order" additional fields with its own
        // internal key. We copy the validated value to the plugin's regular
        // _shipo_* order meta below, matching the rest of this plugin's data.
        woocommerce_register_additional_checkout_field(array(
            'id'         => 'shipo/declared_value',
            'label'      => __('Parcel insurance – Declared value (RON)', 'shipo'),
            'location'   => 'order',
            'type'       => 'text',
            'required'   => false,
            'index'      => 20,
            'attributes' => array(
                'data-shipo-field' => 'declared-value',
            ),
        ));
        
        $registered = true;
    }


    public function save_custom_address_fields_to_order($order, $data) {
        // First, determine which nonce to check based on the context
        $nonce_verified = false;
        
        // Checkout nonce verification
        if (isset($_POST['woocommerce-process-checkout-nonce'])) {
            $nonce_verified = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['woocommerce-process-checkout-nonce'])),
                'woocommerce-process_checkout'
            );
        } 
        // Order pay nonce verification
        elseif (isset($_POST['_wpnonce']) && isset($_POST['woocommerce_pay'])) {
            $nonce_verified = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['_wpnonce'])),
                'woocommerce-pay'
            );
        }
        // Admin order edit nonce verification
        elseif (isset($_POST['_wpnonce']) && is_admin() && current_user_can('edit_shop_orders')) {
            $nonce_verified = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['_wpnonce'])),
                'update-order_' . (is_object($order) ? $order->get_id() : $order)
            );
        }

        // If no valid nonce, exit (but we don't want to die since this might be called internally)
        if (!$nonce_verified) {
            return;
        }

        if (!is_a($order, 'WC_Order')) {
            // If $order is an ID, convert it to an object
            $order_id = $order;
            $order = wc_get_order($order_id);
            // Check again if we have a valid object
            if (!is_a($order, 'WC_Order')) {
                return;
            }
        }
        
        // Get and sanitize the values of the custom fields with wp_unslash
        $billing_shipo_city = isset($_POST['billing_shipo_city']) ? sanitize_text_field(wp_unslash($_POST['billing_shipo_city'])) : '';
        $billing_shipo_city_id = isset($_POST['billing_shipo_city_id']) ? sanitize_text_field(wp_unslash($_POST['billing_shipo_city_id'])) : '';
        // WooCommerce has already normalized the submitted checkout fields.
        // Use that payload here: fields copied from billing when the shipping
        // address is skipped do not necessarily exist in the raw POST body.
        $billing_shipo_city_sector = isset($data['billing_shipo_city_sector']) ? sanitize_text_field($data['billing_shipo_city_sector']) : '';
        $billing_shipo_street = isset($_POST['billing_shipo_street']) ? sanitize_textarea_field(wp_unslash($_POST['billing_shipo_street'])) : '';
        $billing_shipo_street_number = isset($_POST['billing_shipo_street_number']) ? sanitize_textarea_field(wp_unslash($_POST['billing_shipo_street_number'])) : '';
        $billing_shipo_building = isset($_POST['billing_shipo_building']) ? sanitize_textarea_field(wp_unslash($_POST['billing_shipo_building'])) : '';
        $billing_shipo_entrance = isset($_POST['billing_shipo_entrance']) ? sanitize_textarea_field(wp_unslash($_POST['billing_shipo_entrance'])) : '';
        $billing_shipo_floor = isset($_POST['billing_shipo_floor']) ? sanitize_textarea_field(wp_unslash($_POST['billing_shipo_floor'])) : '';
        $billing_shipo_apartment = isset($_POST['billing_shipo_apartment']) ? sanitize_textarea_field(wp_unslash($_POST['billing_shipo_apartment'])) : '';

        $shipping_shipo_city = isset($_POST['shipping_shipo_city']) ? sanitize_text_field(wp_unslash($_POST['shipping_shipo_city'])) : '';
        $shipping_shipo_city_id = isset($_POST['shipping_shipo_city_id']) ? sanitize_text_field(wp_unslash($_POST['shipping_shipo_city_id'])) : '';
        $shipping_shipo_city_sector = isset($data['shipping_shipo_city_sector']) ? sanitize_text_field($data['shipping_shipo_city_sector']) : '';
        $shipping_shipo_street = isset($_POST['shipping_shipo_street']) ? sanitize_textarea_field(wp_unslash($_POST['shipping_shipo_street'])) : '';
        $shipping_shipo_street_number = isset($_POST['shipping_shipo_street_number']) ? sanitize_textarea_field(wp_unslash($_POST['shipping_shipo_street_number'])) : '';
        $shipping_shipo_building = isset($_POST['shipping_shipo_building']) ? sanitize_textarea_field(wp_unslash($_POST['shipping_shipo_building'])) : '';
        $shipping_shipo_entrance = isset($_POST['shipping_shipo_entrance']) ? sanitize_textarea_field(wp_unslash($_POST['shipping_shipo_entrance'])) : '';
        $shipping_shipo_floor = isset($_POST['shipping_shipo_floor']) ? sanitize_textarea_field(wp_unslash($_POST['shipping_shipo_floor'])) : '';
        $shipping_shipo_apartment = isset($_POST['shipping_shipo_apartment']) ? sanitize_textarea_field(wp_unslash($_POST['shipping_shipo_apartment'])) : '';
        $uses_separate_shipping_address = !empty($data['ship_to_different_address']);

        $billing_country = isset($data['billing_country']) ? sanitize_text_field($data['billing_country']) : $this->get_checkout_country('billing');
        $shipping_country = $uses_separate_shipping_address
            ? (isset($data['shipping_country']) ? sanitize_text_field($data['shipping_country']) : $this->get_checkout_country('shipping'))
            : $billing_country;
        if ('RO' !== $billing_country) {
            $billing_shipo_city = isset($data['billing_city']) ? sanitize_text_field($data['billing_city']) : '';
            $billing_shipo_city_id = '';
        }
        if ('RO' !== $shipping_country) {
            $shipping_shipo_city = isset($data['shipping_city']) ? sanitize_text_field($data['shipping_city']) : '';
            $shipping_shipo_city_id = '';
        }

        $billing_locality = 'RO' === $billing_country ? $this->resolve_selected_locality(
            $billing_shipo_city_id,
            $billing_shipo_city,
            isset($_POST['billing_state']) ? sanitize_text_field(wp_unslash($_POST['billing_state'])) : ''
        ) : false;
        $shipping_locality = 'RO' === $shipping_country ? $this->resolve_selected_locality(
            $shipping_shipo_city_id,
            $shipping_shipo_city,
            isset($_POST['shipping_state']) ? sanitize_text_field(wp_unslash($_POST['shipping_state'])) : ''
        ) : false;

        if (false !== $billing_locality) {
            $billing_shipo_city = $billing_locality['label'];
            $billing_shipo_city_id = $billing_locality['id'];
        }

        if (!$this->is_bucharest_city($billing_shipo_city, $billing_shipo_city_id)) {
            $billing_shipo_city_sector = '';
        }

        if (false !== $shipping_locality) {
            $shipping_shipo_city = $shipping_locality['label'];
            $shipping_shipo_city_id = $shipping_locality['id'];
        }

        if (!$this->is_bucharest_city($shipping_shipo_city, $shipping_shipo_city_id)) {
            $shipping_shipo_city_sector = '';
        }

        // WooCommerce keeps shipping inputs in the submitted classic
        // checkout form even when "Ship to a different address" is off.
        // Those hidden inputs can contain a customer's previous shipping
        // address, so never let them override the billing address used for
        // the current order.
        if (!$uses_separate_shipping_address) {
            $shipping_shipo_city = $billing_shipo_city;
            $shipping_shipo_city_id = $billing_shipo_city_id;
            $shipping_shipo_city_sector = $billing_shipo_city_sector;
            $shipping_shipo_street = $billing_shipo_street;
            $shipping_shipo_street_number = $billing_shipo_street_number;
            $shipping_shipo_building = $billing_shipo_building;
            $shipping_shipo_entrance = $billing_shipo_entrance;
            $shipping_shipo_floor = $billing_shipo_floor;
            $shipping_shipo_apartment = $billing_shipo_apartment;
            $shipping_locality = $billing_locality;
        }

        $billing_location = $this->extract_city_and_county($billing_shipo_city);
        $shipping_location = $this->extract_city_and_county($shipping_shipo_city);

        $billing_state = $this->get_romanian_state_code($billing_location['county']);
        $shipping_state = $this->get_romanian_state_code($shipping_location['county']);

        if (empty($billing_state) && isset($_POST['billing_state'])) {
            $billing_state = sanitize_text_field(wp_unslash($_POST['billing_state']));
        }

        if (empty($shipping_state) && isset($_POST['shipping_state'])) {
            $shipping_state = sanitize_text_field(wp_unslash($_POST['shipping_state']));
        }

        if (empty($shipping_state)) {
            $shipping_state = $billing_state;
        }

        $address_payload = array(
            'billing_shipo_city'            => $billing_shipo_city,
            'billing_shipo_city_id'         => $billing_shipo_city_id,
            'billing_shipo_city_sector'     => $billing_shipo_city_sector,
            'billing_shipo_street'          => $billing_shipo_street,
            'billing_shipo_street_number'   => $billing_shipo_street_number,
            'billing_shipo_building'        => $billing_shipo_building,
            'billing_shipo_entrance'        => $billing_shipo_entrance,
            'billing_shipo_floor'           => $billing_shipo_floor,
            'billing_shipo_apartment'       => $billing_shipo_apartment,
            'billing_state'                 => $billing_state,
            'billing_country'               => $billing_country,
            'shipping_shipo_city'           => $shipping_shipo_city,
            'shipping_shipo_city_id'        => $shipping_shipo_city_id,
            'shipping_shipo_city_sector'    => $shipping_shipo_city_sector,
            'shipping_shipo_street'         => $shipping_shipo_street,
            'shipping_shipo_street_number'  => $shipping_shipo_street_number,
            'shipping_shipo_building'       => $shipping_shipo_building,
            'shipping_shipo_entrance'       => $shipping_shipo_entrance,
            'shipping_shipo_floor'          => $shipping_shipo_floor,
            'shipping_shipo_apartment'      => $shipping_shipo_apartment,
            'shipping_state'                => $shipping_state,
            'shipping_country'              => $shipping_country,
        );
        foreach (array('billing', 'shipping') as $scope) {
            foreach (array('address_1', 'address_2', 'postcode') as $field) {
                $key = $scope . '_' . $field;
                if (array_key_exists($key, $data)) {
                    $address_payload[$key] = $data[$key];
                }
            }
        }
        $this->apply_shipo_address_data_to_order($order, $address_payload);
        
        $shipping_method_id = '';
        if (WC()->session) {
            $chosen_shipping_methods = WC()->session->get('chosen_shipping_methods');
            if (!empty($chosen_shipping_methods)) {
                $shipping_method_id = reset($chosen_shipping_methods);
            }
        }
        
        if (!empty($shipping_method_id)) {
            $locker_data = isset($_POST['shipo_locker']) ? urldecode(sanitize_text_field(wp_unslash($_POST['shipo_locker']))) : '';
            $system_id = isset($_POST['shipo_locker_system_id']) ? sanitize_text_field(wp_unslash($_POST['shipo_locker_system_id'])) : '';

            // The posted hidden inputs live inside #shipo-locker-wrapper, which prepareMapButton() tears down and rebuilds empty on every updated_checkout. Fall back to the copy persisted server-side when the customer picked the locker, so a checkout refresh between the pick and the submit does not lose it. Only for a rate that actually delivers to a locker, so a locker left over from an earlier choice cannot attach itself to a home-delivery order.
            if ('' === $locker_data && $this->classic_rate_requires_locker()) {
                $persisted_locker_data = $this->get_persisted_locker_data();
                $locker_data = $persisted_locker_data['locker_data_json'];
                $system_id = $persisted_locker_data['locker_system_id'];
            }

            if ('' !== $locker_data) {
                $order->update_meta_data('_shipo_locker_data_json', $locker_data);
                $order->update_meta_data('_shipo_locker_data_system_id', $system_id);

                $locker_obj = json_decode($locker_data, true);
                if ($locker_obj && is_array($locker_obj)) {
                    $this->apply_locker_meta_to_order($order, $locker_obj);
                }
            }
        }

        $declared_value = isset($_POST['shipo_declared_value']) ? sanitize_text_field(wp_unslash($_POST['shipo_declared_value'])) : '';
        $payment_method = isset($_POST['payment_method']) ? sanitize_text_field(wp_unslash($_POST['payment_method'])) : '';
        $this->save_declared_value_to_order($order, $declared_value, $payment_method);

        // Make sure all changes are saved
        $order->save();
    }

    /**
     * Persist locker details onto the order: meta keys + the visible shipping
     * address (so WC admin and order e-mails point to the pickup location).
     *
     * @param WC_Order $order      Order object.
     * @param array    $locker_obj Decoded locker JSON payload.
     *
     * @return void
     */
    private function apply_locker_meta_to_order($order, $locker_obj) {
        if (!is_a($order, 'WC_Order') || !is_array($locker_obj)) {
            return;
        }

        $locker_details = isset($locker_obj['details']) && is_array($locker_obj['details'])
            ? $locker_obj['details']
            : array();

        if (isset($locker_obj['position'])) {
            $position_data = is_array($locker_obj['position'])
                ? wp_json_encode(array_map('sanitize_text_field', $locker_obj['position']))
                : '';
            $order->update_meta_data('_shipo_locker_position', $position_data);
        }

        $order->update_meta_data(
            '_shipo_locker_name',
            isset($locker_details['name']) ? sanitize_text_field($locker_details['name']) : ''
        );
        $order->update_meta_data(
            '_shipo_locker_address',
            isset($locker_details['address']) ? sanitize_text_field($locker_details['address']) : ''
        );
        $order->update_meta_data(
            '_shipo_locker_payment_methods',
            isset($locker_details['payment_methods']) ? sanitize_text_field($locker_details['payment_methods']) : ''
        );
        $order->update_meta_data(
            '_shipo_locker_system_id',
            isset($locker_details['system_id']) ? sanitize_text_field($locker_details['system_id']) : ''
        );

        $get_locker_value = function ($keys) use ($locker_obj, $locker_details) {
            foreach (array($locker_obj, $locker_details) as $source) {
                foreach ($keys as $key) {
                    if (isset($source[$key]) && is_scalar($source[$key]) && '' !== trim((string) $source[$key])) {
                        return sanitize_text_field($source[$key]);
                    }
                }
            }
            return '';
        };
        $locker_address = $get_locker_value(array('address'));
        $locker_city = $get_locker_value(array('city', 'locality'));
        $locker_county = $get_locker_value(array('county', 'state'));
        $locker_country = $get_locker_value(array('country_code', 'country'));
        $locker_country = preg_match('/^[a-z]{2}$/i', $locker_country) ? strtoupper($locker_country) : ($order->get_shipping_country() ?: 'RO');
        $locker_postcode = $get_locker_value(array('postcode', 'postal_code', 'zip_code'));
        $locker_sector = $get_locker_value(array('sector'));
        $locker_name = isset($locker_details['name']) ? (string) $locker_details['name'] : '';
        $locker_state = $locker_county;
        if ('RO' === $locker_country) {
            // The live map can send only "Street, Number, City, County".
            // Accept the suffix only when the catalog proves the city/county
            // pair, so street fragments can never become guessed localities.
            if ('' === $locker_city && '' !== $locker_address) {
                $address_parts = array_map('trim', explode(',', $locker_address));
                $address_county = array_pop($address_parts);
                $address_city = array_pop($address_parts) ?? '';
                $address_sector = '';
                if ('B' === $this->get_romanian_state_code($address_county) && preg_match('/^sector(?:ul)?\s*([1-6])$/iu', $address_city, $matches)) {
                    $address_city = 'Bucuresti';
                    $address_sector = $matches[1];
                }
                $address_locality = Shipo_Localities::find_by_label($address_city, $address_county);
                if (
                    false !== $address_locality &&
                    ('' === $locker_county || $this->get_romanian_state_code($locker_county) === $this->get_romanian_state_code($address_locality['county']))
                ) {
                    $locker_city = $address_locality['label'];
                    $locker_county = $address_locality['county'];
                    $locker_sector = $locker_sector ?: $address_sector;
                    if (!empty($address_parts)) {
                        $locker_address = implode(', ', $address_parts);
                    }
                }
            }
            $locker_state = $this->get_romanian_state_code($locker_county);
            $states = WC()->countries->get_states('RO');
            $catalog_county = $states[$locker_state] ?? $locker_county;
            $locality = Shipo_Localities::find_by_label($locker_city, $catalog_county);
            if (false !== $locality) {
                $locker_city = $locality['label'];
                $locker_state = $this->get_romanian_state_code($locality['county']);
            }
        }

        if ('' !== $locker_address || '' !== $locker_city) {
            // AWB continues to use the customer's selected Shipo address and
            // postcode, even when the native shipping address shows a locker.
            if (!$order->meta_exists('_shipping_shipo_postcode')) {
                $order->update_meta_data('_shipping_shipo_postcode', $order->get_shipping_postcode());
            }
            $order->set_shipping_postcode($locker_postcode);
            $order->set_shipping_country($locker_country);
        }
        if ('' !== $locker_address) {
            $order->set_shipping_address_1($locker_address);
        }
        if ('' !== $locker_city) {
            $native_city = $this->get_native_checkout_city($locker_city, $locker_sector, $locker_country);
            if ('' !== $locker_state || $native_city !== $order->get_shipping_city()) {
                $order->set_shipping_state($locker_state);
            }
            $order->set_shipping_city($native_city);
        } elseif ('' !== $locker_state) {
            $order->set_shipping_state($locker_state);
        }

        // Use shipping_address_2 to surface the pickup point name on labels.
        if ('' !== $locker_name) {
            $order->set_shipping_address_2(sanitize_text_field($locker_name));
        }
    }

    /**
     * Capture Shipo address IDs from customer meta BEFORE
     * sync_store_api_address_to_shipo_meta has a chance to clear them.
     *
     * Runs at priority 5 on woocommerce_store_api_checkout_update_customer_from_request,
     * while update_customer_data_from_store_api runs at priority 10.
     *
     * @param WC_Customer     $customer Customer object.
     * @param WP_REST_Request $request  Request object.
     *
     * @return void
     */
    public function capture_checkout_ids($customer, $request) {
        if (!is_a($customer, 'WC_Customer')) {
            return;
        }

        $keys = array(
            'billing_shipo_city_id',
            'billing_shipo_coord',
            'shipping_shipo_city_id',
            'shipping_shipo_coord',
        );

        // 1. Try customer meta (works for logged-in users).
        foreach ($keys as $key) {
            $value = $customer->get_meta($key, true);
            if ('' !== $value) {
                $this->captured_checkout_ids[$key] = $value;
            }
        }

        // 2. Try the transient store (works for both guests and logged-in).
        $transient_key = $this->get_shipo_transient_key();
        if ($transient_key) {
            $checkout_data = get_transient($transient_key);
            if (is_array($checkout_data)) {
                foreach ($keys as $key) {
                    if (empty($this->captured_checkout_ids[$key]) && !empty($checkout_data[$key])) {
                        $this->captured_checkout_ids[$key] = $checkout_data[$key];
                    }
                }
            }
        }

        // 3. Try WC session as last resort.
        if (WC()->session) {
            $session_map = array(
                'shipo_city_id' => array('billing_shipo_city_id', 'shipping_shipo_city_id'),
                'shipo_coord'   => array('billing_shipo_coord', 'shipping_shipo_coord'),
            );

            foreach ($session_map as $session_key => $target_keys) {
                $value = WC()->session->get($session_key, '');
                if ('' !== $value) {
                    foreach ($target_keys as $tk) {
                        if (empty($this->captured_checkout_ids[$tk])) {
                            $this->captured_checkout_ids[$tk] = $value;
                        }
                    }
                }
            }
        }
    }

    /**
     * Sync native Blocks address values to Shipo session/meta values.
     *
     * @param WC_Customer     $customer Customer object.
     * @param WP_REST_Request $request  Request object.
     *
     * @return void
     */
    public function update_customer_data_from_store_api($customer, $request) {
        if (!is_a($customer, 'WC_Customer')) {
            return;
        }

        $billing_address = $request->get_param('billing_address');
        $shipping_address = $request->get_param('shipping_address');

        if (is_array($billing_address)) {
            $this->sync_store_api_address_to_shipo_meta($customer, 'billing', $billing_address);
        }

        if (is_array($shipping_address)) {
            $this->sync_store_api_address_to_shipo_meta($customer, 'shipping', $shipping_address);
        } elseif (is_array($billing_address)) {
            $this->sync_store_api_address_to_shipo_meta($customer, 'shipping', $billing_address);
        }
    }

    /**
     * Save Blocks checkout data to order meta in the same format as classic checkout.
     *
     * @param WC_Order        $order   Order object.
     * @param WP_REST_Request $request Request object.
     *
     * @return void
     */
    /**
     * Validate block checkout fields before saving.
     *
     * Mirrors the classic checkout validations (city from list and phone).
     * Throws a RouteException to block the order if validation fails.
     *
     * @param WC_Order        $order   Order object.
     * @param WP_REST_Request $request Request object.
     *
     * @return void
     * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException
     */
    public function validate_block_checkout($order, $request) {
        if (!is_a($order, 'WC_Order')) {
            return;
        }

        $errors = array();

        // --- Locality must be selected from the bundled catalog. ---
        $payload = $this->get_block_checkout_payload($order, $request);
        $billing_city    = $payload['billing_shipo_city'] ?? '';
        $billing_city_id = $payload['billing_shipo_city_id'] ?? '';

        if ('RO' === ($payload['billing_country'] ?? '') && false === $this->resolve_selected_locality($billing_city_id, $billing_city, $order->get_billing_state())) {
            $errors[] = __('Selectează o localitate validă din listă.', 'shipo');
        }

        // --- Phone required (accept billing OR shipping; fall back to saved values) ---
        $billing_address  = $request->get_param('billing_address');
        $shipping_address = $request->get_param('shipping_address');
        $phone = '';

        foreach (array($billing_address, $shipping_address) as $addr) {
            if (is_array($addr) && !empty($addr['phone'])) {
                $phone = $addr['phone'];
                break;
            }
        }
        if (empty($phone)) {
            $phone = $order->get_billing_phone();
        }
        if (empty($phone) && method_exists($order, 'get_shipping_phone')) {
            $phone = $order->get_shipping_phone();
        }

        if (empty($phone)) {
            $errors[] = __('Phone number is required.', 'shipo');
        }

        // --- Sector required for Bucuresti (city_id 16404 or name match) ---
        // The sector field is registered as optional at the Blocks Checkout
        // level because most cities don't have sectors. We enforce it here
        // when the resolved billing/shipping city is Bucuresti, so the UI's
        // "required only for Bucuresti" rule has a server-side counterpart.
        $billing_sector_value = $payload['billing_shipo_city_sector'] ?? '';
        if ('RO' === ($payload['billing_country'] ?? '') && $this->is_bucharest_city($billing_city, $billing_city_id) && '' === trim((string) $billing_sector_value)) {
            $errors[] = __('Selectează un sector pentru București.', 'shipo');
        }

        // --- Shipping side, when shipping ≠ billing ---
        // For locker delivery the actual destination is the locker; the
        // customer's shipping address is still required to compute rates and
        // for any home-delivery fallback. Only validate when the customer
        // actually provided a separate shipping address.
        if (is_array($shipping_address) && !empty($shipping_address['address_1'])) {
            $shipping_city    = $payload['shipping_shipo_city'] ?? '';
            $shipping_city_id = $payload['shipping_shipo_city_id'] ?? '';

            if ('RO' === ($payload['shipping_country'] ?? '') && false === $this->resolve_selected_locality($shipping_city_id, $shipping_city, $order->get_shipping_state())) {
                $errors[] = __('Selectează o localitate de livrare validă din listă.', 'shipo');
            }

            $shipping_sector_value = $payload['shipping_shipo_city_sector'] ?? '';
            if ('RO' === ($payload['shipping_country'] ?? '') && $this->is_bucharest_city($shipping_city, $shipping_city_id) && '' === trim((string) $shipping_sector_value)) {
                $errors[] = __('Selectează un sector de livrare pentru București.', 'shipo');
            }
        }

        // --- Declared-value insurance validation ---
        $active_shipping_meta = $this->get_active_blocks_shipping_meta($order);
        $payment_method = $this->get_block_payment_method($order, $request);
        if (
            'cod' === $payment_method
            && Shipo_Insurance::is_romanian_post_courier($active_shipping_meta['courier_slug'])
        ) {
            $declared_value_error = Shipo_Insurance::get_declared_value_error(
                $this->get_block_declared_value($order, $request)
            );

            if ('' !== $declared_value_error) {
                $errors[] = $declared_value_error;
            }
        }

        // --- Locker validation ---
        if (
            !empty($active_shipping_meta['delivery_recipient']) &&
            in_array($active_shipping_meta['delivery_recipient'], array('locker', 'pudo'), true)
        ) {
            $locker_data    = $this->get_persisted_locker_data();
            $active_rate_id = (string) $active_shipping_meta['rate_id'];

            // Drop a saved locker that belongs to a different shipping rate
            // (left over from an abandoned checkout or a switched method).
            if (
                !empty($locker_data['locker_data_json']) &&
                '' !== (string) $locker_data['locker_rate_id'] &&
                '' !== $active_rate_id &&
                !$this->shipping_rate_ids_match($locker_data['locker_rate_id'], $active_rate_id)
            ) {
                $this->discard_persisted_locker_data();
                $locker_data = array(
                    'locker_data_json' => '',
                    'locker_system_id' => '',
                    'locker_rate_id'   => '',
                );
            }

            if (empty($locker_data['locker_data_json'])) {
                $errors[] = __('Please select a locker for delivery.', 'shipo');
            }
        }

        if (!empty($errors)) {
            // Use RouteException if available (WC 7.2+), otherwise fall back.
            $message = implode(' ', $errors);

            if (class_exists('\Automattic\WooCommerce\StoreApi\Exceptions\RouteException')) {
                throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                    'shipo_validation_error',
                    esc_html($message),
                    400
                );
            }

            // Fallback for older WC versions.
            throw new \Exception(esc_html($message));
        }
    }

    public function save_block_checkout_fields_to_order($order, $request) {
        if (!is_a($order, 'WC_Order')) {
            return;
        }

        $this->apply_shipo_address_data_to_order($order, $this->get_block_checkout_payload($order, $request));

        // Reconcile the order's shipping line with what the customer actually
        // picked. We trust the persisted "intended rate id" (set by the JS on
        // every rate change and by the locker-pick flow) over the cart's
        // chosen_shipping_methods, because the latter has been observed to
        // get rewritten to the first rate during mid-request recalculations.
        $intended_rate_id = $this->get_persisted_intended_rate_id();

        try {
            $this->reconcile_order_shipping_with_chosen_rate($order, $intended_rate_id);
        } catch (\Throwable $e) {
            // Keep checkout available if a third-party shipping extension has
            // changed the shipping item while the order is being updated.
        }

        $active_shipping_meta = $this->get_active_blocks_shipping_meta($order);
        $requires_locker = isset($active_shipping_meta['delivery_recipient']) && in_array($active_shipping_meta['delivery_recipient'], array('locker', 'pudo'), true);

        $this->save_declared_value_to_order(
            $order,
            $this->get_block_declared_value($order, $request),
            $this->get_block_payment_method($order, $request)
        );

        // Save locker data from the WC session (persisted via REST from JS).
        if ($requires_locker) {
            $persisted_locker_data = $this->get_persisted_locker_data();
            $locker_data_json      = $persisted_locker_data['locker_data_json'];
            $locker_system_id      = $persisted_locker_data['locker_system_id'];
            $locker_rate_id        = $persisted_locker_data['locker_rate_id'];
            $active_rate_id        = (string) $active_shipping_meta['rate_id'];

            // Discard a stored locker that belongs to a different rate.
            if (
                !empty($locker_data_json) &&
                '' !== (string) $locker_rate_id &&
                '' !== $active_rate_id &&
                !$this->shipping_rate_ids_match($locker_rate_id, $active_rate_id)
            ) {
                $this->discard_persisted_locker_data();
                $locker_data_json = '';
                $locker_system_id = '';
                $locker_rate_id   = '';
            }

            if (!empty($locker_data_json)) {
                $order->update_meta_data('_shipo_locker_data_json', $locker_data_json);
                $order->update_meta_data('_shipo_locker_data_system_id', $locker_system_id);
                $order->update_meta_data('_shipo_locker_rate_id', $locker_rate_id);

                $locker_obj = json_decode($locker_data_json, true);
                if ($locker_obj && is_array($locker_obj)) {
                    $this->apply_locker_meta_to_order($order, $locker_obj);
                }
            }
        }

        $order->save();
    }

    /**
     * Clear temporary Blocks checkout runtime data after the order is processed.
     *
     * @param WC_Order|int $order Order object or order ID.
     *
     * @return void
     */
    public function clear_blocks_checkout_runtime_data($order) {
        $this->discard_persisted_locker_data();

        if (WC()->session) {
            WC()->session->set('shipo_checkout_data', array());

            if (method_exists(WC()->session, 'save_data')) {
                WC()->session->save_data();
            }
        }

        $transient_key = $this->get_shipo_transient_key();
        if ($transient_key) {
            delete_transient($transient_key);
        }
    }

    /**
     * Do not let a previous completed checkout's insurance quote affect the
     * next cart in the same WooCommerce session.
     *
     * @param WC_Order|int $order Processed order, unused.
     * @return void
     */
    public function clear_declared_value_session($order) {
        if (!WC()->session) {
            return;
        }

        WC()->session->set(Shipo_Insurance::DECLARED_VALUE_SESSION_KEY, '');

        if (method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }
    }

    /**
     * Resolve the rate id the customer actually clicked.
     *
     * Looks at the dedicated intended-rate session/transient/customer meta
     * first, then falls back to the rate id we recorded next to the locker
     * payload (which is set when the customer picks a locker rate).
     *
     * @return string Rate id, empty when nothing has been persisted.
     */
    private function get_persisted_intended_rate_id() {
        $rate_id = '';

        if (WC()->session) {
            $rate_id = (string) WC()->session->get('shipo_intended_rate_id', '');
        }

        if ('' === $rate_id) {
            $transient_key = $this->get_shipo_transient_key();
            if ($transient_key) {
                $checkout_data = get_transient($transient_key);
                if (is_array($checkout_data) && !empty($checkout_data['shipo_intended_rate_id'])) {
                    $rate_id = (string) $checkout_data['shipo_intended_rate_id'];
                }
            }
        }

        if ('' === $rate_id) {
            $customer = WC()->customer;
            if (is_a($customer, 'WC_Customer')) {
                $rate_id = (string) $customer->get_meta('shipo_intended_rate_id', true);
            }
        }

        if ('' === $rate_id) {
            $persisted = $this->get_persisted_locker_data();
            if (!empty($persisted['locker_rate_id'])) {
                $rate_id = (string) $persisted['locker_rate_id'];
            }
        }

        return $rate_id;
    }

    /**
     * Realign the order's shipping line with the rate the customer actually
     * picked.
     *
     * Block Checkout occasionally creates the order with a different shipping
     * rate than the one in `chosen_shipping_methods` (typically the first
     * rate in the package), most often when WC recalculates shipping mid-
     * request and the previous chosen key is briefly missing from the new
     * rates array. We reconcile here so the AWB matches what the customer
     * confirmed in the UI.
     *
     * @param WC_Order $order Order being created.
     *
     * @return void
     */
    private function reconcile_order_shipping_with_chosen_rate($order, $intended_rate_id = null) {
        if (!is_a($order, 'WC_Order') || !WC()->session) {
            return;
        }

        // If an explicit intended rate id is given, treat it as authoritative
        // for package 0. This is what we use when the customer's clicked rate
        // disagrees with the cart's chosen_shipping_methods.
        $chosen = (array) WC()->session->get('chosen_shipping_methods', array());
        if (null !== $intended_rate_id && '' !== (string) $intended_rate_id) {
            $chosen[0] = (string) $intended_rate_id;
        }
        if (empty($chosen)) {
            return;
        }

        $packages = WC()->shipping() ? WC()->shipping()->get_packages() : array();
        if (empty($packages)) {
            return;
        }

        // Index existing shipping items so we can replace by package key.
        $order_shipping_items = array();
        foreach ($order->get_shipping_methods() as $item_id => $item) {
            $order_shipping_items[] = array('id' => $item_id, 'item' => $item);
        }

        foreach ($chosen as $package_key => $chosen_rate_id) {
            if (!isset($packages[$package_key])) {
                continue;
            }

            $package = $packages[$package_key];
            if (empty($package['rates']) || !is_array($package['rates'])) {
                continue;
            }

            // Match the chosen rate id against the package rates – use our
            // tolerant matcher so prefix variants line up.
            $chosen_rate = null;
            foreach ($package['rates'] as $rate_key => $candidate) {
                if (!is_a($candidate, 'WC_Shipping_Rate')) {
                    continue;
                }
                $rate_meta = $candidate->get_meta_data();
                $candidate_ids = array(
                    (string) $rate_key,
                    (string) $candidate->get_id(),
                    isset($rate_meta['rate_id']) ? (string) $rate_meta['rate_id'] : '',
                );
                foreach ($candidate_ids as $candidate_id) {
                    if ('' === $candidate_id) {
                        continue;
                    }
                    if ($this->shipping_rate_ids_match($chosen_rate_id, $candidate_id)) {
                        $chosen_rate = $candidate;
                        break 2;
                    }
                }
            }

            if (!$chosen_rate) {
                continue;
            }

            // Find the order shipping item for this package, if any.
            $existing = isset($order_shipping_items[$package_key]) ? $order_shipping_items[$package_key] : null;

            // If the existing line already points at the right rate, nothing to do.
            if ($existing && is_a($existing['item'], 'WC_Order_Item_Shipping')) {
                $existing_ids = array(
                    (string) $existing['item']->get_meta('rate_id'),
                );
                $matches = false;
                foreach ($existing_ids as $existing_id) {
                    if ($this->shipping_rate_ids_match($chosen_rate_id, $existing_id) || $this->shipping_rate_ids_match($chosen_rate->get_id(), $existing_id)) {
                        $matches = true;
                        break;
                    }
                }
                if ($matches) {
                    continue;
                }
            }

            // Drop the wrong line first.
            if ($existing && !empty($existing['id'])) {
                $order->remove_item($existing['id']);
            }

            // Add the correct one.
            if (!class_exists('WC_Order_Item_Shipping')) {
                continue;
            }

            $shipping_item = new WC_Order_Item_Shipping();
            $shipping_item->set_props(array(
                'method_title' => $chosen_rate->get_label(),
                'method_id'    => $chosen_rate->get_method_id(),
                'instance_id'  => $chosen_rate->get_instance_id(),
                'total'        => wc_format_decimal($chosen_rate->get_cost()),
                'taxes'        => array('total' => $chosen_rate->get_taxes()),
            ));
            foreach ($chosen_rate->get_meta_data() as $key => $value) {
                $shipping_item->add_meta_data($key, $value, true);
            }
            $order->add_item($shipping_item);

            // Mirror the chosen rate id back into chosen_shipping_methods so
            // later code paths (cart totals, AWB) read the correct rate.
            $session_chosen = (array) WC()->session->get('chosen_shipping_methods', array());
            $session_chosen[$package_key] = $chosen_rate->get_id();
            WC()->session->set('chosen_shipping_methods', $session_chosen);
        }
    }

    /**
     * Wipe the locker payload from session, transient and customer meta.
     *
     * @return void
     */
    private function discard_persisted_locker_data() {
        if (WC()->session) {
            WC()->session->set('shipo_locker_data_json', '');
            WC()->session->set('shipo_locker_system_id', '');
            WC()->session->set('shipo_locker_rate_id', '');
            WC()->session->set('shipo_intended_rate_id', '');
            WC()->session->set('shipo_intended_rate_intent', array());
            if (method_exists(WC()->session, 'save_data')) {
                WC()->session->save_data();
            }
        }

        $customer = WC()->customer;
        if (is_a($customer, 'WC_Customer')) {
            $customer->delete_meta_data('shipo_locker_data_json');
            $customer->delete_meta_data('shipo_locker_system_id');
            $customer->delete_meta_data('shipo_locker_rate_id');
            $customer->delete_meta_data('shipo_intended_rate_id');
            $customer->delete_meta_data('shipo_intended_rate_intent');
            $customer->save();
        }

        $transient_key = $this->get_shipo_transient_key();
        if ($transient_key) {
            $checkout_data = get_transient($transient_key);
            if (is_array($checkout_data)) {
                unset(
                    $checkout_data['shipo_locker_data_json'],
                    $checkout_data['shipo_locker_system_id'],
                    $checkout_data['shipo_locker_rate_id'],
                    $checkout_data['shipo_intended_rate_id'],
                    $checkout_data['shipo_intended_rate_intent']
                );
                set_transient($transient_key, $checkout_data, 30 * MINUTE_IN_SECONDS);
            }
        }
    }

    /**
     * Resolve the active Shipo shipping meta for Checkout Blocks.
     *
     * Prefer the persisted Blocks rate choice, then the order shipping line,
     * and fall back to the WC session if needed.
     *
     * @param WC_Order $order Order object.
     *
     * @return array
     */
    private function get_active_blocks_shipping_meta($order) {
        $order_meta = array(
            'delivery_recipient' => '',
            'courier_slug'       => '',
            'rate_id'            => '',
        );

        // The Blocks cart may temporarily mark the first rate as selected
        // during a recalculation. When the JS has persisted the rate the
        // customer actually clicked, resolve its metadata first so the
        // conditional declared-value validation follows that same choice.
        $intended_rate_id = $this->get_persisted_intended_rate_id();
        if ('' !== $intended_rate_id && WC()->session) {
            $session_data = WC()->session->get('shipping_for_package_0');
            if (!empty($session_data['rates']) && is_array($session_data['rates'])) {
                foreach ($session_data['rates'] as $session_rate_id => $rate) {
                    if (!is_a($rate, 'WC_Shipping_Rate')) {
                        continue;
                    }

                    if (
                        !$this->shipping_rate_ids_match($intended_rate_id, $session_rate_id)
                        && !$this->shipping_rate_ids_match($intended_rate_id, $rate->get_id())
                    ) {
                        continue;
                    }

                    $meta_data = $rate->get_meta_data();
                    if (empty($meta_data['delivery_recipient']) && empty($meta_data['courier_slug'])) {
                        continue;
                    }

                    return array(
                        'delivery_recipient' => isset($meta_data['delivery_recipient']) ? (string) $meta_data['delivery_recipient'] : '',
                        'courier_slug'       => isset($meta_data['courier_slug']) ? (string) $meta_data['courier_slug'] : '',
                        'rate_id'            => isset($meta_data['rate_id']) ? (string) $meta_data['rate_id'] : '',
                    );
                }
            }
        }

        if (is_a($order, 'WC_Order')) {
            foreach ($order->get_shipping_methods() as $shipping_method) {
                if (strpos($shipping_method->get_method_id(), 'shipo') !== 0) {
                    continue;
                }

                $delivery_recipient = (string) $shipping_method->get_meta('delivery_recipient');
                $courier_slug       = (string) $shipping_method->get_meta('courier_slug');
                $rate_id            = (string) $shipping_method->get_meta('rate_id');

                // Block Checkout sometimes persists the order shipping line
                // before the rate meta_data has been copied across. When that
                // happens, fall through to the WC session/packages lookup so
                // we can still resolve the recipient flag.
                if ('' !== $delivery_recipient) {
                    return array(
                        'delivery_recipient' => $delivery_recipient,
                        'courier_slug'       => $courier_slug,
                        'rate_id'            => $rate_id,
                    );
                }

                $order_meta = array(
                    'delivery_recipient' => $delivery_recipient,
                    'courier_slug'       => $courier_slug,
                    'rate_id'            => $rate_id,
                );

                break;
            }
        }

        if (WC()->session) {
            $chosen_shipping_methods = WC()->session->get('chosen_shipping_methods', array());
            $shipping_packages       = WC()->session->get('shipping_for_package_0');

            if (!empty($chosen_shipping_methods) && !empty($shipping_packages['rates'][$chosen_shipping_methods[0]])) {
                $rate      = $shipping_packages['rates'][$chosen_shipping_methods[0]];
                $meta_data = is_a($rate, 'WC_Shipping_Rate') ? $rate->get_meta_data() : array();

                $session_meta = array(
                    'delivery_recipient' => isset($meta_data['delivery_recipient']) ? (string) $meta_data['delivery_recipient'] : '',
                    'courier_slug'       => isset($meta_data['courier_slug']) ? (string) $meta_data['courier_slug'] : '',
                    'rate_id'            => isset($meta_data['rate_id']) ? (string) $meta_data['rate_id'] : '',
                );

                if ('' !== $session_meta['delivery_recipient']) {
                    return $session_meta;
                }
            }
        }

        return $order_meta;
    }

    /**
     * Resolve the locker the customer picked from session, transient and
     * customer meta. Used by both the classic and the Blocks checkout.
     *
     * @return array
     */
    private function get_persisted_locker_data() {
        $locker_data_json = '';
        $locker_system_id = '';
        $locker_rate_id   = '';

        if (WC()->session) {
            $locker_data_json = (string) WC()->session->get('shipo_locker_data_json', '');
            $locker_system_id = (string) WC()->session->get('shipo_locker_system_id', '');
            $locker_rate_id   = (string) WC()->session->get('shipo_locker_rate_id', '');
        }

        $transient_key = $this->get_shipo_transient_key();
        if ($transient_key) {
            $checkout_data = get_transient($transient_key);
            if (is_array($checkout_data)) {
                if ('' === $locker_data_json && !empty($checkout_data['shipo_locker_data_json'])) {
                    $locker_data_json = (string) $checkout_data['shipo_locker_data_json'];
                }
                if ('' === $locker_system_id && !empty($checkout_data['shipo_locker_system_id'])) {
                    $locker_system_id = (string) $checkout_data['shipo_locker_system_id'];
                }
                if ('' === $locker_rate_id && !empty($checkout_data['shipo_locker_rate_id'])) {
                    $locker_rate_id = (string) $checkout_data['shipo_locker_rate_id'];
                }
            }
        }

        $customer = WC()->customer;
        if (is_a($customer, 'WC_Customer')) {
            if ('' === $locker_data_json) {
                $locker_data_json = (string) $customer->get_meta('shipo_locker_data_json', true);
            }
            if ('' === $locker_system_id) {
                $locker_system_id = (string) $customer->get_meta('shipo_locker_system_id', true);
            }
            if ('' === $locker_rate_id) {
                $locker_rate_id = (string) $customer->get_meta('shipo_locker_rate_id', true);
            }
        }

        return array(
            'locker_data_json' => $locker_data_json,
            'locker_system_id' => $locker_system_id,
            'locker_rate_id'   => $locker_rate_id,
        );
    }

    /**
     * Compare two shipping rate ids tolerating package prefixes.
     *
     * @param string $a First rate id.
     * @param string $b Second rate id.
     *
     * @return bool
     */
    private function shipping_rate_ids_match($a, $b) {
        $a = (string) $a;
        $b = (string) $b;

        if ('' === $a || '' === $b) {
            return false;
        }

        if ($a === $b) {
            return true;
        }

        $variants_a = $this->get_shipping_rate_id_variants($a);
        $variants_b = $this->get_shipping_rate_id_variants($b);

        foreach ($variants_a as $variant) {
            if (in_array($variant, $variants_b, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate comparable variants for a shipping rate id (drop instance/package prefixes).
     *
     * @param string $rate_id Rate id.
     *
     * @return array
     */
    private function get_shipping_rate_id_variants($rate_id) {
        $rate_id  = (string) $rate_id;
        $variants = array($rate_id);

        if (preg_match('/^\d+:(.+)$/', $rate_id, $matches)) {
            $variants[] = $matches[1];
        }

        // Strip a leading method prefix (e.g. "shipo:1:abc" → "1:abc").
        if (preg_match('/^[a-z][a-z0-9_-]*:(.+)$/i', $rate_id, $matches)) {
            $variants[] = $matches[1];
        }

        $parts = explode(':', $rate_id);
        if (count($parts) > 2) {
            $variants[] = implode(':', array_slice($parts, -2));
        }

        // Last segment alone — the unprefixed Shipo rate id we store in
        // shipping line meta_data['rate_id'].
        if (count($parts) > 1) {
            $variants[] = end($parts);
        }

        return array_values(array_filter(array_unique($variants)));
    }

    public function shipo_process_order($order_id) {
        // Skip if AWB automation is disabled
        $automationAWB = get_option('shipo_automation_awb');
        if($automationAWB == 'no') return;

        // Generate AWB. A failure here must never take the customer's order down with it: the order is already placed and paid for, and the merchant can still generate the AWB from the order screen, where the same exception is shown as a notice. Record it on the order so they know why it is missing.
        try {
            $awb = new Shipo_Order($order_id);
            $awb->generate_awb();
        }
        catch (Exception $exception) {
            $order = wc_get_order($order_id);

            if ($order) {
                $order->add_order_note(
                    /* translators: %s: error message. */
                    sprintf(__('Shipo could not generate the AWB automatically: %s', 'shipo'), $exception->getMessage())
                );
            }
        }
    }

    /**
     * Add custom checkout fields
     */
    public function add_checkout_fields($fields) {
        $fields['billing']['billing_shipo_city'] = array(
            'type'        => 'select',
            'label'       => __('Localitate', 'shipo'),
            'placeholder' => __('Selectează localitatea', 'shipo'),
            'required'    => 'RO' === $this->get_checkout_country('billing'),
            'class'       => array('form-row-last', 'shipo-locality-field'),
            'input_class' => array('shipo-locality-select'),
            'priority'    => 25,
            'options'     => array(
                '' => __('Select county first', 'shipo'),
            ),
            'custom_attributes' => array(
                'data-shipo-locality-select' => 'billing',
                'data-placeholder' => __('Selectează localitatea', 'shipo'),
                'disabled' => 'disabled',
            ),
        );

        $fields['billing']['billing_shipo_city_id'] = array(
            'type'     => 'hidden',
            'default'  => '',
            'priority' => 26
        );
        
        $fields['billing']['billing_shipo_city_sector'] = array(
            'type'        => 'select',
            'label'       => __('Sector', 'shipo'),
            'placeholder' => __('Selectează un sector', 'shipo'),
            'required'    => false,
            'id'          => 'billing_shipo_city_sector',
            'class'       => array('form-row-wide', 'address-field', 'shipo-hidden'),
            'clear'       => true,
            'priority'    => 26,
            'options'     => array(
                '' => __('Selectează un sector', 'shipo'),
                1 => __('Sector 1', 'shipo'),
                2 => __('Sector 2', 'shipo'),
                3 => __('Sector 3', 'shipo'),
                4 => __('Sector 4', 'shipo'),
                5 => __('Sector 5', 'shipo'),
                6 => __('Sector 6', 'shipo')
            )
        );
        
        $fields['billing']['billing_shipo_street'] = array(
            'label'       => __('Address', 'shipo'),
            'placeholder' => __('Enter address', 'shipo'),
            'required'    => true,
            'class'       => array('form-row-wide'),
            'priority'    => 30
        );

        $fields['billing']['billing_shipo_street_number'] = array(
            'label'       => __('Number', 'shipo'),
            'placeholder' => __('Enter number', 'shipo'),
            'required'    => true,
            'class'       => array('form-row-first'),
            'priority'    => 35,
            'maxlength'   => 10
        );

        $fields['billing']['billing_shipo_street_id'] = array(
            'type'     => 'hidden',
            'default'  => '',
            'priority' => 31
        );
        
        $fields['billing']['billing_shipo_coord'] = array(
            'type'     => 'hidden',
            'default'  => '',
            'priority' => 35
        );

        $fields['billing']['billing_phone'] = array(
            'label'       => __('Phone', 'shipo'),
            'placeholder' => __('Phone', 'shipo'),
            'required'    => true,
        );

        $fields['billing']['billing_shipo_building'] = array(
            'label'       => __('Building', 'shipo'),
            'placeholder' => __('Enter building', 'shipo'),
            'required'    => false,
            'class'       => array('form-row-first'),
            'priority'    => 35,
            'maxlength'   => 10
        );

        $fields['billing']['billing_shipo_entrance'] = array(
            'label'       => __('Entrance', 'shipo'),
            'placeholder' => __('Enter entrance', 'shipo'),
            'required'    => false,
            'class'       => array('form-row-last'),
            'priority'    => 36,
            'maxlength'   => 10
        );

        $fields['billing']['billing_shipo_floor'] = array(
            'label'       => __('Floor', 'shipo'),
            'placeholder' => __('Enter floor', 'shipo'),
            'required'    => false,
            'class'       => array('form-row-first'),
            'priority'    => 37,
            'maxlength'   => 10
        );

        $fields['billing']['billing_shipo_apartment'] = array(
            'label'       => __('Apartment', 'shipo'),
            'placeholder' => __('Enter apartment', 'shipo'),
            'required'    => false,
            'class'       => array('form-row-last'),
            'priority'    => 38,
            'maxlength'   => 10
        );


        // Set shipping fields for different ship address
        $fields['shipping']['shipping_shipo_city'] = array(
            'type'        => 'select',
            'label'       => __('Localitate', 'shipo'),
            'placeholder' => __('Selectează localitatea', 'shipo'),
            'required'    => 'RO' === $this->get_checkout_country('shipping'),
            'class'       => array('form-row-last', 'shipo-locality-field'),
            'input_class' => array('shipo-locality-select'),
            'priority'    => 25,
            'options'     => array(
                '' => __('Select county first', 'shipo'),
            ),
            'custom_attributes' => array(
                'data-shipo-locality-select' => 'shipping',
                'data-placeholder' => __('Selectează localitatea', 'shipo'),
                'disabled' => 'disabled',
            ),
        );

        $fields['shipping']['shipping_shipo_city_id'] = array(
            'type'     => 'hidden',
            'default'  => '',
            'priority' => 26
        );

        $fields['shipping']['shipping_shipo_city_sector'] = array(
            'type'        => 'select',
            'label'       => __('Sector', 'shipo'),
            'placeholder' => __('Selectează un sector', 'shipo'),
            'required'    => false,
            'id'          => 'shipping_shipo_city_sector',
            'class'       => array('form-row-wide', 'address-field', 'shipo-hidden'),
            'clear'       => true,
            'priority'    => 26,
            'options'     => array(
                '' => __('Selectează un sector', 'shipo'),
                1 => __('Sector 1', 'shipo'),
                2 => __('Sector 2', 'shipo'),
                3 => __('Sector 3', 'shipo'),
                4 => __('Sector 4', 'shipo'),
                5 => __('Sector 5', 'shipo'),
                6 => __('Sector 6', 'shipo')
            )
        );
        
        $fields['shipping']['shipping_shipo_street'] = array(
            'label'       => __('Street', 'shipo'),
            'placeholder' => __('Enter street', 'shipo'),
            'required'    => true,
            'class'       => array('form-row-wide'),
            'priority'    => 30
        );

        $fields['shipping']['shipping_shipo_street_number'] = array(
            'label'       => __('Street number', 'shipo'),
            'placeholder' => __('Enter street number', 'shipo'),
            'required'    => true,
            'class'       => array('form-row-first'),
            'priority'    => 35,
            'maxlength'   => 10
        );

        $fields['shipping']['shipping_shipo_building'] = array(
            'label'       => __('Building', 'shipo'),
            'placeholder' => __('Enter building', 'shipo'),
            'required'    => false,
            'class'       => array('form-row-first'),
            'priority'    => 36,
            'maxlength'   => 10
        );

        $fields['shipping']['shipping_shipo_entrance'] = array(
            'label'       => __('Entrance', 'shipo'),
            'placeholder' => __('Enter entrance', 'shipo'),
            'required'    => false,
            'class'       => array('form-row-last'),
            'priority'    => 37,
            'maxlength'   => 10
        );

        $fields['shipping']['shipping_shipo_floor'] = array(
            'label'       => __('Floor', 'shipo'),
            'placeholder' => __('Enter floor', 'shipo'),
            'required'    => false,
            'class'       => array('form-row-first'),
            'priority'    => 38,
            'maxlength'   => 10
        );

        $fields['shipping']['shipping_shipo_apartment'] = array(
            'label'       => __('Apartment', 'shipo'),
            'placeholder' => __('Enter apartment', 'shipo'),
            'required'    => false,
            'class'       => array('form-row-last'),
            'priority'    => 39,
            'maxlength'   => 10
        );

        $fields['shipping']['shipping_shipo_street_id'] = array(
            'type'     => 'hidden',
            'default'  => '',
            'priority' => 31
        );
        
        $fields['shipping']['shipping_shipo_coord'] = array(
            'type'     => 'hidden',
            'default'  => '',
            'priority' => 35
        );

        $fields['shipping']['shipping_phone'] = array(
            'label'       => __('Phone', 'shipo'),
            'placeholder' => __('Phone', 'shipo'),
            'required'    => true,
        );

        // Visibility and required state are controlled after WooCommerce has
        // rendered the selected rate/payment method. Keeping the native field
        // optional avoids validating it for every other carrier/payment pair.
        $fields['order']['shipo_declared_value'] = array(
            'type'              => 'text',
            'label'             => __('Parcel insurance – Declared value (RON)', 'shipo'),
            'placeholder'       => __('Minimum 20 RON', 'shipo'),
            'required'          => false,
            'default'           => Shipo_Insurance::get_session_declared_value() ?: Shipo_Insurance::DEFAULT_DECLARED_VALUE,
            'class'             => array('form-row-wide', 'shipo-declared-value-field', 'shipo-hidden'),
            'priority'          => 20,
            'custom_attributes' => array(
                'inputmode' => 'decimal',
                'pattern'   => '^\\d+(?:[.,]\\d{1,2})?$',
            ),
        );
        
        return $fields;
    }

    /**
     * Apply Shipo address data to the order.
     *
     * @param WC_Order $order   Order object.
     * @param array    $payload Address payload.
     *
     * @return void
     */
    private function apply_shipo_address_data_to_order($order, $payload) {
        $billing_shipo_city          = isset($payload['billing_shipo_city']) ? sanitize_text_field($payload['billing_shipo_city']) : '';
        $billing_shipo_city_id       = isset($payload['billing_shipo_city_id']) ? sanitize_text_field($payload['billing_shipo_city_id']) : '';
        $billing_shipo_city_sector   = isset($payload['billing_shipo_city_sector']) ? sanitize_text_field($payload['billing_shipo_city_sector']) : '';
        $billing_shipo_street        = isset($payload['billing_shipo_street']) ? sanitize_text_field($payload['billing_shipo_street']) : '';
        $billing_shipo_street_number = isset($payload['billing_shipo_street_number']) ? sanitize_text_field($payload['billing_shipo_street_number']) : '';
        $billing_country             = isset($payload['billing_country']) ? sanitize_text_field($payload['billing_country']) : 'RO';

        $shipping_shipo_city          = isset($payload['shipping_shipo_city']) ? sanitize_text_field($payload['shipping_shipo_city']) : '';
        $shipping_shipo_city_id       = isset($payload['shipping_shipo_city_id']) ? sanitize_text_field($payload['shipping_shipo_city_id']) : '';
        $shipping_shipo_city_sector   = isset($payload['shipping_shipo_city_sector']) ? sanitize_text_field($payload['shipping_shipo_city_sector']) : '';
        $shipping_shipo_street        = isset($payload['shipping_shipo_street']) ? sanitize_text_field($payload['shipping_shipo_street']) : '';
        $shipping_shipo_street_number = isset($payload['shipping_shipo_street_number']) ? sanitize_text_field($payload['shipping_shipo_street_number']) : '';
        $shipping_country             = isset($payload['shipping_country']) ? sanitize_text_field($payload['shipping_country']) : 'RO';

        $shipping_city   = !empty($shipping_shipo_city) ? $shipping_shipo_city : $billing_shipo_city;
        $shipping_street = !empty($shipping_shipo_street) ? $shipping_shipo_street : $billing_shipo_street;
        $shipping_number = !empty($shipping_shipo_street_number) ? $shipping_shipo_street_number : $billing_shipo_street_number;
        $billing_is_bucharest = 'RO' === $billing_country && $this->is_bucharest_city($billing_shipo_city, '');
        $shipping_is_bucharest = 'RO' === $shipping_country && $this->is_bucharest_city($shipping_city, '');

        if (!$billing_is_bucharest) {
            $billing_shipo_city_sector = '';
        }

        if (!$shipping_is_bucharest) {
            $shipping_shipo_city_sector = '';
        }

        $shipping_sector_for_order = $shipping_is_bucharest
            ? ('' !== $shipping_shipo_city_sector ? $shipping_shipo_city_sector : ($billing_is_bucharest ? $billing_shipo_city_sector : ''))
            : '';

        // Project into WooCommerce independently of the courier metadata below.
        // Blocks supplies native lines; Classic supplies its normalized lines.
        $native_payload = $payload;
        $native_payload['shipping_shipo_city'] = $shipping_city;
        $native_payload['shipping_shipo_street'] = $shipping_street;
        $native_payload['shipping_shipo_street_number'] = $shipping_number;
        $native_payload['shipping_shipo_city_sector'] = $shipping_sector_for_order;
        foreach (array('billing', 'shipping') as $scope) {
            $country = 'billing' === $scope ? $billing_country : $shipping_country;
            $city = $native_payload[$scope . '_shipo_city'] ?? '';
            $sector = $native_payload[$scope . '_shipo_city_sector'] ?? '';
            if ('' !== $city) {
                $order->{'set_' . $scope . '_city'}($this->get_native_checkout_city($city, $sector, $country));
            }
            if ('' !== $country) {
                $order->{'set_' . $scope . '_country'}($country);
            }
            $state = $payload[$scope . '_state'] ?? '';
            if ('RO' === $country && '' !== $city) {
                $location = $this->extract_city_and_county($city);
                $state = $this->get_romanian_state_code($location['county']) ?: $state;
            }
            if ('' !== $state || array_key_exists($scope . '_state', $payload)) {
                $order->{'set_' . $scope . '_state'}($state);
            }

            $lines = $this->get_classic_address_lines($native_payload, $scope);
            foreach (array('address_1', 'address_2') as $field) {
                $key = $scope . '_' . $field;
                if (array_key_exists($key, $payload)) {
                    $order->{'set_' . $key}(sanitize_text_field($payload[$key]));
                } elseif ('' !== ($native_payload[$scope . '_shipo_street'] ?? '')) {
                    $order->{'set_' . $key}($lines[$field]);
                }
            }
            if (array_key_exists($scope . '_postcode', $payload)) {
                $postcode = sanitize_text_field($payload[$scope . '_postcode']);
                $order->{'set_' . $scope . '_postcode'}($postcode);
                if ('shipping' === $scope) {
                    // A new checkout payload replaces any previous locker
                    // snapshot before the current pickup point is applied.
                    $order->delete_meta_data('_shipping_shipo_postcode');
                }
            }
        }

        $billing_shipo_street_id     = isset($payload['billing_shipo_street_id']) ? sanitize_text_field($payload['billing_shipo_street_id']) : '';
        $shipping_shipo_street_id    = isset($payload['shipping_shipo_street_id']) ? sanitize_text_field($payload['shipping_shipo_street_id']) : '';

        $order->update_meta_data('_billing_shipo_city', $billing_shipo_city);
        $order->update_meta_data('_billing_shipo_city_id', $billing_shipo_city_id);
        $order->update_meta_data('_billing_shipo_city_sector', $billing_shipo_city_sector);
        $order->update_meta_data('_billing_shipo_street', $billing_shipo_street);
        $order->update_meta_data('_billing_shipo_street_id', $billing_shipo_street_id);
        $order->update_meta_data('_billing_shipo_street_number', $billing_shipo_street_number);
        $order->update_meta_data('_billing_shipo_building', isset($payload['billing_shipo_building']) ? sanitize_text_field($payload['billing_shipo_building']) : '');
        $order->update_meta_data('_billing_shipo_entrance', isset($payload['billing_shipo_entrance']) ? sanitize_text_field($payload['billing_shipo_entrance']) : '');
        $order->update_meta_data('_billing_shipo_floor', isset($payload['billing_shipo_floor']) ? sanitize_text_field($payload['billing_shipo_floor']) : '');
        $order->update_meta_data('_billing_shipo_apartment', isset($payload['billing_shipo_apartment']) ? sanitize_text_field($payload['billing_shipo_apartment']) : '');

        $order->update_meta_data('_shipping_shipo_city', $shipping_city);
        $order->update_meta_data('_shipping_shipo_city_id', '' !== $shipping_shipo_city_id ? $shipping_shipo_city_id : $billing_shipo_city_id);
        $order->update_meta_data('_shipping_shipo_city_sector', $shipping_sector_for_order);
        $order->update_meta_data('_shipping_shipo_street', $shipping_street);
        $order->update_meta_data('_shipping_shipo_street_id', '' !== $shipping_shipo_street_id ? $shipping_shipo_street_id : $billing_shipo_street_id);
        $order->update_meta_data('_shipping_shipo_street_number', $shipping_number);
        $order->update_meta_data('_shipping_shipo_building', isset($payload['shipping_shipo_building']) ? sanitize_text_field($payload['shipping_shipo_building']) : '');
        $order->update_meta_data('_shipping_shipo_entrance', isset($payload['shipping_shipo_entrance']) ? sanitize_text_field($payload['shipping_shipo_entrance']) : '');
        $order->update_meta_data('_shipping_shipo_floor', isset($payload['shipping_shipo_floor']) ? sanitize_text_field($payload['shipping_shipo_floor']) : '');
        $order->update_meta_data('_shipping_shipo_apartment', isset($payload['shipping_shipo_apartment']) ? sanitize_text_field($payload['shipping_shipo_apartment']) : '');
        $order->update_meta_data('_shipo_address_id', get_option('shipo_sender_address'));
    }

    /**
     * Include the saved Bucuresti sector in WooCommerce's displayed order address.
     *
     * @param array    $address Standard WooCommerce address fields.
     * @param WC_Order $order   Order being formatted.
     * @return array
     */
    public function add_billing_sector_to_formatted_address($address, $order) {
        return $this->add_sector_to_formatted_address($address, $order, 'billing');
    }

    /**
     * @param array    $address Standard WooCommerce address fields.
     * @param WC_Order $order   Order being formatted.
     * @return array
     */
    public function add_shipping_sector_to_formatted_address($address, $order) {
        return $this->add_sector_to_formatted_address($address, $order, 'shipping');
    }

    /**
     * Add the sector to the displayed city without changing the stored city.
     *
     * @param array    $address Standard WooCommerce address fields.
     * @param WC_Order $order   Order being formatted.
     * @param string   $scope   Billing or shipping.
     * @return array
     */
    private function add_sector_to_formatted_address($address, $order, $scope) {
        if (!is_array($address) || !is_a($order, 'WC_Order') || empty($address['city'])) {
            return $address;
        }

        $sector = (string) $order->get_meta('_' . $scope . '_shipo_city_sector');

        if (
            !in_array($sector, array('1', '2', '3', '4', '5', '6'), true) ||
            !$this->is_bucharest_city($address['city'], '') ||
            preg_match('/\bsector(?:ul)?\s*[1-6]\b/ui', $address['city'])
        ) {
            return $address;
        }

        $address['city'] .= ', ' . sprintf(
            /* translators: %d: Bucharest sector number. */
            __('Sector %d', 'shipo'),
            (int) $sector
        );

        return $address;
    }

    /**
     * Match the separate Sector row that Blocks adds below order addresses.
     *
     * @param string   $scope Billing or shipping.
     * @param WC_Order $order Order displayed on the thank-you/account page.
     * @return void
     */
    public function display_classic_sector_in_order_address($scope, $order) {
        if (
            !in_array($scope, array('billing', 'shipping'), true) ||
            !is_a($order, 'WC_Order') ||
            'store-api' === $order->get_created_via()
        ) {
            return;
        }

        $city = 'billing' === $scope ? $order->get_billing_city() : $order->get_shipping_city();
        $sector = (string) $order->get_meta('_' . $scope . '_shipo_city_sector');

        if (
            !$this->is_bucharest_city($city, '') ||
            !in_array($sector, array('1', '2', '3', '4', '5', '6'), true)
        ) {
            return;
        }

        echo '<dl class="wc-block-components-additional-fields-list">';
        echo '<dt>' . esc_html__('Sector', 'shipo') . '</dt>';
        echo '<dd>' . esc_html(sprintf(
            /* translators: %d: Bucharest sector number. */
            __('Sector %d', 'shipo'),
            (int) $sector
        )) . '</dd>';
        echo '</dl>';
    }

    /**
     * Sync a Store API address payload into the customer Shipo meta/session.
     *
     * @param WC_Customer $customer Customer object.
     * @param string      $scope    billing|shipping.
     * @param array       $address  Address payload.
     *
     * @return void
     */
    private function sync_store_api_address_to_shipo_meta($customer, $scope, $address) {
        $city    = array_key_exists('city', $address) ? sanitize_text_field($address['city']) : null;
        $street  = array_key_exists('address_1', $address) ? sanitize_text_field($address['address_1']) : null;
        $is_romanian = !isset($address['country']) || 'RO' === $address['country'];

        // Helper that only writes meta when the value would actually change.
        // Avoids needlessly marking the customer as dirty, which would cause
        // WC to recalculate shipping mid-request and reset chosen_shipping_methods.
        $write_meta = function ($key, $value) use ($customer) {
            $current = (string) $customer->get_meta($key, true);
            if ('' === $value) {
                if ('' !== $current) {
                    $customer->delete_meta_data($key);
                }
                return;
            }
            if ($current === (string) $value) {
                return;
            }
            $customer->update_meta_data($key, $value);
        };

        if (null !== $city) {
            $previous_city = $customer->get_meta($scope . '_shipo_city', true);
            $previous_city_id = $customer->get_meta($scope . '_shipo_city_id', true);
            $recent_shipo_city = WC()->session ? WC()->session->get('shipo_city') : '';
            $recent_shipo_update = WC()->session ? (int) WC()->session->get('shipo_address_updated_at') : 0;
            $incoming_city_matches_selection = $this->native_city_matches_selected_locality($previous_city_id, $city, $previous_city);

            // Keep the canonical city label and its Shipo ID when Blocks sends
            // the same locality in its short native format. This is not a
            // stale update; it is the expected representation difference
            // between the native address field and the catalog.
            if (
                $is_romanian &&
                (
                    $incoming_city_matches_selection ||
                    (
                        $recent_shipo_city !== ''
                        && $city !== $recent_shipo_city
                        && $recent_shipo_update > 0
                        && time() - $recent_shipo_update < 10
                    )
                )
            ) {
                // Do not return from the whole method: the same Store API
                // request may still contain a genuine street change.
                $city = null;
            }

            if (null === $city) {
                // The native city is semantically identical to the selected
                // catalog locality (or is a short-lived stale snapshot).
                // Keep the existing Shipo city metadata intact.
            } elseif ($city === '') {
                $write_meta($scope . '_shipo_city', '');
                $write_meta($scope . '_shipo_city_id', '');
                $write_meta($scope . '_shipo_coord', '');
                if (WC()->session) {
                    WC()->session->set('shipo_city', '');
                    WC()->session->set('shipo_city_id', '');
                }
            } else {
                $write_meta($scope . '_shipo_city', $city);
                if (WC()->session && (string) WC()->session->get('shipo_city') !== (string) $city) {
                    WC()->session->set('shipo_city', $city);
                }

                if (!$is_romanian || (!empty($previous_city) && $previous_city !== $city)) {
                    $write_meta($scope . '_shipo_city_id', '');
                    $write_meta($scope . '_shipo_coord', '');
                    if (WC()->session) {
                        WC()->session->set('shipo_city_id', '');
                    }
                }
            }
        }

        if (null !== $street) {
            $previous_street = $customer->get_meta($scope . '_shipo_street', true);

            if ('' === $street) {
                $write_meta($scope . '_shipo_street', '');
                $write_meta($scope . '_shipo_street_id', '');
                if (WC()->session) {
                    WC()->session->set('shipo_street', '');
                    WC()->session->set('shipo_street_id', '');
                }
            } else {
                $write_meta($scope . '_shipo_street', $street);
                if (WC()->session && (string) WC()->session->get('shipo_street') !== (string) $street) {
                    WC()->session->set('shipo_street', $street);
                }

                if (!empty($previous_street) && $previous_street !== $street) {
                    $write_meta($scope . '_shipo_street_id', '');
                    if (WC()->session) {
                        WC()->session->set('shipo_street_id', '');
                    }
                }
            }
        }
    }

    /**
     * Build a Blocks checkout payload matching the classic order meta structure.
     *
     * @param WC_Order        $order   Order object.
     * @param WP_REST_Request $request Store API request, when available.
     *
     * @return array
     */
    private function get_block_checkout_payload($order, $request = null) {
        $customer = WC()->customer;
        $session  = WC()->session;
        $billing_address = is_a($request, 'WP_REST_Request') ? $request->get_param('billing_address') : null;
        $shipping_address = is_a($request, 'WP_REST_Request') ? $request->get_param('shipping_address') : null;

        // The Store API request is the source of truth for the checkout that
        // is being placed. Customer meta is only a fallback for older Blocks
        // versions that do not send an address payload in this hook.
        $get_request_address_value = function ($address, $key, $fallback) {
            if (is_array($address) && array_key_exists($key, $address)) {
                return sanitize_text_field($address[$key]);
            }

            return $fallback;
        };

        // Read from session (may work for logged-in users).
        $checkout_data = $session ? $session->get('shipo_checkout_data', array()) : array();

        // Merge in transient data (works reliably for both guests and logged-in).
        $transient_key = $this->get_shipo_transient_key();
        if ($transient_key) {
            $transient_data = get_transient($transient_key);
            if (is_array($transient_data)) {
                foreach ($transient_data as $k => $v) {
                    if (!empty($v) && empty($checkout_data[$k])) {
                        $checkout_data[$k] = $v;
                    }
                }
            }
        }

        $billing_shipo_city          = $get_request_address_value($billing_address, 'city', $this->get_customer_meta_value($customer, 'billing_shipo_city', $order->get_billing_city()));
        $billing_shipo_city_id       = $this->get_checkout_value($customer, $checkout_data, 'billing_shipo_city_id');
        $billing_shipo_city_sector   = $get_request_address_value($billing_address, 'shipo/city_sector', $this->get_blocks_address_field_value($customer, 'billing', 'shipo/city_sector'));
        $billing_shipo_street        = $get_request_address_value($billing_address, 'address_1', $this->get_customer_meta_value($customer, 'billing_shipo_street', $order->get_billing_address_1()));
        $billing_shipo_street_id     = '';
        $billing_shipo_street_number = '';

        $shipping_shipo_city          = $get_request_address_value($shipping_address, 'city', $this->get_customer_meta_value($customer, 'shipping_shipo_city', $order->get_shipping_city()));
        $shipping_shipo_city_id       = $this->get_checkout_value($customer, $checkout_data, 'shipping_shipo_city_id');
        $shipping_shipo_city_sector   = $get_request_address_value($shipping_address, 'shipo/city_sector', $this->get_blocks_address_field_value($customer, 'shipping', 'shipo/city_sector'));
        $shipping_shipo_street        = $get_request_address_value($shipping_address, 'address_1', $this->get_customer_meta_value($customer, 'shipping_shipo_street', $order->get_shipping_address_1()));
        $shipping_shipo_street_id     = '';
        $shipping_shipo_street_number = '';

        $billing_state = $get_request_address_value($billing_address, 'state', $order->get_billing_state());
        $shipping_state = $get_request_address_value($shipping_address, 'state', $order->get_shipping_state());
        $billing_country = $get_request_address_value($billing_address, 'country', $order->get_billing_country());
        $shipping_country = $get_request_address_value($shipping_address, 'country', $order->get_shipping_country());

        if ('RO' !== $billing_country) {
            $billing_shipo_city_id = '';
            $billing_shipo_city_sector = '';
        }
        if ('RO' !== $shipping_country) {
            $shipping_shipo_city_id = '';
            $shipping_shipo_city_sector = '';
        }

        $billing_locality = 'RO' === $billing_country ? $this->resolve_block_selected_locality($billing_shipo_city_id, $billing_shipo_city, $billing_state) : false;
        $shipping_locality = 'RO' === $shipping_country ? $this->resolve_block_selected_locality($shipping_shipo_city_id, $shipping_shipo_city, $shipping_state) : false;

        // When billing uses the shipping address, Blocks can keep a stale
        // billing ID while the visible shipping selector has already saved the
        // new one. Reuse the counterpart only when its catalog ID also proves
        // that the two city values name the same locality; separate addresses
        // are never overwritten or guessed.
        if (
            'RO' === $billing_country &&
            false === $billing_locality &&
            false !== $shipping_locality &&
            $this->native_city_matches_selected_locality($shipping_locality['id'], $billing_shipo_city, $shipping_locality['label'])
        ) {
            $billing_locality = $shipping_locality;
        }

        if (
            'RO' === $shipping_country &&
            false === $shipping_locality &&
            false !== $billing_locality &&
            $this->native_city_matches_selected_locality($billing_locality['id'], $shipping_shipo_city, $billing_locality['label'])
        ) {
            $shipping_locality = $billing_locality;
        }

        if (false !== $billing_locality) {
            $billing_shipo_city = $billing_locality['label'];
            $billing_shipo_city_id = $billing_locality['id'];
        }

        if (false !== $shipping_locality) {
            $shipping_shipo_city = $shipping_locality['label'];
            $shipping_shipo_city_id = $shipping_locality['id'];
        }

        return array(
            'billing_shipo_city'           => $billing_shipo_city,
            'billing_shipo_city_id'        => $billing_shipo_city_id,
            'billing_shipo_city_sector'    => $billing_shipo_city_sector,
            'billing_shipo_street'         => $billing_shipo_street,
            'billing_shipo_street_id'      => $billing_shipo_street_id,
            'billing_shipo_street_number'  => $billing_shipo_street_number,
            'billing_country'              => $billing_country,
            'billing_state'                => $billing_state,
            'billing_postcode'             => $get_request_address_value($billing_address, 'postcode', $order->get_billing_postcode()),
            'billing_address_1'            => $billing_shipo_street,
            'billing_address_2'            => $get_request_address_value($billing_address, 'address_2', $order->get_billing_address_2()),
            'shipping_shipo_city'          => $shipping_shipo_city,
            'shipping_shipo_city_id'       => $shipping_shipo_city_id,
            'shipping_shipo_city_sector'   => $shipping_shipo_city_sector,
            'shipping_shipo_street'        => $shipping_shipo_street,
            'shipping_shipo_street_id'     => $shipping_shipo_street_id,
            'shipping_shipo_street_number' => $shipping_shipo_street_number,
            'shipping_country'             => $shipping_country,
            'shipping_state'               => $shipping_state,
            'shipping_postcode'            => $get_request_address_value($shipping_address, 'postcode', $order->get_shipping_postcode()),
            'shipping_address_1'           => $shipping_shipo_street,
            'shipping_address_2'           => $get_request_address_value($shipping_address, 'address_2', $order->get_shipping_address_2()),
        );
    }

    /**
     * Get a customer meta value with fallback.
     *
     * @param WC_Customer|null $customer Customer object.
     * @param string           $key      Meta key.
     * @param string           $fallback Fallback value.
     *
     * @return string
     */
    private function get_customer_meta_value($customer, $key, $fallback = '') {
        if (!is_a($customer, 'WC_Customer')) {
            return $fallback;
        }

        $value = $customer->get_meta($key, true);
        return '' !== $value ? $value : $fallback;
    }

    /**
     * Get a checkout value using a three-tier lookup:
     *   1. captured_checkout_ids  – in-memory snapshot taken at priority 5,
     *      before sync_store_api_address_to_shipo_meta can clear anything.
     *   2. shipo_checkout_data    – dedicated session key written by the
     *      set-checkout-address REST endpoint (cross-request persistence).
     *   3. customer meta          – standard WC customer meta (may have been
     *      cleared by the sync method by the time we read it).
     *
     * @param WC_Customer|null $customer      Customer object.
     * @param array            $checkout_data Dedicated session checkout data.
     * @param string           $key           Data key (e.g. billing_shipo_city_id).
     *
     * @return string
     */
    private function get_checkout_value($customer, $checkout_data, $key) {
        // 1. In-memory capture (same PHP request, most reliable).
        if (!empty($this->captured_checkout_ids[$key])) {
            return $this->captured_checkout_ids[$key];
        }

        // 2. Dedicated session store (cross-request, not cleared by sync).
        if (!empty($checkout_data[$key])) {
            return $checkout_data[$key];
        }

        // 3. Customer meta (may already be cleared).
        return $this->get_customer_meta_value($customer, $key);
    }

    /**
     * Build a transient key for storing Shipo checkout IDs.
     *
     * Uses the WC session customer_id which is consistent across requests
     * for both logged-in users (user ID) and guests (cookie-based hash).
     *
     * @return string|false Transient key, or false if unavailable.
     */
    private function get_shipo_transient_key() {
        // Try logged-in user first.
        $user_id = get_current_user_id();
        if ($user_id > 0) {
            return 'shipo_co_' . $user_id;
        }

        // For guests, derive key from the WC session cookie.
        if (WC()->session && method_exists(WC()->session, 'get_customer_id')) {
            $customer_id = WC()->session->get_customer_id();
            if (!empty($customer_id)) {
                return 'shipo_co_' . substr(md5($customer_id), 0, 20);
            }
        }

        return false;
    }

    /**
     * Get an additional Blocks address field value from the customer object.
     *
     * @param WC_Customer|null $customer Customer object.
     * @param string           $group    billing|shipping.
     * @param string           $field_id Field identifier.
     *
     * @return string
     */
    private function get_blocks_address_field_value($customer, $group, $field_id) {
        if (!is_a($customer, 'WC_Customer')) {
            return '';
        }

        return $customer->get_meta('_wc_' . $group . '/' . $field_id, true);
    }

    /**
     * Get the declared value from the Blocks request before falling back to
     * the value WooCommerce has already persisted on the draft order.
     *
     * @param WC_Order        $order   Draft order.
     * @param WP_REST_Request $request Store API request.
     * @return string
     */
    private function get_block_declared_value($order, $request) {
        $additional_fields = $request->get_param('additional_fields');
        if (is_array($additional_fields) && array_key_exists('shipo/declared_value', $additional_fields)) {
            return sanitize_text_field($additional_fields['shipo/declared_value']);
        }

        if (is_a($order, 'WC_Order')) {
            $order_value = $order->get_meta('_wc_other/shipo/declared_value', true);
            if ('' !== (string) $order_value) {
                return (string) $order_value;
            }
        }

        // The Blocks JS persists a valid value to the WC session before it
        // requests a shipping refresh. This fallback covers WC versions that
        // save additional order fields after this checkout hook runs.
        $session_value = Shipo_Insurance::get_session_declared_value();
        return false === $session_value ? '' : $session_value;
    }

    /**
     * Resolve the payment method from the Store API request/draft order.
     *
     * @param WC_Order        $order   Draft order.
     * @param WP_REST_Request $request Store API request.
     * @return string
     */
    private function get_block_payment_method($order, $request) {
        $payment_method = $request->get_param('payment_method');
        if (is_string($payment_method) && '' !== $payment_method) {
            return sanitize_key($payment_method);
        }

        return is_a($order, 'WC_Order') ? (string) $order->get_payment_method() : '';
    }

    /**
     * Persist a declared value only for a validated Romanian Post COD order.
     *
     * @param WC_Order $order          WooCommerce order.
     * @param mixed    $declared_value Raw value from the checkout request.
     * @param string   $payment_method Payment method fallback during creation.
     * @return bool Whether a value was persisted.
     */
    private function save_declared_value_to_order($order, $declared_value, $payment_method = '') {
        if (!is_a($order, 'WC_Order')) {
            return false;
        }

        if (!Shipo_Insurance::order_requires_declared_value($order, $payment_method)) {
            $order->delete_meta_data(Shipo_Insurance::DECLARED_VALUE_META_KEY);
            return false;
        }

        if ('' !== Shipo_Insurance::get_declared_value_error($declared_value)) {
            $order->delete_meta_data(Shipo_Insurance::DECLARED_VALUE_META_KEY);
            return false;
        }

        $order->update_meta_data(
            Shipo_Insurance::DECLARED_VALUE_META_KEY,
            Shipo_Insurance::normalize_declared_value($declared_value)
        );

        return true;
    }

    /**
     * Validate the conditional declared-value field in classic checkout.
     *
     * @param array    $data   Sanitized checkout data.
     * @param WP_Error $errors Checkout validation errors.
     * @return void
     */
    public function validate_declared_value_checkout($data, $errors) {
        $payment_method = isset($data['payment_method']) ? sanitize_key($data['payment_method']) : '';
        if (!Shipo_Insurance::selected_checkout_requires_declared_value($payment_method)) {
            return;
        }

        $declared_value = isset($data['shipo_declared_value']) ? $data['shipo_declared_value'] : '';
        $error = Shipo_Insurance::get_declared_value_error($declared_value);

        if ('' !== $error && is_a($errors, 'WP_Error')) {
            $errors->add('shipo_declared_value', $error);
        }
    }

    /**
     * Validate our custom fields during checkout
     */
    public function validate_checkout_fields() {

        // First, determine which nonce to check based on the context
        $nonce_verified = false;
        
        // Checkout nonce verification
        if (isset($_POST['woocommerce-process-checkout-nonce'])) {
            $nonce_verified = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['woocommerce-process-checkout-nonce'])),
                'woocommerce-process_checkout'
            );
        } 
        // Order pay nonce verification
        elseif (isset($_POST['_wpnonce']) && isset($_POST['woocommerce_pay'])) {
            $nonce_verified = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['_wpnonce'])),
                'woocommerce-pay'
            );
        }

        // If no valid nonce, exit (but we don't want to die since this might be called internally)
        if (!$nonce_verified) {
            return;
        }


        $billing_city_id = isset($_POST['billing_shipo_city_id']) ? sanitize_text_field(wp_unslash($_POST['billing_shipo_city_id'])) : '';
        $billing_city = isset($_POST['billing_shipo_city']) ? sanitize_text_field(wp_unslash($_POST['billing_shipo_city'])) : '';
        $billing_state = isset($_POST['billing_state']) ? sanitize_text_field(wp_unslash($_POST['billing_state'])) : '';
        $valid_sectors = array('1', '2', '3', '4', '5', '6');

        if ('RO' === $this->get_checkout_country('billing') && false === $this->resolve_selected_locality($billing_city_id, $billing_city, $billing_state)) {
            wc_add_notice(__('Selectează o localitate validă din listă.', 'shipo'), 'error');
        }

        if ('RO' === $this->get_checkout_country('billing') && $this->is_bucharest_city($billing_city, $billing_city_id)) {
            $billing_sector = isset($_POST['billing_shipo_city_sector']) ? sanitize_text_field(wp_unslash($_POST['billing_shipo_city_sector'])) : '';
            if (!in_array($billing_sector, $valid_sectors, true)) {
                wc_add_notice(__('Selectează un sector pentru București.', 'shipo'), 'error');
            }
        }
        
        if (empty($_POST['billing_shipo_street'])) {
            wc_add_notice(__('Select a street.', 'shipo'), 'error');
        }

        if (empty($_POST['billing_shipo_street_number'])) {
            wc_add_notice(__('Add the street number.', 'shipo'), 'error');
        }

        if (!empty($_POST['ship_to_different_address'])) {
            $shipping_city_id = isset($_POST['shipping_shipo_city_id']) ? sanitize_text_field(wp_unslash($_POST['shipping_shipo_city_id'])) : '';
            $shipping_city = isset($_POST['shipping_shipo_city']) ? sanitize_text_field(wp_unslash($_POST['shipping_shipo_city'])) : '';
            $shipping_state = isset($_POST['shipping_state']) ? sanitize_text_field(wp_unslash($_POST['shipping_state'])) : '';

            if ('RO' === $this->get_checkout_country('shipping') && false === $this->resolve_selected_locality($shipping_city_id, $shipping_city, $shipping_state)) {
                wc_add_notice(__('Selectează o localitate de livrare validă din listă.', 'shipo'), 'error');
            }

            if ('RO' === $this->get_checkout_country('shipping') && $this->is_bucharest_city($shipping_city, $shipping_city_id)) {
                $shipping_sector = isset($_POST['shipping_shipo_city_sector']) ? sanitize_text_field(wp_unslash($_POST['shipping_shipo_city_sector'])) : '';
                if (!in_array($shipping_sector, $valid_sectors, true)) {
                    wc_add_notice(__('Selectează un sector de livrare pentru București.', 'shipo'), 'error');
                }
            }

            if (empty($_POST['shipping_shipo_street'])) {
                wc_add_notice(__('Select a street.', 'shipo'), 'error');
            }

            if (empty($_POST['shipping_shipo_street_number'])) {
                wc_add_notice(__('Add the street number.', 'shipo'), 'error');
            }
        }
    }
    
    /**
     * Record the Classic Checkout rate before WooCommerce rebuilds rates.
     *
     * `woocommerce_checkout_update_order_review` runs before WooCommerce
     * recalculates shipping. The submitted rate ID still points to the
     * current cached package here, so we can save its service identity and
     * later match it to the fresh Shipo quote in `restore_shipping_rate()`.
     *
     * @param array $posted_data Parsed Classic Checkout form data.
     *
     * @return void
     */
    private function capture_classic_shipping_rate_intent($posted_data) {
        if (!WC()->session || empty($posted_data['shipping_method']) || !is_array($posted_data['shipping_method'])) {
            return;
        }

        // Shipo uses one shipping package on checkout. Do not overwrite an
        // existing intent if the request does not include its package.
        if (!isset($posted_data['shipping_method'][0])) {
            return;
        }

        $requested_rate_value = $posted_data['shipping_method'][0];
        if (!is_scalar($requested_rate_value)) {
            return;
        }

        $requested_rate_id = sanitize_text_field((string) $requested_rate_value);
        $shipping_package  = WC()->session->get('shipping_for_package_0');

        if ($requested_rate_id === '' || empty($shipping_package['rates']) || !is_array($shipping_package['rates'])) {
            return;
        }

        $selected_rate = null;
        foreach ($shipping_package['rates'] as $rate_key => $rate) {
            if (!is_a($rate, 'WC_Shipping_Rate')) {
                continue;
            }

            $meta_data = $rate->get_meta_data();
            $candidate_ids = array_filter(array_unique(array(
                (string) $rate_key,
                (string) $rate->get_id(),
                isset($meta_data['rate_id']) ? (string) $meta_data['rate_id'] : '',
            )));

            foreach ($candidate_ids as $candidate_id) {
                if ($this->shipping_rate_ids_match($requested_rate_id, $candidate_id)) {
                    $selected_rate = $rate;
                    break 2;
                }
            }
        }

        // A non-Shipo selection (for example local pickup) must not be
        // replaced by a service saved during an earlier checkout refresh.
        if (!is_a($selected_rate, 'WC_Shipping_Rate')) {
            return;
        }

        $meta_data = $selected_rate->get_meta_data();
        $courier_slug = isset($meta_data['courier_slug']) ? sanitize_key($meta_data['courier_slug']) : '';
        $recipient = isset($meta_data['delivery_recipient']) ? sanitize_key($meta_data['delivery_recipient']) : '';

        if ($courier_slug === '' || $recipient === '') {
            WC()->session->set('shipo_intended_rate_id', '');
            WC()->session->set('shipo_intended_rate_intent', array());
            return;
        }

        $intent = array(
            'rate_id'            => (string) $selected_rate->get_id(),
            'courier_slug'       => $courier_slug,
            'delivery_recipient' => $recipient,
            'label'              => sanitize_text_field($selected_rate->get_label()),
        );

        WC()->session->set('shipo_intended_rate_id', $intent['rate_id']);
        WC()->session->set('shipo_intended_rate_intent', $intent);
    }

    /**
     * Update customer data
     */
    public function update_customer_data($posted_data) {
        parse_str($posted_data, $output);

        $this->capture_classic_shipping_rate_intent($output);

        // The hidden city id is the authoritative value. Rehydrate the city
        // label, county and coordinates from the bundled catalog before any
        // session/customer data influences shipping rates. Keep a postal code
        // supplied by the customer instead of replacing it with the catalog
        // default on every checkout refresh.
        foreach (array('billing', 'shipping') as $scope) {
            $city_key = $scope . '_shipo_city';
            $id_key = $scope . '_shipo_city_id';
            $state_key = $scope . '_state';
            if ('RO' !== (isset($output[$scope . '_country']) ? $output[$scope . '_country'] : 'RO')) {
                $output[$city_key] = isset($output[$scope . '_city']) ? sanitize_text_field($output[$scope . '_city']) : '';
                $output[$id_key] = '';
                $output[$scope . '_shipo_coord'] = '';
                $output[$scope . '_shipo_city_sector'] = '';
                continue;
            }
            $locality = $this->resolve_selected_locality(
                isset($output[$id_key]) ? $output[$id_key] : '',
                isset($output[$city_key]) ? $output[$city_key] : '',
                isset($output[$state_key]) ? $output[$state_key] : ''
            );

            if (false === $locality) {
                continue;
            }

            $output[$city_key] = $locality['label'];
            $output[$id_key] = $locality['id'];
            if (empty($output[$scope . '_postcode'])) {
                $output[$scope . '_postcode'] = $locality['postcode'];
            }
            $output[$scope . '_shipo_coord'] = $locality['coord']['lat'] . ',' . $locality['coord']['lng'];
            $output[$state_key] = $this->get_romanian_state_code($locality['county']);
            if (!$this->is_bucharest_city($locality['label'], $locality['id'])) {
                $output[$scope . '_shipo_city_sector'] = '';
            }
        }

        $uses_separate_shipping_address = !empty($output['ship_to_different_address']);

        // Hidden shipping fields are serialized by classic checkout even
        // when the customer uses the billing address for delivery. Replace
        // them with the current billing values before persisting metadata so
        // a previously saved shipping address cannot win a later order.
        if (!$uses_separate_shipping_address) {
            $billing_to_shipping_keys = array(
                'shipo_city',
                'shipo_city_id',
                'shipo_city_sector',
                'shipo_street',
                'shipo_street_id',
                'shipo_street_number',
                'shipo_building',
                'shipo_entrance',
                'shipo_floor',
                'shipo_apartment',
                'postcode',
                'shipo_coord',
                'state',
            );

            foreach ($billing_to_shipping_keys as $key) {
                $output['shipping_' . $key] = isset($output['billing_' . $key])
                    ? $output['billing_' . $key]
                    : '';
            }
        }

        // WooCommerce runs this hook immediately before its normal shipping
        // recalculation. Store only a validated value so the rates request
        // cannot be influenced by an invalid browser value.
        if (WC()->session) {
            $payment_method = isset($output['payment_method']) ? sanitize_key($output['payment_method']) : '';
            $declared_value = isset($output['shipo_declared_value']) ? $output['shipo_declared_value'] : '';
            $valid_value = Shipo_Insurance::selected_checkout_requires_declared_value($payment_method)
                && '' === Shipo_Insurance::get_declared_value_error($declared_value)
                ? Shipo_Insurance::normalize_declared_value($declared_value)
                : '';

            WC()->session->set(Shipo_Insurance::DECLARED_VALUE_SESSION_KEY, $valid_value);
        }

        $billing_location = $this->extract_city_and_county(isset($output['billing_shipo_city']) ? $output['billing_shipo_city'] : '');
        $shipping_location = $this->extract_city_and_county(isset($output['shipping_shipo_city']) ? $output['shipping_shipo_city'] : '');

        $billing_state = $this->get_romanian_state_code($billing_location['county']);
        $shipping_state = $this->get_romanian_state_code($shipping_location['county']);

        if (empty($billing_state) && !empty($output['billing_state'])) {
            $billing_state = sanitize_text_field($output['billing_state']);
        }

        if (empty($shipping_state) && !empty($output['shipping_state'])) {
            $shipping_state = sanitize_text_field($output['shipping_state']);
        }

        if (empty($shipping_state) && empty($output['ship_to_different_address'])) {
            $shipping_state = $billing_state;
        }
        
        if (!empty($output['billing_shipo_city'])) {
            WC()->customer->update_meta_data('billing_shipo_city', sanitize_text_field($output['billing_shipo_city']));
            WC()->session->set('shipo_city', $output['billing_shipo_city']);
        }

        if (!empty($output['billing_shipo_city_id'])) {
            WC()->customer->update_meta_data('billing_shipo_city_id', sanitize_text_field($output['billing_shipo_city_id']));
            WC()->session->set('shipo_city_id', $output['billing_shipo_city_id']);
        }

        $billing_sector = isset($output['billing_shipo_city_sector']) ? sanitize_text_field($output['billing_shipo_city_sector']) : '';
        WC()->customer->update_meta_data('billing_shipo_city_sector', $billing_sector);
        WC()->session->set('shipo_city_sector', $billing_sector);
        
        if (!empty($output['billing_shipo_street'])) {
            WC()->customer->update_meta_data('billing_shipo_street', sanitize_text_field($output['billing_shipo_street']));
            WC()->session->set('shipo_street', $output['billing_shipo_street']);
        }

        if (!empty($output['billing_shipo_street_id'])) {
            WC()->customer->update_meta_data('billing_shipo_street_id', sanitize_text_field($output['billing_shipo_street_id']));
            WC()->session->set('shipo_street_id', $output['billing_shipo_street_id']);
        }

        if (!empty($output['billing_shipo_street_number'])) {
            WC()->customer->update_meta_data('billing_shipo_street_number', sanitize_text_field($output['billing_shipo_street_number']));
            WC()->session->set('shipo_street_number', $output['billing_shipo_street_number']);
        }

        if (!empty($output['shipping_shipo_city'])) {
            WC()->customer->update_meta_data('shipping_shipo_city', sanitize_text_field($output['shipping_shipo_city']));
            WC()->session->set('shipo_city', $output['shipping_shipo_city']);
        }

        if (!empty($output['shipping_shipo_city_id'])) {
            WC()->customer->update_meta_data('shipping_shipo_city_id', sanitize_text_field($output['shipping_shipo_city_id']));
            WC()->session->set('shipo_city_id', $output['shipping_shipo_city_id']);
        }

        $shipping_sector = isset($output['shipping_shipo_city_sector']) ? sanitize_text_field($output['shipping_shipo_city_sector']) : '';
        WC()->customer->update_meta_data('shipping_shipo_city_sector', $shipping_sector);
        WC()->session->set('shipo_city_sector', $shipping_sector);
        
        if (!empty($output['shipping_shipo_street'])) {
            WC()->customer->update_meta_data('shipping_shipo_street', sanitize_text_field($output['shipping_shipo_street']));
            WC()->session->set('shipo_street', $output['shipping_shipo_street']);
        }
        
        if (!empty($output['shipping_shipo_street_id'])) {
            WC()->customer->update_meta_data('shipping_shipo_street_id', sanitize_text_field($output['shipping_shipo_street_id']));
            WC()->session->set('shipo_street_id', $output['shipping_shipo_street_id']);
        }

        if (!empty($output['shipping_shipo_street_number'])) {
            WC()->customer->update_meta_data('shipping_shipo_street_number', sanitize_text_field($output['shipping_shipo_street_number']));
            WC()->session->set('shipo_street_number', $output['shipping_shipo_street_number']);
        }

        if ($billing_state !== '') {
            WC()->customer->set_billing_state($billing_state);
        }

        if ($shipping_state !== '') {
            WC()->customer->set_shipping_state($shipping_state);
        }

        // Set the shipping cost if it was not set
        // if (!empty($output['shipping_method'])) {
        //     $shipping_method = sanitize_text_field($output['shipping_method']);
        //     $shipping_cost = WC()->session->get('shipping_for_package_0')['rates'][$shipping_method]['cost'];
        //     WC()->session->set('shipping_cost', $shipping_cost);
        // }
        
        WC()->customer->save();
    }


    /**
     * Prepare data for validation
     * @return array
     */
    function prepare_data_for_api() {
        // Get shipping data from POST
        $posted_data = WC()->checkout()->get_posted_data();
        $shipping_method = isset($posted_data['shipping_method']) ? $posted_data['shipping_method'] : [];
        
        // Extract shipping method details
        $chosen_shipping_method = '';
        if (!empty($shipping_method) && is_array($shipping_method)) {
            $chosen_shipping_method = reset($shipping_method);
        }
        
        // Separate the shipping rate data
        $shipping_packages = WC()->shipping()->get_packages();
        $shipping_rate = null;
        $courier_slug = '';
        $courier_name = '';
        
        foreach ($shipping_packages as $package) {
            if (isset($package['rates'][$chosen_shipping_method])) {
                $shipping_rate = $package['rates'][$chosen_shipping_method];
                $meta_data = $shipping_rate->get_meta_data();
                $courier_slug = isset($meta_data['courier_slug']) ? $meta_data['courier_slug'] : '';
                $delivery_recipient = isset($meta_data['delivery_recipient']) ? $meta_data['delivery_recipient'] : 'address';
                $courier_name = $shipping_rate->get_label();
                break;
            }
        }
        
        // Get city and county from POST
        $shipo_city_county = isset($posted_data['shipping_shipo_city']) ? $posted_data['shipping_shipo_city'] : '';
        $shipo_city_county = explode(', ', $shipo_city_county);
        $shipo_city = isset($shipo_city_county[0]) ? $shipo_city_county[0] : '';
        $shipo_county = isset($shipo_city_county[1]) ? $shipo_city_county[1] : (
            'bucuresti' === strtolower(remove_accents($shipo_city)) ? $shipo_city : ''
        );
        
        // Set up shipment data array
        $shipment_data = array();
        $shipment_data["rate_id"] = $chosen_shipping_method;
        $shipment_data["sender_address_type"] = "address";
        $shipment_data["courier_slug"] = $courier_slug;
        $shipment_data["courier_name"] = $courier_name;
        $shipment_data["sender_address_id"] = get_option('shipo_sender_address');
        
        $recipient_address_type = $delivery_recipient;
        $shipment_data["recipient_address_type"] = $recipient_address_type;
        
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- This legacy helper is only called from the nonce-verified checkout process.
        if($recipient_address_type == 'locker' || $recipient_address_type == 'pudo') {
            $shipment_data["recipient_address_id"] = isset($_POST['_shipo_locker_system_id']) ? sanitize_text_field(wp_unslash($_POST['_shipo_locker_system_id'])) : '';
            $locker_data_json = isset($_POST['_shipo_locker_data_json']) ? sanitize_text_field(wp_unslash($_POST['_shipo_locker_data_json'])) : '';
            $shipment_data["locker_data"] = '' !== $locker_data_json ? json_decode($locker_data_json, true) : [];
            // System id is a plain string – do not run it through json_decode.
            $shipment_data["locker_system_id"] = isset($_POST['_shipo_locker_data_system_id']) ? sanitize_text_field(wp_unslash($_POST['_shipo_locker_data_system_id'])) : '';
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        
        $shipment_data["oras_sosire"] = isset($posted_data['shipping_shipo_city']) ? $posted_data['shipping_shipo_city'] : '';
        $shipment_data["strada_sosire"] = isset($posted_data['shipping_shipo_street']) ? $posted_data['shipping_shipo_street'] : '';
        $shipment_data["recipient_person_type"] = "personal";
        
        // Get recipient details
        $shipment_data["recipient_name"] = sprintf('%s %s', 
            isset($posted_data['shipping_first_name']) ? $posted_data['shipping_first_name'] : '',
            isset($posted_data['shipping_last_name']) ? $posted_data['shipping_last_name'] : ''
        );
        $shipment_data["recipient_email"] = isset($posted_data['billing_email']) ? $posted_data['billing_email'] : '';
        $shipment_data["recipient_phone"] = isset($posted_data['shipping_phone']) ? $posted_data['shipping_phone'] : '';
        $shipment_data["recipient_address_city"] = $shipo_city;
        $shipment_data["recipient_address_city_id"] = isset($posted_data['shipping_shipo_city_id']) ? (int)$posted_data['shipping_shipo_city_id'] : 0;
        $shipment_data["recipient_address_county"] = $shipo_county;
        $shipment_data["recipient_address_municipality"] = $shipo_county;
        $shipment_data["recipient_city_postal_code"] = isset($posted_data['shipping_postcode']) ? $posted_data['shipping_postcode'] : '';
        
        // Get address details
        $shipment_data["recipient_address_sector"] = isset($posted_data['shipping_shipo_city_sector']) ? (int)$posted_data['shipping_shipo_city_sector'] : 
            (isset($posted_data['billing_shipo_city_sector']) ? (int)$posted_data['billing_shipo_city_sector'] : 0);
        $shipment_data["recipient_address_street_id"] = isset($posted_data['billing_shipo_street_id']) ? (int)$posted_data['billing_shipo_street_id'] : 0;
        $shipment_data["recipient_address_street"] = isset($posted_data['shipping_shipo_street']) ? $posted_data['shipping_shipo_street'] : '';
        $shipment_data["recipient_address_postal_code"] = isset($posted_data['shipping_postcode']) ? $posted_data['shipping_postcode'] : '';
        $shipment_data["recipient_address_street_no"] = isset($posted_data['shipping_shipo_street_number']) ? (int)$posted_data['shipping_shipo_street_number'] : 0;
        
        // Get building details
        $shipment_data["recipient_address_building"] = isset($posted_data['shipping_shipo_building']) ? $posted_data['shipping_shipo_building'] : 
            (isset($posted_data['billing_shipo_building']) ? $posted_data['billing_shipo_building'] : '');
        $shipment_data["recipient_address_entrance"] = isset($posted_data['shipping_shipo_entrance']) ? $posted_data['shipping_shipo_entrance'] : 
            (isset($posted_data['billing_shipo_entrance']) ? $posted_data['billing_shipo_entrance'] : '');
        $shipment_data["recipient_address_floor"] = isset($posted_data['shipping_shipo_floor']) ? $posted_data['shipping_shipo_floor'] : 
            (isset($posted_data['billing_shipo_floor']) ? $posted_data['billing_shipo_floor'] : '');
        $shipment_data["recipient_address_apartment"] = isset($posted_data['shipping_shipo_apartment']) ? $posted_data['shipping_shipo_apartment'] : 
            (isset($posted_data['billing_shipo_apartment']) ? $posted_data['billing_shipo_apartment'] : '');
        
        // Set meta for expedition
        $session_data = WC()->session->get('attribution_session_entry');
        $expedition_meta = array();
        $expedition_meta["source"] = $session_data;
        $expedition_meta["platform"] = 'wordpress';
        $expedition_meta["plugin_version"] = SHIPO_PLUGIN_VERSION;
        $expedition_meta["device_type"] = isset($_SERVER['HTTP_USER_AGENT']) ? wp_is_mobile() ? 'mobile' : 'desktop' : '';
        $expedition_meta["user_agent"] = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        $shipment_data["meta"] = $expedition_meta;
        
        // Get cart items and prepare parcels data
        $cart_items = WC()->cart->get_cart();
        $parcels = new Shipo_Parcels($cart_items);
        $parcels_data = $parcels->prepare();
        $shipment_data["parcels"] = $parcels_data["parcels"];
        
        $shipment_data["contents"] = wp_trim_words($parcels_data["contents"], 200);
        
        // Check payment method
        $payment_method = isset($posted_data['payment_method']) ? $posted_data['payment_method'] : '';
        if($payment_method == 'cod') {
            $shipment_data['cod'] = (float)WC()->cart->get_total('edit');
        }
        
        return $shipment_data;
    }


    function shipo_validate_locker_selection() {
        // First, determine which nonce to check based on the context
        $nonce_verified = false;
        
        // Checkout nonce verification
        if (isset($_POST['woocommerce-process-checkout-nonce'])) {
            $nonce_verified = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['woocommerce-process-checkout-nonce'])),
                'woocommerce-process_checkout'
            );
        } 
        // Order pay nonce verification
        elseif (isset($_POST['_wpnonce']) && isset($_POST['woocommerce_pay'])) {
            $nonce_verified = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['_wpnonce'])),
                'woocommerce-pay'
            );
        }

        // If no valid nonce, exit (but we don't want to die since this might be called internally)
        if (!$nonce_verified) {
            return;
        }

        // $api = new Shipo_API();
        // $dataToRequest = $this->prepare_data_for_api();
        // $validation_response = $api->request('shipment/validate', 'POST', $dataToRequest);

        // // Validate the shipment data from API
        // if (!empty($validation_response) && !$validation_response['success']) {
        //     foreach($validation_response['errors'] as $error) {
        //         wc_add_notice($error['message'], 'error');
        //     }
        //     return;
        // }
        
        if ('RO' === $this->get_checkout_country('billing') && isset($_POST['billing_shipo_city_id']) && empty($_POST['billing_shipo_city_id'])) {
            wc_add_notice('<a href="#billing_shipo_city">' . __('Select a valid city from the list.', 'shipo') . '</a>', 'error');
        }
        
        if ('RO' === $this->get_checkout_country('shipping') && isset($_POST['ship_to_different_address']) && isset($_POST['shipping_shipo_city_id']) && empty($_POST['shipping_shipo_city_id'])) {
            wc_add_notice('<a href="#shipping_shipo_city">' . __('Select a valid city from the list.', 'shipo') . '</a>', 'error');
        }

        // Validate the locker selection for locker and pudo shipping methods
        if ($this->classic_rate_requires_locker()) {
            $selected_locker = isset($_POST['shipo_locker']) ? sanitize_text_field(wp_unslash($_POST['shipo_locker'])) : '';

            // The posted input is lost on any checkout refresh, so the persisted copy decides whether the customer really left the locker unpicked.
            if ('' === trim($selected_locker)) {
                $persisted_locker_data = $this->get_persisted_locker_data();
                $selected_locker = $persisted_locker_data['locker_data_json'];
            }

            if (empty($selected_locker)) {
                wc_add_notice(__('Please select a locker for delivery.', 'shipo'), 'error');
            }
        }
    }

    /**
     * Whether the rate chosen on the Classic Checkout delivers to a locker or
     * a pudo point, and therefore needs a pickup point to be picked.
     *
     * Prefers the intent recorded by capture_classic_shipping_rate_intent(),
     * which is written on every checkout refresh while the submitted rate id
     * still resolves against the cached package. The live session is only a
     * fallback: woocommerce_checkout_process fires before WooCommerce applies
     * the submitted shipping_method[0], so chosen_shipping_methods can still
     * hold the default rate WooCommerce fell back to during a recalculation.
     *
     * @return bool
     */
    private function classic_rate_requires_locker() {
        if (!WC()->session) {
            return false;
        }

        $intent = WC()->session->get('shipo_intended_rate_intent', array());
        if (is_array($intent) && !empty($intent['delivery_recipient'])) {
            return in_array($intent['delivery_recipient'], array('locker', 'pudo'), true);
        }

        $chosen_shipping_methods = (array) WC()->session->get('chosen_shipping_methods', array());
        if (empty($chosen_shipping_methods[0])) {
            return false;
        }

        $shipping_package = WC()->session->get('shipping_for_package_0');
        if (empty($shipping_package['rates']) || !is_array($shipping_package['rates'])) {
            return false;
        }

        $rate = isset($shipping_package['rates'][$chosen_shipping_methods[0]])
            ? $shipping_package['rates'][$chosen_shipping_methods[0]]
            : null;

        if (!is_a($rate, 'WC_Shipping_Rate')) {
            return false;
        }

        $meta_data = $rate->get_meta_data();

        return !empty($meta_data['delivery_recipient'])
            && in_array($meta_data['delivery_recipient'], array('locker', 'pudo'), true);
    }

    
    /**
     * Modify shipping label
     */
    public function modify_shipping_label($label, $method) {
        $meta_data = $method->get_meta_data();
        
        if (!empty($meta_data['delivery_recipient'])) {
            return '<span data-recipient-type="' . $meta_data['delivery_recipient'] . '" data-recipient-slug="' . $meta_data['courier_slug'] . '" data-all="' . htmlentities(json_encode($meta_data)) . '">' . $label . '</span>';
        }
        
        return $label;
    }


    /**
     * Set default shipping address field
     * @return void
     */
    public function add_shipping_address_field() {
        global $post;
        
        // Retrieve the list of available addresses
        $addresses = $this->get_shipping_addresses_list(); // Your function to retrieve addresses

        // Create the options array for the dropdown
        $options = array('' => __('Select a shipping address', 'shipo'));
        foreach ($addresses as $address) {
            $prefix = $address['alias'] != null ? '[' . $address['alias'] . '] ' : '';
            $options[$address['id']] = $prefix . $address['name'] . ' (' . $address['address'] . ')'; // Assuming each address has a name
        }
        
        // Display the select field
        woocommerce_wp_select(
            array(
                'id' => '_shipo_shipping_address',
                'label' => __('Shipping Address', 'shipo'),
                'description' => __('Select the shipping address for this product', 'shipo'),
                'desc_tip' => true,
                'options' => $options
            )
        );
    }

    public function save_shipping_address_field($post_id) {

        // First, determine which nonce to check based on the context
        $nonce_verified = false;
        
        // Checkout nonce verification
        if (isset($_POST['woocommerce-process-checkout-nonce'])) {
            $nonce_verified = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['woocommerce-process-checkout-nonce'])),
                'woocommerce-process_checkout'
            );
        } 
        // Order pay nonce verification
        elseif (isset($_POST['_wpnonce']) && isset($_POST['woocommerce_pay'])) {
            $nonce_verified = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['_wpnonce'])),
                'woocommerce-pay'
            );
        }

        // If no valid nonce, exit (but we don't want to die since this might be called internally)
        if (!$nonce_verified) {
            return;
        }

        $address = isset($_POST['_shipo_shipping_address']) ? sanitize_text_field(wp_unslash($_POST['_shipo_shipping_address'])) : '';
        update_post_meta($post_id, '_shipo_shipping_address', $address);
    }


    private function get_shipping_addresses_list() {
        $api = new Shipo_API();
        $address_list = $api->request('client/address_list', 'GET');
        
        return $address_list;
    }

    public function shipo_display_shipping_details_thankyou($order_id) {
        if (!$order_id) {
            return;
        }
        
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $shipping_methods = $order->get_shipping_methods();
        $shipo_data = [];
        $is_shipo = false;
        
        foreach ($shipping_methods as $shipping_method) {
            if (strpos($shipping_method->get_method_id(), 'shipo') === 0) {
                $is_shipo = true;
                
                // Colectează metadatele despre metoda de shipping
                $shipo_data['method_id'] = $shipping_method->get_method_id();
                $shipo_data['method_title'] = $shipping_method->get_name();
                $shipo_data['cost'] = $shipping_method->get_total();
                
                // Extrage meta-data specifică Shipo
                $shipo_data['rate_id'] = $shipping_method->get_meta('rate_id');
                $shipo_data['courier_slug'] = $shipping_method->get_meta('courier_slug');
                $shipo_data['delivery_recipient'] = $shipping_method->get_meta('delivery_recipient');
                
                break;
            }
        }
        
        // Dacă nu este o livrare Shipo, nu afișăm nimic
        if (!$is_shipo) {
            return;
        }
        
        // Obține informații suplimentare despre locker dacă este cazul
        $locker_id = $order->get_meta('_shipo_selected_locker');
        if (!empty($locker_id) && $shipo_data['delivery_recipient'] === 'locker') {
            $locker_details = get_locker_details($locker_id);
            $shipo_data['locker'] = $locker_details;
        }

        $courier_name = ucfirst($shipo_data['courier_slug']);

        if(get_option('shipo_custom_delivery_name') != '' && get_option('shipo_show_couriers') == 'no') {
            $courier_name = get_option('shipo_custom_delivery_name');
        }
        
        // Afișează detaliile despre livrare
        echo '<section class="woocommerce-shipping-details">';
        echo '<h3 class="woocommerce-column__title">' . esc_html__('Shipping Details', 'shipo') . '</h3>';
        
        echo '<div class="shipo-shipping-details">';
        
        // Afișează metoda de livrare și costul
        if(!empty($shipo_data['locker'])) {
            echo '<p><strong>' . esc_html__('Shipping Method:', 'shipo') . '</strong> ' . esc_html($shipo_data['method_title']) . '</p>';
        }
        
        // Afișează curierul
        if (!empty($shipo_data['courier_slug'])) {
            echo '<p><strong>' . esc_html__('Courier:', 'shipo') . '</strong> ' . esc_html($courier_name) . '</p>';
        }
        
        echo '</div>';
        echo '</section>';

    }

    // 
    public function shipo_display_free_shipping() {
        // Get the minimum amount for free shipping
        $min_amount = get_option('shipo_free_shipping');
        $current_total = WC()->cart->subtotal;
        
        if(empty($min_amount)) {
            return;
        }

        echo '<tr class="shipo_free_shipping">';
        echo '<td colspan="2"">';
        echo '<p>';
        
        if ($current_total >= $min_amount) {
            echo esc_html__('Free shipping!', 'shipo');
        } else {
            $remaining = $min_amount - $current_total;          
            printf(
                /* translators: %s: remaining amount needed for free shipping */
                esc_html__('Add %s more to qualify for free shipping!', 'shipo'),
                wp_kses_post(wc_price($remaining))
            );
        }
        
        echo '</p></td></tr>';
    }
}
