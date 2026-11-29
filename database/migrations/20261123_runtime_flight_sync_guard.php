<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $column = $pdo->prepare('SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $column->execute(['ships', 'last_flight_sync_at']);
    if ($column->fetchColumn()) return;

    $pdo->exec('ALTER TABLE ships ADD COLUMN last_flight_sync_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)');
};
