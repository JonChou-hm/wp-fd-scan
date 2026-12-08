<?php

namespace Builderius\Bundle\DeliverableBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusDeliverableSubModule extends ParameterBag implements BuilderiusDeliverableSubModuleInterface
{
    const ID_FIELD = 'id';
    const NAME_FIELD = 'name';
    const ENTITY_TYPE_FIELD = 'entity_type';
    const TYPE_FIELD = 'type';
    const TECHNOLOGY_FIELD = 'technology';
    const CONTENT_CONFIG_FIELD = 'content_config';
    const CONTENT_FIELD = 'content';
    const ATTRIBUTES_FIELD = 'attributes';
    const OWNER_FIELD = 'owner';
    /**
     * Post id of the VCS owner (template/component/settings set) this sub-module
     * was generated from. Stable across renames, unlike the title, which is why
     * it — and not NAME_FIELD — identifies a sub-module when one is replaced.
     * Null on rows written before this field existed.
     */
    const OWNER_ENTITY_ID_FIELD = 'owner_entity_id';

    public function getId(): int
    {
        return $this->get(self::ID_FIELD);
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

    public function getEntityType(): string
    {
        return $this->get(self::ENTITY_TYPE_FIELD);
    }

    public function setEntityType(string $entityType): static
    {
        $this->set(self::ENTITY_TYPE_FIELD, $entityType);

        return $this;
    }

    public function getType(): string
    {
        return $this->get(self::TYPE_FIELD);
    }

    public function setType(string $type): static
    {
        $this->set(self::TYPE_FIELD, $type);

        return $this;
    }

    public function getTechnology(): string
    {
        return $this->get(self::TECHNOLOGY_FIELD);
    }

    public function setTechnology(string $technology): static
    {
        $this->set(self::TECHNOLOGY_FIELD, $technology);

        return $this;
    }

    public function getContentConfig(): array
    {
        $field = $this->get(self::CONTENT_CONFIG_FIELD);

        return $field instanceof \Closure ? $field() : $field;
    }

    public function setContentConfig(array $contentConfig): static
    {
        $this->set(self::CONTENT_CONFIG_FIELD, $contentConfig);

        return $this;
    }

    public function getContent(?string $contentType = null): mixed
    {
        $content = $this->get(self::CONTENT_FIELD);
        if ($contentType === null) {
            return $content;
        }
        if (is_array($content) && array_key_exists($contentType, $content)) {
            return $content[$contentType];
        }

        return null;
    }

    public function setContent(?array $content = null): static
    {
        $this->set(self::CONTENT_FIELD, $content);

        return $this;
    }

    public function getAttributes(): array
    {
        return $this->get(self::ATTRIBUTES_FIELD);
    }

    public function getAttribute(string $name): mixed
    {
        $attributes = $this->getAttributes();

        return $attributes[$name] ?? null;
    }

    public function setAttributes(array $attributes): static
    {
        $this->set(self::ATTRIBUTES_FIELD, $attributes);

        return $this;
    }

    public function getOwnerEntityId(): ?int
    {
        $id = $this->get(self::OWNER_ENTITY_ID_FIELD);

        return $id ? (int)$id : null;
    }

    public function setOwnerEntityId(?int $ownerEntityId): static
    {
        $this->set(self::OWNER_ENTITY_ID_FIELD, $ownerEntityId);

        return $this;
    }

    public function getOwner(): BuilderiusDeliverableInterface
    {
        $owner = $this->get(self::OWNER_FIELD);

        return $owner instanceof \Closure ? $owner() : $owner;
    }

    public function setOwner(BuilderiusDeliverableInterface $owner): static
    {
        $this->set(self::OWNER_FIELD, $owner);

        return $this;
    }
}
