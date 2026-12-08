<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!class_exists('FotkiMediaBot_Telegram')) {
    class FotkiMediaBot_Telegram
    {

        const TELEGRAM_API_URL = 'api.telegram.org';

        public static function set_webhook($bot_token, $callback_url)
        {
            $prepare_url = urlencode($callback_url . '&token='.$bot_token);
            $url = 'https://' . self::TELEGRAM_API_URL . '/bot' . $bot_token . '/setWebhook?url=' . $prepare_url;

            $response = wp_remote_get($url);
            $result = wp_remote_retrieve_body($response);

            if ($result) {
                return json_decode($result, true);
            }

            return false;
        }

        public static function delete_webhook($bot_token)
        {
            $url = 'https://' . self::TELEGRAM_API_URL . '/bot' . $bot_token . '/deleteWebhook';

            $response = wp_remote_get($url);
            $result = wp_remote_retrieve_body($response);

            if ($result) {
                return json_decode($result, true);
            }

            return false;
        }

        public static function get_webhook_info($bot_token)
        {
            $url = 'https://' . self::TELEGRAM_API_URL . '/bot' . $bot_token . '/getWebhookInfo';

            $response = wp_remote_get($url);
            $result = wp_remote_retrieve_body($response);

            if ($result) {
                return json_decode($result, true);
            }

            return false;
        }

        public static function is_webhook_enabled($bot_token) {
            $bot_webhook_info = self::get_webhook_info($bot_token);

            if ($bot_webhook_info['ok']) {
                return $bot_webhook_info['result']['url'];
            }

            return false;
        }

        public static function get_telegram_photo($bot_token, $data)
        {
            $photo_data = [];

            $photo_data['sender_id'] = sanitize_text_field($data['message']['from']['id']);
            $photo_data['sender_username'] = sanitize_text_field($data['message']['from']['username']);
            $photo_data['caption'] = !empty($data['message']['caption']) ? sanitize_text_field($data['message']['caption']) : '';

            $photo_data['chat_id'] = sanitize_text_field($data['message']['chat']['id']);
            $photo_data['chat_title'] = !empty($data['message']['chat']['title']) ? sanitize_text_field($data['message']['chat']['title']) : '';

            // get last photo element (last is most bigger photo)
            $photo = end($data['message']['photo']);
            $file_id = $photo['file_id'];

            $photo_path = self::get_photo_path_by_file_id($bot_token, $file_id);
            $photo_data['photo_path'] = $photo_path;

            if ($photo_path) {
                $photo = self::get_image_file_by_path($bot_token, $photo_path);

                return [$photo, $photo_data];
            }

            return false;
        }

        public static function get_telegram_document($bot_token, $data)
        {
            $photo_data = [];

            $photo_data['sender_id'] = sanitize_text_field($data['message']['from']['id']);
            $photo_data['sender_username'] = sanitize_text_field($data['message']['from']['username']);
            $photo_data['caption'] = !empty($data['message']['caption']) ? sanitize_text_field($data['message']['caption']) : '';

            $photo_data['chat_id'] = sanitize_text_field($data['message']['chat']['id']);
            $photo_data['chat_title'] = !empty($data['message']['chat']['title']) ? sanitize_text_field($data['message']['chat']['title']) : '';

            $document = $data['message']['document'];
            $file_id = $document['file_id'];

            $photo_path = self::get_photo_path_by_file_id($bot_token, $file_id);
            $photo_data['photo_path'] = $photo_path;

            if ($photo_path) {
                $photo = self::get_image_file_by_path($bot_token, $photo_path);

                return [$photo, $photo_data];
            }

            return false;
        }

        public static function get_photo_path_by_file_id($bot_token, $file_id)
        {
            $url = 'https://' . self::TELEGRAM_API_URL . '/bot' . $bot_token . '/getFile?file_id=' . $file_id;

            $response = wp_remote_get($url);
            $result = wp_remote_retrieve_body($response);

            if ($result) {
                $parsed_result = json_decode($result, true);

                if ($parsed_result['ok']) {
                    return $parsed_result['result']['file_path'];
                } else {
                    return false;
                }
            }

            return false;
        }

        public static function get_image_file_by_path($bot_token, $file_path)
        {
            $url = 'https://' . self::TELEGRAM_API_URL . '/file/bot' . $bot_token . '/' . $file_path;

            $response = wp_remote_get($url);
            $result = wp_remote_retrieve_body($response);

            return $result;
        }
    }
}
