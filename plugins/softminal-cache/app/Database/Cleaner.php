<?php

namespace SoftminalCache\App\Database;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds and removes the leftovers WordPress no longer needs.
 *
 * Every kind of leftover is described once, by the rows it matches (`parts()`). The same description
 * is used to count the rows, to estimate their size, to pick the next batch to remove and to check a
 * batch again right before it is removed, so what is shown is what is deleted. Nothing outside these
 * descriptions is ever touched: published, draft, scheduled, pending and private content is never
 * matched.
 *
 * Removing is done in small batches that stop when the time is up, so a big clean-up is finished by
 * calling `run()` again. Where WordPress has a function for the job (trashed posts, comments,
 * expired transients) that function does it.
 *
 * @phpstan-type TableNames array{posts: string, postmeta: string, comments: string, commentmeta: string, options: string, term_relationships: string, term_taxonomy: string, terms: string, termmeta: string, users: string, usermeta: string}
 * @phpstan-type Context array{t: TableNames, cutoff: string, now: int, keep: int, multisite: bool, post_taxonomies: list<string>}
 * @phpstan-type Part array{from: string, fargs: list<string|int>, where: string, wargs: list<string|int>, id: string, bytes: string}
 */
final class Cleaner
{
    /** Every kind of leftover, in the order the screen lists them. */
    /** LIKE pattern for autosave revisions (no LIKE wildcards inside the literal part, so no escaping is needed). */
    const AUTOSAVE_LIKE = '%-autosave-v%';

    const TYPES = [
        'revisions', 'auto_drafts', 'trashed_posts', 'spam_comments', 'trashed_comments', 'transients',
        'orphan_meta', 'orphan_commentmeta', 'orphan_usermeta', 'orphan_termmeta', 'orphan_term_relationships', 'pingbacks',
    ];

    /** Kinds that start unticked: they can be real, wanted content (old links to the site). */
    const UNTICKED = ['pingbacks'];

    /** An auto-draft younger than this may be a post someone is writing right now. */
    const AUTO_DRAFT_DAYS = 7;

    /** Rows per statement when removing with SQL, and per round when removing through WordPress. */
    const BATCH_SQL = 500;
    const BATCH_API = 50;

    // ---------------------------------------------------------------------------------------
    // Plain functions (no WordPress)
    // ---------------------------------------------------------------------------------------

    /** @return list<string> */
    public static function defaultTypes(): array
    {
        return array_values(array_diff(self::TYPES, self::UNTICKED));
    }

    /**
     * Only known kinds, once each, in the usual order.
     *
     * @param mixed $input
     * @return list<string>
     */
    public static function cleanTypes($input): array
    {
        $given = [];
        foreach (is_array($input) ? $input : [] as $type) {
            if (is_string($type)) {
                $given[$type] = true;
            }
        }

        return array_values(array_filter(self::TYPES, static fn(string $type): bool => isset($given[$type])));
    }

    /**
     * The rows one kind of leftover matches.
     *
     * @param Context $ctx
     * @return list<Part>
     */
    public static function parts(string $type, array $ctx): array
    {
        $t = $ctx['t'];

        switch ($type) {
            case 'revisions':
                // Autosaves ({id}-autosave-v1) are never removed or counted: they hold unsaved editor work.
                return [self::postPart(
                    "p.post_type = 'revision' AND p.post_status = 'inherit' AND p.post_parent > 0 AND p.post_name NOT LIKE %s"
                    . " AND (SELECT COUNT(*) FROM %i r2 WHERE r2.post_type = 'revision' AND r2.post_status = 'inherit' AND r2.post_name NOT LIKE %s"
                    . ' AND r2.post_parent = p.post_parent AND (r2.post_date > p.post_date OR (r2.post_date = p.post_date AND r2.ID > p.ID))) >= %d',
                    [self::AUTOSAVE_LIKE, $t['posts'], self::AUTOSAVE_LIKE, max(1, $ctx['keep'])],
                    $t
                )];
            case 'auto_drafts':
                return [self::postPart("p.post_status = 'auto-draft' AND p.post_date < %s", [$ctx['cutoff']], $t)];
            case 'trashed_posts':
                // Posts and pages only: other kinds (orders, products, forms) have their own trash rules.
                return [self::postPart("p.post_status = 'trash' AND p.post_type IN ('post', 'page')", [], $t)];
            case 'spam_comments':
                return [self::commentPart("c.comment_approved = 'spam'", $t)];
            case 'trashed_comments':
                return [self::commentPart("c.comment_approved = 'trash'", $t)];
            case 'pingbacks':
                return [self::commentPart("c.comment_type IN ('pingback', 'trackback')", $t)];
            case 'orphan_meta':
                return [[
                    'from'  => '%i pm LEFT JOIN %i p ON p.ID = pm.post_id',
                    'fargs' => [$t['postmeta'], $t['posts']],
                    // post_id 0 is left alone: some plugins store site-wide values that way on purpose.
                    'where' => 'p.ID IS NULL AND pm.post_id > 0',
                    'wargs' => [],
                    'id'    => 'pm.meta_id',
                    'bytes' => 'LENGTH(pm.meta_key) + IFNULL(LENGTH(pm.meta_value), 0) + 40',
                ]];
            case 'orphan_commentmeta':
                return [self::orphanMetaPart($t['commentmeta'], $t['comments'], 'comment_id', 'comment_ID', 'meta_id')];
            case 'orphan_usermeta':
                // A network shares one users table between all its sites: one site's cleanup never touches it.
                return $ctx['multisite'] ? [] : [self::orphanMetaPart($t['usermeta'], $t['users'], 'user_id', 'ID', 'umeta_id')];
            case 'orphan_termmeta':
                return [self::orphanMetaPart($t['termmeta'], $t['terms'], 'term_id', 'term_id', 'meta_id')];
            case 'orphan_term_relationships':
                return self::termRelationshipParts($t, $ctx['post_taxonomies']);
            case 'transients':
                $parts = [self::transientPart('_transient_', $t, $ctx['now'])];
                if (!$ctx['multisite']) {
                    $parts[] = self::transientPart('_site_transient_', $t, $ctx['now']);
                }

                return $parts;
        }

        return [];
    }

    /**
     * The SQL (with placeholders) and its values for one question about a part.
     *
     * @param 'count'|'bytes'|'ids' $kind
     * @param Part                  $part
     * @param list<int>|null        $only  For 'ids': check only these IDs (to confirm a batch is still what it was).
     * @return array{0: string, 1: list<string|int>}
     */
    public static function query(string $kind, array $part, ?array $only = null, int $limit = 0): array
    {
        $args = array_merge($part['fargs'], $part['wargs']);
        $base = ' FROM ' . $part['from'] . ' WHERE ' . $part['where'];

        if ($kind === 'count') {
            return ['SELECT COUNT(*)' . $base, $args];
        }
        if ($kind === 'bytes') {
            return ['SELECT COALESCE(SUM(' . $part['bytes'] . '), 0)' . $base, $args];
        }

        $sql = 'SELECT ' . $part['id'] . $base;
        if ($only !== null) {
            $sql .= ' AND ' . $part['id'] . ' IN (' . self::placeholders(count($only)) . ')';
            foreach ($only as $id) {
                $args[] = $id;
            }
        }
        $args[] = max(1, $limit);

        return [$sql . ' ORDER BY ' . $part['id'] . ' ASC LIMIT %d', $args];
    }

    /** `%d,%d,%d` for a list of IDs. */
    public static function placeholders(int $count): string
    {
        return implode(',', array_fill(0, max(1, $count), '%d'));
    }

    /**
     * @param list<string|int> $args
     * @param TableNames       $t
     * @return Part
     */
    private static function postPart(string $where, array $args, array $t): array
    {
        return [
            'from'  => '%i p',
            'fargs' => [$t['posts']],
            'where' => $where,
            'wargs' => $args,
            'id'    => 'p.ID',
            'bytes' => 'IFNULL(LENGTH(p.post_content), 0) + LENGTH(p.post_title) + LENGTH(p.post_excerpt) + LENGTH(p.guid) + 300',
        ];
    }

    /**
     * @param TableNames $t
     * @return Part
     */
    private static function commentPart(string $where, array $t): array
    {
        return [
            'from'  => '%i c',
            'fargs' => [$t['comments']],
            'where' => $where,
            'wargs' => [],
            'id'    => 'c.comment_ID',
            'bytes' => 'LENGTH(c.comment_content) + LENGTH(c.comment_author) + LENGTH(c.comment_author_email) + LENGTH(c.comment_author_url) + LENGTH(c.comment_agent) + 200',
        ];
    }

    /**
     * Extra data (meta) whose comment, user or term no longer exists. ID 0 is left alone, as for posts.
     *
     * @return Part
     */
    private static function orphanMetaPart(string $metaTable, string $ownerTable, string $foreignKey, string $ownerKey, string $idColumn): array
    {
        return [
            'from'  => '%i m LEFT JOIN %i o ON o.' . $ownerKey . ' = m.' . $foreignKey,
            'fargs' => [$metaTable, $ownerTable],
            'where' => 'o.' . $ownerKey . ' IS NULL AND m.' . $foreignKey . ' > 0',
            'wargs' => [],
            'id'    => 'm.' . $idColumn,
            'bytes' => 'LENGTH(m.meta_key) + IFNULL(LENGTH(m.meta_value), 0) + 40',
        ];
    }

    /**
     * Links between content and a category, tag or other term that point at nothing.
     *
     * First part: the term itself is gone. Second part: the post is gone, but only for taxonomies that
     * belong to post types alone, because other taxonomies can link users, links or a plugin's own
     * objects, whose IDs are not post IDs.
     *
     * @param TableNames   $t
     * @param list<string> $postTaxonomies
     * @return list<Part>
     */
    private static function termRelationshipParts(array $t, array $postTaxonomies): array
    {
        $parts = [[
            'from'  => '%i tr LEFT JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id',
            'fargs' => [$t['term_relationships'], $t['term_taxonomy']],
            'where' => 'tt.term_taxonomy_id IS NULL',
            'wargs' => [],
            'id'    => 'tr.term_taxonomy_id',
            'bytes' => '30',
        ]];
        if ($postTaxonomies !== []) {
            $parts[] = [
                'from'  => '%i tr INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id LEFT JOIN %i p ON p.ID = tr.object_id',
                'fargs' => [$t['term_relationships'], $t['term_taxonomy'], $t['posts']],
                'where' => 'p.ID IS NULL AND tr.object_id > 0 AND tt.taxonomy IN (' . implode(',', array_fill(0, count($postTaxonomies), '%s')) . ')',
                'wargs' => $postTaxonomies,
                'id'    => 'tr.object_id',
                'bytes' => '30',
            ];
        }

        return $parts;
    }

    /**
     * Expired temporary data: the timeout row, with the row that holds the value.
     *
     * @param TableNames $t
     * @return Part
     */
    private static function transientPart(string $prefix, array $t, int $now): array
    {
        $timeout = $prefix . 'timeout_';

        return [
            'from'  => '%i t LEFT JOIN %i v ON v.option_name = CONCAT(%s, SUBSTRING(t.option_name, %d))',
            'fargs' => [$t['options'], $t['options'], $prefix, strlen($timeout) + 1],
            'where' => 't.option_name LIKE %s AND CAST(t.option_value AS UNSIGNED) < %d',
            'wargs' => [addcslashes($timeout, '_%\\') . '%', $now],
            'id'    => 't.option_id',
            'bytes' => 'LENGTH(t.option_name) + LENGTH(t.option_value) + IFNULL(LENGTH(v.option_name), 0) + IFNULL(LENGTH(v.option_value), 0) + 60',
        ];
    }

    // ---------------------------------------------------------------------------------------
    // WordPress side
    // ---------------------------------------------------------------------------------------

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The SQL is built only from the fixed descriptions above (static text, %i table names from $wpdb, %d and %s values) and always goes through $wpdb->prepare(); the number of values is counted at run time for IN lists

    /**
     * What a cleanup would remove now.
     *
     * @return list<array{id: string, rows: int, bytes: int}>
     */
    public static function summary(int $keep): array
    {
        global $wpdb;
        $ctx   = self::context($keep);
        $items = [];

        foreach (self::TYPES as $type) {
            $parts = self::parts($type, $ctx);
            if ($parts === []) {
                continue;
            }
            $rows  = 0;
            $bytes = 0;
            foreach ($parts as $part) {
                [$sql, $args] = self::query('count', $part);
                $count        = (int) $wpdb->get_var($wpdb->prepare($sql, $args));
                if ($count > 0) {
                    [$sql, $args] = self::query('bytes', $part);
                    $bytes       += (int) $wpdb->get_var($wpdb->prepare($sql, $args));
                }
                $rows += $count;
            }
            $items[] = ['id' => $type, 'rows' => $rows, 'bytes' => $bytes];
        }

        return $items;
    }

    /**
     * Remove the chosen kinds, for up to the given time. Call again while `done` is false.
     *
     * @param list<string> $types   Kinds to remove (anything unknown is ignored).
     * @param int          $keep    Revisions to keep per post.
     * @param float        $seconds How long this call may work.
     * @return array{deleted: array<string, int>, done: bool}
     */
    public static function run(array $types, int $keep, float $seconds): array
    {
        $ctx      = self::context($keep);
        $deadline = microtime(true) + $seconds;
        $deleted  = [];

        foreach (self::cleanTypes($types) as $type) {
            $deleted[$type] = 0;

            if ($type === 'transients') {
                $deleted[$type] = self::removeTransients($ctx);
                continue;
            }

            foreach (array_keys(self::parts($type, $ctx)) as $index) {
                while (true) {
                    if (microtime(true) >= $deadline) {
                        return ['deleted' => $deleted, 'done' => false];
                    }
                    $limit = self::usesWordPress($type) ? self::BATCH_API : self::BATCH_SQL;
                    $ids   = self::nextIds($type, $ctx, $limit, $index);
                    if ($ids === []) {
                        break;
                    }
                    $removed          = self::removeIds($type, $ids, $ctx, $index);
                    $deleted[$type]  += $removed;
                    if ($removed === 0) {
                        // Nothing could be removed (something refused): stop here instead of asking again forever.
                        break;
                    }
                }
            }
        }

        return ['deleted' => $deleted, 'done' => true];
    }

    /** @return Context */
    private static function context(int $keep): array
    {
        global $wpdb;

        return [
            't'         => [
                'posts'              => (string) $wpdb->posts,
                'postmeta'           => (string) $wpdb->postmeta,
                'comments'           => (string) $wpdb->comments,
                'commentmeta'        => (string) $wpdb->commentmeta,
                'options'            => (string) $wpdb->options,
                'term_relationships' => (string) $wpdb->term_relationships,
                'term_taxonomy'      => (string) $wpdb->term_taxonomy,
                'terms'              => (string) $wpdb->terms,
                'termmeta'           => (string) $wpdb->termmeta,
                'users'              => (string) $wpdb->users,
                'usermeta'           => (string) $wpdb->usermeta,
            ],
            'cutoff'          => (string) wp_date('Y-m-d H:i:s', time() - self::AUTO_DRAFT_DAYS * DAY_IN_SECONDS),
            'now'             => time(),
            'keep'            => $keep,
            'multisite'       => is_multisite(),
            'post_taxonomies' => self::postTaxonomies(),
        ];
    }

    /**
     * Taxonomies registered only for post types (categories, tags, product categories…): their links
     * always point at posts. A taxonomy also used for users, links or anything else is left out.
     *
     * @return list<string>
     */
    private static function postTaxonomies(): array
    {
        $postTypes = array_map('strval', array_values(get_post_types()));
        $names     = [];
        foreach (get_taxonomies([], 'objects') as $name => $taxonomy) {
            $objects = array_map('strval', (array) $taxonomy->object_type);
            if ($objects !== [] && array_diff($objects, $postTypes) === []) {
                $names[] = (string) $name;
            }
        }
        sort($names);

        return $names;
    }

    /** Whether WordPress's own function removes this kind (it does more than the rows themselves). */
    private static function usesWordPress(string $type): bool
    {
        return in_array($type, ['trashed_posts', 'spam_comments', 'trashed_comments', 'pingbacks'], true);
    }

    /**
     * @param Context $ctx
     * @return list<int>
     */
    private static function nextIds(string $type, array $ctx, int $limit, int $index = 0): array
    {
        global $wpdb;

        $part = self::parts($type, $ctx)[$index] ?? null;
        if ($part === null) {
            return [];
        }
        [$sql, $args] = self::query('ids', $part, null, $limit);

        // An ID can repeat when a part matches several rows per object (term links).
        return array_values(array_unique(array_map('intval', (array) $wpdb->get_col($wpdb->prepare($sql, $args)))));
    }

    /**
     * Remove a batch. The batch is matched again first: only IDs that still fit the description go.
     *
     * @param list<int> $ids
     * @param Context   $ctx
     */
    private static function removeIds(string $type, array $ids, array $ctx, int $index = 0): int
    {
        global $wpdb;

        $part = self::parts($type, $ctx)[$index] ?? null;
        if ($part === null || $ids === []) {
            return 0;
        }
        // Room for several rows per ID (a post can have many term links); an ID cut off here is simply taken next round.
        [$sql, $args] = self::query('ids', $part, $ids, count($ids) * 50);
        $valid        = array_values(array_unique(array_map('intval', (array) $wpdb->get_col($wpdb->prepare($sql, $args)))));
        if ($valid === []) {
            return 0;
        }

        $removed = 0;
        switch ($type) {
            case 'revisions':
                $removed = self::deletePostRows($valid, $ctx['t'], "post_type = 'revision'");
                break;
            case 'auto_drafts':
                $removed = self::deletePostRows($valid, $ctx['t'], "post_status = 'auto-draft'");
                break;
            case 'trashed_posts':
                foreach ($valid as $id) {
                    if (wp_delete_post($id, true)) {
                        ++$removed;
                    }
                }
                break;
            case 'spam_comments':
            case 'trashed_comments':
            case 'pingbacks':
                foreach ($valid as $id) {
                    if (wp_delete_comment($id, true)) {
                        ++$removed;
                    }
                }
                break;
            case 'orphan_meta':
                $removed = (int) $wpdb->query($wpdb->prepare(
                    'DELETE FROM %i WHERE meta_id IN (' . self::placeholders(count($valid)) . ') AND post_id > 0'
                    . ' AND NOT EXISTS (SELECT 1 FROM %i p WHERE p.ID = %i.post_id)',
                    array_merge([$ctx['t']['postmeta']], $valid, [$ctx['t']['posts'], $ctx['t']['postmeta']])
                ));
                break;
            case 'orphan_commentmeta':
                $removed = self::deleteOrphanMeta($ctx['t']['commentmeta'], 'meta_id', 'comment_id', $ctx['t']['comments'], 'comment_ID', $valid);
                break;
            case 'orphan_usermeta':
                $removed = self::deleteOrphanMeta($ctx['t']['usermeta'], 'umeta_id', 'user_id', $ctx['t']['users'], 'ID', $valid);
                break;
            case 'orphan_termmeta':
                $removed = self::deleteOrphanMeta($ctx['t']['termmeta'], 'meta_id', 'term_id', $ctx['t']['terms'], 'term_id', $valid);
                break;
            case 'orphan_term_relationships':
                $removed = self::deleteTermLinks($index, $valid, $part, $ctx['t']);
                break;
        }

        return $removed;
    }

    /**
     * Delete posts (revisions, auto-drafts) with their custom fields and term links, by SQL.
     * The guard is repeated in the delete itself.
     *
     * @param list<int> $ids
     * @param TableNames$t
     */
    private static function deletePostRows(array $ids, array $t, string $guard): int
    {
        global $wpdb;

        $in = self::placeholders(count($ids));
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE post_id IN (' . $in . ')', array_merge([$t['postmeta']], $ids)));
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE object_id IN (' . $in . ')', array_merge([$t['term_relationships']], $ids)));

        return (int) $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE ID IN (' . $in . ') AND ' . $guard, array_merge([$t['posts']], $ids)));
    }

    /**
     * Delete meta rows by ID, but only while their owner is still missing (the guard is repeated in the delete).
     *
     * @param list<int> $ids
     */
    private static function deleteOrphanMeta(string $metaTable, string $idColumn, string $foreignKey, string $ownerTable, string $ownerKey, array $ids): int
    {
        global $wpdb;

        return (int) $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE ' . $idColumn . ' IN (' . self::placeholders(count($ids)) . ') AND ' . $foreignKey . ' > 0'
            . ' AND NOT EXISTS (SELECT 1 FROM %i o WHERE o.' . $ownerKey . ' = %i.' . $foreignKey . ')',
            array_merge([$metaTable], $ids, [$ownerTable, $metaTable])
        ));
    }

    /**
     * Delete term links: by term (part 0, the term is gone) or by post (part 1, the post is gone and the
     * taxonomy belongs to post types only). Each delete repeats its own guard.
     *
     * @param list<int>  $ids
     * @param Part       $part
     * @param TableNames $t
     */
    private static function deleteTermLinks(int $index, array $ids, array $part, array $t): int
    {
        global $wpdb;

        $in = self::placeholders(count($ids));
        if ($index === 0) {
            return (int) $wpdb->query($wpdb->prepare(
                'DELETE FROM %i WHERE term_taxonomy_id IN (' . $in . ')'
                . ' AND NOT EXISTS (SELECT 1 FROM %i tt WHERE tt.term_taxonomy_id = %i.term_taxonomy_id)',
                array_merge([$t['term_relationships']], $ids, [$t['term_taxonomy'], $t['term_relationships']])
            ));
        }

        return (int) $wpdb->query($wpdb->prepare(
            'DELETE tr FROM ' . $part['from'] . ' WHERE tr.object_id IN (' . $in . ') AND ' . $part['where'],
            array_merge($part['fargs'], $ids, $part['wargs'])
        ));
    }

    /**
     * Expired temporary data goes through WordPress's own function; the rows are counted first.
     *
     * @param Context $ctx
     */
    private static function removeTransients(array $ctx): int
    {
        global $wpdb;

        $rows = 0;
        foreach (self::parts('transients', $ctx) as $part) {
            [$sql, $args] = self::query('count', $part);
            $rows        += (int) $wpdb->get_var($wpdb->prepare($sql, $args));
        }
        if ($rows > 0) {
            delete_expired_transients(true);
        }

        return $rows;
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
}
