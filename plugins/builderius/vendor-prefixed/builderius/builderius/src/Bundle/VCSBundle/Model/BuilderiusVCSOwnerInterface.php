<?php

namespace Builderius\Bundle\VCSBundle\Model;

interface BuilderiusVCSOwnerInterface
{
    public function getId(): int;

    public function getName(): string;

    public function setName(string $name): BuilderiusVCSOwnerInterface;

    public function getTitle(): string;

    public function setTitle(string $title): BuilderiusVCSOwnerInterface;

    public function getEntityType(): string;

    public function setEntityType(string $type): BuilderiusVCSOwnerInterface;

    public function getTechnology(): string;

    public function setTechnology(string $technology): BuilderiusVCSOwnerInterface;

    public function getCreatedAt(): string;

    public function setCreatedAt(string $createdAt): BuilderiusVCSOwnerInterface;

    public function getUpdatedAt(): ?string;

    public function setUpdatedAt(?string $updatedAt = null): BuilderiusVCSOwnerInterface;

    /**
     * @return BuilderiusBranchInterface[]
     */
    public function getBranches(): array;

    public function getBranch(string $name): ?BuilderiusBranchInterface;

    public function getUid(): string;

    public function getActiveBranch(): ?BuilderiusBranchInterface;

    public function setActiveBranch(BuilderiusBranchInterface $branch): BuilderiusVCSOwnerInterface;

    public function hasBranch(string $name): bool;

    /**
     * @param BuilderiusBranchInterface[] $branches
     */
    public function setBranches(array $branches): BuilderiusVCSOwnerInterface;

    public function addBranch(BuilderiusBranchInterface $branch): BuilderiusVCSOwnerInterface;

    public function getActiveBranchName(): string;

    public function setActiveBranchName(string $branchName): BuilderiusVCSOwnerInterface;

    public function getDefaultContentConfig(): array;

    public function setDefaultContentConfig(array $contentConfig): BuilderiusVCSOwnerInterface;

    public function getAuthor(): \WP_User;

    public function setAuthor(\WP_User $author): BuilderiusVCSOwnerInterface;
}