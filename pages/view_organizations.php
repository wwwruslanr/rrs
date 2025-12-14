<?php
// Показ ошибок
ini_set("error_reporting", E_ALL);
ini_set("display_errors", 1);
ini_set("display_startup_errors", 1);

include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/config.php'; // Подключение конфигурационного файла, содержащего настройки приложения
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/db.php'; // Подключение к базе данных
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/function.php'; // Подключение функций
session_start(); // Запуск сессии
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/session_timeout.php'; // Подключение файла с проверкой сессии


// view_organizations.php
$pageTitle = "Организации";
$search_placeholder = 'Поиск по организациям';

// Определяем текущую страницу для активного пункта меню
$current_page = basename(__FILE__, '.php');

// Роль и id пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? '';
$user_id_employees = $_SESSION['id_employees'] ?? '';

// Проверка авторизации
if (empty($user_role)) {
    header("Location: {$base_path}index.php");
    exit();
} elseif ($user_role === 'Новый') {
    header("Location: {$base_path}pages/view_profile.php");
    exit();
}

// Обработка поиска
$search_query = '';
if (isset($_POST['search'])) {
    $search_query = $_POST['search'];
}

// Массив для условий WHERE
$where_conditions = [];


$sql_view_organizations = "SELECT * FROM organizations o";
// Условие для поиска
if (!empty($search_query)) {
    $where_conditions[] = "
    LOWER(name) LIKE  LOWER(:search) OR 
    LOWER(address) LIKE LOWER(:search) OR 
    LOWER(inn) LIKE LOWER(:search) OR 
    LOWER(kpp) LIKE LOWER(:search) OR  
    LOWER(payment_account) LIKE LOWER(:search) OR 
    LOWER(ogrn) LIKE LOWER(:search) OR 
    LOWER(okopf::TEXT) LIKE LOWER(:search)";
}

// Добавляем условия в запрос
if (!empty($where_conditions)) {
    $sql_view_organizations .= " WHERE " . implode(' AND ', $where_conditions);
}

// Сортировка по умолчанию
$sql_view_organizations .= " ORDER BY o.name DESC";

$stmt = $pdo->prepare($sql_view_organizations);
if (!empty($search_query)) {
    $search_param = '%' . strtolower($search_query) . '%';
    $stmt->bindParam(':search', $search_param, PDO::PARAM_STR);
}
$stmt->execute();
$organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Кнопка "Добавить организацию"
$add_button = '';
if ($user_role === 'Администратор' || $user_role === 'Специалист') {
    $add_button = '<div class="add-ticket-container">';
    $add_button .= '<button title="Добавить организацию" style="height: 35px; width: 52px;" class="add-ticket-btn" onclick="window.location.href=\''. $base_path .'organizations/add_organizations.php\'">';
    $add_button .= '<i class="fas fa-plus-circle"></i>';
    $add_button .= '<i class="fas fa-building"></i>';
    $add_button .= '</button>';
    $add_button .= '</div>';
}
$header_add_button = $add_button;

// Максимально простое меню
$horizontal_menu = '
<!-- Простое горизонтальное меню -->
<nav class="horizontal-menu-basic">
  <ul>
    <li>
      <a href="view_organizations.php" class="' . ($current_page === 'view_organizations' ? 'active' : '') . '" title="Организации">
        <i class="fas fa-landmark"></i>
        <span>Организации</span>
      </a>
    </li>
    <li>
      <a href="view_departments.php" class="' . ($current_page === 'view_departments' ? 'active' : '') . '" title="Подразделения">
        <i class="fas fa-sitemap"></i>
        <span>Подразделения</span>
      </a>
    </li>
    <li>
      <a href="view_employees.php" class="' . ($current_page === 'view_employees' ? 'active' : '') . '" title="Сотрудники">
        <i class="fas fa-users"></i>
        <span>Сотрудники</span>
      </a>
    </li>
  </ul>
</nav>
';

// Таблица для отображения организаций
$content = '<div class="table-container">';
$content .= '<div class="table-header">';
$content .= '<h3><i class="fas fa-landmark"></i> Список организаций</h3>';
$content .= '<div class="table-actions">';
$content .= '<span class="services-count">Найдено организаций: ' . count($organizations) . '</span>';
$content .= '</div>';
$content .= '</div>';
$content .= '
<table id="sort_table">
  <thead>
    <tr>
      <th onclick="sortTable(0)">Название</th>
      <th onclick="sortTable(1)">Адрес</th>
      <th onclick="sortTable(2)">ИНН</th>
      <th onclick="sortTable(3)">КПП</th>
      <th onclick="sortTable(4)">Расчетный счет</th>
      <th onclick="sortTable(5)">ОГРН</th>
    </tr>
  </thead>
  <tbody>';
  
// Заполнение таблицы данными
if (!empty($organizations)) {
    foreach ($organizations as $organization) {
        if ($user_role === 'Администратор' || $user_role === 'Специалист') {
            $content .= '<tr style="cursor: pointer" class="post clickable-row" data-id="' . safeEcho($organization['id']) . '">';
        } else {
            $content .= '<tr class="non-clickable-row">';
        }

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-landmark"></i>';
        $content .= '<div>';
        $content .= '<strong class="organization-name">' . safeEcho($organization['name']) . '</strong>';
        if (!empty($organization['okopf'])) {
            $content .= '<div class="organization-okopf">' . safeEcho($organization['okopf']) . '</div>';
        }
        $content .= '</div>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-map-marker-alt"></i>';
        $content .= '<span>' . safeEcho($organization['address'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-id-card"></i>';
        $content .= '<span>' . safeEcho($organization['inn'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-hashtag"></i>';
        $content .= '<span>' . safeEcho($organization['kpp'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-credit-card"></i>';
        $content .= '<span>' . safeEcho($organization['payment_account'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-file-contract"></i>';
        $content .= '<span>' . safeEcho($organization['ogrn'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '</tr>';
    }
} else {
    $content .= '<tr>';
    $content .= '<td colspan="6" class="no-data">';
    $content .= '<div class="empty-state">';
    $content .= '<i class="fas fa-landmark"></i>';
    $content .= '<h4>Нет данных для отображения</h4>';
    $content .= '<p>Попробуйте изменить параметры поиска</p>';
    $content .= '</div>';
    $content .= '</td>';
    $content .= '</tr>';
}
$content .= '</tbody>
</table>';
$content .= '</div>';

// JavaScript для обработки клика
$content .= '<script>
document.addEventListener("DOMContentLoaded", function() {
    const table = document.getElementById("sort_table");
    const rows = table.querySelectorAll("tbody tr");
    
    rows.forEach(row => {
        row.addEventListener("click", function() {
            const ticketId = this.getAttribute("data-id");
            if (ticketId) {
                const form = document.createElement("form");
                form.method = "POST";
                form.action = "'. $base_path .'organizations/edit_organizations.php";
                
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
    }); 
});
</script>';

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_default.php';
?>