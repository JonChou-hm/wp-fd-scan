<?php

namespace Builderius\Swoop\Bundle\CronBundle\Scheduler\Chain\Element;

use Builderius\Swoop\Bundle\ConditionBundle\Model\ConditionAwareInterface;
use Builderius\Swoop\Bundle\CronBundle\Model\CronCommandInterface;
use Builderius\Swoop\Bundle\CronBundle\Scheduler\CronCommandsSchedulerInterface;
use Builderius\Swoop\Bundle\HookBundle\Registry\HooksRegistryInterface;
use Builderius\Swoop\Bundle\KernelBundle\Bundle\BundleInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;
abstract class AbstractCronCommandsSchedulerChainElement implements CronCommandsSchedulerInterface, CronCommandsSchedulerChainElementInterface
{
    /**
     * @var array
     */
    private $bundles;
    /**
     * @var HooksRegistryInterface
     */
    protected $hooksRegistry;
    /**
     * @var string|null
     */
    private $pluginBaseName;
    /**
     * @var CronCommandsSchedulerChainElementInterface|null
     */
    private $successor;
    /**
     * @param ContainerInterface $container
     * @param HooksRegistryInterface $hooksRegistry
     */
    public function __construct(ContainerInterface $container, HooksRegistryInterface $hooksRegistry)
    {
        $kernel = $container->get('kernel');
        $this->bundles = $kernel->getBundles();
        $this->hooksRegistry = $hooksRegistry;
        // A bundle's owner is a package when the plugin is assembled from packages, and
        // `deactivate_<package>` never fires. The schedule is cleared when the plugin
        // file is deactivated, which is what a single-code-base bundle owner always was.
        if (!empty($kernel->getPackages())) {
            $this->pluginBaseName = $kernel->getPluginBaseName();
        }
    }
    /**
     * @inheritDoc
     */
    public function scheduleCommands(array $commands)
    {
        if (!empty($commands)) {
            foreach ($commands as $command) {
                $commandClass = get_class($command);
                $filteredBundles = array_filter($this->bundles, function (BundleInterface $bundle) use ($commandClass) {
                    if (strpos($commandClass, $bundle->getNamespace()) !== \false) {
                        return \true;
                    }
                    return \false;
                });
                /** @var BundleInterface $commandBundle */
                $commandBundle = reset($filteredBundles);
                if ($command instanceof ConditionAwareInterface && $command->hasConditions()) {
                    $evaluated = \true;
                    foreach ($command->getConditions() as $condition) {
                        if ($condition->evaluate() === \false) {
                            $evaluated = \false;
                            break;
                        }
                    }
                    if (!$evaluated) {
                        continue;
                    }
                    $this->scheduleCommand($command, $this->pluginBaseName ?? $commandBundle->getPluginName());
                } else {
                    $this->scheduleCommand($command, $this->pluginBaseName ?? $commandBundle->getPluginName());
                }
            }
        }
    }
    /**
     * @param CronCommandInterface $command
     * @param string $pluginBaseName
     */
    private function scheduleCommand(CronCommandInterface $command, $pluginBaseName)
    {
        if ($this->isApplicable($command)) {
            $this->schedule($command, $pluginBaseName);
        } elseif ($this->getSuccessor() && $this->getSuccessor()->isApplicable($command)) {
            $this->getSuccessor()->schedule($command, $pluginBaseName);
        }
    }
    /**
     * @param CronCommandsSchedulerChainElementInterface $successor
     */
    public function setSuccessor(CronCommandsSchedulerChainElementInterface $successor)
    {
        $this->successor = $successor;
    }
    /**
     * @return CronCommandsSchedulerChainElementInterface|null
     */
    protected function getSuccessor()
    {
        return $this->successor;
    }
}
