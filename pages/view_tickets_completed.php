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

// view_tickets_completed.php
$pageTitle = "Выполненные заявки";
$search_placeholder = 'Поиск по заявкам';

// Определяем текущую страницу для активного пункта меню
$current_page = basename(__FILE__, '.php');

// Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? '';

// Получаем UUID пользователя из сессии
$user_id_employees = $_SESSION['id_employees'] ?? '';

// Проверка авторизации
if (empty($user_role)) {
    header("Location: {$base_path}index.php");
    exit();
} elseif ($user_role === 'Новый') {
    header("Location: {$base_path}pages/view_profile.php");
    exit();
}

// Настройки постраничного вывода
$records_per_page_options = [10, 20, 50, 100];

// Восстанавливаем настройки из сессии или устанавливаем по умолчанию
if (isset($_SESSION['completed_tickets_filters'])) {
    $records_per_page = $_SESSION['completed_tickets_filters']['per_page'] ?? 50;
    $status_filter = $_SESSION['completed_tickets_filters']['status_filter'] ?? 'all';
    $date_from = $_SESSION['completed_tickets_filters']['date_from'] ?? '';
    $date_to = $_SESSION['completed_tickets_filters']['date_to'] ?? '';
    $search_query = $_SESSION['completed_tickets_filters']['search_query'] ?? '';
} else {
    $records_per_page = 50;
    $status_filter = 'all';
    $date_from = '';
    $date_to = '';
    $search_query = '';
}

// Обновляем настройки из POST запроса
if (!empty($_POST)) {
    if (isset($_POST['per_page'])) {
        $records_per_page = (int)$_POST['per_page'];
        if (!in_array($records_per_page, $records_per_page_options)) {
            $records_per_page = 50;
        }
    }
    if (isset($_POST['status_filter'])) {
        $status_filter = $_POST['status_filter'];
    }
    if (isset($_POST['date_from'])) {
        $date_from = $_POST['date_from'];
    }
    if (isset($_POST['date_to'])) {
        $date_to = $_POST['date_to'];
    }
    if (isset($_POST['search'])) {
        $search_query = trim($_POST['search']);
    }
    
    // Сохраняем все настройки в сессии
    $_SESSION['completed_tickets_filters'] = [
        'status_filter' => $status_filter,
        'date_from' => $date_from,
        'date_to' => $date_to,
        'search_query' => $search_query,
        'per_page' => $records_per_page
    ];
}

$page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
if ($page < 1) $page = 1;

// Сначала получим все возможные статусы из базы данных
try {
    $stmt_statuses = $pdo->query("SELECT unnest(enum_range(NULL::tickets_status)) as status");
    $all_statuses = $stmt_statuses->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    // Если не получается получить статусы, используем стандартные
    $all_statuses = ['Новое', 'Назначена', 'Принято', 'Отложено', 'Согласуется', 'Продолжить др. специалисту', 'Выполнено', 'Отклонено'];
}

// Определяем завершенные статусы
$completed_statuses = array_intersect(['Выполнено', 'Отклонено'], $all_statuses);
if (empty($completed_statuses)) {
    $completed_statuses = ['Выполнено', 'Отклонено']; // fallback
}

// Функция для получения класса и иконки статуса
function getStatusInfo($status) {
    switch ($status) {
        case 'Новое':
            return [
                'class' => 'status-new',
                'icon' => 'fas fa-star',
                'color' => '#6f42c1'
            ];
        case 'Назначена':
            return [
                'class' => 'status-assigned', 
                'icon' => 'fas fa-user-check',
                'color' => '#17a2b8'
            ];
        case 'Принято':
            return [
                'class' => 'status-accepted',
                'icon' => 'fas fa-check', 
                'color' => '#28a745'
            ];
        case 'Отложено':
            return [
                'class' => 'status-paused',
                'icon' => 'fas fa-pause-circle',
                'color' => '#ffc107'
            ];
        case 'Согласуется':
            return [
                'class' => 'status-approval',
                'icon' => 'fas fa-clipboard-check',
                'color' => '#20c997'
            ];
        case 'Продолжить др. специалисту':
            return [
                'class' => 'status-redirected',
                'icon' => 'fas fa-share-alt',
                'color' => '#fd7e14'
            ];
        case 'Выполнено':
            return [
                'class' => 'status-completed',
                'icon' => 'fas fa-check-circle',
                'color' => '#28a745'
            ];
        case 'Отклонено':
            return [
                'class' => 'status-rejected',
                'icon' => 'fas fa-times-circle',
                'color' => '#dc3545'
            ];
        default:
            return [
                'class' => 'status-unknown',
                'icon' => 'fas fa-question-circle',
                'color' => '#6c757d'
            ];
    }
}

// Добавляем SQL-запрос с учетом структуры таблицы tickets
$sql_view_tickets = "SELECT
    t.id,
    t.urgency_type,
    t.description,
    t.status,
    t.hours_spent,
    t.minutes_spent,
    to_char(t.creation_time, 'DD-MM-YYYY HH24:MI:SS') AS formatted_creation_time,
    to_char(t.deadline, 'DD-MM-YYYY HH24:MI:SS') AS formatted_deadline_time,
    
    -- Клиент (сотрудник, создавший заявку)
    e1.last_name || ' ' || e1.first_name || ' ' || e1.middle_name AS client_employee_name,
    e1.id as client_employee_id,
    
    -- Исполнитель
    e2.last_name || ' ' || e2.first_name || ' ' || e2.middle_name AS assigned_employee_name,
    
    -- Организационная структура клиента
    o.name AS organization_name,
    d.name AS department_name,
    pd.name AS parent_department_name,
    
    -- Оборудование (если есть)
    eq.name AS equipment_name,
    eq.inventory_number AS equipment_inventory_number,
    
    -- Услуга ТО
    ms.name AS maintenance_service_name
    
FROM tickets t
LEFT JOIN employees e1 ON t.id_client_employees = e1.id
LEFT JOIN employees e2 ON t.id_assigned_employees = e2.id
LEFT JOIN organizations o ON e1.id_organizations = o.id
LEFT JOIN departments d ON e1.id_department = d.id
LEFT JOIN departments pd ON d.parent_department_id = pd.id
LEFT JOIN equipments eq ON t.id_client_equipments = eq.id
LEFT JOIN maintenance_service ms ON t.id_maintenance_service = ms.id";

// Массив для условий WHERE
$where_conditions = [];
$bind_params = [];

if ($user_role === 'Исполнитель') {
    $where_conditions[] = "t.id_assigned_employees = :user_id";
    $bind_params[':user_id'] = $user_id_employees;
} elseif ($user_role === 'Пользователь' || $user_role === 'Служба заказчика' || $user_role === 'Кладовщик') {
    $where_conditions[] = "t.id_client_employees = :user_id";
    $bind_params[':user_id'] = $user_id_employees;
}

// Фильтр по статусу выполненных заявок
if ($status_filter !== 'all') {
    $where_conditions[] = "t.status = :status_filter";
    $bind_params[':status_filter'] = $status_filter;
} else {
    // Показываем все завершенные заявки
    $status_placeholders = [];
    foreach ($completed_statuses as $index => $status) {
        $param_name = ":status_$index";
        $status_placeholders[] = $param_name;
        $bind_params[$param_name] = $status;
    }
    $where_conditions[] = "t.status IN (" . implode(', ', $status_placeholders) . ")";
}

// Фильтр по датам (по времени дедлайна/завершения)
if (!empty($date_from) && !empty($date_to)) {
    $where_conditions[] = "t.deadline >= :date_from AND t.deadline <= :date_to";
    $bind_params[':date_from'] = $date_from;
    $bind_params[':date_to'] = $date_to;
} elseif (!empty($date_from)) {
    $where_conditions[] = "t.deadline >= :date_from";
    $bind_params[':date_from'] = $date_from;
} elseif (!empty($date_to)) {
    $where_conditions[] = "t.deadline <= :date_to";
    $bind_params[':date_to'] = $date_to;
}

if (!empty($search_query)) {
    $where_conditions[] = "
        (LOWER(e1.last_name) LIKE LOWER(:search) OR 
         LOWER(e1.first_name) LIKE LOWER(:search) OR 
         LOWER(e1.middle_name) LIKE LOWER(:search) OR 
         LOWER(e2.last_name) LIKE LOWER(:search) OR 
         LOWER(e2.first_name) LIKE LOWER(:search) OR 
         LOWER(e2.middle_name) LIKE LOWER(:search) OR
         LOWER(t.description) LIKE LOWER(:search) OR
         LOWER(t.status::text) LIKE LOWER(:search) OR  
         LOWER(o.name) LIKE LOWER(:search) OR
         LOWER(eq.name) LIKE LOWER(:search) OR
         LOWER(eq.inventory_number) LIKE LOWER(:search) OR
         LOWER(ms.name) LIKE LOWER(:search) OR
         LOWER(t.id::TEXT) LIKE LOWER(:search))";
    $bind_params[':search'] = '%' . strtolower($search_query) . '%';
}

// Подсчет общего количества записей для постраничной навигации
$count_query = "SELECT COUNT(*) as total FROM tickets t
LEFT JOIN employees e1 ON t.id_client_employees = e1.id
LEFT JOIN employees e2 ON t.id_assigned_employees = e2.id
LEFT JOIN organizations o ON e1.id_organizations = o.id
LEFT JOIN departments d ON e1.id_department = d.id
LEFT JOIN departments pd ON d.parent_department_id = pd.id
LEFT JOIN equipments eq ON t.id_client_equipments = eq.id
LEFT JOIN maintenance_service ms ON t.id_maintenance_service = ms.id";

if (!empty($where_conditions)) {
    $count_query .= " WHERE " . implode(" AND ", $where_conditions);
}

$stmt_count = $pdo->prepare($count_query);
foreach ($bind_params as $key => $value) {
    $stmt_count->bindValue($key, $value);
}
$stmt_count->execute();
$total_records = $stmt_count->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_records / $records_per_page);
if ($page > $total_pages && $total_pages > 0) $page = $total_pages;

// Расчет смещения для LIMIT
$offset = ($page - 1) * $records_per_page;

// Основной запрос для получения данных с LIMIT и OFFSET
if (!empty($where_conditions)) {
    $sql_view_tickets .= " WHERE " . implode(" AND ", $where_conditions);
}

$sql_view_tickets .= " ORDER BY t.deadline DESC LIMIT :limit OFFSET :offset";

// Подготовка и выполнение запроса
try {
    $stmt = $pdo->prepare($sql_view_tickets);
    
    foreach ($bind_params as $param => $value) {
        $stmt->bindValue($param, $value);
    }
    
    $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    die("Ошибка выполнения запроса: " . $e->getMessage());
}

$horizontal_menu = '
<!-- Горизонтальное меню с иконками -->
<nav class="horizontal-menu-basic">
    <ul>
        <li>
             <a href="'.$base_path.'pages/view_tickets.php" class="' . ($current_page === 'view_tickets' ? 'active' : '') . '" title="Текущие">
               <i class="fas fa-clipboard"></i>
               <span>Текущие</span>
             </a>
         </li>
		 <li>
             <a href="'.$base_path.'pages/view_tickets_completed.php" class="' . ($current_page === 'view_tickets_completed' ? 'active' : '') . '" title="Выполненные">
               <i class="fas fa-clipboard-check"></i>
               <span>Выполненные</span>
             </a>
         </li>
		 <li>
             <a href="'.$base_path.'pages/view_approvals.php" class="' . ($current_page === 'view_approvals' ? 'active' : '') . '" title="Согласование">
               <i class="fas fa-signature"></i>
               <span>Согласование</span>
             </a>
         </li>
		<li>
            <a href="'.$base_path.'pages/view_tickets_reports.php" class="' . ($current_page === 'view_tickets_reports' ? 'active' : '') . '" title="Отчеты">
                <i class="fas fa-chart-bar"></i>
                <span>Отчеты</span>
            </a>
        </li>
    </ul>
</nav>';

// Форма фильтров - БЕЗ кнопки "Применить"
$filter_form = '<div class="div-filter-container">';
$filter_form .= '<div class="filter-header">';
$filter_form .= '<h4><i class="fas fa-filter"></i> Фильтры выполненных заявок</h4>';
$filter_form .= '</div>';
$filter_form .= '<form method="POST" action="" class="filter-form" id="filterForm">';
$filter_form .= '<input type="hidden" name="page" value="1">';

$filter_form .= '<div class="form-group">';
$filter_form .= '<label for="status_filter"><i class="fas fa-tag"></i> Статус:</label>';
$filter_form .= '<div class="custom-select-wrapper">';
$filter_form .= '<div class="custom-select">';
$filter_form .= '<div class="custom-select__trigger">';
$filter_form .= '<span>' . 
    ($status_filter === 'all' ? 'Все завершенные' : 
    ($status_filter === 'Выполнено' ? 'Выполнено' : 
    ($status_filter === 'Отклонено' ? 'Отклонено' : 'Выполнено'))) . '</span>';
$filter_form .= '<div class="custom-arrow"></div>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-options">';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'all' ? 'selected' : '') . '" data-value="all">';
$filter_form .= '<i class="fas fa-list"></i>';
$filter_form .= '<span>Все завершенные</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Выполнено' ? 'selected' : '') . '" data-value="Выполнено">';
$filter_form .= '<i class="fas fa-check-circle"></i>';
$filter_form .= '<span>Выполнено</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Отклонено' ? 'selected' : '') . '" data-value="Отклонено">';
$filter_form .= '<i class="fas fa-times-circle"></i>';
$filter_form .= '<span>Отклонено</span>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '<select id="status_filter" name="status_filter" class="hidden-select">';
$filter_form .= '<option value="all" ' . ($status_filter === 'all' ? 'selected' : '') . '>Все завершенные</option>';
$filter_form .= '<option value="Выполнено" ' . ($status_filter === 'Выполнено' ? 'selected' : '') . '>Выполнено</option>';
$filter_form .= '<option value="Отклонено" ' . ($status_filter === 'Отклонено' ? 'selected' : '') . '>Отклонено</option>';
$filter_form .= '</select>';
$filter_form .= '</div>';
$filter_form .= '</div>';

$filter_form .= '<div class="form-group">';
$filter_form .= '<label for="date_from"><i class="fas fa-calendar-alt"></i> Дата завершения с:</label>';
$filter_form .= '<input type="date" id="date_from" name="date_from" value="' . safeEcho($date_from) . '" onchange="document.getElementById(\'filterForm\').submit()">';
$filter_form .= '</div>';
$filter_form .= '<div class="form-group">';
$filter_form .= '<label for="date_to"><i class="fas fa-calendar-alt"></i> Дата завершения по:</label>';
$filter_form .= '<input type="date" id="date_to" name="date_to" value="' . safeEcho($date_to) . '" onchange="document.getElementById(\'filterForm\').submit()">';
$filter_form .= '</div>';

$filter_form .= '</form>';
$filter_form .= '</div>';

// Таблица для отображения выполненных заявок
$content = $filter_form;
$content .= '<div class="table-container">';
$content .= '<div class="table-header">';
$content .= '<div class="table-title-section">';
$content .= '<h3><i class="fas fa-clipboard-check"></i> Выполненные заявки</h3>';

// Селектор количества записей на странице
$content .= '<div class="records-per-page-section">';
$content .= '<span class="records-label">Показывать по:</span>';
$content .= '<div class="records-selector">';
$content .= '<select id="per_page" name="per_page" onchange="changePerPage(this.value)">';
foreach ($records_per_page_options as $option) {
    $selected = $records_per_page == $option ? 'selected' : '';
    $content .= '<option value="' . $option . '" ' . $selected . '>' . $option . '</option>';
}
$content .= '</select>';
$content .= '</div>';
$content .= '</div>';
$content .= '</div>';

$content .= '<div class="table-actions">';
$content .= '<span class="services-count">Найдено заявок: ' . $total_records . '</span>';
$content .= '</div>';
$content .= '</div>';

$content .= '<table id="sort_table">
    <thead>
        <tr>
            <th onclick="sortTable(0)">№ заявки</th>
            <th onclick="sortTable(1)">Организационная Структура</th>
            <th onclick="sortTable(2)">Клиент</th>
            <th onclick="sortTable(3)">Описание</th>
            <th onclick="sortTable(4)">Статус</th>
            <th onclick="sortTable(5)">Время создания</th>
            <th onclick="sortTable(6)">Время завершения</th>
            <th onclick="sortTable(7)">Затраченное время</th>
            <th onclick="sortTable(8)">Исполнитель</th>';
$content .= '</tr>
    </thead>
    <tbody>';

// Заполнение таблицы данными
if (!empty($tickets)) {
    foreach ($tickets as $ticket) {
        // Формируем организационную структуру
        $org_structure = '';
        if (!empty($ticket['organization_name'])) {
            $org_structure .= $ticket['organization_name'];
        }
        if (!empty($ticket['parent_department_name'])) {
            $org_structure .= $org_structure ? ' / ' . $ticket['parent_department_name'] : $ticket['parent_department_name'];
        }
        if (!empty($ticket['department_name'])) {
            $org_structure .= $org_structure ? ' / ' . $ticket['department_name'] : $ticket['department_name'];
        }
        if (empty($org_structure)) {
            $org_structure = '-';
        }
        
        // Получаем информацию о статусе
        $status_info = getStatusInfo($ticket['status']);

        // Определяем срочность
        $is_urgent = false;
        if (isset($ticket['urgency_type']) && $ticket['urgency_type'] === 'urgent') {
            $is_urgent = true;
        }

        // Формируем затраченное время
        $time_spent = '';
        if (!empty($ticket['hours_spent']) || !empty($ticket['minutes_spent'])) {
            $hours = $ticket['hours_spent'] ?? 0;
            $minutes = $ticket['minutes_spent'] ?? 0;
            if ($hours > 0 && $minutes > 0) {
                $time_spent = $hours . ' ч. ' . $minutes . ' м.';
            } elseif ($hours > 0) {
                $time_spent = $hours . ' ч.';
            } elseif ($minutes > 0) {
                $time_spent = $minutes . ' м.';
            } else {
                $time_spent = '-';
            }
        } else {
            $time_spent = '-';
        }

        $content .= '<tr class="post" data-id="' . safeEcho($ticket['id']) . '">';

        // Номер заявки
        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<strong class="ticket-number">' . safeEcho($ticket['id']) . '</strong>';
        $content .= '<i class="fas fa-history history-icon" title="Просмотреть историю" onclick="event.stopPropagation(); showTicketHistory(\'' . safeEcho($ticket['id']) . '\')"></i>';
        if ($is_urgent) {
            $content .= '<i class="fas fa-exclamation-triangle urgent-indicator" title="Была срочной заявкой"></i>';
        }
        $content .= '</div>';
        $content .= '</td>';
        
        // Организационная структура
        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-sitemap"></i>';
        $content .= '<span class="org-structure">' . safeEcho($org_structure) . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        // Клиент
        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-user"></i>';
        $content .= '<span class="client-name">' . safeEcho($ticket['client_employee_name']) . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        // Описание
        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-file-alt"></i>';
        $content .= '<span class="ticket-description" title="' . safeEcho($ticket['description'] ?? '') . '">';
        if (!empty($ticket['description'])) {
            $content .= safeEcho(substr($ticket['description'], 0, 50)) . (strlen($ticket['description']) > 50 ? '...' : '');
        } else {
            $content .= '-';
        }
        $content .= '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        // Статус
        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<span class="status-badge ' . $status_info['class'] . '">';
        $content .= '<i class="' . $status_info['icon'] . '"></i>';
        $content .= safeEcho($ticket['status']);
        $content .= '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        // Время создания
        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-calendar-alt"></i>';
        $content .= '<span class="creation-time">' . safeEcho($ticket['formatted_creation_time']) . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        // Время завершения
        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-flag-checkered"></i>';
        $content .= '<span class="deadline-time">' . safeEcho($ticket['formatted_deadline_time'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        // Затраченное время
        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-clock"></i>';
        $content .= '<span class="time-spent">' . safeEcho($time_spent) . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        // Исполнитель
        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-user-tie"></i>';
        $content .= '<span class="executor-name">' . safeEcho($ticket['assigned_employee_name'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        $content .= '</tr>';
    }
} else {
    $content .= '<tr>';
    $content .= '<td colspan="9" class="no-data">';
    $content .= '<div class="empty-state">';
    $content .= '<i class="fas fa-clipboard-check"></i>';
    $content .= '<h4>Нет выполненных заявок</h4>';
    $content .= '<p>Попробуйте изменить параметры фильтрации</p>';
    $content .= '</div>';
    $content .= '</td>';
    $content .= '</tr>';
}
$content .= '</tbody>
</table>';

// Добавляем постраничную навигацию
$content .= '<div class="pagination-container">';
$content .= '<div class="pagination-info">';
$content .= 'Показано ' . (($page - 1) * $records_per_page + 1) . '-' . min($page * $records_per_page, $total_records) . ' из ' . $total_records . ' записей';
$content .= '</div>';

$content .= '<div class="pagination-controls">';
// Кнопка "Предыдущая"
$content .= '<button class="pagination-btn" onclick="changePage(' . ($page > 1 ? $page - 1 : 1) . ')" ' . ($page <= 1 ? 'disabled' : '') . '>';
$content .= '<i class="fas fa-chevron-left"></i> Предыдущая';
$content .= '</button>';

// Номера страниц
$content .= '<div class="page-numbers">';
$start_page = max(1, $page - 2);
$end_page = min($total_pages, $page + 2);

if ($start_page > 1) {
    $content .= '<button class="page-number" onclick="changePage(1)">1</button>';
    if ($start_page > 2) {
        $content .= '<span class="page-ellipsis">...</span>';
    }
}

for ($i = $start_page; $i <= $end_page; $i++) {
    $content .= '<button class="page-number ' . ($i == $page ? 'active' : '') . '" onclick="changePage(' . $i . ')">' . $i . '</button>';
}

if ($end_page < $total_pages) {
    if ($end_page < $total_pages - 1) {
        $content .= '<span class="page-ellipsis">...</span>';
    }
    $content .= '<button class="page-number" onclick="changePage(' . $total_pages . ')">' . $total_pages . '</button>';
}

$content .= '</div>';

// Кнопка "Следующая"
$content .= '<button class="pagination-btn" onclick="changePage(' . ($page < $total_pages ? $page + 1 : $total_pages) . ')" ' . ($page >= $total_pages ? 'disabled' : '') . '>';
$content .= 'Следующая <i class="fas fa-chevron-right"></i>';
$content .= '</button>';
$content .= '</div>';
$content .= '</div>';
$content .= '</div>';

// Добавляем модальное окно для просмотра истории
$content .= '
<div id="historyModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-history"></i> История заявки</h2>
            <button class="close-btn"><i class="fas fa-times"></i></button>
        </div>
        <div class="modal-body">
            <div id="historyContent">
                <!-- История будет загружаться сюда через AJAX -->
            </div>
        </div>
    </div>
</div>';

// JavaScript
$content .= '
<script>
document.addEventListener("DOMContentLoaded", function() {
    // Инициализация кастомных селектов с автоматической отправкой формы
    const customSelects = document.querySelectorAll(".custom-select");
    
    customSelects.forEach(select => {
        const trigger = select.querySelector(".custom-select__trigger");
        const options = select.querySelector(".custom-options");
        const hiddenSelect = select.nextElementSibling;
        
        // Открытие/закрытие селекта
        trigger.addEventListener("click", function(e) {
            e.stopPropagation();
            const isOpen = select.classList.contains("open");
            
            // Закрываем все остальные селекты
            document.querySelectorAll(".custom-select").forEach(s => {
                s.classList.remove("open");
            });
            
            // Открываем/закрываем текущий
            if (!isOpen) {
                select.classList.add("open");
            }
        });
        
        // Выбор опции - автоматически отправляем форму
        options.querySelectorAll(".custom-option").forEach(option => {
            option.addEventListener("click", function() {
                const value = this.getAttribute("data-value");
                const text = this.querySelector("span").textContent;
                
                // Обновляем триггер
                trigger.querySelector("span").textContent = text;
                
                // Обновляем скрытый select
                hiddenSelect.value = value;
                
                // Обновляем стили выбранной опции
                options.querySelectorAll(".custom-option").forEach(opt => {
                    opt.classList.remove("selected");
                });
                this.classList.add("selected");
                
                // Закрываем селект
                select.classList.remove("open");
                
                // Автоматически отправляем форму
                document.getElementById("filterForm").submit();
            });
        });
    });
    
    // Закрытие селектов при клике вне их
    document.addEventListener("click", function() {
        customSelects.forEach(select => {
            select.classList.remove("open");
        });
    });
    
    // Обработка клика по строкам таблицы
    const table = document.getElementById("sort_table");
    const rows = table.querySelectorAll("tbody tr");
    
    rows.forEach(row => {
        const cells = row.querySelectorAll("td");
        
        cells.forEach((cell, index) => {
            if (index !== 0) {
                cell.classList.add(\'clickable\');
                
                cell.addEventListener("click", function() {
                    const ticketId = row.getAttribute("data-id");
                    if (ticketId) {
                        const form = document.createElement("form");
                        form.method = "POST";
                        form.action = "' . $base_path . 'tickets/edit_tickets.php";
                        
                        const actionInput = document.createElement("input");
                        actionInput.type = "hidden";
                        actionInput.name = "action";
                        actionInput.value = "edit_f";
                        
                        const idInput = document.createElement("input");
                        idInput.type = "hidden";
                        idInput.name = "id";
                        idInput.value = ticketId;
                        
                        form.appendChild(actionInput);
                        form.appendChild(idInput);
                        document.body.appendChild(form);
                        form.submit();
                    }
                });
            }
        });
    });
    
    // Модальное окно
    const modal = document.getElementById("historyModal");
    const closeBtn = document.querySelector(".close-btn");
    
    function closeModal() {
        modal.style.display = "none";
    }
    
    if (closeBtn) closeBtn.onclick = closeModal;
    
    window.onclick = function(event) {
        if (event.target == modal) {
            closeModal();
        }
    }
    
    document.addEventListener("keydown", function(event) {
        if (event.key === "Escape") {
            closeModal();
        }
    });
});

function showTicketHistory(ticketId) {
    const modal = document.getElementById("historyModal");
    const historyContent = document.getElementById("historyContent");
    
    modal.style.display = "block";
    historyContent.innerHTML = \'<div style="text-align: center; padding: 40px; color: #666;"><i class="fas fa-spinner fa-spin"></i> Загрузка истории...</div>\';
    
    const xhr = new XMLHttpRequest();
    xhr.open("GET", "../api/get_ticket_history.php?id=" + ticketId, true);
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4) {
            if (xhr.status === 200) {
                historyContent.innerHTML = xhr.responseText;
            } else {
                historyContent.innerHTML = \'<div style="background: #fee; border: 1px solid #fcc; color: #c66; padding: 15px; text-align: center; border-radius: 4px; margin: 20px;"><i class="fas fa-exclamation-triangle"></i> Ошибка загрузки истории</div>\';
            }
        }
    };
    xhr.send();
}

// Функция для изменения количества записей на странице
function changePerPage(perPage) {
    const form = document.getElementById("filterForm");
    const perPageInput = document.createElement("input");
    perPageInput.type = "hidden";
    perPageInput.name = "per_page";
    perPageInput.value = perPage;
    form.appendChild(perPageInput);
    form.submit();
}

// Функция для изменения страницы
function changePage(pageNum) {
    const form = document.getElementById("filterForm");
    const pageInput = document.createElement("input");
    pageInput.type = "hidden";
    pageInput.name = "page";
    pageInput.value = pageNum;
    form.appendChild(pageInput);
    form.submit();
}
</script>';
$content .= '
<script>
// Только для заявок - отключаем подсветку первой ячейки
document.addEventListener("DOMContentLoaded", function() {
    const style = document.createElement("style");
    style.textContent = `
        /* Отключаем первую ячейку только на этой странице */
        table#sort_table tbody tr:hover td:first-child {
            background-color: inherit !important;
            cursor: default !important;
        }
    `;
    document.head.appendChild(style);
});
</script>';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_default.php';
?>