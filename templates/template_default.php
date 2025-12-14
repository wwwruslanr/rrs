<?php
// Показ ошибок
ini_set("error_reporting", E_ALL);
ini_set("display_errors", 1);
ini_set("display_startup_errors", 1);

include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/function.php'; // Подключение функций
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/config.php'; // Подключение конфигурационного файла, содержащего настройки приложения

// Определяем текущую страницу для активного пункта меню
$current_page = basename($_SERVER['PHP_SELF'], '.php');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo $pageTitle; ?></title> <!--Динамическое название вкладки-->
  <link rel="icon" type="image/x-icon" href="<?php echo $base_path; ?>images/logo.png"> <!--Иконка на вкладке-->
  <link rel="stylesheet" href="<?php echo $base_path; ?>css/template_default.css"> <!--Подключение css файла-->
  <link rel="stylesheet" href="<?php echo $base_path; ?>css/all.min.css"> <!--Подключение css файла-->
  <script src="<?php echo $base_path; ?>scripts/jquery/jquery-3.7.1.min.js"></script> <!--Подключение jQuery файла-->
</head>
<body>
<div class="pagewrap">
  <!--Шапка сайта-->
  <header class="header">
    <div class="header-left">
      <img src="<?php echo $base_path; ?>images/logo.png" alt="Логотип" id="logo">
      <div class="site-info">
        <span class="site-name">Разумные Решения Поддержка</span>
      </div>

      <!-- Добавление динамической кнопки -->
      <?php 
        echo '<div class="header_add_button">
        ' . ($header_add_button ?? ''). '
        </div>';
      ?>
    </div>

    <?php if ($current_page !== 'view_profile'): ?>
        <!-- Добавление динамического поля поиска -->
        <div class="header-right">
            <form class="search-form" method="POST" action="">
                <!-- Добавляем скрытые поля для сохранения фильтров -->
                <input type="hidden" name="status_filter" value="<?php echo htmlspecialchars($status_filter ?? 'all'); ?>">
                <input type="hidden" name="urgency_filter" value="<?php echo htmlspecialchars($urgency_filter ?? 'all'); ?>">
                <input type="hidden" name="scope_filter" value="<?php echo htmlspecialchars($scope_filter ?? 'my'); ?>">
                
                <div class="text-field text-field__icon">
                    <!-- Кнопка для очистки поля поиска -->
                    <button type="button" id="clearButton" onclick="clearSearchInput()" class="clear-button" title="Очистить поиск"></button>
                    
                    <input type="text" name="search" id="searchInput" class="search-text-field__input search-input"
                    <?php echo 'value="' . safeEcho($search_query ?? '') . '" placeholder="' . ($search_placeholder ?? 'Поиск...') . '"'; ?>>
                    
                    <button type="submit" class="text-field__aicon search-button" title="Выполнить поиск">
                        <i class="fas fa-search"></i>
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>
  </header>

  <!-- Основной контейнер -->
  <div class="main-container">
    <!-- Боковое меню -->
    <aside id="sidebar" class="sidebar">
      <nav class="sidebar-nav">
        <ul class="menu">
        <!-- Кнопка открытия меню -->
          <li>
            <button id="menu-toggle" class="menu-button">
              <i class="fas fa-bars"></i>
            </button>
          </li>
          <!-- Профиль -->
          <li>
            <a href="<?php echo $base_path; ?>pages/view_profile.php" title="Профиль" class="<?php echo $current_page === 'view_profile' ? 'active' : ''; ?>">
              <i class="fas fa-user-circle"></i>
              <span class="nav-text">Профиль</span>
            </a>
          </li>
          <?php if ($_SESSION['role'] !== 'Новый'): ?>
          <!-- Заявки -->
          <li>
            <a href="<?php echo $base_path; ?>pages/view_tickets.php" title="Заявки" class="<?php echo $current_page === 'view_tickets' ? 'active' : ''; ?>">
              <i class="fas fa-clipboard"></i>
              <span class="nav-text">Заявки</span>
            </a>
          </li>
          <!-- Оборудование -->
          <li>
            <a href="<?php echo $base_path; ?>pages/view_equipments.php" title="Оборудование" class="<?php echo $current_page === 'view_equipments' ? 'active' : ''; ?>">
              <i class="fas fa-desktop"></i>
              <span class="nav-text">Оборудование</span>
            </a>
          </li>
          <?php endif; ?>
          <?php if ($_SESSION['role'] === 'Администратор' || $_SESSION['role'] === 'Диспетчер' || 
          $_SESSION['role'] === 'Служба заказчика' || $_SESSION['role'] === 'Исполнитель' || $_SESSION['role'] === 'Специалист' || $_SESSION['role'] === 'Кладовщик'): ?>
          <!-- Организации -->
          <li>
            <a href="<?php echo $base_path; ?>pages/view_organizations.php" title="Организации" class="<?php echo $current_page === 'view_organizations' ? 'active' : ''; ?>">
              <i class="fas fa-bank"></i>
              <span class="nav-text">Организации</span>
            </a>
          </li>
          <?php endif; ?>
          <?php if ($_SESSION['role'] === 'Администратор' || $_SESSION['role'] === 'Специалист'): ?>
          <!-- Пользователи -->
          <li>
            <a href="<?php echo $base_path; ?>pages/view_users.php" title="Пользователи" class="<?php echo $current_page === 'view_users' ? 'active' : ''; ?>">
              <i class="fas fa-users"></i>
              <span class="nav-text">Пользователи</span>
            </a>
          </li>
          <!-- Сервисы -->
          <li>
            <a href="<?php echo $base_path; ?>pages/view_services.php" title="Сервисы" class="<?php echo $current_page === 'view_services' ? 'active' : ''; ?>">
              <i class="fas fa-cogs"></i>
              <span class="nav-text">Сервисы</span>
            </a>
          </li>
          <!-- Договоры -->
          <li>
            <a href="<?php echo $base_path; ?>pages/view_contracts.php" title="Договоры" class="<?php echo $current_page === 'view_contracts' ? 'active' : ''; ?>">
              <i class="fas fa-file-contract"></i>
              <span class="nav-text">Договоры</span>
            </a>
          </li>
          <!-- Лицензии -->
          <li>
            <a href="<?php echo $base_path; ?>pages/view_licenses.php" title="Лицензии" class="<?php echo $current_page === 'view_licenses' ? 'active' : ''; ?>">
              <i class="fas fa-key"></i>
              <span class="nav-text">Лицензии</span>
            </a>
          </li>
          <?php endif; ?>
          <?php if ($_SESSION['role'] === 'Администратор' || $_SESSION['role'] === 'Кладовщик' || $_SESSION['role'] === 'Испонитель' || $_SESSION['role'] === 'Специалист'): ?>
          <!-- Склад -->
          <li>
            <a href="<?php echo $base_path; ?>pages/view_warehouse.php" title="Склад" class="<?php echo $current_page === 'view_warehouse' ? 'active' : ''; ?>">
              <i class="fas fa-archive"></i>
              <span class="nav-text">Склад</span>
            </a>
          </li>
          <?php endif; ?>
        </ul>
      </nav>
    </aside>
    <!-- Область контента -->
    <main class="content">
      <?php echo $horizontal_menu ?? ''; ?>
      <?php echo $content; ?>
    </main>
  </div>

  <!-- Футер -->
  <footer class="app-footer">
    <!-- Кнопка выход -->
    <div class="footer-left">
      <form method="POST" action="<?php echo $base_path; ?>config/logout.php">
        <button type="submit" class="logout-button">
          <i class="fas fa-sign-out-alt"></i>
          Выход
        </button>
      </form>
    </div>
    <!-- Текст в футере -->
    <div class="footer-center">
      Диспетчерская служба: 49-77-88
    </div>
    <!-- Пустой div для выравнивания -->
    <div class="footer-right"></div>
  </footer>
</div>
<script src="<?php echo $base_path; ?>scripts/template_default.js"></script>
<script src="<?php echo $base_path; ?>scripts/sort_table.js"></script>
</body>
</html>