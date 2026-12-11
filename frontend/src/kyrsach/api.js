// базовый адрес API — порт 8080, как у PHP в контейнере
export const API = 'http://localhost:8080/api';

const TOKEN_KEY = 'hotel_token';

export function getToken() {
  return localStorage.getItem(TOKEN_KEY);
}

export function setToken(token) {
  if (token) localStorage.setItem(TOKEN_KEY, token);
}

export function clearToken() {
  localStorage.removeItem(TOKEN_KEY);
}

async function request(path, { method = 'GET', payload = null } = {}) {
  const headers = { 'Content-Type': 'application/json' };
  const token = getToken();
  if (token) headers.Authorization = 'Bearer ' + token;

  let res;
  try {
    res = await fetch(API + path, {
      method,
      headers,
      body: payload ? JSON.stringify(payload) : undefined,
    });
  } catch {
    return { ok: false, error: 'Сервер недоступен. Проверьте, что PHP запущен' };
  }

  let data;
  try {
    data = await res.json();
  } catch {
    data = { ok: false, error: 'Сервер вернул ответ не в формате JSON (код ' + res.status + ')' };
  }
  if (!res.ok && data.ok === undefined) {
    data = { ...data, ok: false };
  }
  return data;
}

export function get(path) {
  return request(path);
}

export function post(path, payload) {
  return request(path, { method: 'POST', payload });
}

// ==================== Авторизация ====================
export const register = (username, password) =>
  post('/auth.php?action=register', { username, password });

export const login = (username, password) =>
  post('/auth.php?action=login', { username, password });

export const me = () => get('/auth.php?action=me');

export const logout = () => post('/auth.php?action=logout', {});

// ==================== Номера ====================

// Клиент: свободные номера на выбранные даты
export const getRooms = (checkIn, checkOut, guests = 1) =>
  get(`/bookings.php?action=free&check_in=${encodeURIComponent(checkIn)}` +
      `&check_out=${encodeURIComponent(checkOut)}&guests=${guests}`);

// Старый список всех свободных (если где-то ещё используется)
export const getAllRooms = () => get('/rooms.php?action=rooms');

// ==================== Брони (клиент) ====================
export const bookRoom = (payload) => post('/bookings.php?action=book', payload);

export const myBookings = () => get('/bookings.php?action=my');

export const cancelBooking = (booking_id) =>
  post('/bookings.php?action=cancel', { booking_id });

// ==================== Админ ====================
export const adminBookings = () => get('/admin.php?action=bookings');
export const adminRooms    = () => get('/admin.php?action=rooms');
export const adminToday    = () => get('/admin.php?action=today');
export const adminStats    = () => get('/admin.php?action=stats');

// жизненный цикл брони
export const confirmBooking  = (booking_id) => post('/admin.php?action=confirm',  { booking_id });
export const rejectBooking   = (booking_id) => post('/admin.php?action=reject',   { booking_id });
export const checkoutBooking = (booking_id) => post('/admin.php?action=checkout', { booking_id });
export const cancelAdminBooking = (booking_id) => post('/admin.php?action=cancel', { booking_id });

// заселение: booking_id + массив доп. гостей [{full_name, passport, phone}]
export const checkinBooking = (booking_id, guests = []) =>
  post('/admin.php?action=checkin', { booking_id, guests });

// плановое число гостей
export const updateGuestsCount = (booking_id, guests_count) =>
  post('/admin.php?action=update_guests', { booking_id, guests_count });

// управление проживающими в активной брони
export const addGuest = (booking_id, { full_name, passport, phone }) =>
  post('/admin.php?action=add_guest', { booking_id, full_name, passport, phone });

export const removeGuest = (booking_id, guest_id) =>
  post('/admin.php?action=remove_guest', { booking_id, guest_id });
