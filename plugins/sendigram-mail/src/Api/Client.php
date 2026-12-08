<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Api;

/**
 * Thin Sendigram REST client over the WordPress HTTP API.
 * Authenticates with a Sanctum personal access token sent as
 * `Authorization: Bearer <token>`. The `/token/check` endpoint is the
 * token validity check (HTTP 200 + `{"valid":true}` = valid).
 */
class Client
{
    /** @var string */
    private $baseUrl;

    /** @var string */
    private $apiKey;

    public function __construct(string $baseUrl, string $apiKey)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
    }

    /**
     * Checks whether the configured token is valid by calling `/token/check`.
     * The endpoint carries no logic of its own: reaching it means the route
     * middleware (auth:sanctum + ability:open-api) already accepted the token,
     * so a successful response confirms the token is present, not revoked and
     * carries the `open-api` ability.
     *
     * Returns true on a valid token, or a WP_Error on transport failure,
     * non-200 status (401 missing/wrong token, 403 missing ability), or an
     * unexpected body.
     *
     * @return true|\WP_Error
     */
    public function checkToken()
    {
        $response = wp_remote_request($this->baseUrl . '/token/check', [
            'method' => 'GET',
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Accept' => 'application/json',
                'User-Agent' => 'sendigram-mail-wordpress',
            ],
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return new \WP_Error(
                'sendigram_mail_http_error',
                sprintf('Sendigram API returned HTTP %d.', $code),
                [
                    'http_status' => $code,
                    'api_errors'  => ErrorResponse::messages((string) wp_remote_retrieve_body($response)),
                ]
            );
        }

        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($data) || ($data['valid'] ?? null) !== true) {
            return new \WP_Error(
                'sendigram_mail_bad_response',
                'Sendigram API returned an unexpected response.'
            );
        }

        return true;
    }

    /**
     * Issues a JSON request and returns the decoded body on an expected status,
     * or a WP_Error on transport failure / unexpected status / non-JSON body.
     *
     * @param array<string,mixed> $body
     * @return array<mixed>|\WP_Error
     */
    private function request(string $method, string $path, ?array $body = null, int $expect = 200)
    {
        $args = [
            'method' => $method,
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Accept' => 'application/json',
                'User-Agent' => 'sendigram-mail-wordpress',
            ],
        ];
        if ($body !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = json_encode($body);
        }

        $response = wp_remote_request($this->baseUrl . $path, $args);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== $expect) {
            // The body names what the API objected to. It is carried as error
            // data rather than folded into the message so each caller decides
            // how to frame it — see Sync\Runner for the import case.
            return new \WP_Error(
                'sendigram_mail_http_error',
                sprintf('Sendigram API returned HTTP %d.', $code),
                [
                    'http_status' => $code,
                    'api_errors'  => ErrorResponse::messages((string) wp_remote_retrieve_body($response)),
                ]
            );
        }

        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($data)) {
            return new \WP_Error(
                'sendigram_mail_bad_response',
                'Sendigram API returned an unexpected response.'
            );
        }

        return $data;
    }

    /**
     * Lists the account's contact groups. Returns the `data` array or WP_Error.
     *
     * @return array<int,array<string,mixed>>|\WP_Error
     */
    public function listGroups()
    {
        $data = $this->request('GET', '/contacts/groups');

        return is_wp_error($data) ? $data : ($data['data'] ?? []);
    }

    /**
     * Lists mappable contact attributes. Returns the `data` array or WP_Error.
     *
     * @return array<int,array<string,mixed>>|\WP_Error
     */
    public function listFields()
    {
        $data = $this->request('GET', '/contacts/fields');

        return is_wp_error($data) ? $data : ($data['data'] ?? []);
    }

    /**
     * Imports a batch of contacts (upsert by email) into the given groups,
     * always in async mode. When $updateExisting is false, contacts whose email
     * already exists are skipped instead of updated. When $notifyUrl is given it
     * is forwarded so EMS can POST the completion summary back. Returns the
     * decoded 202 body (which carries the import_id) or WP_Error.
     *
     * @param array<int,array<string,mixed>> $contacts
     * @param array<int,int> $groupIds
     * @return array<mixed>|\WP_Error
     */
    public function importContacts(array $contacts, array $groupIds, ?string $notifyUrl = null, bool $updateExisting = true)
    {
        $body = [
            'contacts'        => array_values($contacts),
            'groups'          => array_values($groupIds),
            'mode'            => 'async',
            'update_existing' => $updateExisting,
        ];
        if ($notifyUrl !== null && $notifyUrl !== '') {
            $body['notify_url'] = $notifyUrl;
        }

        return $this->request('POST', '/contacts/import', $body, 202);
    }

    /**
     * Fetches the status row of an async import by its import_id: `processing`
     * while the EMS job is queued or running, `completed` with the summary
     * once done. A 404 (unknown id, or an older EMS without the endpoint)
     * comes back as a WP_Error carrying http_status 404. Pull counterpart of
     * the notify_url push channel.
     *
     * @return array<mixed>|\WP_Error
     */
    public function getImportStatus(string $importId)
    {
        return $this->request('GET', '/contacts/import/' . rawurlencode($importId));
    }
}
