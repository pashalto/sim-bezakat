'use strict';
const {strict: assert} = require('node:assert');
const {readFileSync} = require('node:fs');
const vm = require('node:vm');
const source = readFileSync(require('node:path').join(__dirname, '../public/assets/profile.js'), 'utf8');

function page({preview = false, valid = true, fail = false} = {}) {
  let submit, finish;
  const status = {textContent:'', setAttribute() {}};
  const button = {disabled:false};
  const fields = {disabled:false};
  const calls = [], visits = [];
  const form = {
    querySelector(selector) { return selector.includes('status') ? status : selector === 'fieldset' ? fields : button; },
    reportValidity() { return valid; }, setAttribute() {}, removeAttribute() {},
    addEventListener(type, fn) { assert.equal(type, 'submit'); submit = fn; },
  };
  const context = {
    document:{querySelector:()=>form}, data:{preview},
    FormData:class { constructor() { return [['fullName','Ayu Contoh'],['profileVersion','0']]; } },
    api(...args) { calls.push(args); return new Promise((resolve, reject) => { finish = () => fail ? reject(new Error('NIM sudah terdaftar.')) : resolve({ok:true}); }); },
    location:{assign:url=>visits.push(url)},
  };
  vm.runInNewContext(source, context);
  return {status,button,fields,calls,visits, submit:()=>submit({preventDefault(){}}), finish:()=>finish()};
}
(async () => {
  const ok = page();
  const pending = ok.submit();
  assert.equal(ok.calls.length, 1);
  assert.equal(ok.calls[0][0], 'profile');
  assert.equal(ok.calls[0][1], 'PUT');
  assert.equal(ok.calls[0][2].fullName, 'Ayu Contoh');
  assert.ok(ok.button.disabled && ok.fields.disabled);
  await ok.submit();
  assert.equal(ok.calls.length, 1, 'double submit blocked');
  ok.finish(); await pending;
  assert.equal(ok.visits[0], '?page=profile&saved=1');

  const error = page({fail:true});
  const failed = error.submit(); error.finish(); await failed;
  assert.equal(error.status.textContent, 'NIM sudah terdaftar.');
  assert.equal(error.button.disabled, false);
  assert.equal(error.fields.disabled, false);
  assert.equal(error.visits.length, 0, 'failed save keeps form open');

  for (const options of [{preview:true},{valid:false}]) {
    const blocked = page(options); await blocked.submit();
    assert.equal(blocked.calls.length, 0);
  }
  console.log('PASS profile browser flow, duplicate submit, error recovery, validation and preview');
})().catch(error => { console.error(error); process.exitCode = 1; });
