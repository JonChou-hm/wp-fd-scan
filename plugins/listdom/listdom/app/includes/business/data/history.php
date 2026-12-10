<?php

/** Shared recent-search history for the admin UI and native abilities. */
class LSD_Business_Data_History
{
    private const OPTION = 'lsd_business_data_history';
    private const DELETE_UNLOCKED_OPTION = 'lsd_business_data_history_delete_unlocked';
    private const LIMIT = 10;
    private const TTL = 2592000;

    public static function recent(): array
    {
        $stored = (array) get_option(self::OPTION, []);
        $history = array_values(array_filter($stored, static fn($entry): bool => is_array($entry) && (int) ($entry['created_at'] ?? 0) >= time() - self::TTL));

        $history = array_slice($history, 0, self::LIMIT);
        if (count($history) !== count($stored)) update_option(self::OPTION, $history, false);

        return $history;
    }

    public static function record_search(string $id, array $request, array $data, string $channel = 'admin'): array
    {
        $history = self::recent();
        foreach ($history as $entry)
            if ($entry['id'] === $id) return $entry;

        $entry = [
            'id' => $id,
            'created_at' => time(),
            'channel' => $channel,
            'request' => $request['area'] + ['categories' => $request['categories'], 'limit' => $request['limit']],
            'places' => array_values((array) ($data['places'] ?? [])),
            'meta' => (array) ($data['meta'] ?? []),
            'imports' => [],
        ];

        array_unshift($history, $entry);
        update_option(self::OPTION, array_slice($history, 0, self::LIMIT), false);
        self::can_delete($history);

        return $entry;
    }

    public static function record_import(string $id, array $results): void
    {
        $history = self::recent();
        $index = array_search($id, array_column($history, 'id'), true);
        if ($index === false) return;

        $history[$index]['imports'] = array_merge((array) ($history[$index]['imports'] ?? []), $results);
        update_option(self::OPTION, $history, false);
    }

    public static function can_delete(array $history): bool
    {
        if (get_option(self::DELETE_UNLOCKED_OPTION, false)) return true;
        if (count($history) < 2) return false;

        update_option(self::DELETE_UNLOCKED_OPTION, 1, false);
        return true;
    }

    public static function clear(string $id): void
    {
        if ($id === '') delete_option(self::OPTION);
        else update_option(self::OPTION, array_values(array_filter(self::recent(), static fn(array $entry): bool => ($entry['id'] ?? '') !== $id)), false);
    }
}
