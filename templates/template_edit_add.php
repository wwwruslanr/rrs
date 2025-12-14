<?php
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/config.php'; // Подключение конфигурационного файла, содержащего настройки приложения
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <base href="<?php echo $base_path; ?>">
  <title><?php echo $pageTitle; ?></title> <!--Динамическое название вкладки-->
  <link rel="icon" type="image/x-icon" href="<?php echo $base_path; ?>images/logo.png"> <!--Иконка на вкладке-->
  <link rel="stylesheet" href="<?php echo $base_path; ?>css/template_edit_add.css"> <!--Подключение css файла-->
  <link rel="stylesheet" href="<?php echo $base_path; ?>css/all.min.css">
</head>
<body>
    <!-- Определяем, нужна ли полная ширина для этой страницы -->
    <?php
    $wide_pages = ['edit_tickets.php']; // Страницы с полной шириной
    $current_page = basename($_SERVER['PHP_SELF']);
    $is_wide_layout = in_array($current_page, $wide_pages);
    ?>

    <!-- Основной контейнер страницы с классом в зависимости от ширины -->
    <div class="page-wrapper <?php echo $is_wide_layout ? 'wide-layout' : 'standard-layout'; ?>">
        <!-- Верхний колонтитул страницы с заголовком и кнопкой закрытия -->
        <header class="page-header">
            <!-- Заголовок страницы, отображает значение переменной $pageTitle -->
            <h3 class="page-title"><?php echo $pageTitle; ?></h3>
			<!-- Центральная часть заголовка -->
            <div class="header-center">
			        <?php echo $header_center ?? ''; ?> 
			</div>
			
            <!-- Кнопка закрытия формы, возвращает на страницу просмотра -->
            <button class="close-btn" onclick="window.location.href='<?php echo $add_edit_close_btn; ?>';" title="Закрыть">&times;</button>
        </header>
        
        <!-- Основное содержимое страницы -->
        <main class="page-main">
            <!-- Секция с формой создания/редактирования -->
            <section class="form-section">
                <!-- Вывод динамического содержимого формы из переменной $content -->
                <?php echo $content; ?>
            </section>
        </main>
    </div>

<!-- Передаём BASE_PATH в JavaScript -->
    <script>
        const BASE_PATH = "<?php echo htmlspecialchars($base_path, ENT_QUOTES, 'UTF-8'); ?>";
    </script>
   	<!-- Подключение библиотеки jQuery для работы с JavaScript -->
    <script src="<?php echo $base_path; ?>scripts/jquery/jquery-3.7.1.min.js"></script>
	<!-- Подключение скриптов для функциональности формы -->
    <!-- Скрипт для показа/скрытия элементов -->
    <script src="<?php echo $base_path; ?>scripts/show_hide.js"></script>
    <!-- Общий скрипт -->
    <script src="<?php echo $base_path; ?>scripts/template_edit_add.js"></script>
    <!-- Скрипт для получения организаций сотрудника -->
    <script src="<?php echo $base_path; ?>scripts/get_organizations/employee_organization.js"></script>
    <!-- Скрипт для автодополнения организаций -->
    <script src="<?php echo $base_path; ?>scripts/get_organizations/suggestions_organization.js"></script>
	<!-- Скрипт для автодополнения Подразделения -->
    <script src="<?php echo $base_path; ?>scripts/get_departments.js"></script>
</body>
</html>