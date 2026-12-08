<?php

namespace Builderius\Swoop\Bundle\CronBundle\Scheduler;

use Builderius\Swoop\Bundle\CronBundle\Model\CronCommandInterface;
interface CronCommandsSchedulerInterface
{
    /**
     * @param CronCommandInterface[] $commands
     * @return void
     */
    public function scheduleCommands(array $commands);
}
