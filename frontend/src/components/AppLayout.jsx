import { useState } from 'react';
import { Link, NavLink, Outlet } from 'react-router-dom';
import {
  Activity,
  Calculator,
  CalendarDays,
  ClipboardList,
  LayoutDashboard,
  Menu,
  Search,
  Settings,
  Shield,
  ShoppingCart,
  TrendingUp,
  X,
} from 'lucide-react';
import { useAuth } from '../hooks/useAuth';
import { useLanguage } from '../hooks/useLanguage';
import LanguageSwitcher from './LanguageSwitcher';
import ThemeToggle from './ThemeToggle';
import ChatbotWidget from './ChatbotWidget';

export default function AppLayout() {
  const { user, profile, isAdmin } = useAuth();
  const { t } = useLanguage();
  const [mobileOpen, setMobileOpen] = useState(false);

  const navItems = [
    { to: '/dashboard', label: t.nav.dashboard, icon: LayoutDashboard },
    { to: '/nutrition', label: t.nav.nutrition, icon: Calculator },
    { to: '/meals', label: t.nav.meals, icon: CalendarDays },
    { to: '/tracking', label: t.nav.tracking, icon: ClipboardList },
    { to: '/foods', label: t.nav.foods, icon: Search },
    { to: '/progress', label: t.nav.progress, icon: TrendingUp },
    { to: '/shopping', label: t.nav.shopping, icon: ShoppingCart },
    { to: '/settings', label: t.nav.settings, icon: Settings },
  ];

  if (isAdmin) {
    navItems.push({ to: '/admin', label: t.nav.admin, icon: Shield });
  }

  const displayName = profile?.nickname || user?.first_name || 'Jismy';

  const renderLinks = () => (
    <nav className="space-y-1">
      {navItems.map((item) => {
        const Icon = item.icon;
        return (
          <NavLink
            key={item.to}
            to={item.to}
            onClick={() => setMobileOpen(false)}
            className={({ isActive }) =>
              `flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium transition-all ${
                isActive
                  ? 'jismy-selected-gradient text-white'
                  : 'text-jismy-muted hover:bg-jismy-surface hover:text-jismy-blue-light'
              }`
            }
          >
            {({ isActive }) => (
              <>
                <Icon className={`h-4 w-4 shrink-0 ${isActive ? 'text-white' : 'text-jismy-blue'}`} />
                <span>{item.label}</span>
              </>
            )}
          </NavLink>
        );
      })}
    </nav>
  );

  return (
    <div className="min-h-screen bg-jismy-bg text-jismy-text flex transition-colors">
      {/* Desktop Sidebar */}
      <aside className="hidden lg:flex lg:w-64 lg:flex-col lg:fixed lg:inset-y-0 bg-jismy-bg text-jismy-text p-5 border-e border-jismy-border">
        <Link to="/dashboard" className="flex items-center gap-2.5 mb-8 px-1 group">
          <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-jismy-blue text-white shadow-jismy-glow group-hover:bg-jismy-blue-light transition-colors">
            <Activity className="h-5 w-5" />
          </div>
          <div>
            <span className="text-lg font-extrabold tracking-tight text-jismy-text">
              {t.brand}
            </span>
            <p className="text-[11px] font-medium text-jismy-blue-light">Nutrition Intelligence</p>
          </div>
        </Link>

        <div className="flex-1 overflow-y-auto">{renderLinks()}</div>

        <div className="pt-4 border-t border-jismy-border">
          <div className="px-2">
            <p className="text-xs font-semibold text-jismy-text truncate">{displayName}</p>
            <p className="text-[11px] text-jismy-muted truncate">Session active</p>
          </div>
        </div>
      </aside>

      {/* Mobile Drawer */}
      {mobileOpen && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <div className="fixed inset-0 bg-jismy-bg/75 backdrop-blur-sm" onClick={() => setMobileOpen(false)} />
          <aside className="fixed inset-y-0 start-0 w-72 bg-jismy-bg text-jismy-text border-e border-jismy-border p-5 flex flex-col z-50">
            <div className="flex items-center justify-between mb-6">
              <div className="flex items-center gap-2">
                <div className="flex h-8 w-8 items-center justify-center rounded-xl bg-jismy-blue text-white shadow-jismy-glow">
                  <Activity className="h-4 w-4" />
                </div>
                <span className="text-lg font-extrabold text-jismy-text">{t.brand}</span>
              </div>
              <button
                type="button"
                onClick={() => setMobileOpen(false)}
                className="rounded-lg p-1 text-jismy-muted hover:text-jismy-blue-light"
              >
                <X className="h-5 w-5" />
              </button>
            </div>
            <div className="flex-1 overflow-y-auto">{renderLinks()}</div>
          </aside>
        </div>
      )}

      {/* Main Content */}
      <div className="flex-1 lg:ps-64 flex flex-col min-w-0">
        <header className="sticky top-0 z-30 flex items-center justify-between border-b border-jismy-border bg-jismy-bg/95 backdrop-blur px-4 sm:px-6 py-3 transition-colors">
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="lg:hidden rounded-xl border border-jismy-border bg-jismy-surface p-2 text-jismy-text hover:border-jismy-blue hover:text-jismy-blue-light transition-colors"
            >
              <Menu className="h-5 w-5" />
            </button>
            <span className="text-sm font-semibold text-jismy-text lg:hidden">{t.brand}</span>
          </div>

          <div className="flex items-center gap-2.5 sm:gap-3">
            <Link
              to="/onboarding"
              className="hidden sm:inline-flex items-center rounded-xl jismy-badge px-3 py-1.5 text-xs font-semibold hover:bg-jismy-blue/20 transition-colors"
            >
              Quiz / Profil
            </Link>
            <ThemeToggle />
            <LanguageSwitcher />
          </div>
        </header>

        <main className="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">
          <Outlet />
        </main>
      </div>

      <ChatbotWidget />
    </div>
  );
}
