<?php

namespace Builderius\Bundle\DeliverableBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;
use Closure;
use WP_User;

abstract class AbstractBuilderiusDeliverable extends ParameterBag implements BuilderiusDeliverableInterface
{
    const ID_FIELD = 'id';
    const VERSION_FIELD = 'version';
    const TAGS_FIELD = 'tags';
    const DESCRIPTION_FIELD = 'description';
    const SUB_MODULES_FIELD = 'sub_modules';
    const SUB_MODULES_BY_TYPE_FIELD = 'sub_modules_by_type';
    const AUTHOR_FIELD = 'author';
    const CREATED_AT_FIELD = 'created_at';
    const STATUS_FIELD = 'status';

    public function getId(): int
    {
        return $this->get(self::ID_FIELD);
    }

    public function getVersion(): string
    {
        return $this->get(self::VERSION_FIELD);
    }

    public function setVersion(string $version): static
    {
        $this->set(self::VERSION_FIELD, $version);

        return $this;
    }

    public function getTags(): array
    {
        return $this->get(self::TAGS_FIELD, []);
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
        }

        $this->set(self::TAGS_FIELD, $tags);

        return $this;
    }

    public function getDescription(): string
    {
        return $this->get(self::DESCRIPTION_FIELD);
    }

    public function setDescription($description): static
    {
        $this->set(self::DESCRIPTION_FIELD, $description);

        return $this;
    }

    public function getSubModules(
        string|null $entityType = null,
        string|null $technology = null,
        string|null $type = null
    ): array {
        $field = $this->get(self::SUB_MODULES_FIELD);

        return $field instanceof Closure ? $field($entityType, $type, $technology) : $field;
    }

    public function setSubModules(array $subModules): static
    {
        $modules = [];
        $modulesByType = [];
        foreach ($subModules as $subModule) {
            $modules[$subModule->getTemplateType()][$subModule->getTemplateTechnology()][] = $subModule;
            $modulesByType[$subModule->getTemplateType()][$subModule->getTemplateTechnology()][$subModule->getType()] =
                $subModule;
        }
        $this->set(self::SUB_MODULES_FIELD, $modules);
        $this->set(self::SUB_MODULES_BY_TYPE_FIELD, $modulesByType);

        return $this;
    }

    public function getAuthor(): WP_User
    {
        return $this->get(self::AUTHOR_FIELD);
    }

    public function setAuthor(WP_User $author): static
    {
        $this->set(self::AUTHOR_FIELD, $author);

        return $this;
    }

    public function getCreatedAt(): string
    {
        return $this->get(self::CREATED_AT_FIELD);
    }

    public function setCreatedAt(string $createdAt): static
    {
        $this->set(self::CREATED_AT_FIELD, $createdAt);

        return $this;
    }

    public function getStatus(): string
    {
        return $this->get(self::STATUS_FIELD);
    }

    public function setStatus(string $status): static
    {
        $this->set(self::STATUS_FIELD, $status);

        return $this;
    }
}