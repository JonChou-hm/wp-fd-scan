<?php

namespace Mailster\Aws3\Aws\S3\S3Transfer\Models;

use Mailster\Aws3\Aws\Result;

final class UploadResult extends Result
{
    /**
     * @param array $data
     */
    public function __construct(array $data)
    {
        parent::__construct($data);
    }
}
