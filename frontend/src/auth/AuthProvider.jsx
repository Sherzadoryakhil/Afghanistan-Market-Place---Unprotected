import { useCallback, useEffect, useMemo, useState } from 'react';
import * as authApi from '../api/auth.js';
import { AuthContext } from './AuthContext.js';

/**
 * Knows who is logged in. The truth lives on the server (the session
 * cookie); this component only remembers the answer to "GET /api/user".
 */
export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);

  // On first load (and on every page refresh): am I still logged in?
  useEffect(() => {
    let cancelled = false;

    authApi
      .fetchCurrentUser()
      .then((current) => {
        if (!cancelled) setUser(current);
      })
      .catch(() => {
        // 401 = not logged in; 403 = suspended. Either way: no user.
        if (!cancelled) setUser(null);
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, []);

  const login = useCallback(async (form) => {
    const current = await authApi.login(form);
    setUser(current);
    return current;
  }, []);

  const register = useCallback(async (form) => {
    const current = await authApi.register(form);
    setUser(current);
    return current;
  }, []);

  const logout = useCallback(async () => {
    try {
      await authApi.logout();
    } finally {
      // Even if the request failed, stop showing the logged-in screens.
      setUser(null);
    }
  }, []);

  const value = useMemo(
    // setCurrentUser lets the profile page refresh the name shown in the header.
    () => ({ user, loading, login, register, logout, setCurrentUser: setUser }),
    [user, loading, login, register, logout],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
