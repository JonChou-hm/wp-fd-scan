<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;

interface BuilderiusModuleInterface
{
    public function getName(): string;

    public function setName(string $name): BuilderiusModuleInterface;

    public function getIcon(): string;

    public function setIcon(string $icon): BuilderiusModuleInterface;

    public function getLabel(): string;

    public function setLabel(string $label): BuilderiusModuleInterface;

    public function getRenderTemplate(): string;

    public function setRenderTemplate(string $template): BuilderiusModuleInterface;

    public function getTechnologies(): array;

    public function setTechnologies(array $technologies): BuilderiusModuleInterface;

    public function addTechnology(string $technology): BuilderiusModuleInterface;

    public function getTags(): array;

    public function setTags(array $tags): BuilderiusModuleInterface;

    public function addTag(string $tag): BuilderiusModuleInterface;

    public function getCategory(): string;

    public function setCategory(string $category): BuilderiusModuleInterface;

    /**
     * @return BuilderiusSettingInterface[]
     */
    public function getSettings(): array;

    public function getSetting(string $name): ?BuilderiusSettingInterface;

    public function hasSetting(string $name): bool;

    public function addSetting(BuilderiusSettingInterface $setting): BuilderiusModuleInterface;

    public function setExcludedSettings(array $settings = []): BuilderiusModuleInterface;

    public function getExcludedSettings(): array;

    public function addExcludedSettings(array $settings = []): BuilderiusModuleInterface;

    public function excludeAllCssSettings(bool $excludeAllCssSettings = false): BuilderiusModuleInterface;

    public function isAllCssSettingsExcluded(): bool;

    public function isPublic(): bool;

    public function setPublic(bool $public): BuilderiusModuleInterface;

    public function getConfigVersions(): ?array;

    public function getSortOrder(): int;
}
