import api from './api';

export async function sendChatMessage(message, conversationId = null, language = null) {
  const { data } = await api.post('/chat', {
    message,
    conversation_id: conversationId,
    language,
  });
  return data.data;
}

export async function getChatHistory() {
  const { data } = await api.get('/chat/history');
  return data.data;
}
