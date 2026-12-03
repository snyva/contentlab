const authDialog=document.querySelector('#authDialog');
const bookingDialog=document.querySelector('#bookingDialog');
const authForm=document.querySelector('#authForm');
const fields=document.querySelector('#dynamicFields');
let authMode='login';

async function api(path,options={}){
  let response;
  try{
    response=await fetch(`api/${path}`,{...options,headers:{'Content-Type':'application/json',Accept:'application/json',...(options.headers||{})}});
  }catch{
    throw new Error('Не удалось связаться с сервером. Проверьте, запущен ли PHP.');
  }
  let data={};
  try{data=await response.json();}catch{throw new Error('Сервер вернул некорректный ответ.');}
  if(!response.ok){
    const error=new Error(data.message||'Не удалось выполнить запрос.');
    error.field=data.field||null;
    error.fields=data.fields||[];
    throw error;
  }
  return data;
}

function notify(text){
  const element=document.querySelector('#toastNote');
  element.textContent=text;
  element.classList.add('show');
  window.setTimeout(()=>element.classList.remove('show'),3200);
}

function clearFieldErrors(){
  authForm.querySelectorAll('[data-error-for]').forEach(error=>error.textContent='');
  authForm.querySelectorAll('.field-invalid').forEach(input=>{
    input.classList.remove('field-invalid');
    input.removeAttribute('aria-invalid');
  });
  document.querySelector('#formError').textContent='';
}

function showFieldError(name,message){
  const input=authForm.elements.namedItem(name);
  const error=authForm.querySelector(`[data-error-for="${name}"]`);
  if(input){input.classList.toggle('field-invalid',Boolean(message));input.setAttribute('aria-invalid',message?'true':'false');}
  if(error)error.textContent=message||'';
}

function fieldMessage(input){
  if(input.validity.valueMissing)return 'Заполните это поле.';
  if(input.name==='login'&&input.validity.patternMismatch)return 'Используйте латинские буквы и цифры, минимум 6 символов.';
  if(input.name==='password'&&input.validity.tooShort)return 'Пароль должен содержать минимум 8 символов.';
  if(input.name==='password_confirm'&&input.value!==authForm.elements.namedItem('password').value)return 'Пароли не совпадают.';
  if(input.name==='full_name'&&input.validity.patternMismatch)return 'Введите ФИО кириллицей.';
  if(input.name==='phone'&&input.validity.patternMismatch)return 'Формат: +7(999)123-45-67.';
  if(input.name==='email'&&input.validity.typeMismatch)return 'Проверьте адрес электронной почты.';
  return input.validationMessage||'Проверьте введённое значение.';
}

function validateForm(){
  let valid=true;
  authForm.querySelectorAll('input').forEach(input=>{
    if(!input.checkValidity()){
      valid=false;
      showFieldError(input.name,fieldMessage(input));
    }else showFieldError(input.name,'');
  });
  if(authMode==='register'){
    const confirmation=authForm.elements.namedItem('password_confirm');
    if(confirmation.value!==authForm.elements.namedItem('password').value){
      valid=false;
      showFieldError('password_confirm','Пароли не совпадают.');
    }else showFieldError('password_confirm','');
  }
  return valid;
}

function renderAuth(mode){
  authMode=mode;
  clearFieldErrors();
  const registration=mode==='register';
  document.querySelector('#formTitle').textContent=registration?'Добро пожаловать.':'С возвращением.';
  document.querySelector('#formHint').textContent=registration?'Создайте аккаунт, чтобы забронировать зал':'Войдите, чтобы управлять бронированиями';
  document.querySelector('#submitAuth').innerHTML=registration?'Создать аккаунт <span>↗</span>':'Войти <span>↗</span>';
  fields.innerHTML=registration?`
    <label>Логин<input name="login" pattern="[A-Za-z0-9]{6,32}" minlength="6" maxlength="32" autocomplete="username" required><small class="field-error" data-error-for="login"></small></label>
    <label>Пароль<input name="password" type="password" minlength="8" autocomplete="new-password" required><small class="field-error" data-error-for="password"></small></label>
    <label>Повторите пароль<input name="password_confirm" type="password" minlength="8" autocomplete="new-password" required><small class="field-error" data-error-for="password_confirm"></small></label>
    <label>ФИО<input name="full_name" pattern="[А-Яа-яЁё -]{3,160}" maxlength="160" autocomplete="name" required><small class="field-error" data-error-for="full_name"></small></label>
    <label>Телефон<input name="phone" type="tel" placeholder="+7(999)123-45-67" pattern="[+]7[(][0-9]{3}[)][0-9]{3}-[0-9]{2}-[0-9]{2}" autocomplete="tel" required><small class="field-error" data-error-for="phone"></small></label>
    <label>Email<input name="email" type="email" maxlength="254" autocomplete="email" required><small class="field-error" data-error-for="email"></small></label>
    <label class="consent"><input name="consent" type="checkbox" required> Я даю согласие на обработку моих персональных данных. <a href="consent.html" target="_blank" rel="noopener">Согласие</a> · <a href="privacy.html" target="_blank" rel="noopener">Политика</a><small class="field-error" data-error-for="consent"></small></label>
  `:`
    <label>Логин<input name="login" minlength="6" maxlength="32" autocomplete="username" required><small class="field-error" data-error-for="login"></small></label>
    <label>Пароль<input name="password" type="password" autocomplete="current-password" required><small class="field-error" data-error-for="password"></small></label>
  `;
  document.querySelector('#formSwitch').innerHTML=registration
    ?'Уже есть аккаунт? <button type="button" data-mode="login">Войти</button>'
    :'Ещё не зарегистрированы? <button type="button" data-mode="register">Регистрация</button>';
  authForm.querySelectorAll('input').forEach(input=>{
      input.addEventListener('input',()=>{
      if(input.getAttribute('aria-invalid')==='true'&&input.checkValidity())showFieldError(input.name,'');
        if(input.name==='password'||input.name==='password_confirm'){
          const confirmation=authForm.elements.namedItem('password_confirm');
          if(confirmation&&confirmation.value&&confirmation.value!==authForm.elements.namedItem('password').value)showFieldError('password_confirm','Пароли не совпадают.');
          else if(confirmation)showFieldError('password_confirm','');
        }
    });
  });
}

document.querySelector('#loginOpen').addEventListener('click',()=>{renderAuth('login');authDialog.showModal();});
document.querySelector('#registerOpen').addEventListener('click',()=>{renderAuth('register');authDialog.showModal();});
document.querySelectorAll('.modal-close').forEach(button=>button.addEventListener('click',()=>button.closest('dialog').close()));
document.querySelector('#formSwitch').addEventListener('click',event=>{
  const mode=event.target.dataset.mode;
  if(mode)renderAuth(mode);
});
document.querySelector('#menuToggle').addEventListener('click',()=>document.querySelector('.topbar nav').classList.toggle('open'));

const spacesCarousel=document.querySelector('#spacesCarousel');
document.querySelectorAll('[data-space-step]').forEach(button=>button.addEventListener('click',()=>{
  const card=spacesCarousel.querySelector('.space-card');
  if(!card)return;
  const gap=parseFloat(getComputedStyle(spacesCarousel).gap)||0;
  spacesCarousel.scrollBy({left:(card.getBoundingClientRect().width+gap)*Number(button.dataset.spaceStep),behavior:'smooth'});
}));

document.querySelectorAll('.book-space').forEach(button=>button.addEventListener('click',()=>{
  document.querySelector('[name="room"]').value=button.dataset.room;
  const earliest=new Date(Date.now()+3600000);
  earliest.setMinutes(Math.ceil(earliest.getMinutes()/30)*30,0,0);
  document.querySelector('[name="starts_at"]').min=new Date(earliest-earliest.getTimezoneOffset()*60000).toISOString().slice(0,16);
  bookingDialog.showModal();
}));

authForm.addEventListener('submit',async event=>{
  event.preventDefault();
  clearFieldErrors();
  if(!validateForm())return;
  const submit=document.querySelector('#submitAuth');
  submit.disabled=true;
  submit.classList.add('is-loading');
  submit.textContent='Подождите…';
  try{
    const data=Object.fromEntries(new FormData(authForm));
    delete data.password_confirm;
    if(data.consent)data.consent=true;
    const result=await api(authMode==='login'?'login.php':'register.php',{method:'POST',body:JSON.stringify(data)});
    authDialog.close();
    localStorage.setItem('contentlab_user',JSON.stringify({role:result.role}));
    notify(result.message);
    window.setTimeout(()=>location.href=result.role==='admin'?'admin.html':'dashboard.html',500);
  }catch(error){
    if(error.field)showFieldError(error.field,error.message);
    else if(error.fields.length)error.fields.forEach(name=>showFieldError(name,error.message));
    else if(authMode==='login'){
      showFieldError('login',error.message);
      showFieldError('password',error.message);
    }else document.querySelector('#formError').textContent=error.message;
  }finally{
    submit.disabled=false;
    submit.classList.remove('is-loading');
    submit.innerHTML=authMode==='login'?'Войти <span>↗</span>':'Создать аккаунт <span>↗</span>';
  }
});

document.querySelector('#bookingForm').addEventListener('submit',async event=>{
  event.preventDefault();
  const form=event.currentTarget;
  const error=document.querySelector('#bookingError');
  const submit=form.querySelector('button[type="submit"],button:not([type])');
  error.textContent='';
  if(!localStorage.getItem('contentlab_user')){
    bookingDialog.close();renderAuth('login');authDialog.showModal();return;
  }
  if(!form.reportValidity())return;
  submit.disabled=true;submit.classList.add('is-loading');
  try{
    const result=await api('bookings.php',{method:'POST',body:JSON.stringify(Object.fromEntries(new FormData(form)))});
    bookingDialog.close();form.reset();notify(result.message);
  }catch(requestError){error.textContent=requestError.message;}
  finally{submit.disabled=false;submit.classList.remove('is-loading');}
});

let currentUser=null;
try{currentUser=JSON.parse(localStorage.getItem('contentlab_user')||'null');}catch{localStorage.removeItem('contentlab_user');}
if(currentUser){
  const loginButton=document.querySelector('#loginOpen');
  const registerButton=document.querySelector('#registerOpen');
  loginButton.textContent='Мой кабинет';
  loginButton.onclick=()=>location.href=currentUser.role==='admin'?'admin.html':'dashboard.html';
  registerButton.textContent='Выйти';
  registerButton.onclick=async()=>{
    try{await api('logout.php',{method:'POST',body:'{}'});}catch{}
    localStorage.removeItem('contentlab_user');location.reload();
  };
}
