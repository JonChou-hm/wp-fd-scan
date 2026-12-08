<?php

namespace Builderius\Bundle\ThemeBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;
use Builderius\Swoop\Bundle\KernelBundle\Provider\PluginsVersionsProvider;

class PluginsHooksRemovalHook extends AbstractAction
{
    private PluginsVersionsProvider $pluginsVersionsProvider;

    public function setPluginsVersionsProvider(PluginsVersionsProvider $pluginsVersionsProvider): static
    {
        $this->pluginsVersionsProvider = $pluginsVersionsProvider;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args): void
    {
        global $wp_filter;

        $pluginNames = [];
        foreach ($this->pluginsVersionsProvider->getPluginsVersions() as $name => $version) {
            if (!str_contains($name, '.php')) {
                $pluginNames[] = $name;
            }
        }

        $toRemove = [];

        foreach ($wp_filter as $hookName => $hookObj) {
            foreach ($hookObj->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    $fileName = $this->getCallbackFileName($callback['function']);
                    if ($fileName === null || !str_contains($fileName, 'wp-content/plugins')) {
                        continue;
                    }

                    $isAllowedPlugin = false;
                    foreach ($pluginNames as $pluginName) {
                        if (str_contains($fileName, $pluginName)) {
                            $isAllowedPlugin = true;
                            break;
                        }
                    }

                    if (!$isAllowedPlugin) {
                        $toRemove[] = [
                            'hook' => $hookName,
                            'function' => $callback['function'],
                            'priority' => $priority,
                        ];
                    }
                }
            }
        }

        foreach ($toRemove as $item) {
            remove_filter($item['hook'], $item['function'], $item['priority']);
        }
    }

    private function getCallbackFileName(mixed $function): ?string
    {
        try {
            if (is_array($function) && isset($function[0])) {
                if (is_object($function[0])) {
                    return (new \ReflectionClass($function[0]))->getFileName() ?: null;
                }
                if (is_string($function[0]) && class_exists($function[0])) {
                    return (new \ReflectionClass($function[0]))->getFileName() ?: null;
                }
            }
            if ($function instanceof \Closure) {
                return (new \ReflectionFunction($function))->getFileName() ?: null;
            }
            if (is_string($function) && function_exists($function)) {
                return (new \ReflectionFunction($function))->getFileName() ?: null;
            }
        } catch (\Throwable) {
        }

        return null;
    }
}