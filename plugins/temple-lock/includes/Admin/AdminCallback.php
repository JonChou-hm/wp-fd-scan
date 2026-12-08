<?php

/** 
 * @package Temple
 */

namespace Inc\Admin;

use Inc\BaseController;

class AdminCallback extends BaseController
{
    public function dashboard()
    {
        return require_once($this->plugin_path . "templates/admin/temple.php");
    }

    public function settingOptionsGroup($input)
    {
        $result = $this->temple_update_tiers($input);

        if (!$result) {
            return add_settings_error('Configuration error', 401, 'Provided token is incorrect');
        }

        return $input;
    }
}
