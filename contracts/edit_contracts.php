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

// edit_contracts.php
$pageTitle = "Редактирование договора";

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

// Получаем ID договора из POST или GET запроса
$contract_id = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
  $contract_id = $_POST['id'];
} elseif (isset($_GET['id'])) {
  $contract_id = $_GET['id'];
}

if (empty($contract_id)) {
  $_SESSION['error_message'] = "Не указан ID договора";
  header("Location: {$base_path}pages/view_contracts.php");
  exit();
}

// Получаем данные договора
try {
  $stmt = $pdo->prepare("
    SELECT c.*, o.name as organization_name, o.inn as organization_inn 
    FROM contracts c 
    LEFT JOIN organizations o ON c.id_organizations = o.id 
    WHERE c.id = :id
  ");
  $stmt->bindParam(':id', $contract_id, PDO::PARAM_STR);
  $stmt->execute();
  $contract = $stmt->fetch(PDO::FETCH_ASSOC);
    
  if (!$contract) {
    $_SESSION['error_message'] = "Договор не найден";
    header("Location: {$base_path}pages/view_contracts.php");
    exit();
  }
} catch (PDOException $e) {
    die("Ошибка выполнения запроса: " . $e->getMessage());
}

// Получаем список организаций для выпадающего списка
$organizations = [];
$stmt = $pdo->query("SELECT id, name, inn FROM organizations ORDER BY name ASC");
$organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Массив для хранения ошибок
$errors = [];

// Обработка сохранения формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if ($_POST['action'] === 'save') {
    $id = $_POST['id'];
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

    // Проверка уникальности номера договора (исключая текущий договор)
    $stmt = $pdo->prepare("SELECT id FROM contracts WHERE contract_number = :contract_number AND id != :id");
    $stmt->bindParam(':contract_number', $contract_number, PDO::PARAM_STR);
    $stmt->bindParam(':id', $id, PDO::PARAM_STR);
    $stmt->execute();
    if ($stmt->fetch()) {
      $errors[] = "Договор с таким номером уже существует";
    }

    // Если нет ошибок, обновляем запись
    if (empty($errors)) {
      try {
        $sql = "UPDATE contracts SET 
                contract_number = :contract_number, 
                start_date = :start_date, 
                end_date = :end_date, 
                contract_value = :contract_value, 
                id_organizations = :id_organizations,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = :id";

        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':contract_number', $contract_number, PDO::PARAM_STR);
        $stmt->bindParam(':start_date', $start_date, PDO::PARAM_STR);
        $stmt->bindParam(':end_date', $end_date, PDO::PARAM_STR);
        $stmt->bindParam(':contract_value', $contract_value, PDO::PARAM_STR);
        $stmt->bindParam(':id_organizations', $id_organizations, PDO::PARAM_STR);
        $stmt->bindParam(':id', $id, PDO::PARAM_STR);

        if ($stmt->execute()) {
          $_SESSION['success_message'] = "Договор успешно обновлен";
          header("Location: {$base_path}pages/view_contracts.php");
          exit();
        } else {
            $errors[] = "Ошибка при обновлении договора";
          }
      } catch (PDOException $e) {
          $errors[] = "Ошибка базы данных: " . $e->getMessage();
        }
    }
  } elseif ($_POST['action'] === 'delete') {
      try {
        // Проверяем, есть ли связанные сервисы с этим договором
        $check_sql = "SELECT COUNT(*) as count FROM service_organization_contracts WHERE id_contract = :contract_id";
        $stmt = $pdo->prepare($check_sql);
        $stmt->bindParam(':contract_id', $contract_id, PDO::PARAM_STR);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result['count'] > 0) {
          $errors[] = "Невозможно удалить договор, так как с ним связаны сервисы";
        } else {
            // Удаляем договор
            $delete_sql = "DELETE FROM contracts WHERE id = :id";
            $stmt = $pdo->prepare($delete_sql);
            $stmt->bindParam(':id', $contract_id, PDO::PARAM_STR);
            $stmt->execute();
                
            $_SESSION['success_message'] = "Договор успешно удален";
            header("Location: {$base_path}pages/view_contracts.php");
            exit();
          }
      } catch (PDOException $e) {
          $errors[] = "Ошибка при удалении договора: " . $e->getMessage();
        }
    }
}

// Формирование контента страницы
if ($user_role === "Администратор" || $user_role === "Специалист"):

// Форма для редактирования договора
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

// Поле ID договора
$content .= '<input type="hidden" name="id" value="' . (isset($contract['id']) ? $contract['id'] : '') . '" readonly>';

// Поле номера договора
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="contract_number">Номер договора <span class="required"></span></label>';
$content .= '<input type="text" id="contract_number" name="contract_number" value="' . safeEcho($_POST['contract_number'] ?? $contract['contract_number']) . '" placeholder="Введите номер договора" required>';
$content .= '</div>';

// Поле Выбора Организации    
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="organization">Организация <span class="required"></span></label>';
$content .= '<input type="text" id="organization" name="organization_name" value="' . safeEcho($contract['organization_name'] ?? '') . '" placeholder="Введите название организации" required>';
$content .= '<ul class="ul_suggestions" id="suggestions">';
foreach ($organizations as $org) {
  $content .= '<li li_js_03_organization_id="' . safeEcho($org['id']) . '">' . safeEcho($org['name']) . '</li>';
}
$content .= '</ul>';
$content .= '<input type="hidden" name="id_organizations" id="organization_id_hide" value="' . safeEcho($contract['id_organizations'] ?? '') . '" readonly>';
$content .= '</div>';

$content .= '</div>'; // Конец левого блока

$content .= '<div class="form-column">';

// Правый блок - даты и сумма
$content .= '<div class="form-section-title">Срок действия и стоимость</div>';

// Поле даты начала
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="start_date">Дата начала <span class="required"></span></label>';
$content .= '<input type="date" id="start_date" name="start_date" value="' . safeEcho($_POST['start_date'] ?? $contract['start_date']) . '" required>';
$content .= '</div>';

// Поле даты окончания
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="end_date">Дата окончания <span class="required"></span></label>';
$content .= '<input type="date" id="end_date" name="end_date" value="' . safeEcho($_POST['end_date'] ?? $contract['end_date']) . '" required>';
$content .= '</div>';

// Поле суммы договора
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="contract_value">Сумма договора <span class="required"></span></label>';
$content .= '<input type="number" id="contract_value" name="contract_value" step="0.01" min="0" value="' . safeEcho($_POST['contract_value'] ?? $contract['contract_value']) . '" placeholder="0.00" required>';
$content .= '</div>';

$content .= '</div>'; // Конец правого блока
$content .= '</div>'; // Конец верхнего блока

// Кнопки действий
$content .= '<div class="form-actions">';
$content .= '<button type="submit" name="action" class="save-button" value="save" onclick="return confirm(\'Введенные данные верны?\');">Сохранить изменения</button>';
if ($user_role === 'Администратор') {
  $content .= '<button type="submit" name="action" class="delete-button" value="delete" onclick="return confirm(\'Вы уверены, что хотите удалить этот договор?\');">Удалить договор</button>';
}
$content .= '</div>';
$content .= '</form>';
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
            
            // Заполняем поле организации
            organizationInput.value = organizationName;
            // Сохраняем ID в скрытое поле
            organizationIdInput.value = organizationId;
            // Скрываем список предложений
            suggestions.classList.remove("active");
        }
    });

    // Скрытие списка при клике вне поля
    document.addEventListener("click", function(e) {
        if (!organizationInput.contains(e.target) && !suggestions.contains(e.target)) {
            suggestions.classList.remove("active");
        }
    });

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