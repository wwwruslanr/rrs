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

// Кнопка закрытия формы, возвращает на страницу view_services.php
$add_edit_close_btn = $base_path . 'pages/view_services.php';

// edit_maintenance_services.php
$pageTitle = "Редактирование сервиса";

//Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? '';
if (!in_array($user_role, ['Администратор', 'Специалист'])) {
  header("Location: {$base_path}pages/view_services.php");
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

// Получаем ID сервиса из GET или POST запроса
$service_id = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['id'])) {
  $service_id = $_POST['id'];
} elseif (isset($_GET['id'])) {
    $service_id = $_GET['id'];
}

if (empty($service_id)) {
  header("Location: {$base_path}pages/view_services.php");
  exit();
}

// Получаем список сотрудников с отделами для выпадающего списка менеджера
$employees = [];
$stmt = $pdo->query("SELECT 
  e.id,
  e.last_name, 
  e.first_name, 
  e.middle_name, 
  e.id_department,
  d.name as department_name 
  FROM employees e 
  LEFT JOIN departments d ON e.id_department = d.id 
  ORDER BY e.last_name, e.first_name ASC
");
$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Получаем список организаций
$organizations = [];
$stmt = $pdo->query("SELECT id, name FROM organizations ORDER BY name ASC");
$organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Получаем текущие данные сервиса для редактирования
try {
  $select_stmt = $pdo->prepare("SELECT 
    ms.*,
    CONCAT(e.last_name, ' ', e.first_name, ' ', COALESCE(e.middle_name, '')) AS manager_name,
    d.name AS department_name
    FROM maintenance_service ms
    LEFT JOIN employees e ON ms.service_manager = e.id
    LEFT JOIN departments d ON ms.accompanied_unit = d.id
    WHERE ms.id = :id");
    $select_stmt->execute([':id' => $service_id]);
    $service = $select_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$service) {
    header("Location: {$base_path}pages/view_services.php");
    exit();
    }
} catch (PDOException $e) {
    die("Ошибка выполнения запроса: " . $e->getMessage());
}

// Получаем связанные организации и договоры
try {
  $contracts_stmt = $pdo->prepare("SELECT 
    soc.id_organization, 
    soc.id_contract,
    o.name as organization_name,
    c.contract_number
    FROM service_organization_contracts soc
    LEFT JOIN organizations o ON soc.id_organization = o.id
    LEFT JOIN contracts c ON soc.id_contract = c.id
    WHERE soc.id_service = :service_id
  ");
  $contracts_stmt->execute([':service_id' => $service_id]);
  $service_contracts = $contracts_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Ошибка выполнения запроса: " . $e->getMessage());
}

// Обработка отправки формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if ($_POST['action'] === 'save') {
    $id = $_POST['id'];
    $number = trim($_POST['number'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'pending';
    $service_manager = $_POST['client_employee_id'] ?? '';
    $payment_type = $_POST['payment_type'] ?? 'fact';
    $accompanied_unit = $_POST['accompanied_unit'] ?? '';
    $selected_organizations = $_POST['organizations'] ?? [];
    $selected_contracts = $_POST['contracts'] ?? [];

    // Валидация
    $errors = [];
    if (empty($number)) {
      $errors[] = "Номер сервиса обязателен для заполнения";
    }
    if (empty($name)) {
      $errors[] = "Название сервиса обязательно для заполнения";
    }
    if (empty($service_manager)) {
      $errors[] = "Необходимо выбрать менеджера";
    }

    // Проверка уникальности номера (исключая текущий сервис)
    $stmt = $pdo->prepare("SELECT id FROM maintenance_service WHERE number = :number AND id != :id");
    $stmt->bindParam(':number', $number, PDO::PARAM_STR);
    $stmt->bindParam(':id', $id, PDO::PARAM_STR);
    $stmt->execute();
    if ($stmt->fetch()) {
      $errors[] = "Сервис с таким номером уже существует";
    }

    // Если нет ошибок, обновляем запись
    if (empty($errors)) {
      try {
        $pdo->beginTransaction();
                
        // Обновляем сервис
        $sql = "UPDATE maintenance_service SET 
          number = :number, 
          name = :name, 
          description = :description, 
          status = :status, 
          service_manager = :service_manager, 
          payment_type = :payment_type,
          accompanied_unit = :accompanied_unit 
          WHERE id = :id";

          $stmt = $pdo->prepare($sql);
          $stmt->bindParam(':number', $number, PDO::PARAM_STR);
          $stmt->bindParam(':name', $name, PDO::PARAM_STR);
          $stmt->bindParam(':description', $description, PDO::PARAM_STR);
          $stmt->bindParam(':status', $status, PDO::PARAM_STR);
          $stmt->bindParam(':service_manager', $service_manager, PDO::PARAM_STR);
          $stmt->bindParam(':payment_type', $payment_type, PDO::PARAM_STR);
          $stmt->bindParam(':accompanied_unit', $accompanied_unit, PDO::PARAM_STR);
          $stmt->bindParam(':id', $id, PDO::PARAM_STR);
          $stmt->execute();

          // Удаляем старые связи с организациями и договорами
          $delete_sql = "DELETE FROM service_organization_contracts WHERE id_service = :id_service";
          $stmt = $pdo->prepare($delete_sql);
          $stmt->bindParam(':id_service', $id, PDO::PARAM_STR);
          $stmt->execute();

          // Добавляем новые связи с организациями и договорами
          if (!empty($selected_organizations) && !empty($selected_contracts)) {
            foreach ($selected_organizations as $index => $org_id) {
              if (!empty($org_id) && !empty($selected_contracts[$index])) {
                $contract_id = $selected_contracts[$index];
                            
                $sql = "INSERT INTO service_organization_contracts (id_service, id_organization, id_contract) 
                        VALUES (:id_service, :id_organization, :id_contract)";
                $stmt = $pdo->prepare($sql);
                $stmt->bindParam(':id_service', $id, PDO::PARAM_STR);
                $stmt->bindParam(':id_organization', $org_id, PDO::PARAM_STR);
                $stmt->bindParam(':id_contract', $contract_id, PDO::PARAM_STR);
                $stmt->execute();
              }
            }
          }

          $pdo->commit();
                
          $_SESSION['success_message'] = "Сервис успешно обновлен";
          header("Location: " . $base_path . "pages/view_services.php");
          exit();
      } catch (PDOException $e) {
          $pdo->rollBack();
          $errors[] = "Ошибка базы данных: " . $e->getMessage();
        }

    }
  } elseif ($_POST['action'] === 'delete') {
      try {
        // Проверяем, есть ли связанные заявки с этим сервисом
        $check_sql = "SELECT COUNT(*) as count FROM tickets WHERE id_maintenance_service = :service_id";
        $stmt = $pdo->prepare($check_sql);
        $stmt->bindParam(':service_id', $service_id, PDO::PARAM_STR);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result['count'] > 0) {
          $errors[] = "Невозможно удалить сервис, так как с ним связаны заявки";
        } else {
            // Удаляем связи с организациями и договорами
            $delete_contracts_sql = "DELETE FROM service_organization_contracts WHERE id_service = :service_id";
            $stmt = $pdo->prepare($delete_contracts_sql);
            $stmt->bindParam(':service_id', $service_id, PDO::PARAM_STR);
            $stmt->execute();

            // Удаляем сервис
            $delete_sql = "DELETE FROM maintenance_service WHERE id = :id";
            $stmt = $pdo->prepare($delete_sql);
            $stmt->bindParam(':id', $service_id, PDO::PARAM_STR);
            $stmt->execute();

            $_SESSION['success_message'] = "Сервис успешно удален";
            header("Location: " . $base_path . "pages/view_services.php");
            exit();
          }
      } catch (PDOException $e) {
          $errors[] = "Ошибка при удалении сервиса: " . $e->getMessage();
        }
    }
}

// Сохраняем данные формы в сессии для повторного заполнения при ошибках
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($errors)) {
    $_SESSION['form_data'] = [
        'number' => $_POST['number'] ?? '',
        'name' => $_POST['name'] ?? '',
        'description' => $_POST['description'] ?? '',
        'status' => $_POST['status'] ?? '',
        'client_employee_id' => $_POST['client_employee_id'] ?? '',
        'payment_type' => $_POST['payment_type'] ?? '',
        'accompanied_unit' => $_POST['accompanied_unit'] ?? '',
        'organizations' => $_POST['organizations'] ?? [],
        'contracts' => $_POST['contracts'] ?? []
    ];
}

// Получаем сохраненные данные из сессии или используем данные из БД
$form_data = $_SESSION['form_data'] ?? [];
unset($_SESSION['form_data']);

// Определяем значения для полей формы
$number_value = $form_data['number'] ?? $service['number'] ?? '';
$name_value = $form_data['name'] ?? $service['name'] ?? '';
$description_value = $form_data['description'] ?? $service['description'] ?? '';
$status_value = $form_data['status'] ?? $service['status'] ?? 'pending';
$employee_id_value = $form_data['client_employee_id'] ?? $service['service_manager'] ?? '';
$payment_type_value = $form_data['payment_type'] ?? $service['payment_type'] ?? '';
$accompanied_unit_value = $form_data['accompanied_unit'] ?? $service['accompanied_unit'] ?? '';
$saved_organizations = $form_data['organizations'] ?? array_column($service_contracts, 'id_organization');
$saved_contracts = $form_data['contracts'] ?? array_column($service_contracts, 'id_contract');

// Формирование контента страницы
if ($user_role === "Администратор" || $user_role === "Специалист"):

$content = '<form method="POST" autocomplete="off">';
$content .= '<input type="hidden" name="id" value="' . safeEcho($service_id) . '">';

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

// Поле номера сервиса
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="number">Номер сервиса <span class="required"></span></label>';
$content .= '<input type="text" id="number" name="number" value="' . safeEcho($number_value) . '" placeholder="Номер сервиса" required>';
$content .= '</div>';

// Поле названия сервиса
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="name">Название сервиса <span class="required"></span></label>';
$content .= '<input type="text" id="name" name="name" value="' . safeEcho($name_value) . '" placeholder="Название сервиса" required>';
$content .= '</div>';

// Поле описания сервиса
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="description">Описание</label>';
$content .= '<textarea id="description" name="description" rows="4" placeholder="Описание...">' . safeEcho($description_value) . '</textarea>';
$content .= '</div>';

$content .= '</div>'; // Конец левого блока

$content .= '<div class="form-column">';

// Правый блок - дополнительная информация
$content .= '<div class="form-section-title">Дополнительная информация</div>';

// Поле статуса
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="status">Статус <span class="required"></span></label>';
$content .= '<select id="status" name="status" required>';
$content .= '<option value="pending"' . ($status_value === 'pending' ? ' selected' : '') . '>В ожидании</option>';
$content .= '<option value="active"' . ($status_value === 'active' ? ' selected' : '') . '>Активный</option>';
$content .= '<option value="inactive"' . ($status_value === 'inactive' ? ' selected' : '') . '>Неактивный</option>';
$content .= '<option value="completed"' . ($status_value === 'completed' ? ' selected' : '') . '>Завершен</option>';
$content .= '</select>';
$content .= '</div>';

// Поле менеджера сервиса
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="client_employee">Менеджер сервиса <span class="required"></span></label>';
$content .= '<input type="text" name="client_employee" id="in_js_01_client_employee" placeholder="Выберите менеджера" required>';
$content .= '<ul class="ul_suggestions" id="ul_js_01_03_client_employee">';
foreach ($employees as $emp) {
  $content .= '<li li_js_03_client_employee_id="' . safeEcho($emp['id']) . '" data-department-id="' . safeEcho($emp['id_department'] ?? '') . '" data-department-name="' . safeEcho($emp['department_name'] ?? 'Не указан') . '">' . safeEcho($emp['last_name'] . ' ' . $emp['first_name'] . ' ' . $emp['middle_name']) . '</li>';
}
$content .= '</ul>';
$content .= '<input type="hidden" name="client_employee_id" id="in_js_03_client_employee_id_hide" value="' . safeEcho($employee_id_value) . '" readonly>';
$content .= '</div>';

// Поле сопровождающего отдела
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="accompanied_unit_display">Сопровождающий отдел <span class="required"></span></label>';
$content .= '<input type="text" name="accompanied_unit_display" id="accompanied_unit_display" readonly placeholder="Отдел будет выбран автоматически" required>';
$content .= '<input type="hidden" id="accompanied_unit" name="accompanied_unit" value="' . safeEcho($accompanied_unit_value) . '">';
$content .= '</div>';

// Поле типа оплаты
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="payment_type">Тип оплаты <span class="required"></span></label>';
$content .= '<select id="payment_type" name="payment_type" required>';
$content .= '<option value="subscription"' . ($payment_type_value === 'subscription' ? ' selected' : '') . '>Абонентская плата</option>';
$content .= '<option value="fact"' . ($payment_type_value === 'fact' ? ' selected' : '') . '>Оплата по факту</option>';
$content .= '</select>';
$content .= '</div>';

$content .= '</div>'; // Конец правого блока
$content .= '</div>'; // Конец верхнего блока

// Нижний блок - организации и договоры
$content .= '<div class="bottom-section">';
$content .= '<div class="form-section-title">Организации и договоры</div>';

// Секция для привязки организаций и договоров
$content .= '<div class="organizations-section">';
$content .= '<div id="organizations-container">';

if (empty($saved_organizations)) {
    // Если нет сохраненных данных, показываем одну пустую строку
    $content .= '<div class="organization-row">';
    $content .= '<div class="organization-field">';
    $content .= '<label>Организация <span class="required"></span></label>';
    $content .= '<select name="organizations[]" class="organization-select" required>';
    $content .= '<option value="">-- Выберите организацию --</option>';
    foreach ($organizations as $org) {
        $content .= '<option value="' . safeEcho($org['id']) . '">' . safeEcho($org['name']) . '</option>';
    }
    $content .= '</select>';
    $content .= '</div>';
    
    $content .= '<div class="contract-field">';
    $content .= '<label>Договор <span class="required"></span></label>';
    $content .= '<select name="contracts[]" class="contract-select" required>';
    $content .= '<option value="">-- Выберите договор --</option>';
    $content .= '</select>';
    $content .= '</div>';
    
    $content .= '<div class="remove-field">';
    $content .= '<label>&nbsp;</label>';
    $content .= '<button type="button" class="remove-row-btn">Удалить</button>';
    $content .= '</div>';
    $content .= '</div>';
} else {
    // Восстанавливаем сохраненные строки
    foreach ($saved_organizations as $index => $org_id) {
        $contract_id = $saved_contracts[$index] ?? '';
        $content .= '<div class="organization-row" data-org-id="' . safeEcho($org_id) . '" data-contract-id="' . safeEcho($contract_id) . '">';
        $content .= '<div class="organization-field">';
        $content .= '<label>Организация <span class="required"></span></label>';
        $content .= '<select name="organizations[]" class="organization-select" required>';
        $content .= '<option value="">-- Выберите организацию --</option>';
        foreach ($organizations as $org) {
            $selected = ($org['id'] == $org_id) ? ' selected' : '';
            $content .= '<option value="' . safeEcho($org['id']) . '"' . $selected . '>' . safeEcho($org['name']) . '</option>';
        }
        $content .= '</select>';
        $content .= '</div>';
        
        $content .= '<div class="contract-field">';
        $content .= '<label>Договор <span class="required"></span></label>';
        $content .= '<select name="contracts[]" class="contract-select" required>';
        $content .= '<option value="">-- Выберите договор --</option>';
        $content .= '</select>';
        $content .= '</div>';
        
        $content .= '<div class="remove-field">';
        $content .= '<label>&nbsp;</label>';
        $content .= '<button type="button" class="remove-row-btn">Удалить</button>';
        $content .= '</div>';
        $content .= '</div>';
    }
}

$content .= '</div>';
$content .= '<button type="button" id="add-organization-btn" class="action-button">Добавить организацию</button>';
$content .= '</div>';
$content .= '</div>'; // Конец нижнего блока

$content .= '<div class="form-actions">';
$content .= '<button type="submit" name="action" class="save-button" value="save">Сохранить изменения</button>';
if ($user_role === 'Администратор') {
  $content .= '<button type="submit" name="action" class="delete-button" value="delete" onclick="return confirm(\'Вы уверены, что хотите удалить этот сервис?\');">Удалить сервис</button>';
}
$content .= '</div></form>';
endif;

// JavaScript для отображения отдела менеджера и восстановления данных
$content .= '<script>
document.addEventListener("DOMContentLoaded", function() {
    // При выборе менеджера показываем его отдел и сохраняем ID
    document.addEventListener("click", function(e) {
        if (e.target.hasAttribute("li_js_03_client_employee_id")) {
            const departmentId = e.target.getAttribute("data-department-id");
            const departmentName = e.target.getAttribute("data-department-name");
            
            // Заполняем поле для отображения
            document.getElementById("accompanied_unit_display").value = departmentName;
            // Сохраняем ID в скрытое поле
            document.getElementById("accompanied_unit").value = departmentId;
        }
    });

    // Восстанавливаем выбранного менеджера при загрузке страницы
    const savedEmployeeId = "' . safeEcho($employee_id_value) . '";
    if (savedEmployeeId) {
        const employeeItem = document.querySelector(\'[li_js_03_client_employee_id="\' + savedEmployeeId + \'"]\');
        if (employeeItem) {
            const departmentId = employeeItem.getAttribute("data-department-id");
            const departmentName = employeeItem.getAttribute("data-department-name");
            const employeeName = employeeItem.textContent;
            
            // Заполняем поле менеджера
            document.getElementById("in_js_01_client_employee").value = employeeName;
            // Заполняем поле отдела
            document.getElementById("accompanied_unit_display").value = departmentName;
            document.getElementById("accompanied_unit").value = departmentId;
        }
    }
});
</script>';

// JavaScript для динамического добавления/удаления строк организаций и загрузки договоров
$content .= '<script>
document.addEventListener("DOMContentLoaded", function() {
    const container = document.getElementById("organizations-container");
    const addBtn = document.getElementById("add-organization-btn");
    
    // Подготавливаем опции организаций один раз
    const organizationOptions = `';
foreach ($organizations as $org) {
    $content .= '<option value="' . safeEcho($org['id']) . '">' . safeEcho($org['name']) . '</option>';
}
$content .= '`;
    
    // Функция для загрузки договоров организации
    function loadContracts(orgSelect, contractSelect, selectedContractId = null) {
        const orgId = orgSelect.value;
        // Очищаем select договоров
        contractSelect.innerHTML = \'<option value="">-- Выберите договор --</option>\';
        
        if (orgId) {
            fetch("' . $base_path . 'api/get_contracts.php?org_id=" + orgId)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.contracts.length > 0) {
                        data.contracts.forEach(contract => {
                            const option = document.createElement("option");
                            option.value = contract.id;
                            option.textContent = contract.contract_number + " (" + contract.start_date + " - " + contract.end_date + ")";
                            
                            // Если это восстановленный договор, выбираем его
                            if (selectedContractId && contract.id == selectedContractId) {
                                option.selected = true;
                            }
                            
                            contractSelect.appendChild(option);
                        });
                    } else {
                        contractSelect.innerHTML = \'<option value="">-- Нет доступных договоров --</option>\';
                    }
                })
                .catch(error => {
                    console.error("Ошибка загрузки договоров:", error);
                    contractSelect.innerHTML = \'<option value="">-- Ошибка загрузки --</option>\';
                });
        }
    }
    
    // Функция для создания новой строки
    function createOrganizationRow() {
        const newRow = document.createElement("div");
        newRow.className = "organization-row";
        newRow.innerHTML = `
            <div class="organization-field">
                <label>Организация <span class="required"></span></label>
                <select name="organizations[]" class="organization-select" required>
                    <option value="">-- Выберите организацию --</option>
                    ${organizationOptions}
                </select>
            </div>
            <div class="contract-field">
                <label>Договор <span class="required"></span></label>
                <select name="contracts[]" class="contract-select" required>
                    <option value="">-- Выберите договор --</option>
                </select>
            </div>
            <div class="remove-field">
                <label>&nbsp;</label>
                <button type="button" class="remove-row-btn">Удалить</button>
            </div>
        `;
        return newRow;
    }
    
    // Добавление новой строки организации
    addBtn.addEventListener("click", function() {
        const newRow = createOrganizationRow();
        container.appendChild(newRow);
    });
    
    // Удаление строки (делегирование событий)
    container.addEventListener("click", function(e) {
        if (e.target.classList.contains("remove-row-btn")) {
            if (container.children.length > 1) {
                e.target.closest(".organization-row").remove();
            } else {
                alert("Должна быть хотя бы одна организация");
            }
        }
    });
    
    // Загрузка договоров при изменении организации (делегирование событий)
    container.addEventListener("change", function(e) {
        if (e.target.classList.contains("organization-select")) {
            const row = e.target.closest(".organization-row");
            const contractSelect = row.querySelector(".contract-select");
            loadContracts(e.target, contractSelect);
        }
    });
    
    // Восстановление договоров для существующих строк при загрузке страницы
    function initializeExistingRows() {
        const rows = container.querySelectorAll(".organization-row");
        rows.forEach(row => {
            const orgSelect = row.querySelector(".organization-select");
            const contractSelect = row.querySelector(".contract-select");
            const orgId = row.getAttribute("data-org-id");
            const contractId = row.getAttribute("data-contract-id");
            
            // Если есть сохраненные данные, загружаем договоры и выбираем нужный
            if (orgId && orgSelect.value === orgId) {
                loadContracts(orgSelect, contractSelect, contractId);
            } else if (orgSelect.value) {
                // Если организация выбрана, но нет сохраненных данных, просто загружаем договоры
                loadContracts(orgSelect, contractSelect);
            }
        });
    }
    
    // Инициализация при загрузке страницы
    initializeExistingRows();
});
</script>';

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php';
?>