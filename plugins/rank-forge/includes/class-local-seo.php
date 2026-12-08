<?php
/**
 * Local SEO — Local Business schema, Google Business Profile fields
 */
if (!defined('ABSPATH')) exit;

class RANKFORGE_Local_Seo {
    /**
 * Menu keys that earlier versions saved and that are not schema.org types (schema.org/Veterinarian and
 * schema.org/LocksmithService answer 404, so Google ignores them in "@type"), mapped to the real type.
 * One place: get_settings applies it on every read, so the markup and the form both see the real type
 * for a site that still has the old key stored. The stored row is not rewritten.
 */
    const LEGACY_TYPE_KEYS = [
        'Veterinarian'     => 'VeterinaryCare',
        'LocksmithService' => 'Locksmith',
    ];

    private static $instance = null;
    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }

    private function __construct() {
        add_action('wp_head', [$this, 'output_local_schema'], 6);
    }

    /**
 * Get local business settings
 */
    public static function get_settings() {
        $defaults = [
            'enabled'      => false,
            'business_name'=> '',
            'business_type'=> 'LocalBusiness',
            'phone'        => '',
            'email'        => '',
            'street'       => '',
            'city'         => '',
            'state'        => '',
            'zip'          => '',
            'country'      => '',
            'lat'          => '',
            'lng'          => '',
            'opening_hours'=> '',
            'price_range'  => '',
            'logo_url'     => '',
            'image_url'    => '',
            'social_urls'  => '',
        ];
        // get_option's $default is ignored once the row exists; merge over defaults so a partial save can't leave keys undefined.
        $settings = wp_parse_args(get_option('rankforge_local_seo', []), $defaults);
        $settings['business_type'] = self::normalize_business_type($settings['business_type']);
        return $settings;
    }

    /**
 * The schema.org type for a stored business_type: an old menu key that was not a type becomes the real one,
 * every other value is returned as it is.
 */
    public static function normalize_business_type($type) {
        $type = (string) $type;
        return self::LEGACY_TYPE_KEYS[$type] ?? $type;
    }

    /**
 * Settings to store from the Local SEO form's request ($_POST).
 *
 * The form has no image_url field. A request without that key keeps the stored address (set by an import or
 * by code), so a plain save does not drop "image" from the markup; a request that carries the key, empty
 * or not, is taken as sent.
 */
    public static function settings_from_post(array $post) {
        $image_url = array_key_exists('image_url', $post)
            ? esc_url_raw(wp_unslash($post['image_url']))
            : (string) self::get_settings()['image_url'];

        return [
            'enabled'       => !empty($post['local_enabled']),
            'business_name' => sanitize_text_field(wp_unslash($post['business_name'] ?? '')),
            'business_type' => sanitize_text_field(wp_unslash($post['business_type'] ?? 'LocalBusiness')),
            'phone'         => sanitize_text_field(wp_unslash($post['phone'] ?? '')),
            'email'         => sanitize_email(wp_unslash($post['email'] ?? '')),
            'street'        => sanitize_text_field(wp_unslash($post['street'] ?? '')),
            'city'          => sanitize_text_field(wp_unslash($post['city'] ?? '')),
            'state'         => sanitize_text_field(wp_unslash($post['state'] ?? '')),
            'zip'           => sanitize_text_field(wp_unslash($post['zip'] ?? '')),
            'country'       => sanitize_text_field(wp_unslash($post['country'] ?? '')),
            'lat'           => sanitize_text_field(wp_unslash($post['lat'] ?? '')),
            'lng'           => sanitize_text_field(wp_unslash($post['lng'] ?? '')),
            'opening_hours' => sanitize_textarea_field(wp_unslash($post['opening_hours'] ?? '')),
            'price_range'   => sanitize_text_field(wp_unslash($post['price_range'] ?? '')),
            'logo_url'      => esc_url_raw(wp_unslash($post['logo_url'] ?? '')),
            'image_url'     => $image_url,
            'social_urls'   => sanitize_textarea_field(wp_unslash($post['social_urls'] ?? '')),
        ];
    }

    /**
 * Output LocalBusiness JSON-LD schema
 */
    public function output_local_schema() {
        if (!is_front_page() && !is_page()) return;

        $s = self::get_settings();
        if (empty($s['enabled']) || empty($s['business_name'])) return;

        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => $s['business_type'] ?: 'LocalBusiness',
            'name'     => $s['business_name'],
            'url'      => home_url('/'),
        ];

        if ($s['phone'])  $schema['telephone'] = $s['phone'];
        if ($s['email'])  $schema['email'] = $s['email'];

        // Address
        if ($s['street'] || $s['city']) {
            $schema['address'] = [
                '@type'           => 'PostalAddress',
                'streetAddress'   => $s['street'],
                'addressLocality' => $s['city'],
                'addressRegion'   => $s['state'],
                'postalCode'      => $s['zip'],
                'addressCountry'  => $s['country'],
            ];
        }

        // Geo coordinates
        if ($s['lat'] && $s['lng']) {
            $schema['geo'] = [
                '@type'     => 'GeoCoordinates',
                'latitude'  => $s['lat'],
                'longitude' => $s['lng'],
            ];
        }

        if ($s['logo_url'])    $schema['logo'] = $s['logo_url'];
        if ($s['image_url'])   $schema['image'] = $s['image_url'];
        if ($s['price_range']) $schema['priceRange'] = $s['price_range'];

        // Opening hours
        $hours = self::lines($s['opening_hours']);
        if ($hours) {
            $schema['openingHours'] = $hours;
        }

        // Social profiles
        $profiles = self::lines($s['social_urls']);
        if ($profiles) {
            $schema['sameAs'] = $profiles;
        }

        echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . '</script>' . "\n";
    }

    /**
 * The lines of a textarea as a list: trimmed, empty lines dropped, keys renumbered from 0. A list with a hole in its
 * keys is encoded by JSON as an object ({"0":...,"2":...}), which is not what schema.org's `sameAs` or `openingHours`
 * mean; an empty line would also be an empty entry.
 *
 * @param mixed $text
 * @return string
 */
    private static function lines($text) {
        $lines = array_map('trim', explode("\n", (string) $text));
        return array_values(array_filter($lines, static function ($line) {
            return $line !== '';
        }));
    }

    /**
 * Business types for dropdown
 */
    public static function get_business_types() {
        return [
            'Organization'        => 'Organization (Online / No Physical Location)',
            'ProfessionalService' => 'Professional Service (Freelancer / Agency)',
            'LocalBusiness'       => 'Local Business (Generic)',
            'Restaurant'          => 'Restaurant',
            'BarOrPub'            => 'Bar / Pub',
            'CafeOrCoffeeShop'    => 'Cafe / Coffee Shop',
            'Bakery'              => 'Bakery',
            'Store'               => 'Store (Generic)',
            'ClothingStore'       => 'Clothing Store',
            'ElectronicsStore'    => 'Electronics Store',
            'GroceryStore'        => 'Grocery Store',
            'HardwareStore'       => 'Hardware Store',
            'AutoDealer'          => 'Auto Dealer',
            'AutoRepair'          => 'Auto Repair',
            'BeautySalon'         => 'Beauty Salon',
            'HairSalon'           => 'Hair Salon',
            'HealthClub'          => 'Health Club / Gym',
            'Dentist'             => 'Dentist',
            'MedicalClinic'       => 'Medical Clinic',
            'Pharmacy'            => 'Pharmacy',
            'VeterinaryCare'      => 'Veterinarian',
            'LegalService'        => 'Legal Service',
            'AccountingService'   => 'Accounting Service',
            'RealEstateAgent'     => 'Real Estate Agent',
            'InsuranceAgency'     => 'Insurance Agency',
            'TravelAgency'        => 'Travel Agency',
            'Hotel'               => 'Hotel',
            'Plumber'             => 'Plumber',
            'Electrician'         => 'Electrician',
            'Locksmith'           => 'Locksmith',
        ];
    }
}
