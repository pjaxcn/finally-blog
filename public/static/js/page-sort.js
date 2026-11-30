/* 独立页面：拖拽排序 + 导航开关 */
(function () {
  'use strict';

  var meta = document.querySelector('meta[name="csrf-token"]');
  var token = meta ? meta.content : '';
  var tbody = document.getElementById('page-rows');

  function post(url, payload) {
    return fetch(window.adminUrl ? window.adminUrl(url) : url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': token
      },
      credentials: 'same-origin',
      body: JSON.stringify(payload || {})
    }).then(function (res) {
      return res.json();
    });
  }

  /* ---------- 导航显示开关 ---------- */
  document.addEventListener('click', function (e) {
    var sw = e.target.closest('[data-nav-toggle]');
    if (!sw) return;

    e.preventDefault();
    e.stopPropagation();
    if (sw.dataset.busy === '1') return;
    sw.dataset.busy = '1';

    var next = !sw.classList.contains('on');
    sw.classList.toggle('on', next);
    sw.setAttribute('aria-checked', next ? 'true' : 'false');

    post('/admin/pages/nav', { id: sw.getAttribute('data-id') }).then(function (data) {
      if (data.code === 0) {
        sw.classList.toggle('on', !!data.in_nav);
        sw.setAttribute('aria-checked', data.in_nav ? 'true' : 'false');
        if (window.toast) window.toast(data.message);
      } else {
        sw.classList.toggle('on', !next);
        sw.setAttribute('aria-checked', next ? 'false' : 'true');
        if (window.toast) window.toast(data.message || '操作失败');
      }
    }).catch(function () {
      sw.classList.toggle('on', !next);
      if (window.toast) window.toast('操作失败，请重试');
    }).finally(function () {
      sw.dataset.busy = '';
    });
  });

  /* ---------- 拖拽排序 ---------- */
  if (!tbody) return;

  var dragging = null;
  var saving = false;

  function rows() {
    return Array.prototype.slice.call(tbody.querySelectorAll('tr[data-id]'));
  }

  tbody.addEventListener('dragstart', function (e) {
    var row = e.target.closest('tr[data-id]');
    if (!row) return;
    dragging = row;
    row.classList.add('is-dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', row.getAttribute('data-id'));
  });

  tbody.addEventListener('dragover', function (e) {
    if (!dragging) return;
    e.preventDefault();

    var over = e.target.closest('tr[data-id]');
    if (!over || over === dragging) return;

    var rect = over.getBoundingClientRect();
    var after = e.clientY > rect.top + rect.height / 2;
    tbody.insertBefore(dragging, after ? over.nextSibling : over);
  });

  tbody.addEventListener('drop', function (e) {
    if (dragging) e.preventDefault();
  });

  tbody.addEventListener('dragend', function () {
    if (!dragging) return;
    dragging.classList.remove('is-dragging');
    dragging = null;
    save();
  });

  function save() {
    if (saving) return;
    saving = true;

    var ids = rows().map(function (row) { return row.getAttribute('data-id'); });

    post('/admin/pages/sort', { ids: ids }).then(function (data) {
      if (data.code === 0) {
        rows().forEach(function (row, index) {
          var num = row.querySelector('[data-sort-num]');
          if (num) num.textContent = index + 1;
        });
        if (window.toast) window.toast('排序已保存');
      } else if (window.toast) {
        window.toast(data.message || '排序保存失败');
      }
    }).catch(function () {
      if (window.toast) window.toast('排序保存失败，请刷新重试');
    }).finally(function () {
      saving = false;
    });
  }
})();
