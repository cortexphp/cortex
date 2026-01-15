<?php

declare(strict_types=1);

use Saloon\Config;
use Saloon\MockConfig;
use Cortex\Tests\TestCase;
use Saloon\Http\Faking\MockClient;

// Config::preventStrayRequests();
MockConfig::setFixturePath('tests/fixtures/sdk');

if (env('CI')) {
    // MockConfig::throwOnMissingFixtures();
}

uses(TestCase::class)
    ->in('Unit')
    ->beforeEach(fn() => MockClient::destroyGlobal());
