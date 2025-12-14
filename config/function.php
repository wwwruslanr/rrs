<?php
/* Функция для безопасного вывода значений, которые могут быть null */
function safeEcho($value) {
   return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/* Начало Форматирование даты */
function formatDate($date) {
    if (empty($date)) return '-';
    return date('d.m.Y', strtotime($date));
}
/* Конец Форматирование даты */

/* Начало Форматирование валюты */
function formatCurrency($value) {
    if (empty($value)) return '-';
    return number_format($value, 2, ',', ' ') . ' ₽';
}
/* Конец Форматирование валюты */


/* Начало Добавление записи в историю заявки (новая версия с ENUM)
 * 
 * @param PDO $pdo                     Подключение к базе данных
 * @param int $ticket_id               ID заявки
 * @param string $event_type           Тип события (значение ENUM tickets_history_event)
 * @param string $description           Описание события
 * @param string|null $old_status       Старый статус (опционально)
 * @param string|null $new_status       Новый статус (опционально)
 * @param int|null $old_assigned_employee   Старый исполнитель (опционально)
 * @param int|null $new_assigned_employee   Новый исполнитель (опционально)
 * 
 * @return bool Результат операции
 * 
 * Функция переписана под ENUM history_event.
 * Старое поле event_type больше не используется.
 */

function addTicketHistory(
    $pdo,
    $ticket_id,
    $event_type,            // строка типа 'Создание', 'Изменение статуса', ...
    $description,
    $old_status = null,
    $new_status = null,
    $old_assigned_employee = null,
    $new_assigned_employee = null
) {
    try {
        // Вставляем сразу в ENUM поле history_event
        $sql = "INSERT INTO ticket_history (
            ticket_id,
            history_event,
            event_time,
            id_employee,
            old_status,
            new_status,
            old_assigned_employee,
            new_assigned_employee,
            description
        ) VALUES (
            :ticket_id,
            :history_event,
            CURRENT_TIMESTAMP,
            :id_employee,
            :old_status,
            :new_status,
            :old_assigned_employee,
            :new_assigned_employee,
            :description
        )";

        $stmt = $pdo->prepare($sql);

        return $stmt->execute([
            ':ticket_id' => $ticket_id,
            ':history_event' => $event_type, // Строка автоматически приводится к ENUM
            ':id_employee' => $_SESSION['id_employees'],
            ':old_status' => $old_status,
            ':new_status' => $new_status,
            ':old_assigned_employee' => $old_assigned_employee,
            ':new_assigned_employee' => $new_assigned_employee,
            ':description' => $description
        ]);
    } catch (PDOException $e) {
        error_log("Ошибка при добавлении записи в историю заявки: " . $e->getMessage());
        return false;
    }
}


/**
 * Получение истории заявки (обновлено под ENUM)
 * 
 * @param PDO $pdo           Подключение к базе данных
 * @param int $ticket_id      ID заявки
 * 
 * @return array Массив записей истории
 * 
 * Функция использует поле history_event вместо event_type.
 * Для совместимости с фронтендом history_event возвращается как event_type.
 */
function getTicketHistory($pdo, $ticket_id) {
    try {
        $sql = "SELECT 
            th.history_event AS event_type,
            to_char(th.event_time, 'DD.MM.YYYY HH24:MI') AS event_time,
            th.description,
            th.old_status,
            th.new_status,
            e1.last_name || ' ' || e1.first_name || ' ' || e1.middle_name AS employee_name,
            e2.last_name || ' ' || e2.first_name || ' ' || e2.middle_name AS old_assigned_employee_name,
            e3.last_name || ' ' || e3.first_name || ' ' || e3.middle_name AS new_assigned_employee_name
        FROM ticket_history th
        LEFT JOIN employees e1 ON th.id_employee = e1.id
        LEFT JOIN employees e2 ON th.old_assigned_employee = e2.id
        LEFT JOIN employees e3 ON th.new_assigned_employee = e3.id
        WHERE th.ticket_id = :ticket_id
        ORDER BY th.event_time DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':ticket_id', $ticket_id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log("Ошибка при получении истории заявки: " . $e->getMessage());
        return [];
    }
}

/**
 * Получение имени сотрудника по ID
 * 
 * @param PDO $pdo Подключение к базе данных
 * @param string $employee_id ID сотрудника
 * @return string|null Имя сотрудника или null
 */
function getEmployeeName($pdo, $employee_id) {
    if (empty($employee_id)) {
        return null;
    }
    
    try {
        $sql = "SELECT last_name || ' ' || first_name || ' ' || middle_name AS full_name 
                FROM employees WHERE id = :employee_id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':employee_id', $employee_id, PDO::PARAM_STR);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $result ? $result['full_name'] : null;
    } catch (PDOException $e) {
        error_log("Ошибка при получении имени сотрудника: " . $e->getMessage());
        return null;
    }
}
/* Конец Добавление записи в историю заявки */
?>