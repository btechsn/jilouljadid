"use client";

/**
 * Authentification, partagée via un contexte React.
 *
 * Un seul état pour toute l'application : l'en-tête (site-frame) et le
 * tableau de bord lisent et modifient le même utilisateur. Sans ce partage,
 * se connecter depuis `/compte/connexion` ne mettait pas à jour l'en-tête
 * tant que la page n'était pas rechargée (chaque composant avait son propre
 * état local, chacun ignorant les autres).
 */

import { createContext, useContext, useEffect, useState, type ReactNode } from "react";
import { api } from "@/lib/api";
import { consumeImpersonationParams } from "@/components/layout/impersonation-banner";

export interface User {
  id: string;
  first_name: string;
  last_name: string;
  full_name: string;
  email?: string;
  phone?: string;
  locale: string;
  timezone: string;
  avatar?: string;
  avatar_url?: string | null;
  membership_card_enabled?: boolean;
  membership_number?: string | null;
  birth_date?: string | null;
  birth_place?: string | null;
  card_fonction?: string | null;
  card_country?: string | null;
  card_joined_at?: string | null;
  created_at: string;
  is_staff?: boolean;
  is_teacher?: boolean;
  is_guardian?: boolean;
  is_minor?: boolean;
  is_dahira_member?: boolean;
  roles?: string[];
  wards?: { id: string; full_name: string | null }[];
  dahira_groups?: { id: string; name: string | null }[];
}

interface AuthContextValue {
  user: User | null;
  loading: boolean;
  error: string | null;
  login: (credentials: { email?: string; phone?: string; password: string }) => Promise<any>;
  register: (data: {
    first_name: string;
    last_name: string;
    email?: string;
    phone?: string;
    password: string;
    password_confirmation: string;
  }) => Promise<any>;
  logout: () => Promise<void>;
  refresh: () => Promise<void>;
  updateProfile: (data: {
    first_name?: string;
    last_name?: string;
    phone?: string | null;
    locale: string;
    email?: string;
    birth_date?: string | null;
    birth_place?: string | null;
    card_fonction?: string | null;
    card_country?: string | null;
  }) => Promise<User>;
  updateAvatar: (file: File) => Promise<User>;
  changePassword: (data: {
    current_password: string;
    password: string;
    password_confirmation: string;
  }) => Promise<void>;
  deleteAccount: (password: string) => Promise<void>;
  isAuthenticated: boolean;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const refresh = async () => {
    const token = typeof window !== "undefined" ? localStorage.getItem("auth_token") : null;
    if (!token) {
      setUser(null);
      setLoading(false);
      return;
    }
    try {
      const response = await api.getUser();
      if (response.data) setUser(response.data);
      setLoading(false);
    } catch (err: any) {
      api.setToken(null);
      setUser(null);
      setError(err.message);
      setLoading(false);
    }
  };

  useEffect(() => {
    if (typeof window !== "undefined") {
      consumeImpersonationParams();
    }
    refresh();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const login: AuthContextValue["login"] = async (credentials) => {
    setError(null);
    try {
      const response = await api.login(credentials);
      if (response.data?.user) {
        setUser(response.data.user);
      }
      return response;
    } catch (err: any) {
      setError(err.message);
      throw err;
    }
  };

  const register: AuthContextValue["register"] = async (data) => {
    setError(null);
    try {
      const response = await api.register(data);
      if (response.data?.user) {
        setUser(response.data.user);
      }
      return response;
    } catch (err: any) {
      setError(err.message);
      throw err;
    }
  };

  const updateProfile: AuthContextValue["updateProfile"] = async (data) => {
    setError(null);
    const response = await api.updateProfile(data);
    const updated = (response.data ?? response) as User;
    setUser(updated);
    return updated;
  };

  const updateAvatar: AuthContextValue["updateAvatar"] = async (file) => {
    setError(null);
    const response = await api.updateAvatar(file);
    const updated = (response.data ?? response) as User;
    setUser(updated);
    return updated;
  };

  const changePassword: AuthContextValue["changePassword"] = async (data) => {
    setError(null);
    await api.changePassword(data);
  };

  const deleteAccount: AuthContextValue["deleteAccount"] = async (password) => {
    setError(null);
    await api.deleteAccount(password);
    setUser(null);
  };

  // La session locale est toujours fermée, même si l’API ne répond pas.
  const logout = async () => {
    setError(null);
    try {
      await api.logout();
    } catch {
      // Jeton déjà expiré ou API indisponible.
    } finally {
      setUser(null);
    }
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        loading,
        error,
        login,
        register,
        logout,
        refresh,
        updateProfile,
        updateAvatar,
        changePassword,
        deleteAccount,
        isAuthenticated: !!user,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error("useAuth doit être utilisé à l'intérieur de <AuthProvider>.");
  }
  return ctx;
}
