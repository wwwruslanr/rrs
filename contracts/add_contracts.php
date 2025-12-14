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

// Кнопка закрытия формы, возвращает на страницу view_contracts.php
$add_edit_close_btn = $base_path . 'pages/view_contracts.php';

// add_contracts.php
$pageTitle = "Добавление нового договора";

//Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? '';
if (!in_array($user_role, ['Администратор', 'Специалист'])) {
  header("Location: {$base_path}pages/view_contracts.php");
  exit();
}

if (empty($user_role)) {
  header("Location: {$base_path}index.php");
  exit();
} elseif ($user_role === 'Новый') {
  header("Location: {$base_path}pages/view_profile.php");
  exit();
}

// Массив для хранения ошибок
$errors = [];

// Получаем список организаций для выпадающего списка
$organizations = [];
$stmt = $pdo->query("SELECT id, name, inn FROM organizations ORDER BY name ASC");
$organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Обработка отправки формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if ($_POST['add_contract'] === 'add_contracts') {
    $contract_number = trim($_POST['contract_number'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $contract_value = $_POST['contract_value'] ?? '';
    $id_organizations = $_POST['id_organizations'] ?? '';

    // Валидация
    $errors = [];
    if (empty($contract_number)) {
      $errors[] = "Номер договора обязателен для заполнения";
    }
    if (empty($id_organizations)) {
      $errors[] = "Необходимо выбрать организацию";
    }
    if (empty($start_date)) {
      $errors[] = "Дата начала обязательна для заполнения";
    }
    if (empty($end_date)) {
      $errors[] = "Дата окончания обязательна для заполнения";
    }
    if (!empty($start_date) && !empty($end_date) && strtotime($start_date) > strtotime($end_date)) {
      $errors[] = "Дата начала не может быть позже даты окончания";
    }
    if (!empty($contract_value) && !is_numeric($contract_value)) {
      $errors[] = "Сумма договора должна быть числом";
    }

    // Проверка уникальности номера договора
    $stmt = $pdo->prepare("SELECT id FROM contracts WHERE contract_number = :contract_number");
    $stmt->bindParam(':contract_number', $contract_number, PDO::PARAM_STR);
    $stmt->execute();
    if ($stmt->fetch()) {
      $errors[] = "Договор с таким номером уже существует";
    }

    // Если нет ошибок, добавляем запись
    if (empty($errors)) {
      try {
        $sql = "INSERT INTO contracts (contract_number, start_date, end_date, contract_value, id_organizations) 
                VALUES (:contract_number, :start_date, :end_date, :contract_value, :id_organizations)";
                
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':contract_number', $contract_number, PDO::PARAM_STR);
        $stmt->bindParam(':start_date', $start_date, PDO::PARAM_STR);
        $stmt->bindParam(':end_date', $end_date, PDO::PARAM_STR);
        $stmt->bindParam(':contract_value', $contract_value, PDO::PARAM_STR);
        $stmt->bindParam(':id_organizations', $id_organizations, PDO::PARAM_STR);
                
        if ($stmt->execute()) {
          $_SESSION['success_message'] = "Договор успешно добавлен";
          header("Location: {$base_path}pages/view_contracts.php");
          exit();
        } else {
            $errors[] = "Ошибка при добавлении договора";
          }
      } catch (PDOException $e) {
          $errors[] = "Ошибка базы данных: " . $e->getMessage();
        }
    }
  }
}

// Сохраняем данные формы в сессии для повторного заполнения
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($errors)) {
    $_SESSION['form_data'] = [
        'contract_number' => $contract_number,
        'organization_name' => $_POST['organization_name'] ?? '',
        'id_organizations' => $id_organizations,
        'start_date' => $start_date,
        'end_date' => $end_date,
        'contract_value' => $contract_value
    ];
}

// Получаем сохраненные данные из сессии или используем пустые значения
$form_data = $_SESSION['form_data'] ?? [];
unset($_SESSION['form_data']);

if ($user_role === "Администратор" || $user_role === "Специалист"):

// Форма для добавления нового договора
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

// Поле Ввода Номера Договора
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="contract_number">Номер договора <span class="required"></span></label>';
$content .= '<input type="text" id="contract_number" name="contract_number" value="' . safeEcho($form_data['contract_number'] ?? $_POST['contract_number'] ?? '') . '" placeholder="Введите номер договора" required>';
$content .= '</div>';

// Поле Выбора Организации    
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="organization">Организация <span class="required"></span></label>';
$content .= '<input type="text" id="organization" name="organization_name" value="' . safeEcho($form_data['organization_name'] ?? $_POST['organization_name'] ?? '') . '" placeholder="Введите название организации" required>';
$content .= '<ul class="ul_suggestions" id="suggestions">';
foreach ($organizations as $org) {
  $content .= '<li li_js_03_organization_id="' . safeEcho($org['id']) . '" data-inn="' . safeEcho($org['inn'] ?? '') . '">' . safeEcho($org['name']) . '</li>';
}
$content .= '</ul>';
$organization_id_value = $form_data['id_organizations'] ?? $_POST['id_organizations'] ?? '';
$content .= '<input type="hidden" name="id_organizations" id="organization_id_hide" value="'. safeEcho($organization_id_value) . '" readonly>';
$content .= '</div>';

$content .= '</div>'; // Конец левого блока

$content .= '<div class="form-column">';

// Правый блок - даты и сумма
$content .= '<div class="form-section-title">Срок действия и стоимость</div>';

// Поле даты начала
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="start_date">Дата начала <span class="required"></span></label>';
$content .= '<input type="date" id="start_date" name="start_date" value="' . safeEcho($form_data['start_date'] ?? $_POST['start_date'] ?? '') . '" required>';
$content .= '</div>';

// Поле даты окончания
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="end_date">Дата окончания <span class="required"></span></label>';
$content .= '<input type="date" id="end_date" name="end_date" value="' . safeEcho($form_data['end_date'] ?? $_POST['end_date'] ?? '') . '" required>';
$content .= '</div>';

// Поле Ввода Суммы Договора
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="contract_value">Сумма договора <span class="required"></span></label>';
$content .= '<input type="number" id="contract_value" name="contract_value" step="0.01" min="0" value="' . safeEcho($form_data['contract_value'] ?? $_POST['contract_value'] ?? '') . '" placeholder="0.00" required>';
$content .= '</div>';

$content .= '</div>'; // Конец правого блока
$content .= '</div>'; // Конец верхнего блока

$content .= '<div class="form-actions">';
$content .= '<button type="submit" name="add_contract" class="save-button" value="add_contracts">Добавить договор</button>';
$content .= '</div></form>';
endif;

// JavaScript для автодополнения организаций
$content .= '<script>
document.addEventListener("DOMContentLoaded", function() {
    const organizationInput = document.getElementById("organization");
    const suggestions = document.getElementById("suggestions");
    const organizationIdInput = document.getElementById("organization_id_hide");

    // Показ/скрытие списка предложений
    organizationInput.addEventListener("focus", function() {
        suggestions.classList.add("active");
    });

    organizationInput.addEventListener("input", function() {
        const searchText = this.value.toLowerCase();
        const items = suggestions.querySelectorAll("li");
        let hasVisibleItems = false;

        items.forEach(item => {
            const text = item.textContent.toLowerCase();
            if (text.includes(searchText)) {
                item.style.display = "block";
                hasVisibleItems = true;
            } else {
                item.style.display = "none";
            }
        });

        if (hasVisibleItems && searchText.length > 0) {
            suggestions.classList.add("active");
        } else {
            suggestions.classList.remove("active");
        }
    });

    // Выбор организации из списка
    document.addEventListener("click", function(e) {
        if (e.target.hasAttribute("li_js_03_organization_id")) {
            const organizationId = e.target.getAttribute("li_js_03_organization_id");
            const organizationName = e.target.textContent;
            const inn = e.target.getAttribute("data-inn");
            
            // Заполняем поле организации
            organizationInput.value = organizationName;
            // Сохраняем ID в скрытое поле
            organizationIdInput.value = organizationId;
            // Скрываем список предложений
            suggestions.classList.remove("active");
            
            // Можно добавить отображение ИНН если нужно
            if (inn) {
                console.log("ИНН организации:", inn);
            }
        }
    });

    // Скрытие списка при клике вне поля
    document.addEventListener("click", function(e) {
        if (!organizationInput.contains(e.target) && !suggestions.contains(e.target)) {
            suggestions.classList.remove("active");
        }
    });

    // Восстанавливаем выбранную организацию при загрузке страницы
    const savedOrganizationId = "' . safeEcho($organization_id_value) . '";
    if (savedOrganizationId) {
        const organizationItem = document.querySelector(\'[li_js_03_organization_id="\' + savedOrganizationId + \'"]\');
        if (organizationItem) {
            const organizationName = organizationItem.textContent;
            organizationInput.value = organizationName;
        }
    }

    // Валидация дат
    const startDateInput = document.getElementById("start_date");
    const endDateInput = document.getElementById("end_date");

    function validateDates() {
        const startDate = new Date(startDateInput.value);
        const endDate = new Date(endDateInput.value);
        
        if (startDate && endDate && startDate > endDate) {
            endDateInput.setCustomValidity("Дата окончания не может быть раньше даты начала");
        } else {
            endDateInput.setCustomValidity("");
        }
    }

    startDateInput.addEventListener("change", validateDates);
    endDateInput.addEventListener("change", validateDates);
});
</script>';

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php';
?>