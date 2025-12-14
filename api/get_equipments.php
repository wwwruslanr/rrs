<?php
header("Content-Type: application/json; charset=utf-8");

include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/db.php';

$search = trim($_GET['q'] ?? '');
$all = isset($_GET['all']) && ($_GET['all'] == '1' || $_GET['all'] === 'true');

try {
    if ($all) {
        // вернуть все (ограничим 500 записей на всякий случай)
        $sql = "SELECT id, name, type, inventory_number, serial_number, status
                FROM equipments
                ORDER BY name
                LIMIT 500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
    } else {
        if (mb_strlen($search) < 2) {
            echo json_encode([]);
            exit;
        }
        $sql = "SELECT id, name, type, inventory_number, serial_number, status
                FROM equipments
                WHERE inventory_number ILIKE :q
                  OR serial_number ILIKE :q
                  OR name ILIKE :q
                  OR type::text ILIKE :q
                  OR status::text ILIKE :q
                ORDER BY name
                LIMIT 200";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['q' => "%$search%"]);
    }

    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($result);
    exit;
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'DB error']);
    exit;
}
