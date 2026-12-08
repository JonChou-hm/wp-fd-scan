<?php 
/**
 * Callback function that renders the single post img block on the front-end
 */
function pxtr_single_post_img_render_callback($attributes) {
    
    $post_id = get_the_ID();
    $post = get_post($post_id);
    if ( ! $post ) {
        return;
    }
    
	$size = $attributes['imgResulation'];
    
    // Custom loop
    ob_start();
    ?>
	<style>
        <?php          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-img",
                    'type' => [
                        "text-align" => $attributes['imgAlignment']['desktop'],
                        "margin" => $attributes['imgMargin']['desktop'],
                    ],
                ]));       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-img img",
                    'type' => [
                        "width" => $attributes['imgWidth']['desktop']['val'].$attributes['imgWidth']['desktop']['unit'],
                        "max-width" => $attributes['imgMaxWidth']['desktop']['val'].$attributes['imgMaxWidth']['desktop']['unit'],
                        "height" => $attributes['imgHeight']['desktop']['val'].$attributes['imgHeight']['desktop']['unit'],
                        "opacity" => $attributes['imgOpacity'],
                        "border" => $attributes['imgBorderType'],
                        "border-radius" => $attributes['imgBorderRadius']['desktop'],
                        "box-shadow" => $attributes['imgShadow'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-img-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-img",
                    'type' => [
                        "text-align" => $attributes['imgAlignment']['tablet'],
                        "margin" => $attributes['imgMargin']['tablet'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-img img",
                    'type' => [
                        "width" => $attributes['imgWidth']['tablet']['val'].$attributes['imgWidth']['tablet']['unit'],
                        "max-width" => $attributes['imgMaxWidth']['tablet']['val'].$attributes['imgMaxWidth']['tablet']['unit'],
                        "height" => $attributes['imgHeight']['tablet']['val'].$attributes['imgHeight']['tablet']['unit'],
                        "border-width" => $attributes['imgBorderType']['width']['tablet'],
                        "border-radius" => $attributes['imgBorderRadius']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-img-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-img",
                    'type' => [
                        "text-align" => $attributes['imgAlignment']['mobile'],
                        "margin" => $attributes['imgMargin']['mobile'],
                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-img img",
                    'type' => [
                        "width" => $attributes['imgWidth']['mobile']['val'].$attributes['imgWidth']['mobile']['unit'],
                        "max-width" => $attributes['imgMaxWidth']['mobile']['val'].$attributes['imgMaxWidth']['mobile']['unit'],
                        "height" => $attributes['imgHeight']['mobile']['val'].$attributes['imgHeight']['mobile']['unit'],
                        "border-width" => $attributes['imgBorderType']['width']['mobile'],
                        "border-radius" => $attributes['imgBorderRadius']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-img-wrapper",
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
    <div class="pxtr-single-post-img-wrapper pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-single-post-img pxtr-single-post-img-<?php echo esc_attr( $attributes['yourId'] ); ?> ">
            <?php echo get_the_post_thumbnail( $post, $size, array( 'class'=>'img-fluid' ) ); ?>
        </div>
    </div>
    <?php

    return ob_get_clean();
}
