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

// view_equipments.php
$pageTitle = "Оборудование";
$search_placeholder = 'Поиск по оборудованию';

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
if (isset($_SESSION['equipments_filters'])) {
    $records_per_page = $_SESSION['equipments_filters']['per_page'] ?? 50;
    $status_filter = $_SESSION['equipments_filters']['status_filter'] ?? 'all';
    $type_filter = $_SESSION['equipments_filters']['type_filter'] ?? 'all';
    $scope_filter = $_SESSION['equipments_filters']['scope_filter'] ?? 'my';
    $search_query = $_SESSION['equipments_filters']['search_query'] ?? '';
} else {
    $records_per_page = 50;
    $status_filter = 'all';
    $type_filter = 'all';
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
    if (isset($_POST['type_filter'])) {
        $type_filter = $_POST['type_filter'];
    }
    if (isset($_POST['scope_filter'])) {
        $scope_filter = $_POST['scope_filter'];
    }
    if (isset($_POST['search'])) {
        $search_query = trim($_POST['search']);
    }
    
    // Сохраняем все настройки в сессии
    $_SESSION['equipments_filters'] = [
        'status_filter' => $status_filter,
        'type_filter' => $type_filter,
        'scope_filter' => $scope_filter,
        'search_query' => $search_query,
        'per_page' => $records_per_page
    ];
}

$page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
if ($page < 1) $page = 1;

// Определяем доступные варианты фильтрации для роли
$available_scopes = [];
if (in_array($user_role, ['Администратор', 'Специалист'])) {
    $available_scopes = ['my', 'all'];
} else {
    $available_scopes = ['my'];
}

// Функция для получения класса и иконки статуса оборудования
function getEquipmentStatusInfo($status) {
    switch ($status) {
        case 'В работе':
            return [
                'class' => 'status-active',
                'icon' => 'fas fa-play-circle',
                'color' => '#28a745'
            ];
        case 'Списано':
            return [
                'class' => 'status-finished',
                'icon' => 'fas fa-ban',
                'color' => '#dc3545'
            ];
        case 'На складе':
            return [
                'class' => 'status-stock',
                'icon' => 'fas fa-box',
                'color' => '#17a2b8'
            ];
        default:
            return [
                'class' => 'status-unknown',
                'icon' => 'fas fa-question-circle',
                'color' => '#6c757d'
            ];
    }
}

// Функция для получения иконки типа оборудования
function getEquipmentTypeIcon($type) {
    switch ($type) {
        case 'Компьютер':
            return 'fas fa-desktop';
        case 'Монитор':
            return 'fas fa-tv';
        case 'Ноутбук':
            return 'fas fa-laptop';
        case 'Принтер':
            return 'fas fa-print';
        case 'МФУ':
            return 'fas fa-print';
        case 'Планшет':
            return 'fas fa-tablet-alt';
        case 'IPAD':
            return 'fas fa-tablet-alt';
        case 'Аппарат копировальный':
            return 'fas fa-copy';
        case 'Источник питания':
            return 'fas fa-bolt';
        case 'Инженерная машина':
            return 'fas fa-cogs';
        case 'Метрологическая лаборатория':
            return 'fas fa-flask';
        case 'Моноблок':
            return 'fas fa-desktop';
        case 'Проектор':
            return 'fas fa-video';
        case 'Рабочая станция':
            return 'fas fa-tachometer-alt';
        case 'Сервер':
            return 'fas fa-server';
        case 'Сканер':
            return 'fas fa-qrcode';
        case 'Телевизор':
            return 'fas fa-tv';
        case 'Тонкий клиент':
            return 'fas fa-network-wired';
        case 'Устройства хранения данных':
            return 'fas fa-hdd';
        case 'Факс':
            return 'fas fa-fax';
        default:
            return 'fas fa-cube';
    }
}

// SQL запрос
$sql_view_equipments = "SELECT
    eq.*,
    to_char(eq.creation_time, 'DD-MM-YYYY HH24:MI:SS') AS formatted_creation_time,
    to_char(eq.purchase_date, 'DD-MM-YYYY') AS formatted_purchase_date,
    e.last_name || ' ' || e.first_name || ' ' || e.middle_name AS client_employee_name,
    e.id as employee_id,
    o.name AS organization_name,
    d.name AS department_name,
    pd.name AS parent_department_name
FROM equipments eq 
JOIN employees e ON eq.id_employees = e.id
LEFT JOIN organizations o ON e.id_organizations = o.id
LEFT JOIN departments d ON e.id_department = d.id
LEFT JOIN departments pd ON d.parent_department_id = pd.id";

// Массив для условий WHERE
$where_conditions = [];
$bind_params = [];

// Фильтр по области просмотра
if ($scope_filter === 'my') {
    $where_conditions[] = "eq.id_employees = :user_id";
    $bind_params[':user_id'] = $user_id_employees;
} elseif ($scope_filter === 'all' && in_array($user_role, ['Администратор', 'Специалист'])) {
    // Для администраторов и специалистов показываем все оборудование
    // Без дополнительных условий
}

// Фильтр по статусу
if ($status_filter !== 'all') {
    $where_conditions[] = "eq.status = :status_filter";
    $bind_params[':status_filter'] = $status_filter;
}

// Фильтр по типу
if ($type_filter !== 'all') {
    $where_conditions[] = "eq.type = :type_filter";
    $bind_params[':type_filter'] = $type_filter;
}

// Фильтр по поиску
if (!empty($search_query)) {
    $where_conditions[] = "
        (LOWER(eq.name) LIKE LOWER(:search) OR 
         LOWER(eq.status) LIKE LOWER(:search) OR 
         LOWER(eq.type) LIKE LOWER(:search) OR 
         LOWER(e.last_name) LIKE LOWER(:search) OR 
         LOWER(e.first_name) LIKE LOWER(:search) OR 
         LOWER(e.middle_name) LIKE LOWER(:search) OR
         LOWER(eq.serial_number) LIKE LOWER(:search) OR 
         LOWER(eq.inventory_number) LIKE LOWER(:search) OR 
         LOWER(eq.sap_number) LIKE LOWER(:search) OR
         LOWER(o.name) LIKE LOWER(:search) OR
         LOWER(d.name) LIKE LOWER(:search) OR
         LOWER(pd.name) LIKE LOWER(:search))";
    $bind_params[':search'] = '%' . strtolower($search_query) . '%';
}

// Подсчет общего количества записей
$count_query = "SELECT COUNT(*) as total FROM equipments eq 
JOIN employees e ON eq.id_employees = e.id
LEFT JOIN organizations o ON e.id_organizations = o.id
LEFT JOIN departments d ON e.id_department = d.id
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
    $sql_view_equipments .= " WHERE " . implode(" AND ", $where_conditions);
}

$sql_view_equipments .= " ORDER BY eq.creation_time DESC LIMIT :limit OFFSET :offset";

// Выполнение запроса
try {
    $stmt = $pdo->prepare($sql_view_equipments);
    
    foreach ($bind_params as $param => $value) {
        $stmt->bindValue($param, $value);
    }
    
    $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $equipments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    die("Ошибка выполнения запроса: " . $e->getMessage());
}

// Кнопка "Добавить оборудование"
$add_button = '';
if ($user_role === 'Администратор' || $user_role === 'Специалист') {
    $add_button = '<div class="add-ticket-container">';
    $add_button .= '<button title="Добавить оборудование" style="height: 35px; width: 52px;" class="add-ticket-btn" onclick="window.location.href=\''. $base_path .'equipments/add_equipments.php\'">';
    $add_button .= '<i class="fas fa-plus-circle"></i>';
    $add_button .= '<i class="fas fa-desktop"></i>';
    $add_button .= '</button>';
    $add_button .= '</div>';
}
$header_add_button = $add_button;

// Форма фильтров
$filter_form = '';
if (in_array($user_role, ['Администратор', 'Специалист'])) {
$filter_form = '<div class="div-filter-container">';
$filter_form .= '<div class="filter-header">';
$filter_form .= '<h4><i class="fas fa-filter"></i> Фильтры оборудования</h4>';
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
    ($status_filter === 'В работе' ? 'В работе' : 
    ($status_filter === 'Списано' ? 'Списано' : 
    ($status_filter === 'На складе' ? 'На складе' : 'Все статусы')))) . '</span>';
$filter_form .= '<div class="custom-arrow"></div>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-options">';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'all' ? 'selected' : '') . '" data-value="all">';
$filter_form .= '<i class="fas fa-list"></i>';
$filter_form .= '<span>Все статусы</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'В работе' ? 'selected' : '') . '" data-value="В работе">';
$filter_form .= '<i class="fas fa-play-circle"></i>';
$filter_form .= '<span>В работе</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'Списано' ? 'selected' : '') . '" data-value="Списано">';
$filter_form .= '<i class="fas fa-ban"></i>';
$filter_form .= '<span>Списано</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'На складе' ? 'selected' : '') . '" data-value="На складе">';
$filter_form .= '<i class="fas fa-box"></i>';
$filter_form .= '<span>На складе</span>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '<select id="status_filter" name="status_filter" class="hidden-select">';
$filter_form .= '<option value="all" ' . ($status_filter === 'all' ? 'selected' : '') . '>Все статусы</option>';
$filter_form .= '<option value="В работе" ' . ($status_filter === 'В работе' ? 'selected' : '') . '>В работе</option>';
$filter_form .= '<option value="Списано" ' . ($status_filter === 'Списано' ? 'selected' : '') . '>Списано</option>';
$filter_form .= '<option value="На складе" ' . ($status_filter === 'На складе' ? 'selected' : '') . '>На складе</option>';
$filter_form .= '</select>';
$filter_form .= '</div>';
$filter_form .= '</div>';

$filter_form .= '<div class="form-group">';
$filter_form .= '<label for="type_filter"><i class="fas fa-desktop"></i> Тип:</label>';
$filter_form .= '<div class="custom-select-wrapper">';
$filter_form .= '<div class="custom-select">';
$filter_form .= '<div class="custom-select__trigger">';
$filter_form .= '<span>' . 
    ($type_filter === 'all' ? 'Все типы' : 
    ($type_filter === 'Компьютер' ? 'Компьютер' : 
    ($type_filter === 'Ноутбук' ? 'Ноутбук' : 
    ($type_filter === 'Монитор' ? 'Монитор' : 
    ($type_filter === 'Принтер' ? 'Принтер' : 
    ($type_filter === 'МФУ' ? 'МФУ' : 
    ($type_filter === 'Планшет' ? 'Планшет' : 
    ($type_filter === 'IPAD' ? 'IPAD' : 
    ($type_filter === 'Аппарат копировальный' ? 'Аппарат копировальный' : 
    ($type_filter === 'Источник питания' ? 'Источник питания' : 
    ($type_filter === 'Инженерная машина' ? 'Инженерная машина' : 
    ($type_filter === 'Метрологическая лаборатория' ? 'Метрологическая лаборатория' : 
    ($type_filter === 'Моноблок' ? 'Моноблок' : 
    ($type_filter === 'Проектор' ? 'Проектор' : 
    ($type_filter === 'Рабочая станция' ? 'Рабочая станция' : 
    ($type_filter === 'Сервер' ? 'Сервер' : 
    ($type_filter === 'Сканер' ? 'Сканер' : 
    ($type_filter === 'Телевизор' ? 'Телевизор' : 
    ($type_filter === 'Тонкий клиент' ? 'Тонкий клиент' : 
    ($type_filter === 'Устройства хранения данных' ? 'Устройства хранения данных' : 
    ($type_filter === 'Факс' ? 'Факс' : 'Все типы'))))))))))))))))))))) . '</span>';
$filter_form .= '<div class="custom-arrow"></div>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-options">';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'all' ? 'selected' : '') . '" data-value="all">';
$filter_form .= '<i class="fas fa-list"></i>';
$filter_form .= '<span>Все типы</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Компьютер' ? 'selected' : '') . '" data-value="Компьютер">';
$filter_form .= '<i class="fas fa-desktop"></i>';
$filter_form .= '<span>Компьютер</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Ноутбук' ? 'selected' : '') . '" data-value="Ноутбук">';
$filter_form .= '<i class="fas fa-laptop"></i>';
$filter_form .= '<span>Ноутбук</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Монитор' ? 'selected' : '') . '" data-value="Монитор">';
$filter_form .= '<i class="fas fa-tv"></i>';
$filter_form .= '<span>Монитор</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Принтер' ? 'selected' : '') . '" data-value="Принтер">';
$filter_form .= '<i class="fas fa-print"></i>';
$filter_form .= '<span>Принтер</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'МФУ' ? 'selected' : '') . '" data-value="МФУ">';
$filter_form .= '<i class="fas fa-print"></i>';
$filter_form .= '<span>МФУ</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Планшет' ? 'selected' : '') . '" data-value="Планшет">';
$filter_form .= '<i class="fas fa-tablet-alt"></i>';
$filter_form .= '<span>Планшет</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'IPAD' ? 'selected' : '') . '" data-value="IPAD">';
$filter_form .= '<i class="fas fa-tablet-alt"></i>';
$filter_form .= '<span>IPAD</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Аппарат копировальный' ? 'selected' : '') . '" data-value="Аппарат копировальный">';
$filter_form .= '<i class="fas fa-copy"></i>';
$filter_form .= '<span>Аппарат копировальный</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Источник питания' ? 'selected' : '') . '" data-value="Источник питания">';
$filter_form .= '<i class="fas fa-bolt"></i>';
$filter_form .= '<span>Источник питания</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Инженерная машина' ? 'selected' : '') . '" data-value="Инженерная машина">';
$filter_form .= '<i class="fas fa-cogs"></i>';
$filter_form .= '<span>Инженерная машина</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Метрологическая лаборатория' ? 'selected' : '') . '" data-value="Метрологическая лаборатория">';
$filter_form .= '<i class="fas fa-flask"></i>';
$filter_form .= '<span>Метрологическая лаборатория</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Моноблок' ? 'selected' : '') . '" data-value="Моноблок">';
$filter_form .= '<i class="fas fa-desktop"></i>';
$filter_form .= '<span>Моноблок</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Проектор' ? 'selected' : '') . '" data-value="Проектор">';
$filter_form .= '<i class="fas fa-video"></i>';
$filter_form .= '<span>Проектор</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Рабочая станция' ? 'selected' : '') . '" data-value="Рабочая станция">';
$filter_form .= '<i class="fas fa-tachometer-alt"></i>';
$filter_form .= '<span>Рабочая станция</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Сервер' ? 'selected' : '') . '" data-value="Сервер">';
$filter_form .= '<i class="fas fa-server"></i>';
$filter_form .= '<span>Сервер</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Сканер' ? 'selected' : '') . '" data-value="Сканер">';
$filter_form .= '<i class="fas fa-qrcode"></i>';
$filter_form .= '<span>Сканер</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Телевизор' ? 'selected' : '') . '" data-value="Телевизор">';
$filter_form .= '<i class="fas fa-tv"></i>';
$filter_form .= '<span>Телевизор</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Тонкий клиент' ? 'selected' : '') . '" data-value="Тонкий клиент">';
$filter_form .= '<i class="fas fa-network-wired"></i>';
$filter_form .= '<span>Тонкий клиент</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Устройства хранения данных' ? 'selected' : '') . '" data-value="Устройства хранения данных">';
$filter_form .= '<i class="fas fa-hdd"></i>';
$filter_form .= '<span>Устройства хранения данных</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($type_filter === 'Факс' ? 'selected' : '') . '" data-value="Факс">';
$filter_form .= '<i class="fas fa-fax"></i>';
$filter_form .= '<span>Факс</span>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '<select id="type_filter" name="type_filter" class="hidden-select">';
$filter_form .= '<option value="all" ' . ($type_filter === 'all' ? 'selected' : '') . '>Все типы</option>';
$filter_form .= '<option value="Компьютер" ' . ($type_filter === 'Компьютер' ? 'selected' : '') . '>Компьютер</option>';
$filter_form .= '<option value="Ноутбук" ' . ($type_filter === 'Ноутбук' ? 'selected' : '') . '>Ноутбук</option>';
$filter_form .= '<option value="Монитор" ' . ($type_filter === 'Монитор' ? 'selected' : '') . '>Монитор</option>';
$filter_form .= '<option value="Принтер" ' . ($type_filter === 'Принтер' ? 'selected' : '') . '>Принтер</option>';
$filter_form .= '<option value="МФУ" ' . ($type_filter === 'МФУ' ? 'selected' : '') . '>МФУ</option>';
$filter_form .= '<option value="Планшет" ' . ($type_filter === 'Планшет' ? 'selected' : '') . '>Планшет</option>';
$filter_form .= '<option value="IPAD" ' . ($type_filter === 'IPAD' ? 'selected' : '') . '>IPAD</option>';
$filter_form .= '<option value="Аппарат копировальный" ' . ($type_filter === 'Аппарат копировальный' ? 'selected' : '') . '>Аппарат копировальный</option>';
$filter_form .= '<option value="Источник питания" ' . ($type_filter === 'Источник питания' ? 'selected' : '') . '>Источник питания</option>';
$filter_form .= '<option value="Инженерная машина" ' . ($type_filter === 'Инженерная машина' ? 'selected' : '') . '>Инженерная машина</option>';
$filter_form .= '<option value="Метрологическая лаборатория" ' . ($type_filter === 'Метрологическая лаборатория' ? 'selected' : '') . '>Метрологическая лаборатория</option>';
$filter_form .= '<option value="Моноблок" ' . ($type_filter === 'Моноблок' ? 'selected' : '') . '>Моноблок</option>';
$filter_form .= '<option value="Проектор" ' . ($type_filter === 'Проектор' ? 'selected' : '') . '>Проектор</option>';
$filter_form .= '<option value="Рабочая станция" ' . ($type_filter === 'Рабочая станция' ? 'selected' : '') . '>Рабочая станция</option>';
$filter_form .= '<option value="Сервер" ' . ($type_filter === 'Сервер' ? 'selected' : '') . '>Сервер</option>';
$filter_form .= '<option value="Сканер" ' . ($type_filter === 'Сканер' ? 'selected' : '') . '>Сканер</option>';
$filter_form .= '<option value="Телевизор" ' . ($type_filter === 'Телевизор' ? 'selected' : '') . '>Телевизор</option>';
$filter_form .= '<option value="Тонкий клиент" ' . ($type_filter === 'Тонкий клиент' ? 'selected' : '') . '>Тонкий клиент</option>';
$filter_form .= '<option value="Устройства хранения данных" ' . ($type_filter === 'Устройства хранения данных' ? 'selected' : '') . '>Устройства хранения данных</option>';
$filter_form .= '<option value="Факс" ' . ($type_filter === 'Факс' ? 'selected' : '') . '>Факс</option>';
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
        ($scope_filter === 'all' ? 'Все оборудование' : 
        ($scope_filter === 'my' ? 'Мое оборудование' : 'Мое оборудование')) . '</span>';
    $filter_form .= '<div class="custom-arrow"></div>';
    $filter_form .= '</div>';
    $filter_form .= '<div class="custom-options">';
    
    if (in_array('all', $available_scopes)) {
        $filter_form .= '<div class="custom-option ' . ($scope_filter === 'all' ? 'selected' : '') . '" data-value="all">';
        $filter_form .= '<i class="fas fa-globe"></i>';
        $filter_form .= '<span>Все оборудование</span>';
        $filter_form .= '</div>';
    }
    
    if (in_array('my', $available_scopes)) {
        $filter_form .= '<div class="custom-option ' . ($scope_filter === 'my' ? 'selected' : '') . '" data-value="my">';
        $filter_form .= '<i class="fas fa-user"></i>';
        $filter_form .= '<span>Мое оборудование</span>';
        $filter_form .= '</div>';
    }
    
    $filter_form .= '</div>';
    $filter_form .= '</div>';
    $filter_form .= '<select id="scope_filter" name="scope_filter" class="hidden-select">';
    
    if (in_array('all', $available_scopes)) {
        $filter_form .= '<option value="all" ' . ($scope_filter === 'all' ? 'selected' : '') . '>Все оборудование</option>';
    }
    if (in_array('my', $available_scopes)) {
        $filter_form .= '<option value="my" ' . ($scope_filter === 'my' ? 'selected' : '') . '>Мое оборудование</option>';
    }
    
    $filter_form .= '</select>';
    $filter_form .= '</div>';
    $filter_form .= '</div>';
}

$filter_form .= '</form>';
$filter_form .= '</div>';
}

// Таблица для отображения оборудования
$content = $filter_form;
$content .= '<div class="table-container">';
$content .= '<div class="table-header">';
$content .= '<div class="table-title-section">';
$content .= '<h3><i class="fas fa-desktop"></i> Список оборудования</h3>';

// Селектор количества записей на странице
if (in_array($user_role, ['Администратор', 'Специалист'])) {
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
}
$content .= '</div>';

$content .= '<div class="table-actions">';
$content .= '<span class="services-count">Найдено оборудования: ' . $total_records . '</span>';
$content .= '</div>';
$content .= '</div>';

$content .= '<table id="sort_table" class="equipments-table specific-equipment-table">
    <thead>
        <tr>
            <th>Наименование</th>
            <th>Тип</th>
            <th>Статус</th>
            <th>SAP-номер</th>
            <th>Инв. номер</th>
            <th>Серийный номер</th>
            <th>Владелец</th>
            <th>Организационная структура</th>
            <th>Время создания</th>
            <th>Дата покупки</th>
        </tr>
    </thead>
    <tbody>';

// Заполнение таблицы данными
if (!empty($equipments)) {
    foreach ($equipments as $equipment) {
        $type_icon = getEquipmentTypeIcon($equipment['type']);
        $status_info = getEquipmentStatusInfo($equipment['status']);
        
        $org_structure = '';
        if (!empty($equipment['organization_name'])) {
            $org_structure .= $equipment['organization_name'];
        }
        if (!empty($equipment['parent_department_name'])) {
            $org_structure .= $org_structure ? ' / ' . $equipment['parent_department_name'] : $equipment['parent_department_name'];
        }
        if (!empty($equipment['department_name'])) {
            $org_structure .= $org_structure ? ' / ' . $equipment['department_name'] : $equipment['department_name'];
        }
        if (empty($org_structure)) {
            $org_structure = '-';
        }

        // Определяем, можно ли редактировать оборудование - ТОЛЬКО Администраторы и Специалисты
        $can_edit = in_array($user_role, ['Администратор', 'Специалист']);

        // Определяем, можно ли просматривать оборудование - все пользователи могут просматривать СВОЕ оборудование
        $can_view = $equipment['employee_id'] === $user_id_employees;

        if ($can_edit) {
            // Администраторы и Специалисты - полный доступ для редактирования
            $content .= '<tr class="post clickable-row" data-id="' . safeEcho($equipment['id']) . '" data-action="edit">';
        } elseif ($can_view) {
            // Обычные пользователи - только просмотр своего оборудования
            $content .= '<tr class="post clickable-row" data-id="' . safeEcho($equipment['id']) . '" data-action="view">';
        } else {
            // Нельзя ни редактировать, ни просматривать
            $content .= '<tr class="non-clickable-row">';
        }
        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<strong class="equipment-name">' . safeEcho($equipment['name']) . '</strong>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="' . $type_icon . '"></i>';
        $content .= '<span>' . safeEcho($equipment['type']) . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<span class="status-badge ' . $status_info['class'] . '">';
        $content .= '<i class="' . $status_info['icon'] . '"></i>';
        $content .= safeEcho($equipment['status']);
        $content .= '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<span>' . safeEcho($equipment['sap_number'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<span>' . safeEcho($equipment['inventory_number'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<span>' . safeEcho($equipment['serial_number'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-user"></i>';
        $content .= '<span>' . safeEcho($equipment['client_employee_name']) . '</span>';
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
        $content .= '<i class="fas fa-calendar-alt"></i>';
        $content .= '<span>' . safeEcho($equipment['formatted_creation_time']) . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-shopping-cart"></i>';
        $content .= '<span>' . safeEcho($equipment['formatted_purchase_date'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '</tr>';
    }
} else {
    $content .= '<tr>';
    $content .= '<td colspan="10" class="no-data">';
    $content .= '<div class="empty-state">';
    $content .= '<i class="fas fa-desktop"></i>';
    $content .= '<h4>Нет данных для отображения</h4>';
    if (in_array($user_role, ['Администратор', 'Специалист'])) {
    $content .= '<p>Попробуйте изменить параметры фильтрации</p>';
    } else {
      $content .= '<p>Подайте заявку на закрепление оборудования</p>';
    }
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
    
    // Обработка кликов по строкам таблицы
    const table = document.querySelector("#sort_table.equipments-table");
    if (table) {
        const rows = table.querySelectorAll("tbody tr.clickable-row");
        
        rows.forEach(row => {
            row.addEventListener("click", function() {
                const equipmentId = this.getAttribute("data-id");
                const action = this.getAttribute("data-action");
                
                if (equipmentId) {
                    const form = document.createElement("form");
                    form.method = "POST";
                    form.action = "' . $base_path . 'equipments/edit_equipments.php";
                    
                    const actionInput = document.createElement("input");
                    actionInput.type = "hidden";
                    actionInput.name = "action";
                    
                    if (action === "edit") {
                        actionInput.value = "edit_f"; // Режим редактирования
                    } else {
                        actionInput.value = "view"; // Режим просмотра
                    }
                    
                    const idInput = document.createElement("input");
                    idInput.type = "hidden";
                    idInput.name = "id";
                    idInput.value = equipmentId;
                    
                    form.appendChild(actionInput);
                    form.appendChild(idInput);
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        });
    }
});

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