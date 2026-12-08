<?php
if (!defined('ABSPATH')) exit;

class RANKFORGE_Rest_Api {
    private static $instance = null;
    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }

    private function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    /**
 * The failures of a paid AI call that the screen explains with the client's own words and, where there
 * is one, a link: no account connected, the connection is no longer valid, the connected account has no
 * credits left, and the pool of credits a licence spends is empty.
 */
    private const AI_ERROR_CODES = ['not_connected', 'credits_connection_invalid', 'credits_account_exhausted', 'credits_exhausted', 'ai_connection_lost', 'ai_in_progress', 'ai_key_reused'];

    /** The code of the WP_Error the meta generator returns when the AI was asked and did not answer (RANKFORGE_Meta_Generator::AI_NO_ANSWER). */
    const AI_NO_ANSWER = 'rankforge_ai_no_answer';

    /**
 * Turn the WP_Error of an AI call into the one answer the screen reads, or null when the error is
 * not one of the four above (the caller then keeps whatever it did with other failures).
 *
 * The answer: {success:false, error:<code>, message:<the client's message>, link:<http(s) address or ''>}.
 * `credits_exhausted` keeps `remaining` and `reset_date` (set only for a grandfathered monthly quota) and
 * `credits_account_exhausted` carries `remaining`. The link comes from the error's own data (the client
 * names where the person goes: the connection card, or the page where credits are bought), so this file,
 * which ships in every channel, knows no address of its own. Anything that is not http(s) is dropped.
 *
 * @param mixed $error Whatever an AI call returned.
 * @return array|null
 */
    public static function ai_error_response($error) {
        if (!is_wp_error($error)) return null;
        $code = (string) $error->get_error_code();
        if (!in_array($code, self::AI_ERROR_CODES, true)) return null;

        $data = $error->get_error_data();
        if (!is_array($data)) $data = [];
        $link = isset($data['link']) && is_string($data['link']) && preg_match('#^https?://#i', $data['link']) ? $data['link'] : '';

        $out = [
            'success' => false,
            'error'   => $code,
            'message' => (string) $error->get_error_message(),
            'link'    => $link,
        ];
        if ($code === 'credits_exhausted' || $code === 'credits_account_exhausted') {
            $out['remaining'] = $data['remaining'] ?? 0;
        }
        if ($code === 'ai_in_progress') {
            $out['retry_after'] = isset($data['retry_after']) ? (int) $data['retry_after'] : 0;
        }
        if ($code === 'credits_exhausted') {
            $out['reset_date'] = $data['reset_date'] ?? '';
        }
        return $out;
    }

    /** Whether the error says Forge_AI_Retry keeps the unit of work open (`unit_open` in its data): the repeat carries the same key. */
    private static function unit_stays_open($error) {
        $data = is_wp_error($error) ? $error->get_error_data() : null;
        return is_array($data) && !empty($data['unit_open']);
    }

    /**
 * Post meta: the AI fixes saved on the post, per task (md5 of the issue message): when ('t') and the text the post held
 * after them ('c', md5). The browser can lose the answer of /fix/bulk or /fix/:id (a 504 of a proxy, a timeout) while
 * this server saved the fix; the repeat then finds a new text, which Forge_AI_Retry takes for a new request (a new key)
 * and charges again. fix_already_done reads this first, and a done task is answered as done with no AI call.
 * Technical state of this plugin's requests: uninstall deletes it whatever the delete-data box says.
 */
    const FIX_DONE_META = '_rankforge_ai_fix_done';

    /** How long a fix stays done: as long as Forge_AI_Retry keeps the key of a unit of work (its WINDOW, a day). */
    const FIX_DONE_TTL = 86400;

    /** The post's tasks done within FIX_DONE_TTL (older and malformed entries dropped). */
    private static function fix_done_marks($post_id): array {
        $marks = get_post_meta((int) $post_id, self::FIX_DONE_META, true);
        if (!is_array($marks)) return [];
        $now   = time();
        $fresh = [];
        foreach ($marks as $task => $mark) {
            if (!is_array($mark) || !isset($mark['t'], $mark['c']) || !is_string($mark['c'])) continue;
            $age = $now - (int) $mark['t'];
            if ($age < 0 || $age >= self::FIX_DONE_TTL) continue;
            $fresh[(string) $task] = ['t' => (int) $mark['t'], 'c' => $mark['c']];
        }
        return $fresh;
    }

    /** md5 of the post's text as it is stored now (after WordPress's own filters on save). */
    private static function stored_content_hash($post_id): string {
        return md5((string) get_post_field('post_content', (int) $post_id, 'raw'));
    }

    /**
 * Whether the AI fixed this issue on this post within the day and the post still holds the text the fixes left: then
 * the task is done, and asking again would charge again for what the post already has. An edit by hand (or by any
 * other road) re-opens it: the fix is new work on a new text.
 */
    private static function fix_already_done($post_id, string $issue_message): bool {
        return self::fix_done_at($post_id, $issue_message) > 0;
    }

    /** When the task was done (fix_already_done), as a Unix time; 0 when it is not done. */
    private static function fix_done_at($post_id, string $issue_message): int {
        $marks = self::fix_done_marks($post_id);
        $task  = md5($issue_message);
        return isset($marks[$task]) && hash_equals($marks[$task]['c'], self::stored_content_hash($post_id)) ? $marks[$task]['t'] : 0;
    }

    /**
 * Whether the person asked for a new attempt (`again`, the "Fix again" / "Generate again" button): the request is then
 * new work, sent to the AI and charged as usual, whatever was done or kept before. A boolean argument of the route.
 */
    private static function wants_again($req): bool {
        $value = $req->get_param('again');
        if (is_bool($value)) return $value; // the route's argument, as WordPress sanitized it
        // Read without the route's arguments (a direct call): only a plain "yes" is one, anything else is no new attempt.
        return is_scalar($value) && in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }

    /** Whole minutes since $at for the "… min ago" sentences: at least 1 (no "0 min ago"). */
    private static function minutes_ago(int $at): int {
        return max(1, (int) floor((time() - $at) / 60));
    }

    /**
 * Transients `rankforge_ai_answer_<md5>`: the last AI answer this server got for a request that hands the answer to the
 * browser (/meta/generate, /fix/preview, /meta/preview). The browser can lose it (a 504 of a proxy, a timeout) after
 * Forge_AI_Retry closed its unit of work; the repeat is then a new request (a new key), charged again. So the answer is
 * kept per request (the person, the post, the road and what was asked: the name) with the state of its road after it
 * (post_state: what goes into the AI on that road and the fields it writes), and the same request on the same state
 * is given it again with no AI call (`replayed: true`). An edit of any of these by the person is another state: new
 * work, charged as usual.
 * Technical state of this plugin's requests: uninstall deletes them whatever the delete-data box says.
 */
    const ANSWER_KEPT_PREFIX = 'rankforge_ai_answer_';

    /** How long an answer is kept: as long as Forge_AI_Retry keeps the key of a unit of work (its WINDOW, a day). */
    const ANSWER_KEPT_TTL = 86400;

    /** The most an answer kept may weigh (its JSON, bytes); a bigger one is not kept, and its repeat is charged as before. */
    const ANSWER_KEPT_MAX_BYTES = 262144;

    /** The name of the transient of one request: the person, the post, the road and what was asked. */
    private static function answer_kept_name(string $road, int $post_id, array $asked): string {
        return self::ANSWER_KEPT_PREFIX . md5((string) wp_json_encode([(int) get_current_user_id(), $post_id, $road, $asked]));
    }

    /**
 * md5 of the state of one road: what goes into the AI on it and the fields it writes, as they are now (kept after the
 * write). An edit of any of them is new work; anything else is not: a field another road writes (the title and the
 * description "keyword + title + description" writes after its keyword step), a save of the post with nothing changed.
 * - a focus keyword (/meta/generate, /meta/preview type keyword): the post's text the AI reads (ai_source_content),
 * and the focus keyword it writes;
 * - a title, a description or both: the post's title, the text the AI reads (the Pro client's meta_source_content:
 * the body, or what ACF / a page builder keeps), the excerpt, the focus keyword and the site language, and the field(s) written
 * (the drawer's /meta/preview writes its field through /meta/apply: an applied suggestion makes the next one new work);
 * - a rewrite of the text (/fix/preview, /fix/:id, /fix/bulk): the text, the focus keyword and the post's language
 * (English or not); the preview of add_external_links sends the text only, so only the text;
 * - the readiness report: the post's title and text;
 * - /local/generate: what it is built from is what was asked (the name of the kept answer); it writes nothing.
 */
    private static function post_state(string $road, int $post_id, array $asked): string {
        $post  = $post_id > 0 ? get_post($post_id) : null;
        $field = static function (string $name) use ($post): string {
            return is_object($post) ? (string) ($post->$name ?? '') : '';
        };
        $meta  = static function (string $key) use ($post_id): string {
            return $post_id > 0 ? (string) get_post_meta($post_id, $key, true) : '';
        };
        $type  = (string) ($asked[0] ?? '');
        $parts = [];
        if ($road === 'meta_generate' || $road === 'meta_preview') {
            if ($type === 'keyword') {
                $parts = [is_object($post) ? self::ai_source_content($post) : '', $meta('_rankforge_focus_keyword')];
            } else {
                $text  = (is_object($post) && class_exists('RANKFORGE_AI_Client') && method_exists('RANKFORGE_AI_Client', 'meta_source_content'))
                    ? (string) \RANKFORGE_AI_Client::meta_source_content($post, $post_id) : $field('post_content');
                $parts = [$field('post_title'), $text, $field('post_excerpt'), $meta('_rankforge_focus_keyword'), (string) get_locale()];
                if ($type === 'title' || $type === 'both') $parts[] = $meta('_rankforge_meta_title');
                if ($type === 'description' || $type === 'both') $parts[] = $meta('_rankforge_meta_description');
            }
        } elseif ($road === 'fix_preview' || $road === 'fix') {
            $parts = [$field('post_content')];
            if (!($road === 'fix_preview' && ($asked[1] ?? '') === 'add_external_links')) {
                $english = (class_exists('RANKFORGE_Analyzer') && method_exists('RANKFORGE_Analyzer', 'is_english_post') && is_object($post))
                    ? (bool) RANKFORGE_Analyzer::is_english_post($post) : true;
                $parts[] = $meta('_rankforge_focus_keyword');
                $parts[] = $english;
            }
        } elseif ($road === 'ai_readiness') {
            $parts = [$field('post_title'), $field('post_content')];
        }
        return md5((string) wp_json_encode([$road, $parts]));
    }

    /**
 * The answer kept for this request when the post is still in the state it left (within the day), or null.
 *
 * @return array{t:int,a:array}|null
 */
    private static function answer_kept(string $road, int $post_id, array $asked) {
        $kept = get_transient(self::answer_kept_name($road, $post_id, $asked));
        if (!is_array($kept) || !isset($kept['s'], $kept['t'], $kept['a']) || !is_string($kept['s']) || !is_array($kept['a'])) return null;
        $age = time() - (int) $kept['t'];
        if ($age < 0 || $age >= self::ANSWER_KEPT_TTL) return null;
        if (!hash_equals($kept['s'], self::post_state($road, $post_id, $asked))) return null;
        return ['t' => (int) $kept['t'], 'a' => $kept['a']];
    }

    /** Keeps the answer of this request with the post's state as it is now (after anything the request saved). */
    private static function keep_answer(string $road, int $post_id, array $asked, array $answer): void {
        $name  = self::answer_kept_name($road, $post_id, $asked);
        $value = ['s' => self::post_state($road, $post_id, $asked), 't' => time(), 'a' => $answer];
        if (strlen((string) wp_json_encode($value)) > self::ANSWER_KEPT_MAX_BYTES) {
            // Too big to keep: an older answer of this request is not the last one any more either.
            delete_transient($name);
            return;
        }
        set_transient($name, $value, self::ANSWER_KEPT_TTL);
    }

    /** Drops the answer kept for this request (it was used: what it was kept for is done). */
    private static function forget_answer(string $road, int $post_id, array $asked): void {
        delete_transient(self::answer_kept_name($road, $post_id, $asked));
    }

    /**
 * A rewrite of the text by /fix/:id or /fix/bulk that the AI answered (paid) and this server could not save: kept by
 * keep_answer on the road 'fix', so the repeat saves it with no new request. Both roads share it (the same AI call).
 * Null when none is kept for the text as it is now, or when the person asked for a new attempt ($again).
 */
    private static function kept_fix(int $post_id, string $issue_message, bool $again = false) {
        if ($again) return null;
        $kept = self::answer_kept('fix', $post_id, [$issue_message]);
        return $kept && isset($kept['a']['fixed']) && is_string($kept['a']['fixed']) && trim($kept['a']['fixed']) !== '' ? $kept['a']['fixed'] : null;
    }

    /** A field of a kept answer of /meta/generate: the text, or null when the answer has none for it. */
    private static function kept_field(array $fields, string $field) {
        return isset($fields[$field]) && is_string($fields[$field]) && $fields[$field] !== '' ? $fields[$field] : null;
    }

    /** What a kept answer given again adds to the response: the flag, when it was answered, the sentence for the person. */
    private static function replayed_fields(int $answered_at): array {
        return [
            'replayed'    => true,
            'answered_at' => $answered_at,
            /* translators: %d: whole minutes since the AI gave this answer */
            'message'     => sprintf(__('The AI answered this %d min ago: the same answer is shown again — nothing was charged.', 'rank-forge'), self::minutes_ago($answered_at)),
        ];
    }

    /**
 * Writes the task down as done, right after its fix is saved, with the text as stored. The post's other tasks that were
 * done on the text this fix replaced ($before) move to the new text: the change is this road's own fix, so a task fixed
 * earlier in the same "Fix all" stays done. A task an edit had already re-opened stays open.
 */
    private static function mark_fix_done($post_id, string $issue_message, string $before): void {
        $after = self::stored_content_hash($post_id);
        $marks = self::fix_done_marks($post_id);
        foreach ($marks as $task => $mark) {
            if (hash_equals($mark['c'], $before)) $marks[$task]['c'] = $after;
        }
        $marks[md5($issue_message)] = ['t' => time(), 'c' => $after];
        update_post_meta((int) $post_id, self::FIX_DONE_META, $marks);
    }

    /**
 * SF-QA-001: PRO plan guard for all AI endpoints.
 *
 * Returns a WP_Error (403) unless the add-on reports its AI features running.
 * Call this BEFORE the $ai->is_configured check so Free users who happen
 * to have an API key cannot reach the AI by hitting the endpoint
 * directly (defense-in-depth — UI hides buttons too, see class-seo-metabox.php).
 */
    private static function require_ai_pro() {
        if ( ! RANKFORGE_Pro_Bridge::instance()->is_enabled( 'ai_features' ) ) {
            return new WP_Error(
                'pro_required',
                __( 'AI actions are provided by the Rank Forge Pro add-on, which is not running on this site.', 'rank-forge' ),
                [ 'status' => 403 ]
            );
        }
        return null;
    }

    /**
 * Code-presence check, not a licence check. Broken-link SCANNING is part of
 * this plugin and free; what this guards is the AI-backed per-post link
 * check, whose client ships only in the separate Rank Forge Pro plugin.
 */
    private static function require_internal_links_pro() {
        if ( ! class_exists( 'RANKFORGE_AI_Client' ) ) {
            return new WP_Error(
                'feature_not_available',
                __( 'AI link checking is provided by the separate Rank Forge Pro plugin, which is not installed.', 'rank-forge' ),
                [ 'status' => 404 ]
            );
        }
        return null;
    }

    /**
 * Honest answer for an implementation class this install does not have.
 * The AI modules live in the separate Rank Forge Pro plugin, so a Free-only
 * site — or one whose add-on is deactivated while the licence is still
 * valid — must get a 404 here instead of a fatal.
 */
    private static function missing_pro_impl_error() {
        return new WP_Error(
            'feature_not_available',
            // Plain string like the other REST error payloads in this file: adding a
            // msgid here would force a suite-wide catalogue rebuild + paid gap-fill.
            'This feature is provided by the separate Rank Forge Pro plugin, which is not installed.',
            [ 'status' => 404 ]
        );
    }

    /**
 * Same, for the AI service client: RANKFORGE_Forge_API is not in every
 * distribution channel, so each handler that reaches it checks first.
 */
    private static function missing_ai_service_error() {
        return new WP_Error(
            'feature_not_available',
            'AI generation is not available in this build of Rank Forge.',
            [ 'status' => 404 ]
        );
    }

    /**
 * The text the AI reads about a post when it works out a focus keyword.
 *
 * A post or page: its body. A WooCommerce product keeps its selling text in two fields, the short
 * description (post_excerpt) and the description (post_content), and often only the short one is filled,
 * so for a product both go in, the short one first. A product with neither has its name as the text: an
 * empty string would have the service make a keyword up (and charge a credit for it). Nothing else of a
 * product is read here (no price, stock or SKU, no page-builder data, no custom fields): the Pro add-on's
 * client sends the same fields when it writes a title or a description.
 */
    public static function ai_source_content($post): string {
        $body = (string) ($post->post_content ?? '');
        if (isset($post->post_type) && $post->post_type === 'product') {
            $pitch = trim((string) ($post->post_excerpt ?? ''));
            $text  = $pitch !== '' ? trim($pitch . "\n\n" . $body) : $body;
            if (trim(wp_strip_all_tags($text)) === '') {
                return (string) ($post->post_title ?? '');
            }
            return $text;
        }
        return $body;
    }

    /**
 * Per-post BOLA guard. permission_callback only checks the generic
 * `edit_posts` cap — every handler that mutates or reads a specific
 * post must additionally verify the caller can edit THAT post, otherwise
 * any author can rewrite SEO meta / post_content of any other author's
 * post by passing its ID.
 *
 * Returns null on success, WP_Error on bad input / not-found / denied.
 */
    private static function require_can_edit_post($post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            return new WP_Error('bad_request', __('Invalid post_id.', 'rank-forge'), ['status' => 400]);
        }
        if (!get_post($post_id)) {
            return new WP_Error('not_found', __('Post not found.', 'rank-forge'), ['status' => 404]);
        }
        if (!current_user_can('edit_post', $post_id)) {
            return new WP_Error('forbidden', __('You are not allowed to edit this post.', 'rank-forge'), ['status' => 403]);
        }
        return null;
    }

    /** The code a refusal to rewrite a product's description carries, on every road. */
    const PRODUCT_BODY_LOCKED = 'product_body_locked';

    /** Is this post a WooCommerce product? (An object that cannot be read is not.) */
    private static function is_product($post_id): bool {
        $post = get_post((int) $post_id);
        return is_object($post) && isset($post->post_type) && $post->post_type === 'product';
    }

    /**
 * The sentence a refusal to rewrite a product's description says. A product has no revisions to go back to,
 * and a rewrite that pads the text invents specifications of a thing someone buys; so the AI writes a
 * product's meta title, meta description and focus keyword, and the description is the shop owner's.
 */
    private static function product_body_message(): string {
        return __('The AI does not rewrite the description of a product. Edit it by hand; the AI can write the meta title, the meta description and the focus keyword of a product.', 'rank-forge');
    }

    /** The answer of a road that was about to write a product's description (the soft failure shape of the road: $key is "message" or "error"). */
    private static function product_body_refusal(string $key = 'message'): array {
        return ['success' => false, 'code' => self::PRODUCT_BODY_LOCKED, $key => self::product_body_message()];
    }

    public function register_routes() {
        $ns = 'rankforge/v1';
        $auth = function () { return current_user_can('edit_posts'); };
        // Stronger gate for credit-spending generation NOT tied to editing a
        // specific post (site-wide local SEO, topic briefs): require an
        // editor-level capability so low-trust authors/contributors can't drain
        // shared account AI credits. Relax to $auth if authors should generate.
        $auth_manage = function () { return current_user_can('edit_others_posts'); };
        // Administrator gate for site-wide, non-post-scoped reads whose data is
        // only surfaced on manage_options admin pages (e.g. the dashboard
        // aggregate). Keeps low-trust editors from harvesting site-wide stats
        // via REST that the admin UI itself hides from them.
        $admin = function () { return current_user_can('manage_options'); };
        // `again`: the person asked for a new attempt (a "… again" button). The mark of a fix done, or the kept answer of a
        // request already answered, is passed over: the AI is asked and the request is charged as usual. /fix/bulk takes
        // no such argument: a repeated batch is always a repeat after a lost answer.
        $again = ['again' => ['type' => 'boolean', 'default' => false, 'sanitize_callback' => 'rest_sanitize_boolean']];

        register_rest_route($ns, '/analyze/(?P<post_id>\d+)', ['methods' => 'GET', 'callback' => [$this, 'analyze'], 'permission_callback' => $auth]);
        register_rest_route($ns, '/score/(?P<post_id>\d+)', ['methods' => 'GET', 'callback' => [$this, 'score'], 'permission_callback' => $auth]);
        register_rest_route($ns, '/meta/generate', ['methods' => 'POST', 'callback' => [$this, 'generate_meta'], 'permission_callback' => $auth, 'args' => $again]);
        // drawer preview + apply for AI meta fixes. The /meta/preview
        // endpoint spends credits to generate an AI suggestion but does NOT
        // persist it — the drawer shows it for the user to review/edit.
        // /meta/apply persists whatever text the user confirmed.
        register_rest_route($ns, '/meta/preview', ['methods' => 'POST', 'callback' => [$this, 'preview_meta'], 'permission_callback' => $auth, 'args' => $again]);
        register_rest_route($ns, '/meta/apply', ['methods' => 'POST', 'callback' => [$this, 'apply_meta'], 'permission_callback' => $auth]);
        register_rest_route($ns, '/links/suggest/(?P<post_id>\d+)', ['methods' => 'GET', 'callback' => [$this, 'suggest_links'], 'permission_callback' => $auth]);
        register_rest_route($ns, '/schema/(?P<post_id>\d+)', ['methods' => 'GET', 'callback' => [$this, 'get_schema'], 'permission_callback' => $auth]);
        register_rest_route($ns, '/dashboard', ['methods' => 'GET', 'callback' => [$this, 'dashboard'], 'permission_callback' => $admin]);
        // The posts the site-wide analysis walks (Dashboard card and Settings → Automation). Administrator-only like
        // /dashboard: the analysis is started from pages only administrators see.
        // One page of IDs per call, read by key: ?after=<last ID seen> gives the next IDs, "next_after" is the key for the
        // page after it, an empty page ends the walk. ?missing=1 narrows the list to the posts that have no analysis yet.
        $whole_number = static function ($value) {
            return (is_int($value) || is_string($value)) && 1 === preg_match('/^\d+\z/', (string) $value);
        };
        $zero_or_one = static function ($value) {
            return (is_int($value) || is_string($value)) && in_array((string) $value, ['0', '1'], true);
        };
        register_rest_route($ns, '/analyze-queue', [
            'methods'             => 'GET',
            'callback'            => [$this, 'analysis_queue'],
            'permission_callback' => $admin,
            'args'                => [
                'after'   => ['type' => 'integer', 'default' => 0, 'validate_callback' => $whole_number, 'sanitize_callback' => 'absint'],
                'missing' => ['type' => 'integer', 'default' => 0, 'validate_callback' => $zero_or_one, 'sanitize_callback' => 'absint'],
            ],
        ]);
        register_rest_route($ns, '/fix/(?P<post_id>\d+)', ['methods' => 'POST', 'callback' => [$this, 'fix_issue'], 'permission_callback' => $auth, 'args' => $again]);
        register_rest_route($ns, '/fix/bulk', ['methods' => 'POST', 'callback' => [$this, 'fix_issue_bulk'], 'permission_callback' => $auth]);
        // v3: drawer support for non-meta fixes (thin_content,
        // duplicate_titles, no_internal_links, etc.). Two-phase: preview
        // generates AI rewrite without saving (spends credits), apply
        // persists the user-reviewed value.
        register_rest_route($ns, '/fix/preview', ['methods' => 'POST', 'callback' => [$this, 'preview_fix'], 'permission_callback' => $auth, 'args' => $again]);
        register_rest_route($ns, '/fix/apply',   ['methods' => 'POST', 'callback' => [$this, 'apply_fix'],   'permission_callback' => $auth]);
        register_rest_route($ns, '/links/auto-insert/(?P<post_id>\d+)', ['methods' => 'POST', 'callback' => [$this, 'auto_insert_links'], 'permission_callback' => $auth]);
        register_rest_route($ns, '/ai-readiness/(?P<post_id>\d+)', ['methods' => 'GET', 'callback' => [$this, 'ai_readiness'], 'permission_callback' => $auth, 'args' => $again]);
        register_rest_route($ns, '/brief/generate', ['methods' => 'POST', 'callback' => [$this, 'generate_brief'], 'permission_callback' => $auth_manage]);
        // brief history — per-user persisted briefs so users can revisit
        // paid-for results without re-generating. Free to read.
        register_rest_route($ns, '/brief/history', ['methods' => 'GET', 'callback' => [$this, 'list_briefs'], 'permission_callback' => $auth]);
        // fix: ids come from `substr(wp_generate_uuid4, 0, 12)` which
        // keeps the first UUID hyphen (`xxxxxxxx-xxx`). Regex must allow `-`
        // or the route 404s on every View/Delete click.
        register_rest_route($ns, '/brief/history/(?P<id>[a-z0-9\-]+)', [
            'methods' => 'GET',
            'callback' => [$this, 'get_brief'],
            'permission_callback' => $auth,
        ]);
        register_rest_route($ns, '/brief/history/(?P<id>[a-z0-9\-]+)', [
            'methods' => 'DELETE',
            'callback' => [$this, 'delete_brief'],
            'permission_callback' => $auth,
        ]);
        register_rest_route($ns, '/local/generate', ['methods' => 'POST', 'callback' => [$this, 'generate_local_seo'], 'permission_callback' => $auth_manage, 'args' => $again]);
        register_rest_route($ns, '/links/broken/(?P<post_id>\d+)', ['methods' => 'GET', 'callback' => [$this, 'check_broken_links'], 'permission_callback' => $auth]);
        register_rest_route($ns, '/schema/detect/(?P<post_id>\d+)', ['methods' => 'POST', 'callback' => [$this, 'detect_schema'], 'permission_callback' => $auth]);
        register_rest_route($ns, '/optimize/(?P<post_id>\d+)', ['methods' => 'POST', 'callback' => [$this, 'optimize_content'], 'permission_callback' => $auth]);
        register_rest_route($ns, '/optimize/apply/(?P<post_id>\d+)', ['methods' => 'POST', 'callback' => [$this, 'apply_optimization'], 'permission_callback' => $auth]);
    }

    public function analyze($req) {
        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        $result = RANKFORGE_Analyzer::instance()->analyze($post_id);
        return rest_ensure_response($result);
    }

    public function score($req) {
        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        $cached = RANKFORGE_Analyzer::instance()->get_cached($post_id);
        return rest_ensure_response(['score' => $cached ? (int) $cached->score : 0]);
    }

    public function generate_meta($req) {
        // SF-QA-001: PRO gate — must come before the AI-configured check.
        if ($err = self::require_ai_pro()) return $err;

        $params = $req->get_json_params();
        $post_id = (int) ($params['post_id'] ?? $req->get_param('post_id') ?? 0);
        // Optional: 'title' | 'description' | 'both' (default 'both' for back-compat).
        // The metabox per-field "AI" buttons should pass the matching type so
        // they cost 1 credit instead of 2 (skipping the unrequested half).
        $type = $params['type'] ?? $req->get_param('type') ?? 'both';
        // When a Fix button drives this, it passes the issue message so a
        // title-quality fix (add a number / power word / keyword near start)
        // can do a targeted rewrite instead of a generic regeneration.
        $issue = isset($params['issue']) ? (string) $params['issue'] : '';

        if ($err = self::require_can_edit_post($post_id)) return $err;

        // A request answered before, whose answer the browser may have lost: each field the AI answered for it is given again
        // (no AI call, no charge) while the post is in the state that answer left; a field it did not answer is asked.
        $asked       = [(string) $type, $issue];
        $kept        = self::wants_again($req) ? null : self::answer_kept('meta_generate', $post_id, $asked);
        $kept_fields = $kept ? $kept['a'] : [];
        $bought      = false; // whether the AI is asked anything this time

        $title = null;
        $description = null;
        $keyword = null;
        // The fields the AI was asked for and did not answer: they keep their stored value (the plain text of the post is
        // not written over it as if the AI had made it) and the answer says so.
        $no_answer = [];
        // A connection or credits failure of the description after the title was answered (type=both): the title is paid
        // for, so it is saved and kept first, and the failure is the answer after that (with the title, for the screen). The
        // repeat then asks the description only.
        $stop = null;

        if ($type === 'title' || $type === 'both') {
            if (self::kept_field($kept_fields, 'title') !== null) {
                $title = self::kept_field($kept_fields, 'title');
            } elseif ($type === 'title' && $issue !== '' && preg_match('/add a number|power or emotional|near the start/i', $issue)) {
                $bought = true;
                $title  = $this->rewrite_strong_title($post_id);
            } else {
                $bought = true;
                $title  = RANKFORGE_Meta_Generator::instance()->generate_title($post_id, true);
            }
            if (is_wp_error($title)) {
                // A connection or credits failure is the person's to act on; any other failure reads as "no title".
                if ($answer = self::ai_error_response($title)) return rest_ensure_response($answer);
                if ($title->get_error_code() === self::AI_NO_ANSWER) $no_answer[] = 'title';
                $title = null;
            }
        }

        if ($type === 'description' || $type === 'both') {
            if (self::kept_field($kept_fields, 'description') !== null) {
                $description = self::kept_field($kept_fields, 'description');
            } else {
                $bought      = true;
                $description = RANKFORGE_Meta_Generator::instance()->generate_description($post_id, true);
            }
            if (is_wp_error($description)) {
                if ($answer = self::ai_error_response($description)) {
                    if (!is_string($title) || $title === '') return rest_ensure_response($answer);
                    $stop = $answer;
                } elseif ($description->get_error_code() === self::AI_NO_ANSWER) {
                    $no_answer[] = 'description';
                }
                $description = null;
            }
        }

        if ($type === 'keyword' && self::kept_field($kept_fields, 'keyword') !== null) {
            $keyword = self::kept_field($kept_fields, 'keyword');
        } elseif ($type === 'keyword') {
            $bought = true;
            // Only the keyword path needs the AI service; title and description
            // are served by the Free meta generator either way.
            if ( ! class_exists( 'RANKFORGE_Forge_API' ) ) return self::missing_ai_service_error();
            $post = get_post($post_id);
            if (!$post) {
                return new WP_Error('no_post', 'Post not found', ['status' => 404]);
            }
            $source  = self::ai_source_content($post);
            $content = wp_strip_all_tags(apply_filters('the_content', $source)); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- intentional ACF/WPML/core compatibility
            if (trim($content) === '') $content = wp_strip_all_tags($source);
            $content = mb_substr($content, 0, 4000);

            if (!class_exists('RANKFORGE_Scorer')) {
                require_once __DIR__ . '/class-seo-scorer.php';
            }

            // The focus keyword must be built from words that actually appear in
            // the article — otherwise the rule-based "keyword in content / first
            // paragraph" checks can never pass and the generated keyword does
            // nothing for the score. Ask the model for a content-grounded phrase,
            // then enforce it: if the model strays, derive the keyword from the
            // article's own most frequent meaningful words.
            // Dedicated generate_keyword action: real role:system + server-side
            // content-grounding validation (every keyword word must be in the
            // article). Plugin-side grounding/density guards below stay as a net.
            $resp = RANKFORGE_Forge_API::instance()->ai_generate_keyword($content);
            if (is_wp_error($resp)) {
                if ($answer = self::ai_error_response($resp)) return rest_ensure_response($answer);
                return rest_ensure_response(['title' => null, 'description' => null, 'keyword' => null, 'error' => $resp->get_error_message()]);
            }
            $kw = is_array($resp) ? ($resp['result'] ?? '') : (string) $resp;
            $keyword = trim(wp_strip_all_tags((string) $kw));
            $keyword = trim($keyword, " \t\n\r\0\x0B\"'«»“”‘’.?!,:;()[]{}");

            // Enforce content-grounding: if the model returned nothing or used
            // words not in the article, fall back to the article's top words so
            // the keyword always passes the in-content check.
            if ($keyword === '' || !RANKFORGE_Scorer::keyword_present($keyword, $content)) {
                $derived = self::derive_keyword_from_content($content);
                if ($derived !== '') $keyword = $derived;
            }

            // Density consistency: a keyword we *generate* must satisfy our own
            // density rule (0.5–3%). Otherwise we burn a credit and then flag it
            // "density low/too high" — telling the user the keyword we sold them
            // is bad. If the chosen phrase falls outside the band, prefer the
            // content-derived keyword when it lands in band.
            $wc = RANKFORGE_Scorer::word_count($content);
            $in_band = function ($kw) use ($content, $wc) {
                $d = RANKFORGE_Scorer::keyword_density($kw, $content, $wc);
                return ($d >= 0.5 && $d <= 3.0);
            };
            if ($keyword === '' || !$in_band($keyword)) {
                $derived = self::derive_keyword_from_content($content, $wc);
                if ($derived !== '' && ($in_band($derived) || $keyword === '')) {
                    $keyword = $derived;
                }
            }
        }

        // a paid keyword+title+description generation must not
        // immediately re-trip "Focus keyword not in title/description". When the
        // generator couldn't fit the keyword (it returns success:false and we fell
        // back to a keyword-less title) — or any path left the keyword out —
        // weave it in deterministically so the very next analyze shows those
        // checks passing. No-op when the keyword is already present (AI-success
        // case) or when no focus keyword is set on the post.
        $kw_for_meta = trim((string) get_post_meta($post_id, '_rankforge_focus_keyword', true));
        if ($kw_for_meta !== '') {
            if (is_string($title) && $title !== '') {
                $title = RANKFORGE_Meta_Generator::ensure_keyword_in_title($title, $kw_for_meta);
            }
            if (is_string($description) && $description !== '') {
                $description = RANKFORGE_Meta_Generator::ensure_keyword_in_description($description, $kw_for_meta);
            }
        }

        // persist generated values to post meta immediately so they
        // survive actions that trigger a page reload (Auto-Link, Fix,
        // switching tabs, etc.) without the user having to hit "Update" on
        // the post first. Previously we only returned the strings and the
        // metabox filled the inputs client-side — on reload they were gone
        // and users blamed Auto-Link for "wiping" the SEO meta.
        $meta_changed = false;
        if ( is_string( $title ) && $title !== '' ) {
            update_post_meta( $post_id, '_rankforge_meta_title', sanitize_text_field( $title ) );
            $meta_changed = true;
        }
        if ( is_string( $description ) && $description !== '' ) {
            update_post_meta( $post_id, '_rankforge_meta_description', sanitize_textarea_field( $description ) );
            $meta_changed = true;
        }
        if ( is_string( $keyword ) && $keyword !== '' ) {
            update_post_meta( $post_id, '_rankforge_focus_keyword', sanitize_text_field( $keyword ) );
            $meta_changed = true;
        }

        // Recompute the cached SEO analysis so issues like "Focus keyword not
        // in title/description" disappear on reload. Otherwise the metabox
        // reads stale issues from wp_rankforge_analysis and the user keeps
        // seeing the same Fix target after clicking Fix. Run WITHOUT AI to
        // avoid burning a credit on every metadata edit — the rule-based
        // analyzer evaluates the exact conditions that produce those issues.
        if ( $meta_changed ) {
            RANKFORGE_Analyzer::instance()->analyze( $post_id, false );
        }

        // What the AI answered (with what was given again from before) is kept for a repeat, with the post as it is now; a
        // request answered wholly from what was kept says so, and keeps its first time.
        $answered = array_filter(['title' => $title, 'description' => $description, 'keyword' => $keyword], function ($v) { return is_string($v) && $v !== ''; });
        if ($bought && $answered) {
            self::keep_answer('meta_generate', $post_id, $asked, $answered);
        }

        $out = [
            'title' => $title,
            'description' => $description,
            'keyword' => $keyword,
        ];
        if ($stop) {
            // The title is saved and kept above; the person acts on the failure, and the repeat buys the description only.
            return rest_ensure_response(array_merge($stop, $out));
        }
        if (!$bought && $kept) {
            $out = array_merge($out, self::replayed_fields($kept['t']));
        }
        if ($no_answer) {
            // What the AI did answer is saved and returned above; the answer says what it did not, and the screen says it too.
            $out = array_merge([
                'success' => false,
                'error'   => 'ai_no_answer',
                'message' => self::ai_no_answer_message($no_answer),
            ], $out);
        }
        return rest_ensure_response($out);
    }

    /** The answer of /meta/preview when the AI was asked and did not answer: a failure in words about the AI, no suggestion. */
    private static function preview_no_answer($field) {
        return [
            'success' => false,
            'error'   => 'ai_no_answer',
            'message' => self::ai_no_answer_message([$field]),
        ];
    }

    /** What the screen is told when the AI did not answer for the given fields ('title', 'description'). */
    private static function ai_no_answer_message(array $fields) {
        if (in_array('title', $fields, true) && in_array('description', $fields, true)) {
            return __('The AI did not answer, so the SEO title and the meta description were left as they were. Try again in a moment.', 'rank-forge');
        }
        if (in_array('title', $fields, true)) {
            return __('The AI did not answer, so the SEO title was left as it was. Try again in a moment.', 'rank-forge');
        }
        return __('The AI did not answer, so the meta description was left as it was. Try again in a moment.', 'rank-forge');
    }

    /**
 * Build a focus keyword from an article's own most frequent meaningful
 * words. Used as the grounded fallback when the AI keyword isn't present
 * in the content (#4) — the returned words are guaranteed to appear in the
 * text, so the rule-based in-content / first-paragraph checks pass.
 */
    private static function derive_keyword_from_content($content, $word_count = null) {
        $text = mb_strtolower(wp_strip_all_tags((string) $content));
        preg_match_all('/[\p{L}]{4,}/u', $text, $m);
        $words = $m[0] ?? [];
        if (!$words) return '';
        if (!class_exists('RANKFORGE_Scorer')) require_once __DIR__ . '/class-seo-scorer.php';
        $wc = ($word_count === null) ? RANKFORGE_Scorer::word_count($content) : (int) $word_count;
        static $stop = null;
        if ($stop === null) {
            $stop = array_flip(['this','that','with','from','your','their','about','have','will','what','when','which','there','these','those','they','them','then','than','into','over','under','also','because','while','being','been','were','does','done','some','such','only','very','just','more','most','much','many','each','every','other','another','should','would','could','after','before','still','even','make','makes','made','here','where','whom','onto','upon','like']);
        }
        $freq = [];
        foreach ($words as $w) {
            if (isset($stop[$w])) continue;
            $freq[$w] = ($freq[$w] ?? 0) + 1;
        }
        if (!$freq) return '';
        arsort($freq);
        // Prefer words that are NOT over-dense on their own (≤3%), so the pair
        // we build stays inside our 0.5–3% band instead of tripping "too high".
        // Fall back to the raw top words if filtering leaves too few (short post).
        $in_range = [];
        if ($wc > 0) {
            foreach ($freq as $w => $cnt) {
                if (($cnt / $wc) * 100 <= 3.0) $in_range[] = $w;
            }
        }
        $pick = (count($in_range) >= 2) ? $in_range : array_keys($freq);
        // Top-2 form a natural focus keyword whose density is capped by the
        // rarer word — landing in-band in any real article.
        return implode(' ', array_slice($pick, 0, 2));
    }

    /**
 * Targeted "strong title" rewrite for title-quality fixes (add a number /
 * power word / keyword near the start). A precise ai_custom prompt so the
 * result reliably satisfies those checks, unlike a generic regeneration.
 */
    private function rewrite_strong_title($post_id) {
        // Caller already reads null as "no suggestion", so no service = no rewrite.
        if ( ! class_exists( 'RANKFORGE_Forge_API' ) ) return null;
        $post = get_post($post_id);
        if (!$post) return null;
        $keyword = trim((string) get_post_meta($post_id, '_rankforge_focus_keyword', true));
        $content = mb_substr(wp_strip_all_tags((string) apply_filters('the_content', $post->post_content)), 0, 800); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- intentional ACF/WPML/core compatibility

        // Dedicated generate_title with style=strong: real role:system + a
        // validator that enforces 50-60 chars, the keyword, a number and no
        // ellipsis (retried server-side). No client-side truncation.
        $resp = RANKFORGE_Forge_API::instance()->ai_generate_title($post->post_title, $content, $keyword, '', 'strong');
        if (is_wp_error($resp)) return $resp;
        if (empty($resp['success']) || empty($resp['result'])) return null;
        $t = is_array($resp['result']) ? '' : (string) $resp['result'];
        $t = RANKFORGE_Meta_Generator::sanitize_meta_text($t);
        return $t !== '' ? $t : null;
    }

    /**
 * Expand the post content to ~600+ words for the content-length fix. Adds
 * depth while preserving the existing text, facts, structure and language.
 * Returns expanded HTML (NOT persisted — the drawer previews it first).
 */
    private function expand_content_suggestion($post_id) {
        if ( ! class_exists( 'RANKFORGE_Forge_API' ) ) return self::missing_ai_service_error();
        $post = get_post($post_id);
        if (!$post) return new WP_Error('no_post', 'Post not found');
        $current = (string) $post->post_content;
        if (trim(wp_strip_all_tags($current)) === '') {
            return new WP_Error('no_content', __('There is no editable content to expand.', 'rank-forge'));
        }
        $keyword = trim((string) get_post_meta($post_id, '_rankforge_focus_keyword', true));

        // Dedicated expand_content action (real role:system + server-side
        // word-count validation/retry, ≥600). The plugin still splits long
        // paragraphs and enforces readability on the result below.
        $resp = RANKFORGE_Forge_API::instance()->ai_expand_content($current, $keyword);
        if (is_wp_error($resp)) return $resp;
        $out = is_array($resp) ? ($resp['result'] ?? '') : (string) $resp;
        $out = trim((string) $out);
        $out = preg_replace('/^```html?\s*/i', '', $out);
        $out = preg_replace('/\s*```$/', '', $out);
        // Guarantee our own "no paragraph over 150 words" rule even if the model
        // ignores the instruction — otherwise we charge a credit to expand and
        // then immediately flag the result for long paragraphs.
        $out = self::split_long_paragraphs(trim($out));
        // And enforce our readability rules (Flesch / sentence length / passive)
        // so the expansion can't trip "hard to read" the moment it lands.
        return $this->enforce_readability($out, $post_id);
    }

    /**
 * Make AI-generated content obey our readability rules. The expand prompt is
 * strict, but Flesch/sentence/passive aren't deterministic, so if the output
 * still fails for an English post we run ONE corrective "simplify" pass and
 * keep it only when it actually improves Flesch (never regress). Non-English
 * posts auto-pass these checks in the scorer, so we skip the extra call.
 */
    private function enforce_readability($html, $post_id) {
        if (trim((string) $html) === '') return $html;
        // No simplify pass available — keep the text we already have.
        if ( ! class_exists( 'RANKFORGE_Forge_API' ) ) return $html;
        if (!class_exists('RANKFORGE_Scorer')) require_once __DIR__ . '/class-seo-scorer.php';
        $post = get_post($post_id);
        $is_english = (class_exists('RANKFORGE_Analyzer') && $post) ? RANKFORGE_Analyzer::is_english_post($post) : true;
        if (!$is_english) return $html;
        $s = RANKFORGE_Scorer::readability_stats($html, true);
        $fails = (($s['flesch'] !== null && $s['flesch'] < 50) || $s['avg_sentence'] > 20 || $s['passive_pct'] > 10);
        if (!$fails) return $html;

        $resp = RANKFORGE_Forge_API::instance()->ai_simplify_content($html, $is_english);
        if (is_wp_error($resp)) return $html; // keep the first version on error
        $simpler = is_array($resp) ? ($resp['result'] ?? '') : (string) $resp;
        $simpler = trim((string) $simpler);
        $simpler = preg_replace('/^```html?\s*/i', '', $simpler);
        $simpler = preg_replace('/\s*```$/', '', $simpler);
        $simpler = self::split_long_paragraphs(trim($simpler));
        if ($simpler === '') return $html;
        // Accept only if Flesch genuinely improved — never hand back worse text.
        $after = RANKFORGE_Scorer::readability_stats($simpler, true);
        return (($after['flesch'] ?? 0) >= ($s['flesch'] ?? 0)) ? $simpler : $html;
    }

    /**
 * Guarantee AI-expanded prose obeys our "no paragraph over 150 words" rule
 * (RANKFORGE_Scorer short_paragraphs): split any oversize <p> into several
 * at sentence boundaries. We require whitespace AFTER the sentence
 * punctuation so URLs ("site.com"), decimals ("3.5") and abbreviations
 * aren't split. A single >150-word run-on sentence (no safe split point)
 * is left intact rather than mangled.
 */
    private static function split_long_paragraphs($html, $max = 150, $target = 110) {
        if (!class_exists('RANKFORGE_Scorer')) {
            require_once __DIR__ . '/class-seo-scorer.php';
        }
        return preg_replace_callback('/<p\b([^>]*)>(.*?)<\/p>/is', function ($m) use ($max, $target) {
            $attrs = $m[1];
            $inner = trim($m[2]);
            $plain = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($inner)));
            if (RANKFORGE_Scorer::word_count($plain) <= $max) return $m[0];
            $sentences = preg_split('/(?<=[.!?…。！？])\s+/u', $inner, -1, PREG_SPLIT_NO_EMPTY);
            if (count($sentences) < 2) return $m[0]; // one giant sentence — don't mangle
            $chunks = [];
            $buf = '';
            $buf_words = 0;
            foreach ($sentences as $s) {
                $w = RANKFORGE_Scorer::word_count(wp_strip_all_tags($s));
                if ($buf !== '' && $buf_words + $w > $target) {
                    $chunks[] = $buf;
                    $buf = $s; $buf_words = $w;
                } else {
                    $buf = ($buf === '') ? $s : $buf . ' ' . $s;
                    $buf_words += $w;
                }
            }
            if ($buf !== '') $chunks[] = $buf;
            $out = '';
            foreach ($chunks as $c) $out .= '<p' . $attrs . '>' . trim($c) . '</p>';
            return $out;
        }, $html);
    }

    /**
 * split blank-line-delimited (classic-editor / plain-text)
 * paragraphs over 150 words at sentence boundaries. `split_long_paragraphs`
 * above only touches `<p>`-wrapped blocks (Gutenberg / AI HTML), but
 * RANKFORGE_Scorer counts paragraphs split on `</p>`, `<br><br>` AND `\n\n`,
 * so a classic-editor post with a giant `\n\n`-delimited paragraph would
 * otherwise never get fixed. Blocks already containing `<p>` are left for
 * the `<p>` pass. A single >150-word run-on sentence (no safe split point)
 * is left intact rather than mangled.
 */
    private static function split_long_paragraphs_textblocks($content, $max = 150, $target = 110) {
        if (!class_exists('RANKFORGE_Scorer')) {
            require_once __DIR__ . '/class-seo-scorer.php';
        }
        $blocks = preg_split('/\n{2,}/', (string) $content);
        if (!$blocks || count($blocks) < 1) return $content;
        $changed = false;
        $out = [];
        foreach ($blocks as $block) {
            if (stripos($block, '<p') !== false) { $out[] = $block; continue; } // handled by <p> pass
            $plain = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($block)));
            if (RANKFORGE_Scorer::word_count($plain) <= $max) { $out[] = $block; continue; }
            $sentences = preg_split('/(?<=[.!?…。！？])\s+/u', trim($block), -1, PREG_SPLIT_NO_EMPTY);
            if (count($sentences) < 2) { $out[] = $block; continue; } // one giant sentence — don't mangle
            $buf = ''; $bw = 0; $chunks = [];
            foreach ($sentences as $s) {
                $w = RANKFORGE_Scorer::word_count(wp_strip_all_tags($s));
                if ($buf !== '' && $bw + $w > $target) { $chunks[] = $buf; $buf = $s; $bw = $w; }
                else { $buf = ($buf === '') ? $s : $buf . ' ' . $s; $bw += $w; }
            }
            if ($buf !== '') $chunks[] = $buf;
            if (count($chunks) > 1) { $changed = true; $out[] = implode("\n\n", $chunks); }
            else { $out[] = $block; }
        }
        return $changed ? implode("\n\n", $out) : $content;
    }

    /** Run both paragraph-split passes (<p>-wrapped + blank-line-delimited). */
    private static function split_paragraphs_content($content) {
        $content = (string) $content;
        $out = self::split_long_paragraphs($content);
        $out = self::split_long_paragraphs_textblocks($out);
        return $out;
    }

    /**
 * deterministic "break up long paragraphs" fix — no AI, no credits.
 * Returns the reformatted content (NOT persisted — the drawer previews it
 * first), or a WP_Error when there's nothing to split.
 */
    private function split_paragraphs_suggestion($post_id) {
        $post = get_post($post_id);
        if (!$post) return new WP_Error('no_post', 'Post not found');
        $current = (string) $post->post_content;
        if (trim(wp_strip_all_tags($current)) === '') {
            return new WP_Error('no_content', __('There is no editable content to reformat.', 'rank-forge'));
        }
        $split = self::split_paragraphs_content($current);
        if ($split === $current || trim($split) === '') {
            return new WP_Error('no_change', __('No paragraph over 150 words could be split automatically — the long passage is a single run-on sentence. Split it manually at a sentence boundary.', 'rank-forge'));
        }
        return $split;
    }

    /**
 * Build a table of contents from the post's H2–H4 headings: add anchor IDs
 * to headings that lack one and prepend a linked <nav>. Deterministic — no
 * AI, no credits. Returns the full content with the ToC (NOT persisted).
 */
    private function insert_toc_suggestion($post_id) {
        $post = get_post($post_id);
        if (!$post) return new WP_Error('no_post', 'Post not found');
        $html = (string) $post->post_content;
        if (!preg_match_all('/<h([2-4])([^>]*)>(.*?)<\/h\1>/is', $html, $m, PREG_SET_ORDER) || count($m) < 2) {
            return new WP_Error('no_headings', __('Add at least two H2/H3 headings first — a table of contents links to them.', 'rank-forge'));
        }
        $new_html = $html;
        $items = '';
        $used = [];
        foreach ($m as $h) {
            $level = (int) $h[1];
            $attrs = $h[2];
            $text  = trim(wp_strip_all_tags($h[3]));
            if ($text === '') continue;
            if (preg_match('/id=["\']([^"\']+)["\']/i', $attrs, $idm)) {
                $id = $idm[1];
            } else {
                $id = sanitize_title($text) ?: 'section';
                $base = $id; $i = 2; while (isset($used[$id])) { $id = $base . '-' . $i; $i++; }
                $withId = '<h' . $level . $attrs . ' id="' . esc_attr($id) . '">' . $h[3] . '</h' . $level . '>';
                $pos = strpos($new_html, $h[0]);
                if ($pos !== false) $new_html = substr_replace($new_html, $withId, $pos, strlen($h[0]));
            }
            $used[$id] = true;
            $cls = $level >= 3 ? ' class="sf-toc-sub"' : '';
            $items .= '<li' . $cls . '><a href="#' . esc_attr($id) . '">' . esc_html($text) . '</a></li>';
        }
        if ($items === '') return new WP_Error('no_headings', __('No usable headings found.', 'rank-forge'));
        $toc = '<nav class="rankforge-toc" aria-label="' . esc_attr__('Table of contents', 'rank-forge') . '">'
             . '<strong>' . esc_html__('Table of contents', 'rank-forge') . '</strong><ul>' . $items . '</ul></nav>' . "\n\n";
        return $toc . $new_html;
    }

    /**
 * Add 1–3 external links to authoritative sources. AI, but constrained to
 * real well-known domains and to changing nothing but the added <a> tags;
 * the drawer previews it so the user can verify the URLs before saving.
 */
    private function add_external_links_suggestion($post_id) {
        if ( ! class_exists( 'RANKFORGE_Forge_API' ) ) return self::missing_ai_service_error();
        $post = get_post($post_id);
        if (!$post) return new WP_Error('no_post', 'Post not found');
        $current = (string) $post->post_content;
        if (trim(wp_strip_all_tags($current)) === '') {
            return new WP_Error('no_content', __('There is no content to add links to.', 'rank-forge'));
        }
        $resp = RANKFORGE_Forge_API::instance()->ai_add_external_links($current);
        if (is_wp_error($resp)) return $resp;
        $out = is_array($resp) ? ($resp['result'] ?? '') : (string) $resp;
        $out = trim((string) $out);
        $out = preg_replace('/^```html?\s*/i', '', $out);
        $out = preg_replace('/\s*```$/', '', $out);
        return trim($out);
    }

    /**
 * Put the focus keyword into ONE subheading. Rather than rewrite the whole
 * article (which risks dropping links/content — the way a generic rewrite
 * can), we target a single H2–H4 that lacks the keyword, ask the model to
 * rewrite just that heading text, and splice it back so everything else
 * stays byte-for-byte. Guarantees our own "keyword in subheadings" check
 * passes via a deterministic fallback if the model strays. Returns the full
 * content (NOT persisted — the drawer previews it first).
 */
    private function add_keyword_to_subheading_suggestion($post_id) {
        if ( ! class_exists( 'RANKFORGE_Forge_API' ) ) return self::missing_ai_service_error();
        $post = get_post($post_id);
        if (!$post) return new WP_Error('no_post', 'Post not found');
        if (!class_exists('RANKFORGE_Scorer')) require_once __DIR__ . '/class-seo-scorer.php';
        $keyword = trim((string) get_post_meta($post_id, '_rankforge_focus_keyword', true));
        if ($keyword === '') {
            return new WP_Error('no_keyword', __('Set a focus keyword first — then we can work it into a subheading.', 'rank-forge'));
        }
        $html = (string) $post->post_content;
        if (!preg_match_all('/<h([2-4])([^>]*)>(.*?)<\/h\1>/is', $html, $m, PREG_SET_ORDER)) {
            return new WP_Error('no_headings', __('Add an H2 or H3 subheading first — then we can add the keyword to it.', 'rank-forge'));
        }
        // Pick the first subheading that doesn't already contain the keyword.
        $target = null;
        foreach ($m as $h) {
            $text = trim(wp_strip_all_tags($h[3]));
            if ($text !== '' && !RANKFORGE_Scorer::keyword_present($keyword, $text)) { $target = $h; break; }
        }
        if ($target === null) {
            return new WP_Error('already_present', __('A subheading already contains the focus keyword.', 'rank-forge'));
        }
        $orig_text = trim(wp_strip_all_tags($target[3]));

        $resp = RANKFORGE_Forge_API::instance()->ai_keyword_in_subheading($keyword, $orig_text);
        if (is_wp_error($resp)) return $resp;
        $new_text = is_array($resp) ? ($resp['result'] ?? '') : (string) $resp;
        $new_text = trim(wp_strip_all_tags((string) $new_text));
        $new_text = trim($new_text, " \t\n\r\0\x0B\"'«»“”‘’");

        // Guarantee our own rule: the new heading MUST contain the keyword. If
        // the model failed, fall back to a deterministic, readable insertion.
        if ($new_text === '' || !RANKFORGE_Scorer::keyword_present($keyword, $new_text)) {
            $kw_disp = function_exists('mb_convert_case') ? mb_convert_case($keyword, MB_CASE_TITLE, 'UTF-8') : ucwords($keyword);
            $new_text = $orig_text !== '' ? ($kw_disp . ': ' . $orig_text) : $kw_disp;
        }

        // Splice the new heading back, preserving level + attributes; replace
        // only the FIRST occurrence of this exact heading so nothing else moves.
        $new_heading = '<h' . $target[1] . $target[2] . '>' . esc_html($new_text) . '</h' . $target[1] . '>';
        $pos = strpos($html, $target[0]);
        if ($pos === false) return new WP_Error('not_found', __('Could not locate the subheading to update.', 'rank-forge'));
        return substr_replace($html, $new_heading, $pos, strlen($target[0]));
    }

    public function suggest_links($req) {
        // SF-QA-001: PRO gate. The suggestions come from the add-on's class, whose first
        // move is the paid AI call; a direct GET on a site with an Avakode account
        // connected and the lock closed would otherwise spend the account's credits.
        // The keyword fallback in that class is the add-on's own 'internal_links'
        // feature, enabled and disabled together with 'ai_features' by its loader, so a
        // closed lock closes it as well; no screen calls this route.
        if ($err = self::require_ai_pro()) return $err;

        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        // RANKFORGE_Internal_Links lives in the Pro add-on (post-split).
        // On Free-only sites return a clean "feature not available" signal
        // instead of fataling.
        if (!class_exists('RANKFORGE_Internal_Links')) {
            return new WP_Error(
                'feature_not_available',
                __('Internal Links requires the Rank Forge Pro add-on.', 'rank-forge'),
                ['status' => 404]
            );
        }
        // The class_exists guard above is the gate — RANKFORGE_Internal_Links
        // ships only in the Pro add-on, so nothing bundled here is withheld.
        return rest_ensure_response(RANKFORGE_Internal_Links::instance()->suggest($post_id));
    }

    public function get_schema($req) {
        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        $type = get_post_meta($post_id, '_rankforge_schema_type', true) ?: RANKFORGE_Schema::instance()->auto_detect_type($post_id);
        return rest_ensure_response(RANKFORGE_Schema::instance()->generate($post_id, $type));
    }

    public function dashboard($req) {
        return rest_ensure_response(RANKFORGE_Dashboard::instance()->get_stats());
    }

    /** IDs one page of the site-wide analysis queue carries; admin.js asks for the next page until one comes back empty. */
    const ANALYSIS_QUEUE_PAGE = 1000;

    /**
 * One page of the posts the site-wide analysis goes through: the published
 * posts of every type the analyzer works on (RANKFORGE_Analyzer::
 * is_analyzable_post_type, so a product or any other public CPT is in,
 * attachments and menu items are out), by ID, ANALYSIS_QUEUE_PAGE at a time.
 *
 * The list is read by key, not by position: `after` is the last ID the script
 * has seen and the page holds the IDs above it, so a post published or deleted
 * while the run is going can neither repeat an ID nor hide the next one (a
 * numeric offset did both). `next_after` is the key for the following page (the
 * last ID of this one; `after` itself on an empty page), and an empty `ids` ends
 * the walk. `total` is the size of the whole list. `missing=1` keeps only the
 * posts without a stored analysis ("Analyze the remaining"; the very set the
 * card counts as M minus N), and then `first` names the first post of the page
 * with the link to its editor (null when there is none to give), which the card
 * offers when that post cannot be analysed.
 *
 * The list comes from here rather than from the public /wp/v2/posts route
 * because that one is hard to address from the browser on a site in a
 * sub-directory or on plain permalinks, covers posts only, and is capped at 100
 * per page.
 *
 * @return WP_REST_Response Body: {ids:int, total:int, next_after:int, first:array{id:int,url:?string}|null}.
 */
    public function analysis_queue($req) {
        global $wpdb;
        $after   = max(0, (int) $req->get_param('after'));
        $missing = 1 === (int) $req->get_param('missing');
        $out     = ['ids' => [], 'total' => 0, 'next_after' => $after, 'first' => null];

        $types = RANKFORGE_Analyzer::analyzable_post_types();
        if (!$types) return rest_ensure_response($out);
        $in = implode(', ', array_fill(0, count($types), '%s'));

        // "Without an analysis" is a LEFT JOIN on the unique post_id; with no analysis table every post is without one.
        $join = '';
        $only = '';
        if ($missing) {
            $table = $wpdb->prefix . 'rankforge_analysis';
            if (RANKFORGE_Dashboard::instance()->table_exists($table)) {
                $join = "LEFT JOIN {$table} a ON a.post_id = p.ID";
                $only = ' AND a.post_id IS NULL';
            }
        }
        $from = "FROM {$wpdb->posts} p {$join} WHERE p.post_status = 'publish' AND p.post_type IN ({$in}){$only}";

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $in is a list of %s placeholders built from the registered post types, $from holds own table names only; admin read
        $out['total'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) {$from}", ...$types));
        if ($out['total'] > 0) {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT p.ID {$from} AND p.ID > %d ORDER BY p.ID ASC LIMIT %d",
                ...array_merge($types, [$after, self::ANALYSIS_QUEUE_PAGE])
            ));
            $out['ids'] = array_map('intval', (array) $ids);
        }
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ($out['ids']) {
            $out['next_after'] = max($out['ids']);
            if ($missing) {
                $out['first'] = ['id' => $out['ids'][0], 'url' => RANKFORGE_Dashboard::edit_link($out['ids'][0])];
            }
        }
        return rest_ensure_response($out);
    }

    /**
 * bulk fix — apply AI fix to multiple posts that share the same
 * issue type. Body: { post_ids: [1,2,3], issue_message: "..." }.
 * Runs fixes sequentially; returns per-post success/failure so the UI
 * can update the row without re-running the entire audit.
 */
    public function fix_issue_bulk($req) {
        // SF-QA-001: PRO gate (defense-in-depth alongside site_audit check below).
        if ($err = self::require_ai_pro()) return $err;

        // each batch processes up to 25 posts × ~3s AI call each,
        // plus wp_update_post + analyze. Default PHP max_execution_time
        // (30-60s) is tight. Bump to 120s for THIS request so one slow AI
        // response doesn't trip 504 before the loop finishes; client-side
        // chunks to 5 anyway so practical cost stays well under the cap.
        @set_time_limit(120); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- intentional runtime limit

        $params = $req->get_json_params();
        $post_ids = array_map('intval', (array)($params['post_ids'] ?? []));
        $issue_message = sanitize_text_field($params['issue_message'] ?? '');
        if (!$post_ids) return new WP_Error('no_posts', 'post_ids required', ['status' => 400]);
        if (!$issue_message) return new WP_Error('no_issue', 'issue_message required', ['status' => 400]);

        if ( ! class_exists( 'RANKFORGE_AI_Client' ) ) return self::missing_pro_impl_error();
        $ai = RANKFORGE_AI_Client::instance();
        if (!$ai->is_configured()) {
            return rest_ensure_response(['success' => false, 'message' => 'AI not configured']);
        }
        if (!RANKFORGE_Pro_Bridge::instance()->is_enabled('site_audit')) {
            return rest_ensure_response(['success' => false, 'message' => 'Rank Forge Pro is not running on this site']);
        }

        // Cap to prevent runaway AI spend. 25 is enough for a sensible
        // bulk pass; larger groups should be split client-side.
        $post_ids = array_slice(array_unique($post_ids), 0, 25);

        $results = [];
        $stopped = null; // the answer for the error that ended the run, if one did
        $unprocessed = []; // the post that stopped the run and the ones after it: the repeat takes exactly these
        $product_refused = false;
        foreach ($post_ids as $i => $pid) {
            // Per-post BOLA guard — the bulk endpoint accepts arbitrary IDs
            // from the client; without this an author can rewrite any post.
            if (!current_user_can('edit_post', $pid)) {
                $results[] = ['post_id' => $pid, 'ok' => false, 'error' => 'forbidden'];
                continue;
            }
            // This road rewrites post_content, and a product's description is never rewritten (a product has no
            // revisions to go back to). Refused before the AI is asked: no credit goes, nothing is written.
            if (self::is_product($pid)) {
                $results[] = ['post_id' => $pid, 'ok' => false, 'error' => self::PRODUCT_BODY_LOCKED];
                $product_refused = true;
                continue;
            }
            // A repeat of a batch whose answer the browser lost: this post is as the fix left it. Done, with no AI call and
            // no charge; it counts as fixed, so the screen takes its row off the list.
            if (self::fix_already_done($pid, $issue_message)) {
                $results[] = ['post_id' => $pid, 'ok' => true, 'done' => true];
                continue;
            }
            try {
                $fixed = self::kept_fix($pid, $issue_message);
                if ($fixed === null) $fixed = $ai->fix_issue($pid, $issue_message);
                if (is_wp_error($fixed)) {
                    $answer = self::ai_error_response($fixed);
                    if (!$answer && self::unit_stays_open($fixed)) {
                        $answer = ['success' => false, 'error' => (string) $fixed->get_error_code(), 'message' => (string) $fixed->get_error_message(), 'link' => ''];
                    }
                    if ($answer) {
                        // Stop early — no point hammering further: the next post would fail the same way.
                        $stopped   = $answer;
                        $unprocessed = array_slice($post_ids, $i);
                        $results[] = ['post_id' => $pid, 'ok' => false, 'error' => $answer['error']];
                        break;
                    }
                    $results[] = ['post_id' => $pid, 'ok' => false, 'error' => $fixed->get_error_message()];
                    continue;
                }
                // wp_update_post wants slashed data and strips one level of it: sent unslashed, every backslash
                // goes (the \" in the JSON of a block comment becomes u0022) and the block breaks.
                if (trim((string) $fixed) === '' || get_post_field('post_content', $pid) === $fixed) {
                    // An answer that was only a code fence (saved, it would empty the post), or the text unchanged (the issue
                    // stays): not saved, not counted as fixed, not written down as done. Fix one by one refuses both too.
                    $results[] = ['post_id' => $pid, 'ok' => false, 'error' => __('AI could not improve this issue further. Try editing the content manually or use Content Optimizer.', 'rank-forge')];
                    continue;
                }
                $before = self::stored_content_hash($pid);
                $saved  = wp_update_post(['ID' => $pid, 'post_content' => wp_slash($fixed)], true);
                if (is_wp_error($saved) || !$saved) {
                    // The post did not get the fix: not reported as fixed, and not written down as done. The answer is paid
                    // for: it is kept, and the repeat saves it with no new request.
                    self::keep_answer('fix', $pid, [$issue_message], ['fixed' => (string) $fixed]);
                    $results[] = ['post_id' => $pid, 'ok' => false, 'error' => is_wp_error($saved) ? $saved->get_error_message() : __('Could not save the fixed content.', 'rank-forge')];
                    continue;
                }
                self::forget_answer('fix', $pid, [$issue_message]);
                self::mark_fix_done($pid, $issue_message, $before);
                $results[] = ['post_id' => $pid, 'ok' => true];
            } catch (\Throwable $e) {
                $results[] = ['post_id' => $pid, 'ok' => false, 'error' => $e->getMessage()];
            }
        }

        $ok_count = count(array_filter($results, function ($r) { return !empty($r['ok']); }));

        // / v2: do NOT nuke the entire cached audit on a fix —
        // the tester repeatedly lost their whole audit just for fixing one
        // page. Instead surgically remove the fixed posts from each issue
        // group inside the cached audit; if a group becomes empty, drop it.
        // The audit "stickiness" is preserved across navigation while the
        // post-fix state stays accurate.
        if ($ok_count > 0) {
            $fixed_ids = array_values(array_column(
                array_filter($results, function ($r) { return !empty($r['ok']); }),
                'post_id'
            ));
            self::prune_audit_for_fixed_posts($fixed_ids);
            delete_transient('rankforge_site_audit'); // legacy cache, still nuke
            // Recompute per-post analysis so the audit re-run reflects
            // the new content instead of the pre-fix _rankforge_analysis row.
            foreach ($post_ids as $pid) {
                if (class_exists('RANKFORGE_Analyzer')) {
                    RANKFORGE_Analyzer::instance()->analyze($pid, false);
                }
            }
        }

        // What was fixed before a stop stays fixed and is reported; the stop itself rides on the same answer
        // (error, message, link) so the screen can say why the run ended. `success` stays about the fixes.
        // Nothing fixed because the rows were products: the screen shows `message` on a failed run, so say why.
        $why = [];
        if ($product_refused && $ok_count === 0 && !$stopped) {
            $why = ['code' => self::PRODUCT_BODY_LOCKED, 'message' => self::product_body_message()];
        }
        return rest_ensure_response(array_merge($stopped ? array_diff_key($stopped, ['success' => true]) + ['stopped' => $stopped['error']] : [], $why, [
            'success'  => $ok_count > 0,
            'fixed'    => $ok_count,
            'total'    => count($post_ids),
            'results'  => $results,
            // Why the run ended and which posts it did not get to (the one that stopped it included): the screen waits or
            // asks for a repeat with exactly these ids, and the repeat carries the same key.
            'unprocessed_ids' => array_values($unprocessed),
            // Fixed post IDs so the UI can remove those rows in place
            // without a full page reload (reload against a freshly-invalidated
            // cache would render an empty "Run Audit" screen).
            'fixed_ids' => array_values(array_column(
                array_filter($results, function ($r) { return !empty($r['ok']); }),
                'post_id'
            )),
        ]));
    }

    public function fix_issue($req) {
        // SF-QA-001: PRO gate.
        if ($err = self::require_ai_pro()) return $err;

        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        $params = $req->get_json_params();
        $issue_message = sanitize_text_field($params['issue_message'] ?? '');
        if (!$issue_message) return new WP_Error('no_issue', 'Issue message required', ['status' => 400]);

        // Every fix below writes post_content (the paragraph split included), and a product's description is
        // never rewritten. Refused first: no AI call, no credit, nothing saved.
        if (self::is_product($post_id)) return rest_ensure_response(self::product_body_refusal('message'));

        // A repeat of a fix whose answer the browser lost (the metabox "Fix all" goes on and reloads; Fix says try again):
        // the post is as the fix left it. Answered as done, with no AI call and no charge, and the answer says so: the single
        // Fix offers "Fix again" (the same request with `again`, a new attempt charged as usual); Fix all never sends it.
        $done_at = self::wants_again($req) ? 0 : self::fix_done_at($post_id, $issue_message);
        if ($done_at > 0) {
            $new_analysis = RANKFORGE_Analyzer::instance()->analyze($post_id);
            self::prune_audit_for_fixed_posts([$post_id]);
            delete_transient('rankforge_site_audit');
            return rest_ensure_response([
                'success'   => true,
                'done'      => true,
                'done_at'   => $done_at,
                /* translators: %d: whole minutes since the AI fixed this issue on this post */
                'message'   => sprintf(__('Already fixed %d min ago — nothing was charged.', 'rank-forge'), self::minutes_ago($done_at)),
                'new_score' => $new_analysis['score'] ?? 0,
            ]);
        }

        // "break up long paragraphs" is deterministic — no AI, no
        // credit. Handled here too (not just the drawer preview) so the
        // metabox Fix-all bulk path (sfSmartFixOne → /fix/:id) actually splits
        // the paragraph instead of an AI reword that left the >150-word block
        // intact (the "Fixed! but the issue stays" bug the tester reported).
        if (RANKFORGE_Analyzer::is_issue_paragraph_split($issue_message)) {
            $split = $this->split_paragraphs_suggestion($post_id);
            if (is_wp_error($split)) {
                return rest_ensure_response(['success' => false, 'message' => $split->get_error_message()]);
            }
            $original = get_post_field('post_content', $post_id);
            if ($split === $original) {
                return rest_ensure_response(['success' => false, 'message' => __('No paragraph over 150 words could be split automatically.', 'rank-forge')]);
            }
            $before  = self::stored_content_hash($post_id);
            $updated = wp_update_post(['ID' => $post_id, 'post_content' => wp_slash($split)], true);
            if (is_wp_error($updated) || !$updated) {
                return rest_ensure_response(['success' => false, 'message' => is_wp_error($updated) ? $updated->get_error_message() : __('Could not save the fixed content.', 'rank-forge')]);
            }
            self::mark_fix_done($post_id, $issue_message, $before);
            $new_analysis = RANKFORGE_Analyzer::instance()->analyze($post_id);
            self::prune_audit_for_fixed_posts([$post_id]);
            delete_transient('rankforge_site_audit');
            return rest_ensure_response([
                'success'   => true,
                'message'   => 'Long paragraphs split.',
                'new_score' => $new_analysis['score'] ?? 0,
            ]);
        }

        if ( ! class_exists( 'RANKFORGE_AI_Client' ) ) return self::missing_pro_impl_error();
        $ai = RANKFORGE_AI_Client::instance();
        if (!$ai->is_configured()) return rest_ensure_response(['success' => false, 'message' => 'AI not configured']);

        // A rewrite paid for whose save failed is saved now with no new request; "Fix again" asks anew.
        $fixed_content = self::kept_fix($post_id, $issue_message, self::wants_again($req));
        if ($fixed_content === null) $fixed_content = $ai->fix_issue($post_id, $issue_message);
        if (is_wp_error($fixed_content)) {
            if ($answer = self::ai_error_response($fixed_content)) return rest_ensure_response($answer);
            return rest_ensure_response(['success' => false, 'message' => $fixed_content->get_error_message()]);
        }

        // If the AI returned the same content (common with subjective issues
        // like low readability), skip the write and tell the user explicitly —
        // otherwise the issue will "disappear" after Fix but reappear on
        // reload, because auto_analyze runs against unchanged content.
        $original = get_post_field('post_content', $post_id);
        if (trim($fixed_content) === '' || $original === $fixed_content) {
            return rest_ensure_response([
                'success' => false,
                'message' => __('AI could not improve this issue further. Try editing the content manually or use Content Optimizer.', 'rank-forge'),
            ]);
        }

        // wp_update_post expects slashed content — pass unslashed and it will
        // double-slash or lose backslashes in code blocks.
        $before  = self::stored_content_hash($post_id);
        $updated = wp_update_post([
            'ID'           => $post_id,
            'post_content' => wp_slash($fixed_content),
        ], true);
        if (is_wp_error($updated) || !$updated) {
            // The answer is paid for: kept, and the repeat saves it with no new request.
            self::keep_answer('fix', $post_id, [$issue_message], ['fixed' => (string) $fixed_content]);
            return rest_ensure_response([
                'success' => false,
                'message' => is_wp_error($updated) ? $updated->get_error_message() : __('Could not save the fixed content.', 'rank-forge'),
            ]);
        }
        self::forget_answer('fix', $post_id, [$issue_message]);
        self::mark_fix_done($post_id, $issue_message, $before);

        // Re-analyze after fix
        $new_analysis = RANKFORGE_Analyzer::instance()->analyze($post_id);

        // / v2: don't nuke the whole cached audit — the
        // tester legitimately complained about losing their audit for
        // fixing one page. Surgically remove this post from issue groups.
        self::prune_audit_for_fixed_posts([$post_id]);
        delete_transient('rankforge_site_audit'); // legacy cache

        return rest_ensure_response([
            'success'   => true,
            'message'   => 'Issue fixed and content updated.',
            'new_score' => $new_analysis['score'] ?? 0,
        ]);
    }

    /**
 * v3: drawer-aware preview for content-rewrite fixes
 * (thin_content, duplicate_titles, no_internal_links, missing_h1,
 * missing_alt). Same AI call as fix_issue but does NOT persist —
 * returns the current post_content + AI rewrite so the drawer can
 * render a side-by-side review UI.
 *
 * Body: { post_id, issue_message, issue_type? }
 */
    public function preview_fix($req) {
        // SF-QA-001: PRO gate.
        if ($err = self::require_ai_pro()) return $err;

        $params  = $req->get_json_params();
        $post_id = (int) ($params['post_id'] ?? 0);
        $issue_message = sanitize_text_field((string) ($params['issue_message'] ?? ''));
        $issue_type    = sanitize_key((string) ($params['issue_type'] ?? ''));
        if (!$post_id || !$issue_message) {
            return new WP_Error('bad_request', 'post_id and issue_message required', ['status' => 400]);
        }
        if ($err = self::require_can_edit_post($post_id)) return $err;

        // Every suggestion below is a new text for post_content (the ones that ask no AI included), and a
        // product's description is never rewritten: refused before anything is built or any credit goes.
        if (self::is_product($post_id)) return rest_ensure_response(self::product_body_refusal('error'));

        $current = (string) get_post_field('post_content', $post_id);
        $asked   = null; // what the AI is asked for, when it is: the request whose answer is kept

        // Table of contents is built deterministically from the headings — no
        // AI, no credits — so it runs before the AI-configured gate.
        if ($issue_type === 'insert_toc') {
            $suggestion = $this->insert_toc_suggestion($post_id);
        } elseif ($issue_type === 'short_paragraphs' || RANKFORGE_Analyzer::is_issue_paragraph_split($issue_message)) {
            // break up long paragraphs deterministically (sentence-
            // boundary split) — no AI, no credits, and it always resolves the
            // issue. The drawer still previews it Before/After.
            $suggestion = $this->split_paragraphs_suggestion($post_id);
        } else {
            // A suggestion the AI gave for this request, whose answer the browser may have lost: given again while the post
            // is as it was then (no AI call, no charge). "Regenerate" sends `again` and asks anew.
            $asked = [$issue_message, $issue_type];
            $kept  = self::wants_again($req) ? null : self::answer_kept('fix_preview', $post_id, $asked);
            if ($kept && isset($kept['a']['suggestion']) && is_string($kept['a']['suggestion'])) {
                return rest_ensure_response(array_merge([
                    'success'    => true,
                    'post_id'    => $post_id,
                    'type'       => 'content',
                    'issue_type' => $issue_type,
                    'current'    => $current,
                    'suggestion' => $kept['a']['suggestion'],
                ], self::replayed_fields($kept['t'])));
            }
            if ( ! class_exists( 'RANKFORGE_AI_Client' ) ) return self::missing_pro_impl_error();
            $ai = RANKFORGE_AI_Client::instance();
            if (!$ai->is_configured()) {
                return rest_ensure_response(['success' => false, 'error' => 'AI not configured']);
            }
            if ($issue_type === 'expand_content') {
                $suggestion = $this->expand_content_suggestion($post_id);       // ≥700 words, preserve everything
            } elseif ($issue_type === 'add_external_links') {
                $suggestion = $this->add_external_links_suggestion($post_id);   // links to authoritative sources
            } elseif ($issue_type === 'keyword_subheading') {
                $suggestion = $this->add_keyword_to_subheading_suggestion($post_id); // keyword into ONE subheading
            } else {
                $suggestion = $ai->fix_issue($post_id, $issue_message);         // generic content rewrite
                // The manual "Fix" goes to the AI add-on, whose prompt we don't
                // control here — so hold its output to our own readability rules
                // too: if it's still hard to read, one corrective simplify pass
                // (English only, kept only when Flesch actually improves).
                if (!is_wp_error($suggestion) && is_string($suggestion) && trim($suggestion) !== '') {
                    $suggestion = $this->enforce_readability($suggestion, $post_id);
                }
            }
        }
        if (is_wp_error($suggestion)) {
            if ($answer = self::ai_error_response($suggestion)) return rest_ensure_response($answer);
            return rest_ensure_response(['success' => false, 'error' => $suggestion->get_error_message()]);
        }
        if (trim((string) $suggestion) === '' || $current === $suggestion) {
            return rest_ensure_response([
                'success' => false,
                'error'   => __('AI could not improve this issue further. Edit the content manually or try a different fix.', 'rank-forge'),
            ]);
        }
        if ($asked !== null) {
            self::keep_answer('fix_preview', $post_id, $asked, ['suggestion' => (string) $suggestion]);
        }

        return rest_ensure_response([
            'success'    => true,
            'post_id'    => $post_id,
            'type'       => 'content',
            'issue_type' => $issue_type,
            'current'    => $current,
            'suggestion' => (string) $suggestion,
        ]);
    }

    /**
 * v3: persist a user-reviewed (possibly edited) content fix.
 * Body: { post_id, value, issue_type? }
 * issue_type drives the audit-cache prune scope so we only drop the
 * matching issue group from the persisted audit.
 */
    public function apply_fix($req) {
        // SF-QA-001: PRO gate — apply_fix persists a value that was generated
        // by preview_fix (which already spent credits). Gating here too so a
        // Free user cannot replay a previously captured preview response.
        if ($err = self::require_ai_pro()) return $err;

        $params = $req->get_json_params();
        $post_id = (int) ($params['post_id'] ?? 0);
        $value   = isset($params['value']) ? (string) $params['value'] : '';
        $issue_type = sanitize_key((string) ($params['issue_type'] ?? ''));
        if (!$post_id || trim($value) === '') {
            return new WP_Error('bad_request', 'post_id and value required', ['status' => 400]);
        }
        if ($err = self::require_can_edit_post($post_id)) return $err;

        // The value is a new post_content; a product's description is never rewritten, not even by a value
        // somebody reviewed (nor by one posted by hand to this route).
        if (self::is_product($post_id)) return rest_ensure_response(self::product_body_refusal('message'));

        $updated = wp_update_post([
            'ID'           => $post_id,
            'post_content' => wp_slash($value),
        ], true);
        if (is_wp_error($updated) || !$updated) {
            return rest_ensure_response([
                'success' => false,
                'message' => is_wp_error($updated) ? $updated->get_error_message() : __('Could not save the fixed content.', 'rank-forge'),
            ]);
        }

        // Re-analyze so the metabox / dashboard score reflects the change.
        $new_analysis = class_exists('RANKFORGE_Analyzer') ? RANKFORGE_Analyzer::instance()->analyze($post_id) : null;

        // Surgical audit cache prune — only drop the matching issue group.
        $only_codes = $issue_type ? [$issue_type] : [];
        self::prune_audit_for_fixed_posts([$post_id], $only_codes);
        delete_transient('rankforge_site_audit'); // legacy

        return rest_ensure_response([
            'success'   => true,
            'post_id'   => $post_id,
            'new_score' => is_array($new_analysis) ? ($new_analysis['score'] ?? 0) : 0,
        ]);
    }

    public function auto_insert_links($req) {
        // SF-QA-001: PRO gate.
        if ($err = self::require_ai_pro()) return $err;

        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        $post    = get_post($post_id);
        if (!$post) return rest_ensure_response(['success' => false, 'message' => 'Post not found']);

        // previously this endpoint sent the whole post content to the AI
        // and replaced it with the model's "rewritten with links" reply. The
        // model often trimmed or reworded the body, which tanked the on-page
        // SEO score (headings, keyword density, word count all changed).

        // New behaviour: run the local auto-linker, which only wraps existing
        // anchor phrases in <a> tags and leaves the rest of the content byte
        // for byte intact — so title, description and the rest of the SEO
        // analysis can't regress as a side effect of adding interlinks.
        if ( ! class_exists( 'RANKFORGE_Auto_Links' ) ) return self::missing_pro_impl_error();
        $auto = RANKFORGE_Auto_Links::instance();
        $related = $auto->find_related_posts($post_id, 10);
        if (empty($related)) {
            return rest_ensure_response([
                'success' => false,
                'message' => __('No related posts found to link to.', 'rank-forge'),
            ]);
        }

        $before_content = $post->post_content;
        $max_links      = max(1, (int) $auto->get_max_links());

        $auto->insert_links_in_content($post_id, $related, $max_links);

        $after_content = get_post_field('post_content', $post_id);
        $links_added   = 0;
        if ($after_content !== $before_content) {
            // Count newly-inserted autolink markers.
            $links_added = max(
                0,
                substr_count($after_content, '<!-- rankforge-autolink -->')
                - substr_count($before_content, '<!-- rankforge-autolink -->')
            );
        }

        $new_analysis = RANKFORGE_Analyzer::instance()->analyze($post_id);

        return rest_ensure_response([
            'success'     => true,
            'message'     => $links_added > 0
                /* translators: %d: number of internal links inserted */
                ? sprintf(_n('%d internal link inserted.', '%d internal links inserted.', $links_added, 'rank-forge'), $links_added)
                : __('No suitable anchor text found, content unchanged.', 'rank-forge'),
            'links_added' => $links_added,
            'new_score'   => $new_analysis['score'] ?? 0,
        ]);
    }

    public function ai_readiness($req) {
        // SF-QA-001: PRO gate.
        if ($err = self::require_ai_pro()) return $err;

        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        if ( ! class_exists( 'RANKFORGE_AI_Client' ) ) return self::missing_pro_impl_error();
        $ai = RANKFORGE_AI_Client::instance();
        // One shape on every road: {score, strengths, improvements}. The add-on shapes a real answer
        // (RANKFORGE_AI_Client::normalize_readiness); these two are the answers written here.
        $empty = ['score' => 0, 'strengths' => [], 'improvements' => []];
        if (!$ai->is_configured()) return rest_ensure_response($empty);
        // A report the AI gave for this post, whose answer the browser may have lost: given again while the post is as it was
        // then (no AI call, no charge). "Analyze again" sends `again` and asks anew.
        $kept = self::wants_again($req) ? null : self::answer_kept('ai_readiness', $post_id, []);
        if ($kept && isset($kept['a']['report']) && is_array($kept['a']['report'])) {
            return rest_ensure_response(array_merge($kept['a']['report'], self::replayed_fields($kept['t'])));
        }
        $result = $ai->analyze_ai_readiness($post_id);
        if ($answer = self::ai_error_response($result)) return rest_ensure_response($answer);
        if (is_array($result) && $result) self::keep_answer('ai_readiness', $post_id, [], ['report' => $result]);
        return rest_ensure_response($result ?: $empty);
    }

    public function generate_local_seo($req) {
        // SF-QA-001: PRO gate.
        if ($err = self::require_ai_pro()) return $err;

        if ( ! class_exists( 'RANKFORGE_AI_Client' ) ) return self::missing_pro_impl_error();
        if ( ! class_exists( 'RANKFORGE_Forge_API' ) ) return self::missing_ai_service_error();
        $ai = RANKFORGE_AI_Client::instance();
        if (!$ai->is_configured()) return rest_ensure_response(['error' => 'AI not configured']);

        $params = $req->get_json_params();
        $biz_name = sanitize_text_field($params['business_name'] ?? get_bloginfo('name'));
        $biz_city = sanitize_text_field($params['city'] ?? '');
        $biz_desc = sanitize_text_field($params['business_desc'] ?? '');
        $site_url = home_url('/');

        // An answer the AI gave for this business data, whose answer the browser may have lost: given again (no AI call, no
        // charge). It belongs to the data sent, not to a post (post 0). "Generate again" sends `again` and asks anew.
        $asked = [$biz_name, $biz_city, $biz_desc, $site_url];
        $kept  = self::wants_again($req) ? null : self::answer_kept('local_generate', 0, $asked);
        if ($kept && isset($kept['a']['data']) && is_array($kept['a']['data'])) {
            return rest_ensure_response(array_merge($kept['a']['data'], self::replayed_fields($kept['t'])));
        }

        $system = 'You are a Local SEO and Schema.org expert. Based on the business information, generate structured business data.

IMPORTANT:
- If the business has a physical location customers visit (store, restaurant, clinic, salon) → use a specific LocalBusiness subtype
- If the business is online-only, freelancer, agency, or works remotely → use "Organization" or "ProfessionalService"
- Choose the most specific Schema.org type that fits

Return a JSON object:
{
  "business_name": "...",
  "business_type": "Organization, ProfessionalService, Restaurant, Dentist, etc.",
  "phone": "local format",
  "email": "contact@domain.com",
  "street": "if applicable, otherwise empty",
  "city": "...",
  "state": "...",
  "zip": "...",
  "country": "2-letter code",
  "price_range": "$, $$, $$$, or empty",
  "opening_hours": "Mo-Fr 09:00-17:00 format, one per line, or empty for online-only",
  "social_urls": "one URL per line"
}

Leave fields empty string "" if not applicable (e.g. no street for online business).
Return ONLY the JSON object.';

        $user = "Business name: {$biz_name}\nCity: {$biz_city}\nWhat they do: {$biz_desc}\nWebsite: {$site_url}";

        // Dedicated generate_local_business action (real role:system).
        $resp = RANKFORGE_Forge_API::instance()->ai_generate_local_business($biz_name, $biz_city, $biz_desc, $site_url);
        if (is_wp_error($resp)) {
            if ($answer = self::ai_error_response($resp)) return rest_ensure_response($answer);
            return rest_ensure_response(['error' => $resp->get_error_message()]);
        }
        // The json action returns a parsed object; normalize to a JSON string
        // for the existing decode path below.
        $result = is_array($resp['result'] ?? null) ? wp_json_encode($resp['result']) : (string) ($resp['result'] ?? '');

        $data = json_decode($result, true);
        if (!is_array($data)) {
            if (preg_match('/\{[\s\S]*\}/', $result, $m)) {
                $data = json_decode($m[0], true);
            }
        }

        if (is_array($data) && $data) self::keep_answer('local_generate', 0, $asked, ['data' => $data]);
        return rest_ensure_response(is_array($data) ? $data : ['error' => 'Could not parse AI response']);
    }

    public function generate_brief($req) {
        // SF-QA-001: PRO gate.
        if ($err = self::require_ai_pro()) return $err;

        $params = $req->get_json_params();
        $keyword = sanitize_text_field($params['keyword'] ?? '');
        if (!$keyword) return new WP_Error('no_keyword', 'Keyword required', ['status' => 400]);

        if ( ! class_exists( 'RANKFORGE_AI_Client' ) ) return self::missing_pro_impl_error();
        $ai = RANKFORGE_AI_Client::instance();
        if (!$ai->is_configured()) return rest_ensure_response(['error' => 'AI not configured']);

        $brief = $ai->generate_content_brief($keyword);
        if (is_wp_error($brief)) {
            if ($answer = self::ai_error_response($brief)) return rest_ensure_response($answer);
            return rest_ensure_response(['error' => $brief->get_error_message()]);
        }

        // The server names two fields differently from the screen: give the
        // screen the names it reads before the brief is saved and returned.
        $brief = self::normalize_brief($brief);

        // persist the generated brief into user meta so it can be
        // revisited later without spending credits. The ID is returned so
        // the client can highlight the just-created entry in the list.
        $saved = self::save_brief_to_history($keyword, $brief);
        if ($saved) {
            $brief['history_id']      = $saved['id'];
            $brief['history_created'] = $saved['created_at'];
        }

        return rest_ensure_response($brief);
    }

    public static function normalize_brief($brief) {
        if (!is_array($brief)) return $brief;

        if (empty($brief['headings']) || !is_array($brief['headings'])) {
            $headings = self::brief_headings($brief['h2_structure'] ?? null);
            if ($headings) {
                $brief['headings'] = $headings;
            }
        }

        if (empty($brief['target_word_count'])) {
            $target = self::brief_word_target($brief['word_count'] ?? null);
            if ($target) {
                $brief['target_word_count'] = $target;
            }
        }

        return $brief;
    }

    /** A list of heading texts out of `h2_structure`: strings as they are, objects by their heading/title text. */
    private static function brief_headings($raw) {
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                $text = '';
                foreach (['heading', 'title', 'text', 'h2', 'name'] as $key) {
                    if (isset($item[$key]) && is_string($item[$key]) && trim($item[$key]) !== '') {
                        $text = $item[$key];
                        break;
                    }
                }
                $item = $text;
            }
            if (is_string($item) && trim($item) !== '') {
                $out[] = trim($item);
            }
        }
        return $out;
    }

    /** A positive whole number out of `word_count` (a number or a numeric string); anything else is no target. */
    private static function brief_word_target($raw) {
        if (is_string($raw)) $raw = trim($raw);
        if (!is_numeric($raw)) return 0;
        $n = (int) $raw;
        return $n > 0 ? $n : 0;
    }

    // ─── drawer preview + apply for AI meta fixes ────────────────────

    /**
 * POST /rankforge/v1/meta/preview
 * Body: { post_id, type: 'title' | 'description' | 'keyword' }
 * Spends credits to generate an AI value but does NOT persist it. Returns
 * both the current stored value (for the drawer's "Current Value" pane)
 * and the fresh AI suggestion (for the editable pane). When the AI was
 * asked and did not answer: success false, error 'ai_no_answer', a message
 * about the AI and no suggestion (BUG-RANK-AI-01); the plain-text hint is
 * only for a site where the AI is not in play (no add-on, no connection).
 */
    public function preview_meta($req) {
        // SF-QA-001: PRO gate.
        if ($err = self::require_ai_pro()) return $err;

        $params  = $req->get_json_params();
        $post_id = (int) ($params['post_id'] ?? 0);
        $type    = in_array(($params['type'] ?? ''), ['title', 'description', 'keyword'], true) ? $params['type'] : '';
        if (!$post_id || !$type) {
            return new WP_Error('bad_request', 'post_id and type (title|description|keyword) are required', ['status' => 400]);
        }
        if ($err = self::require_can_edit_post($post_id)) return $err;
        $post = get_post($post_id);

        // A suggestion the AI gave for this request, whose answer the browser may have lost: given again while the post is as
        // it was then (no AI call, no charge). "Regenerate" sends `again` and asks anew.
        $current_key = ['title' => '_rankforge_meta_title', 'description' => '_rankforge_meta_description', 'keyword' => '_rankforge_focus_keyword'][$type];
        $asked = [$type];
        $kept  = self::wants_again($req) ? null : self::answer_kept('meta_preview', $post_id, $asked);
        if ($kept && isset($kept['a']['suggestion']) && is_string($kept['a']['suggestion'])) {
            return rest_ensure_response(array_merge([
                'success'    => true,
                'post_id'    => $post_id,
                'type'       => $type,
                'current'    => (string) get_post_meta($post_id, $current_key, true),
                'suggestion' => $kept['a']['suggestion'],
            ], self::replayed_fields($kept['t'])));
        }

        $current = '';
        $suggestion = '';
        if ($type === 'title') {
            $current = (string) get_post_meta($post_id, '_rankforge_meta_title', true);
            // The AI was asked and did not answer: the preview says so (like /meta/generate) instead of offering the plain
            // title of the post as if the AI had suggested it. Where the AI is not in play the plain title is the hint.
            $result = RANKFORGE_Meta_Generator::instance()->generate_title($post_id, true);
            if (is_wp_error($result)) {
                if ($answer = self::ai_error_response($result)) return rest_ensure_response($answer);
                if ($result->get_error_code() === self::AI_NO_ANSWER) return rest_ensure_response(self::preview_no_answer('title'));
                return rest_ensure_response(['success' => false, 'error' => $result->get_error_message()]);
            }
            // generate_title returns a string and does NOT persist — preview stays clean.
            $suggestion = (string) $result;
        } elseif ($type === 'description') {
            $current = (string) get_post_meta($post_id, '_rankforge_meta_description', true);
            $result = RANKFORGE_Meta_Generator::instance()->generate_description($post_id, true);
            if (is_wp_error($result)) {
                if ($answer = self::ai_error_response($result)) return rest_ensure_response($answer);
                if ($result->get_error_code() === self::AI_NO_ANSWER) return rest_ensure_response(self::preview_no_answer('description'));
                return rest_ensure_response(['success' => false, 'error' => $result->get_error_message()]);
            }
            $suggestion = (string) $result;
        } elseif ($type === 'keyword') {
            if ( ! class_exists( 'RANKFORGE_Forge_API' ) ) return self::missing_ai_service_error();
            $current = (string) get_post_meta($post_id, '_rankforge_focus_keyword', true);
            $content = wp_strip_all_tags(apply_filters('the_content', self::ai_source_content($post))); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- intentional ACF/WPML/core compatibility
            $content = mb_substr($content, 0, 4000);
            $resp = RANKFORGE_Forge_API::instance()->ai_generate_keyword($content);
            if (is_wp_error($resp)) {
                if ($answer = self::ai_error_response($resp)) return rest_ensure_response($answer);
                return rest_ensure_response(['success' => false, 'error' => $resp->get_error_message()]);
            }
            $kw = is_array($resp) ? ($resp['result'] ?? '') : (string) $resp;
            $suggestion = trim(wp_strip_all_tags((string) $kw), " \t\n\r\0\x0B\"'«»“”‘’.?!,:;()[]{}");
        }
        if ($suggestion !== '') {
            self::keep_answer('meta_preview', $post_id, $asked, ['suggestion' => $suggestion]);
        }

        return rest_ensure_response([
            'success'    => true,
            'post_id'    => $post_id,
            'type'       => $type,
            'current'    => $current,
            'suggestion' => $suggestion,
        ]);
    }

    /**
 * POST /rankforge/v1/meta/apply
 * Body: { post_id, type, value }
 * Persists the user's reviewed value (possibly edited). No credits consumed.
 */
    public function apply_meta($req) {
        // SF-QA-001: PRO gate — apply_meta persists a value generated by
        // preview_meta. Gate it here too to block replayed preview responses.
        if ($err = self::require_ai_pro()) return $err;

        $params  = $req->get_json_params();
        $post_id = (int) ($params['post_id'] ?? 0);
        $type    = in_array(($params['type'] ?? ''), ['title', 'description', 'keyword'], true) ? $params['type'] : '';
        $value   = isset($params['value']) ? (string) $params['value'] : '';
        if (!$post_id || !$type) {
            return new WP_Error('bad_request', 'post_id and type required', ['status' => 400]);
        }
        if ($err = self::require_can_edit_post($post_id)) return $err;
        $key = [
            'title'       => '_rankforge_meta_title',
            'description' => '_rankforge_meta_description',
            'keyword'     => '_rankforge_focus_keyword',
        ][$type];
        $sanitized = $type === 'description' ? sanitize_textarea_field($value) : sanitize_text_field($value);
        // update_post_meta unslashes what it is given, so the value goes in slashed (a backslash survives).
        update_post_meta($post_id, $key, wp_slash($sanitized));
        // Recompute score without AI so the metabox picks up the new value.
        if (class_exists('RANKFORGE_Analyzer')) {
            RANKFORGE_Analyzer::instance()->analyze($post_id, false);
        }
        // v2: drawer Apply needs to mutate the cached audit too —
        // the issue is now resolved, so the post should disappear from
        // the matching issue group (or the whole group if it was the
        // last one). Type-aware pruning so we only touch the issue codes
        // that match this meta change.
        $type_codes = [
            'title'       => ['missing_meta_title', 'long_title', 'short_title'],
            'description' => ['missing_meta_desc', 'long_description', 'short_description'],
            'keyword'     => ['missing_keyword'],
        ];
        self::prune_audit_for_fixed_posts([$post_id], $type_codes[$type] ?? []);
        return rest_ensure_response(['success' => true, 'post_id' => $post_id, 'type' => $type, 'value' => $sanitized]);
    }

    // ─── v2: surgical audit cache mutation ────────────────────────────
    // Replaces the previous "nuke the whole audit on any fix" behaviour.
    // Removes the fixed posts from each issue group inside the cached audit
    // option so navigation away+back keeps the user's audit context intact.

    // $only_codes — optional list of issue type codes to limit the prune to
    // (e.g. only 'missing_meta_title' for an apply_meta(title) call). Empty
    // means prune across every issue group (used by fix_issue / fix_issue_bulk
    // where we don't know which issue type the AI handled).
    private static function prune_audit_for_fixed_posts(array $post_ids, array $only_codes = []): void {
        if (empty($post_ids)) return;
        $audit = get_option('rankforge_site_audit_result');
        if (!is_array($audit) || empty($audit['issues']) || !is_array($audit['issues'])) return;

        $fixed = array_flip(array_map('intval', $post_ids));
        $changed = false;
        $surviving_issues = [];
        $counts = ['critical' => 0, 'warning' => 0, 'info' => 0];

        foreach ($audit['issues'] as $issue) {
            $code = (string) ($issue['type'] ?? '');
            // Issue is in scope of this prune?
            $in_scope = empty($only_codes) || in_array($code, $only_codes, true);
            if (!$in_scope) {
                $surviving_issues[] = $issue;
                $counts[$issue['severity']] = ($counts[$issue['severity']] ?? 0) + 1;
                continue;
            }
            $posts = isset($issue['posts']) && is_array($issue['posts']) ? $issue['posts'] : [];
            if (empty($posts)) {
                // Singleton issue — keep as-is unless it's directly about a fixed post.
                if (!empty($issue['post']['id']) && isset($fixed[(int) $issue['post']['id']])) {
                    $changed = true;
                    continue; // drop
                }
                $surviving_issues[] = $issue;
                $counts[$issue['severity']] = ($counts[$issue['severity']] ?? 0) + 1;
                continue;
            }
            $remaining = [];
            foreach ($posts as $p) {
                $pid = isset($p['id']) ? (int) $p['id'] : 0;
                if ($pid && isset($fixed[$pid])) { $changed = true; continue; }
                $remaining[] = $p;
            }
            if (empty($remaining)) {
                // All posts in this issue group were fixed — drop the group.
                continue;
            }
            $issue['posts'] = $remaining;
            $surviving_issues[] = $issue;
            $counts[$issue['severity']] = ($counts[$issue['severity']] ?? 0) + 1;
        }

        if (!$changed) return;

        $audit['issues'] = $surviving_issues;
        $audit['counts'] = $counts;
        update_option('rankforge_site_audit_result', $audit, false);
    }

    // ─── brief history storage (user meta, capped at 50) ─────────────

    const BRIEF_HISTORY_META = '_rankforge_brief_history';
    const BRIEF_HISTORY_MAX  = 50;

    private static function read_brief_history($user_id = 0) {
        $user_id = $user_id ?: get_current_user_id();
        $raw = get_user_meta($user_id, self::BRIEF_HISTORY_META, true);
        if (!is_array($raw)) return [];
        return $raw;
    }

    private static function write_brief_history(array $history, $user_id = 0) {
        $user_id = $user_id ?: get_current_user_id();
        if (count($history) > self::BRIEF_HISTORY_MAX) {
            $history = array_slice($history, 0, self::BRIEF_HISTORY_MAX);
        }
        update_user_meta($user_id, self::BRIEF_HISTORY_META, $history);
    }

    private static function save_brief_to_history($keyword, $brief) {
        if (!is_array($brief)) return null;
        // Strip the history envelope fields if the generator ever starts returning them.
        unset($brief['history_id'], $brief['history_created']);

        $entry = [
            'id'         => substr(wp_generate_uuid4(), 0, 12),
            'keyword'    => (string) $keyword,
            'created_at' => time(),
            'result'     => $brief,
        ];
        $history = self::read_brief_history();
        array_unshift($history, $entry);
        self::write_brief_history($history);
        return $entry;
    }

    /**
 * GET /rankforge/v1/brief/history
 * Returns lightweight summaries (no full result payload) so the history
 * panel stays snappy even with 50 entries.
 */
    public function list_briefs($req) {
        $history = self::read_brief_history();
        $summaries = array_map(function($entry){
            return [
                'id'         => (string) ($entry['id'] ?? ''),
                'keyword'    => (string) ($entry['keyword'] ?? ''),
                'created_at' => (int) ($entry['created_at'] ?? 0),
            ];
        }, $history);
        return rest_ensure_response([
            'briefs' => $summaries,
            'max'    => self::BRIEF_HISTORY_MAX,
        ]);
    }

    /**
 * GET /rankforge/v1/brief/history/:id
 * Full brief payload. Free to open — the model call was already paid for.
 */
    public function get_brief($req) {
        $id = (string) ($req['id'] ?? '');
        $history = self::read_brief_history();
        foreach ($history as $entry) {
            if (($entry['id'] ?? '') === $id) {
                return rest_ensure_response([
                    'id'         => $entry['id'],
                    'keyword'    => $entry['keyword'] ?? '',
                    'created_at' => $entry['created_at'] ?? 0,
                    // Briefs saved before normalize_brief hold the server's field names.
                    'result'     => self::normalize_brief($entry['result'] ?? []),
                ]);
            }
        }
        return new WP_Error('not_found', 'Brief not found', ['status' => 404]);
    }

    /**
 * DELETE /rankforge/v1/brief/history/:id
 */
    public function delete_brief($req) {
        $id = (string) ($req['id'] ?? '');
        $history = self::read_brief_history();
        $next = array_values(array_filter($history, function($entry) use ($id) {
            return ($entry['id'] ?? '') !== $id;
        }));
        if (count($next) === count($history)) {
            return new WP_Error('not_found', 'Brief not found', ['status' => 404]);
        }
        self::write_brief_history($next);
        return rest_ensure_response(['success' => true]);
    }

    public function check_broken_links($req) {
        if ($err = self::require_internal_links_pro()) return $err;
        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        if (!class_exists('RANKFORGE_AI_Client')) {
            return new WP_Error('pro_required', __('Broken-link scanning requires Rank Forge Pro.', 'rank-forge'), ['status' => 403]);
        }
        $ai = RANKFORGE_AI_Client::instance();
        $links = $ai->check_broken_links($post_id);
        return rest_ensure_response($links);
    }

    public function detect_schema($req) {
        // SF-QA-001: PRO gate — AI schema detection uses credits.
        if ($err = self::require_ai_pro()) return $err;

        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        $post = get_post($post_id);
        if (!$post) return new WP_Error('not_found', 'Post not found', ['status' => 404]);

        // Force re-detection (this is an explicit user action from the Schema Builder UI)
        $result = RANKFORGE_Schema::instance()->ai_detect_and_generate($post_id, true);

        if (!$result) {
            return rest_ensure_response([
                'success'        => false,
                'message'        => 'Could not detect schema for this post.',
                'detected_types' => [],
                'json_ld'        => [],
                'source'         => 'none',
            ]);
        }

        return rest_ensure_response([
            'success'        => true,
            'detected_types' => $result['detected_types'],
            'json_ld'        => $result['json_ld'],
            'source'         => $result['source'] ?? 'ai',
            'generated_at'   => $result['generated_at'] ?? '',
        ]);
    }

    public function optimize_content($req) {
        // SF-QA-001: PRO gate.
        if ($err = self::require_ai_pro()) return $err;

        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        $params = $req->get_json_params();
        $force = !empty($params['force']);

        if ( ! class_exists( 'RANKFORGE_Content_Optimizer' ) ) return self::missing_pro_impl_error();
        $result = RANKFORGE_Content_Optimizer::instance()->optimize($post_id, $force);
        if (is_wp_error($result)) {
            if ($answer = self::ai_error_response($result)) return rest_ensure_response($answer);
            return rest_ensure_response([
                'success' => false,
                'message' => $result->get_error_message(),
            ]);
        }

        return rest_ensure_response(array_merge(['success' => true], $result));
    }

    public function apply_optimization($req) {
        // SF-QA-001: PRO gate.
        if ($err = self::require_ai_pro()) return $err;

        $post_id = (int) $req['post_id'];
        if ($err = self::require_can_edit_post($post_id)) return $err;
        $params = $req->get_json_params();
        $type = sanitize_text_field($params['type'] ?? '');
        $content = wp_kses_post($params['content'] ?? '');
        $position = sanitize_text_field($params['position'] ?? 'before_end');

        if (empty($content)) {
            return new WP_Error('no_content', 'Content to insert is required', ['status' => 400]);
        }

        if ( ! class_exists( 'RANKFORGE_Content_Optimizer' ) ) return self::missing_pro_impl_error();
        $result = RANKFORGE_Content_Optimizer::instance()->apply_suggestion($post_id, $type, $content, $position);
        if (is_wp_error($result)) {
            return rest_ensure_response([
                'success' => false,
                'message' => $result->get_error_message(),
            ]);
        }

        return rest_ensure_response($result);
    }
}
