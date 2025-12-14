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

// Кнопка закрытия формы, возвращает на страницу view_equipments.php
$add_edit_close_btn = $base_path . 'pages/view_equipments.php';

// edit_equipments.php
$pageTitle = "Редактирование оборудования"; // Динамическое название страницы 

// Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? '';
$user_id_employees = $_SESSION['id_employees'] ?? '';

// Получаем действие из POST или GET запроса
$action = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
} elseif (isset($_GET['action'])) {
    $action = $_GET['action'];
}

// Получаем ID оборудования из POST или GET запроса
$equipment_id = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['id'])) {
    $equipment_id = $_POST['id'];
} elseif (isset($_GET['id'])) {
    $equipment_id = $_GET['id'];
}

// Если ID оборудования не указан, перенаправляем на страницу view_equipments.php
if (empty($equipment_id)) {
    header("Location: {$base_path}pages/view_equipments.php");
    exit();
}

// Получение сотрудников для выпадающего списка
$equipments_employees_org = $pdo->query("SELECT * FROM employees");
$employees = $equipments_employees_org->fetchAll(PDO::FETCH_ASSOC);

// Массив для хранения ошибок
$errors = [];

// Получаем текущие данные оборудования
try {
    $sql_equipment_select = "SELECT 
        eq.*,
        to_char(eq.creation_time, 'YYYY-MM-DD HH24:MI:SS') AS formatted_creation_time,
        e.last_name || ' ' || e.first_name || ' ' || e.middle_name AS employee_name 
        FROM equipments eq 
        LEFT JOIN employees e ON e.id = eq.id_employees
        WHERE eq.id = :equipment_id";
        
    $stmt_select_equipment = $pdo->prepare($sql_equipment_select);
    $stmt_select_equipment->bindParam(':equipment_id', $equipment_id, PDO::PARAM_STR);
    $stmt_select_equipment->execute();
    $equipment = $stmt_select_equipment->fetch(PDO::FETCH_ASSOC);
    
    if (!$equipment) {
        header("Location: {$base_path}pages/view_equipments.php");
        exit();
    }
    
    // Проверяем права доступа
    $is_owner = $equipment['id_employees'] === $user_id_employees;
    $can_edit = in_array($user_role, ['Администратор', 'Специалист']);
    $can_view = $is_owner || $can_edit;
    
    // Если пользователь не может ни редактировать, ни просматривать это оборудование
    if (!$can_view) {
        header("Location: {$base_path}pages/view_equipments.php");
        exit();
    }
    
    // Определяем режим работы
    $is_view_mode = ($action === 'view' || !$can_edit);
    
    // Обновляем заголовок страницы в зависимости от режима
    if ($is_view_mode) {
        $pageTitle = "Просмотр оборудования";
    }
    
} catch (PDOException $e) {
    die("Ошибка выполнения запроса: " . $e->getMessage());
}

// Если роль пользователя пустая, то перенаправляем на главную страницу, иначе если роль Новый,
// то перенаправляет на страницу Профиль
if (empty($user_role)) {
    header("Location: {$base_path}index.php");
    exit();
} elseif ($user_role === 'Новый') {
    header("Location: {$base_path}pages/view_profile.php");
    exit();
}

// Обработка POST запросов только для режима редактирования
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$is_view_mode) {
    if ($_POST['action'] === 'save') {
        // Получение данных из формы
        $name = trim($_POST['name'] ?? '');
        $type = trim($_POST['type'] ?? '');
        $status = trim($_POST['status'] ?? '');
        $sap_number = trim($_POST['sap_number'] ?? '');
        $inventory_number = trim($_POST['inventory_number'] ?? '');
        $serial_number = trim($_POST['serial_number'] ?? '');
        $specification = trim($_POST['specification'] ?? '');
        $id_employees = $_POST['owner_employee_id'];
        $purchase_date = $_POST['purchase_date'];

        //id_employees должен быть UUID, проверяем что он имеет корректный формат
        function isValidUUID($uuid) {
            return preg_match('/^\{?([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\}?$/i', $uuid);
        }
        if (!isValidUUID($id_employees)) {
            throw new Exception("Nekotorye identifikatory imeyut nevernyj format.");
        }

        // Валидация
        $errors = [];
        if (empty($name)) {
            $errors[] = "Название подразделения обязательно для заполнения";
        }
        if (empty($type)) {
            $errors[] = "Необходимо выбрать тип";
        }
        if (empty($status)) {
            $errors[] = "Необходимо выбрать статус";
        }
        if (empty($sap_number)) {
            $errors[] = "SAP-номер обязателен для заполнения";
        }
        if (empty($inventory_number)) {
            $errors[] = "Инвентарный номер обязателен для заполнения";
        }
        if (empty($id_employees)) {
            $errors[] = "Владелец обязателен для заполнения";
        }

        // Если нет ошибок, обновляем данные
        if (empty($errors)) {
            try {
                $update_sql = "UPDATE equipments SET
                    name = :name,
                    type = :type,
                    status = :status,
                    sap_number = :sap_number,
                    inventory_number = :inventory_number,
                    serial_number = :serial_number,
                    specification = :specification,
                    purchase_date = :purchase_date,
                    id_employees = :id_employees
                    WHERE id = :equipment_id";

                $update_stmt = $pdo->prepare($update_sql);
                $update_stmt->bindParam(':name', $name, PDO::PARAM_STR);
                $update_stmt->bindParam(':type', $type, PDO::PARAM_STR);
                $update_stmt->bindParam(':status', $status, PDO::PARAM_STR);
                $update_stmt->bindParam(':sap_number', $sap_number, PDO::PARAM_STR);
                $update_stmt->bindParam(':inventory_number', $inventory_number, PDO::PARAM_STR);
                $update_stmt->bindParam(':serial_number', $serial_number, PDO::PARAM_STR);
                $update_stmt->bindParam(':specification', $specification, PDO::PARAM_STR);
                $update_stmt->bindParam(':id_employees', $id_employees, PDO::PARAM_STR);
                $update_stmt->bindParam(':purchase_date', $purchase_date, PDO::PARAM_STR);
                $update_stmt->bindParam(':equipment_id', $equipment_id, PDO::PARAM_STR);
                $update_stmt->execute();

                // Перенаправляем на страницу просмотра оборудования
                header("Location: {$base_path}pages/view_equipments.php");
                exit();
            } catch (PDOException $e) {
                $errors[] = "Ошибка при обновлении данных: " . $e->getMessage();
            }
        }
    } elseif ($_POST['action'] === 'delete') {
        // Логика для удаления оборудования
        try {
            $delete_sql = "DELETE FROM equipments WHERE id = :equipment_id";
            $delete_stmt = $pdo->prepare($delete_sql);
            $delete_stmt->bindParam(':equipment_id', $equipment_id, PDO::PARAM_STR);
            $delete_stmt->execute();

            // Перенаправляем на страницу просмотра оборудования
            header("Location: {$base_path}pages/view_equipments.php");
            exit();
        } catch (PDOException $e) {
            $errors[] = "Ошибка при удалении оборудования: " . $e->getMessage();
        }
    }
}

// Формирование контента страницы
$content = '<form method="POST" action="" autocomplete="off">';

// Вывод сообщений об ошибках
if (!empty($errors)) {
    $content .= '<div class="error-message">';
    foreach ($errors as $error) {
        $content .= '<p>' . safeEcho($error) . '</p>';
    }
    $content .= '</div>';
}

$content .= '<div class="form-container">';

// Скрытое поле ID оборудования
$content .= '<input type="hidden" name="id" value="' . safeEcho($equipment_id) . '">';

// Верхний блок с двумя колонками
$content .= '<div class="form-row">';
$content .= '<div class="form-column">';

// Левый блок - основная информация
$content .= '<div class="form-section-title">Основная информация</div>';

// Поле Ввода Оборудования
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="name">Название оборудования <span class="required"></span></label>';
if ($is_view_mode) {
    $content .= '<div class="view-mode-field">' . safeEcho($equipment['name'] ?? '') . '</div>';
} else {
    $content .= '<input type="text" id="name" name="name" value="' . safeEcho($equipment['name'] ?? '') . '" placeholder="Название оборудования" required>';
}
$content .= '</div>';

// Список Выбора Типа
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="type">Тип оборудования <span class="required"></span></label>';
if ($is_view_mode) {
    $content .= '<div class="view-mode-field">' . safeEcho($equipment['type'] ?? '') . '</div>';
} else {
    $content .= '<select name="type" id="type" required>';
    $content .= '<option value="">Выберите тип оборудования</option>';
    $types = ['Компьютер', 'Принтер', 'МФУ', 'Планшет', 'Ноутбук', 'Монитор', 'IPAD', 'Аппарат копировальный', 'Источник питания', 'Инженерная машина', 'Метрологическая лаборатория', 'Моноблок', 'Проектор', 'Рабочая станция', 'Сервер', 'Сканер', 'Телевизор', 'Тонкий клиент', 'Устройства хранения данных', 'Факс'];
    foreach ($types as $type_option) {
        $selected = (isset($equipment['type']) && $equipment['type'] === $type_option) ? 'selected' : '';
        $content .= '<option value="' . $type_option . '" ' . $selected . '>' . $type_option . '</option>';
    }
    $content .= '</select>';
}
$content .= '</div>';

// Список Выбора Статуса
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="status">Cтатус оборудования <span class="required"></span></label>';
if ($is_view_mode) {
    $content .= '<div class="view-mode-field">' . safeEcho($equipment['status'] ?? '') . '</div>';
} else {
    $content .= '<select name="status" id="status" required>';
    $content .= '<option value="">Выберите статус оборудования</option>';
    $statuses = ['В работе', 'Списано', 'На складе'];
    foreach ($statuses as $status_option) {
        $selected = (isset($equipment['status']) && $equipment['status'] === $status_option) ? 'selected' : '';
        $content .= '<option value="' . $status_option . '" ' . $selected . '>' . $status_option . '</option>';
    }
    $content .= '</select>';
}
$content .= '</div>';

// Поле Ввода Тех. хар-ка
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="specification">Техническая характеристика </label>';
if ($is_view_mode) {
    $content .= '<div class="view-mode-field">' . safeEcho($equipment['specification'] ?? '') . '</div>';
} else {
    $content .= '<input type="text" id="specification" name="specification" value="' . safeEcho($equipment['specification'] ?? '') . '" placeholder="Техническая характеристика">';
}
$content .= '</div>';

$content .= '</div>'; // Конец левого блока

$content .= '<div class="form-column">';

// Правый блок - идентификационные номера
$content .= '<div class="form-section-title">Идентификационные номера</div>';

// Поле Ввода SAP-номер
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="sap_number">SAP-номер <span class="required"></span></label>';
if ($is_view_mode) {
    $content .= '<div class="view-mode-field">' . safeEcho($equipment['sap_number'] ?? '') . '</div>';
} else {
    $content .= '<input type="text" id="sap_number" name="sap_number" value="' . safeEcho($equipment['sap_number'] ?? '') . '" placeholder="SAP-номер" required>';
}
$content .= '</div>';

// Поле Ввода Инвентарный Номер
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="inventory_number">Инвентарный номер <span class="required"></span></label>';
if ($is_view_mode) {
    $content .= '<div class="view-mode-field">' . safeEcho($equipment['inventory_number'] ?? '') . '</div>';
} else {
    $content .= '<input type="text" id="inventory_number" name="inventory_number" value="' . safeEcho($equipment['inventory_number'] ?? '') . '" placeholder="Инвентарный номер" required>';
}
$content .= '</div>';

// Поле Ввода Серийный Номер
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="serial_number">Серийный номер </label>';
if ($is_view_mode) {
    $content .= '<div class="view-mode-field">' . safeEcho($equipment['serial_number'] ?? '') . '</div>';
} else {
    $content .= '<input type="text" id="serial_number" name="serial_number" value="' . safeEcho($equipment['serial_number'] ?? '') . '" placeholder="Серийный номер">';
}
$content .= '</div>';

// Поле Ввода Дата покупки
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="purchase_date">Дата покупки <span class="required"></span></label>';
if ($is_view_mode) {
    $purchase_date_display = !empty($equipment['purchase_date']) ? date('d.m.Y', strtotime($equipment['purchase_date'])) : '';
    $content .= '<div class="view-mode-field">' . safeEcho($purchase_date_display) . '</div>';
} else {
    $content .= '<input type="date" id="purchase_date" name="purchase_date" value="' . safeEcho($equipment['purchase_date'] ?? '') . '" placeholder="Дата покупки" required>';
}
$content .= '</div>';

$content .= '</div>'; // Конец правого блока
$content .= '</div>'; // Конец верхнего блока

// Нижний блок - владелец оборудования
$content .= '<div class="bottom-section">';
$content .= '<div class="form-section-title">Владелец оборудования</div>';

// Поле Выбора Владельца
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="in_js_01_owner_employee">Владелец <span class="required"></span></label>';
if ($is_view_mode) {
    $content .= '<div class="view-mode-field">' . safeEcho($equipment['employee_name'] ?? '') . '</div>';
} else {
    $content .= '<input type="text" name="owner_employee" value="' . safeEcho($equipment['employee_name'] ?? '') . '" id="in_js_01_owner_employee" placeholder="Выберите владельца" required>';
    $content .= '<ul class="ul_suggestions" id="ul_js_01_03_owner_employee">';
    // Формируем список исполнителей для автодополнения
    foreach ($employees as $emp) {
        $content .= '<li li_js_03_owner_employee_id="' . safeEcho($emp['id']) . '">' .
                    safeEcho($emp['last_name'].' '.$emp['first_name'].' '.$emp['middle_name'])
                    . '</li>';
    }
    $content .= '</ul>';
    // Скрытое поле для хранения ID исполнителя 
    $content .= '<input type="hidden" name="owner_employee_id" id="in_js_03_owner_employee_id_hide" value="' . safeEcho($equipment['id_employees']) . '" readonly>';
}
$content .= '</div>';

$content .= '</div>'; // Конец нижнего блока

// Кнопки действий (только в режиме редактирования)
if (!$is_view_mode) {
    $content .= '<div class="form-actions">';
    $content .= '<button type="submit" name="action" class="save-button" value="save">Сохранить</button>';
    if ($user_role === 'Администратор') {	
        $content .= '<button type="submit" name="action" class="delete-button" value="delete" onclick="return confirm(\'Вы уверены, что хотите удалить это оборудование?\');">Удалить</button>';
    }
    $content .= '</div>';
} else {
    // В режиме просмотра показываем информационное сообщение
    $content .= '<div class="view-mode-notice">';
    $content .= '<p><i class="fas fa-info-circle"></i> Режим просмотра. Для редактирования обратитесь к администратору или специалисту.</p>';
    $content .= '</div>';
}

$content .= '</div>'; // Конец form-container
$content .= '</form>';

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php';
?>