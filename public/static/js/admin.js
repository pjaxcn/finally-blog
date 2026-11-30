/* 后台交互：轻提示、自定义二次确认、状态自动提交、字数统计 */
(function () {
  'use strict';

  /* 轻提示（全站可用） */
  if (!window.toast) {
    window.toast = function (message) {
      var el = document.createElement('div');
      el.textContent = message;
      el.style.cssText = 'position:fixed;left:50%;bottom:32px;transform:translateX(-50%);z-index:400;' +
        'background:rgba(48,55,66,.92);color:#fff;font-size:13px;padding:9px 16px;border-radius:999px;' +
        'box-shadow:0 8px 24px rgba(0,0,0,.2);opacity:0;transition:.25s';
      document.body.appendChild(el);
      requestAnimationFrame(function () { el.style.opacity = '1'; });
      setTimeout(function () {
        el.style.opacity = '0';
        setTimeout(function () { el.remove(); }, 300);
      }, 1800);
    };
  }

  /* 危险操作的二次确认（不使用浏览器原生 confirm） */
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (!el) return;

    e.preventDefault();
    e.stopPropagation();

    var message = el.getAttribute('data-confirm') || '确定执行该操作吗？';

    uiConfirm(message, { danger: true, okText: '确定执行' }).then(function (ok) {
      if (!ok) return;

      var form = el.form || el.closest('form');
      if (form) {
        if (typeof form.requestSubmit === 'function') {
          form.requestSubmit(el.tagName === 'BUTTON' ? el : null);
        } else {
          form.submit();
        }
        return;
      }

      if (el.tagName === 'A' && el.getAttribute('href')) {
        location.href = el.getAttribute('href');
      }
    });
  }, true);

  /* 下拉框变更自动提交 */
  document.addEventListener('change', function (e) {
    var el = e.target.closest('[data-auto-submit]');
    if (el && el.form) el.form.submit();
  });

  /* 编辑器字数统计 */
  var area = document.querySelector('.edit-area');
  var counter = document.querySelector('[data-word-count]');
  if (area && counter) {
    var update = function () {
      counter.textContent = area.value.trim().length;
    };
    area.addEventListener('input', update);
    update();
  }
})();

/* 评论管理：全选与批量删除计数 */
(function () {
  'use strict';

  var all   = document.getElementById('comment-check-all');
  var count = document.getElementById('comment-check-count');
  if (!all) return;

  var boxes = document.querySelectorAll('.comment-check');

  function sync() {
    var checked = document.querySelectorAll('.comment-check:checked').length;
    if (count) count.textContent = '已选 ' + checked + ' 条';
    all.checked = boxes.length > 0 && checked === boxes.length;
    all.indeterminate = checked > 0 && checked < boxes.length;
  }

  all.addEventListener('change', function () {
    boxes.forEach(function (box) { box.checked = all.checked; });
    sync();
  });

  document.addEventListener('change', function (e) {
    if (e.target.classList && e.target.classList.contains('comment-check')) sync();
  });

  sync();
})();

/* 独立页面：仅「关于博主」模板显示技能标签 */
(function () {
  'use strict';

  var form = document.querySelector('form[action$="/admin/pages/save"], form[action="/admin/pages/save"]');
  if (!form) return;

  var select = form.querySelector('select[name="template"]');
  var row    = document.getElementById('page-skills-row');
  if (!select || !row) return;

  function sync() {
    var show = select.value === 'about';
    row.hidden = !show;
    row.style.display = show ? '' : 'none';
  }

  select.addEventListener('change', sync);
  sync();
})();

/* 文件选择区：点击 / 拖拽选择，选中后显示文件名与大小 */
(function () {
  'use strict';

  var pickers = document.querySelectorAll('[data-file-picker]');
  if (!pickers.length) return;

  function sizeText(bytes) {
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';

    return bytes + ' B';
  }

  Array.prototype.forEach.call(pickers, function (picker) {
    var input = picker.querySelector('input[type="file"]');
    if (!input) return;

    var label = picker.querySelector('[data-file-label]');
    var hint  = picker.querySelector('[data-file-hint]');
    var idle  = label ? label.textContent : '';
    var tip   = hint ? hint.textContent : '';

    function sync() {
      var file = input.files && input.files.length ? input.files[0] : null;
      picker.classList.toggle('is-selected', !!file);

      if (label) {
        label.textContent = file ? file.name : idle;
      }
      if (hint) {
        hint.textContent = file ? sizeText(file.size) + ' · 点击可重新选择' : tip;
      }
    }

    input.addEventListener('change', sync);

    ['dragenter', 'dragover'].forEach(function (ev) {
      picker.addEventListener(ev, function (e) {
        e.preventDefault();
        picker.classList.add('is-drag');
      });
    });

    ['dragleave', 'drop'].forEach(function (ev) {
      picker.addEventListener(ev, function (e) {
        e.preventDefault();
        picker.classList.remove('is-drag');
      });
    });

    picker.addEventListener('drop', function (e) {
      if (e.dataTransfer && e.dataTransfer.files.length) {
        input.files = e.dataTransfer.files;
        sync();
      }
    });

    sync();
  });
})();

/* 备份导入：选文件时即时校验格式与大小，不合格直接弹窗 */
(function () {
  'use strict';

  var form = document.querySelector('[data-import-guard]');
  if (!form) return;

  var input = form.querySelector('input[type="file"]');
  if (!input) return;

  var max     = parseInt(form.getAttribute('data-max-size') || '0', 10);
  var maxText = form.getAttribute('data-max-text') || '';

  function sizeText(bytes) {
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';

    return bytes + ' B';
  }

  function notify(message) {
    if (window.uiAlert) {
      window.uiAlert(message, { title: '无法导入' });
    } else {
      window.alert(message);
    }
  }

  function check(file) {
    if (!file) {
      notify('请先选择要导入的备份文件');
      return false;
    }

    if (!/\.(sql|zip)$/i.test(file.name || '')) {
      notify('文件格式不对：' + file.name + '\n只能导入 .sql 数据库备份，或「完整备份」生成的 .zip。');
      return false;
    }

    if (max > 0 && file.size > max) {
      notify(
        '文件太大：' + file.name + '（' + sizeText(file.size) + '）\n'
        + '服务器允许的上限是 ' + maxText + '。\n\n'
        + '可以先把文件传到服务器 runtime/backup 目录，再用备份列表里的「恢复」按钮。'
      );
      return false;
    }

    return true;
  }

  // 选完文件立即检查，不合格就清空选择
  input.addEventListener('change', function () {
    if (!input.files || !input.files.length) return;
    if (!check(input.files[0])) {
      input.value = '';
      var picker = form.querySelector('[data-file-picker]');
      if (picker) {
        picker.classList.remove('is-selected');
        var label = picker.querySelector('[data-file-label]');
        var hint = picker.querySelector('[data-file-hint]');
        if (label) label.textContent = '点击选择备份文件，或拖拽到这里';
        if (hint) hint.textContent = '支持 .sql 数据库备份或完整备份 .zip，单文件不超过 ' + maxText;
      }
    }
  });

  form.addEventListener('submit', function (e) {
    if (!check(input.files && input.files.length ? input.files[0] : null)) {
      e.preventDefault();
    }
  });
})();

/* 工具下载：上传 / 外链切换 */
(function () {
  'use strict';

  var form = document.querySelector('form[action$="/admin/tools/upload"], form[action="/admin/tools/upload"]');
  if (!form) return;

  var kind   = form.querySelector('[data-tool-kind]');
  var tabs   = form.querySelectorAll('[data-tool-kind-tab]');
  var panels = form.querySelectorAll('[data-tool-kind-panel]');
  var file   = form.querySelector('#tool-file');
  var link   = form.querySelector('input[name="link_url"]');

  function apply(value) {
    if (kind) kind.value = value;

    Array.prototype.forEach.call(tabs, function (btn) {
      btn.classList.toggle('active', btn.getAttribute('data-tool-kind-tab') === value);
    });

    Array.prototype.forEach.call(panels, function (panel) {
      panel.hidden = panel.getAttribute('data-tool-kind-panel') !== value;
    });

    if (file) {
      file.disabled = value === 'link';
      file.required = value === 'upload';
    }
    if (link) {
      link.disabled = value !== 'link';
      link.required = value === 'link';
    }
  }

  Array.prototype.forEach.call(tabs, function (btn) {
    btn.addEventListener('click', function () {
      apply(btn.getAttribute('data-tool-kind-tab'));
    });
  });

  apply('upload');
})();

/* 全局上传限制：任何文件选择超过服务器单文件上限都弹窗提示 */
(function () {
  'use strict';

  var meta = document.querySelector('meta[name="upload-limit"]');
  if (!meta) return;

  var maxBytes  = parseInt(meta.getAttribute('content') || '0', 10);
  var maxText   = meta.getAttribute('data-text') || '';
  var siteMb    = parseInt(meta.getAttribute('data-site') || '0', 10);
  var siteBytes = siteMb > 0 ? siteMb * 1048576 : 0;

  window.__uploadLimit = {
    bytes: maxBytes,
    text: maxText,
    siteBytes: siteBytes,
    siteText: siteMb > 0 ? siteMb + ' MB' : ''
  };

  function sizeText(bytes) {
    if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(2) + ' GB';
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';

    return bytes + ' B';
  }

  function notify(message) {
    if (window.uiAlert) {
      window.uiAlert(message, { title: '文件太大' });
    } else {
      window.alert(message);
    }
  }

  document.addEventListener('change', function (e) {
    var input = e.target;
    if (!input || input.type !== 'file' || !input.files || !input.files.length) return;
    // 备份导入有自己的提示，交给专用逻辑处理
    if (input.closest('[data-import-guard]')) return;
    if (!maxBytes) return;

    for (var i = 0; i < input.files.length; i++) {
      var file = input.files[i];
      if (file.size <= maxBytes) continue;

      notify(
        '文件太大：' + file.name + '（' + sizeText(file.size) + '）\n'
        + '服务器单文件上限为 ' + maxText + '，请压缩后再上传。'
      );

      input.value = '';
      // 触发一次 change，让自定义选择区恢复为未选中状态
      input.dispatchEvent(new Event('change'));
      return;
    }
  });

  /* 站点设置：图片上限提示随输入实时更新 */
  (function () {
    var field = document.querySelector('input[name="settings[storage.max_size]"]');
    var label = document.querySelector('[data-site-upload-limit]');
    if (!field || !label) return;

    field.addEventListener('input', function () {
      label.textContent = field.value === '' ? '0' : field.value;
    });
  })();
})();
