// Shared by index.php, login.php and signup.php
const $ = id => document.getElementById(id);
const ICONS = {
  user:  '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
  mail:  '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
  lock:  '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
  phone: '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
  bolt:  '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
  shield:'<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
  card:  '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
  google:'<path d="M20 12a8 8 0 1 1-2.4-5.7"/><path d="M12 12h8"/>',
  apple: '<path d="M12 7c1-1.6 3-2 3-2s.2 2-1.4 3.4"/><path d="M8 9c-2 0-3.5 2-3.5 4.8C4.5 17 6.5 20 8.3 20c1 0 1.2-.6 2.7-.6s1.7.6 2.7.6c1.8 0 3.8-3 3.8-3-2-1-2.5-4 .3-5.4C16.5 10 15 9 13.7 9c-1.1 0-1.7.6-2.7.6S9.1 9 8 9z"/>',
  eye:   '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
  eyeoff:'<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path d="M3 3l18 18"/>'
};
const svg = n => `<svg class="ico" viewBox="0 0 24 24">${ICONS[n]}</svg>`;
document.querySelectorAll('[data-ico]').forEach(e => e.innerHTML = svg(e.dataset.ico));
document.querySelectorAll('button.eye').forEach(b => b.innerHTML = svg('eye'));

// scale the 1920x1080 design to the window
function fit() { document.documentElement.style.setProperty('--s', Math.min(innerWidth / 1920, innerHeight / 1080)); }
addEventListener('resize', fit); fit();

// eye icon: show / hide what the user typed (never the stored hash)
function togglePw(id, btn) {
  const i = $(id), show = i.type === 'password';
  i.type = show ? 'text' : 'password';
  btn.innerHTML = svg(show ? 'eyeoff' : 'eye');
  btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
}

async function api(url, data) {
  let r;
  try { r = await fetch(url, {method: 'POST', body: new URLSearchParams(data)}); }
  catch (e) { return {success: false, message: 'Cannot reach the server. Try again.'}; }
  try { return await r.json(); }
  catch (e) { return {success: false, message: 'Something went wrong on the server. Please try again.'}; }
}
function say(id, text, ok) { const e = $(id); e.textContent = text; e.style.color = ok ? '#86efac' : '#fecaca'; }
