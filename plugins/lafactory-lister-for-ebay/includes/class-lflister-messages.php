<?php
/**
 * eBay member messages: list them, reply to them and mark them as read.
 * All calls go through the Trading API (XML).
 */

defined('ABSPATH') || exit;

class LFLISTER_Messages
{
    /**
     * The offered windows, in days. The default window is 90 days: buyer
     * messages are sparse, and a short window can show an empty inbox while
     * buyers have written.
     */
    public static function windows(): array
    {
        return [7, 30, 90, 180];
    }

    /**
     * Normalises the requested window. A single function decides, so that the
     * screen displays exactly the period that was queried.
     */
    public static function window_days(int $days): int
    {
        return in_array($days, self::windows(), true) ? $days : 90;
    }

    /**
     * Status filter chosen by the user, never imposed.
     * '' = everything. eBay only knows Answered / Unanswered.
     */
    public static function normalize_status(string $status): string
    {
        return in_array($status, ['Unanswered', 'Answered'], true) ? $status : '';
    }

    /**
     * Get member messages from eBay.
     *
     * - The window is a rolling number of days, not a calendar month, so the
     *   inbox does not empty itself at the start of a month.
     * - No status is imposed by default, so answered messages stay viewable.
     * - `MessageStatus` and `CreationDate` are read on `MemberMessageExchange`:
     *   `Question` (type MemberMessageType) carries neither a read flag nor a
     *   creation date.
     */
    public static function get_list(int $page = 1, int $per_page = 20, int $days = 90, string $status = '', int $account_id = 0): array
    {
        $days   = self::window_days($days);
        $status = self::normalize_status($status);
        $since  = gmdate('Y-m-d\TH:i:s\Z', time() - $days * DAY_IN_SECONDS);
        $meta   = ['items' => [], 'total' => 0, 'pages' => 0, 'page' => $page,
                   'days' => $days, 'status' => $status, 'since' => $since];

        try {
            $resolved = \LFLISTER_OAuth::resolve_account_id_for_seller_api($account_id, 'member messages'); // @i18n-ok technical
            $client = \LFLister\Api\ApiClient::fromSettings(null, null, $resolved);
            $body = [
                'MailMessageType' => 'All',
                'StartCreationTime' => $since,
                'Pagination' => [
                    'EntriesPerPage' => $per_page,
                    'PageNumber' => $page,
                ],
            ];
            if ($status !== '') {
                $body['MessageStatus'] = $status;
            }
            $resp = $client->requestRaw('GetMemberMessages', $body);

            $items = [];
            if (isset($resp->MemberMessage->MemberMessageExchange)) {
                $msgs = $resp->MemberMessage->MemberMessageExchange;
                if (!is_array($msgs) && !($msgs instanceof \Traversable)) $msgs = [$msgs];
                foreach ($msgs as $m) {
                    $q = $m->Question ?? $m;
                    // Status and date are read on the exchange.
                    $msg_status = (string)($m->MessageStatus ?? '');
                    $items[] = [
                        'message_id' => (string)($q->MessageID ?? ''),
                        'parent_id' => (string)($q->ParentMessageID ?? ''),
                        'sender' => (string)($q->SenderID ?? ''),
                        'subject' => (string)($q->Subject ?? ''),
                        'body' => (string)($q->Body ?? ''),
                        'created' => (string)($m->CreationDate ?? ''),
                        'modified' => (string)($m->LastModifiedDate ?? ''),
                        'item_id' => (string)($m->Item->ItemID ?? ''),
                        'item_title' => (string)($m->Item->Title ?? ''),
                        'status' => $msg_status,
                        // GetMemberMessages returns no "read" flag at all: the
                        // only state exposed is Answered / Unanswered. Replied
                        // drives "awaiting reply"; read also takes the local
                        // flag "Mark as read on eBay" writes (below, after
                        // the cache upsert).
                        'replied' => $msg_status === 'Answered',
                        'read' => $msg_status === 'Answered',
                    ];
                }
            }

            global $wpdb;
            $cache_errors = [];
            foreach ($items as &$item) {
                $item['account_id'] = $resolved;
                $created_ts = strtotime((string)($item['created'] ?? '')) ?: 0;
                // Only the columns eBay owns are updated on an existing row, so
                // the seller's reply_text / replied_at are kept, and the read
                // flag only ever moves from unread to read (an answered message).
                $cached = $wpdb->query($wpdb->prepare(
                    "INSERT INTO {$wpdb->prefix}lflister_messages (account_id, message_id, parent_id, sender, subject, body, item_id, item_title, is_read, replied, message_date, created_at, synced_at)
                     VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %d, %d, %d, NULLIF(%s, ''), %d)
                     ON DUPLICATE KEY UPDATE parent_id = VALUES(parent_id), sender = VALUES(sender), subject = VALUES(subject), body = VALUES(body),
                         item_id = VALUES(item_id), item_title = VALUES(item_title), replied = GREATEST(replied, VALUES(replied)),
                         is_read = GREATEST(is_read, VALUES(is_read)),
                         message_date = VALUES(message_date), created_at = VALUES(created_at), synced_at = VALUES(synced_at)",
                    $resolved,
                    (string)($item['message_id'] ?? ''),
                    (string)($item['parent_id'] ?? ''),
                    (string)($item['sender'] ?? ''),
                    (string)($item['subject'] ?? ''),
                    (string)($item['body'] ?? ''),
                    (string)($item['item_id'] ?? ''),
                    (string)($item['item_title'] ?? ''),
                    !empty($item['read']) ? 1 : 0,
                    (string)($item['status'] ?? '') === 'Answered' ? 1 : 0,
                    $created_ts,
                    $created_ts > 0 ? gmdate('Y-m-d H:i:s', $created_ts) : '',
                    time()
                ));
                if ($cached === false) {
                    $cache_errors[] = sprintf('message %s: local cache write failed', (string)($item['message_id'] ?? '?'));
                } elseif (empty($item['read'])) {
                    // Marked read on eBay through ReviseMyMessages, which
                    // GetMemberMessages never reports back.
                    $item['read'] = (int)$wpdb->get_var($wpdb->prepare(
                        "SELECT is_read FROM {$wpdb->prefix}lflister_messages WHERE account_id = %d AND message_id = %s LIMIT 1",
                        $resolved,
                        (string)($item['message_id'] ?? '')
                    )) === 1;
                }
            }
            unset($item);

            return array_merge($meta, [
                'items' => $items,
                'total' => (int)($resp->PaginationResult->TotalNumberOfEntries ?? count($items)),
                'pages' => (int)($resp->PaginationResult->TotalNumberOfPages ?? 1),
                'cache_errors' => $cache_errors,
                'partial' => !empty($cache_errors),
            ]);
        } catch (\Throwable $e) {
            // An account with no token throws: the page reports why instead of
            // failing. \Throwable and not \Exception: an \Error (missing
            // account, null property) must be reported too.
            return array_merge($meta, ['error' => $e->getMessage()]);
        }
    }

    /**
     * Reply to a member message.
     *
     * The account is a parameter because the screen lets you choose the inbox
     * being consulted; replying from the default account to a message read on
     * another one would be a send signed by the wrong seller.
     */
    public static function reply(string $parent_id, string $recipient, string $body, int $account_id = 0): array
    {
        try {
            $client = \LFLister\Api\ApiClient::fromSettings(null, null, \LFLISTER_OAuth::resolve_account_id_for_seller_api($account_id, 'member messages'));
            $client->request('AddMemberMessageRTQ', [
                'MemberMessage' => [
                    'Body' => $body,
                    'RecipientID' => $recipient,
                    'ParentMessageID' => $parent_id,
                ],
            ]);
            // Answered is read: the local copy says so too, or the bell and
            // the dashboard keep counting it unread.
            self::set_local_flags($parent_id, ['is_read' => 1, 'replied' => 1]);
            return ['ok' => true];
        } catch (\Throwable $e) {
            // An account with no token throws an \Error, which a catch on
            // \Exception would miss and turn into a silent 500.
            $busy = $e instanceof LFLISTER_Mutation_Busy_Exception || (int)$e->getCode() === 409;
            return [
                'ok' => false,
                'code' => $busy ? 'mutation_busy' : 'remote_error',
                'http_status' => $busy ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Write flags eBay has just confirmed onto the cached message.
     *
     * @param array<string,int> $flags is_read and/or replied
     */
    private static function set_local_flags(string $message_id, array $flags): void
    {
        if ($message_id === '' || !$flags) {
            return;
        }
        global $wpdb;
        $wpdb->update(LFLISTER_DB::table('messages'), $flags, ['message_id' => $message_id]);
    }

    /**
     * Mark a message as read.
     */
    public static function mark_read(string $message_id, int $account_id = 0, bool $read = true): array
    {
        try {
            $client = \LFLister\Api\ApiClient::fromSettings(null, null, \LFLISTER_OAuth::resolve_account_id_for_seller_api($account_id, 'member messages'));
            $client->request('ReviseMyMessages', [
                'MessageIDs' => ['MessageID' => $message_id],
                'Read' => $read ? 'true' : 'false',
            ]);
            // eBay confirmed: the local copy follows, the only place the
            // unread counters read.
            self::set_local_flags($message_id, ['is_read' => $read ? 1 : 0]);
            return ['ok' => true];
        } catch (\Throwable $e) {
            // An account with no token throws an \Error, which a catch on
            // \Exception would miss and turn into a silent 500.
            $busy = $e instanceof LFLISTER_Mutation_Busy_Exception || (int)$e->getCode() === 409;
            return [
                'ok' => false,
                'code' => $busy ? 'mutation_busy' : 'remote_error',
                'http_status' => $busy ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED,
                'error' => $e->getMessage(),
            ];
        }
    }
}
