<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Exception;

/** A durable database or order write failed; callers must fail closed. */
class PersistenceException extends PluginException
{
}
