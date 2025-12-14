<?php
// session_timeout.php

// Устанавливаем максимальное время бездействия в секундах (1 час = 3600 секунд)
$maxInactiveTime = 3600;

// Проверяем, установлена ли сессия
if (isset($_SESSION['last_activity'])) {
    // Вычисляем время бездействия
    $inactiveTime = time() - $_SESSION['last_activity'];
    
    // Если время бездействия превышает максимальное, уничтожаем сессию
    if ($inactiveTime > $maxInactiveTime) {
        // Уничтожаем сессию
        session_unset();
        session_destroy();
        
        // Перенаправляем на страницу входа с сообщением о тайм-ауте
        header("Location: {$base_path}index.php?timeout=1");
        exit();
    }
}

// Обновляем время последней активности
$_SESSION['last_activity'] = time();
?>