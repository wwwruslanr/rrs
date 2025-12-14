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

// Скрипт появление формы смены пароля в "Редактирование пользователя"
function openForm() {
  const formWrap = document.querySelector('.password_change');
  formWrap.classList.add('open');
}
