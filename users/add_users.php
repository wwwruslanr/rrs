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

// Кнопка закрытия формы, возвращает на страницу view_users.php
$add_edit_close_btn = $base_path . 'pages/view_users.php';

// add_users.php
$pageTitle = "Добавление нового пользователя"; // Динамическое название страницы

//Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? ''; // 'Администратор', 'Специалист'
// Проверка прав доступа
if (!in_array($user_role, ['Администратор', 'Специалист'])) {
  header("Location: {$base_path}pages/view_users.php");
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

// Значения по умолчанию
$role = $_POST['role'] ?? 'Новый';
$status = $_POST['status'] ?? 'Активный';
$employee_mode = $_POST['employee_mode'] ?? 'existing'; // 'existing' или 'new'

if ($user_role === 'Администратор' || $user_role === 'Специалист'): 
  // Обработка добавления пользователя
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['action'] === 'add_user') {
      $login = trim($_POST['login']);
      $password = trim($_POST['password']);
      $password_confirm = trim($_POST['password_confirm']);
      $role = $_POST['role'];
      $status = $_POST['status'];
      $employee_mode = $_POST['employee_mode'];
      
      // Данные в зависимости от режима
      if ($employee_mode === 'existing') {
        $id_employees = $_POST['id_employees'];
        $last_name = $first_name = $middle_name = $id_organizations = $id_department = null;
      } else {
        $id_employees = null;
        $last_name = trim($_POST['last_name']);
        $first_name = trim($_POST['first_name']);
        $middle_name = trim($_POST['middle_name']);
        $id_organizations = $_POST['id_organizations'];
        $id_department = $_POST['id_department'];
      }

      // Валидация общих полей
      if (empty($login)) {
        $errors[] = "Логин обязателен для заполнения";
      }

      if (empty($password)) {
        $errors[] = "Пароль обязателен для заполнения";
      } elseif (strlen($password) < 8) {
        $errors[] = "Пароль должен содержать минимум 8 символов";
      }

      if (empty($password_confirm)) {
        $errors[] = "Подтверждение пароля обязательно";
      }

      if ($password !== $password_confirm) {
        $errors[] = "Пароли не совпадают";
      }

      if (empty($role)) {
        $errors[] = "Роль обязательна для заполнения";
      }

      if (empty($status)) {
        $errors[] = "Статус обязателен для заполнения";
      }

      // Валидация в зависимости от режима
      if ($employee_mode === 'existing') {
        if (empty($id_employees)) {
          $errors[] = "Сотрудник обязателен для заполнения";
        }
      } else {
        if (empty($last_name)) {
          $errors[] = "Фамилия обязательна для заполнения";
        }
        if (empty($first_name)) {
          $errors[] = "Имя обязательно для заполнения";
        }
        if (empty($middle_name)) {
          $errors[] = "Отчество обязательно для заполнения";
        }
        if (empty($id_organizations)) {
          $errors[] = "Организация обязательна для заполнения";
        }
        if (empty($id_department)) {
          $errors[] = "Отдел обязателен для заполнения";
        }
      }

      // Проверка уникальности логина
      if (empty($errors)) {
        try {
          $check_login_stmt = $pdo->prepare("SELECT id FROM users WHERE login = :login");
          $check_login_stmt->execute([':login' => $login]);
          if ($check_login_stmt->fetch()) {
            $errors[] = "Пользователь с таким логином уже существует";
          }
        } catch (PDOException $e) {
          $errors[] = "Ошибка при проверке логина: " . $e->getMessage();
        }
      }

      // Если нет ошибок, сохраняем данные
      if (empty($errors)) {
        try {
          // Генерация соли и хеширование пароля
          $salt = bin2hex(random_bytes(16));
          $hashed_password = password_hash($password . $salt, PASSWORD_DEFAULT);

          // Если выбран режим создания нового сотрудника
          if ($employee_mode === 'new') {
            // Создаем нового сотрудника
            $employee_id = bin2hex(random_bytes(16));
            $employee_id = substr($employee_id, 0, 8) . '-' . substr($employee_id, 8, 4) . '-4' . substr($employee_id, 12, 3) . '-' . 
                          substr('89ab', rand(0, 3), 1) . substr($employee_id, 15, 3) . '-' . substr($employee_id, 18, 12);

            $insert_employee_stmt = $pdo->prepare("INSERT INTO employees (
              id, last_name, first_name, middle_name, email, id_organizations, id_department
            ) VALUES (
              :id, :last_name, :first_name, :middle_name, :email, :id_organizations, :id_department
            )");

            $insert_employee_stmt->execute([
              ':id' => $employee_id,
              ':last_name' => $last_name,
              ':first_name' => $first_name,
              ':middle_name' => $middle_name,
              ':email' => $login, // Используем логин как email
              ':id_organizations' => $id_organizations,
              ':id_department' => $id_department
            ]);

            $id_employees = $employee_id;
          }

          // Создаем пользователя
          $add_user_stmt = $pdo->prepare("INSERT INTO users (
            login, password, salt, role, status, id_employees
          ) VALUES (
            :login, :password, :salt, :role, :status, :id_employees
          )");

          $add_user_stmt->execute([
            ':login' => $login,
            ':password' => $hashed_password,
            ':salt' => $salt,
            ':role' => $role,
            ':status' => $status,
            ':id_employees' => $id_employees
          ]);

          // Перенаправление к списку пользователей
          header("Location: {$base_path}pages/view_users.php");
          exit();
        } catch (PDOException $e) {
          $errors[] = "Ошибка при добавлении пользователя: " . $e->getMessage();
        }
      }
    }
  }
endif;

// Получение списка сотрудников для выпадающего списка
try {
  $employees_stmt = $pdo->query("SELECT id, last_name, first_name, middle_name, email FROM employees ORDER BY last_name, first_name");
  $employees = $employees_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $errors[] = "Ошибка при загрузке списка сотрудников: " . $e->getMessage();
  $employees = [];
}

// Получение организаций для выпадающего списка
try {
  $organizations_stmt = $pdo->query("SELECT id, name FROM organizations ORDER BY name");
  $organizations = $organizations_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $errors[] = "Ошибка при загрузке списка организаций: " . $e->getMessage();
  $organizations = [];
}
?>

<?php
// Формирование контента страницы
if ($user_role === "Администратор" || $user_role === "Специалист"):

// Форма для добавления нового пользователя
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

// Основной блок с формой
$content .= '<div class="form-row">';
$content .= '<div class="form-column">';

// Левый блок - выбор сотрудника
$content .= '<div class="form-section-title">Информация о сотруднике</div>';

// Переключатель режима
$content .= '<div class="autocomplete-field">';
$content .= '<label>Режим работы:</label>';
$content .= '<div class="mode-switcher">';
$content .= '<label class="mode-option">';
$content .= '<input type="radio" name="employee_mode" value="existing" ' . ($employee_mode === 'existing' ? 'checked' : '') . ' onchange="toggleEmployeeMode()">';
$content .= '<span>Выбрать существующего сотрудника</span>';
$content .= '</label>';
$content .= '<label class="mode-option">';
$content .= '<input type="radio" name="employee_mode" value="new" ' . ($employee_mode === 'new' ? 'checked' : '') . ' onchange="toggleEmployeeMode()">';
$content .= '<span>Создать нового сотрудника</span>';
$content .= '</label>';
$content .= '</div>';
$content .= '</div>';

// Блок выбора существующего сотрудника
$content .= '<div id="existing-employee-block" class="employee-block">';
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="id_employees">Сотрудник <span class="required"></span></label>';
$content .= '<select name="id_employees" id="id_employees" onchange="generateLoginFromEmployee()">';
$content .= '<option value="">Выберите сотрудника</option>';
foreach ($employees as $employee) {
  $selected = (isset($id_employees) && $id_employees == $employee['id']) ? 'selected' : '';
  $content .= '<option value="' . safeEcho($employee['id']) . '" ' . $selected . ' data-last-name="' . safeEcho($employee['last_name']) . '" data-first-name="' . safeEcho($employee['first_name']) . '" data-middle-name="' . safeEcho($employee['middle_name']) . '" data-email="' . safeEcho($employee['email'] ?? '') . '">' . safeEcho($employee['last_name'] . ' ' . $employee['first_name'] . ' ' . $employee['middle_name']) . '</option>';
}
$content .= '</select>';
$content .= '</div>';
$content .= '</div>';

// Блок создания нового сотрудника
$content .= '<div id="new-employee-block" class="employee-block" style="display: none;">';
$content .= '<div class="form-row">';
$content .= '<div class="autocomplete-field">';
$content .= '<label for="last_name">Фамилия <span class="required"></span></label>';
$content .= '<input type="text" name="last_name" id="last_name" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" value="' . safeEcho($last_name ?? '') . '" placeholder="Введите фамилию" oninput="generateLoginFromFIO()">';
$content .= '</div>';
$content .= '<div class="autocomplete-field">';
$content .= '<label for="first_name">Имя <span class="required"></span></label>';
$content .= '<input type="text" name="first_name" id="first_name" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" value="' . safeEcho($first_name ?? '') . '" placeholder="Введите имя" oninput="generateLoginFromFIO()">';
$content .= '</div>';
$content .= '</div>';
$content .= '<div class="autocomplete-field">';
$content .= '<label for="middle_name">Отчество <span class="required"></span></label>';
$content .= '<input type="text" name="middle_name" id="middle_name" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" value="' . safeEcho($middle_name ?? '') . '" placeholder="Введите отчество" oninput="generateLoginFromFIO()">';
$content .= '</div>';
$content .= '<div class="form-row">';
$content .= '<div class="autocomplete-field">';
$content .= '<label for="id_organizations">Организация <span class="required"></span></label>';
$content .= '<select name="id_organizations" id="id_organizations" onchange="loadDepartments(this.value)">';
$content .= '<option value="">Выберите организацию</option>';
foreach ($organizations as $org) {
  $selected = (isset($id_organizations) && $id_organizations == $org['id']) ? 'selected' : '';
  $content .= '<option value="' . safeEcho($org['id']) . '" ' . $selected . '>' . safeEcho($org['name']) . '</option>';
}
$content .= '</select>';
$content .= '</div>';
$content .= '<div class="autocomplete-field">';
$content .= '<label for="id_department">Отдел <span class="required"></span></label>';
$content .= '<select name="id_department" id="id_department">';
$content .= '<option value="">Сначала выберите организацию</option>';
$content .= '</select>';
$content .= '</div>';
$content .= '</div>';
$content .= '</div>';

// Поле Ввода Логина
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="login">Логин (email) <span class="required"></span></label>';
$content .= '<input type="text" name="login" id="login" oninput="event.target.value = event.target.value.toLowerCase();" value="' . safeEcho($login ?? '') . '" placeholder="Логин будет сгенерирован автоматически" required>';
$content .= '</div>';

$content .= '</div>'; // Конец левого блока

$content .= '<div class="form-column">';

// Правый блок - настройки доступа
$content .= '<div class="form-section-title">Настройки доступа</div>';

// Поле Выбора Роли
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="role">Роль <span class="required"></span></label>';
$content .= '<select name="role" id="role" required>';
$content .= '<option value="">Выберите роль</option>';
if ($user_role === 'Администратор') {
  $roles = ['Администратор', 'Диспетчер', 'Исполнитель', 'Специалист', 'Служба заказчика', 'Кладовщик', 'Пользователь', 'Новый'];
} else {
  $roles = ['Пользователь', 'Новый'];
}
foreach ($roles as $role_option) {
  $selected = (isset($role) && $role === $role_option) ? 'selected' : '';
  $content .= '<option value="' . safeEcho($role_option) . '" ' . $selected . '>' . safeEcho($role_option) . '</option>';
}
$content .= '</select>';
$content .= '</div>';

// Поле Выбора Статуса
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="status">Статус <span class="required"></span></label>';
$content .= '<select name="status" id="status" required>';
$content .= '<option value="">Выберите статус</option>';
$statuses = ['Активный', 'Декретный отпуск', 'Уволен'];
foreach ($statuses as $status_option) {
  $selected = (isset($status) && $status === $status_option) ? 'selected' : '';
  $content .= '<option value="' . safeEcho($status_option) . '" ' . $selected . '>' . safeEcho($status_option) . '</option>';
}
$content .= '</select>';
$content .= '</div>';

// Поле Ввода Пароля
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="password">Пароль <span class="required"></span></label>';
$content .= '<div class="password-input-wrapper">';
$content .= '<input type="password" name="password" id="pass1" placeholder="Введите пароль (мин. 8 символов)" required>';
$content .= '<a href="#" class="password-control" onclick="return show_hide_password(this)"></a>';
$content .= '</div>';
$content .= '</div>';

// Поле Подтверждения Пароля
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="password_confirm">Подтверждение пароля <span class="required"></span></label>';
$content .= '<div class="password-input-wrapper">';
$content .= '<input type="password" name="password_confirm" id="pass2" placeholder="Повторите пароль" required>';
$content .= '<a href="#" class="password-control" onclick="return show_hide_password2(this)"></a>';
$content .= '</div>';
$content .= '</div>';

$content .= '</div>'; // Конец правого блока
$content .= '</div>'; // Конец основного блока

// Кнопки действий
$content .= '<div class="form-actions">';
$content .= '<button type="submit" name="action" class="save-button" value="add_user" onclick="return check_password()">Добавить пользователя</button>';
$content .= '</div>';

$content .= '</div>'; // Конец form-container
$content .= '</form>';

// JavaScript для переключения режимов и генерации логина
$content .= '
<script>
// Функция для транслитерации кириллицы в латиницу
function transliterate(text) {
    const cyrillic = {
        \'а\':\'a\', \'б\':\'b\', \'в\':\'v\', \'г\':\'g\', \'д\':\'d\', \'е\':\'e\', \'ё\':\'e\', \'ж\':\'zh\', 
        \'з\':\'z\', \'и\':\'i\', \'й\':\'y\', \'к\':\'k\', \'л\':\'l\', \'м\':\'m\', \'н\':\'n\', \'о\':\'o\', 
        \'п\':\'p\', \'р\':\'r\', \'с\':\'s\', \'т\':\'t\', \'у\':\'u\', \'ф\':\'f\', \'х\':\'kh\', \'ц\':\'ts\', 
        \'ч\':\'ch\', \'ш\':\'sh\', \'щ\':\'shch\', \'ы\':\'y\', \'э\':\'e\', \'ю\':\'yu\', \'я\':\'ya\',
        \'А\':\'A\', \'Б\':\'B\', \'В\':\'V\', \'Г\':\'G\', \'Д\':\'D\', \'Е\':\'E\', \'Ё\':\'E\', \'Ж\':\'Zh\', 
        \'З\':\'Z\', \'И\':\'I\', \'Й\':\'Y\', \'К\':\'K\', \'Л\':\'L\', \'М\':\'M\', \'Н\':\'N\', \'О\':\'O\', 
        \'П\':\'P\', \'Р\':\'R\', \'С\':\'S\', \'Т\':\'T\', \'У\':\'U\', \'Ф\':\'F\', \'Х\':\'Kh\', \'Ц\':\'Ts\', 
        \'Ч\':\'Ch\', \'Ш\':\'Sh\', \'Щ\':\'Shch\', \'Ы\':\'Y\', \'Э\':\'E\', \'Ю\':\'Yu\', \'Я\':\'Ya\'
    };
    
    return text.split(\'\').map(char => cyrillic[char] || char).join(\'\');
}

// Переключение между режимами
function toggleEmployeeMode() {
    const existingBlock = document.getElementById(\'existing-employee-block\');
    const newBlock = document.getElementById(\'new-employee-block\');
    const mode = document.querySelector(\'input[name="employee_mode"]:checked\').value;
    
    if (mode === \'existing\') {
        existingBlock.style.display = \'block\';
        newBlock.style.display = \'none\';
        // Сбрасываем обязательность полей нового сотрудника
        document.getElementById(\'last_name\').required = false;
        document.getElementById(\'first_name\').required = false;
        document.getElementById(\'middle_name\').required = false;
        document.getElementById(\'id_organizations\').required = false;
        document.getElementById(\'id_department\').required = false;
        // Устанавливаем обязательность выбора сотрудника
        document.getElementById(\'id_employees\').required = true;
    } else {
        existingBlock.style.display = \'none\';
        newBlock.style.display = \'block\';
        // Сбрасываем обязательность выбора сотрудника
        document.getElementById(\'id_employees\').required = false;
        // Устанавливаем обязательность полей нового сотрудника
        document.getElementById(\'last_name\').required = true;
        document.getElementById(\'first_name\').required = true;
        document.getElementById(\'middle_name\').required = true;
        document.getElementById(\'id_organizations\').required = true;
        document.getElementById(\'id_department\').required = true;
    }
}

// Генерация логина из выбранного сотрудника
function generateLoginFromEmployee() {
    const employeeSelect = document.getElementById("id_employees");
    const selectedOption = employeeSelect.options[employeeSelect.selectedIndex];
    const loginInput = document.getElementById("login");
    
    if (selectedOption.value) {
        const email = selectedOption.getAttribute("data-email") || "";
        loginInput.value = email;
    } else {
        loginInput.value = "";
    }
}

// Генерация логина из ФИО для нового сотрудника
function generateLoginFromFIO() {
    const lastName = document.getElementById("last_name").value.trim();
    const firstName = document.getElementById("first_name").value.trim();
    const middleName = document.getElementById("middle_name").value.trim();
    const loginInput = document.getElementById("login");
    
    if (lastName && firstName) {
        // Транслитерируем фамилию и имя
        const transliteratedLastName = transliterate(lastName).toLowerCase();
        const firstInitial = transliterate(firstName.charAt(0)).toLowerCase();
        const middleInitial = middleName ? transliterate(middleName.charAt(0)).toLowerCase() : \'\';
        
        // Формируем логин: фамилия + первая буква имени + первая буква отчества
        let generatedLogin = transliteratedLastName;
        if (firstInitial) generatedLogin += firstInitial;
        if (middleInitial) generatedLogin += middleInitial;
        
        // Убираем все не-латинские символы и пробелы
        generatedLogin = generatedLogin.replace(/[^a-z0-9]/g, \'\');
        
        // Добавляем домен
        generatedLogin += \'@mail.ru\';
        
        loginInput.value = generatedLogin;
    }
}

// Загрузка отделов для организации
function loadDepartments(orgId) {
    const depSelect = document.getElementById("id_department");
    
    if (orgId) {
        fetch("' . $base_path . 'scripts/get_departments/get_departments.php?id_organizations=" + orgId)
            .then(response => response.json())
            .then(data => {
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
        depSelect.innerHTML = "<option value=\"\">Сначала выберите организацию</option>";
    }
}

// Инициализация при загрузке страницы
document.addEventListener("DOMContentLoaded", function() {
    toggleEmployeeMode(); // Устанавливаем начальное состояние
    
    // Если уже выбраны данные, генерируем логин
    const mode = document.querySelector(\'input[name="employee_mode"]:checked\').value;
    if (mode === \'existing\') {
        generateLoginFromEmployee();
    } else {
        generateLoginFromFIO();
    }
});
</script>';
endif;

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php'; // Подключаем общий шаблон