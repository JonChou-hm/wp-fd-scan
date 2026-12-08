<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetAwareInterface;
use Exception;

class BuilderiusModuleDecorator implements BuilderiusModuleInterface
{
    /**
     * @throws Exception
     */
    public function __construct(protected BuilderiusModuleInterface $module)
    {
        if ($module instanceof BuilderiusContainerModuleInterface) {
            throw new Exception(
                sprintf(
                    '%s can\'t decorate classes which implements %s',
                    self::class,
                    BuilderiusContainerModuleInterface::class
                )
            );
        }
        if ($module instanceof AssetAwareInterface) {
            throw new Exception(
                sprintf(
                    '%s can\'t decorate classes which implements %s',
                    self::class,
                    AssetAwareInterface::class
                )
            );
        }
    }

    public function getName(): string
    {
        return $this->module->getName();
    }

    public function setName(string $name): static
    {
        $this->module->setName($name);

        return $this;
    }

    public function getIcon(): string
    {
        return $this->module->getIcon();
    }

    public function setIcon(string $icon): static
    {
        $this->module->setIcon($icon);

        return $this;
    }

    public function getLabel(): string
    {
        return $this->module->getLabel();
    }

    public function setLabel(string $label): static
    {
        $this->module->setLabel($label);

        return $this;
    }

    public function getRenderTemplate(): string
    {
        return $this->module->getRenderTemplate();
    }

    public function setRenderTemplate(string $template): static
    {
        $this->module->setRenderTemplate($template);

        return $this;
    }

    public function getTechnologies(): array
    {
        return $this->module->getTechnologies();
    }

    public function setTechnologies($technologies): static
    {
        $this->module->setTechnologies($technologies);

        return $this;
    }

    public function addTechnology(string $technology): static
    {
        $this->module->addTechnology($technology);

        return $this;
    }

    public function getTags(): array
    {
        return $this->module->getTags();
    }

    public function setTags(array $tags): static
    {
        $this->module->setTags($tags);

        return $this;
    }

    public function addTag(string $tag): static
    {
        $this->module->addTag($tag);

        return $this;
    }

    public function getCategory(): string
    {
        return $this->module->getCategory();
    }

    public function setCategory(string $category): static
    {
        $this->module->setCategory($category);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getSettings(): array
    {
        return $this->module->getSettings();
    }

    public function getSetting(string $name): ?BuilderiusSettingInterface
    {
        return $this->module->getSetting($name);
    }

    public function hasSetting(string $name): bool
    {
        return $this->module->hasSetting($name);
    }

    public function addSetting(BuilderiusSettingInterface $setting): static
    {
        $this->module->addSetting($setting);

        return $this;
    }

    public function setExcludedSettings(array $settings = []): static
    {
        $this->module->setExcludedSettings($settings);

        return $this;
    }

    public function getExcludedSettings(): array
    {
        return $this->module->getExcludedSettings();
    }

    public function addExcludedSettings(array $settings = []): static
    {
        $this->module->addExcludedSettings($settings);

        return $this;
    }

    public function excludeAllCssSettings(bool $excludeAllCssSettings = false): static
    {
        $this->module->excludeAllCssSettings($excludeAllCssSettings);

        return $this;
    }

    public function isAllCssSettingsExcluded(): bool
    {
        return $this->module->isAllCssSettingsExcluded();
    }

    public function isPublic(): bool
    {
        return $this->module->isPublic();
    }

    public function setPublic(bool $public): static
    {
        $this->module->setPublic($public);

        return $this;
    }

    public function getConfigVersions(): ?array
    {
        return $this->module->getConfigVersions();
    }

    public function getSortOrder(): int
    {
        return $this->module->getSortOrder();
    }
}