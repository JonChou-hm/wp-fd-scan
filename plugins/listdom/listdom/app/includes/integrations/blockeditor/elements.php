<?php

/** Dynamic rendering shared by the basic listing blocks. */
class LSD_Integrations_Blockeditor_Elements
{
    private static $instance_count = 0;
    private static $rendering_content = false;

    public static function rendering_description(): bool
    {
        return self::$rendering_content;
    }

    public static function title($attributes): string
    {
        return self::output('title', $attributes);
    }

    public static function address($attributes): string
    {
        return self::output('address', $attributes);
    }

    public static function excerpt($attributes): string
    {
        return self::output('excerpt', $attributes);
    }

    public static function image($attributes): string
    {
        return self::output('image', $attributes);
    }

    public static function gallery($attributes): string
    {
        return self::output('gallery', $attributes);
    }

    public static function content($attributes): string
    {
        return self::output('content', $attributes);
    }

    public static function video($attributes): string
    {
        return self::output('video', $attributes);
    }

    public static function embeds($attributes): string
    {
        return self::output('embeds', $attributes);
    }

    public static function faqs($attributes): string
    {
        return self::output('faqs', $attributes);
    }

    public static function categories($attributes): string
    {
        return self::output('categories', $attributes);
    }

    public static function locations($attributes): string
    {
        return self::output('locations', $attributes);
    }

    public static function tags($attributes): string
    {
        return self::output('tags', $attributes);
    }

    public static function labels($attributes): string
    {
        return self::output('labels', $attributes);
    }

    public static function features($attributes): string
    {
        return self::output('features', $attributes);
    }

    public static function attributes($attributes): string
    {
        return self::output('attributes', $attributes);
    }

    public static function price($attributes): string
    {
        return self::output('price', $attributes);
    }

    public static function price_class($attributes): string
    {
        return self::output('price-class', $attributes);
    }

    public static function availability($attributes): string
    {
        return self::output('availability', $attributes);
    }

    public static function remark($attributes): string
    {
        return self::output('remark', $attributes);
    }

    public static function rate($attributes): string
    {
        return self::output('rate', $attributes);
    }

    public static function contact($attributes): string
    {
        return self::output('contact', $attributes);
    }

    public static function contact_item($attributes): string
    {
        return self::output('contact-item', $attributes);
    }

    public static function owner($attributes): string
    {
        return self::output('owner', $attributes);
    }

    public static function abuse($attributes): string
    {
        return self::output('abuse', $attributes);
    }

    public static function map($attributes): string
    {
        return self::output('map', $attributes);
    }

    public static function direction($attributes): string
    {
        return self::output('direction', $attributes);
    }

    public static function breadcrumb($attributes): string
    {
        return self::output('breadcrumb', $attributes);
    }

    public static function share($attributes): string
    {
        return self::output('share', $attributes);
    }

    public static function back_button($attributes): string
    {
        return self::output('back-button', $attributes);
    }

    public static function cta($attributes): string
    {
        return self::output('cta', $attributes);
    }

    public static function related($attributes): string
    {
        return self::output('related', $attributes);
    }

    private static function output(string $kind, $attributes): string
    {
        if ($kind === 'rate' && has_filter('lsd_rate_stars') === false)
        {
            if (defined('REST_REQUEST') && REST_REQUEST && !empty($_REQUEST['lsd_editor_preview']))
                return '<div class="lsd-listing-block-placeholder">' . esc_html__('Activate the Listdom Review add-on to display ratings.', 'listdom') . '</div>';

            return '';
        }

        $listing = LSD_Integrations_Blockeditor_Listing::get();
        if (!$listing)
        {
            if (defined('REST_REQUEST') && REST_REQUEST && !empty($_REQUEST['lsd_editor_preview']))
                return '<div class="lsd-listing-block-placeholder">' . esc_html__('No listing available for preview.', 'listdom') . '</div>';

            return '';
        }

        $access = LSD_Integrations_Blockeditor_Listing::prepare($listing);
        if ($access !== null) return $access;

        if ($kind === 'content')
        {
            if (self::$rendering_content) return '';
            if (LSD_Integrations_Blockeditor_Listing::in_own_content($listing))
            {
                if (defined('REST_REQUEST') && REST_REQUEST && !empty($_REQUEST['lsd_editor_preview']))
                    return '<div class="lsd-listing-block-placeholder">' . esc_html__('Listing Content is available in listing templates, outside the listing description.', 'listdom') . '</div>';

                return '';
            }
        }

        $name = 'listdom/listing-' . $kind;
        $styles_before = wp_styles()->queue;
        $html = LSD_Integrations_Blockeditor_Listing::with_post($listing, function () use ($name, $attributes, $listing): string
        {
            switch ($name)
            {
                case 'listdom/listing-title':
                    $tag = $attributes['titleTag'] ?? 'h2';
                    if (!in_array($tag, ['h1', 'h2', 'h3', 'h4', 'p', 'strong'], true)) $tag = 'h2';
                    $method = $attributes['linkMethod'] ?? 'normal';
                    if (!array_key_exists($method, LSD_Base::get_listing_link_methods())) $method = 'normal';
                    return '<' . $tag . '>' . $listing->get_title_tag($method) . '</' . $tag . '>';

                case 'listdom/listing-address':
                    $show_icon = !isset($attributes['showIcon']) || (bool) $attributes['showIcon'];
                    $address = $listing->get_address($show_icon);
                    return $show_icon ? LSD_Controls::replace_icon($address, $attributes['lsd_uwcs_address_icon'] ?? '') : $address;

                case 'listdom/listing-excerpt':
                    $words = isset($attributes['words']) ? max(1, (int) $attributes['words']) : 12;
                    $excerpt_values = (new LSD_Controls_Settings(LSD_Controls::registry(), [LSD_Controls_Mapping::class, 'for_control']))
                        ->contents('excerpt', 'block', $attributes);
                    return $listing->get_excerpt(
                        $words,
                        (bool) ($excerpt_values['read_more'] ?? ($attributes['read_more'] ?? false)),
                        (bool) ($excerpt_values['full'] ?? ($attributes['full'] ?? false)),
                        (bool) ($excerpt_values['auto_p'] ?? true)
                    );

                case 'listdom/listing-image':
                    $size = $attributes['imageSize'] ?? 'full';
                    if (!in_array($size, get_intermediate_image_sizes(), true) && $size !== 'full') $size = 'full';
                    $method = $attributes['lsd_uwcs_image_link_method'] ?? null;
                    $image = $method === null || $method === 'disabled' ? $listing->get_featured_image($size)
                        : $listing->get_cover_image($size, (string) $method);
                    return $image . self::image_overlays($listing, $attributes);

                case 'listdom/listing-gallery':
                    $style = $attributes['galleryStyle'] ?? 'list';
                    if (!in_array($style, ['list', 'slider', 'linear'], true)) $style = 'list';
                    $link_method = $attributes['linkMethod'] ?? 'normal';
                    if (!array_key_exists($link_method, LSD_Base::get_listing_link_methods())) $link_method = 'normal';
                    $thumbnails = $attributes['thumbnailStatus'] ?? 'image';
                    if (!in_array($thumbnails, ['image', 'list', 'disabled'], true)) $thumbnails = 'image';
                    $navigation = $attributes['navigationMethod'] ?? 'dots';
                    if (!in_array($navigation, ['dots', 'nav', 'disabled'], true)) $navigation = 'dots';
                    return $listing->get_gallery([
                        'style' => $style,
                        'lightbox' => !isset($attributes['lightbox']) || (bool) $attributes['lightbox'],
                        'include_thumbnail' => !empty($attributes['includeThumbnail']),
                        'image_limit' => isset($attributes['imageLimit']) ? max(1, (int) $attributes['imageLimit']) : 4,
                        'autoplay' => !isset($attributes['autoplay']) || (bool) $attributes['autoplay'],
                        'link_method' => $link_method,
                        'thumbnail_status' => $thumbnails,
                        'navigation_method' => $navigation,
                        'auto_height' => !isset($attributes['autoHeight']) || (bool) $attributes['autoHeight'],
                        'loop' => !empty($attributes['loop']),
                    ]);

                case 'listdom/listing-content':
                    // A content block stored in the description must not render itself again.
                    self::$rendering_content = true;
                    // Keep paragraph formatting controlled by the block attribute.
                    $wpautop_priority = has_filter('the_content', 'wpautop');
                    $shortcode_unautop_priority = has_filter('the_content', 'shortcode_unautop');
                    if ($wpautop_priority !== false) remove_filter('the_content', 'wpautop', $wpautop_priority);
                    if ($shortcode_unautop_priority !== false) remove_filter('the_content', 'shortcode_unautop', $shortcode_unautop_priority);
                    try
                    {
                        $content = apply_filters('the_content', $listing->post->post_content);
                    }
                    finally
                    {
                        if ($wpautop_priority !== false) add_filter('the_content', 'wpautop', $wpautop_priority);
                        if ($shortcode_unautop_priority !== false) add_filter('the_content', 'shortcode_unautop', $shortcode_unautop_priority);
                        self::$rendering_content = false;
                    }
                    $words = isset($attributes['contentLength']) ? max(0, (int) $attributes['contentLength']) : 0;
                    if ($words) $content = wp_trim_words($content, $words, '');
                    if (!empty($attributes['autoParagraph'])) $content = wpautop($content);
                    return $listing->get_content($content);

                case 'listdom/listing-video':
                    return (string) $listing->get_featured_video();

                case 'listdom/listing-embeds':
                    return (string) $listing->get_embeds();

                case 'listdom/listing-faqs':
                    return $listing->get_faqs(isset($attributes['faqLimit']) ? max(0, (int) $attributes['faqLimit']) : 0);

                case 'listdom/listing-categories':
                    $method = $attributes['lsd_uwcs_categories_color_method'] ?? 'bg';
                    if (!in_array($method, ['bg', 'text'], true)) $method = 'bg';
                    return $listing->get_categories([
                        'show_color' => !isset($attributes['showColors']) || (bool) $attributes['showColors'],
                        'color_method' => $method,
                        'multiple_categories' => isset($attributes['multipleCategories']) ? (bool) $attributes['multipleCategories'] : (bool) apply_filters('lsd_listing_display_multiple_categories', false),
                        'display_name' => !isset($attributes['showNames']) || (bool) $attributes['showNames'],
                        'display_icon' => !empty($attributes['showIcons']),
                        'enable_link' => !isset($attributes['enableLinks']) || (bool) $attributes['enableLinks'],
                    ]);

                case 'listdom/listing-locations':
                    $links = !isset($attributes['enableLinks']) || (bool) $attributes['enableLinks'];
                    $icon = trim((string) ($attributes['lsd_uwcs_locations_icon'] ?? ''));
                    if ($icon === '') return $listing->get_locations(['enable_link' => $links]);

                    $classes = implode(' ', array_filter(array_map('sanitize_html_class', preg_split('/\s+/', $icon))));
                    $icon_html = '<i class="lsd-fe-icon ' . esc_attr($classes) . '" aria-hidden="true"></i>';
                    $terms = wp_get_post_terms($listing->id(), LSD_Base::TAX_LOCATION);
                    if (!is_array($terms) || !$terms) return '';
                    $items = [];
                    foreach ($terms as $term)
                    {
                        $name = esc_html($term->name);
                        $content = $links
                            ? '<a class="lsd-fe-icon-wrapper" href="' . esc_url(get_term_link($term->term_id, LSD_Base::TAX_LOCATION)) . '" ' . lsd_schema()->name() . '>' . $icon_html . $name . '</a>'
                            : '<span class="lsd-single-term lsd-fe-icon-wrapper" ' . lsd_schema()->name() . '>' . $icon_html . $name . '</span>';
                        $items[] = '<li class="lsd-locations-list-item" ' . lsd_schema()->scope()->type('https://schema.org/Place')->prop('areaServed') . '>' . $content . '</li>';
                    }
                    return '<ul class="lsd-locations-list">' . implode('', $items) . '</ul>';

                case 'listdom/listing-tags':
                    return $listing->get_tags(!isset($attributes['enableLinks']) || (bool) $attributes['enableLinks']);

                case 'listdom/listing-labels':
                    $style = $attributes['labelStyle'] ?? 'tags';
                    if (!in_array($style, ['tags', 'links'], true)) $style = 'tags';
                    return $listing->get_labels($style, !isset($attributes['enableLinks']) || (bool) $attributes['enableLinks']);

                case 'listdom/listing-features':
                    $method = $attributes['featureMethod'] ?? 'list';
                    $style = $attributes['featureStyle'] ?? 'per-row';
                    if (!in_array($style, ['per-row', 'inline'], true)) $style = 'per-row';
                    return $listing->get_features(
                        $method === 'text' ? 'text' : 'list',
                        !empty($attributes['showIcons']),
                        !isset($attributes['enableLinks']) || (bool) $attributes['enableLinks'],
                        $style
                    );

                case 'listdom/listing-attributes':
                    $layout = $attributes['attributeLayout'] ?? 'column';
                    if (!in_array($layout, ['column', 'row', 'table'], true)) $layout = 'column';
                    $attribute_values = (new LSD_Controls_Settings(LSD_Controls::registry(), [LSD_Controls_Mapping::class, 'for_control']))
                        ->contents('attributes', 'block', $attributes);
                    return $listing->get_attributes(
                        !empty($attributes['showIcons']),
                        $attribute_values['show_attribute_title'] ?? (!isset($attributes['showTitles']) || (bool) $attributes['showTitles']),
                        !empty($attributes['showSeparators']),
                        $layout,
                        $attribute_values['hide_empty'] ?? true,
                        $attribute_values['fields'] ?? null
                    );

                case 'listdom/listing-price':
                    $price = (string) $listing->get_price(!empty($attributes['minimized']));
                    if ($price === '' || empty($attributes['lsd_uwcs_price_enable_price_link'])) return $price;
                    $url = trim((string) ($attributes['lsd_uwcs_price_price_link_url'] ?? ''));
                    if ($url === '') return $price;
                    $target = !empty($attributes['lsd_uwcs_price_price_link_target']) ? ' target="_blank"' : '';
                    $rel = !empty($attributes['lsd_uwcs_price_price_link_nofollow']) ? ' rel="nofollow"' : '';
                    return '<a href="' . esc_url($url) . '"' . $target . $rel . '>' . $price . '</a>';

                case 'listdom/listing-price-class':
                    return $listing->get_price_class();

                case 'listdom/listing-availability':
                    return (string) $listing->get_availability(!isset($attributes['oneDay']) || (bool) $attributes['oneDay']);

                case 'listdom/listing-remark':
                    $remark = (string) $listing->get_remark();
                    if (!empty($attributes['lsd_uwcs_remark_auto_p']) && strpos($remark, '<p') === false) $remark = wpautop($remark);
                    return $remark;

                case 'listdom/listing-rate':
                    $type = $attributes['rateType'] ?? 'stars';
                    // Keep the stored showCount attribute for existing blocks; the add-on treats it as the link flag.
                    return (string) $listing->get_rate_stars($type === 'summary' ? 'summary' : 'stars', !isset($attributes['showCount']) || (bool) $attributes['showCount']);

                case 'listdom/listing-contact':
                    if (($attributes['lsd_uwcs_contact_style_type'] ?? 'default') === 'custom')
                        return self::contact_fields($listing, $attributes['lsd_uwcs_contact_fields'] ?? []);
                    return (string) $listing->get_contact_info([
                        'show_email' => !isset($attributes['showEmail']) || (bool) $attributes['showEmail'],
                        'show_phone' => !isset($attributes['showPhone']) || (bool) $attributes['showPhone'],
                        'show_website' => !isset($attributes['showWebsite']) || (bool) $attributes['showWebsite'],
                        'show_address' => !isset($attributes['showAddress']) || (bool) $attributes['showAddress'],
                        'show_socials' => !isset($attributes['showSocials']) || (bool) $attributes['showSocials'],
                        'display_icon' => !isset($attributes['showIcons']) || (bool) $attributes['showIcons'],
                        'display_label' => !empty($attributes['showLabels']),
                    ]);

                case 'listdom/listing-contact-item':
                    $settings = new LSD_Controls_Settings(LSD_Controls::registry(), [LSD_Controls_Mapping::class, 'for_control']);
                    $values = $settings->contents('contactitem', 'block', $attributes);
                    $field = [
                        'field_id' => $values['field_id'] ?? 'email',
                        'field_icon' => $values['field_icon'] ?? '',
                        'field_display_name' => !empty($values['display_label']),
                        'custom_display_name' => $values['custom_display_name'] ?? '',
                    ];
                    return self::contact_fields($listing, [$field]);

                case 'listdom/listing-owner':
                    $owner_options = [
                        'display_avatar' => !isset($attributes['showAvatar']) || (bool) $attributes['showAvatar'],
                        'display_name' => !isset($attributes['showName']) || (bool) $attributes['showName'],
                        'display_bio' => !isset($attributes['showBio']) || (bool) $attributes['showBio'],
                        'display_socials' => !isset($attributes['showSocials']) || (bool) $attributes['showSocials'],
                        'display_tel' => !isset($attributes['showPhone']) || (bool) $attributes['showPhone'],
                        'display_mobile' => !isset($attributes['showPhone']) || (bool) $attributes['showPhone'],
                        'display_email' => !isset($attributes['showEmail']) || (bool) $attributes['showEmail'],
                        'display_form' => !isset($attributes['showForm']) || (bool) $attributes['showForm'],
                        'form_id' => '1000000000' . ++self::$instance_count,
                    ];
                    $owner_fields = [
                        'author_link' => 'author_link', 'link_avatar' => 'link_avatar',
                        'show_job_title' => 'display_job_title', 'show_website' => 'display_website',
                        'show_fax' => 'display_fax', 'show_tel' => 'display_tel',
                        'show_mobile' => 'display_mobile', 'name_field' => 'name_field',
                        'phone_field' => 'phone_field', 'pc_enabled' => 'pc_enabled',
                        'pc_label' => 'pc_label', 'form_layout' => 'form_layout',
                        'form_label' => 'form_label',
                    ];
                    foreach ($owner_fields as $control => $option)
                    {
                        if (in_array($control, ['show_tel', 'show_mobile'], true) && isset($attributes['showPhone']) && !$attributes['showPhone']) continue;
                        $key = 'lsd_uwcs_owner_' . $control;
                        if (array_key_exists($key, $attributes)) $owner_options[$option] = $attributes[$key];
                    }
                    return (string) $listing->get_owner('details', $owner_options);

                case 'listdom/listing-map':
                    if (!LSD_Components::map()) return '';
                    if (
                        !$listing->is_shape()
                        && (!is_numeric(get_post_meta($listing->id(), 'lsd_latitude', true)) || !is_numeric(get_post_meta($listing->id(), 'lsd_longitude', true)))
                    )
                    {
                        if (defined('REST_REQUEST') && REST_REQUEST && !empty($_REQUEST['lsd_editor_preview']))
                            return '<div class="lsd-listing-block-placeholder">' . esc_html__('This listing has no map coordinates.', 'listdom') . '</div>';

                        return '';
                    }
                    if (defined('REST_REQUEST') && REST_REQUEST && !empty($_REQUEST['lsd_editor_preview']))
                    {
                        $address = trim(wp_strip_all_tags($listing->get_address(false)));
                        if ($address === '') $address = get_the_title($listing->id());
                        return '<div class="lsd-listing-block-placeholder">' . sprintf(esc_html__('Map location: %s', 'listdom'), esc_html($address)) . '</div>';
                    }

                    $zoom = isset($attributes['zoomLevel']) ? (int) $attributes['zoomLevel'] : 14;
                    if ($zoom < 4 || $zoom > 16) $zoom = 14;
                    $mapcontrols = LSD_Options::defaults('mapcontrols');
                    $map_settings = new LSD_Controls_Settings(LSD_Controls::registry(), [LSD_Controls_Mapping::class, 'for_control']);
                    foreach ($map_settings->contents('map', 'block', $attributes, 'control_') as $id => $value)
                    {
                        if ($value !== '') $mapcontrols[substr($id, strlen('control_'))] = $value;
                    }
                    return (string) $listing->get_map([
                        // Map templates use this ID as an unquoted JavaScript number.
                        'id' => '1000000000' . ++self::$instance_count,
                        'provider' => LSD_Map_Provider::get($attributes['mapProvider'] ?? null),
                        'style' => $attributes['lsd_uwcs_map_style'] ?? null,
                        'gplaces' => $attributes['lsd_uwcs_map_gplaces'] ?? 0,
                        'zoomlevel' => $zoom,
                        'infowindow' => !isset($attributes['showInfowindow']) || (bool) $attributes['showInfowindow'],
                        'map_height' => $attributes['lsd_uwcs_map_map_height'] ?? null,
                        'mapcontrols' => $mapcontrols,
                    ]);

                case 'listdom/listing-direction':
                    if (!LSD_Components::map()) return '';
                    if (!is_numeric(get_post_meta($listing->id(), 'lsd_latitude', true)) || !is_numeric(get_post_meta($listing->id(), 'lsd_longitude', true))) return '';
                    if (!class_exists('LSDPACAM\\Direction') || !method_exists('LSDPACAM\\Direction', 'link'))
                    {
                        if (defined('REST_REQUEST') && REST_REQUEST && !empty($_REQUEST['lsd_editor_preview']))
                            return '<div class="lsd-listing-block-placeholder">' . esc_html__('Activate the Listdom Advanced Map add-on to display directions.', 'listdom') . '</div>';

                        return '';
                    }

                    $label = trim((string) ($attributes['directionLabel'] ?? ''));
                    if ($label === '') $label = esc_html__('Directions', 'listdom');
                    $icon = '<i class="lsd-fe-icon fas fa-directions" aria-hidden="true"></i>';
                    if (array_key_exists('lsd_uwcs_direction_icon', $attributes))
                        $icon = LSD_Controls::replace_icon($icon, $attributes['lsd_uwcs_direction_icon']);
                    return (new LSDPACAM\Direction())->link($listing, esc_html($label),
                        !isset($attributes['showIcon']) || (bool) $attributes['showIcon'], $icon);

                case 'listdom/listing-breadcrumb':
                    $taxonomy = $attributes['breadcrumbTaxonomy'] ?? LSD_Base::TAX_CATEGORY;
                    if (!in_array($taxonomy, [LSD_Base::TAX_CATEGORY, LSD_Base::TAX_LOCATION, LSD_Base::TAX_LABEL, LSD_Base::TAX_TAG, LSD_Base::TAX_FEATURE], true)) $taxonomy = LSD_Base::TAX_CATEGORY;
                    return (string) $listing->get_breadcrumb(!isset($attributes['showHomeIcon']) || (bool) $attributes['showHomeIcon'], $taxonomy);

                case 'listdom/listing-share':
                    return (string) $listing->get_share_buttons(
                        ($attributes['shareLayout'] ?? 'archive') === 'full' ? 'full' : 'archive',
                        ['modal_id' => '1000000000' . ++self::$instance_count]
                    );

                case 'listdom/listing-back-button':
                    $style = $attributes['buttonStyle'] ?? 'text';
                    if (!in_array($style, ['text', 'light', 'solid'], true)) $style = 'text';
                    $button_args = ['button_style' => $style];
                    $settings = new LSD_Controls_Settings(LSD_Controls::registry(), [LSD_Controls_Mapping::class, 'for_control']);
                    $button_args = array_merge($button_args,
                        $settings->contents('backbutton', 'block', $attributes));
                    return (string) (new LSD_Element_Backbutton())->get($listing->id(), $button_args);

                case 'listdom/listing-cta':
                case 'listdom/listing-related':
                    // Reuse the existing template element and its canonical content settings.
                    $widget = $name === 'listdom/listing-cta' ? 'cta' : 'related';
                    $settings = new LSD_Controls_Settings(LSD_Controls::registry(), [LSD_Controls_Mapping::class, 'for_control']);
                    $values = $settings->contents($widget, 'block', $attributes);
                    $element = $widget === 'cta' ? new LSD_Template_Elements_Cta() : new LSD_Template_Elements_Related();
                    return $element->render([
                        'listing_id' => $listing->id(),
                        'settings' => ['content' => $values],
                    ]);

                case 'listdom/listing-abuse':
                    $settings = new LSD_Controls_Settings(LSD_Controls::registry(), [LSD_Controls_Mapping::class, 'for_control']);
                    $values = $settings->contents('abuse', 'block', $attributes);
                    $form = $listing->get_abuse($values);
                    if ($form === '' || ($values['form_layout'] ?? '') !== 'dropdown') return $form;

                    $label = trim((string) ($values['form_label'] ?? ''));
                    if ($label === '') $label = esc_html__('Report this listing', 'listdom');

                    return '<details class="lsd-form-dropdown"><summary class="lsd-general-button">'
                        . esc_html($label) . '</summary><div class="lsd-form-panel">' . $form . '</div></details>';
            }

            return '';
        });

        if (trim($html) === '') return '';

        $class = 'wp-block-listdom-listing-' . $kind;
        $class .= ' lsd-listing-block wui ' . str_replace('listdom/', 'lsd-', $name);
        if ($kind === 'image') $class .= ' lsdadddiv-card-image';
        if (!empty($attributes['lsdCanonicalClass'])) $class .= ' ' . sanitize_html_class($attributes['lsdCanonicalClass']);
        $class .= ' lsd-listing-block lsd-font-m wui ' . str_replace('listdom/', 'lsd-', $name);

        // Match legacy block slugs to canonical control widget IDs.
        $widget = ['faqs' => 'faq', 'price-class' => 'pc', 'back-button' => 'backbutton', 'contact-item' => 'contactitem'][$kind] ?? $kind;
        $visibility = LSD_Controls::visibility_classes($widget, 'block', $attributes);
        if ($visibility !== '') $class .= ' ' . $visibility;

        $typography = $attributes['style']['typography'] ?? [];
        $colors = $attributes['style']['color'] ?? [];

        $support_class = '';
        if (!empty($attributes['fontSize']) || !empty($typography['fontSize'])) $support_class .= ' lsd-block-font-size';
        if (!empty($typography['lineHeight'])) $support_class .= ' lsd-block-line-height';
        if (!empty($attributes['textColor']) || !empty($colors['text'])) $support_class .= ' lsd-block-text-color';
        $class .= $support_class;

        if (defined('REST_REQUEST') && REST_REQUEST && !empty($_REQUEST['lsd_editor_preview']))
        {
            // useBlockProps applies block supports and theme block styles to the outer editor wrapper.
            $preview_class = !empty($attributes['lsdCanonicalClass']) ? $class : 'lsd-listing-block wui ' . str_replace('listdom/', 'lsd-', $name) . $support_class . ($visibility !== '' ? ' ' . $visibility : '');
            $wrapper = 'class="' . esc_attr($preview_class) . '"';
        }
        elseif (function_exists('get_block_wrapper_attributes'))
        {
            $wrapper = get_block_wrapper_attributes(['class' => $class]);
            // Core added anchor IDs to wrapper attributes in WordPress 6.2.
            if (!empty($attributes['anchor']) && version_compare(get_bloginfo('version'), '6.2', '<')) $wrapper .= ' id="' . esc_attr($attributes['anchor']) . '"';
        }
        else
        {
            if (!empty($attributes['align']) && in_array($attributes['align'], ['wide', 'full'], true)) $class .= ' align' . $attributes['align'];
            $class .= !empty($attributes['className']) ? ' ' . $attributes['className'] : '';
            $wrapper = 'class="' . esc_attr($class) . '"';
            if (!empty($attributes['anchor'])) $wrapper .= ' id="' . esc_attr($attributes['anchor']) . '"';
        }

        return LSD_Integrations_Blockeditor_Assets::frontend($styles_before) . '<div ' . $wrapper . '>' . $html . '</div>';
    }

    /**
     * Apply saved image overlay settings.
     *
     * @param LSD_Entity_Listing $listing Listing entity.
     * @param array $attributes
     * @return string
     */
    private static function image_overlays(LSD_Entity_Listing $listing, array $attributes): string
    {
        // Render selected modules in each image overlay position.
        $positions = ['top_left', 'top_right', 'bottom_left', 'bottom_right'];
        $output = '';
        foreach ($positions as $position)
        {
            $modules = $attributes['lsd_uwcs_image_' . $position] ?? [];
            if (!is_array($modules) || !$modules) continue;

            $items = '';
            foreach ($modules as $module)
            {
                $item = '';
                switch ($module)
                {
                    case 'availability': $item = $listing->get_availability(true); break;
                    case 'labels':
                        $labels = $listing->get_labels('tags', true,
                            !isset($attributes['lsd_uwcs_image_labels_default_colors'])
                                || (bool) $attributes['lsd_uwcs_image_labels_default_colors']);
                        $item = '<div class="lsdadddiv-labels-module">' . $labels . '</div>';
                        break;
                    case 'owner': $item = $listing->get_owner('image-name'); break;
                    case 'share': $item = $listing->get_share_buttons(); break;
                    case 'categories':
                        $item = '<div class="lsdadddiv-categories-module">' . $listing->get_categories([
                            'show_color' => !isset($attributes['lsd_uwcs_image_categories_default_colors'])
                                || (bool) $attributes['lsd_uwcs_image_categories_default_colors'],
                            'multiple_categories' => (bool) apply_filters('lsd_listing_display_multiple_categories', false),
                            'display_name' => !isset($attributes['lsd_uwcs_image_categories_display_name'])
                                || (bool) $attributes['lsd_uwcs_image_categories_display_name'],
                            'display_icon' => !empty($attributes['lsd_uwcs_image_categories_display_icon']),
                        ]) . '</div>';
                        break;
                    case 'price': $item = '<div class="lsdadddiv-price-module">' . $listing->get_price(true) . '</div>'; break;
                    case 'locations': $item = $listing->get_locations(); break;
                    case 'tags': $item = '<div class="lsdadddiv-tags-module">' . $listing->get_tags() . '</div>'; break;
                    case 'features': $item = '<div class="lsdadddiv-features-module">' . $listing->get_features('list', true, true, 'inline') . '</div>'; break;
                    default: $item = apply_filters('lsdaddelm_image_module_output', '', $module, $listing,
                        str_replace('_', '-', $position), $modules);
                }
                if (trim((string) $item) !== '')
                    $items .= '<div class="lsdadddiv-card-image-module lsd-block-image-module-' . sanitize_html_class((string) $module) . '">'
                        . $item . '</div>';
            }
            $items = (string) apply_filters('lsdaddelm_image_modules_output', $items, $listing,
                str_replace('_', '-', $position), $modules);
            if ($items !== '') $output .= '<div class="lsdadddiv-card-image-overlay-' . str_replace('_', '-', $position)
                . ' lsd-block-image-overlay-' . str_replace('_', '-', $position) . '">' . $items . '</div>';
        }

        return $output === '' ? '' : '<div class="lsdadddiv-card-image-overlay lsd-block-image-overlay">' . $output . '</div>';
    }

    /**
     * Contact fields.
     *
     * @param LSD_Entity_Listing $listing Listing entity.
     * @param mixed $fields
     * @return string
     */
    private static function contact_fields(LSD_Entity_Listing $listing, $fields): string
    {
        if (!is_array($fields) || !$fields) return '';

        // Render contact rows with the matching link format.
        $items = '';
        foreach ($fields as $field)
        {
            if (!is_array($field)) continue;
            $id = sanitize_key((string) ($field['field_id'] ?? ''));
            if ($id === '') continue;
            $value = get_post_meta($listing->id(), 'lsd_' . $id, true);
            if (is_array($value) || trim((string) $value) === '') continue;

            $name = trim((string) ($field['custom_display_name'] ?? ''));
            if ($name === '') $name = ucfirst(str_replace('_', ' ', $id));
            $icon = $field['field_icon'] ?? '';
            if (is_array($icon)) $icon = $icon['icon'] ?? ($icon['value'] ?? '');
            $item = '<li>';
            if ($icon !== '') $item .= '<i class="' . esc_attr((string) $icon) . '"></i> ';
            if (!empty($field['field_display_name'])) $item .= '<span class="lsd-contact-name">' . esc_html($name) . ': </span>';

            if (LSD_Base::is_url($value))
            {
                $action = $id === 'website' ? 'website_click' : ($id === 'whatsapp' ? 'whatsapp_click' : '');
                $tracking = $action !== '' ? ' data-lsd-stats-action="' . $action . '" data-lsd-stats-listing="' . esc_attr($listing->id()) . '"' : '';
                $content = '<a href="' . esc_url($value) . '" target="_blank" rel="noopener"' . $tracking . '>' . esc_html(LSD_Base::remove_protocols($value)) . '</a>';
            }
            elseif (is_email($value))
                $content = '<a href="mailto:' . esc_attr($value) . '" data-lsd-stats-action="email_click" data-lsd-stats-listing="' . esc_attr($listing->id()) . '">' . esc_html($value) . '</a>';
            elseif ($id === 'phone')
                $content = '<a href="tel:' . esc_attr($value) . '" data-lsd-stats-action="phone_click" data-lsd-stats-listing="' . esc_attr($listing->id()) . '">' . esc_html($value) . '</a>';
            elseif ($id === 'whatsapp')
            {
                $phone = str_replace([' ', '-', '(', ')'], '', (string) $value);
                $content = '<a href="https://wa.me/' . esc_attr($phone) . '" data-lsd-stats-action="whatsapp_click" data-lsd-stats-listing="' . esc_attr($listing->id()) . '">' . esc_html($value) . '</a>';
            }
            else $content = esc_html($value);

            $items .= $item . '<span class="lsd-contact-value">' . $content . '</span></li>';
        }

        return $items === '' ? '' : '<div class="lsd-no-bullets"><div class="lsd-contact-info"><ul>' . $items . '</ul></div></div>';
    }
}
