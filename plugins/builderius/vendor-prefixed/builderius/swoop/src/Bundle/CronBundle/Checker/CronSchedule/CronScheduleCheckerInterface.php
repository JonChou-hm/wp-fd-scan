<?php

namespace Builderius\Swoop\Bundle\CronBundle\Checker\CronSchedule;

use Builderius\Swoop\Bundle\CronBundle\Model\CronScheduleInterface;
interface CronScheduleCheckerInterface
{
    /**
     * @param CronScheduleInterface $schedule
     * @return boolean
     */
    public function check(CronScheduleInterface $schedule);
}
