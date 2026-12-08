<?php

namespace Builderius\Bundle\VCSBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusBranch extends ParameterBag implements BuilderiusBranchInterface
{
    const ID_FIELD = 'id';
    const NAME_FIELD = 'name';
    const CREATED_AT_FIELD = 'created_at';
    const UPDATED_AT_FIELD = 'updated_at';
    const OWNER_ID_FIELD = 'owner_id';
    const OWNER_FIELD = 'owner';
    const BASE_BRANCH_NAME_FIELD = 'base_branch';
    const BASE_BRANCH_FIELD = 'base_branch_object';
    const BASE_COMMIT_NAME_FIELD = 'base_commit';
    const BASE_COMMIT_FIELD = 'base_commit_object';
    const ACTIVE_COMMIT_NAME_FIELD = 'active_commit';
    const ACTIVE_COMMIT_FIELD = 'active_commit_object';
    const AUTOPUBLISHED_COMMIT_NAME_FIELD = 'autopublished_commit';
    const AUTOPUBLISHED_COMMIT_FIELD = 'autopublished_commit_object';
    const COMMITS_FIELD = 'commits';
    const NOT_COMMITTED_CONFIG_FIELD = 'not_committed_config';
    const NCC_BASE_COMMIT_NAME_FIELD = 'ncc_base_commit_name';
    const AUTHOR_FIELD = 'author';
    const CONTENT_FIELD = 'content';

    const SERIALIZED_NOT_COMMITTED_CONFIG_GRAPHQL = 'serialized_not_committed_config';
    const BASE_BRANCH_NAME_GRAPHQL = 'base_branch_name';
    const BASE_BRANCH_GRAPHQL = 'base_branch';
    const BASE_COMMIT_NAME_GRAPHQL = 'base_commit_name';
    const BASE_COMMIT_GRAPHQL = 'base_commit';
    const ACTIVE_COMMIT_NAME_GRAPHQL = 'active_commit_name';
    const ACTIVE_COMMIT_GRAPHQL = 'active_commit';
    const PUBLISHED_COMMIT_NAME_GRAPHQL = 'published_commit_name';
    const PUBLISHED_COMMIT_GRAPHQL = 'published_commit';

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

    public function getOwnerId(): int
    {
        return $this->get(self::OWNER_ID_FIELD);
    }

    public function setOwnerId(int $ownerId): static
    {
        $this->set(self::OWNER_ID_FIELD, $ownerId);

        return $this;
    }

    public function getOwner(): ?BuilderiusVCSOwnerInterface
    {
        $field = $this->get(self::OWNER_FIELD);
        $owner = $field instanceof \Closure ? $field() : $field;

        // The factory's closure reads through a cache whose MISS value is
        // `false`, and returns it unchanged when the owner post cannot be
        // resolved. Normalised here as well as there, so a sentinel can never
        // reach a caller whatever fills the field.
        return $owner instanceof BuilderiusVCSOwnerInterface ? $owner : null;
    }

    public function setOwner(BuilderiusVCSOwnerInterface $owner): static
    {
        $this->set(self::OWNER_FIELD, $owner);

        return $this;
    }

    public function getBaseBranchName(): ?string
    {
        return $this->get(self::BASE_BRANCH_NAME_FIELD);
    }

    public function setBaseBranchName(?string $branchName = null): static
    {
        $this->set(self::BASE_BRANCH_NAME_FIELD, $branchName);

        return $this;
    }

    public function getBaseBranch(): ?BuilderiusBranchInterface
    {
        $field = $this->get(self::BASE_BRANCH_FIELD);

        return $field instanceof \Closure ? $field() : $field;
    }

    public function setBaseBranch(BuilderiusBranchInterface $branch): static
    {
        $this->set(self::BASE_BRANCH_FIELD, $branch);

        return $this;
    }

    public function getBaseCommitName(): ?string
    {
        return $this->get(self::BASE_COMMIT_NAME_FIELD);
    }

    public function setBaseCommitName(?string $commitName = null): static
    {
        $this->set(self::BASE_COMMIT_NAME_FIELD, $commitName);

        return $this;
    }

    public function getBaseCommit(): ?BuilderiusCommitInterface
    {
        $field = $this->get(self::BASE_COMMIT_FIELD);

        return $field instanceof \Closure ? $field() : $field;
    }

    public function setBaseCommit(BuilderiusCommitInterface $commit): static
    {
        $this->set(self::BASE_COMMIT_FIELD, $commit);

        return $this;
    }

    public function getActiveCommitName(): ?string
    {
        $field = $this->get(self::ACTIVE_COMMIT_NAME_FIELD);

        return $field instanceof \Closure ? $field() : $field;
    }

    public function setActiveCommitName(?string $commitName = null): static
    {
        $this->set(self::ACTIVE_COMMIT_NAME_FIELD, $commitName);

        return $this;
    }

    public function getActiveCommit(): ?BuilderiusCommitInterface
    {
        if ($activeCommitName = $this->getActiveCommitName()) {
            return $this->getCommit($activeCommitName);
        }

        return null;
    }

    public function setActiveCommit(BuilderiusCommitInterface $commit): static
    {
        $this->set(self::ACTIVE_COMMIT_FIELD, $commit);

        return $this;
    }

    public function getAutopublishedCommitName(): ?string
    {
        return $this->get(self::AUTOPUBLISHED_COMMIT_NAME_FIELD);
    }

    public function setAutopublishedCommitName(?string $commitName = null): static
    {
        $this->set(self::AUTOPUBLISHED_COMMIT_NAME_FIELD, $commitName);

        return $this;
    }

    public function getAutopublishedCommit(): ?BuilderiusCommitInterface
    {
        if ($publishedCommitName = $this->getAutopublishedCommitName()) {
            return $this->getCommit($publishedCommitName);
        }

        return null;
    }

    public function setAutopublishedCommit(BuilderiusCommitInterface $commit): static
    {
        $this->set(self::AUTOPUBLISHED_COMMIT_FIELD, $commit);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getCommits(): array
    {
        $field = $this->get(self::COMMITS_FIELD);

        return $field instanceof \Closure ? $field() : $field;
    }

    public function hasCommit(string $name): bool
    {
        $commits = $this->getCommits();
        
        return isset($commits[$name]);
    }

    public function getCommit(string $name): ?BuilderiusCommitInterface
    {
        if ($this->hasCommit($name)) {
            return $this->getCommits()[$name];
        }
        
        return null;
    }

    /**
     * @inheritDoc
     */
    public function setCommits(array $commits): static
    {
        /** @var BuilderiusCommitInterface $commit */
        foreach ($commits as $commit) {
            $commit->setBranch($this);
        }
        $this->set(self::COMMITS_FIELD, $commits);
        
        return $this;
    }

    public function addCommit(BuilderiusCommitInterface $commit): static
    {
        $commits = $this->getCommits();
        $commit->setBranch($this);
        $commits[$commit->getId()] = $commit;
        $this->set(self::COMMITS_FIELD, $commits);
        
        return $this;
    }

    public function getNotCommittedConfig(): array
    {
        $field = $this->get(self::NOT_COMMITTED_CONFIG_FIELD);

        return $field instanceof \Closure ? $field() : $field;
    }

    public function setNotCommittedConfig(array $contentConfig): static
    {
        $this->set(self::NOT_COMMITTED_CONFIG_FIELD, $contentConfig);

        return $this;
    }

    public function getNccBaseCommitName(): string
    {
        $field = $this->get(self::NCC_BASE_COMMIT_NAME_FIELD);

        return $field instanceof \Closure ? $field() : $field;
    }

    public function setNccBaseCommitName(string $name): static
    {
        $this->set(self::NCC_BASE_COMMIT_NAME_FIELD, $name);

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
        $field = $this->get(self::CONTENT_FIELD);

        if ($field instanceof \Closure) {
            return $field($contentType);
        } else {
            $content = $this->get(self::CONTENT_FIELD);
            if ($contentType === null) {
                return $content;
            }
            if (is_array($content) && array_key_exists($contentType, $content)) {
                return $content[$contentType];
            }

            return null;
        }
    }

    public function setContent(?array $content = null): static
    {
        $this->set(self::CONTENT_FIELD, $content);

        return $this;
    }
}
