<?php 
/**
 * Callback function that renders the single post title block on the front-end
 */
function pxtr_single_post_navigation_render_callback($attributes) {
    $post_id = get_the_ID();
    $post = get_post($post_id);
    if ( ! $post ) {
        return;
    }
		
    $left_icon = $attributes['navigationIcons'].'left';
    $right_icon = $attributes['navigationIcons'].'right';

    $wp_query = new \WP_Query(array('p' => $post_id)); // Create a new query for the single post
    $args = array(
        'prev_text' => '<i class="'.esc_attr($left_icon).'"></i> %title ',
        'next_text' => ' %title <i class="'.esc_attr($right_icon).'"></i>',
    );
    if($attributes['navigationSameTerm'] === true){
        $args['in_same_term'] = true;
    }else{ 
        $args['in_same_term'] = false;
    }
    
    $prev_post = get_previous_post();
    $next_post = get_next_post();
    
    $classes = '';
    if ($next_post && !($prev_post)) {
        $classes = ' only-next ';
    }

    $i = ":100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic";
    $navigationTextTypography = isset($attributes['navigationTextTypography']['fontFamily']['value']) ? $attributes['navigationTextTypography']['fontFamily']['value'] : '';
	$navigationTextTypography = preg_replace('/\s+/', '+', $navigationTextTypography);
    $navigationTextHoverTypography = isset($attributes['navigationTextHoverTypography']['fontFamily']['value']) ? $attributes['navigationTextHoverTypography']['fontFamily']['value'] : '';
	$navigationTextHoverTypography = preg_replace('/\s+/', '+', $navigationTextHoverTypography);

    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($navigationTextTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($navigationTextTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($navigationTextHoverTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($navigationTextHoverTypography) . esc_attr($i)?>");
        <?php } ?>

        <?php          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-links",
                    'type' => [
                        "justify-content" => $attributes['navigationAlignment'],
                    ],
                ]));  

                /* navigation area */       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .post-navigation",
                    'type' => [
                        "dual-color" => $attributes['navigationAreaBgColor'],
                        "border" => $attributes['navigationAreaBorderType'],
                        "border-radius" => $attributes['navigationAreaBorderRadius']['desktop'],
                        "padding" => $attributes['navigationAreaPadding']['desktop'],
                        "margin" => $attributes['navigationAreaMargin']['desktop'],
                        "box-shadow" => $attributes['navigationAreaShadow'],
                    ],
                ]));       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .post-navigation:hover",
                    'type' => [
                        "dual-color" => $attributes['navigationAreaHoverBgColor'],
                        "border" => $attributes['navigationAreaHoverBorderType'],
                        "border-radius" => $attributes['navigationAreaHoverBorderRadius']['desktop'],
                        "padding" => $attributes['navigationAreaHoverPadding']['desktop'],
                        "margin" => $attributes['navigationAreaHoverMargin']['desktop'],
                        "box-shadow" => $attributes['navigationAreaHoverShadow'],
                    ],
                ])); 

                /* navigation icon */  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a i, .pxtr-block-container-{$attributes['yourId']} .nav-next a i",
                    'type' => [
                        "color" => $attributes['navigationIconColor'],
                        "background-color" => $attributes['navigationIconBgColor'],
                        "font-size" => $attributes['navigationIconSize']['desktop']['val'].$attributes['navigationIconSize']['desktop']['unit'],
                        "border" => $attributes['navigationIconBorderType'],
                        "border-radius" => $attributes['navigationIconBorderRadius']['desktop'],
                        "padding" => $attributes['navigationIconPadding']['desktop'],
                        "box-shadow" => $attributes['navigationIconShadow'],

                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a, .pxtr-block-container-{$attributes['yourId']} .nav-next a",
                    'type' => [
                        "gap" => $attributes['navigationIconSpacing']['desktop']['val'].$attributes['navigationIconSpacing']['desktop']['unit'],
                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a:hover, .pxtr-block-container-{$attributes['yourId']} .nav-next a:hover",
                    'type' => [
                        "gap" => $attributes['navigationIconHoverSpacing']['desktop']['val'].$attributes['navigationIconHoverSpacing']['desktop']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a:hover i, .pxtr-block-container-{$attributes['yourId']} .nav-next a:hover i",
                    'type' => [
                        "color" => $attributes['navigationIconHoverColor'],
                        "background-color" => $attributes['navigationIconHoverBgColor'],
                        "font-size" => $attributes['navigationIconHoverSize']['desktop']['val'].$attributes['navigationIconHoverSize']['desktop']['unit'],
                        "border" => $attributes['navigationIconHoverBorderType'],
                        "border-radius" => $attributes['navigationIconHoverBorderRadius']['desktop'],
                        "padding" => $attributes['navigationIconHoverPadding']['desktop'],
                        "box-shadow" => $attributes['navigationIconHoverShadow'],

                    ],
                ]));  
                /* navigation link */  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a, .pxtr-block-container-{$attributes['yourId']} .nav-next a",
                    'type' => [
                        "color" => $attributes['navigationTextColor'],
                        "typography" => $attributes['navigationTextTypography'],
                        "margin" => $attributes['navigationTextMargin']['desktop'],


                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a:hover, .pxtr-block-container-{$attributes['yourId']} .nav-next a:hover",
                    'type' => [
                        "color" => $attributes['navigationTextHoverColor'],
                        "typography" => $attributes['navigationTextHoverTypography'],
                        "margin" => $attributes['navigationTextHoverMargin']['desktop'],


                    ],
                ]));

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-navigation-wrapper",
                    'type' => [
                        "margin" => $attributes['advMargin']['desktop'],
                        "padding" => $attributes['advPadding']['desktop'],
                        "z-index" => $attributes['advZindex'],
                    ],
                ]));
        ?>
        @media all and (max-width: 1024px){ 
            <?php 

                /* navigation area */       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .post-navigation",
                    'type' => [
                        "border-width" => $attributes['navigationAreaBorderType']['width']['tablet'],
                        "border-radius" => $attributes['navigationAreaBorderRadius']['tablet'],
                        "padding" => $attributes['navigationAreaPadding']['tablet'],
                        "margin" => $attributes['navigationAreaMargin']['tablet'],
                    ],
                ]));       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .post-navigation:hover",
                    'type' => [
                        "border-width" => $attributes['navigationAreaHoverBorderType']['width']['tablet'],
                        "border-radius" => $attributes['navigationAreaHoverBorderRadius']['tablet'],
                        "padding" => $attributes['navigationAreaHoverPadding']['tablet'],
                        "margin" => $attributes['navigationAreaHoverMargin']['tablet'],
                    ],
                ]));  

                /* navigation icon */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}  .nav-previous a i, .pxtr-block-container-{$attributes['yourId']}  .nav-next a i",
                    'type' => [
                        "font-size" => $attributes['navigationIconSize']['tablet']['val'].$attributes['navigationIconSize']['tablet']['unit'],
                        "border-width" => $attributes['navigationIconBorderType']['width']['tablet'],
                        "border-radius" => $attributes['navigationIconBorderRadius']['tablet'],
                        "padding" => $attributes['navigationIconPadding']['tablet'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a, .pxtr-block-container-{$attributes['yourId']} .nav-next a",
                    'type' => [
                        "gap" => $attributes['navigationIconSpacing']['tablet']['val'].$attributes['navigationIconSpacing']['tablet']['unit'],
                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a:hover, .pxtr-block-container-{$attributes['yourId']} .nav-next a:hover",
                    'type' => [
                        "gap" => $attributes['navigationIconHoverSpacing']['tablet']['val'].$attributes['navigationIconHoverSpacing']['tablet']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}  .nav-previous a:hover i, .pxtr-block-container-{$attributes['yourId']}  .nav-next a:hover i",
                    'type' => [
                        "font-size" => $attributes['navigationIconHoverSize']['tablet']['val'].$attributes['navigationIconHoverSize']['tablet']['unit'],
                        "border-width" => $attributes['navigationIconHoverBorderType']['width']['tablet'],
                        "border-radius" => $attributes['navigationIconHoverBorderRadius']['tablet'],
                        "padding" => $attributes['navigationIconHoverPadding']['tablet'],
                    ],
                ])); 

                /* navigation link */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a, .pxtr-block-container-{$attributes['yourId']} .nav-next a",
                    'type' => [
                        "font-size" => $attributes['navigationTextTypography']['fontSize']['tablet']['val'].$attributes['navigationTextTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['navigationTextTypography']['letterSpacing']['tablet']['val'].$attributes['navigationTextTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['navigationTextTypography']['wordSpacing']['tablet']['val'].$attributes['navigationTextTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['navigationTextTypography']['lineHeight']['tablet']['val'].$attributes['navigationTextTypography']['lineHeight']['tablet']['unit'],
                        "margin" => $attributes['navigationTextMargin']['tablet'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a:hover, .pxtr-block-container-{$attributes['yourId']} .nav-next a:hover",
                    'type' => [
                        "font-size" => $attributes['navigationTextHoverTypography']['fontSize']['tablet']['val'].$attributes['navigationTextHoverTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['navigationTextHoverTypography']['letterSpacing']['tablet']['val'].$attributes['navigationTextHoverTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['navigationTextHoverTypography']['wordSpacing']['tablet']['val'].$attributes['navigationTextHoverTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['navigationTextHoverTypography']['lineHeight']['tablet']['val'].$attributes['navigationTextHoverTypography']['lineHeight']['tablet']['unit'],
                        "margin" => $attributes['navigationTextHoverMargin']['tablet'],
                    ],
                ])); 

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-navigation-wrapper",
                    'type' => [
                        "margin" => $attributes['advMargin']['tablet'],
                        "padding" => $attributes['advPadding']['tablet'],
                    ],
                ])); 
            ?>
        }
        @media all and (max-width: 767px) {
            <?php 

                /* navigation area */       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .post-navigation",
                    'type' => [
                        "border-width" => $attributes['navigationAreaBorderType']['width']['mobile'],
                        "border-radius" => $attributes['navigationAreaBorderRadius']['mobile'],
                        "padding" => $attributes['navigationAreaPadding']['mobile'],
                        "margin" => $attributes['navigationAreaMargin']['mobile'],
                    ],
                ]));       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .post-navigation:hover",
                    'type' => [
                        "border-width" => $attributes['navigationAreaHoverBorderType']['width']['mobile'],
                        "border-radius" => $attributes['navigationAreaHoverBorderRadius']['mobile'],
                        "padding" => $attributes['navigationAreaHoverPadding']['mobile'],
                        "margin" => $attributes['navigationAreaHoverMargin']['mobile'],
                    ],
                ]));  

                /* navigation icon */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}  .nav-previous a i, .pxtr-block-container-{$attributes['yourId']}  .nav-next a i",
                    'type' => [
                        "font-size" => $attributes['navigationIconSize']['mobile']['val'].$attributes['navigationIconSize']['mobile']['unit'],
                        "border-width" => $attributes['navigationIconBorderType']['width']['mobile'],
                        "border-radius" => $attributes['navigationIconBorderRadius']['mobile'],
                        "padding" => $attributes['navigationIconPadding']['mobile'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a, .pxtr-block-container-{$attributes['yourId']} .nav-next a",
                    'type' => [
                        "gap" => $attributes['navigationIconSpacing']['mobile']['val'].$attributes['navigationIconSpacing']['mobile']['unit'],
                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a:hover, .pxtr-block-container-{$attributes['yourId']} .nav-next a:hover",
                    'type' => [
                        "gap" => $attributes['navigationIconHoverSpacing']['mobile']['val'].$attributes['navigationIconHoverSpacing']['mobile']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}  .nav-previous a:hover i, .pxtr-block-container-{$attributes['yourId']}  .nav-next a:hover i",
                    'type' => [
                        "font-size" => $attributes['navigationIconHoverSize']['mobile']['val'].$attributes['navigationIconHoverSize']['mobile']['unit'],
                        "border-width" => $attributes['navigationIconHoverBorderType']['width']['mobile'],
                        "border-radius" => $attributes['navigationIconHoverBorderRadius']['mobile'],
                        "padding" => $attributes['navigationIconHoverPadding']['mobile'],
                    ],
                ])); 

                /* navigation link */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a, .pxtr-block-container-{$attributes['yourId']} .nav-next a",
                    'type' => [
                        "font-size" => $attributes['navigationTextTypography']['fontSize']['mobile']['val'].$attributes['navigationTextTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['navigationTextTypography']['letterSpacing']['mobile']['val'].$attributes['navigationTextTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['navigationTextTypography']['wordSpacing']['mobile']['val'].$attributes['navigationTextTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['navigationTextTypography']['lineHeight']['mobile']['val'].$attributes['navigationTextTypography']['lineHeight']['mobile']['unit'],
                        "margin" => $attributes['navigationTextMargin']['mobile'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .nav-previous a:hover, .pxtr-block-container-{$attributes['yourId']} .nav-next a:hover",
                    'type' => [
                        "font-size" => $attributes['navigationTextHoverTypography']['fontSize']['mobile']['val'].$attributes['navigationTextHoverTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['navigationTextHoverTypography']['letterSpacing']['mobile']['val'].$attributes['navigationTextHoverTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['navigationTextHoverTypography']['wordSpacing']['mobile']['val'].$attributes['navigationTextHoverTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['navigationTextHoverTypography']['lineHeight']['mobile']['val'].$attributes['navigationTextHoverTypography']['lineHeight']['mobile']['unit'],
                        "margin" => $attributes['navigationTextHoverMargin']['mobile'],
                    ],
                ])); 

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-navigation-wrapper",
                    'type' => [
                        "padding" => $attributes['advPadding']['mobile'],
                        "margin" => $attributes['advMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".wp-block .pxtr-block-container-{$attributes['yourId']}.hidden-mobile",
                    'type' => [
                        "display" =>"block",
                        "opacity" => "0.5",
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.hidden-mobile",
                    'type' => [
                        "display" =>"block",
                    ],
                ]));
            ?>
        }
        @media screen and (min-width: 1024px){
            <?php
                echo esc_attr(compileStyle([
                    'selector' => ".wp-block .pxtr-block-container-{$attributes['yourId']}.hidden-desktop",
                    'type' => [
                        "display" =>"block",
                        "opacity" => "0.5",
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.hidden-desktop",
                    'type' => [
                        "display" =>"block",
                    ],
                ]));
            ?>
        }
        @media screen and (max-width: 1024px) and (min-width: 767px){
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".wp-block .pxtr-block-container-{$attributes['yourId']}.hidden-tablet",
                    'type' => [
                        "display" =>"block",
                        "opacity" => "0.5",
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.hidden-tablet",
                    'type' => [
                        "display" =>"block",
                    ],
                ]));
            ?>
        }
    </style> <?php
    if($post_id !== "") { ?>				
        <div class="pxtr-single-post-navigation-wrapper <?php  echo esc_attr($classes); ?> pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
            <div class="pxtr-single-post-navigation pxtr-single-post-navigation-<?php echo esc_attr( $attributes['yourId'] ); ?> ">
                <?php 
                    // Display the post navigation for the single post
                    if ($wp_query->have_posts()) {
                        while ($wp_query->have_posts()) {
                            $wp_query->the_post();
                            the_post_navigation( $args );
                            wp_link_pages(array(
                                    'before' => '<div class="single-nav-links">',
                                    'after' => '</div>',
                            ));
                        }
                    }
                    // Reset the custom query
                    wp_reset_postdata(); 
                ?>
            </div>
        </div>
        <?php
    }

    return ob_get_clean();
}
