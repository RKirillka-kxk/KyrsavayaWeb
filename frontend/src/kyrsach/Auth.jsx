import React, { useState } from 'react';
import { register, login, setToken } from './api';

export default function Auth({ onLogin }) {
  const [mode, setMode] = useState('login');
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [msg, setMsg] = useState(null);

  const submit = async (e) => {
    e.preventDefault();
    setMsg(null);
    const r = mode === 'login' ? await login(username, password) : await register(username, password);
    if (!r.ok) { setMsg({ type: 'err', text: r.error }); return; }

    if (mode === 'register') {
      setMsg({ type: 'ok', text: 'Аккаунт создан, войдите' });
      setMode('login');
      return;
    }
    setToken(r.token);
    onLogin({ username: r.username, role: r.role });
  };

  return (
    <div className="auth-box card">
      <h3 className="auth-title">Гостиница — вход</h3>
      <div className="tabs center">
        <button
          className={mode === 'login' ? 'active' : ''}
          onClick={() => { setMode('login'); setMsg(null); }}
        >Вход</button>
        <button
          className={mode === 'register' ? 'active' : ''}
          onClick={() => { setMode('register'); setMsg(null); }}
        >Регистрация</button>
      </div>

      {msg && <div className={`msg ${msg.type}`}>{msg.text}</div>}

      <form onSubmit={submit}>
        <label>Логин</label>
        <input value={username} onChange={(e) => setUsername(e.target.value)} placeholder="Логин" />
        <label>Пароль</label>
        <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} placeholder="Пароль" />
        <button className="btn wide">
          {mode === 'login' ? 'Войти' : 'Создать аккаунт'}
        </button>
      </form>
    </div>
  );
}
