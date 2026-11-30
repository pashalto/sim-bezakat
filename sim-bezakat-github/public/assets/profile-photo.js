'use strict';

(() => {
  const limit = 2 * 1024 * 1024;
  let currentPhoto = null;
  let uploadStarted = false;
  const input = document.querySelector('[data-photo-input]');
  const status = document.querySelector('[data-photo-status]');

  function paint() {
    if (!currentPhoto) return;
    for (const holder of document.querySelectorAll('[data-own-avatar]')) {
      let image = holder.querySelector('img');
      if (!image) {
        image = document.createElement('img');
        image.className = 'h-full w-full object-cover';
        image.alt = holder.dataset.ownAvatar;
        holder.replaceChildren(image);
      }
      if (image.getAttribute('src') !== currentPhoto.url) image.src = currentPhoto.url;
    }
    const name = document.querySelector('[data-photo-name]');
    if (name) name.textContent = currentPhoto.name;
  }

  document.addEventListener('portal:header-updated', paint);
  api('profile-photo').then(({photo}) => {
    if (uploadStarted || !photo) return;
    currentPhoto = {name:photo.nama, url:'data:'+photo.mime+';base64,'+photo.konten.replace(/\s/g,'')};
    paint();
  }).catch(() => {
    if (status && !uploadStarted) status.textContent = 'Foto belum dapat dimuat. Muat ulang untuk mencoba lagi.';
  });

  input?.addEventListener('change', async () => {
    const file = input.files[0];
    if (!file) return;
    input.value = '';
    if (!file.size || file.size > limit || !/\.(jpe?g|png|webp)$/i.test(file.name)) {
      status.textContent = 'Pilih foto JPEG, PNG, atau WebP yang berisi gambar, maksimal 2 MiB.';
      return;
    }
    input.disabled = true;
    status.textContent = 'Memeriksa foto…';
    try {
      const reader = new FileReader();
      const url = await new Promise((resolve, reject) => {
        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(new Error('Berkas foto tidak dapat dibaca.'));
        reader.readAsDataURL(file);
      });
      const preview = new Image();
      preview.src = url;
      try { await preview.decode(); }
      catch { throw new Error('Gambar rusak atau tidak dapat dibuka. Pilih foto lain.'); }
      status.textContent = 'Menyimpan foto…';
      const content = url.slice(url.indexOf(',') + 1);
      const result = await api('profile-photo','POST',{name:file.name,content});
      if (!result.ok) throw new Error('Foto belum berhasil disimpan.');
      uploadStarted = true;
      const ext = file.name.split('.').pop().toLowerCase();
      currentPhoto = {name:file.name,url:'data:image/'+(ext==='jpg'?'jpeg':ext)+';base64,'+content};
      paint();
      status.textContent = 'Foto profil berhasil diperbarui.';
    } catch (error) {
      status.textContent = error instanceof TypeError || error instanceof SyntaxError ?
        'Portal tidak dapat dihubungi. Muat ulang untuk memeriksa foto, lalu coba lagi.' : error.message;
    } finally {
      input.disabled = false;
    }
  });
})();
