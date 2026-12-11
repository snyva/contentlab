const escapeText = value => String(value ?? '').replace(/[&<>"']/g, char => ({
  '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
}[char]));

const statusNames = {
  new: '\u041d\u043e\u0432\u0430\u044f',
  scheduled: '\u0421\u044a\u0451\u043c\u043a\u0430 \u043d\u0430\u0437\u043d\u0430\u0447\u0435\u043d\u0430',
  completed: '\u0417\u0430\u0432\u0435\u0440\u0448\u0435\u043d\u043e',
  cancelled: '\u041e\u0442\u043c\u0435\u043d\u0435\u043d\u043e'
};

async function request(path, options = {}) {
  const response = await fetch(`api/${path}`, {
    ...options,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(options.headers || {}) }
  });
  const data = await response.json();
  if (!response.ok) {
    const error = new Error(data.message || '\u041e\u0448\u0438\u0431\u043a\u0430 \u0437\u0430\u043f\u0440\u043e\u0441\u0430');
    error.status = response.status;
    throw error;
  }
  return data;
}

const prettyDate = value => new Date(String(value).replace(' ', 'T')).toLocaleString('ru-RU', { dateStyle: 'medium', timeStyle: 'short' });

async function loadProfile() {
  try {
    const { profile } = await request('profile.php');
    for (const [key, value] of Object.entries(profile)) {
      const field = document.querySelector(`[name="${key}"]`);
      if (field) field.value = value;
    }
  } catch (error) {
    if (error.status === 401) {
      localStorage.removeItem('contentlab_user');
      location.replace('index.html?auth=login');
      return;
    }
    document.querySelector('#profileMessage').textContent = error.message;
  }
}

async function loadNotifications() {
  try {
    const data = await request('notifications.php');
    document.querySelector('#unreadCount').textContent = data.unread_count;
    const panel = document.querySelector('#notificationPanel');
    panel.innerHTML = `<div class="notification-heading"><b>\u0423\u0432\u0435\u0434\u043e\u043c\u043b\u0435\u043d\u0438\u044f</b><button type="button" id="markAllRead">\u041e\u0442\u043c\u0435\u0442\u0438\u0442\u044c \u0432\u0441\u0451 \u043f\u0440\u043e\u0447\u0438\u0442\u0430\u043d\u043d\u044b\u043c</button></div>` +
      (data.notifications.length ? data.notifications.map(item => `<article class="notification-item ${Number(item.is_read) ? '' : 'unread'}" data-id="${Number(item.id)}"><b>${escapeText(item.title)}</b><p>${escapeText(item.body)}</p><small>${prettyDate(item.created_at)}</small></article>`).join('') : '<p>\u041f\u043e\u043a\u0430 \u043d\u0435\u0442 \u0443\u0432\u0435\u0434\u043e\u043c\u043b\u0435\u043d\u0438\u0439</p>');
    panel.hidden = true;
    panel.querySelectorAll('.notification-item.unread').forEach(item => item.onclick = async () => {
      await request('notifications.php', { method: 'PATCH', body: JSON.stringify({ id: Number(item.dataset.id) }) });
      loadNotifications();
    });
    panel.querySelector('#markAllRead').onclick = async () => {
      await request('notifications.php', { method: 'PATCH', body: JSON.stringify({ all: true }) });
      loadNotifications();
    };
  } catch {}
}

document.querySelector('#notificationsButton').onclick = () => {
  const panel = document.querySelector('#notificationPanel');
  panel.hidden = !panel.hidden;
};

document.querySelector('#logout').onclick = async () => {
  try { await request('logout.php', { method: 'POST', body: '{}' }); }
  finally { localStorage.removeItem('contentlab_user'); location.href = 'index.html'; }
};

document.querySelector('#profileForm').onsubmit = async event => {
  event.preventDefault();
  const form = event.currentTarget;
  const data = Object.fromEntries(new FormData(form));
  try {
    const result = await request('profile.php', { method: 'PATCH', body: JSON.stringify(data) });
    document.querySelector('#profileMessage').textContent = result.message;
    form.elements.password.value = '';
  } catch (error) {
    document.querySelector('#profileMessage').textContent = error.message;
  }
};

function reviewForm(booking) {
  if (booking.review_id) {
    return `<details class="review-details"><summary>\u041c\u043e\u0439 \u043e\u0442\u0437\u044b\u0432 · ${Number(booking.rating)}/5 · ${booking.moderation_status === 'approved' ? '\u043e\u043f\u0443\u0431\u043b\u0438\u043a\u043e\u0432\u0430\u043d' : '\u043d\u0430 \u043c\u043e\u0434\u0435\u0440\u0430\u0446\u0438\u0438'}</summary><form class="review-form" data-review="${Number(booking.review_id)}"><label>\u041e\u0446\u0435\u043d\u043a\u0430<select name="rating">${[5, 4, 3, 2, 1].map(n => `<option value="${n}" ${Number(booking.rating) === n ? 'selected' : ''}>${n}</option>`).join('')}</select></label><label>\u041e\u0442\u0437\u044b\u0432<textarea name="comment" required minlength="5" maxlength="2000">${escapeText(booking.comment)}</textarea></label><button class="btn-dark">\u0418\u0437\u043c\u0435\u043d\u0438\u0442\u044c</button><button type="button" class="btn-quiet delete-review" data-id="${Number(booking.review_id)}">\u0423\u0434\u0430\u043b\u0438\u0442\u044c</button></form></details>`;
  }
  return `<form class="review-form new-review" data-booking="${Number(booking.id)}"><label>\u041e\u0446\u0435\u043d\u043a\u0430<select name="rating">${[5, 4, 3, 2, 1].map(n => `<option value="${n}">${n}</option>`).join('')}</select></label><label>\u041e\u0442\u0437\u044b\u0432<textarea name="comment" required minlength="5" maxlength="2000"></textarea></label><button class="btn-dark">\u041e\u0442\u043f\u0440\u0430\u0432\u0438\u0442\u044c \u043e\u0442\u0437\u044b\u0432</button></form>`;
}

function bookingCard(booking) {
  const services = (booking.services || []).map(service => escapeText(service.name)).join(' · ') || '\u0411\u0435\u0437 \u0434\u043e\u043f\u0443\u0441\u043b\u0443\u0433';
  const canReschedule = ['new', 'scheduled'].includes(booking.status) && new Date(String(booking.starts_at).replace(' ', 'T')).getTime() - Date.now() > 86400000;
  return `<article class="booking-entry"><div class="booking-entry-head"><div><div class="eyebrow">BOOKING #${Number(booking.id)}</div><h2>${escapeText(booking.room)}</h2></div><span class="booking-status status-${escapeText(booking.status)}">${statusNames[booking.status] || escapeText(booking.status)}</span></div><p>${prettyDate(booking.starts_at)} · ${Number(booking.duration_hours)} \u0447\u0430\u0441\u0430</p><p>${services} · ${Number(booking.total_price || 0).toLocaleString('ru-RU')} ₽ · ${booking.payment_method === 'sbp' ? '\u0421\u0411\u041f' : '\u041e\u043f\u043b\u0430\u0442\u0430 \u043d\u0430 \u043c\u0435\u0441\u0442\u0435'}</p>${booking.status === 'new' ? `<button class="btn-quiet cancel-booking" data-id="${Number(booking.id)}">\u041e\u0442\u043c\u0435\u043d\u0438\u0442\u044c</button>` : ''}${canReschedule ? `<button class="btn-quiet reschedule-toggle" data-id="${Number(booking.id)}">\u041f\u0435\u0440\u0435\u043d\u0435\u0441\u0442\u0438</button><form class="reschedule-form" data-id="${Number(booking.id)}" hidden><label>\u041d\u043e\u0432\u044b\u0435 \u0434\u0430\u0442\u0430 \u0438 \u0432\u0440\u0435\u043c\u044f<input type="datetime-local" name="starts_at" required></label><button class="btn-dark">\u0421\u043e\u0445\u0440\u0430\u043d\u0438\u0442\u044c</button></form>` : ''}${booking.status === 'completed' ? reviewForm(booking) : ''}</article>`;
}

async function loadBookings() {
  const root = document.querySelector('#myBookings');
  try {
    const { bookings } = await request('bookings.php');
    root.innerHTML = bookings.length ? bookings.map(bookingCard).join('') : '<div class="admin-empty">\u0411\u0440\u043e\u043d\u0438\u0440\u043e\u0432\u043e\u043a \u043f\u043e\u043a\u0430 \u043d\u0435\u0442. <a href="index.html#spaces">\u0412\u044b\u0431\u0440\u0430\u0442\u044c \u0437\u0430\u043b</a></div>';
    root.querySelectorAll('.cancel-booking').forEach(button => button.onclick = async () => {
      if (!confirm('\u041e\u0442\u043c\u0435\u043d\u0438\u0442\u044c \u0437\u0430\u044f\u0432\u043a\u0443?')) return;
      try { await request('bookings.php', { method: 'PATCH', body: JSON.stringify({ id: Number(button.dataset.id), action: 'cancel' }) }); loadBookings(); loadNotifications(); }
      catch (error) { alert(error.message); }
    });
    root.querySelectorAll('.reschedule-toggle').forEach(button => button.onclick = () => {
      const form = root.querySelector(`.reschedule-form[data-id="${button.dataset.id}"]`);
      form.hidden = !form.hidden;
      const min = new Date(Date.now() + 3600000);
      form.elements.starts_at.min = new Date(min - min.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    });
    root.querySelectorAll('.reschedule-form').forEach(form => form.onsubmit = async event => {
      event.preventDefault();
      try { await request('bookings.php', { method: 'PATCH', body: JSON.stringify({ id: Number(form.dataset.id), action: 'reschedule', starts_at: form.elements.starts_at.value }) }); loadBookings(); loadNotifications(); }
      catch (error) { alert(error.message); }
    });
    root.querySelectorAll('.review-form').forEach(form => form.onsubmit = async event => {
      event.preventDefault();
      const data = Object.fromEntries(new FormData(form));
      const isNew = form.classList.contains('new-review');
      if (isNew) data.booking_id = Number(form.dataset.booking); else data.id = Number(form.dataset.review);
      try { const result = await request('reviews.php', { method: isNew ? 'POST' : 'PATCH', body: JSON.stringify(data) }); alert(result.message); loadBookings(); }
      catch (error) { alert(error.message); }
    });
    root.querySelectorAll('.delete-review').forEach(button => button.onclick = async () => {
      if (!confirm('\u0423\u0434\u0430\u043b\u0438\u0442\u044c \u043e\u0442\u0437\u044b\u0432?')) return;
      try { await request(`reviews.php?id=${button.dataset.id}`, { method: 'DELETE' }); loadBookings(); }
      catch (error) { alert(error.message); }
    });
  } catch (error) {
    root.textContent = error.message;
  }
}

loadProfile();
loadBookings();
loadNotifications();
window.setInterval(() => { loadNotifications(); loadBookings(); }, 30000);
