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

// view_tiskets.php
$pageTitle = "Заявки";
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
if (isset($_SESSION['tickets_filters'])) {
    $records_per_page = $_SESSION['tickets_filters']['per_page'] ?? 50;
    $status_filter = $_SESSION['tickets_filters']['status_filter'] ?? 'all';
    $urgency_filter = $_SESSION['tickets_filters']['urgency_filter'] ?? 'all';
    $scope_filter = $_SESSION['tickets_filters']['scope_filter'] ?? 'my';
    $search_query = $_SESSION['tickets_filters']['search_query'] ?? '';
} else {
    $records_per_page = 50;
    $status_filter = 'all';
    $urgency_filter = 'all';
    $scope_filter = 'my';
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
    if (isset($_POST['urgency_filter'])) {
        $urgency_filter = $_POST['urgency_filter'];
    }
    if (isset($_POST['scope_filter'])) {
        $scope_filter = $_POST['scope_filter'];
    }
    if (isset($_POST['search'])) {
        $search_query = trim($_POST['search']);
    }
    
    // Сохраняем все настройки в сессии
    $_SESSION['tickets_filters'] = [
        'status_filter' => $status_filter,
        'urgency_filter' => $urgency_filter,
        'scope_filter' => $scope_filter,
        'search_query' => $search_query,
        'per_page' => $records_per_page
    ];
}

$page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
if ($page < 1) $page = 1;

// Определяем доступные варианты фильтрации для роли
$available_scopes = [];
if (in_array($user_role, ['Администратор', 'Исполнитель', 'Специалист', 'Диспетчер', 'Служба заказчика', 'Кладовщик'])) {
    $available_scopes = ['my', 'department', 'all'];
} else {
    $available_scopes = ['my'];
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

// Функция для расчета оставшегося времени
function getRemainingTime($deadline_time, $status) {
    if ($status === 'Выполнено' || $status === 'Отклонено') {
        return '<span class="time-completed"><i class="fas fa-flag-checkered"></i> Завершено</span>';
    }
    
    $deadline_timestamp = strtotime($deadline_time);
    $current_timestamp = time();
    
    if ($current_timestamp > $deadline_timestamp) {
        $seconds_passed = $current_timestamp - $deadline_timestamp;
        $days = floor($seconds_passed / 86400);
        $hours = floor(($seconds_passed % 86400) / 3600);
        $minutes = floor(($seconds_passed % 3600) / 60);
        
        if ($days > 0) {
            return '<span class="time-overdue"><i class="fas fa-exclamation-triangle"></i> Просрочено на ' . $days . ' д. ' . $hours . ' ч. ' . $minutes . ' м.</span>';
        } else {
            return '<span class="time-overdue"><i class="fas fa-exclamation-triangle"></i> Просрочено на ' . $hours . ' ч. ' . $minutes . ' м.</span>';
        }
    }
    
    $seconds_remaining = $deadline_timestamp - $current_timestamp;
    $days = floor($seconds_remaining / 86400);
    $hours = floor(($seconds_remaining % 86400) / 3600);
    $minutes = floor(($seconds_remaining % 3600) / 60);
    
    if ($days > 0) {
        $time_class = $days <= 1 ? 'time-warning' : 'time-normal';
        return '<span class="' . $time_class . '"><i class="fas fa-clock"></i> ' . $days . ' д. ' . $hours . ' ч.</span>';
    } elseif ($hours > 0) {
        $time_class = $hours <= 4 ? 'time-warning' : 'time-normal';
        return '<span class="' . $time_class . '"><i class="fas fa-clock"></i> ' . $hours . ' ч. ' . $minutes . ' м.</span>';
    } else {
        return '<span class="time-critical"><i class="fas fa-hourglass-end"></i> ' . $minutes . ' м.</span>';
    }
}

// SQL запрос
$sql_view_tickets = "SELECT
    t.id,
    t.urgency_type,
    e1.last_name || ' ' || e1.first_name || ' ' || e1.middle_name AS client_employee_name,
    e1.id as client_employee_id,
    t.description,
    t.status,
    to_char(t.creation_time, 'DD-MM-YYYY HH24:MI:SS') AS formatted_creation_time,
    to_char(t.deadline, 'DD-MM-YYYY HH24:MI:SS') AS formatted_deadline_time,
    e2.last_name || ' ' || e2.first_name || ' ' || e2.middle_name AS assigned_employee_name,
    o.name AS organization_name,
    d.name AS department_name,
    pd.name AS parent_department_name
FROM tickets t
LEFT JOIN employees e1 ON t.id_client_employees = e1.id
LEFT JOIN employees e2 ON t.id_assigned_employees = e2.id
LEFT JOIN organizations o ON e1.id_organizations = o.id
LEFT JOIN departments d ON e1.id_department = d.id
LEFT JOIN departments pd ON d.parent_department_id = pd.id";

// Массив для условий WHERE
$where_conditions = [];
$bind_params = [];

// Фильтр по области просмотра
if ($scope_filter === 'my') {
    // Для ВСЕХ ролей показываем заявки, где пользователь либо клиент, либо исполнитель
    $where_conditions[] = "(t.id_client_employees = :user_id OR t.id_assigned_employees = :user_id)";
    $bind_params[':user_id'] = $user_id_employees;
} elseif ($scope_filter === 'department') {
    $user_department_sql = "SELECT id_department FROM employees WHERE id = :user_id";
    $stmt_dept = $pdo->prepare($user_department_sql);
    $stmt_dept->bindParam(':user_id', $user_id_employees, PDO::PARAM_STR);
    $stmt_dept->execute();
    $user_department = $stmt_dept->fetch(PDO::FETCH_ASSOC);
    
    if ($user_department && $user_department['id_department']) {
        $department_ids = [$user_department['id_department']];
        $child_dept_sql = "SELECT id FROM departments WHERE parent_department_id = :dept_id";
        $stmt_child = $pdo->prepare($child_dept_sql);
        $stmt_child->bindParam(':dept_id', $user_department['id_department'], PDO::PARAM_STR);
        $stmt_child->execute();
        $child_departments = $stmt_child->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($child_departments as $child) {
            $department_ids[] = $child['id'];
        }
        
        $placeholders = [];
        foreach ($department_ids as $index => $dept_id) {
            $param_name = ':dept_' . $index;
            $placeholders[] = $param_name;
            $bind_params[$param_name] = $dept_id;
        }
        
        $placeholders_str = implode(',', $placeholders);
        $where_conditions[] = "e2.id_department IN ($placeholders_str)";
    }
}

// Фильтр по статусу
if ($status_filter !== 'all') {
    $where_conditions[] = "t.status = :status_filter";
    $bind_params[':status_filter'] = $status_filter;
} else {
    $where_conditions[] = "t.status NOT IN ('Выполнено', 'Отклонено')";
}

// Фильтр по срочности
if ($urgency_filter !== 'all') {
    $current_time = date('Y-m-d H:i:s');
    $bind_params[':current_time'] = $current_time;
    
    if ($urgency_filter === 'overdue') {
        $where_conditions[] = "t.deadline < :current_time AND t.status NOT IN ('Выполнено', 'Отклонено')";
    } elseif ($urgency_filter === 'urgent') {
        $where_conditions[] = "t.deadline BETWEEN :current_time AND (:current_time::timestamp + INTERVAL '4 hours') AND t.status NOT IN ('Выполнено', 'Отклонено')";
    }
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
         LOWER(d.name) LIKE LOWER(:search) OR
         LOWER(pd.name) LIKE LOWER(:search) OR
         LOWER(t.id::TEXT) LIKE LOWER(:search))";
    $bind_params[':search'] = '%' . strtolower($search_query) . '%';
}

// Подсчет общего количества записей
$count_query = "SELECT COUNT(*) as total FROM tickets t
LEFT JOIN employees e1 ON t.id_client_employees = e1.id
LEFT JOIN employees e2 ON t.id_assigned_employees = e2.id
LEFT JOIN organizations o ON e1.id_organizations = o.id
LEFT JOIN departments d ON e1.id_department = d.id
LEFT JOIN departments pd ON d.parent_department_id = pd.id";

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

// Основной запрос с LIMIT и OFFSET
if (!empty($where_conditions)) {
    $sql_view_tickets .= " WHERE " . implode(" AND ", $where_conditions);
}

$sql_view_tickets .= " ORDER BY t.id DESC LIMIT :limit OFFSET :offset";

// Выполнение запроса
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

// Кнопка "Создать заявку"
$add_button = '';
    $add_button = '<div class="add-ticket-container">';
    $add_button .= '<button title="Создать заявку" style="height: 35px; width: 52px;" class="add-ticket-btn" onclick="window.location.href=\''.$base_path.'tickets/add_tickets.php\'">';
    $add_button .= '<i class="fas fa-plus-circle"></i>';
    $add_button .= '<i class="fa-solid fa-file"></i>';
    $add_button .= '</button>';
    $add_button .= '</div>';
$header_add_button = $add_button;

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

// Форма фильтров
$filter_form = '<div class="div-filter-container">';
$filter_form .= '<div class="filter-header">';
$filter_form .= '<h4><i class="fas fa-filter"></i> Фильтры заявок</h4>';
$filter_form .= '</div>';
$filter_form .= '<form method="POST" action="" class="filter-form" id="filterForm">';
$filter_form .= '<input type="hidden" name="page" value="1">';

$filter_form .= '<div class="form-group">';
$filter_form .= '<label for="status_filter"><i class="fas fa-tag"></i> Статус:</label>';
$filter_form .= '<div class="custom-select-wrapper">';
$filter_form .= '<div class="custom-select">';
$filter_form .= '<div class="custom-select__trigger">';
$filter_form .= '<span>' . 
    ($status_filter === 'all' ? 'Все статусы' : 
    ($status_filter === 'Новое' ? 'Новое' : 
    ($status_filter === 'Назначена' ? 'Назначена' : 
    ($status_filter === 'Принято' ? 'Принято' : 
    ($status_filter === 'Отложено' ? 'Отложено' : 
    ($status_filter === 'Согласуется' ? 'Согласуется' : 
    ($status_filter === 'Продолжить др. специалисту' ? 'Продолжить др. специалисту' : 
    ($status_filter === 'Отклонено' ? 'Отклонено' : 'Все статусы')))))))) . '</span>';
$filter_form .= '<div class="custom-arrow"></div>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-options">';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'all' ? 'selected' : '') . '" data-value="all">';
$filter_form .= '<i class="fas fa-list"></i>';
$filter_form .= '<span>Все статусы</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Новое' ? 'selected' : '') . '" data-value="Новое">';
$filter_form .= '<i class="fas fa-star"></i>';
$filter_form .= '<span>Новое</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Назначена' ? 'selected' : '') . '" data-value="Назначена">';
$filter_form .= '<i class="fas fa-user-check"></i>';
$filter_form .= '<span>Назначена</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Принято' ? 'selected' : '') . '" data-value="Принято">';
$filter_form .= '<i class="fas fa-check"></i>';
$filter_form .= '<span>Принято</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Отложено' ? 'selected' : '') . '" data-value="Отложено">';
$filter_form .= '<i class="fas fa-pause-circle"></i>';
$filter_form .= '<span>Отложено</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Согласуется' ? 'selected' : '') . '" data-value="Согласуется">';
$filter_form .= '<i class="fas fa-clipboard-check"></i>';
$filter_form .= '<span>Согласуется</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Продолжить др. специалисту' ? 'selected' : '') . '" data-value="Продолжить др. специалисту">';
$filter_form .= '<i class="fas fa-share-alt"></i>';
$filter_form .= '<span>Продолжить др. специалисту</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Отклонено' ? 'selected' : '') . '" data-value="Отклонено">';
$filter_form .= '<i class="fas fa-times-circle"></i>';
$filter_form .= '<span>Отклонено</span>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '<select id="status_filter" name="status_filter" class="hidden-select">';
$filter_form .= '<option value="all" ' . ($status_filter === 'all' ? 'selected' : '') . '>Все статусы</option>';
$filter_form .= '<option value="Новое" ' . ($status_filter === 'Новое' ? 'selected' : '') . '>Новое</option>';
$filter_form .= '<option value="Назначена" ' . ($status_filter === 'Назначена' ? 'selected' : '') . '>Назначена</option>';
$filter_form .= '<option value="Принято" ' . ($status_filter === 'Принято' ? 'selected' : '') . '>Принято</option>';
$filter_form .= '<option value="Отложено" ' . ($status_filter === 'Отложено' ? 'selected' : '') . '>Отложено</option>';
$filter_form .= '<option value="Согласуется" ' . ($status_filter === 'Согласуется' ? 'selected' : '') . '>Согласуется</option>';
$filter_form .= '<option value="Продолжить др. специалисту" ' . ($status_filter === 'Продолжить др. специалисту' ? 'selected' : '') . '>Продолжить др. специалисту</option>';
$filter_form .= '<option value="Отклонено" ' . ($status_filter === 'Отклонено' ? 'selected' : '') . '>Отклонено</option>';
$filter_form .= '</select>';
$filter_form .= '</div>';
$filter_form .= '</div>';

$filter_form .= '<div class="form-group">';
$filter_form .= '<label for="urgency_filter"><i class="fas fa-clock"></i> Срочность:</label>';
$filter_form .= '<div class="custom-select-wrapper">';
$filter_form .= '<div class="custom-select">';
$filter_form .= '<div class="custom-select__trigger">';
$filter_form .= '<span>' . 
    ($urgency_filter === 'all' ? 'Все заявки' : 
    ($urgency_filter === 'overdue' ? 'Просроченные' : 
    ($urgency_filter === 'urgent' ? 'Срочные (до 4ч)' : 'Все заявки'))) . '</span>';
$filter_form .= '<div class="custom-arrow"></div>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-options">';
$filter_form .= '<div class="custom-option ' . ($urgency_filter === 'all' ? 'selected' : '') . '" data-value="all">';
$filter_form .= '<i class="fas fa-list"></i>';
$filter_form .= '<span>Все заявки</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($urgency_filter === 'overdue' ? 'selected' : '') . '" data-value="overdue">';
$filter_form .= '<i class="fas fa-exclamation-triangle"></i>';
$filter_form .= '<span>Просроченные</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($urgency_filter === 'urgent' ? 'selected' : '') . '" data-value="urgent">';
$filter_form .= '<i class="fas fa-hourglass-end"></i>';
$filter_form .= '<span>Срочные (до 4ч)</span>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '<select id="urgency_filter" name="urgency_filter" class="hidden-select">';
$filter_form .= '<option value="all" ' . ($urgency_filter === 'all' ? 'selected' : '') . '>Все заявки</option>';
$filter_form .= '<option value="overdue" ' . ($urgency_filter === 'overdue' ? 'selected' : '') . '>Просроченные</option>';
$filter_form .= '<option value="urgent" ' . ($urgency_filter === 'urgent' ? 'selected' : '') . '>Срочные (до 4ч)</option>';
$filter_form .= '</select>';
$filter_form .= '</div>';
$filter_form .= '</div>';

// Фильтр области просмотра
if (count($available_scopes) > 1) {
    $filter_form .= '<div class="form-group">';
    $filter_form .= '<label for="scope_filter"><i class="fas fa-eye"></i> Область просмотра:</label>';
    $filter_form .= '<div class="custom-select-wrapper">';
    $filter_form .= '<div class="custom-select">';
    $filter_form .= '<div class="custom-select__trigger">';
    $filter_form .= '<span>' . 
        ($scope_filter === 'all' ? 'Все заявки' : 
        ($scope_filter === 'department' ? 'Заявки отдела' : 
        ($scope_filter === 'my' ? 'Мои заявки' : 'Все заявки'))) . '</span>';
    $filter_form .= '<div class="custom-arrow"></div>';
    $filter_form .= '</div>';
    $filter_form .= '<div class="custom-options">';
    
    if (in_array('all', $available_scopes)) {
        $filter_form .= '<div class="custom-option ' . ($scope_filter === 'all' ? 'selected' : '') . '" data-value="all">';
        $filter_form .= '<i class="fas fa-globe"></i>';
        $filter_form .= '<span>Все заявки</span>';
        $filter_form .= '</div>';
    }
    
    if (in_array('department', $available_scopes)) {
        $filter_form .= '<div class="custom-option ' . ($scope_filter === 'department' ? 'selected' : '') . '" data-value="department">';
        $filter_form .= '<i class="fas fa-users"></i>';
        $filter_form .= '<span>Заявки отдела</span>';
        $filter_form .= '</div>';
    }
    
    if (in_array('my', $available_scopes)) {
        $filter_form .= '<div class="custom-option ' . ($scope_filter === 'my' ? 'selected' : '') . '" data-value="my">';
        $filter_form .= '<i class="fas fa-user"></i>';
        $filter_form .= '<span>Мои заявки</span>';
        $filter_form .= '</div>';
    }
    
    $filter_form .= '</div>';
    $filter_form .= '</div>';
    $filter_form .= '<select id="scope_filter" name="scope_filter" class="hidden-select">';
    
    if (in_array('all', $available_scopes)) {
        $filter_form .= '<option value="all" ' . ($scope_filter === 'all' ? 'selected' : '') . '>Все заявки</option>';
    }
    if (in_array('department', $available_scopes)) {
        $filter_form .= '<option value="department" ' . ($scope_filter === 'department' ? 'selected' : '') . '>Заявки отдела</option>';
    }
    if (in_array('my', $available_scopes)) {
        $filter_form .= '<option value="my" ' . ($scope_filter === 'my' ? 'selected' : '') . '>Мои заявки</option>';
    }
    
    $filter_form .= '</select>';
    $filter_form .= '</div>';
    $filter_form .= '</div>';
}

$filter_form .= '</form>';
$filter_form .= '</div>';

// Таблица для отображения всех заявок
$content = $filter_form;
$content .= '<div class="table-container">';
$content .= '<div class="table-header">';
$content .= '<div class="table-title-section">';
$content .= '<h3><i class="fas fa-clipboard"></i> Список заявок</h3>';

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

$content .= '<table id="sort_table" class="tickets-table">
    <thead>
        <tr>
            <th>№ заявки</th>
            <th>Организационная Структура</th>
            <th>Клиент</th>
            <th>Описание</th>
            <th>Статус</th>
            <th>Время создания</th>';
// Показываем колонку "Оставшееся время" только если роль не Пользователь и не Новый
if (!in_array($user_role, ['Пользователь', 'Новый'])) {
    $content .= '<th>Оставшееся время</th>';
}
$content .= '<th>Исполнитель</th>';
$content .= '</tr>
    </thead>
    <tbody>';

// Заполнение таблицы данными
if (!empty($tickets)) {
    foreach ($tickets as $ticket) {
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
        
        $status_info = getStatusInfo($ticket['status']);
        
        $remaining_time = '-';
        if (!empty($ticket['formatted_deadline_time'])) {
            $remaining_time = getRemainingTime($ticket['formatted_deadline_time'], $ticket['status']);
        }

        $is_urgent = false;
        if (isset($ticket['urgency_type']) && $ticket['urgency_type'] === 'urgent') {
            $is_urgent = true;
        }

        $content .= '<tr class="post" data-id="' . safeEcho($ticket['id']) . '">';

        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<strong class="ticket-number">' . safeEcho($ticket['id']) . '</strong>';
        $content .= '<i class="fas fa-history history-icon" title="Просмотреть историю"></i>';
        if ($is_urgent) {
            $content .= '<i class="fas fa-exclamation-triangle urgent-indicator" title="Срочная заявка!"></i>';
        }
        $content .= '</div>';
        $content .= '</td>';
        
        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-sitemap"></i>';
        $content .= '<span class="org-structure">' . safeEcho($org_structure) . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-user"></i>';
        $content .= '<span class="client-name">' . safeEcho($ticket['client_employee_name']) . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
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
        
        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<span class="status-badge ' . $status_info['class'] . '">';
        $content .= '<i class="' . $status_info['icon'] . '"></i>';
        $content .= safeEcho($ticket['status']);
        $content .= '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-calendar-alt"></i>';
        $content .= '<span class="creation-time">' . safeEcho($ticket['formatted_creation_time']) . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        // Показываем ячейку "Оставшееся время" только если роль не Пользователь и не Новый
        if (!in_array($user_role, ['Пользователь', 'Новый'])) {
            $content .= '<td class="th-center">';
            $content .= '<div class="cell-content">';
            $content .= $remaining_time;
            $content .= '</div>';
            $content .= '</td>';
        }
        
        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-user-tie"></i>';
        $content .= '<span class="executor-name">' . safeEcho($ticket['assigned_employee_name'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        $content .= '</tr>';
    }
} else {
    $colspan = in_array($user_role, ['Пользователь', 'Новый']) ? 7 : 8;
    $content .= '<tr>';
    $content .= '<td colspan="' . $colspan . '" class="no-data">';
    $content .= '<div class="empty-state">';
    $content .= '<i class="fas fa-clipboard"></i>';
    $content .= '<h4>Нет данных для отображения</h4>';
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
    // Инициализация кастомных селектов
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
        
        // Выбор опции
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
                
                // Отправляем форму
                hiddenSelect.form.submit();
            });
        });
    });
    
    // Закрытие селектов при клике вне их
    document.addEventListener("click", function() {
        customSelects.forEach(select => {
            select.classList.remove("open");
        });
    });
    
    // ИСПРАВЛЕННЫЙ КОД - используем уникальный класс
    const ticketsTable = document.querySelector("#sort_table.tickets-table");
    if (ticketsTable) {
        const rows = ticketsTable.querySelectorAll("tbody tr");
        
        // Обработка клика по иконке истории
        rows.forEach(row => {
            const historyIcon = row.querySelector(".history-icon");
            if (historyIcon) {
                historyIcon.addEventListener("click", function(e) {
                    e.stopPropagation();
                    e.preventDefault();
                    const ticketId = row.getAttribute("data-id");
                    if (ticketId) {
                        showTicketHistory(ticketId);
                    }
                });
            }
        });
        
        // Делаем все ячейки кроме первой кликабельными
        rows.forEach(row => {
            const cells = row.querySelectorAll("td");
            
            cells.forEach((cell, index) => {
                // Пропускаем первую ячейку (где иконка истории)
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
    }
    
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