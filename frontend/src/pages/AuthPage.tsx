import { useState, type FormEvent } from 'react';
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import { ApiError } from '../lib/api';
import { useAuth } from '../state/AuthContext';

/** Sign in and Create account are the same form with different wording, so they share this page. */
export default function AuthPage({ mode }: { mode: 'login' | 'register' }) {
  const { user, login, register } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const from = (location.state as { from?: string } | null)?.from ?? '/';

  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [fields, setFields] = useState<Record<string, string>>({});

  if (user) return <Navigate to={from} replace />;

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError('');
    setFields({});
    try {
      await (mode === 'login' ? login : register)(email.trim(), password);
      navigate(from, { replace: true });
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
        const f = err.body?.fields;
        if (f && typeof f === 'object') setFields(f as Record<string, string>);
      } else {
        setError('Could not reach the server. Please try again.');
      }
    } finally {
      setBusy(false);
    }
  }

  const isLogin = mode === 'login';

  return (
    <div className="container page auth">
      <form className="panel auth-form" onSubmit={submit} noValidate>
        <h1>{isLogin ? 'Sign in' : 'Create account'}</h1>

        <label>
          Email
          <input type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
          {fields.email && <span className="field-error">{fields.email}</span>}
        </label>

        <label>
          Password
          <input
            type="password"
            autoComplete={isLogin ? 'current-password' : 'new-password'}
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
          />
          {fields.password && <span className="field-error">{fields.password}</span>}
        </label>

        {error && !Object.keys(fields).length && <p className="form-error" role="alert">{error}</p>}

        <button className="btn btn-primary" disabled={busy}>{busy ? 'Please wait…' : isLogin ? 'Sign in' : 'Create account'}</button>

        <p className="muted">
          {isLogin
            ? <>New here? <Link to="/register" state={location.state} className="row-more">Create an account</Link></>
            : <>Already registered? <Link to="/login" state={location.state} className="row-more">Sign in</Link></>}
        </p>
      </form>
    </div>
  );
}
