<?php

/**
 * Basic exception.
 *
 * Please report bugs on https://github.com/matthiasmullie/minify/issues
 *
 * @author Matthias Mullie <minify@mullie.eu>
 * @copyright Copyright (c) 2012, Matthias Mullie. All rights reserved
 * @license MIT License
 */

namespace SoftminalCache\App\Vendor\Minify\Exceptions;

use SoftminalCache\App\Vendor\Minify\Exception;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Basic Exception Class.
 *
 * @author Matthias Mullie <minify@mullie.eu>
 */
abstract class BasicException extends Exception {}
