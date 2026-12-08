<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;
use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusModule extends ParameterBag implements BuilderiusModuleInterface
{
    const NAME_FIELD = 'name';
    const ICON_FIELD = 'icon';
    const PUBLIC_FIELD = 'public';
    const LABEL_FIELD = 'label';
    const RENDER_TEMPLATE_FIELD = 'renderTemplate';
    const TAGS_FIELD = 'tags';
    const TECHNOLOGIES_FIELD = 'technologies';
    const CATEGORY_FIELD = 'category';
    const SETTINGS_FIELD = 'settings';
    const EXCLUDE_SETTINGS = 'exclude_settings';
    const EXCLUDE_ALL_CSS_SETTINGS = 'exclude_all_css_settings';
    const CONFIG_VERSIONS_FIELD = 'config_versions';
    const SORT_ORDER_FIELD = 'sort_order';

    const ADD_SETTING_TAG = 'builderius_module_add_setting';

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, sanitize_text_field($name));

        return $this;
    }

    public function getIcon(): string
    {
        return $this->get(self::ICON_FIELD);
    }

    public function setIcon(string $icon): static
    {
        $this->set(self::ICON_FIELD, $icon);

        return $this;
    }

    public function getLabel(): string
    {
        return __($this->get(self::LABEL_FIELD), 'builderius');
    }

    public function setLabel(string $label): static
    {
        $this->set(self::LABEL_FIELD, sanitize_text_field($label));

        return $this;
    }

    public function getRenderTemplate(): string
    {
        return $this->get(self::RENDER_TEMPLATE_FIELD);
    }

    public function setRenderTemplate(string $template): static
    {
        $this->set(self::RENDER_TEMPLATE_FIELD, $template);

        return $this;
    }

    public function setTechnologies(array $technologies): static
    {
        $this->set(self::TECHNOLOGIES_FIELD, $technologies);

        return $this;
    }

    public function addTechnology(string $technology): static
    {
        $technologies = $this->getTechnologies();
        if (!in_array($technology, $technologies)) {
            $technologies[] = $technology;
            $this->set(self::TECHNOLOGIES_FIELD, $technologies);
        }

        return $this;
    }

    public function getTechnologies(): array
    {
        return $this->get(self::TECHNOLOGIES_FIELD, ['html']);
    }

    public function setTags(array $tags): static
    {
        $this->set(self::TAGS_FIELD, $tags);

        return $this;
    }

    public function addTag(string $tag): static
    {
        $tags = $this->getTags();
        if (!in_array($tag, $tags)) {
            $tags[] = $tag;
            $this->set(self::TAGS_FIELD, $tags);
        }

        return $this;
    }

    public function getTags(): array
    {
        return $this->get(self::TAGS_FIELD, []);
    }

    public function getCategory(): string
    {
        return $this->get(self::CATEGORY_FIELD);
    }

    public function setCategory(string $category): static
    {
        $this->set(self::CATEGORY_FIELD, $category);

        return $this;
    }

    public function getSetting(string $name): ?BuilderiusSettingInterface
    {
        if ($this->hasSetting($name)) {
            return $this->getSettings()[$name];
        }

        return null;
    }

    public function hasSetting(string $name): bool
    {
        return isset($this->getSettings()[$name]);
    }

    /**
     * @inheritDoc
     */
    public function getSettings(): array
    {
        $settings = $this->get(self::SETTINGS_FIELD, []);
        $isAllCssSettingsExcluded = $this->isAllCssSettingsExcluded();
        $excludedSettings = $this->getExcludedSettings();
        foreach ($settings as $name => $setting) {
            if ($isAllCssSettingsExcluded && $setting instanceof BuilderiusSettingCssAwareInterface) {
                unset($settings[$name]);
            }
            if (in_array($name, $excludedSettings)) {
                unset($settings[$name]);
            }
        }

        return $settings;
    }

    public function isAllCssSettingsExcluded(): bool
    {
        return $this->get(self::EXCLUDE_ALL_CSS_SETTINGS, false);
    }

    public function getExcludedSettings(): array
    {
        return $this->get(self::EXCLUDE_SETTINGS, []);
    }

    public function addSetting(BuilderiusSettingInterface $setting): static
    {
        $setting = apply_filters(self::ADD_SETTING_TAG, $setting, $this);
        $settings = $this->get(self::SETTINGS_FIELD, []);
        $settings[$setting->getName()] = $setting;
        $this->set(self::SETTINGS_FIELD, $settings);

        return $this;
    }

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setExcludedSettings(array $settings = []): static
    {
        $this->set(self::EXCLUDE_SETTINGS, $settings);

        return $this;
    }

    public function addExcludedSettings(array $settings = []): static
    {
        $exSettings = $this->get(self::EXCLUDE_SETTINGS, []);
        foreach ($settings as $setting) {
            if (!in_array($setting, $exSettings)) {
                $exSettings[] = $setting;
            }
        }
        $this->set(self::EXCLUDE_SETTINGS, $exSettings);

        return $this;
    }

    public function excludeAllCssSettings(bool $excludeAllCssSettings = false): static
    {
        $this->set(self::EXCLUDE_ALL_CSS_SETTINGS, $excludeAllCssSettings);

        return $this;
    }

    public function isPublic(): bool
    {
        return $this->get(self::PUBLIC_FIELD, true);
    }

    public function setPublic(bool $public): static
    {
        $this->set(self::PUBLIC_FIELD, $public);

        return $this;
    }

    public function getConfigVersions(): ?array
    {
        return $this->get(self::CONFIG_VERSIONS_FIELD);
    }

    public function getSortOrder(): int
    {
        return $this->get(self::SORT_ORDER_FIELD, 10);
    }
}
