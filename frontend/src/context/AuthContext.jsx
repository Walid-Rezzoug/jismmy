import { createContext, useCallback, useEffect, useState } from 'react';
import * as authService from '../services/authService';

export const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [profile, setProfile] = useState(null);
  const [preferences, setPreferences] = useState(null);
  const [loading, setLoading] = useState(true);

  const refreshSession = useCallback(async () => {
    try {
      const data = await authService.fetchMe();
      setUser(data.user || null);
      setProfile(data.profile || null);
      setPreferences(data.preferences || null);
    } catch {
      setUser(null);
      setProfile(null);
      setPreferences(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    refreshSession();
  }, [refreshSession]);

  const login = async (credentials) => {
    const data = await authService.login(credentials);
    setUser(data.user);
    setProfile(data.profile || null);
    setPreferences(data.preferences || null);
    return data;
  };

  const register = async (payload) => {
    const data = await authService.register(payload);
    setUser(data.user);
    setProfile(data.profile || null);
    setPreferences(data.preferences || null);
    return data;
  };

  const logout = async () => {
    try {
      await authService.logout();
    } finally {
      setUser(null);
      setProfile(null);
      setPreferences(null);
    }
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        profile,
        preferences,
        loading,
        isAuthenticated: Boolean(user),
        isAdmin: user?.role === 'admin',
        setUser,
        setProfile,
        setPreferences,
        refreshSession,
        login,
        register,
        logout,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}
