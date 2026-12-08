<?php
declare(strict_types=1);

namespace CheemaForge\Rendering;

final class StyleGenerator {
    private const PROP_MAP = [
        'padding'             => 'padding',
        'margin'              => 'margin',
        'backgroundColor'     => 'background-color',
        'background'          => 'background',
        'gridCols'            => 'grid-template-columns',
        'width'               => 'width',
        'height'              => 'height',
        'objectFit'           => 'object-fit',
        'backgroundSize'      => 'background-size',
        'backgroundPosition'  => 'background-position',
        'color'               => 'color',
        'fontFamily'          => 'font-family',
        'fontSize'            => 'font-size',
        'fontWeight'          => 'font-weight',
        'lineHeight'          => 'line-height',
        'letterSpacing'       => 'letter-spacing',
        'fontStyle'           => 'font-style',
        'textTransform'       => 'text-transform',
        'textDecoration'      => 'text-decoration',
        'textAlign'           => 'text-align',
        'maxWidth'            => 'max-width',
        'minHeight'           => 'min-height',
        'display'             => 'display',
        'flexDirection'       => 'flex-direction',
        'flexWrap'            => 'flex-wrap',
        'justifyContent'      => 'justify-content',
        'alignItems'          => 'align-items',
        'gridTemplateColumns' => 'grid-template-columns',
        'gap'                 => 'gap',
        'border'              => 'border',
        'borderTop'           => 'border-top',
        'borderBottom'        => 'border-bottom',
        'borderLeft'          => 'border-left',
        'borderRight'         => 'border-right',
        'marginTop'           => 'margin-top',
        'marginBottom'        => 'margin-bottom',
        'paddingTop'          => 'padding-top',
        'paddingBottom'       => 'padding-bottom',
        'borderRadius'        => 'border-radius',
        'boxShadow'           => 'box-shadow',
        'opacity'             => 'opacity',
        'backdropFilter'      => 'backdrop-filter',
        'mixBlendMode'        => 'mix-blend-mode',
        'zIndex'              => 'z-index',
        'overflow'            => 'overflow',
        'position'            => 'position',
        'transform'           => 'transform',
        'filter'              => 'filter',
        'gridColumn'          => 'grid-column',
        'gridRow'             => 'grid-row',
    ];

    private static array $desktop = [];
    private static array $tablet  = [];
    private static array $mobile  = [];

    public static function collect(string $id, array $attrs): void {
        if ($id === '') {
            return;
        }
        $sel = '#cf-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $id);
        if ($d = self::rules($attrs)) {
            self::$desktop[] = "{$sel}{{$d}}";
        }
        if ($h = self::hover_rules($attrs)) {
            self::$desktop[] = "{$sel}{transition:all .2s ease;}{$sel}:hover{{$h}}";
        }
        if (!empty($attrs['tablet']) && is_array($attrs['tablet']) && ($t = self::rules($attrs['tablet']))) {
            self::$tablet[] = "{$sel}{{$t}}";
        }
        if (!empty($attrs['hideDesktop'])) {
            self::$desktop[] = "@media(min-width:1025px){{$sel}{display:none!important;}}";
        }
        if (!empty($attrs['hideTablet'])) {
            self::$desktop[] = "@media(min-width:768px) and (max-width:1024px){{$sel}{display:none!important;}}";
        }
        if (!empty($attrs['hideMobile'])) {
            self::$mobile[] = "{$sel}{display:none!important;}";
        }
        $mobileAttrs = (!empty($attrs['mobile']) && is_array($attrs['mobile'])) ? $attrs['mobile'] : [];
        $mobileAttrs = self::auto_responsive($attrs, $mobileAttrs);
        if ($m = self::rules($mobileAttrs)) {
            self::$mobile[] = "{$sel}{{$m}}";
        }
    }

    public static function flush_css(): string {
        $css = implode('', self::$desktop);
        if (self::$tablet) {
            $css .= '@media(max-width:1024px){' . implode('', self::$tablet) . '}';
        }
        if (self::$mobile) {
            $css .= '@media(max-width:767px){' . implode('', self::$mobile) . '}';
        }
        self::$desktop = self::$tablet = self::$mobile = [];
        return $css;
    }

private static function auto_responsive(array $desktop, array $mobile): array {
        // Stack multi-column CSS grids to 1 column on mobile unless explicitly overridden.
        if (!empty($desktop['gridTemplateColumns']) && empty($mobile['gridTemplateColumns'])) {
            $mobile['gridTemplateColumns'] = '1fr';
        }
        // Scale oversized display headings cleanly on mobile screens.
        if (!empty($desktop['fontSize']) && empty($mobile['fontSize']) && preg_match('/^(\d+)px$/', (string) $desktop['fontSize'], $m) && (int) $m[1] >= 36) {
            $mobile['fontSize'] = 'clamp(26px, 7.5vw, 34px)';
        }
        // Prevent horizontal flex rows from overflowing mobile viewports.
        if (($desktop['display'] ?? '') === 'flex' && ($desktop['flexDirection'] ?? '') === 'row' && empty($mobile['flexDirection'])) {
            $mobile['flexWrap'] = 'wrap';
        }
        return $mobile;
    }

    private static function rules(array $attrs): string {
        $out = [];
        foreach (self::PROP_MAP as $key => $prop) {
            if (isset($attrs[$key]) && is_string($attrs[$key]) && $attrs[$key] !== '') {
                $val = preg_replace('/[^a-zA-Z0-9#\-\s.,()%\/\'"]/', '', $attrs[$key]);
                if ($key === 'gridTemplateColumns' && ctype_digit(trim($val))) {
                    $val = 'repeat(' . max(1, min(12, (int) $val)) . ',minmax(0,1fr))';
                }
                if (in_array($key, ['padding', 'margin'], true) && $val !== '') {
                    $parts = preg_split('/\s+/', trim($val)) ?: [];
                    $val   = implode(' ', array_map(static fn(string $p): string => preg_match('/^-?\d+(\.\d+)?$/', $p) && $p !== '0' ? $p . 'px' : $p, $parts));
                }
                if ($val !== '') {
                    $out[] = "{$prop}:{$val}";
                }
            }
        }
        if (!empty($attrs['backgroundGradient']) && is_string($attrs['backgroundGradient'])) {
            $grad = preg_replace('/[^a-zA-Z0-9#\-\s.,()%]/', '', $attrs['backgroundGradient']);
            if ($grad !== '') {
                $out[] = "background-image:{$grad}";
            }
        } elseif (!empty($attrs['backgroundImage']) && is_string($attrs['backgroundImage'])) {
            $url = esc_url_raw($attrs['backgroundImage']);
            if ($url !== '') {
                $out[] = "background-image:url('{$url}')";
                if (empty($attrs['backgroundSize'])) {
                    $out[] = 'background-size:cover';
                }
                if (empty($attrs['backgroundPosition'])) {
                    $out[] = 'background-position:center';
                }
            }
        }
        return implode(';', $out);
    }

    private static function hover_rules(array $attrs): string {
        $out = [];
        if (!empty($attrs['hoverColor']) && is_string($attrs['hoverColor'])) {
            $out[] = 'color:' . preg_replace('/[^a-zA-Z0-9#\-\s.,()%]/', '', $attrs['hoverColor']);
        }
        if (!empty($attrs['hoverBg']) && is_string($attrs['hoverBg'])) {
            $out[] = 'background-color:' . preg_replace('/[^a-zA-Z0-9#\-\s.,()%]/', '', $attrs['hoverBg']);
        }
        if (!empty($attrs['hoverScale']) && is_string($attrs['hoverScale'])) {
            $scale = preg_replace('/[^0-9.]/', '', $attrs['hoverScale']);
            if ($scale !== '') {
                $out[] = "transform:scale({$scale})";
            }
        }
        return implode(';', $out);
    }
}