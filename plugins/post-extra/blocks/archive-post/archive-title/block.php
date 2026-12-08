<?php 
/**
 * Callback function that renders the single post title block on the front-end
 */
function pxtr_post_archive_title_render_callback($attributes) {
    if (is_category()) {
        $category = get_category(get_queried_object_id());
        $cat_before_text_toggle = $attributes['catBeforeToggle'];
        $cat_before_text = $attributes['catBeforeText'];
        if ($category) {
            $category_name = $category->name;
            $title = $cat_before_text_toggle === true ? '<span class="before-archive">'.$cat_before_text.'</span>'.'<span class="archive-text">'.$category_name.'</span>' : '<span class="archive-text">'.$category_name.'</span>';
        }
    } else if (is_tag()) {
        $tag = get_term_by('id', get_queried_object_id(), 'post_tag');
        $tag_before_text_toggle = $attributes['tagBeforeToggle'];
        $tag_before_text = $attributes['tagBeforeText'];
        if ($tag) {
            $tag_name = $tag->name;
            $title = $tag_before_text_toggle === true ? '<span class="before-archive">'.$tag_before_text.'</span>'.'<span class="archive-text">'.$tag_name.'</span>' : '<span class="archive-text">'.$tag_name.'</span>';
        }
    } else if (is_author()) {
        $user = get_user_by('id', get_queried_object_id());
        $author_before_text_toggle = $attributes['authorBeforeToggle'];
        $author_before_text = $attributes['authorBeforeText'];
        if ($user) {
            $display_name = $user->display_name;
            $title = $author_before_text_toggle === true ? '<span class="before-archive">'.$author_before_text.'</span>'.'<span class="archive-text">'.$display_name.'</span>' : '<span class="archive-text">'.$display_name.'</span>';
        }
    } elseif (is_date()) {
        $date = '';
        $date_before_text_toggle = $attributes['dateBeforeToggle'];
        $date_before_text = $attributes['dateBeforeText'];
        if($date_before_text_toggle === true){
            $date = '<span class="before-archive">'.$date_before_text.'</span>'.'<span class="archive-text">';
        }else{
            $date = '<span class="archive-text">';
        }
        if(!empty(get_query_var('m'))) {
            // Handle query var 'm' for other permalink structures
            $m = get_query_var('m');
            if (!empty($m)) {
                $date .= substr($m, 0, 4);
                if (strlen($m) > 4) {
                    $date .= '/'.substr($m, 4, 2);
                }
                if (strlen($m) > 6) {
                    $date .= '/'.substr($m, 6, 2);
                }
            }
        } elseif (is_day()) {
            $date .= get_query_var('year');
            $date .= '/'.get_query_var('monthnum');
            $date .= '/'.get_query_var('day');
        } elseif (is_month()) {
            $date .= get_query_var('year');
            $date .= '/'.get_query_var('monthnum');
        } elseif (is_year()) {
            $date .= get_query_var('year');
        }
        $date .= '<span>';
        $title = $date;
    }   else if (is_search()) {
        $search_before_text_toggle = $attributes['searchBeforeToggle'];
        $search_before_text = $attributes['searchBeforeText'];
        $search_query = get_search_query(); // Get the search query
        $title = $search_before_text_toggle === true ? '<span class="before-archive">'.$search_before_text.'</span>'.'<span class="archive-text">'.$search_query.'</span>' : '<span class="archive-text">'.$search_query.'</span>';
    }else{
        return;
    }

    $i = ":100,100italic,200,200italic,300,300italic,400,400italic,500,500italic,600,600italic,700,700italic,800,800italic,900,900italic";
    $archiveTypeTypography = isset($attributes['archiveTypeTypography']['fontFamily']['value']) ? $attributes['archiveTypeTypography']['fontFamily']['value'] : '';
	$archiveTypeTypography = preg_replace('/\s+/', '+', $archiveTypeTypography);
    $archiveTitleTypography = isset($attributes['archiveTitleTypography']['fontFamily']['value']) ? $attributes['archiveTitleTypography']['fontFamily']['value'] : '';
	$archiveTitleTypography = preg_replace('/\s+/', '+', $archiveTitleTypography);
    
    // Custom loop
    ob_start();
    ?>
	<style>
        <?php if (!empty($archiveTypeTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($archiveTypeTypography) . esc_attr($i)?>");
        <?php } ?>
        <?php if (!empty($archiveTitleTypography)) { ?>
            @import url("https://fonts.googleapis.com/css?family=<?php echo esc_attr($archiveTitleTypography) . esc_attr($i)?>");
        <?php } ?>

        <?php          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-post-archive-title",
                    'type' => [
                        "text-align" => $attributes['archiveTitleAlignment']['desktop'],
                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .before-archive",
                    'type' => [
                        "color" => $attributes['archiveTypeColor'],
                        "typography" => $attributes['archiveTypeTypography'],
                        "margin" => $attributes['archiveTypeMargin']['desktop'],
                    ],
                ]));   
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .archive-text",
                    'type' => [
                        "color" => $attributes['archiveTitleColor'],
                        "typography" => $attributes['archiveTitleTypography'],
                        "margin" => $attributes['archiveTitleMargin']['desktop'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-post-archive-title-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-post-archive-title",
                    'type' => [
                        "text-align" => $attributes['archiveTitleAlignment']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .before-archive ",
                    'type' => [
                        "font-size" => $attributes['archiveTypeTypography']['fontSize']['tablet']['val'].$attributes['archiveTypeTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['archiveTypeTypography']['letterSpacing']['tablet']['val'].$attributes['archiveTypeTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['archiveTypeTypography']['wordSpacing']['tablet']['val'].$attributes['archiveTypeTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['archiveTypeTypography']['lineHeight']['tablet']['val'].$attributes['archiveTypeTypography']['lineHeight']['tablet']['unit'],
                        "margin" => $attributes['archiveTypeMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .archive-text ",
                    'type' => [
                        "font-size" => $attributes['archiveTitleTypography']['fontSize']['tablet']['val'].$attributes['archiveTitleTypography']['fontSize']['tablet']['unit'],
                        "letter-spacing" => $attributes['archiveTitleTypography']['letterSpacing']['tablet']['val'].$attributes['archiveTitleTypography']['letterSpacing']['tablet']['unit'],
                        "word-spacing" => $attributes['archiveTitleTypography']['wordSpacing']['tablet']['val'].$attributes['archiveTitleTypography']['wordSpacing']['tablet']['unit'],
                        "line-height" => $attributes['archiveTitleTypography']['lineHeight']['tablet']['val'].$attributes['archiveTitleTypography']['lineHeight']['tablet']['unit'],
                        "margin" => $attributes['archiveTitleMargin']['tablet'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-post-archive-title-wrapper",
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
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-post-archive-title",
                    'type' => [
                        "text-align" => $attributes['archiveTitleAlignment']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .before-archive ",
                    'type' => [
                        "font-size" => $attributes['archiveTypeTypography']['fontSize']['mobile']['val'].$attributes['archiveTypeTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['archiveTypeTypography']['letterSpacing']['mobile']['val'].$attributes['archiveTypeTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['archiveTypeTypography']['wordSpacing']['mobile']['val'].$attributes['archiveTypeTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['archiveTypeTypography']['lineHeight']['mobile']['val'].$attributes['archiveTypeTypography']['lineHeight']['mobile']['unit'],
                        "margin" => $attributes['archiveTypeMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .archive-text ",
                    'type' => [
                        "font-size" => $attributes['archiveTitleTypography']['fontSize']['mobile']['val'].$attributes['archiveTitleTypography']['fontSize']['mobile']['unit'],
                        "letter-spacing" => $attributes['archiveTitleTypography']['letterSpacing']['mobile']['val'].$attributes['archiveTitleTypography']['letterSpacing']['mobile']['unit'],
                        "word-spacing" => $attributes['archiveTitleTypography']['wordSpacing']['mobile']['val'].$attributes['archiveTitleTypography']['wordSpacing']['mobile']['unit'],
                        "line-height" => $attributes['archiveTitleTypography']['lineHeight']['mobile']['val'].$attributes['archiveTitleTypography']['lineHeight']['mobile']['unit'],
                        "margin" => $attributes['archiveTitleMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-post-archive-title-wrapper",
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
    <div class="pxtr-post-archive-title-wrapper pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-post-archive-title pxtr-post-archive-title-<?php echo esc_attr( $attributes['yourId'] ); ?> ">
            <<?php echo esc_attr( $attributes['htmlTag'] ); ?> class="pxtr-post-archive-title"> <?php echo wp_kses_post($title); ?> </<?php echo esc_attr( $attributes['htmlTag'] ); ?>>
        </div>
    </div>
    <?php

    return ob_get_clean();
}
