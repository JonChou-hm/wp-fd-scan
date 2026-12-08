<?php
/**
 * How a batch of pages is cut to fit one request.
 *
 * The backend's host refuses a request body over 4.5 MB before our code sees
 * it (HTTP 413, no log, no alert). A batch counted in pages can be any size:
 * 50 heavy pages were 3 refused requests and a site with no content (iqubx.com,
 * 2026-11-27). So a batch is cut by BYTES here, and a part that is refused
 * anyway is cut in half and sent again.
 *
 * Pure: no WordPress calls, so it runs under tests/test-batch-sizer.php.
 *
 * @package BitBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BitBot_Batch_Sizer {

    /** What one request may carry in pages. Well under the host's 4.5 MB: the rest of the body and transport overhead need room. */
    const MAX_PART_BYTES = 2500000;

    /** A request body larger than this is not sent at all: it would only be refused. */
    const MAX_BODY_BYTES = 4300000;

    /** How many times one oversized page is shortened before it is given up on. */
    const TRIM_ROUNDS = 6;

    /** The size of a value as it travels (JSON). */
    public static function bytes( $value ) {
        $json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : json_encode( $value );
        return false === $json ? 0 : strlen( $json );
    }

    /**
     * Cut a list of pages into parts of at most $max bytes each, order kept.
     * A page larger than $max on its own becomes a part of one (the caller
     * shortens it with trim_page()).
     *
     * @param array $pages Page items.
     * @param int   $max   Byte cap for one part.
     * @return array[] Parts, each a list of pages. Empty input gives one empty part.
     */
    public static function split( array $pages, $max = self::MAX_PART_BYTES ) {
        $parts = array();
        $part  = array();
        $size  = 0;
        foreach ( $pages as $page ) {
            $bytes = self::bytes( $page ) + 1;
            if ( $part && $size + $bytes > $max ) {
                $parts[] = $part;
                $part    = array();
                $size    = 0;
            }
            $part[] = $page;
            $size  += $bytes;
        }
        $parts[] = $part;
        return $parts;
    }

    /** Two halves of a list of two or more pages, order kept. */
    public static function halve( array $pages ) {
        $pages = array_values( $pages );
        $mid   = (int) ceil( count( $pages ) / 2 );
        return array( array_slice( $pages, 0, $mid ), array_slice( $pages, $mid ) );
    }

    /**
     * The batch numbers one part travels under. The backend reads only two
     * things from them: index 0 is the run's first batch, and index + 1 equal
     * to the total is its last. So when one batch becomes several parts, only
     * the first part may look first and only the last part may look last.
     *
     * @param int  $index    The batch's own index.
     * @param int  $total    The run's batch count.
     * @param bool $is_first This is the first part sent for the batch.
     * @param bool $is_last  This is the last part sent for the batch.
     * @return int[] array( index, total ) to send.
     */
    public static function numbers( $index, $total, $is_first, $is_last ) {
        $index = max( 0, (int) $index );
        $total = max( $index + 1, (int) $total );
        if ( $is_first && $is_last ) {
            return array( $index, $total );
        }
        if ( $is_first ) {
            return array( $index, max( $total, $index + 2 ) );          // never the last
        }
        $later = max( $index, 1 );                                      // never the first
        $final = ( $index + 1 === $total );
        if ( $is_last && $final ) {
            return array( $later, $later + 1 );                         // the run's last batch
        }
        return array( $later, max( $total, $later + 2 ) );
    }

    /** The page fields that are plain text of ours to cut. Nothing else is ever cut: an encoded or compressed value cut short is garbage. */
    const TEXT_FIELDS = array( 'content', 'rawContent' );

    /** Why a render that cannot be sent is reported as failed instead (the backend records the reason). */
    const RENDER_TOO_LARGE = 'render too large to send';

    /**
     * Make one oversized page fit, or say it cannot be done.
     *
     * A page carrying a compressed render (rendered.htmlGzB64) is never cut:
     * the render is replaced by the same "this render failed" record the plugin
     * sends for any other failed render, with the reason. Otherwise the page's
     * own text (TEXT_FIELDS) is cut, longest first, until the page is under
     * $max or the rounds run out.
     *
     * @param array $page Page item.
     * @param int   $max  Byte cap.
     * @return array|null The page made to fit, or null when it cannot be.
     */
    public static function trim_page( array $page, $max = self::MAX_PART_BYTES ) {
        if ( self::bytes( $page ) <= $max ) {
            return $page;
        }
        if ( isset( $page['rendered'] ) && is_array( $page['rendered'] ) && ! empty( $page['rendered']['htmlGzB64'] ) ) {
            $render           = $page['rendered'];
            $page['rendered'] = array(
                'status'    => isset( $render['status'] ) ? (int) $render['status'] : 0,
                'error'     => self::RENDER_TOO_LARGE,
                'htmlGzB64' => null,
                'via'       => isset( $render['via'] ) ? (string) $render['via'] : '',
                'ms'        => isset( $render['ms'] ) ? (int) $render['ms'] : 0,
            );
            return self::bytes( $page ) <= $max ? $page : null;
        }
        for ( $round = 0; $round < self::TRIM_ROUNDS; $round++ ) {
            $longest = null;
            foreach ( self::TEXT_FIELDS as $field ) {
                if ( isset( $page[ $field ] ) && is_string( $page[ $field ] ) && strlen( $page[ $field ] ) > 1024
                    && ( null === $longest || strlen( $page[ $field ] ) > strlen( $page[ $longest ] ) ) ) {
                    $longest = $field;
                }
            }
            if ( null === $longest ) {
                return null;
            }
            $half             = (int) floor( strlen( $page[ $longest ] ) / 2 );
            $page[ $longest ] = function_exists( 'mb_strcut' ) ? mb_strcut( $page[ $longest ], 0, $half, 'UTF-8' ) : substr( $page[ $longest ], 0, $half );
            if ( self::bytes( $page ) <= $max ) {
                return $page;
            }
        }
        return null;
    }

    /** Counts each part reports for itself: the batch's count is their sum. */
    const SUMMED = array( 'pagesSaved', 'pagesSkipped', 'pagesDeleted', 'chunksEmbedded', 'imageCacheHits' );

    /** Lists the backend may hand back on any answer: the batch's list is all of them. */
    const JOINED = array( 'sampleRequests', 'wantImages', 'currentIds', 'skipIds' );

    /**
     * One answer from the answers to a batch's parts, in the shape a single
     * answer has. The LAST part's answer is the answer: it carries the
     * backend's current state (gatherV2, renderTypes, a render pause...), and
     * a field it leaves out is left out. Only two things are gathered from the
     * earlier parts: the counts in SUMMED are added up, and the lists in
     * JOINED are joined.
     *
     * @param array[] $answers Response data of each part, in order.
     * @return array
     */
    public static function merge_answers( array $answers ) {
        $answers = array_values( array_filter( $answers, 'is_array' ) );
        if ( ! $answers ) {
            return array();
        }
        $merged = $answers[ count( $answers ) - 1 ];
        foreach ( self::SUMMED as $key ) {
            $sum  = 0;
            $seen = false;
            foreach ( $answers as $data ) {
                if ( isset( $data[ $key ] ) ) {
                    $sum += (int) $data[ $key ];
                    $seen = true;
                }
            }
            if ( $seen ) {
                $merged[ $key ] = $sum;
            }
        }
        foreach ( self::JOINED as $key ) {
            $all  = array();
            $seen = false;
            foreach ( $answers as $data ) {
                if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
                    $all  = array_merge( $all, array_values( $data[ $key ] ) );
                    $seen = true;
                }
            }
            if ( $seen ) {
                $merged[ $key ] = $all;
            }
        }
        return $merged;
    }

    /**
     * Send a batch of pages as one or more parts that each fit.
     *
     * The batch is cut by bytes first. A part the server still refuses as too
     * large is cut in half and sent again, down to one page; one page that is
     * too large on its own is shortened, and left out only when it cannot be
     * made to fit. The last part always goes out, even empty: it is what
     * completes the run. Any failure that is not about size ends the batch.
     *
     * @param array    $pages Page items.
     * @param callable $send  function( array $part, bool $is_first, bool $is_last ): array result
     *                        ({ success, data?, error?, status?, too_large? }).
     * @return array { success, data (the parts' answers as one), error?, status?, pagesTooLarge }
     */
    public static function send( array $pages, $send ) {
        $queue    = self::split( array_values( $pages ) );
        $answers  = array();
        $left_out = 0;
        $sent_any = false;

        while ( $queue ) {
            $part    = array_shift( $queue );
            $is_last = ! $queue;

            // One page that cannot fit: shorten it; if that fails, leave it out.
            if ( 1 === count( $part ) && self::bytes( $part ) > self::MAX_PART_BYTES ) {
                $short = self::trim_page( $part[0] );
                if ( null === $short ) {
                    $left_out++;
                    $part = array();
                } else {
                    $part = array( $short );
                }
            }
            if ( ! $part && ! $is_last ) {
                continue;
            }

            $result = call_user_func( $send, $part, ! $sent_any, $is_last );

            if ( ! empty( $result['too_large'] ) && $part ) {
                if ( count( $part ) > 1 ) {
                    $halves = self::halve( $part );
                    array_unshift( $queue, $halves[0], $halves[1] );
                    continue;
                }
                // Refused on its own although it measured small enough: shorten it by half and try again.
                $before = self::bytes( $part[0] );
                $short  = self::trim_page( $part[0], (int) floor( $before / 2 ) );
                if ( null !== $short && self::bytes( $short ) < $before ) {
                    array_unshift( $queue, array( $short ) );
                } else {
                    $left_out++;
                    if ( $is_last ) {
                        array_unshift( $queue, array() );   // complete the run without the page
                    }
                }
                continue;
            }

            if ( empty( $result['success'] ) ) {
                $result['pagesTooLarge'] = $left_out;
                return $result;
            }
            $sent_any  = true;
            $answers[] = isset( $result['data'] ) ? $result['data'] : array();
        }

        return array(
            'success'       => true,
            'data'          => self::merge_answers( $answers ),
            'pagesTooLarge' => $left_out,
        );
    }

    /** Is this failed request worth sending again unchanged (the network or the server, not the request)? */
    public static function is_passing_failure( array $result ) {
        if ( ! empty( $result['success'] ) || ! empty( $result['too_large'] ) ) {
            return false;
        }
        if ( ! isset( $result['status'] ) ) {
            return ! empty( $result['transport'] );   // no HTTP answer at all: a timeout or a dropped connection
        }
        $status = (int) $result['status'];
        return 429 === $status || $status >= 500;
    }
}
