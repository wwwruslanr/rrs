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

// Кнопка закрытия формы, возвращает на страницу view_users.php
$add_edit_close_btn = $base_path . 'pages/view_users.php';

// edit_users.php
$pageTitle = "Редактирование пользователей";

//Роль пользователя хранится в сессии
$user_role = $_SESSION['role'] ?? '';
// Проверка прав доступа
if (!in_array($user_role, ['Администратор', 'Специалист'])) {
  header("Location: {$base_path}pages/view_users.php");
  exit();
}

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

// Получаем ID пользователя для редактирования из POST или GET
$user_id = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
  $user_id = $_POST['id'];
} elseif (isset($_GET['id'])) {
  $user_id = $_GET['id'];
}

// Если ID пользователя не указан, перенаправляем на страницу view_users.php
if (empty($user_id)) {
  $_SESSION['error_message'] = "Не указан ID пользователя";
  header("Location: {$base_path}pages/view_users.php");
  exit();
}

// Функции валидации
function validateUuid($uuid) {
  return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid) === 1;
}

if (!validateUuid($user_id)) {
  $_SESSION['error_message'] = "Неверный формат ID пользователя";
  header("Location: {$base_path}pages/view_users.php");
  exit();
}

// Получаем текущие данные пользователя (сначала пользователь!)
try {
  $sql_user_select = "SELECT 
    u.*,
    e.last_name || ' ' || e.first_name || ' ' || e.middle_name AS client_employee_name
    FROM users u
    LEFT JOIN employees e ON u.id_employees = e.id
    WHERE u.id = :user_id";

  $stmt_select_user = $pdo->prepare($sql_user_select);
  $stmt_select_user->bindParam(':user_id', $user_id, PDO::PARAM_STR);
  $stmt_select_user->execute();
  $user = $stmt_select_user->fetch(PDO::FETCH_ASSOC);

  if (!$user) {
    $_SESSION['error_message'] = "Пользователь не найден";
    header("Location: {$base_path}pages/view_users.php");
    exit();
  }
} catch (PDOException $e) {
    die("Ошибка выполнения запроса: " . $e->getMessage());
}

// ---------- ЗАГРУЗКА СОТРУДНИКА (id_department + organization) ----------
$current_user_department_id = null;
$current_user_organization_id = null;
if (!empty($user['id_employees'])) {
  try {
    $stmt_emp = $pdo->prepare("SELECT id_department, id_organizations FROM employees WHERE id = :id");
    $stmt_emp->execute([':id' => $user['id_employees']]);
    $emp = $stmt_emp->fetch(PDO::FETCH_ASSOC);
    if ($emp) {
      $current_user_department_id = $emp['id_department'] ?? null;
      $current_user_organization_id = $emp['id_organizations'] ?? null;
    }
  } catch (PDOException $e) {
    // не фатально — просто оставим null
    $current_user_department_id = null;
    $current_user_organization_id = null;
  }
}

// ---------- СПИСОК ОТДЕЛОВ ----------
try {
  $departments_stmt = $pdo->query("SELECT id, name FROM departments ORDER BY name");
  $departments = $departments_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $departments = [];
}

// ---------- СПИСОК ОРГАНИЗАЦИЙ (Показываем все организации) ----------
try {
  $orgs_stmt = $pdo->query("SELECT id, name, okopf FROM organizations ORDER BY name");
  $organizations = $orgs_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $organizations = [];
}

// ---------- ОТДЕЛЫ, ГДЕ ПОЛЬЗОВАТЕЛЬ — РУКОВОДИТЕЛЬ ----------
try {
  $stmt_mgr = $pdo->prepare("
    SELECT department_id
    FROM approvers
    WHERE user_id = :uid AND is_manager = TRUE
  ");
  $stmt_mgr->execute([':uid' => $user_id]);
  $current_manager_departments = $stmt_mgr->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
  $current_manager_departments = [];
}

// ---------- ОРГАНИЗАЦИИ, ГДЕ ПОЛЬЗОВАТЕЛЬ — СЛУЖБА ЗАКАЗЧИКА ----------
try {
  $stmt_cs_orgs = $pdo->prepare("
    SELECT ao.organization_id
    FROM approvers_organizations ao
    JOIN approvers a ON ao.approver_id = a.id
    WHERE a.user_id = :uid AND a.is_customer_service = TRUE
  ");
  $stmt_cs_orgs->execute([':uid' => $user_id]);
  $current_customer_organizations = $stmt_cs_orgs->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
  $current_customer_organizations = [];
}

// ВАЖНО: НЕ делаем автоподстановку при загрузке.
// Если записей в approvers нет — пользователь НЕ считается руководителем/СЗ автоматически.

// ---------- POST ОБРАБОТКА ----------
if ($user_role === 'Администратор' || $user_role === 'Специалист'):
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'save') {
      // Получаем и очищаем данные
      $id = $_POST['id'] ?? '';
      $role = $_POST['role'] ?? '';
      $status = $_POST['status'] ?? '';
      $is_manager = isset($_POST['is_manager']) && $_POST['is_manager'] == '1';
      $manager_departments = $_POST['manager_departments'] ?? [];
      $is_customer_service = isset($_POST['is_customer_service']) && $_POST['is_customer_service'] == '1';
      $customer_organizations = $_POST['customer_service_organizations'] ?? [];

      // Валидация UUID
      if (!empty($id) && !validateUuid($id)) {
        $errors[] = "Неверный формат идентификатора пользователя";
      }

      if (empty($role)) {
        $errors[] = "Роль обязательна для заполнения";
      }

      // Если нет ошибок, сохраняем данные
      if (empty($errors)) {
        try {
          $pdo->beginTransaction();

          // Обновляем роль и статус
          $update_stmt = $pdo->prepare("UPDATE users SET role = :role, status = :status WHERE id = :id");
          $update_stmt->execute(['id' => $id, 'role' => $role, 'status' => $status]);

          // --------- Обновление прав руководителя в approvers ----------
          // Удаляем старые записи is_manager для этого пользователя
          $pdo->prepare("DELETE FROM approvers WHERE user_id = :uid AND is_manager = TRUE")
              ->execute([':uid' => $id]);

          if ($is_manager && !empty($manager_departments)) {
            // Вставляем по отделам
            $stmt_ins_mgr = $pdo->prepare("INSERT INTO approvers (user_id, department_id, is_manager, created_at) VALUES (:uid, :dep, TRUE, CURRENT_TIMESTAMP)");
            foreach ($manager_departments as $dep_id) {
              $stmt_ins_mgr->execute([':uid' => $id, ':dep' => $dep_id]);
            }
          }

          // --------- Обновление прав СЗ (is_customer_service) ----------
          // Сначала найдём/создадим базовую запись approvers для привязки организаций
          $approver_base_id = null;
          // ищем подходящую запись approvers для user_id (если уже есть строка с is_customer_service true — используем её)
          $stmt_find_approvers = $pdo->prepare("SELECT id, is_customer_service FROM approvers WHERE user_id = :uid");
          $stmt_find_approvers->execute([':uid' => $id]);
          $approvers_rows = $stmt_find_approvers->fetchAll(PDO::FETCH_ASSOC);

          foreach ($approvers_rows as $ar) {
            if (!empty($ar['is_customer_service'])) {
              $approver_base_id = $ar['id'];
              break;
            }
          }

          if ($is_customer_service && !$approver_base_id) {
            // Создадим базовую запись
            $ins_base = $pdo->prepare("INSERT INTO approvers (user_id, is_customer_service, created_at) VALUES (:uid, TRUE, CURRENT_TIMESTAMP) RETURNING id");
            $ins_base->execute([':uid' => $id]);
            $row = $ins_base->fetch(PDO::FETCH_ASSOC);
            $approver_base_id = $row['id'] ?? null;
          }

          if (!$is_customer_service && $approver_base_id) {
            // Сняли флаг СЗ — удаляем привязки и сбрасываем флаг
            $pdo->prepare("DELETE FROM approvers_organizations WHERE approver_id = :aid")->execute([':aid' => $approver_base_id]);
            $pdo->prepare("UPDATE approvers SET is_customer_service = FALSE WHERE id = :id")->execute([':id' => $approver_base_id]);
            $approver_base_id = null;
          }

          if ($is_customer_service && $approver_base_id) {
            // Обновим флаг и привязки
            $pdo->prepare("UPDATE approvers SET is_customer_service = TRUE WHERE id = :id")->execute([':id' => $approver_base_id]);

            // Удалим старые связки организаций
            $pdo->prepare("DELETE FROM approvers_organizations WHERE approver_id = :aid")->execute([':aid' => $approver_base_id]);

            // Вставим новые связки
            if (!empty($customer_organizations)) {
              $ins_org = $pdo->prepare("INSERT INTO approvers_organizations (approver_id, organization_id, created_at) VALUES (:aid, :org, CURRENT_TIMESTAMP)");
              foreach ($customer_organizations as $org_id) {
                $ins_org->execute([':aid' => $approver_base_id, ':org' => $org_id]);
              }
            }
          }

          $pdo->commit();

          // Перенаправление к списку пользователей
          header("Location: {$base_path}pages/view_users.php");
          exit();
        } catch (PDOException $e) {
          $pdo->rollBack();
          $errors[] = "Ошибка при обновлении пользователя: " . $e->getMessage();
        }
      }
    }

    // Обработка удаления пользователя
    if ($action === 'delete') {
      $id = $_POST['id'] ?? '';
      
      try {
        // Начинаем транзакцию для безопасного удаления
        $pdo->beginTransaction();
        
        // Сначала получаем id_employees для удаления связанного сотрудника
        $get_employee_id = $pdo->prepare("SELECT id_employees FROM users WHERE id = :id");
        $get_employee_id->execute([':id' => $id]);
        $employee_data = $get_employee_id->fetch(PDO::FETCH_ASSOC);
        
        // Удаляем пользователя из таблицы users
        $delete_user_stmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
        $delete_user_stmt->execute([':id' => $id]);
        
        if ($employee_data) {
          $employee_id = $employee_data['id_employees'];
          
          // Удаляем связанного сотрудника из таблицы employees
          $delete_employee_stmt = $pdo->prepare("DELETE FROM employees WHERE id = :id");
          $delete_employee_stmt->execute(['id' => $employee_id]);
        }
        
        // Подтверждаем транзакцию
        $pdo->commit();
        
        $_SESSION['success_message'] = "Пользователь успешно удален";
        header("Location: {$base_path}pages/view_users.php");
        exit();
        
      } catch (PDOException $e) {
        // Откатываем транзакцию в случае ошибки
        $pdo->rollBack();
        $errors[] = "Ошибка при удалении пользователя: " . $e->getMessage();
      }
    }

    if ($action === 'password_change') {
      // Логика для сохранения нового пароля
      $id = trim($_POST['id']);
      $password = trim($_POST['password']);
      
      // Проверка длины пароля
      if (strlen($password) < 8) {
        $errors[] = "Пароль должен содержать минимум 8 символов";
      } else {
        $salt = bin2hex(random_bytes(16));
        $hashed_password = password_hash($password . $salt, PASSWORD_DEFAULT);

        $update_password_stmt = $pdo->prepare("UPDATE users SET password = :password, salt = :salt WHERE id = :id");
        $update_password_stmt->execute(['id' => $id, 'password' => $hashed_password, 'salt' => $salt]);
        
        $_SESSION['success_message'] = "Пароль успешно изменен";
        header("Location: {$base_path}pages/view_users.php");
        exit();
      }
    }
  }
endif;

// Формирование контента страницы
if ($user_role === "Администратор" || $user_role === "Специалист"):

// Форма для редактирования пользователя
$content = '<form method="POST" action="" autocomplete="off">';

// Вывод сообщений об ошибках
if (!empty($errors)) {
  $content .= '<div class="error-message">';
  foreach ($errors as $error) {
    $content .= '<p>' . safeEcho($error) . '</p>';
  }
  $content .= '</div>';
}

// Скрытое поле ID
$content .= '<input type="hidden" name="id" value="' . safeEcho($user_id) . '">' ;

// Верхний блок с двумя колонками
$content .= '<div class="form-row">';

// ------------------- ЛЕВАЯ КОЛОНКА -------------------
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title">Основная информация</div>';

// Статус
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="status">Статус <span class="required"></span></label>';
$content .= '
  <select name="status" id="status" required>
    <option value="Активный" '.($user['status']==='Активный'?'selected':'').'>Активный</option>
    <option value="Декретный отпуск" '.($user['status']==='Декретный отпуск'?'selected':'').'>Декретный отпуск</option>
    <option value="Уволен" '.($user['status']==='Уволен'?'selected':'').'>Уволен</option>
  </select>';
$content .= '</div>';

// ФИО
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label>Пользователь:</label>';
$content .= '<input type="text" value="'.safeEcho($user['client_employee_name']).'" readonly>';
$content .= '</div>';

// Логин
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label>Логин:</label>';
$content .= '<input type="text" value="'.safeEcho($user['login']).'" readonly>';
$content .= '</div>';

$content .= '</div>'; // конец левой колонки

// ------------------- ПРАВАЯ КОЛОНКА -------------------
$content .= '<div class="form-column">';
$content .= '<div class="form-section-title">Права и доступы</div>';

// Роль
$content .= '<div class="autocomplete-field" data-autocomplete>';
$content .= '<label for="role">Роль <span class="required"></span></label>';
$content .= '<select name="role" id="role" required>';

if ($user_role === "Администратор") {
  $roles = [
    "Администратор","Диспетчер","Исполнитель","Специалист",
    "Служба заказчика","Пользователь","Кладовщик","Новый"
  ];
} else {
  $roles = ["Пользователь","Новый"];
}

foreach ($roles as $r) {
  $sel = $user['role'] === $r ? 'selected' : '';
  $content .= '<option value="'.$r.'" '.$sel.'>'.$r.'</option>';
}

$content .= '</select>';
$content .= '</div>';

// Чекбокс руководителя (открывает модалку)
$isManager = !empty($current_manager_departments);

$content .= '
<div class="approval-main-toggle">
  <label style="display:flex; align-items:center; gap:6px;">
    <input type="checkbox" id="is_manager_main" name="is_manager" value="1" '.($isManager ? 'checked' : '').'>
    <span>Пользователь является руководителем</span>

    <button type="button" id="manager_edit_btn" class="edit-small-btn"
            style="'.($isManager ? '' : 'display:none;').'"
            onclick="openManagerModal(true)">
      Изменить
    </button>
  </label>
</div>';

$selectedManagerNames = [];
foreach ($departments as $dep) {
    if (in_array($dep["id"], $current_manager_departments)) {
        $selectedManagerNames[] = $dep["name"];
    }
}

$content .= '
<div id="manager_selected_list" class="selected-items" style="'.(!empty($selectedManagerNames) ? '' : 'display:none;').'">
  '.(!empty($selectedManagerNames) ? 'Выбрано: '.safeEcho(implode(", ", $selectedManagerNames)) : '').'
</div>

<div id="manager_departments_block" style="display:none;">';

foreach ($departments as $d) {
    $checked = in_array($d["id"], $current_manager_departments) ? "checked" : "";
    $content .= '
      <label style="display:none;">
        <input type="checkbox" name="manager_departments[]" value="'.$d["id"].'" '.$checked.'>
      </label>';
}

$content .= '</div>';

// Чекбокс Служба заказчика (открывает модалку)
$isCustomer = !empty($current_customer_organizations);

$content .= '
<div class="approval-main-toggle" style="margin-top:10px;">
  <label style="display:flex; align-items:center; gap:6px;">
    <input type="checkbox" id="is_customer_service" name="is_customer_service" value="1" '.($isCustomer ? 'checked' : '').'>
    <span>Пользователь — Служба заказчика</span>

    <button type="button" id="customer_edit_btn" class="edit-small-btn"
            style="'.($isCustomer ? '' : 'display:none;').'"
            onclick="openCustomerModal(true)">
      Изменить
    </button>
  </label>
</div>';

$selectedCustNames = [];
foreach ($organizations as $org) {
    if (in_array($org["id"], $current_customer_organizations)) {
        $selectedCustNames[] = $org["name"];
    }
}

$content .= '
<div id="customer_selected_list" class="selected-items" style="'.(!empty($selectedCustNames) ? '' : 'display:none;').'">
  '.(!empty($selectedCustNames) ? 'Выбрано: '.safeEcho(implode(", ", $selectedCustNames)) : '').'
</div>

<div id="customer_orgs_block" style="display:none;">';

foreach ($organizations as $o) {
    $checked = in_array($o["id"], $current_customer_organizations) ? "checked" : "";
    $content .= '
      <label style="display:none;">
        <input type="checkbox" name="customer_service_organizations[]" value="'.$o["id"].'" '.$checked.'>
      </label>';
}

$content .= '</div>';

$content .= '</div>'; // конец правой колонки

$content .= '</div>'; // конец form-row

$content .= '<div class="form-actions">';
$content .= '<button type="submit" name="action" class="action-button" value="save" onclick="return confirm(\'Введенные данные верны?\');">Сохранить</button>';
if ($user_role === 'Администратор'){	
 $content .= '<button type="submit" name="action" class="delete-button" value="delete" onclick="return confirm(\'Вы уверены, что хотите удалить этого пользователя? Это действие нельзя отменить.\');">Удалить</button>';
}
$content .= '</div>';
$content .= '</form>';

// Модальное окно смены пароля
$content .= '<button type="button" class="pass_change_btn" onclick="openPasswordModal()">Задать новый пароль</button>';

$content .= '
<!-- Модальное окно смены пароля -->
<div id="passwordModal" class="modern-modal">
    <div class="modal-overlay-modern" onclick="closePasswordModal()"></div>
    <div class="modal-container-modern">
        <div class="modal-header-modern">
            <div class="modal-title-modern">
                <i class="fas fa-key"></i>
                <h3>Смена пароля</h3>
            </div>
            <button class="modal-close-modern" onclick="closePasswordModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body-modern">
            <div class="password-notice">
                <i class="fas fa-info-circle"></i>
                <span>Пароль должен содержать минимум 8 символов</span>
            </div>
            <form method="POST" name="password_change" class="password-form-modern" onsubmit="return validatePassword()">
                <input type="hidden" name="id" value="' . safeEcho($user_id) . '">
                <input type="hidden" name="action" value="password_change">
                
                <div class="form-group-modern">
                    <label for="newPassword" class="form-label-modern">Новый пароль</label>
                    <div class="input-wrapper">
                        <input type="password" id="newPassword" name="password" required minlength="8" 
                               placeholder="Введите новый пароль">
                        <button type="button" class="password-toggle-modern" onclick="togglePassword(\'newPassword\')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="form-group-modern">
                    <label for="confirmPassword" class="form-label-modern">Подтверждение пароля</label>
                    <div class="input-wrapper">
                        <input type="password" id="confirmPassword" required minlength="8" 
                               placeholder="Повторите новый пароль">
                        <button type="button" class="password-toggle-modern" onclick="togglePassword(\'confirmPassword\')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="form-actions-modern">
                    <button type="button" class="btn-modern cancel" onclick="closePasswordModal()">
                        Отмена
                    </button>
                    <button type="submit" class="btn-modern primary">
                        Сохранить пароль
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>';

// ------------------------- МОДАЛКИ ВЫБОРА -------------------------

// Модалка выбора отделов (руководитель)
$content .= '
<!-- Модальное окно выбора отделов -->
<div id="managerModal" class="modern-modal">
    <div class="modal-overlay-modern" onclick="cancelManagerModal()"></div>
    <div class="modal-container-modern">

        <div class="modal-header-modern">
            <div class="modal-title-modern">
                <i class="fas fa-sitemap"></i>
                <h3>Выбор отделов</h3>
            </div>
            <button class="modal-close-modern" onclick="cancelManagerModal(false)">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div class="modal-body-modern">
            <div class="modal-list-block">
';
foreach ($departments as $dep) {
    $isChecked = in_array($dep['id'], $current_manager_departments) ? 'checked' : '';
    $content .= '
                <label class="modal-checkbox-item">
                    <input type="checkbox" name="manager_departments_modal[]" value="'.$dep['id'].'" '.$isChecked.'>
                    '.$dep['name'].'
                </label>
    ';
}
$content .= '
            </div>

            <div class="form-actions-modern">
                <button type="button" class="btn-modern cancel" onclick="cancelManagerModal(false)">Отмена</button>
                <button type="button" class="btn-modern primary" onclick="applyManagerDepartments()">Готово</button>
            </div>

        </div>
    </div>
</div>';

// Модалка выбора организаций (Служба заказчика)
$content .= '
<!-- Модальное окно выбора организаций -->
<div id="customerModal" class="modern-modal">
    <div class="modal-overlay-modern" onclick="cancelCustomerModal()"></div>
    <div class="modal-container-modern">

        <div class="modal-header-modern">
            <div class="modal-title-modern">
                <i class="fas fa-building"></i>
                <h3>Выбор организаций</h3>
            </div>
            <button class="modal-close-modern" onclick="cancelCustomerModal(false)">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div class="modal-body-modern">
            <div class="modal-list-block">
';
foreach ($organizations as $org) {
    $isChecked = in_array($org['id'], $current_customer_organizations) ? 'checked' : '';
    $content .= '
                <label class="modal-checkbox-item">
                    <input type="checkbox" name="customer_orgs_modal[]" value="'.$org['id'].'" '.$isChecked.'>
                    '.$org['okopf'].' '.$org['name'].'
                </label>
    ';
}
$content .= '
            </div>

            <div class="form-actions-modern">
                <button type="button" class="btn-modern cancel" onclick="cancelCustomerModal(false)">Отмена</button>
                <button type="button" class="btn-modern primary" onclick="applyCustomerOrgs()">Готово</button>
            </div>

        </div>
    </div>
</div>';

// JavaScript
$content .= '
<script>
/* =====================================================================
   ================ МОДАЛКИ: ПАРОЛЬ / РУКОВОДИТЕЛЬ / СЗ ================
   ===================================================================== */

/* ---------- Модалка смены пароля ---------- */
function openPasswordModal() {
  const m = document.getElementById("passwordModal");
  if (!m) return;
  m.classList.add("active");
  document.body.style.overflow = "hidden";
}
function closePasswordModal() {
  const m = document.getElementById("passwordModal");
  if (!m) return;
  m.classList.remove("active");
  document.body.style.overflow = "";
  const np = document.getElementById("newPassword");
  const cp = document.getElementById("confirmPassword");
  if (np) np.value = "";
  if (cp) cp.value = "";
}
function togglePassword(inputId) {
  const input = document.getElementById(inputId);
  if (!input) return;
  const icon = input.parentNode.querySelector("i");
  if (input.type === "password") {
    input.type = "text";
    if (icon) icon.className = "fas fa-eye-slash";
  } else {
    input.type = "password";
    if (icon) icon.className = "fas fa-eye";
  }
}
function validatePassword() {
  const newPassword = (document.getElementById("newPassword") || {}).value || "";
  const confirmPassword = (document.getElementById("confirmPassword") || {}).value || "";
  if (newPassword.length < 8) { alert("Пароль должен содержать минимум 8 символов"); return false; }
  if (newPassword !== confirmPassword) { alert("Пароли не совпадают"); return false; }
  return confirm("Вы уверены, что хотите сменить пароль пользователю?");
}

/* ---------- Переменные состояния (до клика) ---------- */
let preManagerToggleState = false;
let preCustomerToggleState = false;

/* ---------- Синхронизация модалка <-> скрытые чекбоксы и отображение строки "Выбрано" ---------- */
function syncManagerModalToHidden() {
  const modal = document.querySelectorAll("#managerModal input[name=\'manager_departments_modal[]\']");
  const hidden = document.querySelectorAll("#manager_departments_block input[name=\'manager_departments[]\']");
  hidden.forEach(h => h.checked = false);
  modal.forEach(m => {
    if (m.checked) {
      const h = document.querySelector("#manager_departments_block input[value=\'" + m.value + "\']");
      if (h) h.checked = true;
    }
  });
}
function syncCustomerModalToHidden() {
  const modal = document.querySelectorAll("#customerModal input[name=\'customer_orgs_modal[]\']");
  const hidden = document.querySelectorAll("#customer_orgs_block input[name=\'customer_service_organizations[]\']");
  hidden.forEach(h => h.checked = false);
  modal.forEach(m => {
    if (m.checked) {
      const h = document.querySelector("#customer_orgs_block input[value=\'" + m.value + "\']");
      if (h) h.checked = true;
    }
  });
}
function updateManagerSelectedList() {
  const block = document.getElementById("manager_selected_list");
  if (!block) return;
  const vals = Array.from(document.querySelectorAll("#managerModal input[name=\'manager_departments_modal[]\']:checked"))
    .map(x => x.parentNode.textContent.trim());
  block.textContent = vals.length ? "Выбрано: " + vals.join(", ") : "";
  block.style.display = vals.length ? "block" : "none";
  // показать / скрыть кнопку Изменить
  const editBtn = document.getElementById("manager_edit_btn");
  if (editBtn) editBtn.style.display = vals.length ? "inline-block" : "none";
}
function updateCustomerSelectedList() {
  const block = document.getElementById("customer_selected_list");
  if (!block) return;
  const vals = Array.from(document.querySelectorAll("#customerModal input[name=\'customer_orgs_modal[]\']:checked"))
    .map(x => x.parentNode.textContent.trim());
  block.textContent = vals.length ? "Выбрано: " + vals.join(", ") : "";
  block.style.display = vals.length ? "block" : "none";
  const editBtn = document.getElementById("customer_edit_btn");
  if (editBtn) editBtn.style.display = vals.length ? "inline-block" : "none";
}

/* ---------- Открытие модалок ---------- */
function openManagerModal() {
  const modal = document.getElementById("managerModal");
  if (!modal) return;
  // перед открытием синхронизируем состояния из скрытых чекбоксов -> модалка
  document.querySelectorAll("#manager_departments_block input[name=\'manager_departments[]\']").forEach(function(h) {
    const m = document.querySelector("#managerModal input[value=\'" + h.value + "\']");
    if (m) m.checked = h.checked;
  });
  modal.classList.add("active");
  document.body.style.overflow = "hidden";
}
function openCustomerModal() {
  const modal = document.getElementById("customerModal");
  if (!modal) return;
  document.querySelectorAll("#customer_orgs_block input[name=\'customer_service_organizations[]\']").forEach(function(h) {
    const m = document.querySelector("#customerModal input[value=\'" + h.value + "\']");
    if (m) m.checked = h.checked;
  });
  modal.classList.add("active");
  document.body.style.overflow = "hidden";
}

/* ---------- Применение выбора (кнопка Готово) ---------- */
function applyManagerDepartments() {
  syncManagerModalToHidden();
  updateManagerSelectedList();
  closeManagerModal(true);
}
function applyCustomerOrgs() {
  syncCustomerModalToHidden();
  updateCustomerSelectedList();
  closeCustomerModal(true);
}

/* ---------- Закрытие/отмена модалок (логика восстановления) ---------- */
function closeManagerModal(apply = false) {
  const toggle = document.getElementById("is_manager_main");
  // если отмена (apply=false) и до клика галочка была выключена (preManagerToggleState==false),
  // то убрать галочку и очистить скрытые значения
  if (!apply && !preManagerToggleState) {
    if (toggle) toggle.checked = false;
    document.querySelectorAll("#manager_departments_block input[name=\'manager_departments[]\']").forEach(cb => cb.checked = false);
    document.querySelectorAll("#managerModal input[name=\'manager_departments_modal[]\']").forEach(cb => cb.checked = false);
    const list = document.getElementById("manager_selected_list"); if (list) { list.textContent = ""; list.style.display = "none"; }
    const editBtn = document.getElementById("manager_edit_btn"); if (editBtn) editBtn.style.display = "none";
  } else {
    // если отмена, но чекбокс был установлен до — вернуть модалку к состоянию скрытых чекбоксов
    document.querySelectorAll("#manager_departments_block input[name=\'manager_departments[]\']").forEach(function(hcb) {
      const m = document.querySelector("#managerModal input[value=\'" + hcb.value + "\']");
      if (m) m.checked = hcb.checked;
    });
    updateManagerSelectedList();
  }
  const modal = document.getElementById("managerModal");
  if (modal) modal.classList.remove("active");
  document.body.style.overflow = "";
}
function closeCustomerModal(apply = false) {
  const toggle = document.getElementById("is_customer_service");
  if (!apply && !preCustomerToggleState) {
    if (toggle) toggle.checked = false;
    document.querySelectorAll("#customer_orgs_block input[name=\'customer_service_organizations[]\']").forEach(cb => cb.checked = false);
    document.querySelectorAll("#customerModal input[name=\'customer_orgs_modal[]\']").forEach(cb => cb.checked = false);
    const list = document.getElementById("customer_selected_list"); if (list) { list.textContent = ""; list.style.display = "none"; }
    const editBtn = document.getElementById("customer_edit_btn"); if (editBtn) editBtn.style.display = "none";
  } else {
    document.querySelectorAll("#customer_orgs_block input[name=\'customer_service_organizations[]\']").forEach(function(hcb) {
      const m = document.querySelector("#customerModal input[value=\'" + hcb.value + "\']");
      if (m) m.checked = hcb.checked;
    });
    updateCustomerSelectedList();
  }
  const modal = document.getElementById("customerModal");
  if (modal) modal.classList.remove("active");
  document.body.style.overflow = "";
}
function cancelManagerModal() { closeManagerModal(false); }
function cancelCustomerModal() { closeCustomerModal(false); }

/* =====================================================================
   ======================= ОБЩИЕ ОБРАБОТЧИКИ ===========================
   ===================================================================== */
document.addEventListener("DOMContentLoaded", function() {

  const managerToggle = document.getElementById("is_manager_main");
  const customerToggle = document.getElementById("is_customer_service");
  const managerModal = document.getElementById("managerModal");
  const customerModal = document.getElementById("customerModal");

  /* 1) mousedown — запомнить состояние до клика (нужно для восстановления при отмене) */
  if (managerToggle) {
    managerToggle.addEventListener("mousedown", function() {
      preManagerToggleState = managerToggle.checked;
    });
  }
  if (customerToggle) {
    customerToggle.addEventListener("mousedown", function() {
      preCustomerToggleState = customerToggle.checked;
    });
  }

  /* 2) change — если пользователь поставил галочку — автоподстановка и открытие модалки */
  if (managerToggle) {
    managerToggle.addEventListener("change", function() {
      if (managerToggle.checked) {
        // автоподстановка своего отдела (если есть)
        const userDep = "' . safeEcho($current_user_department_id) . '";
        if (userDep) {
          document.querySelectorAll("#managerModal input[name=\'manager_departments_modal[]\']").forEach(cb => cb.checked = (cb.value === userDep));
        } else {
          // если своего отдела нет — оставляем модалку без автоотметок (пользователь выберет сам)
          document.querySelectorAll("#managerModal input[name=\'manager_departments_modal[]\']").forEach(cb => cb.checked = false);
        }
        updateManagerSelectedList();
        openManagerModal();
      } else {
        // сняли галочку вручную — убрать все выбранные
        document.querySelectorAll("#manager_departments_block input[name=\'manager_departments[]\']").forEach(cb => cb.checked = false);
        const list = document.getElementById("manager_selected_list"); if (list) { list.textContent = ""; list.style.display = "none"; }
        const editBtn = document.getElementById("manager_edit_btn"); if (editBtn) editBtn.style.display = "none";
      }
    });
  }

  if (customerToggle) {
    customerToggle.addEventListener("change", function() {
      if (customerToggle.checked) {
        const userOrg = "' . safeEcho($current_user_organization_id) . '";
        if (userOrg) {
          document.querySelectorAll("#customerModal input[name=\'customer_orgs_modal[]\']").forEach(cb => cb.checked = (cb.value === userOrg));
        } else {
          document.querySelectorAll("#customerModal input[name=\'customer_orgs_modal[]\']").forEach(cb => cb.checked = false);
        }
        updateCustomerSelectedList();
        openCustomerModal();
      } else {
        document.querySelectorAll("#customer_orgs_block input[name=\'customer_service_organizations[]\']").forEach(cb => cb.checked = false);
        const list = document.getElementById("customer_selected_list"); if (list) { list.textContent = ""; list.style.display = "none"; }
        const editBtn = document.getElementById("customer_edit_btn"); if (editBtn) editBtn.style.display = "none";
      }
    });
  }

  /* 3) Overlay (клик вне контейнера) — закрытие с логикой отмены */
  if (managerModal) {
    const overlay = managerModal.querySelector(".modal-overlay-modern");
    if (overlay) overlay.addEventListener("click", function(){ closeManagerModal(false); });
    // крестик и кнопки Отмена у нас в разметке уже вызывают cancelManagerModal / cancelCustomerModal
  }
  if (customerModal) {
    const overlay = customerModal.querySelector(".modal-overlay-modern");
    if (overlay) overlay.addEventListener("click", function(){ closeCustomerModal(false); });
  }

  /* 4) Esc — закрытие */
  document.addEventListener("keydown", function(e) {
    if (e.key === "Escape") {
      if (managerModal && managerModal.classList.contains("active")) closeManagerModal(false);
      if (customerModal && customerModal.classList.contains("active")) closeCustomerModal(false);
      const pwd = document.getElementById("passwordModal");
      if (pwd && pwd.classList.contains("active")) closePasswordModal();
    }
  });

  /* 5) Инициализация: при загрузке синхронизируем модалки со скрытыми значениями */
  (function initialSync() {
    // manager
    document.querySelectorAll("#manager_departments_block input[name=\'manager_departments[]\']").forEach(function(h) {
      const m = document.querySelector("#managerModal input[value=\'" + h.value + "\']");
      if (m) m.checked = h.checked;
    });
    updateManagerSelectedList();

    // customer
    document.querySelectorAll("#customer_orgs_block input[name=\'customer_service_organizations[]\']").forEach(function(h) {
      const m = document.querySelector("#customerModal input[value=\'" + h.value + "\']");
      if (m) m.checked = h.checked;
    });
    updateCustomerSelectedList();
  })();

});
</script>';

endif;

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_edit_add.php';
?>
