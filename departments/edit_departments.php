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

// edit_departments.php
$pageTitle = "Редактирование подразделения"; // Динамическое название страницы 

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

// Получаем ID подразделения из POST или GET запроса
 $department_id = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
  $department_id = $_POST['id'];
} elseif (isset($_GET['id'])) {
  $department_id = $_GET['id'];
}

if (empty($department_id)) {
  $_SESSION['error_message'] = "Не указан ID подразделения";
  header("Location: {$base_path}pages/view_departments.php");
  exit();
}

// Получаем данные подразделения
$stmt = $pdo->prepare("SELECT * FROM departments WHERE id = :id");
$stmt->bindParam(':id', $department_id, PDO::PARAM_STR);
$stmt->execute();
$department = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$department) {
  $_SESSION['error_message'] = "Подразделение не найдено";
  header("Location: {$base_path}pages/view_departments.php");
  exit();
}

// Получаем список организаций
$organizations = [];
$stmt = $pdo->query("SELECT id, name, okopf FROM organizations ORDER BY name ASC");
$organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Получаем список сотрудников для выпадающего списка руководителя
$employees = [];
$stmt_employees = $pdo->query("SELECT id, last_name, first_name, middle_name FROM employees ORDER BY last_name, first_name ASC");
$employees = $stmt_employees->fetchAll(PDO::FETCH_ASSOC);

// Получаем список подразделений для той же организации (для родительского подразделения)
$parent_departments = [];
$stmt = $pdo->prepare("SELECT id, name FROM departments WHERE id_organization = :org_id AND id != :dept_id ORDER BY name ASC");
$stmt->bindParam(':org_id', $department['id_organization'], PDO::PARAM_STR);
$stmt->bindParam(':dept_id', $department_id, PDO::PARAM_STR);
$stmt->execute();
$parent_departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Обработка Сохранения и удаления подразделения
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['action'] === 'save') {
        // Получаем данные из формы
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
        
        // Проверка на циклическую ссылку (если выбрано родительское подразделение)
        if (!empty($parent_department_id)) {
            // Рекурсивная проверка, не является ли текущее подразделение родителем для выбранного родительского подразделения
            $check_sql = "WITH RECURSIVE dept_tree AS (
                SELECT id, parent_department_id 
                FROM departments 
                WHERE id = :current_id
                
                UNION ALL
                
                SELECT d.id, d.parent_department_id 
                FROM departments d
                JOIN dept_tree dt ON d.parent_department_id = dt.id
            )
            SELECT 1 FROM dept_tree WHERE id = :parent_id";
            
            $check_stmt = $pdo->prepare($check_sql);
            $check_stmt->bindParam(':parent_id', $parent_department_id, PDO::PARAM_STR);
            $check_stmt->bindParam(':current_id', $department_id, PDO::PARAM_STR);
            $check_stmt->execute();
            
            if ($check_stmt->fetch()) {
                $errors[] = "Выбранное родительское подразделение не может быть дочерним для текущего подразделения (циклическая ссылка)";
            }
        }
        
        // Если нет ошибок, обновляем запись
        if (empty($errors)) {
            try {
                $update_sql = "UPDATE departments SET 
                        name = :name, 
                        id_organization = :id_organization, 
                        parent_department_id = :parent_department_id, 
                        manager_id = :manager_id, 
                        description = :description 
                    WHERE id = :id";
                
                $stmt = $pdo->prepare($update_sql); 
                
				$params = [
                ':name' => $name,
                ':id_organization' => $id_organization,
                ':parent_department_id' => $parent_department_id,
                ':manager_id' => $manager_id,
                ':description' => $description,
                ':id' => $department_id
                ];

                
                if ($stmt->execute($params)) {
                    $_SESSION['success_message'] = "Подразделение успешно обновлено";
                    header("Location: " . $base_path . "pages/view_departments.php");
                    exit();
                } else {
                    $errors[] = "Ошибка при обновлении подразделения";
                }
            } catch (PDOException $e) {
                $errors[] = "Ошибка базы данных: " . $e->getMessage();
            }
        }
    } elseif ($_POST['action'] === 'delete') {
        // Получаем ID удаляемого подразделения
        $delete_id = $_POST['id'];
        
        try {
            // Проверяем, есть ли дочерние подразделения
            $check_sql = "SELECT COUNT(*) as count FROM departments WHERE parent_department_id = :id";
            $check_stmt = $pdo->prepare($check_sql);
            $check_stmt->bindParam(':id', $delete_id, PDO::PARAM_STR);
            $check_stmt->execute();
            $result = $check_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result['count'] > 0) {
                // Если есть дочерние подразделения
                $_SESSION['error_message'] = "Невозможно удалить подразделение, так как оно является родительским для других подразделений";
                header("Location: " . $base_path . "pages/view_departments.php");
                exit();
            } else {
                // Если дочерних подразделений нет, удаляем
                $delete_sql = "DELETE FROM departments WHERE id = :id";
                $delete_stmt = $pdo->prepare($delete_sql);
                $delete_stmt->bindParam(':id', $delete_id, PDO::PARAM_STR);
                
                if ($delete_stmt->execute()) {
                    $_SESSION['success_message'] = "Подразделение успешно удалено";
                } else {
                    $_SESSION['error_message'] = "Ошибка при удалении подразделения";
                }
                
                header("Location: " . $base_path . "pages/view_departments.php");
                exit();
            }
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "Ошибка базы данных: " . $e->getMessage();
            header("Location: " . $base_path . "pages/view_departments.php");
            exit();
        }
    }
}

// Формирование контента страницы
if ($user_role === "Администратор" || $user_role === "Специалист"):

// Форма для редактирования подразделения
$content = '<form method="POST" action="" autocomplete="off">';

// Вывод сообщений об ошибках
if (!empty($errors)) {
  $content .= '<div class="error-message">';
  foreach ($errors as $error) {
    $content .= '<p>' . safeEcho($error) . '</p>';
  }
  $content .= '</div>';
}

// Скрытое поле ID подразделения
$content .= '<input type="hidden" name="id" value="' . safeEcho($department_id) . '">';

// Поле Выбора Организации    
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="id_organization">Организация <span class="required"></span></label>';
$content .= '<select id="id_organization" name="id_organization" required>';
$content .= '<option value="">-- Выберите организацию --</option>';
foreach ($organizations as $org) {
    $selected = ((isset($_POST['id_organization']) ? $_POST['id_organization'] : $department['id_organization']) === $org['id']) ? 'selected' : '';
    $content .= '<option value="' . safeEcho($org['id']) . '" ' . $selected . '>' . safeEcho($org['name']) . '</option>';
}
$content .= '</select>';
$content .= '</div>';

// Поле Ввода Подразделения
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="name">Название подразделения <span class="required"></span></label>';
$content .= '<input type="text" id="name" name="name" value="' . safeEcho($_POST['name'] ?? $department['name']) . '" required>';
$content .= '</div>';

// Поле Выбора Родительского Подразделения
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="parent_department_id">Родительское подразделение</label>';
$content .= '<select id="parent_department_id" name="parent_department_id">';
$content .= '<option value="">-- Нет --</option>';
// Формируем список родительского подразделения для автодополнения
foreach ($parent_departments as $dept) {
  $selected = ((isset($_POST['parent_department_id']) ? $_POST['parent_department_id'] : $department['parent_department_id']) === $dept['id']) ? 'selected' : '';
  $content .= '<option value="' . safeEcho($dept['id']) . '" ' . $selected . '>' . safeEcho($dept['name']) . '</option>';
}
$content .= '</select>';
$content .= '</div>';

// Поле для выбора Руководителя
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="manager_id">Руководитель</label>';
$content .= '<select id="manager_id" name="manager_id">';
$content .= '<option value="">-- Не назначен --</option>';
foreach ($employees as $emp) {
  $selected = ((isset($_POST['manager_id']) ? $_POST['manager_id'] : $department['manager_id']) === $emp['id']) ? 'selected' : '';
  $content .= '<option value="' . safeEcho($emp['id']) . '" ' . $selected . '>' . 
                safeEcho($emp['last_name'] . ' ' . $emp['first_name'] . ' ' . ($emp['middle_name'] ?? '')) . '</option>';
}
$content .= '</select>';
$content .= '</div>';
 
// Поле Ввода Описания
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="description">Описание</label>';
$content .= '<textarea id="description" name="description" rows="4">' . safeEcho($_POST['description'] ?? '') . '</textarea>';
$content .= '</div>';

$content .= '<div class="form-actions">';
$content .= '<button type="submit" name="action" class="action-button" value="save" onclick="return confirm(\'Введенные данные верны?\');">Сохранить</button>';

if ($user_role === 'Администратор'){	
 $content .= '<button type="submit" name="action" class="delete-button" value="delete" onclick="return confirm(\'Вы уверены, что хотите удалить?\');">Удалить</button>';
}
$content .= '</div>';
$content .= '</form>';
endif;

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php'; // Подключаем общий шаблон
?>