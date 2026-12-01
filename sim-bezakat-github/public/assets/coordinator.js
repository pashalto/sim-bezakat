'use strict';
const monitoringForm = document.querySelector('[data-monitoring-filter]');
if (monitoringForm) {
  monitoringForm.addEventListener('submit', () => {
    monitoringForm.setAttribute('aria-busy','true');
    monitoringForm.querySelector('[role=status]').textContent = 'Memuat data periode…';
    monitoringForm.querySelector('button').disabled = true;
  });
  monitoringForm.querySelector('select').addEventListener('change', () => monitoringForm.requestSubmit());
  window.addEventListener('pageshow', () => {
    monitoringForm.removeAttribute('aria-busy');
    monitoringForm.querySelector('button').disabled = monitoringForm.querySelector('select').disabled;
    monitoringForm.querySelector('[role=status]').textContent = '';
  });
}
