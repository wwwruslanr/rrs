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

// Кнопка закрытия формы, возвращает на страницу view_equipments.php
$add_edit_close_btn = $base_path . 'pages/view_equipments.php';

// add_equipments.php
$pageTitle = "Добавление нового оборудования"; // Динамическое название страницы

//Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? ''; // 'Администратор', 'Специалист' или 'Пользователь'
// Проверка прав доступа
if (!in_array($user_role, ['Администратор', 'Специалист'])) {
  header("Location: {$base_path}pages/view_equipments.php");
  exit();
}

// Если роль пользователя пустая, то перенаправляем на главную страницу, иначе если роль Новый,
// то перенаправляет на страницу Профиль
if (empty($user_role)) {
  header("Location: {$base_path}index.php"); // Замените на URL вашей главной страницы
  exit(); // Завершаем выполнение скрипта после перенаправления
} elseif ($user_role === 'Новый') {
  header("Location: {$base_path}pages/view_profile.php"); // Замените на URL вашей главной страницы
  exit(); // Завершаем выполнение скрипта после перенаправления
}

// Массив для хранения ошибок
$errors = [];

// Получение сотрудников для выпадающего списка
$equipments_employees_org = $pdo->query("SELECT * FROM employees");
$employees = $equipments_employees_org->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

   // Если нет ошибок, добавляем запись
  if (empty($errors)) {
    try {
      // Подготовка SQL-запроса для вставки нового оборудования
      $sql = "INSERT INTO equipments (
      name, type, status, sap_number, 
      inventory_number, serial_number, specification,
      id_employees, purchase_date)
      VALUES (
      :name, :type, :status, :sap_number, 
      :inventory_number, :serial_number, :specification,
      :id_employees, :purchase_date)";

      $insert_stmt = $pdo->prepare($sql);
      $insert_stmt->bindParam(':name', $name, PDO::PARAM_STR);
      $insert_stmt->bindParam(':type', $type, PDO::PARAM_STR);
      $insert_stmt->bindParam(':status', $status, PDO::PARAM_STR);
      $insert_stmt->bindParam(':sap_number', $sap_number, PDO::PARAM_STR);
      $insert_stmt->bindParam(':inventory_number', $inventory_number, PDO::PARAM_STR);
      $insert_stmt->bindParam(':serial_number', $serial_number, PDO::PARAM_STR);
      $insert_stmt->bindParam(':specification', $specification, PDO::PARAM_STR);
      $insert_stmt->bindParam(':id_employees', $id_employees, PDO::PARAM_STR);
      $insert_stmt->bindParam(':purchase_date', $purchase_date, PDO::PARAM_STR);

      // Выполнение запроса с передачей значений
      if($insert_stmt->execute()) {
        $_SESSION['success_message'] = "Подразделение успешно добавлено";
        header("Location: {$base_path}pages/view_equipments.php");
        exit();
      } else {
          $errors[] = "Ошибка при добавлении оборудования";
        }
    } catch (PDOException $e) {
        $errors[] = "Ошибка базы данных: " . $e->getMessage();
      }
  }
}

// Формирование контента страницы
if ($user_role === "Администратор" || $user_role === "Специалист"):
// Форма для добавления нового подразделения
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

// Верхний блок с двумя колонками
$content .= '<div class="form-row">';
$content .= '<div class="form-column">';

// Левый блок - основная информация
$content .= '<div class="form-section-title">Основная информация</div>';

// Поле Ввода Оборудования
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="name">Название оборудования <span class="required"></span></label>';
$content .= '<input type="text" id="name" name="name" value="' . safeEcho($_POST['name'] ?? '') . '" placeholder="Название оборудования" required>';
$content .= '</div>';

// Список Выбора Типа
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="type">Тип оборудования <span class="required"></span></label>';
$content .='
<select name="type" id="type" required>
  <option value="">Выберите тип оборудования</option>
  <option value="Компьютер"' . (($_POST['type'] ?? '') === 'Компьютер' ? ' selected' : '') . '>Компьютер</option>
  <option value="Принтер"' . (($_POST['type'] ?? '') === 'Принтер' ? ' selected' : '') . '>Принтер</option>
  <option value="МФУ"' . (($_POST['type'] ?? '') === 'МФУ' ? ' selected' : '') . '>МФУ</option>
  <option value="Планшет"' . (($_POST['type'] ?? '') === 'Планшет' ? ' selected' : '') . '>Планшет</option>
  <option value="Ноутбук"' . (($_POST['type'] ?? '') === 'Ноутбук' ? ' selected' : '') . '>Ноутбук</option>
  <option value="Монитор"' . (($_POST['type'] ?? '') === 'Монитор' ? ' selected' : '') . '>Монитор</option>
  <option value="IPAD"' . (($_POST['type'] ?? '') === 'IPAD' ? ' selected' : '') . '>IPAD</option>
  <option value="Аппарат копировальный"' . (($_POST['type'] ?? '') === 'Аппарат копировальный' ? ' selected' : '') . '>Аппарат копировальный</option>
  <option value="Источник питания"' . (($_POST['type'] ?? '') === 'Источник питания' ? ' selected' : '') . '>Источник питания</option>
  <option value="Инженерная машина"' . (($_POST['type'] ?? '') === 'Инженерная машина' ? ' selected' : '') . '>Инженерная машина</option>
  <option value="Метрологическая лаборатория"' . (($_POST['type'] ?? '') === 'Метрологическая лаборатория' ? ' selected' : '') . '>Метрологическая лаборатория</option>
  <option value="Моноблок"' . (($_POST['type'] ?? '') === 'Моноблок' ? ' selected' : '') . '>Моноблок</option>
  <option value="Проектор"' . (($_POST['type'] ?? '') === 'Проектор' ? ' selected' : '') . '>Проектор</option>
  <option value="Рабочая станция"' . (($_POST['type'] ?? '') === 'Рабочая станция' ? ' selected' : '') . '>Рабочая станция</option>
  <option value="Сервер"' . (($_POST['type'] ?? '') === 'Сервер' ? ' selected' : '') . '>Сервер</option>
  <option value="Сканер"' . (($_POST['type'] ?? '') === 'Сканер' ? ' selected' : '') . '>Сканер</option>
  <option value="Телевизор"' . (($_POST['type'] ?? '') === 'Телевизор' ? ' selected' : '') . '>Телевизор</option>
  <option value="Тонкий клиент"' . (($_POST['type'] ?? '') === 'Тонкий клиент' ? ' selected' : '') . '>Тонкий клиент</option>
  <option value="Устройства хранения данных"' . (($_POST['type'] ?? '') === 'Устройства хранения данных' ? ' selected' : '') . '>Устройства хранения данных</option>
  <option value="Факс"' . (($_POST['type'] ?? '') === 'Факс' ? ' selected' : '') . '>Факс</option>
</select>';
$content .= '</div>';

// Список Выбора Статуса
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="status">Cтатус оборудования <span class="required"></span></label>';
$content .='
<select name="status" id="status" required>
  <option value="">Выберите статус оборудования</option>
  <option value="В работе"' . (($_POST['status'] ?? '') === 'В работе' ? ' selected' : '') . '>В работе</option>
  <option value="Списано"' . (($_POST['status'] ?? '') === 'Списано' ? ' selected' : '') . '>Списано</option>
  <option value="На складе"' . (($_POST['status'] ?? '') === 'На складе' ? ' selected' : '') . '>На складе</option>
</select>';
$content .= '</div>';

// Поле Ввода Тех. хар-ка
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="specification">Техническая характеристика </label>';
$content .= '<textarea id="specification" name="specification" value="' . safeEcho($_POST['specification'] ?? '') . '" placeholder="Техническая характеристика"></textarea>';
$content .= '</div>';

$content .= '</div>'; // Конец левого блока

$content .= '<div class="form-column">';

// Правый блок - идентификационные номера
$content .= '<div class="form-section-title">Идентификационные номера</div>';

// Поле Ввода SAP-номер
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="sap_number">SAP-номер <span class="required"></span></label>';
$content .= '<input type="text" id="sap_number" name="sap_number" value="' . safeEcho($_POST['sap_number'] ?? '') . '" placeholder="SAP-номер" required>';
$content .= '</div>';

// Поле Ввода Инвентарный Номер
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="inventory_number">Инвентарный номер <span class="required"></span></label>';
$content .= '<input type="text" id="inventory_number" name="inventory_number" value="' . safeEcho($_POST['inventory_number'] ?? '') . '" placeholder="Инвентарный номер" required>';
$content .= '</div>';

// Поле Ввода Серийный Номер
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="serial_number">Серийный номер </label>';
$content .= '<input type="text" id="serial_number" name="serial_number" value="' . safeEcho($_POST['serial_number'] ?? '') . '" placeholder="Серийный номер">';
$content .= '</div>';

// Поле Ввода Дата покупки
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="purchase_date">Дата покупки <span class="required"></span></label>';
$content .= '<input type="datetime-local" id="purchase_date" name="purchase_date" value="' . safeEcho($_POST['purchase_date'] ?? '') . '" placeholder="Дата покупки" required>';
$content .= '</div>';

$content .= '</div>'; // Конец правого блока
$content .= '</div>'; // Конец верхнего блока

// Нижний блок - владелец оборудования
$content .= '<div class="bottom-section">';
$content .= '<div class="form-section-title">Владелец оборудования</div>';

// Поле Выбора Владельца
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .='<label for="in_js_01_owner_employee">Владелец <span class="required"></span></label>';
$content .='<input type="text" name="owner_employee" id="in_js_01_owner_employee" placeholder="Выберите владельца" required>	';
$content .='<ul class="ul_suggestions" id="ul_js_01_03_owner_employee">';
// Формируем список исполнителей для автодополнения
foreach ($employees as $emp) {
$content .= '<li li_js_03_owner_employee_id="' . safeEcho($emp['id']) . '">' .
                safeEcho($emp['last_name'].' '.$emp['first_name'].' '.$emp['middle_name'])
                . '</li>';
        }
$content .= '</ul>';
// Скрытое поле для хранения ID исполнителя 
$content .= '<input type="hidden" name="owner_employee_id" id="in_js_03_owner_employee_id_hide" value="" readonly> </div>';

$content .= '</div>'; // Конец нижнего блока

// Кнопки действий
$content .= '<div class="form-actions">';
$content .= '<button type="submit" class="save-button">Сохранить</button>';
$content .= '</div>';

$content .= '</div>'; // Конец form-container
$content .= '</form>';
endif;

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php'; // Подключаем общий шаблон
?>