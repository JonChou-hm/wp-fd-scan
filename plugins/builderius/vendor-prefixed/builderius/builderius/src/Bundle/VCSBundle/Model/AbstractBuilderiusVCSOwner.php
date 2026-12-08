<?php

namespace Builderius\Bundle\VCSBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;
use Closure;
use WP_User;

abstract class AbstractBuilderiusVCSOwner extends ParameterBag implements BuilderiusVCSOwnerInterface
{
    const ID_FIELD = 'id';
    const UID_FIELD = 'uid';
    const NAME_FIELD = 'name';
    const TITLE_FIELD = 'title';
    const ENTITY_TYPE_FIELD = 'entity_type';
    const TECHNOLOGY_FIELD = 'technology';
    const CREATED_AT_FIELD = 'created_at';
    const UPDATED_AT_FIELD = 'updated_at';
    const ACTIVE_BRANCH_NAME_FIELD = 'active_branch';
    const ACTIVE_BRANCH_FIELD = 'active_branch_object';
    const DEFAULT_CONTENT_CONFIG_FIELD = 'default_content_config';
    const BRANCHES_FIELD = 'branches';
    const AUTHOR_FIELD = 'author';
    const ACTIVE_BRANCH_NAME_GRAPHQL = 'active_branch_name';
    /**
     * @noinspection PhpUnused
     */
    const ACTIVE_BRANCH_GRAPHQL = 'active_branch';
    const BRANCH_GRAPHQL = 'branch';

    /**
     * DEFAULTS RATHER THAN TYPE ERRORS.
     *
     * These getters declare non-nullable returns but read post meta that can be
     * missing on a partially-written entity. Each one then threw a TypeError,
     * and because every listing iterates entities, ONE incomplete row made the
     * whole list — templates, components, settings sets — fail with an error
     * naming a getter rather than the row at fault. A default surfaces the bad
     * entity instead of hiding every good one behind it.
     */
    public function getId(): int
    {
        return (int) $this->get(self::ID_FIELD, 0);
    }

    /**
     * The entity's identity, which survives what its ID and slug do not. Empty
     * only for an owner reconstructed from a record written before uids existed
     * - see BuilderiusVCSOwnerUid.
     */
    public function getUid(): string
    {
        return (string) $this->get(self::UID_FIELD, '');
    }

    public function getName(): string
    {
        return (string) $this->get(self::NAME_FIELD, '');
    }

    public function setName($name): static
    {
        $this->set(self::NAME_FIELD, $name);

        return $this;
    }

    public function getTitle(): string
    {
        return (string) $this->get(self::TITLE_FIELD, '');
    }

    public function setTitle($title): static
    {
        $this->set(self::TITLE_FIELD, $title);

        return $this;
    }

    public function getEntityType(): string
    {
        return (string) $this->get(self::ENTITY_TYPE_FIELD, '');
    }

    public function setEntityType(string $type): static
    {
        $this->set(self::ENTITY_TYPE_FIELD, $type);

        return $this;
    }

    public function getTechnology(): string
    {
        return (string) $this->get(self::TECHNOLOGY_FIELD, '');
    }

    public function setTechnology(string $technology): static
    {
        $this->set(self::TECHNOLOGY_FIELD, $technology);

        return $this;
    }

    public function getCreatedAt(): string
    {
        return (string) $this->get(self::CREATED_AT_FIELD, '');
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

    public function getActiveBranchName(): string
    {
        $field = $this->get(self::ACTIVE_BRANCH_NAME_FIELD);

        return $field instanceof Closure ? $field() : $field;
    }

    public function setActiveBranchName(string $branchName): static
    {
        $this->set(self::ACTIVE_BRANCH_NAME_FIELD, $branchName);

        return $this;
    }

    public function getActiveBranch(): ?BuilderiusBranchInterface
    {
        $activeBranch = $this->get(self::ACTIVE_BRANCH_FIELD);
        if (!$activeBranch) {
            if ($activeBranchName = $this->getActiveBranchName()) {
                $activeBranch = $this->getBranch($activeBranchName);
                if ($activeBranch) {
                    $this->setActiveBranch($activeBranch);
                }
            }
        }

        return $activeBranch;
    }

    public function setActiveBranch(BuilderiusBranchInterface $branch): static
    {
        $this->set(self::ACTIVE_BRANCH_FIELD, $branch);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getBranches(): array
    {
        $field = $this->get(self::BRANCHES_FIELD);

        return $field instanceof Closure ? $field() : $field;
    }

    public function getBranch(string $name): ?BuilderiusBranchInterface
    {
        if ($this->hasBranch($name)) {
            return $this->getBranches()[$name];
        }
        
        return null;
    }

    public function hasBranch(string $name): bool
    {
        $branches = $this->getBranches();

        return isset($branches[$name]);
    }
    
    /**
     * @inheritDoc
     */
    public function setBranches(array $branches): static
    {
        $branchesByNames = [];
        /** @var BuilderiusBranchInterface $branch */
        foreach ($branches as $branch) {
            $branch->setOwner($this);
            $branchesByNames[$branch->getName()] = $branch;
        }
        $this->set(self::BRANCHES_FIELD, $branchesByNames);

        return $this;
    }

    public function addBranch(BuilderiusBranchInterface $branch): static
    {
        $branches = $this->getBranches();
        $branch->setOwner($this);
        $branches[$branch->getId()] = $branch;
        $this->set(self::BRANCHES_FIELD, $branches);

        return $this;
    }

    public function getDefaultContentConfig(): array
    {
        $field = $this->get(self::DEFAULT_CONTENT_CONFIG_FIELD);

        return $field instanceof Closure ? $field() : $field;
    }

    public function setDefaultContentConfig($contentConfig): static
    {
        $this->set(self::DEFAULT_CONTENT_CONFIG_FIELD, $contentConfig);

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
}
