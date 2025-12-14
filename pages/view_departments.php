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

// Определяем текущую страницу для активного пункта меню
$current_page = basename(__FILE__, '.php');

// view_departments.php
$pageTitle = "Подразделения";
$search_placeholder = 'Поиск по подразделениям';

// Получаем UUID пользователя из сессии
$user_id_employees = $_SESSION['id_employees'] ?? '';
 
// Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? '';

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

// Базовый запрос
$sql_view_departments = "SELECT
d.*,
o.name AS organization_name,
pd.name AS parent_department_name,
CONCAT(e.last_name, ' ', e.first_name, ' ', COALESCE(e.middle_name, '')) AS manager_name,
o.okopf
FROM departments d
LEFT JOIN organizations o ON d.id_organization = o.id
LEFT JOIN departments pd ON d.parent_department_id = pd.id
LEFT JOIN employees e ON d.manager_id = e.id";

// Массив для условий WHERE
$where_conditions = [];

// Условие для поиска
if (!empty($search_query)) {
    $where_conditions[] = "
    LOWER(d.name) LIKE  LOWER(:search) OR 
    LOWER(d.description) LIKE LOWER(:search) OR 
    LOWER(o.name) LIKE  LOWER(:search) OR
    LOWER(pd.name) LIKE LOWER(:search)";
}

// Добавляем условия в запрос
if (!empty($where_conditions)) {
    $sql_view_departments .= " WHERE " . implode(' AND ', $where_conditions);
}

// Сортировка по умолчанию
$sql_view_departments .= " ORDER BY d.name ASC";

$stmt = $pdo->prepare($sql_view_departments);

// Привязываем параметр поиска только если он есть
if (!empty($search_query)) {
    $search_param = '%' . strtolower($search_query) . '%';
    $stmt->bindParam(':search', $search_param, PDO::PARAM_STR);
}

$stmt->execute();
$departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Кнопка "Добавить подразделение"
$add_button = '';
if ($user_role === 'Администратор' || $user_role === 'Специалист') {
    $add_button = '<div class="add-ticket-container">';
    $add_button .= '<button title="Добавить подразделение" style="height: 35px; width: 52px;" class="add-ticket-btn" onclick="window.location.href=\''.$base_path.'departments/add_departments.php\'">';
    $add_button .= '<i class="fas fa-plus-circle"></i>';
    $add_button .= '<i class="fas fa-sitemap"></i>';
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

// Таблица для отображения подразделений
$content = '<div class="table-container">';
$content .= '<div class="table-header">';
$content .= '<h3><i class="fas fa-sitemap"></i> Список подразделений</h3>';
$content .= '<div class="table-actions">';
$content .= '<span class="services-count">Найдено подразделений: ' . count($departments) . '</span>';
$content .= '</div>';
$content .= '</div>';
$content .= '
<table id="sort_table">
  <thead>
    <tr>
      <th onclick="sortTable(0)">Организация</th>
      <th onclick="sortTable(1)">Название подразделения</th>
      <th onclick="sortTable(2)">Родительское подразделение</th>
      <th onclick="sortTable(3)">Руководитель</th>
      <th onclick="sortTable(4)">Описание</th>
    </tr>
  </thead>
  <tbody>';

// Заполнение таблицы данными
if (!empty($departments)) {
    foreach ($departments as $department) {
        if ($user_role === 'Администратор' || $user_role === 'Специалист') {
          $content .= '<tr style="cursor: pointer" class="post clickable-row" data-id="' . safeEcho($department['id']) . '">';
      } else {
          $content .= '<tr class="non-clickable-row">';
      }

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-landmark"></i>';
        $content .= '<div>';
        $content .= '<strong class="organization-name">' . safeEcho($department['organization_name'] ?? '-') . '</strong>';
        if (!empty($department['okopf'])) {
            $content .= '<div class="organization-okopf">' . safeEcho($department['okopf']) . '</div>';
        }
        $content .= '</div>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-sitemap"></i>';
        $content .= '<strong class="department-name">' . safeEcho($department['name'] ?? '-') . '</strong>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-level-up-alt"></i>';
        $content .= '<span>' . safeEcho($department['parent_department_name'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-user-tie"></i>';
        $content .= '<span>' . safeEcho($department['manager_name'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-file-alt"></i>';
        $content .= '<span class="department-description" title="' . safeEcho($department['description'] ?? '') . '">';
        if (!empty($department['description'])) {
            $content .= safeEcho(substr($department['description'], 0, 50)) . (strlen($department['description']) > 50 ? '...' : '');
        } else {
            $content .= '-';
        }
        $content .= '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '</tr>';
    }
} else {
    $content .= '<tr>';
    $content .= '<td colspan="5" class="no-data">';
    $content .= '<div class="empty-state">';
    $content .= '<i class="fas fa-sitemap"></i>';
    $content .= '<h4>Нет данных для отображения</h4>';
    $content .= '<p>Попробуйте изменить параметры поиска</p>';
    $content .= '</div>';
    $content .= '</td>';
    $content .= '</tr>';
}
$content .= '</tbody>
</table>';
$content .= '</div>';

// Добавляем JavaScript для обработки клика
$content .= '<script>
document.addEventListener("DOMContentLoaded", function() {
    // Обработка клика по строке таблицы
    const table = document.getElementById("sort_table");
    const rows = table.querySelectorAll("tbody tr");
    
    rows.forEach(row => {
        row.addEventListener("click", function() {
            const ticketId = this.getAttribute("data-id");
            if (ticketId) {
                // Создаем форму для отправки POST запроса
                const form = document.createElement("form");
                form.method = "POST";
                form.action = "'. $base_path .'departments/edit_departments.php";
                
                // Добавляем скрытые поля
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