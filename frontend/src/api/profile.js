import { api } from './client.js';

export async function updateProfile(values) {
  const response = await api.put('/api/profile', values);
  return response.data.data;
}

/** Answers 204 (no content) on success. */
export async function changePassword(values) {
  await api.put('/api/profile/password', values);
}
