const statusNames={new:'Новая',scheduled:'Съёмка назначена',completed:'Завершено',cancelled:'Отменено'};
const statusEntries=Object.entries(statusNames);
const roomColors=['#a6d94d','#7486cf','#dc8b67'];
const weekNames=['Пн','Вт','Ср','Чт','Пт','Сб','Вс'];
const filters={status:document.querySelector('#filterStatus'),room:document.querySelector('#filterRoom'),date:document.querySelector('#filterDate'),search:document.querySelector('#search')};
let rows=[];
let roomPopularity=[];
let weekly=[];
let loading=false;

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
    const response=await fetch('api/admin.php',{headers:{Accept:'application/json'}});
    const data=await response.json();
    if(!response.ok)throw new Error(data.message||'Не удалось загрузить данные');
    rows=data.bookings||[];
    roomPopularity=data.room_popularity||[];
    weekly=data.weekly||Array(7).fill(0);
    renderStats(data.stats||{});
    renderCharts();
    renderRoomOptions();
    render();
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
  return `<select class="status-select" data-id="${Number(row.id)}" aria-label="Статус заявки ${Number(row.id)}">${statusEntries.map(([value,label])=>`<option value="${value}" ${value===row.status?'selected':''}>${label}</option>`).join('')}</select>`;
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

Object.values(filters).forEach(input=>input.addEventListener(input.type==='search'?'input':'change',render));
document.querySelector('#view').addEventListener('change',render);
document.querySelector('#refresh').addEventListener('click',refresh);
refresh();
window.setInterval(refresh,30000);
