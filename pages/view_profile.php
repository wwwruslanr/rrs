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

$pageTitle = "Профиль";

$user_role = $_SESSION['role'] ?? '';
$user_id = $_SESSION['id_employees'] ?? '';
$selected_id = $_SESSION['id'] ?? '';

if (empty($user_role)) {
    header("Location: {$base_path}index.php");
    exit();
}

// Исправленный запрос с учетом структуры таблицы departments
$query = "SELECT
e.id,
e.last_name,
e.first_name,
e.middle_name,
e.email,
e.position,
e.work_phone,
e.mobile_phone,
e.workplace,
o.name AS organization_name,
o.okopf,
u.id,
u.password,
u.salt,
u.role,
d.id AS department_id,
d.name AS department_name,
parent_d.name AS parent_department_name
FROM employees e
LEFT JOIN organizations o ON e.id_organizations = o.id
LEFT JOIN users u ON u.id_employees = e.id
LEFT JOIN departments d ON e.id_department = d.id
LEFT JOIN departments parent_d ON d.parent_department_id = parent_d.id
WHERE e.id = :user_id";

$stmt = $pdo->prepare($query);
$stmt->execute(['user_id' => $user_id]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    header("Location: {$base_path}index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'password_change') {
    $selected_id = $_POST['id'];
    $password = $_POST['password'];
    $salt = bin2hex(random_bytes(16));
    $hashed_password = password_hash($password . $salt, PASSWORD_DEFAULT);

    $update_password_stmt = $pdo->prepare("UPDATE users SET password = :password, salt = :salt WHERE id = :id");
    $update_password_stmt->execute(['id' => $selected_id, 'password' => $hashed_password, 'salt' => $salt]);
        
    header("Location: {$base_path}logout.php");
    exit();
}

// Проверяем заполнены ли обязательные поля (обязательные для роли Новый)
$required_filled =
    !empty($profile['last_name']) &&
    !empty($profile['first_name']) &&
    !empty($profile['email']) &&
    !empty($profile['mobile_phone']) &&
    !empty($profile['workplace']) &&
    !empty($profile['organization_name']) &&
    !empty($profile['department_name']) &&
    !empty($profile['position']);

// Текст под кнопкой
if ($user_role === 'Новый') {
    $btn_subtext = 'Для нового пользователя';
} else {
    $btn_subtext = 'Закрепление нового оборудования';
}

// Поведение при клике
if ($user_role === 'Новый' && !$required_filled) {
    // Профиль не заполнен — предупреждаем
    $onclick = "alert('Чтобы закрепить технику, заполните все обязательные поля профиля.');";
} else {
    // Все роли переходят на создание соглашения
    $onclick = "location.href='{$base_path}tickets/add_approval.php?action=bind_equipment'";
}

$content = '
<div class="modern-profile">
    <!-- Заголовок страницы -->
    <div class="page-header-modern">
        <h1 class="page-title"><i class="fas fa-user-circle"></i> Профиль</h1>
    </div>

    <!-- Заголовок профиля -->
    <div class="profile-header-modern">
        <div class="header-content">
            <div class="user-avatar-modern">
                <div class="avatar-container">
                    <i class="fas fa-user"></i>
                </div>
            </div>
            <div class="user-info-main">
                <h2 class="user-name-modern">' . safeEcho($profile['last_name'] . ' ' . $profile['first_name'] . ' ' . $profile['middle_name']) . '</h2>
                <div class="user-role-modern">
                    <span class="role-badge-profile">' . safeEcho($profile['role']) . '</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Основной контент -->
    <div class="profile-content-modern">
        <div class="content-grid">
         <!-- Карточка организационной структуры -->
            <div class="modern-card">
                <div class="card-header-modern">
                    <div class="card-icon-modern">
                        <i class="fas fa-sitemap"></i>
                    </div>
                    <h3>Организационная структура</h3>
                </div>
                <div class="card-body">
                    <div class="info-row-modern">
                        <div class="info-item-modern full-width">
                            <div class="info-label-modern">
                                <i class="fas fa-network-wired"></i>
                                <span>Организация</span>
                            </div>
                            <div class="org-structure-path">
                                ' . safeEcho($profile['organization_name']) . 
                                (!empty($profile['parent_department_name']) ? ' / ' . safeEcho($profile['parent_department_name']) : '') . 
                                (!empty($profile['department_name']) ? ' / ' . safeEcho($profile['department_name']) : '') . '
                            </div>
                        </div>
                    </div>
                    <div class="info-row-modern">
                        <div class="info-item-modern full-width">
                            <div class="info-label-modern">
                                <i class="fas fa-user-tie"></i>
                                <span>Должность</span>
                            </div>
                            <div class="info-value-modern">' . safeEcho($profile['position']) . '</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Карточка контактов -->
            <div class="modern-card">
                <div class="card-header-modern">
                    <div class="card-icon-modern">
                        <i class="fas fa-address-book"></i>
                    </div>
                    <h3>Контактная информация</h3>
                </div>
                <div class="card-body">
                    <div class="info-row-modern">
                        <div class="info-item-modern">
                            <div class="info-label-modern">
                                <i class="fas fa-envelope"></i>
                                <span>Email</span>
                            </div>
                            <div class="info-value-modern">' . safeEcho($profile['email']) . '</div>
                        </div>
                    </div>
                    <div class="info-row-modern">
                        <div class="info-item-modern">
                            <div class="info-label-modern">
                                <i class="fas fa-phone"></i>
                                <span>Рабочий телефон</span>
                            </div>
                            <div class="info-value-modern">' . safeEcho($profile['work_phone'] ?? 'Не указан') . '</div>
                        </div>
                        <div class="info-item-modern">
                            <div class="info-label-modern">
                                <i class="fas fa-mobile-alt"></i>
                                <span>Мобильный телефон</span>
                            </div>
                            <div class="info-value-modern">' . safeEcho($profile['mobile_phone'] ?? 'Не указан') . '</div>
                        </div>
                    </div>
                    <div class="info-row-modern">
                        <div class="info-item-modern full-width">
                            <div class="info-label-modern">
                                <i class="fas fa-desktop"></i>
                                <span>Местоположение</span>
                            </div>
                            <div class="info-value-modern">' . safeEcho($profile['workplace'] ?? 'Не указано') . '</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Кнопки действий внизу -->
    <div class="profile-actions-bottom">
        <div class="actions-section-header">
            <h3 class="actions-title"><i class="fas fa-rocket"></i> Действия</h3>
        </div>
        <div class="actions-container">
            <button class="action-btn-bottom primary" onclick="location.href=\'' . $base_path . 'profile/edit_profile.php?action=edit_profile&id=' . $profile['id'] . '\'">
                <div class="btn-icon-bottom">
                    <i class="fas fa-edit"></i>
                </div>
                <div class="btn-text-bottom">
                    <span class="btn-title-bottom">Редактировать профиль</span>
                    <span class="btn-description-bottom">Обновить личные данные</span>
                </div>
            </button>

            <button class="action-btn-bottom secondary" onclick="openPasswordModal()">
                <div class="btn-icon-bottom">
                    <i class="fas fa-key"></i>
                </div>
                <div class="btn-text-bottom">
                    <span class="btn-title-bottom">Сменить пароль</span>
                    <span class="btn-description-bottom">Обновить пароль учетной записи</span>
                </div>
            </button>

            <button class="action-btn-bottom tertiary" onclick="' . $onclick . '">
                <div class="btn-icon-bottom">
                    <i class="fas fa-paperclip"></i>
                </div>
                <div class="btn-text-bottom">
                    <span class="btn-title-bottom">Закрепить технику</span>
                    <span class="btn-description-bottom">' . $btn_subtext . '</span>
                </div>
            </button>
        </div>
    </div>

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
                <input type="hidden" name="id" value="' . $selected_id . '">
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
</div>

<script>
function openPasswordModal() {
    document.getElementById("passwordModal").classList.add("active");
    document.body.style.overflow = "hidden";
}

function closePasswordModal() {
    document.getElementById("passwordModal").classList.remove("active");
    document.body.style.overflow = "";
    document.getElementById("newPassword").value = "";
    document.getElementById("confirmPassword").value = "";
}

function togglePassword(inputId) {
    const input = document.getElementById(inputId);
    const icon = input.parentNode.querySelector("i");
    
    if (input.type === "password") {
        input.type = "text";
        icon.className = "fas fa-eye-slash";
    } else {
        input.type = "password";
        icon.className = "fas fa-eye";
    }
}

function validatePassword() {
    const newPassword = document.getElementById("newPassword").value;
    const confirmPassword = document.getElementById("confirmPassword").value;
    
    if (newPassword.length < 8) {
        alert("Пароль должен содержать минимум 8 символов");
        return false;
    }
    
    if (newPassword !== confirmPassword) {
        alert("Пароли не совпадают");
        return false;
    }
    
    return confirm("Вы уверены, что хотите сменить пароль? После смены потребуется повторный вход.");
}

// Анимация появления карточек
document.addEventListener("DOMContentLoaded", function() {
    const cards = document.querySelectorAll(".modern-card");
    cards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
        card.classList.add("animate-in");
    });
});
</script>';

include_once __DIR__ . DIRECTORY_SEPARATOR . '../templates/template_default.php';
?>