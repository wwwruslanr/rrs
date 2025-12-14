<?php
// print_ticket.php
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/config.php';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/db.php';
include_once __DIR__ . DIRECTORY_SEPARATOR . '../config/function.php';

// Получаем ID заявки
$ticket_id = $_GET['id'] ?? 0;

if (empty($ticket_id)) {
    die("Заявка не найдена");
}

// Получаем данные заявки с добавленными полями
try {
    $stmt = $pdo->prepare("SELECT 
        t.*,
        e1.last_name as client_last_name, 
        e1.first_name as client_first_name, 
        e1.middle_name as client_middle_name,
        e1.mobile_phone as client_mobile_phone,  
        e1.work_phone as client_work_phone,      
        e1.workplace as client_workplace,        
        e2.last_name as assigned_last_name, 
        e2.first_name as assigned_first_name, 
        e2.middle_name as assigned_middle_name,
        ms.number as service_number, 
        ms.name as service_name,
        eq.name as equipment_name,
        eq.type as equipment_type,
        eq.sap_number as equipment_sap_number,
        eq.inventory_number as equipment_inventory_number,
        eq.specification as equipment_specification,
        creator.last_name as creator_last_name, 
        creator.first_name as creator_first_name, 
        creator.middle_name as creator_middle_name,
        o.name as organization_name,
        d.name as department_name,
        pd.name as parent_department_name
        FROM tickets t
        LEFT JOIN employees e1 ON t.id_client_employees = e1.id
        LEFT JOIN employees e2 ON t.id_assigned_employees = e2.id
        LEFT JOIN maintenance_service ms ON t.id_maintenance_service = ms.id
        LEFT JOIN equipments eq ON t.id_client_equipments = eq.id
        LEFT JOIN employees creator ON t.id_person_who_created_ticket = creator.id
        LEFT JOIN organizations o ON e1.id_organizations = o.id
        LEFT JOIN departments d ON e1.id_department = d.id
        LEFT JOIN departments pd ON d.parent_department_id = pd.id
        WHERE t.id = ?");
    
    $stmt->execute([$ticket_id]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$ticket) {
        die("Заявка не найдена");
    }
} catch (PDOException $e) {
    die("Ошибка при получении данных заявки: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Заявка #<?= $ticket_id ?></title>
    <style>
        /* Стили для печати А5 */
        @media print {
            @page {
                size: A5;
                margin: 8mm;
            }
            
            body { 
                font-family: Arial, sans-serif; 
                margin: 0;
                padding: 0;
                font-size: 10px;
                line-height: 1.2;
            }
            
            .print-container {
                width: 148mm;
                height: 210mm;
                margin: 0 auto;
                padding: 5mm;
            }
            
            .print-table {
                width: 100%;
                border-collapse: collapse;
                border: 1px solid #000;
                table-layout: fixed;
            }
            
            .print-table td {
                border: 1px solid #000;
                padding: 2px 4px;
                word-wrap: break-word;
                overflow-wrap: break-word;
                vertical-align: top;
            }
            
            .label-cell {
                width: 45mm;
                font-weight: bold;
                background: #f0f0f0;
            }
            
            .value-cell {
                width: 88mm;
            }
            
            .header {
                text-align: center;
                font-weight: bold;
                font-size: 12px;
                margin-bottom: 8px;
            }
            
            .no-print { 
                display: none !important; 
            }
        }
        
        /* Стили для экрана (предпросмотр) */
        @media screen {
            body { 
                font-family: Arial, sans-serif; 
                margin: 20px; 
                background: #f5f5f5; 
                display: flex;
                justify-content: center;
                align-items: center;
                min-height: 100vh;
            }
            
            .print-container { 
                background: white; 
                width: 148mm;
                height: 210mm;
                margin: 0 auto; 
                border: 1px solid #000;
                padding: 5mm;
                box-shadow: 0 0 10px rgba(0,0,0,0.3);
                overflow: hidden;
            }
            
            .print-table {
                width: 100%;
                border-collapse: collapse;
                border: 1px solid #000;
                table-layout: fixed;
            }
            
            .print-table td {
                border: 1px solid #000;
                padding: 2px 4px;
                word-wrap: break-word;
                overflow-wrap: break-word;
                vertical-align: top;
            }
            
            .label-cell {
                width: 45mm;
                font-weight: bold;
                background: #f0f0f0;
            }
            
            .value-cell {
                width: 88mm;
            }
            
            .header {
                text-align: center;
                font-weight: bold;
                font-size: 12px;
                margin-bottom: 8px;
            }
            
            .print-actions { 
                text-align: center; 
                margin-top: 20px; 
            }
            
            .print-btn {
                padding: 10px 20px;
                margin: 0 10px;
                background: #007bff;
                color: white;
                border: none;
                border-radius: 4px;
                cursor: pointer;
                font-size: 14px;
            }
            
            .close-btn {
                padding: 10px 20px;
                margin: 0 10px;
                background: #6c757d;
                color: white;
                border: none;
                border-radius: 4px;
                cursor: pointer;
                font-size: 14px;
            }
        }
    </style>
</head>
<body>
    <div class="print-container">
        <!-- Основная таблица с данными -->
        <table class="print-table">
            <!-- Номер заявки -->
            <tr>
                <td class="label-cell">Номер заявки</td>
                <td class="value-cell"><?= safeEcho(trim($ticket_id)) ?></td>
            </tr>
            
            <!-- Организация клиента -->
            <tr>
                <td class="label-cell">Организация</td>
                <td class="value-cell">
                    <?php
                    $org_structure = [];
                    if (!empty($ticket['organization_name'])) {
                        $org = trim($ticket['organization_name']);
                        if (!empty($org)) $org_structure[] = $org;
                    }
                    if (!empty($ticket['parent_department_name'])) {
                        $parent_dept = trim($ticket['parent_department_name']);
                        if (!empty($parent_dept)) $org_structure[] = $parent_dept;
                    }
                    if (!empty($ticket['department_name'])) {
                        $dept = trim($ticket['department_name']);
                        if (!empty($dept)) $org_structure[] = $dept;
                    }
                    echo safeEcho(implode(' / ', $org_structure) ?: '-');
                    ?>
                </td>
            </tr>
            
            <!-- ФИО клиента -->
            <tr>
                <td class="label-cell">ФИО клиента</td>
                <td class="value-cell">
                    <?php
                    $client_name = [
                        trim($ticket['client_last_name'] ?? ''),
                        trim($ticket['client_first_name'] ?? ''),
                        trim($ticket['client_middle_name'] ?? '')
                    ];
                    $client_name = array_filter($client_name);
                    echo safeEcho(implode(' ', $client_name) ?: '-');
                    ?>
                </td>
            </tr>
            
            <!-- Номера телефонов -->
            <tr>
                <td class="label-cell">Номер телефона</td>
                <td class="value-cell">
                    <?php
                    $phones = [];
                    if (!empty($ticket['client_work_phone'])) {
                        $work_phone = trim($ticket['client_work_phone']);
                        if (!empty($work_phone)) $phones[] = 'Раб: ' . $work_phone;
                    }
                    if (!empty($ticket['client_mobile_phone'])) {
                        $mobile_phone = trim($ticket['client_mobile_phone']);
                        if (!empty($mobile_phone)) $phones[] = 'Сот: ' . $mobile_phone;
                    }
                    echo safeEcho(implode(', ', $phones) ?: '-');
                    ?>
                </td>
            </tr>
            
            <!-- Местоположение -->
            <tr>
                <td class="label-cell">Местоположение</td>
                <td class="value-cell">
                    <?= safeEcho(trim($ticket['client_workplace'] ?? '-')) ?>
                </td>
            </tr>
            
            <!-- Наименование оборудования -->
            <tr>
                <td class="label-cell">Наименование оборудования</td>
                <td class="value-cell">
                    <?php
                    $equipment_info = [];
                    if (!empty($ticket['equipment_type'])) {
                        $type = trim($ticket['equipment_type']);
                        if (!empty($type)) $equipment_info[] = $type;
                    }
                    if (!empty($ticket['equipment_name'])) {
                        $name = trim($ticket['equipment_name']);
                        if (!empty($name)) $equipment_info[] = $name;
                    }
                    echo safeEcho(implode(' - ', $equipment_info) ?: '-');
                    ?>
                </td>
            </tr>
            
            <!-- Инв. номер и SAP-номер -->
            <tr>
                <td class="label-cell">Инв. и SAP номера</td>
                <td class="value-cell">
                    <?php
                    $numbers = [];
                    if (!empty($ticket['equipment_inventory_number'])) {
                        $inv_number = trim($ticket['equipment_inventory_number']);
                        if (!empty($inv_number)) $numbers[] = 'Инв: ' . $inv_number;
                    }
                    if (!empty($ticket['equipment_sap_number'])) {
                        $sap_number = trim($ticket['equipment_sap_number']);
                        if (!empty($sap_number)) $numbers[] = 'SAP: ' . $sap_number;
                    }
                    echo safeEcho(implode(', ', $numbers) ?: '-');
                    ?>
                </td>
            </tr>
            
            <!-- Описание -->
            <tr>
                <td class="label-cell">Описание</td>
                <td class="value-cell" style="padding: 1px 3px; vertical-align: top; text-align: left; line-height: 1.1; font-size: 9px;">
                    <?= nl2br(safeEcho(trim($ticket['description']))) ?>
                </td>
            </tr>
            
            <!-- Исполнитель -->
            <tr>
                <td class="label-cell">Исполнитель</td>
                <td class="value-cell">
                    <?php
                    $executor_name = [
                        trim($ticket['assigned_last_name'] ?? ''),
                        trim($ticket['assigned_first_name'] ?? ''),
                        trim($ticket['assigned_middle_name'] ?? '')
                    ];
                    $executor_name = array_filter($executor_name);
                    echo safeEcho(implode(' ', $executor_name) ?: '-');
                    ?>
                </td>
            </tr>
        </table>
    </div>

    <script>
        // Автоматически запускаем печать при загрузке
        window.onload = function() {
            // Даем время на загрузку всех данных
            setTimeout(function() {
                window.print();
                
                // Закрываем окно после печати (через 1 секунду)
                setTimeout(function() {
                    window.close();
                }, 1000);
            }, 500);
        };
    </script>
</body>
</html>