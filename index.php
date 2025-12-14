<?php
// Показ ошибок
ini_set("error_reporting", E_ALL);
ini_set("display_errors", 1);
ini_set("display_startup_errors", 1);

include_once __DIR__ . DIRECTORY_SEPARATOR . 'config/db.php'; // Подключение БД
include_once __DIR__ . DIRECTORY_SEPARATOR . 'config/function.php'; // Подключение функций
session_start(); // Запуск сессии

// Проверяем, был ли тайм-аут сессии
$timeoutMessage = '';
if (isset($_GET['timeout']) && $_GET['timeout'] == 1) {
  $timeoutMessage = '<div class="error-message">Ваша сессия истекла из-за бездействия. Пожалуйста, войдите снова.</div>';
}

// Проверяем, установлены ли сессионные переменные
if (isset($_SESSION['user_id']) && isset($_SESSION['login']) && isset($_SESSION['role'])) {
  if ($_SESSION['role'] === 'Новый') {
    // Перенаправляем на страницу "Профиль"
    header("Location: pages/view_profile.php");
    exit();
  } else
      // Перенаправляем на страницу "Заявки"
      header("Location: pages/view_tickets.php");
      exit();
}
// Переменные для ошибок
$login_error = '';
$register_error = '';
$organizations_error = '';
$departments_error = '';
$register_success = '';

// Получаем список организаций для формы регистрации
$organizations = [];
try {
  $stmt = $pdo->query("SELECT id, name FROM organizations ORDER BY name");
  $organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $organizations_error = "Ошибка при получение организаций: " . $e->getMessage();
}

// Получаем список отделов для формы регистрации
$departments = [];
try {
  $stmt = $pdo->query("SELECT id, name FROM departments ORDER BY name");
  $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $departments_error = "Ошибка при получение отделов: " . $e->getMessage();
}

// Обработка входа
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
  $login = $_POST['login'];
  $password = $_POST['password'];

  // Получаем данные пользователя из БД по логину
  $stmt = $pdo->prepare("SELECT
  u.id,
  u.login,
  u.role,
  u.salt,
  u.id_employees,
  u.password,
  u.status,
  e.last_name,
  e.first_name,
  e.middle_name FROM users u
  JOIN employees e ON u.id_employees = e.id
  WHERE u.login = :login");
  $stmt->execute(['login' => $login]);
  $user = $stmt->fetch(PDO::FETCH_ASSOC);

  if ($user) {
    // Проверяем статус пользователя
    if ($user['status'] === 'Декретный отпуск') {
      $login_error = "Доступ запрещен. Пользователь находится в декретном отпуске.";
    } elseif ($user['status'] === 'Уволен') {
      $login_error = "Доступ запрещен. Пользователь уволен.";
    } elseif (password_verify($password . $user['salt'], $user['password'])) {
      // Успешная авторизация
      $_SESSION['user_id'] = $user['id'];
      $_SESSION['login'] = $user['login'];
      $_SESSION['role'] = $user['role'];
      $_SESSION['id_employees'] = $user['id_employees'];
      $_SESSION['employee_name'] = $user['last_name'] . ' ' . $user['first_name'] . ' ' . $user['middle_name'];
      $_SESSION['status'] = $user['status'];
      
      // Проверка пользователя на нового пользователя
      if ($user['role'] === 'Новый') {
        // Перенаправляем на страницу "Профиль"
        header('Location: pages/view_profile.php');
        exit();
      } else { 
        // Перенаправляем на страницу "Профиль"
        header('Location: pages/view_tickets.php'); 
        exit(); 
      }
    } else {
      $login_error = "Неверная Почта или Пароль.";
    } 
  } else {
    $login_error = "Неверная Почта или Пароль.";
  }
}

// Обработка регистрации
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] === 'register') {
  // Получаем данные
  $last_name = $_POST['last_name']; //Фамилия
  $first_name = $_POST['first_name']; //Имя
  $middle_name = $_POST['middle_name']; //Отчество
  $email = $_POST['email']; //Почта (логин)
  $password = $_POST['password']; //Пароль
  $id_organizations = $_POST['id_organizations']; // id организации
  $id_departments = $_POST['id_departments']; // id отдела
  $rw_role = "Новый"; // Роль задается "Новый"
  $rw_status = "Активный"; // Статус задается "Активный"

  // Валидация данных
  if (empty($last_name) || empty($first_name) || empty($email) || empty($password)) {
    $register_error = "Заполните обязательные поля.";
  } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $register_error = "Неверный формат почты.";
  } elseif (strlen($password) < 8) {
      $register_error = "Пароль должен содержать минимум 8 символов";
  } elseif (empty($id_organizations)) {
      $register_error = "Выберите организацию";
  } elseif (empty($id_departments)) {
      $departments_error = "Выберите отдел";
  } else {
      try{
        // Запускаем транзакцию
        $pdo->beginTransaction();

        // Проверяем существует ли уже пользователь с такой почтой
        $check_email = $pdo->prepare("SELECT id FROM employees WHERE email = :email");
        $check_email->execute(['email' => $email]);

        if ($check_email->fetch()) {
          $register_error = "Пользователь с такой почтой уже существует";
        } else {
          // Генерируем UUID для сотрудника
          $employee_id = bin2hex(random_bytes(16));
          $employee_id = substr($employee_id, 0, 8) . '-' . substr($employee_id, 8, 4) . '-4' . substr($employee_id, 12, 3) . '-' . 
                        substr('89ab', rand(0, 3), 1) . substr($employee_id, 15, 3) . '-' . substr($employee_id, 18, 12);

          // Вставка данных в таблицу "employees"
          $insert_employee = $pdo->prepare("INSERT INTO employees (
            id, last_name, first_name, middle_name, email, id_organizations, id_department) VALUES (
            :id, :last_name, :first_name, :middle_name, :email, :id_organizations, :id_department)");

          $insert_employee->execute([
            ':id' => $employee_id,
            ':last_name' => $last_name,
            ':first_name' => $first_name,
            ':middle_name' => $middle_name,
            ':email' => $email,
            ':id_organizations' => $id_organizations,
            ':id_department' => $id_departments
          ]);

          // Генерируем соль и хешируем пароль
          $salt = bin2hex(random_bytes(16));
          $hashed_password = password_hash($password . $salt, PASSWORD_DEFAULT);

          // Генерируем UUID для пользователя
          $user_id = bin2hex(random_bytes(16));
          $user_id = substr($user_id, 0, 8) . '-' . substr($user_id, 8, 4) . '-4' . substr($user_id, 12, 3) . '-' . 
                        substr('89ab', rand(0, 3), 1) . substr($user_id, 15, 3) . '-' . substr($user_id, 18, 12);
          
          // Вставка данных в таблицу "users"
          $insert_user = $pdo->prepare("INSERT INTO users (
            id, login, password, salt, role, status, id_employees) VALUES (
            :id, :login, :password, :salt, :role, :status, :id_employees)");

          $insert_user->execute([
            ':id' => $user_id,
            ':login' => $email,
            ':password' => $hashed_password,
            ':salt' => $salt,
            ':role' => $rw_role,
            ':status' => $rw_status,
            ':id_employees' => $employee_id
          ]);

          // Конец транзакции
          $pdo->commit();

          $register_success = "Пользователь зарегистрирован.";
        }
      } catch(PDOException $e) {
        // Откатываем транзакцию в случае ошибки
        $pdo->rollBack();
        $register_error = "Ошибка при регистрации: " . $e->getMessage();
      }
  }
}

$ver = "Версия: 0.4.0";
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Авторизация - Разумные Решения</title>
  <link rel="icon" type="image/x-icon" href="images/logo.png">
  <link rel="stylesheet" href="css/auth.css">
  <link rel="stylesheet" href="css/all.min.css"> <!--Подключение css файла-->
  <script src="<?php echo $base_path; ?>scripts/jquery/jquery-3.7.1.min.js"></script> <!--Подключение jQuery файла-->
</head>
<body>
<div class="pagewrap">
  <!-- Шапка сайта -->
  <header id="header">
    <a class="logo-name">
      <img src="images/logo.png" alt="Логотип" id="logo">
      <p id="text">Разумные Решения Поддержка</p>
    </a>
  </header>

  <div class="login-box">
    <!-- Форма авторизации -->
    <?php echo $timeoutMessage; ?>
    <div class="login-container">
      <div class="form-title">
        <h2>Авторизация</h2>
      </div>
      
      <?php if (!empty($login_error)): ?>
        <div class="error-message">
          <span class="error-icon"><i class="fas fa-exclamation-triangle"></i></span>
          <?php echo $login_error; ?>
        </div>
      <?php endif; ?>

      <form method="POST" class="sign-box">
        <input type="hidden" name="action" value="login">

        <div class="user-box">
          <input type="email" name="login" required value="<?php echo isset($_POST['login']) ? safeEcho($_POST['login']) : ''; ?>">
          <label class="box-login"><i class="fas fa-envelope"></i> Электронная почта</label>
          <div class="input-line"></div>
        </div>

        <div class="user-box">
          <input type="password" name="password" id="pass" required>
          <label class="box-login"><i class="fas fa-unlock-alt"></i> Пароль</label>
          <div class="input-line"></div>
          <a href="#" class="password-control" onclick="return show_hide_password(this)"></a>
        </div>

        <button type="submit" name="signin" class="auth-button">
          <span class="button-text">Войти в систему</span>
          <span class="button-arrow">→</span>
        </button>

        <div class="form-footer">
          <div class="contact-info">
            <div class="phone-icon"><i class="fas fa-phone"></i></div>
            <div>
              <div class="contact-label">Диспетчерская служба: <span class="contact-phone">49-77-88</span></div>
            </div>
          </div>
          
          <div class="switch-form">
            <div class="check_toggle" id="check_toggle" onclick="showRegisterForm()">
              <span>Нет аккаунта?</span>
              <span class="switch-link">Зарегистрироваться</span>
            </div>
          </div>

          <div class="ver"><?php echo "$ver"; ?></div>
        </div>
      </form>
    </div>

    <!-- Форма регистрации -->
    <div class="register-container">
      <div class="form-title">
        <h2>Регистрация</h2>
        <p class="welcome-text">Создайте новый аккаунт для доступа к системе</p>
      </div>

      <?php if (!empty($register_error)): ?>
        <div class="error-message">
          <span class="error-icon"><i class="fas fa-exclamation-triangle"></i></span>
          <?php echo $register_error; ?>
        </div>
      <?php endif; ?>
        
      <?php if (!empty($register_success)): ?>
        <div class="success-message">
          <span class="success-icon"><i class="fas fa-check"></i></span>
          <?php echo $register_success; ?>
        </div>
      <?php endif; ?>

      <form method="POST" class="register-box" onsubmit=" return check_password()">
        <input type="hidden" name="action" value="register">

        <div class="form-row">
          <div class="user-box">
            <input type="text" name="last_name" autocomplete="off" required oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" value="<?php echo isset($_POST['last_name']) ? safeEcho($_POST['last_name']) : ''; ?>">
            <label class="box-login"><i class="fas fa-user"></i> Фамилия</label>
            <div class="input-line"></div>
          </div>

          <div class="user-box">
            <input type="text" name="first_name" autocomplete="off" required oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" value="<?php echo isset($_POST['first_name']) ? safeEcho($_POST['first_name']) : ''; ?>">
            <label class="box-login"><i class="fas fa-user"></i> Имя</label>
            <div class="input-line"></div>
          </div>
        </div>

        <div class="user-box">
          <input type="text" name="middle_name" autocomplete="off" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" value="<?php echo isset($_POST['middle_name']) ? safeEcho($_POST['middle_name']) : ''; ?>">
          <label class="box-login <?php echo (!empty($_POST['middle_name'])) ? 'active' : ''; ?>"><i class="fas fa-user"></i> Отчество (при наличии)</label>
          <div class="input-line"></div>
        </div>

        <div class="user-box">
          <input type="email" name="email" autocomplete="off" oninput="event.target.value = event.target.value.toLowerCase();" required value="<?php echo isset($_POST['email']) ? safeEcho($_POST['email']) : ''; ?>">
          <label class="box-login"><i class="fas fa-envelope"></i> Электронная почта</label>
          <div class="input-line"></div>
        </div>

        <div class="form-row">
          <div class="user-box select-box">
            <label class="select-label"><i class="fas fa-bank"></i> Организация</label>
            <select name="id_organizations" id="id_organizations" required>
              <option value="">Выберите организацию</option>
              <?php foreach ($organizations as $org): ?>
              <option value="<?php echo safeEcho($org['id']); ?>">
                <?php echo safeEcho($org['name']); ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="user-box select-box">
            <label class="select-label"><i class="fas fa-sitemap"></i> Отдел</label>
            <select name="id_departments" id="id_departments" required>
              <option value="">Выберите отдел</option>
            </select>
          </div>
        </div>

        <div class="user-box">
          <input type="password" name="password" id="pass1" autocomplete="off" required>
          <label class="box-login"><i class="fas fa-unlock-alt"></i> Пароль</label>
          <div class="input-line"></div>
          <a href="#" class="password-control" onclick="return show_hide_password2(this)"></a>
        </div>

        <div class="user-box">
          <input type="password" id="pass2" autocomplete="off" required>
          <label class="box-login"><i class="fas fa-unlock-alt"></i> Подтверждение пароля</label>
          <div class="input-line"></div>
          <a href="#" class="password-control" onclick="return show_hide_password3(this)"></a>
        </div>

        <button type="submit" name="register" class="auth-button">
          <span class="button-text">Зарегистрироваться</span>
          <span class="button-arrow">→</span>
        </button>

        <div class="form-footer">
          <div class="switch-form">
            <div class="check_reg" onclick="showLoginForm()">
              <label for="tab-1" class="check_toggle">
                <span>Уже есть аккаунт?</span>
                <span class="switch-link">Войти в систему</span>
              </label>
            </div>
          </div>
          <div class="ver"><?php echo "$ver"; ?></div>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// Ваши оригинальные JavaScript функции остаются без изменений
function showRegisterForm() {
    document.querySelector('.login-container').style.display = 'none';
    document.querySelector('.register-container').style.display = 'block';
}
function showLoginForm() {
    document.querySelector('.register-container').style.display = 'none';
    document.querySelector('.login-container').style.display = 'block';
}

function show_hide_password(target) {
	var input = document.getElementById('pass');
	if (input.getAttribute('type') == 'password') {
		target.classList.add('view');
		input.setAttribute('type', 'text');
	} else {
		target.classList.remove('view');
		input.setAttribute('type', 'password');
	}
	return false;
}

function show_hide_password2(target) {
	var input2 = document.getElementById('pass1');
	if (input2.getAttribute('type') == 'password') {
		target.classList.add('view');
		input2.setAttribute('type', 'text');
	} else {
		target.classList.remove('view');
		input2.setAttribute('type', 'password');
	}
	return false;
}

function show_hide_password3(target) {
	var input3 = document.getElementById('pass2');
	if (input3.getAttribute('type') == 'password') {
		target.classList.add('view');
		input3.setAttribute('type', 'text');
	} else {
		target.classList.remove('view');
		input3.setAttribute('type', 'password');
	}
	return false;
}

function check_password() {
  var pass1 = document.getElementById('pass1');
  var pass2 = document.getElementById('pass2');
  if(pass1.value === pass2.value) {
    return true;
  }
  else {
    alert('Пароли не совпадают');
    return false;
  }
}

// AJAX-запрос для получения отделов
document.getElementById('id_organizations').addEventListener('change', function() {
  const orgId = this.value;
    
  fetch('scripts/get_departments/get_departments.php?id_organizations=' + orgId)
    .then(response => response.json())
    .then(data => {
      const departmentSelect = document.getElementById('id_departments');
      departmentSelect.innerHTML = '<option value="">Выберите отдел</option>';

      if (Array.isArray(data) && data.length > 0) {
        data.forEach(function(department) {
          const option = document.createElement('option');
          option.value = department.id;
          option.textContent = department.name;
          departmentSelect.appendChild(option);
        });
      } else {
        departmentSelect.innerHTML = '<option value="">Отделы не найдены</option>';
      }
    })
    .catch(error => {
      console.error('Ошибка загрузки отделов:', error);
      document.getElementById('id_departments').innerHTML = '<option value="">Ошибка загрузки</option>';
    });
});

// Автоматическое переключение форм после загрузки страницы
document.addEventListener('DOMContentLoaded', function() {
<?php if (!empty($register_error)): ?>
    showRegisterForm();
    <?php elseif (!empty($register_success)): ?>
    showLoginForm();
    <?php endif; ?>
});

// Функция для транслитерации кириллицы в латиницу
function transliterate(text) {
    const cyrillic = {
        'а':'a', 'б':'b', 'в':'v', 'г':'g', 'д':'d', 'е':'e', 'ё':'e', 'ж':'zh', 
        'з':'z', 'и':'i', 'й':'y', 'к':'k', 'л':'l', 'м':'m', 'н':'n', 'о':'o', 
        'п':'p', 'р':'r', 'с':'s', 'т':'t', 'у':'u', 'ф':'f', 'х':'kh', 'ц':'ts', 
        'ч':'ch', 'ш':'sh', 'щ':'shch', 'ы':'y', 'э':'e', 'ю':'yu', 'я':'ya',
        'А':'A', 'Б':'B', 'В':'V', 'Г':'G', 'Д':'D', 'Е':'E', 'Ё':'E', 'Ж':'Zh', 
        'З':'Z', 'И':'I', 'Й':'Y', 'К':'K', 'Л':'L', 'М':'M', 'Н':'N', 'О':'O', 
        'П':'P', 'Р':'R', 'С':'S', 'Т':'T', 'У':'U', 'Ф':'F', 'Х':'Kh', 'Ц':'Ts', 
        'Ч':'Ch', 'Ш':'Sh', 'Щ':'Shch', 'Ы':'Y', 'Э':'E', 'Ю':'Yu', 'Я':'Ya'
    };
    
    return text.split('').map(char => cyrillic[char] || char).join('');
}

// Функция для генерации email из ФИО
function generateEmailFromFIO() {
    const lastName = document.querySelector('input[name="last_name"]').value.trim();
    const firstName = document.querySelector('input[name="first_name"]').value.trim();
    const middleName = document.querySelector('input[name="middle_name"]').value.trim();
    const emailInput = document.querySelector('input[name="email"]');
    
    if (lastName && firstName) {
        // Транслитерируем фамилию и имя
        const transliteratedLastName = transliterate(lastName).toLowerCase();
        const firstInitial = transliterate(firstName.charAt(0)).toLowerCase();
        const middleInitial = middleName ? transliterate(middleName.charAt(0)).toLowerCase() : '';
        
        // Формируем email: фамилия + первая буква имени + первая буква отчества (если есть)
        let generatedEmail = transliteratedLastName;
        if (firstInitial) generatedEmail += firstInitial;
        if (middleInitial) generatedEmail += middleInitial;
        
        // Убираем все не-латинские символы и пробелы
        generatedEmail = generatedEmail.replace(/[^a-z0-9]/g, '');
        
        // Добавляем домен
        generatedEmail += '@mail.ru';
        
        emailInput.value = generatedEmail;
    }
}

// Добавляем обработчики событий на поля ФИО
document.addEventListener('DOMContentLoaded', function() {
    const lastNameInput = document.querySelector('input[name="last_name"]');
    const firstNameInput = document.querySelector('input[name="first_name"]');
    const middleNameInput = document.querySelector('input[name="middle_name"]');
    
    // Генерируем email при изменении любого из полей ФИО
    [lastNameInput, firstNameInput, middleNameInput].forEach(input => {
        input.addEventListener('input', function() {
            // Не генерируем email, если пользователь уже вручную редактировал поле email
            const emailInput = document.querySelector('input[name="email"]');
            if (!emailInput.dataset.manualEdit) {
                generateEmailFromFIO();
            }
        });
        
        input.addEventListener('blur', function() {
            generateEmailFromFIO();
        });
    });
    
    // Отмечаем, если пользователь вручную редактирует email
    const emailInput = document.querySelector('input[name="email"]');
    emailInput.addEventListener('input', function() {
        this.dataset.manualEdit = 'true';
    });
    
    // При загрузке страницы, если есть данные в полях ФИО, генерируем email
    if (lastNameInput.value || firstNameInput.value || middleNameInput.value) {
        generateEmailFromFIO();
    }
});

// Функция для управления состоянием всех полей ввода
function handleInputFields() {
    const inputs = document.querySelectorAll('.user-box input');
    
    inputs.forEach(input => {
        const label = input.parentElement.querySelector('.box-login');
        
        if (input.value.trim() !== '') {
            label.classList.add('active');
        } else {
            label.classList.remove('active');
        }
    });
}

// Добавляем обработчики событий для всех полей ввода
document.addEventListener('DOMContentLoaded', function() {
    const inputs = document.querySelectorAll('.user-box input');
    
    // Инициализация при загрузке страницы
    handleInputFields();
    
    // Обработчики для каждого поля
    inputs.forEach(input => {
        input.addEventListener('input', handleInputFields);
        input.addEventListener('blur', handleInputFields);
        input.addEventListener('focus', function() {
            this.parentElement.querySelector('.box-login').classList.add('active');
        });
    });
});
</script>
</body>
</html>