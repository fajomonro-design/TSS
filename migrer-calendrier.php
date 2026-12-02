<?php
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/app/commun.php';

if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') { exit("Ce script concerne uniquement SQLite.\n"); }
$pdo->exec('BEGIN IMMEDIATE');
try {
    foreach (['tournois' => ['date_tournoi', 'fin_inscriptions'], 'matchs' => ['prevu_le']] as $table => $colonnes) {
        $existantes = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(), 'name');
        foreach (array_diff($colonnes, $existantes) as $colonne) {
            $pdo->exec("ALTER TABLE $table ADD COLUMN $colonne TEXT");
        }
    }
    $pdo->exec('COMMIT');
} catch (Throwable $e) {
    $pdo->exec('ROLLBACK');
    throw $e;
}
