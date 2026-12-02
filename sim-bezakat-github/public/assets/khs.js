'use strict';

document.addEventListener('change', event => {
  const input = event.target;
  if (!input.matches('[data-khs-input]')) return;
  const form = input.form;
  const file = input.files[0];
  form.querySelector('[data-khs-name]').textContent = file?.name || '';
  const valid = file && /\.pdf$/i.test(file.name) && file.size > 0 && file.size <= 2 * 1024 * 1024;
  form.querySelector('button').disabled = !valid;
  form.querySelector('[role=status]').textContent = file && !valid ? 'Pilih PDF yang berisi data, maksimal 2 MiB.' : '';
});

document.addEventListener('submit', async event => {
  const form = event.target;
  if (!form.matches('[data-khs-upload]')) return;
  event.preventDefault();
  const fields = form.querySelector('fieldset');
  const file = form.querySelector('[data-khs-input]').files[0];
  if (fields.disabled || !file || !form.reportValidity()) return;
  const ips = form.elements.ips.value;
  const gpa = form.elements.gpa.value;
  const status = form.querySelector('[role=status]');
  fields.disabled = true;
  form.setAttribute('aria-busy','true');
  status.textContent = 'Mengunggah KHS…';
  let saved = false;
  try {
    // Reuse the existing base64 transport for the serverless PHP bridge.
    const result = await financeRequest('/api.php?action=khs-upload', {
      method:'POST',
      headers:{'Content-Type':'application/json','X-CSRF-Token':document.querySelector('meta[name=csrf-token]').content},
      body:JSON.stringify({semester:form.dataset.semester,ips,gpa,name:file.name,content:await readFinanceFile(file)})
    });
    saved = true;
    status.textContent = 'KHS versi '+result.version+' berhasil dikirim. Menunggu verifikasi.';
    const response = await fetch(location.href,{cache:'no-store'});
    const doc = new DOMParser().parseFromString(await response.text(),'text/html');
    const card = doc.querySelector('[data-khs-semester="'+form.dataset.semester+'"]');
    if (!response.ok || !card) throw new Error('Pemuatan ulang belum berhasil.');
    card.querySelector('[role=status]').textContent = status.textContent;
    form.closest('[data-khs-semester]').replaceWith(card);
  } catch (error) {
    if (saved) {
      status.textContent += ' Muat ulang halaman untuk melihat KHS tersimpan.';
    } else {
      status.textContent = error.message || 'KHS gagal diunggah. Periksa koneksi lalu coba lagi.';
      fields.disabled = false;
    }
  } finally {
    form.removeAttribute('aria-busy');
  }
});

document.addEventListener('click', async event => {
  const openRevise = event.target.closest('[data-khs-revise-open]');
  if (openRevise) {
    const box = openRevise.closest('[data-khs-verify-box]');
    const form = box?.querySelector('[data-khs-revise-form]');
    if (form) { form.hidden = !form.hidden; if (!form.hidden) form.querySelector('[data-khs-revise-note]')?.focus(); }
    return;
  }
  const cancelRevise = event.target.closest('[data-khs-revise-cancel]');
  if (cancelRevise) {
    const form = cancelRevise.closest('[data-khs-revise-form]');
    if (form) form.hidden = true;
    return;
  }
  const approveBtn = event.target.closest('[data-khs-approve]');
  const reviseBtn = event.target.closest('[data-khs-revise-submit]');
  if ((approveBtn || reviseBtn) && !(approveBtn || reviseBtn).disabled) {
    const btn = approveBtn || reviseBtn;
    const versionId = approveBtn ? approveBtn.dataset.khsApprove : reviseBtn.dataset.khsReviseSubmit;
    const decision = approveBtn ? 'approved' : 'revision';
    const box = btn.closest('[data-khs-verify-box]');
    const note = reviseBtn ? (box?.querySelector('[data-khs-revise-note]')?.value || '').trim() : '';
    if (decision === 'revision' && !note) {
      toast('Tulis catatan revisi KHS terlebih dahulu.');
      box?.querySelector('[data-khs-revise-note]')?.focus();
      return;
    }
    const buttons = box ? [...box.querySelectorAll('button')] : [btn];
    buttons.forEach(b => b.disabled = true);
    try {
      await financeRequest('/api.php?action=khs-verify', {
        method: 'POST',
        headers: {'Content-Type':'application/json','X-CSRF-Token':document.querySelector('meta[name=csrf-token]').content},
        body: JSON.stringify({versionId, decision, note}),
      });
      toast(decision === 'approved' ? 'KHS berhasil diverifikasi dan IPK profil diperbarui.' : 'Permintaan revisi KHS berhasil dikirim.');
      location.reload();
    } catch (error) {
      toast(error.message || 'Gagal memproses verifikasi KHS.');
      buttons.forEach(b => b.disabled = false);
    }
    return;
  }
  const button = event.target.closest('[data-khs-download]');
  if (!button || button.disabled) return;
  button.disabled = true;
  try {
    const file = await financeRequest('/api.php?action=khs-download&id='+encodeURIComponent(button.dataset.khsDownload));
    const bytes = Uint8Array.from(atob(file.konten),c=>c.charCodeAt(0));
    const url = URL.createObjectURL(new Blob([bytes],{type:file.mime}));
    const link = document.createElement('a');
    link.href = url;
    link.download = file.nama;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(()=>URL.revokeObjectURL(url),30000);
  } catch (error) {
    toast(error.message || 'KHS gagal diunduh.');
  } finally {
    button.disabled = false;
  }
});
