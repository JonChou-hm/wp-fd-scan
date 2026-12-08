<?php

namespace Builderius\Bundle\TemplateBundle\Model;

use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;

class BuilderiusTemplate extends AbstractBuilderiusVCSOwner implements BuilderiusTemplateInterface
{
    const SORT_ORDER_FIELD = 'sort_order';
    const ENABLED_FIELD = 'enabled';
    const APPLY_RULES_CONFIG_FIELD = 'apply_rules_config';
    const BUILDER_MODE_LINK_FIELD = 'builder_mode_link';
    const HOOK_TYPE_FIELD = 'hook_type';
    const HOOK_FIELD = 'hook';
    const HOOK_ACCEPTED_ARGS_FIELD = 'hook_accepted_args';
    const CLEAR_EXISTING_HOOKS_FIELD = 'clear_existing_hooks';
    const TYPE_FIELD = 'type';

    const SERIALIZED_APPLY_RULES_CONFIG_GRAPHQL = 'serialized_apply_rules_config';

    public function getSortOrder(): int
    {
        return (int)$this->get(self::SORT_ORDER_FIELD, 10);
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->set(self::SORT_ORDER_FIELD, $sortOrder);

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->get(self::ENABLED_FIELD, true);
    }

    public function setIsEnabled(bool $enabled = true): static
    {
        $this->set(self::ENABLED_FIELD, $enabled);

        return $this;
    }

    /**
     * Never throws on a stored null.
     *
     * The default only applies when the key is ABSENT — a template whose
     * apply_rules_config is present but null returned null against an `: array`
     * declaration, so every read threw a TypeError. That made such a template
     * unopenable, undeletable, and, because listing iterates templates, took
     * the whole template list down with it. One bad row, no templates anywhere.
     */
    public function getApplyRulesConfig(): array
    {
        $config = $this->get(self::APPLY_RULES_CONFIG_FIELD, []);

        return is_array($config) ? $config : [];
    }

    public function setApplyRulesConfig(array $applyRulesConfig): static
    {
        $this->set(self::APPLY_RULES_CONFIG_FIELD, $applyRulesConfig);

        return $this;
    }

    public function getBuilderModeLink(): string
    {
        return (string) $this->get(self::BUILDER_MODE_LINK_FIELD, '');
    }

    public function setBuilderModeLink(string $link): static
    {
        $this->set(self::BUILDER_MODE_LINK_FIELD, $link);

        return $this;
    }

    /**
     * Same reasoning as getApplyRulesConfig(): a MISSING field must not make
     * the template unreadable.
     *
     * These getters declare non-nullable returns but read post meta that can be
     * absent — on a partially-written template each one throws a TypeError, and
     * because listing iterates templates, a single bad row takes out every
     * template on the site. Defaulting is the difference between one broken
     * template and none at all.
     */
    public function getType(): string
    {
        return (string) $this->get(self::TYPE_FIELD, 'regular');
    }

    public function setType(string $type): static
    {
        $this->set(self::TYPE_FIELD, $type);

        return $this;
    }

    public function getHookType(): ?string
    {
        return $this->get(self::HOOK_TYPE_FIELD, 'action');
    }

    public function setHookType(string $type): static
    {
        $this->set(self::HOOK_TYPE_FIELD, $type);

        return $this;
    }

    public function getHook(): ?string
    {
        return $this->get(self::HOOK_FIELD, 'builderius_content');
    }

    public function setHook(string $hook): static
    {
        $this->set(self::HOOK_FIELD, $hook);

        return $this;
    }

    public function getHookAcceptedArgs(): ?string
    {
        return $this->get(self::HOOK_ACCEPTED_ARGS_FIELD, 1);
    }

    public function setHookAcceptedArgs(int $argsQty): static
    {
        $this->set(self::HOOK_ACCEPTED_ARGS_FIELD, $argsQty);

        return $this;
    }

    public function isClearExistingHooks(): bool
    {
        return $this->get(self::CLEAR_EXISTING_HOOKS_FIELD, false);
    }

    public function setClearExistingHooks(bool $clearExistingHooks): static
    {
        $this->set(self::CLEAR_EXISTING_HOOKS_FIELD, $clearExistingHooks);

        return $this;
    }
}
