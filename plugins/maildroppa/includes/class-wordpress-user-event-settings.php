<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class WordPress_User_Event_Settings
{
    public const OPTION_KEY = 'maildroppa_wordpress_user_events';

    public const EVENT_USER_REGISTERED = 'wordpress.user_registered';

    public const EVENT_USER_PROFILE_UPDATED = 'wordpress.user_profile_updated';

    /**
     * @var array<string,string>
     */
    private const EVENTS = [
        self::EVENT_USER_REGISTERED      => 'WordPress user registered',
        self::EVENT_USER_PROFILE_UPDATED => 'WordPress user profile updated',
    ];

    /**
     * @var array<string,string>
     */
    private const PROPERTIES = [
        'first_name'   => 'First name',
        'last_name'    => 'Last name',
        'display_name' => 'Display name',
        'roles'        => 'WordPress roles',
    ];

    /**
     * @return array{events:string[],properties:string[]}
     */
    public function all(): array
    {
        $stored = get_option(self::OPTION_KEY, []);

        if (! is_array($stored)) {
            $stored = [];
        }

        return [
            'events'     => $this->supported_values($stored['events'] ?? [], array_keys(self::EVENTS)),
            'properties' => $this->supported_values($stored['properties'] ?? [], array_keys(self::PROPERTIES)),
        ];
    }

    public function register(): void
    {
        register_setting('maildroppa_wordpress_user_events_group', self::OPTION_KEY, [
            'type'              => 'array',
            'sanitize_callback' => [$this, 'sanitize'],
            'default'           => [
                'events'     => [],
                'properties' => [],
            ],
            'show_in_rest'      => false,
        ]);
    }

    /**
     * @param mixed $input
     * @return array{events:string[],properties:string[]}
     */
    public function sanitize($input): array
    {
        $input = is_array($input) ? $input : [];

        return [
            'events'     => $this->supported_values($input['events'] ?? [], array_keys(self::EVENTS)),
            'properties' => $this->supported_values($input['properties'] ?? [], array_keys(self::PROPERTIES)),
        ];
    }

    public function enabled(string $eventKey): bool
    {
        $this->ensure_event($eventKey);

        return in_array($eventKey, $this->all()['events'], true);
    }

    /**
     * @return string[]
     */
    public function selected_properties(): array
    {
        return $this->all()['properties'];
    }

    /**
     * @return array<string,string>
     */
    public function event_options(): array
    {
        return self::EVENTS;
    }

    /**
     * @return array<string,string>
     */
    public function property_options(): array
    {
        return self::PROPERTIES;
    }

    private function ensure_event(string $eventKey): void
    {
        if (! isset(self::EVENTS[$eventKey])) {
            throw new \UnexpectedValueException('WordPress user event is unsupported.');
        }
    }

    /**
     * @param mixed $values
     * @param string[] $supportedValues
     * @return string[]
     */
    private function supported_values($values, array $supportedValues): array
    {
        if (! is_array($values)) {
            return [];
        }

        $normalized = [];

        foreach ($values as $value) {
            if (! is_string($value)) {
                continue;
            }

            $value = sanitize_text_field($value);

            if (in_array($value, $supportedValues, true)) {
                $normalized[$value] = true;
            }
        }

        return array_keys($normalized);
    }
}
