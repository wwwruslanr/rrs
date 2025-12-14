$(document).ready(function() {
    $('#organization').on('input', function() {
        var query = $(this).val();
        if (query.length < 2) { // Начинаем поиск только после ввода 2 символов
            $('#suggestions').empty().hide();
            return;
        }
        $.ajax({
            url: '../scripts/get_organizations/search_organizations.php',
            method: 'GET',
            data: { q: query },
            success: function(data) {
                $('#suggestions').empty().append(data).show();
            },
            error: function() {
                $('#suggestions').empty().hide();
            }
        });
    });

    // Обработка клика по предложению
    $(document).on('click', '#suggestions li', function() {
        // Получаем название и ID организации из атрибутов
        var organizationName = $(this).text();
        var organizationId = $(this).data('id'); // Получаем ID из data-id

        // Устанавливаем название и ID в соответствующие поля
        $('#organization').val(organizationName);
        $('#organization_id_hide').val(organizationId);
        
        // Очищаем и скрываем список предложений
        $('#suggestions').empty().hide();

        // ЗАГРУЖАЕМ ОТДЕЛЫ ДЛЯ ВЫБРАННОЙ ОРГАНИЗАЦИИ
        loadDepartments(organizationId);
    });

    // Закрытие списка при клике вне его
    $(document).on('click', function(e) {
        if (!$(e.target).closest('#organization').length) {
            $('#suggestions').empty().hide();
        }
    });
});

// Функция загрузки отделов
function loadDepartments(orgId) {
    console.log("Загружаем отделы для организации ID:", orgId);
    
    if (!orgId) {
        $('#id_department').html('<option value="">Сначала выберите организацию</option>');
        return;
    }

    $.ajax({
        url: '../scripts/get_departments/get_departments.php',
        method: 'GET',
        data: { id_organizations: orgId },
        success: function(data) {
            console.log("Получены отделы:", data);
            $('#id_department').empty();
            
            if (data && data.length > 0) {
                $('#id_department').append('<option value="">Выберите отдел</option>');
                $.each(data, function(index, department) {
                    $('#id_department').append(
                        $('<option>', {
                            value: department.id,
                            text: department.name
                        })
                    );
                });
            } else {
                $('#id_department').html('<option value="">Отделы не найдены</option>');
            }
        },
        error: function(xhr, status, error) {
            console.error("Ошибка загрузки отделов:", error);
            $('#id_department').html('<option value="">Ошибка загрузки отделов</option>');
        }
    });
}

// Загружаем отделы при загрузке страницы, если организация уже выбрана
$(document).ready(function() {
    var initialOrgId = $('#organization_id_hide').val();
    if (initialOrgId) {
        loadDepartments(initialOrgId);
    }
});