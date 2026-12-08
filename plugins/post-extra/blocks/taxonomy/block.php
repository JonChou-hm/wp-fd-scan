<?php 
/**
 * Callback function that renders the block on the front-end
 */
function pxtr_taxonomy_render_callback($attributes) {


    $i = ":100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic";
    $strCatTypography = isset($attributes['countTypography']['fontFamily']['value']) ? $attributes['countTypography']['fontFamily']['value'] : '';
	$strCatTypography = preg_replace('/\s+/', '+', $strCatTypography);
    $strTitleTypography = isset($attributes['titleTypography']['fontFamily']['value']) ? $attributes['titleTypography']['fontFamily']['value'] : '';
    $strTitleTypography = preg_replace('/\s+/', '+', $strTitleTypography);
    
    $attributes['align'] = isset($attributes['align']) && $attributes['align'] ? preg_replace('/[^A-Za-z0-9_ -]/', '', $attributes['align']) : '';
    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($strCatTypography)) { ?>
        @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($strCatTypography) . esc_attr($i)?>");
        <?php } if (!empty($strTitleTypography)) { ?>
        @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($strTitleTypography) . esc_attr($i)?>");
        <?php } ?>
        
        <?php    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap .pxtr-category-items",
                    'type' => [
                        "grid-template-columns" => "repeat(" . $attributes['columns']['desktop']['val'] . ", minmax(0, 1fr))",
                        "grid-column-gap" => $attributes['columnsGap']['desktop']['val'] . $attributes['columnsGap']['desktop']['unit'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap .pxtr-category-items",
                    'type' => [
                        "grid-row-gap" => $attributes['rowGap']['desktop']['val'] . $attributes['rowGap']['desktop']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap",
                    'type' => [
                        "padding" => $attributes['advPadding']['desktop'],
                        "margin" => $attributes['advMargin']['desktop'],
                        "z-index" => $attributes['advZindex'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a ",
                    'type' => [
                        "background" => $attributes['contBgColor'],
                        "border" => $attributes['contBorderType'],
                        "border-radius" => $attributes['contBorderRadius']['desktop'],
                        "padding" => $attributes['contPadding']['desktop'],
                        "box-shadow" => $attributes['contShadow'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover ",
                    'type' => [
                        "background" => $attributes['contBgHoverColor'],
                        "border" => $attributes['contHoverBorderType'],
                        "border-radius" => $attributes['contHoverBorderRadius']['desktop'],
                        "padding" => $attributes['contHoverPadding']['desktop'],
                        "box-shadow" => $attributes['contHoverShadow'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item:not(:last-child)",
                    'type' => [
                        "border-bottom-width" => $attributes['contTickness']['desktop']['val'] . $attributes['contTickness']['desktop']['unit'],
                    ],
                ])); 
                if (!empty($attributes['titleAlignment']['desktop'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item .cate-name",
                        'type' => [
                            "justify-content" => $attributes['titleAlignment']['desktop'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .count",
                    'type' => [
                        "background-color" => $attributes['countBgColor'],
                        "color" => $attributes['countColor'],
                        "border" => $attributes['countBorderType'],
                        "border-radius" => $attributes['countBorderRadius']['desktop'],
                        "box-shadow" => $attributes['countShadow'],
                        "typography" => $attributes['countTypography'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .count",
                    'type' => [
                        "height" => $attributes['countHeight']['desktop']['val'] . $attributes['countHeight']['desktop']['unit'],
                        "width" => $attributes['countHeight']['desktop']['val'] . $attributes['countHeight']['desktop']['unit'],
                        "line-height" => $attributes['countWidth']['desktop']['val'] . $attributes['countWidth']['desktop']['unit'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover .count",
                    'type' => [
                        "background-color" => $attributes['countBgHoverColor'],
                        "color" => $attributes['countHoverColor'],
                        "border" => $attributes['countHoverBorderType'],
                        "border-radius" => $attributes['countHoverBorderRadius']['desktop'],
                        "box-shadow" => $attributes['countHoverShadow'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .name",
                    'type' => [
                        "background" => $attributes['titleBgColor'],
                        "color" => $attributes['titleColor'],
                        "border" => $attributes['titleBorderType'],
                        "border-radius" => $attributes['titleBorderRadius']['desktop'],
                        "padding" => $attributes['titlePadding']['desktop'],
                        "box-shadow" => $attributes['titleShadow'],
                        "typography" => $attributes['titleTypography'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover .name",
                    'type' => [
                        "background" => $attributes['titleBgHoverColor'],
                        "color" => $attributes['titleHoverColor'],
                        "border" => $attributes['titleHoverBorderType'],
                        "border-radius" => $attributes['titleHoverBorderRadius']['desktop'],
                        "padding" => $attributes['titleHoverPadding']['desktop'],
                        "box-shadow" => $attributes['titleHoverShadow'],
                    ],
                ]));
        ?>
        @media all and (max-width: 1024px){
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap .pxtr-category-items",
                    'type' => [
                        "grid-template-columns" => "repeat(" . $attributes['columns']['tablet']['val'] . ", minmax(0, 1fr))",
                        "grid-column-gap" => $attributes['columnsGap']['tablet']['val'] . $attributes['columnsGap']['tablet']['unit'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap .pxtr-category-items",
                    'type' => [
                        "grid-row-gap" => $attributes['rowGap']['tablet']['val'] . $attributes['rowGap']['tablet']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap",
                    'type' => [
                        "padding" => $attributes['advPadding']['tablet'],
                        "margin" => $attributes['advMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a ",
                    'type' => [
                        "border-radius" => $attributes['contBorderRadius']['tablet'],
                        "padding" => $attributes['contPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover",
                    'type' => [
                        "border-radius" => $attributes['contHoverBorderRadius']['tablet'],
                        "padding" => $attributes['contHoverPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .name",
                    'type' => [
                        "border-radius" => $attributes['titleBorderRadius']['tablet'],
                        "padding" => $attributes['titlePadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover .name",
                    'type' => [
                        "border-radius" => $attributes['titleHoverBorderRadius']['tablet'],
                        "padding" => $attributes['titleHoverPadding']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item:not(:last-child)",
                    'type' => [
                        "border-bottom-width" => $attributes['contTickness']['tablet']['val'] . $attributes['contTickness']['tablet']['unit'],
                    ],
                ])); 
                if (!empty($attributes['titleAlignment']['tablet'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item .cate-name",
                        'type' => [
                            "justify-content" => $attributes['titleAlignment']['tablet'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .count",
                    'type' => [
                        "border-radius" => $attributes['countBorderRadius']['tablet'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .count",
                    'type' => [
                        "height" => $attributes['countHeight']['tablet']['val'] . $attributes['countHeight']['tablet']['unit'],
                        "width" => $attributes['countHeight']['tablet']['val'] . $attributes['countHeight']['tablet']['unit'],
                        "line-height" => $attributes['countWidth']['tablet']['val'] . $attributes['countWidth']['tablet']['unit'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover .count",
                    'type' => [
                        "border-radius" => $attributes['countHoverBorderRadius']['tablet'],
                    ],
                    ],
                ));
            ?>
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a{
                border-top-width: <?php echo esc_attr($attributes['contBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['contBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['contBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['contBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['contBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['contBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['contBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['contBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover{
                border-top-width: <?php echo esc_attr($attributes['contHoverBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['contHoverBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['contHoverBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['contHoverBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['contHoverBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['contHoverBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['contHoverBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['contHoverBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .count{
                border-top-width: <?php echo esc_attr($attributes['countBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['countBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['countBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['countBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['countBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['countBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['countBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['countBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover .count{
                border-top-width: <?php echo esc_attr($attributes['countHoverBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['countHoverBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['countHoverBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['countHoverBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['countHoverBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['countHoverBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['countHoverBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['countHoverBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .count{
                <?php if (!empty($attributes['countTypography']['fontSize']['tablet']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['countTypography']['fontSize']['tablet']['val']); ?><?php echo esc_attr($attributes['countTypography']['fontSize']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['countTypography']['lineHeight']['tablet']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['countTypography']['lineHeight']['tablet']['val']); ?><?php echo esc_attr($attributes['countTypography']['lineHeight']['tablet']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['countTypography']['letterSpacing']['tablet']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['countTypography']['letterSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['countTypography']['letterSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['countTypography']['wordSpacing']['tablet']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['countTypography']['wordSpacing']['tablet']['val']); ?><?php echo esc_attr($attributes['countTypography']['wordSpacing']['tablet']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .name{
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
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .name{
                border-top-width: <?php echo esc_attr($attributes['titleBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['titleBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['titleBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['titleBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['titleBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['titleBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['titleBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['titleBorderType']['width']['tablet']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover .name{
                border-top-width: <?php echo esc_attr($attributes['titleHoverBorderType']['width']['tablet']['top']); ?><?php echo esc_attr($attributes['titleHoverBorderType']['width']['tablet']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['titleHoverBorderType']['width']['tablet']['right']); ?><?php echo esc_attr($attributes['titleHoverBorderType']['width']['tablet']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['titleHoverBorderType']['width']['tablet']['bottom']); ?><?php echo esc_attr($attributes['titleHoverBorderType']['width']['tablet']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['titleHoverBorderType']['width']['tablet']['left']); ?><?php echo esc_attr($attributes['titleHoverBorderType']['width']['tablet']['unit']); ?>;
            }
        }
        @media all and (max-width: 767px) {
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>.hidden-mobile{
                display: none;
            }
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap .pxtr-category-items",
                    'type' => [
                        "grid-template-columns" => "repeat(" . $attributes['columns']['mobile']['val'] . ", minmax(0, 1fr))",
                        "grid-column-gap" => $attributes['columnsGap']['mobile']['val'] . $attributes['columnsGap']['mobile']['unit'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap .pxtr-category-items",
                    'type' => [
                        "grid-row-gap" => $attributes['rowGap']['mobile']['val'] . $attributes['rowGap']['mobile']['unit'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap",
                    'type' => [
                        "padding" => $attributes['advPadding']['mobile'],
                        "margin" => $attributes['advMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a ",
                    'type' => [
                        "border-radius" => $attributes['contBorderRadius']['mobile'],
                        "padding" => $attributes['contPadding']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover",
                    'type' => [
                        "border-radius" => $attributes['contHoverBorderRadius']['mobile'],
                        "padding" => $attributes['contHoverPadding']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover",
                    'type' => [
                        "border-radius" => $attributes['contHoverBorderRadius']['mobile'],
                        "padding" => $attributes['contHoverPadding']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .name",
                    'type' => [
                        "border-radius" => $attributes['titleBorderRadius']['mobile'],
                        "padding" => $attributes['titlePadding']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover .name",
                    'type' => [
                        "border-radius" => $attributes['titleHoverBorderRadius']['mobile'],
                        "padding" => $attributes['titleHoverPadding']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item:not(:last-child)",
                    'type' => [
                        "border-bottom-width" => $attributes['contTickness']['mobile']['val'] . $attributes['contTickness']['mobile']['unit'],
                    ],
                ])); 
                if (!empty($attributes['titleAlignment']['mobile'])) { 
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item .cate-name",
                        'type' => [
                            "justify-content" => $attributes['titleAlignment']['mobile'],
                        ],
                        ],
                    ));
                }
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .count",
                    'type' => [
                        "border-radius" => $attributes['countBorderRadius']['mobile'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .count",
                    'type' => [
                        "height" => $attributes['countHeight']['mobile']['val'] . $attributes['countHeight']['mobile']['unit'],
                        "width" => $attributes['countHeight']['mobile']['val'] . $attributes['countHeight']['mobile']['unit'],
                        "line-height" => $attributes['countWidth']['mobile']['val'] . $attributes['countWidth']['mobile']['unit'],
                    ],
                    ],
                ));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover .count",
                    'type' => [
                        "border-radius" => $attributes['countHoverBorderRadius']['mobile'],
                    ],
                    ],
                ));
            ?>
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a{
                border-top-width: <?php echo esc_attr($attributes['contBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['contBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['contBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['contBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['contBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['contBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['contBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['contBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover{
                border-top-width: <?php echo esc_attr($attributes['contHoverBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['contHoverBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['contHoverBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['contHoverBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['contHoverBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['contHoverBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['contHoverBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['contHoverBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .count{
                border-top-width: <?php echo esc_attr($attributes['countBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['countBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['countBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['countBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['countBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['countBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['countBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['countBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover .count{
                border-top-width: <?php echo esc_attr($attributes['countHoverBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['countHoverBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['countHoverBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['countHoverBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['countHoverBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['countHoverBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['countHoverBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['countHoverBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?>  .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .count{
                <?php if (!empty($attributes['countTypography']['fontSize']['mobile']['val'])) { ?>
                    font-size: <?php echo esc_attr($attributes['countTypography']['fontSize']['mobile']['val']); ?><?php echo esc_attr($attributes['countTypography']['fontSize']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['countTypography']['lineHeight']['mobile']['val'])) { ?>
                    line-height: <?php echo esc_attr($attributes['countTypography']['lineHeight']['mobile']['val']); ?><?php echo esc_attr($attributes['countTypography']['lineHeight']['mobile']['unit']); ?>;
                <?php } ?>
                <?php if (!empty($attributes['countTypography']['letterSpacing']['mobile']['val'])) { ?>
                    letter-spacing: <?php echo esc_attr($attributes['countTypography']['letterSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['countTypography']['letterSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
                <?php if (!empty($attributes['countTypography']['wordSpacing']['mobile']['val'])) { ?>
                    word-spacing: <?php echo esc_attr($attributes['countTypography']['wordSpacing']['mobile']['val']); ?><?php echo esc_attr($attributes['countTypography']['wordSpacing']['mobile']['unit']); ?>;   
                <?php } ?>
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .name{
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
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a .name{
                border-top-width: <?php echo esc_attr($attributes['titleBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['titleBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['titleBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['titleBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['titleBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['titleBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['titleBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['titleBorderType']['width']['mobile']['unit']); ?>;
            }
            .pxtr-block-container-<?php echo esc_attr($attributes['yourId']); ?> .pxtr-category-items-wrap.style-one .pxtr-category-items li.pxtr-category-item a:hover .name{
                border-top-width: <?php echo esc_attr($attributes['titleHoverBorderType']['width']['mobile']['top']); ?><?php echo esc_attr($attributes['titleHoverBorderType']['width']['mobile']['unit']); ?>;
                border-right-width: <?php echo esc_attr($attributes['titleHoverBorderType']['width']['mobile']['right']); ?><?php echo esc_attr($attributes['titleHoverBorderType']['width']['mobile']['unit']); ?>;
                border-bottom-width: <?php echo esc_attr($attributes['titleHoverBorderType']['width']['mobile']['bottom']); ?><?php echo esc_attr($attributes['titleHoverBorderType']['width']['mobile']['unit']); ?>;
                border-left-width: <?php echo esc_attr($attributes['titleHoverBorderType']['width']['mobile']['left']); ?><?php echo esc_attr($attributes['titleHoverBorderType']['width']['mobile']['unit']); ?>;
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
        <div class="pxtr-category-items-wrap <?php echo esc_attr( $attributes['layouts'] ); ?>">
			<ul class="pxtr-category-items pxtr-grid">
				<?php $arrLength = []; 
                if ( ! empty( $attributes['categoryArray'] ) ) {
                    $decoded = json_decode( $attributes['categoryArray'] );
                    if ( is_array( $decoded ) || is_object( $decoded ) ) {
                        $arrLength = $decoded;
                    }
                }
				foreach ( $arrLength as $category ) {
                    $cate           = null;
                    $category_link  = '';
                    $category_count = 0;

                    if ( ! empty( $category->value ) ) {
                        $cate = get_category_by_slug( sanitize_title( $category->value ) );
                    }

                    if ( $cate ) {
                        $category_link  = get_category_link( $cate->term_id );
                        $category_count = (int) $cate->count;
                    }
					?>
					<li class="pxtr-category-item">
						<a href="<?php echo esc_attr($category_link); ?>">
                            <span class="cate-overlay"></span>
                            <span class="cate-name">
                            <?php if ($attributes['checkTitle']) { ?>
                                <span class="name"><?php echo esc_html( $category->value ); ?></span>
                            <?php } ?>
                            <?php if ($attributes['checkCount']) { ?>
                                <span class="count"><?php echo esc_attr( $category_count ); ?></span>
                            <?php } ?>
                            </span>
						</a>
					</li>
					<?php
				}
				?>
			</ul>
		</div>
    </div>
    <?php

    return ob_get_clean();
}
/**
 * Add post featured image to the REST API response
 */
function pxtr_taxonomy_featured_images_restapi( $data, $post, $context ) {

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
  add_filter( 'rest_prepare_post', 'pxtr_taxonomy_featured_images_restapi', 10, 3 );
