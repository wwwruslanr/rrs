<?php
include_once __DIR__ . DIRECTORY_SEPARATOR . '../../config/config.php';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../../config/db.php';
session_start();
include_once __DIR__ . DIRECTORY_SEPARATOR . '../../config/session_timeout.php';

header('Content-Type: application/json'); // Указываем, что возвращаем JSON

if (isset($_GET['id_organizations']) && !empty($_GET['id_organizations'])) {
    $id_org = $_GET['id_organizations'];

    try {
        $stmt = $pdo->prepare("SELECT id, name FROM departments WHERE id_organization = :id_org ORDER BY name");
        $stmt->execute(['id_org' => $id_org]);
        $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode($departments); // Возвращаем JSON
    } catch (PDOException $e) {
        echo json_encode(['error' => 'Ошибка при загрузке отделов: ' . $e->getMessage()]);
    }
} else {
    echo json_encode([]); // Если организация не выбрана, возвращаем пустой массив
}
?>
