<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

use WP_User;

final class WordPress_User_Events
{
    public const UNDELIVERED_EVENT_OPTION_KEY = 'maildroppa_undelivered_wordpress_user_event';

    private const UNDELIVERED_RETENTION_DAYS = 30;

    private WordPress_User_Event_Settings $settings;

    private WordPress_Event_Deliveries $deliveries;

    public function __construct(
        WordPress_User_Event_Settings $settings,
        WordPress_Event_Deliveries $deliveries
    ) {
        $this->settings = $settings;
        $this->deliveries = $deliveries;
    }

    public function register(): void
    {
        add_action('deleted_user', static function (int $userId): void {
            $failure = self::undelivered_event();
            if ($failure !== null && $failure['userId'] === $userId) {
                self::clear_undelivered_event();
            }
        });
        add_action('user_register', [$this, 'user_registered'], 10, 2);
        add_action('profile_update', [$this, 'user_profile_updated'], 10, 3);
        add_action(WordPress_Event_Deliveries::CRON_HOOK, [$this->deliveries, 'deliver_due']);
    }

    /**
     * @param array<string,mixed> $userData
     */
    public function user_registered(int $userId, array $userData = []): void
    {
        unset($userData);

        if (! $this->settings->enabled(WordPress_User_Event_Settings::EVENT_USER_REGISTERED)) {
            return;
        }

        try {
            $this->queue_user_event(
                WordPress_User_Event_Settings::EVENT_USER_REGISTERED,
                $this->registration_idempotency_key($userId),
                $userId
            );
        } catch (\Throwable $exception) {
            $this->remember_undelivered_user_event(
                WordPress_User_Event_Settings::EVENT_USER_REGISTERED,
                $userId,
                $exception
            );
        }
    }

    /**
     * @param array<string,mixed> $rawUserData
     */
    public function user_profile_updated(int $userId, WP_User $oldUserData, array $rawUserData = []): void
    {
        unset($oldUserData, $rawUserData);

        if (! $this->settings->enabled(WordPress_User_Event_Settings::EVENT_USER_PROFILE_UPDATED)) {
            return;
        }

        try {
            $this->queue_user_event(
                WordPress_User_Event_Settings::EVENT_USER_PROFILE_UPDATED,
                $this->profile_update_idempotency_key($userId),
                $userId
            );
        } catch (\Throwable $exception) {
            $this->remember_undelivered_user_event(
                WordPress_User_Event_Settings::EVENT_USER_PROFILE_UPDATED,
                $userId,
                $exception
            );
        }
    }

    private function queue_user_event(string $eventKey, string $idempotencyKey, int $userId): void
    {
        // Before the first connection there is no account to receive or own this event.
        if ((new Settings())->account_identity() === '') {
            return;
        }
        $user = get_userdata($userId);

        if (! $user instanceof WP_User) {
            throw new \UnexpectedValueException('WordPress user event requires an existing user.');
        }

        $email = sanitize_email($user->user_email);

        if ($email === '' || ! is_email($email)) {
            throw new \UnexpectedValueException('WordPress user event requires a valid email address.');
        }

        $occurredAtUtc = gmdate('c');

        $this->deliveries->queue(
            $eventKey,
            $idempotencyKey,
            $occurredAtUtc,
            $email,
            $this->properties($user)
        );
    }

    /**
     * @return array<string,string>
     */
    private function properties(WP_User $user): array
    {
        $properties = [];

        foreach ($this->settings->selected_properties() as $property) {
            $properties[$property] = match ($property) {
                'first_name'   => (string) $user->first_name,
                'last_name'    => (string) $user->last_name,
                'display_name' => (string) $user->display_name,
                'roles'        => implode(',', array_values($user->roles)),
                default        => throw new \UnexpectedValueException('WordPress event property is unsupported.'),
            };
        }

        return $properties;
    }

    private function registration_idempotency_key(int $userId): string
    {
        $user = get_userdata($userId);
        if (! $user instanceof WP_User) {
            throw new \UnexpectedValueException('WordPress user event requires an existing user.');
        }
        return 'wordpress:user_registered:' . hash('sha256', home_url('/') . ':' . get_current_blog_id() . ':' . $userId . ':' . $user->user_registered);
    }

    private function profile_update_idempotency_key(int $userId): string
    {
        return 'wordpress:user_profile_updated:'
            . hash('sha256', home_url('/'))
            . ':'
            . get_current_blog_id()
            . ':'
            . $userId
            . ':'
            . wp_generate_uuid4();
    }

    /**
     * @return array{count:int,eventKey:string,userId:int,failedAtUtc:string,message:string}|null
     */
    public static function undelivered_event(): ?array
    {
        $stored = get_option(self::UNDELIVERED_EVENT_OPTION_KEY, null);

        if (! is_array($stored)) {
            return null;
        }

        $eventKey = isset($stored['eventKey']) ? (string) $stored['eventKey'] : '';
        $failedAtUtc = isset($stored['failedAtUtc']) ? (string) $stored['failedAtUtc'] : '';

        if ($failedAtUtc !== '' && strtotime($failedAtUtc) < time() - self::UNDELIVERED_RETENTION_DAYS * DAY_IN_SECONDS) {
            self::clear_undelivered_event();
            return null;
        }
        if ($eventKey === '' || $failedAtUtc === '') {
            return null;
        }

        return [
            'count'       => isset($stored['count']) ? (int) $stored['count'] : 1,
            'eventKey'    => $eventKey,
            'userId'      => isset($stored['userId']) ? (int) $stored['userId'] : 0,
            'failedAtUtc' => $failedAtUtc,
            'message'     => isset($stored['message']) ? (string) $stored['message'] : '',
        ];
    }

    public static function clear_undelivered_event(): void
    {
        delete_option(self::UNDELIVERED_EVENT_OPTION_KEY);
    }

    private function remember_undelivered_user_event(string $eventKey, int $userId, \Throwable $exception): void
    {
        $stored = get_option(self::UNDELIVERED_EVENT_OPTION_KEY, []);
        $failureCount = is_array($stored) && isset($stored['count']) ? (int) $stored['count'] : 0;
        $failure = [
            'count'       => $failureCount + 1,
            'eventKey'    => $eventKey,
            'userId'      => $userId,
            'failedAtUtc' => gmdate('c'),
            'message'     => sanitize_text_field($exception->getMessage()),
        ];

        try {
            update_option(self::UNDELIVERED_EVENT_OPTION_KEY, $failure, false);

            if (function_exists('wp_trigger_error')) {
                wp_trigger_error(
                    'maildroppa_wordpress_user_events',
                    'Maildroppa could not store a WordPress user event. See the Maildroppa integrations page.',
                    E_USER_WARNING
                );
            }
        } catch (\Throwable $loggingFailure) {
            unset($loggingFailure);
        }
    }
}
