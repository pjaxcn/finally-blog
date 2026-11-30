/* 管理员：前台侧栏导航拖拽排序，松手自动保存 */
(function () {
  'use strict';

  var dragging = null;
  var saving = false;

  var meta = document.querySelector('meta[name="csrf-token"]');
  var token = meta ? meta.content : '';
  var modeMeta = document.querySelector('meta[name="url-mode"]');
  var URL_MODE = modeMeta ? modeMeta.content : 'rewrite';

  function apiUrl(path) {
    return URL_MODE === 'compat' ? '/index.php?s=' + path : path;
  }

  function items(card) {
    return Array.prototype.slice.call(card.querySelectorAll('[data-sort-id]'));
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest('.nav-drag')) e.preventDefault();
  });

  document.addEventListener('dragstart', function (e) {
    var handle = e.target.closest('.nav-drag');
    if (!handle) return;

    var item = handle.closest('[data-sort-id]');
    if (!item) return;

    dragging = item;
    item.classList.add('is-dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', item.getAttribute('data-sort-id'));
  });

  document.addEventListener('dragover', function (e) {
    if (!dragging) return;

    var over = e.target.closest('[data-sort-id]');
    if (!over || over === dragging || over.parentNode !== dragging.parentNode) return;

    e.preventDefault();
    var rect = over.getBoundingClientRect();
    var after = e.clientY > rect.top + rect.height / 2;
    over.parentNode.insertBefore(dragging, after ? over.nextSibling : over);
  });

  document.addEventListener('drop', function (e) {
    if (dragging) e.preventDefault();
  });

  // Pjax 切换后清掉可能残留的拖拽状态
  document.addEventListener('pjax:complete', function () {
    dragging = null;
  });

  document.addEventListener('dragend', function () {
    if (!dragging || !document.body.contains(dragging)) {
      dragging = null;
      return;
    }

    var item = dragging;
    var card = item.parentNode;
    item.classList.remove('is-dragging');
    dragging = null;

    save(card, item.getAttribute('data-sort-type'));
  });

  function save(card, type) {
    if (saving || !type) return;

    var ids = items(card).map(function (el) {
      return el.getAttribute('data-sort-id');
    });
    if (!ids.length) return;

    saving = true;

    fetch(apiUrl('/api/nav-sort'), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': token
      },
      credentials: 'same-origin',
      body: JSON.stringify({ type: type, ids: ids })
    }).then(function (res) {
      return res.json();
    }).then(function (data) {
      if (data.code === 0) {
        if (window.toast) window.toast(data.message || '导航顺序已保存');
      } else {
        if (window.toast) window.toast(data.message || '保存失败');
        setTimeout(function () { location.reload(); }, 900);
      }
    }).catch(function () {
      if (window.toast) window.toast('保存失败，请刷新重试');
      setTimeout(function () { location.reload(); }, 900);
    }).finally(function () {
      saving = false;
    });
  }
})();
