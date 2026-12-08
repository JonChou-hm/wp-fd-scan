<?php 
/**
 * Callback function that renders the single post title block on the front-end
 */
function pxtr_single_post_categories_render_callback($attributes) {
    $post_id = get_the_ID();
    $post = get_post($post_id);
    if ( ! $post ) {
        return;
    }
    $category_object = get_the_category($post_id);

    $i = ":100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic";
    $categoryTypography = isset($attributes['categoryTypography']['fontFamily']['value']) ? $attributes['categoryTypography']['fontFamily']['value'] : '';
	$categoryTypography = preg_replace('/\s+/', '+', $categoryTypography);
    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($categoryTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($categoryTypography) . esc_attr($i)?>");
        <?php } ?>

        <?php          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories",
                    'type' => [
                        "text-align" => $attributes['categoryAlignment']['desktop'],
                    ],
                ]));          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories a",
                    'type' => [
                        "color" => $attributes['categoryColor'],
                        "background-color" => $attributes['categoryBgColor'],
                        "typography" => $attributes['categoryTypography'],
                        "border" => $attributes['categoryBorderType'],
                        "border-radius" => $attributes['categoryBorderRadius']['desktop'],
                        "padding" => $attributes['categoryPadding']['desktop'],
                        "margin" => $attributes['categoryMargin']['desktop'],
                        "box-shadow" => $attributes['categoryShadow'],
                    ],
                ]));        
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories a:hover",
                    'type' => [
                        "color" => $attributes['categoryHoverColor'],
                        "background-color" => $attributes['categoryBgHoverColor'],
                        "border" => $attributes['categoryHoverBorderType'],
                        "border-radius" => $attributes['categoryHoverBorderRadius']['desktop'],
                        "padding" => $attributes['categoryHoverPadding']['desktop'],
                        "margin" => $attributes['categoryHoverMargin']['desktop'],
                        "box-shadow" => $attributes['categoryHoverShadow'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-categories-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories",
                    'type' => [
                        "text-align" => $attributes['categoryAlignment']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories a",
                    'type' => [
                        "font-size" => $attributes['categoryTypography']['fontSize']['tablet']['val'].$attributes['categoryTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['categoryTypography']['letterSpacing']['tablet']['val'].$attributes['categoryTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['categoryTypography']['wordSpacing']['tablet']['val'].$attributes['categoryTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['categoryTypography']['lineHeight']['tablet']['val'].$attributes['categoryTypography']['lineHeight']['tablet']['unit'],
                    ],
                ]));        
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories a",
                    'type' => [
                        "border-width" => $attributes['categoryBorderType']['width']['tablet'],
                        "border-radius" => $attributes['categoryBorderRadius']['tablet'],
                        "padding" => $attributes['categoryPadding']['tablet'],
                        "margin" => $attributes['categoryMargin']['tablet'],
                    ],
                ]));        
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories a:hover",
                    'type' => [
                        "border-width" => $attributes['categoryHoverBorderType']['width']['tablet'],
                        "border-radius" => $attributes['categoryHoverBorderRadius']['tablet'],
                        "padding" => $attributes['categoryHoverPadding']['tablet'],
                        "margin" => $attributes['categoryHoverMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-categories-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories",
                    'type' => [
                        "text-align" => $attributes['categoryAlignment']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories a",
                    'type' => [
                        "font-size" => $attributes['categoryTypography']['fontSize']['mobile']['val'].$attributes['categoryTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['categoryTypography']['letterSpacing']['mobile']['val'].$attributes['categoryTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['categoryTypography']['wordSpacing']['mobile']['val'].$attributes['categoryTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['categoryTypography']['lineHeight']['mobile']['val'].$attributes['categoryTypography']['lineHeight']['mobile']['unit'],
                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories a",
                    'type' => [
                        "border-width" => $attributes['categoryBorderType']['width']['mobile'],
                        "border-radius" => $attributes['categoryBorderRadius']['mobile'],
                        "padding" => $attributes['categoryPadding']['mobile'],
                        "margin" => $attributes['categoryMargin']['mobile'],
                    ],
                ]));        
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-categories a:hover",
                    'type' => [
                        "border-width" => $attributes['categoryHoverBorderType']['width']['mobile'],
                        "border-radius" => $attributes['categoryHoverBorderRadius']['mobile'],
                        "padding" => $attributes['categoryHoverPadding']['mobile'],
                        "margin" => $attributes['categoryHoverMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-categories-wrapper",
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
    <div class="pxtr-single-post-categories-wrapper pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-single-post-categories pxtr-single-post-categories-<?php echo esc_attr( $attributes['yourId'] ); ?> ">
            <?php foreach ($category_object as $value) {
                $category_link = get_category_link($value->cat_ID); ?>
                <a href="<?php echo esc_url($category_link); ?>" class="pxtr-single-post-category"><?php echo esc_html($value->name); ?></a>
            <?php } ?>
        </div>
    </div>
    <?php

    return ob_get_clean();
}
