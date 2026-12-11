import React, { useEffect, useState } from 'react';
import {
  adminBookings, adminRooms, adminToday, adminStats,
  confirmBooking, rejectBooking, checkinBooking, checkoutBooking,
  cancelAdminBooking, updateGuestsCount, addGuest, removeGuest,
} from './api';

const STATUS = {
  new: 'Новая', confirmed: 'Подтверждена', occupied: 'Гость проживает',
  completed: 'Завершена', rejected: 'Отклонена', cancelled: 'Отменена',
};
const TYPE = { standart: 'Стандарт', luxe: 'Люкс', family: 'Семейный' };

export const esc = (s) => String(s ?? '').replace(/[&<>"]/g,
  (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
export const money = (n) => Number(n || 0).toLocaleString('ru-RU');
export const fmtDate = (s) => (s ? String(s).split(' ')[0].split('-').reverse().join('.') : '—');

export default function AdminPanel() {
  const [tab, setTab] = useState('bookings');
  const [stats, setStats] = useState(null);
  const [bookings, setBookings] = useState([]);
  const [rooms, setRooms] = useState([]);
  const [today, setToday] = useState(null);

  const [checkinData, setCheckinData] = useState(null);
  const [checkoutData, setCheckoutData] = useState(null);
  const [guestsData, setGuestsData] = useState(null);
  const [newGuest, setNewGuest] = useState({ full_name: '', passport: '', phone: '' });

  const reload = async () => {
    const s = await adminStats();
    if (s.ok) setStats(s.stats);
    if (tab === 'bookings') {
      const r = await adminBookings();
      if (r.ok) setBookings(r.bookings);
    } else if (tab === 'today') {
      const r = await adminToday();
      if (r.ok) setToday(r);
    } else {
      const r = await adminRooms();
      if (r.ok) setRooms(r.rooms);
    }
  };

  useEffect(() => { reload(); }, [tab]);

  const act = async (fn, id) => {
    const r = await fn(id);
    if (!r.ok) { alert(r.error); return; }
    if (r.message) alert(r.message);
    reload();
  };

  /* ---------- Заселение: основной гость уже в брони + доп. гости ---------- */
  const openCheckin = (b) =>
    setCheckinData({ booking: b, extra: [{ full_name: '', passport: '', phone: '' }] });

  const emptyExtra = (d) => d.extra.filter((g) => g.full_name.trim() && g.passport.trim()).length;
  const slotsLeft = (d) =>
    Math.max(0, d.booking.guests_count - (d.booking.guest_list || []).length - emptyExtra(d));

  const addExtraRow = () => {
    if (slotsLeft(checkinData) <= 0) {
      alert('Все плановые места заполнены. Увеличьте число гостей кнопкой «Кол-во».');
      return;
    }
    setCheckinData({
      ...checkinData,
      extra: [...checkinData.extra, { full_name: '', passport: '', phone: '' }],
    });
  };

  const updateExtra = (i, field, value) => {
    const x = [...checkinData.extra];
    x[i][field] = value;
    setCheckinData({ ...checkinData, extra: x });
  };

  const doCheckin = async () => {
    const guests = checkinData.extra.filter((g) => g.full_name.trim() && g.passport.trim());
    const r = await checkinBooking(checkinData.booking.id, guests);
    if (!r.ok) { alert(r.error); return; }
    setCheckinData(null);
    reload();
  };

  /* ---------- Выселение: вся информация о брони и гостях ---------- */
  const doCheckout = async () => {
    const r = await checkoutBooking(checkoutData.id);
    if (!r.ok) { alert(r.error); return; }
    setCheckoutData(null);
    alert(r.message);
    reload();
  };

  /* ---------- Изменение планового числа гостей ---------- */
  const editGuestsCount = async (b) => {
    const v = prompt('Плановое число гостей:', b.guests_count);
    if (v === null || v === '') return;
    const r = await updateGuestsCount(b.id, Number(v));
    if (!r.ok) { alert(r.error); return; }
    reload();
  };

  /* ---------- Управление проживающими ---------- */
  const refreshGuestsData = async (id) => {
    const list = await adminBookings();
    if (list.ok) {
      const updated = list.bookings.find((x) => x.id === id);
      if (updated) setGuestsData(updated);
    }
  };

  const doAddGuest = async () => {
    const { full_name, passport, phone } = newGuest;
    if (!full_name.trim() || !passport.trim()) { alert('ФИО и паспорт обязательны'); return; }
    const r = await addGuest(guestsData.id, { full_name, passport, phone });
    if (!r.ok) { alert(r.error); return; }
    setNewGuest({ full_name: '', passport: '', phone: '' });
    await refreshGuestsData(guestsData.id);
  };

  const doRemoveGuest = async (guestId) => {
    const r = await removeGuest(guestsData.id, guestId);
    if (!r.ok) { alert(r.error); return; }
    await refreshGuestsData(guestsData.id);
  };

  return (
    <div className="wrap">
      {stats && (
        <div className="stats">
          <div className="stat"><div className="num">{stats.new}</div><div className="lbl">Новые заявки</div></div>
          <div className="stat"><div className="num">{stats.occupied}</div><div className="lbl">Проживают</div></div>
          <div className="stat"><div className="num">{stats.free_rooms}</div><div className="lbl">Свободные номера</div></div>
          <div className="stat"><div className="num">{money(stats.revenue)} ₽</div><div className="lbl">Выручка</div></div>
        </div>
      )}

      <div className="tabs">
        <button className={tab === 'bookings' ? 'active' : ''} onClick={() => setTab('bookings')}>Заявки</button>
        <button className={tab === 'today' ? 'active' : ''} onClick={() => setTab('today')}>Сегодня</button>
        <button className={tab === 'rooms' ? 'active' : ''} onClick={() => setTab('rooms')}>Номера</button>
      </div>

      {/* ---------- Вкладка «Заявки» ---------- */}
      {tab === 'bookings' && (
        <div className="card">
          <table>
            <thead>
              <tr>
                <th>№</th><th>Номер</th><th>Даты</th><th>Гость (основной)</th>
                <th>Проживающие</th><th>Сумма</th><th>Статус</th><th>Действия</th>
              </tr>
            </thead>
            <tbody>
              {bookings.map((b) => {
                const extras = (b.guest_list || []).filter((g) => !g.is_main)
                  .map((g) => `${g.full_name} (${g.passport})`).join('; ');
                return (
                  <tr key={b.id}>
                    <td>{b.id}</td>
                    <td>№ {b.room_number}
                      <div className="muted">{TYPE[b.room_type] || b.room_type}</div>
                    </td>
                    <td>{fmtDate(b.check_in)} → {fmtDate(b.check_out)}
                      <div className="muted">{b.guests_count} чел. план</div>
                    </td>
                    <td>{esc(b.full_name)}
                      <div className="muted">{esc(b.passport)} · {esc(b.phone)}</div>
                    </td>
                    <td>{extras || <span className="muted">только основной</span>}
                      <div className="muted">{b.occupied_now} из {b.guests_count}</div>
                    </td>
                    <td><b>{money(b.total_price)} ₽</b>
                      <div className="muted">{money(b.price_per_night)} ₽/ночь</div>
                    </td>
                    <td><span className={`tag ${b.status}`}>{STATUS[b.status]}</span></td>
                    <td>
                      {b.status === 'new' && (
                        <>
                          <button className="btn green sm" onClick={() => act(confirmBooking, b.id)}>Подтвердить</button>
                          <button className="btn red sm" onClick={() => act(rejectBooking, b.id)}>Отклонить</button>
                        </>
                      )}
                      {b.status === 'confirmed' && (
                        <button className="btn green sm" onClick={() => openCheckin(b)}>Заселить</button>
                      )}
                      {b.status === 'occupied' && (
                        <button className="btn sm" onClick={() => setCheckoutData(b)}>Выселить</button>
                      )}
                      {['new', 'confirmed', 'occupied'].includes(b.status) && (
                        <>
                          <button className="btn gray sm" onClick={() => act(cancelAdminBooking, b.id)}>Отменить</button>
                          <button className="btn gray sm" onClick={() => editGuestsCount(b)}>Кол-во</button>
                        </>
                      )}
                      {['confirmed', 'occupied'].includes(b.status) && (
                        <button className="btn sm" onClick={() => setGuestsData(b)}>Гости</button>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      {/* ---------- Вкладка «Сегодня» ---------- */}
      {tab === 'today' && today && (
        <>
          <div className="card">
            <h3>Выселения (выезд ≤ {fmtDate(today.date)})</h3>
            {today.checkouts_today.length === 0 && <div className="muted">Выселений нет</div>}
            {today.checkouts_today.map((b) => (
              <div className="guest-row" key={b.id}>
                <div>
                  {b.overdue
                    ? <span className="tag overdue">ПРОСРОЧЕН</span>
                    : <span className="tag confirmed">выезд сегодня</span>}
                  <b> № {b.room_number}</b> — {esc(b.full_name)}
                  <div className="muted">
                    {esc(b.passport)} · {esc(b.phone)} · выезд {fmtDate(b.check_out)} · к оплате {money(b.total_price)} ₽
                  </div>
                </div>
                <button className="btn sm" onClick={() => setCheckoutData(b)}>Выселить</button>
              </div>
            ))}
          </div>
          <div className="card">
            <h3>Заезды сегодня</h3>
            {today.arrivals_today.length === 0 && <div className="muted">Заездов нет</div>}
            {today.arrivals_today.map((b) => (
              <div className="guest-row" key={b.id}>
                <div><b>№ {b.room_number}</b> — {esc(b.full_name)}
                  <div className="muted">{esc(b.phone)} · заезд {fmtDate(b.check_in)}</div>
                </div>
                <button className="btn green sm" onClick={() => openCheckin(b)}>Заселить</button>
              </div>
            ))}
          </div>
        </>
      )}

      {/* ---------- Вкладка «Номера» ---------- */}
      {tab === 'rooms' && (
        <div className="card">
          <table>
            <thead>
              <tr>
                <th>Номер</th><th>Тип</th><th>Цена</th>
                <th>Вместимость</th><th>Состояние</th><th>Текущий жилец</th>
              </tr>
            </thead>
            <tbody>
              {rooms.map((rm) => (
                <tr key={rm.id}>
                  <td><b>№ {rm.number}</b></td>
                  <td>{TYPE[rm.type] || rm.type}</td>
                  <td>{money(rm.price)} ₽</td>
                  <td>{rm.capacity}</td>
                  <td>{rm.status === 'repair'
                    ? <span className="tag overdue">Ремонт</span>
                    : (rm.busy ? <span className="tag occupied">Занят</span> : <span className="tag confirmed">Свободен</span>)}
                  </td>
                  <td>{rm.guest_name
                    ? <>{esc(rm.guest_name)}
                        <div className="muted">
                          {esc(rm.guest_passport)} · до {fmtDate(rm.check_out)} · {rm.occupied_now}/{rm.capacity}
                        </div>
                      </>
                    : <span className="muted">—</span>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* ---------- Модалка заселения ---------- */}
      {checkinData && (
        <div className="modal-bg" onClick={(e) => { if (e.target === e.currentTarget) setCheckinData(null); }}>
          <div className="modal">
            <h3>Заселение — № {checkinData.booking.room_number}</h3>
            <div className="msg ok">
              Основной гость: {esc(checkinData.booking.full_name)} ({esc(checkinData.booking.passport)})
            </div>
            {(checkinData.booking.guest_list || []).filter((g) => !g.is_main).map((g) => (
              <div className="guest-row" key={g.id}>
                <div>{esc(g.full_name)}
                  <div className="muted">{esc(g.passport)} · {esc(g.phone)}</div>
                </div>
              </div>
            ))}
            <div className="muted">
              Осталось заполнить мест: <b>{slotsLeft(checkinData)}</b> из {checkinData.booking.guests_count}
            </div>
            {checkinData.extra.map((g, i) => (
              <div key={i} className="extra-row">
                <input placeholder="ФИО" value={g.full_name}
                  onChange={(e) => updateExtra(i, 'full_name', e.target.value)} />
                <input placeholder="Паспорт" value={g.passport}
                  onChange={(e) => updateExtra(i, 'passport', e.target.value)} />
                <input placeholder="Телефон" value={g.phone}
                  onChange={(e) => updateExtra(i, 'phone', e.target.value)} />
              </div>
            ))}
            <button className="btn gray sm" onClick={addExtraRow}>+ Добавить гостя</button>
            <button className="btn green wide" onClick={doCheckin}>Заселить</button>
          </div>
        </div>
      )}

      {/* ---------- Модалка выселения ---------- */}
      {checkoutData && (
        <div className="modal-bg" onClick={(e) => { if (e.target === e.currentTarget) setCheckoutData(null); }}>
          <div className="modal">
            <h3>Выселение — № {checkoutData.room_number} ({TYPE[checkoutData.room_type] || checkoutData.room_type})</h3>
            <table>
              <tbody>
                <tr><td>Даты</td><td>{fmtDate(checkoutData.check_in)} → {fmtDate(checkoutData.check_out)}</td></tr>
                <tr><td>Сумма к оплате</td>
                  <td><b>{money(checkoutData.total_price)} ₽</b> ({money(checkoutData.price_per_night)} ₽/ночь)</td></tr>
              </tbody>
            </table>
            <h3 className="checkout-title">
              Проживающие ({(checkoutData.guest_list || []).length} из {checkoutData.guests_count})
            </h3>
            {(checkoutData.guest_list || []).map((g) => (
              <div className="guest-row" key={g.id}>
                <div>
                  {g.is_main ? <span className="tag confirmed">основной</span> : null}
                  <b>{esc(g.full_name)}</b>
                  <div className="muted">паспорт: {esc(g.passport)} · тел.: {esc(g.phone)}</div>
                </div>
              </div>
            ))}
            {(checkoutData.guest_list || []).length < checkoutData.guests_count && (
              <div className="muted checkout-note">
                Заселено меньше планового числа — свободные места закрываются пустыми.
              </div>
            )}
            <button className="btn red wide" onClick={doCheckout}>
              Выселить и закрыть бронь
            </button>
          </div>
        </div>
      )}

      {/* ---------- Модалка управления гостями ---------- */}
      {guestsData && (
        <div className="modal-bg" onClick={(e) => { if (e.target === e.currentTarget) setGuestsData(null); }}>
          <div className="modal">
            <h3>Проживающие — № {guestsData.room_number}</h3>
            <div className="muted">{guestsData.occupied_now} из {guestsData.guests_count} мест</div>
            {(guestsData.guest_list || []).map((g) => (
              <div className="guest-row" key={g.id}>
                <div>
                  {g.is_main ? <span className="tag confirmed">основной</span> : null}
                  <b>{esc(g.full_name)}</b>
                  <div className="muted">{esc(g.passport)} · {esc(g.phone)}</div>
                </div>
                {!g.is_main && (
                  <button className="btn red sm" onClick={() => doRemoveGuest(g.id)}>Удалить</button>
                )}
              </div>
            ))}
            <div className="extra-row-block">
              <div className="muted">Добавить гостя:</div>
              <input placeholder="ФИО" value={newGuest.full_name}
                onChange={(e) => setNewGuest({ ...newGuest, full_name: e.target.value })} />
              <input placeholder="Паспорт" value={newGuest.passport}
                onChange={(e) => setNewGuest({ ...newGuest, passport: e.target.value })} />
              <input placeholder="Телефон" value={newGuest.phone}
                onChange={(e) => setNewGuest({ ...newGuest, phone: e.target.value })} />
              <button className="btn green wide" onClick={doAddGuest}>Добавить</button>
            </div>
            <button className="btn gray wide" onClick={() => setGuestsData(null)}>Закрыть</button>
          </div>
        </div>
      )}
    </div>
  );
}
