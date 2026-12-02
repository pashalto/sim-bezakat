'use strict';

(() => {
  const MAX_BYTES = 2 * 1024 * 1024;
  const MAX_IMAGES = 10;

  function evidenceUrl(img) {
    return img.url || ('/api.php?action=report-evidence&id=' + encodeURIComponent(img.id) + '&raw=1');
  }

  function makeCard(img, locked) {
    const src = evidenceUrl(img);
    const card = document.createElement('div');
    card.dataset.evidenceCard = String(img.id);
    card.className = 'overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm';

    const previewBtn = document.createElement('button');
    previewBtn.type = 'button';
    previewBtn.dataset.evidencePreview = src;
    previewBtn.dataset.evidenceTitle = img.name || 'Dokumentasi';
    previewBtn.className = 'block w-full overflow-hidden bg-slate-100';
    previewBtn.style.height = '112px';

    const elImg = document.createElement('img');
    elImg.src = src;
    elImg.alt = img.name || 'Dokumentasi';
    elImg.className = 'h-full w-full object-cover';
    previewBtn.append(elImg);

    const footer = document.createElement('div');
    footer.className = 'flex items-center justify-between gap-2 p-2';
    const label = document.createElement('span');
    label.className = 'truncate text-[10px] font-semibold text-slate-600';
    label.title = img.name || '';
    label.textContent = img.name || 'Gambar';
    footer.append(label);

    if (!locked) {
      const del = document.createElement('button');
      del.type = 'button';
      del.dataset.evidenceRemove = String(img.id);
      del.className = 'shrink-0 text-[10px] font-extrabold text-rose-600 hover:text-rose-700';
      del.textContent = 'Hapus';
      footer.append(del);
    }

    card.append(previewBtn, footer);
    return card;
  }

  function syncUploaders() {
    if (typeof report === 'undefined' || !report) return;
    if (!Array.isArray(report.evidenceImages)) report.evidenceImages = [];
    document.querySelectorAll('[data-evidence-uploader]').forEach(box => {
      const fieldKey = box.dataset.fieldKey;
      const locked = box.dataset.locked === '1';
      const grid = box.querySelector('[data-evidence-grid]');
      const empty = box.querySelector('[data-evidence-empty]');
      const noneWrap = box.querySelector('[data-evidence-none-wrap]');
      const noneCheck = box.querySelector('[data-evidence-none]');
      const items = report.evidenceImages.filter(i => i.fieldKey === fieldKey);
      if (grid) {
        grid.replaceChildren(...items.map(img => makeCard(img, locked)));
      }
      if (empty) empty.hidden = items.length > 0;
      if (noneWrap) noneWrap.hidden = items.length > 0;
      if (noneCheck) {
        noneCheck.checked = items.length === 0 && (report.answers?.[fieldKey] === 'Tidak ada');
      }
    });
  }

  function readDataUrl(file) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(String(reader.result || ''));
      reader.onerror = () => reject(new Error('Gagal membaca berkas gambar.'));
      reader.readAsDataURL(file);
    });
  }

  async function verifyImageFile(file) {
    const okExt = /\.(png|jpe?g)$/i.test(file.name);
    const okMime = !file.type || file.type === 'image/png' || file.type === 'image/jpeg';
    if (!okExt || !okMime) {
      throw new Error(file.name + ': hanya format PNG atau JPG/JPEG yang diizinkan.');
    }
    if (!file.size || file.size > MAX_BYTES) {
      throw new Error(file.name + ': ukuran gambar maksimal 2 MiB.');
    }
    const url = await readDataUrl(file);
    const img = new Image();
    img.src = url;
    try { await img.decode(); }
    catch { throw new Error(file.name + ': gambar rusak atau tidak dapat dibuka.'); }
    return url;
  }

  document.addEventListener('change', async event => {
    const noneBox = event.target.closest('[data-evidence-none]');
    if (noneBox && typeof report !== 'undefined' && report) {
      const key = noneBox.dataset.evidenceNone;
      report.answers[key] = noneBox.checked ? 'Tidak ada' : '';
      if (typeof markDirty === 'function') markDirty(800);
      if (typeof refreshChoices === 'function') refreshChoices();
      return;
    }

    const input = event.target.closest('[data-evidence-input]');
    if (!input || !input.files?.length || typeof report === 'undefined' || !report) return;
    const files = [...input.files];
    input.value = '';
    const box = input.closest('[data-evidence-uploader]');
    const fieldKey = box?.dataset.fieldKey;
    const status = box?.querySelector('[data-evidence-status]');
    if (!box || !fieldKey) return;
    if (!Array.isArray(report.evidenceImages)) report.evidenceImages = [];

    const existingCount = report.evidenceImages.filter(i => i.fieldKey === fieldKey).length;
    if (existingCount + files.length > MAX_IMAGES) {
      const msg = 'Maksimal ' + MAX_IMAGES + ' gambar dokumentasi untuk setiap bagian.';
      if (status) status.textContent = msg;
      if (typeof toast === 'function') toast(msg);
      return;
    }

    input.disabled = true;
    let uploaded = 0;
    let lastError = '';
    try {
      for (let i = 0; i < files.length; i++) {
        const file = files[i];
        if (status) status.textContent = 'Mengunggah gambar ' + (i + 1) + '/' + files.length + ' (' + file.name + ')…';
        try {
          const dataUrl = await verifyImageFile(file);
          if (typeof data !== 'undefined' && data?.preview) {
            report.evidenceImages.push({
              id: 'preview-' + crypto.randomUUID(),
              fieldKey,
              name: file.name,
              mime: file.type || 'image/png',
              size: file.size,
              url: dataUrl,
            });
          } else {
            const content = dataUrl.slice(dataUrl.indexOf(',') + 1);
            const result = await api('report-evidence', 'POST', {
              periodId: report.id,
              fieldKey,
              name: file.name,
              content,
            });
            if (result?.image) report.evidenceImages.push(result.image);
          }
          if (report.answers?.[fieldKey] === 'Tidak ada') {
            report.answers[fieldKey] = '';
            if (typeof markDirty === 'function') markDirty(800);
          }
          uploaded++;
          syncUploaders();
          if (typeof refreshChoices === 'function') refreshChoices();
        } catch (err) {
          lastError = err.message || ('Gagal mengunggah ' + file.name);
        }
      }
      if (lastError && uploaded) {
        const msg = uploaded + ' gambar berhasil diunggah, sebagian gagal: ' + lastError;
        if (status) status.textContent = msg;
        if (typeof toast === 'function') toast(msg);
      } else if (lastError) {
        if (status) status.textContent = lastError;
        if (typeof toast === 'function') toast(lastError);
      } else if (uploaded) {
        const msg = (typeof data !== 'undefined' && data?.preview)
          ? uploaded + ' gambar ditampilkan dalam mode pratinjau (tidak tersimpan ke database).'
          : uploaded + ' gambar dokumentasi berhasil diunggah.';
        if (status) status.textContent = msg;
        if (typeof toast === 'function') toast(msg);
      }
    } finally {
      input.disabled = false;
    }
  });

  document.addEventListener('click', async event => {
    const previewTrigger = event.target.closest('[data-evidence-preview]');
    if (previewTrigger) {
      event.preventDefault();
      const dialog = document.getElementById('evidence-lightbox-dialog');
      if (!dialog) return;
      const img = dialog.querySelector('[data-lightbox-img]');
      const title = dialog.querySelector('[data-lightbox-title]');
      if (img) {
        img.src = previewTrigger.dataset.evidencePreview || '';
        img.alt = previewTrigger.dataset.evidenceTitle || 'Dokumentasi';
      }
      if (title) title.textContent = previewTrigger.dataset.evidenceTitle || 'Dokumentasi';
      dialog.showModal();
      return;
    }

    const removeBtn = event.target.closest('[data-evidence-remove]');
    if (!removeBtn || removeBtn.disabled || typeof report === 'undefined' || !report) return;
    event.preventDefault();
    const id = removeBtn.dataset.evidenceRemove;
    const box = removeBtn.closest('[data-evidence-uploader]');
    const status = box?.querySelector('[data-evidence-status]');
    removeBtn.disabled = true;
    try {
      if (!(typeof data !== 'undefined' && data?.preview) && !String(id).startsWith('preview-')) {
        await api('report-evidence', 'DELETE', { id });
      }
      report.evidenceImages = (report.evidenceImages || []).filter(i => String(i.id) !== String(id));
      syncUploaders();
      if (typeof refreshChoices === 'function') refreshChoices();
      if (status) status.textContent = 'Gambar dokumentasi dihapus.';
      if (typeof toast === 'function') toast('Gambar dokumentasi dihapus.');
    } catch (error) {
      removeBtn.disabled = false;
      const msg = error.message || 'Gagal menghapus gambar dokumentasi.';
      if (status) status.textContent = msg;
      if (typeof toast === 'function') toast(msg);
    }
  });

  document.addEventListener('portal:report-rendered', syncUploaders);
  syncUploaders();
})();
