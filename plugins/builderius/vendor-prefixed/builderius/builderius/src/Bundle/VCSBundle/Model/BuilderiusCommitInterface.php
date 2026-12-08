<?php

namespace Builderius\Bundle\VCSBundle\Model;

interface BuilderiusCommitInterface
{
    public function getId(): int;

    public function getName(): string;

    public function setName(string $name): BuilderiusCommitInterface;

    public function getDescription(): string;

    public function setDescription(string $description): BuilderiusCommitInterface;

    public function getBranchId(): int;

    public function setBranchId(int $branchId): BuilderiusCommitInterface;

    public function getBranch(): BuilderiusBranchInterface;

    public function setBranch(BuilderiusBranchInterface $branch): BuilderiusCommitInterface;

    public function getMergedBranchName(): ?string;

    public function setMergedBranchName(?string $branchName = null): BuilderiusCommitInterface;

    public function getMergedBranch(): ?BuilderiusBranchInterface;

    public function setMergedBranch(BuilderiusBranchInterface $branch): BuilderiusCommitInterface;

    public function getMergedCommitName(): ?string;

    public function setMergedCommitName(?string $commitName = null): BuilderiusCommitInterface;

    public function getMergedCommit(): ?BuilderiusCommitInterface;

    public function setMergedCommit(BuilderiusCommitInterface $commit): BuilderiusCommitInterface;

    public function getCreatedAt(): string;

    public function setCreatedAt(string $createdAt): BuilderiusCommitInterface;

    public function getContentConfig(): array;

    public function setContentConfig(array $contentConfig): BuilderiusCommitInterface;

    public function getAuthor(): \WP_User;

    public function setAuthor(\WP_User $author): BuilderiusCommitInterface;

    public function getTags(): array;

    public function setTags(array $tags): BuilderiusCommitInterface;

    public function getContent(?string $contentType = null): mixed;

    public function setContent(?array $content = null): BuilderiusCommitInterface;

    public function isAutopublished(): bool;

    public function setAutopublished(bool $autopublished): BuilderiusCommitInterface;
}
