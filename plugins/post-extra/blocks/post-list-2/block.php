<?php 
/**
 * Callback function that renders the block on the front-end
 */
function pxtr_post_list_2_render_callback($attributes, ) {
    $catarr = [];

    // Arguments and WP_Query instance invocation
    $args = array(
        'posts_per_page' => $attributes['numberOfItem'],
        'order' => $attributes['order'],
        'orderby' => $attributes['orderBy'],
    );

    $attributes['align'] = isset($attributes['align']) && $attributes['align'] ? preg_replace('/[^A-Za-z0-9_ -]/', '', $attributes['align']) : '';

    $arrCatLength = json_decode($attributes['categoryArray']);
    if (!empty($arrCatLength) || !($arrCatLength == "")) {
        $catsId = [];
        foreach ($arrCatLength as $cat) {
            $catsId[] = $cat->value;
        }
        $args['cat'] = $catsId;
    }

    $arrTagLength = json_decode($attributes['tagArray']);
    if (!empty($arrTagLength) || !($arrTagLength == "")) {
        $tagsId = [];
        foreach ($arrTagLength as $tag) {
            $tagsId[] = $tag->value;
        }
        $args['tag__in'] = $tagsId;
    }

    $arrAuthorLength = json_decode($attributes['authorArray']);
    if (!empty($arrAuthorLength) || !($arrAuthorLength == "")) {
        $authorId = [];
        foreach ($arrAuthorLength as $author) {
            $authorId[] = $author->value;
        }

        $args['author__in'] = $authorId;
    }

    $post_query = new WP_Query($args);

    $i = ":100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic";
    $strCatTypography = isset($attributes['categoryTypography']['fontFamily']['value']) ? $attributes['categoryTypography']['fontFamily']['value'] : '';
	$strCatTypography = preg_replace('/\s+/', '+', $strCatTypography);
    $strTitleTypography = isset($attributes['titleTypography']['fontFamily']['value']) ? $attributes['titleTypography']['fontFamily']['value'] : '';
    $strTitleTypography = preg_replace('/\s+/', '+', $strTitleTypography);
    $strSmallTitleTypography = isset($attributes['smallTitleTypography']['fontFamily']['value']) ? $attributes['smallTitleTypography']['fontFamily']['value'] : '';
    $strSmallTitleTypography = preg_replace('/\s+/', '+', $strSmallTitleTypography);
    $strMetaTypography = isset($attributes['metaTypography']['fontFamily']['value']) ? $attributes['metaTypography']['fontFamily']['value'] : '';
	$strMetaTypography = preg_replace('/\s+/', '+', $strMetaTypography);
    $strDesTypography = isset($attributes['desTypography']['fontFamily']['value']) ? $attributes['desTypography']['fontFamily']['value'] : '';
    $strDesTypography = preg_replace('/\s+/', '+', $strDesTypography);
    
    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($strCatTypography)) { ?>
        @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($strCatTypography) . esc_attr($i)?>");
        <?php } if (!empty($strTitleTypography)) { ?>
        @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($strTitleTypography) . esc_attr($i)?>");
        <?php } if (!empty($strSmallTitleTypography)) { ?>
        @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($strSmallTitleTypography) . esc_attr($i)?>");
        <?php } if (!empty($strMetaTypography)) { ?>
        @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($strMetaTypography) . esc_attr($i)?>");
        <?php } if (!empty($strDesTypography)) { ?>
        @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($strDesTypography) . esc_attr($i)?>");
        <?php } ?>

        <?php          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid",
                    'type' => [
                        "grid-row-gap" => $attributes['rowGap']['desktop']['val'] . $attributes['rowGap']['desktop']['unit'],
                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-wrapper-{$attributes['yourId']}",
                    'type' => [
                        "padding" => $attributes['advPadding']['desktop'],
                        "margin" => $attributes['advMargin']['desktop'],
                        "z-index" => $attributes['advZindex'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card ",
                    'type' => [
                        "background" => $attributes['postBgColor'],
                        "border" => $attributes['postBorderType'],
                        "border-radius" => $attributes['postBorderRadius']['desktop'],
                        "padding" => $attributes['postPadding']['desktop'],
                        "box-shadow" => $attributes['postShadow'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card:hover ",
                    'type' => [
                        "background" => $attributes['postBgHoverColor'],
                        "border" => $attributes['postHoverBorderType'],
                        "border-radius" => $attributes['postHoverBorderRadius']['desktop'],
                        "padding" => $attributes['postHoverPadding']['desktop'],
                        "box-shadow" => $attributes['postHoverShadow'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-inner ",
                    'type' => [
                        "padding" => $attributes['postInnerPadding']['desktop'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card:hover .pxtr-blog-card-inner",
                    'type' => [
                        "padding" => $attributes['postInnerHoverPadding']['desktop'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card",
                    'type' => [
                        "background" => $attributes['smallPostBgColor'],
                        "border" => $attributes['smallPostBorderType'],
                        "border-radius" => $attributes['smallPostBorderRadius']['desktop'],
                        "padding" => $attributes['smallPostPadding']['desktop'],
                        "box-shadow" => $attributes['smallPostShadow'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card:hover ",
                    'type' => [
                        "background" => $attributes['smallPostBgHoverColor'],
                        "border" => $attributes['smallPostHoverBorderType'],
                        "border-radius" => $attributes['smallPostHoverBorderRadius']['desktop'],
                        "padding" => $attributes['smallPostHoverPadding']['desktop'],
                        "box-shadow" => $attributes['smallPostHoverShadow'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-inner ",
                    'type' => [
                        "padding" => $attributes['smallPostInnerPadding']['desktop'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card:hover .pxtr-small-post-card-inner",
                    'type' => [
                        "padding" => $attributes['smallPostInnerHoverPadding']['desktop'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-image:before, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-blog-card-image:before",
                    'type' => [
                        "dual-color" => $attributes['overlayColor'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-image:before, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-blog-card-image:before",
                    'type' => [
                        "opacity" => $attributes['overlayOpacity'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-image",
                    'type' => [
                        "height" => $attributes['postImageHeight']['desktop']['val'] . $attributes['postImageHeight']['desktop']['unit'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-post-list .pxtr-small-post .pxtr-blog-card-image",
                    'type' => [
                        "min-width" => $attributes['postSmallImageWidth']['desktop']['val'] . $attributes['postSmallImageWidth']['desktop']['unit'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-post-list .pxtr-small-post .pxtr-blog-card-image",
                    'type' => [
                        "height" => $attributes['postSmallImageHeight']['desktop']['val'] . $attributes['postSmallImageHeight']['desktop']['unit'],
                    ],
                    ],
                ));
                ?>
                <?php
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-image ",
                    'type' => [
                        "border" => $attributes['postImageBorderType'],
                        "border-radius" => $attributes['postImageBorderRadius']['desktop'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card:hover .pxtr-blog-card-image, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card:hover .pxtr-blog-card-image",
                    'type' => [
                        "border" => $attributes['postImageHoverBorderType'],
                        "border-radius" => $attributes['postImageHoverBorderRadius']['desktop'],
                    ],
                    ],
                ));
                if (!empty($attributes['categoryAlignment']['desktop'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-category, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category",
                        'type' => [
                            "text-align" => $attributes['categoryAlignment']['desktop'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-category a, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a",
                    'type' => [
                        "background-color" => $attributes['categoryBgColor'],
                        "color" => $attributes['categoryColor'],
                        "border" => $attributes['categoryBorderType'],
                        "border-radius" => $attributes['categoryBorderRadius']['desktop'],
                        "padding" => $attributes['categoryPadding']['desktop'],
                        "margin" => $attributes['categoryMargin']['desktop'],
                        "box-shadow" => $attributes['categoryShadow'],
                        "typography" => $attributes['categoryTypography'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-category a:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a:hover",
                    'type' => [
                        "background-color" => $attributes['categoryBgHoverColor'],
                        "color" => $attributes['categoryHoverColor'],
                        "border" => $attributes['categoryHoverBorderType'],
                        "border-radius" => $attributes['categoryHoverBorderRadius']['desktop'],
                        "padding" => $attributes['categoryHoverPadding']['desktop'],
                        "margin" => $attributes['categoryHoverMargin']['desktop'],
                        "box-shadow" => $attributes['categoryHoverShadow'],
                    ],
                    ],
                ));
                if (!empty($attributes['titleAlignment']['desktop'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-title, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title",
                        'type' => [
                            "text-align" => $attributes['titleAlignment']['desktop'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-title",
                    'type' => [
                        "margin" => $attributes['titleMargin']['desktop'],
                        "typography" => $attributes['titleTypography'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title",
                    'type' => [
                        "margin" => $attributes['titleMargin']['desktop'],
                        "typography" => $attributes['smallTitleTypography'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-title a, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title a",
                    'type' => [
                        "color" => $attributes['titleColor'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-title:hover a, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title:hover a",
                    'type' => [
                        "color" => $attributes['titleHoverColor'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-title:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title:hover",
                    'type' => [
                        "margin" => $attributes['titleHoverMargin']['desktop'],
                    ],
                    ],
                ));
                if (!empty($attributes['metaAlignment']['desktop'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta",
                        'type' => [
                            "justify-content" => $attributes['metaAlignment']['desktop'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta a, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta a",
                    'type' => [
                        "margin" => $attributes['metaMargin']['desktop'],
                        "typography" => $attributes['metaTypography'],
                        "color" => $attributes['metaColor'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta a i, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta a i",
                    'type' => [
                        "color" => $attributes['metaIconColor'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta a:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta a:hover",
                    'type' => [
                        "color" => $attributes['metaHoverColor'],
                        "margin" => $attributes['metaHoverMargin']['desktop'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta a:hover i, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta a:hover i",
                    'type' => [
                        "color" => $attributes['metaIconHoverColor'],
                    ],
                    ],
                ));
                if (!empty($attributes['desAlignment']['desktop'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-description p",
                        'type' => [
                            "text-align" => $attributes['desAlignment']['desktop'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-description",
                    'type' => [
                        "margin" => $attributes['desMargin']['desktop'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-description p ",
                    'type' => [
                        "color" => $attributes['desColor'],
                        "typography" => $attributes['desTypography'],
                    ],
                    ],
                ));
        ?>
        @media all and (max-width: 1024px){
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid",
                    'type' => [
                        "grid-row-gap" => $attributes['rowGap']['tablet']['val'] . $attributes['rowGap']['tablet']['unit'],
                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-wrapper-{$attributes['yourId']}",
                    'type' => [
                        "padding" => $attributes['advPadding']['tablet'],
                        "margin" => $attributes['advMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card ",
                    'type' => [
                        "border-radius" => $attributes['postBorderRadius']['tablet'],
                        "padding" => $attributes['postPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-inner ",
                    'type' => [
                        "padding" => $attributes['postInnerPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card:hover .pxtr-blog-card-inner",
                    'type' => [
                        "padding" => $attributes['postInnerHoverPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card:hover",
                    'type' => [
                        "border-radius" => $attributes['postHoverBorderRadius']['tablet'],
                        "padding" => $attributes['postHoverPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card ",
                    'type' => [
                        "border-radius" => $attributes['smallPostBorderRadius']['tablet'],
                        "padding" => $attributes['smallPostPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-inner ",
                    'type' => [
                        "padding" => $attributes['smallPostInnerPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card:hover .pxtr-small-post-card-inner",
                    'type' => [
                        "padding" => $attributes['smallPostInnerHoverPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card:hover",
                    'type' => [
                        "border-radius" => $attributes['smallPostHoverBorderRadius']['tablet'],
                        "padding" => $attributes['smallPostHoverPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-image",
                    'type' => [
                        "height" => $attributes['postImageHeight']['tablet']['val'] . $attributes['postImageHeight']['tablet']['unit'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-post-list .pxtr-small-post .pxtr-blog-card-image",
                    'type' => [
                        "min-width" => $attributes['postSmallImageWidth']['tablet']['val'] . $attributes['postSmallImageWidth']['tablet']['unit'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-post-list .pxtr-small-post .pxtr-blog-card-image",
                    'type' => [
                        "height" => $attributes['postSmallImageHeight']['tablet']['val'] . $attributes['postSmallImageHeight']['tablet']['unit'],
                    ],
                    ],
                ));
                ?>
                <?php
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-image ",
                    'type' => [
                        "border-radius" => $attributes['postImageBorderRadius']['tablet'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card:hover .pxtr-blog-card-image, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card:hover .pxtr-blog-card-image",
                    'type' => [
                        "border-radius" => $attributes['postImageHoverBorderRadius']['tablet'],
                    ],
                    ],
                ));
                if (!empty($attributes['categoryAlignment']['tablet'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-category, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category",
                        'type' => [
                            "text-align" => $attributes['categoryAlignment']['tablet'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-category a, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a",
                    'type' => [
                        "border-radius" => $attributes['categoryBorderRadius']['tablet'],
                        "padding" => $attributes['categoryPadding']['tablet'],
                        "margin" => $attributes['categoryMargin']['tablet'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-category a:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a:hover",
                    'type' => [
                        "border-radius" => $attributes['categoryHoverBorderRadius']['tablet'],
                        "padding" => $attributes['categoryHoverPadding']['tablet'],
                        "margin" => $attributes['categoryHoverMargin']['tablet'],
                    ],
                    ],
                ));
                if (!empty($attributes['titleAlignment']['tablet'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-title, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title",
                        'type' => [
                            "text-align" => $attributes['titleAlignment']['tablet'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-title, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title",
                    'type' => [
                        "margin" => $attributes['titleMargin']['tablet'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-title:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title:hover",
                    'type' => [
                        "margin" => $attributes['titleHoverMargin']['tablet'],
                    ],
                    ],
                ));
                if (!empty($attributes['metaAlignment']['tablet'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta",
                        'type' => [
                            "justify-content" => $attributes['metaAlignment']['tablet'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta a, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta a",
                    'type' => [
                        "margin" => $attributes['metaMargin']['tablet'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta a:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta a:hover",
                    'type' => [
                        "margin" => $attributes['metaHoverMargin']['tablet'],
                    ],
                    ],
                ));
                if (!empty($attributes['desAlignment']['tablet'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-description p",
                        'type' => [
                            "text-align" => $attributes['desAlignment']['tablet'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-description",
                    'type' => [
                        "margin" => $attributes['desMargin']['tablet'],
                    ],
                    ],
                ));
            ?>
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card{
                border-top-width: <?php echo esc_attr($attributes['postBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['postBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['postBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['postBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['postBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['postBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['postBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['postBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-blog-card:hover {
                border-top-width: <?php echo esc_attr($attributes['postHoverBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['postHoverBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['postHoverBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['postHoverBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['postHoverBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['postHoverBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['postHoverBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['postHoverBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-small-post-card{
                border-top-width: <?php echo esc_attr($attributes['smallPostBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['smallPostBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['smallPostBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['smallPostBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['smallPostBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['smallPostBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['smallPostBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['smallPostBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card:hover {
                border-top-width: <?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-image{
                border-top-width: <?php echo esc_attr($attributes['postImageBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['postImageBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['postImageBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['postImageBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['postImageBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['postImageBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['postImageBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['postImageBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-blog-card:hover .pxtr-blog-card-image, .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card:hover .pxtr-blog-card-image{
                border-top-width: <?php echo esc_attr($attributes['postImageHoverBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['postImageHoverBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['postImageHoverBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['postImageHoverBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['postImageHoverBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['postImageHoverBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['postImageHoverBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['postImageHoverBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-category a, .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a{
                border-top-width: <?php echo esc_attr($attributes['categoryBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['categoryBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['categoryBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['categoryBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['categoryBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['categoryBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['categoryBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['categoryBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-category a:hover, .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a:hover{
                border-top-width: <?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-category a, .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a{
                <?php if (!empty($attributes['categoryTypography']['fontSize']['tablet']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['categoryTypography']['fontSize']['tablet']['val']); ?><?php echo esc_attr($attributes['categoryTypography']['fontSize']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['categoryTypography']['lineHeight']['tablet']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['categoryTypography']['lineHeight']['tablet']['val']); ?><?php echo esc_attr($attributes['categoryTypography']['lineHeight']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['categoryTypography']['letterSpacing']['tablet']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['categoryTypography']['letterSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['categoryTypography']['letterSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['categoryTypography']['wordSpacing']['tablet']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['categoryTypography']['wordSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['categoryTypography']['wordSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-title{
                <?php if (!empty($attributes['titleTypography']['fontSize']['tablet']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['titleTypography']['fontSize']['tablet']['val']); ?><?php echo esc_attr($attributes['titleTypography']['fontSize']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['titleTypography']['lineHeight']['tablet']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['titleTypography']['lineHeight']['tablet']['val']); ?><?php echo esc_attr($attributes['titleTypography']['lineHeight']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['titleTypography']['letterSpacing']['tablet']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['titleTypography']['letterSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['titleTypography']['letterSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['titleTypography']['wordSpacing']['tablet']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['titleTypography']['wordSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['titleTypography']['wordSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title{
                <?php if (!empty($attributes['smallTitleTypography']['fontSize']['tablet']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['smallTitleTypography']['fontSize']['tablet']['val']); ?><?php echo esc_attr($attributes['smallTitleTypography']['fontSize']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['smallTitleTypography']['lineHeight']['tablet']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['smallTitleTypography']['lineHeight']['tablet']['val']); ?><?php echo esc_attr($attributes['smallTitleTypography']['lineHeight']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['smallTitleTypography']['letterSpacing']['tablet']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['smallTitleTypography']['letterSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['smallTitleTypography']['letterSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['smallTitleTypography']['wordSpacing']['tablet']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['smallTitleTypography']['wordSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['smallTitleTypography']['wordSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-meta a, .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-small-post-card-meta a{
                <?php if (!empty($attributes['metaTypography']['fontSize']['tablet']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['metaTypography']['fontSize']['tablet']['val']); ?><?php echo esc_attr($attributes['metaTypography']['fontSize']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['metaTypography']['lineHeight']['tablet']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['metaTypography']['lineHeight']['tablet']['val']); ?><?php echo esc_attr($attributes['metaTypography']['lineHeight']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['metaTypography']['letterSpacing']['tablet']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['metaTypography']['letterSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['metaTypography']['letterSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['metaTypography']['wordSpacing']['tablet']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['metaTypography']['wordSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['metaTypography']['wordSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-description p{
                <?php if (!empty($attributes['desTypography']['fontSize']['tablet']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['desTypography']['fontSize']['tablet']['val']); ?><?php echo esc_attr($attributes['desTypography']['fontSize']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['desTypography']['lineHeight']['tablet']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['desTypography']['lineHeight']['tablet']['val']); ?><?php echo esc_attr($attributes['desTypography']['lineHeight']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['desTypography']['letterSpacing']['tablet']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['desTypography']['letterSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['desTypography']['letterSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['desTypography']['wordSpacing']['tablet']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['desTypography']['wordSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['desTypography']['wordSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
            }
        }
        @media all and (max-width: 767px) {
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>.hidden-mobile{
                display: none;
            }
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid",
                    'type' => [
                        "grid-row-gap" => $attributes['rowGap']['mobile']['val'] . $attributes['rowGap']['mobile']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-wrapper-{$attributes['yourId']}",
                    'type' => [
                        "padding" => $attributes['advPadding']['mobile'],
                        "margin" => $attributes['advMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card ",
                    'type' => [
                        "border-radius" => $attributes['postBorderRadius']['mobile'],
                        "padding" => $attributes['postPadding']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card:hover",
                    'type' => [
                        "border-radius" => $attributes['postHoverBorderRadius']['mobile'],
                        "padding" => $attributes['postHoverPadding']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-inner ",
                    'type' => [
                        "padding" => $attributes['postInnerPadding']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card:hover .pxtr-blog-card-inner",
                    'type' => [
                        "padding" => $attributes['postInnerHoverPadding']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-image",
                    'type' => [
                        "height" => $attributes['postImageHeight']['mobile']['val'] . $attributes['postImageHeight']['mobile']['unit'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-post-list .pxtr-small-post .pxtr-blog-card-image",
                    'type' => [
                        "min-width" => $attributes['postSmallImageWidth']['mobile']['val'] . $attributes['postSmallImageWidth']['mobile']['unit'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-post-list .pxtr-small-post .pxtr-blog-card-image",
                    'type' => [
                        "height" => $attributes['postSmallImageHeight']['mobile']['val'] . $attributes['postSmallImageHeight']['mobile']['unit'],
                    ],
                    ],
                ));
                ?>
                <?php
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-image ",
                    'type' => [
                        "border-radius" => $attributes['postImageBorderRadius']['mobile'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card:hover .pxtr-blog-card-image, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card:hover .pxtr-blog-card-image",
                    'type' => [
                        "border-radius" => $attributes['postImageHoverBorderRadius']['mobile'],
                    ],
                    ],
                ));
                if (!empty($attributes['categoryAlignment']['mobile'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-category, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category",
                        'type' => [
                            "text-align" => $attributes['categoryAlignment']['mobile'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-category a, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a",
                    'type' => [
                        "border-radius" => $attributes['categoryBorderRadius']['mobile'],
                        "padding" => $attributes['categoryPadding']['mobile'],
                        "margin" => $attributes['categoryMargin']['mobile'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-category a:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a:hover",
                    'type' => [
                        "border-radius" => $attributes['categoryHoverBorderRadius']['mobile'],
                        "padding" => $attributes['categoryHoverPadding']['mobile'],
                        "margin" => $attributes['categoryHoverMargin']['mobile'],
                    ],
                    ],
                ));
                if (!empty($attributes['titleAlignment']['mobile'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-title, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title",
                        'type' => [
                            "text-align" => $attributes['titleAlignment']['mobile'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-title, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title",
                    'type' => [
                        "margin" => $attributes['titleMargin']['mobile'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-title:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title:hover",
                    'type' => [
                        "margin" => $attributes['titleHoverMargin']['mobile'],
                    ],
                    ],
                ));
                if (!empty($attributes['titleAlignment']['mobile'])) {
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta",
                        'type' => [
                            "justify-content" => $attributes['titleAlignment']['mobile'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta a, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta a",
                    'type' => [
                        "margin" => $attributes['metaMargin']['mobile'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-meta a:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-small-post-card-meta a:hover",
                    'type' => [
                        "margin" => $attributes['metaHoverMargin']['mobile'],
                    ],
                    ],
                ));
                if (!empty($attributes['desAlignment']['mobile'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-card-description p",
                        'type' => [
                            "text-align" => $attributes['desAlignment']['mobile'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-description",
                    'type' => [
                        "margin" => $attributes['desMargin']['mobile'],
                    ],
                    ],
                ));
            ?>
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card{
                border-top-width: <?php echo esc_attr($attributes['postBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['postBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['postBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['postBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['postBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['postBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['postBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['postBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-blog-card:hover {
                border-top-width: <?php echo esc_attr($attributes['postHoverBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['postHoverBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['postHoverBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['postHoverBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['postHoverBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['postHoverBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['postHoverBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['postHoverBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-small-post-card{
                border-top-width: <?php echo esc_attr($attributes['smallPostBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['smallPostBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['smallPostBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['smallPostBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['smallPostBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['smallPostBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['smallPostBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['smallPostBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card:hover {
                border-top-width: <?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['smallPostHoverBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-image{
                border-top-width: <?php echo esc_attr($attributes['postImageBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['postImageBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['postImageBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['postImageBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['postImageBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['postImageBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['postImageBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['postImageBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-blog-card:hover .pxtr-blog-card-image, .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card:hover .pxtr-blog-card-image{
                border-top-width: <?php echo esc_attr($attributes['postImageHoverBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['postImageHoverBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['postImageHoverBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['postImageHoverBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['postImageHoverBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['postImageHoverBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['postImageHoverBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['postImageHoverBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-category a, .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a{
                border-top-width: <?php echo esc_attr($attributes['categoryBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['categoryBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['categoryBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['categoryBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['categoryBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['categoryBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['categoryBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['categoryBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-category a:hover, .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a:hover{
                border-top-width: <?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['categoryHoverBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-category a, .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-category a{
                <?php if (!empty($attributes['categoryTypography']['fontSize']['mobile']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['categoryTypography']['fontSize']['mobile']['val']); ?><?php echo esc_attr($attributes['categoryTypography']['fontSize']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['categoryTypography']['lineHeight']['mobile']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['categoryTypography']['lineHeight']['mobile']['val']); ?><?php echo esc_attr($attributes['categoryTypography']['lineHeight']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['categoryTypography']['letterSpacing']['mobile']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['categoryTypography']['letterSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['categoryTypography']['letterSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['categoryTypography']['wordSpacing']['mobile']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['categoryTypography']['wordSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['categoryTypography']['wordSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-post .pxtr-blog-card-title{
                <?php if (!empty($attributes['titleTypography']['fontSize']['mobile']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['titleTypography']['fontSize']['mobile']['val']); ?><?php echo esc_attr($attributes['titleTypography']['fontSize']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['titleTypography']['lineHeight']['mobile']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['titleTypography']['lineHeight']['mobile']['val']); ?><?php echo esc_attr($attributes['titleTypography']['lineHeight']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['titleTypography']['letterSpacing']['mobile']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['titleTypography']['letterSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['titleTypography']['letterSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['titleTypography']['wordSpacing']['mobile']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['titleTypography']['wordSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['titleTypography']['wordSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-blog-grid .pxtr-small-post-card .pxtr-small-post-card-title{
                <?php if (!empty($attributes['smallTitleTypography']['fontSize']['mobile']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['smallTitleTypography']['fontSize']['mobile']['val']); ?><?php echo esc_attr($attributes['smallTitleTypography']['fontSize']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['smallTitleTypography']['lineHeight']['mobile']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['smallTitleTypography']['lineHeight']['mobile']['val']); ?><?php echo esc_attr($attributes['smallTitleTypography']['lineHeight']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['smallTitleTypography']['letterSpacing']['mobile']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['smallTitleTypography']['letterSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['smallTitleTypography']['letterSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['smallTitleTypography']['wordSpacing']['mobile']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['smallTitleTypography']['wordSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['smallTitleTypography']['wordSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-meta a, .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-small-post-card-meta a{
                <?php if (!empty($attributes['metaTypography']['fontSize']['mobile']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['metaTypography']['fontSize']['mobile']['val']); ?><?php echo esc_attr($attributes['metaTypography']['fontSize']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['metaTypography']['lineHeight']['mobile']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['metaTypography']['lineHeight']['mobile']['val']); ?><?php echo esc_attr($attributes['metaTypography']['lineHeight']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['metaTypography']['letterSpacing']['mobile']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['metaTypography']['letterSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['metaTypography']['letterSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['metaTypography']['wordSpacing']['mobile']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['metaTypography']['wordSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['metaTypography']['wordSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-blog-grid .pxtr-blog-card-description p{
                <?php if (!empty($attributes['desTypography']['fontSize']['mobile']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['desTypography']['fontSize']['mobile']['val']); ?><?php echo esc_attr($attributes['desTypography']['fontSize']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['desTypography']['lineHeight']['mobile']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['desTypography']['lineHeight']['mobile']['val']); ?><?php echo esc_attr($attributes['desTypography']['lineHeight']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['desTypography']['letterSpacing']['mobile']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['desTypography']['letterSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['desTypography']['letterSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['desTypography']['wordSpacing']['mobile']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['desTypography']['wordSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['desTypography']['wordSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
            }
        }
        @media screen and (min-width: 1024px){
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>.hidden-desktop{
                display: none;
            }
        }
        @media screen and (max-width: 1024px) and (min-width: 767px){
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>.hidden-tablet{
                display: none;
            }
        }
    </style>
    <div class="pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-blog-wrapper-<?php echo esc_attr( $attributes['yourId'] ); ?> pxtr-blog-grid pxtr-post-list">
            <?php
            if ($post_query->have_posts()) : 
                $post_count = 0;
            while ($post_query->have_posts()) :
                    $post_query->the_post();
                    $post_ID = get_the_ID();
                    $post = get_post($post_ID);
                    setup_postdata($post);
                    $post_link = get_permalink($post);
                    $category_object = get_the_category($post_ID);
                    $author_id = $post->post_author;
                    $post_img = wp_get_attachment_url(get_post_thumbnail_id($post));
                    $thumbnail_id = get_post_thumbnail_id();
                    $author_name = get_the_author_meta('display_name', $author_id);
                    $author_url = get_author_posts_url($author_id);
                    $get_author_gravatar = get_avatar_url($author_id) ? get_avatar_url($author_id) : "";
                    $comments_count = wp_count_comments($post_ID)->approved = 0 ? "" : wp_count_comments($post_ID);
                    $comment_count = ($comments_count->approved == 1 || $comments_count->approved == 0) ? $comments_count->approved . ' Comment' : $comments_count->approved . ' Comments';
                    $comment_link = get_comments_link($post_ID);

                    ?>
                    <?php if ( $post_count == 0 ) { 
                        ?>
                        <div class="pxtr-blog-post pxtr-blog-card <?php echo esc_attr( $attributes['categoryPosition'] ); ?>">
                                <?php if ($attributes['checkPostImage'] && $post_img) : ?>
                                    <?php $bg = "background-image: url(" . esc_url($post_img) . ");"; ?>
                                        <div class="pxtr-back-img overlay pxtr-blog-card-image" style="<?php echo esc_attr($bg); ?>">
                                        <a href="<?php echo esc_url($post_link); ?>" class="pxtr-link-div"></a>
                                        <?php if ($attributes['checkPostCat'] && ($attributes['categoryPosition'] === 'category-top-left' || $attributes['categoryPosition'] === 'category-top-right')) { ?>
                                        <div class="pxtr-blog-category pxtr-blog-card-category">
                                            <?php foreach ($category_object as $value) {
                                                $category_link = get_category_link($value->cat_ID);
                                                ?>
                                                <a href="<?php echo esc_url($category_link); ?>"><?php echo esc_html($value->name); ?></a>
                                            <?php } ?>
                                        </div>
                                        <?php } ?>
                                    </div>
                                <?php endif; ?>
                                <div class='inner pxtr-blog-card-inner'>
                                    <?php if ($attributes['checkPostImage'] && $post_img) : ?>
                                        <!-- Do nothing -->
                                    <?php else : ?>
                                        <?php if ($attributes['checkPostCat']) { ?>
                                        <div class="pxtr-blog-category pxtr-blog-card-category">
                                            <?php foreach ($category_object as $value) {
                                                $category_link = get_category_link($value->cat_ID);
                                                ?>
                                                <a href="<?php echo esc_url($category_link); ?>"><?php echo esc_html($value->name); ?></a>
                                            <?php } ?>
                                        </div>
                                        <?php } ?>
                                    <?php endif; ?>
                                    <?php if ($attributes['categoryPosition'] === 'category-above-title' && $attributes['checkPostImage'] && $post_img && $attributes['checkPostCat']) { ?>
                                        <div class="pxtr-blog-category pxtr-blog-card-category">
                                            <?php foreach ($category_object as $value) {
                                                $category_link = get_category_link($value->cat_ID);
                                                ?>
                                                <a href="<?php echo esc_url($category_link); ?>"><?php echo esc_html($value->name); ?></a>
                                            <?php } ?>
                                        </div>
                                        <?php } ?>
                                    <h4 class="title pxtr-blog-card-title">
                                        <a title="<?php echo esc_html(get_the_title($post)); ?>" href="<?php echo esc_url($post_link); ?>">
                                        <?php if ($attributes['titleLength'] > 0) : ?>
                                            <?php echo esc_html(wp_trim_words(get_the_title($post), $attributes['titleLength'], '')); ?>
                                        <?php endif; ?>
                                        </a>
                                    </h4>
                                    <div class="pxtr-blog-meta pxtr-blog-card-meta">
                                        <?php if ($attributes['checkPostAuthor']) { ?>
                                            <span class="pxtr-author">
                                                <a href="<?php echo esc_url($author_url); ?>">
                                                    <?php if ($attributes['checkPostAavtars']) { ?>
                                                        <img src="<?php echo esc_url($get_author_gravatar); ?>" class="pxtr-author-pic" alt="Admin">
                                                    <?php } ?>
                                                    <?php echo esc_html($author_name); ?>
                                                </a>
                                            </span>
                                        <?php } ?>

                                        <?php if ($attributes['checkPostDate']) { ?>
                                            <span class="pxtr-blog-date">
                                                <a href="<?php echo esc_url(get_day_link(get_post_time('Y'), get_post_time('m'), get_post_time('j')));  ?>"><i class="far fa-calendar-alt"></i><?php echo get_the_date(); ?></a>
                                            </span>
                                        <?php } ?>

                                        <?php if ($attributes['checkPostComment']) { ?>
                                            <span class="pxtr-comments-link">
                                                <a href="<?php echo esc_url($comment_link); ?>"><i class="far fa-comments"></i><?php echo esc_html($comment_count); ?></a>
                                            </span>
                                        <?php } ?>
                                    </div>
                                    <?php
                                    $excerpt = '';

                                    if ( isset( $attributes['excerptLength'] ) ) {
                                        // First check if post excerpt exists
                                        $manual_excerpt = get_post_field( 'post_excerpt', $post, 'display' );

                                        if ( ! empty( $manual_excerpt ) ) {
                                            // If manual excerpt exists, trim it based on excerptLength
                                            $excerpt = wp_trim_words( $manual_excerpt, $attributes['excerptLength'] );
                                        } else {
                                            // Otherwise, use post content
                                            $content = get_the_content( null, false, $post );
                                            $content = preg_replace( array( '/\<figcaption>.*\<\/figcaption>/', '/\[caption.*\[\/caption\]/' ), '', $content );
                                            $excerpt = wp_trim_words( $content, $attributes['excerptLength'] );
                                        }

                                        $excerpt = apply_filters( 'the_excerpt', $excerpt );
                                    }

                                    if ( ! $excerpt ) {
                                        $excerpt = null;
                                    }

                                    if ( ! empty( $attributes['checkPostExcerpt'] ) && $excerpt !== null ) {
                                        ?>
                                        <div class="discription pxtr-blog-card-description">
                                            <?php echo wp_kses_post( $excerpt ); ?>
                                        </div>
                                        <?php
                                    }
                                    ?>
                                </div>
                        </div>
                    <?php } else { ?>
                        <div class="pxtr-small-post pxtr-small-post-card">
                                <?php if ($attributes['checkPostImage'] && $post_img) : ?>
                                    <?php $bg = "background-image: url(" . esc_url($post_img) . ");"; ?>
                                        <div class="pxtr-back-img overlay pxtr-blog-card-image" style="<?php echo esc_attr($bg); ?>">
                                        <a href="<?php echo esc_url($post_link); ?>" class="pxtr-link-div"></a>
                                    </div>
                                <?php endif; ?>
                                <div class='inner pxtr-small-post-card-inner'>
                                    <?php if ($attributes['checkSmallPostCat']) { ?>
                                        <div class="pxtr-blog-category pxtr-small-post-card-category">
                                            <?php foreach ($category_object as $value) {
                                                $category_link = get_category_link($value->cat_ID);
                                                ?>
                                                <a href="<?php echo esc_url($category_link); ?>"><?php echo esc_html($value->name); ?></a>
                                            <?php } ?>
                                        </div>
                                        <?php } ?>
                                    <h4 class="title sm pxtr-small-post-card-title">
                                        <a title="<?php echo esc_html(get_the_title($post)); ?>" href="<?php echo esc_url($post_link); ?>">
                                        <?php if ($attributes['titleLength'] > 0) : ?>
                                            <?php echo esc_html(wp_trim_words(get_the_title($post), $attributes['titleLength'], '')); ?>
                                        <?php endif; ?>
                                        </a>
                                    </h4>
                                    <div class="pxtr-blog-meta pxtr-small-post-card-meta">
                                        <?php if ($attributes['checkSmallPostAuthor']) { ?>
                                            <span class="pxtr-author">
                                                <a href="<?php echo esc_url($author_url); ?>">
                                                    <?php if ($attributes['checkPostAavtars']) { ?>
                                                        <img src="<?php echo esc_url($get_author_gravatar); ?>" class="pxtr-author-pic" alt="Admin">
                                                    <?php } ?>
                                                    <?php echo esc_html($author_name); ?>
                                                </a>
                                            </span>
                                        <?php } ?>
                                        <?php if ($attributes['checkSmallPostDate']) { ?>
                                            <span class="pxtr-blog-date">
                                                <a href="<?php echo esc_url(get_day_link(get_post_time('Y'), get_post_time('m'), get_post_time('j')));  ?>"><i class="far fa-calendar-alt"></i><?php echo get_the_date(); ?></a>
                                            </span>
                                        <?php } ?>
                                        <?php if ($attributes['checkSmallPostComment']) { ?>
                                            <span class="pxtr-comments-link">
                                                <a href="<?php echo esc_url($comment_link); ?>"><i class="far fa-comments"></i><?php echo esc_html($comment_count); ?></a>
                                            </span>
                                        <?php } ?>
                                    </div>
                                </div>
                        </div>
                    <?php } ?>
                <?php
                $post_count++;
                endwhile;
            endif;
            wp_reset_postdata();
            ?>
        </div>
    </div>
    <?php

    return ob_get_clean();
}


/**
 * Add post featured image to the REST API response
 */
function pxtr_post_list_2_featured_images_restapi( $data, $post, $context ) {

    $thumbnail_id = get_post_thumbnail_id( $post->ID );
    $thumbnail_url = wp_get_attachment_url( $thumbnail_id );

    if ( $thumbnail_url ) {
        $data->data['pxtr_featured_image_url'] = $thumbnail_url;
    }
	$data->data['cats'] = '';
	foreach (get_the_category($data->data['id']) as $cat) {
		$category_link = get_category_link($cat->cat_ID);
		$data->data['cats'] .= '<a href="' . esc_url($category_link) . '" title="' . esc_attr($cat->name) . '" ">' . esc_html($cat->name) . '</a>';
	}

	$comments_count = wp_count_comments($data->data['id'])->approved = 0 ? "" : wp_count_comments($data->data['id']);
	$comment_count = ( $comments_count->approved == 1 || $comments_count->approved == 0 ) ? $comments_count->approved.' Comment': $comments_count->approved.' Comments';
	$comment_link = get_comments_link($data->data['id']);
	$data->data['pxtr_comment'] = '';
	$data->data['pxtr_comment'] .= '<span class="pxtr-comments-link"><a href="' . esc_url($comment_link) . '"><i class="far fa-comments"></i>' . esc_html($comment_count) . '</a> </span>';

	return $data;
  }
  add_filter( 'rest_prepare_post', 'pxtr_post_list_2_featured_images_restapi', 10, 3 );

  function pxtr_blocks_post_list_2_register_rest_fields() {
    /* Add landscape featured image source */
    /* Add author info */
    register_rest_field(
        'post',
        'author_info',
        array(
            'get_callback'    => 'pxtr_post_list_2_blocks_get_author_info',
            'update_callback' => null,
            'schema'          => null,
        )
    );
}

add_action( 'rest_api_init', 'pxtr_blocks_post_list_2_register_rest_fields' );

  function pxtr_post_list_2_blocks_get_author_info( $object,  $field_name, $request ) {
    /* Get the author name */
    $author_data['display_name'] = get_the_author_meta( 'display_name', $object['author'] );
    /* Get the author link */
    $author_data['author_link'] = get_author_posts_url( $object['author'] );
    /* Return the author data */
    return $author_data;
}
