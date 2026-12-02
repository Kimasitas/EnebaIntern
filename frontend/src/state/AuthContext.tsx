import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api, ApiError } from '../lib/api';
import type { User } from '../lib/types';

interface AuthValue {
  user: User | null;
  token: string | null;
  loading: boolean;   // true while a saved token is being checked on page load
  login: (email: string, password: string) => Promise<void>;
  register: (email: string, password: string) => Promise<void>;
  logout: () => void;
}

interface AuthResponse {
  token: string;
  user: User;
}

const TOKEN_KEY = 'keystone.token';

function readToken(): string | null {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

const AuthContext = createContext<AuthValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [token, setToken] = useState<string | null>(readToken);
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState<boolean>(() => readToken() !== null);

  const store = useCallback((res: AuthResponse | null) => {
    setToken(res?.token ?? null);
    setUser(res?.user ?? null);
    try {
      if (res) localStorage.setItem(TOKEN_KEY, res.token);
      else localStorage.removeItem(TOKEN_KEY);
    } catch {
      /* private mode: the session just won't survive a reload */
    }
  }, []);

  // Restore the session: a saved token only counts once the server accepts it.
  useEffect(() => {
    if (!token || user) {
      setLoading(false);
      return;
    }
    let cancelled = false;
    api<{ user: User }>('/api/auth/me', { token })
      .then((r) => !cancelled && setUser(r.user))
      .catch((e) => {
        if (!cancelled && e instanceof ApiError && e.status === 401) store(null); // expired or revoked
      })
      .finally(() => !cancelled && setLoading(false));
    return () => {
      cancelled = true;
    };
  }, [token, user, store]);

  const value = useMemo<AuthValue>(() => ({
    user,
    token,
    loading,
    login: async (email, password) => store(await api<AuthResponse>('/api/auth/login', { method: 'POST', body: { email, password } })),
    register: async (email, password) => store(await api<AuthResponse>('/api/auth/register', { method: 'POST', body: { email, password } })),
    logout: () => store(null),
  }), [user, token, loading, store]);

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside <AuthProvider>');
  return ctx;
}
