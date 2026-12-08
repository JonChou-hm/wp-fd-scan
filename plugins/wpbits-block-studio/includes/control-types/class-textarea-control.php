<?php
/**
 * Textarea Control Type
 *
 * Handles textarea input control for block attributes.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio\Control_Types;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Textarea Control Type Class
 *
 * Handles textarea input control for block attributes.
 */
class Textarea_Control extends Base_Control {
	/**
	 * Render the textarea control.
	 *
	 * @return string The rendered control code.
	 */
	public function render() {
		// Detect editor property from wpbs configuration or fallback to attr directly.
		// Default to 'default' if not specified for backward compatibility.
		$editor_type = $this->attr['wpbs']['editor'] ?? $this->attr['editor'] ?? 'default';

		// Generate component code based on editor type.
		if ( 'tinymce' === $editor_type ) {
			// Generate RichText component for TinyMCE editor.
			// Component generation will be implemented in Task 2.2.
			$control_code = $this->render_richtext_component();
		} else {
			// Generate standard TextareaControl component for default editor.
			// This maintains backward compatibility with existing textarea controls.
			$control_code = $this->render_textarea_component();
		}

		return $control_code;
	}

	/**
	 * Render the standard TextareaControl component.
	 *
	 * @return string The rendered TextareaControl code.
	 */
	private function render_textarea_component() {
		$key         = $this->key;
		$attr        = $this->attr;
		$namespace   = $this->namespace;
		$label       = $attr['label'] ?? $key;
		$is_required = ! empty( $attr['required'] );
		$error_check = "!attributes.{$key} || attributes.{$key} === ''";

		$control_code  = 'el(TextareaControl, {';
		$control_code .= "\n\t\t\t\t\tlabel: __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . ',';
		$control_code .= "\n\t\t\t\t\tvalue: attributes.{$key} || '',";
		$control_code .= "\n\t\t\t\t\tonChange: (value) => setAttributes({ {$key}: value }),";
		$control_code .= "\n\t\t\t\t\t__nextHasNoMarginBottom: true";
		if ( $is_required ) {
			$control_code .= ",\n\t\t\t\t\thelp: ({$error_check}) ? el('span', { style: { color: '#cc1818' } }, __('This field is required', '{$namespace}')) : ''";
		}
		$control_code .= "\n\t\t\t\t})";

		return $control_code;
	}

	/**
	 * Render the RichText component for TinyMCE editor.
	 *
	 * Uses WordPress Classic Editor (wp.editor.initialize) to provide a visual TinyMCE editor.
	 *
	 * @return string The rendered RichText code.
	 */
	private function render_richtext_component() {
		$key         = $this->key;
		$attr        = $this->attr;
		$namespace   = $this->namespace;
		$label       = $attr['label'] ?? $key;
		$is_required = ! empty( $attr['required'] );
		$error_check = "!attributes.{$key} || attributes.{$key} === ''";

		// Generate TinyMCE editor using wp.editor.initialize
		$control_code  = "(function() {\n";
		$control_code .= "\t\t\t\t\tconst editorId = 'tinymce-{$key}-' + clientId;\n";
		$control_code .= "\t\t\t\t\tconst [editorReady, setEditorReady] = wp.element.useState(false);\n\n";
		
		$control_code .= "\t\t\t\t\t// Initialize TinyMCE editor\n";
		$control_code .= "\t\t\t\t\twp.element.useEffect(() => {\n";
		
		$control_code .= "\t\t\t\t\t\t// Only initialize when block is selected\n";
		$control_code .= "\t\t\t\t\t\tif (!isSelected) {\n";
		$control_code .= "\t\t\t\t\t\t\tsetEditorReady(false);\n";
		$control_code .= "\t\t\t\t\t\t\treturn;\n";
		$control_code .= "\t\t\t\t\t\t}\n\n";
		
		$control_code .= "\t\t\t\t\t\t// Reset editor ready state when re-selecting\n";
		$control_code .= "\t\t\t\t\t\tsetEditorReady(false);\n\n";
		
		$control_code .= "\t\t\t\t\t\tif (!window.wp || !window.wp.editor) {\n";
		$control_code .= "\t\t\t\t\t\t\tconsole.warn('wp.editor not available');\n";
		$control_code .= "\t\t\t\t\t\t\treturn;\n";
		$control_code .= "\t\t\t\t\t\t}\n\n";
		
		$control_code .= "\t\t\t\t\t\t// Wait for textarea to be in DOM\n";
		$control_code .= "\t\t\t\t\t\tconst initTimer = setTimeout(() => {\n";
		$control_code .= "\t\t\t\t\t\t\tconst textarea = document.getElementById(editorId);\n";
		$control_code .= "\t\t\t\t\t\t\tif (!textarea) {\n";
		$control_code .= "\t\t\t\t\t\t\t\tconsole.warn('Textarea not found:', editorId);\n";
		$control_code .= "\t\t\t\t\t\t\t\treturn;\n";
		$control_code .= "\t\t\t\t\t\t\t}\n\n";
		
		$control_code .= "\t\t\t\t\t\t\t// Remove any existing editor instance\n";
		$control_code .= "\t\t\t\t\t\t\twindow.wp.editor.remove(editorId);\n\n";
		
		$control_code .= "\t\t\t\t\t\t\t// Initialize editor\n";
		$control_code .= "\t\t\t\t\t\t\twindow.wp.editor.initialize(editorId, {\n";
		$control_code .= "\t\t\t\t\t\t\t\ttinymce: {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\theight: 300,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tmenubar: false,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tplugins: 'lists link wordpress fullscreen charmap paste textcolor',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\ttoolbar1: 'formatselect bold italic bullist numlist blockquote alignleft aligncenter alignright link wp_adv',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\ttoolbar2: 'strikethrough alignjustify forecolor backcolor removeformat undo redo indent outdent charmap pastetext fullscreen',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tsetup: function(editor) {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\teditor.on('init', function() {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t// Set initial content\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\teditor.setContent(attributes.{$key} || '');\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tsetEditorReady(true);\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t});\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t// Update on every keystroke\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\teditor.on('keyup', function() {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tconst content = editor.getContent();\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tsetAttributes({ {$key}: content });\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t});\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t// Update on paste\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\teditor.on('paste', function() {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tsetTimeout(function() {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t\tconst content = editor.getContent();\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t\tsetAttributes({ {$key}: content });\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t}, 100);\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t});\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t// Update on change (formatting, etc.)\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\teditor.on('change', function() {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tconst content = editor.getContent();\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tsetAttributes({ {$key}: content });\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t});\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t// Update on blur (when clicking outside)\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\teditor.on('blur', function() {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tconst content = editor.getContent();\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tsetAttributes({ {$key}: content });\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t});\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t\t\t\t},\n";
		$control_code .= "\t\t\t\t\t\t\t\tquicktags: false\n";
		$control_code .= "\t\t\t\t\t\t\t});\n";
		$control_code .= "\t\t\t\t\t\t}, 50);\n\n";
		
		$control_code .= "\t\t\t\t\t\t// Cleanup: remove editor when component unmounts or when isSelected changes\n";
		$control_code .= "\t\t\t\t\t\treturn () => {\n";
		$control_code .= "\t\t\t\t\t\t\tclearTimeout(initTimer);\n";
		$control_code .= "\t\t\t\t\t\t\tif (window.wp && window.wp.editor) {\n";
		$control_code .= "\t\t\t\t\t\t\t\twindow.wp.editor.remove(editorId);\n";
		$control_code .= "\t\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t\t};\n";
		$control_code .= "\t\t\t\t\t}, [isSelected]);\n\n";
		
		$control_code .= "\t\t\t\t\t// Render preview when not selected\n";
		$control_code .= "\t\t\t\t\tif (!isSelected) {\n";
		$control_code .= "\t\t\t\t\t\treturn el('div', { className: 'components-base-control components-textarea-control' },\n";
		$control_code .= "\t\t\t\t\t\t\tel('div', { className: 'components-base-control__field' },\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('label', { className: 'components-base-control__label tinymce-type' },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t__('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . "\n";
		$control_code .= "\t\t\t\t\t\t\t\t),\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('div', { \n";
		$control_code .= "\t\t\t\t\t\t\t\t\tclassName: 'components-textarea-control__input',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tstyle: { \n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tpadding: '8px',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tborder: '1px solid #ddd',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tborderRadius: '2px',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tbackgroundColor: '#f9f9f9',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tminHeight: '100px',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tcursor: 'pointer'\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t\t\t\t},\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tel('div', { dangerouslySetInnerHTML: { __html: attributes.{$key} || '<p style=\"color: #999;\">Click to edit...</p>' } })\n";
		$control_code .= "\t\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t);\n";
		$control_code .= "\t\t\t\t\t}\n\n";
		
		$control_code .= "\t\t\t\t\t// Render editor container with loading overlay\n";
		$control_code .= "\t\t\t\t\treturn el('div', { className: 'components-base-control components-textarea-control' },\n";
		$control_code .= "\t\t\t\t\t\tel('div', { className: 'components-base-control__field', style: { position: 'relative' } },\n";
		$control_code .= "\t\t\t\t\t\t\tel('label', { className: 'components-base-control__label tinymce-type' },\n";
		$control_code .= "\t\t\t\t\t\t\t\t__('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . "\n";
		$control_code .= "\t\t\t\t\t\t\t),\n";
		$control_code .= "\t\t\t\t\t\t\t// Loading overlay\n";
		$control_code .= "\t\t\t\t\t\t\t!editorReady ? el('div', {\n";
		$control_code .= "\t\t\t\t\t\t\t\tstyle: {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tposition: 'absolute',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\ttop: '32px',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tleft: '0',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tright: '0',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tbottom: '0',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tbackgroundColor: 'rgba(255, 255, 255, 0.9)',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tdisplay: 'flex',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\talignItems: 'center',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tjustifyContent: 'center',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tminHeight: '300px',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tzIndex: '10',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tcolor: '#999'\n";
		$control_code .= "\t\t\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t\t\t}, __('Loading editor...', '{$namespace}')) : null,\n";
		$control_code .= "\t\t\t\t\t\t\t// Textarea for TinyMCE\n";
		$control_code .= "\t\t\t\t\t\t\tel('textarea', {\n";
		$control_code .= "\t\t\t\t\t\t\t\tid: editorId,\n";
		$control_code .= "\t\t\t\t\t\t\t\tclassName: 'components-textarea-control__input tinymce-type' + (editorReady ? ' editor-ready' : ''),\n";
		$control_code .= "\t\t\t\t\t\t\t\tdefaultValue: attributes.{$key} || ''\n";
		$control_code .= "\t\t\t\t\t\t\t})";
		
		if ( $is_required ) {
			$control_code .= ",\n\t\t\t\t\t\t\t({$error_check}) ? el('p', { style: { color: '#cc1818', marginTop: '8px', fontSize: '12px' } }, __('This field is required', '{$namespace}')) : null";
		}
		
		$control_code .= "\n\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t);\n";
		$control_code .= "\t\t\t\t})()";

		return $control_code;
	}
}
