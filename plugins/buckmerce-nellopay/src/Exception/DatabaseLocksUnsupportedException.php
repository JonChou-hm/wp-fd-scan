<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Exception;

/**
 * The database gave the installer no named lock it verifiably owns (ADR-0023). Without one,
 * two workers could prepare a payment for the same order, so nothing is installed.
 */
final class DatabaseLocksUnsupportedException extends PersistenceException
{
}
