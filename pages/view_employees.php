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

// view_employees.php
$pageTitle = "Сотрудники";
$search_placeholder = 'Поиск по сотрудникам';

// Определяем текущую страницу для активного пункта меню
$current_page = basename(__FILE__, '.php');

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

// Настройки постраничного вывода
$records_per_page_options = [10, 20, 50, 100];

// Восстанавливаем настройки из сессии или устанавливаем по умолчанию
if (isset($_SESSION['employees_filters'])) {
    $records_per_page = $_SESSION['employees_filters']['per_page'] ?? 20;
    $search_query = $_SESSION['employees_filters']['search_query'] ?? '';
} else {
    $records_per_page = 20;
    $search_query = '';
}

// Обновляем настройки из POST запроса
if (!empty($_POST)) {
    if (isset($_POST['per_page'])) {
        $records_per_page = (int)$_POST['per_page'];
        if (!in_array($records_per_page, $records_per_page_options)) {
            $records_per_page = 20;
        }
    }
    if (isset($_POST['search'])) {
        $search_query = trim($_POST['search']);
    }
    
    // Сохраняем все настройки в сессии
    $_SESSION['employees_filters'] = [
        'search_query' => $search_query,
        'per_page' => $records_per_page
    ];
}

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;

// Получаем букву для фильтрации
$letter_filter = isset($_GET['letter']) ? trim($_GET['letter']) : '';

// Формируем условия WHERE
$where_conditions = [];
$params = [];

// Условие для поиска
if (!empty($search_query)) {
    $where_conditions[] = "
    LOWER(e.last_name) LIKE LOWER(:search) OR 
    LOWER(e.first_name) LIKE LOWER(:search) OR 
    LOWER(e.id_organizations::TEXT) LIKE LOWER(:search) OR 
    LOWER(e.position) LIKE LOWER(:search) OR  
    LOWER(e.email) LIKE LOWER(:search) OR 
    LOWER(e.workplace) LIKE LOWER(:search)";
    $params[':search'] = '%' . strtolower($search_query) . '%';
}

// Условие для фильтрации по букве
if ($letter_filter) {
    $where_conditions[] = "SUBSTRING(e.last_name, 1, 1) = :letter";
    $params[':letter'] = $letter_filter;
}

// Подсчет общего количества записей для постраничной навигации
$count_query = "SELECT COUNT(*) as total FROM employees e
LEFT JOIN organizations o ON e.id_organizations = o.id
LEFT JOIN departments d ON e.id_department = d.id
LEFT JOIN departments pd ON d.parent_department_id = pd.id";

if (!empty($where_conditions)) {
    $count_query .= " WHERE " . implode(" AND ", $where_conditions);
}

$stmt_count = $pdo->prepare($count_query);
$stmt_count->execute($params);
$total_records = $stmt_count->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_records / $records_per_page);
if ($page > $total_pages && $total_pages > 0) $page = $total_pages;

// Расчет смещения для LIMIT
$offset = ($page - 1) * $records_per_page;

// Основной запрос для получения данных с LIMIT и OFFSET
$sql_view_employees = "SELECT
e.id,
e.email,
e.position,
e.mobile_phone,
e.work_phone,
e.workplace,
o.name AS organization_name,
d.name AS department_name,
pd.name AS parent_department_name,
e.last_name || ' ' || e.first_name || ' ' || e.middle_name AS employee_name,
o.okopf FROM employees e
LEFT JOIN organizations o ON e.id_organizations = o.id
LEFT JOIN departments d ON e.id_department = d.id
LEFT JOIN departments pd ON d.parent_department_id = pd.id";

if (!empty($where_conditions)) {
    $sql_view_employees .= " WHERE " . implode(" AND ", $where_conditions);
}

// Сортировка по умолчанию
$sql_view_employees .= " ORDER BY e.last_name, e.first_name LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql_view_employees);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Кнопка "Добавить сотрудника"
$add_button = '';
if ($user_role === 'Администратор' || $user_role === 'Специалист') {
    $add_button = '<div class="add-ticket-container">';
    $add_button .= '<button title="Добавить сотрудника" style="height: 35px; width: 52px;" class="add-ticket-btn" onclick="window.location.href=\''. $base_path .'employees/add_employees.php\'">';
    $add_button .= '<i class="fas fa-plus-circle"></i>';
    $add_button .= '<i class="fas fa-user-plus"></i>';
    $add_button .= '</button>';
    $add_button .= '</div>';
}
$header_add_button = $add_button;

// Генерируем русский алфавит для фильтрации (вручную)
$russian_alphabet = ['А', 'Б', 'В', 'Г', 'Д', 'Е', 'Ё', 'Ж', 'З', 'И', 'Й', 'К', 'Л', 'М', 'Н', 'О', 'П', 'Р', 'С', 'Т', 'У', 'Ф', 'Х', 'Ц', 'Ч', 'Ш', 'Щ', 'Ъ', 'Ы', 'Ь', 'Э', 'Ю', 'Я'];

// Блок с фильтрацией по буквам
$content = '<div class="letter-filter-container">';
$content .= '<div class="letter-filter">';

// Кнопка "Все"
$content .= '<button class="letter-btn ' . (empty($letter_filter) ? 'active' : '') . '" onclick="filterByLetter(\'\')">Все</button>';

// Русские буквы
foreach ($russian_alphabet as $letter) {
    $content .= '<button class="letter-btn ' . ($letter_filter === $letter ? 'active' : '') . '" onclick="filterByLetter(\'' . $letter . '\')">' . $letter . '</button>';
}

$content .= '</div>';
$content .= '</div>';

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

// Таблица для отображения сотрудников
$content .= '<div class="table-container">';
$content .= '<div class="table-header">';
$content .= '<div class="table-title-section">';
$content .= '<h3><i class="fas fa-users"></i> Список сотрудников</h3>';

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
$content .= '<span class="services-count">Найдено сотрудников: ' . $total_records . '</span>';
$content .= '</div>';
$content .= '</div>';
$content .= '
<table id="sort_table">
  <thead>
    <tr>
      <th onclick="sortTable(0)">Ф.И.О</th>
      <th onclick="sortTable(1)">Структура подразделения</th>
      <th onclick="sortTable(2)">Должность</th>
      <th onclick="sortTable(3)">Электронная почта</th>
      <th onclick="sortTable(4)">Мобильный телефон</th>
      <th onclick="sortTable(5)">Рабочий телефон</th>
      <th onclick="sortTable(6)">Местоположение</th>
    </tr>
  </thead>
  <tbody>';

// Заполнение таблицы данными
if (!empty($employees)) {
    foreach ($employees as $employee) {
        if ($user_role === 'Администратор' || $user_role === 'Специалист') {
            $content .= '<tr style="cursor: pointer" class="post clickable-row" data-id="' . safeEcho($employee['id']) . '">';
        } else {
            $content .= '<tr class="non-clickable-row">';
        }

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-user"></i>';
        $content .= '<strong class="employee-name">' . safeEcho($employee['employee_name'] ?? '-') . '</strong>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-sitemap"></i>';
        $content .= '<div class="department-structure">';
        if (!empty($employee['okopf'])) {
            $content .= '<div class="organization-info">' . safeEcho($employee['okopf']) . ' "' . safeEcho($employee['organization_name'] ?? '') . '"</div>';
        }
        $content .= '<div class="department-path">';
        $path_parts = [];
        if (!empty($employee['parent_department_name'])) {
            $path_parts[] = safeEcho($employee['parent_department_name']);
        }
        if (!empty($employee['department_name'])) {
            $path_parts[] = safeEcho($employee['department_name']);
        }
        $content .= implode(' / ', $path_parts);
        $content .= '</div>';
        $content .= '</div>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-briefcase"></i>';
        $content .= '<span>' . safeEcho($employee['position'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-envelope"></i>';
        $content .= '<span class="email-text">' . safeEcho($employee['email'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-mobile-alt"></i>';
        $content .= '<span>' . safeEcho($employee['mobile_phone'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-phone"></i>';
        $content .= '<span>' . safeEcho($employee['work_phone'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '<td>';
        $content .= '<div class="cell-content">';
        $content .= '<i class="fas fa-map-marker-alt"></i>';
        $content .= '<span>' . safeEcho($employee['workplace'] ?? '-') . '</span>';
        $content .= '</div>';
        $content .= '</td>';

        $content .= '</tr>';
    }
} else {
    $content .= '<tr>';
    $content .= '<td colspan="7" class="no-data">';
    $content .= '<div class="empty-state">';
    $content .= '<i class="fas fa-users"></i>';
    $content .= '<h4>Нет данных для отображения</h4>';
    $content .= '<p>Попробуйте изменить параметры поиска</p>';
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

// Добавляем JavaScript для обработки клика и пагинации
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
                form.action = "'. $base_path .'employees/edit_employees.php";
                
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

// Функция для фильтрации по букве
function filterByLetter(letter) {
    // Получаем текущие параметры поиска
    const searchForm = document.querySelector(".search-form");
    const searchInput = document.getElementById("searchInput");
    const searchValue = searchInput ? searchInput.value : "";
    
    // Формируем URL с параметрами
    const url = new URL(window.location.href);
    url.searchParams.set("letter", letter);
    url.searchParams.set("page", "1"); // Сбрасываем на первую страницу
    
    // Если есть значение поиска, сохраняем его
    if (searchValue) {
        url.searchParams.set("search", searchValue);
    }
    
    // Переходим на новую страницу
    window.location.href = url.toString();
}

// Функция для изменения страницы
function changePage(pageNum) {
    // Получаем текущие параметры поиска и букву
    const searchForm = document.querySelector(".search-form");
    const searchInput = document.getElementById("searchInput");
    const searchValue = searchInput ? searchInput.value : "";
    
    // Получаем текущую букву из URL
    const urlParams = new URLSearchParams(window.location.search);
    const letterValue = urlParams.get("letter") || "";
    
    // Формируем URL с параметрами
    const url = new URL(window.location.href);
    url.searchParams.set("page", pageNum);
    
    // Если есть значение поиска, сохраняем его
    if (searchValue) {
        url.searchParams.set("search", searchValue);
    }
    
    // Если есть буква, сохраняем ее
    if (letterValue) {
        url.searchParams.set("letter", letterValue);
    }
    
    // Переходим на новую страницу
    window.location.href = url.toString();
}

// Функция для изменения количества записей на странице
function changePerPage(perPage) {
    // Создаем форму для отправки POST запроса
    const form = document.createElement("form");
    form.method = "POST";
    form.action = "";
    
    // Добавляем скрытые поля
    const perPageInput = document.createElement("input");
    perPageInput.type = "hidden";
    perPageInput.name = "per_page";
    perPageInput.value = perPage;
    
    // Добавляем текущие параметры поиска
    const searchInput = document.getElementById("searchInput");
    const searchValue = searchInput ? searchInput.value : "";
    if (searchValue) {
        const searchInputField = document.createElement("input");
        searchInputField.type = "hidden";
        searchInputField.name = "search";
        searchInputField.value = searchValue;
        form.appendChild(searchInputField);
    }
    
    form.appendChild(perPageInput);
    document.body.appendChild(form);
    form.submit();
}
</script>';

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_default.php';
?>