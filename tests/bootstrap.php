<?php

declare(strict_types=1);

// Minimal bootstrap so the pure detection core can be tested without a
// running Nextcloud server. Classes under lib/ that depend on OCP are
// not loaded by the unit tests in tests/unit.

require_once __DIR__ . '/../vendor/autoload.php';
