function sortTable(columnIndex) {
    const table = document.getElementById("sort_table");
    if (!table) return;
    
    const tbody = table.tBodies[0];
    const rows = Array.from(tbody.rows);
    
    // Получаем текущее состояние сортировки
    const currentSortedColumn = tbody.getAttribute('data-sorted-column');
    const currentDirection = tbody.getAttribute('data-sort-direction') || 'asc';
    
    // Определяем новое направление
    let newDirection;
    if (currentSortedColumn === columnIndex.toString()) {
        // Клик на тот же столбец - меняем направление
        newDirection = currentDirection === 'asc' ? 'desc' : 'asc';
    } else {
        // Клик на другой столбец - сортируем по возрастанию
        newDirection = 'asc';
    }
    
    // Сохраняем новое состояние
    tbody.setAttribute('data-sorted-column', columnIndex.toString());
    tbody.setAttribute('data-sort-direction', newDirection);
    
    // Сортируем строки
    rows.sort((a, b) => {
        const cellA = a.cells[columnIndex].textContent.trim();
        const cellB = b.cells[columnIndex].textContent.trim();
        
        // Пропускаем строки без данных
        if (!cellA || !cellB || cellA === '-' || cellB === '-') {
            return 0;
        }
        
        // Проверяем, являются ли значения числами
        const numA = parseFloat(cellA.replace(/[^\d.-]/g, ''));
        const numB = parseFloat(cellB.replace(/[^\d.-]/g, ''));
        const isNumeric = !isNaN(numA) && !isNaN(numB);
        
        if (isNumeric) {
            // Сортировка чисел
            return newDirection === 'asc' ? numA - numB : numB - numA;
        } else {
            // Сортировка строк
            return newDirection === 'asc' 
                ? cellA.localeCompare(cellB, 'ru') 
                : cellB.localeCompare(cellA, 'ru');
        }
    });
    
    // Обновляем порядок строк в таблице
    rows.forEach(row => tbody.appendChild(row));
    
    // Обновляем индикаторы сортировки в заголовках
    updateSortIndicators(columnIndex, newDirection);
}

function updateSortIndicators(sortedColumn, direction) {
    const headers = document.querySelectorAll('#sort_table th');
    
    // Сначала очищаем все индикаторы сортировки
    headers.forEach(header => {
        // Удаляем классы сортировки
        header.classList.remove('sort-asc', 'sort-desc');
        
        // Удаляем все элементы с классом sort-indicator
        const indicators = header.querySelectorAll('.sort-indicator');
        indicators.forEach(indicator => indicator.remove());
        
        // Восстанавливаем оригинальный текст заголовка (без стрелок)
        const originalText = header.getAttribute('data-original-text') || header.textContent;
        header.textContent = originalText;
    });
    
    // Теперь добавляем индикатор только для отсортированного столбца
    const sortedHeader = headers[sortedColumn];
    if (sortedHeader) {
        // Сохраняем оригинальный текст, если еще не сохранен
        if (!sortedHeader.getAttribute('data-original-text')) {
            sortedHeader.setAttribute('data-original-text', sortedHeader.textContent);
        }
        
        // Добавляем индикатор направления
        const indicator = document.createElement('span');
        indicator.className = 'sort-indicator';
        indicator.textContent = direction === 'asc' ? ' ↑' : ' ↓';
        sortedHeader.appendChild(indicator);
        
        // Добавляем класс для стилизации
        sortedHeader.classList.add(direction === 'asc' ? 'sort-asc' : 'sort-desc');
    }
}

// Добавляем обработчики событий для заголовков таблицы
document.addEventListener('DOMContentLoaded', function() {
    const table = document.getElementById("sort_table");
    if (!table) return;
    
    const headers = table.querySelectorAll('th');
    
    headers.forEach((header, index) => {
        // Делаем заголовки кликабельными
        header.style.cursor = 'pointer';
        header.addEventListener('click', () => {
            sortTable(index);
        });
    });
});