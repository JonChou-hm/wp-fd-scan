<style type="text/css">
    <?php $wrap = wpmp_wrap_options(); ?>

    #wpmp-wrap {
        background-color: <?php echo ($wrap['bgt'] == 1) ? 'transparent' : $wrap['bg']; ?>;
        padding-top: <?php echo $wrap['pt'] . 'px'; ?>;
        padding-right: <?php echo $wrap['pr'] . 'px'; ?>;
        padding-left: <?php echo $wrap['pl'] . 'px'; ?>;
        padding-bottom: <?php echo $wrap['pb'] . 'px'; ?>;
    }

    #wpmp-wrap > div:first-child {
        width: 100%;
        float: left;
    }

    <?php $gap = wpmp_posts_gap_options(); ?>

    #wpmp-wrap > div > div {
        margin-top: <?php echo ($gap == 'none') ? '0' : - $gap . 'px'; ?>;
        margin-left: <?php echo ($gap == 'none') ? '0' : - $gap . 'px'; ?>;
    }

    #wpmp-wrap [class*=col-] {
        padding-top: <?php echo ($gap == 'none') ? '0' : $gap . 'px'; ?>;
        padding-left: <?php echo ($gap == 'none') ? '0' : $gap . 'px'; ?>;
    }

    <?php
    $card = wpmp_post_card_options();
    $x = $card['x'] . 'px ';
    $y = $card['y'] . 'px ';
    $blur = $card['blur'] . 'px ';
    $spread = $card['spread'] . 'px ';
    $color = $card['color'];
    ?>

    #wpmp-wrap .wpmp-card {
        background-color: <?php echo ($card['bgt']) ? 'transparent' : $card['bg']; ?>;
        height: <?php echo $card['height']; ?>;
        padding-top: <?php echo $card['pt'] . 'px'; ?>;
        padding-right: <?php echo $card['pr'] . 'px'; ?>;
        padding-left: <?php echo $card['pl'] . 'px'; ?>;
        padding-bottom: <?php echo $card['pb'] . 'px'; ?>;
        border-top: <?php echo $card['border_top'] . 'px'; ?> solid;
        border-right: <?php echo $card['border_right'] . 'px'; ?> solid;
        border-left: <?php echo $card['border_left'] . 'px'; ?> solid;
        border-bottom: <?php echo $card['border_bottom'] . 'px'; ?> solid;
        border-color: <?php echo $card['bc']; ?>;
        border-radius: <?php echo $card['br'] . 'px'; ?>;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        box-shadow: <?php echo $x . $y . $blur . $spread . $color; ?>;
    }

    #wpmp-wrap .wpmp-card a {
        text-decoration: none;
    }

    <?php $image = wpmp_post_image_options(); ?>

    <?php if ($image['display']): ?>
        <?php if ($image['height'] == 'equal'): ?>
            .wpmp-image {
                height: <?php echo $image['equal_size'] . 'px'; ?>;
                background-size: cover;
                background-position: center;
                border-radius: <?php echo $image['br'] . 'px'; ?>;
            }
        <?php else: ?>
            .wpmp-image {
                width: 100%;
                display: block;
                border-radius: <?php echo $image['br'] . 'px'; ?>;
            }
        <?php endif; ?>
    <?php endif; ?>

    <?php $avatar = wpmp_avatar_options(); ?>

    <?php if ($avatar['display']): ?>
        <?php $header = wpmp_post_header_options(); ?>

        #wpmp-wrap .wpmp-header {
            background-color: <?php echo ($header['bgt']) ? 'transparent' : $header['bg']; ?>;
            padding-top: <?php echo $header['pt'] . 'px'; ?>;
            padding-right: <?php echo $header['pr'] . 'px'; ?>;
            padding-left: <?php echo $header['pl'] . 'px'; ?>;
            padding-bottom: <?php echo $header['pb'] . 'px'; ?>;
            text-align: <?php echo ($avatar['align']); ?>;
        }

        #wpmp-wrap .wpmp-avatar {
            width: <?php echo $avatar['size'] . 'px'; ?>;
            height: <?php echo $avatar['size'] . 'px'; ?>;
            margin-top: <?php echo $avatar['mt'] . 'px'; ?>;
            margin-right: <?php echo $avatar['mr'] . 'px'; ?>;
            margin-left: <?php echo $avatar['ml'] . 'px'; ?>;
            margin-bottom: <?php echo $avatar['mb'] . 'px'; ?>;
            vertical-align: middle;
            border-radius: <?php echo $avatar['br'] . 'px'; ?>;
        }
    <?php endif; ?>

    <?php $content = wpmp_post_content_options(); ?>

    #wpmp-wrap .wpmp-content {
        background-color: <?php echo ($content['bgt']) ? 'transparent' : $content['bg']; ?>;
        height: 100%;
        padding-top: <?php echo $content['pt'] . 'px'; ?>;
        padding-right: <?php echo $content['pr'] . 'px'; ?>;
        padding-left: <?php echo $content['pl'] . 'px'; ?>;
        padding-bottom: <?php echo $content['pb'] . 'px'; ?>;
        display: flex;
        flex-direction: column;
    }

    <?php $cat = wpmp_category_options(); ?>

    <?php if ($cat['display']): ?>
        #wpmp-wrap .wpmp-category {
            margin-top: <?php echo $cat['mta'] ? 'auto' : $cat['mt'] . 'px'; ?>;
            margin-bottom: <?php echo $cat['mba'] ? 'auto' : $cat['mb'] . 'px'; ?>;
            text-align: <?php echo $cat['align']; ?>;
            order: <?php echo $content['cat_order']; ?>;
        }

        <?php if (empty($cat['sep'])): ?>
            #wpmp-wrap .wpmp-category ul {
                margin: 0;
                padding: 0;
                list-style: none;
            }

            #wpmp-wrap .wpmp-category li {
                margin-right: 2px;
                display: inline-block;
            }
        <?php endif; ?>

        #wpmp-wrap .wpmp-category a {
            background-color: <?php echo $cat['bgt'] ? 'transparent' : $cat['bg']; ?>;
            padding: <?php echo $cat['py'] . 'px ' . $cat['px'] . 'px'; ?>;
            display: inline-block;
            color: <?php echo $cat['color']; ?>;
            font-size: <?php echo $cat['font_size'] . 'px'; ?>;
            border-radius: <?php echo $cat['br'] . 'px'; ?>;
        }

        <?php if (!empty($cat['sep'])): ?>
            #wpmp-wrap .wpmp-category span {
                margin: 0 5px;
                color: <?php echo $cat['sep_color']; ?>;
            }
        <?php endif; ?>
    <?php endif; ?>

    <?php $title = wpmp_title_options(); ?>

    #wpmp-wrap .wpmp-title {
        margin-top: <?php echo $title['mta'] ? 'auto' : $title['mt'] . 'px'; ?>;
        margin-bottom: <?php echo $title['mba'] ? 'auto' : $title['mb'] . 'px'; ?>;
        text-align: <?php echo $title['align']; ?>;
        order: <?php echo $content['title_order']; ?>;
    }

    #wpmp-wrap .wpmp-title h2 {
        margin: 0;
        color: <?php echo $title['color']; ?>;
        font-size: <?php echo $title['font_size'] . 'px'; ?>;
        font-weight: <?php echo $title['font_weight']; ?>;
    }

    <?php $excerpt = wpmp_excerpt_options(); ?>

    <?php if ($excerpt['display']): ?>
        #wpmp-wrap .wpmp-excerpt {
            margin-top: <?php  echo $excerpt['mta'] ? 'auto' : $excerpt['mt'] . 'px'; ?>;
            margin-bottom: <?php  echo $excerpt['mba'] ? 'auto' : $excerpt['mb'] . 'px'; ?>;
            color: <?php echo $excerpt['color']; ?>;
            text-align: <?php echo $excerpt['align']; ?>;
            font-size: <?php echo $excerpt['font_size'] . 'px'; ?>;
            order: <?php echo $content['exc_order']; ?>;
        }

        #wpmp-wrap .wpmp-excerpt p {
            margin: 0;
        }
    <?php endif; ?>

    <?php $more = wpmp_read_more_options(); ?>

    <?php if ($more['display']): ?>
        #wpmp-wrap .wpmp-more-wrap {
            margin-top: <?php echo $more['mta'] ? 'auto' : $more['mt'] . 'px'; ?>;
            margin-bottom: <?php echo $more['mba'] ? 'auto' : $more['mb'] . 'px'; ?>;
            text-align: <?php echo $more['align']; ?>;
            order: <?php echo $content['more_order']; ?>;
        }

        #wpmp-wrap .wpmp-more {
            width: <?php echo $more['full'] ?  '100%' : 'auto'; ?>;
            background-color: <?php echo $more['bgt'] ? 'transparent' : $more['bg']; ?>;
            padding: <?php echo $more['py'] . 'px ' . $more['px'] . 'px'?>;
            color: <?php echo $more['color']; ?>;
            font-size: <?php echo $more['font_size'] . 'px'; ?>;
            border: <?php echo $more['bw'] . 'px solid ' . $more['bc']; ?>;
            border-radius: <?php echo $more['br'] . 'px'; ?>;
            cursor: pointer;
        }
    <?php endif; ?>

    <?php $footer = wpmp_footer_options(); ?>

    <?php if ($footer['footer_display']): ?>
        #wpmp-wrap .wpmp-footer {
            background-color: <?php echo ($footer['bgt']) ? 'transparent' : $footer['bg']; ?>;
            margin-top: auto;
            padding-top:  <?php echo $footer['pt'] . 'px'; ?>;
            padding-right: <?php echo $footer['pr'] . 'px'; ?>;
            padding-left: <?php echo $footer['pl'] . 'px'; ?>;
            padding-bottom: <?php echo $footer['pb'] . 'px'; ?>;
            color: <?php echo $footer['text_color']; ?>;
            text-align: <?php echo $footer['text_align']; ?>;
            font-size: <?php echo $footer['font_size'] . 'px'; ?>;
            border-top: <?php echo $footer['bw'] . 'px' . ' solid ' . $footer['bc']; ?>;
        }

        #wpmp-wrap .wpmp-footer span {
            <?php
            if ($footer['text_align'] == 'right') {
                $margin = 'margin-left: 10px;';
            } elseif ($footer['text_align'] == 'center') {
                $margin = 'margin: 0 5px;';
            } else {
                $margin = 'margin-right: 10px;';
            }
            echo $margin;
            ?>
        }
    <?php endif; ?>

    <?php $pw = wpmp_pagination_options('pw'); ?>

    <?php if ($pw['display']): ?>
        #wpmp-wrap #wpmp-pagination {
            background-color: <?php echo ($pw['bgt']) ? 'transparent' : $pw['bg']; ?>;
            margin-top: <?php echo $pw['mt'] . 'px'; ?>;
            margin-bottom: <?php echo $pw['mb'] . 'px'; ?>;
            padding-top: <?php echo $pw['pt'] . 'px'; ?>;
            padding-right: <?php echo $pw['pr'] . 'px'; ?>;
            padding-left: <?php echo $pw['pl'] . 'px'; ?>;
            padding-bottom: <?php echo $pw['pb'] . 'px'; ?>;
            text-align: <?php echo $pw['align']; ?>;
            border-radius: <?php echo $pw['br'] . 'px'; ?>;
        }

        #wpmp-wrap #wpmp-pagination a {
            text-decoration: none;
        }

        <?php $ppn = wpmp_pagination_options('ppn'); ?>

        <?php if ($ppn['display']): ?>
            #wpmp-wrap #wpmp-pagination .prev,
            #wpmp-wrap #wpmp-pagination .next {
                background-color: <?php echo ($ppn['bgt']) ? 'transparent' : $ppn['bg']; ?>;
                padding: <?php echo $ppn['py'] . 'px ' . $ppn['px'] . 'px'; ?>;
                color: <?php echo $ppn['color']; ?>;
                font-size: <?php echo $ppn['font_size'] . 'px'; ?>;
                display: inline-block;
                border-radius: <?php echo $ppn['br'] . 'px'; ?>;
            }
        <?php endif; ?>

        <?php $pd = wpmp_pagination_options('pd'); ?>

        #wpmp-wrap #wpmp-pagination .dots {
            background-color: <?php echo ($pd['bgt']) ? 'transparent' : $pd['bg']; ?>;
            padding: <?php echo $pd['py'] . 'px ' . $pd['px'] . 'px'; ?>;
            color: <?php echo $pd['color']; ?>;
            display: <?php echo ($pd['display']) ? 'inline-block' : 'none'; ?>;
            border-radius: <?php echo $pd['br'] . 'px'; ?>;
        }

        <?php $pn = wpmp_pagination_options('pn'); ?>

        #wpmp-wrap #wpmp-pagination .page-numbers:not(.dots):not(.prev):not(.next) {
            background-color: <?php echo ($pn['bgt']) ? 'transparent' : $pn['bg']; ?>;
            padding: <?php echo $pn['py'] . 'px ' . $pn['px'] . 'px'; ?>;
            color: <?php echo $pn['color']; ?>;
            font-size: <?php echo $ppn['font_size'] . 'px'; ?>;
            display: inline-block;
            border-radius: <?php echo $pn['br'] . 'px'; ?>;
        }

        <?php $pc = wpmp_pagination_options('pc'); ?>

        #wpmp-wrap #wpmp-pagination .current {
            background-color: <?php echo ($pc['bgt']) ? 'transparent' : $pc['bg']; ?> !important;
            color: <?php echo $pc['color']; ?> !important;
        }
    <?php endif; ?>

    #wpmp-no-result {
        background-color: #ffffff;
        padding: 20px 40px;
    }

    #wpmp-wrap .wpmp-clear {
        clear: both;
    }
</style>