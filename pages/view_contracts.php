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

// view_contracts.php
$pageTitle = "Договоры"; // Динамическое название страницы
$search_placeholder = 'Поиск по договорам'; // Динамическое название в поле поиска

// Роль пользователя хранится в сессии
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

// Базовый запрос
$sql_view_contracts = "SELECT 
  c.*,
  o.name AS organization_name,
  o.inn AS organization_inn,
  CASE 
    WHEN c.end_date < CURRENT_DATE THEN 'expired'
    WHEN c.end_date >= CURRENT_DATE AND c.start_date <= CURRENT_DATE THEN 'active'
    WHEN c.start_date > CURRENT_DATE THEN 'future'
    ELSE 'unknown'
    END AS contract_status
  FROM contracts c
  LEFT JOIN organizations o ON c.id_organizations = o.id";

// Условие для поиска
if (!empty($search_query)) {
  $sql_view_contracts .= " WHERE 
    LOWER(c.contract_number) LIKE LOWER(:search) OR 
    LOWER(o.name) LIKE LOWER(:search) OR 
    LOWER(o.inn) LIKE LOWER(:search)";
}

// Сортировка по умолчанию
$sql_view_contracts .= " ORDER BY c.contract_number DESC";

$stmt = $pdo->prepare($sql_view_contracts);

// Привязываем параметры
if (!empty($search_query)) {
  $search_param = '%' . strtolower($search_query) . '%';
  $stmt->bindParam(':search', $search_param, PDO::PARAM_STR);
}

$stmt->execute();
$contracts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Кнопка "Добавить договор"
$add_button = '';
if ($user_role === 'Администратор' || $user_role === 'Специалист') {
  $add_button = '<div class="add-ticket-container">';
  $add_button .= '<button title="Добавить договор" style="height: 35px; width: 52px;" class="add-ticket-btn" onclick="window.location.href=\''.$base_path.'contracts/add_contracts.php\'">';
  $add_button .= '<i class="fas fa-plus-circle"></i>';
  $add_button .= '<i class="fas fa-file-contract"></i>';
  $add_button .= '</button>';
  $add_button .= '</div>';
}
$header_add_button = $add_button;

// Таблица для отображения договоров
$content = '<div class="table-container">';
$content .= '<div class="table-header">';
$content .= '<h3><i class="fas fa-file-contract"></i> Список договоров</h3>';
$content .= '<div class="table-actions">';
$content .= '<span class="services-count">Найдено договоров: ' . count($contracts) . '</span>';
$content .= '</div>';
$content .= '</div>';
$content .= '
<table id="sort_table">
  <thead>
    <tr>
      <th onclick="sortTable(0)">Номер договора</th>
      <th onclick="sortTable(1)">Организация</th>
      <th onclick="sortTable(2)">ИНН</th>
      <th onclick="sortTable(3)">Дата начала</th>
      <th onclick="sortTable(4)">Дата окончания</th>
      <th onclick="sortTable(5)">Сумма договора</th>
      <th onclick="sortTable(6)">Статус</th>';
$content .= '</tr>
  </thead>
  <tbody>';

// Заполнение таблицы данными
if (!empty($contracts)) {
  foreach ($contracts as $contract) {
    // Определяем статус и класс для стилизации
    $status_class = '';
    $status_text = '';
    $status_icon = '';
    
    switch ($contract['contract_status']) {
      case 'active':
        $status_class = 'status-active';
        $status_text = 'Активен';
        $status_icon = 'fas fa-play-circle';
      break;
      case 'expired':
        $status_class = 'status-expired';
        $status_text = 'Просрочен';
        $status_icon = 'fas fa-exclamation-circle';
      break;
      case 'future':
        $status_class = 'status-future';
        $status_text = 'Будущий';
        $status_icon = 'fas fa-clock';
      break;
      default:
        $status_class = 'status-unknown';
        $status_text = 'Неизвестно';
        $status_icon = 'fas fa-question-circle';
    }

    if ($user_role === 'Администратор' || $user_role === 'Специалист') {
        $content .= '<tr style="cursor: pointer" class="post clickable-row" data-id="' . safeEcho($contract['id']) . '">';
    } else {
        $content .= '<tr class="non-clickable-row">';
    }
        
    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<span class="contract-number">' . safeEcho($contract['contract_number']) . '</span>';
    $content .= '</div>';
    $content .= '</td>';
    
    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<i class="fas fa-landmark"></i>';
    $content .= '<span class="organization-name">' . safeEcho($contract['organization_name']) . '</span>';
    $content .= '</div>';
    $content .= '</td>';
    
    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<i class="fas fa-id-card"></i>';
    $content .= '<span>' . safeEcho($contract['organization_inn']) . '</span>';
    $content .= '</div>';
    $content .= '</td>';
    
    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<i class="fas fa-calendar-check"></i>';
    $content .= '<span>' . formatDate($contract['start_date']) . '</span>';
    $content .= '</div>';
    $content .= '</td>';
    
    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<i class="fas fa-calendar-times"></i>';
    $content .= '<span>' . formatDate($contract['end_date']) . '</span>';
    $content .= '</div>';
    $content .= '</td>';
    
    $content .= '<td class="th-right">';
    $content .= '<div class="cell-content">';
    $content .= '<i class="fas fa-ruble-sign"></i>';
    $content .= '<span>' . formatCurrency($contract['contract_value']) . '</span>';
    $content .= '</div>';
    $content .= '</td>';
    
    $content .= '<td>';
    $content .= '<div class="cell-content status-cell">';
    $content .= '<span class="status-badge ' . $status_class . '">';
    $content .= '<i class="' . $status_icon . '"></i>';
    $content .= $status_text;
    $content .= '</span>';
    $content .= '</div>';
    $content .= '</td>';
    
    $content .= '</tr>';
  }
} else {
    $content .= '<tr>';
    $content .= '<td colspan="7" class="no-data">';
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
                form.action = "'. $base_path .'contracts/edit_contracts.php";
                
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