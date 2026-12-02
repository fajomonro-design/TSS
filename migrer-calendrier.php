<?php
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/public/commun.php';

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
