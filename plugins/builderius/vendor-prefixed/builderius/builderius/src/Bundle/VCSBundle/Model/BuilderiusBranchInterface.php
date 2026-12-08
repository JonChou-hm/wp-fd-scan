<?php

namespace Builderius\Bundle\VCSBundle\Model;

interface BuilderiusBranchInterface
{
    public function getId(): int;

    public function getName(): string;

    public function setName(string $name): BuilderiusBranchInterface;

    public function getCreatedAt(): string;

    public function setCreatedAt(string $createdAt): BuilderiusBranchInterface;

    public function getUpdatedAt(): ?string;

    public function setUpdatedAt(?string $updatedAt = null): BuilderiusBranchInterface;

    public function getOwnerId(): int;

    public function setOwnerId(int $ownerId): BuilderiusBranchInterface;

    /**
     * The entity this branch belongs to, or null when its post is gone.
     *
     * Nullable like every other relation here, and for the same reason: a branch
     * can outlive its entity. Repeated starter installs leave them behind in
     * numbers — 428 of 441 branches on one dev site — and a non-nullable return
     * turned "this branch has no entity" into a fatal the moment anything walked
     * an older commit group.
     */
    public function getOwner(): ?BuilderiusVCSOwnerInterface;

    public function setOwner(BuilderiusVCSOwnerInterface $owner): BuilderiusBranchInterface;

    public function getBaseBranchName(): ?string;

    public function setBaseBranchName(?string $branchName = null): BuilderiusBranchInterface;

    public function getBaseBranch(): ?BuilderiusBranchInterface;

    public function setBaseBranch(BuilderiusBranchInterface $branch): BuilderiusBranchInterface;

    public function getBaseCommitName(): ?string;

    public function setBaseCommitName(?string $commitName = null): BuilderiusBranchInterface;

    public function getBaseCommit(): ?BuilderiusCommitInterface;

    public function setBaseCommit(BuilderiusCommitInterface $commit): BuilderiusBranchInterface;

    public function getActiveCommitName(): ?string;

    public function setActiveCommitName(?string $commitName = null): BuilderiusBranchInterface;

    public function getActiveCommit(): ?BuilderiusCommitInterface;

    public function setActiveCommit(BuilderiusCommitInterface $commit): BuilderiusBranchInterface;

    public function getAutopublishedCommitName(): ?string;

    public function setAutopublishedCommit(BuilderiusCommitInterface $commit): BuilderiusBranchInterface;

    public function setAutopublishedCommitName(?string $commitName = null): BuilderiusBranchInterface;

    public function getAutopublishedCommit(): ?BuilderiusCommitInterface;

    /**
     * @return BuilderiusCommitInterface[]
     */
    public function getCommits(): array;

    public function hasCommit(string $name): bool;

    public function getCommit(string $name): ?BuilderiusCommitInterface;

    /**
     * @param BuilderiusCommitInterface[] $commits
     */
    public function setCommits(array $commits): BuilderiusBranchInterface;

    public function addCommit(BuilderiusCommitInterface $commit): BuilderiusBranchInterface;

    public function getNotCommittedConfig(): array;

    public function setNotCommittedConfig(array $contentConfig): BuilderiusBranchInterface;

    public function getNccBaseCommitName(): string;

    public function setNccBaseCommitName(string $name): BuilderiusBranchInterface;

    public function getAuthor(): \WP_User;

    public function setAuthor(\WP_User $author): BuilderiusBranchInterface;

    public function getContent(?string $contentType = null): mixed;

    public function setContent(?array $content = null): BuilderiusBranchInterface;
}
