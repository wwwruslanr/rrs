<?php
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/config.php'; // Подключение конфигурационного файла, содержащего настройки приложения
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/db.php'; // Подключение к базе данных

header('Content-Type: application/json');

if (!isset($_GET['org_id']) || empty($_GET['org_id'])) {
    echo json_encode(['success' => false, 'message' => 'Не указан ID организации']);
    exit();
}

 $org_id = $_GET['org_id'];

try {
    $stmt = $pdo->prepare("SELECT id, name FROM departments WHERE id_organization = :org_id ORDER BY name ASC");
    $stmt->bindParam(':org_id', $org_id, PDO::PARAM_STR);
    $stmt->execute();
    
    $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'departments' => $departments]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Ошибка базы данных: ' . $e->getMessage()]);
}
?>