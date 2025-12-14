<?php
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/config.php';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/db.php';

header('Content-Type: application/json');

if (!isset($_GET['org_id']) || empty($_GET['org_id'])) {
    echo json_encode(['success' => false, 'message' => 'Не указан ID организации']);
    exit();
}

 $org_id = $_GET['org_id'];

try {
    $stmt = $pdo->prepare("SELECT id, contract_number, start_date, end_date FROM contracts WHERE id_organizations = :org_id ORDER BY contract_number ASC");
    $stmt->bindParam(':org_id', $org_id, PDO::PARAM_STR);
    $stmt->execute();
    
    $contracts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'contracts' => $contracts]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Ошибка базы данных: ' . $e->getMessage()]);
}
?>