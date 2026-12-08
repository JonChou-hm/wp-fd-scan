<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Hosted_Signup_Forms
{
    public const REFRESH_CRON_HOOK = 'maildroppa_refresh_hosted_signup_forms';

    public const CACHE_OPTION_KEY = 'maildroppa_hosted_signup_forms_cache';

    public const REFRESH_STATE_OPTION_KEY = 'maildroppa_hosted_signup_forms_refresh_state';

    public const REFRESH_LOCK_OPTION_KEY = 'maildroppa_hosted_signup_forms_refresh_lock';

    private const REMOTE_SIGNUP_FORMS_CACHE_TTL_SECONDS = 300;

    private const REMOTE_SIGNUP_FORMS_MAX_STALE_SECONDS = 604800;

    private const REFRESH_FAILURE_BACKOFF_SECONDS = 300;

    private const REFRESH_LOCK_SECONDS = 60;

    private const MANUAL_REFRESH_INTERVAL_SECONDS = 30;

    private Api_Client $apiClient;

    public function __construct(Api_Client $apiClient)
    {
        $this->apiClient = $apiClient;
    }

    public function register(): void
    {
        add_action(self::REFRESH_CRON_HOOK, [$this, 'refresh']);
    }

    /**
     * @return array<int,array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}>
     */
    public function all(): array
    {
        $cache = $this->cached_remote_forms();

        if (! $cache['isFresh']) {
            $this->schedule_refresh();
        }

        if (! $cache['isUsable']) {
            return [];
        }

        return $cache['forms'];
    }

    /**
     * @return array<int,array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}>
     */
    public function for_administration(bool $force = false): array
    {
        if ($force) {
            $cache = $this->cached_remote_forms();
            $fetchedAt = strtotime($cache['fetchedAt']);
            if (! is_int($fetchedAt) || time() - $fetchedAt >= self::MANUAL_REFRESH_INTERVAL_SECONDS) {
                $this->refresh();
            }
        }
        $cache = $this->cached_remote_forms();

        if (! $cache['isUsable'] || (! $cache['isFresh'] && $cache['forms'] === [])) {
            $this->refresh();
        }

        return $this->all();
    }

    /**
     * @return array{state:string,fetchedAt:string,lastAttemptAt:string,lastStatus:int,nextAttemptAt:string}
     */
    public function cache_status(): array
    {
        $cache = $this->cached_remote_forms();
        $refreshState = $this->refresh_state();
        $state = 'empty';

        if ($cache['isFresh']) {
            $state = $cache['forms'] === [] ? 'empty' : 'fresh';
        } elseif ($cache['isUsable']) {
            $state = 'stale';
        } elseif ($refreshState['lastStatus'] > 0) {
            $state = 'error';
        }

        return [
            'state'         => $state,
            'fetchedAt'     => $cache['fetchedAt'],
            'lastAttemptAt' => $refreshState['lastAttemptAt'],
            'lastStatus'    => $refreshState['lastStatus'],
            'nextAttemptAt' => $refreshState['nextAttemptAt'],
        ];
    }

    /**
     * @return array<int,array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}>
     */
    public function for_placement(string $placement): array
    {
        Hosted_Signup_Form_Placement::ensure_known($placement);

        return array_values(array_filter(
            $this->all(),
            static fn (array $form): bool => Hosted_Signup_Form_Placement::includes($form['placements'], $placement)
        ));
    }

    /**
     * @return array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}|null
     */
    public function find(string $formId): ?array
    {
        return $this->find_in_forms($formId, $this->all());
    }

    /**
     * @return array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}|null
     */
    public function find_for_placement(string $formId, string $placement): ?array
    {
        return $this->find_in_forms($formId, $this->for_placement($placement));
    }

    /**
     * @param array<int,mixed> $formIds
     * @return string[]
     */
    public function form_ids_for_placement(array $formIds, string $placement): array
    {
        $formsById = [];

        foreach ($this->for_placement($placement) as $form) {
            $formsById[$form['id']] = true;
        }

        $validatedFormIds = [];

        foreach ($formIds as $formId) {
            if (! is_string($formId) || trim($formId) === '') {
                throw new \UnexpectedValueException('Maildroppa signup form ids must be non-empty strings.');
            }

            $normalizedFormId = sanitize_text_field(trim($formId));

            if (! isset($formsById[$normalizedFormId])) {
                throw new \UnexpectedValueException('Maildroppa signup form is unavailable for this placement.');
            }

            $validatedFormIds[$normalizedFormId] = true;
        }

        return array_keys($validatedFormIds);
    }

    /**
     * @return array<int,array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}>
     */
    public function refresh(): void
    {
        if (! (new Settings())->has_valid_api_key()) {
            delete_option(self::REFRESH_STATE_OPTION_KEY);
            return;
        }

        if (! $this->acquire_refresh_lock()) {
            return;
        }

        try {
            $refreshState = $this->refresh_state();
            $nextAttemptAt = strtotime($refreshState['nextAttemptAt']);

            if (is_int($nextAttemptAt) && $nextAttemptAt > time()) {
                $this->schedule_refresh($nextAttemptAt);
                return;
            }

            $accountIdentity = (new Settings())->account_identity();
            $result = $this->apiClient->get_forms();
            if ($accountIdentity !== (new Settings())->account_identity()) {
                return;
            }

            if (empty($result['ok'])) {
                $this->store_refresh_failure((int) ($result['status'] ?? 503));
                return;
            }

            if (! array_key_exists('data', $result) || ! is_array($result['data']) || ! $this->is_list($result['data'])) {
                $this->store_refresh_failure(502);
                return;
            }

            try {
                $normalizedForms = $this->normalize_remote_forms($result['data']);
            } catch (\UnexpectedValueException $exception) {
                $this->store_refresh_failure(502);
                return;
            }

            $this->store_remote_forms($normalizedForms, $accountIdentity);
            delete_option(self::REFRESH_STATE_OPTION_KEY);
        } finally {
            delete_option(self::REFRESH_LOCK_OPTION_KEY);
        }
    }

    /**
     * @return array{forms:array<int,array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}>,isFresh:bool,isUsable:bool,fetchedAt:string}
     */
    private function cached_remote_forms(): array
    {
        $storedCache = get_option(self::CACHE_OPTION_KEY, []);

        if (! is_array($storedCache)) {
            throw new \UnexpectedValueException('Cached Maildroppa signup forms must be an object.');
        }

        if ($storedCache === [] || ($storedCache['accountIdentity'] ?? '') !== (new Settings())->account_identity()) {
            return $this->empty_cache();
        }

        if (! isset($storedCache['forms']) || ! is_array($storedCache['forms']) || ! $this->is_list($storedCache['forms'])) {
            throw new \UnexpectedValueException('Cached Maildroppa signup forms are incomplete.');
        }

        $cachedForms = $this->normalize_cached_forms($storedCache['forms']);

        $fetchedAtText = isset($storedCache['fetchedAt']) && is_string($storedCache['fetchedAt'])
            ? $storedCache['fetchedAt']
            : '';
        $fetchedAt = strtotime($fetchedAtText);
        $ageSeconds = is_int($fetchedAt) && $fetchedAt > 0 ? time() - $fetchedAt : PHP_INT_MAX;

        return [
            'forms'     => $cachedForms,
            'isFresh'   => $ageSeconds >= 0 && $ageSeconds < self::REMOTE_SIGNUP_FORMS_CACHE_TTL_SECONDS,
            'isUsable'  => $ageSeconds >= 0 && $ageSeconds < self::REMOTE_SIGNUP_FORMS_MAX_STALE_SECONDS,
            'fetchedAt' => $fetchedAtText,
        ];
    }

    /**
     * @return array{forms:array<int,array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}>,isFresh:bool,isUsable:bool,fetchedAt:string}
     */
    private function empty_cache(): array
    {
        return [
            'forms'   => [],
            'isFresh' => false,
            'isUsable' => false,
            'fetchedAt' => '',
        ];
    }

    /**
     * @param array<int,array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}> $forms
     */
    private function store_remote_forms(array $forms, string $accountIdentity): void
    {
        $cache = [
            'accountIdentity' => $accountIdentity,
            'fetchedAt' => gmdate('c'),
            'forms'     => array_values($forms),
        ];
        update_option(self::CACHE_OPTION_KEY, $cache, false);

        if (get_option(self::CACHE_OPTION_KEY, null) !== $cache) {
            throw new \RuntimeException('Maildroppa signup form cache could not be stored.');
        }
    }

    private function schedule_refresh(?int $timestamp = null): void
    {
        if (! (new Settings())->has_valid_api_key()) {
            return;
        }

        if (wp_next_scheduled(self::REFRESH_CRON_HOOK)) {
            return;
        }

        wp_schedule_single_event($timestamp ?? (time() + 1), self::REFRESH_CRON_HOOK);
    }

    private function acquire_refresh_lock(): bool
    {
        $now = time();

        if (add_option(self::REFRESH_LOCK_OPTION_KEY, $now, '', false)) {
            return true;
        }

        $lockedAt = (int) get_option(self::REFRESH_LOCK_OPTION_KEY, 0);
        if ($lockedAt > 0 && ($now - $lockedAt) < self::REFRESH_LOCK_SECONDS) {
            return false;
        }

        delete_option(self::REFRESH_LOCK_OPTION_KEY);

        return add_option(self::REFRESH_LOCK_OPTION_KEY, $now, '', false);
    }

    private function store_refresh_failure(int $status): void
    {
        $nextAttempt = time() + self::REFRESH_FAILURE_BACKOFF_SECONDS;
        update_option(self::REFRESH_STATE_OPTION_KEY, [
            'lastAttemptAt' => gmdate('c'),
            'lastStatus'    => $status > 0 ? $status : 503,
            'nextAttemptAt' => gmdate('c', $nextAttempt),
        ], false);
        $this->schedule_refresh($nextAttempt);
    }

    /**
     * @return array{lastAttemptAt:string,lastStatus:int,nextAttemptAt:string}
     */
    private function refresh_state(): array
    {
        $stored = get_option(self::REFRESH_STATE_OPTION_KEY, []);

        if (! is_array($stored)) {
            throw new \UnexpectedValueException('Maildroppa signup form refresh state must be an object.');
        }

        return [
            'lastAttemptAt' => isset($stored['lastAttemptAt']) && is_string($stored['lastAttemptAt']) ? $stored['lastAttemptAt'] : '',
            'lastStatus'    => isset($stored['lastStatus']) ? (int) $stored['lastStatus'] : 0,
            'nextAttemptAt' => isset($stored['nextAttemptAt']) && is_string($stored['nextAttemptAt']) ? $stored['nextAttemptAt'] : '',
        ];
    }

    /**
     * @param array<int,mixed> $entries
     * @return array<int,array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}>
     */
    private function normalize_remote_forms(array $entries): array
    {
        $normalizedForms = [];
        $formIds = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                throw new \UnexpectedValueException('Maildroppa signup form list entries must be objects.');
            }

            $this->require_fields($entry, [
                'id',
                'name',
                'type',
                'status',
                'publishedStatus',
                'publicUrl',
                'lastPublishedAt',
                'routePath',
                'domain',
            ]);

            $formId = $this->required_string($entry, 'id');
            $name = $this->required_string($entry, 'name', true);
            $type = $this->required_string($entry, 'type');
            $status = $this->required_string($entry, 'status');
            $publishedStatus = $this->nullable_string($entry, 'publishedStatus');
            $publicUrl = $this->nullable_string($entry, 'publicUrl');
            $this->nullable_string($entry, 'lastPublishedAt');
            $this->nullable_string($entry, 'routePath');
            $this->nullable_string($entry, 'domain');
            $placements = Hosted_Signup_Form_Placement::for_form($type, $publishedStatus, $publicUrl);

            if (! in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
                throw new \UnexpectedValueException('Maildroppa signup form status is unsupported.');
            }

            if (isset($formIds[$formId])) {
                throw new \UnexpectedValueException('Maildroppa signup form ids must be unique.');
            }

            $formIds[$formId] = true;

            if ($status !== 'ACTIVE' || $placements === []) {
                continue;
            }

            $normalizedForms[] = [
                'id'         => sanitize_text_field($formId),
                'name'       => sanitize_text_field($name),
                'type'       => $type,
                'status'     => $status,
                'placements' => $placements,
                'publicUrl'  => $type === 'PAGE'
                    ? Hosted_Signup_Form_Placement::published_landing_page_url($publicUrl)
                    : '',
            ];
        }

        return $normalizedForms;
    }

    /**
     * @param array<int,mixed> $entries
     * @return array<int,array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}>
     */
    private function normalize_cached_forms(array $entries): array
    {
        $normalizedForms = [];

        foreach ($entries as $entry) {
            if (! is_array($entry) || ! isset($entry['placements']) || ! is_array($entry['placements'])) {
                throw new \UnexpectedValueException('Cached Maildroppa signup form is incomplete.');
            }

            $formId = $this->required_string($entry, 'id');
            $name = $this->required_string($entry, 'name', true);
            $type = $this->required_string($entry, 'type');
            $status = $this->required_string($entry, 'status');
            $publicUrl = $this->required_string($entry, 'publicUrl', true);

            if ($status !== 'ACTIVE') {
                throw new \UnexpectedValueException('Cached Maildroppa signup forms must be active.');
            }
            $expectedPlacements = match ($type) {
                'INLINE' => [Hosted_Signup_Form_Placement::BLOCK, Hosted_Signup_Form_Placement::SHORTCODE, Hosted_Signup_Form_Placement::WIDGET],
                'POPUP', 'SLIDER' => [Hosted_Signup_Form_Placement::GLOBAL_WEBSITE],
                'PAGE' => [Hosted_Signup_Form_Placement::PUBLISHED_LANDING_PAGE],
                default => throw new \UnexpectedValueException('Cached Maildroppa signup form type is unsupported.'),
            };

            if ($entry['placements'] !== $expectedPlacements) {
                throw new \UnexpectedValueException('Cached Maildroppa signup form placements do not match its type.');
            }

            $normalizedForms[] = [
                'id'         => sanitize_text_field($formId),
                'name'       => sanitize_text_field($name),
                'type'       => $type,
                'status'     => $status,
                'placements' => $expectedPlacements,
                'publicUrl'  => $type === 'PAGE'
                    ? Hosted_Signup_Form_Placement::published_landing_page_url($publicUrl)
                    : '',
            ];
        }

        return $normalizedForms;
    }

    /**
     * @param array<int,array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}> $forms
     * @return array{id:string,name:string,type:string,status:string,placements:string[],publicUrl:string}|null
     */
    private function find_in_forms(string $formId, array $forms): ?array
    {
        $normalizedFormId = sanitize_text_field(trim($formId));

        if ($normalizedFormId === '') {
            return null;
        }

        foreach ($forms as $form) {
            if ($form['id'] === $normalizedFormId) {
                return $form;
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $entry
     */
    private function required_string(array $entry, string $field, bool $allowEmpty = false): string
    {
        if (! array_key_exists($field, $entry) || ! is_string($entry[$field])) {
            throw new \UnexpectedValueException('Maildroppa signup form field must be a string.');
        }

        $value = trim($entry[$field]);

        if (! $allowEmpty && $value === '') {
            throw new \UnexpectedValueException('Maildroppa signup form field cannot be empty.');
        }

        return $value;
    }

    /**
     * @param array<string,mixed> $entry
     */
    private function nullable_string(array $entry, string $field): ?string
    {
        if (! array_key_exists($field, $entry)) {
            throw new \UnexpectedValueException('Maildroppa signup form nullable field is missing.');
        }

        if ($entry[$field] === null) {
            return null;
        }

        if (! is_string($entry[$field])) {
            throw new \UnexpectedValueException('Maildroppa signup form field must be a string or null.');
        }

        return trim($entry[$field]);
    }

    /**
     * @param array<string,mixed> $entry
     * @param string[] $fields
     */
    private function require_fields(array $entry, array $fields): void
    {
        $actualFields = array_keys($entry);
        sort($actualFields);
        sort($fields);

        if (array_diff($fields, $actualFields) !== []) {
            throw new \UnexpectedValueException('Maildroppa signup form fields are missing or unsupported.');
        }
    }

    private function is_list(array $values): bool
    {
        return $values === [] || array_keys($values) === range(0, count($values) - 1);
    }
}
