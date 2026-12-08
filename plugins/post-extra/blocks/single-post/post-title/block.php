<?php 
/**
 * Callback function that renders the single post title block on the front-end
 */
function pxtr_single_post_title_render_callback($attributes) {

    $i = ":100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic";
    $titleTypography = isset($attributes['titleTypography']['fontFamily']['value']) ? $attributes['titleTypography']['fontFamily']['value'] : '';
	$titleTypography = preg_replace('/\s+/', '+', $titleTypography);
    
    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($titleTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($titleTypography) . esc_attr($i)?>");
        <?php } ?>

        <?php          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-title-text",
                    'type' => [
                        "text-align" => $attributes['titleAlignment']['desktop'],
                        "color" => $attributes['titleColor'],
                        "typography" => $attributes['titleTypography'],
                        "margin" => $attributes['titleMargin']['desktop'],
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-title-text",
                    'type' => [
                        "text-align" => $attributes['titleAlignment']['tablet'],
                        "margin" => $attributes['titleMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-title-text ",
                    'type' => [
                        "font-size" => $attributes['titleTypography']['fontSize']['tablet']['val'].$attributes['titleTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['titleTypography']['letterSpacing']['tablet']['val'].$attributes['titleTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['titleTypography']['wordSpacing']['tablet']['val'].$attributes['titleTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['titleTypography']['lineHeight']['tablet']['val'].$attributes['titleTypography']['lineHeight']['tablet']['unit'],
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-title-text",
                    'type' => [
                        "text-align" => $attributes['titleAlignment']['mobile'],
                        "margin" => $attributes['titleMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-title-text ",
                    'type' => [
                        "font-size" => $attributes['titleTypography']['fontSize']['mobile']['val'].$attributes['titleTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['titleTypography']['letterSpacing']['mobile']['val'].$attributes['titleTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['titleTypography']['wordSpacing']['mobile']['val'].$attributes['titleTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['titleTypography']['lineHeight']['mobile']['val'].$attributes['titleTypography']['lineHeight']['mobile']['unit'],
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
    <div class="pxtr-single-post-title-wrapper pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-single-post-title pxtr-single-post-title-<?php echo esc_attr( $attributes['yourId'] ); ?> ">
            <<?php echo esc_attr( $attributes['htmlTag'] ); ?> class="pxtr-single-post-title-text"> <?php echo esc_html(get_the_title()); ?> </<?php echo esc_attr( $attributes['htmlTag'] ); ?>>
        </div>
    </div>
    <?php

    return ob_get_clean();
}
