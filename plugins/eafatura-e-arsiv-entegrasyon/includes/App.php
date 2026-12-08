<?php

namespace EAEE;

use EAEE\Admin\Assets;
use EAEE\Admin\Menu;
use EAEE\Logging\Logger;
use EAEE\Rest\Ajax;
use EAEE\Services\OrderCategories;
use EAEE\Services\OrderWeightService;
use EAEE\Services\OrderSmsNotifier;
use EAEE\Services\ProductTrends;

if (!defined('ABSPATH')) exit;

class App
{
    public static function boot()
    {
        Assets::init();
        Menu::init();
        Logger::init();
        Ajax::init();
        OrderCategories::init();
        OrderWeightService::init();
        OrderSmsNotifier::init();
        ProductTrends::init();
    }
}
