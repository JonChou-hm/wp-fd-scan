<?php
namespace DF_JOB_MANAGER;

use WP_Query;

/**
 * Class to register WordPress shortcodes.
 */
class Shortcodes
{
    protected $container;

    public function __construct($container)
    {
        $this->container = $container;
    }

    public function appointment_gf($atts)
    {
        global $post;

        $form_options = get_option('df_job_manager_form_options', []);
        $form_options = wp_parse_args($form_options, ['gf_id' => '', 'gf_field_id' => '']);

        $gf_id = $this->container['custom_posts']->has_custom_gravityform($post->ID);
        if ($gf_id !== false) {
            $gf_field_id = get_post_meta($post->ID, '_gf_form_job_id', true);
        } else {
            $gf_id       = $form_options['gf_id'];
            $gf_field_id = $form_options['gf_field_id'];
        }

        // set gravity form ID.
        $atts['id'] = $gf_id;

        if (!isset($atts['field_values'])) {
            $atts['field_values'] = '';
        }

        if (!empty($atts['field_values'])) {
            $atts['field_values'] .= '&';
        }

        $field_values = [
            'job_id' => $post->ID,
        ];

        $field_values = apply_filters('df-job-gf-field-values', $field_values, $post->ID);

        foreach ($field_values as $key => $value) {
            $atts['field_values'] = $atts['field_values'] . $key . '=' . $value . '&';
        }

        // marshall the attribtues.
        $attributes = '';
        foreach ($atts as $key => $value) {
            $attributes .= sprintf('%s="%s" ', $key, $value);
        }

        // generate shortcode.
        $shortcode = sprintf('[gravityform %s][/gravityform]', $attributes);

        return do_shortcode($shortcode);
    }

    public function df_job($attrs)
    {
        if (is_array($attrs) && isset($attrs['id'])) {
            $post = get_post($attrs['id']);
        } else {
            global $post;
        }

        wp_enqueue_style('df-job-style', $this->container['plugin_url'] . '/resources/styles/style.css');

        // variables
        $meta = get_post_meta($post->ID);

        ob_start();
        include $this->container['plugin_dir'] . '/resources/views/shortcodes/df-job.php';
        return ob_get_clean();
    }

    public function df_jobs($attrs)
    {
        if (is_null($attrs)) {
            $attrs = [];
        }

        $defaults = [
            'button_classes'                       => '',
            'posts_per_page'                       => 10,
            'pagination_page_number_color'         => '',
            'pagination_current_page_number_color' => '',
            's'                                    => '',
            'button_text'                          => 'Apply Now',
        ];

        $attrs = wp_parse_args($attrs, $defaults);

        if (isset($_GET['s']) && $_GET['s']) {
            $attrs['s'] = $_GET['s'];
        }

        $args = [
            'post_type'      => 'df-job',
            'post_status'    => 'publish',
            'posts_per_page' => $attrs['posts_per_page'],
            'post_parent'    => 0,
            'paged'          => get_query_var('paged'),
        ];

        if (isset($attrs['s']) && $attrs['s']) {
            $args['s'] = $attrs['s'];
        }

        // dd($args);

        $query = new WP_Query($args);

        wp_enqueue_style('df-job-style', $this->container['plugin_url'] . '/resources/styles/style.css');

        $styles = '';

        if ($attrs['pagination_page_number_color']) {
            $styles .= sprintf('.df-jobs .pagination .page-numbers {color:%s !important;}', $attrs['pagination_page_number_color']);
        }

        if ($attrs['pagination_current_page_number_color']) {
            $styles .= sprintf('.df-jobs .pagination .page-numbers.current {color:%s !important;}', $attrs['pagination_current_page_number_color']);
        }

        if ($styles) {
            wp_add_inline_style('df-job-style', $styles);
        }

        ob_start();
        include $this->container['plugin_dir'] . '/resources/views/shortcodes/df-jobs.php';
        return ob_get_clean();
    }
}
