import React, { useEffect, useState } from 'react';
import Auth from './Auth';
import Rooms from './Rooms';
import MyBookings from './MyBookings';
import AdminPanel from './AdminPanel';
import { me, logout as apiLogout, getToken, clearToken } from './api';
import './styles.css';

export default function App() {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [clientTab, setClientTab] = useState('rooms');

  useEffect(() => {
    (async () => {
      if (!getToken()) { setLoading(false); return; }
      const r = await me();
      if (r.ok) setUser(r.user);
      else clearToken();
      setLoading(false);
    })();
  }, []);

  const doLogout = async () => {
    await apiLogout();
    clearToken();
    setUser(null);
    setClientTab('rooms');
  };

  if (loading) {
    return <div className="wrap"><div className="card">Загрузка…</div></div>;
  }

  if (!user) {
    return <Auth onLogin={setUser} />;
  }

  return (
    <>
      <header>
        <h1>{user.role === 'admin' ? 'Отель — панель администратора' : 'Отель - "НАПОЛЕОН"'}</h1>
        <div className="user-box">
          {user.username}
          {user.role === 'admin' ? ' (Администратор)' : ''}
          <button className="btn gray sm" onClick={doLogout}>Выйти</button>
        </div>
      </header>

      {user.role === 'admin' ? (
        <AdminPanel />
      ) : (
        <div className="wrap">
          <div className="tabs">
            <button
              className={clientTab === 'rooms' ? 'active' : ''}
              onClick={() => setClientTab('rooms')}
            >Номера</button>
            <button
              className={clientTab === 'my' ? 'active' : ''}
              onClick={() => setClientTab('my')}
            >Мои брони</button>
          </div>
          {clientTab === 'rooms' ? <Rooms /> : <MyBookings />}
        </div>
      )}
    </>
  );
}
