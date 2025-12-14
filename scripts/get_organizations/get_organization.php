<?php
include_once __DIR__ . DIRECTORY_SEPARATOR . '../../config/db.php'; // Подключение базы данных

// $_POST['id'] = '53af9610-3927-437c-8df2-f2222082cb9b';


    if (isset($_POST['id'])) {
        $employeeId = $_POST['id'];

         // Подготовка запроса
            $stmt = $pdo->prepare("SELECT o.id, o.name FROM organizations o JOIN employees e ON o.id = e.id_organizations WHERE e.id = :employeeId");

            // Привязка параметра
            $stmt->bindValue(':employeeId', $employeeId, PDO::PARAM_STR);

            // Выполнение запроса
            $stmt->execute();

        // Получаем результат
        $organization = $stmt->fetch(PDO::FETCH_ASSOC);

        // Возвращаем ответ в формате JSON
    if ($organization) {
	//Заголовок ('Content-Type: application/json') указывает, что отправляемый контент является данными в формате JSON
	//Поддержка кириллицы JSON_UNESCAPED_UNICODE
	 header('Content-Type: application/json');
       echo json_encode(['organization' => $organization], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(['organization' => null], JSON_UNESCAPED_UNICODE);
    }
		
    }

?>