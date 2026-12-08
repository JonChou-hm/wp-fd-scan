<?php 
if (!defined('ABSPATH') ) : exit(); endif; // no direct access allowed
// Enqueue color picker scripts
function pxtr_color_picker_scripts() {
    wp_enqueue_style( 'wp-color-picker' );
    wp_enqueue_script( 'wp-color-picker' );
    wp_enqueue_script( 'custom-color-picker', 
        PXTR_DIR_URL .('assets/js/custom-color-picker.js'), 
        array( 'wp-color-picker' ), 
        PXTR_VERSION,
        true
    );
}
add_action( 'admin_enqueue_scripts', 'pxtr_color_picker_scripts' );

// Meta box callback
function pxtr_blocks_metabox_callback( $post ) {
    $post_cate_color = get_post_meta( $post->ID, 'post_cate_color', true );
	wp_nonce_field(basename(__FILE__), " post-extra-blocks-nonce");
}

/* Category Js */
if(!function_exists('pxtr_category_js')):
    function pxtr_category_js(){
        if( null !== ( $screen = get_current_screen() ) && 'edit-category' !== $screen->id ) {
            return;
        }
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_script( 'wp-color-picker' );
    }
endif;
add_action( 'admin_enqueue_scripts', 'pxtr_category_js' );

if(!function_exists('pxtr_colorpicker_init_inline')):
    function pxtr_colorpicker_init_inline() {
        if( null !== ( $screen = get_current_screen() ) && 'edit-category' !== $screen->id ) {
            return;
        }
        wp_enqueue_script( 'admin-script', 
            PXTR_DIR_URL .('assets/js/admin.js'), 
            array( 'jquery' ), 
            PXTR_VERSION,
            true
        );
    }
endif;
add_action( 'admin_print_scripts', 'pxtr_colorpicker_init_inline', 999 );

/*Category add form fields*/
if(!function_exists('pxtr_add_category_fields')):
    function pxtr_add_category_fields() {
        ?>
        <div class="form-field term-color-wrap">
            <label for="term-colorpicker"><?php esc_html_e('Category Color', 'post-extra'); ?></label>
            <input name="category_color" class="colorpicker" id="term-colorpicker" />
            <p><?php esc_html_e('Select color for this category that will be displayed on the front end on many sections.','post-extra');?></p>
        </div>
        <?php
    }
endif;
add_action( 'category_add_form_fields', 'pxtr_add_category_fields'  );

/*Category edit form fields*/
if(!function_exists('pxtr_edit_category_fields')):
    function pxtr_edit_category_fields($term) {
        $color = get_term_meta( $term->term_id, 'category_color', true );
        wp_nonce_field(basename(__FILE__), " post-extra-category-color-nonce");
        ?>
        <tr class="form-field term-color-wrap">
            <th scope="row"><label for="term-colorpicker"><?php esc_html_e( 'Category Color', 'post-extra' ); ?></label></th>
            <td>
                <input name="category_color" value="<?php echo esc_attr($color); ?>" class="colorpicker" id="term-colorpicker" />
                <p class="description"><?php esc_html_e('Select color for this category that will be displayed on the front end on many sections.','post-extra');?></p>
            </td>
        </tr>
        <?php
    }
endif;
add_action( 'category_edit_form_fields', 'pxtr_edit_category_fields' , 10 );

/*Save Category fields*/
if(!function_exists('pxtr_save_category_fields')):
    function pxtr_save_category_fields($term_id) {
        if ( ! isset( $_POST['post-extra-category-color-nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['post-extra-category-color-nonce'] ) ), basename(__FILE__) ) ) {
            return $term_id;
        }
        if ( isset( $_POST['category_color'] ) && ! empty( $_POST['category_color']) ) {
            update_term_meta( $term_id, 'category_color', sanitize_hex_color( wp_unslash( $_POST['category_color'] ) ) );
        }else{
            delete_term_meta( $term_id, 'category_color' );
        }
    }
endif;
add_action( 'created_category', 'pxtr_save_category_fields' , 10, 3 );
add_action( 'edited_category', 'pxtr_save_category_fields' , 10, 3 );