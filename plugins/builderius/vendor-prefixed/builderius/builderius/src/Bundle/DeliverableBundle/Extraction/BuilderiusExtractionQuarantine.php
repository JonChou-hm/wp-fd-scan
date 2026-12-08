<?php

namespace Builderius\Bundle\DeliverableBundle\Extraction;

/**
 * Makes deliverable extraction reversible.
 *
 * WHAT EXTRACTION DOES: the DEVELOPMENT entity set is replaced by the one in
 * the deliverable. Every template and component becomes what the deliverable
 * holds, and anything created since it was cut is gone from development.
 *
 * The live site is not involved. It renders from the PUBLISHED release, so it
 * carries on serving that until someone publishes — which is why an extraction
 * can empty the builder while every public URL keeps working.
 *
 * WHAT THIS CLASS ADDS: a way back if the rebuild fails half-way.
 *
 * The rebuild needs a clean slate, so the originals used to be DELETED before
 * it started. A failure part-way then left the site permanently short of
 * entities with the deliverable as the only surviving copy, and retrying just
 * deleted again.
 *
 * Now they are moved aside onto a quarantine post type instead. Nothing queries
 * that type, so the rebuild still sees a clean slate, but the originals are
 * recoverable for as long as it runs:
 *
 *   commit()   — the rebuild worked. The originals are obsolete, so they are
 *                discarded. Same end state as the old delete-first behaviour,
 *                just deferred until it was known to be safe.
 *   rollback() — the rebuild failed. The originals come back and whatever the
 *                failed run managed to create is dropped.
 *
 * So this class does not make extraction non-destructive. Extraction is
 * destructive by design; this only stops a FAILED extraction from being
 * destructive as well.
 */
class BuilderiusExtractionQuarantine
{
    const OPTION = 'builderius_extraction_quarantine';

    /**
     * WordPress stores post_type in a VARCHAR(20) column, and the entity type
     * names are already 19-20 characters, so a quarantine name cannot simply
     * be the original with a suffix.
     */
    const MAX_POST_TYPE_LENGTH = 20;

    private ?string $runToken = null;

    /**
     * Moves every post of the given type aside. Safe to call for a type that
     * has no posts — the pairing is still recorded so that a later rollback
     * knows to clean up anything the failed run created for it.
     */
    public function capture(string $postType): void
    {
        global $wpdb;

        // Entities parked by an earlier request mean that run never reached
        // commit or rollback — a timeout or a killed worker. They are invisible
        // while parked, so the site looks emptied. Put them back before
        // starting over, otherwise this run would park a second batch on top
        // and the first would never be recoverable.
        $state = $this->state();
        if (!empty($state['pairs']) && ($state['run'] ?? null) !== $this->runToken()) {
            $this->rollback();
        }

        $quarantineType = self::quarantineType($postType);
        $ids = $this->idsOfType($postType);

        if (!empty($ids)) {
            $wpdb->update($wpdb->posts, ['post_type' => $quarantineType], ['post_type' => $postType]);
            $this->flush($ids);
        }

        $pairs = $this->pairs();
        $pairs[$postType] = $quarantineType;
        update_option(
            self::OPTION,
            ['run' => $this->runToken(), 'pairs' => $pairs],
            'no'
        );
    }

    /**
     * Extraction succeeded: the originals are obsolete. They are restored to
     * their real post type first so that deletion fires exactly the hooks it
     * always did, then deleted through wp_delete_post as before.
     */
    public function commit(): void
    {
        global $wpdb;

        foreach ($this->pairs() as $postType => $quarantineType) {
            $ids = $this->idsOfType($quarantineType);
            if (empty($ids)) {
                continue;
            }
            $wpdb->update($wpdb->posts, ['post_type' => $postType], ['post_type' => $quarantineType]);
            $this->flush($ids);
            foreach ($ids as $id) {
                wp_delete_post($id);
            }
        }

        delete_option(self::OPTION);
    }

    /**
     * Extraction failed: discard the partial rebuild and put the originals
     * back. Everything currently carrying the real post type was created by
     * the failed run, because every pre-existing post was moved aside first.
     */
    public function rollback(): void
    {
        global $wpdb;

        foreach ($this->pairs() as $postType => $quarantineType) {
            foreach ($this->idsOfType($postType) as $partialId) {
                wp_delete_post($partialId, true);
            }

            $ids = $this->idsOfType($quarantineType);
            if (empty($ids)) {
                continue;
            }
            $wpdb->update($wpdb->posts, ['post_type' => $postType], ['post_type' => $quarantineType]);
            $this->flush($ids);
        }

        delete_option(self::OPTION);
    }

    /**
     * True when a previous run left entities parked — meaning it died without
     * reaching either commit or rollback (a timeout or a killed process).
     */
    public function isPending(): bool
    {
        return !empty($this->pairs());
    }

    private function state(): array
    {
        $state = get_option(self::OPTION, []);

        return is_array($state) ? $state : [];
    }

    private function pairs(): array
    {
        $pairs = $this->state()['pairs'] ?? [];

        return is_array($pairs) ? $pairs : [];
    }

    /**
     * Identifies one extraction attempt, so a leftover from a previous request
     * can be told apart from the captures this run is making itself.
     */
    private function runToken(): string
    {
        if ($this->runToken === null) {
            $this->runToken = uniqid('bldrs', true);
        }

        return $this->runToken;
    }

    private function idsOfType(string $postType): array
    {
        global $wpdb;

        return array_map('intval', $wpdb->get_col(
            $wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $postType)
        ));
    }

    /**
     * The rows are updated directly, so the object cache still holds posts
     * under their previous type and has to be told otherwise.
     */
    private function flush(array $ids): void
    {
        foreach ($ids as $id) {
            clean_post_cache($id);
        }
    }

    /**
     * Readable where it fits in the column, hashed where it does not, so the
     * name is always deterministic and always distinct from a real type.
     */
    public static function quarantineType(string $postType): string
    {
        $readable = 'bldrsq_' . preg_replace('/^builderius_/', '', $postType);

        return strlen($readable) <= self::MAX_POST_TYPE_LENGTH
            ? $readable
            : 'bldrsq_' . substr(md5($postType), 0, 12);
    }
}
