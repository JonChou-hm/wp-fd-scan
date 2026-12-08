<?php
/**
 * Outcome of building an audit file.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Nra;

final class AuditResult {

	/**
	 * @param string   $xml      windows-1251 XML; empty when there are errors
	 * @param string[] $errors   problems that prevent a valid file
	 * @param string[] $warnings things the merchant must know about the file
	 * @param array{orders:int,gross_minor:int,vat_minor:int,refunds:int,refund_minor:int} $summary
	 */
	public function __construct(
		public string $xml,
		public array $errors,
		public array $warnings,
		public array $summary
	) {}

	public function ok(): bool {
		return ! $this->errors;
	}
}
