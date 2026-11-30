/* 用户管理：启用/禁用开关 */
(function () {
  'use strict';

  var meta = document.querySelector('meta[name="csrf-token"]');
  var token = meta ? meta.content : '';

  document.addEventListener('click', function (e) {
    var sw = e.target.closest('[data-user-toggle]');
    if (!sw) return;

    e.preventDefault();
    e.stopPropagation();

    if (sw.dataset.self === '1') {
      if (window.toast) window.toast('不能禁用自己的账号');
      return;
    }
    if (sw.dataset.busy === '1') return;
    sw.dataset.busy = '1';

    var next = !sw.classList.contains('on');
    sw.classList.toggle('on', next);
    sw.setAttribute('aria-checked', next ? 'true' : 'false');

    fetch(window.adminUrl ? window.adminUrl('/admin/users/status') : '/admin/users/status', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': token
      },
      credentials: 'same-origin',
      body: JSON.stringify({ id: sw.getAttribute('data-id') })
    }).then(function (res) {
      return res.json();
    }).then(function (data) {
      if (data.code === 0) {
        var on = Number(data.status) === 1;
        sw.classList.toggle('on', on);
        sw.setAttribute('aria-checked', on ? 'true' : 'false');
        if (window.toast) window.toast(data.message);
      } else {
        sw.classList.toggle('on', !next);
        sw.setAttribute('aria-checked', !next ? 'true' : 'false');
        if (window.toast) window.toast(data.message || '操作失败');
      }
    }).catch(function () {
      sw.classList.toggle('on', !next);
      if (window.toast) window.toast('操作失败，请重试');
    }).finally(function () {
      sw.dataset.busy = '';
    });
  });
})();
