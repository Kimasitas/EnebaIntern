import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../state/AuthContext';
import { useCart } from '../state/CartContext';
import { CartIcon, UserIcon } from './Icons';
import SearchBox from './SearchBox';

/** A nav link is highlighted by what the store URL currently shows, not just by its path. */
function storeTab(pathname: string, search: string): 'deals' | 'newest' | 'popular' | 'all' | null {
  if (pathname !== '/store') return null;
  const p = new URLSearchParams(search);
  if (p.get('deals')) return 'deals';
  if (p.get('sort') === 'newest') return 'newest';
  if (p.get('sort') === 'popular') return 'popular';
  return 'all';
}

export default function Header() {
  const { pathname, search } = useLocation();
  const tab = storeTab(pathname, search);
  const { user, logout } = useAuth();
  const { count } = useCart();
  const navigate = useNavigate();

  return (
    <header className="site-header">
      <div className="container header-row">
        <Link to="/" className="logo" aria-label="Keystone home">
          key<span>stone</span>
        </Link>

        <SearchBox />

        <div className="header-actions">
          <Link to="/cart" className="cart-link" aria-label={`Cart, ${count} items`}>
            <CartIcon />
            {count > 0 && <span className="cart-badge">{count}</span>}
          </Link>

          {user ? (
            <>
              <Link to="/orders" style={{ display: 'inline-flex', gap: 8, alignItems: 'center' }}>
                <UserIcon /> {user.email}
              </Link>
              <button className="link" onClick={() => { logout(); navigate('/'); }}>Sign out</button>
            </>
          ) : (
            <span style={{ display: 'inline-flex', gap: 8, alignItems: 'center' }}>
              <UserIcon />
              <Link to="/login">Sign in</Link> | <Link to="/register">Register</Link>
            </span>
          )}
        </div>
      </div>

      <nav className="nav-bar" aria-label="Main">
        <div className="container">
          <Link to="/store" className={tab === 'all' ? 'active' : ''}>All games</Link>
          <Link to="/store?deals=1" className={tab === 'deals' ? 'active' : ''}>Deals</Link>
          <Link to="/store?sort=newest" className={tab === 'newest' ? 'active' : ''}>New arrivals</Link>
          <Link to="/store?sort=popular" className={tab === 'popular' ? 'active' : ''}>Best sellers</Link>
        </div>
      </nav>
    </header>
  );
}
