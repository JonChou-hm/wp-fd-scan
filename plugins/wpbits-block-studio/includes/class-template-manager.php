<?php

/**
 * Template Manager Class
 *
 * Manages template text files and starter templates for block generation.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

// Exit if accessed directly.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Template Manager class.
 */
class Template_Manager {
    use Traits\Singleton;
    /**
     * Templates directory path.
     *
     * @var string
     */
    private $templates_dir;

    /**
     * Initialize the class.
     */
    protected function init() {
        $this->templates_dir = plugin_dir_path( __DIR__ ) . 'templates/block-stubs/';
    }

    /**
     * Get a template by name.
     *
     * @param string $name Template name (without .txt extension).
     * @return string Template content.
     */
    public function get_template( $name ) {
        $fs = Filesystem_Helper::instance();
        $file_path = $this->get_template_path( $name );
        if ( !$fs->exists( $file_path ) ) {
            return $this->get_default_template( $name );
        }
        // Clear all PHP caches for this file to ensure we get the latest version.
        $real_path = realpath( $file_path );
        if ( function_exists( 'opcache_invalidate' ) ) {
            opcache_invalidate( $real_path, true );
        }
        // Clear stat cache.
        clearstatcache( true, $real_path );
        // Use WP_Filesystem to read file and bypass caching.
        $lines = $fs->read_file_lines( $real_path );
        return implode( "\n", $lines );
    }

    /**
     * Get all available templates.
     *
     * @return array Array of template information.
     */
    public function get_all_templates() {
        $templates = array(
            'block.json'  => array(
                'name'        => 'block.json',
                'description' => __( 'Block configuration file', 'wpbits-block-studio' ),
                'required'    => true,
            ),
            'index.js'    => array(
                'name'        => 'index.js',
                'description' => __( 'Block registration entry point', 'wpbits-block-studio' ),
                'required'    => true,
            ),
            'edit.js'     => array(
                'name'        => 'edit.js',
                'description' => __( 'Block editor component', 'wpbits-block-studio' ),
                'required'    => true,
            ),
            'save.js'     => array(
                'name'        => 'save.js',
                'description' => __( 'Block save component (static blocks only)', 'wpbits-block-studio' ),
                'required'    => false,
            ),
            'style.scss'  => array(
                'name'        => 'style.scss',
                'description' => __( 'Frontend styles', 'wpbits-block-studio' ),
                'required'    => true,
            ),
            'editor.scss' => array(
                'name'        => 'editor.scss',
                'description' => __( 'Editor-only styles', 'wpbits-block-studio' ),
                'required'    => true,
            ),
            'README.md'   => array(
                'name'        => 'README.md',
                'description' => __( 'Block documentation', 'wpbits-block-studio' ),
                'required'    => false,
            ),
        );
        return $templates;
    }

    /**
     * Register a custom template.
     *
     * @param string $name Template name.
     * @param string $content Template content.
     * @return bool Success status.
     */
    public function register_custom_template( $name, $content ) {
        // Ensure templates directory exists.
        $fs = Filesystem_Helper::instance();
        if ( !$fs->exists( $this->templates_dir ) ) {
            $fs->mkdir( $this->templates_dir );
        }
        $file_path = $this->get_template_path( $name );
        return $fs->write_file( $file_path, $content );
    }

    /**
     * Get starter block templates.
     *
     * @return array Array of starter templates.
     */
    public function get_starter_blocks() {
        return array(
            'hero'        => $this->get_hero_template(),
            'cta'         => $this->get_cta_template(),
            'faq'         => $this->get_faq_template(),
            'testimonial' => $this->get_testimonial_template(),
        );
    }

    /**
     * Get template file path.
     *
     * @param string $name Template name.
     * @return string Template file path.
     */
    private function get_template_path( $name ) {
        // If the name already ends with .txt, use it directly.
        if ( substr( $name, -4 ) === '.txt' ) {
            $path = $this->templates_dir . $name;
        } else {
            // Try original name + .txt first (e.g., index.js.txt).
            $direct_path = $this->templates_dir . $name . '.txt';
            if ( file_exists( $direct_path ) ) {
                $path = $direct_path;
            } else {
                // Fallback: Remove extensions and then append .txt.
                $clean_name = str_replace( array(
                    '.js',
                    '.php',
                    '.scss',
                    '.json',
                    '.md'
                ), '', $name );
                $path = $this->templates_dir . $clean_name . '.txt';
            }
        }
        return apply_filters( 'wpbs_template_path', $path, $name );
    }

    /**
     * Get default template if file doesn't exist.
     *
     * @param string $name Template name.
     * @return string Default template content.
     */
    private function get_default_template( $name ) {
        switch ( $name ) {
            case 'block.json':
                return $this->get_default_block_json_template();
            case 'index.js':
                return $this->get_default_index_js_template();
            case 'edit.js':
                return $this->get_default_edit_js_template();
            case 'save.js':
                return $this->get_default_save_js_template();
            case 'render.php':
                return '';
            case 'style.scss':
                return $this->get_default_style_scss_template();
            case 'editor.scss':
                return $this->get_default_editor_scss_template();
            case 'README.md':
                return $this->get_default_readme_template();
            default:
                return '';
        }
    }

    /**
     * Get default block.json template.
     *
     * @return string Template content.
     */
    private function get_default_block_json_template() {
        return '{
	"$schema": "https://schemas.wp.org/trunk/block.json",
	"apiVersion": 3,
	"name": "{{BLOCK_NAMESPACE}}/{{BLOCK_SLUG}}",
	"title": "{{BLOCK_TITLE}}",
	"category": "{{BLOCK_CATEGORY}}",
	"icon": "{{BLOCK_ICON}}",
	"description": "{{BLOCK_DESCRIPTION}}",
	"keywords": {{BLOCK_KEYWORDS}},
	"version": "1.0.0",
	"textdomain": "{{BLOCK_NAMESPACE}}",
	"editorScript": "file:./index.js",
	"editorStyle": "file:./editor.css",
	"viewStyle": "file:./style.css",
	"viewScript": "file:./frontend.js",
	"attributes": {{BLOCK_ATTRIBUTES}},
	"supports": {{BLOCK_SUPPORTS}},
	"example": {{BLOCK_EXAMPLE}}
}';
    }

    /**
     * Get default index.js template (Plain JavaScript, no build required).
     *
     * @return string Template content.
     */
    private function get_default_index_js_template() {
        $block_editor_destruct = 'useBlockProps, InspectorControls';
        return "(function() {\n\tconst { registerBlockType } = wp.blocks;\n\tconst { createElement: el, useEffect } = wp.element;\n\tconst { " . $block_editor_destruct . " } = wp.blockEditor || wp.editor || {};\n\tconst { PanelBody, TextControl, TextareaControl, SelectControl, ToggleControl, RangeControl, CheckboxControl, ComboboxControl, RadioControl, ColorPalette, DatePicker, TimePicker, DateTimePicker, FormTokenField, Button, Spinner, SearchControl, ExternalLink, Notice, Popover, Icon, __experimentalUnitControl: UnitControl, __experimentalDateRangeCalendar, DateRangeCalendar } = wp.components || {};\n\tconst { __ } = wp.i18n;\n\tconst { useDispatch } = wp.data;\n\tconst { useSelect } = wp.data;\n\t{{#IF_DYNAMIC}}const ServerSideRender = wp.serverSideRender || ServerSideRender;{{/IF_DYNAMIC}}\n\n\tregisterBlockType('{{BLOCK_NAMESPACE}}/{{BLOCK_SLUG}}', {\n\t\ttitle: '{{BLOCK_TITLE}}',\n\t\ticon: '{{BLOCK_ICON}}',\n\t\tcategory: '{{BLOCK_CATEGORY}}',\n\t\tdescription: '{{BLOCK_DESCRIPTION}}',\n\t\tkeywords: {{BLOCK_KEYWORDS}},\n\n\t\tattributes: {{BLOCK_ATTRIBUTES_JSON}},\n\n\t\tsupports: {{BLOCK_SUPPORTS_JSON}},\n\n\t\tedit: (props) => {\n\t\t\tconst { attributes, setAttributes, clientId } = props;\n\t\t\tconst blockProps = useBlockProps();\n\t\t\tconst { lockPostSaving, unlockPostSaving } = useDispatch('core/editor');\n\n\t\t\t// Validation logic.\n\t\t\t{{VALIDATION_CODE}}\n\n\t\t\t// Lock/unlock post saving based on validation errors.\n\t\t\tuseEffect(() => {\n\t\t\t\tconst lockKey = 'block-validation-' + clientId;\n\n\t\t\t\tif (hasErrors) {\n\t\t\t\t\tlockPostSaving(lockKey);\n\t\t\t\t} else {\n\t\t\t\t\tunlockPostSaving(lockKey);\n\t\t\t\t}\n\n\t\t\t\t// Cleanup on unmount.\n\t\t\t\treturn () => {\n\t\t\t\t\tunlockPostSaving(lockKey);\n\t\t\t\t};\n\t\t\t}, [hasErrors, clientId, lockPostSaving, unlockPostSaving]);\n\n\t\t\treturn el('div', blockProps,\n\t\t\t\tel(InspectorControls, null,\n\t\t\t\t\thasErrors && el(Notice, {\n\t\t\t\t\t\tstatus: 'error',\n\t\t\t\t\t\tisDismissible: false,\n\t\t\t\t\t\tstyle: { margin: '12px' }\n\t\t\t\t\t}, __('Please fill in all required fields', '{{BLOCK_NAMESPACE}}')),\n\t\t\t\t\t{{ATTRIBUTE_CONTROLS_PLAIN_JS}}\n\t\t\t\t),\n\t\t\t\t{{#IF_DYNAMIC}}{{DYNAMIC_BLOCK_CONTENT}}{{/IF_DYNAMIC}}{{#IF_STATIC}}{{#IF_CUSTOM_TEMPLATE_HAS_WRAPPER}}{{ATTRIBUTE_DISPLAY_EDIT_JS}}{{EDITOR_VIEW_APPEND_CODE}}{{/IF_CUSTOM_TEMPLATE_HAS_WRAPPER}}{{^IF_CUSTOM_TEMPLATE_HAS_WRAPPER}}el('div', { className: 'wp-block-{{BLOCK_NAMESPACE}}-{{BLOCK_SLUG}}' }, {{ATTRIBUTE_DISPLAY_EDIT_JS}}{{EDITOR_VIEW_APPEND_CODE}}){{/IF_CUSTOM_TEMPLATE_HAS_WRAPPER}}{{/IF_STATIC}}\n\t\t\t);\n\t\t},\n\n\t\t{{#IF_STATIC}}save: (props) => {\n\t\t\tconst { attributes } = props;\n\t\t\tconst blockProps = useBlockProps.save();\n\n\t\t\treturn el('div', blockProps,\n\t\t\t\t{{#IF_CUSTOM_TEMPLATE_HAS_WRAPPER}}{{SAVE_VIEW_WRAPPED_CODE}}{{/IF_CUSTOM_TEMPLATE_HAS_WRAPPER}}{{^IF_CUSTOM_TEMPLATE_HAS_WRAPPER}}el('div', { className: 'wp-block-{{BLOCK_NAMESPACE}}-{{BLOCK_SLUG}}' }, {{ATTRIBUTE_DISPLAY_PLAIN_JS}}{{SAVE_VIEW_APPEND_CODE}}){{/IF_CUSTOM_TEMPLATE_HAS_WRAPPER}}\n\t\t\t);\n\t\t},{{/IF_STATIC}}\n\t});\n})();";
    }

    /**
     * Get default edit.js template.
     *
     * @return string Template content.
     */
    private function get_default_edit_js_template() {
        return "import { useBlockProps, InspectorControls } from '@wordpress/block-editor';\nimport { PanelBody, TextControl, TextareaControl } from '@wordpress/components';\nimport { __ } from '@wordpress/i18n';\n\nexport default function Edit( { attributes, setAttributes } ) {\n\tconst blockProps = useBlockProps();\n\n\t{{ATTRIBUTE_DECLARATIONS}}\n\n\treturn (\n\t\t<>\n\t\t\t<InspectorControls>\n\t\t\t\t<PanelBody title={ __( 'Settings', '{{BLOCK_NAMESPACE}}' ) }>\n\t\t\t\t\t{{ATTRIBUTE_CONTROLS}}\n\t\t\t\t</PanelBody>\n\t\t\t</InspectorControls>\n\n\t\t\t<div { ...blockProps }>\n\t\t\t\t<div className=\"wp-block-{{BLOCK_NAMESPACE}}-{{BLOCK_SLUG}}\">\n\t\t\t\t\t{{ATTRIBUTE_DISPLAY}}\n\t\t\t\t</div>\n\t\t\t</div>\n\t\t</>\n\t);\n}";
    }

    /**
     * Get default save.js template.
     *
     * @return string Template content.
     */
    private function get_default_save_js_template() {
        return "import { useBlockProps } from '@wordpress/block-editor';\n\nexport default function Save( { attributes } ) {\n\tconst blockProps = useBlockProps.save();\n\n\t{{ATTRIBUTE_DECLARATIONS}}\n\n\treturn (\n\t\t<div { ...blockProps }>\n\t\t\t<div className=\"wp-block-{{BLOCK_NAMESPACE}}-{{BLOCK_SLUG}}\">\n\t\t\t\t{{ATTRIBUTE_DISPLAY}}\n\t\t\t</div>\n\t\t</div>\n\t);\n}";
    }

    /**
     * Get default style.scss template.
     *
     * @return string Template content.
     */
    private function get_default_style_scss_template() {
        return '.wp-block-{{BLOCK_NAMESPACE}}-{{BLOCK_SLUG}} {
	{{#IF_BACKGROUND}}background-color: {{BACKGROUND_COLOR}};{{/IF_BACKGROUND}}
	{{#IF_TEXT_COLOR}}color: {{TEXT_COLOR}};{{/IF_TEXT_COLOR}}
	{{#IF_PADDING}}padding: {{PADDING}};{{/IF_PADDING}}
	{{#IF_BORDER_RADIUS}}border-radius: {{BORDER_RADIUS}};{{/IF_BORDER_RADIUS}}
	{{#IF_SHADOW}}box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);{{/IF_SHADOW}}
}';
    }

    /**
     * Get default editor.scss template.
     *
     * @return string Template content.
     */
    private function get_default_editor_scss_template() {
        return '.wp-block-{{BLOCK_NAMESPACE}}-{{BLOCK_SLUG}} {
	border: 1px dashed #ccc;

	.components-placeholder {
		min-height: 200px;
	}
}';
    }

    /**
     * Get default README.md template.
     *
     * @return string Template content.
     */
    private function get_default_readme_template() {
        return '# {{BLOCK_TITLE}}

{{BLOCK_DESCRIPTION}}

## Attributes

{{ATTRIBUTE_DOCS}}

## Usage

```php
<!-- wp:{{BLOCK_NAMESPACE}}/{{BLOCK_SLUG}} -->
<!-- /wp:{{BLOCK_NAMESPACE}}/{{BLOCK_SLUG}} -->
```

## Generated by

WPBitsBlockStudio Plugin';
    }

    /**
     * Get Hero starter template.
     *
     * @return array Hero template schema.
     */
    private function get_hero_template() {
        return array(
            'name'   => __( 'Hero Section', 'wpbits-block-studio' ),
            'schema' => array(
                'block'      => array(
                    'namespace'   => 'custom',
                    'slug'        => 'hero',
                    'title'       => __( 'Hero Section', 'wpbits-block-studio' ),
                    'description' => __( 'Hero section with headline, description, and CTA', 'wpbits-block-studio' ),
                    'category'    => 'design',
                    'icon'        => 'cover-image',
                    'keywords'    => array('hero', 'header', 'banner'),
                    'isDynamic'   => false,
                ),
                'attributes' => array(
                    'headline'    => array(
                        'type'    => 'string',
                        'label'   => __( 'Headline', 'wpbits-block-studio' ),
                        'default' => '',
                        'control' => 'text',
                    ),
                    'description' => array(
                        'type'    => 'string',
                        'label'   => __( 'Description', 'wpbits-block-studio' ),
                        'default' => '',
                        'control' => 'textarea',
                    ),
                    'ctaText'     => array(
                        'type'    => 'string',
                        'label'   => __( 'CTA Text', 'wpbits-block-studio' ),
                        'default' => '',
                        'control' => 'text',
                    ),
                ),
            ),
        );
    }

    /**
     * Get CTA starter template.
     *
     * @return array CTA template schema.
     */
    private function get_cta_template() {
        return array(
            'name'   => __( 'Call to Action', 'wpbits-block-studio' ),
            'schema' => array(
                'block'      => array(
                    'namespace'   => 'custom',
                    'slug'        => 'cta',
                    'title'       => __( 'Call to Action', 'wpbits-block-studio' ),
                    'description' => __( 'Call to action block', 'wpbits-block-studio' ),
                    'category'    => 'widgets',
                    'icon'        => 'megaphone',
                    'keywords'    => array('cta', 'button', 'action'),
                    'isDynamic'   => false,
                ),
                'attributes' => array(
                    'title'      => array(
                        'type'    => 'string',
                        'label'   => __( 'Title', 'wpbits-block-studio' ),
                        'default' => '',
                        'control' => 'text',
                    ),
                    'buttonText' => array(
                        'type'    => 'string',
                        'label'   => __( 'Button Text', 'wpbits-block-studio' ),
                        'default' => '',
                        'control' => 'text',
                    ),
                ),
            ),
        );
    }

    /**
     * Get FAQ starter template.
     *
     * @return array FAQ template schema.
     */
    private function get_faq_template() {
        return array(
            'name'   => __( 'FAQ Item', 'wpbits-block-studio' ),
            'schema' => array(
                'block'      => array(
                    'namespace'   => 'custom',
                    'slug'        => 'faq',
                    'title'       => __( 'FAQ Item', 'wpbits-block-studio' ),
                    'description' => __( 'Frequently asked question block', 'wpbits-block-studio' ),
                    'category'    => 'text',
                    'icon'        => 'editor-help',
                    'keywords'    => array('faq', 'question', 'help'),
                    'isDynamic'   => false,
                ),
                'attributes' => array(
                    'question' => array(
                        'type'    => 'string',
                        'label'   => __( 'Question', 'wpbits-block-studio' ),
                        'default' => '',
                        'control' => 'text',
                    ),
                    'answer'   => array(
                        'type'    => 'string',
                        'label'   => __( 'Answer', 'wpbits-block-studio' ),
                        'default' => '',
                        'control' => 'textarea',
                    ),
                ),
            ),
        );
    }

    /**
     * Get Testimonial starter template.
     *
     * @return array Testimonial template schema.
     */
    private function get_testimonial_template() {
        return array(
            'name'   => __( 'Testimonial', 'wpbits-block-studio' ),
            'schema' => array(
                'block'      => array(
                    'namespace'   => 'custom',
                    'slug'        => 'testimonial',
                    'title'       => __( 'Testimonial', 'wpbits-block-studio' ),
                    'description' => __( 'Customer testimonial block', 'wpbits-block-studio' ),
                    'category'    => 'widgets',
                    'icon'        => 'format-quote',
                    'keywords'    => array('testimonial', 'review', 'quote'),
                    'isDynamic'   => true,
                ),
                'attributes' => array(
                    'author'  => array(
                        'type'    => 'string',
                        'label'   => __( 'Author Name', 'wpbits-block-studio' ),
                        'default' => '',
                        'control' => 'text',
                    ),
                    'content' => array(
                        'type'    => 'string',
                        'label'   => __( 'Testimonial Text', 'wpbits-block-studio' ),
                        'default' => '',
                        'control' => 'textarea',
                    ),
                    'rating'  => array(
                        'type'    => 'number',
                        'label'   => __( 'Rating', 'wpbits-block-studio' ),
                        'default' => 5,
                        'control' => 'number',
                        'min'     => 1,
                        'max'     => 5,
                    ),
                ),
            ),
        );
    }

}
