<?php
/**
 * Link Control Type
 *
 * Handles link control for block attributes with URL, title, and target options.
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
 * Link Control Type Class
 *
 * Handles link control for block attributes with URL, title, and target options.
 */
class Link_Control extends Base_Control {
	/**
	 * Render the link control.
	 *
	 * Generates JavaScript code for the LinkControl component that will be
	 * inserted into the block's edit.js file.
	 *
	 * @return string The rendered control code.
	 */
	public function render() {
		$key       = $this->key;
		$attr      = $this->attr;
		$namespace = $this->namespace;
		$label     = isset( $attr['label'] ) ? esc_js( $attr['label'] ) : esc_js( $key );

		// Generate the control code.
		$control_code  = "el('div', { className: 'wpbs-link-control-wrapper', style: { marginBottom: '16px' } },\n";
		$control_code .= "\t\t\t\t\tel('label', { style: { fontWeight: '600', marginBottom: '8px', display: 'block' } }, __('{$label}', '{$namespace}')),\n";
		$control_code .= "\t\t\t\t\twp.element.createElement(() => {\n";
		$control_code .= "\t\t\t\t\t\tconst [isOpen, setIsOpen] = wp.element.useState(false);\n";
		$control_code .= "\t\t\t\t\t\tconst [inputValue, setInputValue] = wp.element.useState('');\n";
		$control_code .= "\t\t\t\t\t\tconst [titleValue, setTitleValue] = wp.element.useState('');\n";
		$control_code .= "\t\t\t\t\t\tconst [opensInNewTabValue, setOpensInNewTabValue] = wp.element.useState(false);\n";
		$control_code .= "\t\t\t\t\t\tconst [nofollowValue, setNofollowValue] = wp.element.useState(false);\n";
		$control_code .= "\t\t\t\t\t\tconst [searchResults, setSearchResults] = wp.element.useState([]);\n";
		$control_code .= "\t\t\t\t\t\tconst [isSearching, setIsSearching] = wp.element.useState(false);\n";
		$control_code .= "\t\t\t\t\t\tconst urlInputRef = wp.element.useRef(null);\n";
		$control_code .= "\t\t\t\t\t\tconst searchCache = wp.element.useRef({});\n";
		$control_code .= "\t\t\t\t\t\tconst hadLinkBeforeOpen = wp.element.useRef(false);\n\n";

		$control_code .= "\t\t\t\t\t\tconst linkValue = attributes.{$key} || { url: '', title: '', opensInNewTab: false, nofollow: false };\n\n";

		// URL validation function.
		$control_code .= "\t\t\t\t\t\tconst isValidUrl = (url) => {\n";
		$control_code .= "\t\t\t\t\t\t\tif (!url || url.trim() === '') return false;\n";
		$control_code .= "\t\t\t\t\t\t\tif (url.startsWith('/')) return true;\n";
		$control_code .= "\t\t\t\t\t\t\tif (url.startsWith('#')) return true;\n";
		$control_code .= "\t\t\t\t\t\t\tif (url.startsWith('mailto:') || url.startsWith('tel:')) return true;\n";
		$control_code .= "\t\t\t\t\t\t\ttry { new URL(url); return true; } catch { return false; }\n";
		$control_code .= "\t\t\t\t\t\t};\n\n";

		// Link type detection function.
		$control_code .= "\t\t\t\t\t\tconst getLinkType = (url) => {\n";
		$control_code .= "\t\t\t\t\t\t\tif (!url) return '';\n";
		$control_code .= "\t\t\t\t\t\t\tif (url.startsWith('mailto:')) return __('{$this->get_translated_string( 'Email' )}', '{$namespace}');\n";
		$control_code .= "\t\t\t\t\t\t\tif (url.startsWith('tel:')) return __('{$this->get_translated_string( 'Phone' )}', '{$namespace}');\n";
		$control_code .= "\t\t\t\t\t\t\tif (url.startsWith('#')) return __('{$this->get_translated_string( 'Anchor' )}', '{$namespace}');\n";
		$control_code .= "\t\t\t\t\t\t\tif (url.startsWith('/')) return __('{$this->get_translated_string( 'Internal' )}', '{$namespace}');\n";
		$control_code .= "\t\t\t\t\t\t\ttry { const urlObj = new URL(url); return urlObj.hostname; } catch { return __('{$this->get_translated_string( 'External' )}', '{$namespace}'); }\n";
		$control_code .= "\t\t\t\t\t\t};\n\n";

		// Search content function.
		$control_code .= "\t\t\t\t\t\tconst searchContent = async (term) => {\n";
		$control_code .= "\t\t\t\t\t\t\tif (!term || term.length < 2) { setSearchResults([]); return; }\n";
		$control_code .= "\t\t\t\t\t\t\tif (term.startsWith('http') || term.startsWith('/') || term.includes('.')) { setSearchResults([]); return; }\n";
		$control_code .= "\t\t\t\t\t\t\tif (searchCache.current[term]) { setSearchResults(searchCache.current[term]); return; }\n";
		$control_code .= "\t\t\t\t\t\t\tsetIsSearching(true);\n";
		$control_code .= "\t\t\t\t\t\t\ttry {\n";
		$control_code .= "\t\t\t\t\t\t\t\tconst results = await wp.apiFetch({ path: wp.url.addQueryArgs('/wp/v2/search', { search: term, per_page: 10 }) });\n";
		$control_code .= "\t\t\t\t\t\t\t\tconst formatted = results.map(r => ({ id: r.id, title: r.title, url: r.url, type: r.type, info: r.subtype || r.type }));\n";
		$control_code .= "\t\t\t\t\t\t\t\tsearchCache.current[term] = formatted;\n";
		$control_code .= "\t\t\t\t\t\t\t\tsetSearchResults(formatted);\n";
		$control_code .= "\t\t\t\t\t\t\t} catch (error) { console.error('Link search error:', error); setSearchResults([]); }\n";
		$control_code .= "\t\t\t\t\t\t\tfinally { setIsSearching(false); }\n";
		$control_code .= "\t\t\t\t\t\t};\n\n";

		// Debounced search.
		$control_code .= "\t\t\t\t\t\tconst debouncedSearch = wp.element.useMemo(() => {\n";
		$control_code .= "\t\t\t\t\t\t\tlet timeoutId;\n";
		$control_code .= "\t\t\t\t\t\t\treturn (term) => { clearTimeout(timeoutId); timeoutId = setTimeout(() => searchContent(term), 300); };\n";
		$control_code .= "\t\t\t\t\t\t}, []);\n\n";

		// Handle URL change.
		$control_code .= "\t\t\t\t\t\tconst handleUrlChange = (newValue) => { setInputValue(newValue); debouncedSearch(newValue); };\n\n";

		// Handle select result.
		$control_code .= "\t\t\t\t\t\tconst handleSelectResult = (result) => {\n";
		$control_code .= "\t\t\t\t\t\t\tsetInputValue(result.url);\n";
		$control_code .= "\t\t\t\t\t\t\tif (!titleValue) setTitleValue(result.title);\n";
		$control_code .= "\t\t\t\t\t\t\tsetSearchResults([]);\n";
		$control_code .= "\t\t\t\t\t\t};\n\n";

		// Handle apply link.
		$control_code .= "\t\t\t\t\t\tconst handleApplyLink = () => {\n";
		$control_code .= "\t\t\t\t\t\t\tsetAttributes({ {$key}: { url: inputValue, title: titleValue, opensInNewTab: opensInNewTabValue, nofollow: nofollowValue } });\n";
		$control_code .= "\t\t\t\t\t\t\tsetIsOpen(false);\n";
		$control_code .= "\t\t\t\t\t\t\tsetInputValue(''); setTitleValue(''); setOpensInNewTabValue(false); setNofollowValue(false); setSearchResults([]);\n";
		$control_code .= "\t\t\t\t\t\t};\n\n";

		// Handle remove link.
		$control_code .= "\t\t\t\t\t\tconst handleRemoveLink = () => {\n";
		$control_code .= "\t\t\t\t\t\t\tsetAttributes({ {$key}: { url: '', title: '', opensInNewTab: false, nofollow: false } });\n";
		$control_code .= "\t\t\t\t\t\t\tsetIsOpen(false);\n";
		$control_code .= "\t\t\t\t\t\t\tsetInputValue(''); setTitleValue(''); setOpensInNewTabValue(false); setNofollowValue(false); setSearchResults([]);\n";
		$control_code .= "\t\t\t\t\t\t};\n\n";

		// Handle open popover.
		$control_code .= "\t\t\t\t\t\tconst handleOpenPopover = () => {\n";
		$control_code .= "\t\t\t\t\t\t\tsetIsOpen(true);\n";
		$control_code .= "\t\t\t\t\t\t\tsetInputValue(linkValue.url || '');\n";
		$control_code .= "\t\t\t\t\t\t\tsetTitleValue(linkValue.title || '');\n";
		$control_code .= "\t\t\t\t\t\t\tsetOpensInNewTabValue(linkValue.opensInNewTab || false);\n";
		$control_code .= "\t\t\t\t\t\t\tsetNofollowValue(linkValue.nofollow || false);\n";
		$control_code .= "\t\t\t\t\t\t\thadLinkBeforeOpen.current = !!linkValue.url;\n";
		$control_code .= "\t\t\t\t\t\t};\n\n";

		// Focus URL input when popover opens.
		$control_code .= "\t\t\t\t\t\twp.element.useEffect(() => {\n";
		$control_code .= "\t\t\t\t\t\t\tif (isOpen && urlInputRef.current) {\n";
		$control_code .= "\t\t\t\t\t\t\t\tsetTimeout(() => { urlInputRef.current?.focus(); }, 0);\n";
		$control_code .= "\t\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t\t}, [isOpen]);\n\n";

		$control_code .= "\t\t\t\t\t\tconst urlIsValid = isValidUrl(inputValue);\n";
		$control_code .= "\t\t\t\t\t\tconst linkType = getLinkType(linkValue.url);\n\n";

		// Render link preview when link is set.
		$control_code .= "\t\t\t\t\t\tif (linkValue.url && !isOpen) {\n";
		$control_code .= "\t\t\t\t\t\t\treturn el('div', { className: 'wpbs-link-control' },\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('div', { className: 'wpbs-link-control__preview' },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tel('div', { className: 'wpbs-link-control__link-preview' },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tel('div', { className: 'wpbs-link-control__link-info' },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tel('div', { className: 'wpbs-link-control__url' }, linkValue.url),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tlinkValue.title && el('div', { className: 'wpbs-link-control__title' }, linkValue.title),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tel('div', { className: 'wpbs-link-control__meta' },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t\tlinkType && el('span', { className: 'wpbs-link-control__type' }, linkType),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t\tlinkValue.opensInNewTab && el('span', { className: 'wpbs-link-control__new-tab' }, __('{$this->get_translated_string( 'Opens in new tab' )}', '{$namespace}'))\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tel('div', { className: 'wpbs-link-control__actions' },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tel(Button, { icon: 'admin-links', label: __('{$this->get_translated_string( 'Edit link' )}', '{$namespace}'), onClick: handleOpenPopover, size: 'small' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tel(Button, { icon: 'editor-unlink', label: __('{$this->get_translated_string( 'Remove link' )}', '{$namespace}'), onClick: handleRemoveLink, size: 'small', isDestructive: true })\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t\t);\n";
		$control_code .= "\t\t\t\t\t\t}\n\n";

		// Render "Add link" button and popover.
		$control_code .= "\t\t\t\t\t\treturn el('div', { className: 'wpbs-link-control' },\n";
		$control_code .= "\t\t\t\t\t\t\tel(Button, {\n";
		$control_code .= "\t\t\t\t\t\t\t\ticon: 'admin-links',\n";
		$control_code .= "\t\t\t\t\t\t\t\tonClick: handleOpenPopover,\n";
		$control_code .= "\t\t\t\t\t\t\t\tvariant: 'secondary',\n";
		$control_code .= "\t\t\t\t\t\t\t\t'aria-label': __('{$this->get_translated_string( 'Add link' )}', '{$namespace}')\n";
		$control_code .= "\t\t\t\t\t\t\t}, __('{$this->get_translated_string( 'Add link' )}', '{$namespace}')),\n";
		$control_code .= "\t\t\t\t\t\t\tisOpen && el(Popover, {\n";
		$control_code .= "\t\t\t\t\t\t\t\tposition: 'bottom left',\n";
		$control_code .= "\t\t\t\t\t\t\t\tonClose: () => { setIsOpen(false); setInputValue(''); setTitleValue(''); setOpensInNewTabValue(false); setSearchResults([]); },\n";
		$control_code .= "\t\t\t\t\t\t\t\trole: 'dialog',\n";
		$control_code .= "\t\t\t\t\t\t\t\t'aria-label': __('{$this->get_translated_string( 'Link settings' )}', '{$namespace}')\n";
		$control_code .= "\t\t\t\t\t\t\t},\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('div', { style: { padding: '16px', minWidth: '360px' } },\n";

		// Popover content - URL input.
		$control_code .= "\t\t\t\t\t\t\t\t\tel('div', { style: { marginBottom: '16px' } },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tel(TextControl, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tref: urlInputRef,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tlabel: __('{$this->get_translated_string( 'URL' )}', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tvalue: inputValue,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tonChange: handleUrlChange,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tplaceholder: __('{$this->get_translated_string( 'Search or type URL' )}', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tautoComplete: 'off'\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t}),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tisSearching && el('div', { className: 'wpbs-link-control__loading' }, el(Spinner)),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tsearchResults.length > 0 && el('div', { className: 'wpbs-link-control__suggestions' },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tsearchResults.map(result => el('button', {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t\tkey: result.id,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t\ttype: 'button',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t\tclassName: 'wpbs-link-control__suggestion',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t\tonClick: () => handleSelectResult(result)\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t},\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t\tel('div', { className: 'wpbs-link-control__suggestion-title' }, result.title),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t\tel('div', { className: 'wpbs-link-control__suggestion-info' }, result.info)\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\t))\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t),\n";

		// Popover content - Title and link settings.
		$control_code .= "\t\t\t\t\t\t\t\t\tel('div', { style: { marginBottom: '16px' } },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tel(TextControl, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tlabel: __('{$this->get_translated_string( 'Link Text' )}', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tvalue: titleValue,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tonChange: setTitleValue,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tautoComplete: 'off'\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t}),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tel(ToggleControl, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tlabel: __('{$this->get_translated_string( 'Open in new tab' )}', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tchecked: opensInNewTabValue,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tonChange: setOpensInNewTabValue\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t}),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tel(ToggleControl, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tlabel: __('{$this->get_translated_string( 'Add nofollow' )}', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tchecked: nofollowValue,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tonChange: setNofollowValue\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t})\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t),\n";

		// Popover footer - Apply/Update and Remove buttons.
		$control_code .= "\t\t\t\t\t\t\t\t\tel('div', { style: { display: 'flex', gap: '8px', justifyContent: 'flex-end' } },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tel(Button, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tvariant: 'primary',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tonClick: handleApplyLink,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tdisabled: !urlIsValid\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t}, hadLinkBeforeOpen.current ? __('{$this->get_translated_string( 'Update' )}', '{$namespace}') : __('{$this->get_translated_string( 'Apply' )}', '{$namespace}')),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\thadLinkBeforeOpen.current && el(Button, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tvariant: 'secondary',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tonClick: handleRemoveLink,\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t\tisDestructive: true\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\t}, __('{$this->get_translated_string( 'Remove' )}', '{$namespace}'))\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t);\n";
		$control_code .= "\t\t\t\t\t}, null)\n";
		$control_code .= "\t\t\t\t)\n";

		return $control_code;
	}

	/**
	 * Get translated string for common UI labels.
	 *
	 * This method provides a simple way to get translatable strings
	 * that will be properly escaped for use in JavaScript.
	 *
	 * @param string $text The string to translate.
	 * @return string The escaped string.
	 */
	private function get_translated_string( $text ) {
		return esc_js( $text );
	}
}
