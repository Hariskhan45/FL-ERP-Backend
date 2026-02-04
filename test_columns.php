<?php
$pdo = new PDO('mysql:host=localhost;dbname=flaxen_db', 'root', '');
$stmt = $pdo->query('DESCRIBE system_configuration_profiles');
$columns = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
echo "Columns in system_configuration_profiles table:\n";
foreach ($columns as $col) {
    echo "  - " . $col . "\n";
}
