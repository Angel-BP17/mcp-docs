<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use InvalidArgumentException;

class SsotPathException extends InvalidArgumentException implements ShouldntReport {}
