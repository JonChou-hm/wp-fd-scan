<?php
/**
 * @package tcgb Blocks
 * Blocks Loader
 */

// Exit if accessed directly.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Blocks Loader Class
 */
class TCGB_BLOCKS_LOADER {

    /**
     * Constructor
     */
    public function __construct() {
        
         // Register Blocks
        add_action( 'init', [ $this, 'register_blocks' ] );
        
        //Register Block Category
        if ( version_compare(TCGB_WP_VERSION, '5.8', '>=' ) ) {
            add_filter( 'block_categories_all', [ $this, 'register_testimonial_block_category' ], 99999, 2 );
        } else {
            add_filter( 'block_categories', [ $this, 'register_testimonial_block_category' ], 99999, 2 );
        }

        // Enqueue Inline style on render block
        add_filter( 'render_block', [ $this, 'generate_inline_style_on_render_block' ], 10, 2 );

        // enqueue editor assets
        add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_assets' ] );

        // enqueue assets for frontend
        add_action( 'enqueue_block_assets', [ $this, 'tcgb_enqueue_assets' ] );

    }

    /**
     * Enqueue Editor Assets
     */
    public function enqueue_editor_assets(){
        wp_enqueue_script(
            'tcgb-blocks-global-js',
           TCGB_ADMIN_URL . './dist/global.js',
            [],
           TCGB_VERSION,
            true
        );
    }

    public function tcgb_enqueue_assets(){
        wp_enqueue_style( 'tcgb-testimonial-swiper',TCGB_ADMIN_URL . './includes/assets/css/swiper.min.css', [], '12.0.3', 'all');
        wp_enqueue_script( 'tcgb-testimonial-swiper-script',TCGB_ADMIN_URL . './includes/assets/js/swiper.min.js', [], '12.0.3', true);
        wp_enqueue_script( 'tcgb-testimonial-main-script',TCGB_ADMIN_URL . './includes/assets/js/main.js', [],TCGB_VERSION, true);
    }

    /**
     * Blocks Category
     */
    public function register_testimonial_block_category( $categories, $post ) {
        return array_merge(
            [
                [
                    'slug' => 'tcgb-testimonial-blocks',
                    'title' => __( 'Testimonial Carousel Grid Blocks', 'naz-testimonial-carousel-grid' )
                ],
            ],
            $categories
        );
    }

    /**
     * Load Blocks
     */

    public function register_blocks() {
        // Load block definitions
        require_once TCGB_DIR_PATH . './includes/blocks/blocks.php';
        // Register Blocks
        foreach ($tcgb_testimonial_blocks as $block) {
                // List of dynamic blocks requiring render callbacks
                $dynamic_blocks = [
                     'testimonial'
                ];
                // Check if the block is dynamic and requires a render callback
                if (in_array($block['name'], $dynamic_blocks)) {
                    
                    // Register dynamic blocks
                    register_block_type(
                       TCGB_DIR_PATH . 'build/blocks/' . $block['name'],
                        [
                            'render_callback' => [$this, 'tcgb_testimonial_block_render_callback'],
                            ]
                        );
                    }
                }
            }
            
        public function tcgb_testimonial_block_render_callback($attributes, $content, $block) {
            $block_name = $block->name;
            if ($block_name === 'tcgb/testimonial') {
                require_once plugin_dir_path(__FILE__) . '../src/blocks/testimonial/tcgb-testimonial-render.php';
                return tcgb_testimonial_render_content($attributes, $content);
            } 
            return '';
        }


    /**
     * Register Inline Style
     */
    function generate_inline_style_on_render_block($block_content, $block ) {

        if (isset($block['blockName']) && str_contains($block['blockName'], 'tcgb/')) {
            if (isset($block['attrs']['blockStyle'])) {

                $style = $block['attrs']['blockStyle'];
                $handle = isset( $block['attrs']['uniqueId'] ) ? $block['attrs']['uniqueId'] : 'naz-testimonial-carousel-grid';

                // convert style array to string
                if ( is_array($style) ) {
                    $style = implode(' ', $style);
                }

                // minify style to remove extra space
                $style = preg_replace( '/\s+/', ' ', $style );

                wp_register_style(
                    $handle,
                    false,
                    [],
                   TCGB_VERSION
                );
                wp_enqueue_style( $handle );
                wp_add_inline_style( $handle, $style );

            }
        }
        return $block_content;
    }

}

new TCGB_BLOCKS_LOADER();