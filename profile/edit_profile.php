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

// Кнопка закрытия формы, возвращает на страницу view_profile.php
$add_edit_close_btn = $base_path . 'pages/view_profile.php';

// edit_profile.php
$pageTitle = "Редактирование профиля"; // Динамическое название страницы

//Роль и id пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? ''; // 'Администратор', 'Специалист' или 'Пользователь'
$user_id = $_SESSION['id_employees'] ?? ''; // id сотрудника

// Если роль пользователя пустая, перенаправляем на главную страницу
if (empty($user_role)) {
  header("Location: {$base_path}index.php"); // URL страницы входа
  exit(); // Завершаем выполнение скрипта после перенаправления
}

// Обработка выбора профиля пользователя
  $select_stmt = $pdo->prepare("SELECT
  e.id,
  e.last_name,
  e.first_name,
  e.middle_name,
  e.position,
  e.email,
  e.mobile_phone,
  e.work_phone,
  e.workplace,
  e.id_organizations,
  e.id_department,
  o.name AS organization_name,
  o.okopf,
  d.name AS department_name
  FROM employees e 
  LEFT JOIN organizations o ON e.id_organizations = o.id
  LEFT JOIN departments d ON e.id_department = d.id
  WHERE e.id = :id");

  $select_stmt->execute(['id' => $user_id]);
  $selected_profile_edit = $select_stmt->fetch(PDO::FETCH_ASSOC);

  if ($selected_profile_edit) {
    $user_id = $selected_profile_edit['id'];
    $last_name = $selected_profile_edit['last_name'];
    $first_name = $selected_profile_edit['first_name'];
    $middle_name = $selected_profile_edit['middle_name'];
    $id_organizations = $selected_profile_edit['id_organizations'];
    $id_departments = $selected_profile_edit['id_department'];
    $position = $selected_profile_edit['position'];
    $email = $selected_profile_edit['email'];
    $work_phone = $selected_profile_edit['work_phone'];
    $mobile_phone = $selected_profile_edit['mobile_phone'];
    $workplace = $selected_profile_edit['workplace'];
    $organization_name = $selected_profile_edit['organization_name'];
    $okopf = $selected_profile_edit['okopf'];
    $department_name = $selected_profile_edit['department_name'];
  }

// Обработка Сохранения
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if ($_POST['action'] == 'save') {
    // Логика для сохранения данных
    $user_id = $_POST['id'];
    $employee_id = $_POST['id'];
    $last_name = $_POST['last_name'];
    $first_name = $_POST['first_name'];
    $middle_name = $_POST['middle_name'];
    $id_organizations = $_POST['id_organizations'];
    $position = $_POST['position'];
    $email = $_POST['email'];
    $work_phone = $_POST['work_phone'];
    $mobile_phone = $_POST['mobile_phone'];
    $workplace = $_POST['workplace'];
    $id_departments = $_POST['id_department'];

    $update_employees_stmt = $pdo->prepare("UPDATE employees SET
      last_name = :last_name,
      first_name = :first_name,
      middle_name = :middle_name,
      id_organizations = :id_organizations,
      position = :position,
      email = :email,
      work_phone = :work_phone,
      mobile_phone = :mobile_phone,
      workplace = :workplace,
      id_department = :id_department
      WHERE id = :id");
    
    $update_employees_stmt->execute([
      'id' => $user_id,
      'last_name' => $last_name,
      'first_name' => $first_name,
      'middle_name' => $middle_name,
      'id_organizations' => $id_organizations,
      'position' => $position,
      'email' => $email,
      'work_phone' => $work_phone,
      'mobile_phone' => $mobile_phone,
      'workplace' => $workplace,
      'id_department' => $id_departments
    ]);

    $update_users_stmt = $pdo->prepare("UPDATE users SET login = :login WHERE id_employees = :id_employees");
    $update_users_stmt->execute(['id_employees' => $employee_id, 'login' => $email]);

    //Перенаправление в Профиль
    header("Location: {$base_path}pages/view_profile.php");
  }
}

// Получаем список организаций
$organizations = [];
try {
  $stmt = $pdo->query("SELECT id, name, okopf FROM organizations ORDER BY name");
  $organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $organizations_error = "Ошибка при получение организаций: " . $e->getMessage();
}

// Получаем отделы для текущей организации
$current_departments = [];
if (!empty($id_organizations)) {
    try {
        $stmt = $pdo->prepare("SELECT id, name FROM departments WHERE id_organization = ? ORDER BY name");
        $stmt->execute([$id_organizations]);
        $current_departments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Ошибка при получении отделов: " . $e->getMessage());
    }
}
?>

<?php
// Форма для редактирования профиля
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

// Скрытое поле ID профиля
$content .= '<input type="hidden" name="id" value="' . safeEcho($user_id) . '">';

// Верхний блок с двумя колонками
$content .= '<div class="form-row">';
$content .= '<div class="form-column">';

// Левый блок - личная информация
$content .= '<div class="form-section-title">Личная информация</div>';

// Поле Ввода Фамилии   
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="last_name">Фамилия <span class="required"></span></label>';
$content .= '<input type="text" name="last_name" id="last_name" value="' . safeEcho($last_name ?? '') . '" placeholder="Фамилия" required>';
$content .= '</div>';

// Поле Ввода Имени 
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="first_name">Имя <span class="required"></span></label>';
$content .='<input type="text" name="first_name" id="first_name" value="' . safeEcho($first_name ?? '') . '" placeholder="Имя" required>';
$content .= '</div>';

// Поле Ввода Отчество
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="middle_name">Отчество (при наличии)</label>';
$content .='<input type="text" name="middle_name" id="middle_name" value="' . safeEcho($middle_name ?? '') . '" placeholder="Отчество">';
$content .= '</div>';

$content .= '</div>'; // Конец левого блока

$content .= '<div class="form-column">';

// Правый блок - контактная информация
$content .= '<div class="form-section-title">Контактная информация</div>';

// Поле Ввода Почта
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="email">Почта <span class="required"></span></label>';
$content .='<input type="text" name="email" id="email" value="' . safeEcho($email ?? '') . '" placeholder="Электронная почта" required>';
$content .= '</div>';

// Поле Ввода Раб. телефон
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="work_phone">Раб. телефон</label>';
$content .='<input type="text" name="work_phone" id="work_phone" value="' . safeEcho($work_phone ?? '') . '" placeholder="Раб. Тел.: **-**-**" >';
$content .= '</div>';

// Поле Ввода Сот. телефон
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="mobile_phone">Сот. телефон <span class="required"></span></label>';
$content .='<input type="tel" name="mobile_phone" id="mobile_phone" value="' . safeEcho($mobile_phone ?? '') . '" placeholder="Сот. Тел.: +7-___-__-__" required>';
$content .= '</div>';

// Поле Ввода Местоположение
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="workplace">Местоположение <span class="required"></span></label>';
$content .='<input type="text" name="workplace" id="workplace" value="' . safeEcho($workplace ?? '') . '" placeholder="Местоположение" required>';
$content .= '</div>';

$content .= '</div>'; // Конец правого блока
$content .= '</div>'; // Конец верхнего блока

// Нижний блок - организационная информация
$content .= '<div class="bottom-section">';
$content .= '<div class="form-section-title">Организационная информация</div>';

// Поле Ввода Организация
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="id_organizations">Организация <span class="required"></span></label>';
$content .='
<select name="id_organizations" id="id_organizations" required>
  <option value="">Выберите организацию</option>';
  foreach($organizations as $org) {
    $selected = ($org['id'] == $id_organizations) ? 'selected' : '';
    $content .= '
    <option value="' . safeEcho($org['id']) . '" ' . $selected . '>
    ' . safeEcho($org['okopf'] ?? '') . ' "' . safeEcho($org['name'] ?? '') . '"</option>';
    }
$content .= '</select>';
$content .= '</div>';

// Поле Ввода Подразделение
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="id_department">Подразделение <span class="required"></span></label>';
$content .='
<select name="id_department" id="id_department" required>
  <option value="">Выберите отдел</option>';
  foreach($current_departments as $dept) {
    $selected = ($dept['id'] == $id_departments) ? 'selected' : '';
    $content .= '<option value="' . safeEcho($dept['id']) . '" ' . $selected . '>' . safeEcho($dept['name']) . '</option>';
  } 
$content .= '</select>';
$content .= '</div>';

// Поле Ввода Должность
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="position">Должность <span class="required"></span></label>';
$content .='<input type="text" name="position" id="position" value="' . safeEcho($position ?? '') . '" placeholder="Должность" required>';
$content .= '</div>';

$content .= '</div>'; // Конец нижнего блока

// Кнопки действий
$content .= '<div class="form-actions">';
$content .='<button type="submit" name="action" class="save-button" value="save">Сохранить</button>';
$content .= '</div>';

$content .= '</div>'; // Конец form-container
$content .='</form>';

// Простой JavaScript для обновления отделов при смене организации
$content .= '
<script>
function loadDepartments(orgId) {
    const depSelect = document.getElementById("id_department");
    
    if (!orgId) {
        depSelect.innerHTML = \'<option value="">Сначала выберите организацию</option>\';
        return;
    }
    
    fetch("' . $base_path . 'scripts/get_departments/get_departments.php?id_organizations=" + orgId)
        .then(response => response.json())
        .then(data => {
            depSelect.innerHTML = \'<option value="">Выберите отдел</option>\';
            if (Array.isArray(data) && data.length > 0) {
                data.forEach(dept => {
                    const option = document.createElement("option");
                    option.value = dept.id;
                    option.textContent = dept.name;
                    depSelect.appendChild(option);
                });
            } else {
                depSelect.innerHTML = \'<option value="">Отделы не найдены</option>\';
            }
        })
        .catch(error => {
            console.error("Ошибка загрузки отделов:", error);
            depSelect.innerHTML = \'<option value="">Ошибка загрузки</option>\';
        });
}

document.getElementById("id_organizations").addEventListener("change", function() {
    loadDepartments(this.value);
});
</script>';

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php';
?>