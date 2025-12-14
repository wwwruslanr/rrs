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

// edit_organizations.php
$pageTitle = "Редактирование организации"; // Динамическое название страницы 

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

function validateUuid($uuid) {
  // Валидация UUID v4
  return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid) === 1;
}

// Массив для хранения ошибок
$errors = [];

if ($user_role === 'Администратор' || $user_role === 'Специалист'): 
// Обработка Сохранения и удаления организации
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if ($_POST['action'] === 'save') {
    // Получаем и очищаем данные
    $id = trim($_POST['id']);
    $name = trim($_POST['name']);
    $address = trim($_POST['address']);
    $inn = trim($_POST['inn']);
    $kpp = trim($_POST['kpp']);
    $payment_account = trim($_POST['payment_account']);
    $ogrn = trim($_POST['ogrn']);
    $mail_index = trim($_POST['mail_index']);
    $okopf = trim($_POST['okopf']);

    // Валидация UUID
    if (!empty($id) && !validateUuid($id)) {
      $errors[] = "Неверный формат идентификатора организации";
    }
            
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
    if (!empty($kpp) && !validateKpp($kpp)) {
      $errors[] = "Неверный формат КПП. Должен быть 9 цифр";
    }
            
    if (!empty($ogrn) && !validateOgrn($ogrn)) {
      $errors[] = "Неверный формат ОГРН. Должен быть 13 или 15 цифр";
    }
            
    if (!empty($payment_account) && !validatePaymentAccount($payment_account)) {
      $errors[] = "Неверный формат расчетного счета. Должен быть 20 цифр";
    }

    // Если нет ошибок, сохраняем данные
    if (empty($errors)) {
      try {
        $update_stmt = $pdo->prepare("UPDATE organizations SET 
        name = :name, 
        address = :address, 
        inn = :inn, 
        kpp = :kpp, 
        payment_account = :payment_account, 
        ogrn = :ogrn, 
        mail_index = :mail_index, 
        okopf =:okopf WHERE id = :id");
    
        $update_stmt->execute([
        ':name' => $name,
        ':address' => $address,
        ':inn' => $inn,
        ':kpp' => $kpp,
        ':payment_account' => $payment_account,
        ':ogrn' => $ogrn,
        ':mail_index' => $mail_index,
        ':okopf' => $okopf,
        ':id' => $id
        ]);

        // Перенаправление к списку организаций
	      header("Location: {$base_path}/pages/view_organizations.php");
      } catch (PDOException $e) {
          $errors[] = "Ошибка при обновлении организации: " . $e->getMessage();
        }
    }
  } elseif ($_POST['action'] === 'delete') {
      $delete_id = trim($_POST['id'] ?? '');

      if (empty($delete_id)) {
        $errors[] = "Не указан идентификатор организации";
      } elseif (!validateUuid($delete_id)) {
          $errors[] = "Неверный формат идентификатора организации";
        } else {
          try {
            $delete_stmt = $pdo->prepare("DELETE FROM organizations WHERE id = :id");
            $delete_stmt->execute([':id' => $delete_id]);

            // Перенаправление к списку организаций
	          header("Location: {$base_path}pages/view_organizations.php");
          } catch (PDOException $e) {
              $errors[] = "Ошибка при удалении организации: " . $e->getMessage();
            }
        }
  }
}
endif;

// Обработка выбора организации
$selected_organization = [];
if (isset($_POST['id']) && !empty($_POST['id'])) {
  $selected_id = trim($_POST['id']);

  if (validateUuid($selected_id)) {
    try {
      $sql_select = "SELECT 
          id,
          name,
          address, 
          inn,
          kpp,
          payment_account,
          ogrn,
          mail_index,
          okopf
          FROM organizations 
          WHERE id = :id";
                
      $stmt = $pdo->prepare($sql_select);
      $stmt->bindParam(':id', $selected_id, PDO::PARAM_STR);
      $stmt->execute();
      $selected_organization = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $errors[] = "Ошибка при получении данных организации: " . $e->getMessage();
      }
  } else {
      $errors[] = "Неверный формат идентификатора организации";
    }
}

// Подготовка переменных для формы
$id = $selected_organization['id'] ?? '';
$name = $selected_organization['name'] ?? '';
$address = $selected_organization['address'] ?? '';
$inn = $selected_organization['inn'] ?? '';
$kpp = $selected_organization['kpp'] ?? '';
$payment_account = $selected_organization['payment_account'] ?? '';
$ogrn = $selected_organization['ogrn'] ?? '';
$mail_index = $selected_organization['mail_index'] ?? '';
$okopf = $selected_organization['okopf'] ?? '';

// Формирование контента страницы
if ($user_role === "Администратор" || $user_role === "Специалист"):

// Форма для редактирования организации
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

// Левый блок - основная информация
$content .= '<div class="form-section-title">Основная информация</div>';

// Список Выбора ОКОПФ
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="okopf">ОКОПФ <span class="required"></span></label>';
$content .='
<select name="okopf" id="okopf" required>
  <option value="" disabled hidden>Выберите Организационно-правовую форму</option>
  <option value="ООО"' . ($okopf === 'ООО' ? ' selected' : '') . '>Общества с ограниченной ответственностью</option>
  <option value="АО"' . ($okopf === 'АО' ? ' selected' : '') . '>Непубличные акционерные общества</option>
  <option value="ПАО"' . ($okopf === 'ПАО' ? ' selected' : '') . '>Публичные акционерные общества</option>
  <option value="ИП"' . ($okopf === 'ИП' ? ' selected' : '') . '>Индивидуальные предприниматели</option>
  <option value="УП"' . ($okopf === 'УП' ? ' selected' : '') . '>Унитарные предприятия</option>
  <option value="МУП"' . ($okopf === 'МУП' ? ' selected' : '') . '>Муниципальные унитарные предприятия</option>
  <option value="ГСК"' . ($okopf === 'ГСК' ? ' selected' : '') . '>Гаражные и гаражно-строительные кооперативы</option>
  <option value="ЖСК"' . ($okopf === 'ЖСК' ? ' selected' : '') . '>Жилищные или жилищно-строительные кооперативы</option>
  <option value="ЧУ"' . ($okopf === 'ЧУ' ? ' selected' : '') . '>Частные учреждения</option>
  <option value="НП"' . ($okopf === 'НП' ? ' selected' : '') . '>Некоммерческие партнерства</option>
  <option value="СПСК"' . ($okopf === 'СПСК' ? ' selected' : '') . '>Сельскохозяйственные потребительские снабженческие кооперативы</option>
</select>';
$content .= '</div>';

// Поле Выбора Организации
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="name">Название организации <span class="required"></span></label>';
$content .='<input type="text" name="name" id="name" value="' . safeEcho($name ?? '') . '" placeholder="Название организации" oninput="event.target.value = event.target.value.toUpperCase();" required>';
$content .= '</div>';

// Поле Выбора Адрес
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="address">Адрес <span class="required"></span></label>';
$content .='<input type="text" name="address" id="address" value="' . safeEcho($address ?? '') . '" placeholder="Адрес" required>';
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
$content .='<input type="text" name="ogrn" id="ogrn" value="' . safeEcho($ogrn ?? '') . '" placeholder="ОГРН" required>';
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
$content .= '<div class="form-actions">';
$content .= '<button type="submit" name="action" class="save-button" value="save">Сохранить</button>';
if ($user_role === 'Администратор') {
  $content .= '<button type="submit" name="action" class="delete-button" value="delete">Удалить</button>';
}
$content .= '</div>';

$content .= '</div>'; // Конец form-container
$content .= '</form>';
endif;

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php'; // Подключаем общий шаблон
?>