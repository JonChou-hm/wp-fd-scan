<?php 
/**
 * Callback function that renders the single post title block on the front-end
 */
function pxtr_single_post_comment_render_callback($attributes) {

    $i = ":100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic";
    $commentAreaTitleTypography = isset($attributes['commentAreaTitleTypography']['fontFamily']['value']) ? $attributes['commentAreaTitleTypography']['fontFamily']['value'] : '';
	$commentAreaTitleTypography = preg_replace('/\s+/', '+', $commentAreaTitleTypography);
    $commentUserNameTypography = isset($attributes['commentUserNameTypography']['fontFamily']['value']) ? $attributes['commentUserNameTypography']['fontFamily']['value'] : '';
	$commentUserNameTypography = preg_replace('/\s+/', '+', $commentUserNameTypography);
    $commentUserDateTypography = isset($attributes['commentUserDateTypography']['fontFamily']['value']) ? $attributes['commentUserDateTypography']['fontFamily']['value'] : '';
	$commentUserDateTypography = preg_replace('/\s+/', '+', $commentUserDateTypography);
    $commentUserTextTypography = isset($attributes['commentUserTextTypography']['fontFamily']['value']) ? $attributes['commentUserTextTypography']['fontFamily']['value'] : '';
	$commentUserTextTypography = preg_replace('/\s+/', '+', $commentUserTextTypography);
    $commentUserBtnTypography = isset($attributes['commentUserBtnTypography']['fontFamily']['value']) ? $attributes['commentUserBtnTypography']['fontFamily']['value'] : '';
	$commentUserBtnTypography = preg_replace('/\s+/', '+', $commentUserBtnTypography);
    $commentUserBtnHoverTypography = isset($attributes['commentUserBtnHoverTypography']['fontFamily']['value']) ? $attributes['commentUserBtnHoverTypography']['fontFamily']['value'] : '';
	$commentUserBtnHoverTypography = preg_replace('/\s+/', '+', $commentUserBtnHoverTypography);
    $commentFormTitleTypography = isset($attributes['commentFormTitleTypography']['fontFamily']['value']) ? $attributes['commentFormTitleTypography']['fontFamily']['value'] : '';
	$commentFormTitleTypography = preg_replace('/\s+/', '+', $commentFormTitleTypography);
    $commentFormlabelTypography = isset($attributes['commentFormlabelTypography']['fontFamily']['value']) ? $attributes['commentFormlabelTypography']['fontFamily']['value'] : '';
	$commentFormlabelTypography = preg_replace('/\s+/', '+', $commentFormlabelTypography);
    $commentFormTextTypography = isset($attributes['commentFormTextTypography']['fontFamily']['value']) ? $attributes['commentFormTextTypography']['fontFamily']['value'] : '';
	$commentFormTextTypography = preg_replace('/\s+/', '+', $commentFormTextTypography);
    $commentFormBtnTypography = isset($attributes['commentFormBtnTypography']['fontFamily']['value']) ? $attributes['commentFormBtnTypography']['fontFamily']['value'] : '';
	$commentFormBtnTypography = preg_replace('/\s+/', '+', $commentFormBtnTypography);
    $commentFormBtnHoverTypography = isset($attributes['commentFormBtnHoverTypography']['fontFamily']['value']) ? $attributes['commentFormBtnHoverTypography']['fontFamily']['value'] : '';
	$commentFormBtnHoverTypography = preg_replace('/\s+/', '+', $commentFormBtnHoverTypography);
    
    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($commentAreaTitleTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentAreaTitleTypography) . esc_attr($i)?>");
        <?php } 
            if (!empty($commentUserNameTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentUserNameTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($commentUserDateTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentUserDateTypography) . esc_attr($i)?>");
        <?php } 
            if (!empty($commentUserTextTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentUserTextTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($commentUserBtnTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentUserBtnTypography) . esc_attr($i)?>");
        <?php } 
            if (!empty($commentUserBtnHoverTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentUserBtnHoverTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($commentFormTitleTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentFormTitleTypography) . esc_attr($i)?>");
        <?php } 
            if (!empty($commentFormlabelTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentFormlabelTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($commentFormTextTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentFormTextTypography) . esc_attr($i)?>");
        <?php } 
            if (!empty($commentFormBtnTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentFormBtnTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($commentFormBtnHoverTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($commentFormBtnHoverTypography) . esc_attr($i)?>");
        <?php } ?>

        <?php              
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment",
                    'type' => [
                        "background-color" => $attributes['commentAreaBgColor'],
                        "border" => $attributes['commentAreaBorderType'],
                        "border-radius" => $attributes['commentAreaBorderRadius']['desktop'],
                        "padding" => $attributes['commentAreaPadding']['desktop'],
                        "margin" => $attributes['commentAreaMargin']['desktop'],
                        "box-shadow" => $attributes['commentAreaShadow'],
                    ],
                ]));           
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comments-title",
                    'type' => [
                        "text-align" => $attributes['commentAreaTitleAlignment']['desktop'],
                        "color" => $attributes['commentAreaTitleColor'],
                        "background-color" => $attributes['commentAreaTitleBgColor'],
                        "typography" => $attributes['commentAreaTitleTypography'],
                        "border" => $attributes['commentAreaTitleBorderType'],
                        "border-radius" => $attributes['commentAreaTitleBorderRadius']['desktop'],
                        "padding" => $attributes['commentAreaTitlePadding']['desktop'],
                        "margin" => $attributes['commentAreaTitleMargin']['desktop'],
                        "box-shadow" => $attributes['commentAreaTitleShadow'],
                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .fn a",
                    'type' => [
                        "color" => $attributes['commentUserNameColor'],
                        "typography" => $attributes['commentUserNameTypography'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-metadata a time",
                    'type' => [
                        "color" => $attributes['commentUserDateColor'],
                        "typography" => $attributes['commentUserDateTypography'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-author.vcard .says, .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-content p",
                    'type' => [
                        "color" => $attributes['commentUserTextColor'],
                        "typography" => $attributes['commentUserTextTypography'],
                    ],
                ]));             
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment article.comment-body",
                    'type' => [
                        "background-color" => $attributes['commentUserBoxBgColor'],
                        "border" => $attributes['commentUserBoxBorderType'],
                        "border-radius" => $attributes['commentUserBoxBorderRadius']['desktop'],
                        "padding" => $attributes['commentUserBoxPadding']['desktop'],
                        "margin" => $attributes['commentUserBoxMargin']['desktop'],
                        "box-shadow" => $attributes['commentUserBoxShadow'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-author.vcard img",
                    'type' => [
                        "height" => $attributes['commentUserImgSize']['desktop']['val'] . $attributes['commentUserImgSize']['desktop']['unit'],
                        "width" => $attributes['commentUserImgSize']['desktop']['val'] . $attributes['commentUserImgSize']['desktop']['unit'],
                        "border" => $attributes['commentUserImgBorderType'],
                        "border-radius" => $attributes['commentUserImgBorderRadius']['desktop'],
                        "margin" => $attributes['commentUserImgMargin']['desktop'],
                        "box-shadow" => $attributes['commentUserImgShadow'],
                    ],
                    ],
                ));

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-body .reply",
                    'type' => [
                        "text-align" => $attributes['commentUserBtnAlignment']['desktop'],
                    ],
                ]));           
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-body .comment-reply-link",
                    'type' => [
                        "color" => $attributes['commentUserBtnColor'],
                        "background-color" => $attributes['commentUserBtnBgColor'],
                        "typography" => $attributes['commentUserBtnTypography'],
                        "border" => $attributes['commentUserBtnBorderType'],
                        "border-radius" => $attributes['commentUserBtnBorderRadius']['desktop'],
                        "padding" => $attributes['commentUserBtnPadding']['desktop'],
                        "margin" => $attributes['commentUserBtnMargin']['desktop'],
                        "box-shadow" => $attributes['commentUserBtnShadow'],
                    ],
                ]));              
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-body .comment-reply-link:hover",
                    'type' => [
                        "color" => $attributes['commentUserBtnHoverColor'],
                        "background-color" => $attributes['commentUserBtnHoverBgColor'],
                        "typography" => $attributes['commentUserBtnHoverTypography'],
                        "border" => $attributes['commentUserBtnHoverBorderType'],
                        "border-radius" => $attributes['commentUserBtnHoverBorderRadius']['desktop'],
                        "padding" => $attributes['commentUserBtnHoverPadding']['desktop'],
                        "margin" => $attributes['commentUserBtnHoverMargin']['desktop'],
                        "box-shadow" => $attributes['commentUserBtnHoverShadow'],
                    ],
                ])); 
                $attributes['commentFormTitleColor']['force'] = true; 
                $attributes['commentFormTitleTypography']['force'] = true; 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment #reply-title",
                    'type' => [
                        "color" => $attributes['commentFormTitleColor'],
                        "typography" => $attributes['commentFormTitleTypography'],
                    ],
                ])); 
                $attributes['commentFormlabelColor']['force'] = true;  
                $attributes['commentFormlabelTypography']['force'] = true;  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment form label",
                    'type' => [
                        "color" => $attributes['commentFormlabelColor'],
                        "typography" => $attributes['commentFormlabelTypography'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .required",
                    'type' => [
                        "color" => $attributes['commentFormRequiredColor'],
                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment input[type=text], 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment input[type=email],
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment input[type=url],
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment textarea",
                    'type' => [
                        "color" => $attributes['commentFormTextColor'],
                        "background-color" => $attributes['commentFormBgColor'],
                        "typography" => $attributes['commentFormTextTypography'],
                        "border" => $attributes['commentFormTextBorderType'],
                        "border-radius" => $attributes['commentFormTextBorderRadius']['desktop'],
                        "padding" => $attributes['commentFormTextPadding']['desktop'],
                        "margin" => $attributes['commentFormTextMargin']['desktop'],
                        "box-shadow" => $attributes['commentFormTextShadow'],
                    ],
                ]));                 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .form-submit input[type=button], .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .form-submit input[type=submit]",
                    'type' => [
                        "color" => $attributes['commentFormBtnColor'],
                        "background-color" => $attributes['commentFormBtnBgColor'],
                        "typography" => $attributes['commentFormBtnTypography'],
                        "border" => $attributes['commentFormBtnBorderType'],
                        "border-radius" => $attributes['commentFormBtnBorderRadius']['desktop'],
                        "padding" => $attributes['commentFormBtnPadding']['desktop'],
                        "margin" => $attributes['commentFormBtnMargin']['desktop'],
                        "box-shadow" => $attributes['commentFormBtnShadow'],
                    ],
                ]));              
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .form-submit input[type=button]:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .form-submit input[type=submit]:hover",
                    'type' => [
                        "color" => $attributes['commentFormBtnHoverColor'],
                        "background-color" => $attributes['commentFormBtnHoverBgColor'],
                        "typography" => $attributes['commentFormBtnHoverTypography'],
                        "border" => $attributes['commentFormBtnHoverBorderType'],
                        "border-radius" => $attributes['commentFormBtnHoverBorderRadius']['desktop'],
                        "padding" => $attributes['commentFormBtnHoverPadding']['desktop'],
                        "margin" => $attributes['commentFormBtnHoverMargin']['desktop'],
                        "box-shadow" => $attributes['commentFormBtnHoverShadow'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-comment-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment",
                    'type' => [
                        "border-width" => $attributes['commentAreaBorderType']['width']['tablet'],
                        "border-radius" => $attributes['commentAreaBorderRadius']['tablet'],
                        "padding" => $attributes['commentAreaPadding']['tablet'],
                        "margin" => $attributes['commentAreaMargin']['tablet'],
                    ],
                ]));           
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comments-title",
                    'type' => [
                        "text-align" => $attributes['commentAreaTitleAlignment']['tablet'],
                        "font-size" => $attributes['commentAreaTitleTypography']['fontSize']['tablet']['val'].$attributes['commentAreaTitleTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentAreaTitleTypography']['letterSpacing']['tablet']['val'].$attributes['commentAreaTitleTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentAreaTitleTypography']['wordSpacing']['tablet']['val'].$attributes['commentAreaTitleTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentAreaTitleTypography']['lineHeight']['tablet']['val'].$attributes['commentAreaTitleTypography']['lineHeight']['tablet']['unit'],
                        "border" => $attributes['commentAreaTitleBorderType']['width']['tablet'],
                        "border-radius" => $attributes['commentAreaTitleBorderRadius']['tablet'],
                        "padding" => $attributes['commentAreaTitlePadding']['tablet'],
                        "margin" => $attributes['commentAreaTitleMargin']['tablet'],
                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .fn a",
                    'type' => [
                        "font-size" => $attributes['commentUserNameTypography']['fontSize']['tablet']['val'].$attributes['commentUserNameTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentUserNameTypography']['letterSpacing']['tablet']['val'].$attributes['commentUserNameTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentUserNameTypography']['wordSpacing']['tablet']['val'].$attributes['commentUserNameTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentUserNameTypography']['lineHeight']['tablet']['val'].$attributes['commentUserNameTypography']['lineHeight']['tablet']['unit'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-metadata a time",
                    'type' => [
                        "font-size" => $attributes['commentUserDateTypography']['fontSize']['tablet']['val'].$attributes['commentUserDateTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentUserDateTypography']['letterSpacing']['tablet']['val'].$attributes['commentUserDateTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentUserDateTypography']['wordSpacing']['tablet']['val'].$attributes['commentUserDateTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentUserDateTypography']['lineHeight']['tablet']['val'].$attributes['commentUserDateTypography']['lineHeight']['tablet']['unit'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-author.vcard .says, .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-content p",
                    'type' => [
                        "font-size" => $attributes['commentUserTextTypography']['fontSize']['tablet']['val'].$attributes['commentUserTextTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentUserTextTypography']['letterSpacing']['tablet']['val'].$attributes['commentUserTextTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentUserTextTypography']['wordSpacing']['tablet']['val'].$attributes['commentUserTextTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentUserTextTypography']['lineHeight']['tablet']['val'].$attributes['commentUserTextTypography']['lineHeight']['tablet']['unit'],
                    ],
                ]));             
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment article.comment-body",
                    'type' => [
                        "border" => $attributes['commentUserBoxBorderType']['width']['tablet'],
                        "border-radius" => $attributes['commentUserBoxBorderRadius']['tablet'],
                        "padding" => $attributes['commentUserBoxPadding']['tablet'],
                        "margin" => $attributes['commentUserBoxMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-author.vcard img",
                    'type' => [
                        "height" => $attributes['commentUserImgSize']['tablet']['val'] . $attributes['commentUserImgSize']['tablet']['unit'],
                        "width" => $attributes['commentUserImgSize']['tablet']['val'] . $attributes['commentUserImgSize']['tablet']['unit'],
                        "border-width" => $attributes['commentUserImgBorderType']['width']['tablet'],
                        "border-radius" => $attributes['commentUserImgBorderRadius']['tablet'],
                        "margin" => $attributes['commentUserImgMargin']['tablet'],
                    ],
                    ],
                ));

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-body .reply",
                    'type' => [
                        "text-align" => $attributes['commentUserBtnAlignment']['tablet'],
                    ],
                ]));           
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-body .comment-reply-link",
                    'type' => [
                        "font-size" => $attributes['commentUserBtnTypography']['fontSize']['tablet']['val'].$attributes['commentUserBtnTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentUserBtnTypography']['letterSpacing']['tablet']['val'].$attributes['commentUserBtnTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentUserBtnTypography']['wordSpacing']['tablet']['val'].$attributes['commentUserBtnTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentUserBtnTypography']['lineHeight']['tablet']['val'].$attributes['commentUserBtnTypography']['lineHeight']['tablet']['unit'],
                        "border-width" => $attributes['commentUserBtnBorderType']['width']['tablet'],
                        "border-radius" => $attributes['commentUserBtnBorderRadius']['tablet'],
                        "padding" => $attributes['commentUserBtnPadding']['tablet'],
                        "margin" => $attributes['commentUserBtnMargin']['tablet'],
                    ],
                ]));              
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-body .comment-reply-link:hover",
                    'type' => [
                        "font-size" => $attributes['commentUserBtnHoverTypography']['fontSize']['tablet']['val'].$attributes['commentUserBtnHoverTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentUserBtnHoverTypography']['letterSpacing']['tablet']['val'].$attributes['commentUserBtnHoverTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentUserBtnHoverTypography']['wordSpacing']['tablet']['val'].$attributes['commentUserBtnHoverTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentUserBtnHoverTypography']['lineHeight']['tablet']['val'].$attributes['commentUserBtnHoverTypography']['lineHeight']['tablet']['unit'],
                        "border-width" => $attributes['commentUserBtnHoverBorderType']['width']['tablet'],
                        "border-radius" => $attributes['commentUserBtnHoverBorderRadius']['tablet'],
                        "padding" => $attributes['commentUserBtnHoverPadding']['tablet'],
                        "margin" => $attributes['commentUserBtnHoverMargin']['tablet'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment #reply-title",
                    'type' => [
                        "font-size" => $attributes['commentFormTitleTypography']['fontSize']['tablet']['val'].$attributes['commentFormTitleTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentFormTitleTypography']['letterSpacing']['tablet']['val'].$attributes['commentFormTitleTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentFormTitleTypography']['wordSpacing']['tablet']['val'].$attributes['commentFormTitleTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentFormTitleTypography']['lineHeight']['tablet']['val'].$attributes['commentFormTitleTypography']['lineHeight']['tablet']['unit'],
                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment form label",
                    'type' => [
                        "font-size" => $attributes['commentFormlabelTypography']['fontSize']['tablet']['val'].$attributes['commentFormlabelTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentFormlabelTypography']['letterSpacing']['tablet']['val'].$attributes['commentFormlabelTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentFormlabelTypography']['wordSpacing']['tablet']['val'].$attributes['commentFormlabelTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentFormlabelTypography']['lineHeight']['tablet']['val'].$attributes['commentFormlabelTypography']['lineHeight']['tablet']['unit'],
                    ],
                ]));     
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment input[type=text], 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment input[type=email],
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment input[type=url],
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment textarea",
                    'type' => [
                        "font-size" => $attributes['commentFormTextTypography']['fontSize']['tablet']['val'].$attributes['commentFormTextTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentFormTextTypography']['letterSpacing']['tablet']['val'].$attributes['commentFormTextTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentFormTextTypography']['wordSpacing']['tablet']['val'].$attributes['commentFormTextTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentFormTextTypography']['lineHeight']['tablet']['val'].$attributes['commentFormTextTypography']['lineHeight']['tablet']['unit'],
                        "border-width" => $attributes['commentFormTextBorderType']['width']['tablet'],
                        "border-radius" => $attributes['commentFormTextBorderRadius']['tablet'],
                        "padding" => $attributes['commentFormTextPadding']['tablet'],
                        "margin" => $attributes['commentFormTextMargin']['tablet'],
                    ],
                ]));                 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .form-submit input[type=button], .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .form-submit input[type=submit]",
                    'type' => [
                        "font-size" => $attributes['commentFormBtnTypography']['fontSize']['tablet']['val'].$attributes['commentFormBtnTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentFormBtnTypography']['letterSpacing']['tablet']['val'].$attributes['commentFormBtnTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentFormBtnTypography']['wordSpacing']['tablet']['val'].$attributes['commentFormBtnTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentFormBtnTypography']['lineHeight']['tablet']['val'].$attributes['commentFormBtnTypography']['lineHeight']['tablet']['unit'],
                        "border-width" => $attributes['commentFormBtnBorderType']['width']['tablet'],
                        "border-radius" => $attributes['commentFormBtnBorderRadius']['tablet'],
                        "padding" => $attributes['commentFormBtnPadding']['tablet'],
                        "margin" => $attributes['commentFormBtnMargin']['tablet'],
                    ],
                ]));              
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .form-submit input[type=button]:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .form-submit input[type=submit]:hover",
                    'type' => [
                        "font-size" => $attributes['commentFormBtnHoverTypography']['fontSize']['tablet']['val'].$attributes['commentFormBtnHoverTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['commentFormBtnHoverTypography']['letterSpacing']['tablet']['val'].$attributes['commentFormBtnHoverTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['commentFormBtnHoverTypography']['wordSpacing']['tablet']['val'].$attributes['commentFormBtnHoverTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['commentFormBtnHoverTypography']['lineHeight']['tablet']['val'].$attributes['commentFormBtnHoverTypography']['lineHeight']['tablet']['unit'],
                        "border-width" => $attributes['commentFormBtnHoverBorderType']['width']['tablet'],
                        "border-radius" => $attributes['commentFormBtnHoverBorderRadius']['tablet'],
                        "padding" => $attributes['commentFormBtnHoverPadding']['tablet'],
                        "margin" => $attributes['commentFormBtnHoverMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-comment-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment",
                    'type' => [
                        "border-width" => $attributes['commentAreaBorderType']['width']['mobile'],
                        "border-radius" => $attributes['commentAreaBorderRadius']['mobile'],
                        "padding" => $attributes['commentAreaPadding']['mobile'],
                        "margin" => $attributes['commentAreaMargin']['mobile'],
                    ],
                ]));           
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comments-title",
                    'type' => [
                        "text-align" => $attributes['commentAreaTitleAlignment']['mobile'],
                        "font-size" => $attributes['commentAreaTitleTypography']['fontSize']['mobile']['val'].$attributes['commentAreaTitleTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentAreaTitleTypography']['letterSpacing']['mobile']['val'].$attributes['commentAreaTitleTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentAreaTitleTypography']['wordSpacing']['mobile']['val'].$attributes['commentAreaTitleTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentAreaTitleTypography']['lineHeight']['mobile']['val'].$attributes['commentAreaTitleTypography']['lineHeight']['mobile']['unit'],
                        "border" => $attributes['commentAreaTitleBorderType']['width']['mobile'],
                        "border-radius" => $attributes['commentAreaTitleBorderRadius']['mobile'],
                        "padding" => $attributes['commentAreaTitlePadding']['mobile'],
                        "margin" => $attributes['commentAreaTitleMargin']['mobile'],
                    ],
                ]));  
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .fn a",
                    'type' => [
                        "font-size" => $attributes['commentUserNameTypography']['fontSize']['mobile']['val'].$attributes['commentUserNameTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentUserNameTypography']['letterSpacing']['mobile']['val'].$attributes['commentUserNameTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentUserNameTypography']['wordSpacing']['mobile']['val'].$attributes['commentUserNameTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentUserNameTypography']['lineHeight']['mobile']['val'].$attributes['commentUserNameTypography']['lineHeight']['mobile']['unit'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-metadata a time",
                    'type' => [
                        "font-size" => $attributes['commentUserDateTypography']['fontSize']['mobile']['val'].$attributes['commentUserDateTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentUserDateTypography']['letterSpacing']['mobile']['val'].$attributes['commentUserDateTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentUserDateTypography']['wordSpacing']['mobile']['val'].$attributes['commentUserDateTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentUserDateTypography']['lineHeight']['mobile']['val'].$attributes['commentUserDateTypography']['lineHeight']['mobile']['unit'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-author.vcard .says, .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-content p",
                    'type' => [
                        "font-size" => $attributes['commentUserTextTypography']['fontSize']['mobile']['val'].$attributes['commentUserTextTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentUserTextTypography']['letterSpacing']['mobile']['val'].$attributes['commentUserTextTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentUserTextTypography']['wordSpacing']['mobile']['val'].$attributes['commentUserTextTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentUserTextTypography']['lineHeight']['mobile']['val'].$attributes['commentUserTextTypography']['lineHeight']['mobile']['unit'],
                    ],
                ]));             
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment article.comment-body",
                    'type' => [
                        "border" => $attributes['commentUserBoxBorderType']['width']['mobile'],
                        "border-radius" => $attributes['commentUserBoxBorderRadius']['mobile'],
                        "padding" => $attributes['commentUserBoxPadding']['mobile'],
                        "margin" => $attributes['commentUserBoxMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-author.vcard img",
                    'type' => [
                        "height" => $attributes['commentUserImgSize']['mobile']['val'] . $attributes['commentUserImgSize']['mobile']['unit'],
                        "width" => $attributes['commentUserImgSize']['mobile']['val'] . $attributes['commentUserImgSize']['mobile']['unit'],
                        "border-width" => $attributes['commentUserImgBorderType']['width']['mobile'],
                        "border-radius" => $attributes['commentUserImgBorderRadius']['mobile'],
                        "margin" => $attributes['commentUserImgMargin']['mobile'],
                    ],
                    ],
                ));

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-body .reply",
                    'type' => [
                        "text-align" => $attributes['commentUserBtnAlignment']['mobile'],
                    ],
                ]));           
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-body .comment-reply-link",
                    'type' => [
                        "font-size" => $attributes['commentUserBtnTypography']['fontSize']['mobile']['val'].$attributes['commentUserBtnTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentUserBtnTypography']['letterSpacing']['mobile']['val'].$attributes['commentUserBtnTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentUserBtnTypography']['wordSpacing']['mobile']['val'].$attributes['commentUserBtnTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentUserBtnTypography']['lineHeight']['mobile']['val'].$attributes['commentUserBtnTypography']['lineHeight']['mobile']['unit'],
                        "border-width" => $attributes['commentUserBtnBorderType']['width']['mobile'],
                        "border-radius" => $attributes['commentUserBtnBorderRadius']['mobile'],
                        "padding" => $attributes['commentUserBtnPadding']['mobile'],
                        "margin" => $attributes['commentUserBtnMargin']['mobile'],
                    ],
                ]));              
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .comment-body .comment-reply-link:hover",
                    'type' => [
                        "font-size" => $attributes['commentUserBtnHoverTypography']['fontSize']['mobile']['val'].$attributes['commentUserBtnHoverTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentUserBtnHoverTypography']['letterSpacing']['mobile']['val'].$attributes['commentUserBtnHoverTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentUserBtnHoverTypography']['wordSpacing']['mobile']['val'].$attributes['commentUserBtnHoverTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentUserBtnHoverTypography']['lineHeight']['mobile']['val'].$attributes['commentUserBtnHoverTypography']['lineHeight']['mobile']['unit'],
                        "border-width" => $attributes['commentUserBtnHoverBorderType']['width']['mobile'],
                        "border-radius" => $attributes['commentUserBtnHoverBorderRadius']['mobile'],
                        "padding" => $attributes['commentUserBtnHoverPadding']['mobile'],
                        "margin" => $attributes['commentUserBtnHoverMargin']['mobile'],
                    ],
                ])); 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment #reply-title",
                    'type' => [
                        "font-size" => $attributes['commentFormTitleTypography']['fontSize']['mobile']['val'].$attributes['commentFormTitleTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentFormTitleTypography']['letterSpacing']['mobile']['val'].$attributes['commentFormTitleTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentFormTitleTypography']['wordSpacing']['mobile']['val'].$attributes['commentFormTitleTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentFormTitleTypography']['lineHeight']['mobile']['val'].$attributes['commentFormTitleTypography']['lineHeight']['mobile']['unit'],
                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment form label",
                    'type' => [
                        "font-size" => $attributes['commentFormlabelTypography']['fontSize']['mobile']['val'].$attributes['commentFormlabelTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentFormlabelTypography']['letterSpacing']['mobile']['val'].$attributes['commentFormlabelTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentFormlabelTypography']['wordSpacing']['mobile']['val'].$attributes['commentFormlabelTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentFormlabelTypography']['lineHeight']['mobile']['val'].$attributes['commentFormlabelTypography']['lineHeight']['mobile']['unit'],
                    ],
                ]));    
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment input[type=text], 
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment input[type=email],
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment input[type=url],
                                .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment textarea",
                    'type' => [
                        "font-size" => $attributes['commentFormTextTypography']['fontSize']['mobile']['val'].$attributes['commentFormTextTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentFormTextTypography']['letterSpacing']['mobile']['val'].$attributes['commentFormTextTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentFormTextTypography']['wordSpacing']['mobile']['val'].$attributes['commentFormTextTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentFormTextTypography']['lineHeight']['mobile']['val'].$attributes['commentFormTextTypography']['lineHeight']['mobile']['unit'],
                        "border-width" => $attributes['commentFormTextBorderType']['width']['mobile'],
                        "border-radius" => $attributes['commentFormTextBorderRadius']['mobile'],
                        "padding" => $attributes['commentFormTextPadding']['mobile'],
                        "margin" => $attributes['commentFormTextMargin']['mobile'],
                    ],
                ]));                 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .form-submit input[type=button], .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .form-submit input[type=submit]",
                    'type' => [
                        "font-size" => $attributes['commentFormBtnTypography']['fontSize']['mobile']['val'].$attributes['commentFormBtnTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentFormBtnTypography']['letterSpacing']['mobile']['val'].$attributes['commentFormBtnTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentFormBtnTypography']['wordSpacing']['mobile']['val'].$attributes['commentFormBtnTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentFormBtnTypography']['lineHeight']['mobile']['val'].$attributes['commentFormBtnTypography']['lineHeight']['mobile']['unit'],
                        "border-width" => $attributes['commentFormBtnBorderType']['width']['mobile'],
                        "border-radius" => $attributes['commentFormBtnBorderRadius']['mobile'],
                        "padding" => $attributes['commentFormBtnPadding']['mobile'],
                        "margin" => $attributes['commentFormBtnMargin']['mobile'],
                    ],
                ]));              
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .form-submit input[type=button]:hover, .pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-comment .form-submit input[type=submit]:hover",
                    'type' => [
                        "font-size" => $attributes['commentFormBtnHoverTypography']['fontSize']['mobile']['val'].$attributes['commentFormBtnHoverTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['commentFormBtnHoverTypography']['letterSpacing']['mobile']['val'].$attributes['commentFormBtnHoverTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['commentFormBtnHoverTypography']['wordSpacing']['mobile']['val'].$attributes['commentFormBtnHoverTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['commentFormBtnHoverTypography']['lineHeight']['mobile']['val'].$attributes['commentFormBtnHoverTypography']['lineHeight']['mobile']['unit'],
                        "border-width" => $attributes['commentFormBtnHoverBorderType']['width']['mobile'],
                        "border-radius" => $attributes['commentFormBtnHoverBorderRadius']['mobile'],
                        "padding" => $attributes['commentFormBtnHoverPadding']['mobile'],
                        "margin" => $attributes['commentFormBtnHoverMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-comment-wrapper",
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
    <div class="pxtr-single-post-comment-wrapper pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-single-post-comment comments-area pxtr-single-post-comment-<?php echo esc_attr( $attributes['yourId'] ); ?> ">
            <?php 
                $post_id = get_the_ID();
                $post = get_post($post_id);
                if ( ! $post ) {
                    return;
                }
                $title = get_the_title($post);
                $comments_number = get_comments_number($post_id);
                // Get comments for the specific post
                $comments = get_comments(array('post_id' => $post_id));
                if (comments_open($post)) :
                    if ( post_password_required($post) ) {
                        return;
                    } 
                    // You can start editing here -- including this comment!
                    if ( $comments_number > 0 ) : ?>
                        <div class="ant-heading-bor-bt">
                        <h5 class="comments-title">
                            <?php
                            if ( '1' === $comments_number ) {
                                /* translators: %s: post title */
                                printf( esc_html__( 'One thought on &ldquo;%s&rdquo;', 'post-extra' ), esc_html($title) );
                            } else {
                                printf(
                                    esc_html(
                                        /* translators: 1: number of comments, 2: post title */
                                        _nx( 
                                            '%1$s thought on &ldquo;%2$s&rdquo;',
                                            '%1$s thoughts on &ldquo;%2$s&rdquo;',
                                            $comments_number,
                                            'comments title',
                                            'post-extra'
                                        )
                                    ),
                                    esc_html (number_format_i18n( $comments_number ) ),
                                    esc_html($title)
                                );
                            }
                            ?>
                        </h5>
                        </div>
                
                        <?php if ( $comments_number > 1 && get_option( 'page_comments' ) ) : // Are there comments to navigate through? ?>
                            <nav id="comment-nav-above" class="navigation comment-navigation" role="navigation">
                                <h2 class="screen-reader-text"><?php esc_html_e( 'Comment navigation', 'post-extra' ); ?></h2>
                                <div class="nav-links">
                    
                                    <div class="nav-previous"><?php previous_comments_link( esc_html__( 'Older Comments', 'post-extra' ) ); ?></div>
                                    <div class="nav-next"><?php next_comments_link( esc_html__( 'Newer Comments', 'post-extra' ) ); ?></div>
                    
                                </div><!-- .nav-links -->
                            </nav><!-- #comment-nav-above -->
                        <?php endif; // Check for comment navigation. ?>
                
                        <ol class="comment-list">
                            <?php
                                wp_list_comments( array(
                                    'style'      => 'ol',
                                    'post-extra_ping' => true,
                                ), $comments );
                            ?>
                        </ol><!-- .comment-list -->
                
                        <?php if ( $comments_number > 1 && get_option( 'page_comments' ) ) : // Are there comments to navigate through? ?>
                        <nav id="comment-nav-below" class="navigation comment-navigation" role="navigation">
                            <h5 class="screen-reader-text"><?php esc_html_e( 'Comment navigation', 'post-extra' ); ?></h5>
                            <div class="nav-links">
                
                                <div class="nav-previous"><?php previous_comments_link( esc_html__( 'Older Comments', 'post-extra' ) ); ?></div>
                                <div class="nav-next"><?php next_comments_link( esc_html__( 'Newer Comments', 'post-extra' ) ); ?></div>
                
                            </div><!-- .nav-links -->
                        </nav><!-- #comment-nav-below -->
                        <?php endif; // Check for comment navigation.
                    endif; // Check for have_comments().
                    
                    if ( ! comments_open($post) && get_comments_number($post) && post_type_supports( get_post_type(), 'comments' ) ) : ?>
                        <p class="no-comments"><?php esc_html_e( 'Comments are closed.', 'post-extra' ); ?></p>
                        <?php
                    endif;
                    comment_form( array(), $post); ?>
            <?php endif; 
            ?>
        </div>
    </div>
    <?php

    return ob_get_clean();
}
