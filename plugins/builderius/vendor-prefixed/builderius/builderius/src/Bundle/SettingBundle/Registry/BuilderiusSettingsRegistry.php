<?php

namespace Builderius\Bundle\SettingBundle\Registry;

use Builderius\Bundle\SettingBundle\Checker\Setting\BuilderiusSettingCheckerInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingPathInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class BuilderiusSettingsRegistry implements BuilderiusSettingsRegistryInterface
{
    /**
     * @var BuilderiusSettingInterface[]
     */
    private array $settings = [];

    public function __construct(
        private BuilderiusSettingCheckerInterface $checker,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function addSetting(BuilderiusSettingInterface $setting): static
    {
        if ($this->checker->check($setting)) {
            foreach ($setting->getTechnologies() as $technology) {
                $this->settings[$technology][$setting->getName()] = $setting;
            }
        }

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function getSettings(string $technology, bool $sort = true): array
    {
        $settings = $this->cache->get(sprintf('builderius_%s_settings_%s', $technology, $sort));
        if (false === $settings) {
            if (isset($this->settings[$technology])) {
                $settings = $this->settings[$technology];
                /*if ($sort) {
                    $settings = $this->sortSettings($settings);
                }*/
                $this->cache->set(sprintf('builderius_%s_settings_%s', $technology, $sort), $settings);
            } else {
                $settings = [];
            }
        }

        return $settings;
    }

    /**
     * @param BuilderiusSettingInterface[] $settings
     * @return BuilderiusSettingInterface[]
     */
    private function sortSettings(array $settings): array
    {
        usort($settings, function (BuilderiusSettingInterface $a, BuilderiusSettingInterface $b) {
            $aPaths = $a->getPaths();
            /** @var BuilderiusSettingPathInterface $aPath */
            $aPath = reset($aPaths);
            $aKey = sprintf('%s/%09d', $aPath->getCategory()->getName(), $a->getSortOrder());
            $bPaths = $b->getPaths();
            /** @var BuilderiusSettingPathInterface $bPath */
            $bPath = reset($bPaths);
            $bKey = sprintf('%s/%09d', $bPath->getCategory()->getName(), $b->getSortOrder());
            if ($aKey < $bKey) {
                return -1;
            } elseif ($aKey > $bKey) {
                return 1;
            } else {
                return 0;
            }
        });

        return $settings;
    }

    public function getSetting(string $technology, string $name): ?BuilderiusSettingInterface
    {
        if ($this->hasSetting($technology, $name)) {
            return $this->getSettings($technology, false)[$name];
        }
        
        return null;
    }

    public function hasSetting(string $technology, string $name): bool
    {
        return isset($this->getSettings($technology, false)[$name]);
    }
}
