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

// Кнопка закрытия формы, возвращает на страницу view_employees.php
$add_edit_close_btn = $base_path . 'pages/view_employees.php';

// edit_employees.php
$pageTitle = "Редактирование сотрудника"; // Динамическое название страницы 

//Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? ''; // 'Администратор', 'Специалист' или 'Пользователь'
// Проверка прав доступа
if (!in_array($user_role, ['Администратор', 'Специалист'])) {
  header("Location: {$base_path}pages/view_employees.php");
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

if ($user_role === 'Администратор' || $user_role === 'Специалист'): 
  // Обработка Сохранения организации
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['action'] === 'add_employee') {
      $id = $_POST['id'];
      $last_name = $_POST['last_name'];
      $first_name = $_POST['first_name'];
      $middle_name = $_POST['middle_name'];
      $email = $_POST['email'];
      $position = $_POST['position'];
      $mobile_phone = $_POST['mobile_phone'];
      $work_phone = $_POST['work_phone'];
      $workplace = $_POST['workplace'];
      $id_organizations = $_POST['id_organizations'];
      $id_department = $_POST['id_department'];

      // Валидация обязательных полей
      if (empty($last_name)) {
        $errors[] = "Фамилия обязательна для заполнения";
      }

      if (empty($first_name)) {
        $errors[] = "Имя обязательно для заполнения";
      }

      if (empty($id_organizations)) {
        $errors[] = "Организация обязательна для заполнения";
      }

      if (empty($id_department)) {
        $errors[] = "Отдел обязателен для заполнения";
      }

      if (empty($email)) {
        $errors[] = "Почта обязательна для заполнения";
      }

      if (empty($position)) {
        $errors[] = "Должность обязательна для заполнения";
      }

      if (empty($mobile_phone)) {
        $errors[] = "Сотовый телефон обязателен для заполнения";
      }

      if (empty($workplace)) {
        $errors[] = "Рабочее место обязательно для заполнения";
      }

      // Если нет ошибок, обновляем данные
      if (empty($errors)) {
        try {
          $edit_employees_stmt = $pdo->prepare("UPDATE employees SET
            last_name = :last_name,
            first_name = :first_name,
            middle_name = :middle_name,
            email = :email,
            position = :position,
            mobile_phone = :mobile_phone,
            work_phone = :work_phone,
            workplace = :workplace,
            id_organizations = :id_organizations,
            id_department = :id_department
            WHERE id = :id");

            $edit_employees_stmt->execute([
              'last_name' => $last_name,
              'first_name' => $first_name,
              'middle_name' => $middle_name,
              'email' => $email,
              'position' => $position,
              'mobile_phone' => $mobile_phone,
              'work_phone' => $work_phone,
              'workplace' => $workplace,
              'id_organizations' => $id_organizations,
              'id_department' => $id_department,
              'id' => $id
            ]);

            // Перенаправление к списку view_employees.php
            header("Location: {$base_path}pages/view_employees.php");
            exit();
        } catch (PDOException $e) {
            $errors[] = "Ошибка при обновлении сотрудника: " . $e->getMessage();
          }
      }
    } elseif ($_POST['action'] === 'delete') {
        // Логика для удаления данных
        $delete_id = $_POST['id'];
        // Удаляем сотрудника
        $delete_stmt = $pdo->prepare("DELETE FROM employees WHERE id = :id");
        $delete_stmt->execute(['id' => $delete_id]);

        // Перенаправление к списку view_employees.php
        header("Location: {$base_path}pages/view_employees.php");
        exit();
    }
  }
endif;

// Обработка выбора сотрудника
if (isset($_POST['id'])) {
    $selected_id = $_POST['id'];
    $select_stmt = $pdo->prepare("SELECT 
    e.id,
    e.last_name,
    e.first_name,
    e.middle_name,
    e.position,
    e.mobile_phone,
    e.work_phone,
    e.email,
    e.workplace,
    o.id AS organization_id,
    o.name AS organization_name,
    o.okopf,
    e.id_department,
    d.name AS department_name,
    e.last_name || ' ' || e.first_name || ' ' || e.middle_name AS full_employee_name 
    FROM employees e 
    LEFT JOIN organizations o ON e.id_organizations = o.id
    LEFT JOIN departments d ON e.id_department = d.id
    WHERE e.id = :id");

    $select_stmt->execute(['id' => $selected_id]);
    $selected_employee_edit = $select_stmt->fetch(PDO::FETCH_ASSOC);

    if ($selected_employee_edit) {
        $id = $selected_employee_edit['id'];
        $last_name = $selected_employee_edit['last_name'];
        $first_name = $selected_employee_edit['first_name'];
        $middle_name = $selected_employee_edit['middle_name'];
        $position = $selected_employee_edit['position'];
        $mobile_phone = $selected_employee_edit['mobile_phone'];
        $work_phone = $selected_employee_edit['work_phone'];
        $workplace = $selected_employee_edit['workplace'];
        $full_employee_name = $selected_employee_edit['full_employee_name'];
        $organization_name = $selected_employee_edit['organization_name'];
        $organization_id = $selected_employee_edit['organization_id'];
        $email = $selected_employee_edit['email'];
        $okopf = $selected_employee_edit['okopf'];
        $id_department = $selected_employee_edit['id_department'];
        $department_name = $selected_employee_edit['department_name'];
        
        // Получаем список подразделений для этой организации
        if (!empty($organization_id)) {
            $departments_sql = "SELECT id, name FROM departments WHERE id_organization = :organization_id ORDER BY name";
            $departments_stmt = $pdo->prepare($departments_sql);
            $departments_stmt->bindParam(':organization_id', $organization_id, PDO::PARAM_STR);
            $departments_stmt->execute();
            $departments_list = $departments_stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $departments_list = [];
        }
    }
}

// Получаем все организации для выбора
 $all_organizations_sql = "SELECT id, name FROM organizations ORDER BY name";
 $all_organizations_stmt = $pdo->query($all_organizations_sql);
 $all_organizations = $all_organizations_stmt->fetchAll(PDO::FETCH_ASSOC);

if ($user_role === 'Администратор' || $user_role === 'Специалист'):

// Форма для Редактирования сотрудника 
$content = '<form method="POST" autocomplete="off">';

// Вывод сообщений об ошибках
if (!empty($errors)) {
  $content .= '<div class="error-message">';
  foreach ($errors as $error) {
    $content .= '<p>' . safeEcho($error) . '</p>';
  }
  $content .= '</div>';
}

$content .= '<div class="form-container">';

// Скрытое поле с ID
$content .= '<input type="hidden" name="id" value="' . safeEcho($id) . '">';

// Верхний блок с двумя колонками
$content .= '<div class="form-row">';
$content .= '<div class="form-column">';

// Левый блок - личная информация
$content .= '<div class="form-section-title">Личная информация</div>';

// Поле Ввода Фамилии
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="last_name">Фамилия <span class="required"></span></label>';
$content .= '<input type="text" name="last_name" id="last_name" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" value="' . safeEcho($last_name ?? '') . '" placeholder="Введите Фамилию" required>';
$content .= '</div>';

// Поле Ввода Имени
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="first_name">Имя <span class="required"></span></label>';
$content .= '<input type="text" name="first_name" id="first_name" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" value="' . safeEcho($first_name ?? '') . '" placeholder="Введите Имя" required>';
$content .= '</div>';
    
// Поле Ввода Отчества
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="middle_name">Отчество (при наличии)</label>';
$content .= '<input type="text" name="middle_name" id="middle_name" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" value="' . safeEcho($middle_name ?? '') . '" placeholder="Введите Отчество">';
$content .= '</div>';

$content .= '</div>'; // Конец левого блока

$content .= '<div class="form-column">';

// Правый блок - контактная информация
$content .= '<div class="form-section-title">Контактная информация</div>';

// Поле Ввода Почты
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .='<label for="email">Почта <span class="required"></span></label>';
$content .='<input type="text" name="email" id="email" oninput="event.target.value = event.target.value.toLowerCase();" value="' . safeEcho($email ?? '') . '" placeholder="Почта" required>';
$content .= '</div>';

// Поле Ввода Сот. телефон
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .='<label for="mobile_phone">Сот. телефон <span class="required"></span></label>';
$content .='<input type="tel" name="mobile_phone" value="' . safeEcho($mobile_phone ?? '') . '" id="mobile_phone" placeholder="Сот. телефон" required>';
$content .= '</div>';

// Поле Ввода Раб. телефон
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .='<label for="work_phone">Раб. телефон</label>';
$content .='<input type="text" name="work_phone" id="work_phone" value="' . safeEcho($work_phone ?? '') . '" placeholder="Раб. телефон">';
$content .= '</div>';

// Поле Ввода Местоположение
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .='<label for="workplace">Местоположение <span class="required"></span></label>';
$content .='<input type="text" name="workplace" id="workplace" value="' . safeEcho($workplace ?? '') . '" placeholder="Местоположение" required>';
$content .= '</div>';

$content .= '</div>'; // Конец правого блока
$content .= '</div>'; // Конец верхнего блока

// Нижний блок - организационная информация
$content .= '<div class="bottom-section">';
$content .= '<div class="form-section-title">Организационная информация</div>';

// Поле Выбора Организации
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="organization">Организация <span class="required"></span></label>';
$content .= '<input type="text" id="organization" name="organization_name" value="' . safeEcho($okopf ?? '') . ' ' . safeEcho($organization_name ?? '') . '" placeholder="Введите название организации" required>';
$content .= '<ul class="ul_suggestions" style="display: none;" id="suggestions"></ul>';
$content .= '<input type="hidden" name="id_organizations" id="organization_id_hide" value="' . ($organization_id ?? '') . '" readonly>';
$content .= '</div>';

// Поле Выбора Отдела
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .='<label for="id_department">Отдел <span class="required"></span></label>';
$content .='<select name="id_department" id="id_department" required>';
$content .='<option value="">Выберите отдел</option>';
$content .='</select>';
$content .='</div>';

// Поле Ввода Должности (перенесено после отдела)
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .='<label for="position">Должность <span class="required"></span></label>';
$content .= '<input type="text" name="position" id="position" value="' . safeEcho($position ?? '') . '" placeholder="Введите Должность" required>';
$content .= '</div>';

$content .= '</div>'; // Конец нижнего блока

// Кнопки действий
$content .= '<div class="form-actions">';
$content .= '<button type="submit" name="action" class="save-button" value="add_employee">Сохранить</button>';
if ($user_role === 'Администратор'){	
  $content .= '<button type="submit" name="action" class="delete-button" value="delete" formnovalidate onclick="return confirm(\'Вы уверены, что хотите удалить этого сотрудника?\')">Удалить</button>';
}
$content .= '</div>';

$content .= '</div>'; // Конец form-container
$content .= '</form>';
endif;

// Скрипт для отделов
$content .= '
<script>
// Сохраняем данные из PHP
const currentData = {
    organizationId: "' . ($organization_id ?? '') . '",
    organizationName: "' . safeEcho($organization_name ?? '') . '",
    departmentId: "' . ($id_department ?? '') . '",
    departmentName: "' . safeEcho($department_name ?? '') . '"
};

console.log("Текущие данные:", currentData);

function loadDepartments(orgId, preserveSelection = true) {
    const depSelect = document.getElementById("id_department");
    
    console.log("loadDepartments вызвана. orgId:", orgId, "preserveSelection:", preserveSelection);
    
    if (orgId) {
        console.log("Делаем fetch для ID:", orgId);
        fetch("' . $base_path . 'scripts/get_departments/get_departments.php?id_organizations=" + orgId)
            .then(response => {
                console.log("Response status:", response.status);
                if (!response.ok) {
                    throw new Error("HTTP error: " + response.status);
                }
                return response.json();
            })
            .then(data => {
                console.log("Получены данные:", data);
                depSelect.innerHTML = "<option value=\"\">Выберите отдел</option>";
                
                if (Array.isArray(data) && data.length > 0) {
                    let foundCurrentDepartment = false;
                    
                    data.forEach(dep => {
                        const option = document.createElement("option");
                        option.value = dep.id;
                        option.textContent = dep.name;
                        
                        // Если это текущий отдел и мы сохраняем выбор
                        if (preserveSelection && dep.id == currentData.departmentId) {
                            option.selected = true;
                            foundCurrentDepartment = true;
                            console.log("Найден текущий отдел:", dep.name);
                        }
                        
                        depSelect.appendChild(option);
                    });
                    
                    // Если текущий отдел не найден в списке, но у нас есть его данные
                    if (preserveSelection && !foundCurrentDepartment && currentData.departmentId && currentData.departmentName) {
                        console.log("Текущий отдел не найден в списке");
                        const option = document.createElement("option");
                        option.value = currentData.departmentId;
                        option.textContent = currentData.departmentName + " (недоступен)";
                        option.selected = true;
                        option.disabled = true;
                        depSelect.appendChild(option);
                        
                        // Добавляем опцию для выбора нового отдела
                        const messageOption = document.createElement("option");
                        messageOption.value = "";
                        messageOption.textContent = "--- Выберите новый отдел ---";
                        depSelect.appendChild(messageOption);
                    }
                } else {
                    depSelect.innerHTML = "<option value=\"\">Отделы не найдены</option>";
                }
            })
            .catch(error => {
                console.error("Ошибка:", error);
                depSelect.innerHTML = "<option value=\"\">Ошибка загрузки</option>";
            });
    } else {
        console.log("orgId пустой — очищаем отделы");
        depSelect.innerHTML = "<option value=\"\">Сначала выберите организацию</option>";
    }
}

// Функция для обработки выбора организации из автодополнения
function onOrganizationSelect(orgId, orgName) {
    console.log("Организация выбрана:", orgId, orgName);
    
    // Устанавливаем значения в поля
    document.getElementById("organization").value = orgName;
    document.getElementById("organization_id_hide").value = orgId;
    
    // Загружаем отделы (при смене организации не сохраняем старый выбор)
    loadDepartments(orgId, false);
}

// Инициализация автодополнения для организаций
document.addEventListener("DOMContentLoaded", function() {
    const orgInput = document.getElementById("organization");
    const suggestions = document.getElementById("suggestions");
    const orgIdField = document.getElementById("organization_id_hide");
    
    console.log("DOM загружен, текущая организация:", currentData.organizationId);
    console.log("Текущий отдел:", currentData.departmentId, currentData.departmentName);

    // Загружаем отделы при загрузке страницы если организация выбрана
    if (currentData.organizationId) {
        console.log("Загружаем отделы для выбранной организации");
        // При первоначальной загрузке сохраняем выбранный отдел
        loadDepartments(currentData.organizationId, true);
    }

    orgInput.addEventListener("input", function() {
        const query = this.value.trim();
        
        console.log("Input event, query:", query);
        
        if (query.length < 2) {
            suggestions.style.display = "none";
            return;
        }
        
        const searchUrl = "' . $base_path . 'scripts/get_organizations/search_organizations.php?q=" + encodeURIComponent(query);
        console.log("Fetch URL:", searchUrl);
        
        // Запрос к серверу для поиска организаций
        fetch(searchUrl)
            .then(response => {
                console.log("Search response status:", response.status);
                if (!response.ok) {
                    throw new Error("HTTP error: " + response.status);
                }
                return response.json();
            })
            .then(organizations => {
                console.log("Found organizations:", organizations);
                suggestions.innerHTML = "";
                
                if (organizations && organizations.length > 0) {
                    suggestions.style.display = "block";
                    organizations.forEach(org => {
                        const li = document.createElement("li");
                        li.textContent = org.name;
                        li.addEventListener("click", function() {
                            console.log("Organization selected:", org.id, org.name);
                            onOrganizationSelect(org.id, org.name);
                            suggestions.style.display = "none";
                        });
                        suggestions.appendChild(li);
                    });
                } else {
                    suggestions.style.display = "none";
                }
            })
            .catch(error => {
                console.error("Ошибка поиска организаций:", error);
                suggestions.style.display = "none";
            });
    });
    
    // Скрываем подсказки при клике вне поля
    document.addEventListener("click", function(e) {
        if (!orgInput.contains(e.target) && !suggestions.contains(e.target)) {
            suggestions.style.display = "none";
        }
    });
});

// Дополнительная инициализация после полной загрузки
window.addEventListener("load", function() {
    const depSelect = document.getElementById("id_department");
    console.log("Window loaded - текущий отдел в select:", depSelect.value);
    
    // Если отдел все еще не выбран, но должен быть
    if (currentData.departmentId && !depSelect.value) {
        console.log("Принудительно проверяем отдел:", currentData.departmentId);
        setTimeout(() => {
            const option = depSelect.querySelector(\'option[value="\' + currentData.departmentId + \'"]\');
            if (option) {
                option.selected = true;
                console.log("Отдел установлен:", option.textContent);
            }
        }, 500);
    }
});
</script>';

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php'; // Подключаем общий шаблон
?>