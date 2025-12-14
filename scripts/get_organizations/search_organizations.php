<?php
include_once __DIR__ . DIRECTORY_SEPARATOR . '../../config/db.php'; // Подключение базы данных
include_once __DIR__ . DIRECTORY_SEPARATOR . '../../config/function.php'; // Подключение функций

// Получаем запрос
$query = isset($_GET['q']) ? $_GET['q'] : '';

// Подготовка SQL-запроса
if ($query) {
    $sql = "SELECT name, id FROM public.organizations WHERE name ILIKE :query";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['query' => '%' . $query . '%']);
    
    // Формируем HTML для списка
    if ($stmt->rowCount() > 0) {
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            // Добавляем ID в атрибут data-id
            echo "<li data-id='" . safeEcho($row['id']) . "'>" . safeEcho($row['name']) . "</li>";
        }
    } else {
        echo "<li>Нет результатов</li>";
    }
}

// Закрываем соединение
$pdo = null;
?>
