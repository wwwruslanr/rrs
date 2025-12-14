<?php
// Данные для подключения
$host = 'localhost';
$db = 'drrs';
$user = 'postgres';
$pass = 'Qwerty12345';

try {
    $pdo = new PDO("pgsql:host=$host;dbname=$db", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo "Ошибка подключения к PostgreSQL: " . $e->getMessage();
}
?>