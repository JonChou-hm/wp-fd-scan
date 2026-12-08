<?php 
/**
 * Callback function that renders the single post title block on the front-end
 */
function pxtr_single_post_author_render_callback($attributes) {
    $post_id = get_the_ID();
    $post = get_post($post_id);
    if ( ! $post ) {
        return;
    }

    $i = ":100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic";
    $authorNameTypography = isset($attributes['authorNameTypography']['fontFamily']['value']) ? $attributes['authorNameTypography']['fontFamily']['value'] : '';
	$authorNameTypography = preg_replace('/\s+/', '+', $authorNameTypography);
    $authorNameHoverTypography = isset($attributes['authorNameHoverTypography']['fontFamily']['value']) ? $attributes['authorNameHoverTypography']['fontFamily']['value'] : '';
	$authorNameHoverTypography = preg_replace('/\s+/', '+', $authorNameHoverTypography);
    $authorDescTypography = isset($attributes['authorDescTypography']['fontFamily']['value']) ? $attributes['authorDescTypography']['fontFamily']['value'] : '';
	$authorDescTypography = preg_replace('/\s+/', '+', $authorDescTypography);

    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($authorNameTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($authorNameTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($authorNameHoverTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($authorNameHoverTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($authorDescTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($authorDescTypography) . esc_attr($i)?>");
        <?php } ?>

        <?php          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-box",
                    'type' => [
                        "justify-content" => $attributes['authorAlignment']['desktop'],
                        "align-items" => $attributes['authorVerticalAlignment']['desktop'],
                        "flex-direction" => $attributes['authorImgAlignment']['desktop'],
                    ],
                ]));        
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .desc",
                    'type' => [
                        "text-align" => $attributes['authorAlignment']['desktop'],
                    ],
                ])); 

                /* author box */      
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-box",
                    'type' => [
                        "background-color" => $attributes['authorBoxBgColor'],
                        "border" => $attributes['authorBoxBorderType'],
                        "border-radius" => $attributes['authorBoxBorderRadius']['desktop'],
                        "margin" => $attributes['authorBoxPadding']['desktop'],
                        "padding" => $attributes['authorBoxMargin']['desktop'],
                        "box-shadow" => $attributes['authorBoxShadow'],
                    ],
                ]));
                /* author Image */       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-pic img",
                    'type' => [
                        "height" => $attributes['authorImgSize']['desktop']['val'].$attributes['authorImgSize']['desktop']['unit'],
                        "width" => $attributes['authorImgSize']['desktop']['val'].$attributes['authorImgSize']['desktop']['unit'],
                        "border" => $attributes['authorImgBorderType'],
                        "border-radius" => $attributes['authorImgBorderRadius']['desktop'],
                        "margin" => $attributes['authorImgMargin']['desktop'],
                        "box-shadow" => $attributes['authorImgShadow'],
                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-pic img:hover",
                    'type' => [
                        "height" => $attributes['authorImgHoverSize']['desktop']['val'].$attributes['authorImgHoverSize']['desktop']['unit'],
                        "width" => $attributes['authorImgHoverSize']['desktop']['val'].$attributes['authorImgHoverSize']['fontSize']['desktop']['unit'],
                        "border" => $attributes['authorImgHoverBorderType'],
                        "border-radius" => $attributes['authorImgHoverBorderRadius']['desktop'],
                        "margin" => $attributes['authorImgHoverMargin']['desktop'],
                        "box-shadow" => $attributes['authorImgHoverShadow'],
                    ],
                ]));     
                /* author name */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-meta .title",
                    'type' => [
                        "color" => $attributes['authorNameColor'],
                        "typography" => $attributes['authorNameTypography'],
                        "margin" => $attributes['authorNameMargin']['desktop'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-meta .title:hover",
                    'type' => [
                        "color" => $attributes['authorNameHoverColor'],
                        "typography" => $attributes['authorNameHoverTypography'],
                        "margin" => $attributes['authorNameHoverMargin']['desktop'],
                    ],
                ])); 
                /* author description */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-meta .desc",
                    'type' => [
                        "color" => $attributes['authorDescColor'],
                        "typography" => $attributes['authorDescTypography'],
                        "margin" => $attributes['authorDescMargin']['desktop'],
                    ],
                ])); 

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-author-box-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-box",
                    'type' => [
                        "justify-content" => $attributes['authorAlignment']['tablet'],
                        "align-items" => $attributes['authorVerticalAlignment']['tablet'],
                        "flex-direction" => $attributes['authorImgAlignment']['tablet'],
                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-box",
                    'type' => [
                        "text-align" => $attributes['authorAlignment']['tablet'],
                    ],
                ]));

                /* author box */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} a.pxtr-single-post-author-pic img",
                    'type' => [
                        "border-width" => $attributes['authorBoxBorderType']['width']['tablet'],
                        "border-radius" => $attributes['authorBoxBorderRadius']['tablet'],
                        "padding" => $attributes['authorBoxPadding']['tablet'],
                        "margin" => $attributes['authorBoxMargin']['tablet'],
                    ],
                ])); 
                /* author image */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-pic img",
                    'type' => [
                        "width" => $attributes['authorImgSize']['desktop']['val'].$attributes['authorImgSize']['desktop']['unit'],
                        "height" => $attributes['authorImgSize']['desktop']['val'].$attributes['authorImgSize']['desktop']['unit'],
                        "border-width" => $attributes['authorImgBorderType']['width']['tablet'],
                        "border-radius" => $attributes['authorImgBorderRadius']['tablet'],
                        "margin" => $attributes['authorImgMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-pic img:hover",
                    'type' => [
                        "width" => $attributes['authorImgHoverSize']['desktop']['val'].$attributes['authorImgHoverSize']['desktop']['unit'],
                        "height" => $attributes['authorImgHoverSize']['desktop']['val'].$attributes['authorImgHoverSize']['desktop']['unit'],
                        "border-width" => $attributes['authorImgHoverBorderType']['width']['tablet'],
                        "border-radius" => $attributes['authorImgHoverBorderRadius']['tablet'],
                        "margin" => $attributes['authorImgHoverMargin']['tablet'],
                    ],
                ])); 

                /* author name */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-meta .title",
                    'type' => [
                        "font-size" => $attributes['authorNameTypography']['fontSize']['tablet']['val'].$attributes['authorNameTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['authorNameTypography']['letterSpacing']['tablet']['val'].$attributes['authorNameTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['authorNameTypography']['wordSpacing']['tablet']['val'].$attributes['authorNameTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['authorNameTypography']['lineHeight']['tablet']['val'].$attributes['authorNameTypography']['lineHeight']['tablet']['unit'],
                        "margin" => $attributes['authorNameMargin']['tablet'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-meta .title",
                    'type' => [
                        "font-size" => $attributes['authorNameHoverTypography']['fontSize']['tablet']['val'].$attributes['authorNameHoverTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['authorNameHoverTypography']['letterSpacing']['tablet']['val'].$attributes['authorNameHoverTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['authorNameHoverTypography']['wordSpacing']['tablet']['val'].$attributes['authorNameHoverTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['authorNameHoverTypography']['lineHeight']['tablet']['val'].$attributes['authorNameHoverTypography']['lineHeight']['tablet']['unit'],
                        "margin" => $attributes['authorNameHoverMargin']['tablet'],
                    ],
                ])); 
                /* author description */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-meta .desc",
                    'type' => [
                        "font-size" => $attributes['authorDescTypography']['fontSize']['tablet']['val'].$attributes['authorDescTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['authorDescTypography']['letterSpacing']['tablet']['val'].$attributes['authorDescTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['authorDescTypography']['wordSpacing']['tablet']['val'].$attributes['authorDescTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['authorDescTypography']['lineHeight']['tablet']['val'].$attributes['authorDescTypography']['lineHeight']['tablet']['unit'],
                        "margin" => $attributes['authorDescMargin']['tablet'],
                    ],
                ])); 

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-author-box-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-box",
                    'type' => [
                        "justify-content" => $attributes['authorAlignment']['mobile'],
                        "align-items" => $attributes['authorVerticalAlignment']['mobile'],
                        "flex-direction" => $attributes['authorImgAlignment']['mobile'],
                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-box",
                    'type' => [
                        "text-align" => $attributes['authorAlignment']['mobile'],
                    ],
                ]));

                /* author box */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} a.pxtr-single-post-author-pic img",
                    'type' => [
                        "border-width" => $attributes['authorBoxBorderType']['width']['mobile'],
                        "border-radius" => $attributes['authorBoxBorderRadius']['mobile'],
                        "padding" => $attributes['authorBoxPadding']['mobile'],
                        "margin" => $attributes['authorBoxMargin']['mobile'],
                    ],
                ])); 
                /* author image */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-pic img",
                    'type' => [
                        "width" => $attributes['authorImgSize']['mobile']['val'].$attributes['authorImgSize']['mobile']['unit'],
                        "height" => $attributes['authorImgSize']['mobile']['val'].$attributes['authorImgSize']['mobile']['unit'],
                        "border-width" => $attributes['authorImgBorderType']['width']['mobile'],
                        "border-radius" => $attributes['authorImgBorderRadius']['mobile'],
                        "margin" => $attributes['authorImgMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-pic img:hover",
                    'type' => [
                        "width" => $attributes['authorImgHoverSize']['mobile']['val'].$attributes['authorImgHoverSize']['mobile']['unit'],
                        "height" => $attributes['authorImgHoverSize']['mobile']['val'].$attributes['authorImgHoverSize']['mobile']['unit'],
                        "border-width" => $attributes['authorImgHoverBorderType']['width']['mobile'],
                        "border-radius" => $attributes['authorImgHoverBorderRadius']['mobile'],
                        "margin" => $attributes['authorImgHoverMargin']['mobile'],
                    ],
                ])); 

                /* author name */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-meta .title",
                    'type' => [
                        "font-size" => $attributes['authorNameTypography']['fontSize']['mobile']['val'].$attributes['authorNameTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['authorNameTypography']['letterSpacing']['mobile']['val'].$attributes['authorNameTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['authorNameTypography']['wordSpacing']['mobile']['val'].$attributes['authorNameTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['authorNameTypography']['lineHeight']['mobile']['val'].$attributes['authorNameTypography']['lineHeight']['mobile']['unit'],
                        "margin" => $attributes['authorNameMargin']['mobile'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-meta .title",
                    'type' => [
                        "font-size" => $attributes['authorNameHoverTypography']['fontSize']['mobile']['val'].$attributes['authorNameHoverTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['authorNameHoverTypography']['letterSpacing']['mobile']['val'].$attributes['authorNameHoverTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['authorNameHoverTypography']['wordSpacing']['mobile']['val'].$attributes['authorNameHoverTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['authorNameHoverTypography']['lineHeight']['mobile']['val'].$attributes['authorNameHoverTypography']['lineHeight']['mobile']['unit'],
                        "margin" => $attributes['authorNameHoverMargin']['mobile'],
                    ],
                ])); 
                /* author description */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author-meta .desc",
                    'type' => [
                        "font-size" => $attributes['authorDescTypography']['fontSize']['mobile']['val'].$attributes['authorDescTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['authorDescTypography']['letterSpacing']['mobile']['val'].$attributes['authorDescTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['authorDescTypography']['wordSpacing']['mobile']['val'].$attributes['authorDescTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['authorDescTypography']['lineHeight']['mobile']['val'].$attributes['authorDescTypography']['lineHeight']['mobile']['unit'],
                        "margin" => $attributes['authorDescMargin']['mobile'],
                    ],
                ])); 

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-author-box-wrapper",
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
	<?php
    
    $post_id = get_the_ID();
    $post = get_post($post_id);
    if ( ! $post ) {
        return;
    }

    $author_by	 = $attributes['byAuthor'] === true ? esc_html('By','post-extra') : '';
    $author_id 	 = $post->post_author;
    $author_name = get_the_author_meta('display_name', $author_id); 
    $author_description = get_the_author_meta('description', $author_id); ?>				
    <div class="pxtr-single-post-author-box-wrapper pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-single-post-author-box pxtr-single-post-author-box-<?php echo esc_attr( $attributes['yourId'] ); ?> ">
            <a class="pxtr-single-post-author-pic" href="<?php echo esc_url(get_author_posts_url( $author_id ));?>">
                <?php echo get_avatar( $author_id , 150, $default_value = '', $alt = '', $args = array()); ?>
            </a>
            <div class="pxtr-single-post-author-meta">
                <h4 class="title"><?php echo esc_html($author_by,'post-extra'); ?> <a href ="<?php echo esc_url(get_author_posts_url( $author_id ));?>"><?php echo esc_html($author_name); ?></a></h4>
                <?php if($author_description !== "" && $author_description !== '' && $author_description !== false) { ?>
                    <p class="desc"><?php echo esc_html($author_description); ?></p>
                <?php } ?>
            </div>
        </div>
    </div>
    <?php

    return ob_get_clean();
}
