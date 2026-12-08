<?php
defined('ABSPATH') || exit;

class LFLISTER_Error {
    public static function rest(string $code, string $message, int $status, array $data = [], ?int $retry_after = null, ?string $request_id = null) {
        $request_id = $request_id ?: wp_generate_uuid4();
        $payload = [
            'code'       => $code,
            'message'    => $message,
            'status'     => $status,
            'request_id' => $request_id,
        ];
        if ($retry_after !== null) $payload['retry_after'] = $retry_after;
        if (!empty($data))         $payload['data'] = $data;
        $response = new WP_REST_Response($payload, $status);
        $response->header('X-LFLISTER-Request-ID', $request_id);
        return $response;
    }

    public static function from_exception(\Throwable $e, ?string $request_id = null) {
        return self::rest(
            'lflister_internal_error',
            $e->getMessage(),
            500,
            ['type' => get_class($e)],
            null,
            $request_id
        );
    }

    public static function permission_denied(string $cap) {
        return self::rest(
            'lflister_auth_cap_missing',
            __('You do not have permission to do that.', 'lafactory-lister-for-ebay'),
            403,
            ['cap' => $cap]
        );
    }
}
