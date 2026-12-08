<?php
/**
 * OAIB_Generator — Lite single-pass article generator.
 *
 * The free version differs from Pro: NO multi-pass writing, NO humanizer, NO
 * Wave 1–7 humanization layers, NO TOC, NO FAQ, NO internal linking, NO
 * multi-image support, NO writing-style profiles, NO Yoast/RankMath injection.
 * Just a single chat completion → optional one-image generation → wp_insert_post.
 *
 * @package MrNiche_Autoblogger_AI
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class OAIB_Generator {

    // ── Generate a single article inline (no queue in Lite) ────────────────────
    // Returns ['success' => bool, 'message' => string, 'post_id' => int|null].
    public static function generate_single( $title, $cat_id, $brief = '', $publish_mode = 'draft' ) {
        $title = trim( wp_strip_all_tags( $title ) );
        if ( ! $title ) {
            return [ 'success' => false, 'message' => 'Title is empty.', 'post_id' => null ];
        }

        if ( self::post_exists( $title ) ) {
            return [ 'success' => false, 'message' => 'A post with this title already exists.', 'post_id' => null ];
        }

        $dupe = self::near_duplicate_of( self::title_tokens( $title ), self::existing_topic_corpus() );
        if ( $dupe !== null ) {
            return [ 'success' => false, 'message' => 'Skipped — very similar to your existing post "' . $dupe . '". (Filter oaib_near_duplicate_threshold adjusts sensitivity.)', 'post_id' => null ];
        }

        $template = (string) get_option( 'oaib_openai_article_generation_prompt', '' );
        $prompt   = str_replace( '[TITLE]', $title, $template );
        if ( $brief ) {
            $prompt .= "\n\n--- ADDITIONAL CONTEXT ---\n" . $brief;
        }

        $content = OAIB_API::chat( $prompt );
        if ( ! $content ) {
            return [ 'success' => false, 'message' => 'AI generation failed. Check your OpenAI API key and the plugin Logs.', 'post_id' => null ];
        }

        $content = self::strip_code_fences( $content );
        $content = self::normalize_exotic_punctuation( $content );
        $content = self::clean_orphan_close_tags( $content );
        $content = wp_kses_post( $content );

        // Optional single image (Lite supports OpenAI gpt-image only; the
        // 'dalle' option value is kept for DB/back-compat). Defaults to none.
        $image_url = '';
        if ( get_option( 'oaib_image_generation_api', 'none' ) === 'dalle' ) {
            $image_url = OAIB_Images::generate_dalle_for_title( $title );
        }

        $post_data = [
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => $publish_mode === 'publish' ? 'publish' : 'draft',
            'post_author'  => (int) get_option( 'oaib_openai_selected_author', 1 ),
            'post_category' => $cat_id ? [ (int) $cat_id ] : [],
        ];

        $post_id = wp_insert_post( $post_data, true );
        if ( is_wp_error( $post_id ) || ! $post_id ) {
            $err = is_wp_error( $post_id ) ? $post_id->get_error_message() : 'unknown';
            OAIB_Logger::error( 'wp_insert_post failed: ' . $err );
            return [ 'success' => false, 'message' => 'Could not save the post: ' . $err, 'post_id' => null ];
        }

        // Provenance tags
        update_post_meta( $post_id, '_oaib_generated', '1' );
        update_post_meta( $post_id, '_oaib_version',   OAIB_VERSION );
        update_post_meta( $post_id, '_oaib_lite',      '1' );

        // Featured image
        if ( $image_url ) {
            $local = OAIB_Images::set_featured_from_url( $image_url, $post_id );
            if ( $local ) {
                update_post_meta( $post_id, '_oaib_featured_image', $local );
            }
        }

        // Basic Article schema
        $schema = OAIB_SEO::build_article_schema( $post_id );
        if ( $schema ) {
            update_post_meta( $post_id, '_oaib_schemas', [ $schema ] );
        }

        OAIB_Logger::info( 'Lite article generated: "' . $title . '" (post #' . $post_id . ')' );

        return [
            'success' => true,
            'message' => 'Article generated successfully.',
            'post_id' => $post_id,
        ];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public static function post_exists( $title ) {
        $existing = get_posts( [
            'post_type'      => 'post',
            'post_status'    => [ 'publish', 'draft', 'future', 'pending' ],
            'title'          => $title, // exact-title match, WP 6.0+
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ] );
        return ! empty( $existing );
    }

    // Remove leading/trailing markdown code fences ("```html", "```") that some
    // models still emit despite the prompt asking for clean HTML.
    public static function strip_code_fences( $text ) {
        $text = preg_replace( '/^\s*```(?:html|markdown)?\s*\n/i', '', $text );
        $text = preg_replace( '/\n```\s*$/', '', $text );
        return trim( $text );
    }

    // ── Normalize exotic Unicode punctuation (ported from Pro v6.4.1) ────────
    // Models occasionally drift into Unicode punctuation homoglyphs — ARABIC
    // COMMA (،), FULLWIDTH COMMA (，), IDEOGRAPHIC FULL STOP (。)... A
    // replacement happens ONLY when the character touches Latin/ASCII-
    // alphanumeric text (nearest non-space neighbour on either side), so
    // articles a user prompts into Japanese/Chinese/Arabic keep their native
    // punctuation untouched.
    public static function normalize_exotic_punctuation( $content ) {
        if ( ! is_string( $content ) || $content === '' ) return $content;

        $map = [
            "\u{060C}" => ',', // ARABIC COMMA
            "\u{061B}" => ';', // ARABIC SEMICOLON
            "\u{061F}" => '?', // ARABIC QUESTION MARK
            "\u{06D4}" => '.', // ARABIC FULL STOP
            "\u{0964}" => '.', // DEVANAGARI DANDA
            "\u{0965}" => '.', // DEVANAGARI DOUBLE DANDA
            "\u{0589}" => '.', // ARMENIAN FULL STOP
            "\u{037E}" => ';', // GREEK QUESTION MARK (semicolon homoglyph)
            "\u{3001}" => ',', // IDEOGRAPHIC COMMA
            "\u{3002}" => '.', // IDEOGRAPHIC FULL STOP
            "\u{FF01}" => '!', // FULLWIDTH EXCLAMATION MARK
            "\u{FF0C}" => ',', // FULLWIDTH COMMA
            "\u{FF0E}" => '.', // FULLWIDTH FULL STOP
            "\u{FF1A}" => ':', // FULLWIDTH COLON
            "\u{FF1B}" => ';', // FULLWIDTH SEMICOLON
            "\u{FF1F}" => '?', // FULLWIDTH QUESTION MARK
            "\u{FF61}" => '.', // HALFWIDTH IDEOGRAPHIC FULL STOP
            "\u{FF64}" => ',', // HALFWIDTH IDEOGRAPHIC COMMA
            "\u{FE50}" => ',', // SMALL COMMA
            "\u{FE52}" => '.', // SMALL FULL STOP
            "\u{FE54}" => ';', // SMALL SEMICOLON
            "\u{FE55}" => ':', // SMALL COLON
            "\u{FE56}" => '?', // SMALL QUESTION MARK
            "\u{FE57}" => '!', // SMALL EXCLAMATION MARK
            "\u{3000}" => ' ', // IDEOGRAPHIC SPACE
        ];

        $class = '[' . implode( '', array_keys( $map ) ) . ']';
        $orig  = $content;

        return preg_replace_callback(
            '/' . $class . '/u',
            function ( $m ) use ( $orig, $map ) {
                $char   = $m[0][0];
                $offset = $m[0][1];

                // Nearest non-space byte before and after, from the ORIGINAL
                // string (offsets are stable there regardless of replacements).
                $before = rtrim( substr( $orig, max( 0, $offset - 2 ), min( 2, $offset ) ) );
                $b      = $before === '' ? '' : substr( $before, -1 );
                $after  = ltrim( substr( $orig, $offset + strlen( $char ), 2 ) );
                $a      = $after === '' ? '' : $after[0];

                $b_latin = $b !== '' && preg_match( '/[A-Za-z0-9]/', $b );
                $a_latin = $a !== '' && preg_match( '/[A-Za-z0-9]/', $a );

                if ( ! $b_latin && ! $a_latin ) {
                    return $char; // native-script context — legitimate punctuation
                }

                $ascii = $map[ $char ];
                // Fullwidth glyphs carry visual spacing ASCII lacks — restore
                // the space when a word character follows immediately
                // ("family，you" → "family, you").
                $next_raw = substr( $orig, $offset + strlen( $char ), 1 );
                if ( $ascii !== ' ' && $next_raw !== '' && preg_match( '/[A-Za-z0-9]/', $next_raw ) ) {
                    return $ascii . ' ';
                }
                return $ascii;
            },
            $content,
            -1,
            $count,
            PREG_OFFSET_CAPTURE
        );
    }

    // ── Clean orphan close tags + balance paragraphs (ported from Pro) ───────
    // Models occasionally emit `</p></p>` (double-close) and leave paragraphs
    // OPEN before a block-level tag (`<p>text <h2>` with no `</p>`). Browsers
    // auto-recover but stored HTML should balance. Also removes empty
    // paragraphs — never legitimate, so unconditionally safe.
    // Public for the build-time test harness.
    public static function clean_orphan_close_tags( $content ) {
        $content = preg_replace( '/<\/p>\s*<\/p>/i', '</p>', $content );
        $content = self::close_unclosed_paragraphs( $content );
        return preg_replace( '/<p(?:\s[^>]*)?>\s*<\/p>/i', '', $content );
    }

    // Within each `</p>`-delimited chunk, only the LAST `<p` is legitimately
    // closed by the chunk's trailing `</p>`; any earlier `<p` is unclosed, and
    // in the final chunk every `<p` is unclosed. A `</p>` is inserted before
    // the next block-level opener (or appended at end-of-article). Inline
    // tags (<a>, <strong>, <em>...) are deliberately not in the opener list.
    private static function close_unclosed_paragraphs( $content ) {
        if ( ! is_string( $content ) || strpos( $content, '<p' ) === false ) return $content;

        $parts = explode( '</p>', $content );
        $last  = count( $parts ) - 1;

        foreach ( $parts as $i => $part ) {
            $search = 0;
            while ( ( $p_pos = strpos( $part, '<p', $search ) ) !== false ) {
                if ( preg_match( '/<(?:p|h[1-6]|ul|ol|blockquote|table)\b[^>]*>/i', $part, $m, PREG_OFFSET_CAPTURE, $p_pos + 2 ) ) {
                    // Another block opened while this <p> was still open —
                    // close it right before the new block starts.
                    $pos    = $m[0][1];
                    $part   = substr( $part, 0, $pos ) . "</p>\n" . substr( $part, $pos );
                    $search = $pos + 5;
                } else {
                    // No later block opener: for chunks before the last the
                    // trailing </p> closes this <p> (correct as-is); in the
                    // final chunk the paragraph runs off the end of the
                    // article — cap it (only when it has visible content).
                    if ( $i === $last && trim( wp_strip_all_tags( substr( $part, $p_pos ) ) ) !== '' ) {
                        $part = rtrim( $part ) . '</p>';
                    }
                    break;
                }
            }
            $parts[ $i ] = $part;
        }

        return implode( '</p>', $parts );
    }

    // ── Near-duplicate topic detection (ported from Pro v6.2.0) ──────────────
    // Exact-title matching misses "10 Best X" vs "The 10 Best X" — the user
    // pays OpenAI twice for the same article and the two posts cannibalize
    // each other in search. Pure PHP by design: deterministic, free, zero
    // API failure modes. False positives are worse than false negatives (a
    // wrong skip silently drops content the user asked for), so the bar is
    // deliberately high: Jaccard ≥ 0.7 AND ≥ 2 shared tokens. Filterable
    // via 'oaib_near_duplicate_threshold' for support cases.

    // Words that carry no topical meaning in a blog title: grammatical
    // stopwords + the interchangeable listicle qualifiers / shape words
    // titles swap freely while covering the same topic. Audience/level
    // words (beginner, advanced) are deliberately KEPT — "X for Beginners"
    // and "Advanced X" are genuinely different articles.
    const TITLE_STOPWORDS = [
        // grammatical
        'a','an','the','and','or','but','for','of','to','in','on','at','by',
        'from','with','without','your','you','yours','is','are','was','were',
        'be','being','been','it','its','this','that','these','those','as',
        'do','does','did','can','could','will','would','should','we','our',
        'my','me','i','not','no','vs','versus','about','into','than','more',
        'most','how','what','why','when','where','which','who',
        // interchangeable qualifiers & shape words
        'best','top','ultimate','complete','comprehensive','essential',
        'definitive','great','good','easy','simple','quick','proven',
        'actionable','effective','guide','guides','tips','tricks','ways',
        'ideas','things','steps','strategies','methods','hacks','secrets',
        'rules','list','every','all','really','actually','truly','need',
        'know','get','make','edition',
    ];

    // Normalize a title to unique content tokens. Pure numbers under 4
    // digits are dropped (listicle counts: "10 Ways…"); 4-digit numbers are
    // kept (years are topical: a 2025 and a 2026 roundup are different
    // articles).
    public static function title_tokens( $title ) {
        $t = strtolower( function_exists( 'remove_accents' ) ? remove_accents( (string) $title ) : (string) $title );
        $t = preg_replace( '/[^a-z0-9\s]/', ' ', $t );
        $words  = preg_split( '/\s+/', trim( $t ), -1, PREG_SPLIT_NO_EMPTY );
        $tokens = [];
        foreach ( (array) $words as $w ) {
            if ( in_array( $w, self::TITLE_STOPWORDS, true ) ) continue;
            if ( ctype_digit( $w ) && strlen( $w ) < 4 ) continue;
            $tokens[ $w ] = true;
        }
        // strval cast: PHP silently converts numeric-string array keys
        // ('2026') to integers — without the cast, strict comparisons
        // against string tokens would miss year tokens.
        return array_map( 'strval', array_keys( $tokens ) );
    }

    // Find a near-duplicate in the corpus, or null. $corpus entries:
    // [ 'title' => string, 'tokens' => string[] ]. Titles reduced to fewer
    // than 2 content tokens are never flagged — too little signal.
    public static function near_duplicate_of( $tokens, $corpus ) {
        $tokens = array_values( (array) $tokens );
        if ( count( $tokens ) < 2 || empty( $corpus ) ) return null;

        $threshold = (float) apply_filters( 'oaib_near_duplicate_threshold', 0.7 );

        foreach ( $corpus as $entry ) {
            $other = isset( $entry['tokens'] ) ? (array) $entry['tokens'] : [];
            if ( count( $other ) < 2 ) continue;

            $shared = count( array_intersect( $tokens, $other ) );
            if ( $shared < 2 ) continue;

            $union   = count( array_unique( array_merge( $tokens, $other ) ) );
            $jaccard = $union > 0 ? $shared / $union : 0;
            if ( $jaccard >= $threshold ) {
                return isset( $entry['title'] ) ? (string) $entry['title'] : '';
            }
        }
        return null;
    }

    // Corpus of existing topics — the 200 most recent post titles. (Pro also
    // merges its queue table; Lite generates inline, and each inserted post
    // enters the DB immediately, so a batch self-checks call-by-call.)
    public static function existing_topic_corpus() {
        $posts = get_posts( [
            'post_type'      => 'post',
            'post_status'    => [ 'publish', 'draft', 'future', 'pending' ],
            'posts_per_page' => 200,
            'orderby'        => 'ID',
            'order'          => 'DESC',
            'no_found_rows'  => true,
        ] );

        $corpus = [];
        foreach ( $posts as $p ) {
            $t = (string) $p->post_title;
            if ( $t === '' ) continue;
            $tokens = self::title_tokens( $t );
            if ( count( $tokens ) < 2 ) continue;
            $corpus[] = [ 'title' => $t, 'tokens' => $tokens ];
        }
        return $corpus;
    }
}
