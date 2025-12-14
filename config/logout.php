<?php
session_start();
//Нужно удалить куки файл чтобы после выхода из сессии, кто то не мог
//нажать назад и пользователь снова зашел
session_unset();
session_destroy();
header('Location: ../index.php');
die;
?>