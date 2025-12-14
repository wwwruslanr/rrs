<?php
// Показ ошибок
ini_set("error_reporting", E_ALL);
ini_set("display_errors", 1);
ini_set("display_startup_errors", 1);

include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/config.php';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/db.php';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/function.php';
session_start();
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/session_timeout.php';

// Кнопка закрытия формы, возвращает на страницу view_tickets.php
$add_edit_close_btn = $base_path . 'pages/view_tickets.php';

// add_tickets.php
$pageTitle = "Создание новой заявки";

//Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? '';

// Получаем ID текущего пользователя из сессии
$id_employees = $_SESSION['id_employees'] ?? 0;

// Если роль пользователя пустая, то перенаправляем на главную страницу, иначе если роль Новый,
// то перенаправляет на страницу Профиль
if (empty($user_role)) {
  header("Location: {$base_path}index.php");
  exit();
} elseif ($user_role === 'Новый') {
  header("Location: {$base_path}pages/view_profile.php");
  exit();
}

// Массив для хранения ошибок
$errors = [];

// Функция для расчета дедлайна с учетом рабочего времени (8:00-17:00)
function calculateWorkingDeadline($hours_to_add = 8) {
    $current_time = time();
    $work_start_hour = 8; // 8:00
    $work_end_hour = 17;  // 17:00
    
    $deadline = $current_time;
    $remaining_hours = $hours_to_add;
    
    while ($remaining_hours > 0) {
        $current_hour = (int)date('H', $deadline);
        $current_weekday = date('N', $deadline); // 1-понедельник, 7-воскресенье
        
        // Пропускаем выходные
        if ($current_weekday >= 6) {
            // Переходим к понедельнику 8:00
            $days_to_add = 8 - $current_weekday;
            $deadline = strtotime("+{$days_to_add} days", $deadline);
            $deadline = mktime($work_start_hour, 0, 0, date('n', $deadline), date('j', $deadline), date('Y', $deadline));
            continue;
        }
        
        // Если до начала рабочего дня - ждем до 8:00
        if ($current_hour < $work_start_hour) {
            $deadline = mktime($work_start_hour, 0, 0, date('n', $deadline), date('j', $deadline), date('Y', $deadline));
            continue;
        }
        
        // Если после окончания рабочего дня - переходим к 8:00 следующего дня
        if ($current_hour >= $work_end_hour) {
            $deadline = strtotime('+1 day', $deadline);
            $deadline = mktime($work_start_hour, 0, 0, date('n', $deadline), date('j', $deadline), date('Y', $deadline));
            continue;
        }
        
        // Сейчас рабочее время - добавляем часы
        $hours_until_eod = $work_end_hour - $current_hour;
        
        if ($remaining_hours <= $hours_until_eod) {
            $deadline += $remaining_hours * 3600;
            $remaining_hours = 0;
        } else {
            $deadline += $hours_until_eod * 3600;
            $remaining_hours -= $hours_until_eod;
        }
    }
    
    return date('Y-m-d\TH:i', $deadline);
}

// Автоматическое вычисление дедлайна с учетом рабочего времени (по умолчанию обычная - 8 часов)
$default_deadline = calculateWorkingDeadline(8);

// Получаем список всех сотрудников с детальной информацией
$employees = [];
try {
  $stmt = $pdo->query("SELECT
    e.*,
    o.name AS organization_name,
    d.name AS department_name,
    pd.name AS parent_department_name,
    o.id as organization_id,
    d.id as department_id
    FROM employees e
    LEFT JOIN organizations o ON e.id_organizations = o.id
    LEFT JOIN departments d ON e.id_department = d.id
    LEFT JOIN departments pd ON d.parent_department_id = pd.id
    ORDER BY e.last_name, e.first_name ASC
  ");

  $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Ошибка при получении списка сотрудников: " . $e->getMessage());
    $errors[] = "Ошибка при загрузке данных сотрудников";
}

// Получаем список всех сервисов
$maintenance_service = [];
try {
  $stmt = $pdo->query("SELECT id, number, name FROM maintenance_service ORDER BY number ASC");
  $maintenance_service = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Ошибка при получении списка сервисов: " . $e->getMessage());
    $errors[] = "Ошибка при загрузке данных сервисов";
}

// Получаем список всего оборудования с привязкой к сотрудникам
$equipments = [];
try {
  $stmt = $pdo->query("SELECT 
    eq.id as equipment_id,
    eq.name as equipment_name,
    eq.type as equipment_type,
    eq.sap_number as equipment_sap_number,
    eq.inventory_number as equipment_inventory_number,
    eq.specification as specification,
    eq.id_employees,
    e.first_name,
    e.last_name,
    e.middle_name
    FROM equipments eq
    LEFT JOIN employees e ON eq.id_employees = e.id
    ORDER BY eq.name ASC");
  $equipments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Ошибка при получении списка оборудования: " . $e->getMessage());
    $errors[] = "Ошибка при загрузке данных оборудования";
}

// Группируем оборудование по сотрудникам для удобства
$equipment_client_employee = [];
foreach ($equipments as $equipment) {
    if ($equipment['id_employees']) {
        $employee_id = $equipment['id_employees'];
        if (!isset($equipment_client_employee[$employee_id])) {
            $equipment_client_employee[$employee_id] = [];
        }
        $equipment_client_employee[$employee_id][] = $equipment;
    }
}

// Обработка POST-запроса
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Получение данных из формы
  $description = trim($_POST['description'] ?? '');
  $type = trim($_POST['type'] ?? '');
  $comment = trim($_POST['comment'] ?? '');
  $id_client_employees = $_POST['client_employee_id'] ?? '';
  $id_assigned_employees = $_POST['assigned_employee_id'] ?? '';
  $id_maintenance_service = $_POST['maintenance_service_id'] ?? '';
  $id_client_equipments = $_POST['equipment_id'] ?? '';
  $urgency = $_POST['urgency'] ?? 'ordinary';
  
  // Расчет дедлайна на основе срочности
  $hours_to_add = ($urgency === 'urgent') ? 4 : 8;
  $deadline = calculateWorkingDeadline($hours_to_add);

  // Используем $id_employees который уже получен из сессии
  $id_person_who_created_ticket = $id_employees;
  
  // Статус: "Назначена" (так как исполнитель обязателен)
  $status = 'Назначена';
  
  // Валидация данных
  if (empty($id_client_employees)) {
      $errors[] = "Необходимо выбрать клиента";
  }
  if (empty($id_assigned_employees)) {
      $errors[] = "Необходимо выбрать исполнителя";
  }
  if (empty($id_maintenance_service)) {
      $errors[] = "Необходимо выбрать сервис";
  }
  if (empty($id_client_equipments)) {
      $errors[] = "Необходимо выбрать оборудование";
  }
  if (empty($description)) {
      $errors[] = "Необходимо заполнить описание";
  }
  if (empty($type)) {
      $errors[] = "Необходимо выбрать тип заявки";
  }
  if (empty($urgency)) {
      $errors[] = "Необходимо выбрать срочность";
  }
  if (empty($id_person_who_created_ticket)) {
      $errors[] = "Ошибка авторизации";
  }
  
  // Если нет ошибок, сохраняем заявку
  if (empty($errors)) {
      
          $stmt = $pdo->prepare("INSERT INTO tickets 
                                (description, type, comment, id_person_who_created_ticket, 
                                 id_client_employees, id_client_equipments, id_maintenance_service, 
                                 id_assigned_employees, deadline, status, urgency_type) 
                                VALUES (:description, :type, :comment, :id_person_who_created_ticket, 
                                        :id_client_employees, :id_client_equipments, :id_maintenance_service, 
                                        :id_assigned_employees, :deadline, :status, :urgency_type) RETURNING id");
        try {
          $stmt->execute([
              ':description' => $description, 
              ':type' => $type, 
              ':comment' => $comment,
              ':id_person_who_created_ticket' => $id_person_who_created_ticket,
              ':id_client_employees' => $id_client_employees, 
              ':id_client_equipments' => $id_client_equipments, 
              ':id_maintenance_service' => $id_maintenance_service,
              ':id_assigned_employees' => $id_assigned_employees, 
              ':deadline' => $deadline,
              ':status' => $status,
              ':urgency_type' => $urgency
          ]);

          // Получаем ID только что созданной заявки
          $ticket_id = $stmt->fetchColumn();

          // Сохраняем комментарий в отдельную таблицу
          if (!empty($comment)) {
            try {
              $stmt = $pdo->prepare("INSERT INTO ticket_comments (ticket_id, comment, created_by) VALUES (?, ?, ?)");
              $stmt->execute([$ticket_id, $comment, $id_employees]);
              error_log("Комментарий сохранен для новой заявки: " . $ticket_id);
            } catch (PDOException $e) {
                error_log("Ошибка при сохранении комментария: " . $e->getMessage());
                // Не прерываем выполнение - комментарий не критичен
            }
          }

          // Записываем в историю создание заявки
          try {
            addTicketHistory(
              $pdo, 
              $ticket_id, // ID новой заявки
              'Создание', 
              'Создана новая заявка', 
              null, // old_status
              $status, // new_status
              null, // old_assigned_employee
              $id_assigned_employees  // new_assigned_employee
            );
          } catch (Exception $e) {
              error_log("Ошибка при записи в историю создания заявки: " . $e->getMessage());
            }
      } catch (PDOException $e) {
          error_log("Ошибка при создании заявки: " . $e->getMessage());
          $errors[] = "Ошибка при сохранении заявки: " . $e->getMessage();
        }

      // После успешного сохранения перенаправляем на страницу просмотра заявок
          header("Location: {$base_path}pages/view_tickets.php");
          exit();
  }
}

// Форма для создания новой заявки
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

// ВЕРХНИЙ РЯД: Инфо о заявке, Ответственные
$content .= '<div class="form-row">';

// БЛОК 1: ИНФО О ЗАЯВКЕ
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title"><i class="fas fa-info-circle"></i> Информация о заявке</div>';

// Срочность (по умолчанию Обычная)
$content .= '<div class="autocomplete-field">';
$content .= '<label for="urgency"><i class="fas fa-running"></i> Срочность <span class="required"></span></label>';
$content .= '<select name="urgency" id="urgency" required>';
$content .= '<option value="ordinary" selected>Обычная (8 рабочих часов)</option>';
$content .= '<option value="urgent">Срочная (4 рабочих часа)</option>';
$content .= '</select>';
$content .= '</div>';

// Описание (textarea как в редактировании)
$content .= '<div class="autocomplete-field">';
$content .= '<label for="description"><i class="fas fa-align-left"></i> Описание <span class="required"></span></label>';
$content .= '<textarea name="description" id="description" placeholder="Введите описание" required class="comment-textarea"></textarea>';
$content .= '</div>';

$content .= '<div class="form-section-title"><i class="fas fas fa-user-circle"></i> Информация о клиенте</div>';

// Поле выбора клиента
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="in_js_01_client_employee"><i class="fas fa-user-tie"></i> Клиент <span class="required"></span></label>';
$content .= '<input type="text" name="client_employee" id="in_js_01_client_employee" placeholder="Выберите клиента" required>';
$content .= '<ul class="ul_suggestions" id="ul_js_01_03_client_employee">';

foreach ($employees as $client_employee){
  $content .= '<li li_js_03_client_employee_id="' . safeEcho($client_employee['id']) . '" 
                data-organization-id="' . safeEcho($client_employee['organization_id'] ?? '') . '"
                data-organization="' . safeEcho($client_employee['organization_name'] ?? '') . '"
                data-department="' . safeEcho($client_employee['department_name'] ?? '') . '"
                data-parent-department="' . safeEcho($client_employee['parent_department_name'] ?? '') . '"
                data-mobile-phone="' . safeEcho($client_employee['mobile_phone'] ?? '') . '"
                data-work-phone="' . safeEcho($client_employee['work_phone'] ?? '') . '"
                data-workplace="' . safeEcho($client_employee['workplace'] ?? '') . '">'. 
                safeEcho($client_employee['last_name'].' '.$client_employee['first_name'].' '.$client_employee['middle_name']) . 
                '</li>';
}

$content .= '</ul>';
$content .= '<input type="hidden" name="client_employee_id" id="in_js_03_client_employee_id_hide" value="" readonly>';
$content .= '</div>';

// Блок с детальной информацией о клиенте
$content .= '<div class="client-details" id="client_details" style="display: none;">';
$content .= '<div class="client-details-section">';
$content .= '<h4><i class="fas fa-sitemap"></i> Организационная структура:</h4>';
$content .= '<div class="detail-row">';
$content .= '<span class="detail-value" id="client_organization_structure">-</span>';
$content .= '</div>';
$content .= '</div>';

$content .= '<div class="client-details-section">';
$content .= '<h4><i class="fas fa-address-card"></i> Контактная информация:</h4>';
$content .= '<div class="detail-row">';
$content .= '<span class="detail-label"><i class="fas fa-mobile-alt"></i> Сотовый телефон: </span>';
$content .= '<span class="detail-value" id="client_mobile_phone">-</span>';
$content .= '</div>';
$content .= '<div class="detail-row">';
$content .= '<span class="detail-label"><i class="fas fa-phone"></i> Рабочий телефон: </span>';
$content .= '<span class="detail-value" id="client_work_phone">-</span>';
$content .= '</div>';
$content .= '</div>';

$content .= '<div class="client-details-section">';
$content .= '<h4><i class="fas fa-briefcase"></i> Местоположение:</h4>';
$content .= '<div class="detail-row">';
$content .= '<span class="detail-value" id="client_workplace">-</span>';
$content .= '</div>';
$content .= '</div>';
$content .= '</div>';

// Select для выбора оборудования
$content .= '<div class="autocomplete-field" id="equipment_select_container">';
$content .= '<label for="equipment_id"><i class="fas fa-desktop"></i> Оборудование клиента <span class="required"></span></label>';
$content .= '<select name="equipment_id" id="equipment_id" required disabled>';
$content .= '<option value="" selected disabled>Сначала выберите клиента</option>';
$content .= '</select>';
$content .= '</div>';

$content .= '</div>'; // Конец блока информации о заявке

// БЛОК 2: ОТВЕТСТВЕННЫЕ
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title"><i class="fas fa-users"></i> Ответственный</div>';

// Поле выбора исполнителя (обязательное)
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="in_js_01_tickets_assigned_employee"><i class="fas fa-user-cog"></i> Исполнитель <span class="required"></span></label>';
$content .= '<input type="text" name="assigned_employee" id="in_js_01_tickets_assigned_employee" placeholder="Выберите исполнителя" required/>';
$content .= '<ul class="ul_suggestions" id="ul_js_01_03_tickets_executor_employee">';

foreach ($employees as $executor_employee){
    $content .= '<li li_id_executor_employee="' . safeEcho($executor_employee['id']) . '">' .
                safeEcho($executor_employee['last_name'] . ' ' . $executor_employee['first_name'] . ' ' . $executor_employee['middle_name']) .
                '</li>';
}

$content .= '</ul>';
$content .= '<input type="hidden" name="assigned_employee_id" id="input_id_executor_employee_hide" value="" readonly>';
$content .= '</div>';

// Поле выбора сервиса
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="in_js_01_tickets_maintenance_service"><i class="fas fa-cogs"></i> Сервис <span class="required"></span></label>';
$content .= '<input type="text" name="maintenance_service" id="in_js_01_tickets_maintenance_service" placeholder="Выберите сервис" required>';
$content .= '<ul class="ul_suggestions" id="ul_js_01_03_tickets_maintenance_service">';

foreach ($maintenance_service as $maintenance_servic){
    $content .= '<li li_id_maintenance_service="' . safeEcho($maintenance_servic['id']) . '">' .
                safeEcho($maintenance_servic['number'] . ' ' . $maintenance_servic['name']) .
                '</li>';
}

$content .= '</ul>';
$content .= '<input type="hidden" name="maintenance_service_id" id="input_id_maintenance_service_hide" value="" readonly>';
$content .= '</div>';

$content .= '</div>'; // Конец блока ответственных
$content .= '</div>'; // Конец верхнего ряда

// НИЖНИЙ РЯД: Детали заявки и Полная информация
$content .= '<div class="form-row">';

// БЛОК 3: ДЕТАЛИ ЗАЯВКИ
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title"><i class="fas fa-clipboard-list"></i> Детали заявки</div>';

// Тип заявки
$content .= '<div class="autocomplete-field">';
$content .= '<label for="type"><i class="fas fa-tag"></i> Тип <span class="required"></span></label>';
$content .= '<select name="type" id="type" required>';
$content .= '<option value="" selected disabled>Выберите тип заявки</option>';
$content .= '<option value="Обслуживание">Обслуживание программного обеспечения</option>';
$content .= '<option value="Обеспечение">Обеспечение расходными материалами</option>';
$content .= '</select>';
$content .= '</div>';

// Доп. инфо
$content .= '<div class="autocomplete-field">';
$content .= '<label for="comment"><i class="fas fa-comment-dots"></i> Дополнительная информация</label>';
$content .= '<textarea name="comment" id="comment" placeholder="Введите доп. информацию" class="comment-textarea"></textarea>';
$content .= '</div>';

$content .= '</div>'; // Конец блока деталей заявки

// БЛОК 4: ПОЛНАЯ ИНФОРМАЦИЯ
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title"><i class="fas fa-info-circle"></i> Полная информация</div>';
$content .= '<div id="full_info" style="padding: 20px; background: #f8f9fa; border-radius: 8px; min-height: 100px; max-height: 300px; overflow-y: auto;">';
$content .= '<div class="full-info-section">';
$content .= '<h4 style="margin-bottom: 15px; color: var(--primary-color);"><i class="fas fa-file-alt"></i> Информация о заявке</h4>';
    
// Информация о создателе (всегда видима)
$content .= '<div class="info-section">';
$content .= '<h5><i class="fas fa-user-edit"></i> Создатель заявки:</h5>';
$content .= '<div class="info-row">';
$content .= '<span class="info-label"><i class="fas fa-signature"></i> ФИО:</span>';
$content .= '<span class="info-value" id="full_info_creator">-</span>';
$content .= '</div>';
$content .= '<div class="info-row">';
$content .= '<span class="info-label"><i class="fas fa-calendar-plus"></i> Дата и время:</span>';
$content .= '<span class="info-value" id="full_info_creation_time">-</span>';
$content .= '</div>';
$content .= '</div>';

// Организационная структура (изначально скрыта)
$content .= '<div class="info-section" id="org_structure_section" style="display: none;">';
$content .= '<h5><i class="fas fa-sitemap"></i> Организационная структура:</h5>';
$content .= '<div class="info-row">';
$content .= '<span class="info-value" id="full_info_org_structure">-</span>';
$content .= '</div>';
$content .= '</div>';

// Информация об оборудовании (изначально скрыта)
$content .= '<div class="info-section" id="equipment_section" style="display: none;">';
$content .= '<h5><i class="fas fa-desktop"></i> Оборудование:</h5>';
$content .= '<div class="info-row">';
$content .= '<span class="info-label"><i class="fas fa-tag"></i> Наименование:</span>';
$content .= '<span class="info-value" id="full_info_equipment_name">-</span>';
$content .= '</div>';
$content .= '<div class="info-row">';
$content .= '<span class="info-label"><i class="fas fa-list-alt"></i> Спецификация:</span>';
$content .= '<span class="info-value" id="full_info_equipment_spec">-</span>';
$content .= '</div>';
$content .= '</div>';

$content .= '</div>';
$content .= '</div>';
$content .= '</div>'; // Конец блока полной информации

$content .= '</div>'; // Конец нижнего ряда

// Кнопки действий в самом низу формы
$content .= '<div class="form-actions">
  <button type="submit" class="save-button">Создать заявку</button>
</div>';

$content .= '</form>';

// JavaScript для управления формой
$content .= '<script>
document.addEventListener("DOMContentLoaded", function() {
    const equipmentData = ' . json_encode($equipment_client_employee) . ';

    // Получаем информацию о текущем пользователе из сессии
    const currentUser = {
        name: "' . safeEcho($_SESSION['employee_name'] ?? '') . '",
        id: "' . safeEcho($id_employees) . '"
    };

    // Элементы управления
    const equipmentSelect = document.getElementById("equipment_id");

    // Обновляем информацию о создателе
    function updateCreatorInfo() {
        const creatorElement = document.getElementById("full_info_creator");
        const timeElement = document.getElementById("full_info_creation_time");
        
        if (creatorElement) {
            creatorElement.textContent = currentUser.name.trim() || "Неизвестно";
        }
        
        if (timeElement) {
            timeElement.textContent = new Date().toLocaleString("ru-RU");
        }
    }

    // Показываем секцию организационной структуры
    function showOrgStructureSection(orgStructure) {
        const section = document.getElementById("org_structure_section");
        if (section) {
            section.style.display = "block";
            document.getElementById("full_info_org_structure").textContent = orgStructure || "-";
        }
    }

    // Показываем секцию оборудования
    function showEquipmentSection(equipmentId) {
        const section = document.getElementById("equipment_section");
        if (!section) return;

        section.style.display = "block";
        
        if (!equipmentId) {
            document.getElementById("full_info_equipment_name").textContent = "-";
            document.getElementById("full_info_equipment_spec").textContent = "-";
            return;
        }

        // Ищем оборудование по ID
        let equipmentInfo = null;
        for (const clientId in equipmentData) {
            const equipmentList = equipmentData[clientId];
            equipmentInfo = equipmentList.find(eq => eq.equipment_id == equipmentId);
            if (equipmentInfo) break;
        }

        if (equipmentInfo) {
            document.getElementById("full_info_equipment_name").textContent = equipmentInfo.equipment_name || "-";
            document.getElementById("full_info_equipment_spec").textContent = equipmentInfo.specification || "Не указана";
        } else {
            document.getElementById("full_info_equipment_name").textContent = "-";
            document.getElementById("full_info_equipment_spec").textContent = "-";
        }
    }

    // Обновляем информацию при выборе клиента
    function displayClientDetails(liElement) {
        const organization = liElement.getAttribute("data-organization") || "-";
        const parentDepartment = liElement.getAttribute("data-parent-department") || "-";
        const department = liElement.getAttribute("data-department") || "-";
        const clientId = liElement.getAttribute("li_js_03_client_employee_id") || "";

        let orgStructure = "";
        if (organization !== "-") orgStructure += organization;
        if (parentDepartment !== "-") orgStructure += (orgStructure ? " / " : "") + parentDepartment;
        if (department !== "-") orgStructure += (orgStructure ? " / " : "") + department;
        if (!orgStructure) orgStructure = "-";

        // Обновляем детали клиента
        if (document.getElementById("client_organization_structure")) {
            document.getElementById("client_organization_structure").textContent = orgStructure;
        }
        if (document.getElementById("client_mobile_phone")) {
            document.getElementById("client_mobile_phone").textContent = liElement.getAttribute("data-mobile-phone") || "-";
        }
        if (document.getElementById("client_work_phone")) {
            document.getElementById("client_work_phone").textContent = liElement.getAttribute("data-work-phone") || "-";
        }
        if (document.getElementById("client_workplace")) {
            document.getElementById("client_workplace").textContent = liElement.getAttribute("data-workplace") || "-";
        }
        
        // Показываем организационную структуру в полной информации
        showOrgStructureSection(orgStructure);
        
        const clientDetails = document.getElementById("client_details");
        if (clientDetails) {
            clientDetails.style.display = "block";
        }

        updateEquipmentSelect(clientId);
    }

    function updateEquipmentSelect(clientId) {
        if (!equipmentSelect) return;
        
        equipmentSelect.innerHTML = "";
        
        if (equipmentData[clientId] && equipmentData[clientId].length > 0) {
            const defaultOption = document.createElement("option");
            defaultOption.value = "";
            defaultOption.textContent = "Выберите оборудование";
            defaultOption.disabled = true;
            defaultOption.selected = true;
            equipmentSelect.appendChild(defaultOption);
            
            equipmentData[clientId].forEach(function(equipment) {
                const option = document.createElement("option");
                option.value = equipment.equipment_id;
                
                let displayText = "";
                
                // ТИП - первым
                if (equipment.equipment_type) {
                    displayText += equipment.equipment_type;
                }
                
                // НАИМЕНОВАНИЕ - вторым
                if (equipment.equipment_name) {
                    displayText += (displayText ? " | " : "") + equipment.equipment_name;
                }
                
                // SAP номер - третьим
                if (equipment.equipment_sap_number) {
                    displayText += (displayText ? " | " : "") + "SAP: " + equipment.equipment_sap_number;
                }
                
                // Инвентарный номер - четвертым
                if (equipment.equipment_inventory_number) {
                    displayText += (displayText ? " | " : "") + "Инв: " + equipment.equipment_inventory_number;
                }
                
                option.textContent = displayText || "Оборудование без названия";
                
                equipmentSelect.appendChild(option);
            });
            
            equipmentSelect.required = true;
            equipmentSelect.disabled = false;
        } else {
            const noEquipmentOption = document.createElement("option");
            noEquipmentOption.value = "";
            noEquipmentOption.textContent = "У клиента нет оборудования";
            noEquipmentOption.disabled = true;
            noEquipmentOption.selected = true;
            equipmentSelect.appendChild(noEquipmentOption);
            
            equipmentSelect.required = false;
            equipmentSelect.disabled = true;
        }
    }

    // Обновляем информацию при выборе оборудования
    document.addEventListener("change", function(e) {
        if (e.target && e.target.id === "equipment_id") {
            showEquipmentSection(e.target.value);
        }
    });

    document.addEventListener("click", function(e) {
        if (e.target.hasAttribute("li_js_03_client_employee_id")) {
            displayClientDetails(e.target);
        }
    });

    // Инициализируем информацию о создателе
    updateCreatorInfo();
});
</script>';

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php';
?>