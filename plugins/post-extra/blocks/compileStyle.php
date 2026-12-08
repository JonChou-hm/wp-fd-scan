<?php 
 if (!defined('ABSPATH') ) : exit(); endif; // no direct access allowed

if (!function_exists('compileStyle')):
    function compileStyle($options) {
        $selector = $options['selector'];
        $type = $options['type'];
        // Check if $type is an object
        if ( ( !is_array($type) || empty($type) ) && ( !array_key_exists('selector', $options) || !array_key_exists('type', $options))) {
            error_log('Invalid type argument. Expected an array.');
            return ''; // or handle the error in some way
        }
        $allCss = array_reduce(array_keys($type), function($css, $property) use ($type) {
            $value = $type[$property];
            if(is_array($value)){
                $important = array_key_exists('force', $value) ? ' !important' : '';
            }else{
                $important = '';
            }
            // Handle special cases or expressions
            if ($property === 'padding') {
                $padding = '';
                if (isset($value['top'], $value['right'], $value['bottom'], $value['left']) && $value['top'] !== '' && $value['right'] !== '' && $value['bottom'] !== '' && $value['left'] !== '') {
                    $padding = "padding: {$value['top']}{$value['unit']} {$value['right']}{$value['unit']} {$value['bottom']}{$value['unit']} {$value['left']}{$value['unit']}; ";
                } else {
                    if (isset($value['top']) && $value['top'] !== '') {
                        $padding .= "padding-top: {$value['top']}{$value['unit']}; ";
                    }
                    if (isset($value['right']) && $value['right'] !== '') {
                        $padding .= "padding-right: {$value['right']}{$value['unit']}; ";
                    }
                    if (isset($value['bottom']) && $value['bottom'] !== '') {
                        $padding .= "padding-bottom: {$value['bottom']}{$value['unit']}; ";
                    }
                    if (isset($value['left']) && $value['left'] !== '') {
                        $padding .= "padding-left: {$value['left']}{$value['unit']}; ";
                    }
                }
                return $css . $padding;
            } elseif ($property === 'margin') {
                $margin = '';
                if (isset($value['top'], $value['right'], $value['bottom'], $value['left']) && $value['top'] !== '' && $value['right'] !== '' && $value['bottom'] !== '' && $value['left'] !== '') {
                    $margin = "margin: {$value['top']}{$value['unit']} {$value['right']}{$value['unit']} {$value['bottom']}{$value['unit']} {$value['left']}{$value['unit']}; ";
                } else {
                    if (isset($value['top']) && $value['top'] !== '') {
                        $margin .= "margin-top: {$value['top']}{$value['unit']}; ";
                    }
                    if (isset($value['right']) && $value['right'] !== '') {
                        $margin .= "margin-right: {$value['right']}{$value['unit']}; ";
                    }
                    if (isset($value['bottom']) && $value['bottom'] !== '') {
                        $margin .= "margin-bottom: {$value['bottom']}{$value['unit']}; ";
                    }
                    if (isset($value['left']) && $value['left'] !== '') {
                        $margin .= "margin-left: {$value['left']}{$value['unit']}; ";
                    }
                }
                return $css . $margin;
            } elseif ($property === 'box-shadow') {
                $boxShadow = '';
                if (!empty($value['color']['color']) && ($value['color']['color'] !== 'undefined' ) && ($value['color']['enable'] !== false) && ($value['horizontal'] !== 'undefined') && ($value['vertical'] !== 'undefined') && ($value['blur']!== 'undefined') && ($value['spread']!== 'undefined') ) {
                    $boxShadow = "box-shadow: {$value['color']['color']} {$value['horizontal']}px {$value['vertical']}px {$value['blur']}px {$value['spread']}px ".($value['position'] === 'inset' ? 'inset' : '' ).'; ';
                } 
                return $css . $boxShadow;
            } elseif ($property === 'typography') {
                $typography = '';
                if ($value['enable'] === true ) {

                    if (array_key_exists('val' , $value['fontSize']['desktop'] )) {
                        if (($value['fontSize']['desktop']['val'] !== 'undefined' ) && !empty($value['fontSize']['desktop']['val'])) {
                            $typography .= "font-size: {$value['fontSize']['desktop']['val']}{$value['fontSize']['desktop']['unit']} $important; ";
                        }
                    }

                    if (array_key_exists('val' , $value['lineHeight']['desktop'] )) {
                        if (($value['lineHeight']['desktop']['val'] !== 'undefined' ) && !empty($value['lineHeight']['desktop']['val'])) {
                            $typography .= "line-height: {$value['lineHeight']['desktop']['val']}{$value['lineHeight']['desktop']['unit']} $important; ";
                        }
                    }

                    if (array_key_exists('val' , $value['letterSpacing']['desktop'] )) {
                        if (($value['letterSpacing']['desktop']['val'] !== 'undefined' ) && !empty($value['letterSpacing']['desktop']['val'])) {
                            $typography .= "letter-spacing: {$value['letterSpacing']['desktop']['val']}{$value['letterSpacing']['desktop']['unit']} $important; ";
                        }
                    }

                    if (array_key_exists('val' , $value['wordSpacing']['desktop'] )) {
                        if (($value['wordSpacing']['desktop']['val'] !== 'undefined' ) && !empty($value['wordSpacing']['desktop']['val'])) {
                            $typography .= "word-spacing: {$value['wordSpacing']['desktop']['val']}{$value['wordSpacing']['desktop']['unit']} $important; ";
                        }
                    }
                    if (($value['fontDecoration'] !== 'undefined' ) && !empty($value['fontDecoration'])) {
                        $typography .= "text-decoration: {$value['fontDecoration']} $important; ";
                    }

                    if ( is_array($value['fontFamily']) && array_key_exists('value' , $value['fontFamily'])) {
                        if (($value['fontFamily']['value'] !== 'undefined' ) && !empty($value['fontFamily']['value'])) {
                            $typography .= "font-family: {$value['fontFamily']['value']} $important; ";
                        }
                    }
                    if (($value['fontStyle'] !== 'undefined' ) && !empty($value['fontStyle'])) {
                        $typography .= "font-style: {$value['fontStyle']} $important; ";
                    }
                    if (($value['fontTransform'] !== 'undefined' ) && !empty($value['fontTransform'])) {
                        $typography .= "text-transform: {$value['fontTransform']} $important; ";
                    }
                    if (($value['fontWeight'] !== 'undefined' ) && !empty($value['fontWeight'])) {
                        $typography .= "font-weight: {$value['fontWeight']} $important; ";
                    }
                } 
                return $css . $typography;
            } elseif ($property === 'border') {
                $border = '';
                if (!empty($value['type']) && ($value['type'] !== 'undefined' ) && ($value['type'] !== 'default') && ($value['type'] !== 'none') ) {
                    if (!empty($value['color']['color']) && ($value['color']['color'] !== 'undefined' )) {
                        $border .= "border-color: {$value['color']['color']}; ";
                    } 
                    if (!empty($value['type']) && ($value['type'] !== 'undefined' )) {
                        $border .= "border-style: {$value['type']}; ";
                    } 
                    
                    if (!empty($value['width']['desktop']['top']) && ($value['width']['desktop']['top'] !== 'undefined')) {
                        $border .= "border-top-width: {$value['width']['desktop']['top']}{$value['width']['desktop']['unit']}; ";
                    }
                    if (!empty($value['width']['desktop']['right']) && ($value['width']['desktop']['right'] !== 'undefined')) {
                        $border .= "border-right-width: {$value['width']['desktop']['right']}{$value['width']['desktop']['unit']}; ";
                    }
                    if (!empty($value['width']['desktop']['bottom']) && ($value['width']['desktop']['bottom'] !== 'undefined')) {
                        $border .= "border-bottom-width: {$value['width']['desktop']['bottom']}{$value['width']['desktop']['unit']}; ";
                    }
                    if (!empty($value['width']['desktop']['left']) && ($value['width']['desktop']['left'] !== 'undefined')) {
                        $border .= "border-left-width: {$value['width']['desktop']['left']}{$value['width']['desktop']['unit']}; ";
                    }
                } else if (!empty($value['type']) && ($value['type'] !== 'undefined' ) && ($value['type'] === 'none') ) {
                    $border .= "border: none; ";
                }
                return $css . $border;
            } elseif ($property === 'border-radius') {
                $borderRadius = '';
                if (isset($value['top'], $value['right'], $value['bottom'], $value['left']) && $value['top'] !== '' && $value['right'] !== '' && $value['bottom'] !== '' && $value['left'] !== '') {
                    $borderRadius = "border-radius: {$value['top']}{$value['unit']} {$value['right']}{$value['unit']} {$value['bottom']}{$value['unit']} {$value['left']}{$value['unit']}; ";
                } else {
                    if (isset($value['top']) && $value['top'] !== '') {    
                        $borderRadius .= "border-top-left-radius: {$value['top']}{$value['unit']}; ";
                    }
                    if (isset($value['right']) && $value['right'] !== '') {
                        $borderRadius .= "border-top-right-radius: {$value['right']}{$value['unit']}; ";
                    }
                    if (isset($value['bottom']) && $value['bottom'] !== '') {
                        $borderRadius .= "border-bottom-right-radius: {$value['bottom']}{$value['unit']}; ";
                    }
                    if (isset($value['left']) && $value['left'] !== '') {
                        $borderRadius .= "border-bottom-left-radius: {$value['left']}{$value['unit']}; ";
                    }
                }
                return $css . $borderRadius;
            } elseif ($property === 'border-width') {
                $borderWidth = '';
                if (isset($value['top'], $value['right'], $value['bottom'], $value['left']) && $value['top'] !== '' && $value['right'] !== '' && $value['bottom'] !== '' && $value['left'] !== '') {
                    $borderWidth = "border-width: {$value['top']}{$value['unit']} {$value['right']}{$value['unit']} {$value['bottom']}{$value['unit']} {$value['left']}{$value['unit']}; ";
                } else {
                    if (isset($value['top']) && $value['top'] !== '') {
                        $borderWidth .= "border-top-width: {$value['top']}{$value['unit']}; ";
                    }
                    if (isset($value['right']) && $value['right'] !== '') {
                        $borderWidth .= "border-right-width: {$value['right']}{$value['unit']}; ";
                    }
                    if (isset($value['bottom']) && $value['bottom'] !== '') {
                        $borderWidth .= "border-bottom-width: {$value['bottom']}{$value['unit']}; ";
                    }
                    if (isset($value['left']) && $value['left'] !== '') {
                        $borderWidth .= "border-left-width: {$value['left']}{$value['unit']}; ";
                    }
                }
                return $css . $borderWidth;
            } elseif ($property === 'dual-color') {
                $dualColor = '';
                if ( ($value['colorOpt'] === 'color') &&!empty($value['colorOne']['color']) && ($value['colorOne']['color'] !== 'undefined' ) ) {
                    $dualColor = "background-color: {$value['colorOne']['color']} !important; ";
                } elseif( ($value['colorOpt'] === 'gradient')){
                    if( ($value['type'] === 'linear-gradient') && !empty($value['colorOne']['color']) && ($value['colorOne']['color'] !== 'undefined' ) && !empty($value['colorTwo']['color']) && ($value['colorTwo']['color'] !== 'undefined' ) ){
                        $dualColor = "background-color: transparent !important; background-image: linear-gradient({$value['angle']}deg, {$value['colorOne']['color']} {$value['locationOne']}%, {$value['colorTwo']['color']} {$value['locationTwo']}%) !important; ";
                    } elseif( ($value['type'] === 'radial-gradient') && !empty($value['colorOne']['color']) && ($value['colorOne']['color'] !== 'undefined' ) && !empty($value['colorTwo']['color']) && ($value['colorTwo']['color'] !== 'undefined' ) ){
                        $dualColor = "background-color: transparent !important; background-image: radial-gradient(at {$value['position']}, {$value['colorOne']['color']} {$value['locationOne']}%, {$value['colorTwo']['color']} {$value['locationTwo']}%) !important; ";
                    }
                }
                return $css . $dualColor;
            } elseif ($property === 'background' || $property === 'background-color') {
                $backColor = '';
                if ( $value['enable'] === true && !empty($value['color']) && $value['color'] !== 'undefined' ) {
                    $backColor = "background-color: {$value['color']}; ";
                } 
                return $css . $backColor;
            } elseif ($property === 'color') {
                $Color = '';
                if ( ($value['enable'] === true) && !empty($value['color']) && ($value['color'] !== 'undefined' ) ) {
                    if(array_key_exists('force', $value)){
                        $Color = "color: {$value['color']} !important; ";
                    }else{
                        $Color = "color: {$value['color']}; ";
                    }
                } 
                return $css . $Color;
            }
            if (!empty($value) && !is_array($value) && !empty($value) && ($value !== 'undefined' ) && ($value !== 'undefinedundefined' ) && ($value !== 'undefinedpx' ) && ($value !== 'px' ) && (!(is_array($value)))) {
                return $css . "{$property}: {$value}; ";
            }
            return $css;
        }, '');
        if (!empty($allCss) && $allCss !== 'undefined' ) {
            return "{$selector} { {$allCss} }";
        } else {
            return '';
        }
    }
endif;