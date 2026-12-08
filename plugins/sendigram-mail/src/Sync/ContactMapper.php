<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Sync;

/**
 * Pure transform: one WordPress user (as an associative array) + a mapping of
 * Sendigram-attribute-key => WP-field-key, into a contact payload for the
 * import endpoint. System attributes become top-level keys; everything else
 * goes into the `fields` bag. The email is always the contact identity and is
 * read from `user_email`.
 */
class ContactMapper
{
    /** @var array<int,string> */
    private $systemKeys;

    /**
     * @param array<int,string> $systemKeys attribute keys that map to top-level
     *                                       contact columns (e.g. first_name).
     */
    public function __construct(array $systemKeys)
    {
        $this->systemKeys = $systemKeys;
    }

    /**
     * @param array<string,mixed> $user    e.g. ['user_email'=>..., 'first_name'=>..., 'roles'=>[...]]
     * @param array<string,string> $mapping sendigramAttributeKey => wpFieldKey
     * @return array<string,mixed>|null     null when the user has no email
     */
    public function map(array $user, array $mapping): ?array
    {
        $email = trim((string) ($user['user_email'] ?? ''));
        if ($email === '') {
            return null;
        }

        $contact = ['email' => $email];
        $fields = [];

        foreach ($mapping as $target => $wpField) {
            if ($target === 'email' || $wpField === 'user_email') {
                continue; // identity is fixed, never remapped
            }
            if (!array_key_exists($wpField, $user)) {
                continue;
            }

            $value = $user[$wpField];
            if (is_array($value)) {
                $value = implode(', ', $value);
            }
            $value = (string) $value;

            if (in_array($target, $this->systemKeys, true)) {
                $contact[$target] = $value;
            } else {
                $fields[$target] = $value;
            }
        }

        if ($fields) {
            $contact['fields'] = $fields;
        }

        return $contact;
    }
}
