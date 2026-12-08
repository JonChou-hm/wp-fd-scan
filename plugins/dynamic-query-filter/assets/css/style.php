<?php 
 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
?>
<style>
        
            .post-container{
                border: <?php echo esc_attr($border_width); ?> <?php echo esc_attr($border_style); ?><?php echo esc_attr($border_color); ?> !important;
                border-radius: <?php echo esc_attr($border_radius); ?> !important;
                
            }
            .post-title .class-name{
                color: <?php echo esc_attr($text_color); ?>!important;

            }
            

            .link-class-name {
                color: <?php echo esc_attr($post_list_color); ?> !important;
            }

            .link-class-name:hover {
                color: <?php echo esc_attr($post_list_hover_color); ?> !important;
            }

           


    </style>