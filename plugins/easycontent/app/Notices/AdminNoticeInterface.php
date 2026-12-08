<?php

namespace EasyContent\WordPress\Notices;

interface AdminNoticeInterface
{
    const TYPE_SUCCESS = 'success';
    const TYPE_ERROR   = 'error';
    const TYPE_INFO    = 'info';
    const TYPE_WARNING = 'warning';

    public function getType();
    public function getMessage();
    public function isDismissible();
}
