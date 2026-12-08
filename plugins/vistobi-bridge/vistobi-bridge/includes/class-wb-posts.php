<?php
if (!defined('ABSPATH')) exit;

class Vistobi_Bridge_Posts {
    // Content types the bridge serves. Products only when WooCommerce is active.
    public static function allowed_types() {
        $types = ['post', 'page'];
        if (post_type_exists('product')) $types[] = 'product';
        return $types;
    }

    // Page builder that owns this item's layout ('elementor'), or null for normal editor content.
    public static function builder($post_id) {
        return get_post_meta($post_id, '_elementor_edit_mode', true) === 'builder' ? 'elementor' : null;
    }

    private static function terms($post) {
        if ($post->post_type === 'product') {
            $cats = get_the_terms($post->ID, 'product_cat');
            $tags = get_the_terms($post->ID, 'product_tag');
            return [is_array($cats) ? $cats : [], is_array($tags) ? $tags : []];
        }
        if ($post->post_type === 'page') return [[], []];
        return [wp_get_post_categories($post->ID, ['fields' => 'all']), wp_get_post_tags($post->ID, ['fields' => 'all'])];
    }

    public static function serialize_post($post) {
        list($categories, $tags) = self::terms($post);
        $featured = null;
        $thumb_id = get_post_thumbnail_id($post->ID);

        if ($thumb_id) {
            $featured = [
                'id' => $thumb_id,
                'url' => wp_get_attachment_image_url($thumb_id, 'full'),
                'alt' => get_post_meta($thumb_id, '_wp_attachment_image_alt', true),
            ];
        }

        $builder = self::builder($post->ID);
        $source = $post->post_content;
        if ($builder === 'elementor') {
            $elementor = Vistobi_Bridge_Analysis::elementor_html(get_post_meta($post->ID, '_elementor_data', true));
            if ($elementor !== '') $source = $elementor;
        }
        $analysis = Vistobi_Bridge_Analysis::analyze($source);

        return [
            'id' => $post->ID,
            'type' => $post->post_type,
            'title' => get_the_title($post),
            'slug' => $post->post_name,
            'content' => $post->post_content,
            'excerpt' => $post->post_excerpt,
            'status' => $post->post_status,
            'date' => get_post_time('c', true, $post),
            'modified' => get_post_modified_time('c', true, $post),
            'author_id' => (int) $post->post_author,
            'url' => get_permalink($post),
            'categories' => array_map(function($cat) {
                return ['id' => $cat->term_id, 'name' => $cat->name, 'slug' => $cat->slug];
            }, $categories),
            'tags' => array_map(function($tag) {
                return ['id' => $tag->term_id, 'name' => $tag->name, 'slug' => $tag->slug];
            }, $tags),
            'featured_image' => $featured,
            'builder' => $builder,
            'author_name' => get_the_author_meta('display_name', $post->post_author),
            'word_count' => $analysis['word_count'],
            'analysis' => $analysis,
            'seo' => Vistobi_Bridge_SEO::get($post->ID),
        ];
    }

    // Every change is checked against the capabilities of the user chosen for Vistobi:
    // editing this item, publishing or scheduling it, and using the chosen featured image.
    public static function check_capabilities($data, $post = null) {
        $type = $post ? $post->post_type : 'post';
        $type_object = get_post_type_object($type);
        if (!$type_object) return Vistobi_Bridge_Auth::forbidden();

        if ($post) {
            if (!Vistobi_Bridge_Auth::owner_can('edit_post', $post->ID)) return Vistobi_Bridge_Auth::forbidden();
        } elseif (!Vistobi_Bridge_Auth::owner_can($type_object->cap->create_posts)) {
            return Vistobi_Bridge_Auth::forbidden();
        }

        $status = isset($data['status']) ? (string) $data['status'] : '';
        $current = $post ? $post->post_status : 'draft';
        if (in_array($status, ['publish', 'future', 'private'], true) && $status !== $current
            && !Vistobi_Bridge_Auth::owner_can($type_object->cap->publish_posts)) {
            return Vistobi_Bridge_Auth::forbidden('The WordPress user chosen for Vistobi is not allowed to publish. The change can be saved as a draft.');
        }

        if (!empty($data['featured_image_id'])) {
            $image_id = absint($data['featured_image_id']);
            if (get_post_type($image_id) !== 'attachment' || !Vistobi_Bridge_Auth::owner_can('edit_post', $image_id)) {
                return Vistobi_Bridge_Auth::forbidden('The featured image is not available to the WordPress user chosen for Vistobi.');
            }
        }
        return true;
    }

    public static function create_or_update($data, $post_id = 0) {
        $allowed_statuses = ['draft', 'publish', 'pending', 'private', 'future'];
        $postarr = [];

        // Elementor shows its own saved layout, so a new body here would never appear on the page
        // and Elementor would overwrite it later. Only the SEO fields and the title can change.
        if ($post_id && isset($data['content']) && self::builder($post_id) === 'elementor') {
            return new WP_Error('wb_builder_page', 'This page is built with Elementor. Edit its text in Elementor; SEO fields can still be saved.', ['status' => 409]);
        }

        if ($post_id) {
            // Only fields that were sent change; the post keeps its type (a page stays a page).
            if (isset($data['title'])) $postarr['post_title'] = sanitize_text_field($data['title']);
            if (isset($data['content'])) $postarr['post_content'] = wp_kses_post($data['content']);
            if (isset($data['excerpt'])) $postarr['post_excerpt'] = wp_kses_post($data['excerpt']);
            if (isset($data['status']) && in_array($data['status'], $allowed_statuses, true)) $postarr['post_status'] = $data['status'];
        } else {
            $postarr = [
                'post_type' => 'post',
                'post_author' => Vistobi_Bridge_Auth::owner_id(),
                'post_title' => isset($data['title']) ? sanitize_text_field($data['title']) : '',
                'post_content' => isset($data['content']) ? wp_kses_post($data['content']) : '',
                'post_excerpt' => isset($data['excerpt']) ? wp_kses_post($data['excerpt']) : '',
                'post_status' => (isset($data['status']) && in_array($data['status'], $allowed_statuses, true)) ? $data['status'] : 'draft',
            ];
        }

        if (!empty($data['slug'])) $postarr['post_name'] = sanitize_title($data['slug']);

        if ($post_id && !$postarr) {
            $result = absint($post_id);
        } else {
            $result = $post_id
                ? wp_update_post(wp_slash($postarr + ['ID' => absint($post_id)]), true)
                : wp_insert_post(wp_slash($postarr), true);
        }

        if (is_wp_error($result)) return $result;
        $post_id = (int) $result;

        if (isset($data['category_ids']) && is_array($data['category_ids'])) {
            wp_set_post_categories($post_id, array_map('absint', $data['category_ids']), false);
        }
        if (isset($data['tag_ids']) && is_array($data['tag_ids'])) {
            wp_set_post_tags($post_id, array_map('absint', $data['tag_ids']), false);
        }
        if (isset($data['featured_image_id'])) {
            $image_id = absint($data['featured_image_id']);
            if ($image_id) set_post_thumbnail($post_id, $image_id);
            else delete_post_thumbnail($post_id);
        }

        // SEO fields arrive either as a "seo" object or as flat seo_title / seo_description.
        $seo = isset($data['seo']) && is_array($data['seo']) ? $data['seo'] : [];
        if (array_key_exists('seo_title', $data) && !array_key_exists('title', $seo)) $seo['title'] = $data['seo_title'];
        if (array_key_exists('seo_description', $data) && !array_key_exists('meta_description', $seo)) $seo['meta_description'] = $data['seo_description'];
        if ($seo) Vistobi_Bridge_SEO::update($post_id, $seo);

        return get_post($post_id);
    }
}
