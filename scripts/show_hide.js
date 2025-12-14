/* 01
Обработчик события keyup для фильтрации списка.
Добавлен обработчик события click для каждого элемента списка. 
Когда пользователь нажимает на элемент: Текст выбранного элемента копируется в поле ввода. Список скрывается.
В строке, где мы получаем текст выбранного элемента, добавлен метод trim(), чтобы удалить лишние пробелы в начале и конце строки
Скрытие списка при клике вне поля ввода и списка: Добавлен общий обработчик событий click, который проверяет, был ли клик вне поля ввода и списка. Если да, то список скрывается.
Скрытие списка при пустом вводе: Добавлен обработчик события input, который скрывает список, если поле ввода становится пустым
inputId - ID поля ввода, в котором будет осуществляться поиск
listId - ID списка (обычно ul), из которого будут выбираться элемент
*/
function createSearchableList(inputId, listId) {
    var input = document.getElementById(inputId); // находит в DOM-дереве элемент с указанным ID (поле ввода)
    var list = document.getElementById(listId);  // находит в DOM-дереве элемент с указанным ID (список)

    // Проверка существования элементов
    if (!input || !list) {  // проверяет, существует ли хотя бы один из элементов (input или list)
        console.error(`Элемент с ID "${inputId}" или "${listId}" не найден.`); // выводит ошибку в консоль браузера с информативным сообщением
        return; // Прекращаем выполнение функции, если элементы не найдены
    }

    var items = list.getElementsByTagName('li');  // получает коллекцию всех элементов <li> внутри списка

    input.addEventListener('keyup', function() {   // добавляет обработчик события, которое срабатывает при отпускании клавиши в поле ввода
        var searchTerm = this.value.toLowerCase();  // получает текущее значение поля ввода и преобразует его в нижний регистр для регистронезависимого поиска
        var hasResults = false;  // переменная-флаг для отслеживания наличия результатов поиска

        for (var i = 0; i < items.length; i++) {   // цикл по всем элементам списка
            var itemText = items[i].textContent.toLowerCase(); // получает текст элемента списка и преобразует в нижний регистр
            if (itemText.includes(searchTerm) && searchTerm.length > 0) {
                items[i].style.display = ''; //  если условие выполняется, показывает элемент (сбрасывает свойство display)
                hasResults = true;  // устанавливает флаг, что есть результаты
            } else {
                items[i].style.display = 'none'; // скрывает элемент
            }
        }

        // Показываем или скрываем список в зависимости от наличия результатов
        list.style.display = hasResults ? 'block' : 'none'; // показывает список, если есть результаты, иначе скрывает
    });

    // Обработчик клика по элементу списка
    list.addEventListener('click', function(event) {
        if (event.target.tagName === 'LI') { //проверяет, был ли клик по элементу <li>
            input.value = event.target.textContent.trim(); // устанавливает значение поля ввода равным тексту выбранного элемента (удаляя лишние пробелы по краям)
            list.style.display = 'none'; //  скрывает список после выбора элемента
        }
    });

    // Скрываем список при потере фокуса или при переходе к другой ячейке
    document.addEventListener('click', function(event) {
        if (!input.contains(event.target) && !list.contains(event.target)) {
            list.style.display = 'none'; // Скрываем список
        }
    });

    // Также скрываем список, если поле ввода пустое
    input.addEventListener('input', function() {
        if (this.value.trim() === '') {
            list.style.display = 'none'; // Скрываем список
        }
    });
}

// Использование функции для каждого поля ввода — с проверками существования
document.addEventListener('DOMContentLoaded', function() {
    // Проверяем существование элементов перед вызовом
    if (document.getElementById('in_js_01_client_employee') && document.getElementById('ul_js_01_03_client_employee')) {
        createSearchableList('in_js_01_client_employee', 'ul_js_01_03_client_employee'); // для поиска по клиентам/сотрудникам
    }
    if (document.getElementById('in_js_01_tickets_assigned_employee') && document.getElementById('ul_js_01_03_tickets_executor_employee')) {
        createSearchableList('in_js_01_tickets_assigned_employee', 'ul_js_01_03_tickets_executor_employee'); // для поиска по исполнителям
    }
    if (document.getElementById('in_js_01_tickets_maintenance_service') && document.getElementById('ul_js_01_03_tickets_maintenance_service')) {
        createSearchableList('in_js_01_tickets_maintenance_service', 'ul_js_01_03_tickets_maintenance_service'); // для поиска по сервисам обслуживания
    }
    if (document.getElementById('in_js_01_users_employee') && document.getElementById('ul_js_01_03_users')) {
        createSearchableList('in_js_01_users_employee', 'ul_js_01_03_users'); // для поиска по пользователям
    }
    if (document.getElementById('in_js_01_manager_departments_employee') && document.getElementById('ul_js_01_03_manager_departments_employee')) {
        createSearchableList('in_js_01_manager_departments_employee', 'ul_js_01_03_manager_departments_employee'); // для поиска по пользователям
    }
    if (document.getElementById('in_js_01_owner_employee') && document.getElementById('ul_js_01_03_owner_employee')) {
        createSearchableList('in_js_01_owner_employee', 'ul_js_01_03_owner_employee'); // для поиска по клиентам/сотрудникам
    }
});
