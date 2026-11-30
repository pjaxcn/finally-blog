/* 写文章 / 编辑文章：自动保存（独立脚本，避免被其它脚本异常打断） */
(function () {
  'use strict';

  var form = document.getElementById('content-form');
  if (!form) return;

  var titleInput = form.querySelector('input[name="title"]');
  var bodyInput  = form.querySelector('textarea[name="content"]');
  if (!titleInput || !bodyInput) return;

  var meta     = document.querySelector('meta[name="csrf-token"]');
  var csrf     = meta ? meta.content : '';
  var saving   = false;
  var timer    = null;
  var lastTime = '';

  var foot = form.querySelector('.edit-foot .flex');
  var tip  = document.createElement('span');
  tip.className = 'tiny faint';
  tip.setAttribute('data-autosave-tip', '');
  tip.style.marginRight = '10px';
  if (foot) foot.insertBefore(tip, foot.firstChild);

  function setTip(text) {
    if (tip) tip.textContent = text;
  }

  function ensureIdField(id) {
    var field = form.querySelector('input[name="id"]');
    if (!field) {
      field = document.createElement('input');
      field.type = 'hidden';
      field.name = 'id';
      form.appendChild(field);
    }
    field.value = id;
  }

  function save() {
    if (saving) return;

    var title = titleInput.value.trim();
    var body  = bodyInput.value;
    if (title === '' && body.trim() === '') return;

    var idField = form.querySelector('input[name="id"]');
    var data = new FormData();
    data.append('_token', csrf);
    data.append('id', idField ? idField.value : '0');
    data.append('title', title);
    data.append('content', body);

    saving = true;
    setTip('保存中…');

    fetch(window.adminUrl ? window.adminUrl('/admin/contents/autosave') : '/admin/contents/autosave', {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      body: data
    }).then(function (res) {
      return res.json();
    }).then(function (res) {
      saving = false;
      if (!res) return;

      if (res.code === 0) {
        if (res.id) {
          ensureIdField(res.id);
          var realPath = window.adminPath ? window.adminPath() : location.pathname;
          if (realPath.indexOf('/admin/contents/create') === 0) {
            var editPath = '/admin/contents/' + res.id + '/edit';
            history.replaceState(null, '', window.adminUrl ? window.adminUrl(editPath) : editPath);
          }
        }
        if (res.time) lastTime = res.time;
        setTip(lastTime ? '已自动保存 · ' + lastTime : '已自动保存');
      } else {
        setTip(res.message || '自动保存失败');
      }
    }).catch(function () {
      saving = false;
      setTip('自动保存失败');
    });
  }

  function schedule() {
    if (timer) clearTimeout(timer);
    timer = setTimeout(save, 2500);
  }

  form.addEventListener('input', function (e) {
    if (e.target === titleInput || e.target === bodyInput) schedule();
  });

  form.addEventListener('submit', function () {
    if (timer) clearTimeout(timer);
  });
})();
