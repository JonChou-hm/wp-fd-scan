<?php
namespace Zadex\Team;

defined('ABSPATH') || exit;

/**
 * @mentions in notes (T169). A mention is `@<user_nicename>` (what the editor's autocomplete inserts; the login
 * works too). Only users who can edit the note's post (and whose role may open the editor) can be mentioned.
 * Mentioned users get an email unless it is switched off (Zadex → Role Manager, `zadex_settings.notes_emails`)
 * or filtered: `zadex/notes/emails_enabled` (bool) and `zadex/notes/mention_email` ($mail, $note, $user, $post_id;
 * return false to skip one).
 */
final class Mentions
{
    public const PATTERN = '/(?<![\w@.])@([A-Za-z0-9_][A-Za-z0-9_.\-]{0,59})/';

    /** @return array<int, string> the mention slugs in a text, in order, unique */
    public static function slugs(string $content): array
    {
        if (!preg_match_all(self::PATTERN, $content, $m)) {
            return [];
        }
        return array_values(array_unique(array_map(static fn(string $s): string => rtrim($s, '.-'), $m[1])));
    }

    /** @return array<int, int> ids of the mentioned users who can edit the post */
    public static function resolve(string $content, int $post_id): array
    {
        $ids = [];
        foreach (self::slugs($content) as $slug) {
            $user = get_user_by('slug', $slug) ?: get_user_by('login', $slug);
            if (!$user || !self::can_be_mentioned($user, $post_id)) {
                continue;
            }
            $ids[] = (int) $user->ID;
        }
        return array_values(array_unique($ids));
    }

    /** @param \WP_User|object $user */
    public static function can_be_mentioned($user, int $post_id): bool
    {
        return (int) ($user->ID ?? 0) > 0 && user_can($user, 'edit_post', $post_id) && Access::mode_for_user($user) !== Access::NONE;
    }

    public static function emails_enabled(): bool
    {
        $settings = get_option('zadex_settings', []);
        $on = !is_array($settings) || !array_key_exists('notes_emails', $settings) || !empty($settings['notes_emails']);
        return (bool) apply_filters('zadex/notes/emails_enabled', $on);
    }

    /**
     * Emails the users mentioned in a note (never the author). Returns the number of mails sent.
     *
     * @param array<string, mixed> $note decoded note (Notes::decode)
     * @param array<int, int> $user_ids
     */
    public static function notify(array $note, array $user_ids, string $link = ''): int
    {
        if (!$user_ids || !self::emails_enabled()) {
            return 0;
        }
        $post_id = (int) $note['post_id'];
        $author = get_userdata((int) $note['author_id']);
        $author_name = $author ? (string) $author->display_name : __('Someone', 'zadex');
        $title = (string) get_the_title($post_id);
        $site = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $sent = 0;
        foreach (array_unique(array_map('intval', $user_ids)) as $id) {
            if ($id === (int) $note['author_id']) {
                continue;
            }
            $user = get_userdata($id);
            if (!$user || empty($user->user_email)) {
                continue;
            }
            $mail = [
                'to'      => (string) $user->user_email,
                /* translators: 1: site name, 2: author name, 3: post title */
                'subject' => sprintf(__('[%1$s] %2$s mentioned you on "%3$s"', 'zadex'), $site, $author_name, $title),
                /* translators: 1: author name, 2: note text, 3: link to the note in the editor */
                'message' => sprintf(__("%1\$s mentioned you in a note:\n\n%2\$s\n\nOpen the note: %3\$s", 'zadex'), $author_name, (string) $note['content'], $link),
                'headers' => [],
            ];
            $mail = apply_filters('zadex/notes/mention_email', $mail, $note, $user, $post_id);
            if (!is_array($mail) || empty($mail['to'])) {
                continue;
            }
            if (wp_mail($mail['to'], (string) ($mail['subject'] ?? ''), (string) ($mail['message'] ?? ''), $mail['headers'] ?? [])) {
                $sent++;
            }
        }
        return $sent;
    }
}
