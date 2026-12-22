const statusNames={new:'Новая',scheduled:'Съёмка назначена',completed:'Завершено',cancelled:'Отменено'};
const statusEntries=Object.entries(statusNames);
const roomColors=['#a6d94d','#7486cf','#dc8b67'];
const weekNames=['Пн','Вт','Ср','Чт','Пт','Сб','Вс'];
const filters={status:document.querySelector('#filterStatus'),room:document.querySelector('#filterRoom'),date:document.querySelector('#filterDate'),search:document.querySelector('#search')};
let rows=[];
let roomPopularity=[];
let weekly=[];
let revenueByWeek=[];
let popularService=null;
let occupancy=0;
let loading=false;
const periodPreset=document.createElement('label');periodPreset.innerHTML='\u0411\u044b\u0441\u0442\u0440\u044b\u0439 \u043f\u0435\u0440\u0438\u043e\u0434<select id="periodPreset"><option value="today">\u0421\u0435\u0433\u043e\u0434\u043d\u044f</option><option value="week">\u041d\u0435\u0434\u0435\u043b\u044f</option><option value="month" selected>\u041c\u0435\u0441\u044f\u0446</option><option value="custom">\u0414\u0438\u0430\u043f\u0430\u0437\u043e\u043d</option></select>';
const periodFrom=document.createElement('label');periodFrom.innerHTML='\u041f\u0435\u0440\u0438\u043e\u0434 \u0441<input id="periodFrom" type="date">';
const periodTo=document.createElement('label');periodTo.innerHTML='\u041f\u043e<input id="periodTo" type="date">';
filters.date.closest('.admin-filters').append(periodPreset,periodFrom,periodTo);
const localDate=d=>{const x=new Date(d);return new Date(x-x.getTimezoneOffset()*60000).toISOString().slice(0,10)};
function setPeriod(value){
  const today=new Date();today.setHours(0,0,0,0);
  let from=today;
  if(value==='week'){from=new Date(today);from.setDate(today.getDate()-(today.getDay()+6)%7);}
  if(value==='month')from=new Date(today.getFullYear(),today.getMonth(),1);
  periodFrom.querySelector('input').value=localDate(from);periodTo.querySelector('input').value=localDate(today);
}
setPeriod('month');
const cms=document.createElement('section');cms.className='admin-cms';cms.innerHTML='<div class="admin-orders-heading"><div><div class="eyebrow">CONTENTLAB CMS</div><h2>\u0423\u043f\u0440\u0430\u0432\u043b\u0435\u043d\u0438\u0435 \u0437\u0430\u043b\u0430\u043c\u0438, \u0443\u0441\u043b\u0443\u0433\u0430\u043c\u0438 \u0438 \u043e\u0442\u0437\u044b\u0432\u0430\u043c\u0438</h2></div></div><div class="cms-columns"><article class="admin-panel"><h3>\u0417\u0430\u043b\u044b \u0438 \u0442\u0430\u0440\u0438\u0444\u044b</h3><div id="cmsRooms"></div><form id="roomEditor" class="cms-form"><input name="id" type="hidden"><input name="name" placeholder="\u041d\u0430\u0437\u0432\u0430\u043d\u0438\u0435 \u0437\u0430\u043b\u0430" required><input name="hourly_rate" type="number" min="0" placeholder="\u0426\u0435\u043d\u0430 \u0437\u0430 \u0447\u0430\u0441" required><input name="area_m2" type="number" min="0" step="0.1" placeholder="\u041f\u043b\u043e\u0449\u0430\u0434\u044c, \u043c²"><input name="ceiling_height_m" type="number" min="0" step="0.1" placeholder="\u0412\u044b\u0441\u043e\u0442\u0430 \u043f\u043e\u0442\u043e\u043b\u043a\u0430"><input name="photo_url" type="text" placeholder="URL \u043e\u0441\u043d\u043e\u0432\u043d\u043e\u0433\u043e \u0444\u043e\u0442\u043e"><textarea name="description" placeholder="\u041e\u043f\u0438\u0441\u0430\u043d\u0438\u0435"></textarea><textarea name="basic_equipment" placeholder="\u041e\u0431\u043e\u0440\u0443\u0434\u043e\u0432\u0430\u043d\u0438\u0435"></textarea><textarea name="studio_rules" placeholder="\u041f\u0440\u0430\u0432\u0438\u043b\u0430"></textarea><label><input name="is_active" type="checkbox" checked> \u0410\u043a\u0442\u0438\u0432\u0435\u043d</label><button class="btn-dark">\u0421\u043e\u0445\u0440\u0430\u043d\u0438\u0442\u044c \u0437\u0430\u043b</button></form></article><article class="admin-panel"><h3>\u0423\u0441\u043b\u0443\u0433\u0438</h3><div id="cmsServices"></div><form id="serviceEditor" class="cms-form"><input name="name" placeholder="\u041d\u0430\u0437\u0432\u0430\u043d\u0438\u0435 \u0443\u0441\u043b\u0443\u0433\u0438" required><input name="price" type="number" min="0" placeholder="\u0426\u0435\u043d\u0430" required><input name="description" placeholder="\u041e\u043f\u0438\u0441\u0430\u043d\u0438\u0435"><button class="btn-dark">\u0414\u043e\u0431\u0430\u0432\u0438\u0442\u044c</button></form><hr><form id="promoEditor" class="cms-form"><input name="code" placeholder="\u041f\u0440\u043e\u043c\u043e\u043a\u043e\u0434" required><select name="discount_type"><option value="percent">%</option><option value="fixed">₽</option></select><input name="discount_value" type="number" min="1" placeholder="\u0421\u043a\u0438\u0434\u043a\u0430" required><input name="valid_from" type="datetime-local" required><input name="valid_until" type="datetime-local" required><input name="usage_limit" type="number" min="1" placeholder="\u041b\u0438\u043c\u0438\u0442"><button class="btn-dark">\u0421\u043e\u0437\u0434\u0430\u0442\u044c \u043f\u0440\u043e\u043c\u043e\u043a\u043e\u0434</button></form></article></div><article class="admin-panel"><h3>\u041c\u043e\u0434\u0435\u0440\u0430\u0446\u0438\u044f \u043e\u0442\u0437\u044b\u0432\u043e\u0432</h3><div id="cmsReviews"></div></article>';
document.querySelector('.admin-orders').before(cms);
document.querySelector('.admin-charts').insertAdjacentHTML('beforeend','<article class="admin-panel"><div class="admin-panel-heading"><div><div class="eyebrow">\u0412\u044b\u0440\u0443\u0447\u043a\u0430</div><h2>\u0414\u0438\u043d\u0430\u043c\u0438\u043a\u0430 \u043f\u043e \u043d\u0435\u0434\u0435\u043b\u044f\u043c</h2></div></div><div id="revenueChart" class="revenue-chart"></div></article>');
document.querySelector('#roomEditor [name="photo_url"]').insertAdjacentHTML('afterend','<textarea name="gallery_urls" placeholder="\u0421\u0441\u044b\u043b\u043a\u0438 \u043d\u0430 \u0444\u043e\u0442\u043e \u0433\u0430\u043b\u0435\u0440\u0435\u0438, \u043f\u043e \u043e\u0434\u043d\u043e\u0439 \u043d\u0430 \u0441\u0442\u0440\u043e\u043a\u0435"></textarea>');
document.querySelector('#roomEditor [name="gallery_urls"]').insertAdjacentHTML('afterend','<label class="cms-upload">\u0417\u0430\u0433\u0440\u0443\u0437\u0438\u0442\u044c \u0444\u043e\u0442\u043e \u0437\u0430\u043b\u0430 (JPG, PNG, WebP, \u0434\u043e 8 \u041c\u0411)<input name="room_images" type="file" accept="image/jpeg,image/png,image/webp" multiple></label><label class="cms-upload-cover"><input name="main_photo" type="checkbox" checked> \u041f\u0435\u0440\u0432\u043e\u0435 \u0444\u043e\u0442\u043e \u0441\u0434\u0435\u043b\u0430\u0442\u044c \u043e\u0431\u043b\u043e\u0436\u043a\u043e\u0439</label>');
const scheduleForm=document.createElement('form');scheduleForm.id='scheduleEditor';scheduleForm.className='cms-form';scheduleForm.innerHTML='<h3>\u0420\u0430\u0441\u043f\u0438\u0441\u0430\u043d\u0438\u0435 \u0437\u0430\u043b\u0430</h3><select name="room_id" id="scheduleRoom"></select><select name="weekday">'+['\u041f\u043d','\u0412\u0442','\u0421\u0440','\u0427\u0442','\u041f\u0442','\u0421\u0431','\u0412\u0441'].map((day,i)=>`<option value="${i}">${day}</option>`).join('')+'</select><input name="open_time" type="time" value="09:00" required><input name="close_time" type="time" value="23:00" required><label><input name="is_closed" type="checkbox"> \u0412\u044b\u0445\u043e\u0434\u043d\u043e\u0439</label><button class="btn-dark">\u0421\u043e\u0445\u0440\u0430\u043d\u0438\u0442\u044c</button>';
document.querySelector('#roomEditor').after(scheduleForm);

const escapeHtml=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
const prettyDate=value=>new Date(String(value).replace(' ','T')).toLocaleString('ru-RU',{dateStyle:'medium',timeStyle:'short'});

async function refresh(){
  if(loading)return;
  loading=true;
  const button=document.querySelector('#refresh');
  button.disabled=true;
  button.classList.add('is-loading');
  document.querySelector('#adminMessage').textContent='';
  try{
    const query=new URLSearchParams({from:periodFrom.querySelector('input').value,to:periodTo.querySelector('input').value});
    const response=await fetch(`api/admin.php?${query}`,{headers:{Accept:'application/json'}});
    const data=await response.json();
    if(!response.ok)throw new Error(data.message||'Не удалось загрузить данные');
    rows=data.bookings||[];
    roomPopularity=data.room_popularity||[];
    weekly=data.weekly||Array(7).fill(0);
    revenueByWeek=data.revenue_by_week||[];popularService=data.popular_service||null;occupancy=Number(data.stats?.occupancy_percent||0);
    renderStats(data.stats||{});
    renderCharts();
    renderExtraCharts();
    renderRoomOptions();
    render();
    const cmsResponse=await fetch('api/admin-content.php',{headers:{Accept:'application/json'}});const cmsData=await cmsResponse.json();if(!cmsResponse.ok)throw Error(cmsData.message||'CMS API error');renderCms(cmsData);
  }catch(error){
    document.querySelector('#orders').innerHTML=`<div class="admin-empty">${escapeHtml(error.message)}</div>`;
  }finally{
    loading=false;
    button.disabled=false;
    button.classList.remove('is-loading');
  }
}

function renderStats(stats){
  const items=[
    ['Всего заявок',stats.total||0,'за всё время'],
    ['Новые',stats.new||0,'ожидают обработки'],
    ['Назначено сегодня',stats.today||0,'съёмок на сегодня'],
    ['Оплачено',`${stats.paid_percent||0}%`,`${stats.paid_count||0} броней`],
  ];
  document.querySelector('#stats').innerHTML=items.map(([label,value,note],index)=>
    `<article class="admin-kpi"><span class="admin-kpi-index">0${index+1}</span><small>${label}</small><strong>${value}</strong><span class="admin-kpi-note">${note}</span></article>`
  ).join('');
}

function renderCharts(){
  const total=roomPopularity.reduce((sum,item)=>sum+Number(item.total),0);
  let cursor=0;
  const slices=roomPopularity.map((item,index)=>{
    const amount=Number(item.total);
    const from=cursor;
    cursor+=total?amount/total*100:0;
    return `${roomColors[index%roomColors.length]} ${from}% ${cursor}%`;
  });
  const roomChart=document.querySelector('#roomChart');
  roomChart.innerHTML=roomPopularity.length?`
    <div class="donut" style="--donut:${slices.join(',')}"><div class="donut-center"><strong>${total}</strong><span>броней</span></div></div>
    <ul class="chart-legend">${roomPopularity.map((item,index)=>`<li><i style="--legend:${roomColors[index%roomColors.length]}"></i><span>${escapeHtml(item.room)}</span><b>${item.total}</b></li>`).join('')}</ul>
  `:'<p class="admin-empty">Пока нет данных по залам</p>';
  const max=Math.max(1,...weekly.map(Number));
  document.querySelector('#weekChart').innerHTML=`<div class="week-bars">${weekNames.map((day,index)=>{
    const value=Number(weekly[index]||0);
    const height=value?Math.max(8,Math.round(value/max*100)):3;
    return `<div class="week-bar"><span class="week-count">${value||''}</span><div class="week-track"><i style="height:${height}%"></i></div><span class="week-day">${day}</span></div>`;
  }).join('')}</div>`;
}

function renderExtraCharts(){
  const max=Math.max(1,...revenueByWeek.map(row=>Number(row.revenue)));
  document.querySelector('#revenueChart').innerHTML=revenueByWeek.length?`<div class="revenue-bars">${revenueByWeek.map(row=>`<div class="revenue-bar"><span>${Number(row.revenue).toLocaleString('ru-RU')} ₽</span><i style="height:${Math.max(4,Number(row.revenue)/max*100)}%"></i><small>${escapeHtml(row.label)}</small></div>`).join('')}</div>`:'<p class="admin-empty">\u041d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445 \u0437\u0430 \u043f\u0435\u0440\u0438\u043e\u0434</p>';
  let insight=document.querySelector('#analyticsInsight');if(!insight){insight=document.createElement('div');insight.id='analyticsInsight';insight.className='admin-insights';document.querySelector('#weekChart').after(insight);}
  insight.innerHTML=`<span>\u0417\u0430\u0433\u0440\u0443\u0436\u0435\u043d\u043d\u043e\u0441\u0442\u044c: <b>${occupancy}%</b></span><span>\u0427\u0430\u0449\u0435 \u0432\u0441\u0435\u0433\u043e: <b>${escapeHtml(popularService?.name||'—')}</b></span>`;
}

function renderRoomOptions(){
  const select=filters.room;
  const selected=select.value;
  const rooms=[...new Set([...roomPopularity.map(room=>room.room),...rows.map(row=>row.room)])];
  select.innerHTML='<option value="">Все залы</option>'+rooms.map(room=>`<option value="${escapeHtml(room)}">${escapeHtml(room)}</option>`).join('');
  select.value=selected;
}

function filteredRows(){
  const query=filters.search.value.trim().toLocaleLowerCase('ru');
  return rows.filter(row=>
    (!filters.status.value||row.status===filters.status.value)&&
    (!filters.room.value||row.room===filters.room.value)&&
    (!filters.date.value||String(row.starts_at).slice(0,10)===filters.date.value)&&
    (!query||`${row.full_name} ${row.phone}`.toLocaleLowerCase('ru').includes(query))
  );
}


function statusControl(row){
  return `<select class="status-select" data-id="${Number(row.id)}" aria-label="Booking status">${statusEntries.map(([value,label])=>`<option value="${value}" ${value===row.status?'selected':''}>${label}</option>`).join('')}</select> <button type="button" class="payment-toggle" data-id="${Number(row.id)}" data-value="${row.payment_status==='paid'?'unpaid':'paid'}">${row.payment_status==='paid'?'\u041e\u043f\u043b\u0430\u0447\u0435\u043d\u043e':'\u041e\u0442\u043c\u0435\u0442\u0438\u0442\u044c \u043e\u043f\u043b\u0430\u0442\u0443'}</button>`;
}

function render(){
  const root=document.querySelector('#orders');
  const filtered=filteredRows();
  const view=document.querySelector('#view').value;
  if(!filtered.length){root.innerHTML='<div class="admin-empty">По выбранным условиям заявок нет.</div>';return;}
  if(view==='cards'){
    root.innerHTML=`<div class="booking-cards">${filtered.map(row=>`
      <article class="booking-card"><div class="booking-card-top"><span class="booking-id">Заявка №${Number(row.id)}</span>${statusControl(row)}</div>
        <h3>${escapeHtml(row.full_name)}</h3><a href="tel:${escapeHtml(row.phone)}">${escapeHtml(row.phone)}</a>
        <dl><div><dt>Зал</dt><dd>${escapeHtml(row.room)}</dd></div><div><dt>Начало</dt><dd>${escapeHtml(prettyDate(row.starts_at))}</dd></div><div><dt>Оплата</dt><dd>${row.payment_method==='sbp'?'СБП':'При посещении'}</dd></div></dl>
      </article>`).join('')}</div>`;
  }else{
    root.innerHTML=`<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Клиент</th><th>Телефон</th><th>Зал</th><th>Начало съёмки</th><th>Способ оплаты</th><th>Статус заявки</th></tr></thead><tbody>${filtered.map(row=>`
      <tr><td><strong>${escapeHtml(row.full_name)}</strong><small>№${Number(row.id)}</small></td><td><a href="tel:${escapeHtml(row.phone)}">${escapeHtml(row.phone)}</a></td><td>${escapeHtml(row.room)}</td><td>${escapeHtml(prettyDate(row.starts_at))}</td><td>${row.payment_method==='sbp'?'СБП':'При посещении'}</td><td>${statusControl(row)}</td></tr>`).join('')}</tbody></table></div>`;
  }
  root.querySelectorAll('.status-select').forEach(select=>select.addEventListener('change',()=>updateStatus(select)));
}

async function updateStatus(select){
  const previous=rows.find(row=>Number(row.id)===Number(select.dataset.id))?.status;
  select.disabled=true;
  try{
    const response=await fetch('api/admin.php',{method:'PATCH',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({id:Number(select.dataset.id),status:select.value})});
    const data=await response.json();
    if(!response.ok)throw new Error(data.message||'Не удалось обновить статус');
    document.querySelector('#adminMessage').textContent=data.message;
    await refresh();
  }catch(error){
    select.value=previous||'new';
    document.querySelector('#adminMessage').textContent=error.message;
  }finally{select.disabled=false;}
}

function renderCms(data){
  document.querySelector('#scheduleRoom').innerHTML=(data.rooms||[]).map(room=>`<option value="${Number(room.id)}">${escapeHtml(room.name)}</option>`).join('');
  const roomsRoot=document.querySelector('#cmsRooms');
  roomsRoot.innerHTML=(data.rooms||[]).map(room=>`<div class="cms-row"><span><b>${escapeHtml(room.name)}</b><small>${Number(room.hourly_rate).toLocaleString('ru-RU')} ₽ / \u0447 · ${Number(room.area_m2||0)} м²</small></span><button type="button" class="btn-quiet edit-room" data-id="${Number(room.id)}">\u0418\u0437\u043c.</button></div>`).join('');
  roomsRoot.querySelectorAll('.edit-room').forEach(button=>button.onclick=()=>{const room=data.rooms.find(item=>Number(item.id)===Number(button.dataset.id));const form=document.querySelector('#roomEditor');for(const [key,value] of Object.entries(room)){if(form.elements[key]&&form.elements[key].type!=='file'){if(form.elements[key].type==='checkbox')form.elements[key].checked=Boolean(Number(value));else form.elements[key].value=value??'';}}form.elements.room_images.value='';form.elements.main_photo.checked=true;form.scrollIntoView({behavior:'smooth',block:'center'});});
  document.querySelector('#cmsServices').innerHTML=(data.services||[]).map(service=>`<div class="cms-row"><span><b>${escapeHtml(service.name)}</b><small>${Number(service.price).toLocaleString('ru-RU')} ₽ · ${escapeHtml(service.description)}</small></span><button type="button" class="btn-quiet edit-service" data-id="${Number(service.id)}">\u0418\u0437\u043c.</button></div>`).join('')+(data.promos||[]).map(promo=>`<div class="cms-row"><span><b>${escapeHtml(promo.code)}</b><small>${escapeHtml(promo.discount_value)}${promo.discount_type==='percent'?'%':' ₽'} · ${Number(promo.usage_count)} / ${promo.usage_limit||'∞'}</small></span><button type="button" class="btn-quiet toggle-promo" data-id="${Number(promo.id)}">${Number(promo.is_active)?'\u0412\u044b\u043a\u043b.':'\u0412\u043a\u043b.'}</button></div>`).join('');
  document.querySelectorAll('.edit-service').forEach(button=>button.onclick=async()=>{const service=data.services.find(item=>Number(item.id)===Number(button.dataset.id));const name=prompt('\u041d\u0430\u0437\u0432\u0430\u043d\u0438\u0435',service.name);if(name===null)return;const price=prompt('\u0426\u0435\u043d\u0430',service.price);if(price===null)return;await saveCms({action:'service',id:Number(service.id),name,price:Number(price),description:service.description,is_active:Number(service.is_active)});});
  document.querySelectorAll('.toggle-promo').forEach(button=>button.onclick=()=>saveCms({action:'promo_toggle',id:Number(button.dataset.id)}));
  const reviewRoot=document.querySelector('#cmsReviews');
  reviewRoot.innerHTML=(data.reviews||[]).map(review=>`<div class="cms-review"><div><b>${escapeHtml(review.full_name)}</b> · ${escapeHtml(review.room)} · ${Number(review.rating)}/5 <span class="cms-review-state">${escapeHtml(review.moderation_status)}</span><p>${escapeHtml(review.comment)}</p></div><div class="cms-actions"><button class="btn-quiet moderate-review" data-id="${Number(review.id)}" data-status="approved">\u041e\u0434\u043e\u0431\u0440.</button><button class="btn-quiet moderate-review" data-id="${Number(review.id)}" data-status="hidden">\u0421\u043a\u0440\u044b\u0442\u044c</button></div></div>`).join('')||'<p class="admin-empty">\u041d\u0435\u0442 \u043e\u0442\u0437\u044b\u0432\u043e\u0432</p>';
  reviewRoot.querySelectorAll('.moderate-review').forEach(button=>button.onclick=()=>saveCms({action:'review_moderation',id:Number(button.dataset.id),status:button.dataset.status}));
}
async function saveCms(payload,{refreshAfter=true}={}){try{const response=await fetch('api/admin-content.php',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(payload)});const result=await response.json();if(!response.ok)throw Error(result.message||'CMS update failed');document.querySelector('#adminMessage').textContent=result.message;if(refreshAfter)refresh();return result;}catch(error){document.querySelector('#adminMessage').textContent=error.message;return null;}}
document.querySelector('#roomEditor').onsubmit=async event=>{event.preventDefault();const form=event.currentTarget;const files=[...form.elements.room_images.files];const makeCover=form.elements.main_photo.checked;const data=Object.fromEntries(new FormData(form));delete data.room_images;delete data.main_photo;data.action='room';data.is_active=form.is_active.checked;data.id=Number(data.id||0);const saved=await saveCms(data,{refreshAfter:files.length===0});if(!saved||!files.length)return;try{const upload=new FormData();upload.append('room_id',String(saved.id||data.id));if(makeCover)upload.append('main_photo','1');files.forEach(file=>upload.append('files[]',file));const response=await fetch('api/room-photos.php',{method:'POST',body:upload,headers:{Accept:'application/json'}});const result=await response.json();if(!response.ok)throw Error(result.message||'Photo upload failed');document.querySelector('#adminMessage').textContent=result.message;form.elements.room_images.value='';await refresh();}catch(error){document.querySelector('#adminMessage').textContent=error.message;await refresh();}};
document.querySelector('#serviceEditor').onsubmit=event=>{event.preventDefault();saveCms({...Object.fromEntries(new FormData(event.currentTarget)),action:'service',is_active:1});};
document.querySelector('#promoEditor').onsubmit=event=>{event.preventDefault();saveCms({...Object.fromEntries(new FormData(event.currentTarget)),action:'promo'});};
scheduleForm.onsubmit=event=>{event.preventDefault();const data=Object.fromEntries(new FormData(scheduleForm));data.action='schedule';data.is_closed=scheduleForm.is_closed.checked;saveCms(data);};
periodPreset.querySelector('select').addEventListener('change',event=>{if(event.target.value!=='custom')setPeriod(event.target.value);refresh();});
[periodFrom.querySelector('input'),periodTo.querySelector('input')].forEach(input=>input.addEventListener('change',()=>{periodPreset.querySelector('select').value='custom';refresh();}));
Object.values(filters).forEach(input=>input.addEventListener(input.type==='search'?'input':'change',render));
document.querySelector('#orders').addEventListener('click',async event=>{const button=event.target.closest('.payment-toggle');if(!button)return;try{const response=await fetch('api/admin.php',{method:'PATCH',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({id:Number(button.dataset.id),payment_status:button.dataset.value})});const data=await response.json();if(!response.ok)throw Error(data.message||'Payment update failed');document.querySelector('#adminMessage').textContent=data.message;refresh();}catch(error){document.querySelector('#adminMessage').textContent=error.message;}});
document.querySelector('#view').addEventListener('change',render);
document.querySelector('#refresh').addEventListener('click',refresh);
refresh();
window.setInterval(refresh,30000);
