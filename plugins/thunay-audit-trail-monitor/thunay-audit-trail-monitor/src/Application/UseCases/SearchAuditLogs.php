<?php

declare(strict_types=1);

namespace ThunayAuditTrailMonitor\Application\UseCases;

use ThunayAuditTrailMonitor\Application\DTOs\SearchAuditLogsInput;
use ThunayAuditTrailMonitor\Domain\Contracts\AuditLogRepositoryInterface;
use ThunayAuditTrailMonitor\Domain\Queries\AuditLogSearchResult;

/**
 * Searches audit logs with filters and pagination.
 */
final class SearchAuditLogs {

	public function __construct(
		private readonly AuditLogRepositoryInterface $repository,
	) {
	}

	public function execute( SearchAuditLogsInput $input ): AuditLogSearchResult {
		return $this->repository->search( $input->toCriteria() );
	}
}
