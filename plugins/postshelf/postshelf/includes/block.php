<?php
/**
 * "PostShelf list" block: server-rendered, no build step.
 *
 * @package PostShelf
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'postshelf_register_block' );
/**
 * Register the editor script, the editor style and the block from blocks/list/block.json.
 */
function postshelf_register_block() {
	wp_register_script(
		'postshelf-list-editor',
		POSTSHELF_URL . 'blocks/list/editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
		POSTSHELF_VERSION,
		true
	);
	wp_set_script_translations( 'postshelf-list-editor', 'postshelf' );

	// Same CSS as the front end, so the preview inside the editor shows columns and sized images.
	wp_register_style( 'postshelf-list-editor-style', POSTSHELF_URL . 'assets/css/postshelf.css', array(), POSTSHELF_VERSION );

	// Editor only: keep the grid's negative left margin inside the block and add a little room
	// between the preview and the selection outline. The front end is not affected.
	wp_add_inline_style( 'postshelf-list-editor-style', '.editor-styles-wrapper .wp-block-postshelf-list{padding:12px;overflow:hidden}' );

	register_block_type(
		POSTSHELF_DIR . 'blocks/list',
		array( 'render_callback' => 'postshelf_render_block' )
	);
}

add_action( 'enqueue_block_editor_assets', 'postshelf_block_editor_data' );
/**
 * Give the editor script the list of available lists and the admin URL.
 */
function postshelf_block_editor_data() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$lists = array();
	foreach ( postshelf_get_lists() as $id => $title ) {
		$lists[] = array(
			'value' => (int) $id,
			'label' => html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ),
		);
	}

	$data = array(
		'lists'   => $lists,
		'newList' => current_user_can( 'edit_pages' ) ? admin_url( 'post-new.php?post_type=wp_show_posts' ) : '',
	);

	wp_add_inline_script( 'postshelf-list-editor', 'window.postshelfData = ' . wp_json_encode( $data ) . ';', 'before' );
}

/**
 * Server-side render callback for the block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function postshelf_render_block( $attributes ) {
	$list_id = isset( $attributes['listId'] ) ? absint( $attributes['listId'] ) : 0;
	$html    = $list_id ? postshelf_render_list( $list_id ) : '';

	if ( '' === $html ) {
		return '';
	}

	return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
}
