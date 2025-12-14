<?php
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/config.php';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/db.php';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/function.php';
session_start();
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/session_timeout.php';

// Проверка авторизации
if (empty($_SESSION['role'])) {
    http_response_code(403);
    echo "Доступ запрещен";
    exit();
}

// Получаем ID заявки
$ticket_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($ticket_id <= 0) {
    echo "<div class='error'>Неверный ID заявки</div>";
    exit();
}

try {
    // Получаем историю заявки
    $history_items = getTicketHistory($pdo, $ticket_id);
    
    if (empty($history_items)) {
        echo "<div class='no-history'>История по данной заявке отсутствует</div>";
    } else {
        foreach ($history_items as $item) {
            echo "<div class='history-item' data-event-type='" . safeEcho($item['event_type']) . "'>";
            echo "<div class='history-time'>" . safeEcho($item['event_time']) . "</div>";
            echo "<div class='history-event'>" . safeEcho($item['event_type']);
            
            if (!empty($item['employee_name'])) {
                echo " (Сотрудник: " . safeEcho($item['employee_name']) . ")";
            }
            
            echo "</div>";
            
            if ($item['event_type'] === 'Изменение статуса' && !empty($item['old_status']) && !empty($item['new_status'])) {
                echo "<div class='history-description'>Статус изменен с \"" . safeEcho($item['old_status']) . "\" на \"" . safeEcho($item['new_status']) . "\"</div>";
            } elseif ($item['event_type'] === 'Перенаправление') {
                if (!empty($item['old_assigned_employee_name']) && !empty($item['new_assigned_employee_name'])) {
                    echo "<div class='history-description'>Заявка перенаправлена от " . safeEcho($item['old_assigned_employee_name']) . " к " . safeEcho($item['new_assigned_employee_name']) . "</div>";
                } elseif (!empty($item['new_assigned_employee_name'])) {
                    echo "<div class='history-description'>Заявка назначена на " . safeEcho($item['new_assigned_employee_name']) . "</div>";
                }
            }
            
            if (!empty($item['description']) && $item['event_type'] !== 'Изменение статуса' && $item['event_type'] !== 'Перенаправление') {
                echo "<div class='history-description'>" . safeEcho($item['description']) . "</div>";
            }
            
            echo "</div>";
        }
    }
} catch (PDOException $e) {
    echo "<div class='error'>Ошибка при получении истории: " . $e->getMessage() . "</div>";
}
?>