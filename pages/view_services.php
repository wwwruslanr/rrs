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

// view_services.php
$pageTitle = "Сервисы"; // Динамическое название страницы
$search_placeholder = 'Поиск по сервисам'; // Динамическое название в поле поиска

// Определяем текущую страницу для активного пункта меню
$current_page = basename(__FILE__, '.php');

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

// Фильтры
$status_filter = $_POST['status_filter'] ?? 'all';
$payment_filter = $_POST['payment_filter'] ?? 'all';

// Базовый запрос
$sql_view_services = "SELECT 
  ms.*,
  CONCAT(e.last_name, ' ', e.first_name, ' ', COALESCE(e.middle_name, '')) AS manager_name,
  COUNT(soc.id_organization) AS organizations_count,
  STRING_AGG(DISTINCT o.name, ', ' ORDER BY o.name) AS organizations_list,
  STRING_AGG(DISTINCT c.contract_number, ', ' ORDER BY c.contract_number) AS contracts_list,
  d.name AS department_name
  FROM maintenance_service ms
  LEFT JOIN employees e ON ms.service_manager = e.id
  LEFT JOIN departments d ON ms.accompanied_unit = d.id
  LEFT JOIN service_organization_contracts soc ON soc.id_service = ms.id
  LEFT JOIN organizations o ON soc.id_organization = o.id
  LEFT JOIN contracts c ON soc.id_contract = c.id";

// Массив для условий WHERE
$where_conditions = [];

// Условие для поиска
if (!empty($search_query)) {
  $where_conditions[] = "
    LOWER(ms.number) LIKE LOWER(:search) OR 
    LOWER(ms.name) LIKE LOWER(:search) OR 
    LOWER(ms.description) LIKE LOWER(:search) OR
    LOWER(d.name) LIKE LOWER(:search) OR
    LOWER(e.last_name) LIKE LOWER(:search) OR
    LOWER(ms.payment_type) LIKE LOWER(:search)";
}

// Фильтр по статусу
if ($status_filter !== 'all') {
  $where_conditions[] = "ms.status = :status_filter";
}

// Фильтр по типу оплаты
if ($payment_filter !== 'all') {
  $where_conditions[] = "ms.payment_type = :payment_filter";
}

// Добавляем условия в запрос
if (!empty($where_conditions)) {
  $sql_view_services .= " WHERE " . implode(' AND ', $where_conditions);
}

// Группировка
$sql_view_services .= " GROUP BY ms.id, ms.number, ms.name, ms.description, ms.status, ms.service_manager, ms.payment_type, manager_name, d.name";

// Сортировка по умолчанию
$sql_view_services .= " ORDER BY ms.number DESC";

$stmt = $pdo->prepare($sql_view_services);

// Привязываем параметры
if (!empty($search_query)) {
  $search_param = '%' . strtolower($search_query) . '%';
  $stmt->bindParam(':search', $search_param, PDO::PARAM_STR);
}

if ($status_filter !== 'all') {
  $stmt->bindParam(':status_filter', $status_filter, PDO::PARAM_STR);
}

if ($payment_filter !== 'all') {
  $stmt->bindParam(':payment_filter', $payment_filter, PDO::PARAM_STR);
}

$stmt->execute();
$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Кнопка "Добавить сервис"
$add_button = '';
if ($user_role === 'Администратор' || $user_role === 'Специалист') {
  $add_button = '<div class="add-ticket-container">';
  $add_button .= '<button title="Добавить сервис" style="height: 35px; width: 52px;" class="add-ticket-btn" onclick="window.location.href=\''.$base_path.'maintenance_service/add_maintenance_service.php\'">';
  $add_button .= '<i class="fas fa-plus-circle"></i>';
  $add_button .= '<i class="fas fa-tools"></i>';
  $add_button .= '</button>';
  $add_button .= '</div>';
}
$header_add_button = $add_button;

// Форма фильтров
$filter_form = '<div class="div-filter-container">';
$filter_form .= '<div class="filter-header">';
$filter_form .= '<h4><i class="fas fa-filter"></i> Фильтры</h4>';
$filter_form .= '</div>';
$filter_form .= '<form method="POST" action="" class="filter-form">';
$filter_form .= '<div class="form-group">';
$filter_form .= '<label for="status_filter"><i class="fas fa-tag"></i> Статус:</label>';
$filter_form .= '<div class="custom-select-wrapper">';
$filter_form .= '<div class="custom-select">';
$filter_form .= '<div class="custom-select__trigger">';
$filter_form .= '<span>' . ($status_filter === 'all' ? 'Все статусы' : 
                            ($status_filter === 'pending' ? 'В ожидании' : 
                            ($status_filter === 'active' ? 'Активный' : 
                            ($status_filter === 'inactive' ? 'Неактивный' : 
                            ($status_filter === 'completed' ? 'Завершен' : 'Все статусы'))))) . '</span>';
$filter_form .= '<div class="custom-arrow"></div>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-options">';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'all' ? 'selected' : '') . '" data-value="all">';
$filter_form .= '<i class="fas fa-list"></i>';
$filter_form .= '<span>Все статусы</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'pending' ? 'selected' : '') . '" data-value="pending">';
$filter_form .= '<i class="fas fa-clock"></i>';
$filter_form .= '<span>В ожидании</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'active' ? 'selected' : '') . '" data-value="active">';
$filter_form .= '<i class="fas fa-play-circle"></i>';
$filter_form .= '<span>Активный</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'inactive' ? 'selected' : '') . '" data-value="inactive">';
$filter_form .= '<i class="fas fa-pause-circle"></i>';
$filter_form .= '<span>Неактивный</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($status_filter === 'completed' ? 'selected' : '') . '" data-value="completed">';
$filter_form .= '<i class="fas fa-check-circle"></i>';
$filter_form .= '<span>Завершен</span>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '<select id="status_filter" name="status_filter" class="hidden-select">';
$filter_form .= '<option value="all" ' . ($status_filter === 'all' ? 'selected' : '') . '>Все статусы</option>';
$filter_form .= '<option value="pending" ' . ($status_filter === 'pending' ? 'selected' : '') . '>В ожидании</option>';
$filter_form .= '<option value="active" ' . ($status_filter === 'active' ? 'selected' : '') . '>Активный</option>';
$filter_form .= '<option value="inactive" ' . ($status_filter === 'inactive' ? 'selected' : '') . '>Неактивный</option>';
$filter_form .= '<option value="completed" ' . ($status_filter === 'completed' ? 'selected' : '') . '>Завершен</option>';
$filter_form .= '</select>';
$filter_form .= '</div>';
$filter_form .= '</div>';

$filter_form .= '<div class="form-group">';
$filter_form .= '<label for="payment_filter"><i class="fas fa-credit-card"></i> Тип оплаты:</label>';
$filter_form .= '<div class="custom-select-wrapper">';
$filter_form .= '<div class="custom-select">';
$filter_form .= '<div class="custom-select__trigger">';
$filter_form .= '<span>' . ($payment_filter === 'all' ? 'Все типы' : 
                            ($payment_filter === 'subscription' ? 'Абонентская плата' : 
                            ($payment_filter === 'fact' ? 'Оплата по факту' : 'Все типы'))) . '</span>';
$filter_form .= '<div class="custom-arrow"></div>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-options">';
$filter_form .= '<div class="custom-option ' . ($payment_filter === 'all' ? 'selected' : '') . '" data-value="all">';
$filter_form .= '<i class="fas fa-list"></i>';
$filter_form .= '<span>Все типы</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($payment_filter === 'subscription' ? 'selected' : '') . '" data-value="subscription">';
$filter_form .= '<i class="fas fa-calendar-check"></i>';
$filter_form .= '<span>Абонентская плата</span>';
$filter_form .= '</div>';
$filter_form .= '<div class="custom-option ' . ($payment_filter === 'fact' ? 'selected' : '') . '" data-value="fact">';
$filter_form .= '<i class="fas fa-hand-holding-usd"></i>';
$filter_form .= '<span>Оплата по факту</span>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '<select id="payment_filter" name="payment_filter" class="hidden-select">';
$filter_form .= '<option value="all" ' . ($payment_filter === 'all' ? 'selected' : '') . '>Все типы</option>';
$filter_form .= '<option value="subscription" ' . ($payment_filter === 'subscription' ? 'selected' : '') . '>Абонентская плата</option>';
$filter_form .= '<option value="fact" ' . ($payment_filter === 'fact' ? 'selected' : '') . '>Оплата по факту</option>';
$filter_form .= '</select>';
$filter_form .= '</div>';
$filter_form .= '</div>';
$filter_form .= '</form>';
$filter_form .= '</div>';

// Таблица для отображения сервисов
$content = $filter_form;
$content .= '<div class="table-container">';
$content .= '<div class="table-header">';
$content .= '<h3><i class="fas fa-list"></i> Список сервисов</h3>';
$content .= '<div class="table-actions">';
$content .= '<span class="services-count">Найдено сервисов: ' . count($services) . '</span>';
$content .= '</div>';
$content .= '</div>';
$content .= '
 <table id="sort_table">
  <thead>
    <tr>
      <th onclick="sortTable(0)">Номер</th>
      <th onclick="sortTable(1)">Название</th>
      <th onclick="sortTable(2)">Сопровождающий отдел</th>
      <th onclick="sortTable(3)">Менеджер</th>
      <th onclick="sortTable(4)">Тип оплаты</th>
      <th onclick="sortTable(5)">Организации</th>
      <th onclick="sortTable(6)">Договоры</th>
      <th onclick="sortTable(7)">Статус</th>';
$content .= '</tr>
  </thead>
  <tbody>';

// Заполнение таблицы данными
if (!empty($services)) {
  foreach ($services as $service) {
    $status_class = '';
    $status_text = '';
    $status_icon = '';

    switch ($service['status']) {
      case 'pending': 
        $status_class = 'status-pending';
        $status_text = 'В ожидании';
        $status_icon = 'fas fa-clock';
        break;
      case 'active': 
        $status_class = 'status-active';
        $status_text = 'Активный';
        $status_icon = 'fas fa-play-circle';
        break;
      case 'inactive': 
        $status_class = 'status-inactive';
        $status_text = 'Неактивный';
        $status_icon = 'fas fa-pause-circle';
        break;
      case 'completed': 
        $status_class = 'status-finished';
        $status_text = 'Завершен';
        $status_icon = 'fas fa-check-circle';
        
        break;
      default: 
        $status_class = 'status-pending';
        $status_text = $service['status']; // оставляем как есть, если неизвестный статус
        $status_icon = 'fas fa-question-circle';
    }

    $payment_type_text = $service['payment_type'] === 'subscription' ? 'Абонентская плата' : 'Оплата по факту';
    $payment_icon = $service['payment_type'] === 'subscription' ? 'fas fa-calendar-check' : 'fas fa-hand-holding-usd';

    if ($user_role === 'Администратор' || $user_role === 'Специалист') {
        $content .= '<tr style="cursor: pointer" class="post clickable-row" data-id="' . safeEcho($service['id']) . '">';
    } else {
        $content .= '<tr class="non-clickable-row">';
    }

    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<span class="service-number">' . safeEcho($service['number']) . '</span>';
    $content .= '</div>';
    $content .= '</td>';

    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<strong class="service-name">' . safeEcho($service['name']) . '</strong>';
    if (!empty($service['description'])) {
      $content .= '<div class="service-description">' . safeEcho(substr($service['description'], 0, 50)) . '...</div>';
    }
    $content .= '</div>';
    $content .= '</td>';

    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<i class="fas fa-building"></i>';
    $content .= '<span>' . safeEcho($service['department_name'] ?? '-') . '</span>';
    $content .= '</div>';
    $content .= '</td>';

    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<i class="fas fa-user-tie"></i>';
    $content .= '<span>' . safeEcho($service['manager_name'] ?? '-') . '</span>';
    $content .= '</div>';
    $content .= '</td>';

    $content .= '<td>';
    $content .= '<div class="cell-content">';
    $content .= '<i class="' . $payment_icon . '"></i>';
    $content .= '<span>' . $payment_type_text . '</span>';
    $content .= '</div>';
    $content .= '</td>';

    $content .= '<td>';
    $content .= '<div class="cell-content organizations-cell">';
    $content .= '<i class="fas fa-landmark"></i>';
    $content .= '<span class="organizations-list" title="' . safeEcho($service['organizations_list'] ?? '') . '">';
    $content .= safeEcho($service['organizations_list'] ?? '-');
    $content .= '</span>';
    $content .= '</div>';
    $content .= '</td>';

    $content .= '<td>';
    $content .= '<div class="cell-content contracts-cell">';
    $content .= '<i class="fas fa-file-contract"></i>';
    $content .= '<span class="contracts-list" title="' . safeEcho($service['contracts_list'] ?? '') . '">';
    $content .= safeEcho($service['contracts_list'] ?? '-');
    $content .= '</span>';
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
    $content .= '<td colspan="8" class="no-data">';
    $content .= '<div class="empty-state">';
    $content .= '<i class="fas fa-inbox"></i>';
    $content .= '<h4>Нет данных для отображения</h4>';
    $content .= '<p>Попробуйте изменить параметры фильтрации</p>';
    $content .= '</div>';
    $content .= '</td>';
    $content .= '</tr>';
}

$content .= '</tbody>
</table>';

// Добавляем JavaScript для кастомных селектов
$content .= '<script>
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
                form.action = "'. $base_path .'maintenance_service/edit_maintenance_service.php";
                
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