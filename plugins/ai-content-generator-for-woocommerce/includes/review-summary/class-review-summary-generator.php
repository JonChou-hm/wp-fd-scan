<?php
/**
 * Review Summary Generator
 *
 * Core logic for the AI Review Summary module:
 *   - Fetches and filters product reviews.
 *   - Builds the AI prompt (optionally reusing a prior summary).
 *   - Calls the shared Helper API and parses the structured JSON response.
 *   - Persists results as product meta.
 *   - Schedules background generation via WP-Cron after new reviews are posted.
 *
 * This class is intentionally self-contained. It calls only:
 *   AI_Content_Generator_For_WooCommerce_Helper  (shared API + logging)
 *   Standard WordPress/WooCommerce functions
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Includes/ReviewSummary
 * @since 1.1.1
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WTOFE_Review_Summary_Generator {

    // -------------------------------------------------------------------------
    // Constants
    // -------------------------------------------------------------------------

    /** Product meta key – stores the JSON-encoded summary payload. */
    const META_SUMMARY      = '_wtofe_rs_summary';

    /** Product meta key – stores the MySQL datetime of the last generation. */
    const META_GENERATED_AT = '_wtofe_rs_generated_at';

    /** Product meta key – stores the approved review count at last generation. */
    const META_REVIEW_COUNT = '_wtofe_rs_review_count';

    /** Product meta key – stores the AI model identifier used for generation. */
    const META_MODEL        = '_wtofe_rs_model';

    /** Product meta key – stores the module version used for generation. */
    const META_VERSION      = '_wtofe_rs_version';

    /** WP-Cron action hook for background generation. */
    const CRON_HOOK = 'wtofe_review_summary_generate';

    /** Module version – stored with each generated summary. */
    const VERSION = '1.0';

    // -------------------------------------------------------------------------
    // Bootstrap
    // -------------------------------------------------------------------------

    /**
     * Registers all WordPress hooks needed by this class.
     * Called once during plugin boot.
     */
    public static function register_hooks() {
        // Trigger check when a new review is posted (immediately approved).
        add_action( 'comment_post', array( __CLASS__, 'on_comment_posted' ), 10, 2 );

        // Trigger check when a comment transitions to approved (manual moderation).
        add_action( 'wp_set_comment_status', array( __CLASS__, 'on_comment_status_change' ), 10, 2 );

        // Background generation callback.
        add_action( self::CRON_HOOK, array( __CLASS__, 'run_generation' ) );
    }

    // -------------------------------------------------------------------------
    // WP-Cron callbacks
    // -------------------------------------------------------------------------

    /**
     * Fires when a new comment is posted.
     * Schedules background generation if the comment is a product review.
     *
     * @param int        $comment_id       ID of the newly created comment.
     * @param int|string $comment_approved 1, 0, or 'spam'.
     */
    public static function on_comment_posted( $comment_id, $comment_approved ) {
        if ( '1' !== (string) $comment_approved ) {
            return; // Will be handled by on_comment_status_change when approved.
        }

        $comment = get_comment( $comment_id );
        if ( ! $comment ) {
            return;
        }

        if ( 'product' !== get_post_type( (int) $comment->comment_post_ID ) ) {
            return;
        }

        self::maybe_schedule( (int) $comment->comment_post_ID );
    }

    /**
     * Fires when a comment's approval status changes.
     *
     * @param int    $comment_id
     * @param string $new_status 'approve', 'hold', 'spam', 'trash', 'delete'.
     */
    public static function on_comment_status_change( $comment_id, $new_status ) {
        if ( 'approve' !== $new_status ) {
            return;
        }

        $comment = get_comment( $comment_id );
        if ( ! $comment ) {
            return;
        }

        if ( 'product' !== get_post_type( (int) $comment->comment_post_ID ) ) {
            return;
        }

        self::maybe_schedule( (int) $comment->comment_post_ID );
    }

    /**
     * Schedules a single background generation event when regeneration is needed.
     * Avoids duplicate events.
     *
     * The event is scheduled for "now" (no artificial delay) so the summary
     * regenerates as soon as a review crosses the configured threshold.
     * spawn_cron() is also called to nudge WP-Cron into running immediately
     * rather than waiting for the next incoming page request.
     *
     * @param int $product_id
     */
    public static function maybe_schedule( $product_id ) {
        if ( ! self::is_enabled() ) {
            return;
        }

        if ( ! self::needs_regeneration( $product_id ) ) {
            return;
        }

        // Prevent duplicate events for the same product.
        if ( wp_next_scheduled( self::CRON_HOOK, array( $product_id ) ) ) {
            return;
        }

        wp_schedule_single_event( time(), self::CRON_HOOK, array( $product_id ) );

        // Nudge WP-Cron to process the queue now instead of waiting for the
        // next site visit, so generation effectively starts immediately.
        if ( function_exists( 'spawn_cron' ) ) {
            spawn_cron();
        }
    }

    /**
     * Background cron callback – runs generation for a single product.
     *
     * @param int $product_id
     */
    public static function run_generation( $product_id ) {
        $product_id = absint( $product_id );
        if ( ! $product_id ) {
            return;
        }
        self::generate( $product_id );
    }

    // -------------------------------------------------------------------------
    // Generation
    // -------------------------------------------------------------------------

    /**
     * Generates (or regenerates) the AI review summary for a product and saves it.
     *
     * This method is the single public entry point for generation – used by
     * background cron AND by the admin manual-regenerate AJAX handler.
     *
     * @param int $product_id
     * @return array|WP_Error  Normalised summary array on success, WP_Error on failure.
     */
    public static function generate( $product_id ) {
        $product_id = absint( $product_id );

        if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
            return new WP_Error( 'invalid_product', __( 'Invalid product ID.', 'ai-content-generator-for-woocommerce' ) );
        }

        $min_reviews = self::get_min_reviews();
        $max_reviews = self::get_max_reviews();
        $max_words   = self::get_max_words();

        // Fetch and filter quality reviews.
        $reviews = self::get_filtered_reviews( $product_id, $max_reviews );

        if ( count( $reviews ) < $min_reviews ) {
            return new WP_Error(
                'not_enough_reviews',
                sprintf(
                    /* translators: 1: current approved review count, 2: required minimum. */
                    __( 'Not enough reviews to generate a summary (%1$d of %2$d required).', 'ai-content-generator-for-woocommerce' ),
                    count( $reviews ),
                    $min_reviews
                )
            );
        }

        // Load existing summary (if any) to include as context in the prompt.
        $existing_summary = self::get_summary_data( $product_id );

        // Build AI messages.
        $messages = array(
            array(
                'role'    => 'system',
                'content' => self::get_system_prompt( $max_words ),
            ),
            array(
                'role'    => 'user',
                'content' => self::build_user_message( $reviews, $existing_summary ),
            ),
        );

        // Call the shared API helper (respects connector / custom-key settings).
        $response = AI_Content_Generator_For_WooCommerce_Helper::call_chat_api(
            $messages,
            600,   // max_tokens
            0.5,   // temperature – low for factual, consistent output
            ''
        );

        if ( is_wp_error( $response ) ) {
            AI_Content_Generator_For_WooCommerce_Helper::log_debug(
                'Review summary generation failed',
                array( 'product_id' => $product_id, 'error' => $response->get_error_message() )
            );
            return $response;
        }

        $raw_text = isset( $response['choices'][0]['message']['content'] )
            ? (string) $response['choices'][0]['message']['content']
            : '';

        $parsed = self::parse_json_response( $raw_text );
        if ( is_wp_error( $parsed ) ) {
            AI_Content_Generator_For_WooCommerce_Helper::log_debug(
                'Review summary JSON parse failed',
                array( 'product_id' => $product_id, 'raw' => $raw_text )
            );
            return $parsed;
        }

        // Detect the model that was used, if the response includes it.
        $model = isset( $response['model'] ) ? (string) $response['model'] : '';

        // Count total approved reviews (not just the filtered subset).
        $total_approved = self::get_approved_review_count( $product_id );

        // Persist all meta.
        update_post_meta( $product_id, self::META_SUMMARY,      wp_json_encode( $parsed ) );
        update_post_meta( $product_id, self::META_GENERATED_AT, current_time( 'mysql' ) );
        update_post_meta( $product_id, self::META_REVIEW_COUNT, $total_approved );
        update_post_meta( $product_id, self::META_MODEL,        sanitize_text_field( $model ) );
        update_post_meta( $product_id, self::META_VERSION,      self::VERSION );

        AI_Content_Generator_For_WooCommerce_Helper::log_debug(
            'Review summary generated successfully',
            array( 'product_id' => $product_id, 'total_reviews' => $total_approved )
        );

        return $parsed;
    }

    // -------------------------------------------------------------------------
    // Regeneration logic
    // -------------------------------------------------------------------------

    /**
     * Checks whether a product's summary needs to be generated or regenerated.
     *
     * Logic:
     *   - Must have at least min_reviews approved reviews.
     *   - On first generation (no stored count): generate immediately.
     *   - On subsequent generations: only when (current_total - last_count) >= interval.
     *
     * @param int $product_id
     * @return bool
     */
    public static function needs_regeneration( $product_id ) {
        $min_reviews   = self::get_min_reviews();
        $regen_every   = self::get_regen_interval();
        $total_reviews = self::get_approved_review_count( $product_id );

        if ( $total_reviews < $min_reviews ) {
            return false;
        }

        $last_count = (int) get_post_meta( $product_id, self::META_REVIEW_COUNT, true );

        // No summary yet — generate for the first time.
        if ( 0 === $last_count ) {
            return true;
        }

        // Subsequent regeneration — only when the interval has been reached.
        return ( $total_reviews - $last_count ) >= $regen_every;
    }

    // -------------------------------------------------------------------------
    // Review fetching & filtering
    // -------------------------------------------------------------------------

    /**
     * Returns a quality-filtered list of the most recent approved reviews.
     *
     * Filters out:
     *   - Reviews shorter than 20 characters.
     *   - Reviews with fewer than 5 words.
     *   - Exact-duplicate reviews (MD5 of lowercase content).
     *
     * @param int $product_id
     * @param int $max  Maximum number of reviews to return.
     * @return WP_Comment[]
     */
    private static function get_filtered_reviews( $product_id, $max ) {
        // Overfetch so filtering doesn't drop us below $max.
        $comments = get_comments( array(
            'post_id' => $product_id,
            'status'  => 'approve',
            'type'    => 'review',
            'number'  => $max * 4,
            'orderby' => 'comment_date',
            'order'   => 'DESC',
        ) );

        $seen    = array();
        $results = array();

        foreach ( $comments as $comment ) {
            $content = trim( (string) $comment->comment_content );

            // Minimum character length.
            if ( mb_strlen( $content ) < 20 ) {
                continue;
            }

            // Minimum word count.
            if ( str_word_count( $content ) < 5 ) {
                continue;
            }

            // Deduplicate by normalised content hash.
            $hash = md5( mb_strtolower( $content ) );
            if ( isset( $seen[ $hash ] ) ) {
                continue;
            }

            $seen[ $hash ] = true;
            $results[]     = $comment;

            if ( count( $results ) >= $max ) {
                break;
            }
        }

        return $results;
    }

    /**
     * Returns the number of approved product reviews for a given product.
     *
     * @param int $product_id
     * @return int
     */
    public static function get_approved_review_count( $product_id ) {
        return (int) get_comments( array(
            'post_id' => $product_id,
            'status'  => 'approve',
            'type'    => 'review',
            'count'   => true,
        ) );
    }

    // -------------------------------------------------------------------------
    // Prompt building
    // -------------------------------------------------------------------------

    /**
     * Returns the static system prompt sent to the AI.
     *
     * @param int $max_words  Maximum word count for the summary.
     * @return string
     */
    private static function get_system_prompt( $max_words ) {
        /* translators: %d is the maximum word count for the summary. */
        return sprintf(
            'You are summarizing WooCommerce customer reviews.' . "\n" .
            'Generate a concise review summary based primarily on the customer reviews provided below.' . "\n\n" .
            'Requirements:' . "\n" .
            '- Mention commonly repeated strengths.' . "\n" .
            '- Mention commonly repeated weaknesses.' . "\n" .
            '- Ignore spam, duplicate, or extremely short reviews.' . "\n" .
            '- Do not invent information not found in the reviews.' . "\n" .
            '- Only include points supported by multiple reviews.' . "\n" .
            '- Maintain a neutral, factual tone.' . "\n" .
            '- Keep the summary under %d words.' . "\n\n" .
            'If a previous summary is supplied, treat it only as light background context for continuity ' .
            '— do not let it anchor or dominate the new summary. Base your conclusions mainly on the reviews ' .
            'listed below. If a point from the previous summary is no longer supported by the current set of ' .
            'reviews, drop it rather than carrying it forward.' . "\n\n" .
            'Return ONLY a valid JSON object — no markdown, no code fences, no preamble — ' .
            'containing exactly these four keys:' . "\n" .
            '  "summary"           (string)' . "\n" .
            '  "pros"              (array of short strings, 3–5 items)' . "\n" .
            '  "cons"              (array of short strings, 1–3 items, empty array if none)' . "\n" .
            '  "overall_sentiment" (one of: "Positive", "Negative", "Mixed", "Neutral")',
            absint( $max_words )
        );
    }

    /**
     * Builds the user message containing the reviews (primary input) and, if
     * available, the previous summary as secondary background context only.
     *
     * The previous summary is intentionally placed AFTER the reviews and
     * clearly labeled as low-priority context, so the model weights the
     * current review set rather than anchoring on earlier conclusions.
     *
     * @param WP_Comment[] $reviews
     * @param array|null   $existing_summary  Previously stored summary data.
     * @return string
     */
    private static function build_user_message( array $reviews, $existing_summary ) {
        $parts   = array();
        $parts[] = 'CUSTOMER REVIEWS (primary source — base the summary mainly on these):';

        foreach ( $reviews as $index => $review ) {
            $rating       = (int) get_comment_meta( $review->comment_ID, 'rating', true );
            $rating_label = $rating ? ' [Rating: ' . $rating . '/5]' : '';
            $parts[]      = ( $index + 1 ) . '.' . $rating_label . ' ' . wp_strip_all_tags( $review->comment_content );
        }

        if ( ! empty( $existing_summary['summary'] ) ) {
            $parts[] = 'PREVIOUS SUMMARY (background only, for continuity — do not let this bias or override ' .
                'what the reviews above actually say; drop any point no longer supported):' . "\n"
                . wp_strip_all_tags( $existing_summary['summary'] );
        }

        return implode( "\n\n", $parts );
    }

    // -------------------------------------------------------------------------
    // Response parsing
    // -------------------------------------------------------------------------

    /**
     * Parses and sanitises the AI JSON response.
     *
     * Handles:
     *   - JSON wrapped in markdown code fences.
     *   - Missing or extra keys.
     *
     * @param string $raw_text
     * @return array|WP_Error  Normalised summary array or WP_Error on parse failure.
     */
    private static function parse_json_response( $raw_text ) {
        // Strip markdown code fences (```json ... ``` or ``` ... ```).
        $clean = preg_replace( '/^```(?:json)?\s*/i', '', trim( $raw_text ) );
        $clean = preg_replace( '/\s*```\s*$/i', '', $clean );
        $clean = trim( $clean );

        $data = json_decode( $clean, true );

        if ( ! is_array( $data ) ) {
            return new WP_Error(
                'json_parse_error',
                __( 'The AI returned an unexpected response format. Please try again.', 'ai-content-generator-for-woocommerce' )
            );
        }

        $allowed_sentiments = array( 'Positive', 'Negative', 'Mixed', 'Neutral' );
        $sentiment          = sanitize_text_field( (string) ( $data['overall_sentiment'] ?? 'Neutral' ) );

        if ( ! in_array( $sentiment, $allowed_sentiments, true ) ) {
            $sentiment = 'Neutral';
        }

        return array(
            'summary'           => sanitize_textarea_field( (string) ( $data['summary'] ?? '' ) ),
            'pros'              => array_filter( array_map( 'sanitize_text_field', (array) ( $data['pros'] ?? array() ) ) ),
            'cons'              => array_filter( array_map( 'sanitize_text_field', (array) ( $data['cons'] ?? array() ) ) ),
            'overall_sentiment' => $sentiment,
        );
    }

    // -------------------------------------------------------------------------
    // Public data accessors
    // -------------------------------------------------------------------------

    /**
     * Returns the decoded summary array for a product, or null if none exists.
     *
     * @param int $product_id
     * @return array|null
     */
    public static function get_summary_data( $product_id ) {
        $raw = get_post_meta( absint( $product_id ), self::META_SUMMARY, true );
        if ( ! $raw ) {
            return null;
        }
        $data = json_decode( $raw, true );
        return is_array( $data ) ? $data : null;
    }

    /**
     * Returns all stored review-summary meta for the admin meta box.
     *
     * @param int $product_id
     * @return array{
     *     summary: array|null,
     *     generated_at: string,
     *     review_count: string,
     *     model: string
     * }
     */
    public static function get_all_meta( $product_id ) {
        $product_id = absint( $product_id );
        return array(
            'summary'      => self::get_summary_data( $product_id ),
            'generated_at' => (string) get_post_meta( $product_id, self::META_GENERATED_AT, true ),
            'review_count' => (string) get_post_meta( $product_id, self::META_REVIEW_COUNT, true ),
            'model'        => (string) get_post_meta( $product_id, self::META_MODEL, true ),
        );
    }

    // -------------------------------------------------------------------------
    // Settings helpers
    // -------------------------------------------------------------------------

    /** @return bool */
    public static function is_enabled() {
        return (bool) get_option( 'wtofe_review_summary_enabled', true );
    }

    /** @return int Minimum number of approved reviews before a summary is generated. */
    public static function get_min_reviews() {
        return max( 1, (int) get_option( 'wtofe_review_summary_min_reviews', 10 ) );
    }

    /** @return int Number of new reviews required to trigger regeneration. */
    public static function get_regen_interval() {
        return max( 1, (int) get_option( 'wtofe_review_summary_regen_interval', 5 ) );
    }

    /** @return int Maximum number of recent reviews sent to the AI. */
    public static function get_max_reviews() {
        return max( 5, (int) get_option( 'wtofe_review_summary_max_reviews', 30 ) );
    }

    /** @return int Maximum word count for the generated summary. */
    public static function get_max_words() {
        return max( 50, (int) get_option( 'wtofe_review_summary_max_words', 120 ) );
    }
}
