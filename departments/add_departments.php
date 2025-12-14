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

// Кнопка закрытия формы, возвращает на страницу view_departments.php
$add_edit_close_btn = $base_path . 'pages/view_departments.php';

// add_departments.php
$pageTitle = "Добавление нового подразделения"; // Динамическое название страницы

//Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? ''; // 'Администратор', 'Специалист' или 'Пользователь'
// Проверка прав доступа
if (!in_array($user_role, ['Администратор', 'Специалист'])) {
  header("Location: {$base_path}pages/view_departments.php");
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

// Получаем список организаций
$organizations = [];
$stmt = $pdo->query("SELECT id, name, okopf FROM organizations ORDER BY name ASC");
$organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Получаем список сотрудников для выпадающего списка руководителя
$employees = [];
$stmt_employees = $pdo->query("SELECT id, last_name, first_name, middle_name FROM employees ORDER BY last_name, first_name ASC");
$employees = $stmt_employees->fetchAll(PDO::FETCH_ASSOC);

// Обработка отправки формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $name = trim($_POST['name'] ?? '');
  $id_organization = $_POST['id_organization'] ?? '';
  $parent_department_id = !empty($_POST['parent_department_id']) ? $_POST['parent_department_id'] : null;
  $manager_id = !empty($_POST['manager_id']) ? $_POST['manager_id'] : null;
  $description = trim($_POST['description'] ?? '');

  // Валидация
  $errors = [];
  if (empty($name)) {
    $errors[] = "Название подразделения обязательно для заполнения";
  }
  if (empty($id_organization)) {
    $errors[] = "Необходимо выбрать организацию";
  }

  // Если нет ошибок, добавляем запись
  if (empty($errors)) {
    try {
      $sql = "INSERT INTO departments (name, id_organization, parent_department_id, manager_id, description) 
              VALUES (:name, :id_organization, :parent_department_id, :manager_id, :description)";
            
      $stmt = $pdo->prepare($sql);
      $stmt->bindParam(':name', $name, PDO::PARAM_STR);
      $stmt->bindParam(':id_organization', $id_organization, PDO::PARAM_STR);
      $stmt->bindParam(':parent_department_id', $parent_department_id, PDO::PARAM_STR);
      $stmt->bindParam(':manager_id', $manager_id, PDO::PARAM_STR);
      $stmt->bindParam(':description', $description, PDO::PARAM_STR);
            
      if ($stmt->execute()) {
        $_SESSION['success_message'] = "Подразделение успешно добавлено";
        header("Location: " . $base_path . "pages/view_departments.php");
        exit();
      } else {
          $errors[] = "Ошибка при добавлении подразделения";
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

// Поле Выбора Организации    
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="id_organization">Организация<span class="required"></span></label>';
$content .= '<select id="id_organization" name="id_organization" required>';
$content .= '<option value="">-- Выберите организацию --</option>';
foreach ($organizations as $org) {
  $selected = (isset($_POST['id_organization']) && $_POST['id_organization'] === $org['id']) ? 'selected' : '';
  $content .= '<option value="' . safeEcho($org['id']) . '" ' . $selected . '>' . safeEcho($org['name']) . '</option>';
}
$content .= '</select>';
$content .= '</div>';

// Поле Ввода Подразделения
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="name">Название подразделения <span class="required"></span></label>';
$content .= '<input type="text" id="name" name="name" value="' . safeEcho($_POST['name'] ?? '') . '" placeholder="Название подразделения" required>';
$content .= '</div>';

// Поле Выбора Родительского Подразделения
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="parent_department_id">Родительское подразделение</label>';
$content .= '<select id="parent_department_id" name="parent_department_id">';
$content .= '<option value="">-- Нет --</option>';
$content .= '</select>';
$content .= '</div>';

// Поле для выбора Руководителя
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .='<label for="in_js_01_manager_departments_employee">Руководитель:</label>';
$content .='<input type="text" name="assigned_employee" id="in_js_01_manager_departments_employee" placeholder="Выберите Руководителя">	';
$content .='<ul class="ul_suggestions" id="ul_js_01_03_manager_departments_employee">';
// Формируем список исполнителей для автодополнения
foreach ($employees as $emp) {
$content .= '<li li_js_03_manager_departments_id="' . safeEcho($emp['id']) . '">' .
                safeEcho($emp['last_name'].' '.$emp['first_name'].' '.$emp['middle_name'])
                . '</li>';
        }
$content .= '</ul>';
// Скрытое поле для хранения ID исполнителя 
$content .= '<input type="hidden" name="manager_id" id="in_js_03_manager_departments_employee_id_hide" value="" readonly> </div>';

// Поле Ввода Описания
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="description">Описание</label>';
$content .= '<textarea id="description" name="description" rows="4">' . safeEcho($_POST['description'] ?? '') . '</textarea>';
$content .= '</div>';

$content .= '<div class="form-actions">';
$content .= '<button type="submit" class="action-button">Сохранить</button>';
$content .= '</div>';
$content .= '</form>';
$content .= '</div>';
endif;

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php'; // Подключаем общий шаблон
?>