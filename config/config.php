<?php
// Определяем базовый путь
$base_path = '/./';

// Устанавливаем время жизни cookie сессии (1 час)
ini_set('session.cookie_lifetime', 3600);
// Устанавливаем время жизни сессии на сервере (1 час)
ini_set('session.gc_maxlifetime', 3600);

?>