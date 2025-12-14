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

// add_employees.php
$pageTitle = "Добавление нового сотрудника"; // Динамическое название страницы

//Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? ''; // 'Администратор', 'Специалист'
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

      // Если нет ошибок, сохраняем данные
      if (empty($errors)) {
        try {
          $add_employee_stmt = $pdo->prepare("INSERT INTO employees (
            last_name, first_name, middle_name, email, position, mobile_phone, work_phone, workplace, id_organizations, id_department) VALUES (
            :last_name, :first_name, :middle_name, :email, :position, :mobile_phone, :work_phone, :workplace, :id_organizations, :id_department)"
          );

          $add_employee_stmt->execute([
            ':last_name' => $last_name,
            ':first_name' => $first_name,
            ':middle_name' => $middle_name,
            ':email' => $email,
            ':position' => $position,
            ':mobile_phone' => $mobile_phone,
            ':work_phone' => $work_phone,
            ':workplace' => $workplace,
            'id_organizations' => $id_organizations,
            ':id_department' => $id_department
          ]);

          // Перенаправление к списку сотрудников
          header("Location: {$base_path}pages/view_employees.php");
        } catch (PDOException $e) {
            $errors[] = "Ошибка при добавлении сотрудника: " . $e->getMessage();
          }
      }
    }
  }
endif;

// Получение сотрудников для выпадающего списка
$employees_organization_stmt = $pdo->query("SELECT e.*, o.name AS organization_name FROM employees e JOIN organizations o ON e.id_organizations = o.id");
$organizations = $employees_organization_stmt->fetchAll(PDO::FETCH_ASSOC);

// Получение организаций для выпадающего списка
$stmt_org = $pdo->query("SELECT id, name FROM organizations");
$organizations = $stmt_org->fetchAll(PDO::FETCH_ASSOC);
?>

<?php
// Формирование контента страницы
if ($user_role === "Администратор" || $user_role === "Специалист"):

// Форма для добавления нового сотрудника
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

// Верхний блок с двумя колонками
$content .= '<div class="form-row">';
$content .= '<div class="form-column">';

// Левый блок - личная информация
$content .= '<div class="form-section-title">Личная информация</div>';

// Поле Ввода Фамилии
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="last_name">Фамилия <span class="required"></span></label>';
$content .='<input type="text" name="last_name" id="last_name" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" placeholder="Введите Фамилию" required>';
$content .='</div>';

// Поле Ввода Имени
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="first_name">Имя <span class="required"></span></label>';
$content .='<input type="text" name="first_name" id="first_name" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" placeholder="Введите Имя" required>';
$content .='</div>';

// Поле Ввода Отчества
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="middle_name">Отчество (при наличии)</label>';
$content .='<input type="text" name="middle_name" id="middle_name" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" placeholder="Введите Отчество">';
$content .='</div>';

$content .= '</div>'; // Конец левого блока

$content .= '<div class="form-column">';

// Правый блок - контактная информация
$content .= '<div class="form-section-title">Контактная информация</div>';

// Поле Ввода Почта
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="email">Почта <span class="required"></span></label>';
$content .='<input type="text" name="email" id="email" oninput="event.target.value = event.target.value.toLowerCase();" value="' . safeEcho($email ?? '') . '" placeholder="Почта" required>';
$content .='</div>';

// Поле Ввода Сот. телефон
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="mobile_phone">Сот. телефон <span class="required"></span></label>';
$content .='<input type="tel" name="mobile_phone" id="mobile_phone" value="' . safeEcho($mobile_phone ?? '') . '" placeholder="Сот. телефон" required>';
$content .='</div>';

// Поле Ввода Раб. телефон
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="work_phone">Раб. телефон </label>';
$content .='<input type="text" name="work_phone" id="work_phone" value="' . safeEcho($work_phone ?? '') . '" placeholder="Раб. телефон">';
$content .='</div>';

// Поле Ввода Местоположение
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="workplace">Местоположение <span class="required"></span></label>';
$content .='<input type="text" name="workplace" id="workplace" value="' . safeEcho($workplace ?? '') . '" placeholder="Местоположение" required>';
$content .='</div>';

$content .= '</div>'; // Конец правого блока
$content .= '</div>'; // Конец верхнего блока

// Нижний блок - организационная информация
$content .= '<div class="bottom-section">';
$content .= '<div class="form-section-title">Организационная информация</div>';

// Поле Ввода Организации
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="organization">Организация <span class="required"></span></label>';
$content .='<input type="text" id="organization" name="organization_name" value="" placeholder="Введите название организации" required>';
$content .='<ul class="ul_suggestions" style="display: none;" id="suggestions"></ul>';
$content .='<input type="hidden" name="id_organizations" id="organization_id_hide" value="" readonly> <!-- Скрытое поле для ID Организация-->';
$content .='</div>';

// Поле Выбора Отдела
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="id_department">Отдел <span class="required"></span></label>';
$content .='<select name="id_department" id="id_department" required>';
$content .='<option value=""> Выберите отдел</option>';
$content .='</select>';
$content .='</div>';

// Поле Ввода Должности
$content .='<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="position">Должность <span class="required"></span></label>';
$content .='<input type="text" name="position" id="position" value="' . safeEcho($position ?? '') . '" placeholder="Должность" required>';
$content .='</div>';

$content .= '</div>'; // Конец нижнего блока

// Кнопки действий
$content .= '<div class="form-actions">';
$content .= '<button type="submit" name="action" class="save-button" value="add_employee">Добавить сотрудника</button>';
$content .= '</div>';

$content .= '</div>'; // Конец form-container
$content .= '</form>';
endif;

// Скрипт для отделов
$content .= '
<script>
function loadDepartments(orgId) {
    const depSelect = document.getElementById("id_department");
    
    console.log("loadDepartments вызвана. orgId:", orgId);
    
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
                    data.forEach(dep => {
                        const option = document.createElement("option");
                        option.value = dep.id;
                        option.textContent = dep.name;
                        depSelect.appendChild(option);
                    });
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
    
    // Загружаем отделы
    loadDepartments(orgId);
}

// Инициализация автодополнения для организаций
document.addEventListener("DOMContentLoaded", function() {
    const orgInput = document.getElementById("organization");
    const suggestions = document.getElementById("suggestions");
    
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

// Загружаем отделы при загрузке страницы, если организация уже выбрана
window.onload = function() {
    const orgIdField = document.getElementById("organization_id_hide");
    console.log("onload: значение #organization_id_hide:", orgIdField.value);
    if (orgIdField.value) {
        loadDepartments(orgIdField.value);
    }
};
</script>';

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php'; // Подключаем общий шаблон
?>