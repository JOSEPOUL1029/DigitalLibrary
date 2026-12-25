<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this test from the command line only.\n");
}

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = getDatabaseConnection();
    $result = $pdo->query('SELECT DATABASE() AS database_name, VERSION() AS mysql_version')->fetch();
    echo "Database connection successful.\n";
    echo "Database: " . $result['database_name'] . "\n";
    echo "MySQL version: " . $result['mysql_version'] . "\n";
    $table = $pdo->query("SHOW TABLES LIKE 'educational_resources'")->fetchColumn();
    echo $table ? "Table educational_resources: found.\n" : "Table educational_resources: NOT FOUND. Import the SQL schema first.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, "Connection test failed: " . $exception->getMessage() . "\n");
    exit(1);
}
