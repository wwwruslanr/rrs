<?php
// Показ ошибок
ini_set("error_reporting", E_ALL);
ini_set("display_errors", 1);
ini_set("display_startup_errors", 1);

include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/config.php';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/db.php';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/function.php';
session_start();
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/session_timeout.php';

// Кнопка закрытия формы, возвращает на страницу view_tickets.php
$add_edit_close_btn = $base_path . 'pages/view_tickets.php';

$pageTitle = "Редактирование заявки";

// Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? '';
$is_warehouse = ($user_role === 'Кладовщик');

// Получаем ID текущего пользователя из сессии
$id_employees = $_SESSION['id_employees'] ?? 0;

// Проверка авторизации
if (empty($user_role)) {
    header("Location: {$base_path}index.php");
    exit();
} elseif ($user_role === 'Новый') {
    header("Location: {$base_path}pages/view_profile.php");
    exit();
}

// Массив для хранения ошибок
$errors = [];

// Причины откладывания
$postpone_reasons = [
    'waiting_parts' => 'Ожидание запчастей',
    'waiting_approval' => 'Ожидание согласования', 
    'client_not_available' => 'Клиента нет на месте',
    'technical_issues' => 'Технические проблемы',
    'other' => 'Другая причина'
];

// Причины продления
$extend_reasons = [
    'waiting_parts' => 'Ожидание запчастей',
    'complex_work' => 'Сложность выполнения работ',
    'waiting_client_info' => 'Ожидание информации от клиента',
    'specialist_absence' => 'Отсутствие специалиста',
    'technical_issues' => 'Технические неполадки',
    'need_approval' => 'Необходимость согласования',
    'other' => 'Другая причина'
];

// Определение значений статуса согласно схеме
$status_options = [
    'Назначена', 
    'Принято',
    'Отложено',
    'Согласуется',
    'Продолжить др. специалисту',
    'Выполнено',
    'Отклонено'
];

// Получаем ID заявки из POST или GET запроса
$ticket_id = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['id'])) {
    $ticket_id = $_POST['id'];
} elseif (isset($_GET['id'])) {
    $ticket_id = $_GET['id'];
}

// Если ID заявки не указан, перенаправляем на страницу заявок
if (empty($ticket_id)) {
    header("Location: {$base_path}pages/view_tickets.php");
    exit();
}

// Получаем данные заявки для редактирования
$form_data = [];
try {
    $stmt = $pdo->prepare("SELECT 
        t.*,
        e1.id as client_employee_id,
        e1.last_name as client_last_name,
        e1.first_name as client_first_name, 
        e1.middle_name as client_middle_name,
        e2.id as assigned_employee_id,
        e2.last_name as assigned_last_name,
        e2.first_name as assigned_first_name,
        e2.middle_name as assigned_middle_name,
        ms.id as maintenance_service_id,
        ms.number as service_number,
        ms.name as service_name,
        eq.id as equipment_id,
        eq.name as equipment_name,
        creator.last_name as creator_last_name,
        creator.first_name as creator_first_name,
        creator.middle_name as creator_middle_name
        FROM tickets t
        LEFT JOIN employees e1 ON t.id_client_employees = e1.id
        LEFT JOIN employees e2 ON t.id_assigned_employees = e2.id
        LEFT JOIN maintenance_service ms ON t.id_maintenance_service = ms.id
        LEFT JOIN equipments eq ON t.id_client_equipments = eq.id
        LEFT JOIN employees creator ON t.id_person_who_created_ticket = creator.id
        WHERE t.id = ?");
    
    $stmt->execute([$ticket_id]);
    $form_data = $stmt->fetch(PDO::FETCH_ASSOC);

    // Получаем историю статуса "Принято" для заявки
    $acceptance_history = null;
    try {
        $sql_history = "SELECT event_time FROM ticket_history 
                      WHERE ticket_id = ? AND new_status = 'Принято' 
                      ORDER BY event_time ASC LIMIT 1";
        $stmt_history = $pdo->prepare($sql_history);
        $stmt_history->execute([$ticket_id]);
        $acceptance_history = $stmt_history->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Если таблицы истории нет, игнорируем ошибку
        error_log("Ошибка при получении истории принятия: " . $e->getMessage());
    }

    // Используем данные истории для проверки возможности завершения
    $can_complete = !empty($acceptance_history);
    $acceptance_time = $acceptance_history['event_time'] ?? '';
    
    if (!$form_data) {
        $errors[] = "Заявка не найдена";
    } else {
        // Форматируем даты для полей ввода
        if (!empty($form_data['deadline'])) {
            $form_data['deadline'] = date('Y-m-d\TH:i', strtotime($form_data['deadline']));
        }
        if (!empty($form_data['postponed_until'])) {
            $form_data['postponed_until'] = date('Y-m-d\TH:i', strtotime($form_data['postponed_until']));
        }
        
        // Формируем полные ФИО для автокомплита
        $form_data['client_employee_fullname'] = $form_data['client_last_name'] . ' ' . $form_data['client_first_name'] . ' ' . $form_data['client_middle_name'];
        $form_data['assigned_employee_fullname'] = $form_data['assigned_last_name'] . ' ' . $form_data['assigned_first_name'] . ' ' . $form_data['assigned_middle_name'];
        $form_data['maintenance_service_fullname'] = $form_data['service_number'] . ' ' . $form_data['service_name'];
        $form_data['creator_fullname'] = $form_data['creator_last_name'] . ' ' . $form_data['creator_first_name'] . ' ' . $form_data['creator_middle_name'];
    }
    
} catch (PDOException $e) {
    error_log("Ошибка при получении данных заявки: " . $e->getMessage());
    $errors[] = "Ошибка при загрузке данных заявки";
}

// Добавляем информацию для заголовка
$header_center = '<div class="ticket-header-info">
    <span class="ticket-number">Заявка №' . safeEcho($ticket_id) . '</span>
    <span class="ticket-deadline">Предельный срок: ' . safeEcho(date('d.m.Y H:i', strtotime($form_data['deadline'] ?? ''))) . '</span>
</div>';

// Проверяем просроченность заявки
$current_time = time();
$deadline_timestamp = !empty($form_data['deadline']) ? strtotime($form_data['deadline']) : 0;
$is_past_deadline = $deadline_timestamp && $current_time > $deadline_timestamp && !in_array($form_data['status'], ['Выполнено', 'Отклонено']);
$is_overdue = (bool)($form_data['is_overdue'] ?? false);

// Получаем список всех сотрудников с детальной информацией
$employees = [];
try {
    $stmt = $pdo->query("SELECT
        e.*,
        o.name AS organization_name,
        d.name AS department_name,
        pd.name AS parent_department_name,
        o.id as organization_id,
        d.id as department_id
        FROM employees e
        LEFT JOIN organizations o ON e.id_organizations = o.id
        LEFT JOIN departments d ON e.id_department = d.id
        LEFT JOIN departments pd ON d.parent_department_id = pd.id
        ORDER BY e.last_name, e.first_name ASC");
    
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Ошибка при получении списка сотрудников: " . $e->getMessage());
    $errors[] = "Ошибка при загрузке данных сотрудников";
}

// Получаем список всех сервисов
$maintenance_service = [];
try {
    $stmt = $pdo->query("SELECT id, number, name FROM maintenance_service ORDER BY number ASC");
    $maintenance_service = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Ошибка при получении списка сервисов: " . $e->getMessage());
    $errors[] = "Ошибка при загрузке данных сервисов";
}

// Получаем список всего оборудования с привязкой к сотрудникам
$equipments = [];
try {
    $stmt = $pdo->query("SELECT 
        eq.id as equipment_id,
        eq.name as equipment_name,
        eq.type as equipment_type,
        eq.sap_number as equipment_sap_number,
        eq.inventory_number as equipment_inventory_number,
        eq.specification as specification,
        eq.id_employees,
        e.first_name,
        e.last_name,
        e.middle_name
        FROM equipments eq
        LEFT JOIN employees e ON eq.id_employees = e.id
        ORDER BY eq.name ASC");
    $equipments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Ошибка при получении списка оборудования: " . $e->getMessage());
    $errors[] = "Ошибка при загрузке данных оборудования";
}

// Группируем оборудование по сотрудникам для удобства
$equipment_client_employee = [];
foreach ($equipments as $equipment) {
    if ($equipment['id_employees']) {
        $employee_id = $equipment['id_employees'];
        if (!isset($equipment_client_employee[$employee_id])) {
            $equipment_client_employee[$employee_id] = [];
        }
        $equipment_client_employee[$employee_id][] = $equipment;
    }
}

// Получаем существующие комментарии для этого тикета
$existing_comments = [];
try {
    $stmt = $pdo->prepare("SELECT 
        tc.comment, 
        tc.created_at,
        e.last_name,
        e.first_name, 
        e.middle_name
        FROM ticket_comments tc
        LEFT JOIN employees e ON tc.created_by = e.id
        WHERE tc.ticket_id = ? 
        ORDER BY tc.created_at ASC");
    $stmt->execute([$ticket_id]);
    $existing_comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Ошибка при получении комментариев заявки: " . $e->getMessage());
}

// Обработка формы сохранения
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_ticket'])) {
    // Получение данных из формы
    $description = trim($_POST['description'] ?? '');
    $type = trim($_POST['type'] ?? '');
    $comment = trim($_POST['comment'] ?? '');
    $id_client_employees = $_POST['client_employee_id'] ?? '';
    $id_assigned_employees = $_POST['assigned_employee_id'] ?? '';
    $id_maintenance_service = $_POST['maintenance_service_id'] ?? '';
    $id_client_equipments = $_POST['equipment_id'] ?? '';
    $deadline = $_POST['deadline'] ?? '';
    $status = $_POST['status'] ?? '';
    $overdue_reason = $_POST['overdue_reason'] ?? '';
    $is_postponed = isset($_POST['is_postponed']);
    $postponed_until = $_POST['postponed_until'] ?? '';
    $postpone_reason = $_POST['postpone_reason'] ?? '';
    $extend_ticket = isset($_POST['extend_ticket']);
    $extend_reason = $_POST['extend_reason'] ?? '';
    $extend_days = $_POST['extend_days'] ?? '';
    $decision = trim($_POST['decision'] ?? '');

    // Обработка причины отклонения
    $rejection_reason = '';
    if ($status === 'Отклонено') {
        $selected_reason = $_POST['rejection_reason'] ?? '';
        $duplicate_ticket_number = $_POST['duplicate_ticket_number'] ?? '';
        $custom_rejection_reason = $_POST['custom_rejection_reason'] ?? '';
        
        if ($selected_reason === 'Дублирующая заявка' && !empty($duplicate_ticket_number)) {
            $rejection_reason = 'duplicate|' . $duplicate_ticket_number;
        } elseif ($selected_reason === 'Другая причина' && !empty($custom_rejection_reason)) {
            $rejection_reason = 'custom|' . $custom_rejection_reason;
        } else {
            $rejection_reason = $selected_reason;
        }
        
        // Валидация для дублирующей заявки
        if ($selected_reason === 'Дублирующая заявка' && empty($duplicate_ticket_number)) {
            $errors[] = "Для дублирующей заявки необходимо указать номер оригинальной заявки";
        }
        
        // Валидация для своей причины
        if ($selected_reason === 'Другая причина' && empty($custom_rejection_reason)) {
            $errors[] = "Для своей причины необходимо указать текст причины";
        }
    }

    // Валидация данных
    if (empty($id_client_employees)) {
        $errors[] = "Необходимо выбрать клиента";
    }
    if (empty($id_assigned_employees)) {
        $errors[] = "Необходимо выбрать исполнителя";
    }
    if (empty($id_maintenance_service)) {
        $errors[] = "Необходимо выбрать сервис";
    }
    if (empty($id_client_equipments)) {
        $errors[] = "Необходимо выбрать оборудование";
    }
    if (empty($description)) {
        $errors[] = "Необходимо заполнить описание";
    }
    if (empty($type)) {
        $errors[] = "Необходимо выбрать тип заявки";
    }
    if (empty($deadline)) {
        $errors[] = "Необходимо указать предельный срок";
    }
    if (empty($status)) {
        $errors[] = "Необходимо выбрать статус";
    }

    if ($status === 'Выполнено' && empty($decision)) {
        $errors[] = "Для завершения заявки необходимо заполнить поле 'Решение'";
    }

    // Валидация просроченных заявок
    if ($is_past_deadline && !$is_overdue && empty($overdue_reason) && $deadline != $form_data['deadline']) {
        $errors[] = "Для изменения времени просроченной заявки укажите причину просрочки";
    }

    // Валидация отложенных заявок
    if ($is_postponed) {
        if (empty($postponed_until)) {
            $errors[] = "Укажите дату до которой откладывается заявка";
        }
        if (empty($postpone_reason)) {
            $errors[] = "Укажите причину откладывания заявки";
        }
    }

    // Валидация продления заявки
    if ($extend_ticket) {
        if (empty($extend_reason)) {
            $errors[] = "Необходимо указать причину продления";
        }
        if (empty($extend_days)) {
            $errors[] = "Необходимо указать количество дней для продления";
        }
    }

    // Валидация продления заявки
    if ($extend_ticket) {
        if (empty($extend_reason)) {
            $errors[] = "Необходимо указать причину продления";
        }
        if (empty($extend_days)) {
            $errors[] = "Необходимо указать количество дней для продления";
        }
        
        // Проверка лимитов продления в зависимости от роли
        $extend_days_int = intval($extend_days);
        if ($user_role === 'Кладовщик') {
            if ($extend_days_int < 1 || $extend_days_int > 30) {
                $errors[] = "Кладовщик может продлевать заявку от 1 до 30 рабочих дней";
            }
        } else {
            if ($extend_days_int < 1 || $extend_days_int > 3) {
                $errors[] = "Можно продлевать заявку только на 1-3 рабочих дня";
            }
        }
    }

    // Автоматически меняем статус на "Отложено" если включен чекбокс и указана дата
    if ($is_postponed && !empty($postponed_until)) {
        $status = 'Отложено';
    }

    // Валидация статуса "Выполнено"
    if ($status === 'Выполнено' && !$can_complete) {
        $errors[] = "Нельзя завершить заявку без предварительного принятия в работу (статус 'Принято')";
    }

    // Автоматический расчет времени для сервисов .2
    $hours_spent = $form_data['hours_spent'] ?? 0;
    $minutes_spent = $form_data['minutes_spent'] ?? 0;
    
    if ($status === 'Выполнено') {
        // Получаем номер сервиса
        $service_number = '';
        foreach ($maintenance_service as $service) {
            if ($service['id'] == $id_maintenance_service) {
                $service_number = $service['number'];
                break;
            }
        }
        
        // Если сервис содержит .2, рассчитываем время автоматически
        if (strpos($service_number, '.2') !== false) {
            // Ищем время принятия заявки в истории
            try {
                $stmt = $pdo->prepare("SELECT event_time FROM ticket_history 
                                      WHERE ticket_id = ? AND new_status = 'Принято' 
                                      ORDER BY event_time ASC LIMIT 1");
                $stmt->execute([$ticket_id]);
                $accepted_time = $stmt->fetchColumn();
                
                if ($accepted_time) {
                    $accepted_timestamp = strtotime($accepted_time);
                    $completion_time = time();
                    $total_minutes = round(($completion_time - $accepted_timestamp) / 60);
                    
                    $hours_spent = floor($total_minutes / 60);
                    $minutes_spent = $total_minutes % 60;
                }
            } catch (PDOException $e) {
                error_log("Ошибка при расчете времени: " . $e->getMessage());
            }
        } else {
            // Для других сервисов используем существующие значения
            $hours_spent = intval($form_data['hours_spent'] ?? 0);
            $minutes_spent = intval($form_data['minutes_spent'] ?? 0);
        }
    }

    // Если выбран статус "Продолжить др. специалисту" и выбран новый исполнитель,
    // то меняем статус на "Назначена"
    if ($status === 'Продолжить др. специалисту' && !empty($id_assigned_employees) && $id_assigned_employees !== $form_data['id_assigned_employees']) {
        $status = 'Назначена';
    }

    // Если нет ошибок, обновляем заявку
    if (empty($errors)) {
        try {
            // Сохраняем старый дедлайн для истории
            $old_deadline = $form_data['deadline'];
            $new_deadline = $deadline;
            
            // Если продлеваем заявку, пересчитываем дедлайн
            if ($extend_ticket && !empty($extend_days)) {
                $new_deadline = addWorkingDays($old_deadline, $extend_days);
            }

            // Подготавливаем SQL запрос
            $sql_update = "UPDATE tickets 
                SET description = :description, 
                    type = :type, 
                    comment = :comment,
                    id_client_employees = :id_client_employees, 
                    id_client_equipments = :id_client_equipments, 
                    id_maintenance_service = :id_maintenance_service,
                    id_assigned_employees = :id_assigned_employees, 
                    deadline = :deadline,
                    status = :status,
                    decision = :decision,
                    hours_spent = :hours_spent,
                    minutes_spent = :minutes_spent,
                    rejection_reason = :rejection_reason";
            
            $params = [
                ':description' => $description, 
                ':type' => $type, 
                ':comment' => $comment,
                ':id_client_employees' => $id_client_employees, 
                ':id_client_equipments' => $id_client_equipments, 
                ':id_maintenance_service' => $id_maintenance_service,
                ':id_assigned_employees' => $id_assigned_employees, 
                ':deadline' => $new_deadline,
                ':status' => $status,
                ':decision' => $decision,
                ':hours_spent' => $hours_spent,
                ':minutes_spent' => $minutes_spent,
                ':rejection_reason' => $rejection_reason,
                ':id' => $ticket_id
            ];

            // Добавляем поля для просроченных заявок
            if ($is_past_deadline && !empty($overdue_reason)) {
                $sql_update .= ", is_overdue = TRUE, overdue_reason = :overdue_reason";
                $params[':overdue_reason'] = $overdue_reason;
            }

            // Добавляем поля для отложенных заявок
            if ($is_postponed && !empty($postponed_until)) {
                $sql_update .= ", postponed_until = :postponed_until, postpone_reason = :postpone_reason";
                $params[':postponed_until'] = $postponed_until;
                $params[':postpone_reason'] = $postpone_reason;
            } else {
                $sql_update .= ", postponed_until = NULL, postpone_reason = NULL";
            }

            $sql_update .= " WHERE id = :id";

            $stmt = $pdo->prepare($sql_update);
            $stmt->execute($params);

            if (!empty($comment) && $comment !== ($form_data['comment'] ?? '')) {
                $stmt = $pdo->prepare("INSERT INTO ticket_comments (ticket_id, comment, created_by, created_at) VALUES (?, ?, ?, NOW())");
                $stmt->execute([$ticket_id, $comment, $id_employees]);
            }

            // Определяем, что именно изменилось
            $old_status = $form_data['status'] ?? '';
            $new_status = $status;
            $old_assigned_employee = $form_data['id_assigned_employees'] ?? '';
            $new_assigned_employee = $id_assigned_employees;

            // Проверяем изменение статуса
            if ($old_status != $new_status) {
                $event_type = 'Изменение статуса';
                $description_history = 'Статус изменен с "' . $old_status . '" на "' . $new_status . '"';
                
                // Если статус изменен на "Выполнено", добавляем специальное событие закрытия
                if ($new_status == 'Выполнено') {
                    addTicketHistory(
                        $pdo, 
                        $ticket_id, 
                        'Закрытие', 
                        'Заявка закрыта', 
                        $old_status, 
                        $new_status
                    );
                }
            }

            // Проверяем изменение исполнителя
            if ($old_assigned_employee != $new_assigned_employee) {
                $event_type = 'Перенаправление';
                $description_history = 'Заявка перенаправлена';
                
                // Получаем имена сотрудников для более информативного описания
                $old_employee_name = getEmployeeName($pdo, $old_assigned_employee);
                $new_employee_name = getEmployeeName($pdo, $new_assigned_employee);
                
                if ($old_employee_name && $new_employee_name) {
                    $description_history = 'Заявка перенаправлена от ' . $old_employee_name . ' к ' . $new_employee_name;
                } elseif ($new_employee_name) {
                    $description_history = 'Заявка назначена на ' . $new_employee_name;
                }
            }

            // Записываем в историю продление если было
            if ($extend_ticket && !empty($extend_days)) {
                addTicketHistory(
                    $pdo, 
                    $ticket_id, 
                    'Продление', 
                    'Заявка продлена на ' . $extend_days . ' рабочих дней. Причина: ' . $extend_reason,
                    $old_deadline,
                    $new_deadline
                );
            }

            // Записываем в историю основное событие
            try {
                addTicketHistory(
                    $pdo, 
                    $ticket_id, 
                    $event_type, 
                    $description_history, 
                    $old_status, 
                    $new_status, 
                    $old_assigned_employee, 
                    $new_assigned_employee
                );
            } catch (Exception $e) {
                error_log("Ошибка при записи в историю редактирования заявки: " . $e->getMessage());
            }

            // После успешного сохранения перенаправляем на страницу просмотра заявок
            header("Location: {$base_path}pages/view_tickets.php");
            exit();

        } catch (PDOException $e) {
            error_log("Ошибка при обновлении заявки: " . $e->getMessage());
            $errors[] = "Ошибка при сохранении заявки: " . $e->getMessage();
        }
    }
}

// HTML форма с новой структурой
$content = '<form method="POST" autocomplete="off">';
$content .= '<input type="hidden" name="update_ticket" value="1">';
$content .= '<input type="hidden" name="id" value="' . safeEcho($ticket_id) . '">';

// Вывод сообщений об ошибках
if (!empty($errors)) {
    $content .= '<div class="error-message">';
    foreach ($errors as $error) {
        $content .= '<p>' . safeEcho($error) . '</p>';
    }
    $content .= '</div>';
}

$content .= '<div class="form-container">';

// БЛОК ПРОСРОЧЕННЫХ ЗАЯВОК
if ($is_past_deadline && !$is_overdue) {
    $content .= '<div class="overdue-section">';
    $content .= '<h4><i class="fas fa-exclamation-triangle"></i> Заявка просрочена</h4>';
    $content .= '<p>Для изменения времени необходимо указать причину просрочки:</p>';
    $content .= '<select name="overdue_reason" class="overdue-reason-select" required>';
    $content .= '<option value="">-- Выберите причину --</option>';
    $content .= '<option value="технические проблемы">Технические проблемы</option>';
    $content .= '<option value="отсутствие запчастей">Отсутствие запчастей</option>';
    $content .= '<option value="загруженность исполнителя">Загруженность исполнителя</option>';
    $content .= '<option value="ожидание согласования">Ожидание согласования</option>';
    $content .= '<option value="другая причина">Другая причина</option>';
    $content .= '</select>';
    $content .= '</div>';
} elseif ($is_overdue) {
    $content .= '<div class="warning-message">';
    $content .= '<i class="fas fa-info-circle"></i>';
    $content .= '<span>Заявка была отмечена как просроченная. Причина: ' . safeEcho($form_data['overdue_reason'] ?? 'не указана') . '</span>';
    $content .= '</div>';
}

// ВЕРХНИЙ РЯД
$content .= '<div class="form-row">';

// БЛОК 1: Управление заявкой
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title"><i class="fas fa-cogs"></i> Управление заявкой</div>';

$content .= '<div class="management-section">';

// Статус
$content .= '<div class="management-item">';
$content .= '<div class="management-label"><i class="fas fa-tag"></i> Статус заявки</div>';
$content .= '<select name="status" id="status" class="management-select" required>';
$content .= '<option value="" selected disabled>Выберите статус</option>';

$current_status = $form_data['status'] ?? '';
foreach ($status_options as $status_option) {

    
    // Логика скрытия статусов в зависимости от текущего состояния
    $should_show = true;
    
    // Если заявка уже принята, скрываем "Назначена"
    if ($status_option === 'Назначена' && $current_status === 'Принято') {
        $should_show = false;
    }
    
    // Если заявка уже выполнена или отклонена, скрываем промежуточные статусы
    if (in_array($current_status, ['Выполнено', 'Отклонено']) && 
        in_array($status_option, ['Назначена', 'Принято', 'Отложено', 'Согласуется', 'Продолжить др. специалисту'])) {
        $should_show = false;
    }
    
    if ($should_show) {
        $selected = $current_status === $status_option ? ' selected' : '';
        $content .= '<option value="' . safeEcho($status_option) . '"' . $selected . '>' . safeEcho($status_option) . '</option>';
    }
}
$content .= '</select>';
$content .= '</div>';

// Причина отклонения (изначально скрыта)
$content .= '<div class="management-subitem" id="rejection_reason_container" style="display: none;">';
$content .= '<div class="management-label"><i class="fas fa-ban"></i> Причина отклонения <span class="required"></span></div>';
$content .= '<select name="rejection_reason" id="rejection_reason" class="management-select" disabled>';
$content .= '<option value="" selected disabled>Выберите причину отклонения</option>';
$content .= '<option value="Отменена пользователем">Отменена пользователем</option>';
$content .= '<option value="Дублирующая заявка">Дублирующая заявка</option>';
$content .= '<option value="Другая причина">Другая причина</option>';
$content .= '</select>';
$content .= '</div>';

// Поле для номера заявки (для дублирующей заявки)
$content .= '<div class="management-subitem" id="duplicate_ticket_container" style="display: none;">';
$content .= '<div class="management-label"><i class="fas fa-ticket-alt"></i> Номер оригинальной заявки <span class="required"></span></div>';
$content .= '<input type="text" name="duplicate_ticket_number" id="duplicate_ticket_number" class="management-input" placeholder="Введите номер заявки" disabled>';
$content .= '</div>';

// Поле для своей причины (для "Другая причина")
$content .= '<div class="management-subitem" id="custom_reason_container" style="display: none;">';
$content .= '<div class="management-label"><i class="fas fa-comment"></i> Укажите причину <span class="required"></span></div>';
$content .= '<textarea name="custom_rejection_reason" id="custom_rejection_reason" class="management-textarea" placeholder="Введите причину отклонения" disabled></textarea>';
$content .= '</div>';

// Срочность (только просмотр)
$urgency_display = ($form_data['urgency'] ?? 'ordinary') === 'urgent' ? 'Срочная (4 рабочих часа)' : 'Обычная (8 рабочих часов)';
$urgency_icon = ($form_data['urgency'] ?? 'ordinary') === 'urgent' ? 'fas fa-bolt' : 'fas fa-clock';
$content .= '<div class="management-item">';
$content .= '<div class="management-label"><i class="fas fa-running"></i> Срочность</div>';
$content .= '<div class="management-display">';
$content .= '<i class="' . $urgency_icon . ' urgency-icon"></i>';
$content .= '<span class="urgency-text">' . safeEcho($urgency_display) . '</span>';
$content .= '</div>';
$content .= '</div>';

// Отложить заявку
$content .= '<div class="management-toggle">';
$content .= '<label class="toggle-label">';
$content .= '<input type="checkbox" name="is_postponed" class="toggle-checkbox" ' . (!empty($form_data['postponed_until']) ? 'checked' : '') . '>';
$content .= '<span class="toggle-slider"></span>';
$content .= '<i class="fas fa-pause-circle toggle-icon"></i>';
$content .= '<span class="toggle-text">Отложить заявку</span>';
$content .= '</label>';
$content .= '</div>';

// Причина откладывания (изначально скрыта)
$content .= '<div class="management-subitem postpone-reason-container" id="postpone_reason_container" style="' . (empty($form_data['postponed_until']) ? 'display: none;' : '') . '">';
$content .= '<div class="management-label"><i class="fas fa-comment-dots"></i> Причина откладывания</div>';
$content .= '<select name="postpone_reason" id="postpone_reason" class="management-select" ' . (empty($form_data['postponed_until']) ? 'disabled' : '') . '>';
$content .= '<option value="" selected disabled>Выберите причину</option>';
foreach ($postpone_reasons as $key => $reason) {
    $selected = ($form_data['postpone_reason'] ?? '') === $key ? ' selected' : '';
    $content .= '<option value="' . safeEcho($key) . '"' . $selected . '>' . safeEcho($reason) . '</option>';
}
$content .= '</select>';
$content .= '</div>';

// Дата откладывания
$content .= '<div class="management-subitem postpone-date-container" id="postpone_date_container" style="' . (empty($form_data['postponed_until']) ? 'display: none;' : '') . '">';
$content .= '<div class="management-label"><i class="fas fa-calendar-alt"></i> Отложить до</div>';
$content .= '<input type="datetime-local" name="postponed_until" id="postponed_until" class="management-input" value="' . safeEcho($form_data['postponed_until'] ?? '') . '" ' . (empty($form_data['postponed_until']) ? 'disabled' : '') . '>';
$content .= '</div>';

// Продлить заявку
$content .= '<div class="management-toggle">';
$content .= '<label class="toggle-label">';
$content .= '<input type="checkbox" name="extend_ticket" id="extend_ticket" class="toggle-checkbox" value="1">';
$content .= '<span class="toggle-slider"></span>';
$content .= '<i class="fas fa-calendar-plus toggle-icon"></i>';
$content .= '<span class="toggle-text">Продлить заявку</span>';
$content .= '</label>';
$content .= '</div>';

// Причина продления (изначально скрыта)
$content .= '<div class="management-subitem" id="extend_reason_container" style="display: none;">';
$content .= '<div class="management-label"><i class="fas fa-comment-medical"></i> Причина продления</div>';
$content .= '<select name="extend_reason" id="extend_reason" class="management-select" disabled>';
$content .= '<option value="" selected disabled>Выберите причину</option>';
foreach ($extend_reasons as $key => $reason) {
    $content .= '<option value="' . safeEcho($key) . '">' . safeEcho($reason) . '</option>';
}
$content .= '</select>';
$content .= '</div>';

// Срок продления (изначально скрыт)
$content .= '<div class="management-subitem" id="extend_days_container" style="display: none;">';
$content .= '<div class="management-label"><i class="fas fa-calendar-day"></i> Дней для продления</div>';
$content .= '<select name="extend_days" id="extend_days" class="management-select" disabled>';
$content .= '<option value="" selected disabled>Выберите количество дней</option>';

// Разные опции в зависимости от роли
if ($is_warehouse) {
    // Для кладовщика - до 30 дней
    for ($i = 1; $i <= 30; $i++) {
        $day_text = $i . ' ' . getDayText($i);
        $content .= '<option value="' . $i . '">' . $day_text . '</option>';
    }
    $content .= '</select>';
    $content .= '<div class="management-help"><i class="fas fa-info-circle"></i> Для кладовщика доступно продление до 30 рабочих дней</div>';
} else {
    // Для остальных ролей - максимум 3 дня
    $content .= '<option value="1">1 рабочий день</option>';
    $content .= '<option value="2">2 рабочих дня</option>';
    $content .= '<option value="3">3 рабочих дня</option>';
    $content .= '</select>';
    $content .= '<div class="management-help"><i class="fas fa-info-circle"></i> Максимум 3 рабочих дня</div>';
}

$content .= '</div>';

// Кнопка печати
$content .= '<div class="management-action">';
$content .= '<button type="button" class="print-button" onclick="printTicket()">';
$content .= '<i class="fas fa-print print-icon"></i>';
$content .= '<span class="print-text">Печать заявки</span>';
$content .= '</button>';
$content .= '</div>';

$content .= '</div>'; // Конец management-section
$content .= '</div>'; // Конец блока 1

// БЛОК 2: Информация о заявке
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title"><i class="fas fa-info-circle"></i> Информация о заявке</div>';

// Описание
$content .= '<div class="autocomplete-field">';
$content .= '<label for="description"><i class="fas fa-align-left"></i> Описание <span class="required"></span></label>';
$content .= '<textarea name="description" id="description" placeholder="Введите описание" class="description-textarea" required readonly>' . safeEcho($form_data['description'] ?? '') . '</textarea>';
$content .= '</div>';

$content .= '<div class="form-section-title"><i class="fas fa-user-friends"></i> Информация о клиенте</div>';

// Клиент
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="in_js_01_client_employee"><i class="fas fa-user-tie"></i> Клиент <span class="required"></span></label>';
$content .= '<input type="text" name="client_employee" id="in_js_01_client_employee" placeholder="Выберите клиента" value="' . safeEcho($form_data['client_employee_fullname'] ?? '') . '" required readonly>';
$content .= '<ul class="ul_suggestions" id="ul_js_01_03_client_employee">';

foreach ($employees as $client_employee){
    $content .= '<li li_js_03_client_employee_id="' . safeEcho($client_employee['id']) . '" 
                data-organization-id="' . safeEcho($client_employee['organization_id'] ?? '') . '"
                data-organization="' . safeEcho($client_employee['organization_name'] ?? '') . '"
                data-department="' . safeEcho($client_employee['department_name'] ?? '') . '"
                data-parent-department="' . safeEcho($client_employee['parent_department_name'] ?? '') . '"
                data-mobile-phone="' . safeEcho($client_employee['mobile_phone'] ?? '') . '"
                data-work-phone="' . safeEcho($client_employee['work_phone'] ?? '') . '"
                data-workplace="' . safeEcho($client_employee['workplace'] ?? '') . '">'. 
                safeEcho($client_employee['last_name'] . ' ' . $client_employee['first_name'] . ' ' . $client_employee['middle_name']) . 
                '</li>';
}

$content .= '</ul>';
$content .= '<input type="hidden" name="client_employee_id" id="in_js_03_client_employee_id_hide" value="' . safeEcho($form_data['client_employee_id'] ?? '') . '" readonly>';
$content .= '</div>';

// Детальная информация о клиенте
$content .= '<div class="client-details" id="client_details">';
$content .= '<div class="client-details-section">';
$content .= '<h4><i class="fas fa-sitemap"></i> Организационная структура:</h4>';
$content .= '<div class="detail-row">';
$content .= '<span class="detail-value" id="client_organization_structure">-</span>';
$content .= '</div>';
$content .= '</div>';

$content .= '<div class="client-details-section">';
$content .= '<h4><i class="fas fa-address-card"></i> Контактная информация:</h4>';
$content .= '<div class="detail-row">';
$content .= '<span class="detail-label"><i class="fas fa-mobile-alt"></i> Сотовый телефон: </span>';
$content .= '<span class="detail-value" id="client_mobile_phone">-</span>';
$content .= '</div>';
$content .= '<div class="detail-row">';
$content .= '<span class="detail-label"><i class="fas fa-phone"></i> Рабочий телефон: </span>';
$content .= '<span class="detail-value" id="client_work_phone">-</span>';
$content .= '</div>';
$content .= '</div>';

$content .= '<div class="client-details-section">';
$content .= '<h4><i class="fas fa-briefcase"></i> Местоположение:</h4>';
$content .= '<div class="detail-row">';
$content .= '<span class="detail-value" id="client_workplace">-</span>';
$content .= '</div>';
$content .= '</div>';
$content .= '</div>';

// Оборудование
$content .= '<div class="autocomplete-field" id="equipment_select_container">';
$content .= '<label for="equipment_id"><i class="fas fa-desktop"></i> Оборудование клиента <span class="required"></span></label>';
$content .= '<select name="equipment_id" id="equipment_id" required>';
$content .= '<option value="" selected disabled>Сначала выберите клиента</option>';
$content .= '</select>';
$content .= '</div>';

$content .= '</div>'; // Конец блока 2

// БЛОК 3: Ответственные
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title"><i class="fas fa-users"></i> Ответственные</div>';

// Исполнитель
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="in_js_01_tickets_assigned_employee"><i class="fas fa-user-cog"></i> Исполнитель <span class="required"></span></label>';
$content .= '<input type="text" name="assigned_employee" id="in_js_01_tickets_assigned_employee" placeholder="Выберите исполнителя" value="' . safeEcho($form_data['assigned_employee_fullname'] ?? '') . '" readonly required/>';
$content .= '<ul class="ul_suggestions" id="ul_js_01_03_tickets_executor_employee">';

foreach ($employees as $executor_employee){
    $content .= '<li li_id_executor_employee="' . safeEcho($executor_employee['id']) . '">' .
                safeEcho($executor_employee['last_name'] . ' ' . $executor_employee['first_name'] . ' ' . $executor_employee['middle_name']) .
                '</li>';
}

$content .= '</ul>';
$content .= '<input type="hidden" name="assigned_employee_id" id="input_id_executor_employee_hide" value="' . safeEcho($form_data['assigned_employee_id'] ?? '') . '" readonly>';
$content .= '</div>';

// Сервис
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="in_js_01_tickets_maintenance_service"><i class="fas fa-cogs"></i> Сервис <span class="required"></span></label>';
$content .= '<input type="text" name="maintenance_service" id="in_js_01_tickets_maintenance_service" placeholder="Выберите сервис" value="' . safeEcho($form_data['maintenance_service_fullname'] ?? '') . '" readonly required>';
$content .= '<ul class="ul_suggestions" id="ul_js_01_03_tickets_maintenance_service">';

foreach ($maintenance_service as $maintenance_servic){
    $content .= '<li li_id_maintenance_service="' . safeEcho($maintenance_servic['id']) . '">' .
                safeEcho($maintenance_servic['number'] . ' ' . $maintenance_servic['name']) .
                '</li>';
}

$content .= '</ul>';
$content .= '<input type="hidden" name="maintenance_service_id" id="input_id_maintenance_service_hide" value="' . safeEcho($form_data['maintenance_service_id'] ?? '') . '" readonly>';
$content .= '</div>';

$content .= '</div>'; // Конец блока 3

$content .= '</div>'; // Конец верхнего ряда

// НИЖНИЙ РЯД
$content .= '<div class="form-row">';

// БЛОК 4: Детали заявки
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title"><i class="fas fa-clipboard-list"></i> Детали заявки</div>';

// Тип заявки
$content .= '<div class="autocomplete-field">';
$content .= '<label for="type"><i class="fas fa-tag"></i> Тип <span class="required"></span></label>';
$content .= '<select name="type" id="type" required>';
$content .= '<option value="" selected disabled>Выберите тип заявки</option>';
$content .= '<option value="Обслуживание"' . (($form_data['type'] ?? '') === 'Обслуживание' ? ' selected' : '') . '>Обслуживание программного обеспечения</option>';
$content .= '<option value="Обеспечение"' . (($form_data['type'] ?? '') === 'Обеспечение' ? ' selected' : '') . '>Обеспечение расходными материалами</option>';
$content .= '</select>';
$content .= '</div>';

// Доп. информация
$content .= '<div class="autocomplete-field">';
$content .= '<label for="comment"><i class="fas fa-comment-dots"></i> Дополнительная информация</label>';
$content .= '<textarea name="comment" id="comment" placeholder="Введите доп. информацию" class="comment-textarea">' . safeEcho($form_data['comment'] ?? '') . '</textarea>';
$content .= '</div>';

// Скрытое поле для deadline
$content .= '<input type="hidden" name="deadline" id="deadline_hidden" value="' . safeEcho($form_data['deadline'] ?? '') . '">';

$content .= '</div>'; // Конец блока 4

// БЛОК 5: Решение и время
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title"><i class="fas fa-check-circle"></i> Решение и время</div>';

// Решение
$content .= '<div class="autocomplete-field">';
$content .= '<label for="decision"><i class="fas fa-tasks"></i> Решение</label>';
$content .= '<textarea name="decision" id="decision" placeholder="Введите решение по заявке" class="decision-textarea">' . safeEcho($form_data['decision'] ?? '') . '</textarea>';
$content .= '</div>';

// Затраченное время (только для сервисов .2 при статусе "Выполнено")
$content .= '<div class="time-input-section" id="time_input_section" style="display: none;">';
$content .= '<div class="management-label"><i class="fas fa-clock"></i> Затраченное время <span class="required"></span></div>';
$content .= '<div class="time-inputs">';
$content .= '<input type="number" name="hours_spent_input" id="hours_spent_input" min="0" max="24" placeholder="0" class="time-input" disabled>';
$content .= '<span>часов</span>';
$content .= '<input type="number" name="minutes_spent_input" id="minutes_spent_input" min="0" max="59" placeholder="0" class="time-input" disabled>';
$content .= '<span>минут</span>';
$content .= '</div>';
$content .= '</div>';

$content .= '</div>'; // Конец блока 5

// БЛОК 6: Полная информация
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title"><i class="fas fa-info-circle"></i> Полная информация</div>';
$content .= '<div id="full_info" style="padding: 20px; background: #f8f9fa; border-radius: 8px; min-height: 300px; max-height: 400px; overflow-y: auto;">';
$content .= '<div class="full-info-section">';
$content .= '<h4 style="margin-bottom: 15px; color: var(--primary-color);"><i class="fas fa-file-alt"></i> Информация о заявке</h4>';
    
// Информация о создателе
$content .= '<div class="info-section">';
$content .= '<h5><i class="fas fa-user-edit"></i> Создатель заявки:</h5>';

// Форматируем даты
$creation_time_formatted = '-';
$acceptance_time_formatted = '-';

if (!empty($form_data['creation_time'])) {
    $creation_timestamp = strtotime($form_data['creation_time']);
    $creation_time_formatted = date('d.m.Y в H:i', $creation_timestamp);
}

if (!empty($acceptance_time)) {
    $acceptance_timestamp = strtotime($acceptance_time);
    $acceptance_time_formatted = date('d.m.Y в H:i', $acceptance_timestamp);
}

$content .= '<div class="info-row">';
$content .= '<span class="info-label"><i class="fas fa-signature"></i> ФИО:</span>';
$content .= '<span class="info-value" id="full_info_creator">' . safeEcho($form_data['creator_fullname'] ?? 'Неизвестно') . '</span>';
$content .= '</div>';

$content .= '<div class="info-row">';
$content .= '<span class="info-label"><i class="fas fa-calendar-plus"></i> Дата создания:</span>';
$content .= '<span class="info-value" id="full_info_creation_time">' . safeEcho($creation_time_formatted) . '</span>';
$content .= '</div>';

if (!empty($acceptance_time)) {
    $content .= '<div class="info-row">';
    $content .= '<span class="info-label"><i class="fas fa-check-circle"></i> Принято:</span>';
    $content .= '<span class="info-value" id="full_info_acceptance_time">' . safeEcho($acceptance_time_formatted) . '</span>';
    $content .= '</div>';
}

$content .= '</div>';

// Организационная структура
$content .= '<div class="info-section" id="org_structure_section" style="display: none;">';
$content .= '<h5><i class="fas fa-sitemap"></i> Организационная структура:</h5>';
$content .= '<div class="info-row">';
$content .= '<span class="info-value" id="full_info_org_structure">-</span>';
$content .= '</div>';
$content .= '</div>';

// Информация об оборудовании
$content .= '<div class="info-section" id="equipment_section" style="display: none;">';
$content .= '<h5><i class="fas fa-desktop"></i> Оборудование:</h5>';
$content .= '<div class="info-row">';
$content .= '<span class="info-label"><i class="fas fa-tag"></i> Наименование:</span>';
$content .= '<span class="info-value" id="full_info_equipment_name">-</span>';
$content .= '</div>';
$content .= '<div class="info-row">';
$content .= '<span class="info-label"><i class="fas fa-list-alt"></i> Спецификация:</span>';
$content .= '<span class="info-value" id="full_info_equipment_spec">-</span>';
$content .= '</div>';
$content .= '</div>';

// Дополнительная информация (показываем только если есть комментарии)
if (!empty($existing_comments)) {
    $content .= '<div class="info-section">';
    $content .= '<h5><i class="fas fa-comments"></i> Дополнительная информация:</h5>';
    $content .= '<div class="comments-container">';

    foreach ($existing_comments as $comment) {
        $author_name = safeEcho(($comment['last_name'] ?? '') . ' ' . 
                             ($comment['first_name'] ?? '') . ' ' . 
                             ($comment['middle_name'] ?? ''));
        
        $created_date = date('d.m.Y H:i', strtotime($comment['created_at']));
        
        $content .= '<div class="history-item">';
        $content .= '<div class="history-header">';
        $content .= '<span class="history-author">' . ($author_name ?: 'Неизвестный автор') . '</span>';
        $content .= '<span class="history-date">' . safeEcho($created_date) . '</span>';
        $content .= '</div>';
        $content .= '<div class="history-content">' . safeEcho($comment['comment']) . '</div>';
        $content .= '</div>';
    }

    $content .= '</div>';
    $content .= '</div>';
}

$content .= '</div>'; // Конец full-info-section
$content .= '</div>'; // Конец #full_info
$content .= '</div>'; // Конец блока 6

$content .= '</div>'; // Конец нижнего ряда

// Кнопки действий
$content .= '<div class="form-actions">';
$content .= '<button type="submit" class="save-button">Сохранить изменения</button>';
$content .= '</div>';

$content .= '</div>'; // Конец form-container
$content .= '</form>';

// JavaScript
$content .= '<script>
document.addEventListener("DOMContentLoaded", function() {
    "use strict";
    
    // Информация о роли пользователя
    const userRole = "' . safeEcho($user_role) . '";
    const isWarehouse = userRole === "Кладовщик";
    
    // Кэширование DOM элементов
    const elements = {
        status: document.getElementById("status"),
        postponeCheckbox: document.querySelector("input[name=\'is_postponed\']"),
        postponeReason: document.getElementById("postpone_reason"),
        postponeDate: document.getElementById("postponed_until"),
        deadlineDisplay: document.querySelector(".ticket-deadline"),
        deadlineHidden: document.getElementById("deadline_hidden"),
        extendCheckbox: document.getElementById("extend_ticket"),
        extendReason: document.getElementById("extend_reason"),
        extendDays: document.getElementById("extend_days"),
        assignedEmployee: document.getElementById("in_js_01_tickets_assigned_employee"),
        assignedEmployeeId: document.getElementById("input_id_executor_employee_hide"),
        maintenanceService: document.getElementById("in_js_01_tickets_maintenance_service"),
        maintenanceServiceId: document.getElementById("input_id_maintenance_service_hide"),
        rejectionReason: document.getElementById("rejection_reason"),
        rejectionContainer: document.getElementById("rejection_reason_container"),
        postponeReasonContainer: document.getElementById("postpone_reason_container"),
        postponeDateContainer: document.getElementById("postpone_date_container"),
        extendReasonContainer: document.getElementById("extend_reason_container"),
        extendDaysContainer: document.getElementById("extend_days_container"),
        clientEmployee: document.getElementById("in_js_01_client_employee"),
        clientEmployeeId: document.getElementById("in_js_03_client_employee_id_hide")
    };

    // Константы
    const canComplete = ' . ($can_complete ? 'true' : 'false') . ';
    const equipmentData = ' . json_encode($equipment_client_employee) . ';

    // Состояние
    let state = {
        previousStatus: elements.status ? elements.status.value : "",
        originalDeadline: elements.deadlineHidden ? elements.deadlineHidden.value : "",
        originalPostponeState: elements.postponeCheckbox ? elements.postponeCheckbox.checked : false
    };

    // Вспомогательные функции
    const formatDateForInput = (date) => {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, "0");
        const day = String(date.getDate()).padStart(2, "0");
        const hours = String(date.getHours()).padStart(2, "0");
        const minutes = String(date.getMinutes()).padStart(2, "0");
        return year + "-" + month + "-" + day + "T" + hours + ":" + minutes;
    };

    const formatDateForDisplay = (date) => {
        const d = new Date(date);
        const day = String(d.getDate()).padStart(2, "0");
        const month = String(d.getMonth() + 1).padStart(2, "0");
        const year = d.getFullYear();
        const hours = String(d.getHours()).padStart(2, "0");
        const minutes = String(d.getMinutes()).padStart(2, "0");
        return day + "." + month + "." + year + " " + hours + ":" + minutes;
    };

    const updateDeadlineDisplay = (date) => {
        if (elements.deadlineDisplay) {
            elements.deadlineDisplay.textContent = "Предельный срок: " + formatDateForDisplay(date);
        }
    };

    // Функция добавления рабочих дней в JavaScript (переименована)
    const addWorkingDaysJS = (startDate, daysToAdd) => {
        const date = new Date(startDate);
        let added = 0;
        while (added < daysToAdd) {
            date.setDate(date.getDate() + 1);
            const day = date.getDay();
            // Пропускаем выходные (0 - воскресенье, 6 - суббота)
            if (day !== 0 && day !== 6) {
                added++;
            }
        }
        return date;
    };

    const setPostponeDate = () => {
        if (!elements.postponeDate) return;
        
        const now = new Date();
        const postponedDate = addWorkingDaysJS(now, 3);
        postponedDate.setHours(9, 0, 0, 0);
        
        elements.postponeDate.value = formatDateForInput(postponedDate);
        updateDeadlineFromPostponeDate(postponedDate);
    };

    const updateDeadlineFromPostponeDate = (postponeDate) => {
        const newDeadline = addWorkingDaysJS(postponeDate, 3);
        newDeadline.setHours(18, 0, 0, 0);
        
        updateDeadlineDisplay(newDeadline);
        if (elements.deadlineHidden) {
            elements.deadlineHidden.value = formatDateForInput(newDeadline);
        }
    };

    // Функция для продления предельного срока
    const extendDeadline = () => {
        if (!elements.extendDays || !elements.deadlineHidden) return;
        
        const extendDays = parseInt(elements.extendDays.value);
        if (isNaN(extendDays)) return;
        
        // Берем текущий предельный срок или текущую дату
        const currentDeadline = elements.deadlineHidden.value ? new Date(elements.deadlineHidden.value) : new Date();
        const newDeadline = addWorkingDaysJS(currentDeadline, extendDays);
        newDeadline.setHours(18, 0, 0, 0); // 18:00 вечера
        
        updateDeadlineDisplay(newDeadline);
        elements.deadlineHidden.value = formatDateForInput(newDeadline);
    };

    // Функция для установки текущего времени в предельный срок
    const setCurrentTimeToDeadline = () => {
        const now = new Date();
        updateDeadlineDisplay(now);
        if (elements.deadlineHidden) {
            elements.deadlineHidden.value = formatDateForInput(now);
        }
    };

    // Функция для проверки является ли сервис .2
    const isServicePointTwo = () => {
        const maintenanceService = document.getElementById("in_js_01_tickets_maintenance_service");
        return maintenanceService && maintenanceService.value.includes(".2");
    };

    // Функция для показа/скрытия поля ввода времени
    const toggleTimeInputSection = () => {
        const timeInputSection = document.getElementById("time_input_section");
        const status = document.getElementById("status");
        const hoursInput = document.getElementById("hours_spent_input");
        const minutesInput = document.getElementById("minutes_spent_input");
        
        if (!timeInputSection || !status) return;
        
        const isCompleted = status.value === "Выполнено";
        const isPointTwoService = isServicePointTwo();
        
        if (isCompleted && isPointTwoService) {
            timeInputSection.style.display = "block";
            if (hoursInput) {
                hoursInput.disabled = false;
                hoursInput.required = true;
            }
            if (minutesInput) {
                minutesInput.disabled = false;
                minutesInput.required = true;
            }
        } else {
            timeInputSection.style.display = "none";
            if (hoursInput) {
                hoursInput.disabled = true;
                hoursInput.required = false;
                hoursInput.value = "";
            }
            if (minutesInput) {
                minutesInput.disabled = true;
                minutesInput.required = false;
                minutesInput.value = "";
            }
        }
    };

    // Функция для расчета дедлайна на основе введенного времени с учетом рабочего времени
    const calculateDeadlineFromTime = (hours, minutes) => {
        const acceptanceTime = new Date("' . ($acceptance_time ? $acceptance_time : '') . '");
        
        if (!acceptanceTime || isNaN(acceptanceTime.getTime())) {
            alert("Ошибка: Время принятия заявки не найдено. Заявку закрыть невозможно. Обратитесь к администратору.");
            return false;
        }
        
        // Валидация времени
        if (hours < 0 || hours > 24 || minutes < 0 || minutes > 59) {
            alert("Введите корректное время: часы (0-24), минуты (0-59)");
            return false;
        }
        
        let remainingMinutes = (hours * 60) + minutes;
        let currentTime = new Date(acceptanceTime);
        
        // Функция для получения конца рабочего дня
        const getWorkDayEnd = (date) => {
            const dayOfWeek = date.getDay();
            const endTime = new Date(date);
            
            if (dayOfWeek === 5) { // Пятница
                endTime.setHours(16, 0, 0, 0); // 16:00
            } else { // Понедельник-Четверг
                endTime.setHours(17, 0, 0, 0); // 17:00
            }
            
            return endTime;
        };
        
        // Функция для получения начала рабочего дня
        const getWorkDayStart = (date) => {
            const startTime = new Date(date);
            startTime.setHours(8, 0, 0, 0); // 8:00
            return startTime;
        };
        
        // Функция для перехода к следующему рабочему дню
        const moveToNextWorkDay = (date) => {
            let nextDay = new Date(date);
            nextDay.setDate(nextDay.getDate() + 1);
            nextDay.setHours(8, 0, 0, 0); // Начинаем с 8:00
            
            // Пропускаем выходные
            while (nextDay.getDay() === 0 || nextDay.getDay() === 6) {
                nextDay.setDate(nextDay.getDate() + 1);
            }
            
            return nextDay;
        };
        
        // Основной цикл расчета
        while (remainingMinutes > 0) {
            const dayOfWeek = currentTime.getDay();
            
            // Проверяем выходные
            if (dayOfWeek === 0 || dayOfWeek === 6) {
                currentTime = moveToNextWorkDay(currentTime);
                continue;
            }
            
            const workDayStart = getWorkDayStart(currentTime);
            const workDayEnd = getWorkDayEnd(currentTime);
            
            // Если текущее время до начала рабочего дня
            if (currentTime < workDayStart) {
                currentTime = new Date(workDayStart);
            }
            
            // Если текущее время после конца рабочего дня
            if (currentTime >= workDayEnd) {
                currentTime = moveToNextWorkDay(currentTime);
                continue;
            }
            
            // Сколько минут осталось до конца рабочего дня
            const minutesUntilEndOfDay = Math.floor((workDayEnd - currentTime) / (1000 * 60));
            
            if (remainingMinutes <= minutesUntilEndOfDay) {
                // Вся работа умещается в оставшееся время дня
                currentTime.setMinutes(currentTime.getMinutes() + remainingMinutes);
                remainingMinutes = 0;
            } else {
                // Используем оставшееся время текущего дня
                currentTime = new Date(workDayEnd); // Переходим к концу рабочего дня
                remainingMinutes -= minutesUntilEndOfDay;
                
                // Переходим к следующему рабочему дню
                currentTime = moveToNextWorkDay(currentTime);
            }
        }
        
        // Обновляем дедлайн
        const deadlineHidden = document.getElementById("deadline_hidden");
        if (deadlineHidden) {
            deadlineHidden.value = formatDateForInput(currentTime);
            updateDeadlineDisplay(currentTime);
        }
        
        console.log("Рассчитанный дедлайн для сервиса .2:", currentTime);
        return true;
    };

    // Обработчик ввода времени
    const handleTimeInput = () => {
        const hoursInput = document.getElementById("hours_spent_input");
        const minutesInput = document.getElementById("minutes_spent_input");
        
        if (!hoursInput || !minutesInput) return;
        
        const hours = parseInt(hoursInput.value) || 0;
        const minutes = parseInt(minutesInput.value) || 0;
        
        if (hours > 0 || minutes > 0) {
            calculateDeadlineFromTime(hours, minutes);
        }
    };

    const toggleRejectionReason = () => {
        if (!elements.status || !elements.rejectionReason || !elements.rejectionContainer) return;
        
        const isRejected = elements.status.value === "Отклонено";
        
        elements.rejectionContainer.style.display = isRejected ? "block" : "none";
        elements.rejectionReason.disabled = !isRejected;
        elements.rejectionReason.required = isRejected;
        
        // Управление дополнительными полями
        const duplicateContainer = document.getElementById("duplicate_ticket_container");
        const customContainer = document.getElementById("custom_reason_container");
        const duplicateInput = document.getElementById("duplicate_ticket_number");
        const customTextarea = document.getElementById("custom_rejection_reason");
        
        if (!isRejected) {
            // Скрываем все дополнительные поля если статус не "Отклонено"
            elements.rejectionReason.value = "";
            if (duplicateContainer) duplicateContainer.style.display = "none";
            if (customContainer) customContainer.style.display = "none";
            if (duplicateInput) {
                duplicateInput.disabled = true;
                duplicateInput.value = "";
            }
            if (customTextarea) {
                customTextarea.disabled = true;
                customTextarea.value = "";
            }
        } else {
            // Показываем/скрываем дополнительные поля в зависимости от выбранной причины
            updateRejectionReasonFields();
        }
    };

    // Новая функция для управления дополнительными полями причины отклонения
    const updateRejectionReasonFields = () => {
        const duplicateContainer = document.getElementById("duplicate_ticket_container");
        const customContainer = document.getElementById("custom_reason_container");
        const duplicateInput = document.getElementById("duplicate_ticket_number");
        const customTextarea = document.getElementById("custom_rejection_reason");
        const rejectionReason = document.getElementById("rejection_reason");
        
        if (!rejectionReason || !duplicateContainer || !customContainer) return;
        
        const selectedReason = rejectionReason.value;
        
        // Управление полем для дублирующей заявки
        if (selectedReason === "Дублирующая заявка") {
            duplicateContainer.style.display = "block";
            customContainer.style.display = "none";
            duplicateInput.disabled = false;
            duplicateInput.required = true;
            customTextarea.disabled = true;
            customTextarea.required = false;
            customTextarea.value = "";
        } 
        // Управление полем для своей причины
        else if (selectedReason === "Другая причина") {
            duplicateContainer.style.display = "none";
            customContainer.style.display = "block";
            duplicateInput.disabled = true;
            duplicateInput.required = false;
            duplicateInput.value = "";
            customTextarea.disabled = false;
            customTextarea.required = true;
        }
        // Скрываем все дополнительные поля для стандартных причин
        else {
            duplicateContainer.style.display = "none";
            customContainer.style.display = "none";
            duplicateInput.disabled = true;
            duplicateInput.required = false;
            duplicateInput.value = "";
            customTextarea.disabled = true;
            customTextarea.required = false;
            customTextarea.value = "";
        }
    };

    const updateFieldsAccessibility = () => {
        if (!elements.status || !elements.assignedEmployee || !elements.maintenanceService) return;
        
        const selectedStatus = elements.status.value;
        const isTransfer = selectedStatus === "Продолжить др. специалисту";

        // Управление опцией "Назначена"
        const assignedOption = elements.status.querySelector("option[value=\"Назначена\"]");
        if (assignedOption) {
            if (selectedStatus === "Принято") {
                // Если статус "Принято", скрываем опцию "Назначена"
                assignedOption.style.display = "none";
            } else {
                // Для других статусов показываем опцию "Назначена"
                assignedOption.style.display = "block";
            }
        }
        
        // Управление полями исполнителя и сервиса
        if (isTransfer) {
            elements.assignedEmployee.readOnly = false;
            elements.maintenanceService.readOnly = false;
            elements.assignedEmployee.style.backgroundColor = "#ffffff";
            elements.maintenanceService.style.backgroundColor = "#ffffff";
            elements.assignedEmployee.placeholder = "Выберите нового исполнителя";
            elements.maintenanceService.placeholder = "Выберите новый сервис";
            
            // Очищаем значения
            elements.assignedEmployee.value = "";
            elements.maintenanceService.value = "";
            if (elements.assignedEmployeeId) elements.assignedEmployeeId.value = "";
            if (elements.maintenanceServiceId) elements.maintenanceServiceId.value = "";
        } else {
            elements.assignedEmployee.readOnly = true;
            elements.maintenanceService.readOnly = true;
            elements.assignedEmployee.style.backgroundColor = "#f5f5f5";
            elements.maintenanceService.style.backgroundColor = "#f5f5f5";
            elements.assignedEmployee.placeholder = "Выберите исполнителя";
            elements.maintenanceService.placeholder = "Выберите сервис";
            
            // Восстанавливаем исходные значения
            elements.assignedEmployee.value = "' . safeEcho($form_data['assigned_employee_fullname'] ?? '') . '";
            elements.maintenanceService.value = "' . safeEcho($form_data['maintenance_service_fullname'] ?? '') . '";
            if (elements.assignedEmployeeId) elements.assignedEmployeeId.value = "' . safeEcho($form_data['assigned_employee_id'] ?? '') . '";
            if (elements.maintenanceServiceId) elements.maintenanceServiceId.value = "' . safeEcho($form_data['maintenance_service_id'] ?? '') . '";
        }
        
        // Автоматически устанавливаем текущее время для статусов "Отклонено" и "Выполнено"
        if (selectedStatus === "Отклонено" || selectedStatus === "Выполнено") {
            setCurrentTimeToDeadline();
        }
        
        toggleRejectionReason();
        toggleTimeInputSection();
    };

    // Функции для клиентов и оборудования
    const displayClientDetails = (liElement) => {
        const organization = liElement.getAttribute("data-organization") || "-";
        const parentDepartment = liElement.getAttribute("data-parent-department") || "-";
        const department = liElement.getAttribute("data-department") || "-";
        const clientId = liElement.getAttribute("li_js_03_client_employee_id") || "";

        let orgStructure = "";
        if (organization !== "-") orgStructure += organization;
        if (parentDepartment !== "-") orgStructure += (orgStructure ? " / " : "") + parentDepartment;
        if (department !== "-") orgStructure += (orgStructure ? " / " : "") + department;
        
        // Обновляем детали клиента
        const orgStructureElement = document.getElementById("client_organization_structure");
        const mobilePhoneElement = document.getElementById("client_mobile_phone");
        const workPhoneElement = document.getElementById("client_work_phone");
        const workplaceElement = document.getElementById("client_workplace");
        const orgStructureSection = document.getElementById("org_structure_section");
        const fullInfoOrgStructure = document.getElementById("full_info_org_structure");
        const clientDetails = document.getElementById("client_details");

        if (orgStructureElement) orgStructureElement.textContent = orgStructure || "-";
        if (mobilePhoneElement) mobilePhoneElement.textContent = liElement.getAttribute("data-mobile-phone") || "-";
        if (workPhoneElement) workPhoneElement.textContent = liElement.getAttribute("data-work-phone") || "-";
        if (workplaceElement) workplaceElement.textContent = liElement.getAttribute("data-workplace") || "-";
        if (orgStructureSection) orgStructureSection.style.display = "block";
        if (fullInfoOrgStructure) fullInfoOrgStructure.textContent = orgStructure || "-";
        if (clientDetails) clientDetails.style.display = "block";

        updateEquipmentSelect(clientId);
    };

    const updateEquipmentSelect = (clientId) => {
        const equipmentSelect = document.getElementById("equipment_id");
        if (!equipmentSelect) return;
        
        equipmentSelect.innerHTML = "";
        
        // Добавляем опцию по умолчанию
        const defaultOption = document.createElement("option");
        defaultOption.value = "";
        defaultOption.textContent = "Выберите оборудование";
        defaultOption.disabled = true;
        defaultOption.selected = true;
        equipmentSelect.appendChild(defaultOption);
        
        if (equipmentData[clientId] && equipmentData[clientId].length > 0) {
            equipmentData[clientId].forEach(equipment => {
                let displayText = "";
                if (equipment.equipment_type) displayText += equipment.equipment_type;
                if (equipment.equipment_name) displayText += (displayText ? " | " : "") + equipment.equipment_name;
                if (equipment.equipment_sap_number) displayText += (displayText ? " | " : "") + "SAP: " + equipment.equipment_sap_number;
                if (equipment.equipment_inventory_number) displayText += (displayText ? " | " : "") + "Инв: " + equipment.equipment_inventory_number;
                
                const option = document.createElement("option");
                option.value = equipment.equipment_id;
                option.textContent = displayText || "Оборудование без названия";
                equipmentSelect.appendChild(option);
            });
        } else {
            const noEquipmentOption = document.createElement("option");
            noEquipmentOption.value = "";
            noEquipmentOption.textContent = "У клиента нет оборудования";
            noEquipmentOption.disabled = true;
            noEquipmentOption.selected = true;
            equipmentSelect.appendChild(noEquipmentOption);
        }
    };

    // Функция для инициализации данных об оборудовании при загрузке
    const initEquipmentData = () => {
        const savedEquipmentId = "' . safeEcho($form_data['equipment_id'] ?? '') . '";
        
        if (savedEquipmentId) {
            // Находим информацию об оборудовании
            let equipmentInfo = null;
            for (const clientId in equipmentData) {
                equipmentInfo = equipmentData[clientId].find(eq => eq.equipment_id == savedEquipmentId);
                if (equipmentInfo) break;
            }

            if (equipmentInfo) {
                const equipmentNameElement = document.getElementById("full_info_equipment_name");
                const equipmentSpecElement = document.getElementById("full_info_equipment_spec");
                const equipmentSection = document.getElementById("equipment_section");
                
                if (equipmentNameElement) equipmentNameElement.textContent = equipmentInfo.equipment_name || "-";
                if (equipmentSpecElement) equipmentSpecElement.textContent = equipmentInfo.specification || "Не указана";
                if (equipmentSection) equipmentSection.style.display = "block";
                
                console.log("Оборудование инициализировано:", equipmentInfo);
            }
        }
    };

    // Функция для инициализации организационной структуры клиента при загрузке
    const initClientOrgStructure = () => {
        const savedClientId = "' . safeEcho($form_data['client_employee_id'] ?? '') . '";
        
        if (savedClientId) {
            const clientItem = document.querySelector("[li_js_03_client_employee_id=\'" + savedClientId + "\']");
            if (clientItem) {
                const organization = clientItem.getAttribute("data-organization") || "-";
                const parentDepartment = clientItem.getAttribute("data-parent-department") || "-";
                const department = clientItem.getAttribute("data-department") || "-";

                let orgStructure = "";
                if (organization !== "-") orgStructure += organization;
                if (parentDepartment !== "-") orgStructure += (orgStructure ? " / " : "") + parentDepartment;
                if (department !== "-") orgStructure += (orgStructure ? " / " : "") + department;
                
                const orgStructureSection = document.getElementById("org_structure_section");
                const fullInfoOrgStructure = document.getElementById("full_info_org_structure");
                
                if (orgStructureSection) orgStructureSection.style.display = "block";
                if (fullInfoOrgStructure) fullInfoOrgStructure.textContent = orgStructure || "-";
                
                console.log("Оргструктура инициализирована:", orgStructure);
            }
        }
    };

    // Функции автокомплита
    const initAutocomplete = () => {
        // Автокомплит для клиента
        const clientInput = document.getElementById("in_js_01_client_employee");
        const clientSuggestions = document.getElementById("ul_js_01_03_client_employee");
        
        if (clientInput && clientSuggestions) {
            clientInput.addEventListener("focus", function() {
                clientSuggestions.style.display = "block";
            });
            
            clientInput.addEventListener("input", function() {
                const value = this.value.toLowerCase();
                const items = clientSuggestions.querySelectorAll("li");
                let hasVisibleItems = false;
                
                items.forEach(item => {
                    const text = item.textContent.toLowerCase();
                    if (text.includes(value)) {
                        item.style.display = "block";
                        hasVisibleItems = true;
                    } else {
                        item.style.display = "none";
                    }
                });
                
                clientSuggestions.style.display = hasVisibleItems ? "block" : "none";
            });
            
            // Обработчик выбора клиента
            clientSuggestions.querySelectorAll("li").forEach(item => {
                item.addEventListener("click", function() {
                    clientInput.value = this.textContent;
                    document.getElementById("in_js_03_client_employee_id_hide").value = this.getAttribute("li_js_03_client_employee_id");
                    clientSuggestions.style.display = "none";
                    displayClientDetails(this);
                });
            });
        }

        // Автокомплит для исполнителя
        const assignedInput = document.getElementById("in_js_01_tickets_assigned_employee");
        const assignedSuggestions = document.getElementById("ul_js_01_03_tickets_executor_employee");
        
        if (assignedInput && assignedSuggestions) {
            assignedInput.addEventListener("focus", function() {
                if (!this.readOnly) {
                    assignedSuggestions.style.display = "block";
                }
            });
            
            assignedInput.addEventListener("input", function() {
                if (!this.readOnly) {
                    const value = this.value.toLowerCase();
                    const items = assignedSuggestions.querySelectorAll("li");
                    let hasVisibleItems = false;
                    
                    items.forEach(item => {
                        const text = item.textContent.toLowerCase();
                        if (text.includes(value)) {
                            item.style.display = "block";
                            hasVisibleItems = true;
                        } else {
                            item.style.display = "none";
                        }
                    });
                    
                    assignedSuggestions.style.display = hasVisibleItems ? "block" : "none";
                }
            });
            
            // Обработчик выбора исполнителя
            assignedSuggestions.querySelectorAll("li").forEach(item => {
                item.addEventListener("click", function() {
                    if (!assignedInput.readOnly) {
                        assignedInput.value = this.textContent;
                        document.getElementById("input_id_executor_employee_hide").value = this.getAttribute("li_id_executor_employee");
                        assignedSuggestions.style.display = "none";
                    }
                });
            });
        }

        // Автокомплит для сервиса
        const serviceInput = document.getElementById("in_js_01_tickets_maintenance_service");
        const serviceSuggestions = document.getElementById("ul_js_01_03_tickets_maintenance_service");
        
        if (serviceInput && serviceSuggestions) {
            serviceInput.addEventListener("focus", function() {
                if (!this.readOnly) {
                    serviceSuggestions.style.display = "block";
                }
            });
            
            serviceInput.addEventListener("input", function() {
                if (!this.readOnly) {
                    const value = this.value.toLowerCase();
                    const items = serviceSuggestions.querySelectorAll("li");
                    let hasVisibleItems = false;
                    
                    items.forEach(item => {
                        const text = item.textContent.toLowerCase();
                        if (text.includes(value)) {
                            item.style.display = "block";
                            hasVisibleItems = true;
                        } else {
                            item.style.display = "none";
                        }
                    });
                    
                    serviceSuggestions.style.display = hasVisibleItems ? "block" : "none";
                }
            });
            
            // Обработчик выбора сервиса
            serviceSuggestions.querySelectorAll("li").forEach(item => {
                item.addEventListener("click", function() {
                    if (!serviceInput.readOnly) {
                        serviceInput.value = this.textContent;
                        document.getElementById("input_id_maintenance_service_hide").value = this.getAttribute("li_id_maintenance_service");
                        serviceSuggestions.style.display = "none";
                        toggleTimeInputSection();
                    }
                });
            });
        }

        // Скрытие suggestions при клике вне
        document.addEventListener("click", function(e) {
            if (clientSuggestions && !clientInput.contains(e.target) && !clientSuggestions.contains(e.target)) {
                clientSuggestions.style.display = "none";
            }
            if (assignedSuggestions && !assignedInput.contains(e.target) && !assignedSuggestions.contains(e.target)) {
                assignedSuggestions.style.display = "none";
            }
            if (serviceSuggestions && !serviceInput.contains(e.target) && !serviceSuggestions.contains(e.target)) {
                serviceSuggestions.style.display = "none";
            }
        });
    };

    // Обработчики событий
    const initEventHandlers = () => {
        // Обработчик изменения причины отклонения
        if (elements.rejectionReason) {
            elements.rejectionReason.addEventListener("change", updateRejectionReasonFields);
        }

        // Обработчики для полей ввода времени
        const hoursInput = document.getElementById("hours_spent_input");
        const minutesInput = document.getElementById("minutes_spent_input");

        if (hoursInput) {
            hoursInput.addEventListener("change", handleTimeInput);
            hoursInput.addEventListener("input", function() {
                if (this.value < 0) this.value = 0;
                if (this.value > 24) this.value = 24;
            });
        }

        if (minutesInput) {
            minutesInput.addEventListener("change", handleTimeInput);
            minutesInput.addEventListener("input", function() {
                if (this.value < 0) this.value = 0;
                if (this.value > 59) this.value = 59;
            });
        }

        // Обработчик изменения сервиса
        if (elements.maintenanceService) {
            elements.maintenanceService.addEventListener("change", function() {
                toggleTimeInputSection();
            });
        }
                
        // Откладывание заявки
        if (elements.postponeCheckbox) {
            elements.postponeCheckbox.addEventListener("change", function() {
                const isChecked = this.checked;
                
                // Если включаем откладывание, выключаем продление
                if (isChecked && elements.extendCheckbox) {
                    elements.extendCheckbox.checked = false;
                    elements.extendCheckbox.dispatchEvent(new Event("change"));
                }
                
                // Управление видимостью контейнеров
                if (elements.postponeReasonContainer) {
                    elements.postponeReasonContainer.style.display = isChecked ? "block" : "none";
                }
                if (elements.postponeDateContainer) {
                    elements.postponeDateContainer.style.display = isChecked ? "block" : "none";
                }
                
                // Управление доступностью полей
                if (elements.postponeReason) {
                    elements.postponeReason.disabled = !isChecked;
                    elements.postponeReason.required = isChecked;
                }
                if (elements.postponeDate) {
                    elements.postponeDate.disabled = !isChecked;
                    elements.postponeDate.required = isChecked;
                }

                if (isChecked) {
                    setPostponeDate();
                    if (elements.status && elements.status.value !== "Отложено") {
                        state.previousStatus = elements.status.value;
                        
                        // СОЗДАЕМ ОПЦИЮ "ОТЛОЖЕНО" ДИНАМИЧЕСКИ
                        const postponeOption = document.createElement("option");
                        postponeOption.value = "Отложено";
                        postponeOption.textContent = "Отложено";
                        postponeOption.selected = true;
                        elements.status.appendChild(postponeOption);
                    }
                } else {
                    // УДАЛЯЕМ ОПЦИЮ "ОТЛОЖЕНО" ПРИ СНЯТИИ ГАЛОЧКИ
                    const postponeOption = elements.status.querySelector("option[value=\'Отложено\']");
                    if (postponeOption) {
                        postponeOption.remove();
                    }
                    
                    if (elements.status) elements.status.value = state.previousStatus;
                    if (elements.postponeReason) elements.postponeReason.value = "";
                    if (elements.postponeDate) elements.postponeDate.value = "";
                    
                    // Восстанавливаем исходный предельный срок
                    if (elements.deadlineHidden && state.originalDeadline) {
                        elements.deadlineHidden.value = state.originalDeadline;
                        updateDeadlineDisplay(new Date(state.originalDeadline));
                    }
                }
                
                updateFieldsAccessibility();
            });
        }

        // Продление заявки
        if (elements.extendCheckbox) {
            elements.extendCheckbox.addEventListener("change", function() {
                const isChecked = this.checked;
                
                // Если включаем продление, выключаем откладывание
                if (isChecked && elements.postponeCheckbox) {
                    elements.postponeCheckbox.checked = false;
                    elements.postponeCheckbox.dispatchEvent(new Event("change"));
                }
                
                // Управление видимостью контейнеров
                if (elements.extendReasonContainer) {
                    elements.extendReasonContainer.style.display = isChecked ? "block" : "none";
                }
                if (elements.extendDaysContainer) {
                    elements.extendDaysContainer.style.display = isChecked ? "block" : "none";
                }
                
                // Управление доступностью полей
                if (elements.extendReason) {
                    elements.extendReason.disabled = !isChecked;
                    elements.extendReason.required = isChecked;
                }
                if (elements.extendDays) {
                    elements.extendDays.disabled = !isChecked;
                    elements.extendDays.required = isChecked;
                }
                
                if (isChecked) {
                    // Автоматически выбираем 1 день по умолчанию
                    if (elements.extendDays) {
                        elements.extendDays.value = "1";
                        extendDeadline();
                    }
                } else {
                    if (elements.extendReason) elements.extendReason.value = "";
                    if (elements.extendDays) elements.extendDays.value = "";
                    
                    // Восстанавливаем исходный предельный срок
                    if (elements.deadlineHidden && state.originalDeadline) {
                        elements.deadlineHidden.value = state.originalDeadline;
                        updateDeadlineDisplay(new Date(state.originalDeadline));
                    }
                }
                
                updateFieldsAccessibility();
            });
        }

        // Изменение количества дней продления
        if (elements.extendDays) {
            elements.extendDays.addEventListener("change", function() {
                if (elements.extendCheckbox && elements.extendCheckbox.checked) {
                    extendDeadline();
                }
            });
        }

        // Изменение статуса
        if (elements.status) {
            elements.status.addEventListener("change", function() {
                const selectedStatus = this.value;
                
                if (selectedStatus === "Выполнено" && !canComplete) {
                    alert("Статус \"Выполнено\" доступен только после принятия заявки в работу (статус \"Принято\")");
                    this.value = state.previousStatus;
                } else {
                    state.previousStatus = selectedStatus;
                    updateFieldsAccessibility();
                }
            });
        }

        // Изменение даты откладывания
        if (elements.postponeDate) {
            elements.postponeDate.addEventListener("change", function() {
                if (elements.postponeCheckbox && elements.postponeCheckbox.checked) {
                    updateDeadlineFromPostponeDate(new Date(this.value));
                }
            });
        }

        // Обработчики для клиентов и оборудования
        document.addEventListener("click", function(e) {
            if (e.target.hasAttribute("li_js_03_client_employee_id")) {
                displayClientDetails(e.target);
            }
        });

        document.addEventListener("change", function(e) {
            if (e.target.id === "equipment_id") {
                const section = document.getElementById("equipment_section");
                if (section) {
                    section.style.display = "block";
                    const equipmentId = e.target.value;
                    
                    let equipmentInfo = null;
                    for (const clientId in equipmentData) {
                        equipmentInfo = equipmentData[clientId].find(eq => eq.equipment_id == equipmentId);
                        if (equipmentInfo) break;
                    }

                    const equipmentNameElement = document.getElementById("full_info_equipment_name");
                    const equipmentSpecElement = document.getElementById("full_info_equipment_spec");
                    
                    if (equipmentNameElement) equipmentNameElement.textContent = equipmentInfo?.equipment_name || "-";
                    if (equipmentSpecElement) equipmentSpecElement.textContent = equipmentInfo?.specification || "Не указана";
                }
            }
        });
    };

    // Восстановление данных при загрузке
    const restoreSavedData = () => {
        const savedClientId = "' . safeEcho($form_data['client_employee_id'] ?? '') . '";
        if (savedClientId) {
            const clientItem = document.querySelector("[li_js_03_client_employee_id=\'" + savedClientId + "\']");
            if (clientItem) {
                const clientInput = document.getElementById("in_js_01_client_employee");
                if (clientInput) clientInput.value = clientItem.textContent;
                displayClientDetails(clientItem);
                
                const savedEquipmentId = "' . safeEcho($form_data['equipment_id'] ?? '') . '";
                if (savedEquipmentId) {
                    setTimeout(() => {
                        const equipmentSelect = document.getElementById("equipment_id");
                        if (equipmentSelect) {
                            equipmentSelect.value = savedEquipmentId;
                            // Триггерим событие change чтобы обновить информацию
                            const event = new Event("change");
                            equipmentSelect.dispatchEvent(event);
                        }
                    }, 200);
                }
            }
        }
    };

    // Инициализация
    const init = () => {
        initAutocomplete();
        initEventHandlers();
        restoreSavedData();
        updateFieldsAccessibility();
        
        // Инициализация отображения предельного срока
        if (elements.deadlineHidden && elements.deadlineDisplay) {
            updateDeadlineDisplay(new Date(elements.deadlineHidden.value));
        }
        
        // Инициализация данных при загрузке
        initClientOrgStructure();
        initEquipmentData();
        
        console.log("Данные инициализированы для заявки:", {
            clientId: "' . safeEcho($form_data['client_employee_id'] ?? '') . '",
            equipmentId: "' . safeEcho($form_data['equipment_id'] ?? '') . '",
            userRole: userRole,
            isWarehouse: isWarehouse
        });
    };

    // Проверяем что все необходимые элементы существуют перед инициализацией
    if (elements.status) {
        init();
        console.log("Ticket management initialized successfully");
    } else {
        console.error("Required elements not found for ticket management");
    }
});

function printTicket() {
    window.open("' . $base_path . 'tickets/print_ticket.php?id=' . $ticket_id . '", "_blank");
}
</script>';

// Функция добавления рабочих дней
function addWorkingDays($startDate, $daysToAdd) {
    $date = new DateTime($startDate);
    $daysAdded = 0;
    
    while ($daysAdded < $daysToAdd) {
        $date->modify('+1 day');
        $dayOfWeek = $date->format('N');
        // Пропускаем выходные (суббота=6, воскресенье=7)
        if ($dayOfWeek !== '6' && $dayOfWeek !== '7') {
            $daysAdded++;
        }
    }
    
    return $date->format('Y-m-d\TH:i');
}

// Функция для правильного склонения дней
function getDayText($days) {
    $last_digit = $days % 10;
    $last_two_digits = $days % 100;
    
    if ($last_two_digits >= 11 && $last_two_digits <= 19) {
        return 'рабочих дней';
    } elseif ($last_digit == 1) {
        return 'рабочий день';
    } elseif ($last_digit >= 2 && $last_digit <= 4) {
        return 'рабочих дня';
    } else {
        return 'рабочих дней';
    }
}

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php';
?>