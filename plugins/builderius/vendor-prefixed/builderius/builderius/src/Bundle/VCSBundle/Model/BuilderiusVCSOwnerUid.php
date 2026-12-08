<?php

namespace Builderius\Bundle\VCSBundle\Model;

/**
 * A template's or component's identity, as opposed to its address.
 *
 * Nothing about an entity was stable enough to recognise it by. A restore had to
 * match the owners a commit group remembers against the ones on the site now, and
 * every candidate failed:
 *
 *   - the post ID changes whenever a release extract or a starter install
 *     replaces the site's entities. That is the one it used, and it is why
 *     restoring a group recreated templates that were already there: the ID was
 *     gone, the template was not, and the two are indistinguishable from an ID.
 *   - the slug followed the title on every rename until that was fixed, and even
 *     now it is the entity's ADDRESS - a thing a user may deliberately change.
 *   - the title is neither unique nor stable.
 *   - created_at is reset by the very recreate this has to recognise.
 *
 * So identity is written down instead of inferred: a random value, assigned once,
 * never derived from anything a user can edit and never reused.
 *
 * ASSIGNED LAZILY, on the first read. An entity that predates this - every entity
 * on every existing site - gets one the first time anything asks, which is the
 * same moment it would first be needed. That is deliberately not a migration: a
 * migration would have to run before any restore could be trusted, and would
 * still miss entities created by an older release that had not been opened yet.
 *
 * A uid says only "this is the same entity as the one you remember". It carries no
 * claim about the CONTENT, which is what the commits are for.
 */
final class BuilderiusVCSOwnerUid
{
    /** Post meta key. Underscored, so it stays out of the custom fields UI. */
    public const META_KEY = '_builderius_owner_uid';

    /**
     * This entity's uid, assigning one if it has never had it.
     */
    public static function forPost(int $postId): string
    {
        if ($postId <= 0) {
            return '';
        }

        $uid = (string) get_post_meta($postId, self::META_KEY, true);
        if ($uid !== '') {
            return $uid;
        }

        $uid = self::generate();
        update_post_meta($postId, self::META_KEY, $uid);

        return $uid;
    }

    /**
     * The entity carrying this uid, or null.
     *
     * Scoped by post type so a template and a component can never answer for one
     * another, and trashed entities count: a restore that finds one trashed
     * should un-trash it rather than build a second.
     */
    public static function findPost(string $uid, string $postType): ?\WP_Post
    {
        if ($uid === '' || $postType === '') {
            return null;
        }

        $posts = get_posts([
            'post_type' => $postType,
            'post_status' => get_post_stati(),
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'ignore_sticky_posts' => true,
            'meta_key' => self::META_KEY,
            'meta_value' => $uid,
        ]);

        return $posts ? $posts[0] : null;
    }

    /** Give this entity a uid it did not choose, e.g. when recreating it. */
    public static function assign(int $postId, string $uid): void
    {
        if ($postId > 0 && $uid !== '') {
            update_post_meta($postId, self::META_KEY, $uid);
        }
    }

    private static function generate(): string
    {
        try {
            return bin2hex(random_bytes(16));
        } catch (\Throwable $e) {
            // random_bytes only fails when the platform has no source of
            // randomness at all. A uid still has to be unique, so fall back to
            // something that cannot collide on this site rather than to a
            // constant.
            return bin2hex(pack('N', time()) . pack('N', wp_rand(0, PHP_INT_MAX)) . uniqid('', true));
        }
    }
}
