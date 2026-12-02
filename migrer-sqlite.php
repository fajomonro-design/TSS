<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$source = $argv[1] ?? '';
if (!is_file($source) || !is_readable($source)) {
    fwrite(STDERR, "Usage : php migrer-sqlite.php /chemin/prive/club_tennis.sqlite\n");
    exit(1);
}
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "L’import nécessite aussi l’extension PHP pdo_sqlite.\n");
    exit(1);
}

require __DIR__ . '/public/commun.php';

$tables = ['adherents', 'actualites', 'tournois', 'classements', 'inscriptions_tournoi', 'matchs', 'reservations'];

try {
    $sqlite = new PDO('sqlite:' . $source, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
    ]);
    $sqlite->beginTransaction();
    $pdo->beginTransaction();

    foreach ($tables as $table) {
        if ($pdo->query("SELECT 1 FROM `$table` LIMIT 1")->fetchColumn() !== false) {
            throw new RuntimeException("La table $table doit être vide avant l’import.");
        }
    }

    $counts = [];
    foreach ($tables as $table) {
        $columns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        $quoted = implode(', ', array_map(static fn ($name) => "`$name`", $columns));
        $parameters = implode(', ', array_fill(0, count($columns), '?'));
        $insert = $pdo->prepare("INSERT INTO `$table` ($quoted) VALUES ($parameters)");
        $rows = $sqlite->query("SELECT $quoted FROM `$table` ORDER BY id");
        $counts[$table] = 0;
        while ($row = $rows->fetch(PDO::FETCH_NUM)) {
            $insert->execute($row);
            $counts[$table]++;
        }
    }

    $sqlite->commit();
    $pdo->commit();
    foreach ($counts as $table => $count) {
        echo "$table : $count ligne(s) importée(s).\n";
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $message = $e instanceof PDOException
        ? 'Erreur SQL (' . $e->getCode() . '). Vérifie que le schéma SQLite correspond à la version fournie.'
        : $e->getMessage();
    fwrite(STDERR, "Import annulé. $message\n");
    exit(1);
}
