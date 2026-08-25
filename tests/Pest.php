<?php

declare(strict_types=1);

use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

function testDirectory(string $name): string
{
    $token = getenv('UNIQUE_TEST_TOKEN');

    return $name.'-'.(is_string($token) && $token !== '' ? $token : (string) getmypid());
}
