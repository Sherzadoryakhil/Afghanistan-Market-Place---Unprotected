import { api, ensureCsrf } from './client.js';

// Laravel API Resources wrap the object in { data: ... }.

export async function register(form) {
  await ensureCsrf();
  const response = await api.post('/api/register', form);
  return response.data.data;
}

export async function login(form) {
  await ensureCsrf();
  const response = await api.post('/api/login', form);
  return response.data.data;
}

export async function logout() {
  await api.post('/api/logout');
}

export async function fetchCurrentUser() {
  const response = await api.get('/api/user');
  return response.data.data;
}
