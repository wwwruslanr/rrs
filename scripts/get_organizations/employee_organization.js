/* 03
*/
// Функция для установки обработчиков кликов для всех нужных списков
function setupClickHandlersForLists(listConfig) {  // Действие 1: Определяем функцию setupClickHandlersForLists, которая принимает конфигурацию списков (listConfig) и устанавливает обработчики кликов для элементов li в каждом списке.
  listConfig.forEach(function(config) {  // Действие 2: Проходим по каждому конфигу в массиве listConfig (например, для каждого списка с его полями).
    const listId = config.listId;  // Действие 3: Извлекаем ID списка (ul) из конфига.
    const inputFieldId = config.inputFieldId;  // Действие 4: Извлекаем ID поля ввода из конфига.
    const hiddenFieldId = config.hiddenFieldId;  // Действие 5: Извлекаем ID первого скрытого поля из конфига.
    const hiddenFieldId2 = config.hiddenFieldId2;  // Действие 6: Извлекаем ID второго скрытого поля из конфига.
    const hiddenFieldId3 = config.hiddenFieldId3;  // Действие 7: Извлекаем ID третьего скрытого поля из конфига.
    const dataAttributeId = config.dataAttributeId;  // Действие 8: Извлекаем имя атрибута данных для ID из конфига.
    const dataAttributeEmail = config.dataAttributeEmail;  // Действие 9: Извлекаем имя атрибута данных для email из конфига.
    const listElement = document.getElementById(listId);  // Действие 10: Получаем ссылку на элемент списка (ul) по его ID. Если списка нет, переменная будет null.
     if (listElement) {  // Действие 11: Проверяем, существует ли список на странице. Если да, продолжаем; если нет, пропускаем этот конфиг, чтобы избежать ошибок.
        document.querySelectorAll(`#${listId} li`).forEach(function(item) {  // Действие 12: Находим все элементы li внутри списка и для каждого навешиваем обработчик клика.
        item.addEventListener('click', function() {  // Действие 13: Навешиваем обработчик события 'click' на текущий элемент li. Это событие срабатывает при клике на элемент списка.
          const idValue = this.getAttribute(dataAttributeId);  // Действие 14: Получаем значение ID из атрибута данных текущего элемента li (например, li_id_executor_employee).
          const userEmail = this.getAttribute(dataAttributeEmail);  // Действие 15: Получаем значение email из атрибута данных текущего элемента li.
           if (idValue) {  // Действие 16: Проверяем, есть ли значение ID. Если да, выполняем запрос и установки; если нет, устанавливаем дефолтное значение в поле ввода.
           // Выполняем AJAX-запрос для получения данных
           $.ajax({  // Действие 17: Начинаем AJAX-запрос с помощью jQuery для получения данных организации по ID.
           url: BASE_PATH + '/scripts/get_organizations/get_organization.php',  // Действие 18: Указываем URL для запроса.
           type: 'POST',  // Действие 19: Указываем тип запроса (POST).
           data: { id: idValue },  // Действие 20: Передаём ID в данных запроса.
           success: function(response) {  // Действие 21: Обрабатываем успешный ответ от сервера.
           if (response && response.organization) {  // Действие 22: Проверяем, есть ли в ответе данные организации. Если да, заполняем поля.
               if (document.getElementById(inputFieldId)) {  // Действие 23: Проверяем, существует ли поле ввода перед установкой значения.
                  $(`#${inputFieldId}`).val(response.organization.name);  // Действие 24: Устанавливаем значение поля ввода равным названию организации.
               }
                  if (document.getElementById(hiddenFieldId)) {  // Действие 25: Проверяем, существует ли первое скрытое поле перед установкой.
                    $(`#${hiddenFieldId}`).val(response.organization.id);  // Действие 26: Устанавливаем значение первого скрытого поля равным ID организации.
                  }
            } else {  // Действие 27: Если данных нет, устанавливаем дефолтные значения.
                   if (document.getElementById(inputFieldId)) {  // Действие 28: Проверяем, существует ли поле ввода.
                      $(`#${inputFieldId}`).val('Нет данных');  // Действие 29: Устанавливаем дефолтное значение 'Нет данных' в поле ввода.
                    }
                     if (document.getElementById(hiddenFieldId)) {  // Действие 30: Проверяем, существует ли первое скрытое поле.
                        $(`#${hiddenFieldId}`).val('');  // Действие 31: Очищаем первое скрытое поле.
                     }
                    }
           },
              error: function() {  // Действие 32: Обрабатываем ошибку запроса.
              console.error('Ошибка при получении данных');  // Действие 33: Логируем ошибку в консоль.
              if (document.getElementById(inputFieldId)) {  // Действие 34: Проверяем, существует ли поле ввода.
                 $(`#${inputFieldId}`).val('Ошибка');  // Действие 35: Устанавливаем значение 'Ошибка' в поле ввода.
               }
              }
          });
            // Устанавливаем значение в соответствующее скрытое поле
            if (document.getElementById(hiddenFieldId2)) {  // Действие 36: Проверяем, существует ли второе скрытое поле перед установкой.
                document.getElementById(hiddenFieldId2).value = idValue;  // Действие 37: Заполняем второе скрытое поле значением ID.
            }
            if (document.getElementById(hiddenFieldId3)) {  // Действие 38: Проверяем, существует ли третье скрытое поле перед установкой.
                document.getElementById(hiddenFieldId3).value = userEmail;  // Действие 39: Заполняем третье скрытое поле значением email.
            }
            // Скрываем список после выбора
            const list = this.parentElement;  // Действие 40: Получаем родительский элемент (список ul) текущего li.
            list.style.display = 'none';  // Действие 41: Скрываем список, устанавливая display в 'none'.
        } else {  // Действие 42: Если ID пустой, устанавливаем дефолтное значение в поле ввода.
            if (document.getElementById(inputFieldId)) {  // Действие 43: Проверяем, существует ли поле ввода.
              $(`#${inputFieldId}`).val('ID пустой');  // Действие 44: Устанавливаем значение 'ID пустой' в поле ввода.
            }
               }
                });
            });
        }
    });
}
// Вызов функции с нужными ID списков и соответствующими полями ввода
setupClickHandlersForLists([  // Действие 45: Вызываем функцию setupClickHandlersForLists с массивом конфигов для разных списков (исполнители, клиенты и т.д.).
    {
        listId: 'ul_js_01_03_tickets_executor_employee',
        inputFieldId: 'input_organization_executor_employee',  // Не используется Cкрытое поле для Наименования Организация
        hiddenFieldId: 'input_organization_id_executor_employee_hide', // Не используется Скрытое поле для ID Организация
        hiddenFieldId2: 'input_id_executor_employee_hide', // Скрытое поле ID для исполнителя
        dataAttributeId: 'li_id_executor_employee', // Атрибут для исполнителя ID
        dataAttributeEmail: 'input_email_executor_employee', // Не используется Атрибут для пользователя Email
        hiddenFieldId3: 'input_email_executor_employee_hide' // Не используется Скрытое поле для пользователя Email
    },
    {
        listId: 'ul_js_01_03_client_employee',
        inputFieldId: 'input_organization_client_employee', // Cкрытое поле для Наименования Организация
        hiddenFieldId: 'input_organization_id_client_employee_hide', // Скрытое поле для ID Организация
        hiddenFieldId2: 'in_js_03_client_employee_id_hide', // Скрытое поле ID для клиента
        dataAttributeId: 'li_js_03_client_employee_id', // Атрибут для клиента ID
        dataAttributeEmail: 'input_email_client_employee', // Не используется Атрибут для пользователя Email
        hiddenFieldId3: 'input_email_client_employee_hide' // Не используется Скрытое поле для пользователя Email
    },
    {
        listId: 'ul_js_01_03_tickets_maintenance_service',
        inputFieldId: 'input_organization_maintenance_service', // Не используется Cкрытое поле для Наименования Организация
        hiddenFieldId: 'input_organization_id_maintenance_service_hide', // Скрытое поле для ID Организация
        hiddenFieldId2: 'input_id_maintenance_service_hide', // Скрытое поле ID для услуги обслуживания
        dataAttributeId: 'li_id_maintenance_service', // Атрибут для услуги обслуживания
        dataAttributeEmail: 'input_email_maintenance_service', // Не используется Атрибут для услуги обслуживания Email
        hiddenFieldId3: 'input_email_maintenance_service_hide' // Не используется Скрытое поле для услуги обслуживания Email
    },
    {
        listId: 'ul_js_01_03_users',
        inputFieldId: 'input_organization_users', // Не используется Cкрытое поле для Наименования Организация
        hiddenFieldId: 'input_organization_id_users_hide', // Не используется Скрытое поле для ID Организация
        hiddenFieldId2: 'input_id_users_hide', // Скрытое поле для пользователя
        dataAttributeId: 'li_id_users', // Атрибут для пользователя ID
        dataAttributeEmail: 'input_email_users', // Атрибут для пользователя Email
        hiddenFieldId3: 'input_email_users_hide' // Скрытое поле для пользователя Email
    },
    {
        listId: 'ul_js_01_03_manager_departments_employee',
        inputFieldId: 'input_organization_users', // Не используется Cкрытое поле для Наименования Организация
        hiddenFieldId: 'input_organization_id_users_hide', // Не используется Скрытое поле для ID Организация
        hiddenFieldId2: 'in_js_03_manager_departments_employee_id_hide', // Скрытое поле для пользователя
        dataAttributeId: 'li_js_03_manager_departments_id', // Атрибут для пользователя ID
        dataAttributeEmail: 'input_email_users', // Не используется Атрибут для пользователя Email
        hiddenFieldId3: 'input_email_users_hide' // Не используется Скрытое поле для пользователя Email
    },
    {
        listId: 'ul_js_01_03_owner_employee',
        inputFieldId: 'input_organization_owner_employee', // Cкрытое поле для Наименования Организация
        hiddenFieldId: 'input_organization_id_owner_employee_hide', // Скрытое поле для ID Организация
        hiddenFieldId2: 'in_js_03_owner_employee_id_hide', // Скрытое поле ID для владельца
        dataAttributeId: 'li_js_03_owner_employee_id', // Атрибут для владельца ID
        dataAttributeEmail: 'input_email_owner_employee', // Не используется Атрибут для пользователя Email
        hiddenFieldId3: 'input_email_owner_employee_hide' // Не используется Скрытое поле для пользователя Email
    }
]);
