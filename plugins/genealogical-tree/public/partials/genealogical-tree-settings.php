<?php

/**
 * Tree settings.
 *
 * @since      1.0.0
 *
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/admin
 */
/*
 * Every value interpolated below goes through gt_sanitize_css_value(), so nothing from the stored settings
 * can close a declaration, a block or the <style> element. $setting has already been sanitized by key in
 * display_tree_style(); this is the per-value guard for the CSS context. $fonts is only set when a web font
 * is configured (see display_tree_style()), $rand_id is a server-generated letters-only class.
 */
$gt_css = static function ( $value, $default = '' ) {
    $value = gt_sanitize_css_value( $value );
    return ( '' === $value ? $default : $value );
};
$rand_id = preg_replace( '/[^A-Za-z0-9_\\-]/', '', (string) $rand_id );
$background_color = $gt_css( $setting->background->color, 'transparent' );
$line_border_width = $gt_css( $setting->line->border->width, '1px' );
$line_border_style = $gt_css( $setting->line->border->style, 'solid' );
$line_border_color = $gt_css( $setting->line->border->color, '#000000' );
$line_border_radius = $gt_css( $setting->line->border->radius, '0px' );
$line_border = $line_border_width . ' ' . $line_border_style . ' ' . $line_border_color;
$box_width = $gt_css( $setting->box->width, '90px' );
$box_background_color = $gt_css( $setting->box->background->color->other, '#ffffff' );
$box_background_color_male = $gt_css( $setting->box->background->color->male, '#daeef3' );
$box_background_color_female = $gt_css( $setting->box->background->color->female, '#ffdbe0' );
$box_border_width = $gt_css( $setting->box->border->width, '1px' );
$box_border_style = $gt_css( $setting->box->border->style, 'solid' );
$box_border_radius = $gt_css( $setting->box->border->radius, '0px' );
$box_border = $box_border_width . ' ' . $box_border_style;
$box_border_color = $gt_css( $setting->box->border->color->other, '#000000' );
$box_border_color_male = $gt_css( $setting->box->border->color->male, '#000000' );
$box_border_color_female = $gt_css( $setting->box->border->color->female, '#000000' );
$thumb_width = $gt_css( $setting->thumb->width, '80px' );
$thumb_border_width = $gt_css( $setting->thumb->border->width, '1px' );
$thumb_border_style = $gt_css( $setting->thumb->border->style, 'solid' );
$thumb_border_radius = $gt_css( $setting->thumb->border->radius, '0px' );
$thumb_border = $thumb_border_width . ' ' . $thumb_border_style;
$thumb_border_color = $gt_css( $setting->thumb->border->color->other, '#000000' );
$thumb_border_color_male = $gt_css( $setting->thumb->border->color->male, '#000000' );
$thumb_border_color_female = $gt_css( $setting->thumb->border->color->female, '#000000' );
// Marriage icon: an http(s) URL only, printed inside url("…") with the characters that could end it removed.
$marr_icon = '';
if ( isset( $setting->marr_icon ) && is_scalar( $setting->marr_icon ) && $setting->marr_icon ) {
    $marr_icon = esc_url( (string) $setting->marr_icon, array('http', 'https'), 'db' );
    $marr_icon = str_replace( array(
        '"',
        "'",
        '(',
        ')',
        '\\',
        ' '
    ), '', $marr_icon );
}
// Google Fonts list (JSON string, premium only) — only families on the list are ever requested.
$gt_font_families = array();
if ( !empty( $fonts ) && is_string( $fonts ) ) {
    $gt_font_list = json_decode( $fonts );
    if ( $gt_font_list && isset( $gt_font_list->items ) && is_array( $gt_font_list->items ) ) {
        foreach ( $gt_font_list->items as $gt_font ) {
            if ( isset( $gt_font->family ) && is_string( $gt_font->family ) ) {
                $gt_font_families[] = $gt_font->family;
            }
        }
    }
    unset($gt_font_list);
}
/*
 * Builds the @import URL for a Google font: the family is URL-encoded, the ital/wght spec reduced to digits
 * and commas, and the whole URL validated. The 'db' context is used on purpose: inside a <style> element HTML
 * entities are not decoded, so the display-context "&#038;" would corrupt the query string.
 */
$gt_font_import_url = static function ( $family, $spec ) {
    $url = 'https://fonts.googleapis.com/css2?family=' . rawurlencode( $family ) . ':ital,wght@' . preg_replace( '/[^0-9,]/', '', $spec ) . '&display=swap';
    $url = esc_url( $url, array('https'), 'db' );
    return str_replace( array(
        '"',
        "'",
        '(',
        ')',
        '\\',
        ' '
    ), '', $url );
};
$other_text_font_family = $gt_css( $setting->other_text->font_family, 'inherit' );
$other_text_font_weight = $gt_css( $setting->other_text->font_weight, 'regular' );
$other_text_font_style = $gt_css( $setting->other_text->font_style, 'inherit' );
$other_text_font_size = $gt_css( $setting->other_text->font_size, '10px' );
$other_text_color = $gt_css( $setting->other_text->color, 'inherit' );
$other_text_align = $gt_css( $setting->other_text->align, 'center' );
$other_text_font_file = array();
if ( 'regular' === $other_text_font_style ) {
    $other_text_font_file[] = '0';
}
if ( 'italic' === $other_text_font_style ) {
    $other_text_font_file[] = '1';
}
if ( 'regular' === $other_text_font_weight ) {
    $other_text_font_file[] = '400';
} else {
    $other_text_font_file[] = $other_text_font_weight;
}
$other_text_font_file = implode( ',', $other_text_font_file );
$other_text_font_family_for = '';
if ( 'inherit' !== $other_text_font_family && in_array( $other_text_font_family, $gt_font_families, true ) ) {
    $other_text_font_family_for = $gt_font_import_url( $other_text_font_family, $other_text_font_file );
}
$name_text_font_family = $gt_css( $setting->name_text->font_family, 'inherit' );
$name_text_font_weight = $gt_css( $setting->name_text->font_weight, 'regular' );
$name_text_font_style = $gt_css( $setting->name_text->font_style, 'inherit' );
$name_text_font_size = $gt_css( $setting->name_text->font_size, '12px' );
$name_text_color = $gt_css( $setting->name_text->color, 'inherit' );
$name_text_align = $gt_css( $setting->name_text->align, 'center' );
$name_text_font_file = array();
if ( 'regular' === $name_text_font_style ) {
    $name_text_font_file[] = '0';
}
if ( 'italic' === $name_text_font_style ) {
    $name_text_font_file[] = '1';
}
if ( 'regular' === $name_text_font_weight ) {
    $name_text_font_file[] = '400';
} else {
    $name_text_font_file[] = $name_text_font_weight;
}
$name_text_font_file = implode( ',', $name_text_font_file );
$name_text_font_family_for = '';
if ( 'inherit' !== $name_text_font_family && in_array( $name_text_font_family, $gt_font_families, true ) ) {
    $name_text_font_family_for = $gt_font_import_url( $name_text_font_family, $name_text_font_file );
}
$inline_style = '';
$inline_style .= '
<style type="text/css">';
$inline_style .= '
div.gt-tree:not(.type-gt-tree).' . $rand_id . '  {
	background: ' . $background_color . ';
}
div.gt-tree.' . $rand_id . ' div.ind > .ind-cont > .info  {
	font-size: ' . $other_text_font_size . ';
	font-style: ' . $other_text_font_style . ';
	text-align: ' . $other_text_align . ';
	color: ' . $other_text_color . ';
}
div.gt-tree.' . $rand_id . ' div.ind > .ind-cont > .info > .name,
div.gt-tree.' . $rand_id . ' div.ind > .ind-cont > .info > .name > a {
	font-size: ' . $name_text_font_size . ';
	font-style: ' . $name_text_font_style . ';
	text-align: ' . $name_text_align . ';
	color: ' . $name_text_color . ' !important;
	word-break: initial;
	word-wrap: normal;
}
div.gt-tree.' . $rand_id . ' div.ind {
	background-color: ' . $box_background_color . ';
	width: ' . $box_width . ';
	border: ' . $box_border . ';
	border-color: ' . $box_border_color . ';
	border-radius: ' . $box_border_radius . ';
}
div.gt-tree.' . $rand_id . ' div.ind.M {
	background-color: ' . $box_background_color_male . ';
	border: ' . $box_border . ';
	border-color: ' . $box_border_color_male . ';
}
div.gt-tree.' . $rand_id . ' div.ind.F {
	background-color: ' . $box_background_color_female . ';
	border: ' . $box_border . ';
	border-color: ' . $box_border_color_female . ';
}
div.gt-tree.' . $rand_id . ' div.ind > .ind-cont > div.image > .image-cont {
	width: ' . $thumb_width . ';
}
div.gt-tree.' . $rand_id . ' div.ind > .ind-cont > div.image > .image-cont > img {
	border: ' . $thumb_border . ';
	border-color: ' . $thumb_border_color . ';
	border-radius: ' . $thumb_border_radius . ';
}
div.gt-tree.' . $rand_id . ' div.ind.M > .ind-cont > div.image > .image-cont > img {
	border-color: ' . $thumb_border_color_male . ';
}
div.gt-tree.' . $rand_id . ' div.ind.F > .ind-cont > div.image > .image-cont > img {
	border-color: ' . $thumb_border_color_female . ';
}
div.gt-tree.' . $rand_id . ' .gt-collapse-family {
	border: ' . $line_border . ';
	line-height: ' . (intval( 30 ) - intval( $line_border_width ) * 2) . 'px;
}
';
if ( 'vr' === $setting->layout || 'hr' !== $setting->layout ) {
    $inline_style .= '
	div.gt-tree.' . $rand_id . ' ul {
		padding-top: ' . (10 + intval( $line_border_width )) . 'px;
		padding-left:0;
		padding-right:0;
	}
	div.gt-tree.' . $rand_id . ' .alter-tree ul { /*.alter-tree*/
		padding-top: 0px;
		padding-bottom: ' . (10 + intval( $line_border_width )) . 'px;
	}
	div.gt-tree.' . $rand_id . ' li {
		padding-top: ' . (10 + intval( $line_border_width )) . 'px;
		padding-left:0;
		padding-right:0;
	}
	div.gt-tree.' . $rand_id . ' .alter-tree li { /*.alter-tree*/
		padding-top: 0px;
		padding-bottom: ' . (10 + intval( $line_border_width )) . 'px;
		padding-left:2px;
		padding-right:2px;
	}
	div.gt-tree.' . $rand_id . ' ul:before,
	div.gt-tree.' . $rand_id . ' li:before,
	div.gt-tree.' . $rand_id . ' li>.ind:before,
	div.gt-tree.' . $rand_id . ' li>.ind:after,
	div.gt-tree.' . $rand_id . ' li.child:after,
	div.gt-tree.' . $rand_id . ' li.family:after {
		top: 0px;
		content: "";
		height: ' . (10 + intval( $line_border_width )) . 'px;
		display: block;
		position: absolute;
		left: 50%;
		right: 50%;
	}
	div.gt-tree.' . $rand_id . ' .alter-tree ul:before,
	div.gt-tree.' . $rand_id . ' .alter-tree li:before,
	div.gt-tree.' . $rand_id . ' .alter-tree li>.ind:before,
	div.gt-tree.' . $rand_id . ' .alter-tree li>.ind:after,
	div.gt-tree.' . $rand_id . ' .alter-tree li.child:after,
	div.gt-tree.' . $rand_id . ' .alter-tree li.family:after { /*.alter-tree*/
		bottom: 0px;
		top: initial;
		height: ' . (10 + intval( $line_border_width )) . 'px;
	}
	div.gt-tree.' . $rand_id . ' ul:before {
		border-left: ' . $line_border . ';
		margin-left: -' . intval( $line_border_width ) / 2 . 'px;
	}
	div.gt-tree.' . $rand_id . ' li:before {
		border-top: ' . $line_border . ';
		left: 0%;
		right: 0%;
		width: inherit;
		margin: inherit;
	}
	div.gt-tree.' . $rand_id . ' .alter-tree li:before { /*.alter-tree*/
		border-top: 0px;
		border-bottom: ' . $line_border . ';
	}
	div.gt-tree.' . $rand_id . ' li:first-child:before {
		left: 50%;
		border-left: ' . $line_border . ';
		margin-left: -' . intval( $line_border_width ) / 2 . 'px;
		border-top-left-radius: ' . $line_border_radius . ';
	}
	div.gt-tree.' . $rand_id . ' .alter-tree li:first-child:before { /*.alter-tree*/
		border-top-left-radius: 0px;
		border-bottom-left-radius: ' . $line_border_radius . ';
	}
	div.gt-tree.' . $rand_id . ' li:last-child:before {
		right: 50%;
		border-right: ' . $line_border . ';
		margin-right: -' . intval( $line_border_width ) / 2 . 'px;
		border-top-right-radius: ' . $line_border_radius . ';
	}
	div.gt-tree.' . $rand_id . ' .alter-tree li:last-child:before { /*.alter-tree*/
		border-top-right-radius: 0px;
		border-bottom-right-radius: ' . $line_border_radius . ';
	}
	div.gt-tree.' . $rand_id . ' li:only-child:before {
		border-top: 0px solid;
		border-left: 0px solid;
		border-right: 0px solid;
	}
	div.gt-tree.' . $rand_id . ' .alter-tree li:only-child:before { /*.alter-tree*/
		border-left: ' . $line_border . ';
	}
	div.gt-tree.' . $rand_id . ' ul.parents > li:first-child > div.ind {
		margin-left: 2px;
		border-top-left-radius: ' . $box_border_radius . ';
		border-bottom-left-radius: ' . $box_border_radius . ';
	}
	div.gt-tree.' . $rand_id . ' ul.parents > li:last-child > div.ind {
		margin-right: 2px;
		border-top-right-radius: ' . $box_border_radius . ';
		border-bottom-right-radius: ' . $box_border_radius . ';
	}
	div.gt-tree.' . $rand_id . ' .gt-collapse-family:after {
		margin-left: -' . intval( $line_border_width ) / 2 . 'px;
		height: ' . (intval( 5 ) + intval( $line_border_width )) . 'px;
		border-left: ' . $line_border . ';
		bottom: -' . (intval( 5 ) + intval( $line_border_width )) . 'px;
	}
	';
    if ( '1' === $setting->style ) {
        $inline_style .= '
		div.gt-tree.' . $rand_id . ' .gt-style-1 div.ind {
			display: inline-table;
		}
		div.gt-tree.' . $rand_id . ' .gt-style-1 li.family {
			padding-top: ' . (50 + intval( $line_border_width ) * 1) . 'px;
		}
		div.gt-tree.' . $rand_id . ' .gt-style-1 li.family:only-child {
			padding-top: 40px;
		}
		div.gt-tree.' . $rand_id . ' .gt-style-1 ul.families {
			padding-top: 10px;
		}
		div.gt-tree.' . $rand_id . ' .gt-style-1 li.family:after {
			content: "💑" !important;
			width: 30px;
			height: 30px;
			top: ' . (10 + intval( $line_border_width ) * 1) . 'px;
			border: ' . $line_border . ';
			margin-left: -15px;
			font-size: 15px !important;
			line-height: ' . (30 - intval( $line_border_width ) * 2) . 'px;
			text-align: center; ';
        if ( $marr_icon ) {
            $inline_style .= '
				font-size: 0px !important;
				background: url("' . $marr_icon . '");
				background-position: center;
				background-size: 100%;
				background-repeat: no-repeat;';
        }
        $inline_style .= '
		} 
		div.gt-tree.' . $rand_id . ' .gt-style-1 li.family:only-child {
			padding-top: 40px !important;
		}
		div.gt-tree.' . $rand_id . ' .gt-style-1 li.family:only-child:after {
			top: 0;
		}
		div.gt-tree.' . $rand_id . ' .gt-style-1 li.family>div.ind:before {
			border-left: ' . $line_border . ';
			margin-left: -' . intval( $line_border_width ) / 2 . 'px;
			top: -' . (10 + intval( $box_border_width ) * 1) . 'px;
			height: 10px;
		}
		div.gt-tree.' . $rand_id . ' .gt-style-1 li.family:last-child:not(:only-child):after {
			margin-left: -15px;
		}
		div.gt-tree.' . $rand_id . ' .gt-style-1 li+li:not(:last-child)>div.ind:before {
			border-left: ' . $line_border . ';
			margin-left: -' . intval( $line_border_width ) / 2 . 'px;
			top: -' . (10 + intval( $box_border_width ) * 1) . 'px;
			height: 10px;
		}
		div.gt-tree.' . $rand_id . ' .gt-style-1 li.family+li.family:not(:last-child)>div.ind:after {
			border-left: ' . $line_border . ';
			top: -' . (30 + (10 + intval( $box_border_width )) * 2) . 'px;
			margin-left: -' . intval( $line_border_width ) / 2 . 'px;
		}';
    }
}
$inline_style .= '
</style>';