/* 站点设置：改动自动保存（无保存按钮） */
(function () {
  'use strict';

  var form = document.getElementById('setting-form');
  if (!form) return;

  var statusEl = document.getElementById('auto-save-status');
  var timer = null;
  var saving = false;
  var queued = false;
  var dirty = false;

  function setStatus(text, color) {
    if (!statusEl) return;
    statusEl.textContent = text;
    statusEl.style.color = color || '';
  }

  function schedule(delay) {
    clearTimeout(timer);
    timer = setTimeout(function () {
      if (dirty) save();
    }, delay);
  }

  function save() {
    if (saving) {
      queued = true;
      return;
    }
    saving = true;
    dirty = false;
    setStatus('保存中…', 'var(--muted)');

    fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().catch(function () {
        return { code: res.status === 200 ? 0 : res.status, message: '保存失败' };
      });
    }).then(function (data) {
      if (data.code === 0) {
        var now = new Date();
        var time = ('0' + now.getHours()).slice(-2) + ':' + ('0' + now.getMinutes()).slice(-2);
        setStatus('已自动保存 · ' + time, '#2a8f45');
        if (window.toast) window.toast('设置已保存');
      } else {
        dirty = true;
        setStatus('保存失败', 'var(--danger)');
        if (window.toast) window.toast(data.message || '保存失败');
      }
    }).catch(function () {
      dirty = true;
      setStatus('保存失败', 'var(--danger)');
      if (window.toast) window.toast('保存失败，请检查网络');
    }).finally(function () {
      saving = false;
      if (queued) {
        queued = false;
        save();
      }
    });
  }

  // 文本类：输入停顿后保存
  form.addEventListener('input', function (e) {
    var el = e.target;
    if (!el.name || el.name === '_token') return;
    if (el.type === 'password') return;
    dirty = true;
    schedule(700);
  });

  // 开关 / 下拉：立即保存
  form.addEventListener('change', function (e) {
    var el = e.target;
    if (!el.name || el.name === '_token') return;
    dirty = true;
    if (el.tagName === 'SELECT' || el.type === 'checkbox' || el.type === 'radio' || el.type === 'password') {
      clearTimeout(timer);
      save();
    } else {
      schedule(300);
    }
  });

  // 回车提交也走自动保存
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    dirty = true;
    clearTimeout(timer);
    save();
  });

  // 有未保存改动时离开页面提醒
  window.addEventListener('beforeunload', function (e) {
    if (dirty || saving) {
      e.preventDefault();
      e.returnValue = '';
    }
  });
})();

/* 站点设置：分栏 Tab */
(function () {
  'use strict';

  var form = document.getElementById('setting-form');
  if (!form) return;

  var TABS = [
    { key: 'basic',   label: '基本', items: ['基本信息', '外观'] },
    { key: 'content', label: '内容', items: ['内容显示', '评论', '友情链接', '右侧边栏模块', '移动端底部导航'] },
    { key: 'user',    label: '用户', items: ['用户注册', 'QQ 登录', '微信登录', 'GitHub 登录'] },
    { key: 'notify',  label: '通知', items: ['邮件通知', '企业微信通知', '最近通知'] },
    { key: 'system',  label: '系统', items: ['SEO', '存储与备份', '程序更新'] }
  ];

  var sections = Array.prototype.slice.call(form.querySelectorAll('.panel-card'));
  var byTitle  = {};

  sections.forEach(function (section) {
    var head = section.querySelector('h3');
    if (head) byTitle[head.textContent.trim()] = section;
  });

  var navbar = document.createElement('nav');
  navbar.className = 'settings-tabs';
  navbar.setAttribute('role', 'tablist');

  var panels = {};

  TABS.forEach(function (tab) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'settings-tab';
    btn.textContent = tab.label;
    btn.dataset.tab = tab.key;
    btn.setAttribute('role', 'tab');
    navbar.appendChild(btn);

    var panel = document.createElement('section');
    panel.className = 'settings-tab-panel';
    panel.dataset.panel = tab.key;
    panel.hidden = true;

    tab.items.forEach(function (title) {
      if (byTitle[title]) {
        panel.appendChild(byTitle[title]);
      }
    });

    form.appendChild(panel);
    panels[tab.key] = panel;
  });

  // 未归类的卡片统一丢到「基本」，避免内容消失
  sections.forEach(function (section) {
    if (!section.closest('.settings-tab-panel')) {
      panels.basic.appendChild(section);
    }
  });

  // 原来的两栏容器已空，隐藏
  var legacy = form.querySelector('.grid-2');
  if (legacy) legacy.style.display = 'none';

  form.parentNode.insertBefore(navbar, form);

  function activate(key, persist) {
    if (!panels[key]) key = 'basic';

    Object.keys(panels).forEach(function (k) {
      panels[k].hidden = k !== key;
    });

    Array.prototype.forEach.call(navbar.children, function (btn) {
      var on = btn.dataset.tab === key;
      btn.classList.toggle('active', on);
      btn.setAttribute('aria-selected', on ? 'true' : 'false');
    });

    if (persist) {
      try { localStorage.setItem('settings.tab', key); } catch (e) {}
    }
  }

  navbar.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-tab]');
    if (!btn) return;
    activate(btn.dataset.tab, true);
  });

  var saved = '';
  try { saved = localStorage.getItem('settings.tab') || ''; } catch (e) {}

  activate(saved, false);
})();
