import { Link, NavLink, useNavigate } from 'react-router-dom';
import { useAuth } from '../state/AuthContext';
import { useCart } from '../state/CartContext';
import { CartIcon, UserIcon } from './Icons';
import SearchBox from './SearchBox';

export default function Header() {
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
          <NavLink to="/store" end>All games</NavLink>
          <NavLink to="/store?deals=1">Deals</NavLink>
          <NavLink to="/store?sort=newest">New arrivals</NavLink>
          <NavLink to="/store?sort=popular">Best sellers</NavLink>
        </div>
      </nav>
    </header>
  );
}
