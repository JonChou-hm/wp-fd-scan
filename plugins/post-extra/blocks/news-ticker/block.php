<?php 
/**
 * Callback function that renders the block on the front-end
 */
function pxtr_news_ticker_render_callback($attributes) {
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
    $strHeadingTypography = isset($attributes['headingTypography']['fontFamily']['value']) ? $attributes['headingTypography']['fontFamily']['value'] : '';
	$strHeadingTypography = preg_replace('/\s+/', '+', $strHeadingTypography);
    $strTitleTypography = isset($attributes['titleTypography']['fontFamily']['value']) ? $attributes['titleTypography']['fontFamily']['value'] : '';
	$strTitleTypography = preg_replace('/\s+/', '+', $strTitleTypography);
    
    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($strHeadingTypography)) { ?>
        @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($strHeadingTypography) . esc_attr($i)?>");
        <?php } if (!empty($strTitleTypography)) { ?>
        @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($strTitleTypography) . esc_attr($i)?>");
        <?php }?>

        <?php if ($attributes['headingPosition'] === 'before' ) {  
            echo esc_attr(compileStyle([
                'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-label i",
                'type' => [
                    "margin-right" => $attributes['beforeIconSpacing']['desktop']['val'] . $attributes['beforeIconSpacing']['desktop']['unit'],
                ],
            ]));
        } ?>
        <?php if ($attributes['headingPosition'] === 'after' ) {  
            echo esc_attr(compileStyle([
                'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-label i",
                'type' => [
                    "margin-left" => $attributes['afterIconSpacing']['desktop']['val'] . $attributes['afterIconSpacing']['desktop']['unit'],
                ],
            ]));
        } ?>
        <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-block-wrapper",
                    'type' => [
                        "padding" => $attributes['advPadding']['desktop'],
                        "margin" => $attributes['advMargin']['desktop'],
                        "z-index" => $attributes['advZindex'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker",
                    'type' => [
                        "height" => $attributes['tickerHeight']['desktop']['val'] . $attributes['tickerHeight']['desktop']['unit'],
                        "background" => $attributes['postBgColor'],
                        "border" => $attributes['postBorderType'],
                        "border-radius" => $attributes['postBorderRadius']['desktop'],
                        "padding" => $attributes['postPadding']['desktop'],
                        "margin" => $attributes['postMargin']['desktop'],
                        "box-shadow" => $attributes['postShadow'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-label",
                    'type' => [
                        "background" => $attributes['headingBgColor'],
                        "color" => $attributes['headingColor'],
                        "border" => $attributes['headingBorderType'],
                        "border-radius" => $attributes['headingBorderRadius']['desktop'],
                        "padding" => $attributes['headingPadding']['desktop'],
                        "typography" => $attributes['headingTypography'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-label i",
                    'type' => [
                        "color" => $attributes['headingColor'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker ul li a.pxtr-latest-list img",
                    'type' => [
                        "width" => $attributes['imageWidth']['desktop']['val'] . $attributes['imageWidth']['desktop']['unit'],
                        "height" => $attributes['imageHeight']['desktop']['val'] . $attributes['imageHeight']['desktop']['unit'],
                        "margin-right" => $attributes['imageSpacing']['desktop']['val'] . $attributes['imageSpacing']['desktop']['unit'],
                        "border" => $attributes['imageBorderType'],
                        "border-radius" => $attributes['imageBorderRadius']['desktop'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker ul li a.pxtr-latest-list",
                    'type' => [
                        "color" => $attributes['titleColor'],
                        "typography" => $attributes['titleTypography'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker ul li a.pxtr-latest-list:hover",
                    'type' => [
                        "color" => $attributes['titleHoverColor'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-controls button.pxtr-news-ticker-action",
                    'type' => [
                        "width" => $attributes['navWidth']['desktop']['val'] . $attributes['navWidth']['desktop']['unit'],
                        "background" => $attributes['navBgColor'],
                        "border" => $attributes['navBorderType'],
                        "border-radius" => $attributes['navBorderRadius']['desktop'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-controls button.pxtr-news-ticker-action i",
                    'type' => [
                        "font-size" => $attributes['navIconSize']['desktop']['val'] . $attributes['navIconSize']['desktop']['unit'],
                        "color" => $attributes['navColor'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-controls button.pxtr-news-ticker-action:hover",
                    'type' => [
                        "background" => $attributes['navBgHoverColor'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-controls button.pxtr-news-ticker-action:hover i",
                    'type' => [
                        "color" => $attributes['navHoverColor'],
                    ],
                    ],
                ));
        ?>
        @media all and (max-width: 1024px){
            <?php if ($attributes['headingPosition'] === 'before' ) {  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-label i",
                    'type' => [
                        "margin-right" => $attributes['beforeIconSpacing']['tablet']['val'] . $attributes['beforeIconSpacing']['tablet']['unit'],
                    ],
                ]));
            } ?>
            <?php if ($attributes['headingPosition'] === 'after' ) {  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-label i",
                    'type' => [
                        "margin-left" => $attributes['afterIconSpacing']['tablet']['val'] . $attributes['afterIconSpacing']['tablet']['unit'],
                    ],
                ]));
            } ?>
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-block-wrapper",
                    'type' => [
                        "padding" => $attributes['advPadding']['tablet'],
                        "margin" => $attributes['advMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker",
                    'type' => [
                        "height" => $attributes['tickerHeight']['tablet']['val'] . $attributes['tickerHeight']['tablet']['unit'],
                        "border-radius" => $attributes['postBorderRadius']['tablet'],
                        "padding" => $attributes['postPadding']['tablet'],
                        "margin" => $attributes['postMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-label",
                    'type' => [
                        "border-radius" => $attributes['headingBorderRadius']['tablet'],
                        "padding" => $attributes['headingPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker ul li a.pxtr-latest-list img",
                    'type' => [
                        "width" => $attributes['imageWidth']['tablet']['val'] . $attributes['imageWidth']['tablet']['unit'],
                        "height" => $attributes['imageHeight']['tablet']['val'] . $attributes['imageHeight']['tablet']['unit'],
                        "margin-right" => $attributes['imageSpacing']['tablet']['val'] . $attributes['imageSpacing']['tablet']['unit'],
                        "border-radius" => $attributes['imageBorderRadius']['tablet'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-controls button.pxtr-news-ticker-action",
                    'type' => [
                        "width" => $attributes['navWidth']['tablet']['val'] . $attributes['navWidth']['tablet']['unit'],
                        "border-radius" => $attributes['navBorderRadius']['tablet'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-controls button.pxtr-news-ticker-action i",
                    'type' => [
                        "font-size" => $attributes['navIconSize']['tablet']['val'] . $attributes['navIconSize']['tablet']['unit'],
                    ],
                    ],
                ));
            ?>
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker{
                border-top-width: <?php echo esc_attr($attributes['postBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['postBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['postBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['postBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['postBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['postBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['postBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['postBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker .pxtr-news-ticker-label{
                border-top-width: <?php echo esc_attr($attributes['headingBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['headingBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['headingBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['headingBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['headingBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['headingBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['headingBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['headingBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker .pxtr-news-ticker-label{
                <?php if (!empty($attributes['headingTypography']['fontSize']['tablet']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['headingTypography']['fontSize']['tablet']['val']); ?><?php echo esc_attr($attributes['headingTypography']['fontSize']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['headingTypography']['lineHeight']['tablet']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['headingTypography']['lineHeight']['tablet']['val']); ?><?php echo esc_attr($attributes['headingTypography']['lineHeight']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['headingTypography']['letterSpacing']['tablet']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['headingTypography']['letterSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['headingTypography']['letterSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['headingTypography']['wordSpacing']['tablet']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['headingTypography']['wordSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['headingTypography']['wordSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker ul li a.pxtr-latest-list img{
                border-top-width: <?php echo esc_attr($attributes['imageBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['imageBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['imageBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['imageBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['imageBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['imageBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['imageBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['imageBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker ul li a.pxtr-latest-list{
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
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker .pxtr-news-ticker-controls button.pxtr-news-ticker-action{
                border-top-width: <?php echo esc_attr($attributes['navBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['navBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['navBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['navBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['navBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['navBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['navBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['navBorderType']['width']['tablet']['unit']); ?>;
            }
        }
        @media all and (max-width: 767px) {
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>.hidden-mobile{
                display: none;
            }
            <?php if ($attributes['headingPosition'] === 'before' ) {  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-label i",
                    'type' => [
                        "margin-right" => $attributes['beforeIconSpacing']['mobile']['val'] . $attributes['beforeIconSpacing']['mobile']['unit'],
                    ],
                ]));
            } ?>
            <?php if ($attributes['headingPosition'] === 'after' ) {  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-label i",
                    'type' => [
                        "margin-left" => $attributes['afterIconSpacing']['mobile']['val'] . $attributes['afterIconSpacing']['mobile']['unit'],
                    ],
                ]));
            } ?>
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-block-wrapper",
                    'type' => [
                        "padding" => $attributes['advPadding']['mobile'],
                        "margin" => $attributes['advMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker",
                    'type' => [
                        "height" => $attributes['tickerHeight']['mobile']['val'] . $attributes['tickerHeight']['mobile']['unit'],
                        "border-radius" => $attributes['postBorderRadius']['mobile'],
                        "padding" => $attributes['postPadding']['mobile'],
                        "margin" => $attributes['postMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-label",
                    'type' => [
                        "border-radius" => $attributes['headingBorderRadius']['mobile'],
                        "padding" => $attributes['headingPadding']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker ul li a.pxtr-latest-list img",
                    'type' => [
                        "width" => $attributes['imageWidth']['mobile']['val'] . $attributes['imageWidth']['mobile']['unit'],
                        "height" => $attributes['imageHeight']['mobile']['val'] . $attributes['imageHeight']['mobile']['unit'],
                        "margin-right" => $attributes['imageSpacing']['mobile']['val'] . $attributes['imageSpacing']['mobile']['unit'],
                        "border-radius" => $attributes['imageBorderRadius']['mobile'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-controls button.pxtr-news-ticker-action",
                    'type' => [
                        "width" => $attributes['navWidth']['mobile']['val'] . $attributes['navWidth']['mobile']['unit'],
                        "border-radius" => $attributes['navBorderRadius']['mobile'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-news-ticker .pxtr-news-ticker-controls button.pxtr-news-ticker-action i",
                    'type' => [
                        "font-size" => $attributes['navIconSize']['mobile']['val'] . $attributes['navIconSize']['mobile']['unit'],
                    ],
                    ],
                ));
            ?>
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker{
                border-top-width: <?php echo esc_attr($attributes['postBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['postBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['postBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['postBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['postBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['postBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['postBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['postBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker .pxtr-news-ticker-label{
                border-top-width: <?php echo esc_attr($attributes['headingBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['headingBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['headingBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['headingBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['headingBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['headingBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['headingBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['headingBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker .pxtr-news-ticker-label{
                <?php if (!empty($attributes['headingTypography']['fontSize']['mobile']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['headingTypography']['fontSize']['mobile']['val']); ?><?php echo esc_attr($attributes['headingTypography']['fontSize']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['headingTypography']['lineHeight']['mobile']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['headingTypography']['lineHeight']['mobile']['val']); ?><?php echo esc_attr($attributes['headingTypography']['lineHeight']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['headingTypography']['letterSpacing']['mobile']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['headingTypography']['letterSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['headingTypography']['letterSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['headingTypography']['wordSpacing']['mobile']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['headingTypography']['wordSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['headingTypography']['wordSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker ul li a.pxtr-latest-list img{
                border-top-width: <?php echo esc_attr($attributes['imageBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['imageBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['imageBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['imageBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['imageBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['imageBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['imageBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['imageBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker ul li a.pxtr-latest-list{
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
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-news-ticker .pxtr-news-ticker-controls button.pxtr-news-ticker-action{
                border-top-width: <?php echo esc_attr($attributes['navBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['navBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['navBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['navBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['navBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['navBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['navBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['navBorderType']['width']['mobile']['unit']); ?>;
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
	<div class="pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?> <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-block-wrapper">
            <div class="pxtr-blog-wrapper-<?php echo esc_attr( $attributes['yourId'] ); ?> pxtr-news-ticker " data-type="<?php echo esc_attr( $attributes['tickerType'] ); ?>" data-speed="<?php echo esc_attr($attributes['speedTicker']); ?>" data-direction="<?php echo esc_attr($attributes['tickerDirection']); ?>">
                <div class="pxtr-news-ticker-label">
                    <?php if ($attributes['headingPosition'] === 'before'): ?>
                        <i class="<?php echo esc_attr($attributes['headingIcon']); ?>"></i>
                    <?php endif; ?>
                    <?php echo esc_attr($attributes['headingText']); ?>
                    <?php if ($attributes['headingPosition'] === 'after'): ?>
                        <i class="<?php echo esc_attr($attributes['headingIcon']); ?>"></i>
                    <?php endif; ?>
                </div>
                    <div class="pxtr-news-ticker-box">
                      <div class="pxtr-news-ticker-wrap">
                        <ul class="pxtr-news-ticker-data pxtr-news-ticker-slides">
                        <?php
                        if ($post_query->have_posts()) :
                            while ($post_query->have_posts()) :
                                $post_query->the_post();
                                $post_ID = get_the_ID();
                                $post = get_post($post_ID);
                                setup_postdata($post);
                                $post_link = get_permalink($post);
                                $post_img = wp_get_attachment_url(get_post_thumbnail_id($post));
                                $thumbnail_id = get_post_thumbnail_id();
                                ?>
                            <li>
                                <a title="<?php echo esc_html(get_the_title($post)); ?>" href="<?php echo esc_url($post_link); ?>" class="pxtr-latest-list" <?php if ($attributes['checkNewTab']): ?> target="_blank" rel="noopener noreferrer" <?php endif; ?>>
                                    <?php if ($attributes['checkPostImage'] && $post_img): ?>
                                        <img src="<?php echo esc_url($post_img); ?>" title="<?php echo esc_html(get_the_title($thumbnail_id)); ?>" alt="<?php echo esc_html(get_the_title($thumbnail_id)); ?>" class="pxtr-latest-img"/>
                                        <?php endif; ?>
                                    <?php if ($attributes['titleLength'] > 0) : ?>
                                        <?php echo esc_html(wp_trim_words(get_the_title($post), $attributes['titleLength'], '')); ?>
                                    <?php endif; ?>
                                </a>
                            </li>
                            <?php
                            endwhile;
                        endif;
                        wp_reset_postdata();
                        ?>
                        </ul>
                      </div>
                    </div>
                    <div class="pxtr-news-ticker-controls pxtr-news-ticker-horizontal-controls">
                        <button type="button" class="pxtr-news-ticker-action pxtr-news-ticker-pause">
                         <i class="fa-solid fa-pause"></i>
                        </button>
                    </div>
            </div>
        </div>
	</div>
    <?php

    return ob_get_clean();
}
/**
 * Add post featured image to the REST API response
 */
function pxtr_news_ticker_featured_images_restapi( $data, $post, $context ) {

    $thumbnail_id = get_post_thumbnail_id( $post->ID );
    $thumbnail_url = wp_get_attachment_url( $thumbnail_id );

    if ( $thumbnail_url ) {
        $data->data['pxtr_featured_image_url'] = $thumbnail_url;
    }

	return $data;
  }
  add_filter( 'rest_prepare_post', 'pxtr_news_ticker_featured_images_restapi', 10, 3 );

