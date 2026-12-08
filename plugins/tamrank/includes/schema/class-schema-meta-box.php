<?php
/**
 * Schema Meta Box
 *
 * Adds schema controls to post edit screen
 *
 * @package TamRank
 * @subpackage Schema
 */

if (!defined('ABSPATH')) {
    exit;
}

class TAMRANK_Schema_Meta_Box {

    /**
     * Templates manager instance
     *
     * @var TAMRANK_Schema_Templates
     */
    private $templates;

    /**
     * Detector manager instance
     *
     * @var TAMRANK_Schema_Detector_Manager|null
     */
    private $detector_manager = null;

    /**
     * Initialize the meta box
     *
     * @param TAMRANK_Schema_Templates $templates Templates manager
     */
    public function __construct($templates) {
        $this->templates = $templates;

        // Schema meta box is now integrated into the main SEO meta box as a tab
        // We only need to keep the AJAX handler for schema preview
        add_action('wp_ajax_tamrank_preview_schema', array($this, 'ajax_preview_schema'));

        // Initialiseer detector manager als de klasse bestaat
        if ( class_exists( 'TAMRANK_Schema_Detector_Manager' ) ) {
            $this->detector_manager = TAMRANK_Schema_Detector_Manager::krijg_instantie();
        }
    }

    /**
     * AJAX handler to preview schema
     */
    public function ajax_preview_schema() {
        check_ajax_referer('tamrank_schema_preview', 'nonce');

        $post_id = intval($_POST['post_id'] ?? 0);
        $template_id = isset($_POST['template_id']) ? sanitize_text_field(wp_unslash($_POST['template_id'])) : '';
        $bron = isset($_POST['bron']) ? sanitize_text_field(wp_unslash($_POST['bron'])) : 'template';
        $overrides = isset($_POST['overrides']) ? map_deep(wp_unslash($_POST['overrides']), 'sanitize_text_field') : array();

        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
            return;
        }

        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(array('message' => tamrank__('error_invalid_post', 'This post could not be found.'), 'code' => 'not_found'));
            return;
        }

        // Als bron "automatisch" is, toon gedetecteerde schema
        if ($bron === 'automatisch') {
            return $this->preview_automatisch_schema($post_id, $post, $this->ververs_opgeslagen_bron($post));
        }

        // Als bron "handmatig" is, toon handmatig gekozen schema
        if ($bron === 'handmatig') {
            return $this->preview_handmatig_schema($post_id, $post, $this->ververs_opgeslagen_bron($post));
        }

        // Anders: template-gebaseerde preview
        $template = $this->templates->get_template($template_id);
        if (!$template) {
            wp_send_json_error(array('message' => tamrank__('error_template_not_found', 'The template could not be found.'), 'code' => 'not_found'));
            return;
        }

        // Get schema manager and render instance
        $schema_manager = tamrank_get_schema_manager();
        if (!$schema_manager) {
            wp_send_json_error(array('message' => tamrank__('error_schema_manager', 'The schema manager is not available.'), 'code' => 'not_found'));
            return;
        }

        $settings = $schema_manager->get_settings();

        // Check if this is a Custom JSON-LD template
        $schema_types = tamrank_get_schema_types();
        $schema_config = isset($schema_types[$template['schema_type']]) ? $schema_types[$template['schema_type']] : null;
        $is_custom_schema = isset($schema_config['is_custom']) && $schema_config['is_custom'];

        if ($is_custom_schema) {
            // For Custom JSON-LD templates, check if custom JSON-LD is enabled and has code
            $custom_enabled = isset($template['custom_jsonld_enabled']) ? $template['custom_jsonld_enabled'] : false;
            $custom_jsonld = isset($template['custom_jsonld_code']) ? $template['custom_jsonld_code'] : '';

            if (!$custom_enabled) {
                wp_send_json_error(array('message' => tamrank__('error_jsonld_disabled', 'Custom JSON-LD is not enabled. Enable it in the Template Editor.'), 'code' => 'not_found'));
                return;
            }

            if (empty($custom_jsonld)) {
                wp_send_json_error(array('message' => tamrank__('error_jsonld_empty', 'No Custom JSON-LD code defined. Add JSON-LD code in the Template Editor.'), 'code' => 'not_found'));
                return;
            }

            // Try to decode the JSON-LD
            $schema = json_decode($custom_jsonld, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                wp_send_json_error(array('message' => sprintf(tamrank__('error_jsonld_invalid', 'Invalid JSON-LD: %s'), json_last_error_msg()), 'code' => 'missing_parameter'));
                return;
            }

            wp_send_json_success($schema);
            return;
        }

        // Build schema with overrides for standard templates
        $schema = array(
            '@type' => $template['schema_type']
        );

        // Sanitize overrides
        $sanitized_overrides = array();
        foreach ($overrides as $key => $value) {
            $sanitized_overrides[sanitize_text_field($key)] = sanitize_text_field($value);
        }

        // Build each property based on field mappings
        $field_mappings = isset($template['field_mappings']) ? $template['field_mappings'] : array();
        foreach ($field_mappings as $property => $mapping) {
            // Check if there's an override
            if (isset($sanitized_overrides[$property]) && !empty($sanitized_overrides[$property])) {
                $value = $sanitized_overrides[$property];
            } else {
                $value = $this->get_preview_field_value($post, $mapping, $settings, $property);
            }

            if (!empty($value)) {
                $schema[$property] = $value;
            }
        }

        // Add @id for linking
        $schema['@id'] = get_permalink($post_id) . '#primary';

        // Link to organization if publisher field exists
        if (isset($schema['publisher'])) {
            $schema['publisher'] = array('@id' => home_url('/#organization'));
        }

        wp_send_json_success($schema);
    }

    /**
     * Read the page once more before the preview, when the preview would read
     * the page source stored at the last save.
     *
     * A thin or page builder page builds its FAQ/HowTo/Video/Image schema from
     * that stored copy. It goes stale without a save (a restriction, a global
     * builder element, a fetch that failed and kept the last good copy), and
     * the editor then sees text the visitor no longer gets. The editor asked
     * for this preview, so the wait of one self-fetch lands on them, never on
     * a visitor. The renderer's own fetch is used: the same backoff after a
     * failure, the same content area and it stores the fresh copy. When no
     * fresh copy comes back, the stored one stays and the preview says so.
     *
     * @param WP_Post $post Post object.
     * @return string Notice for the editor, or '' when the preview is current.
     */
    private function ververs_opgeslagen_bron($post) {
        $schema_manager = tamrank_get_schema_manager();
        $renderer = $schema_manager ? $schema_manager->get_renderer() : null;
        if (!$renderer || !method_exists($renderer, 'get_leesbron')) {
            return '';
        }

        // A copy that went stale (1.3.13: older than a week, a theme switch or a
        // copy without a fetch time) reads as the fallback; fetch that one too.
        $leesbron = $renderer->get_leesbron($post);
        $label = isset($leesbron['label']) ? $leesbron['label'] : '';
        if ($label !== 'stored-meta' && $label !== 'the_content-fallback') {
            return '';
        }

        // From here on the preview reads the fresh copy, or the stored one as before.
        if ($renderer->ververs_opgeslagen_bron($post)) {
            return '';
        }

        // An expired copy is not read at all: the preview falls back to the
        // post content, without what the theme or page builder adds.
        if ($label === 'the_content-fallback') {
            return tamrank__('schema_preview_fallback_source', 'The page could not be read just now. This preview uses the post content only, without what the theme or page builder adds.');
        }

        return tamrank__('schema_preview_stored_source', 'This preview uses the page as it was at the last save. The page could not be read again just now.');
    }

    /**
     * Send a preview, with a notice next to the schema when there is one.
     *
     * The notice sits beside 'data', so a caller that only shows 'data' is
     * unchanged.
     *
     * @param array  $schema  Schema.
     * @param string $melding Notice for the editor, or ''.
     */
    private function stuur_preview($schema, $melding) {
        if ($melding === '') {
            wp_send_json_success($schema);
            return;
        }
        wp_send_json(array('success' => true, 'data' => $schema, 'melding' => $melding));
    }

    /**
     * Preview automatisch gedetecteerd schema
     *
     * @param int $post_id Post ID
     * @param WP_Post $post Post object
     * @param string $melding Notice from ververs_opgeslagen_bron(), or ''.
     */
    private function preview_automatisch_schema($post_id, $post, $melding = '') {
        // Buffer output om PHP warnings/notices te vangen die de JSON zouden breken
        ob_start();

        // Gebruik de Schema Render class voor consistente output
        $schema_manager = tamrank_get_schema_manager();
        if (!$schema_manager) {
            ob_end_clean();
            wp_send_json_error(array('message' => tamrank__('error_schema_manager', 'The schema manager is not available.'), 'code' => 'not_found'));
            return;
        }

        $renderer = $schema_manager->get_renderer();
        if (!$renderer) {
            ob_end_clean();
            wp_send_json_error(array('message' => tamrank__('error_schema_renderer', 'The schema renderer is not available.'), 'code' => 'not_found'));
            return;
        }

        // Gebruik dezelfde logica als de echte schema output (met gecachete content voor snellere preview)
        try {
            $schema = $renderer->get_schema_preview($post, 'automatisch', true);
        } catch (Exception $e) {
            ob_end_clean();
            wp_send_json_error(array('message' => sprintf(tamrank__('error_schema_generate', 'Error generating schema: %s'), $e->getMessage()), 'code' => 'request_failed'));
            return;
        }

        // Discard any stray buffered output before returning JSON.
        ob_get_clean();

        if (!$schema) {
            wp_send_json_error(array('message' => tamrank__('error_no_schema', 'No schema detected. Click "Detect Schema" to start.'), 'code' => 'not_found'));
            return;
        }

        $this->stuur_preview($schema, $melding);
    }

    /**
     * Preview handmatig gekozen schema
     *
     * @param int $post_id Post ID
     * @param WP_Post $post Post object
     * @param string $melding Notice from ververs_opgeslagen_bron(), or ''.
     */
    private function preview_handmatig_schema($post_id, $post, $melding = '') {
        // Buffer output om PHP warnings/notices te vangen die de JSON zouden breken
        ob_start();

        // Gebruik de Schema Render class voor consistente output
        $schema_manager = tamrank_get_schema_manager();
        if (!$schema_manager) {
            ob_end_clean();
            wp_send_json_error(array('message' => tamrank__('error_schema_manager', 'The schema manager is not available.'), 'code' => 'not_found'));
            return;
        }

        $renderer = $schema_manager->get_renderer();
        if (!$renderer) {
            ob_end_clean();
            wp_send_json_error(array('message' => tamrank__('error_schema_renderer', 'The schema renderer is not available.'), 'code' => 'not_found'));
            return;
        }

        // Gebruik dezelfde logica als de echte schema output
        try {
            $schema = $renderer->get_schema_preview($post, 'handmatig', true);
        } catch (Exception $e) {
            ob_end_clean();
            wp_send_json_error(array('message' => sprintf(tamrank__('error_schema_generate', 'Error generating schema: %s'), $e->getMessage()), 'code' => 'request_failed'));
            return;
        }

        // Discard any stray buffered output before returning JSON.
        ob_get_clean();

        if (!$schema) {
            wp_send_json_error(array('message' => tamrank__('error_no_manual_schema', 'No manual schema selected.'), 'code' => 'not_found'));
            return;
        }

        $this->stuur_preview($schema, $melding);
    }

    /**
     * Get field value for preview
     *
     * @param WP_Post $post Post object
     * @param array $mapping Field mapping configuration
     * @param TAMRANK_Schema_Settings $settings Settings instance
     * @param string $property Schema property the mapping fills
     * @return mixed Field value
     */
    private function get_preview_field_value($post, $mapping, $settings, $property = '') {
        $source = $mapping['source'] ?? '';

        switch ($source) {
            case 'post_title':
                return get_the_title($post);

            case 'meta_description':
                return get_post_meta($post->ID, '_tam_rank_meta_description', true);

            case 'excerpt':
                return get_the_excerpt($post);

            case 'content_excerpt':
                $content = wp_strip_all_tags($post->post_content);
                return wp_trim_words($content, 30, '...');

            case 'featured_image':
                $thumbnail_id = get_post_thumbnail_id($post->ID);
                if ($thumbnail_id) {
                    $image_url = wp_get_attachment_image_url($thumbnail_id, 'full');
                    return array(
                        '@type' => 'ImageObject',
                        'url' => $image_url
                    );
                }
                return null;

            case 'author_name':
                return array(
                    '@type' => 'Person',
                    'name' => get_the_author_meta('display_name', $post->post_author),
                    'url' => get_author_posts_url($post->post_author)
                );

            case 'post_date':
                return get_the_date('c', $post);

            case 'post_modified':
                return get_the_modified_date('c', $post);

            case 'global_organization':
                // Per property, as the front end renders it (1.3.12).
                return TAMRANK_Schema_Render::organisatie_waarde($settings->get_organization_schema(), $property);

            case 'manual':
                return $mapping['value'] ?? '';

            default:
                return null;
        }
    }

}
