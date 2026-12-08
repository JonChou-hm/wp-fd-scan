<?php

namespace Resplease\Core;

use Plainwork\Core\App;
use Plainwork\Http\Router;
use Plainwork\Database\Migrator;
use Plainwork\Ui\Ui;

class Boot
{
    public function __construct(App $app)
    {
        $app->onConstruct(Migrator::class, function ($migrator) {
            $migrator
                ->register('setting', 1, [Database\SettingTable::class, 'up1'], [Database\SettingTable::class, 'down1'])
                ->register('event', 1, [Database\EventTable::class, 'up1'], [Database\EventTable::class, 'down1'])
                ->register('event', 2, [Database\EventTable::class, 'up2'], [Database\EventTable::class, 'down2'])
                ->register('attendee', 1, [Database\AttendeeTable::class, 'up1'], [Database\AttendeeTable::class, 'down1'])
                ->register('rsvp', 1, [Database\RsvpTable::class, 'up1'], [Database\RsvpTable::class, 'down1'])
            ;
        });

        $app->onConstruct(DateTimeFormatter::class, function ($dtf) use ($app) {
            $setting = $app->make(Setting::class);

            $timeFormat = $setting->get('datetime_time_format');
            if (null !== $timeFormat) {
                $dtf->setTimeFormat($timeFormat);
            }

            $dateFormat = $setting->get('datetime_date_format');
            if (null !== $dateFormat) {
                $dtf->setDateFormat($dateFormat);
            }
        });

        $app->onConstruct(TimeFactory::class, function ($timeFactory) use ($app) {
            $setting = $app->make(Setting::class);

            $weekStartsOn = $setting->get('datetime_week_starts');
            if (null !== $weekStartsOn) {
                $timeFactory->setWeekStartsOn($weekStartsOn);
            }
        });

        $app->onConstruct(Ui::class, function ($ui) {
            $ui->renderer(\Plainwork\Ui\Component\Main::class, namespace\Web\MainRenderer::class);
        });

        $app->onConstruct(Router::class, Web\Routes::class);
        $app->onConstruct(Router::class, Rest\Routes::class);
    }
}
