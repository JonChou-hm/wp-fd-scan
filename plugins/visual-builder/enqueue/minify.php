<?php
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	All Minify
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_all_minify' ) ) {
add_action( 'after_setup_theme', 'vb_all_minify',999999 );
	
function vb_all_minify() {
 	$minify =vb_minify();
	if(!empty($minify)){ 
		vb_minify_css(vb_style_array(),'vb-style-all.min',VISUALBUILDER_FILE.'/assets/css/');
	//	vb_minify_css(vb_theme_style_array(),'vb-theme-all.min',VISUALBUILDER_FILE.'/theme/assets/css/');
		vb_minify_js(vb_scripts_array(),'vb-script-all.min',VISUALBUILDER_FILE.'/assets/js/');
		ob_start();
    do_action('vb_preview_main_element');

		vb_minify_inline_js(ob_get_clean(), 'preview-element',VISUALBUILDER_FILE.'/assets/js/');
		 
  
 	}
 }
} 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

                                                                    Minify CSS

******************************************************************************************************************************************************
*****************************************************************************************************************************************************/
if ( ! function_exists( 'vb_minify_css' ) ) {
    function vb_minify_css( $array, $name, $path = '' ) {
        global $wp_filesystem;

        if ( empty( $wp_filesystem ) ) {
            require_once ABSPATH . '/wp-admin/includes/file.php';
            WP_Filesystem();
        }

        if ( ! $wp_filesystem->is_dir( $path ) || ! $wp_filesystem->is_writable( $path ) ) {
            error_log("CSS path not writable: $path");
            return;
        }

        $style = '';
        if ( is_array( $array ) ) {
            foreach ( $array as $key => $value ) {
                $file = $path . $key . '.css';
                if ( $wp_filesystem->exists( $file ) ) {
                    $style .= $wp_filesystem->get_contents( $file );
                } else {
                    error_log("CSS file not found: $file");
                }
            }
        } else {
            $style .= $array;
        }

        $output_file = $path . $name . '.css';
        if ( ! $wp_filesystem->put_contents( $output_file,vb_css_minify($style) , FS_CHMOD_FILE ) ) {
            error_log("Failed to write CSS file: $output_file");
        }
    }
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

                                                                    Minify JS

******************************************************************************************************************************************************
*****************************************************************************************************************************************************/
if ( ! function_exists( 'vb_minify_js' ) ) {
    function vb_minify_js( $array, $name, $path = '' ) {
        global $wp_filesystem;

        if ( empty( $wp_filesystem ) ) {
            require_once ABSPATH . '/wp-admin/includes/file.php';
            WP_Filesystem();
        }

        if ( ! $wp_filesystem->is_dir( $path ) || ! $wp_filesystem->is_writable( $path ) ) {
            error_log("JS path not writable: $path");
            return;
        }

        $script = '';
        if ( is_array( $array ) ) {
            foreach ( $array as $key => $value ) {
                $file = $path . $key . '.js';
                if ( $wp_filesystem->exists( $file ) ) {
                    $script .= $wp_filesystem->get_contents( $file );
                } else {
                    error_log("JS file not found: $file");
                }
            }
        } else {
            $script .= $array;
        }

        $output_file = $path . $name . '.js';
        if ( ! $wp_filesystem->put_contents( $output_file, vb_js_minify($script), FS_CHMOD_FILE ) ) {
            error_log("Failed to write JS file: $output_file");
        }
    }
}

if ( ! function_exists( 'vb_minify_inline_js' ) ) {
    function vb_minify_inline_js( $array, $name, $path = '' ) {
              global $wp_filesystem;

        if ( empty( $wp_filesystem ) ) {
            require_once ABSPATH . '/wp-admin/includes/file.php';
            WP_Filesystem();
        }

        if ( ! $wp_filesystem->is_dir( $path ) || ! $wp_filesystem->is_writable( $path ) ) {
            error_log("JS path not writable: $path");
            return;
        }

        $script = '';
  
		$script .= $array;
		$script = preg_replace('#<script[^>]*>(.*?)</script>#is', '$1', $script);
		$output_file = $path . $name . '.js';
        if ( ! $wp_filesystem->put_contents( $output_file,  vb_js_minify($script), FS_CHMOD_FILE ) ) {
            error_log("Failed to write JS file: $output_file");
        }
    }
} 

if( ! function_exists( 'vb_css_minify' ) ) {
	function vb_css_minify( $css = '' ) {

		if( ! is_string( $css ) || $css === '' ) {
			return '';
		}

		$original_css = $css;

		try {

			$strings = [];
			$comments = [];

			$css = preg_replace_callback(
				'~"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'~s',
				function( $match ) use ( &$strings ) {
					$index = count( $strings );
					$strings[] = $match[0];

					return '___VBSTR' . $index . '___';
				},
				$css
			);

			if( $css === null ) {
				return $original_css;
			}

			$css = preg_replace_callback(
				'~/\*![\s\S]*?\*/~',
				function( $match ) use ( &$comments ) {
					$index = count( $comments );
					$comments[] = $match[0];

					return '___VBCOM' . $index . '___';
				},
				$css
			);

			if( $css === null ) {
				return $original_css;
			}

			$css = preg_replace( '~/\*[\s\S]*?\*/~', '', $css );

			if( $css === null ) {
				return $original_css;
			}

			$css = preg_replace( '/\s+/', ' ', $css );

			if( $css === null ) {
				return $original_css;
			}

			$css = preg_replace( '/\s*([{};:,>~])\s*/', '$1', $css );

			if( $css === null ) {
				return $original_css;
			}

			$css = preg_replace( '/;}/', '}', $css );

			if( $css === null ) {
				return $original_css;
			}

			$css = preg_replace_callback(
				'/___VBCOM(\d+)___/',
				function( $match ) use ( &$comments ) {
					$index = (int) $match[1];

					return isset( $comments[$index] ) ? $comments[$index] : $match[0];
				},
				$css
			);

			if( $css === null ) {
				return $original_css;
			}

			$css = preg_replace_callback(
				'/___VBSTR(\d+)___/',
				function( $match ) use ( &$strings ) {
					$index = (int) $match[1];

					return isset( $strings[$index] ) ? $strings[$index] : $match[0];
				},
				$css
			);

			if( $css === null ) {
				return $original_css;
			}

			return trim( $css );

		} catch( \Throwable $e ) {
			return $original_css;
		}
	}
}
  
function vb_js_minify(string $code, bool $keepImportant = true): string
{
    if ($code === '') {
        return '';
    }

    // بعد از این کاراکترها خطر ASI وجود ندارد، یعنی وسط عبارت هستیم.
    $SAFE_END   = '{([;:!?,=-+*/%^&|<>.';
    // این کاراکترها نمی‌توانند شروع دستور جدید باشند، پس خط‌شکن قبلشان بی‌فایده است.
    $SAFE_START = ')}];:,.';

    // کلمه‌هایی که بعد از آن‌ها «/» شروع regex است، نه تقسیم.
    $regexOkWords = array_fill_keys([
        'return', 'typeof', 'instanceof', 'in', 'of', 'new', 'delete', 'void',
        'case', 'do', 'else', 'yield', 'await', 'and', 'or', 'not', 'if', 'while',
    ], true);

    $ID_CHARS  = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_$';
    $OP_CHARS  = '{}()[].,;:!~&|<>=+-*/%^#?';
    $WS_CHARS  = " \t\r\n\f\v";
    $NUM_CHARS = '0123456789';

    $inSet = function (string $set, string $c): bool {
        return $c !== '' && strpos($set, $c) !== false;
    };
    $isId  = function (string $c) use ($ID_CHARS, $inSet): bool { return $inSet($ID_CHARS, $c); };
    $isOp  = function (string $c) use ($OP_CHARS, $inSet): bool { return $inSet($OP_CHARS, $c); };
    $isWs  = function (string $c) use ($WS_CHARS, $inSet): bool { return $inSet($WS_CHARS, $c); };
    $isNum = function (string $c) use ($NUM_CHARS, $inSet): bool { return $inSet($NUM_CHARS, $c); };

    // ---------- مرحلهٔ ۱: لکسر ----------
    $pieces = [];
    $len = strlen($code);
    $i = 0;
    $pendingNl = false;

    $prevPiece = function () use (&$pieces) {
        return $pieces ? $pieces[count($pieces) - 1] : null;
    };
    $push = function (string $text, string $kind) use (&$pieces, &$pendingNl) {
        $pieces[] = ['text' => $text, 'kind' => $kind, 'nl' => $pendingNl];
        $pendingNl = false;
    };

    $regexAllowed = function () use ($prevPiece, $regexOkWords): bool {
        $p = $prevPiece();
        if ($p === null) return true;
        if ($p['kind'] === 'word') return isset($regexOkWords[$p['text']]);
        if ($p['kind'] === 'cmt') return true;
        if ($p['kind'] === 'punct') {
            $t = $p['text'];
            if ($t === '++' || $t === '--') return false;
            $last = substr($t, -1);
            return $last !== ')' && $last !== ']' && $last !== '}';
        }
        return false; // رشته، الگوی متنی، عدد یا regex -> پس «/» تقسیم است
    };

    while ($i < $len) {
        $c = $code[$i];

        if ($isWs($c)) {
            if ($c === "\n") $pendingNl = true;
            $i++;
            continue;
        }

        // کامنت خطی: فقط جداساز می‌شود، اطلاعات خط‌شکن می‌ماند
        if ($c === '/' && ($i + 1 < $len) && $code[$i + 1] === '/') {
            $nl = strpos($code, "\n", $i);
            if ($nl === false) { $i = $len; $pendingNl = true; } else { $i = $nl; }
            continue;
        }
        // کامنت بلوکی
        if ($c === '/' && ($i + 1 < $len) && $code[$i + 1] === '*') {
            $end = strpos($code, '*/', $i + 2);
            $stop = $end === false ? $len : $end + 2;
            if ($keepImportant && $i + 2 < $len && $code[$i + 2] === '!') {
                $push(preg_replace('/\s+/', ' ', substr($code, $i, $stop - $i)), 'cmt');
                $i = $stop;
                continue;
            }
            if (strpbrk(substr($code, $i, $stop - $i), "\r\n") !== false) $pendingNl = true;
            $i = $stop;
            continue;
        }

        // رشتهٔ با نقل‌قول
        if ($c === '"' || $c === "'") {
            $j = $i + 1;
            while ($j < $len) {
                if ($code[$j] === '\\') { $j += 2; continue; }
                if ($code[$j] === $c) { $j++; break; }
                if ($code[$j] === "\n") break; // رشتهٔ بسته‌نشده
                $j++;
            }
            $push(substr($code, $i, $j - $i), 'str');
            $i = $j;
            continue;
        }

        // الگوی متنی (template) با شمارش تودرتویی ${}
        if ($c === '`') {
            $j = $i + 1;
            $depth = 0;
            while ($j < $len) {
                $d = $code[$j];
                if ($d === '\\') { $j += 2; continue; }
                if ($d === '$' && $j + 1 < $len && $code[$j + 1] === '{') { $depth++; $j += 2; continue; }
                if ($depth > 0) {
                    if ($d === '{') $depth++;
                    elseif ($d === '}') $depth--;
                    $j++;
                    continue;
                }
                if ($d === '`') { $j++; break; }
                $j++;
            }
            $push(substr($code, $i, $j - $i), 'tpl');
            $i = $j;
            continue;
        }

        // regex
        if ($c === '/' && $regexAllowed()) {
            $j = $i + 1;
            $cls = false;
            $ok = true;
            while ($j < $len) {
                $d = $code[$j];
                if ($d === '\\') { $j += 2; continue; }
                if ($cls) { if ($d === ']') $cls = false; $j++; continue; }
                if ($d === '[') { $cls = true; $j++; continue; }
                if ($d === '/') { $j++; break; }
                if ($d === "\n") { $ok = false; break; } // پس regex نبود
                $j++;
            }
            if ($ok) {
                while ($j < $len && $isId($code[$j])) $j++; // فلگ‌های regex
                $push(substr($code, $i, $j - $i), 'regex');
                $i = $j;
                continue;
            }
            // اگر نبود، همان «/» به‌عنوان عملگر ذخیره می‌شود
        }

        // شناسه / عدد
        if ($isId($c)) {
            $j = $i;
            $numeric = $isNum($c) || ($c === '.' && $i + 1 < $len && $isNum($code[$i + 1]));
            while ($j < $len && ($isId($code[$j]) || ($numeric && $code[$j] === '.'))) $j++;
            $push(substr($code, $i, $j - $i), $numeric ? 'num' : 'word');
            $i = $j;
            continue;
        }

        // رشتهٔ عملگرها؛ «/» هرگز وارد این رشته نمی‌شود تا regex و تقسیم
        // همیشه روی خودِ «/» تصمیم گرفته شوند
        $j = $i;
        while ($j < $len && $code[$j] !== '/' && $isOp($code[$j])) $j++;
        if ($j === $i) $j = $i + 1; // «/» تنها یا کاراکتر ناشناخته
        $push(substr($code, $i, $j - $i), 'punct');
        $i = $j;
    }

    // ---------- مرحلهٔ ۲: ساخت خروجی ----------
    $out = '';
    $count = count($pieces);
    for ($k = 0; $k < $count; $k++) {
        if ($k > 0) {
            $a = $pieces[$k - 1];
            $b = $pieces[$k];
            $pe = substr($a['text'], -1);
            $ns = substr($b['text'], 0, 1);
            $postfix = ($a['kind'] === 'punct' && ($a['text'] === '++' || $a['text'] === '--'));
            $sep = '';

            if ($b['nl'] && ($postfix || strpos($SAFE_END, $pe) === false) && strpos($SAFE_START, $ns) === false) {
                $sep = "\n"; // خط‌شکن معنا دارد (ASI) یا تنها جداکنندهٔ امن است
            } elseif ($a['kind'] === 'cmt') {
                $sep = ' ';  // انتهای کامنت با شروع توکن بعدی ترکیب نشود
            } elseif ($isId($pe) && $isId($ns)) {
                $sep = ' ';
            } elseif (($pe === '+' || $pe === '-') && ($ns === '+' || $ns === '-')) {
                $sep = ' ';
            } elseif (($pe === '+' || $pe === '-') && $ns === '=') {
                $sep = ' ';
            } elseif ($pe === '/' && $ns === '/') {
                $sep = ' ';
            } elseif ($a['kind'] === 'word' && $a['text'] === 'async' && ($ns === '(' || $ns === '`')) {
                $sep = ' ';  // بدون فاصله، async دیگر تابع async نیست
            }

            $out .= $sep;
        }
        $out .= $pieces[$k]['text'];
    }

    return trim($out);
}