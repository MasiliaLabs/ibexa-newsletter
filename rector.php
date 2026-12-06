<?php

declare(strict_types=1);

// TestDatabase keeps `EntityManager::create()` on purpose: the ORM 2 that the lowest dependencies install has no public constructor.
return Masilia\DevTools\RectorConfig::create(__DIR__, exclude: ['tests/Support/TestDatabase.php']);
