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

// view_users.php
$pageTitle = "Пользователи"; // Динамическое название страницы
$search_placeholder = 'Поиск по пользователям'; // Динамическое название в поле поиска

// Определяем текущую страницу для активного пункта меню
$current_page = basename(__FILE__, '.php');

// Роль и id пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? ''; // 'Администратор', 'Специалист' или 'Пользователь'

// Если роль пользователя пустая, то перенаправляем на главную страницу, иначе если роль Новый,
// то перенаправляет на страницу Профиль
if (empty($user_role)) {
  header("Location: {$base_path}index.php"); // Замените на URL вашей главной страницы
  exit(); // Завершаем выполнение скрипта после перенаправления
} elseif ($user_role === 'Новый') {
  header("Location: {$base_path}pages/view_profile.php"); // Замените на URL вашей главной страницы
  exit(); // Завершаем выполнение скрипта после перенаправления
}

// Обработка поиска
$search_query = '';
if (isset($_POST['search'])) {
  $search_query = $_POST['search'];
}

$sql_view_users = "SELECT
  u.*,
  e.last_name || ' ' || e.first_name || ' ' || e.middle_name AS full_employee_name
  FROM users u JOIN employees e ON u.id_employees = e.id
";

// Массив для условий WHERE
$where_conditions = [];

// Условие для поиска (если есть поисковый запрос)
if (!empty($search_query)) {
  $where_conditions[] = "
    LOWER(e.last_name) LIKE  LOWER(:search) OR 
    LOWER(u.login) LIKE LOWER(:search) OR 
    LOWER(u.role::TEXT) LIKE LOWER(:search) OR
    LOWER(u.status::TEXT) LIKE LOWER(:search)";
}

// Добавляем условия в запрос
if (!empty($where_conditions)) {
  $sql_view_users .= " WHERE " . implode(' AND ', $where_conditions);
}

// Сортировка по умолчанию
$sql_view_users .= " ORDER BY e.last_name DESC";

$stmt = $pdo->prepare($sql_view_users);
// Привязываем параметр поиска только если он есть
if (!empty($search_query)) {
  $search_param = '%' . strtolower($search_query) . '%';
  $stmt->bindParam(':search', $search_param, PDO::PARAM_STR);
}
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Кнопка "Добавить сотрудника"
$add_button = '';
if ($user_role === 'Администратор' || $user_role === 'Специалист') {
    $add_button = '<div class="add-ticket-container">';
    $add_button .= '<button title="Добавить пользователя" style="height: 35px; width: 52px;" class="add-ticket-btn" onclick="window.location.href=\''. $base_path .'users/add_users.php\'">';
    $add_button .= '<i class="fas fa-plus-circle"></i>';
    $add_button .= '<i class="fas fa-user-plus"></i>';
    $add_button .= '</button>';
    $add_button .= '</div>';
}
$header_add_button = $add_button;

$horizontal_menu = '
<!-- Горизонтальное меню с иконками -->
<nav class="horizontal-menu-basic">
    <ul>
        <li>
             <a href="'.$base_path.'pages/view_users.php" class="' . ($current_page === 'view_users' ? 'active' : '') . '" title="Пользователи">
               <i class="fas fa-clipboard"></i>
               <span>Пользователи</span>
             </a>
         </li>
		 <li>
             <a href="'.$base_path.'tickets/view_tickets_completed.php" class="' . ($current_page === 'view_tickets_completed' ? 'active' : '') . '" title="Выполненные">
               <i class="fas fa-clipboard-check"></i>
               <span>Группы пользователей</span>
             </a>
         </li>
    </ul>
</nav>';

// Таблица для отображения всех заявок
$content = '<div class="table-container">';
$content .= '<div class="table-header">';
$content .= '<h3><i class="fas fa-users"></i> Список пользователей</h3>';
$content .= '<div class="table-actions">';
$content .= '<span class="services-count">Найдено пользователей: ' . count($users) . '</span>';
$content .= '</div>';
$content .= '</div>';
$content .= '
<table id="sort_table">
  <thead>
    <tr>
      <th onclick="sortTable(0)">Пользователь</th>
      <th onclick="sortTable(1)">Логин</th>
      <th onclick="sortTable(2)">Роль</th>
      <th onclick="sortTable(3)">Статус</th>';
$content .= '</tr>
  </thead>
  <tbody>';

// Заполнение таблицы данными
if (!empty($users)) {
  foreach ($users as $user){
    // Определяем класс и иконку для роли
    $role_class = '';
    $role_icon = '';
    
    switch ($user['role']) {
      case 'Администратор':
        $role_class = 'role-admin';
        $role_icon = 'fas fa-crown';
        break;
      case 'Диспетчер':
        $role_class = 'role-dispatcher';
        $role_icon = 'fas fa-headset';
        break;
      case 'Исполнитель':
        $role_class = 'role-executor';
        $role_icon = 'fas fa-tools';
        break;
      case 'Специалист':
        $role_class = 'role-specialist';
        $role_icon = 'fas fa-user-tie';
        break;
      case 'Пользователь':
        $role_class = 'role-user';
        $role_icon = 'fas fa-user';
        break;
      case 'Новый':
        $role_class = 'role-new';
        $role_icon = 'fas fa-user-clock';
        break;
      case 'Служба заказчика':
        $role_class = 'role-customer-service';
        $role_icon = 'fas fa-handshake';
        break;
      case 'Кладовщик':
        $role_class = 'role-storekeeper';
        $role_icon = 'fas fa-warehouse';
        break;
      default:
        $role_class = 'role-unknown';
        $role_icon = 'fas fa-question-circle';
    }

    if ($user_role === 'Администратор' || $user_role === 'Специалист') {
        $content .= '<tr style="cursor: pointer" class="post clickable-row" data-id="' . safeEcho($user['id']) . '">';
    } else {
        $content .= '<tr class="non-clickable-row">';
    }

    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<i class="fas fa-user-circle"></i>';
    $content .= '<span class="user-name">' . safeEcho($user['full_employee_name'] ?? '') . '</span>';
    $content .= '</div>';
    $content .= '</td>';
    
    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<i class="fas fa-user-alt"></i>';
    $content .= '<span>' . safeEcho($user['login']) . '</span>';
    $content .= '</div>';
    $content .= '</td>';
    
    $content .= '<td>';
    $content .= '<div class="cell-content role-cell">';
    $content .= '<span class="role-badge ' . $role_class . '">';
    $content .= '<i class="' . $role_icon . '"></i>';
    $content .= safeEcho($user['role']);
    $content .= '</span>';
    $content .= '</div>';
    $content .= '</td>';

    $content .= '<td>';
    $content .= '<div class="cell-content status-cell">';

    // Определяем класс и иконку для статуса
    $status_class = '';
    $status_icon = '';

    switch ($user['status']) {
        case 'Активный':
            $status_class = 'status-active';
            $status_icon = 'fas fa-check-circle';
            break;
        case 'Декретный отпуск':
            $status_class = 'status-maternity';
            $status_icon = 'fas fa-baby';
            break;
        case 'Уволен':
            $status_class = 'status-fired';
            $status_icon = 'fas fa-user-slash';
            break;
        default:
            // Если статус не распознан, используем стандартный стиль
            $status_class = 'status-inactive';
            $status_icon = 'fas fa-question-circle';
    }

    $content .= '<span class="status-badge ' . $status_class . '">';
    $content .= '<i class="' . $status_icon . '"></i>';
    $content .= safeEcho($user['status']);
    $content .= '</span>';
    $content .= '</div>';
    $content .= '</td>';
    
    $content .= '</tr>';
 }
} else {
    $content .= '<tr>';
    $content .= '<td colspan="3" class="no-data">';
    $content .= '<div class="empty-state">';
    $content .= '<i class="fas fa-inbox"></i>';
    $content .= '<h4>Нет данных для отображения</h4>';
    $content .= '<p>Попробуйте изменить параметры поиска</p>';
    $content .= '</div>';
    $content .= '</td>';
    $content .= '</tr>';
}
$content .= '</tbody>
</table>';
$content .= '</div>';

// Добавляем JavaScript для обработки клика и переключателя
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
                form.action = "'. $base_path .'users/edit_users.php";
                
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