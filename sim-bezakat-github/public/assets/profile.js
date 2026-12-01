'use strict';

(() => {
  const form = document.querySelector('[data-profile-form]');
  if (!form) return;
  const status = form.querySelector('[data-profile-status]');
  const button = form.querySelector('button[type="submit"]');
  const fields = form.querySelector('fieldset');
  let saving = false;
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (saving || !form.reportValidity()) return;
    if (data?.preview) {
      status.textContent = 'Masuk menggunakan akun awardee untuk menyimpan profil.';
      return;
    }
    const input = Object.fromEntries(new FormData(form));
    saving = true;
    button.disabled = true;
    fields.disabled = true;
    form.setAttribute('aria-busy', 'true');
    status.textContent = 'Menyimpan profil…';
    try {
      await api('profile', 'PUT', input);
      // Reload server data so the header, avatar initials and profile card agree.
      location.assign('?page=profile&saved=1');
    } catch (error) {
      status.textContent = error.message || 'Profil belum tersimpan. Coba lagi.';
      status.setAttribute('role', 'alert');
      saving = false;
      button.disabled = false;
      fields.disabled = false;
      form.removeAttribute('aria-busy');
    }
  });
})();
