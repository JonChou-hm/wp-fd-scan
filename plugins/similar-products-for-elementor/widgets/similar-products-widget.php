<?php

class Similar_Products_Elementor_Widget extends \Elementor\Widget_Base {

    public function get_name() {
        return 'similar_products';
    }

    public function get_title() {
        return __( ' Similar Products', 'similar-products-for-elementor' );
    }

    public function get_icon() {
        return 'eicon-products';
    }

    public function get_categories() {
        return [ 'general' ];
    }

    protected function register_controls() {
        $this->start_controls_section(
            'content_section',
            [
                'label' => __( 'Similar Product', 'similar-products-for-elementor' ),
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'product_count',
            [
                'label' => __( 'Products per page', 'similar-products-for-elementor' ),
                'type' => \Elementor\Controls_Manager::NUMBER,
                'default' => 4,
            ]
        );

        // Columns (for grid)
        $this->add_control(
            'columns',
            [
                'label' => __( 'Columns', 'similar-products-for-elementor' ),
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => 4,
                'options' => [
                    2 => __( '2 Columns', 'similar-products-for-elementor' ),
                    3 => __( '3 Columns', 'similar-products-for-elementor' ),
                    4 => __( '4 Columns', 'similar-products-for-elementor' ),
                ],
            ]
        );

        $this->add_control(
            'layout',
            [
                'label' => __( 'Layout Options', 'similar-products-for-elementor' ),
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => [
                    'grid' => __( 'Grid', 'similar-products-for-elementor' ),
                    'list' => __( 'List', 'similar-products-for-elementor' ),
                ],
                'default' => 'grid',
            ]
        );

        $this->add_control(
            'sorting_by',
            [
                'label' => __( 'Product Sorting', 'similar-products-for-elementor' ),
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => [
                    'date' => __( 'Date', 'similar-products-for-elementor' ),
                    'title' => __( 'Title', 'similar-products-for-elementor' ),
                    'price' => __( 'Price', 'similar-products-for-elementor' ),
                    'popularity' => __( 'Popularity', 'similar-products-for-elementor' ),
                    'rating' => __( 'Rating', 'similar-products-for-elementor' ),
                    'rand' => __( 'Random', 'similar-products-for-elementor' ),  
                    'menu_order' => __( 'Menu Order', 'similar-products-for-elementor' ),                  
                ],
                'default' => 'date',
            ]
        );

        $this->add_control(
            'sorting',
            [
                'label' => __( 'Order', 'similar-products-for-elementor' ),
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => [
                    'asc' => __( 'ASC', 'similar-products-for-elementor' ),
                    'desc' => __( 'DESC', 'similar-products-for-elementor' ),                    
                ],
                'default' => 'asc',
            ]
        );

        // $this->add_control(
        //     'show_image',
        //     [
        //         'label' => __( 'Display Product Image', 'similar-products-for-elementor' ),
        //         'type' => \Elementor\Controls_Manager::SWITCHER,
        //         'default' => 'yes',
        //     ]
        // );

        $this->add_control(
            'show_price',
            [
                'label' => __( 'Display Price', 'similar-products-for-elementor' ),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'default' => 'yes',
            ]
        );

        $this->add_control(
            'show_add_to_cart',
            [
                'label' => __( 'Display Add to Cart Button', 'similar-products-for-elementor' ),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'default' => 'yes',
            ]
        );

        $this->end_controls_section();
    }

    protected function render() {
        global $post;
        if ( ! $post ) {
            return;
        }

        $settings = $this->get_settings_for_display();
        $product = wc_get_product( $post->ID );
        if ( ! $product ) {
            return;
        }

        $terms = wp_get_post_terms( $product->get_id(), 'product_cat' );
        if ( empty( $terms ) || is_wp_error( $terms ) ) {
            return;
        }

        $term_ids = wp_list_pluck( $terms, 'term_id' );

        $args = [
            'post_type' => 'product',
            'posts_per_page' => $settings['product_count'],
            'post__not_in' => [ $product->get_id() ],
            'tax_query' => [
                [
                    'taxonomy' => 'product_cat',
                    'field' => 'term_id',
                    'terms' => $term_ids,
                    'operator' => 'IN',
                ],
            ],
            'orderby' => $settings['sorting_by'],
            'order' => $settings['sorting'],
        ];

        $similar_products = new WP_Query( $args );

        if ( $similar_products->have_posts() ) {
            // Add custom CSS for ul.similar-products based on layout option
            // Dynamic CSS based on column settings
            $columns = $settings['columns'];
            $layout = $settings['layout'];

            // Add grid or list class
            $grid_class = $layout === 'list' ? 'list' : 'grid';
            $column_class = 'columns-' . $columns; // Add dynamic column class

          
            // echo '<ul class="similar-products ' . esc_attr( $layout_class ) . '">';
            echo '<ul class="similar-products ' . esc_attr( $grid_class ) . ' ' . esc_attr( $column_class ) . '">';
            while ( $similar_products->have_posts() ) {
                $similar_products->the_post();
                $similar_product = wc_get_product( get_the_ID() );
                
                echo '<li class="similar-product-item">';                
                
                echo '<div class="similar-product-image"><a href="' . esc_url(get_the_permalink()) . '">' . wp_kses_post(woocommerce_get_product_thumbnail()) . '</a>';
                

                // Display product title
                echo '<div class="similar-product-info"><h4 class="wp-product-title"><a href="' . esc_url(get_the_permalink()) . '">' . esc_html(get_the_title()) . '</a></h4>';
               
                echo '<div class="similar-product-rating-price">';
                               
                // Display price
                if ( 'yes' === $settings['show_price'] ) {
                    echo '<p>' . wp_kses_post($similar_product->get_price_html()) . '</p>';
                }

                // Display product rating 
                if ( $similar_product->get_average_rating() ) {
                    echo wp_kses_post(wc_get_rating_html( $similar_product->get_average_rating() ));
                }

                echo '</div>';

                // Display "Add to Cart" button
                if ( 'yes' === $settings['show_add_to_cart'] ) {
                    woocommerce_template_loop_add_to_cart();
                }
                echo '</div>';

                echo '</li>';
            }
            echo '</ul>';

            wp_reset_postdata();
        }

    }
}

