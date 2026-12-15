<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=uji_db', 'root', 'anomali123');
$pdo->exec('DROP TABLE IF EXISTS check_results, incidents, monitors, plans');
echo 'Tables dropped';