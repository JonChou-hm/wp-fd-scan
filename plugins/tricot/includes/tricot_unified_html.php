<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('tricot_wrap_unified_html')) {
    /**
     * Wraps HTML content so Tricot translates the block as one unified string.
     *
     * @param string $content HTML content.
     * @param array  $args    Wrapper configuration.
     * @return string
     */
    function tricot_wrap_unified_html($content, $args = array())
    {
        if (!is_string($content) || trim($content) === '') {
            return $content;
        }

        $defaults = array(
                'tag' => 'span',
                'class' => '',
                'attributes' => array()
        );
        $args = wp_parse_args($args, $defaults);

        $tag = in_array($args['tag'], array('div', 'span'), true) ? $args['tag'] : 'span';
        $classes = trim('tricot-translate-html tricot-unified-string ' . $args['class']);
        $attributes = array_merge(
                array(
                        'class' => $classes,
                        'data-tricot-unified' => '1'
                ),
                is_array($args['attributes']) ? $args['attributes'] : array()
        );

        $html_attributes = '';
        foreach ($attributes as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $html_attributes .= sprintf(' %s="%s"', esc_attr($name), esc_attr($value));
        }

        return sprintf('<%1$s%2$s>%3$s</%1$s>', $tag, $html_attributes, $content);
    }
}

if (!function_exists('tricot_wrap_atomic_html')) {
    /**
     * Backward-compatible alias for the former helper name.
     *
     * @param string $content HTML content.
     * @param array  $args    Wrapper configuration.
     * @return string
     */
    function tricot_wrap_atomic_html($content, $args = array())
    {
        return tricot_wrap_unified_html($content, $args);
    }
}
