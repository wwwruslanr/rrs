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

// Кнопка закрытия формы, возвращает на страницу view_organizations.php
$add_edit_close_btn = $base_path . 'pages/view_organizations.php';

// add_organizations.php
$pageTitle = "Добавление новой организации"; // Динамическое название страницы

//Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? ''; // 'Администратор', 'Специалист'
// Проверка прав доступа
if (!in_array($user_role, ['Администратор', 'Специалист'])) {
  header("Location: {$base_path}pages/view_organizations.php");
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

// Функции валидации
function validateInn($inn) {
  // ИНН для юридических лиц - 10 цифр, для ИП - 12 цифр
  return preg_match('/^\d{10}(\d{2})?$/', $inn) === 1;
}

function validateKpp($kpp) {
  // КПП должен состоять из 9 цифр
  return preg_match('/^\d{9}$/', $kpp) === 1;
}

function validateOgrn($ogrn) {
  // ОГРН для юр. лиц - 13 цифр, для ИП - 15 цифр
  return preg_match('/^\d{13}(\d{2})?$/', $ogrn) === 1;
}

function validatePaymentAccount($account) {
  // Расчетный счет - 20 цифр
  return preg_match('/^\d{20}$/', $account) === 1;
}

function validateMailIndex($index) {
  // Почтовый индекс - 6 цифр
  return preg_match('/^\d{6}$/', $index) === 1;
}

// Массив для хранения ошибок
$errors = [];

if ($user_role === 'Администратор' || $user_role === 'Специалист'): 
  // Обработка Сохранения организации
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['action'] === 'add_organization') {
      // Получение данных из формы
      $name = $_POST['name'];
      $address = $_POST['address'];
      $inn = $_POST['inn'];
      $kpp = $_POST['kpp'];
      $payment_account = $_POST['payment_account'];
      $ogrn = $_POST['ogrn'];
      $mail_index = $_POST['mail_index'];
      $okopf = $_POST['okopf'];
              
      // Валидация обязательных полей
      if (empty($name)) {
        $errors[] = "Название организации обязательно для заполнения";
      }
              
      if (empty($address)) {
        $errors[] = "Адрес обязателен для заполнения";
      }
              
      if (empty($inn)) {
        $errors[] = "ИНН обязателен для заполнения";
      } elseif (!validateInn($inn)) {
          $errors[] = "Неверный формат ИНН. Должен быть 10 или 12 цифр";
      }
              
      if (empty($mail_index)) {
        $errors[] = "Почтовый индекс обязателен для заполнения";
      } elseif (!validateMailIndex($mail_index)) {
          $errors[] = "Неверный формат почтового индекса. Должен быть 6 цифр";
      }
              
      // Валидация необязательных полей, если они заполнены
      if (empty($kpp)) {
        $errors[] = "КПП обязателен для заполнения";
      } elseif (!validateKpp($kpp)) {
          $errors[] = "Неверный формат КПП. Должен быть 9 цифр";
      }
              
      if (empty($ogrn)) {
        $errors[] = "ОГРН обязателен для заполнения";
      } elseif (!validateOgrn($ogrn)) {
          $errors[] = "Неверный формат ОГРН. Должен быть 13 или 15 цифр";
      }
              
      if (!empty($payment_account) && !validatePaymentAccount($payment_account)) {
        $errors[] = "Неверный формат расчетного счета. Должен быть 20 цифр";
      }

      // Если нет ошибок, сохраняем данные
      if (empty($errors)) {
        try {
          $add_organization_stmt = $pdo->prepare("INSERT INTO organizations (
            name, address, inn, kpp, payment_account, ogrn, mail_index, okopf) VALUES (
            :name, :address, :inn, :kpp, :payment_account, :ogrn, :mail_index, :okopf)"
          );

          $add_organization_stmt->execute([
            ':name' => $name,
            ':address' => $address,
            ':inn' => $inn,
            ':kpp' => $kpp,
            ':payment_account' => $payment_account,
            ':ogrn' => $ogrn,
            ':mail_index' => $mail_index,
            ':okopf' => $okopf
          ]);

          // Перенаправление к списку организаций
          header("Location: {$base_path}pages/view_organizations.php");
        } catch (PDOException $e) {
          $errors[] = "Ошибка при обновлении организации: " . $e->getMessage();
        }
      }
    }
  }
endif;
?>

<?php
if ($user_role === "Администратор" || $user_role === "Специалист"):

// Форма для добавления новой организации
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

// Левый блок - основная информация
$content .= '<div class="form-section-title">Основная информация</div>';

// Поле Выбора ОКОПФ
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="okopf">ОКОПФ <span class="required"></span></label>';
$content .='
<select name="okopf" id="okopf" required>
  <option value="" disabled selected>Выберите Организационно-правовую форму</option>
  <option value="ООО"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'ООО' ? ' selected' : '') . '>Общества с ограниченной ответственностью (ООО)</option>
  <option value="АО"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'АО' ? ' selected' : '') . '>Непубличные акционерные общества (АО)</option>
  <option value="ПАО"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'ПАО' ? ' selected' : '') . '>Публичные акционерные общества (ПАО)</option>
  <option value="ИП"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'ИП' ? ' selected' : '') . '>Индивидуальные предприниматели (ИП)</option>
  <option value="УП"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'УП' ? ' selected' : '') . '>Унитарные предприятия (УП)</option>
  <option value="МУП"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'МУП' ? ' selected' : '') . '>Муниципальные унитарные предприятия (МУП)</option>
  <option value="ГСК"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'ГСК' ? ' selected' : '') . '>Гаражные и гаражно-строительные кооперативы (ГСК)</option>
  <option value="ЖСК"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'ЖСК' ? ' selected' : '') . '>Жилищные или жилищно-строительные кооперативы (ЖСК)</option>
  <option value="ЧУ"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'ЧУ' ? ' selected' : '') . '>Частные учреждения (ЧУ)</option>
  <option value="НП"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'НП' ? ' selected' : '') . '>Некоммерческие партнерства (НП)</option>
  <option value="СПСК"' . (isset($_POST['okopf']) && $_POST['okopf'] === 'СПСК' ? ' selected' : '') . '>Сельскохозяйственные потребительские снабженческие кооперативы (СПСК)</option>
</select>';
$content .= '</div>';

// Поле Выбора Организации
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="name">Название организации <span class="required"></span></label>';
$content .='<input type="text" name="name" id="name" value="' . safeEcho($name ?? '') . '" placeholder="Название организации" oninput="event.target.value = event.target.value.toUpperCase();" required>';
$content .= '</div>';

// Поле Выбора Адреса
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="address">Адрес <span class="required"></span></label>';
$content .='<input type="text" name="address" id="address" value="' . safeEcho($address ?? '') . '" placeholder="Адрес" oninput="event.target.value = event.target.value.charAt(0).toUpperCase() + event.target.value.slice(1).toLowerCase();" required>';
$content .= '</div>';

$content .= '</div>'; // Конец левого блока

$content .= '<div class="form-column">';

// Правый блок - реквизиты организации
$content .= '<div class="form-section-title">Реквизиты организации</div>';

// Поле Выбора ИНН
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="inn">ИНН <span class="required"></span></label>';
$content .='<input type="text" name="inn" id="inn" value="' . safeEcho($inn ?? '') . '" placeholder="ИНН" required>';
$content .= '</div>';

// Поле Выбора КПП
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="kpp">КПП <span class="required"></span></label>';
$content .='<input type="text" name="kpp" id="kpp" value="' . safeEcho($kpp ?? '') . '" placeholder="КПП" required>';
$content .= '</div>';

// Поле Выбора ОГРН
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="ogrn">ОГРН <span class="required"></span></label>';
$content.='<input type="text" name="ogrn" id="ogrn" value="' . safeEcho($ogrn ?? '') . '" placeholder="ОГРН" required>';
$content .= '</div>';

// Поле Выбора Расчетный счет
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="payment_account">Расчетный счет </label>';
$content .='<input type="text" name="payment_account" id="payment_account" value="' . safeEcho($payment_account ?? '') . '" placeholder="Расчетный счет">';
$content .= '</div>';

// Поле Выбора Почтовый индекс
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="mail_index">Почтовый индекс <span class="required"></span></label>';
$content .='<input type="text" name="mail_index" id="mail_index" value="' . safeEcho($mail_index ?? '') . '" placeholder="Почтовый индекс" required>';
$content .= '</div>';

$content .= '</div>'; // Конец правого блока
$content .= '</div>'; // Конец верхнего блока

// Кнопки действий
$content .= '<div class="form-actions">
  <button type="submit" name="action" class="save-button" value="add_organization">Добавить организацию</button>';
$content .= '</div>';

$content .= '</div>'; // Конец form-container
$content .= '</form>';
endif;

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php'; // Подключаем общий шаблон
?>