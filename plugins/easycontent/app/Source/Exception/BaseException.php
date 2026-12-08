<?php

namespace EasyContent\WordPress\Source\Exception;

abstract class BaseException extends \Exception
{
    final public static function fromException(\Exception $e)
    {
        return new static($e->getMessage(), $e->getCode(), $e);
    }
}
