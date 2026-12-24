const API_BASE = 'https://sktvikas.com/api.app';

async function apiFetch(path, options = {}) {
  const isForm = options.body instanceof FormData;
  const headers = isForm ? {} : { 'Content-Type': 'application/json', 'Accept': 'application/json' };
  const res = await fetch(`${API_BASE}${path}`, { ...options, headers: { ...headers, ...(options.headers || {}) } });
  return res.json();
}

function getUser() {
  try { return JSON.parse(localStorage.getItem('hp_user') || 'null'); } catch { return null; }
}

function requireAuth(expectedRoleId) {
  const user = getUser();
  if (!user) { window.location.href = 'index.html'; return null; }
  if (expectedRoleId && Number(user.role_id) !== expectedRoleId) {
    window.location.href = 'index.html';
    return null;
  }
  return user;
}

function logout() {
  localStorage.removeItem('hp_user');
  window.location.href = 'index.html';
}
