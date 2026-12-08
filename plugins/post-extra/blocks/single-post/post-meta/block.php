<?php 
/**
 * Callback function that renders the single post title block on the front-end
 */
function pxtr_single_post_meta_render_callback($attributes) {
    $post_id = get_the_ID();
    $post = get_post($post_id);
    if ( ! $post ) {
        return;
    }
    $category_object = get_the_category($post_id);

    $i = ":100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic";
    $authorTypography = isset($attributes['authorTypography']['fontFamily']['value']) ? $attributes['authorTypography']['fontFamily']['value'] : '';
	$authorTypography = preg_replace('/\s+/', '+', $authorTypography);
    $dateTypography = isset($attributes['dateTypography']['fontFamily']['value']) ? $attributes['dateTypography']['fontFamily']['value'] : '';
	$dateTypography = preg_replace('/\s+/', '+', $dateTypography);
    $timeTypography = isset($attributes['timeTypography']['fontFamily']['value']) ? $attributes['timeTypography']['fontFamily']['value'] : '';
	$timeTypography = preg_replace('/\s+/', '+', $timeTypography);
    $commentTypography = isset($attributes['commentTypography']['fontFamily']['value']) ? $attributes['commentTypography']['fontFamily']['value'] : '';
	$commentTypography = preg_replace('/\s+/', '+', $commentTypography);

    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($authorTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($authorTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($dateTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($dateTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($timeTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($timeTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($commentTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentTypography) . esc_attr($i)?>");
        <?php } ?>

        <?php          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-meta",
                    'type' => [
                        "gap" => $attributes['metaGap']['desktop']['val'].$attributes['metaGap']['desktop']['unit'],
                    ],
                ]));        
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-meta",
                    'type' => [
                        "justify-content" => $attributes['metaAlignment']['desktop'],
                    ],
                ]));         
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} a.pxtr-single-post-author-pic img",
                    'type' => [
                        "width" => $attributes['authorImageSize']['desktop']['val'].$attributes['authorImageSize']['desktop']['unit'],
                        "border" => $attributes['authorImageBorderType'],
                        "border-radius" => $attributes['authorImageBorderRadius']['desktop'],
                        "margin" => $attributes['authorImageMargin']['desktop'],
                        "box-shadow" => $attributes['authorImageShadow'],
                    ],
                ]));       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author a",
                    'type' => [
                        "color" => $attributes['authorColor'],
                        "background-color" => $attributes['authorBgColor'],
                        "typography" => $attributes['authorTypography'],
                        "border" => $attributes['authorBorderType'],
                        "border-radius" => $attributes['authorBorderRadius']['desktop'],
                        "padding" => $attributes['authorPadding']['desktop'],
                        "margin" => $attributes['authorMargin']['desktop'],
                        "box-shadow" => $attributes['authorShadow'],
                    ],
                ]));        
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author a:hover",
                    'type' => [
                        "color" => $attributes['authorHoverColor'],
                        "background-color" => $attributes['authorHoverBgColor'],
                        "border" => $attributes['authorHoverBorderType'],
                        "border-radius" => $attributes['authorHoverBorderRadius']['desktop'],
                        "padding" => $attributes['authorHoverPadding']['desktop'],
                        "margin" => $attributes['authorHoverMargin']['desktop'],
                        "box-shadow" => $attributes['authorHoverShadow'],
                    ],
                ]));
                
                /* date meta */   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date i",
                    'type' => [
                        "color" => $attributes['dateIconColor'],
                        "font-size" => $attributes['dateIconSize']['desktop']['val'].$attributes['dateIconSize']['desktop']['unit'],

                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date",
                    'type' => [
                        "gap" => $attributes['dateIconSize']['desktop']['val'].$attributes['dateIconSize']['desktop']['unit'],
                        "margin" => $attributes['dateMargin']['desktop'],

                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date a",
                    'type' => [
                        "color" => $attributes['dateColor'],
                        "typography" => $attributes['dateTypography'],


                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date a:hover",
                    'type' => [
                        "color" => $attributes['dateHoverColor'],

                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date:hover",
                    'type' => [
                        "margin" => $attributes['dateHoverMargin']['desktop'],

                    ],
                ]));  

                /* time meta */   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time i",
                    'type' => [
                        "color" => $attributes['timeIconColor'],
                        "font-size" => $attributes['timeIconSize']['desktop']['val'].$attributes['timeIconSize']['desktop']['unit'],

                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time",
                    'type' => [
                        "gap" => $attributes['timeIconSize']['desktop']['val'].$attributes['timeIconSize']['desktop']['unit'],
                        "margin" => $attributes['timeMargin']['desktop'],

                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time a",
                    'type' => [
                        "color" => $attributes['timeColor'],
                        "typography" => $attributes['timeTypography'],


                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time a:hover",
                    'type' => [
                        "color" => $attributes['timeHoverColor'],

                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time:hover",
                    'type' => [
                        "margin" => $attributes['timeHoverMargin']['desktop'],

                    ],
                ]));  

                /* comment meta */   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments i",
                    'type' => [
                        "color" => $attributes['commentIconColor'],
                        "font-size" => $attributes['commentIconSize']['desktop']['val'].$attributes['commentIconSize']['desktop']['unit'],

                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments",
                    'type' => [
                        "gap" => $attributes['commentIconSize']['desktop']['val'].$attributes['commentIconSize']['desktop']['unit'],
                        "margin" => $attributes['commentMargin']['desktop'],

                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments a",
                    'type' => [
                        "color" => $attributes['commentColor'],
                        "typography" => $attributes['commentTypography'],


                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments a:hover",
                    'type' => [
                        "color" => $attributes['commentHoverColor'],

                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments:hover",
                    'type' => [
                        "margin" => $attributes['commentHoverMargin']['desktop'],

                    ],
                ]));

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-meta-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-meta",
                    'type' => [
                        "gap" => $attributes['metaGap']['tablet']['val'].$attributes['metaGap']['tablet']['unit'],
                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-meta",
                    'type' => [
                        "justify-content" => $attributes['metaAlignment']['tablet'],
                    ],
                ]));   

                /* author meta */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} a.pxtr-single-post-author-pic img",
                    'type' => [
                        "width" => $attributes['authorImageSize']['tablet']['val'].$attributes['authorImageSize']['tablet']['unit'],
                        "border-width" => $attributes['authorImageBorderType'],
                        "border-radius" => $attributes['authorImageBorderRadius']['tablet'],
                        "margin" => $attributes['authorImageMargin']['tablet'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author a",
                    'type' => [
                        "font-size" => $attributes['authorTypography']['fontSize']['tablet']['val'].$attributes['authorTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['authorTypography']['letterSpacing']['tablet']['val'].$attributes['authorTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['authorTypography']['wordSpacing']['tablet']['val'].$attributes['authorTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['authorTypography']['lineHeight']['tablet']['val'].$attributes['authorTypography']['lineHeight']['tablet']['unit'],
                        "border-width" => $attributes['authorBorderType']['width']['tablet'],
                        "border-radius" => $attributes['authorBorderRadius']['tablet'],
                        "padding" => $attributes['authorPadding']['tablet'],
                        "margin" => $attributes['authorMargin']['tablet'],
                    ],
                ]));        
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author a:hover",
                    'type' => [
                        "border-width" => $attributes['authorHoverBorderType']['width']['tablet'],
                        "border-radius" => $attributes['authorHoverBorderRadius']['tablet'],
                        "padding" => $attributes['authorHoverPadding']['tablet'],
                        "margin" => $attributes['authorHoverMargin']['tablet'],
                    ],
                ]));

                /* date meta */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date i",
                    'type' => [
                        "font-size" => $attributes['dateIconSize']['tablet']['val'].$attributes['dateIconSize']['tablet']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date",
                    'type' => [
                        "gap" => $attributes['dateSpacing']['tablet']['val'].$attributes['dateSpacing']['tablet']['unit'],
                        "margin" => $attributes['dateMargin']['tablet'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date a",
                    'type' => [
                        "font-size" => $attributes['dateTypography']['fontSize']['tablet']['val'].$attributes['dateTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['dateTypography']['letterSpacing']['tablet']['val'].$attributes['dateTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['dateTypography']['wordSpacing']['tablet']['val'].$attributes['dateTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['dateTypography']['lineHeight']['tablet']['val'].$attributes['dateTypography']['lineHeight']['tablet']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date:hover",
                    'type' => [
                        "margin" => $attributes['dateHoverMargin']['tablet'],
                    ],
                ])); 

                /* time meta */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time i",
                    'type' => [
                        "font-size" => $attributes['timeIconSize']['tablet']['val'].$attributes['timeIconSize']['tablet']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time",
                    'type' => [
                        "gap" => $attributes['timeSpacing']['tablet']['val'].$attributes['timeSpacing']['tablet']['unit'],
                        "margin" => $attributes['timeMargin']['tablet'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time a",
                    'type' => [
                        "font-size" => $attributes['timeTypography']['fontSize']['tablet']['val'].$attributes['timeTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['timeTypography']['letterSpacing']['tablet']['val'].$attributes['timeTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['timeTypography']['wordSpacing']['tablet']['val'].$attributes['timeTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['timeTypography']['lineHeight']['tablet']['val'].$attributes['timeTypography']['lineHeight']['tablet']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time:hover",
                    'type' => [
                        "margin" => $attributes['timeHoverMargin']['tablet'],
                    ],
                ]));  

                /* comment meta */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments i",
                    'type' => [
                        "font-size" => $attributes['commentIconSize']['tablet']['val'].$attributes['commentIconSize']['tablet']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments",
                    'type' => [
                        "gap" => $attributes['commentSpacing']['tablet']['val'].$attributes['commentSpacing']['tablet']['unit'],
                        "margin" => $attributes['commentMargin']['tablet'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments a",
                    'type' => [
                        "font-size" => $attributes['commentTypography']['fontSize']['tablet']['val'].$attributes['commentTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentTypography']['letterSpacing']['tablet']['val'].$attributes['commentTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentTypography']['wordSpacing']['tablet']['val'].$attributes['commentTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentTypography']['lineHeight']['tablet']['val'].$attributes['commentTypography']['lineHeight']['tablet']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments:hover",
                    'type' => [
                        "margin" => $attributes['commentHoverMargin']['tablet'],
                    ],
                ])); 

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-meta-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-meta",
                    'type' => [
                        "gap" => $attributes['metaGap']['mobile']['val'].$attributes['metaGap']['mobile']['unit'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-meta",
                    'type' => [
                        "text-align" => $attributes['metaAlignment']['mobile'],
                    ],
                ]));   

                /* author meta */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} a.pxtr-single-post-author-pic img",
                    'type' => [
                        "width" => $attributes['authorImageSize']['mobile']['val'].$attributes['authorImageSize']['mobile']['unit'],
                        "border-width" => $attributes['authorImageBorderType'],
                        "border-radius" => $attributes['authorImageBorderRadius']['mobile'],
                        "margin" => $attributes['authorImageMargin']['mobile'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author a",
                    'type' => [
                        "font-size" => $attributes['authorTypography']['fontSize']['mobile']['val'].$attributes['authorTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['authorTypography']['letterSpacing']['mobile']['val'].$attributes['authorTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['authorTypography']['wordSpacing']['mobile']['val'].$attributes['authorTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['authorTypography']['lineHeight']['mobile']['val'].$attributes['authorTypography']['lineHeight']['mobile']['unit'],
                        "border-width" => $attributes['authorBorderType']['width']['mobile'],
                        "border-radius" => $attributes['authorBorderRadius']['mobile'],
                        "padding" => $attributes['authorPadding']['mobile'],
                        "margin" => $attributes['authorMargin']['mobile'],
                    ],
                ]));        
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-author a:hover",
                    'type' => [
                        "border-width" => $attributes['authorHoverBorderType']['width']['mobile'],
                        "border-radius" => $attributes['authorHoverBorderRadius']['mobile'],
                        "padding" => $attributes['authorHoverPadding']['mobile'],
                        "margin" => $attributes['authorHoverMargin']['mobile'],
                    ],
                ]));

                /* date meta */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date i",
                    'type' => [
                        "font-size" => $attributes['dateIconSize']['mobile']['val'].$attributes['dateIconSize']['mobile']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date",
                    'type' => [
                        "gap" => $attributes['dateSpacing']['mobile']['val'].$attributes['dateSpacing']['mobile']['unit'],
                        "margin" => $attributes['dateMargin']['mobile'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date a",
                    'type' => [
                        "font-size" => $attributes['dateTypography']['fontSize']['mobile']['val'].$attributes['dateTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['dateTypography']['letterSpacing']['mobile']['val'].$attributes['dateTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['dateTypography']['wordSpacing']['mobile']['val'].$attributes['dateTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['dateTypography']['lineHeight']['mobile']['val'].$attributes['dateTypography']['lineHeight']['mobile']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-date:hover",
                    'type' => [
                        "margin" => $attributes['dateHoverMargin']['mobile'],
                    ],
                ])); 

                /* time meta */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time i",
                    'type' => [
                        "font-size" => $attributes['timeIconSize']['mobile']['val'].$attributes['timeIconSize']['mobile']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time",
                    'type' => [
                        "gap" => $attributes['timeSpacing']['mobile']['val'].$attributes['timeSpacing']['mobile']['unit'],
                        "margin" => $attributes['timeMargin']['mobile'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time a",
                    'type' => [
                        "font-size" => $attributes['timeTypography']['fontSize']['mobile']['val'].$attributes['timeTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['timeTypography']['letterSpacing']['mobile']['val'].$attributes['timeTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['timeTypography']['wordSpacing']['mobile']['val'].$attributes['timeTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['timeTypography']['lineHeight']['mobile']['val'].$attributes['timeTypography']['lineHeight']['mobile']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-time:hover",
                    'type' => [
                        "margin" => $attributes['timeHoverMargin']['mobile'],
                    ],
                ]));  

                /* comment meta */
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments i",
                    'type' => [
                        "font-size" => $attributes['commentIconSize']['mobile']['val'].$attributes['commentIconSize']['mobile']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments",
                    'type' => [
                        "gap" => $attributes['commentSpacing']['mobile']['val'].$attributes['commentSpacing']['mobile']['unit'],
                        "margin" => $attributes['commentMargin']['mobile'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments a",
                    'type' => [
                        "font-size" => $attributes['commentTypography']['fontSize']['mobile']['val'].$attributes['commentTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentTypography']['letterSpacing']['mobile']['val'].$attributes['commentTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentTypography']['wordSpacing']['mobile']['val'].$attributes['commentTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentTypography']['lineHeight']['mobile']['val'].$attributes['commentTypography']['lineHeight']['mobile']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comments:hover",
                    'type' => [
                        "margin" => $attributes['commentHoverMargin']['mobile'],
                    ],
                ]));

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-meta-wrapper",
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
    }else{
        // Get the post date
        $post_date = mysql2date('Y-m-d', $post->post_date);
    
        // Get the year, month, and day
        list($year, $month, $day) = explode('-', $post_date);
    
        // Get the date archive URL
        $date_url = get_day_link($year, $month, $day);
    }

		$date_format = $attributes['dateFormat'];
		$time_format = $attributes['timeFormat'];
		$author_by	 = $attributes['byAuthor'] === 'yes' ? esc_html('By','post-extra') : '';
		$author_id 	 = $post->post_author;
		$author_name = get_the_author_meta('display_name', $author_id); 
        
        $allMeta = json_decode($attributes['chooseMeta'], true); ?>				
    <div class="pxtr-single-post-meta-wrapper pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-single-post-meta pxtr-single-post-meta-<?php echo esc_attr( $attributes['yourId'] ); ?> ">
			<?php foreach($allMeta as $meta) {
					switch ($meta['value']) {
						case 'author':?>
							<span class="pxtr-single-post-author">
								<a class="pxtr-single-post-author-pic" href="<?php echo esc_url(get_author_posts_url($author_id)); ?>">
									<?php echo get_avatar($author_id, 150); ?> <?php echo esc_html($author_by); ?> <?php echo esc_html($author_name); ?>
								</a>
							</span>
							<?php
						break;

						case 'date': ?>
							<span class="pxtr-single-post-date">
								<i class="far fa-calendar-alt"></i>
								<a href="<?php echo esc_url($date_url); ?>">
									<?php if ($date_format == 'default-date') { ?>
										<?php echo get_the_date('M', $post); ?> <?php echo get_the_date('j,', $post); ?> <?php echo get_the_date('Y', $post); ?>
									<?php } else { ?>
										<?php echo esc_html(get_the_time(get_option('date_format'), $post)); ?>
									<?php } ?>
								</a>
							</span>
							<?php
						break;

						case 'time': ?>
							<span class="pxtr-single-post-time">
								<i class="far fa-clock"></i>
								<a href="<?php echo esc_url($date_url); ?>">
									<?php echo wp_kses_post(get_the_time($time_format, $post)); ?>
								</a>
							</span>
							<?php
						break;

						case 'comment': ?>
							<span class="pxtr-single-post-comments"> 
								<i class="far fa-comments"></i>
								<a href="<?php the_permalink($post); ?>">
									<?php echo esc_html(get_comments_number($post)); ?> <?php esc_html_e('Comments','post-extra'); ?>
								</a> 
							</span>

							<?php
						break;

						default:
						break;
					}
				} ?>
        </div>
    </div>
    <?php

    return ob_get_clean();
}
