<?php
namespace AgileStoreLocator\Model;

if (!defined('ABSPATH')) { exit; }

/** Sample records for the authenticated customizer only. Never stored in the database. */
class Preview {
    // Checked via $_REQUEST, not just $_GET: the preview iframe's own initial
    // load sends these as query-string GET params, but the frontend JS's
    // subsequent store-list AJAX call (admin-ajax.php) forwards the same
    // nonce/flags as POST data when it has to (see data-source.js) — both
    // must still be recognised as the same authenticated preview session.
    public static function is_dummy() {
        return isset($_REQUEST['asl-customizer-preview'], $_REQUEST['_wpnonce'])
            && current_user_can(ASL_PERMISSION)
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])), 'asl-customizer-preview')
            && (!isset($_REQUEST['preview_data']) || $_REQUEST['preview_data'] !== 'live');
    }

    /** The Builder's remembered Live/Dummy preview choice (admin-controlled, persisted). Only affects the authenticated customizer preview above — never the real, public-facing locator. */
    public static function data_source() {
        return get_option('asl_data_source') === 'dummy' ? 'dummy' : 'live';
    }

    public static function categories() {
        return [
            '900001' => ['id' => '900001', 'name' => 'Contractors', 'icon' => 'default.png', 'color' => '#ffb323', 'ordr' => '1', 'children' => [], 'len' => 5],
            '900002' => ['id' => '900002', 'name' => 'Dealership', 'icon' => 'default.png', 'color' => '#20ad98', 'ordr' => '2', 'children' => [], 'len' => 5],
        ];
    }

    public static function stores() {
        $samples = [
            ['Aaron Brown', '18 Wragg Street', 'Somerset', 'TAS', '7322', '(03) 4435 6838', -41.0408, 145.8329],
            ['Alexis Hammond', '5 Vale Street', 'St Kilda', 'VIC', '3182', '(03) 5534 3084', -37.8676, 144.9809],
            ['Mia Collins', '24 King Street', 'Melbourne', 'VIC', '3000', '(03) 9012 3456', -37.8136, 144.9631],
            ['Noah Bennett', '42 George Street', 'Sydney', 'NSW', '2000', '(02) 9012 4567', -33.8688, 151.2093],
            ['Olivia Taylor', '16 Queen Street', 'Brisbane', 'QLD', '4000', '(07) 3012 5678', -27.4698, 153.0251],
        ];
        $hours = [];
        foreach (['mon', 'tue', 'wed', 'thu', 'fri'] as $day) { $hours[$day] = ['08:30 AM - 05:30 PM']; }
        $hours['sat'] = ['09:30 AM - 12:30 PM'];
        $hours['sun'] = '0';
        $records = [];
        foreach ($samples as $index => $sample) {
            $sample_url = 'https://example.com/store-' . ($index + 1);
            $social_links = [
                'facebook' => 'https://www.facebook.com/example.store' . ($index + 1),
                'instagram' => 'https://www.instagram.com/example.store' . ($index + 1),
                'linkedin' => 'https://www.linkedin.com/company/example-store-' . ($index + 1),
                'youtube' => 'https://www.youtube.com/@example-store-' . ($index + 1),
                'twitter' => 'https://x.com/example_store' . ($index + 1),
            ];
            $social_icons = '<ul class="sl-social-icon mt-3">';
            foreach ($social_links as $platform => $url) {
                $social_icons .= '<li><a target="_blank" rel="noopener noreferrer" href="' . $url . '" aria-label="' . ucfirst($platform) . '"><i class="icon-' . $platform . '"></i></a></li>';
            }
            $social_icons .= '</ul>';
            $records[] = (object) [
                'id' => 900001 + $index, 'title' => $sample[0], 'street' => $sample[1],
                'city' => $sample[2], 'state' => $sample[3], 'postal_code' => $sample[4],
                'country' => 'Australia', 'phone' => $sample[5], 'lat' => $sample[6], 'lng' => $sample[7],
                'email' => 'support@agilelogix.com', 'website' => $sample_url,
                'description' => 'Authorized dealer for new and pre-owned motorcycles, with service, parts, and accessories.',
                'description_2' => 'Book a service, browse our parts selection, or speak with our friendly team about your next motorcycle.',
                'facebook_url' => $social_links['facebook'], 'instagram_url' => $social_links['instagram'],
                'linkedin_url' => $social_links['linkedin'], 'youtube_url' => $social_links['youtube'],
                'twitter_url' => $social_links['twitter'], 'social_icons' => $social_icons,
                'distance' => round(0.8 + $index * 1.6, 1), 'dist_str' => (0.8 + $index * 1.6) . ' miles',
                // Varied, so the Rating Stars element (an opt-in custom
                // field most sites never populate on their own) has
                // something real to preview once added.
                'rating' => round(3 + $index * 0.4, 1),
                'custom_text' => 'Free parking available. Walk-ins and appointments welcome.',
                'custom_button_label' => 'Book Appointment', 'custom_button_url' => $sample_url . '/book',
                'services' => 'Motorcycle sales, repairs, parts and accessories',
                'appointment_url' => $sample_url . '/book',
                'path' => 'preview-store.png', 'logo_id' => 900001,
                'marker_id' => '', 'categories' => '900001,900002', 'ordr' => 5 - $index,
                'open_hours' => wp_json_encode($hours), 'days_str' => 'Mon, Tue, Wed, Thu, Fri, Sat',
                'slug' => 'sample-store-' . ($index + 1), 'featured' => 0, 'fax' => '(03) 9000 ' . (1200 + $index),
            ];
        }
        // A freshly-created custom field (e.g. picked as a new Custom Button's
        // Link Source) has no data on any real store yet, so without a stand-in
        // value here its {{if fieldname}} guard would hide the button in the
        // Builder preview too — leaving the admin unable to see or style what
        // they just added. A placeholder value here never reaches the live,
        // public-facing locator: this class only feeds the authenticated
        // Builder/Customizer preview (see is_dummy()).
        $custom_fields = \AgileStoreLocator\Helper::get_custom_fields();
        foreach ($records as $record) {
            foreach ($custom_fields as $custom_field) {
                $name = isset($custom_field['name']) ? $custom_field['name'] : '';
                if ($name && !isset($record->$name)) {
                    $record->$name = 'https://example.com';
                }
            }
        }
        return $records;
    }
}
