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

// view_approvals.php
$pageTitle = "Согласования";
$search_placeholder = 'Поиск по номеру заявки, ФИО, организации...';

// Определяем текущую страницу для активного пункта меню
$current_page = basename(__FILE__, '.php');

// Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? '';

// Получаем UUID пользователя из сессии
$user_id_employees = $_SESSION['id_employees'] ?? '';

// Проверка авторизации - только для Руководителя, Службы заказчика и Администратора
if (empty($user_role)) {
    header("Location: {$base_path}index.php");
    exit();
} elseif ($user_role === 'Новый' || $user_role === 'Пользователь') {
    header("Location: {$base_path}pages/view_tickets.php");
    exit();
}

// Настройки постраничного вывода
$records_per_page_options = [10, 20, 50, 100];

// Восстанавливаем настройки из сессии или устанавливаем по умолчанию
if (isset($_SESSION['approvals_filters'])) {
    $records_per_page = $_SESSION['approvals_filters']['per_page'] ?? 50;
    $status_filter = $_SESSION['approvals_filters']['status_filter'] ?? 'all';
    $search_query = $_SESSION['approvals_filters']['search_query'] ?? '';
    $filter_org = $_SESSION['approvals_filters']['filter_org'] ?? 'all';
} else {
    $records_per_page = 50;
    $status_filter = 'all';
    $search_query = '';
    $filter_org = 'all';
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
    if (isset($_POST['filter_org'])) {
        $filter_org = $_POST['filter_org'];
    }
    if (isset($_POST['search'])) {
        $search_query = trim($_POST['search']);
    }
    
    // Сохраняем все настройки в сессии
    $_SESSION['approvals_filters'] = [
        'status_filter' => $status_filter,
        'filter_org' => $filter_org,
        'search_query' => $search_query,
        'per_page' => $records_per_page
    ];
}

$page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
if ($page < 1) $page = 1;

// Функция для получения класса и иконки статуса согласования
function getApprovalStatusInfo($status) {
    switch ($status) {
        case 'Ожидает руководителя':
            return [
                'class' => 'status-waiting-leader',
                'icon' => 'fas fa-user-tie',
                'color' => '#17a2b8'
            ];
        case 'Ожидает службу заказчика':
            return [
                'class' => 'status-waiting-customer',
                'icon' => 'fas fa-building',
                'color' => '#6f42c1'
            ];
        case 'Ожидает закрепление специалиста':
            return [
                'class' => 'status-waiting-specialist',
                'icon' => 'fas fa-user-cog',
                'color' => '#fd7e14'
            ];
        case 'Техника закреплена':
            return [
                'class' => 'status-equipment-fixed',
                'icon' => 'fas fa-laptop',
                'color' => '#28a745'
            ];
        case 'Отклонено':
            return [
                'class' => 'status-rejected',
                'icon' => 'fas fa-times-circle',
                'color' => '#dc3545'
            ];
        case 'Возвращено':
            return [
                'class' => 'status-returned',
                'icon' => 'fas fa-undo',
                'color' => '#ffc107'
            ];
        default:
            return [
                'class' => 'status-unknown',
                'icon' => 'fas fa-question-circle',
                'color' => '#6c757d'
            ];
    }
}

// SQL запрос
$sql_approvals = "SELECT
    ar.id,
    ar.ticket_id,
    ar.action,
    ar.status,
    ar.created_at,
    e1.last_name || ' ' || e1.first_name || ' ' || e1.middle_name AS client_employee_name,
    e1.id as client_employee_id,
    o.name AS organization_name,
    o.id AS organization_id,
    d.name AS department_name,
    pd.name AS parent_department_name
FROM approvals_requests ar
JOIN employees e1 ON ar.id_employee = e1.id
LEFT JOIN organizations o ON e1.id_organizations = o.id
LEFT JOIN departments d ON e1.id_department = d.id
LEFT JOIN departments pd ON d.parent_department_id = pd.id";

// Массив для условий WHERE
$where_conditions = [];
$bind_params = [];

// --- Условия доступа по ролям ---
if ($user_role === 'Руководитель' && !empty($_SESSION['id_department'])) {
    $where_conditions[] = " e1.id_department = :leader_department ";
    $bind_params[':leader_department'] = $_SESSION['id_department'];
}

if ($user_role === 'Служба заказчика' && !empty($_SESSION['id_organizations'])) {
    $where_conditions[] = " e1.id_organizations = :customer_org ";
    $bind_params[':customer_org'] = $_SESSION['id_organizations'];
}

// --- Условия для фильтров ---

// Фильтр по статусу
if ($status_filter !== 'all') {
    $where_conditions[] = " ar.status = :status_filter ";
    $bind_params[':status_filter'] = $status_filter;
}

// Фильтр по организации (для СЗ и Администратора)
if (in_array($user_role, ['Служба заказчика', 'Администратор']) && $filter_org !== 'all') {
    $where_conditions[] = " o.id = :filter_org ";
    $bind_params[':filter_org'] = $filter_org;
}

// Поиск (по номеру заявки, ФИО, организации, действию, статусу)
// Поиск удален из фильтров, так как реализован в отдельном файле

// Подсчет общего количества записей
$count_query = "SELECT COUNT(*) as total FROM approvals_requests ar
JOIN employees e1 ON ar.id_employee = e1.id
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
    $sql_approvals .= " WHERE " . implode(" AND ", $where_conditions);
}

$sql_approvals .= " ORDER BY ar.created_at DESC LIMIT :limit OFFSET :offset";

// Выполнение запроса
try {
    $stmt = $pdo->prepare($sql_approvals);
    
    foreach ($bind_params as $param => $value) {
        $stmt->bindValue($param, $value);
    }
    
    $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $approvals = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    die("Ошибка выполнения запроса: " . $e->getMessage());
}

// Получаем список организаций для фильтра (для СЗ и Администратора)
$org_list = [];
if (in_array($user_role, ['Служба заказчика', 'Администратор'])) {
    $sql_org = "SELECT id, name FROM organizations ORDER BY name";
    $org_stmt = $pdo->query($sql_org);
    $org_list = $org_stmt->fetchAll(PDO::FETCH_ASSOC);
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

// Форма фильтров без строки поиска
$filter_form = '<div class="div-filter-container">';
$filter_form .= '<div class="filter-header">';
$filter_form .= '<h4><i class="fas fa-filter"></i> Фильтры согласований</h4>';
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
    ($status_filter === 'Ожидает руководителя' ? 'Ожидает руководителя' : 
    ($status_filter === 'Ожидает службу заказчика' ? 'Ожидает службу заказчика' : 
    ($status_filter === 'Ожидает закрепление специалиста' ? 'Ожидает закрепление специалиста' : 
    ($status_filter === 'Техника закреплена' ? 'Техника закреплена' : 
    ($status_filter === 'Отклонено' ? 'Отклонено' : 
    ($status_filter === 'Возвращено' ? 'Возвращено' : 'Все статусы'))))))) . '</span>';
$filter_form .= '<div class="custom-arrow"></div>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-options">';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'all' ? 'selected' : '') . '" data-value="all">';
$filter_form .= '<i class="fas fa-list"></i>';
$filter_form .= '<span>Все статусы</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Ожидает руководителя' ? 'selected' : '') . '" data-value="Ожидает руководителя">';
$filter_form .= '<i class="fas fa-user-tie"></i>';
$filter_form .= '<span>Ожидает руководителя</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Ожидает службу заказчика' ? 'selected' : '') . '" data-value="Ожидает службу заказчика">';
$filter_form .= '<i class="fas fa-building"></i>';
$filter_form .= '<span>Ожидает службу заказчика</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Ожидает закрепление специалиста' ? 'selected' : '') . '" data-value="Ожидает закрепление специалиста">';
$filter_form .= '<i class="fas fa-user-cog"></i>';
$filter_form .= '<span>Ожидает закрепление специалиста</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Техника закреплена' ? 'selected' : '') . '" data-value="Техника закреплена">';
$filter_form .= '<i class="fas fa-laptop"></i>';
$filter_form .= '<span>Техника закреплена</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Отклонено' ? 'selected' : '') . '" data-value="Отклонено">';
$filter_form .= '<i class="fas fa-times-circle"></i>';
$filter_form .= '<span>Отклонено</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Возвращено' ? 'selected' : '') . '" data-value="Возвращено">';
$filter_form .= '<i class="fas fa-undo"></i>';
$filter_form .= '<span>Возвращено</span>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '<select id="status_filter" name="status_filter" class="hidden-select">';
$filter_form .= '<option value="all" ' . ($status_filter === 'all' ? 'selected' : '') . '>Все статусы</option>';
$filter_form .= '<option value="Ожидает руководителя" ' . ($status_filter === 'Ожидает руководителя' ? 'selected' : '') . '>Ожидает руководителя</option>';
$filter_form .= '<option value="Ожидает службу заказчика" ' . ($status_filter === 'Ожидает службу заказчика' ? 'selected' : '') . '>Ожидает службу заказчика</option>';
$filter_form .= '<option value="Ожидает закрепление специалиста" ' . ($status_filter === 'Ожидает закрепление специалиста' ? 'selected' : '') . '>Ожидает закрепление специалиста</option>';
$filter_form .= '<option value="Техника закреплена" ' . ($status_filter === 'Техника закреплена' ? 'selected' : '') . '>Техника закреплена</option>';
$filter_form .= '<option value="Отклонено" ' . ($status_filter === 'Отклонено' ? 'selected' : '') . '>Отклонено</option>';
$filter_form .= '<option value="Возвращено" ' . ($status_filter === 'Возвращено' ? 'selected' : '') . '>Возвращено</option>';
$filter_form .= '</select>';
$filter_form .= '</div>';
$filter_form .= '</div>';

// Фильтр по организации (для СЗ и Администратора)
if (in_array($user_role, ['Служба заказчика', 'Администратор']) && !empty($org_list)) {
    $filter_form .= '<div class="form-group">';
    $filter_form .= '<label for="filter_org"><i class="fas fa-building"></i> Организация:</label>';
    $filter_form .= '<div class="custom-select-wrapper">';
    $filter_form .= '<div class="custom-select">';
    $filter_form .= '<div class="custom-select__trigger">';
    
    // Находим выбранную организацию
    $selected_org_name = 'Все организации';
    if ($filter_org !== 'all') {
        foreach ($org_list as $org) {
            if ($org['id'] == $filter_org) {
                $selected_org_name = $org['name'];
                break;
            }
        }
    }
    
    $filter_form .= '<span>' . $selected_org_name . '</span>';
    $filter_form .= '<div class="custom-arrow"></div>';
    $filter_form .= '</div>';
    $filter_form .= '<div class="custom-options">';
    $filter_form .= '<div class="custom-option ' . ($filter_org === 'all' ? 'selected' : '') . '" data-value="all">';
    $filter_form .= '<i class="fas fa-list"></i>';
    $filter_form .= '<span>Все организации</span>';
    $filter_form .= '</div>';
    
    foreach ($org_list as $org) {
        $selected = ($filter_org == $org['id']) ? 'selected' : '';
        $filter_form .= '<div class="custom-option ' . $selected . '" data-value="' . $org['id'] . '">';
        $filter_form .= '<i class="fas fa-building"></i>';
        $filter_form .= '<span>' . safeEcho($org['name']) . '</span>';
        $filter_form .= '</div>';
    }
    
    $filter_form .= '</div>';
    $filter_form .= '</div>';
    $filter_form .= '<select id="filter_org" name="filter_org" class="hidden-select">';
    $filter_form .= '<option value="all" ' . ($filter_org === 'all' ? 'selected' : '') . '>Все организации</option>';
    foreach ($org_list as $org) {
        $selected = ($filter_org == $org['id']) ? 'selected' : '';
        $filter_form .= '<option value="' . $org['id'] . '" ' . $selected . '>' . safeEcho($org['name']) . '</option>';
    }
    $filter_form .= '</select>';
    $filter_form .= '</div>';
    $filter_form .= '</div>';
}

$filter_form .= '</form>';
$filter_form .= '</div>';

// Таблица для отображения всех согласований
$content = $filter_form;
$content .= '<div class="table-container">';
$content .= '<div class="table-header">';
$content .= '<div class="table-title-section">';
$content .= '<h3><i class="fas fa-signature"></i> Список согласований</h3>';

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
$content .= '<span class="services-count">Найдено согласований: ' . $total_records . '</span>';
$content .= '</div>';
$content .= '</div>';

$content .= '<table id="sort_table" class="tickets-table">
    <thead>
        <tr>
            <th>№ заявки</th>
            <th>Организационная Структура</th>
            <th>Сотрудник</th>
            <th>Действие</th>
            <th>Статус</th>
            <th>Дата создания</th>
        </tr>
    </thead>
    <tbody>';

// Заполнение таблицы данными
if (!empty($approvals)) {
    foreach ($approvals as $approval) {
        $org_structure = '';
        if (!empty($approval['organization_name'])) {
            $org_structure .= $approval['organization_name'];
        }
        if (!empty($approval['parent_department_name'])) {
            $org_structure .= $org_structure ? ' / ' . $approval['parent_department_name'] : $approval['parent_department_name'];
        }
        if (!empty($approval['department_name'])) {
            $org_structure .= $org_structure ? ' / ' . $approval['department_name'] : $approval['department_name'];
        }
        if (empty($org_structure)) {
            $org_structure = '-';
        }
        
        $status_info = getApprovalStatusInfo($approval['status']);
        
        $created_date = date('d.m.Y H:i', strtotime($approval['created_at']));

        // Определяем, можно ли кликнуть на строку (только для ожидающих статусов)
        $can_click = in_array($approval['status'], ['Ожидает руководителя', 'Ожидает службу заказчика', 'Ожидает закрепление специалиста']);
        $row_class = $can_click ? 'clickable-row' : '';
        
        $content .= '<tr class="post ' . $row_class . '" data-id="' . safeEcho($approval['id']) . '" data-ticket-id="' . safeEcho($approval['ticket_id']) . '">';

        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<strong class="ticket-number">' . safeEcho($approval['ticket_id']) . '</strong>';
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
        $content .= '<span class="client-name">' . safeEcho($approval['client_employee_name']) . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-cogs"></i>';
        $content .= '<span class="approval-action">' . safeEcho($approval['action']) . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<span class="status-badge ' . $status_info['class'] . '">';
        $content .= '<i class="' . $status_info['icon'] . '"></i>';
        $content .= safeEcho($approval['status']);
        $content .= '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        $content .= '<td class="th-center">';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-calendar-alt"></i>';
        $content .= '<span class="creation-time">' . safeEcho($created_date) . '</span>';
        $content .= '</div>';
        $content .= '</td>';
        
        $content .= '</tr>';
    }
} else {
    $content .= '<tr>';
    $content .= '<td colspan="6" class="no-data">';
    $content .= '<div class="empty-state">';
    $content .= '<i class="fas fa-signature"></i>';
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

// Добавляем модальное окно для просмотра деталей согласования и принятия решения
$content .= '
<div id="approvalModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-signature"></i> Детали согласования</h2>
            <button class="close-btn"><i class="fas fa-times"></i></button>
        </div>
        <div class="modal-body">
            <div id="approvalContent">
                <!-- Детали согласования будут загружаться сюда через AJAX -->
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
    
    // Обработка клика по строкам таблицы
    const ticketsTable = document.querySelector("#sort_table.tickets-table");
    if (ticketsTable) {
        const rows = ticketsTable.querySelectorAll("tbody tr.clickable-row");
        
        rows.forEach(row => {
            // Делаем все ячейки кликабельными для строк, которые можно обрабатывать
            const cells = row.querySelectorAll("td");
            
            cells.forEach((cell, index) => {
                cell.classList.add(\'clickable\');
                
                cell.addEventListener("click", function() {
                    const approvalId = row.getAttribute("data-id");
                    const ticketId = row.getAttribute("data-ticket-id");
                    if (approvalId && ticketId) {
                        showApprovalDetails(approvalId, ticketId);
                    }
                });
            });
        });
        
        // Также обрабатываем клик по всей строке для совместимости
        rows.forEach(row => {
            row.addEventListener("click", function(e) {
                // Проверяем, не кликнули ли по кнопке или другому интерактивному элементу
                if (!e.target.closest(\'button\') && !e.target.closest(\'a\')) {
                    const approvalId = this.getAttribute("data-id");
                    const ticketId = this.getAttribute("data-ticket-id");
                    if (approvalId && ticketId) {
                        showApprovalDetails(approvalId, ticketId);
                    }
                }
            });
        });
    }
    
    // Модальное окно
    const modal = document.getElementById("approvalModal");
    const closeBtn = document.querySelector("#approvalModal .close-btn");
    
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

function showApprovalDetails(approvalId, ticketId) {
    const modal = document.getElementById("approvalModal");
    const approvalContent = document.getElementById("approvalContent");
    
    modal.style.display = "block";
    approvalContent.innerHTML = \'<div style="text-align: center; padding: 40px; color: #666;"><i class="fas fa-spinner fa-spin"></i> Загрузка деталей согласования...</div>\';
    
    const xhr = new XMLHttpRequest();
    xhr.open("GET", "../ajax/get_approval_details.php?approval_id=" + approvalId + "&ticket_id=" + ticketId, true);
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4) {
            if (xhr.status === 200) {
                approvalContent.innerHTML = xhr.responseText;
            } else {
                approvalContent.innerHTML = \'<div style="background: #fee; border: 1px solid #fcc; color: #c66; padding: 15px; text-align: center; border-radius: 4px; margin: 20px;"><i class="fas fa-exclamation-triangle"></i> Ошибка загрузки данных согласования</div>\';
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

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_default.php';
?>