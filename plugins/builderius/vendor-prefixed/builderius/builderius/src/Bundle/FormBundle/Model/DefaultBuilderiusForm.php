<?php

namespace Builderius\Bundle\FormBundle\Model;

use Builderius\Bundle\FormBundle\Registration\BulderiusFormSubmissionPostType;

class DefaultBuilderiusForm extends AbstractBuilderiusForm
{
    public function handleSubmit(array $data): bool
    {
        unset($data['_sfName'], $data['_nonce'], $data['rest_route']);
        $sanitizedData = array_map(function ($value) {
            return is_string($value) ? sanitize_text_field($value) : $value;
        }, $data);
        if (!$this->validate($sanitizedData)) {
            return false;
        }
        $email = isset($sanitizedData['email']) ? sanitize_email($sanitizedData['email']) : '';

        if (!empty($email)) {
            unset($sanitizedData['email']);
        }

        $referer = "Invalid referer URL.";
        if (isset($_SERVER['HTTP_REFERER'])) {
            $sanitizedReferer = filter_var($_SERVER['HTTP_REFERER'], FILTER_SANITIZE_URL);
            if (filter_var($sanitizedReferer, FILTER_VALIDATE_URL)) {
                $referer = esc_url_raw($sanitizedReferer);
            }
        }

        $meta = [
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : 'Unknown',
            'ip_address' => $this->getRealIpAddress(),
        ];

        $serializedContent = json_encode([
            'referer' => $referer,
            'email'   => $email,
            'data'    => $sanitizedData,
            'meta'    => $meta
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);

        $post_id = wp_insert_post([
            'post_title'   => sanitize_text_field($this->getTitle()),
            'post_name'    => sanitize_title($this->getName()),
            'post_content' => $serializedContent,
            'post_type'    => BulderiusFormSubmissionPostType::POST_TYPE,
            'post_status'  => 'unread'
        ]);

        return !is_wp_error($post_id);
    }

    protected function getRealIpAddress(): string
    {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return sanitize_text_field($_SERVER['HTTP_CLIENT_IP']);
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return sanitize_text_field(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            return sanitize_text_field($_SERVER['REMOTE_ADDR'] === '::1' ? '127.0.0.1' : $_SERVER['REMOTE_ADDR']);
        }

        return 'Unknown';
    }
}
