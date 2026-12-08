<?php
/**
 * Map and video embeds the scoped agent may place in post content.
 *
 * The agent runs as the `bitbot_agent` user, which lacks unfiltered_html, so
 * WordPress's content KSES removes every <iframe> on save. That ceiling stays,
 * and nothing here loosens KSES: there is NO wp_kses_allowed_html filter.
 *
 * ONE path, no modes chosen from the request: while an agent save runs
 * (content_save_pre), core KSES sees only content from which two kinds of
 * iframe element have been swapped for inert tokens, and after it the tokens
 * are put back:
 *   - an element BYTE-IDENTICAL to one in the markup stored on the SERVER for
 *     the very post being saved (read by the caller, never inferred from the
 *     request, at most as many times as it is stored) stays as it is;
 *   - a NEW element that passes the strict grammar and the allow-list
 *     (Google Maps, YouTube, Vimeo) is rebuilt canonically from validated
 *     parts (a defined attribute set, escaped values), never from raw input.
 * Anything else is left in the text and core KSES removes it. The caller also
 * refuses the whole edit, with the reason, before saving.
 *
 * Token state is per save: each content_save_pre pass mints its own nonce and
 * map, restore() consumes exactly that pass, a token must appear exactly once
 * in text position, and anything else (duplicate, missing, moved into a tag,
 * foreign) is recorded as a violation that the caller reports. A final audit
 * of the saved content checks every iframe is a stored one or a valid new one.
 *
 * The decisions are pure functions (no WordPress calls) so they run under a
 * plain `php` test harness. Only the filter functions and scope() touch
 * WordPress.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class BitBot_Agent_Embeds {

    /**
     * THE allow-list: exact host + a strict path pattern. Filterable with
     * `bitbot_agent_embed_sources`. Query strings are allowed on a matching
     * path; credentials, ports, non-https and traversal never are.
     *
     * Google Maps: /maps/embed (the copy-paste embed, which carries its
     * location in the query) and /maps/embed/v1/<mode> (the Embed API, five
     * modes). My Maps: /maps/d/embed and /maps/d/u/<digits>/embed.
     */
    const SOURCES = array(
        array( 'host' => 'www.google.com',           'path' => '#^/maps/embed$#' ),
        array( 'host' => 'www.google.com',           'path' => '#^/maps/embed/v1/(?:place|view|directions|streetview|search)$#' ),
        array( 'host' => 'www.google.com',           'path' => '#^/maps/d/embed$#' ),
        array( 'host' => 'www.google.com',           'path' => '#^/maps/d/u/\d+/embed$#' ),
        array( 'host' => 'maps.google.com',          'path' => '#^/maps/embed$#' ),
        array( 'host' => 'www.youtube.com',          'path' => '#^/embed(?:/[A-Za-z0-9_-]+)?$#' ),
        array( 'host' => 'www.youtube-nocookie.com', 'path' => '#^/embed(?:/[A-Za-z0-9_-]+)?$#' ),
        array( 'host' => 'player.vimeo.com',         'path' => '#^/video/\d+$#' ),
    );

    /**
     * The defined attribute set of a NEW embed, in the order it is written.
     * Anything outside it (srcdoc, sandbox, csp, name, on*, data-*, ...)
     * refuses the whole write. Nothing is silently dropped.
     */
    const ATTRIBUTES = array( 'src', 'width', 'height', 'title', 'loading', 'allowfullscreen', 'referrerpolicy', 'allow', 'class', 'id', 'style', 'frameborder' );

    const REFERRER_POLICIES = array( 'no-referrer', 'no-referrer-when-downgrade', 'origin', 'origin-when-cross-origin', 'same-origin', 'strict-origin', 'strict-origin-when-cross-origin', 'unsafe-url' );

    const STYLE_PROPERTIES = array( 'border', 'border-radius', 'width', 'height', 'max-width', 'max-height', 'min-height', 'aspect-ratio', 'margin', 'display' );

    /** One complete iframe element. The whole attribute sequence must match the grammar: whitespace-separated names, quoted values without < or >, nothing else. */
    const ELEMENT_RE = '#<iframe((?:\s+[A-Za-z][A-Za-z0-9:_-]*(?:\s*=\s*(?:"[^"<>]*"|\'[^\'<>]*\'|[^\s"\'<>=`]+))?)*)\s*>\s*</iframe\s*>#i';
    const ATTR_RE    = '#\s+([A-Za-z][A-Za-z0-9:_-]*)(?:\s*=\s*(?:"([^"<>]*)"|\'([^\'<>]*)\'|([^\s"\'<>=`]+)))?#';

    /** Tolerant finder for the STORED side only: an iframe from its opening tag (quoted values may hold ">") to the first closing tag. */
    const SPAN_RE = '#<iframe\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>.*?</iframe\s*>#is';

    const TOKEN_RE = '/bitbotembed[0-9a-f]{24}n\d+z/';

    const ALLOWED_TEXT = 'Only map and video embeds are allowed: Google Maps (www.google.com/maps/embed or /maps/d/embed), YouTube (www.youtube.com/embed, www.youtube-nocookie.com/embed) and Vimeo (player.vimeo.com/video). For anything else use a plain link.';

    /** @var array[] One entry per open scope: array( 'uid' => int, 'stored' => array( raw element => count ), 'depth' => passes at entry ). */
    private static $scopes = array();

    const FOREIGN_REASON = 'its src is not on the allowed list';

    /** @var array The owner approval context of the apply in flight: fp, approvals, granted (src => true), used (challenges). */
    private static $ctx = array();

    /** @var array[] Asks for the owner raised by gate() since reset_asks(). */
    private static $asks = array();

    /** @var array[] One entry per content_save_pre pass in flight: array( 'tokens' => array( token => markup ) ). */
    private static $passes = array();

    /** @var string[] Violations seen since the outermost scope opened. */
    private static $violations = array();

    /** @return array[] */
    public static function sources() {
        $list = self::SOURCES;
        if ( function_exists( 'apply_filters' ) ) {
            $list = apply_filters( 'bitbot_agent_embed_sources', $list );
        }
        return is_array( $list ) ? $list : self::SOURCES;
    }

    /** Is this src an https URL on an allow-listed host and path? */
    public static function src_allowed( $src ) {
        if ( ! is_string( $src ) ) {
            return false;
        }
        $src = trim( html_entity_decode( $src, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        if ( '' === $src || preg_match( '/[\x00-\x20\x7f\\\\]/', $src ) || 0 !== stripos( $src, 'https://' ) ) {
            return false;
        }
        $parts = wp_parse_url( $src );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['path'] ) ) {
            return false;
        }
        if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) ) {
            return false;
        }
        $path = $parts['path'];
        if ( false !== strpos( $path, '..' ) || preg_match( '/%(?:2e|2f|5c|00)/i', $path ) ) {
            return false;
        }
        $host = strtolower( $parts['host'] );
        foreach ( self::sources() as $rule ) {
            if ( isset( $rule['host'], $rule['path'] ) && $host === $rule['host'] && preg_match( $rule['path'], $path ) ) {
                return true;
            }
        }
        return false;
    }

    /** Parse the attribute list of a strict-grammar element body. @return array[] list of array( lower-case name, value ) */
    private static function parse_attrs( $body ) {
        $attrs = array();
        if ( preg_match_all( self::ATTR_RE, $body, $am, PREG_SET_ORDER ) ) {
            foreach ( $am as $a ) {
                $value = '';
                foreach ( array( 2, 3, 4 ) as $i ) {
                    if ( isset( $a[ $i ] ) && '' !== $a[ $i ] ) {
                        $value = $a[ $i ];
                    }
                }
                $attrs[] = array( strtolower( $a[1] ), $value );
            }
        }
        return $attrs;
    }

    /**
     * Every iframe element that matches the strict grammar, as
     * array( 'raw' => whole element, 'offset' => int, 'attrs' => list of array( name, value ) ).
     */
    public static function elements( $html ) {
        $out = array();
        if ( false === preg_match_all( self::ELEMENT_RE, (string) $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
            return $out;
        }
        foreach ( $m as $hit ) {
            $out[] = array( 'raw' => $hit[0][0], 'offset' => $hit[0][1], 'attrs' => self::parse_attrs( $hit[1][0] ) );
        }
        return $out;
    }

    /** Every iframe from "<iframe" to its first "</iframe>", however it is written: array( 'raw' =>, 'offset' => ). Used for stored and incoming markup alike. */
    public static function spans( $html ) {
        $out = array();
        if ( false === preg_match_all( self::SPAN_RE, (string) $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
            return $out;
        }
        foreach ( $m as $hit ) {
            $out[] = array( 'raw' => $hit[0][0], 'offset' => $hit[0][1] );
        }
        return $out;
    }

    /** Offsets of every "<iframe" in the markup, well formed or not. @return int[] */
    private static function broad_offsets( $html ) {
        $o = array();
        if ( preg_match_all( '/<\s*iframe/i', (string) $html, $m, PREG_OFFSET_CAPTURE ) ) {
            foreach ( $m[0] as $hit ) {
                $o[] = $hit[1];
            }
        }
        return $o;
    }

    /** Count of iframes in the markup, well formed or not. */
    public static function iframe_count( $html ) {
        return count( self::broad_offsets( $html ) );
    }

    /**
     * Can every iframe in this STORED markup be isolated exactly (an opening
     * "<iframe" per tolerant span, no nesting, no unclosed tag)? Returns the
     * refusal sentence when one cannot, else null.
     */
    public static function stored_problem( $stored ) {
        $stored = (string) $stored;
        if ( 0 === self::iframe_count( $stored ) ) {
            return null;
        }
        $spans = self::spans( $stored );
        $ok    = count( $spans ) === self::iframe_count( $stored );
        foreach ( $spans as $s ) {
            if ( 1 !== self::iframe_count( $s['raw'] ) ) {
                $ok = false;
            }
        }
        if ( $ok ) {
            return null;
        }
        return 'Refused, nothing was saved. An embed already on this page blocks this edit: the page holds an <iframe> whose markup cannot be isolated safely, so saving would risk deleting or altering it. Do NOT remove or change that embed to get past this refusal; the site owner can edit this page themselves in WordPress.';
    }

    /** Counted raw elements of a stored string: array( raw => count ). */
    public static function stored_elements( $stored ) {
        $out = array();
        foreach ( self::spans( $stored ) as $s ) {
            $out[ $s['raw'] ] = isset( $out[ $s['raw'] ] ) ? $out[ $s['raw'] ] + 1 : 1;
        }
        return $out;
    }

    /** Best-effort src of a malformed iframe, for the message only. */
    private static function loose_src( $html, $offset ) {
        $chunk = substr( (string) $html, (int) $offset, 400 );
        if ( preg_match( '/\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))/i', $chunk, $m ) ) {
            foreach ( array( 1, 2, 3 ) as $i ) {
                if ( isset( $m[ $i ] ) && '' !== $m[ $i ] ) {
                    return $m[ $i ];
                }
            }
        }
        return '(no src)';
    }

    private static function trim_src( $src ) {
        return strlen( $src ) > 200 ? substr( $src, 0, 200 ) . '...' : $src;
    }

    /** Value of one attribute list entry by name, or null. */
    private static function attr_value( $attrs, $name ) {
        foreach ( $attrs as $a ) {
            if ( $a[0] === $name ) {
                return $a[1];
            }
        }
        return null;
    }

    /** Safe inline style: whitelisted properties, plain values. Returns the canonical style or null. */
    public static function clean_style( $style ) {
        $style = html_entity_decode( (string) $style, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $out   = array();
        foreach ( explode( ';', $style ) as $decl ) {
            $decl = trim( $decl );
            if ( '' === $decl ) {
                continue;
            }
            if ( ! preg_match( '/^([a-z-]+)\s*:\s*(.+)$/i', $decl, $m ) ) {
                return null;
            }
            $prop = strtolower( $m[1] );
            $val  = trim( $m[2] );
            if ( ! in_array( $prop, self::STYLE_PROPERTIES, true ) || ! preg_match( '#^[a-zA-Z0-9\#%.\s,()/-]+$#', $val ) || preg_match( '/url|expression|import|javascript|var\(/i', $val ) ) {
                return null;
            }
            $out[] = $prop . ': ' . $val;
        }
        return implode( '; ', $out ) . ( empty( $out ) ? '' : ';' );
    }

    /** Strict grammar of an `allow` value: feature names (optionally with 'self', 'src', 'none' or *), separated by semicolons. */
    public static function allow_ok( $value ) {
        $plain = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        if ( strlen( $plain ) > 300 || '' === trim( $plain ) ) {
            return false;
        }
        foreach ( explode( ';', $plain ) as $entry ) {
            $entry = trim( $entry );
            if ( '' === $entry ) {
                continue;
            }
            if ( ! preg_match( '/^[a-z][a-z-]{0,40}(?:\s+(?:\*|\'self\'|\'src\'|\'none\'))?$/', $entry ) ) {
                return false;
            }
        }
        return true;
    }

    /** Why this NEW iframe's attributes may not be saved, or null (placement is judged separately). */
    public static function attrs_problem( $attrs ) {
        $seen = array();
        foreach ( $attrs as $a ) {
            if ( isset( $seen[ $a[0] ] ) ) {
                return 'it repeats the attribute "' . substr( $a[0], 0, 40 ) . '"';
            }
            $seen[ $a[0] ] = true;
        }
        if ( ! isset( $seen['src'] ) ) {
            return 'it has no src';
        }
        foreach ( $attrs as $a ) {
            list( $name, $value ) = $a;
            if ( ! in_array( $name, self::ATTRIBUTES, true ) ) {
                return 'it carries the attribute "' . substr( $name, 0, 40 ) . '", which is not allowed on an embed';
            }
            $plain = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $bad   = false;
            switch ( $name ) {
                case 'width':
                case 'height':
                    $bad = ! preg_match( '/^\d{1,4}%?$/', $value );
                    break;
                case 'loading':
                    $bad = ! in_array( $value, array( 'lazy', 'eager' ), true );
                    break;
                case 'referrerpolicy':
                    $bad = ! in_array( $value, self::REFERRER_POLICIES, true );
                    break;
                case 'frameborder':
                    $bad = ! in_array( $value, array( '0', '1' ), true );
                    break;
                case 'allowfullscreen':
                    $bad = ! in_array( strtolower( $value ), array( '', 'allowfullscreen', 'true' ), true );
                    break;
                case 'title':
                    $bad = strlen( $plain ) > 200 || preg_match( '/[\x00-\x1f]/', $plain );
                    break;
                case 'style':
                    $bad = null === self::clean_style( $value );
                    break;
                case 'allow':
                    $bad = ! self::allow_ok( $value );
                    break;
                case 'class':
                    $bad = ! preg_match( '/^[A-Za-z0-9_ -]{1,100}$/', $plain );
                    break;
                case 'id':
                    $bad = ! preg_match( '/^[A-Za-z][A-Za-z0-9_:.-]{0,60}$/', $plain );
                    break;
            }
            if ( $bad ) {
                return 'its ' . $name . ' value is not allowed';
            }
        }
        $src = (string) self::attr_value( $attrs, 'src' );
        if ( ! self::src_allowed( $src ) && empty( self::$ctx['granted'][ html_entity_decode( $src, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ] ) ) {
            return self::FOREIGN_REASON;
        }
        return null;
    }

    /** The canonical markup for a validated iframe, built only from validated parts. */
    public static function canonical( $attrs ) {
        $esc = static function ( $v ) {
            return htmlspecialchars( html_entity_decode( (string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), ENT_QUOTES, 'UTF-8' );
        };
        $out = '<iframe';
        foreach ( self::ATTRIBUTES as $name ) {
            $value = self::attr_value( $attrs, $name );
            if ( null === $value ) {
                continue;
            }
            if ( 'allowfullscreen' === $name ) {
                $out .= ' allowfullscreen';
            } elseif ( 'style' === $name ) {
                $out .= ' style="' . $esc( self::clean_style( $value ) ) . '"';
            } else {
                $out .= ' ' . $name . '="' . $esc( $value ) . '"';
            }
        }
        return $out . '></iframe>';
    }

    /** Srcs (entity-decoded) of every well-formed iframe in the markup. @return string[] */
    public static function srcs( $html ) {
        $out = array();
        foreach ( self::elements( $html ) as $el ) {
            foreach ( $el['attrs'] as $a ) {
                if ( 'src' === $a[0] ) {
                    $out[] = html_entity_decode( $a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                }
            }
        }
        return $out;
    }

    /** Is this whole span a strict-grammar element that passes validation? Returns its attrs, or null. */
    private static function valid_new( $raw ) {
        if ( 1 !== preg_match( self::ELEMENT_RE, $raw, $m ) || $m[0] !== $raw ) {
            return null;
        }
        $attrs = self::parse_attrs( $m[1] );
        return null === self::attrs_problem( $attrs ) ? $attrs : null;
    }

    /**
     * Every iframe in the markup that may not be saved, as
     * array( 'tag' => key, 'src' => shown, 'reason' => ... ).
     */
    public static function problems( $html, array $keep = array() ) {
        $html   = (string) $html;
        $out    = array();
        $strict = array();
        $bad    = array();
        $els    = self::elements( $html );
        $kraw   = array();
        foreach ( $els as $el ) {
            if ( isset( $keep[ $el['offset'] ] ) ) {
                $kraw[ $el['raw'] ] = true;
            }
        }
        $outside_raws = array();
        if ( false !== strpos( $html, '<!-- wp:' ) && ! empty( $els ) ) {
            $outside = preg_replace( '#<!--\s*wp:html\s*-->.*?<!--\s*/wp:html\s*-->#s', '', $html );
            foreach ( self::elements( $outside ) as $el ) {
                $outside_raws[ $el['raw'] ] = true;
            }
        }
        foreach ( $els as $el ) {
            $strict[ $el['offset'] ] = true;
            if ( isset( $keep[ $el['offset'] ] ) ) {
                continue;
            }
            $why = self::attrs_problem( $el['attrs'] );
            if ( null !== $why ) {
                $src = self::attr_value( $el['attrs'], 'src' );
                $out[] = array( 'tag' => $el['raw'], 'src' => self::trim_src( null === $src || '' === $src ? '(no src)' : $src ), 'full' => html_entity_decode( (string) $src, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'reason' => $why, 'placed' => empty( $outside_raws[ $el['raw'] ] ) );
                $bad[ $el['raw'] ] = true;
            }
        }
        foreach ( self::broad_offsets( $html ) as $off ) {
            if ( isset( $keep[ $off ] ) ) {
                continue;
            }
            if ( empty( $strict[ $off ] ) ) {
                $out[] = array( 'tag' => 'malformed@' . substr( $html, $off, 60 ), 'src' => self::trim_src( self::loose_src( $html, $off ) ), 'reason' => 'its markup is malformed or is not a complete <iframe ...></iframe> element with plain attributes' );
            }
        }
        if ( false !== strpos( $html, '<!-- wp:' ) && ! empty( $els ) ) {
            $outside = preg_replace( '#<!--\s*wp:html\s*-->.*?<!--\s*/wp:html\s*-->#s', '', $html );
            foreach ( self::elements( $outside ) as $el ) {
                if ( empty( $bad[ $el['raw'] ] ) && empty( $kraw[ $el['raw'] ] ) ) {
                    $src   = self::attr_value( $el['attrs'], 'src' );
                    $out[] = array( 'tag' => $el['raw'], 'src' => self::trim_src( (string) $src ), 'reason' => 'it is not inside its own Custom HTML block (<!-- wp:html --> ... <!-- /wp:html -->); in a paragraph or any other block the save leaves an empty block' );
                }
            }
        }
        return $out;
    }

    private static function describe( $list ) {
        $parts = array();
        foreach ( $list as $p ) {
            $parts[] = 'an <iframe> with src ' . $p['src'] . ' (' . $p['reason'] . ')';
        }
        return implode( '; ', $parts );
    }

    /**
     * Plain reason this markup may not be saved by the agent, or null.
     * $previous is the content now on the page: a problem iframe that is
     * already there is the owner's, and it blocks the edit (saving would
     * delete it) with a message that says so.
     */
    public static function refusal( $html, $previous = null ) {
        $now = self::problems( $html );
        if ( empty( $now ) ) {
            return null;
        }
        $had = array();
        if ( is_string( $previous ) && '' !== $previous ) {
            foreach ( self::problems( $previous ) as $p ) {
                $had[ $p['tag'] ] = true;
            }
        }
        $fresh = array();
        $kept  = array();
        foreach ( $now as $p ) {
            if ( isset( $had[ $p['tag'] ] ) ) {
                $kept[] = $p;
            } else {
                $fresh[] = $p;
            }
        }
        $existing = empty( $kept ) ? '' : 'An embed already on this page blocks this edit: the page already holds ' . self::describe( $kept ) . ', and saving would delete it. Do NOT remove or change that embed to get past this refusal; the site owner can edit this page themselves in WordPress.';
        if ( empty( $fresh ) ) {
            return 'Refused, nothing was saved. ' . $existing;
        }
        return 'Refused, nothing was saved: this content holds ' . self::describe( $fresh ) . '. ' . self::ALLOWED_TEXT . ' Embeds go in their own Custom HTML block (wp:html).' . ( '' === $existing ? '' : ' ' . $existing );
    }

    /** String values of a REST field: a string, or { raw: string }. @return string[] */
    public static function field_strings( $value ) {
        if ( is_string( $value ) ) {
            return array( $value );
        }
        if ( is_array( $value ) && isset( $value['raw'] ) && is_string( $value['raw'] ) ) {
            return array( $value['raw'] );
        }
        return array();
    }

    /** Every string leaf of a value, with the top-level key it sits under. @return array[] list of array( key, string ) */
    private static function leaves( $value, $key, $depth = 0 ) {
        if ( is_string( $value ) ) {
            return array( array( $key, $value ) );
        }
        $out = array();
        if ( is_array( $value ) && $depth < 8 ) {
            foreach ( $value as $v ) {
                $out = array_merge( $out, self::leaves( $v, $key, $depth + 1 ) );
            }
        }
        return $out;
    }

    /**
     * Refusal for a REST write, judged on EVERY parameter set WordPress will
     * see (body, query string, JSON) and on EVERY string in them: the
     * top-level `content` follows refusal() on post-like routes; an iframe in
     * ANY other field (title, excerpt, description, caption, meta, a field a
     * plugin registered...) is never allowed.
     *
     * @param array[]     $sets      Parameter arrays (body, inline query).
     * @param bool        $post_like Route writes post, page, template or block content.
     * @param string|null $previous  Content now stored on the target item.
     */
    public static function request_refusal( array $sets, $post_like, $previous = null, $post_id = 0, $title = '' ) {
        foreach ( $sets as $set ) {
            if ( ! is_array( $set ) ) {
                continue;
            }
            foreach ( $set as $key => $value ) {
                $key = (string) $key;
                if ( 'content' === $key ) {
                    foreach ( self::field_strings( $value ) as $str ) {
                        if ( ! $post_like ) {
                            if ( self::iframe_count( $str ) > 0 ) {
                                return 'Refused, nothing was saved: an <iframe> cannot be written to this route. Embeds go only in post or page content, inside a Custom HTML block (wp:html). ' . self::ALLOWED_TEXT;
                            }
                            continue;
                        }
                        if ( 0 === self::iframe_count( $str ) && 0 === self::iframe_count( (string) $previous ) ) {
                            continue;
                        }
                        $why = self::gate( $str, (string) $previous, $post_id, $title );
                        if ( null !== $why ) {
                            return $why;
                        }
                    }
                    // Any other string inside a structured content value ({ rendered }, ...).
                    if ( is_array( $value ) ) {
                        foreach ( self::leaves( array_diff_key( $value, array( 'raw' => 1 ) ), $key ) as $leaf ) {
                            if ( self::iframe_count( $leaf[1] ) > 0 ) {
                                return 'Refused, nothing was saved: an <iframe> in the ' . $key . ' is never allowed there.';
                            }
                        }
                    }
                    continue;
                }
                foreach ( self::leaves( $value, $key ) as $leaf ) {
                    if ( self::iframe_count( $leaf[1] ) > 0 ) {
                        return 'Refused, nothing was saved: an <iframe> in the ' . $key . ' is never allowed. Embeds go only in the content, inside a Custom HTML block (wp:html).';
                    }
                }
            }
        }
        return null;
    }

    /** Every content string in the parameter sets. @return string[] */
    public static function request_contents( array $sets ) {
        $out = array();
        foreach ( $sets as $set ) {
            if ( is_array( $set ) && isset( $set['content'] ) ) {
                $out = array_merge( $out, self::field_strings( $set['content'] ) );
            }
        }
        return $out;
    }

    /**
     * What a save is expected to leave behind, for the check afterwards:
     * the sent content(s), else the content that was stored before.
     *
     * @param string[] $sent   Content strings the request carried.
     * @param string   $stored Content stored before the request.
     * @return string[]
     */
    public static function expected_contents( array $sent, $stored ) {
        return empty( $sent ) ? array( (string) $stored ) : $sent;
    }

    /** Srcs of iframes in $input that are absent from $saved (multiset difference, entity-decoded). @return string[] */
    public static function lost_srcs( $input, $saved ) {
        $have = array();
        foreach ( self::srcs( $saved ) as $src ) {
            $have[ $src ] = isset( $have[ $src ] ) ? $have[ $src ] + 1 : 1;
        }
        $lost = array();
        foreach ( self::srcs( $input ) as $src ) {
            if ( ! empty( $have[ $src ] ) ) {
                $have[ $src ]--;
            } else {
                $lost[] = $src;
            }
        }
        if ( empty( $lost ) && self::iframe_count( $saved ) < self::iframe_count( $input ) ) {
            $lost[] = '(an embed with unreadable markup)';
        }
        return $lost;
    }

    /**
     * FINAL CHECK on what was saved: every iframe in it must be one that was
     * stored (byte-identical, no more often than stored) or a valid new one.
     * Returns the srcs of any that are neither.
     *
     * @param string $saved  Saved content.
     * @param string $stored Content stored before the save ('' for a creation).
     * @return string[]
     */
    public static function unexpected_iframes( $saved, $stored ) {
        $saved  = (string) $saved;
        $left   = self::stored_elements( $stored );
        $spans  = self::spans( $saved );
        $out    = array();
        foreach ( $spans as $s ) {
            if ( ! empty( $left[ $s['raw'] ] ) ) {
                $left[ $s['raw'] ]--;
            } elseif ( null === self::valid_new( $s['raw'] ) ) {
                $out[] = self::trim_src( self::loose_src( $s['raw'], 0 ) );
            }
        }
        if ( count( $spans ) < self::iframe_count( $saved ) ) {
            $out[] = '(an iframe with unreadable markup)';
        }
        return $out;
    }

    /**
     * OWNER APPROVAL. The only obstacle some embeds meet is that the OWNER has
     * not said yes: a well-formed iframe from a host outside the allow-list,
     * or an edit that would remove or change an embed the page already holds.
     * gate() turns those into asks; the backend shows the owner the existing
     * Allow / Deny card and re-sends the SAME apply with the approvals.
     *
     * An approval is an HMAC the plugin made itself (keyed with a site salt the
     * model and the backend never see) over: the fingerprint of the exact apply
     * request, the kind of ask, the exact src (or element hash), the target post
     * id, the stored content hash and an expiry. It is valid for one apply, once.
     * A different src, post, request, stored content or a second use fails the
     * check and raises a fresh ask instead.
     */
    const APPROVAL_TTL = 900;

    /** Start the approval context of ONE apply request. $approvals come from the backend's top-level field, never from the model's arguments. */
    public static function begin_approval( $fp, array $approvals ) {
        self::$ctx   = array( 'fp' => (string) $fp, 'approvals' => $approvals, 'granted' => array(), 'used' => array() );
        self::$asks = array();
        self::$notes = array();
    }

    /** End the context. A successful apply spends every approval it used. */
    public static function end_approval( $applied ) {
        if ( $applied && function_exists( 'set_transient' ) ) {
            foreach ( (array) ( self::$ctx['used'] ?? array() ) as $challenge ) {
                set_transient( 'bitbot_embed_ap_' . sha1( $challenge ), 1, self::APPROVAL_TTL * 2 );
            }
        }
        self::$ctx = array();
    }

    /** Facts the result must state (an owner's embed removed, kept in the revisions); clears them. @return string[] */
    public static function take_notes() {
        $n           = array_values( self::$notes );
        self::$notes = array();
        return $n;
    }

    /** @var string[] */
    private static $notes = array();

    /**
     * Is the text about to be replaced recoverable? A revision of the stored text is kept
     * (the post exists, revisions are on). A creation (no post) has nothing to lose.
     */
    private static function removal_kept( $post_id ) {
        if ( (int) $post_id <= 0 || ! class_exists( 'BitBot_Draft_Send' ) ) {
            return false;
        }
        $k = BitBot_Draft_Send::keep_revision( (int) $post_id );
        return ! empty( $k['kept'] );
    }

    /** Asks raised since begin_approval(); clears them. @return array[] */
    public static function take_asks() {
        $a          = self::$asks;
        self::$asks = array();
        return $a;
    }

    public static function has_asks() {
        return ! empty( self::$asks );
    }

    private static function approval_mac( $type, $key, $post_id, $stored, $expires ) {
        $secret = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'bitbot-test-salt';
        return hash_hmac( 'sha256', implode( "\n", array( (string) ( self::$ctx['fp'] ?? '' ), $type, $key, (int) $post_id, hash( 'sha256', (string) $stored ), (int) $expires ) ), $secret );
    }

    /** Did the owner approve exactly this ask in this apply? */
    private static function approved( $type, $key, $post_id, $stored ) {
        foreach ( (array) ( self::$ctx['approvals'] ?? array() ) as $a ) {
            if ( ! is_array( $a ) || ( $a['type'] ?? '' ) !== $type || ( $a['key'] ?? '' ) !== $key ) {
                continue;
            }
            $expires   = (int) ( $a['expires'] ?? 0 );
            $challenge = (string) ( $a['challenge'] ?? '' );
            if ( '' === $challenge || $expires < time() || ! hash_equals( self::approval_mac( $type, $key, $post_id, $stored, $expires ), $challenge ) ) {
                continue;
            }
            if ( function_exists( 'get_transient' ) && get_transient( 'bitbot_embed_ap_' . sha1( $challenge ) ) ) {
                continue;
            }
            self::$ctx['used'][] = $challenge;
            return true;
        }
        return false;
    }

    private static function make_ask( $type, $key, $src, $post_id, $stored, $title ) {
        $expires = time() + self::APPROVAL_TTL;
        $host    = '' === (string) $src ? '' : (string) wp_parse_url( (string) $src, PHP_URL_HOST );
        return array(
            'type'      => $type,
            'key'       => $key,
            'host'      => '' === $host ? 'an unknown source' : strtolower( $host ),
            'src'       => self::trim_src( (string) $src ),
            'post_id'   => (int) $post_id,
            'page_title' => (string) $title,
            'expires'   => $expires,
            'challenge' => self::approval_mac( $type, $key, $post_id, $stored, $expires ),
        );
    }

    /** A src no allow-list covers but nothing else is wrong with: https, a plain DNS host, no credentials, port 443, no traversal. */
    public static function foreign_ok( $src ) {
        $src = trim( (string) $src );
        if ( '' === $src || preg_match( '/[\x00-\x20\x7f\\\\]/', $src ) || 0 !== stripos( $src, 'https://' ) ) {
            return false;
        }
        $parts = wp_parse_url( $src );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) ) {
            return false;
        }
        if ( ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/i', $parts['host'] ) ) {
            return false;
        }
        $path = isset( $parts['path'] ) ? $parts['path'] : '';
        return false === strpos( $path, '..' ) && ! preg_match( '/%(?:2e|2f|5c|00)/i', $path );
    }

    private static function ask_text( array $asks ) {
        $parts = array();
        foreach ( $asks as $a ) {
            $where   = '' === $a['page_title'] ? 'this page' : '"' . $a['page_title'] . '"';
            $parts[] = 'removing' === $a['type']
                ? 'this change would remove an embed from ' . $a['host'] . ' on ' . $where . ', and WordPress is not keeping revisions for this post, so it cannot be restored'
                : 'it would embed content from ' . $a['host'] . ' (' . $a['src'] . ') on ' . $where;
        }
        return implode('; ', $parts);
    }

    /**
     * Everything the owner decides, and everything that is refused outright,
     * for one content string about to be written to a post.
     *
     * @param string $html    Incoming content.
     * @param string $stored  Content stored on the server for the target post.
     * @param int    $post_id Target post (0 for a creation).
     * @param string $title   Page title for the card.
     * @return string|null Message when it cannot be saved now (asks are in take_asks() when it needs the owner), else null.
     */
    public static function gate( $html, $stored, $post_id = 0, $title = '' ) {
        $html   = (string) $html;
        $stored = (string) $stored;
        $left   = self::stored_elements( $stored );
        $keep   = array();
        foreach ( self::spans( $html ) as $s ) {
            if ( ! empty( $left[ $s['raw'] ] ) ) {
                $left[ $s['raw'] ]--;
                $keep[ $s['offset'] ] = true;
            }
        }
        // Foreign well-formed iframes the owner may allow; spend any matching approval.
        foreach ( self::problems( $html, $keep ) as $p ) {
            if ( isset( $p['full'] ) && self::FOREIGN_REASON === $p['reason'] && ! empty( $p['placed'] ) && self::foreign_ok( $p['full'] ) && self::approved( 'foreign', $p['full'], $post_id, $stored ) ) {
                self::$ctx['granted'][ $p['full'] ] = true;
            }
        }
        $hard = array();
        $asks = array();
        foreach ( self::problems( $html, $keep ) as $p ) {
            if ( isset( $p['full'] ) && self::FOREIGN_REASON === $p['reason'] && ! empty( $p['placed'] ) && self::foreign_ok( $p['full'] ) ) {
                $asks[ 'f' . $p['full'] ] = self::make_ask( 'foreign', $p['full'], $p['full'], $post_id, $stored, $title );
            } else {
                if ( isset( $p['placed'] ) && ! $p['placed'] ) {
                    $p['reason'] = 'it is not inside its own Custom HTML block (<!-- wp:html --> ... <!-- /wp:html -->); in a paragraph or any other block the save leaves an empty block';
                }
                $hard[] = $p;
            }
        }
        if ( ! empty( $hard ) ) {
            return 'Refused, nothing was saved: this content holds ' . self::describe( $hard ) . '. ' . self::ALLOWED_TEXT . ' Embeds go in their own Custom HTML block (wp:html).';
        }
        // Stored elements this content no longer carries byte for byte.
        // An embed the owner already had is theirs to lose, but losing it is reversible while
        // the replaced text is kept as a revision: that goes straight in and the result says so.
        // Only when no revision can be kept (irreversible) does it ask.
        foreach ( $left as $raw => $n ) {
            if ( $n <= 0 || self::approved( 'removing', sha1( $raw ), $post_id, $stored ) ) {
                continue;
            }
            if ( self::removal_kept( $post_id ) ) {
                $host = (string) wp_parse_url( (string) self::loose_src( $raw, 0 ), PHP_URL_HOST );
                self::$notes[ 'r' . sha1( $raw ) ] = 'An embed you had added' . ( '' === $host ? '' : ' (from ' . strtolower( $host ) . ')' ) . ' was removed; the previous version is in the post\'s revisions.';
                continue;
            }
            $asks[ 'r' . $raw ] = self::make_ask( 'removing', sha1( $raw ), self::loose_src( $raw, 0 ), $post_id, $stored, $title );
        }
        if ( empty( $asks ) ) {
            return null;
        }
        self::$asks = array_merge( self::$asks, array_values( $asks ) );
        return 'Not saved yet: this needs the site owner\'s approval (' . self::ask_text( array_values( $asks ) ) . '). The owner is being asked with an Allow / Deny card; do not retry or work around it.';
    }

    /** Violations recorded since the outermost scope opened; clears them. @return string[] */
    public static function take_violations() {
        $v                = self::$violations;
        self::$violations = array();
        return $v;
    }

    private static function agent_is_current() {
        return ! empty( self::$scopes ) && (int) get_current_user_id() === (int) end( self::$scopes )['uid'];
    }

    /**
     * content_save_pre, priority 1 (before core KSES): swap protected iframe
     * elements for tokens, in a pass of its own. Content arrives slashed.
     */
    public static function protect( $content ) {
        if ( ! self::agent_is_current() ) {
            return $content;
        }
        $scope = end( self::$scopes );
        $raw   = wp_unslash( (string) $content );
        $left  = $scope['stored']; // copy: every save pass may keep the stored elements again
        $nonce = bin2hex( random_bytes( 12 ) );
        $pass  = array( 'tokens' => array() );
        $out   = '';
        $pos   = 0;
        foreach ( self::spans( $raw ) as $s ) {
            if ( ! empty( $left[ $s['raw'] ] ) ) {
                $left[ $s['raw'] ]--;
                $markup = $s['raw'];
            } else {
                $attrs = self::valid_new( $s['raw'] );
                if ( null === $attrs ) {
                    continue;
                }
                $markup = self::canonical( $attrs );
            }
            $token                  = 'bitbotembed' . $nonce . 'n' . count( $pass['tokens'] ) . 'z';
            $pass['tokens'][ $token ] = $markup;
            $out                   .= substr( $raw, $pos, $s['offset'] - $pos ) . $token;
            $pos                    = $s['offset'] + strlen( $s['raw'] );
        }
        self::$passes[] = $pass;
        if ( 0 === $pos ) {
            return $content;
        }
        return wp_slash( $out . substr( $raw, $pos ) );
    }

    /** Is the byte at $pos inside an HTML tag (a "<" with no ">" after it)? */
    private static function in_tag( $content, $pos ) {
        $before = substr( $content, 0, $pos );
        $lt     = strrpos( $before, '<' );
        $gt     = strrpos( $before, '>' );
        return false !== $lt && ( false === $gt || $lt > $gt );
    }

    /**
     * content_save_pre, priority 99: consume the pass protect() opened and put
     * the markup back. A token must be present exactly once, in text; anything
     * else (and any foreign token) is removed and recorded as a violation.
     * This is the last step the plugin takes, NOT a claim about what runs
     * after it: the caller audits the saved content.
     */
    public static function restore( $content ) {
        if ( ! self::agent_is_current() || empty( self::$passes ) ) {
            return $content;
        }
        $pass    = array_pop( self::$passes );
        $content = (string) $content;
        foreach ( $pass['tokens'] as $token => $markup ) {
            $n = substr_count( $content, $token );
            if ( 1 !== $n ) {
                self::$violations[] = 0 === $n ? 'a protected embed was removed by another filter during the save' : 'a protected embed token was duplicated during the save';
                $content            = str_replace( $token, '', $content );
                continue;
            }
            if ( self::in_tag( $content, strpos( $content, $token ) ) ) {
                self::$violations[] = 'a protected embed token was moved into a tag during the save';
                $content            = str_replace( $token, '', $content );
                continue;
            }
            $content = str_replace( $token, wp_slash( $markup ), $content );
        }
        if ( preg_match( self::TOKEN_RE, $content ) ) {
            self::$violations[] = 'a foreign embed token appeared in the content during the save';
            $content            = preg_replace( self::TOKEN_RE, '', $content );
        }
        return $content;
    }

    /**
     * Run $fn with the embed hooks on, only when the current user is the
     * agent user $uid. $stored is the markup stored on the server for the post
     * being saved ('' for a creation): its iframe elements may stay as they
     * are. Scopes nest, each with its own stored set and its own passes;
     * everything is removed in finally, even if $fn throws.
     *
     * @param int      $uid    Agent user id.
     * @param callable $fn
     * @param string   $stored Stored post_content of the target post, read by the caller.
     * @return mixed
     */
    public static function scope( $uid, $fn, $stored = '' ) {
        if ( (int) $uid <= 0 || (int) get_current_user_id() !== (int) $uid ) {
            return $fn();
        }
        if ( empty( self::$scopes ) ) {
            self::$violations = array();
            add_filter( 'content_save_pre', array( __CLASS__, 'protect' ), 1 );
            add_filter( 'content_save_pre', array( __CLASS__, 'restore' ), 99 );
        }
        self::$scopes[] = array( 'uid' => (int) $uid, 'stored' => self::stored_elements( $stored ), 'depth' => count( self::$passes ) );
        try {
            return $fn();
        } finally {
            $scope = array_pop( self::$scopes );
            // Passes this scope left open (an exception between protect and restore) die with it.
            self::$passes = array_slice( self::$passes, 0, $scope['depth'] );
            if ( empty( self::$scopes ) ) {
                self::$passes = array();
                remove_filter( 'content_save_pre', array( __CLASS__, 'protect' ), 1 );
                remove_filter( 'content_save_pre', array( __CLASS__, 'restore' ), 99 );
            }
        }
    }
}
