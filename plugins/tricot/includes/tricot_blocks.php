<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Blocks')) {
    /**
     * Class of the Tricot plugin.
     *
     * Registers the block-editor (Gutenberg) blocks shipped with Tricot. For
     * now: the language selector block, insertable inside the core Navigation
     * block so block themes can add the switcher to their menus — classic
     * menus keep the existing nav-menu integration (Tricot_Switcher).
     *
     * @since 3.14.0
     */
    class Tricot_Blocks
    {
        /** @var Tricot father class */
        private $tricot;

        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            add_action('init', array($this, 'register_blocks'));
            add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_data'));
        }

        /**
         * Register the tricot/language-switcher dynamic block from its
         * block.json. Declaring core/navigation as parent (WordPress 6.3+)
         * makes it available in the Navigation block inserter.
         *
         * @since 3.14.0
         */
        function register_blocks()
        {
            if (!function_exists('register_block_type')) {
                return;
            }

            register_block_type(
                TRICOT_PATH . 'blocks/language-switcher',
                array(
                    'render_callback' => array($this, 'render_language_switcher'),
                )
            );
        }

        /**
         * Feed the editor preview: the public active languages and the
         * default language, read by blocks/language-switcher/editor.js.
         *
         * @since 3.14.0
         */
        function enqueue_editor_data()
        {
            $handle = 'tricot-language-switcher-editor-script';
            if (!wp_script_is($handle, 'registered')) {
                return;
            }

            $languages = array();
            foreach ($this->tricot->langues_actives() as $lang => $langue) {
                if (empty($langue['public'])) {
                    continue;
                }
                $languages[] = array(
                    'code' => (string)$lang,
                    'name' => isset($langue['name']) && $langue['name'] ? (string)$langue['name'] : (string)$lang,
                );
            }

            wp_localize_script($handle, 'tricotLanguageSwitcherBlock', array(
                'languages' => $languages,
                'defaultLanguage' => (string)$this->tricot->default_language,
            ));

            wp_set_script_translations($handle, 'tricot', TRICOT_PATH . 'languages');
        }

        /**
         * Server-side render of the language selector block. Reuses the
         * switcher markup so the block inherits the front-end styles and
         * global settings, with the block attributes as overrides.
         *
         * @since 3.14.0
         * @param array $attributes Block attributes (displayStyle, hideCurrent, className).
         * @return string Switcher markup, empty when no language applies.
         */
        function render_language_switcher($attributes)
        {
            $attributes = is_array($attributes) ? $attributes : array();

            $args = array(
                'display_style' => (isset($attributes['displayStyle']) && $attributes['displayStyle'] === 'name') ? 'name' : 'code',
                'hide_current' => !empty($attributes['hideCurrent']),
            );

            // "Additional CSS class(es)" support: a dynamic block without save
            // output has to print the className attribute itself.
            if (!empty($attributes['className'])) {
                $args['extra_class'] = $attributes['className'];
            }

            return $this->tricot->switcher->generate_language_switcher($args);
        }
    }
}
