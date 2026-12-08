<?php 
/**
 * Callback function that renders the single post title block on the front-end
 */
function pxtr_single_post_content_render_callback($attributes) {

    $i = ":100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic";
    $textTypography = isset($attributes['textTypography']['fontFamily']['value']) ? $attributes['textTypography']['fontFamily']['value'] : '';
	$textTypography = preg_replace('/\s+/', '+', $textTypography);
    $headingTypography = isset($attributes['headingTypography']['fontFamily']['value']) ? $attributes['headingTypography']['fontFamily']['value'] : '';
	$headingTypography = preg_replace('/\s+/', '+', $headingTypography);
    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($textTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($textTypography) . esc_attr($i)?>");
        <?php } 
            if (!empty($headingTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($headingTypography) . esc_attr($i)?>");
        <?php } ?>

        <?php          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content",
                    'type' => [
                        "text-align" => $attributes['textAlignment']['desktop'],
                        "margin" => $attributes['textMargin']['desktop'],
                    ],
                ]));       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content p, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content a",
                    'type' => [
                        "color" => $attributes['textColor'],
                        "typography" => $attributes['textTypography'],
                    ],
                ]));       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content a",
                    'type' => [
                        "color" => $attributes['linkColor'],
                    ],
                ]));       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content a:hover",
                    'type' => [
                        "color" => $attributes['linkHoverColor'],
                    ],
                ]));       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h1, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h2, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h3, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h4, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h5, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h6",
                    'type' => [
                        "color" => $attributes['headingColor'],
                        "typography" => $attributes['headingTypography'],
                    ],
                ]));      
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h1",
                    'type' => [
                        "font-size" => $attributes['heading1Fontsize']['desktop']['val'].$attributes['heading1Fontsize']['desktop']['unit'],
                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h2",
                    'type' => [
                        "font-size" => $attributes['heading2Fontsize']['desktop']['val'].$attributes['heading2Fontsize']['desktop']['unit'],
                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h3",
                    'type' => [
                        "font-size" => $attributes['heading3Fontsize']['desktop']['val'].$attributes['heading3Fontsize']['desktop']['unit'],
                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h4",
                    'type' => [
                        "font-size" => $attributes['heading4Fontsize']['desktop']['val'].$attributes['heading4Fontsize']['desktop']['unit'],
                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h5",
                    'type' => [
                        "font-size" => $attributes['heading5Fontsize']['desktop']['val'].$attributes['heading5Fontsize']['desktop']['unit'],
                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h6",
                    'type' => [
                        "font-size" => $attributes['heading6Fontsize']['desktop']['val'].$attributes['heading6Fontsize']['desktop']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-title-wrapper",
                    'type' => [
                        "margin" => $attributes['advMargin']['desktop'],
                        "padding" => $attributes['advPadding']['desktop'],
                        "z-index" => $attributes['advZindex'],
                    ],
                ]));
        ?>
        @media all and (max-width: 1024px){ 
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content",
                    'type' => [
                        "text-align" => $attributes['textAlignment']['tablet'],
                        "margin" => $attributes['textMargin']['tablet'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content p, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content a",
                    'type' => [
                        "font-size" => $attributes['textTypography']['fontSize']['tablet']['val'].$attributes['textTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['textTypography']['letterSpacing']['tablet']['val'].$attributes['textTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['textTypography']['wordSpacing']['tablet']['val'].$attributes['textTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['textTypography']['lineHeight']['tablet']['val'].$attributes['textTypography']['lineHeight']['tablet']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h1, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h2, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h3, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h4, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h5, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h6",
                    'type' => [
                        "letter-spacing" => $attributes['headingTypography']['letterSpacing']['tablet']['val'].$attributes['headingTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['headingTypography']['wordSpacing']['tablet']['val'].$attributes['headingTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['headingTypography']['lineHeight']['tablet']['val'].$attributes['headingTypography']['lineHeight']['tablet']['unit'],
                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h1",
                    'type' => [
                        "font-size" => $attributes['heading1Fontsize']['tablet']['val'].$attributes['heading1Fontsize']['tablet']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h2",
                    'type' => [
                        "font-size" => $attributes['heading2Fontsize']['tablet']['val'].$attributes['heading2Fontsize']['tablet']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h3",
                    'type' => [
                        "font-size" => $attributes['heading3Fontsize']['tablet']['val'].$attributes['heading3Fontsize']['tablet']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h4",
                    'type' => [
                        "font-size" => $attributes['heading4Fontsize']['tablet']['val'].$attributes['heading4Fontsize']['tablet']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h5",
                    'type' => [
                        "font-size" => $attributes['heading5Fontsize']['tablet']['val'].$attributes['heading5Fontsize']['tablet']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h6",
                    'type' => [
                        "font-size" => $attributes['heading6Fontsize']['tablet']['val'].$attributes['heading6Fontsize']['tablet']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-title-wrapper",
                    'type' => [
                        "margin" => $attributes['advMargin']['tablet'],
                        "padding" => $attributes['advPadding']['tablet'],
                    ],
                ])); 
            ?>
        }
        @media all and (max-width: 767px) {
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content",
                    'type' => [
                        "text-align" => $attributes['textAlignment']['mobile'],
                        "margin" => $attributes['textMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content, 
                            .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content p, 
                            .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content a",
                    'type' => [
                        "font-size" => $attributes['textTypography']['fontSize']['mobile']['val'].$attributes['textTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['textTypography']['letterSpacing']['mobile']['val'].$attributes['textTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['textTypography']['wordSpacing']['mobile']['val'].$attributes['textTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['textTypography']['lineHeight']['mobile']['val'].$attributes['textTypography']['lineHeight']['mobile']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h1, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h2, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h3, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h4, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h5, 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h6",
                    'type' => [
                        "letter-spacing" => $attributes['headingTypography']['letterSpacing']['mobile']['val'].$attributes['headingTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['headingTypography']['wordSpacing']['mobile']['val'].$attributes['headingTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['headingTypography']['lineHeight']['mobile']['val'].$attributes['headingTypography']['lineHeight']['mobile']['unit'],
                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h1",
                    'type' => [
                        "font-size" => $attributes['heading1Fontsize']['mobile']['val'].$attributes['heading1Fontsize']['mobile']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h2",
                    'type' => [
                        "font-size" => $attributes['heading2Fontsize']['mobile']['val'].$attributes['heading2Fontsize']['mobile']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h3",
                    'type' => [
                        "font-size" => $attributes['heading3Fontsize']['mobile']['val'].$attributes['heading3Fontsize']['mobile']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h4",
                    'type' => [
                        "font-size" => $attributes['heading4Fontsize']['mobile']['val'].$attributes['heading4Fontsize']['mobile']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h5",
                    'type' => [
                        "font-size" => $attributes['heading5Fontsize']['mobile']['val'].$attributes['heading5Fontsize']['mobile']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-content h6",
                    'type' => [
                        "font-size" => $attributes['heading6Fontsize']['mobile']['val'].$attributes['heading6Fontsize']['mobile']['unit'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-title-wrapper",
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
    </style>
    <div class="pxtr-single-post-content-wrapper pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-single-post-content pxtr-single-post-content-<?php echo esc_attr( $attributes['yourId'] ); ?> ">
            <?php 
                $post_content = get_the_content();
                $post_type = get_post_type();
                if ($post_type != 'pxtr_site_builder' && $post_type != 'revision') { // premade used for ultp.wpxpo.com
                    $post_content = apply_filters('the_content', $post_content);
                    $post_content = str_replace(']]>', ']]&gt;', $post_content);
                }
                if ($post_content) {
                    echo wp_kses_post($post_content);
                 }
            ?>
        </div>
    </div>
    <?php

    return ob_get_clean();
}
