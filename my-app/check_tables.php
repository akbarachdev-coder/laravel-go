<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=uji_db', 'root', 'anomali123');
foreach($pdo->query('SHOW TABLES') as $row) {
    echo $row[0] . "\n";
}
?>