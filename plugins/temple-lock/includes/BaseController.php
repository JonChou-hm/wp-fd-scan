<?php

/** 
 * @package Temple
 */

namespace Inc;

class BaseController
{
    public  $plugin_path;

    public function __construct()
    {
        $this->plugin_path = plugin_dir_path(dirname(__FILE__, 1));
    }

    public function temple_api_call($url, $input=null)
    {
        if (!$input) {
            $input = get_option('temple_bearer_token');
        }
        $response = wp_remote_get(TEMPLE_API_URL . $url, array(
            'headers'     => array(
                'Accept'        => 'application/json',
                'Authorization' => 'Basic ' . $input,
                'Content-Type'  => 'application/json'
            ),
        ));
        if (is_wp_error($response)) {
            return null;
        }
        return json_decode(wp_remote_retrieve_body($response), true);
    }

    public function temple_tiers()
    {
        if ($temple_tiers = get_option('temple_tiers')) {
            $mapped_tiers = array();
            foreach ($temple_tiers as $tier) {
                $mapped_tiers[$tier["id"]] = $tier;
            }
            return $mapped_tiers;
        }
    }

    public function temple_update_tiers($key = null)
    {
        $response = $this->temple_api_call('/tiers', $key);

        if (!$response || !array_key_exists('data', $response)) {
            return false;
        }

        update_option('temple_tiers', $response['data']);
        return true;
    }

    public function temple_tier_is_unlocked($lock_id)
    {
        $unlocked = false;

        if (isset($_SESSION['temple_key'])) {
            $transient_id = md5("temple_tier_is_unlocked_" . $_SESSION['temple_key'] . "-" . $lock_id);
            $transient_value = get_transient($transient_id);

            if ($transient_value !== false) {
                return !!$transient_value;
            }

            $response = $this->temple_api_call('/tiers/'.$lock_id.'/access?token='.$_SESSION['temple_key']);

            if ($response && isset($response['data']) && $response['data']['is_unlocked']) {
                $unlocked = true;
            }

            if ($response) {
                set_transient($transient_id, $unlocked ? true : '', 5);
            }
        }

        return $unlocked;
    }
}
