import { createContext } from 'react';

// Holds { user, loading, login, register, logout } for the whole app.
export const AuthContext = createContext(null);
