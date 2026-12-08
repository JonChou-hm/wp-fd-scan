<?php
/**
 * EventQora REST API serialization helpers.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class EVQRA_REST_Serializer {
    public static function event(WP_Post $post) {
        $event_id = absint($post->ID);
        $timezone = EVQRA_Core::event_timezone($event_id);
        $start = EVQRA_Core::event_datetime($event_id, 'start', $timezone);
        $end = EVQRA_Core::event_datetime($event_id, 'end', $timezone);
        $category_terms = get_the_terms($event_id, 'evqra_event_category');

        return [
            'id' => $event_id,
            'title' => get_the_title($event_id),
            'slug' => $post->post_name,
            'url' => get_permalink($event_id),
            'status' => get_post_status($event_id),
            'excerpt' => get_the_excerpt($event_id),
            'content' => apply_filters('the_content', $post->post_content),
            'featured_image' => get_the_post_thumbnail_url($event_id, 'full') ?: '',
            'start' => $start ? $start->format(DateTimeInterface::ATOM) : null,
            'end' => $end ? $end->format(DateTimeInterface::ATOM) : null,
            'timezone' => $timezone->getName(),
            'all_day' => get_post_meta($event_id, '_evqra_event_all_day', true) === '1',
            'recurrence' => [
                'rrule' => (string) get_post_meta($event_id, '_evqra_event_rrule', true),
            ],
            'venue_id' => absint(get_post_meta($event_id, '_evqra_event_venue_id', true)),
            'organizer_id' => absint(get_post_meta($event_id, '_evqra_event_organizer_id', true)),
            'categories' => is_array($category_terms) ? array_map([self::class, 'term'], $category_terms) : [],
        ];
    }

    public static function venue(WP_Post $post) {
        $id = absint($post->ID);
        return [
            'id' => $id,
            'title' => get_the_title($id),
            'slug' => $post->post_name,
            'url' => get_permalink($id),
            'description' => apply_filters('the_content', $post->post_content),
            'featured_image' => get_the_post_thumbnail_url($id, 'full') ?: '',
            'address' => (string) get_post_meta($id, '_evqra_venue_address', true),
            'city' => (string) get_post_meta($id, '_evqra_venue_city', true),
            'state' => (string) get_post_meta($id, '_evqra_venue_state', true),
            'country' => (string) get_post_meta($id, '_evqra_venue_country', true),
            'postal_code' => (string) get_post_meta($id, '_evqra_venue_postal_code', true),
            'phone' => (string) get_post_meta($id, '_evqra_venue_phone', true),
            'website' => esc_url_raw(get_post_meta($id, '_evqra_venue_website', true)),
            'latitude' => get_post_meta($id, '_evqra_venue_lat', true) === '' ? null : (float) get_post_meta($id, '_evqra_venue_lat', true),
            'longitude' => get_post_meta($id, '_evqra_venue_lng', true) === '' ? null : (float) get_post_meta($id, '_evqra_venue_lng', true),
        ];
    }

    public static function organizer(WP_Post $post) {
        $id = absint($post->ID);
        return [
            'id' => $id,
            'title' => get_the_title($id),
            'slug' => $post->post_name,
            'url' => get_permalink($id),
            'description' => apply_filters('the_content', $post->post_content),
            'featured_image' => get_the_post_thumbnail_url($id, 'full') ?: '',
            'phone' => (string) get_post_meta($id, '_evqra_organizer_phone', true),
            'website' => esc_url_raw(get_post_meta($id, '_evqra_organizer_website', true)),
            'social' => [
                'facebook' => esc_url_raw(get_post_meta($id, '_evqra_organizer_facebook', true)),
                'instagram' => esc_url_raw(get_post_meta($id, '_evqra_organizer_instagram', true)),
                'linkedin' => esc_url_raw(get_post_meta($id, '_evqra_organizer_linkedin', true)),
                'twitter' => esc_url_raw(get_post_meta($id, '_evqra_organizer_twitter', true)),
            ],
        ];
    }

    public static function term(WP_Term $term) {
        $term_url = get_term_link($term);
        $image_id = absint(get_term_meta($term->term_id, 'evqra_category_image', true));

        return [
            'id' => absint($term->term_id),
            'name' => $term->name,
            'slug' => $term->slug,
            'description' => $term->description,
            'parent' => absint($term->parent),
            'count' => absint($term->count),
            'url' => is_wp_error($term_url) ? '' : $term_url,
            'image' => $image_id ? (wp_get_attachment_image_url($image_id, 'full') ?: '') : '',
            'age_group' => (string) get_term_meta($term->term_id, 'evqra_category_age_group', true),
        ];
    }

    public static function occurrence($occurrence) {
        $event_id = absint($occurrence->event_id);
        $category_terms = get_the_terms($event_id, 'evqra_event_category');
        $category_slugs = [];
        if (is_array($category_terms)) {
            foreach ($category_terms as $term) {
                $category_slugs[] = (string) $term->slug;
            }
        }

        return [
            'event_id' => $event_id,
            'occurrence_key' => (string) $occurrence->occurrence_key,
            'status' => (string) $occurrence->status,
            'title' => get_the_title($event_id),
            'url' => get_permalink($event_id),
            'start' => $occurrence->start_local instanceof DateTimeInterface ? $occurrence->start_local->format(DateTimeInterface::ATOM) : null,
            'end' => $occurrence->end_local instanceof DateTimeInterface ? $occurrence->end_local->format(DateTimeInterface::ATOM) : null,
            'timezone' => EVQRA_Core::event_timezone($event_id)->getName(),
            'all_day' => get_post_meta($event_id, '_evqra_event_all_day', true) === '1',
            'category_slugs' => array_values(array_unique($category_slugs)),
            'venue_id' => !empty($occurrence->effective_venue_id) ? absint($occurrence->effective_venue_id) : absint(get_post_meta($event_id, '_evqra_event_venue_id', true)),
            'organizer_id' => !empty($occurrence->effective_organizer_id) ? absint($occurrence->effective_organizer_id) : absint(get_post_meta($event_id, '_evqra_event_organizer_id', true)),
            'capacity' => isset($occurrence->effective_capacity) && $occurrence->effective_capacity !== null ? absint($occurrence->effective_capacity) : null,
        ];
    }
}
