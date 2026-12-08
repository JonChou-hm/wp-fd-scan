<?php

namespace Builderius\Bundle\CategoryBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusCategory extends ParameterBag implements BuilderiusCategoryInterface
{
    const ID_FIELD = 'id';
    const NAME_FIELD = 'name';
    const LABEL_FIELD = 'label';
    const SORT_ORDER_FIELD = 'sortOrder';
    const GROUPS_FIELD = 'groups';
    const EDITABLE_FIELD = 'editable';
    const DEFAULT_FIELD = 'default';

    public function getId(): ?int
    {
        return $this->get(self::ID_FIELD);
    }

    public function setId(int $id): static
    {
        $this->set(self::ID_FIELD, $id);

        return $this;
    }

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

        return $this;
    }

    public function getLabel(bool $translated = true): string
    {
        return $translated === true ?
            __($this->get(self::LABEL_FIELD), 'builderius') :
            $this->get(self::LABEL_FIELD);
    }

    public function setLabel(string $label): static
    {
        $this->set(self::LABEL_FIELD, $label);

        return $this;
    }

    public function getSortOrder(): int
    {
        return $this->get(self::SORT_ORDER_FIELD, 10);
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->set(self::SORT_ORDER_FIELD, $sortOrder);

        return $this;
    }

    public function getGroups(): array
    {
        return $this->get(self::GROUPS_FIELD);
    }

    public function setGroups(array $groups): static
    {
        $this->set(self::GROUPS_FIELD, $groups);

        return $this;
    }

    public function isEditable(): bool
    {
        return $this->get(self::EDITABLE_FIELD, false);
    }

    public function setEditable(bool $editable): static
    {
        $this->set(self::EDITABLE_FIELD, $editable);

        return $this;
    }

    public function isDefault(): bool
    {
        return $this->get(self::DEFAULT_FIELD, false);
    }

    public function setDefault(bool $default): static
    {
        $this->set(self::DEFAULT_FIELD, $default);

        return $this;
    }
}
