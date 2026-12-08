<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!class_exists('FotkiMediaBot_IncomingData')) {
    class FotkiMediaBot_IncomingData
    {
        public static function init_data()
        {
            $entityBody = file_get_contents('php://input');

            $response = json_decode($entityBody, true);

            $callback_id = sanitize_text_field($_GET['callback_id']);
            $bot_token = sanitize_text_field($_GET['token']);

            if (!empty($callback_id)) {
                $current_callback_id = get_option(FotkiMediaBot::FOTKI_MEDIA_BOT_PREFIX . 'callback_id');

                if (empty($current_callback_id)) {
                    self::write_incoming_log('Callback ID in plugin is empty');
                    return;
                }

                if ($current_callback_id !== $callback_id) {
                    self::write_incoming_log('Callback ID from param not match. Param ID is '.$callback_id);
                    return;
                }
            } else {
                self::write_incoming_log('Callback ID is empty');
                return;
            }

            if (empty($bot_token)) {
                self::write_incoming_log('Bot token is empty');
                return;
            }

            $is_store_photos = self::is_store_media_by_media_type('photos', $bot_token);
            $is_store_videos = self::is_store_media_by_media_type('videos', $bot_token);

            if (!empty($response['message']['photo']) && $is_store_photos) {
                list($photo_string, $photo_data) = FotkiMediaBot_Telegram::get_telegram_photo($bot_token, $response);
                self::saveMediaStringToMediaLibrary($photo_string, $photo_data);
            }

            if (!empty($response['message']['document'])) {

                $allowed_file_types = array_search($response['message']['document']['mime_type'],
                    [
                        'jpg' => 'image/jpeg',
                        'jpeg' => 'image/jpeg',
                        'png' => 'image/png',
                        'gif' => 'image/gif',
                        'wmv' => 'video/x-ms-wmv',
                        'avi' => 'video/x-msvideo',
                        'mp4' => 'video/mp4'
                    ],
                    true
                );

                // if it's gif and option not store photos, then not store
                if (!empty($response['message']['document']['file_name']) && strpos($response['message']['document']['file_name'],'.gif.') !== FALSE && !$is_store_photos) {
                    return;
                }

                // if it's photo format and option not store photos, then not store
                if (in_array($allowed_file_types, array('jpg', 'jpeg', 'png', 'gif'),true) && !$is_store_photos) {
                    return;
                }

                // if it's video format and option not store videos, then not store
                if (in_array($allowed_file_types, array('wmv', 'avi', 'mp4'),true) && !$is_store_videos) {
                    return;
                }

                if ($allowed_file_types) {
                    list($photo_string, $photo_data) = FotkiMediaBot_Telegram::get_telegram_document($bot_token, $response);

                    $photo_data['api_file_name'] = $response['message']['document']['file_name'];

                    self::saveMediaStringToMediaLibrary($photo_string, $photo_data);
                }
            }
        }

        public static function saveMediaStringToMediaLibrary($photo_string, $photo_data)
        {
            $imageurl = $photo_data['photo_path'];
            $imageurl = stripslashes($imageurl);

            $uploads = wp_upload_dir();
            $post_id = isset($_GET['post_id']) ? sanitize_text_field((int)$_GET['post_id']) : 0;

            $ext = pathinfo(basename($imageurl), PATHINFO_EXTENSION);

            $newfilename = isset($_POST['newfilename']) ? sanitize_text_field($_POST['newfilename']) . '.' . $ext : basename($imageurl);

            $filename = wp_unique_filename($uploads['path'], $newfilename, $unique_filename_callback = null);

            $wp_filetype = wp_check_filetype($filename, null);

            $fullpathfilename = $uploads['path'] . '/' . $filename;

            try {
                $fileSaved = file_put_contents($uploads['path'] . '/' . $filename, $photo_string);

                if (!$fileSaved) {
                    self::write_incoming_log('The file cannot be saved');
                    throw new Exception("The file cannot be saved.");
                }

                $attachment = [
                    'post_mime_type' => $wp_filetype['type'],
                    'post_title' => preg_replace('/\.[^.]+$/', '', $filename),
                    'post_content' => !empty($photo_data['caption']) ? $photo_data['caption'] : '',
                    'post_status' => 'inherit',
                    'guid' => $uploads['url'] . '/' . $filename
                ];

                $attach_id = wp_insert_attachment($attachment, $fullpathfilename, $post_id);

                if (!$attach_id) {
                    self::write_incoming_log('Failed to save record into database');
                    throw new Exception("Failed to save record into database.");
                }

                update_post_meta($attach_id, '_' . FotkiMediaBot::FOTKI_MEDIA_BOT_PREFIX . 'uploaded_by_fmb', 1);

                if (isset($photo_data['sender_id'])) {
                    update_post_meta($attach_id, '_' . FotkiMediaBot::FOTKI_MEDIA_BOT_PREFIX . 'sender_id', $photo_data['sender_id']);
                }

                if (isset($photo_data['sender_username'])) {
                    update_post_meta($attach_id, '_' . FotkiMediaBot::FOTKI_MEDIA_BOT_PREFIX . 'sender_username', $photo_data['sender_username']);
                }

                if (isset($photo_data['chat_id'])) {
                    update_post_meta($attach_id, '_' . FotkiMediaBot::FOTKI_MEDIA_BOT_PREFIX . 'chat_id', $photo_data['chat_id']);
                }

                if (isset($photo_data['chat_title'])) {
                    update_post_meta($attach_id, '_' . FotkiMediaBot::FOTKI_MEDIA_BOT_PREFIX . 'chat_title', $photo_data['chat_title']);
                }

                if (!empty($photo_data['api_file_name']) && strpos($photo_data['api_file_name'], '.gif.') !== FALSE) {
                    update_post_meta($attach_id, '_' . FotkiMediaBot::FOTKI_MEDIA_BOT_PREFIX . 'media_type', 'gif');
                }

                require_once(ABSPATH . 'wp-admin' . '/includes/image.php');
                $attach_data = wp_generate_attachment_metadata($attach_id, $fullpathfilename);
                wp_update_attachment_metadata($attach_id, $attach_data);

                FotkiMediaBot::fmb_check_create_post_exists();

            } catch (Exception $e) {
                self::write_incoming_log('Save image try failed, exception was called');
            }
        }

        public static function is_store_media_by_media_type($media_type, $bot_token) {
            $bots = get_option(FotkiMediaBot::FOTKI_MEDIA_BOT_PREFIX . 'bots');

            if (!empty($bots)) {

                $i = 0;

                foreach ($bots as &$bot) {
                    foreach ($bot as $key => $value) {
                        if ($key === 'fmb_bot_token' && $value === $bot_token) {
                            return (empty($bot['fmb_bot_not_save_media_types'][$media_type]) ? true : false);
                        }
                    }
                    $i++;
                }
            }

            return false;
        }

        public static function write_incoming_log($message)
        {
            $wp_date_format = get_option('date_format');

            if ($wp_date_format) {
                $date = date(get_option('date_format') . ' H:i:s', current_time('timestamp', 0));
            } else {
                $date = date('d.m.Y H:i:s', current_time('timestamp', 0));
            }

            $log_file = ABSPATH . '/wp-content/fotki-media-bot-' . get_option(FotkiMediaBot::FOTKI_MEDIA_BOT_PREFIX . 'callback_id') . '.log';

            if ($handle = fopen($log_file, 'a')) {
                fwrite($handle, '[' . $date . '] ' . $message);
                fwrite($handle, PHP_EOL);
            }

            fclose($handle);
        }
    }
}