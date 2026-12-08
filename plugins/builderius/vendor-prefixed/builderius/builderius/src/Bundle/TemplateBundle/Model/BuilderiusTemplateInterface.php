<?php

namespace Builderius\Bundle\TemplateBundle\Model;

use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;

interface BuilderiusTemplateInterface extends BuilderiusVCSOwnerInterface
{
    public function getBuilderModeLink(): string;

    public function setBuilderModeLink(string $link): static;

    public function getType(): string;

    public function setType(string $type): static;

    public function getHookType(): ?string;

    public function setHookType(string $type): static;

    public function getHook(): ?string;

    public function setHook(string $hook): static;

    public function getHookAcceptedArgs(): ?string;

    public function setHookAcceptedArgs(int $argsQty): static;

    public function isClearExistingHooks(): bool;

    public function setClearExistingHooks(bool $clearExistingHooks): static;

    public function getSortOrder(): int;

    public function setSortOrder(int $sortOrder): static;

    public function getApplyRulesConfig(): array;

    public function setApplyRulesConfig(array $applyRulesConfig): static;

    public function isEnabled(): bool;

    public function setIsEnabled(bool $enabled = true): static;
}
