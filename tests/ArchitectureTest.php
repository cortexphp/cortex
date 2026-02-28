<?php

declare(strict_types=1);

namespace Cortex\Tests;

use Throwable;
use Cortex\Contracts\OutputParser;
use Cortex\Memory\Contracts\Store;
use Cortex\Contracts\CortexException;
use Illuminate\Support\Facades\Facade;
use Cortex\Agents\AbstractAgentBuilder;
use Cortex\Embeddings\Contracts\Embeddings;
use Cortex\Prompts\Contracts\PromptFactory;
use Cortex\Prompts\Contracts\PromptCompiler;

// arch()->preset()->php();
arch()->preset()->security();

arch()->expect('Cortex\Contracts')->toBeInterfaces();

arch()->expect('Cortex\Enums')->toBeEnums();
arch()->expect('Cortex\LLM\Enums')->toBeEnums();
arch()->expect('Cortex\Prompts\Enums')->toBeEnums();
arch()->expect('Cortex\AGUI\Enums')->toBeEnums();

arch()->expect('Cortex\Exceptions')->toExtend(Throwable::class);
arch()->expect('Cortex\Facades')->toExtend(Facade::class);
arch()->expect('Cortex\Agents\Prebuilt')->toExtend(AbstractAgentBuilder::class);

arch()->expect('Cortex\Exceptions')->toImplement(CortexException::class);
arch()->expect('Cortex\OutputParsers')->toImplement(OutputParser::class);
arch()->expect('Cortex\Embeddings\Drivers')->toImplement(Embeddings::class);
arch()->expect('Cortex\Memory\Stores')->toImplement(Store::class);
arch()->expect('Cortex\Prompts\Compilers')->toImplement(PromptCompiler::class);
arch()->expect('Cortex\Prompts\Factories')->toImplement(PromptFactory::class);
