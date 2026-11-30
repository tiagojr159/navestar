<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database/MigrationRunner.php';

use NaveStar\Database\MigrationRunner;

$checks = [
    '20261111_communications.sql' => true,
    '20261123_runtime_columns.php' => false,
    '20261123_runtime_tables.sql' => false,
    '20261130_player_asteroid_reserves.sql' => false,
    '20261130_shared_asteroid_combat.sql' => false,
];

foreach ($checks as $version => $expected) {
    if (MigrationRunner::isLegacyMigration($version) !== $expected) {
        fwrite(STDERR, 'Migration baseline classification failed for ' . $version . PHP_EOL);
        exit(1);
    }
}

echo "Migration runner: legacy baseline excludes unapplied runtime migrations.\n";
