<?php
namespace PISOL\AAOT\ADMIN;

/**
 * Manages columns for the Order Tags custom post type
 */
class Order_Tags_Columns {

    /**
     * The single instance of this class
     *
     * @var Order_Tags_Columns
     */
    private static $instance = null;

    /**
     * Main instance
     *
     * @return Order_Tags_Columns
     */
    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    public function __construct() {
        // Add columns to the Order Tags post type table
        add_filter( 'manage_edit-pisol_aaot_tags_columns', array( $this, 'add_columns' ) );
        
        // Render custom column content
        add_action( 'manage_pisol_aaot_tags_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
    }

    /**
     * Add custom columns to the Order Tags table
     *
     * @param array $columns Existing columns
     * @return array Modified columns
     */
    public function add_columns( $columns ) {
        // Add the tag color column after the title
        $new_columns = array();
        foreach ( $columns as $key => $value ) {
            $new_columns[ $key ] = $value;
            if ( 'title' === $key ) {
                $new_columns['tag_color'] = __( 'Tag Color', 'auto-assign-order-tags-for-woocommerce' );
            }
        }
        return $new_columns;
    }

    /**
     * Render custom column content
     *
     * @param string $column Column name
     * @param int    $post_id Post ID
     */
    public function render_column( $column, $post_id ) {
        if ( 'tag_color' === $column ) {
            $tag_color = get_post_meta( $post_id, '_pisol_aaot_tag_color', true );
            
            if ( ! empty( $tag_color ) ) {
                // Display color swatch with color value
                printf(
                    '<span class="pisol-aaot-color-swatch" style="display:inline-block; width:30px; height:30px; background-color:%s; border:1px solid #ccc; border-radius:3px; vertical-align:middle; margin-right:8px;"></span><code>%s</code>',
                    esc_attr( $tag_color ),
                    esc_html( $tag_color )
                );
            } else {
                echo '<span style="color:#999;">—</span>';
            }
        }
    }
}
