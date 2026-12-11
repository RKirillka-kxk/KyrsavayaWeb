import React, { useEffect, useState } from 'react';
import { myBookings, cancelBooking } from './api';
import { esc, money, fmtDate } from './AdminPanel';

const STATUS = {
  new: 'Новая', confirmed: 'Подтверждена', occupied: 'Гость проживает',
  completed: 'Завершена', rejected: 'Отклонена', cancelled: 'Отменена',
};
const TYPE = { standart: 'Стандарт', luxe: 'Люкс', family: 'Семейный' };

export default function MyBookings() {
  const [bookings, setBookings] = useState([]);
  const [error, setError] = useState(null);

  const load = async () => {
    const r = await myBookings();
    if (r.ok) setBookings(r.bookings);
    else setError(r.error);
  };

  useEffect(() => { load(); }, []);

  const cancel = async (id) => {
    const r = await cancelBooking(id);
    if (!r.ok) { setError(r.error); return; }
    load();
  };

  return (
    <div className="wrap">
      {error && <div className="msg err">{error}</div>}
      <div className="card">
        <h3>Мои брони</h3>
        <table>
          <thead>
            <tr>
              <th>№</th><th>Номер</th><th>Даты</th><th>Гости</th>
              <th>Сумма</th><th>Статус</th><th></th>
            </tr>
          </thead>
          <tbody>
            {bookings.map((b) => (
              <tr key={b.id}>
                <td>{b.id}</td>
                <td>№ {b.room_number}
                  <div className="muted">{TYPE[b.room_type] || b.room_type}</div>
                </td>
                <td>{fmtDate(b.check_in)} → {fmtDate(b.check_out)}</td>
                <td>
                  {(b.guest_list || []).map((g) => (
                    <div key={g.id}>
                      {g.is_main ? <b>{esc(g.full_name)}</b> : esc(g.full_name)}
                      <div className="muted">{esc(g.passport)} · {esc(g.phone)}</div>
                    </div>
                  ))}
                  <div className="muted">{b.occupied_now} из {b.guests_count} мест</div>
                </td>
                <td><b>{money(b.total_price)} ₽</b></td>
                <td><span className={`tag ${b.status}`}>{STATUS[b.status]}</span></td>
                <td>
                  {b.status === 'new' && (
                    <button className="btn red sm" onClick={() => cancel(b.id)}>Отменить</button>
                  )}
                </td>
              </tr>
            ))}
            {bookings.length === 0 && (
              <tr><td colSpan="7" className="muted">Брони пока нет</td></tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}
