/* 管理员：前台右栏卡片拖拽排序，松手自动保存
   事件全部挂在 document 上，Pjax 替换容器后依然有效 */
(function () {
  'use strict';

  var meta = document.querySelector('meta[name="csrf-token"]');
  var token = meta ? meta.content : '';
  var modeMeta = document.querySelector('meta[name="url-mode"]');
  var URL_MODE = modeMeta ? modeMeta.content : 'rewrite';

  var dragging = null;
  var saving = false;

  function apiUrl(path) {
    return URL_MODE === 'compat' ? '/index.php?s=' + path : path;
  }

  function getAside() {
    return document.querySelector('.side--right.has-sort');
  }

  function domKeys(aside) {
    return Array.prototype.slice.call(aside.querySelectorAll('[data-module]')).map(function (el) {
      return el.getAttribute('data-module');
    });
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest('.aside-drag')) e.preventDefault();
  });

  document.addEventListener('dragstart', function (e) {
    var handle = e.target.closest('.aside-drag');
    if (!handle) return;

    var aside = handle.closest('.side--right');
    var card = handle.closest('[data-module]');
    if (!aside || !card) return;

    dragging = card;
    card.classList.add('is-dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', card.getAttribute('data-module'));
  });

  document.addEventListener('dragover', function (e) {
    if (!dragging) return;

    var aside = getAside();
    if (!aside || !aside.contains(dragging)) return;

    var over = e.target.closest('[data-module]');
    if (!over || over === dragging || over.parentNode !== dragging.parentNode) return;

    e.preventDefault();
    var rect = over.getBoundingClientRect();
    var after = e.clientY > rect.top + rect.height / 2;
    aside.insertBefore(dragging, after ? over.nextSibling : over);
  });

  document.addEventListener('drop', function (e) {
    if (dragging) e.preventDefault();
  });

  document.addEventListener('dragend', function () {
    if (!dragging) return;

    var card = dragging;
    dragging = null;
    card.classList.remove('is-dragging');

    var aside = getAside();
    if (!aside || !aside.contains(card)) return;

    save(aside);
  });

  // Pjax 切换后清掉可能残留的拖拽状态
  document.addEventListener('pjax:complete', function () {
    dragging = null;
  });

  function save(aside) {
    if (saving) return;

    var dom = domKeys(aside);
    var saved = (aside.getAttribute('data-modules') || '').split(',').filter(Boolean);

    // 未渲染的模块（数据为空）保持在末尾，不丢配置
    var order = dom.concat(saved.filter(function (key) {
      return dom.indexOf(key) === -1;
    }));

    aside.setAttribute('data-modules', order.join(','));
    saving = true;

    fetch(apiUrl('/api/aside-sort'), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': token
      },
      credentials: 'same-origin',
      body: JSON.stringify({
        context: aside.getAttribute('data-context') || 'home',
        order: order
      })
    }).then(function (res) {
      return res.json();
    }).then(function (data) {
      if (data.code === 0) {
        if (window.toast) window.toast(data.message || '侧栏顺序已保存');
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
