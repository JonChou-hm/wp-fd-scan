<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!class_exists('WP_List_Table')) {
    require_once (ABSPATH . 'wp-admin/includes/class-wp-list-table.php');

    class FotkiMediaBot_Bots_WP_Table extends WP_List_Table
    {
        public function __construct()
        {
            parent::__construct([
                'singular' => __('book', 'fmb_bot_list_table'), //singular name of the listed records
                'plural' => __('books', 'fmb_bot_list_table'), //plural name of the listed records
                'ajax' => false //does this table support ajax?
            ]);
        }

        public function column_default($item, $column_name)
        {
            switch ($column_name) {
                case 'fmb_bot_name':
                case 'fmb_bot_service':
                case 'fmb_bot_token':
                    return esc_attr($item[$column_name]);
                case 'fmb_bot_not_save_media_types':
                    $not_save_photos = false;
                    $not_save_videos = false;

                    if (!empty($item[$column_name])) {
                        foreach ($item[$column_name] as $key => $value) {
                            if ($key === 'photos' && !empty($value) && $value === '1') {
                                $not_save_photos = true;
                            } elseif ($key === 'videos' && !empty($value) && $value === '1') {
                                $not_save_videos = true;
                            }
                        }
                    }

                    $html = '<div class="fmb-bot-status-group"><label for="save_photos"><input type="checkbox" class="fmb-bot-status-checkbox" id="save_photos" value="' . $item['fmb_bot_token'] . '" autocomplete="off"' . ($not_save_photos ?  '' : ' checked') . '> Photos</label> <span class="fmb-bot-status-checkbox-message"></span></div>';
                    $html .= '<div class="fmb-bot-status-group"><label for="save_videos"><input type="checkbox" class="fmb-bot-status-checkbox" id="save_videos" value="' . $item['fmb_bot_token'] . '" autocomplete="off"' . ($not_save_videos ?  '' : ' checked') . '> Videos</label> <span class="fmb-bot-status-checkbox-message"></span></div>';

                    return $html;
                default:
                    return print_r($item, true); //Show the whole array for troubleshooting purposes
            }
        }

        public function get_columns()
        {
            $columns = [
                'cb' => '<input type="checkbox" />',
                'fmb_bot_name' => __('Name', 'fotki-media-bot'),
                'fmb_bot_service' => __('Service', 'fotki-media-bot'),
                'fmb_bot_token' => __('Token', 'fotki-media-bot'),
                'fmb_bot_not_save_media_types' => __('Store media type', 'fotki-media-bot'),
            ];

            return $columns;
        }

        public function column_fmb_bot_name($item)
        {
            $is_bot_active = FotkiMediaBot_Telegram::is_webhook_enabled($item['fmb_bot_token']);

            $actions['delete'] = sprintf('<a href="?page=%s&action=%s&token=%s">Delete</a>', esc_attr($_REQUEST['page']), 'delete', esc_attr($item['fmb_bot_token']));

            if ($is_bot_active) {
                $actions['disable_webhook'] = sprintf('<a href="?page=%s&action=%s&token=%s">Disable webhook</a>', esc_attr($_REQUEST['page']), 'disable_webhook', esc_attr($item['fmb_bot_token']));
            } else {
                $actions['enable_webhook'] = sprintf('<a href="?page=%s&action=%s&token=%s">Enable webhook</a>', esc_attr($_REQUEST['page']), 'enable_webhook', esc_attr($item['fmb_bot_token']));
            }

            $status_html = '<span class="fmb-bot-status ' . ($is_bot_active ? 'enabled' : 'disabled') . '" title="' . ($is_bot_active ? __('Bot enabled', 'fotki-media-bot') : __('Bot disabled', 'fotki-media-bot')) . '">&nbsp;</span>';

            return sprintf('%1$s %2$s', $status_html . " " . esc_attr($item['fmb_bot_name']), $this->row_actions($actions));
        }

        public function prepare_items()
        {
            $columns = $this->get_columns();
            $hidden = [];
            $sortable = [];

            $this->_column_headers = [$columns, $hidden, $sortable];

            $bots = get_option(FotkiMediaBot::FOTKI_MEDIA_BOT_PREFIX . 'bots');

            $this->items = $bots;
        }
    }
}