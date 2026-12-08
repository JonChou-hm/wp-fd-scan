<?php
/**
 * Sending a Youami draft to WordPress: one post, one WordPress post.
 *
 * A draft that already has a WordPress post (the draft row carries its id) is
 * sent again when the writer revised it. That send updates the same WordPress
 * post. It never inserts a second one for the same draft.
 *
 * A send writes into an existing post only when that is safe or the owner said
 * yes:
 * - the post carries this draft's own id (`_bitbot_draft_id`), else it is not
 *   this draft's post and a new post is made, never touching someone else's;
 * - it is a draft or pending, else the owner is asked ("live");
 * - nobody changed it in WordPress since the last send (its revision is the
 *   one recorded at that send), else the owner is asked ("edited").
 * The owner's yes arrives as `overwrite` = the need it answers.
 *
 * Pure: no WordPress calls, so the rule can be tested on its own.
 *
 * @since 2.2.111
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Thrown by the status-only guard when the stored text cannot be read: the save is stopped before core writes. */
final class BitBot_Status_Text_Unreadable extends RuntimeException {}

final class BitBot_Draft_Send {

    /** The marker the backend reads to raise the Allow / Deny card. */
    const NEEDS_OK = '[needs-ok:%s] ';

    /**
     * What a send does.
     *
     * @param array $in {
     *     @type int         $linked_id       The WordPress post id the draft row carries (0 when none).
     *     @type string|null $existing_status The linked post's post_status, or null when it does not exist.
     *     @type string      $requested       The status the send asked for: draft, publish or private.
     *     @type string      $draft_id        The draft being sent.
     *     @type string      $meta_draft_id   The `_bitbot_draft_id` on the linked post.
     *     @type string      $sent_revision   The revision recorded when the post was last sent ('' = none).
     *     @type string      $current_revision The post's revision now.
     *     @type string      $overwrite       The owner's yes: '', 'edited' or 'live'.
     *     @type bool        $other_draft_ok  The owner's Allow for a post stamped with another draft.
     *     @type string      $post_title      The linked post's title, for the sentence.
     *     @type string      $draft_title     The draft being sent, for the sentence.
     *     @type bool        $body_empty      The draft row carries no text (WordPress owns it): a send is a status change only.
     * }
     * @return array {
     *     action: 'insert'|'update'|'refuse',
     *     post_id: int,
     *     status: string,      post_status to store
     *     need: string,        'edited'|'live' when the owner must say yes, else ''
     *     why: string,         for an insert over a linked id: 'gone'|'other', else ''
     *     reason: string       the sentence, for a refuse
     * }
     */
    /** The refusal for taking a live post off the site (the backend words its card from the phrase "takes it off the site"). */
    const UNPUBLISH_REASON = 'This post is live, and making it a draft takes it off the site, so nothing was written.';

    /**
     * THE ONE SOURCE of the unpublish refusal, for the send road, the edit tool and a wp_rest write. It names the
     * status asked for (draft, or pending review) and, when the same write also changes the post, what else it
     * changes ('text': its content is replaced; 'other': other parts of it), so the card and the note never say
     * "a draft" for a pending post and never claim the text is untouched when it is replaced.
     *
     * @param string $target  'draft' or 'pending'.
     * @param string $changes '' (status only), 'text' or 'other'.
     */
    public static function unpublish_reason( $target, $changes = '' ) {
        $what  = 'pending' === $target ? 'moving it to pending review' : 'making it a draft';
        $extra = 'text' === $changes ? ' and replaces its text' : ( 'other' === $changes ? ' and changes other parts of it too' : '' );
        return 'This post is live, and ' . $what . ' takes it off the site' . $extra . ', so nothing was written.';
    }

    /**
     * The answer a send carries to plan(): a status-only send (no text) is never about whether the owner edited the
     * post in WordPress, so it carries "edited" and nothing else, EXCEPT the live yes, which it keeps (replacing it
     * made the live need come back for ever).
     */
    public static function send_overwrite( $body_empty, $overwrite ) {
        $overwrite = (string) $overwrite;
        return $body_empty ? ( 'live' === $overwrite ? 'live' : 'edited' ) : $overwrite;
    }

    public static function plan( array $in ) {
        $linked    = (int) ( $in['linked_id'] ?? 0 );
        $existing  = $in['existing_status'] ?? null;
        $requested = in_array( $in['requested'] ?? '', array( 'draft', 'publish', 'private' ), true ) ? $in['requested'] : 'draft';
        $overwrite = (string) ( $in['overwrite'] ?? '' );
        $out       = array( 'action' => 'insert', 'post_id' => 0, 'status' => $requested, 'need' => '', 'why' => '', 'reason' => '' );

        $no_body   = ! empty( $in['body_empty'] );
        $no_post   = array(
            'action' => 'refuse', 'post_id' => 0, 'status' => $requested, 'need' => '', 'why' => '',
            'reason' => 'This draft has no text of its own and no WordPress post to publish, so nothing was made. Rewrite it with writePost.',
        );

        if ( $linked <= 0 ) {
            return $no_body ? $no_post : $out;
        }
        if ( null === $existing || 'trash' === $existing ) {
            $out['why'] = 'gone';
            return $no_body ? $no_post : $out;
        }
        // INVARIANT: a draft row that is linked to a WordPress post that still exists (not trashed) is NEVER
        // inserted again. The row's link is the authority. A post that does not carry this draft's stamp
        // (made by hand, stamped by an older draft, or not stamped at all) is not trusted to be unedited:
        // it counts as edited in WordPress, so the owner's yes ("edited") comes first for text, and a
        // status-only publish (body_empty, which forces that yes) goes straight through.
        $stamp   = (string) ( $in['meta_draft_id'] ?? '' );
        $foreign = $stamp !== (string) ( $in['draft_id'] ?? '-' );
        // A stamp naming ANOTHER draft is not an absent stamp: that post belongs to a different draft, so it is
        // never inserted, never updated and never re-stamped silently. Its own need ("otherdraft", a rule-blocked
        // write: a card in Auto too). The routine "edited" / "live" yes does not cover it. An ABSENT stamp stays routine.
        if ( $foreign && '' !== $stamp && empty( $in['other_draft_ok'] ) ) {
            return array_merge( $out, array(
                'action' => 'refuse',
                'post_id' => $linked,
                'need'   => 'otherdraft',
                'reason' => sprintf(
                    "WordPress post %d belongs to the draft '%s'. Publish it as '%s'? Nothing was written.",
                    $linked,
                    (string) ( $in['post_title'] ?? '' ),
                    (string) ( $in['draft_title'] ?? '' )
                ),
            ) );
        }
        if ( 'private' === $requested ) {
            return array_merge( $out, array(
                'action' => 'refuse',
                'reason' => 'A WordPress post that already exists can be updated as a draft or published. Make it private with the post edit tools after the update.',
            ) );
        }

        // A scheduled post is not on the site yet. A STATUS change of it (un-schedule it, publish it now) is not a
        // live edit; a text send into it still is (it would keep its schedule and show the new text at that time).
        $live = ! in_array( $existing, array( 'draft', 'pending', 'auto-draft' ), true ) && ! ( $no_body && 'future' === $existing );
        // TAKING A LIVE POST OFF THE SITE (status-only, asked for a draft). It touches no text and is reversible, so
        // it is the routine live yes (a card in Manual, none in Auto), and with the yes the status ASKED for is
        // written (a text send into a live post keeps its status, below). Making a private post public is a
        // different step: refused in words, not an endless need.
        if ( $live && $no_body && in_array( $existing, array( 'publish', 'private' ), true ) ) {
            if ( 'draft' === $requested ) {
                if ( 'live' !== $overwrite ) {
                    return array_merge( $out, array( 'action' => 'refuse', 'post_id' => $linked, 'need' => 'live', 'reason' => self::UNPUBLISH_REASON ) );
                }
                return array_merge( $out, array( 'action' => 'update', 'post_id' => $linked, 'status' => 'draft' ) );
            }
            if ( 'private' === $existing ) {
                return array_merge( $out, array( 'action' => 'refuse', 'post_id' => $linked, 'reason' => 'This post is private. Publishing makes it public, which is a separate step: change it with the post edit tools. Nothing was written.' ) );
            }
        }
        if ( $live ) {
            if ( 'live' !== $overwrite ) {
                return array_merge( $out, array( 'action' => 'refuse', 'post_id' => $linked, 'need' => 'live', 'reason' => 'This post is live, so nothing was written.' ) );
            }
            return array_merge( $out, array( 'action' => 'update', 'post_id' => $linked, 'status' => $existing ) );
        }

        $sent = (string) ( $in['sent_revision'] ?? '' );
        $moved = $foreign || '' === $sent || ! hash_equals( $sent, (string) ( $in['current_revision'] ?? '' ) );
        if ( $moved && 'edited' !== $overwrite && 'live' !== $overwrite ) {
            return array_merge( $out, array(
                'action' => 'refuse',
                'post_id' => $linked,
                'need' => 'edited',
                'reason' => $foreign
                    ? 'This WordPress post was not last saved from this draft, so it cannot be told whether it was edited in WordPress. Nothing was written.'
                    : ( '' === $sent
                    ? 'This draft was saved before changes were tracked, so it cannot be told whether it was edited in WordPress since. Nothing was written.'
                    : 'This draft was changed in WordPress after it was last saved from Youami, so nothing was written.' ),
            ) );
        }
        $status = ( 'publish' === $requested ) ? 'publish' : ( 'future' === $existing ? 'draft' : $existing );
        return array_merge( $out, array( 'action' => 'update', 'post_id' => $linked, 'status' => $status ) );
    }

    /**
     * What a send does with its plan, in ONE place and in this order: the conflicting-stamp refusal first (a post
     * that belongs to another draft is never written, stamped or reported as done), then the no-op shortcut, then
     * the plan's own refusals.
     *
     * A no-op (an empty-body send whose post is already in the status asked for) writes NOTHING unless the plan
     * itself allowed an update: no stamp, no SEO meta, no revision record.
     *
     * @param array       $plan            BitBot_Draft_Send::plan() result.
     * @param bool        $body_empty      The draft row carries no text.
     * @param bool        $linked_usable   The linked post exists and is a post.
     * @param string|null $existing_status The linked post's status.
     * @param string      $requested       The status the send asked for.
     * @param bool        $dated           The send carries a date to schedule for.
     * @return array kind: 'refuse'|'noop'|'update'|'insert', need: string, error: string, write_meta: bool
     */
    public static function decide( array $plan, $body_empty, $linked_usable, $existing_status, $requested, $dated = false ) {
        $action = (string) ( $plan['action'] ?? '' );
        $need   = (string) ( $plan['need'] ?? '' );
        if ( 'refuse' === $action && 'otherdraft' === $need ) {
            return array( 'kind' => 'refuse', 'need' => $need, 'error' => self::error_text( $plan ), 'write_meta' => false );
        }
        // A date asked for a post that is already on the site cannot be a no-op that reports done: scheduling it
        // would take it off the site. The owner puts it back to draft first.
        if ( $dated && $linked_usable && in_array( (string) $existing_status, array( 'publish', 'private' ), true ) ) {
            return array( 'kind' => 'refuse', 'need' => '', 'error' => 'This post is already live, so it cannot be scheduled. Put it back to draft first, then schedule it. Nothing was written.', 'write_meta' => false );
        }
        if ( $body_empty && $linked_usable && (string) $existing_status === (string) $requested ) {
            return array( 'kind' => 'noop', 'need' => '', 'error' => '', 'write_meta' => 'update' === $action );
        }
        if ( 'refuse' === $action ) {
            return array( 'kind' => 'refuse', 'need' => $need, 'error' => self::error_text( $plan ), 'write_meta' => false );
        }
        return array( 'kind' => 'update' === $action ? 'update' : 'insert', 'need' => '', 'error' => '', 'write_meta' => true );
    }

    /**
     * Whether an agent edit (any propose* tool or WordPress write) may go into a
     * post now. ONE owner of the "edited in WordPress since the agent last saved
     * it" and "live" rules, for the send path and for every edit path.
     *
     * Scope: a post the draft flow made (`flow_post`, it carries `_bitbot_draft_id`).
     * A published post the draft flow never made stays an autonomous edit.
     *
     * @param array $in flow_post, existing_status, sent_revision, current_revision, overwrite, to_status (the status an edit sets, so taking a live post to draft or pending is named as taking it off the site) and changes ('', 'text' or 'other': what the same write changes besides the status).
     * @return array action: 'allow'|'refuse', need: ''|'edited'|'live', reason.
     */
    public static function edit_guard( array $in ) {
        $allow     = array( 'action' => 'allow', 'need' => '', 'reason' => '' );
        $existing  = $in['existing_status'] ?? null;
        $overwrite = (string) ( $in['overwrite'] ?? '' );
        if ( empty( $in['flow_post'] ) || null === $existing || in_array( $existing, array( 'trash', 'auto-draft' ), true ) ) {
            return $allow;
        }
        if ( ! in_array( $existing, array( 'draft', 'pending' ), true ) ) {
            return 'live' === $overwrite
                ? $allow
                : array( 'action' => 'refuse', 'need' => 'live', 'reason' => in_array( (string) ( $in['to_status'] ?? '' ), array( 'draft', 'pending' ), true ) ? self::unpublish_reason( (string) $in['to_status'], (string) ( $in['changes'] ?? '' ) ) : 'This post is live, so nothing was written.' );
        }
        $sent = (string) ( $in['sent_revision'] ?? '' );
        if ( '' === $sent ) {
            return $allow; // saved before changes were tracked: this edit starts the record
        }
        if ( ! hash_equals( $sent, (string) ( $in['current_revision'] ?? '' ) ) && 'edited' !== $overwrite && 'live' !== $overwrite ) {
            return array( 'action' => 'refuse', 'need' => 'edited', 'reason' => 'This draft was changed in WordPress after the agent last saved it, so nothing was written.' );
        }
        return $allow;
    }

    /**
     * Keep the body about to be replaced as a WordPress revision, so it can be
     * recovered. WordPress saves a revision of the NEW state on update and may
     * keep none of the old one for a post that never had any.
     *
     * @return array kept: bool (the text is recoverable), created: bool (this call made a new revision), id: int
     */
    public static function keep_revision( $post_id ) {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 || ! function_exists( 'wp_save_post_revision' ) ) {
            return array( 'kept' => false, 'created' => false, 'id' => 0 );
        }
        $id = wp_save_post_revision( $post_id );
        if ( is_int( $id ) && $id > 0 ) {
            return array( 'kept' => true, 'created' => true, 'id' => $id );
        }
        // WordPress returns nothing when the newest revision already holds this exact text:
        // the text is recoverable, so that counts as kept.
        if ( function_exists( 'wp_get_post_revisions' ) && function_exists( 'get_post' ) ) {
            $post = get_post( $post_id );
            $revs = $post ? wp_get_post_revisions( $post_id, array( 'numberposts' => 1 ) ) : array();
            $last = is_array( $revs ) ? reset( $revs ) : false;
            if ( $last && (string) $last->post_content === (string) $post->post_content ) {
                return array( 'kept' => true, 'created' => false, 'id' => (int) $last->ID );
            }
        }
        return array( 'kept' => false, 'created' => false, 'id' => 0 );
    }

    /**
     * A status-only send: change the post's status and leave everything the owner wrote as it is.
     *
     * What the guard does. WordPress does the whole save (wp_update_post): slug (including the empty-title
     * fallback to the post id), the date rules for a floating draft, scheduling, default terms, every filter and
     * hook, a WP_Error on failure. The one thing core would do that a status change must not is re-sanitise the
     * text: it merges the stored fields into the update and runs them through KSES, so an iframe the owner put
     * there could vanish while the call answered success. So, for this one call, a `wp_insert_post_data` filter
     * (registered last in line) puts the text the database holds now (post_content, post_content_filtered,
     * post_title, post_excerpt, read raw, in the slashed form core expects) back into the data core is about to
     * write. KSES is never switched off. If that read fails the guard throws before core's UPDATE.
     *
     * The guard acts only on our own wp_update_post: it matches a correlation token we put in the call's
     * arguments AND the post id, both read from the unsanitised copy of the arguments (the third filter
     * argument), which the sanitiser's dynamic filters cannot alter. The token is a correlation marker, not a
     * secret: other callbacks can see it.
     *
     * What it cannot promise. The guard is best effort against other plugins. A callback that runs before the
     * guard (a nested save of the same post, for instance) can change the stored text first, and a callback that
     * deliberately forwards the token into a nested save of the SAME post can still defeat the matching. The guard
     * is not what we rely on to say what happened.
     *
     * How the result is decided. By comparing the stored text before and after: the four text fields and the
     * status are read raw from the database when the send starts, and read raw once more at the end, whatever
     * happened in between (success, a WP_Error, an exception, anything). The result is built from those two reads
     * alone. Same text and the status asked for: ok, unless a hook or WordPress threw while it was processed
     * (`interrupted`: the row is right but WordPress did not finish; not a success, no rollback, no retry). Text differs in any way (a nested save, a filter, the owner
     * editing meanwhile; we cannot tell which and do not say): not ok, body_changed, with the status and the fact
     * that the earlier version is in the revisions. Same text, other status: not ok, with core's reason if it
     * gave one. The end read failed: not ok and `unverified`, because then it is not known what the row holds.
     * Nothing is ever restored. A revision of the current text is kept first.
     *
     * Core usually issues one UPDATE here; it issues a second, slug-only one for the empty-slug fallback.
     *
     * A DATED send (`$when`: gmt and local, from resolve_publish_at or when_now) also carries the date, and the
     * outcome then needs BOTH: the status AND the UTC instant the end read shows. The text guard applies unchanged.
     *
     * The intent is explicit, not inferred from what core did: `$status` is exactly what the row must hold at the
     * end. A schedule asks for `future` (and needs `$when`), publishing now asks for `publish`; a post that is
     * `publish` when a schedule was asked (a filter, or the time crossing core's one-minute line while the write
     * ran) is NOT a schedule, and a post that is `future` when publish was asked is not published. Both are
     * `status_not_taken`, stating what the row holds. After a schedule, core's publish event for the post is
     * checked against the instant and put right when it is not (core works the instant out again from the local
     * date, which loses the occurrence when the clocks go back).
     *
     * @return array ok: bool (true only for outcome `applied`), outcome: applied | status_not_taken | text_changed |
     *               unknown | interrupted | not_written, observed_status: string ('' when no read succeeded),
     *               observed_date_gmt: string, error: string, revision_kept: bool|null, status: string,
     *               body_changed: bool, unverified: bool
     */
    public static function write_status_only( $post_id, $status, $when = null ) {
        global $wpdb;
        $post_id = (int) $post_id;
        $post    = $post_id > 0 && function_exists( 'get_post' ) ? get_post( $post_id ) : null;
        $result  = function ( $outcome, $text, $kept = null, $now = '', $changed = false, $unverified = false, $date_gmt = '' ) {
            return array(
                'ok'              => 'applied' === $outcome,
                'outcome'         => (string) $outcome,
                'observed_status' => (string) $now, // '' when no read succeeded
                'observed_date_gmt' => (string) $date_gmt,
                'error'           => (string) $text,
                'revision_kept'   => $kept,
                'status'          => (string) $now,
                'body_changed'    => (bool) $changed,
                'unverified'      => (bool) $unverified,
            );
        };
        if ( ! $post ) {
            return $result( 'not_written', sprintf( 'WordPress post %d could not be found, so nothing was written.', $post_id ) );
        }
        if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
            return $result( 'not_written', 'WordPress\'s database could not be reached, so nothing was written.' );
        }
        $target = (string) $status;
        if ( 'future' === $target && ( ! is_array( $when ) || empty( $when['gmt'] ) ) ) {
            return $result( 'not_written', 'A schedule needs the time it is for, so nothing was written.' );
        }
        $text_f = array( 'post_content', 'post_content_filtered', 'post_title', 'post_excerpt' );
        $read   = function () use ( $wpdb, $post_id, $text_f ) {
            $row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . implode( ', ', $text_f ) . ", post_status, post_date, post_date_gmt FROM {$wpdb->posts} WHERE ID = %d", $post_id ), ARRAY_A );
            return is_array( $row ) ? array_map( 'strval', $row ) : null;
        };
        $text_of = function ( $row ) use ( $text_f ) {
            return array_intersect_key( $row, array_flip( $text_f ) );
        };

        $start = $read(); // the snapshot the result is judged against
        if ( null === $start ) {
            return $result( 'not_written', 'The post\'s stored text could not be read, so nothing was written.' );
        }
        $kept   = self::keep_revision( $post_id );
        $token  = 'bitbot-status-only-' . bin2hex( random_bytes( 8 ) ); // a correlation marker, not a secret
        $guard  = function ( $data, $postarr = array(), $unsanitized = array() ) use ( $token, $post_id, $read, $text_of ) {
            if ( ( $unsanitized['bitbot_status_only'] ?? '' ) !== $token || (int) ( $unsanitized['ID'] ?? 0 ) !== $post_id ) {
                return $data; // not our call: core handles it as it always does
            }
            $row = $read();
            if ( null === $row ) {
                throw new BitBot_Status_Text_Unreadable( 'unreadable' ); // before core's UPDATE
            }
            foreach ( $text_of( $row ) as $field => $stored ) {
                $data[ $field ] = wp_slash( $stored );
            }
            return $data;
        };
        $core_said = '';
        $thrown    = ''; // a hook or WordPress threw while the change was being processed
        add_filter( 'wp_insert_post_data', $guard, PHP_INT_MAX, 4 );
        try {
            $args = array( 'ID' => $post_id, 'post_status' => $target, 'bitbot_status_only' => $token );
            if ( is_array( $when ) && ! empty( $when['gmt'] ) ) {
                $args = array_merge( $args, self::dated_fields( $when ) );
            }
            $res = wp_update_post( $args, true );
            if ( is_wp_error( $res ) ) {
                $core_said = $res->get_error_message();
            } elseif ( ! $res ) {
                $core_said = 'no reason was given';
            }
        } catch ( Throwable $e ) {
            if ( $e instanceof BitBot_Status_Text_Unreadable ) {
                $core_said = 'the stored text could not be read while saving';
            } else {
                $core_said = $e->getMessage();
                $thrown    = get_class( $e ) . ': ' . $e->getMessage();
            }
        } finally {
            remove_filter( 'wp_insert_post_data', $guard, PHP_INT_MAX );
        }

        // The one outcome rule: the end read decides. It always runs, even when a hook fired by the cache
        // clean-up throws (core fires an action there).
        try {
            if ( function_exists( 'clean_post_cache' ) ) {
                clean_post_cache( $post_id );
            }
        } catch ( Throwable $e ) {
            $thrown = '' === $thrown ? get_class( $e ) . ': ' . $e->getMessage() : $thrown;
        }
        $end = $read();
        if ( null === $end ) {
            return $result( 'unknown', 'The post\'s state could not be read back after the send, so it is not known whether its status or its text changed.', $kept['kept'], '', false, true );
        }
        $now = (string) $end['post_status'];
        if ( $text_of( $end ) !== $text_of( $start ) ) {
            return $result(
                'text_changed',
                sprintf(
                    "The post's status is now '%s', but its text is not the same as before this send, so the send is not settled.%s",
                    $now,
                    $kept['kept'] ? ' The earlier version is kept in the post\'s revisions.' : ' No earlier version could be kept in the revisions.'
                ),
                $kept['kept'],
                $now,
                true,
                false,
                (string) $end['post_date_gmt']
            );
        }
        $end_gmt = (string) $end['post_date_gmt'];
        // Exactly the status asked for: a schedule is `future`, publishing now is `publish`, nothing else counts.
        if ( $now !== $target ) {
            return $result(
                'status_not_taken',
                sprintf( "The post is '%s' (asked '%s'). The text is as before.", $now, $target )
                    . ( '' !== $core_said ? ' WordPress said: ' . rtrim( $core_said, '.' ) . '.' : '' )
                    // A throw that is not already quoted above (the cache clean-up's, say) is a fact too.
                    . ( '' !== $thrown && ( '' === $core_said || false === strpos( $thrown, $core_said ) ) ? ' Something threw while it was processed: ' . rtrim( $thrown, '.' ) . '.' : '' ),
                $kept['kept'],
                $now,
                false,
                false,
                $end_gmt
            );
        }
        // A dated send needs the instant too: the status can be right with the date moved by a later filter.
        if ( is_array( $when ) && ! empty( $when['gmt'] ) && $end_gmt !== (string) $when['gmt'] ) {
            return $result(
                'status_not_taken',
                sprintf( "The post is '%s' dated %s UTC (asked for %s UTC). The text is as before.", $now, $end_gmt, (string) $when['gmt'] ),
                $kept['kept'],
                $now,
                false,
                false,
                $end_gmt
            );
        }
        // A schedule is only done when core's publish event is at the instant. A hook that threw leaves it alone
        // (the interruption below is the fact, and other follow-up work may be missing too).
        if ( 'future' === $target && '' === $thrown ) {
            $event = self::ensure_publish_event( $post_id, (string) $when['gmt'] );
            if ( '' !== $event ) {
                return $result(
                    'interrupted',
                    sprintf( "The post is 'future' dated %s UTC and its text is as before, but %s It was not rolled back and not retried.", $end_gmt, $event ),
                    $kept['kept'],
                    $now,
                    false,
                    false,
                    $end_gmt
                );
            }
        }
        // The row holds what was asked and the text is as before, but a hook or WordPress threw on the way: the row
        // does not prove WordPress finished (scheduling, follow-up hooks). A fact, so not a success.
        if ( '' !== $thrown ) {
            return $result(
                'interrupted',
                sprintf(
                    "The post is '%s' and its text is as before, but WordPress did not finish processing the change (%s), so follow-up work such as scheduling may be missing. It was not rolled back and not retried.",
                    $now,
                    $thrown
                ),
                $kept['kept'],
                $now,
                false,
                false,
                $end_gmt
            );
        }
        // A status-only write replaces no text, so it needs no revision and keeps none of its own. It claims one only
        // when this call really made one; an older revision that happens to hold the text is not "kept" by this write.
        return $result( 'applied', '', ! empty( $kept['created'] ) ? true : ( $kept['kept'] ? null : false ), $now, false, false, $end_gmt );
    }

    /** The room a schedule needs, in seconds: core publishes at once when the time is under a minute away. */
    const SCHEDULE_MIN_LEAD = 120;

    /** What the owner may write for a time: the site's own wall clock, or an exact moment with a Z or an offset. */
    const PUBLISH_AT_ACCEPTED = 'Give the time on the site\'s own clock as YYYY-MM-DDTHH:mm (for example 2026-12-05T09:00), or with a Z or an offset for an exact moment.';

    /**
     * Turn the time the owner named into an instant, with the SITE's own timezone (the plugin owns the clock).
     *
     * A wall time with no offset is read on the site's clock. A time that does not exist there (the clocks jump
     * forward) is refused, naming the nearest valid times. A time that happens twice (the clocks go back) takes the
     * EARLIER instant and the result says so; naming the later one takes an offset. A time with a Z or an offset
     * is an exact instant and keeps its identity. A time already past, or under a minute away (WordPress would
     * publish it instead of scheduling it), is refused with the site's time now.
     *
     * @param mixed        $raw    The time as given.
     * @param DateTimeZone $tz     The site's timezone (wp_timezone()).
     * @param int          $now_ts Unix time now.
     * @return array ok, and gmt, local, zone, site_now, note (on success) or error (on failure)
     */
    public static function resolve_publish_at( $raw, DateTimeZone $tz, $now_ts ) {
        $t    = is_string( $raw ) ? trim( $raw ) : '';
        $zone = $tz->getName();
        $fail = function ( $text ) {
            return array( 'ok' => false, 'error' => $text );
        };
        $in_zone = function ( $ts ) use ( $tz ) {
            return ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz );
        };
        // Every refusal of a time states the site's own clock, so a follow-up ("make it 10 instead") is read on it.
        $clock = function () use ( $in_zone, $now_ts, $zone ) {
            return sprintf( " The site's time now is %s (%s).", $in_zone( $now_ts )->format( 'Y-m-d H:i' ), $zone );
        };
        $note = '';
        // Every part is read as written and checked, never normalised: an impossible date or an out-of-range
        // second is refused, not turned into another time. Seconds are kept exactly; a fraction of a second is
        // accepted only when it is zero.
        if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.(\d+))?)?(Z|[+-]\d{2}:?\d{2})?$/i', $t, $m ) ) {
            return $fail( 'That is not a time I can schedule. ' . self::PUBLISH_AT_ACCEPTED . $clock() );
        }
        $y  = (int) $m[1];
        $mo = (int) $m[2];
        $d  = (int) $m[3];
        $h  = (int) $m[4];
        $mi = (int) $m[5];
        $sc = isset( $m[6] ) && '' !== $m[6] ? (int) $m[6] : 0;
        $fraction_is_zero = ! isset( $m[7] ) || '' === trim( $m[7], '0' );
        // gmmktime() remaps a two-digit-looking year (0069 becomes 2069): a year outside a sane range is refused.
        if ( $y < 1970 ) {
            return $fail( 'That year is not usable: write it with four digits, from 1970 on (for example 2027). ' . self::PUBLISH_AT_ACCEPTED . $clock() );
        }
        if ( ! checkdate( $mo, $d, $y ) || $h > 23 || $mi > 59 || $sc > 59 || ! $fraction_is_zero ) {
            return $fail( 'That is not a time I can schedule. ' . self::PUBLISH_AT_ACCEPTED . $clock() );
        }
        $naive  = gmmktime( $h, $mi, $sc, $mo, $d, $y ); // the wall time read as if it were UTC
        $suffix = isset( $m[8] ) ? strtoupper( $m[8] ) : '';
        if ( '' !== $suffix ) {
            // An exact instant: its offset, validated, then the moment itself.
            $offset = 0;
            if ( 'Z' !== $suffix ) {
                $digits = str_replace( ':', '', substr( $suffix, 1 ) );
                $oh     = (int) substr( $digits, 0, 2 );
                $om     = (int) substr( $digits, 2, 2 );
                if ( $oh > 23 || $om > 59 ) {
                    return $fail( 'That is not a time I can schedule. ' . self::PUBLISH_AT_ACCEPTED . $clock() );
                }
                $offset = ( '-' === $suffix[0] ? -1 : 1 ) * ( $oh * 3600 + $om * 60 );
            }
            $ts = $naive - $offset;
        } else {
            $o1    = $tz->getOffset( new DateTime( '@' . ( $naive - 86400 ) ) );
            $o2    = $tz->getOffset( new DateTime( '@' . ( $naive + 86400 ) ) );
            $valid = array();
            foreach ( array_unique( array( $naive - $o1, $naive - $o2 ) ) as $c ) {
                if ( $tz->getOffset( new DateTime( '@' . $c ) ) === $naive - $c ) {
                    $valid[] = $c;
                }
            }
            if ( ! $valid ) {
                $trans = $tz->getTransitions( $naive - 2 * 86400, $naive + 2 * 86400 );
                $at    = isset( $trans[1]['ts'] ) ? (int) $trans[1]['ts'] : $naive;
                return $fail( sprintf(
                    "That time does not exist on the site's clock: the clocks in %s jump forward then. The nearest valid times are %s and %s. Choose one of them. Nothing was changed.",
                    $zone,
                    $in_zone( $at - 60 )->format( 'Y-m-d H:i' ),
                    $in_zone( $at )->format( 'Y-m-d H:i' )
                ) . $clock() );
            }
            sort( $valid );
            $ts = $valid[0];
            if ( count( $valid ) > 1 ) {
                $first = $in_zone( $ts );
                $note  = sprintf(
                    "%s happens twice that night on the site's clock (the clocks in %s go back), so the earlier one was used (%s, UTC%s, %s UTC). For the later one, give the time as %s%s.",
                    $first->format( 'H:i' ),
                    $zone,
                    $first->format( 'T' ),
                    $first->format( 'P' ),
                    gmdate( 'Y-m-d H:i', $ts ),
                    $first->format( 'Y-m-d\TH:i:s' ),
                    $in_zone( $valid[1] )->format( 'P' )
                );
            }
        }
        $site_now = $in_zone( $now_ts )->format( 'Y-m-d H:i:s' );
        if ( $ts <= $now_ts ) {
            return $fail( sprintf( "That time has already passed on the site's clock: it is %s there (%s). Choose a later time. Nothing was changed.", substr( $site_now, 0, 16 ), $zone ) );
        }
        if ( $ts - $now_ts < self::SCHEDULE_MIN_LEAD ) {
            return $fail( sprintf( "That time is less than two minutes away on the site's clock (%s there, %s). WordPress publishes a post at once when its time is under a minute away, and the write takes a moment, so it would not be scheduled. Choose a later time, or publish it now. Nothing was changed.", substr( $site_now, 0, 16 ), $zone ) );
        }
        return array(
            'ok'       => true,
            'gmt'      => gmdate( 'Y-m-d H:i:s', $ts ),
            'local'    => $in_zone( $ts )->format( 'Y-m-d H:i:s' ),
            'zone'     => $zone,
            'site_now' => $site_now,
            'note'     => $note,
        );
    }

    /** The date "now", in both forms: what un-scheduling and publishing a scheduled post store, so no stale future date stays. */
    public static function when_now( DateTimeZone $tz, $now_ts ) {
        return array(
            'gmt'   => gmdate( 'Y-m-d H:i:s', (int) $now_ts ),
            'local' => ( new DateTimeImmutable( '@' . (int) $now_ts ) )->setTimezone( $tz )->format( 'Y-m-d H:i:s' ),
        );
    }

    /** The fields a dated save carries: the local date, the UTC instant, and edit_date so core keeps both. */
    public static function dated_fields( array $when ) {
        return array(
            'post_date'     => (string) $when['local'],
            'post_date_gmt' => (string) $when['gmt'],
            'edit_date'     => true,
        );
    }


    /**
     * Make core's publish event for a scheduled post fire at the instant, and say so when it cannot.
     *
     * Core sets the event from the post's LOCAL date converted back to UTC, which picks the wrong occurrence of a
     * wall time the clocks pass twice (Berlin 02:30 on the last Sunday of October is 00:30 UTC or 01:30 UTC; core
     * takes the later one). The instant stored in post_date_gmt is the truth, so the event is checked against it
     * and, when it is anywhere else, cleared and added again at the right time.
     *
     * @return string '' when the event is at the instant, otherwise a sentence saying what is wrong.
     */
    public static function ensure_publish_event( $post_id, $gmt ) {
        $post_id = (int) $post_id;
        $ts      = strtotime( (string) $gmt . ' GMT' );
        if ( false === $ts ) {
            return 'the moment it is for could not be read, so its publish event was not checked.';
        }
        if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_clear_scheduled_hook' ) || ! function_exists( 'wp_schedule_single_event' ) ) {
            return 'WordPress\'s scheduler is not available here, so its publish event could not be checked.';
        }
        $args = array( $post_id );
        try {
            if ( wp_next_scheduled( 'publish_future_post', $args ) === $ts ) {
                return '';
            }
            wp_clear_scheduled_hook( 'publish_future_post', $args );
            $added = wp_schedule_single_event( $ts, 'publish_future_post', $args );
            if ( false === $added || ( function_exists( 'is_wp_error' ) && is_wp_error( $added ) ) ) {
                return sprintf( 'WordPress would not add the publish event for %s UTC, so the post may not publish on time.', $gmt );
            }
            $next = wp_next_scheduled( 'publish_future_post', $args );
            if ( $next !== $ts ) {
                return sprintf( 'its publish event is set for %s UTC instead of %s UTC, so the post may not publish on time.', false === $next ? 'no time' : gmdate( 'Y-m-d H:i:s', (int) $next ), $gmt );
            }
        } catch ( Throwable $e ) {
            return sprintf( 'WordPress\'s scheduler failed while its publish event was being set (%s: %s), so the post may not publish on time.', get_class( $e ), $e->getMessage() );
        }
        return '';
    }

    private static function gmt_timestamp( $gmt ) {
        $gmt = (string) $gmt;
        if ( '' === $gmt || 0 === strpos( $gmt, '0000' ) ) {
            return null;
        }
        $t = strtotime( $gmt . ' GMT' );
        return false === $t ? null : $t;
    }

    /**
     * The date "now", when the post carries a stale future date that would keep it scheduled (or make a publish
     * a schedule): a post that is scheduled and is sent anywhere else, or a post asked to publish that holds a
     * date ahead. Null when its date is fine as it is.
     */
    public static function stale_date_when( $existing_status, $existing_gmt, $target, DateTimeZone $tz, $now_ts ) {
        $ts = self::gmt_timestamp( $existing_gmt );
        if ( 'future' === (string) $existing_status || ( 'publish' === (string) $target && null !== $ts && $ts > (int) $now_ts ) ) {
            return self::when_now( $tz, $now_ts );
        }
        return null;
    }

    /**
     * ONE decision for a status or date change made through the general roads (the `status` edit kind and a
     * wp_rest write to a post): is it the status-only road (write_status_only, with its text protection, its
     * closed outcome and its exact-instant check), the ordinary core write it always was, or refused in plain
     * words.
     *
     * - `none`   neither a status nor a date among the fields: not this road.
     * - `other`  new text (content, title, excerpt) travels with it, or a status that is not a plain one (trash,
     *            auto-draft): the deliberate text replacement / the trash path stay as they were.
     * - `route`  `status` (draft, pending, publish, private or future) and `when` (the date to carry, or null).
     * - `refuse` `error` says why, in words. A date on its own, a status with other non-text fields, a schedule
     *            with no time or a time that cannot be scheduled.
     *
     * @return array kind, status, when, error
     */
    public static function status_road_plan( array $params, $existing_status, $existing_gmt, DateTimeZone $tz, $now_ts ) {
        $own  = array( 'status', 'date', 'date_gmt' );
        $has  = function ( $k ) use ( $params ) {
            return array_key_exists( $k, $params ) && null !== $params[ $k ] && '' !== $params[ $k ];
        };
        $plan = function ( $kind, $status = '', $when = null, $error = '' ) {
            return array( 'kind' => $kind, 'status' => $status, 'when' => $when, 'error' => $error );
        };
        if ( ! $has( 'status' ) && ! $has( 'date' ) && ! $has( 'date_gmt' ) ) {
            return $plan( 'none' );
        }
        $others = array_diff( array_keys( $params ), $own );
        if ( array_intersect( $others, array( 'content', 'title', 'excerpt' ) ) ) {
            return $plan( 'other' );
        }
        $hint = ' To publish a post now, send the status with no date; to schedule a draft, use the publish tool.';
        $zone = $tz->getName();
        $clock = sprintf( " The site's time now is %s (%s).", ( new DateTimeImmutable( '@' . (int) $now_ts ) )->setTimezone( $tz )->format( 'Y-m-d H:i' ), $zone );
        if ( ! $has( 'status' ) ) {
            return $plan( 'refuse', '', null, 'A date cannot be changed on its own through this route: schedule the draft with the publish tool (give publishAt), which keeps the text and states the site time. Nothing was changed.' . $clock );
        }
        $status = strtolower( trim( (string) $params['status'] ) );
        if ( ! in_array( $status, array( 'draft', 'pending', 'publish', 'private', 'future' ), true ) ) {
            return $plan( 'other' );
        }
        $others = array_filter( $others, function ( $k ) use ( $params ) {
            return null !== $params[ $k ];
        } );
        if ( $others ) {
            return $plan( 'refuse', '', null, 'A status or date change has to be sent on its own, in a request with no other fields (this one also carries: ' . implode( ', ', array_slice( array_map( 'strval', $others ), 0, 5 ) ) . '). Send the other fields separately. Nothing was changed.' );
        }
        $has_date = $has( 'date' ) || $has( 'date_gmt' );
        if ( 'future' === $status || ( 'publish' === $status && $has_date ) ) {
            if ( ! $has_date ) {
                return $plan( 'refuse', '', null, 'A scheduled status needs the date it is for (date, on the site\'s clock, or date_gmt). Nothing was changed.' . $hint . $clock );
            }
            $raw = $has( 'date_gmt' ) ? self::as_instant( (string) $params['date_gmt'] ) : (string) $params['date'];
            $res = self::resolve_publish_at( $raw, $tz, $now_ts );
            if ( empty( $res['ok'] ) ) {
                return $plan( 'refuse', '', null, $res['error'] . $hint );
            }
            if ( $has( 'date' ) && $has( 'date_gmt' ) && self::as_local( (string) $params['date'] ) !== $res['local'] ) {
                return $plan( 'refuse', '', null, 'The date and date_gmt disagree: they do not name the same moment on the site\'s clock. Send one of them. Nothing was changed.' . $clock );
            }
            return $plan( 'route', 'future', array( 'gmt' => $res['gmt'], 'local' => $res['local'] ) );
        }
        if ( $has_date ) {
            return $plan( 'refuse', '', null, 'A date can only go with a schedule (status future, or publish with a date ahead). Nothing was changed.' . $hint . $clock );
        }
        return $plan( 'route', $status, self::stale_date_when( $existing_status, $existing_gmt, $status, $tz, $now_ts ) );
    }

    /** A date_gmt as REST sends it (no zone) is UTC: make that explicit. */
    private static function as_instant( $v ) {
        $v = trim( $v );
        return preg_match( '/(Z|[+-]\d{2}:?\d{2})$/i', $v ) ? $v : $v . 'Z';
    }

    /** A local date as `Y-m-d H:i:s`, for comparing two spellings of the same wall time. */
    private static function as_local( $v ) {
        $v = str_replace( 'T', ' ', trim( $v ) );
        return 16 === strlen( $v ) ? $v . ':00' : $v;
    }

    /** The outcomes a status-only send reports, and which of them leave WHAT HAPPENED unsettled. */
    const OUTCOMES_UNSETTLED = array( 'text_changed', 'unknown', 'interrupted' );

    /**
     * The apply-result body the backend receives for a status-only send that was not a clean `applied`, as DATA:
     * `status` is `failed` when the asked change plainly did not land (not_written, status_not_taken) and
     * `unsettled` when something may have landed (text_changed, unknown, interrupted); `outcome` is the closed
     * machine value and `observedStatus` what the last successful read showed ('' when none). Null for a failure
     * that carries no outcome (an older path), which keeps the plain refusal it always was.
     */
    public static function failure_apply_result( $proposal_id, $res ) {
        $outcome = is_array( $res ) ? (string) ( $res['outcome'] ?? '' ) : '';
        if ( '' === $outcome || 'applied' === $outcome ) {
            return null;
        }
        return array(
            'proposalId'     => (string) $proposal_id,
            'status'         => in_array( $outcome, self::OUTCOMES_UNSETTLED, true ) ? 'unsettled' : 'failed',
            'outcome'        => $outcome,
            'observedStatus' => (string) ( $res['observed_status'] ?? '' ),
            'observedDateGmt' => (string) ( $res['observed_date_gmt'] ?? '' ),
            'postId'         => (int) ( $res['post_id'] ?? 0 ),
            'error'          => (string) ( $res['error'] ?? '' ),
            'revisionKept'   => $res['revision_kept'] ?? null,
        );
    }

    const KEPT_NOTE = 'The previous version of the text is kept in the post\'s revisions.';

    /**
     * Whether an agent edit of a post keeps the text it replaces as a revision first. A stamped post does when
     * the owner's yes covered an edited or live post. A post the backend says is draft-linked does too, WITHOUT
     * needing the stamp (an unstamped linked post was edited with no revision and no note).
     */
    public static function keeps_revision_for_edit( $stamped, $draft_linked, $overwrite ) {
        return ( $stamped && '' !== (string) $overwrite ) || ( ! $stamped && (bool) $draft_linked );
    }

    const NO_REVISION_TEXT = 'WordPress is not keeping revisions for this post, so the current text cannot be recovered. Nothing was written.';

    /**
     * The irreversible case, the ONE reason an agent write to an existing post
     * asks the owner in Auto: the text it replaces could not be kept as a
     * revision. The owner's yes ($ok) lets it through.
     *
     * @return array action: 'allow'|'refuse', need: ''|'norevision', reason.
     */
    public static function revision_gate( $kept, $ok ) {
        if ( $kept || $ok ) {
            return array( 'action' => 'allow', 'need' => '', 'reason' => '' );
        }
        return array( 'action' => 'refuse', 'need' => 'norevision', 'reason' => self::NO_REVISION_TEXT );
    }

    const HARD_DELETE_TEXT = 'This permanently deletes the item and it cannot be restored from the trash. Nothing was written.';

    /**
     * A REST DELETE with force=true (the policy allows it only for categories,
     * tags and media, which have no trash) cannot be reverted: the owner says yes first.
     */
    public static function hard_delete_gate( $method, $force, $ok ) {
        if ( 'DELETE' !== strtoupper( (string) $method ) || ! $force || $ok ) {
            return array( 'action' => 'allow', 'need' => '', 'reason' => '' );
        }
        return array( 'action' => 'refuse', 'need' => 'harddelete', 'reason' => self::HARD_DELETE_TEXT );
    }

    /** The error text the plugin returns for a refusal: the marker, then the sentence. */
    public static function error_text( array $plan ) {
        $marker = '' !== $plan['need'] ? sprintf( self::NEEDS_OK, $plan['need'] ) : '';
        return $marker . $plan['reason'];
    }

    /**
     * A WordPress post status in the draft row's own vocabulary (draft | scheduled | published). The ONE owner of
     * this mapping on the plugin side; the backend's draftStatusOfWp (lib/linkedDraft.ts) must agree.
     *
     * `private` is published: the post was sent out and set live-for-members on purpose, and a row that read
     * `draft` would be sent again by the next publish run and made public. Everything else (draft, pending,
     * trash, auto-draft) is `draft`: the backend still holds what it needs to re-send.
     */
    public static function row_status_of_wp( $wp_status ) {
        $s = (string) $wp_status;
        if ( 'publish' === $s || 'private' === $s ) {
            return 'published';
        }
        return 'future' === $s ? 'scheduled' : 'draft';
    }

    /** The UTC instant a scheduled post is for, as the backend reads it; null when the post is not scheduled. */
    public static function row_scheduled_at( $wp_status, $date_gmt ) {
        $gmt = (string) $date_gmt;
        if ( 'future' !== (string) $wp_status || ! preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}:\d{2})$/', $gmt, $m ) || '0000-00-00' === $m[1] ) {
            return null;
        }
        return $m[1] . 'T' . $m[2] . 'Z';
    }

    /**
     * Whether a post's change is one to tell the backend about, and what to tell it. Pure.
     *
     * @param array $in type, draft_id (the `_bitbot_draft_id` stamp), new, old (the status it had; null when the
     *                  caller does not know it, as a plain save), date_gmt, title.
     * @return array|null status, scheduled_at, title; null when nothing is to be sent: not a post, not linked to
     *                    one of our drafts, or a status that did not change.
     */
    public static function row_sync_plan( array $in ) {
        if ( 'post' !== (string) ( $in['type'] ?? '' ) || '' === (string) ( $in['draft_id'] ?? '' ) ) {
            return null;
        }
        $new = (string) ( $in['new'] ?? '' );
        if ( isset( $in['old'] ) && (string) $in['old'] === $new ) {
            return null;
        }
        return array(
            'status'       => self::row_status_of_wp( $new ),
            'scheduled_at' => self::row_scheduled_at( $new, $in['date_gmt'] ?? '' ),
            'title'        => (string) ( $in['title'] ?? '' ),
        );
    }

    /** The unsettled news for a post whose call failed: payload plus attempt count. Deleted on success and on uninstall. */
    const ROW_SYNC_META = '_bitbot_row_sync_pending';
    /** The one-off cron event that tries again. */
    const ROW_SYNC_RETRY_HOOK = 'bitbot_row_sync_retry';
    /** Attempts in all (the first call counts), and the wait after each failed one. */
    const ROW_SYNC_MAX_ATTEMPTS = 3;
    const ROW_SYNC_DELAYS = array( 300, 900 );

    /**
     * How long a call may take. Only wp-cron is short: it runs in its own loopback request (nobody waits on it),
     * and with ALTERNATE_WP_CRON it runs inline in a visitor's request, so it is shorter still. Every other
     * context that can change a linked post's status (wp-admin, REST, our own status road) is not a page view.
     */
    public static function row_sync_timeout() {
        if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
            return ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) ? 3 : 5;
        }
        // Not a page view, but an owner saving in wp-admin or our own apply must not hang on bookkeeping: a slow
        // backend is a failed call here, kept and retried like any other.
        return 15;
    }

    /** The signature last SENT AND ACKNOWLEDGED for a post and draft in this request; the only thing a repeat is judged against. */
    private static function last_acknowledged( $post_id, $draft_id, $set = null ) {
        static $last = array();
        $k = (int) $post_id . '|' . $draft_id;
        if ( null === $set && '' === $draft_id && 0 === (int) $post_id ) {
            $last = array(); // forget everything (tests)
            return null;
        }
        if ( null !== $set ) {
            $last[ $k ] = $set;
        }
        return $last[ $k ] ?? null;
    }

    /** Forget what this request remembers (tests). */
    public static function forget_acknowledged() {
        self::last_acknowledged( 0, '', null );
    }

    /**
     * Tell the backend where a linked post stands now, and know that it was heard. A call that fails or is
     * rejected is logged (in every context), kept on the post as unsettled news and tried again later: see
     * keep_unsettled. A repeat is skipped only when it is identical to the LATEST payload the backend
     * acknowledged for this post and draft, so published, draft, published sends all three, a failed call never
     * hides the next identical save, and a transition followed by its own save sends once.
     *
     * @param object $client  has link_draft_to_wp( $draft_id, $post_id, $status, $title, $scheduled_at, $blocking, $timeout ).
     * @param array  $plan    from row_sync_plan.
     * @param int    $timeout seconds the call may take (row_sync_timeout).
     * @return bool whether a call was made.
     */
    public static function settle_row( $client, $draft_id, $post_id, array $plan, $timeout = 15 ) {
        if ( ! is_object( $client ) ) {
            return false;
        }
        $sig = $plan['status'] . '|' . (string) $plan['scheduled_at'] . '|' . $plan['title'];
        if ( self::last_acknowledged( $post_id, $draft_id ) === $sig ) {
            return false;
        }
        $error = '';
        try {
            $resp = $client->link_draft_to_wp( $draft_id, (int) $post_id, $plan['status'], $plan['title'], $plan['scheduled_at'], true, (int) $timeout );
            if ( ! is_array( $resp ) || empty( $resp['success'] ) ) {
                $error = is_array( $resp ) ? (string) ( $resp['error'] ?? 'unknown' ) : 'unknown';
            }
        } catch ( Throwable $e ) {
            $error = 'threw: ' . $e->getMessage();
        }
        if ( '' === $error ) {
            self::last_acknowledged( $post_id, $draft_id, $sig );
            self::clear_unsettled( $post_id );
            return true;
        }
        error_log( '[BitBot] draft row sync failed for draft ' . $draft_id . ': ' . $error );
        // An unanswered call may still have landed, so nothing earlier counts as the backend's current state any
        // more: the next news for this post is sent even when it equals the last acknowledged one.
        self::last_acknowledged( $post_id, $draft_id, '?' );
        self::keep_unsettled( $draft_id, $post_id, $plan, $sig );
        return true;
    }

    /**
     * Keep the news that was not heard on the post and schedule ONE try later: 5 minutes after the first
     * failure, 15 after the second, and then stop (three attempts in all, one meta row per post, one event).
     * The post's next save or status change sends fresh news and clears this on success.
     */
    private static function keep_unsettled( $draft_id, $post_id, array $plan, $sig = '' ) {
        if ( ! function_exists( 'update_post_meta' ) ) {
            return;
        }
        $held = function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, self::ROW_SYNC_META, true ) : '';
        // The three attempts belong to ONE piece of news. Different news (another status, time, title or draft)
        // starts its own count and its own wait, so it never inherits a budget an older payload used up.
        $want = (string) $draft_id . '#' . (string) $sig;
        $same = is_array( $held ) && (string) ( $held['want'] ?? '' ) === $want;
        $attempts = ( $same ? (int) ( $held['attempts'] ?? 0 ) : 0 ) + 1;
        if ( $attempts >= self::ROW_SYNC_MAX_ATTEMPTS ) {
            error_log( '[BitBot] draft row sync gave up for draft ' . $draft_id . ' after ' . $attempts . ' attempts; the next change to the post sends it again' );
            self::clear_unsettled( $post_id );
            return;
        }
        update_post_meta( $post_id, self::ROW_SYNC_META, array( 'draft_id' => (string) $draft_id, 'plan' => $plan, 'attempts' => $attempts, 'want' => $want ) );
        if ( function_exists( 'wp_schedule_single_event' ) ) {
            // One event per post, and its wait always belongs to this failure (an older deadline is replaced).
            if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
                wp_clear_scheduled_hook( self::ROW_SYNC_RETRY_HOOK, array( (int) $post_id ) );
            }
            wp_schedule_single_event( time() + self::ROW_SYNC_DELAYS[ $attempts - 1 ], self::ROW_SYNC_RETRY_HOOK, array( (int) $post_id ) );
        }
    }

    private static function clear_unsettled( $post_id ) {
        if ( function_exists( 'delete_post_meta' ) ) {
            delete_post_meta( $post_id, self::ROW_SYNC_META );
        }
        if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
            wp_clear_scheduled_hook( self::ROW_SYNC_RETRY_HOOK, array( (int) $post_id ) );
        }
    }

    /**
     * The cron event. It never replays the kept payload: it reads where the post stands NOW and sends that, so a
     * retry cannot put the row back to a state WordPress has since left. The kept payload is used only when the
     * post cannot be read. A post that is gone, or no longer carries our stamp, has nothing to say.
     */
    public static function retry_unsettled( $client, $post_id ) {
        $held = function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, self::ROW_SYNC_META, true ) : '';
        if ( ! is_array( $held ) || empty( $held['plan'] ) || empty( $held['draft_id'] ) ) {
            return false;
        }
        $draft_id = (string) $held['draft_id'];
        $plan     = (array) $held['plan'];
        $post     = function_exists( 'get_post' ) ? get_post( (int) $post_id ) : null;
        if ( is_object( $post ) ) {
            $now = self::row_sync_plan( array(
                'type'     => $post->post_type ?? '',
                'draft_id' => (string) get_post_meta( $post_id, '_bitbot_draft_id', true ),
                'new'      => $post->post_status ?? '',
                'date_gmt' => $post->post_date_gmt ?? '',
                'title'    => $post->post_title ?? '',
            ) );
            if ( null === $now ) {
                self::clear_unsettled( $post_id );
                return false;
            }
            $draft_id = (string) get_post_meta( $post_id, '_bitbot_draft_id', true );
            $plan     = $now;
        } elseif ( function_exists( 'get_post' ) ) {
            self::clear_unsettled( $post_id );
            return false;
        }
        return self::settle_row( $client, $draft_id, (int) $post_id, $plan, self::row_sync_timeout() );
    }

    /**
     * transition_post_status, registered by the main plugin class so it runs in EVERY request: wp-cron publishing a
     * scheduled post, wp-admin, REST, our own status road. Only a real status change of a post that carries one
     * of our draft stamps costs anything (one cached meta read); everything else returns at once.
     */
    public static function on_status_transition( $client, $new_status, $old_status, $post ) {
        if ( (string) $new_status === (string) $old_status || ! is_object( $post ) || ! isset( $post->ID ) ) {
            return false;
        }
        if ( ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post->ID ) ) || ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post->ID ) ) ) {
            return false;
        }
        $draft_id = (string) get_post_meta( $post->ID, '_bitbot_draft_id', true );
        $plan     = self::row_sync_plan( array(
            'type'     => $post->post_type ?? '',
            'draft_id' => $draft_id,
            'new'      => $new_status,
            'old'      => $old_status,
            'date_gmt' => $post->post_date_gmt ?? '',
            'title'    => $post->post_title ?? '',
        ) );
        if ( null === $plan ) {
            return false;
        }
        return self::settle_row( $client, $draft_id, $post->ID, $plan, self::row_sync_timeout() );
    }
}
