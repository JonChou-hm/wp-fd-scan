<?php

namespace Rma\Helpers\Exceptions;

use Exception;

class NoResultsException extends Exception
{
    private string $path;

    public function __construct(string $key)
    {
        parent::__construct();
        $this->path = $key;
    }

    public function __toString()
    {
        /* translators: 1: The API path that no results were returned for */
        $message = sprintf(__('No Results were returned from Dev API for : %s', 'ratemyagent-official'), $this->path);
        return esc_html($message);
    }
}
