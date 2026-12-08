<?php

namespace Builderius\Bundle\SavedFragmentBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusSavedFragment extends ParameterBag implements BuilderiusSavedFragmentInterface
{
    const ID_FIELD = 'id';
    const NAME_FIELD = 'name';
    const TITLE_FIELD = 'title';
    const DESCRIPTION_FIELD = 'description';
    const CATEGORY_FIELD = 'category';
    const TAGS_FIELD = 'tags';
    const TYPE_FIELD = 'type';
    const TECHNOLOGIES_FIELD = 'technologies';
    const DYNAMIC_CONTENT_CONFIG_FIELD = 'dynamic_content_config';
    const STATIC_CONTENT_CONFIG_FIELD = 'static_content_config';
    const SERIALIZED_DYNAMIC_CONTENT_CONFIG_GRAPHQL = 'serialized_dynamic_content_config';
    const SERIALIZED_STATIC_CONTENT_CONFIG_GRAPHQL = 'serialized_static_content_config';
    const CREATED_AT_FIELD = 'created_at';
    const UPDATED_AT_FIELD = 'updated_at';
    const AUTHOR_FIELD = 'author';
    const IMAGE_FIELD = 'image';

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

    public function getTitle(): string
    {
        return __($this->get(self::TITLE_FIELD), 'builderius');
    }

    public function setTitle(string $title): static
    {
        $this->set(self::TITLE_FIELD, sanitize_text_field($title));

        return $this;
    }

    public function getDescription(): string
    {
        return __($this->get(self::DESCRIPTION_FIELD), 'builderius');
    }

    public function setDescription(string $description): static
    {
        $this->set(self::DESCRIPTION_FIELD, sanitize_text_field($description));

        return $this;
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
            $this->setTags($tags);
        }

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

    public function getTechnologies(): array
    {
        return $this->get(self::TECHNOLOGIES_FIELD, []);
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

    public function getDynamicContentConfig(): array
    {
        return $this->get(self::DYNAMIC_CONTENT_CONFIG_FIELD);
    }

    public function setDynamicContentConfig(array $contentConfig): static
    {
        $this->set(self::DYNAMIC_CONTENT_CONFIG_FIELD, $contentConfig);

        return $this;
    }

    public function getStaticContentConfig(): array
    {
        return $this->get(self::STATIC_CONTENT_CONFIG_FIELD);
    }

    public function setStaticContentConfig(array $contentConfig): static
    {
        $this->set(self::STATIC_CONTENT_CONFIG_FIELD, $contentConfig);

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

    public function getUpdatedAt(): ?string
    {
        return $this->get(self::UPDATED_AT_FIELD);
    }

    public function setUpdatedAt(?string $updatedAt = null): static
    {
        $this->set(self::UPDATED_AT_FIELD, $updatedAt);

        return $this;
    }

    public function getAuthor(): \WP_User
    {
        return $this->get(self::AUTHOR_FIELD);
    }

    public function setAuthor(\WP_User $author): static
    {
        $this->set(self::AUTHOR_FIELD, $author);

        return $this;
    }

    public function getImage(): string
    {
        return $this->get(self::IMAGE_FIELD);
    }

    public function setImage(string $image): static
    {
        $this->set(self::IMAGE_FIELD, $image);

        return $this;
    }
}