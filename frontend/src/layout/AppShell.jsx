import { useState } from 'react';
import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import { List, SignOut } from '@phosphor-icons/react';
import { useAuth } from '../auth/AuthContext';
import Avatar from '../components/Avatar';
import DemoSwitcher from '../components/DemoSwitcher';
import NotificationBell from '../components/NotificationBell';
import { NAV, ROLE_LABEL } from './nav';

const isNarrow = () => window.matchMedia('(max-width: 720px)').matches;

export default function AppShell() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  // Di layar sempit menu mulai tertutup dan menutup lagi setelah dipilih.
  const [mini, setMini] = useState(isNarrow);
  const groups = NAV[user.role] || [{ items: [{ label: 'Beranda', to: '/', icon: List }] }];

  async function onLogout() {
    await logout();
    navigate('/login', { replace: true });
  }

  return (
    <div className="shell">
      <header className="topbar">
        <button className="icon-btn on-dark" onClick={() => setMini(!mini)} aria-label="Ciutkan atau lebarkan menu" aria-expanded={!mini}>
          <List size={22} />
        </button>
        <span className="brand">
          <span className="t-h16">SIA ITI</span>
          <span className="t-caption on-dark-muted">Institut Teknologi Indonesia</span>
        </span>
        <div className="topbar-right">
          <DemoSwitcher />
          <NotificationBell />
          <NavLink to="/profil" className="who" title="Profil saya">
            <Avatar size={32} />
            <span className="who-text">
              <span className="t-body-m">{user.name}</span>
              <span className="t-caption on-dark-muted">{ROLE_LABEL[user.role] || user.role}</span>
            </span>
          </NavLink>
          <button className="icon-btn on-dark" onClick={onLogout} aria-label="Keluar" title="Keluar">
            <SignOut size={22} />
          </button>
        </div>
      </header>

      <div className="shell-body">
        <nav className={`sidebar ${mini ? 'is-mini' : ''}`} aria-label="Navigasi utama">
          {groups.map((g, i) => (
            <div key={i} className="nav-group">
              {g.title && !mini && <div className="nav-title t-caption">{g.title}</div>}
              {g.items.map(({ label, to, icon: Icon }) => (
                <NavLink key={to} to={to} end={to === '/'} title={label} onClick={() => isNarrow() && setMini(true)}
                  className={({ isActive }) => `nav-item t-body-m ${isActive ? 'is-active' : ''}`}>
                  <Icon size={20} aria-hidden="true" />
                  {!mini && <span>{label}</span>}
                </NavLink>
              ))}
            </div>
          ))}
        </nav>
        <main className="content"><Outlet /></main>
      </div>
    </div>
  );
}
