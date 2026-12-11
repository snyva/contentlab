const authDialog=document.querySelector('#authDialog');
const bookingDialog=document.querySelector('#bookingDialog');
const authForm=document.querySelector('#authForm');
const fields=document.querySelector('#dynamicFields');
const bookingDate=document.querySelector('#bookingForm [name="booking_date"]');
const startsInput=document.querySelector('#bookingForm [name="starts_at"]');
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
  if(input.name==='phone'&&input.validity.patternMismatch)return 'Формат: +79991234567.';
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
    <label>Телефон<input name="phone" type="tel" placeholder="+79991234567" pattern="[+]7[0-9]{10}" autocomplete="tel" required><small class="field-error" data-error-for="phone"></small></label>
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

function openBookingForRoom(roomName){
  document.querySelector('#bookingForm [name="room"]').value=roomName;
  const earliest=new Date(Date.now()+3600000);
  earliest.setMinutes(Math.ceil(earliest.getMinutes()/30)*30,0,0);
  const today=new Date();
  bookingDate.min=new Date(today-today.getTimezoneOffset()*60000).toISOString().slice(0,10);
  bookingDate.value=new Date(earliest-earliest.getTimezoneOffset()*60000).toISOString().slice(0,10);
  startsInput.value='';
  bookingDialog.showModal();
  bookingContentReady.then(()=>loadSlots());
}
document.querySelectorAll('.book-space').forEach(button=>button.addEventListener('click',()=>openBookingForRoom(button.dataset.room)));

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
  if(!startsInput.value){error.textContent='Выберите свободное время в календаре.';availabilityCalendar.focus();return;}
  submit.disabled=true;submit.classList.add('is-loading');
  try{
    const payload=Object.fromEntries(new FormData(form));
    payload.duration_hours=Number(form.querySelector('[name="duration_hours"]')?.value||1);
    payload.service_ids=[...form.querySelectorAll('[name="service_ids[]"]:checked')].map(input=>Number(input.value));
    payload.promo_code=form.querySelector('[name="promo_code"]')?.value||'';
    const result=await api('bookings.php',{method:'POST',body:JSON.stringify(payload)});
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

// Assignment 2 booking helpers: availability, duration, add-ons and live quotes.
const bookingForm=document.querySelector('#bookingForm');
const ru=s=>s;
const detailDialog=document.createElement('dialog');
detailDialog.className='modal-card room-details-dialog';
detailDialog.innerHTML='<button class="modal-close" aria-label="\u0417\u0430\u043a\u0440\u044b\u0442\u044c">×</button><div class="eyebrow">CONTENTLAB</div><div class="room-detail-content"></div>';
document.body.append(detailDialog);
detailDialog.querySelector('.modal-close').onclick=()=>detailDialog.close();
let contentData={rooms:[],services:[],reviews:[]};
const detailEscape=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const durationSelect=document.createElement('label');
durationSelect.innerHTML='\u0414\u043b\u0438\u0442\u0435\u043b\u044c\u043d\u043e\u0441\u0442\u044c<select name="duration_hours" required>'+Array.from({length:12},(_,i)=>`<option value="${i+1}">${i+1} \u0447\u0430\u0441</option>`).join('')+'</select>';
const servicesBox=bookingForm.querySelector('.booking-services');
const promoLabel=document.createElement('label');
promoLabel.innerHTML='\u041f\u0440\u043e\u043c\u043e\u043a\u043e\u0434<input name="promo_code" maxlength="40" autocomplete="off">';
const quotePreview=document.createElement('div');quotePreview.className='quote-preview';quotePreview.setAttribute('aria-live','polite');
bookingForm.insertBefore(durationSelect,bookingForm.querySelector('.form-error'));
bookingForm.insertBefore(promoLabel,bookingForm.querySelector('.form-error'));
bookingForm.insertBefore(quotePreview,bookingForm.querySelector('.form-error'));
const roomSelect=bookingForm.querySelector('[name="room"]');
const availabilityCalendar=document.querySelector('#availabilityCalendar');
let calendarRequest=0;
const translatedServiceName=name=>({'Basic light':'Базовый свет','RGB light':'Цветной свет RGB','Smoke machine':'Дым-машина'}[name]||name);
async function loadBookingContent(){
  const response=await fetch('api/content.php',{headers:{Accept:'application/json'}});
  const data=await response.json();
  if(!response.ok)throw new Error(data.message||'Не удалось загрузить список залов.');
  contentData=data;
    servicesBox.querySelector('.service-options').innerHTML=contentData.services.map(service=>`<label class="service-option"><input type="checkbox" name="service_ids[]" value="${Number(service.id)}"><span>${detailEscape(translatedServiceName(service.name))} ${Number(service.price)===0?'':`+ ${Number(service.price).toLocaleString('ru-RU')} ₽`}</span></label>`).join('');
    [...roomSelect.options].forEach(option=>{const room=contentData.rooms.find(item=>item.name===option.value||item.name===option.text);if(room)option.dataset.roomId=room.id;});
    document.querySelectorAll('.space-card').forEach(card=>{const name=card.querySelector('h3')?.textContent;const room=contentData.rooms.find(item=>item.name===name);if(!room)return;const price=card.querySelector('.price');if(price)price.textContent=`${Number(room.hourly_rate).toLocaleString('ru-RU')} ₽ / \u0447`;if(room.photo_url){const image=card.querySelector('.space-photo img');if(image)image.src=room.photo_url;}});
}
async function loadSlots(){
  const requestId=++calendarRequest;
  const room=contentData.rooms.find(item=>item.name===roomSelect.value||item.id===Number(roomSelect.selectedOptions[0]?.dataset.roomId));
  if(!room)return;
  if(!bookingDate.value){availabilityCalendar.innerHTML='<p class="calendar-hint">Выберите дату, чтобы увидеть свободное время.</p>';return;}
  availabilityCalendar.innerHTML='<p class="calendar-hint">Загружаем расписание…</p>';
  try{
    const anchor=new Date(`${bookingDate.value}T12:00:00`);
    const mondayOffset=(anchor.getDay()+6)%7;
    anchor.setDate(anchor.getDate()-mondayOffset);
    const dates=Array.from({length:7},(_,index)=>{const day=new Date(anchor);day.setDate(anchor.getDate()+index);return new Date(day-day.getTimezoneOffset()*60000).toISOString().slice(0,10);});
    const duration=durationSelect.querySelector('select').value;
    const days=await Promise.all(dates.map(async date=>{
      const response=await fetch(`api/availability.php?room_id=${room.id}&date=${encodeURIComponent(date)}&duration=${duration}`,{headers:{Accept:'application/json'}});
      const data=await response.json();if(!response.ok)throw new Error(data.message||'Не удалось загрузить расписание');
      return {date,slots:data.slots||[]};
    }));
    if(requestId!==calendarRequest)return;
    const times=[...new Set(days.flatMap(day=>day.slots.map(slot=>slot.starts_at)))].sort();
    const dayLabel=date=>new Date(`${date}T12:00:00`).toLocaleDateString('ru-RU',{weekday:'short',day:'numeric',month:'short'});
    const header=`<div class="availability-row availability-head"><span>Время</span>${days.map(day=>`<span>${dayLabel(day.date)}</span>`).join('')}</div>`;
    const body=times.map(time=>`<div class="availability-row"><span class="availability-time">${time}</span>${days.map(day=>{const slot=day.slots.find(item=>item.starts_at===time);const available=Boolean(slot?.available);const selected=startsInput.value===`${day.date}T${time}`;const state=slot?(available?'Свободно':'Занято'):'—';return `<button type="button" class="availability-slot ${slot?(available?'is-free':'is-busy'):'is-closed'} ${selected?'is-selected':''}" data-date="${day.date}" data-time="${time}" ${available?'':'disabled'} aria-label="${dayLabel(day.date)}, ${time}: ${slot?(available?'свободно':'занято'):'студия закрыта'}">${state}</button>`;}).join('')}</div>`).join('');
    availabilityCalendar.innerHTML=`<div class="availability-grid" role="grid" aria-label="Свободное время по залу">${header}${body}</div><p class="calendar-hint">Выберите свободную ячейку. Показана неделя с понедельника.</p>`;
    availabilityCalendar.querySelectorAll('.availability-slot.is-free').forEach(button=>button.addEventListener('click',()=>{
      startsInput.value=`${button.dataset.date}T${button.dataset.time}`;
      bookingDate.value=button.dataset.date;
      updateQuote();loadSlots();
    }));
  }catch(error){if(requestId===calendarRequest)availabilityCalendar.innerHTML=`<p class="calendar-hint">${detailEscape(error.message||'Не удалось загрузить расписание')}</p>`;}
}
async function updateQuote(){
  if(!startsInput.value){quotePreview.textContent='Выберите свободное время';return;}
  const room=contentData.rooms.find(item=>item.name===roomSelect.value||item.id===Number(roomSelect.selectedOptions[0]?.dataset.roomId));if(!room)return;
  quotePreview.textContent='\u0421\u0447\u0438\u0442\u0430\u0435\u043c \u0441\u0442\u043e\u0438\u043c\u043e\u0441\u0442\u044c…';
  try{
    const response=await fetch('api/quote.php',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({room_id:Number(room.id),starts_at:startsInput.value,duration_hours:Number(durationSelect.querySelector('select').value),service_ids:[...bookingForm.querySelectorAll('[name="service_ids[]"]:checked')].map(i=>Number(i.value)),promo_code:promoLabel.querySelector('input').value})});
    const data=await response.json();if(!response.ok)throw Error(data.message||'');
    quotePreview.textContent=`\u041a \u043e\u043f\u043b\u0430\u0442\u0435: ${Number(data.quote.total_price).toLocaleString('ru-RU')} ₽`+(Number(data.quote.discount_amount)?` (\u0441\u043a\u0438\u0434\u043a\u0430 ${Number(data.quote.discount_amount).toLocaleString('ru-RU')} ₽)`:'');
  }catch(error){quotePreview.textContent=error.message||'\u0412\u044b\u0431\u0435\u0440\u0438\u0442\u0435 \u0434\u043e\u0441\u0442\u0443\u043f\u043d\u043e\u0435 \u0432\u0440\u0435\u043c\u044f';}
}
[roomSelect,bookingDate,durationSelect.querySelector('select')].forEach(el=>el.addEventListener('change',()=>{startsInput.value='';loadSlots();updateQuote();}));
[promoLabel.querySelector('input'),servicesBox].forEach(el=>el.addEventListener('change',updateQuote));
document.querySelectorAll('.space-card').forEach((card,index)=>{
  const button=card.querySelector('.book-space');if(!button)return;
  const infoButton=document.createElement('button');infoButton.type='button';infoButton.className='room-more';infoButton.textContent='\u041e \u0437\u0430\u043b\u0435';
  card.querySelector('.space-info')?.append(infoButton);
  infoButton.addEventListener('click',()=>{
    const name=button.dataset.room,room=contentData.rooms.find(item=>item.name===name)||contentData.rooms[index];
    if(!room)return;
    const card=document.querySelectorAll('.space-card')[index];
    const cardImage=card?.querySelector('.space-photo img')?.src||'';
    const galleryItems=room.gallery?.length?room.gallery.map(image=>({src:image.image_url,alt:image.alt_text})):([{src:room.photo_url||cardImage,alt:room.name}].filter(image=>image.src));
    const gallery=galleryItems.map(image=>`<img src="${detailEscape(image.src)}" alt="${detailEscape(image.alt)}">`).join('');
    const tags=[...(card?.querySelectorAll('.space-tags span')||[])].map(item=>item.textContent.trim());
    const area=Number(room.area_m2)>0?Number(room.area_m2):Number((tags.find(tag=>tag.includes('м²'))||'').replace(/[^0-9.]/g,''));
    const equipment=room.basic_equipment||tags.filter(tag=>!tag.includes('м²')).join(' · ')||'Не указано';
    const height=Number(room.ceiling_height_m)>0?`${Number(room.ceiling_height_m)} м`:'Не указана';
    const rules=room.studio_rules||'Уточните правила студии у администратора перед съёмкой.';
    detailDialog.querySelector('.room-detail-content').innerHTML=`<h2>${detailEscape(room.name)}</h2><p>${detailEscape(room.description)}</p><p><b>${Number(room.hourly_rate).toLocaleString('ru-RU')} ₽ / \u0447\u0430\u0441</b> · ${area?`${area} м²`:'Площадь не указана'} · ${height}</p><p><b>Оборудование:</b> ${detailEscape(equipment)}</p><p><b>Правила:</b> ${detailEscape(rules)}</p><div class="room-gallery">${gallery}</div><button type="button" class="btn-dark room-detail-book">Забронировать зал <span>↗</span></button>`;
    detailDialog.querySelector('.room-detail-book').addEventListener('click',()=>{detailDialog.close();openBookingForRoom(room.name);});
    detailDialog.showModal();
  });
});

const bookingContentReady=loadBookingContent().catch(error=>{
  availabilityCalendar.innerHTML=`<p class="calendar-hint">${detailEscape(error.message||'Не удалось загрузить залы.')}</p>`;
});
bookingContentReady.then(()=>{
  if(contentData.reviews?.length){
    const quote=document.querySelector('.quote');
    quote.innerHTML='<div class="eyebrow">\u041e\u0442\u0437\u044b\u0432\u044b \u0433\u043e\u0441\u0442\u0435\u0439</div><div class="public-reviews">'+contentData.reviews.map(review=>`<article class="public-review"><div class="stars">${'★'.repeat(Number(review.rating))}</div><blockquote>${detailEscape(review.comment)}</blockquote><b>${detailEscape(review.full_name)}</b><small>${detailEscape(review.room)}</small></article>`).join('')+'</div>';
  }else{document.querySelector('.quote').innerHTML='<div class="eyebrow">\u041e\u0442\u0437\u044b\u0432\u044b \u0433\u043e\u0441\u0442\u0435\u0439</div><p>\u041e\u0442\u0437\u044b\u0432\u044b \u043f\u043e\u044f\u0432\u044f\u0442\u0441\u044f \u0437\u0434\u0435\u0441\u044c \u043f\u043e\u0441\u043b\u0435 \u043c\u043e\u0434\u0435\u0440\u0430\u0446\u0438\u0438.</p>';}
});
