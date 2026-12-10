<?php

class LSD_Entity_Listing extends LSD_Entity
{
    public const GALLERY_FEATURED_IMAGE_META = '_lsd_gallery_featured_image_id';

    public $post;

    public function __construct($post = null)
    {
        parent::__construct();

        // Get the Post
        $this->post = get_post($post);
    }

    /** Enable readback only for the explicitly managed write path. */
    private $verify_write = false;
    private $defer_saved = false;

    public function save_managed(array $data, bool $creating = false)
    {
        $this->verify_write = true;
        $this->defer_saved = true;
        if (!$creating && $this->post->post_status === 'draft') $data['_lsd_managed_draft'] = true;
        try { return $this->save($data, !$creating, !$creating); }
        finally { $this->verify_write = false; $this->defer_saved = false; }
    }

    private function save_meta(int $id, string $key, $value)
    {
        // Managed input is decoded, unlike already-slashed ordinary form data.
        $result = update_post_meta($id, $key, $this->verify_write ? wp_slash($value) : $value);
        if ($this->verify_write && get_post_meta($id, $key, true) != $value) throw new RuntimeException('Listing metadata readback failed.');
        return $result;
    }

    public function save(array $data = [], $trigger_actions = true, bool $partial = false, string $gallery_mode = '')
    {
        // Edit Locked?
        if (get_post_meta($this->post->ID, 'lsd_lock_edit', true)) return;

        if ($partial && !array_intersect(['address', 'latitude', 'longitude'], array_keys($data))) $validation = true;
        elseif ($partial)
        {
            // Validate the complete coordinate pair while writing only supplied fields.
            $location = $data + ['latitude' => get_post_meta($this->post->ID, 'lsd_latitude', true), 'longitude' => get_post_meta($this->post->ID, 'lsd_longitude', true)];
            $validation = $this->validate_location($location);
        }
        else $validation = $this->validate_location($data);
        if (is_wp_error($validation)) return $validation;

        $submission = !empty($data['_lsd_submission']);
        if (isset($data['_lsd_submission'])) unset($data['_lsd_submission']);

        $skip_location = !empty($data['_lsd_skip_location']);
        if (isset($data['_lsd_skip_location'])) unset($data['_lsd_skip_location']);
        $data_id = $partial;

        $category = isset($data['listing_category']) ? sanitize_text_field($data['listing_category']) : '';
        $term = $category ? get_term_by('term_id', $category, LSD_Base::TAX_CATEGORY) : null;
        $additional_categories = isset($data['listing_categories']) && is_array($data['listing_categories'])
            ? array_filter(array_map('intval', $data['listing_categories']))
            : [];

        // Category is valid
        if (trim($category) && !empty($term) && !is_wp_error($term))
        {
            $categories = array_unique(array_merge([$term->term_id], $additional_categories));

            // Category Term
            $assigned = wp_set_object_terms($this->post->ID, $categories, LSD_Base::TAX_CATEGORY);
            if ($this->verify_write)
            {
                $actual = wp_get_object_terms($this->post->ID, LSD_Base::TAX_CATEGORY, ['fields' => 'ids']);
                if (is_wp_error($assigned) || is_wp_error($actual) || array_diff($categories, $actual) || array_diff($actual, $categories)) throw new RuntimeException('Listing categories readback failed.');
            }

            // Primary Category Meta
            $this->save_meta($this->post->ID, 'lsd_primary_category', $term->slug);
        }
        // A valid category is required!
        else if ($trigger_actions && !$partial)
        {
            LSD_Flash::add(esc_html__("A valid Listing Category is required.", 'listdom'), 'error');
        }

        if (!$partial || array_key_exists('object_type', $data)) $this->save_meta($this->post->ID, 'lsd_object_type', isset($data['object_type']) ? sanitize_text_field($data['object_type']) : 'marker');
        if (!$partial || array_key_exists('zoomlevel', $data)) $this->save_meta($this->post->ID, 'lsd_zoomlevel', isset($data['zoomlevel']) ? sanitize_text_field($data['zoomlevel']) : $this->settings['map_backend_zl']);

        if (!$skip_location && (!$partial || array_intersect(['address', 'latitude', 'longitude'], array_keys($data))))
        {
            // Lat / Long
            $lat = isset($data['latitude']) ? sanitize_text_field($data['latitude']) : ($partial ? get_post_meta($this->post->ID, 'lsd_latitude', true) : $this->settings['map_backend_lt']);
            $lng = isset($data['longitude']) ? sanitize_text_field($data['longitude']) : ($partial ? get_post_meta($this->post->ID, 'lsd_longitude', true) : $this->settings['map_backend_ln']);

            // Geo Point on WP Meta Table
            if (!$partial || array_key_exists('address', $data)) $this->save_meta($this->post->ID, 'lsd_address', isset($data['address']) ? sanitize_text_field($data['address']) : '');
            $this->save_meta($this->post->ID, 'lsd_latitude', $lat);
            $this->save_meta($this->post->ID, 'lsd_longitude', $lng);

            // Geo-point
            $data_id = $this->update_geopoint($this->post->ID, $lat, $lng);
        }

        // Shape
        if (!$partial || array_key_exists('shape_type', $data)) $this->save_meta($this->post->ID, 'lsd_shape_type', isset($data['shape_type']) ? sanitize_text_field($data['shape_type']) : '');
        if (!$partial || array_key_exists('shape_paths', $data)) $this->save_meta($this->post->ID, 'lsd_shape_paths', isset($data['shape_paths']) ? sanitize_text_field($data['shape_paths']) : '');
        if (!$partial || array_key_exists('shape_radius', $data)) $this->save_meta($this->post->ID, 'lsd_shape_radius', isset($data['shape_radius']) ? sanitize_text_field($data['shape_radius']) : '');

        // Save attributes one by one
        $attributes_input = isset($data['attributes']) && is_array($data['attributes']) ? $data['attributes'] : [];
        $existing_attributes = get_post_meta($this->post->ID, 'lsd_attributes', true);
        if (!is_array($existing_attributes)) $existing_attributes = [];
        if ($partial && !array_key_exists('attributes', $data)) $attributes_input = $existing_attributes;
        elseif ($partial && $attributes_input) $attributes_input += $existing_attributes;
        if ($partial && array_key_exists('attributes', $data))
            foreach (array_diff_key($existing_attributes, $attributes_input) as $key => $value) delete_post_meta($this->post->ID, 'lsd_attribute_' . $key);

        $attribute_context = LSD_Taxonomies_Attribute::context([
            'post_id' => $this->post->ID,
            'category_id' => ($term && !is_wp_error($term) && isset($term->term_id)) ? $term->term_id : 0,
            'category_slug' => ($term && !is_wp_error($term) && isset($term->slug)) ? sanitize_title($term->slug) : '',
            'submission' => $submission,
            'listing_fields' => $this->verify_write ? $data : null,
        ]);

        $attribute_types = [];
        $attribute_editors = [];
        $attribute_term_ids = [];
        $attribute_labels = [];
        foreach (LSD_Main::get_attributes_details() as $attribute_detail)
        {
            $slug = $attribute_detail['slug'] ?? '';
            if (!$slug) continue;

            $attribute_types[$slug] = $attribute_detail['field_type'] ?? '';
            $attribute_editors[$slug] = !empty($attribute_detail['editor']);
            $attribute_term_ids[$slug] = isset($attribute_detail['id']) ? (int) $attribute_detail['id'] : 0;
            $attribute_labels[$slug] = $attribute_detail['name'] ?? $slug;

            if (
                !$partial && !array_key_exists($slug, $attributes_input)
                && array_key_exists($slug, $existing_attributes)
                && !LSD_Taxonomies_Attribute::applies($attribute_term_ids[$slug], $attribute_context)
            )
            {
                $attributes_input[$slug] = $existing_attributes[$slug];
            }
        }

        $normalized_attributes = [];
        foreach ($attributes_input as $key => $attribute_value)
        {
            if ($partial && !array_key_exists($key, $data['attributes'] ?? []))
            {
                $normalized_attributes[$key] = $attribute_value;
                continue;
            }
            if (is_array($attribute_value))
            {
                $normalized_array = array_map('sanitize_text_field', $attribute_value);
                $normalized_attributes[$key] = $normalized_array;
                $stored_value = implode(',', $normalized_array);
            }
            else
            {
                $normalized_value = $this->normalize_attribute_value(
                    $attribute_value,
                    $attribute_types[$key] ?? '',
                    $attribute_editors[$key] ?? false,
                    $attribute_term_ids[$key] ?? 0,
                    $attribute_labels[$key] ?? $key,
                    $trigger_actions
                );
                $normalized_attributes[$key] = $normalized_value;
                $stored_value = $normalized_value;
            }

            $this->save_meta($this->post->ID, 'lsd_attribute_' . $key, $stored_value);
        }

        $this->save_meta($this->post->ID, 'lsd_attributes', $normalized_attributes);

        // Related Listings
        if (!$partial || array_key_exists('related_listings', $data)) $this->save_meta($this->post->ID, 'lsd_related_listings', isset($data['related_listings']) && is_array($data['related_listings']) ? $data['related_listings'] : []);

        // Listing Link
        if (!$partial || array_key_exists('link', $data)) $this->save_meta($this->post->ID, 'lsd_link', isset($data['link']) && filter_var($data['link'], FILTER_VALIDATE_URL) ? esc_url_raw($data['link']) : '');

        // Price Options
        if (!$partial || array_key_exists('price', $data)) $this->save_meta($this->post->ID, 'lsd_price', isset($data['price']) ? sanitize_text_field($data['price']) : 0);
        if (!$partial || array_key_exists('price_max', $data)) $this->save_meta($this->post->ID, 'lsd_price_max', isset($data['price_max']) ? sanitize_text_field($data['price_max']) : 0);
        if (!$partial || array_key_exists('price_after', $data)) $this->save_meta($this->post->ID, 'lsd_price_after', isset($data['price_after']) ? sanitize_text_field($data['price_after']) : '');
        if (!$partial || array_key_exists('price_class', $data)) $this->save_meta($this->post->ID, 'lsd_price_class', isset($data['price_class']) ? sanitize_text_field($data['price_class']) : 2);
        if (!$partial || array_key_exists('currency', $data)) $this->save_meta($this->post->ID, 'lsd_currency', isset($data['currency']) ? sanitize_text_field($data['currency']) : LSD_Options::currency());

        // Availability
        if (!$partial || array_key_exists('ava', $data))
        {
            $hours = $data['ava'] ?? [];
            $existing_hours = get_post_meta($this->post->ID, 'lsd_ava', true);
            if ($partial && $hours && is_array($existing_hours))
            {
                foreach ($hours as $day => $values) $hours[$day] = $values + ($existing_hours[$day] ?? []);
                $hours += $existing_hours;
            }
            $this->save_meta($this->post->ID, 'lsd_ava', $hours);
        }

        // Contact Details
        if (!$partial || array_key_exists('email', $data)) $this->save_meta($this->post->ID, 'lsd_email', isset($data['email']) ? sanitize_email($data['email']) : '');
        if (!$partial || array_key_exists('phone', $data)) $this->save_meta($this->post->ID, 'lsd_phone', isset($data['phone']) ? sanitize_text_field($data['phone']) : '');
        if (!$partial || array_key_exists('website', $data)) $this->save_meta($this->post->ID, 'lsd_website', isset($data['website']) ? esc_url($data['website']) : '');
        if (!$partial || array_key_exists('contact_address', $data)) $this->save_meta($this->post->ID, 'lsd_contact_address', isset($data['contact_address']) ? sanitize_text_field($data['contact_address']) : '');

        $cta_fields = ['cta_mode' => 'mode', 'cta_text' => 'text', 'cta_target' => 'target', 'cta_url' => 'url', 'cta_popup' => 'content'];
        $save_cta = !$partial || array_intersect(array_keys($cta_fields), array_keys($data));
        if ($partial && $save_cta)
        {
            $existing_cta = get_post_meta($this->post->ID, 'lsd_call_to_action', true);
            foreach ($cta_fields as $field => $part) if (!array_key_exists($field, $data) && isset($existing_cta[$part])) $data[$field] = $existing_cta[$part];
        }
        $cta_text = isset($data['cta_text']) ? sanitize_text_field($data['cta_text']) : '';
        $cta_options = ['details', 'lightbox', 'custom', 'popup'];

        $cta_target = isset($data['cta_target']) ? sanitize_text_field($data['cta_target']) : 'details';
        if (!in_array($cta_target, $cta_options, true)) $cta_target = 'details';
        if ($cta_target === 'popup' && !LSD_Base::isPro()) $cta_target = 'details';

        $cta_mode = isset($data['cta_mode']) ? sanitize_text_field($data['cta_mode']) : 'custom';
        if (!in_array($cta_mode, ['inherit', 'custom'], true)) $cta_mode = 'custom';

        $cta_url = isset($data['cta_url']) ? esc_url_raw($data['cta_url']) : '';
        $cta_popup = isset($data['cta_popup']) ? wp_kses_post($data['cta_popup']) : '';

        if ($save_cta) $this->save_meta($this->post->ID, 'lsd_call_to_action', [
            'mode' => $cta_mode,
            'text' => $cta_text,
            'target' => $cta_target,
            'url' => $cta_url,
            'content' => $cta_popup,
        ]);

        if (!empty($data['privacy_consent']) && LSD_Privacy::is_consent_enabled('dashboard'))
        {
            $log_extra = [
                'context' => 'listing_submission',
                'listing_id' => $this->post->ID,
            ];

            if (!empty($data['guest_email'])) $log_extra['email'] = sanitize_email($data['guest_email']);
            else if (!empty($data['email'])) $log_extra['email'] = sanitize_email($data['email']);

            $current_user = get_current_user_id();
            if ($current_user) $log_extra['user_id'] = $current_user;

            $this->save_meta($this->post->ID, 'lsd_privacy_consent', LSD_Privacy::create_log($log_extra));
        }

        // add zero Visits
        add_post_meta($this->id(), 'lsd_visits', 0, true);

        // Keep hidden data on ordinary saves, but accept values explicitly supplied by an importer.
        if (LSD_Components::remark() || array_key_exists('remark', $data))
            if (!$partial || array_key_exists('remark', $data)) $this->save_meta($this->post->ID, 'lsd_remark', isset($data['remark']) && is_scalar($data['remark']) ? wp_kses_post((string) $data['remark']) : '');

        // Display Options
        $display_options = isset($data['displ']) && is_array($data['displ']) ? $data['displ'] : [];
        if (isset($display_options['style'])) $display_options['style'] = self::sanitize_display_style($display_options['style']);

        if (!$partial || array_key_exists('displ', $data)) $this->save_meta($this->post->ID, 'lsd_displ', $display_options);

        // Featured Image Alt Text
        if (array_key_exists('featured_image_alt', $data))
        {
            $this->save_meta($this->post->ID, 'lsd_featured_image_alt', sanitize_text_field($data['featured_image_alt']));
        }

        // Gallery
        $gallery = isset($data['gallery']) && is_array($data['gallery']) ? array_map('absint', $data['gallery']) : ($partial ? (array) get_post_meta($this->post->ID, 'lsd_gallery', true) : []);
        if ($gallery_mode !== 'preserve' && (!$partial || array_key_exists('gallery', $data))) $this->save_meta($this->post->ID, 'lsd_gallery', $gallery);

        // Gallery Image Alt Text
        if ($gallery_mode !== 'preserve' && (array_key_exists('gallery_alt', $data) || array_key_exists('gallery', $data)))
        {
            $gallery_alt = [];
            $gallery_alt_data = array_key_exists('gallery_alt', $data) ? (is_array($data['gallery_alt']) ? $data['gallery_alt'] : []) : (array) get_post_meta($this->post->ID, 'lsd_gallery_alt', true);
            if ($partial && $gallery_alt_data) $gallery_alt_data += (array) get_post_meta($this->post->ID, 'lsd_gallery_alt', true);
            foreach ($gallery as $image_id)
            {
                $alt = isset($gallery_alt_data[$image_id]) ? sanitize_text_field($gallery_alt_data[$image_id]) : '';
                if ($alt !== '') $gallery_alt[(string) $image_id] = $alt;
            }
            $this->save_meta($this->post->ID, 'lsd_gallery_alt', $gallery_alt);
        }

        if ($gallery_mode === 'featured_image')
        {
            $featured_image = $gallery[0] ?? 0;
            if ($featured_image !== (int) get_post_thumbnail_id($this->post->ID))
            {
                if ($featured_image) set_post_thumbnail($this->post->ID, $featured_image);
                else delete_post_thumbnail($this->post->ID);
            }

            if ($featured_image && $featured_image === (int) get_post_thumbnail_id($this->post->ID))
                $this->save_meta($this->post->ID, self::GALLERY_FEATURED_IMAGE_META, $featured_image);

            $alt = '';
            if ($featured_image && self::custom_alt())
            {
                $saved_gallery_alt = (array) get_post_meta($this->post->ID, 'lsd_gallery_alt', true);
                $alt = $saved_gallery_alt[$featured_image] ?? '';
            }
            if ($alt === '') delete_post_meta($this->post->ID, 'lsd_featured_image_alt');
            else $this->save_meta($this->post->ID, 'lsd_featured_image_alt', wp_slash($alt));
        }
        else if ((!$partial || isset($data['gallery']) || isset($data['gallery_alt']) || isset($data['featured_image_alt'])) &&
            get_post_meta($this->post->ID, self::GALLERY_FEATURED_IMAGE_META, true)
        ) delete_post_meta($this->post->ID, self::GALLERY_FEATURED_IMAGE_META);

        // Embeds
        if (array_key_exists('embeds', $data))
        {
            $this->save_meta($this->post->ID, 'lsd_embeds', is_array($data['embeds']) ? $this->indexify($data['embeds']) : []);
        }

        if (LSD_Components::faq() || array_key_exists('faqs', $data))
            if (!$partial || array_key_exists('faqs', $data)) $this->save_meta($this->post->ID, 'lsd_faqs', isset($data['faqs']) && is_array($data['faqs']) ? $this->indexify($data['faqs']) : []);

        // Guest Data
        if (isset($data['guest_email']))
        {
            // Guest Email
            $guest_email = sanitize_email($data['guest_email']);

            $this->save_meta($this->post->ID, 'lsd_guest_email', $guest_email);
            $this->save_meta($this->post->ID, 'lsd_guest_message', isset($data['guest_message']) ? sanitize_text_field($data['guest_message']) : '');
            $this->save_meta($this->post->ID, 'lsd_guest_fullname', isset($data['guest_fullname']) ? sanitize_text_field($data['guest_fullname']) : '');
        }

        // Registration Method
        $guest_registration = $this->settings['submission_guest_registration'] ?? 'approval';

        // Create user and assign listing to new user
        $guest_email = get_post_meta($this->post->ID, 'lsd_guest_email', true);
        if (is_email($guest_email) && $guest_registration === 'submission' && !$data_id)
        {
            LSD_User::listing(
                $this->post->ID,
                $guest_email,
                $data['guest_password'] ?? '',
                $data['guest_fullname'] ?? ''
            );
        }

        // Save Third Party Data
        if (!$this->defer_saved) do_action('lsd_listing_saved', $this->post, $data, !$partial && !$data_id);

        // New Listing Action
        if ($trigger_actions && !$partial && !$data_id) do_action('lsd_new_listing', $this->post->ID);
    }

    /**
     * Sanitize a single-listing display style before storing it in post meta.
     *
     * @param mixed $style
     * @return string
     */
    public static function sanitize_display_style($style): string
    {
        if (!is_scalar($style)) return '';

        $style = sanitize_key((string) $style);
        if ($style === 'builder' || preg_match('/^tb_[1-9][0-9]*$/', $style)) return $style;

        $styles = LSD_Styles::details();
        return isset($styles[$style]) ? $style : '';
    }

    /**
     * Validate the effective coordinates, preserving omitted fields and location-free saves.
     *
     * @param array $data
     */
    public function validate_location(array $data)
    {
        if (!empty($data['_lsd_skip_location'])) return true;

        return self::validate_coordinates(
            $data['latitude'] ?? $this->settings['map_backend_lt'],
            $data['longitude'] ?? $this->settings['map_backend_ln']
        );
    }

    /**
     * Accept only finite geographic numbers, including numeric form/import strings.
     *
     * @param mixed $lat
     * @param mixed $lng
     */
    private static function validate_coordinates($lat, $lng)
    {
        foreach ([[$lat, 90], [$lng, 180]] as [$value, $maximum])
        {
            if (!is_numeric($value) || !is_finite((float) $value) || abs((float) $value) > $maximum)
                return new WP_Error('listdom_invalid_coordinates', esc_html__('Latitude must be a finite number between -90 and 90, and longitude between -180 and 180.', 'listdom'));
        }

        return true;
    }

    public function update_geopoint($listing_id, $lat, $lng)
    {
        $validation = self::validate_coordinates($lat, $lng);
        if (is_wp_error($validation)) return $validation;

        // Listdom DB
        $db = new LSD_db();

        // Listdom Data ID
        $data_id = $db->select($db->prepare('SELECT `id` FROM `#__lsd_data` WHERE `id` = %d', $listing_id));

        // Insert Geo Point on Listdom Table
        if (!$data_id) $db->q($db->prepare('INSERT INTO `#__lsd_data` (`id`, `latitude`, `longitude`) VALUES (%d, %.8f, %.8f)', $listing_id, $lat, $lng));
        else $db->q($db->prepare('UPDATE `#__lsd_data` SET `latitude` = %.8f, `longitude` = %.8f WHERE `id` = %d', $lat, $lng, $listing_id));

        // Update Point Field
        $db->q($db->prepare('UPDATE `#__lsd_data` SET `point` = Point(`latitude`, `longitude`) WHERE `id` = %d', $listing_id));

        return $data_id;
    }

    public function id(): int
    {
        return $this->post->ID;
    }

    public function get_title()
    {
        $element = new LSD_Element_Title();
        return $element->get($this->post->ID);
    }

    public function get_content($content)
    {
        $element = new LSD_Element_Content();
        return $element->get($content);
    }

    public function get_remark()
    {
        $element = new LSD_Element_Remark();
        return $element->get($this->post->ID);
    }

    /**
     * Return the listing excerpt with the requested paragraph formatting.
     *
     * @param mixed $limit
     * @param mixed $read_more
     * @param mixed $full
     * @param mixed $auto_p
     */
    public function get_excerpt($limit = 15, $read_more = false, $full = false, $auto_p = true)
    {
        $element = new LSD_Element_Excerpt();
        return $element->get($this->post->ID, $limit, $read_more, $full, $auto_p);
    }

    public function get_features($method = 'list', $show_icons = true, $enable_link = true, $list_style = 'per-row')
    {
        $element = new LSD_Element_Features($show_icons, $enable_link);

        if ($method === 'text') return $element->text($this->post->ID);
        else return $element->get($this->post->ID, $list_style);
    }

    public function get_tags($enable_link = true)
    {
        $element = new LSD_Element_Tags($enable_link);
        return $element->get($this->post->ID);
    }

    public function get_categories($args = true, $multiple_categories = false, $color_method = 'bg', $enable_link = true)
    {
        if (!is_array($args))
        {
            $args = [
                'show_color' => (bool) $args,
                'multiple_categories' => $multiple_categories,
                'color_method' => $color_method,
                'enable_link' => $enable_link,
                'display_name' => true,
                'display_icon' => false,
            ];
        }

        $element = new LSD_Element_Categories($args);
        return $element->get($this->post->ID);
    }

    /**
     * Return native block attributes.
     *
     * @param mixed $show_icons
     * @param mixed $show_attribute_title
     * @param mixed $show_separator
     * @param mixed $layout
     * @param mixed $hide_empty
     * @param mixed $fields
     */
    public function get_attributes($show_icons = false, $show_attribute_title = true, $show_separator = false, $layout = 'column', $hide_empty = true, $fields = null)
    {
        $element = new LSD_Element_Attributes();
        return $element->get($this->post->ID, $show_icons, $show_attribute_title, $show_separator, $layout, $hide_empty, $fields);
    }

    public function get_map($args = [])
    {
        $element = new LSD_Element_Map();
        return $element->get($this->post->ID, $args);
    }

    public static function image_alt($listing_id, $attachment_id, bool $featured = false): string
    {
        $listing_id = (int) $listing_id;
        $attachment_id = (int) $attachment_id;
        $alt = '';
        if (self::custom_alt($featured))
        {
            if ($featured) $alt = get_post_meta($listing_id, 'lsd_featured_image_alt', true);
            else
            {
                $gallery_alt = get_post_meta($listing_id, 'lsd_gallery_alt', true);
                if (is_array($gallery_alt) && isset($gallery_alt[$attachment_id])) $alt = $gallery_alt[$attachment_id];
            }
        }

        $alt = is_scalar($alt) ? trim((string) $alt) : '';
        if ($alt === '' && $attachment_id) $alt = trim((string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true));

        return $alt;
    }

    public static function custom_alt(bool $featured = false): bool
    {
        static $options = null;
        if ($options === null)
        {
            $page_options = LSD_Options::details_page();
            $elements = isset($page_options['elements']) && is_array($page_options['elements']) ? $page_options['elements'] : [];
            $options = [
                'image' => isset($elements['image']) && is_array($elements['image']) && !empty($elements['image']['custom_alt']),
                'gallery' => isset($elements['gallery']) && is_array($elements['gallery']) && !empty($elements['gallery']['custom_alt']),
            ];
        }

        return $featured ? $options['image'] : $options['gallery'];
    }

    public function get_featured_image($size = 'full', string $itemprop = 'image')
    {
        $element = new LSD_Element_Image();
        return $element->get($size, $this->post->ID, $itemprop);
    }

    public function get_cover_image($size = [390, 260], $link_method = 'normal', string $style = '')
    {
        $element = new LSD_Element_Image();
        return $element->cover($size, $this->post->ID, $link_method, $style);
    }

    public function get_image_slider($size = [390, 260], $link_method = 'normal', string $style = '')
    {
        $element = new LSD_Element_Image();
        return $element->slider($size, $this->post->ID, $link_method, $style);
    }

    public function get_image_module($shortcode, $size = null)
    {
        if ($size === null) $size = $shortcode->presentation_image_size();
        if ($shortcode->image_method === 'slider') return $this->get_image_slider(
            $size,
            $shortcode->get_listing_link_method(),
            $shortcode->get_single_listing_style()
        );
        else return $this->get_cover_image(
            $size,
            $shortcode->get_listing_link_method(),
            $shortcode->get_single_listing_style()
        );
    }

    public function get_gallery($params = [])
    {
        $element = new LSD_Element_Gallery();
        return $element->get($params, $this->post->ID);
    }

    public function get_embeds()
    {
        $element = new LSD_Element_Embed();
        return $element->get($this->post->ID);
    }

    public function get_faqs($limit = 0)
    {
        $element = new LSD_Element_Faq();
        return $element->get($this->post->ID, $limit);
    }

    public function get_featured_video()
    {
        $element = new LSD_Element_Video();
        return $element->get($this->post->ID);
    }

    public function get_breadcrumb($icon = true, $taxonomy = LSD_Base::TAX_CATEGORY)
    {
        $element = new LSD_Element_Breadcrumb();
        return $element->get($icon, $taxonomy);
    }

    public function get_address($icon = true)
    {
        $element = new LSD_Element_Address();
        return $element->get($this->post->ID, $icon);
    }

    public function get_locations($args = [])
    {
        $element = new LSD_Element_Locations($args);
        return $element->get($this->post->ID);
    }

    public function get_price($minimized = false)
    {
        if (!LSD_Components::pricing()) return '';

        $element = new LSD_Element_Price();
        return $element->get($this->post->ID, $minimized);
    }

    public function get_price_class(): string
    {
        if (!LSD_Components::pricing()) return '';

        $class = (int) get_post_meta($this->post->ID, 'lsd_price_class', true);
        if (!trim($class)) $class = 2;

        switch ($class)
        {
            case 1:

                $tag = '$';
                $label = esc_html__('Cheap', 'listdom');
                break;

            case 3:

                $tag = '$$$';
                $label = esc_html__('High', 'listdom');
                break;

            case 4:

                $tag = '$$$$';
                $label = esc_html__('Ultra High', 'listdom');
                break;

            default:

                $tag = '$$';
                $label = esc_html__('Normal', 'listdom');
                break;
        }

        return '<span title="' . esc_attr($label) . '">' . $tag . '</span>';
    }

    public function get_availability($oneday = false, $day = null)
    {
        if (!LSD_Components::work_hours()) return '';

        $element = new LSD_Element_Availability($oneday, $day);
        return $element->get($this->post->ID);
    }

    public function get_phone(): string
    {
        $phone = get_post_meta($this->post->ID, 'lsd_phone', true);
        if (trim($phone) == '') return '';

        return '<i class="lsd-icon fas fa-phone-square-alt" aria-hidden="true"></i> ' . esc_html($phone);
    }

    public function get_email(): string
    {
        $email = get_post_meta($this->post->ID, 'lsd_email', true);
        if (trim($email) == '') return '';

        return '<i class="lsd-icon fa fa-envelope" aria-hidden="true"></i> ' . esc_html($email);
    }

    public function get_owner($layout = 'details', $args = [])
    {
        $element = new LSD_Element_Owner($layout, $args);
        return $element->get($this->post->ID);
    }

    public function get_abuse(array $args = [])
    {
        $element = new LSD_Element_Abuse($args);
        return $element->get($this->post->ID);
    }

    /**
     * Return labels used by the native editor.
     *
     * @param mixed $style
     * @param mixed $enable_link
     * @param mixed $default_colors
     */
    public function get_labels($style = 'tags', $enable_link = true, $default_colors = true)
    {
        $element = new LSD_Element_Labels($style, $enable_link);
        $labels = $element->get($this->post->ID);
        return $default_colors ? $labels : preg_replace('/\sstyle=(["\']).*?\1/', '', $labels);
    }

    public function get_share_buttons($layout = 'archive', $args = [])
    {
        if (!LSD_Components::socials()) return '';

        $element = new LSD_Element_Share($layout, $args);
        return $element->get($this->post->ID);
    }

    public function get_cta(string $context = 'archive', array $args = [])
    {
        if (!LSD_Components::cta()) return '';

        $element = new LSD_Element_Cta();

        $args['context'] = $context;
        $args['listing'] = $this;

        return $element->get($this->post->ID, $args);
    }

    public function get_related_listings($args = [])
    {
        if (!LSD_Components::related()) return '';

        $element = new LSD_Element_Related($args);
        return $element->get($this->post->ID);
    }

    public function get_marker(): string
    {
        $icon = '';
        $bgcolor = '';

        $category = $this->get_data_category();
        if ($category && isset($category->term_id))
        {
            $icon = LSD_Taxonomies::icon($category->term_id);
            $bgcolor = get_term_meta($category->term_id, 'lsd_color', true);
        }

        // Marker
        $marker = '<div class="lsd-marker-container" style="background-color: ' . esc_attr($bgcolor) . '">
            <span class="lsd-marker-inner"></span>
            ' . $icon . '
        </div>';

        // Apply Filters
        return LSD_Kses::element(apply_filters('lsd_marker', $marker, $this));
    }

    public function get_infowindow()
    {
        $element = new LSD_Element_Infowindow();
        $element->set_listing($this);

        $infowindow = $element->get($this->post->ID);

        // Apply Filters
        return apply_filters('lsd_infowindow', $infowindow, $element);
    }

    public function get_map_card()
    {
        $element = new LSD_Element_Mapcard();
        $element->set_listing($this);

        $card = $element->get($this->post->ID);

        // Apply Filters
        return apply_filters('lsd_map_card', $card, $element);
    }

    /**
     * @return bool|WP_Term
     */
    public function get_data_category()
    {
        return self::get_primary_category($this->post->ID);
    }

    /**
     * @param $listing_id
     * @return bool|WP_Term
     */
    public static function get_primary_category($listing_id)
    {
        // Primary Category
        $primary = get_post_meta($listing_id, 'lsd_primary_category', true);
        if ($primary)
        {
            $term = get_term_by('slug', sanitize_title((string) $primary), LSD_Base::TAX_CATEGORY);
            if ($term instanceof WP_Term) return $term;

            $term = is_numeric($primary) ? get_term((int) $primary, LSD_Base::TAX_CATEGORY) : null;
            if ($term instanceof WP_Term) return $term;
        }

        // Get the First Category
        $terms = wp_get_post_terms($listing_id, LSD_Base::TAX_CATEGORY);
        if (!count($terms)) return null;

        return $terms[0];
    }

    public function get_category_color()
    {
        $category = $this->get_data_category();
        return $category && isset($category->term_id)
            ? get_term_meta($category->term_id, 'lsd_color', true)
            : '';
    }

    public function get_contact_info(array $args = [])
    {
        $element = new LSD_Element_Contact();
        $element->set_listing($this);

        return $element->get($this->post->ID, $args);
    }

    public function get_favorite_button($type = 'heart')
    {
        return apply_filters('lsd_favorite_button', '', $type, $this);
    }

    public function get_compare_button($type = 'icon')
    {
        return apply_filters('lsd_compare_button', '', $type, $this);
    }

    public function is_claimed(): bool
    {
        $claimed = apply_filters('lsd_is_claimed', $this->is('claimed') ? 1 : 0, $this->post->ID);
        return (bool) $claimed && class_exists(\LSDPACCLM\Base::class);
    }

    public function is_verified(): bool
    {
        // Verified labels follow the claim badge lifecycle, not permanent ownership.
        return class_exists(\LSDPACCLM\Claim::class) && is_callable([\LSDPACCLM\Claim::class, 'badge_active']) && \LSDPACCLM\Claim::badge_active($this->post->ID);
    }

    public function get_claim_button()
    {
        return apply_filters('lsd_claim_button', '', $this);
    }

    public function get_rate_stars($type = 'stars', $link = true)
    {
        return apply_filters('lsd_rate_stars', '', $type, $link, $this);
    }

    public function get_shape_fill_color()
    {
        return $this->settings['map_shape_fill_color'] ?? '#1e90ff';
    }

    public function get_shape_fill_opacity()
    {
        return $this->settings['map_shape_fill_opacity'] ?? '0.3';
    }

    public function get_shape_stroke_color()
    {
        return $this->settings['map_shape_stroke_color'] ?? '#1e74c7';
    }

    public function get_shape_stroke_opacity()
    {
        return $this->settings['map_shape_stroke_opacity'] ?? '0.8';
    }

    public function get_shape_stroke_weight()
    {
        return $this->settings['map_shape_stroke_weight'] ?? '2';
    }

    public function image_class_wrapper(): string
    {
        return has_post_thumbnail($this->post->ID) ? 'lsd-has-image' : 'lsd-has-no-image';
    }

    public function get_meta($key)
    {
        return get_post_meta($this->post->ID, $key, true);
    }

    public function is_shape(): bool
    {
        return $this->get_meta('lsd_object_type') === 'shape';
    }

    public function update_visits()
    {
        $visits = $this->get_visits();
        update_post_meta($this->post->ID, 'lsd_visits', ++$visits);
    }

    public function get_visits()
    {
        $visits = $this->get_meta('lsd_visits');
        if (!$visits) $visits = apply_filters('lsd_listing_visits_start', 0);

        return $visits;
    }

    public function update_contacts()
    {
        $visits = $this->get_contacts();
        update_post_meta($this->post->ID, 'lsd_contacts', ++$visits);
    }

    public function get_contacts()
    {
        $contacts = $this->get_meta('lsd_contacts');
        if (!$contacts) $contacts = apply_filters('lsd_listing_contacts_start', 0);

        return $contacts;
    }

    public function get_title_tag(string $method = 'normal', string $style = ''): string
    {
        // Link is Enabled
        if (in_array($method, ['normal', 'blank', 'map', 'lightbox', 'right-panel', 'left-panel', 'bottom-panel']))
        {
            return '<a
                data-listing-id="' . esc_attr($this->id()) . '"
                data-listdom-style="' . $style . '"
                ' . ($method === 'map' ? 'data-listdom-map' : '') . '
                href="' . esc_url(get_the_permalink($this->id())) . '"
                ' . ($method === 'blank' ? 'target="_blank"' : '') . '
                ' . ($method === 'lightbox' ? 'data-listdom-lightbox' : '') . '
                ' . ($method === 'right-panel' ? 'data-listdom-panel="right"' : '') . '
                ' . ($method === 'left-panel' ? 'data-listdom-panel="left"' : '') . '
                ' . ($method === 'bottom-panel' ? 'data-listdom-panel="bottom"' : '') . '
                ' . lsd_schema()->url() . '
            >' . LSD_Kses::element($this->get_title()) . '</a>';
        }
        // Link is Disabled
        else return LSD_Kses::element($this->get_title());
    }

    public static function normalize_file_extensions($extensions): array
    {
        if (is_array($extensions)) $values = $extensions;
        else if (is_string($extensions) && trim($extensions) !== '') $values = preg_split('/[\s,]+/', $extensions);
        else $values = [];

        $normalized = [];
        foreach ($values as $extension)
        {
            $extension = strtolower(trim((string) $extension));
            $extension = ltrim($extension, '.');
            $extension = preg_replace('/[^a-z0-9]/', '', $extension);

            if ($extension === '') continue;
            if (in_array($extension, $normalized, true)) continue;

            $normalized[] = $extension;
        }

        return $normalized;
    }

    protected static function get_file_rules(int $term_id): array
    {
        $extensions_raw = get_term_meta($term_id, 'lsd_file_extensions', true);
        $max_size_raw = get_term_meta($term_id, 'lsd_file_max_size', true);

        $max_size = is_numeric($max_size_raw) ? (int) $max_size_raw : 0;
        if ($max_size < 0) $max_size = 0;

        return [
            'extensions' => self::normalize_file_extensions($extensions_raw),
            'max_size' => $max_size,
        ];
    }

    public static function validate_file_attribute_value($value, int $term_id, string $label = '', bool $enforce_size_validation = false): array
    {
        if (is_array($value) || is_object($value))
        {
            return [
                'valid' => false,
                'value' => '',
                'message' => sprintf(
                    /* translators: %s: Custom field label. */
                    esc_html__('The selected file for "%s" is invalid.', 'listdom'),
                    $label !== '' ? $label : esc_html__('File', 'listdom')
                ),
            ];
        }

        $value = trim((string) $value);
        if ($value === '')
        {
            return [
                'valid' => true,
                'value' => '',
                'message' => '',
            ];
        }

        $attachment_id = 0;
        $file_url = '';
        $file_path = '';

        if (is_numeric($value))
        {
            $attachment_id = (int) $value;
            $file_url = (string) wp_get_attachment_url($attachment_id);
            $file_path = (string) get_attached_file($attachment_id);
        }
        else if (filter_var($value, FILTER_VALIDATE_URL))
        {
            $file_url = esc_url_raw($value);
            $attachment_id = attachment_url_to_postid($file_url);

            if ($attachment_id)
            {
                $file_path = (string) get_attached_file($attachment_id);
            }
        }

        if (!$attachment_id && $file_url === '')
        {
            return [
                'valid' => false,
                'value' => '',
                'message' => sprintf(
                    /* translators: %s: Custom field label. */
                    esc_html__('The selected file for "%s" is invalid.', 'listdom'),
                    $label !== '' ? $label : esc_html__('File', 'listdom')
                ),
            ];
        }

        $file_name = '';
        if ($file_path !== '') $file_name = wp_basename($file_path);
        if ($file_name === '' && $file_url !== '')
        {
            $path = wp_parse_url($file_url, PHP_URL_PATH);
            if (is_string($path) && trim($path) !== '') $file_name = wp_basename($path);
        }
        if ($file_name === '') $file_name = $value;

        $extension = '';
        if ($file_name !== '')
        {
            $extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            $extension = preg_replace('/[^a-z0-9]/', '', $extension);
        }

        $file_size = 0;
        if ($file_path !== '' && file_exists($file_path))
        {
            $size = filesize($file_path);
            if ($size !== false) $file_size = $size;
        }

        $rules = self::get_file_rules($term_id);
        if (count($rules['extensions']) && (!trim($extension) || !in_array($extension, $rules['extensions'], true)))
        {
            return [
                'valid' => false,
                'value' => '',
                'message' => sprintf(
                    /* translators: 1: Custom field label, 2: Allowed extensions list. */
                    esc_html__('The selected file for "%1$s" has an invalid extension. Allowed extensions are: %2$s.', 'listdom'),
                    $label !== '' ? $label : esc_html__('File', 'listdom'),
                    implode(', ', $rules['extensions'])
                ),
            ];
        }

        if ($enforce_size_validation && $rules['max_size'] > 0 && $file_size > 0 && $file_size > ($rules['max_size'] * 1024))
        {
            return [
                'valid' => false,
                'value' => '',
                'message' => sprintf(
                    /* translators: 1: Custom field label, 2: Maximum allowed size in KB. */
                    esc_html__('The selected file for "%1$s" exceeds the maximum allowed size of %2$s KB.', 'listdom'),
                    $label !== '' ? $label : esc_html__('File', 'listdom'),
                    $rules['max_size']
                ),
            ];
        }

        return [
            'valid' => true,
            'value' => $attachment_id ? (string) $attachment_id : $file_url,
            'message' => '',
        ];
    }

    public static function restore_rich_attribute_values(array $data, array $raw_data): array
    {
        if (
            !isset($data['attributes'], $raw_data['attributes']) ||
            !is_array($data['attributes']) ||
            !is_array($raw_data['attributes'])
        ) return $data;

        foreach (LSD_Main::get_attributes_details() as $attribute_detail)
        {
            if (($attribute_detail['field_type'] ?? '') !== 'textarea' || empty($attribute_detail['editor'])) continue;

            $slug = $attribute_detail['slug'] ?? '';
            if ($slug === '' || !array_key_exists($slug, $raw_data['attributes'])) continue;

            $raw_value = $raw_data['attributes'][$slug];
            if (is_array($raw_value) || is_object($raw_value)) continue;

            $data['attributes'][$slug] = wp_unslash((string) $raw_value);
        }

        return $data;
    }

    protected function normalize_attribute_value($value, string $type, bool $editor = false, int $term_id = 0, string $label = '', bool $trigger_actions = false): string
    {
        if (is_array($value) || is_object($value)) return '';

        if ($type === 'textarea')
        {
            if ($editor)
            {
                $value = wp_kses_post((string) $value);
                if (trim(wp_strip_all_tags($value)) === '') return '';

                return $value;
            }

            $value = sanitize_textarea_field((string) $value);
            $value = trim($value);

            if ($value === '') return '';

            return $value;
        }

        $value = sanitize_text_field((string) $value);
        $value = trim($value);

        if ($value === '') return '';

        switch ($type)
        {
            case 'date':

                $dt = DateTime::createFromFormat('Y-m-d', $value);
                if ($dt instanceof DateTime) return sanitize_text_field($dt->format('Y-m-d'));

                $timestamp = strtotime($value);
                if ($timestamp !== false) return sanitize_text_field(lsd_date('Y-m-d', $timestamp));

                break;

            case 'time':

                foreach (['H:i', 'H:i:s'] as $format)
                {
                    $dt = DateTime::createFromFormat($format, $value);
                    if ($dt instanceof DateTime) return sanitize_text_field($dt->format($format));
                }

                $timestamp = strtotime($value);
                if ($timestamp !== false) return sanitize_text_field(lsd_date('H:i', $timestamp));

                break;

            case 'datetime':

                $normalized = str_replace(' ', 'T', $value);

                foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format)
                {
                    $dt = DateTime::createFromFormat($format, $normalized);
                    if ($dt instanceof DateTime) return sanitize_text_field($dt->format('Y-m-d\TH:i'));
                }

                $timestamp = strtotime(str_replace('T', ' ', $normalized));
                if ($timestamp !== false) return sanitize_text_field(lsd_date('Y-m-d\TH:i', $timestamp));

                break;

            case 'file':

                $validation = self::validate_file_attribute_value($value, $term_id, wp_strip_all_tags($label), true);
                if (!$validation['valid'])
                {
                    if ($trigger_actions && !empty($validation['message'])) LSD_Flash::add($validation['message'], 'error');
                    return '';
                }

                return (string) ($validation['value'] ?? '');

            default:
                break;
        }

        return $value;
    }

    public function is($key = null): bool
    {
        // No Key
        if (!trim($key)) return false;

        // Claim Status
        if ($key === 'claimed')
        {
            return (boolean) get_post_meta($this->post->ID, 'lsd_claimed', true);
        }

        return false;
    }

    public function get_children($limit = -1): array
    {
        // Get Children
        return get_posts([
            'post_type' => LSD_Base::PTYPE_LISTING,
            'posts_per_page' => $limit,
            'meta_query' => [[
                'key' => 'lsd_parent',
                'value' => $this->post->ID,
            ]],
        ]);
    }

    public function has_child(): bool
    {
        return (boolean) count($this->get_children(1));
    }
}
