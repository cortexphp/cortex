<?php

declare(strict_types=1);

namespace Cortex\Tests;

use Throwable;
use Cortex\Contracts\OutputParser;
use Illuminate\Support\Facades\Facade;

// arch()->preset()->php();
arch()->preset()->security();

arch()->expect('Cortex\Contracts')->toBeInterfaces();
arch()->expect('Cortex\Enums')->toBeEnums();
arch()->expect('Cortex\Exceptions')->toExtend(Throwable::class);
arch()->expect('Cortex\Facades')->toExtend(Facade::class);
arch()->expect('Cortex\OutputParsers')->toImplement(OutputParser::class);
