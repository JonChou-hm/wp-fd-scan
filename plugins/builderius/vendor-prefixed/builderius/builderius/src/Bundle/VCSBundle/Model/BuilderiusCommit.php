<?php

namespace Builderius\Bundle\VCSBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusCommit extends ParameterBag implements BuilderiusCommitInterface
{
    const ID_FIELD = 'id';
    const NAME_FIELD = 'name';
    const DESCRIPTION_FIELD = 'description';
    const BRANCH_ID_FIELD = 'branch_id';
    const BRANCH_FIELD = 'branch';
    const MERGED_BRANCH_NAME_FIELD = 'merged_branch_name';
    const MERGED_BRANCH_FIELD = 'merged_branch';
    const MERGED_COMMIT_NAME_FIELD = 'merged_commit_name';
    const MERGED_COMMIT_FIELD = 'merged_commit';
    const CREATED_AT_FIELD = 'created_at';
    const CONTENT_CONFIG_FIELD = 'content_config';
    const SERIALIZED_CONTENT_CONFIG_GRAPHQL = 'serialized_content_config';
    const AUTHOR_FIELD = 'author';
    const TAGS_FIELD = 'tags';
    const CONTENT_FIELD = 'content';
    const AUTOPUBLISHED_FIELD = 'autopublished';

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

    public function getDescription(): string
    {
        return $this->get(self::DESCRIPTION_FIELD);
    }

    public function setDescription(string $description): static
    {
        $this->set(self::DESCRIPTION_FIELD, $description);

        return $this;
    }

    public function getBranchId(): int
    {
        return $this->get(self::BRANCH_ID_FIELD);
    }

    public function setBranchId(int $branchId): static
    {
        $this->set(self::BRANCH_ID_FIELD, $branchId);

        return $this;
    }

    public function getBranch(): BuilderiusBranchInterface
    {
        $field = $this->get(self::BRANCH_FIELD);

        return $field instanceof \Closure ? $field() : $field;
    }

    public function setBranch(BuilderiusBranchInterface $branch): static
    {
        $this->set(self::BRANCH_FIELD, $branch);

        return $this;
    }

    public function getMergedBranchName(): ?string
    {
        return $this->get(self::MERGED_BRANCH_NAME_FIELD);
    }

    public function setMergedBranchName(?string $branchName = null): static
    {
        $this->set(self::MERGED_BRANCH_NAME_FIELD, $branchName);

        return $this;
    }

    public function getMergedBranch(): ?BuilderiusBranchInterface
    {
        $field = $this->get(self::MERGED_BRANCH_FIELD);

        return $field instanceof \Closure ? $field() : $field;
    }

    public function setMergedBranch(BuilderiusBranchInterface $branch): static
    {
        $this->set(self::MERGED_BRANCH_FIELD, $branch);

        return $this;
    }

    public function getMergedCommitName(): ?string
    {
        return $this->get(self::MERGED_COMMIT_NAME_FIELD);
    }

    public function setMergedCommitName(?string $commitName = null): static
    {
        $this->set(self::MERGED_COMMIT_NAME_FIELD, $commitName);

        return $this;
    }

    public function getMergedCommit(): ?BuilderiusCommitInterface
    {
        $field = $this->get(self::MERGED_COMMIT_FIELD);

        return $field instanceof \Closure ? $field() : $field;
    }

    public function setMergedCommit(BuilderiusCommitInterface $commit): static
    {
        $this->set(self::MERGED_COMMIT_FIELD, $commit);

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

    public function getCreatedAt(): string
    {
        return $this->get(self::CREATED_AT_FIELD);
    }

    public function setCreatedAt(string $createdAt): static
    {
        $this->set(self::CREATED_AT_FIELD, $createdAt);

        return $this;
    }

    public function getContentConfig(): array
    {
        $field = $this->get(self::CONTENT_CONFIG_FIELD);
        if (!$field instanceof \Closure) {
            return $field;
        }

        // Resolved once. The config is the largest thing a commit carries, and
        // callers that want it tend to want it repeatedly.
        $config = $field();
        $this->set(self::CONTENT_CONFIG_FIELD, $config);

        return $config;
    }

    public function setContentConfig(array $contentConfig): static
    {
        $this->set(self::CONTENT_CONFIG_FIELD, $contentConfig);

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

    public function isAutopublished(): bool
    {
        return $this->get(self::AUTOPUBLISHED_FIELD, false);
    }

    public function setAutopublished(bool $autopublished): static
    {
        $this->set(self::AUTOPUBLISHED_FIELD, $autopublished);

        return $this;
    }
}
