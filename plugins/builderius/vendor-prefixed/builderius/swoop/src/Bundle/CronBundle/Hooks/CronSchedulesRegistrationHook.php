<?php

namespace Builderius\Swoop\Bundle\CronBundle\Hooks;

use Builderius\Swoop\Bundle\CronBundle\Checker\CronSchedule\CronScheduleCheckerInterface;
use Builderius\Swoop\Bundle\CronBundle\Model\CronSchedule;
use Builderius\Swoop\Bundle\CronBundle\Model\CronScheduleInterface;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractHook;
use Builderius\Swoop\Bundle\HookBundle\Model\HookInterface;
class CronSchedulesRegistrationHook extends AbstractHook
{
    /**
     * @var CronScheduleInterface[]
     */
    private $schedules = [];
    /**
     * @var CronScheduleCheckerInterface
     */
    private $checker;
    /**
     * @param CronScheduleCheckerInterface $checker
     * @return $this
     */
    public function setChecker(CronScheduleCheckerInterface $checker)
    {
        $this->checker = $checker;
        return $this;
    }
    /**
     * @param CronScheduleInterface $schedule
     * @return $this
     */
    public function addCronSchedule(CronScheduleInterface $schedule)
    {
        if ($this->checker) {
            if ($this->checker->check($schedule)) {
                $this->schedules[$schedule->getName()] = $schedule;
            }
        } else {
            $this->schedules[$schedule->getName()] = $schedule;
        }
    }
    /**
     * @inheritDoc
     */
    public function getType(): string
    {
        return HookInterface::FILTER_TYPE;
    }
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $schedules = $args[0];
        foreach ($this->schedules as $name => $schedule) {
            $schedules[$name] = [CronSchedule::INTERVAL_FIELD => (int) $schedule->getInterval(), CronSchedule::DISPLAY_FIELD => esc_html__($schedule->getDisplay())];
        }
        return $schedules;
    }
}
