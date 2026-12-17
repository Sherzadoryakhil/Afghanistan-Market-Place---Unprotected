import { api } from './client.js';

// Lists are { data, links, meta }; a conversation page also has { conversation }.

export async function fetchConversations(params, signal) {
  const response = await api.get('/api/conversations', { params, signal });
  return response.data;
}

/** Messages come newest first, 30 per page. */
export async function fetchConversation(id, params, signal) {
  const response = await api.get(`/api/conversations/${encodeURIComponent(id)}`, { params, signal });
  return response.data;
}

/** "Contact the seller": starts the conversation if needed. Returns the new message. */
export async function sendMessageAboutAd(adId, body) {
  const response = await api.post(`/api/advertisements/${encodeURIComponent(adId)}/messages`, { body });
  return response.data.data;
}

export async function sendReply(conversationId, body) {
  const response = await api.post(`/api/conversations/${encodeURIComponent(conversationId)}/messages`, { body });
  return response.data.data;
}
