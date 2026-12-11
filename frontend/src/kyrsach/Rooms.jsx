import React, { useEffect, useState } from 'react';
import { getRooms, bookRoom } from './api';
import { esc, money, fmtDate } from './AdminPanel';

const TYPE = { standart: 'Стандарт', luxe: 'Люкс', family: 'Семейный' };

export default function Rooms() {
  const today = new Date().toISOString().slice(0, 10);

  const [rooms, setRooms] = useState([]);
  const [error, setError] = useState(null);
  const [info, setInfo] = useState(null);
  const [booking, setBooking] = useState(null);
  const [loading, setLoading] = useState(false);

  const [checkIn, setCheckIn] = useState(today);
  const [checkOut, setCheckOut] = useState('');
  const [guests, setGuests] = useState(1);

  const load = async (dIn = checkIn, dOut = checkOut, g = guests) => {
    setError(null);
    setInfo(null);
    if (!dIn || !dOut) return; // ждём обе даты
    if (dIn >= dOut) {
      setError('Дата выезда должна быть позже даты заезда');
      setRooms([]);
      return;
    }
    setLoading(true);
    const r = await getRooms(dIn, dOut, g);
    setLoading(false);
    if (r.ok) {
      setRooms(r.rooms);
      if (r.rooms.length === 0) setInfo('На выбранные даты свободных номеров нет');
    } else {
      setError(r.error);
    }
  };

  useEffect(() => { load(); }, []);

  const search = (e) => {
    e.preventDefault();
    load();
  };

  return (
    <div className="wrap">
      {error && <div className="msg err">{error}</div>}
      {info && <div className="muted">{info}</div>}

      <div className="card">
        <h3>Свободные номера</h3>

        <form className="search-bar" onSubmit={search}>
          <label>
            Заезд{' '}
            <input type="date" min={today} value={checkIn}
              onChange={(e) => setCheckIn(e.target.value)} />
          </label>
          <label>
            Выезд{' '}
            <input type="date" min={checkIn || today} value={checkOut}
              onChange={(e) => setCheckOut(e.target.value)} />
          </label>
          <label>
            Гостей{' '}
            <input type="number" min="1" value={guests}
              onChange={(e) => setGuests(+e.target.value || 1)} />
          </label>
          <button className="btn" disabled={loading}>
            {loading ? 'Ищем…' : 'Показать свободные'}
          </button>
        </form>

        <div className="rooms-grid">
          {rooms.map((rm) => (
            <div className="room-card" key={rm.id}>
              {rm.photo ? (
                <img className="room-photo" src={rm.photo}
                  alt={`Номер ${rm.number}`} />
              ) : (
                <div className="no-photo">Фото нет</div>
              )}
              <div className="room-title">№ {esc(rm.number)}</div>
              <div className="muted">{TYPE[rm.type] || rm.type}, мест: {rm.capacity}</div>
              <div className="price">{money(rm.price)} ₽/ночь</div>
              <button className="btn" onClick={() => setBooking(rm)}>Забронировать</button>
            </div>
          ))}
          {rooms.length === 0 && !error && !checkOut && (
            <div className="muted">Выберите даты заезда и выезда</div>
          )}
        </div>
      </div>

      {booking && (
        <BookingModal room={booking} checkIn={checkIn} checkOut={checkOut}
          guests={guests} onClose={() => setBooking(null)}
          onDone={() => load()} />
      )}
    </div>
  );
}

function BookingModal({ room, checkIn, checkOut, guests: guestsInit, onClose, onDone }) {
  const [checkIn_, setCheckIn_] = useState(checkIn || '');
  const [checkOut_, setCheckOut_] = useState(checkOut || '');
  const [guests, setGuests] = useState(guestsInit || 1);
  const [fullName, setFullName] = useState('');
  const [passport, setPassport] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [comment, setComment] = useState('');
  const [msg, setMsg] = useState(null);

  const nights =
    checkIn_ && checkOut_ && checkOut_ > checkIn_
      ? Math.ceil((new Date(checkOut_) - new Date(checkIn_)) / 86400000)
      : 0;
  const total = nights * Number(room.price);

  const submit = async (e) => {
    e.preventDefault();
    setMsg(null);
    if (!checkIn_ || !checkOut_ || checkIn_ >= checkOut_) {
      setMsg({ type: 'err', text: 'Выберите корректные даты заезда и выезда' });
      return;
    }
    const r = await bookRoom({
      room_id: room.id,
      check_in: checkIn_,
      check_out: checkOut_,
      guests,
      guest_name: fullName,
      guest_passport: passport,
      guest_phone: phone,
      guest_email: email,
      guest_comment: comment,
    });
    if (!r.ok) { setMsg({ type: 'err', text: r.error }); return; }
    onClose();
    onDone();
  };

  return (
    <div className="modal-bg" onClick={(e) => { if (e.target === e.currentTarget) onClose(); }}>
      <div className="modal">
        {room.photo && (
          <img className="modal-photo" src={room.photo} alt={`Номер ${room.number}`} />
        )}
        <h3>Бронирование № {room.number} — {money(room.price)} ₽/ночь</h3>
        {msg && <div className={`msg ${msg.type}`}>{msg.text}</div>}
        <form onSubmit={submit}>
          <label>Дата заезда</label>
          <input type="date" min={new Date().toISOString().slice(0, 10)}
            value={checkIn_} onChange={(e) => setCheckIn_(e.target.value)} />
          <label>Дата выезда</label>
          <input type="date" min={checkIn_ || undefined}
            value={checkOut_} onChange={(e) => setCheckOut_(e.target.value)} />
          <label>Гостей</label>
          <input type="number" min="1" max={room.capacity} value={guests}
            onChange={(e) => setGuests(+e.target.value)} />
          <hr className="hr-light" />
          <label>ФИО гостя *</label>
          <input value={fullName} onChange={(e) => setFullName(e.target.value)}
            placeholder="Иванов Иван Иванович" />
          <label>Паспорт *</label>
          <input value={passport} onChange={(e) => setPassport(e.target.value)}
            placeholder="7510 123456" />
          <label>Телефон *</label>
          <input value={phone} onChange={(e) => setPhone(e.target.value)}
            placeholder="+79001234567" />
          <label>Email</label>
          <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} />
          <label>Комментарий</label>
          <textarea rows="2" value={comment} onChange={(e) => setComment(e.target.value)} />
          {nights > 0 && (
            <div className="muted">
              {nights} ноч. × {money(room.price)} ₽ = {money(total)} ₽ (выезд {fmtDate(checkOut_)})
            </div>
          )}
          <button className="btn green wide">Забронировать</button>
        </form>
      </div>
    </div>
  );
}
