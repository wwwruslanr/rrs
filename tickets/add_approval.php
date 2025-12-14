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

$pageTitle = "Закрепление техники";
$add_edit_close_btn = $base_path . 'pages/view_approvals.php';

$user_role = $_SESSION['role'] ?? '';
$id_employees = $_SESSION['id_employees'] ?? '';

if (empty($user_role) || empty($id_employees)) {
  header("Location: {$base_path}index.php");
  exit();
}

// ---- Загружаем данные сотрудника ----
try {
  $stmt = $pdo->prepare("
    SELECT
      e.id,
      e.last_name,
      e.first_name,
      e.middle_name,
      e.email,
      e.mobile_phone,
      e.work_phone,
      e.workplace,
      o.name AS organization_name,
      d.name AS department_name,
      pd.name AS parent_department_name
    FROM employees e
    LEFT JOIN organizations o ON e.id_organizations = o.id
    LEFT JOIN departments d ON e.id_department = d.id
    LEFT JOIN departments pd ON d.parent_department_id = pd.id
    WHERE e.id = :id
    LIMIT 1
  ");
  $stmt->execute([':id' => $id_employees]);
  $employee = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
  $employee = [];
}

$errors = [];
$success = "";

// ----------------------------------------------------
//         СОЗДАНИЕ ЗАЯВКИ
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_approval') {

  $equipment_id = trim($_POST['equipment_id'] ?? '');

  if ($equipment_id === '') {
    $errors[] = "Выберите оборудование.";
  }

  if (empty($errors)) {
    $check = $pdo->prepare("SELECT id FROM equipments WHERE id = :id LIMIT 1");
    $check->execute([':id' => $equipment_id]);
    if (!$check->fetch()) $errors[] = "Оборудование не найдено.";
  }

  if (empty($errors)) {
    try {
      $pdo->beginTransaction();

      // 1. Заявка
      $ins_t = $pdo->prepare("
        INSERT INTO tickets (
          description,
          status,
          type,
          id_person_who_created_ticket,
          id_client_employees,
          id_client_equipments
        )
        VALUES (
          'Закрепление техники',
          'Согласуется',
          'Закрепление техники',
          :creator,
          :client_emp,
          :equip
        )
        RETURNING id
      ");
      $ins_t->execute([
        ':creator' => $id_employees,
        ':client_emp' => $id_employees,
        ':equip' => $equipment_id
      ]);
      $ticket_id = $ins_t->fetchColumn();

      if (!$ticket_id) throw new Exception("Не удалось создать заявку.");

      // 2. Согласование
      $ins_req = $pdo->prepare("
        INSERT INTO approvals_requests (
          id_employee,
          id_equipment,
          action,
          status,
          ticket_id,
          created_at,
          updated_at
        )
        VALUES (
          :emp,
          :equip,
          'Закрепление техники',
          'Ожидает руководителя',
          :ticket_id,
          CURRENT_TIMESTAMP,
          CURRENT_TIMESTAMP
        )
        RETURNING id
      ");
      $ins_req->execute([
        ':emp' => $id_employees,
        ':equip' => $equipment_id,
        ':ticket_id' => $ticket_id
      ]);
      $request_id = $ins_req->fetchColumn();

      if (!$request_id) throw new Exception("Не удалось создать согласование.");

      // 3. История
      $ins_h = $pdo->prepare("
        INSERT INTO approvals_history (
          request_id,
          id_employee,
          old_status,
          new_status,
          description,
          event_time
        )
        VALUES (
          :req_id,
          :emp,
          NULL,
          'Ожидает руководителя',
          'Создано согласование: Закрепление техники',
          CURRENT_TIMESTAMP
        )
      ");
      $ins_h->execute([
        ':req_id' => $request_id,
        ':emp' => $id_employees
      ]);

      $pdo->commit();

      $_SESSION['success_message'] = "Заявка успешно создана.";
      header("Location: {$base_path}pages/view_approvals.php");
      exit();

    } catch (Exception $e) {
      $pdo->rollBack();
      $errors[] = "Ошибка: " . $e->getMessage();
    }
  }
}

function infoBlock($icon, $title, $value) {
  return '
    <div class="info-block">
      <div class="info-title"><i class="'.$icon.'"></i> '.$title.'</div>
      <div class="info-value-approval">'.$value.'</div>
    </div>';
}



// ----------------------------------------------------
//            ФОРМИРОВАНИЕ $content
// ----------------------------------------------------
$content = "";

if (!empty($errors)) {
  $content .= '<div class="error-message">';
  foreach ($errors as $e) $content .= '<p>' . safeEcho($e) . '</p>';
  $content .= '</div>';
}

if (!empty($_SESSION['success_message'])) {
  $content .= '<div class="success-message"><p>' . safeEcho($_SESSION['success_message']) . '</p></div>';
  unset($_SESSION['success_message']);
}

// ФИО + структура
$fullName = trim(($employee['last_name'] ?? '') . ' ' . ($employee['first_name'] ?? '') . ' ' . ($employee['middle_name'] ?? ''));
$org_structure = trim(
  ($employee['organization_name'] ?? '') .
  (($employee['parent_department_name'] ?? '') ? ' / '.$employee['parent_department_name'] : '') .
  (($employee['department_name'] ?? '') ? ' / '.$employee['department_name'] : '')
);

// ----------------------------------------------------
//                   ФОРМА
// ----------------------------------------------------
$content .= '<form method="POST" autocomplete="off">';
$content .= '<input type="hidden" name="action" value="create_approval">';

$content .= '<div class="form-container">';

// ----------------------------------------------------
//                   ДВЕ КОЛОНКИ
// ----------------------------------------------------
$content .= '<div class="form-row">';

// ----------------------------------------------------
//   ЛЕВАЯ КОЛОНКА — ИНФО О ПОЛЬЗОВАТЕЛЕ
// ----------------------------------------------------
$content .= '<div class="form-column">';

$content .= '<div class="form-section-title"><i class="fas fa-info-circle"></i> Информация о пользователе</div>';

$content .= '<div class="user-info-card">';

$content .= infoBlock('fas fa-user', 'Пользователь:', $fullName);
$content .= infoBlock('fas fa-sitemap', 'Организационная структура:', $org_structure);
$content .= infoBlock('fas fa-phone', 'Сотовый телефон:', $employee['mobile_phone']);
$content .= infoBlock('fas fa-phone', 'Рабочий телефон:', $employee['work_phone']);
$content .= infoBlock('fas fa-envelope', 'Электронная почта:', $employee['email']);
$content .= infoBlock('fas fa-map-marker-alt', 'Местоположение:', $employee['workplace']);

$content .= '</div>';
$content .= '</div>';

// ----------------------------------------------------
//              ПРАВАЯ КОЛОНКА (ОБОРУДОВАНИЕ)
// ----------------------------------------------------
$content .= '<div class="form-column">';

$content .= '<div class="form-section-title"><i class="fas fa-desktop"></i> Оборудование</div>';

$content .= '
<div class="btn-secondary-group">
<button type="button" id="open_new_equipment" class="btn-secondary">Новое оборудование</button>
<button type="button" id="open_current_equipment" class="btn-secondary">Действующее оборудование</button>
</div>';

// Поле выбора
$content .= '<div class="autocomplete-field">';
$content .= '<label>Оборудование</label>';
$content .= '<div style="display:flex; gap:8px;">';
$content .= '<input type="text" id="equipment_display" readonly placeholder="Оборудование не выбрано">';
$content .= '<button type="button" id="open_equipment_modal" class="btn-secondary">Выбрать</button>';
$content .= '</div>';
$content .= '</div>';

$content .= '<input type="hidden" name="equipment_id" id="equipment_id">';

// Карточка выбранного оборудования
$content .= '<div id="equipment_card" class="equipment-card" style="display:none;">';
$content .= '<div><strong id="eq_name">—</strong> <span id="eq_status" class="eq-status"></span></div>';
$content .= '<div>Инвентарный номер: <span id="eq_inventory">—</span></div>';
$content .= '<div>Серийный номер: <span id="eq_serial">—</span></div>';
$content .= '<div>Тип: <span id="eq_type">—</span></div>';
$content .= '</div>';

$content .= '</div>'; // form-column

$content .= '</div>'; // form-row

// ----------------------------------------------------
//                   КНОПКА СОЗДАТЬ
// ----------------------------------------------------
$content .= '<div class="form-actions">';
$content .= '<button type="submit" class="btn-primary"><i class="fas fa-paper-plane"></i> Отправить на согласование</button>';
$content .= '</div>';

$content .= '</div>'; // form-container
$content .= '</form>';

// ----------------------------------------------------
//                МОДАЛКА ВЫБОРА
// ----------------------------------------------------
$content .= '
<div id="equipment_modal" class="modal">
  <div class="modal-content">

    <div class="modal-header">
      <span class="modal-title">Выбор оборудования</span>
      <button id="close_equipment_modal" class="modal-close">&times;</button>
    </div>

    <div class="modal-body">
      <input id="equipment_search_input" class="modal-search" placeholder="Поиск оборудования...">
      <div id="equipment_list" class="modal-list"></div>
    </div>

  </div>
</div>
';

// ----------------------------------------------------
//                НОВОЕ ОБОРУДОВАНИЕ
// ----------------------------------------------------
// ------------------ Скрытые поля для нового оборудования ------------------
$content .= '<input type="hidden" name="new_eq_name" id="new_eq_name">';
$content .= '<input type="hidden" name="new_eq_manufacturer" id="new_eq_manufacturer">';
$content .= '<input type="hidden" name="new_eq_model" id="new_eq_model">';
$content .= '<input type="hidden" name="new_eq_inv_number" id="new_eq_inv_number">';
$content .= '<input type="hidden" name="new_eq_serial" id="new_eq_serial">';
$content .= '<input type="hidden" name="new_manufacture_date" id="new_manufacture_date">';
$content .= '<input type="hidden" name="new_purchase_date" id="new_purchase_date">';
$content .= '<input type="hidden" name="new_specs" id="new_specs">';

// ------------------ МОДАЛКА: Новое оборудование ------------------
$content .= '
<div id="new_equipment_modal" class="modal">
  <div class="modal-content">
    <div class="modal-header">
      <span class="modal-title">Добавить новое оборудование</span>
      <button id="close_new_equipment_modal" class="modal-close">&times;</button>
    </div>
    <div class="modal-body">
      <div class="form-row-modal">
        <label>Наименование</label>
        <select id="new_eq_name_select" class="input-text">
          <option value="">— Выберите —</option>
          <option>Компьютер</option>
          <option>Принтер</option>
          <option>МФУ</option>
          <option>Планшет</option>
          <option>Ноутбук</option>
          <option>Монитор</option>
          <option>IPAD</option>
          <option>Аппарат копировальный</option>
          <option>Источник питания</option>
          <option>Инженерная машина</option>
          <option>Метрологическая лаборатория</option>
          <option>Моноблок</option>
          <option>Проектор</option>
          <option>Рабочая станция</option>
          <option>Сервер</option>
          <option>Сканер</option>
          <option>Телевизор</option>
          <option>Тонкий клиент</option>
          <option>Устройства хранения данных</option>
          <option>Факс</option>
        </select>
      </div>

      <div class="form-row-modal">
        <label>Производитель</label>
        <input id="new_eq_manufacturer_input" class="input-text" placeholder="Samsung, LG и т.д.">
      </div>

      <div class="form-row-modal">
        <label>Модель (необязательно)</label>
        <input id="new_eq_model_input" class="input-text" placeholder="s24d300">
      </div>

      <div class="form-row-modal">
        <label>Инвентарный номер</label>
        <input id="new_eq_inv_input" class="input-text" placeholder="АЕ-54">
      </div>

      <div class="form-row-modal">
        <label>Серийный номер (необязательно)</label>
        <input id="new_eq_serial_input" class="input-text" placeholder="UD9G634543">
      </div>

      <div id="pc_specs_block" style="display:none; margin-top:8px;">
        <div class="form-row-modal"><label>Процессор</label><input id="spec_cpu" class="input-text" placeholder="Intel Core-i5"></div>
        <div class="form-row-modal"><label>ОЗУ</label><input id="spec_ram" class="input-text" placeholder="DDR4 16Гб"></div>
        <div class="form-row-modal"><label>Диск</label><input id="spec_disk" class="input-text" placeholder="SSD 512 Гб"></div>
        <div class="form-row-modal"><label>Видеокарта</label><input id="spec_gpu" class="input-text" placeholder="GeForce RTX 3050 8Гб"></div>
        <div class="form-row-modal"><label>Прочее</label><input id="spec_other" class="input-text" placeholder="Блок питания 500W"></div>
      </div>

      <div class="form-row-modal"><label>Дата изготовления (дд.мм.гггг)</label><input id="new_eq_manufacture_input" class="input-text" placeholder="10.05.2024"></div>
      <div class="form-row-modal"><label>Дата покупки (дд.мм.гггг)</label><input id="new_eq_purchase_input" class="input-text" placeholder="12.07.2025"></div>

      <div style="display:flex; gap:8px; margin-top:12px;">
        <button id="add_new_equipment_btn" class="btn-primary">Добавить</button>
        <button id="cancel_new_equipment_btn" class="btn-secondary" type="button">Отмена</button>
      </div>
    </div>
  </div>
</div>
';

// ----------------------------------------------------
//                JAVASCRIPT
// ----------------------------------------------------
$content .= "
<script>
document.addEventListener('DOMContentLoaded', function() {

  const modal = document.getElementById('equipment_modal');
  const openBtn = document.getElementById('open_equipment_modal');
  const closeBtn = document.getElementById('close_equipment_modal');
  const equipmentList = document.getElementById('equipment_list');
  const searchInput = document.getElementById('equipment_search_input');

  const equipmentId = document.getElementById('equipment_id');
  const display = document.getElementById('equipment_display');
  const card = document.getElementById('equipment_card');

  const mainName = document.getElementById('eq_name');
  const mainInv = document.getElementById('eq_inventory');
  const mainSer = document.getElementById('eq_serial');
  const mainType = document.getElementById('eq_type');
  const mainStatus = document.getElementById('eq_status');

  let timer = null;

  // ---------------- ОТКРЫТИЕ МОДАЛКИ ----------------
  openBtn.onclick = () => {
    modal.classList.add('show');
    searchInput.value = '';
    load('*');
    searchInput.focus();
  };

  // ---------------- ЗАКРЫТИЕ МОДАЛКИ ----------------
  closeBtn.onclick = () => modal.classList.remove('show');
  window.onclick = e => { if (e.target === modal) modal.classList.remove('show'); };

  // ---------------- ПОИСК ----------------
  searchInput.oninput = () => {
    const q = searchInput.value.trim();
    if (timer) clearTimeout(timer);
    timer = setTimeout(() => load(q), 250);
  };

  // ---------------- AJAX ЗАГРУЗКА ----------------
  function load(q) {
    equipmentList.innerHTML = '<div class=\\\"no-items\\\">Загрузка...</div>';

    fetch(BASE_PATH + 'api/get_equipments.php?q=' + encodeURIComponent(q))
      .then(r => r.json())
      .then(render)
      .catch(() => equipmentList.innerHTML = '<div class=\\\"no-items\\\">Ошибка загрузки</div>');
  }

  // ---------------- МАППИНГ ТИПОВ → ИКОНКИ ----------------
  function getEquipmentIcon(type) {
    switch (type) {
      case 'Компьютер': return 'fas fa-desktop';
      case 'Монитор': return 'fas fa-tv';
      case 'Ноутбук': return 'fas fa-laptop';
      case 'Принтер': return 'fas fa-print';
      case 'МФУ': return 'fas fa-print';
      case 'Планшет': return 'fas fa-tablet-alt';
      case 'IPAD': return 'fas fa-tablet-alt';
      case 'Аппарат копировальный': return 'fas fa-copy';
      case 'Источник питания': return 'fas fa-bolt';
      case 'Инженерная машина': return 'fas fa-cogs';
      case 'Метрологическая лаборатория': return 'fas fa-flask';
      case 'Моноблок': return 'fas fa-desktop';
      case 'Проектор': return 'fas fa-video';
      case 'Рабочая станция': return 'fas fa-tachometer-alt';
      case 'Сервер': return 'fas fa-server';
      case 'Сканер': return 'fas fa-qrcode';
      case 'Телевизор': return 'fas fa-tv';
      case 'Тонкий клиент': return 'fas fa-network-wired';
      case 'Устройства хранения данных': return 'fas fa-hdd';
      case 'Факс': return 'fas fa-fax';
      default: return 'fas fa-cube';
    }
  }

  // ---------------- КЛАССЫ ДЛЯ СТАТУСОВ ----------------
  function mapStatusClass(st) {
    if (!st) return 'st-unknown';
    st = st.toLowerCase();
    if (st.includes('склад')) return 'st-storage';
    if (st.includes('работ')) return 'st-work';
    if (st.includes('спис')) return 'st-deleted';
    return 'st-unknown';
  }

  // ---------------- ЭКРАНИРОВАНИЕ ----------------
  function escape(s) {
    if (!s) return '';
    return String(s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/\"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  // ---------------- РЕНДЕР СПИСКА ----------------
  function render(data) {
    equipmentList.innerHTML = '';
    if (!data || !data.length) {
      equipmentList.innerHTML = '<div class=\"no-items\">Ничего не найдено</div>';
      return;
    }

    data.forEach(eq => {
      const nameSafe = escape(eq.name || '-');
      const invSafe = escape(eq.inventory_number || '-');
      const serSafe = escape(eq.serial_number || '-');
      const typeSafe = escape(eq.type || '-');
      const statusSafe = escape(eq.status || 'Неизвестно');

      const statusClass = mapStatusClass(eq.status);
      const iconClass = getEquipmentIcon(eq.type);

      const item = document.createElement('div');
      item.className = 'equipment-item-compact';

      item.innerHTML = `
        <div class=\"eq-left\">
          <div class=\"eq-icon\"><i class=\"\${iconClass}\"></i></div>
          <div class=\"eq-info\">
            <div class=\"eq-title\">\${nameSafe}</div>
            <div class=\"eq-meta\">Инв: \${invSafe} | Сер: \${serSafe}</div>
            <div class=\"eq-meta\">Тип: \${typeSafe}</div>
          </div>
        </div>

        <div class=\"eq-right \${statusClass}\">\${statusSafe}</div>
      `;

      item.onclick = () => choose(eq);
      equipmentList.appendChild(item);
    });
  }


  // ---------------- ВЫБОР ОБОРУДОВАНИЯ ----------------
  function choose(eq) {
    equipmentId.value = eq.id;
    display.value = eq.name + ' — ' + eq.inventory_number;

    mainName.textContent = eq.name;
    mainInv.textContent = eq.inventory_number;
    mainSer.textContent = eq.serial_number;
    mainType.textContent = eq.type;
    mainStatus.textContent = '(' + (eq.status || '') + ')';

    card.style.display = 'block';
    modal.classList.remove('show');
  }

});
</script>";


include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php';
?>
