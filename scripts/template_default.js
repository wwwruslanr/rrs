// Поле поиска
function clearSearchInput() {
    const searchInput = document.getElementById('searchInput');
    const searchForm = document.querySelector('.search-form');
    
    if (searchInput && searchForm) {
        // Очищаем поле поиска
        searchInput.value = '';
        
        // Скрываем кнопку очистки
        const clearButton = document.getElementById('clearButton');
        if (clearButton) {
            clearButton.style.display = 'none';
        }
        
        // Отправляем форму для сброса результатов поиска
        searchForm.submit();
    }
}

// Управляем видимостью кнопки очистки
document.addEventListener('DOMContentLoaded', function() {
  const searchInput = document.getElementById('searchInput');
  const clearButton = document.getElementById('clearButton');
    
  // Изначально скрываем кнопку, если поле пустое
  clearButton.style.display = searchInput.value ? 'inline-block' : 'none';
    
  // Показываем кнопку при вводе текста
  searchInput.addEventListener('input', function() {
    clearButton.style.display = this.value ? 'inline-block' : 'none';
  });
    
  // Дополнительно скрываем кнопку при потере фокуса, если поле пустое
  searchInput.addEventListener('blur', function() {
    if (!this.value) {
      clearButton.style.display = 'none';
    }
  });
    
  // Показываем кнопку при получении фокуса, если есть текст
  searchInput.addEventListener('focus', function() {
    if (this.value) {
      clearButton.style.display = 'inline-block';
    }
  });
});

// Кнопка открывающая меню
document.addEventListener('DOMContentLoaded', function() {
  const menuToggle = document.getElementById('menu-toggle');
  const sidebar = document.getElementById('sidebar');
    
  // ������������ �������� ����
  menuToggle.addEventListener('click', function() {
    sidebar.classList.toggle('open');
  });
    
  // �������� ���� ��� ����� ��� ���
  document.addEventListener('click', function(event) {
    if (!sidebar.contains(event.target) && !menuToggle.contains(event.target)) {
      sidebar.classList.remove('open');
    }
  });
    
  // ��������� ������������� �������� ������
  const filterOptions = document.querySelectorAll('.filter-option');
  filterOptions.forEach(option => {
    option.addEventListener('click', function() {
      // ������� �������� ����� � ���� �����
      filterOptions.forEach(opt => opt.classList.remove('active'));
      // ��������� �������� ����� � ������� �����
      this.classList.add('active');
      // ���������� �����
      this.closest('form').submit();
    });
  });
});

// Скрипт для просмотра пароля
// 1 поле
function show_hide_password(target) {
	var input = document.getElementById('pass1');
	if (input.getAttribute('type') == 'password') {
		target.classList.add('view');
		input.setAttribute('type', 'text');
	} else {
		target.classList.remove('view');
		input.setAttribute('type', 'password');
	}
	return false;
}

// 2 поле
function show_hide_password2(target) {
	var input2 = document.getElementById('pass2');
	if (input2.getAttribute('type') == 'password') {
		target.classList.add('view');
		input2.setAttribute('type', 'text');
	} else {
		target.classList.remove('view');
		input2.setAttribute('type', 'password');
	}
	return false;
}

// Скрипт для проверки валидации пароля
function check_password() {
  var pass1 = document.getElementById('pass1').value;
  var pass2 = document.getElementById('pass2').value;
  if(pass1 !== pass2) {
    alert('Пароли не совпадают');
    return false;
  } else if (pass1.length < 8) {
      alert('Пароль должен содержать минимум 8 символов');
      return false;
    } else {
      return true;
      }
}

// Скрипт появление формы смены пароля в "Профиле" и валидация пароля
function openForm() {
  const formWrap = document.querySelector('.password_change');
  const popup = document.querySelector('.popup');
  formWrap.classList.add('open');
  popup.classList.add('popup_open');
}