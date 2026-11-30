/*!
 * Finally 博客 · 站点交互
 * 主题三态、抽屉、底部 tab、点赞收藏、发布笔记
 */
(function () {
  'use strict';

  var THEME_KEY = 'theme';

  // 链接方式：兼容模式下接口地址需要带 index.php?s=
  var urlModeMeta = document.querySelector('meta[name="url-mode"]');
  var URL_MODE = urlModeMeta ? urlModeMeta.content : 'rewrite';

  function apiUrl(path) {
    var compat = URL_MODE === 'compat' || window.__FORCE_COMPAT;
    return compat ? '/index.php?s=' + path : path;
  }

  window.apiUrl = apiUrl;

  /* 自动模式：PHP 探测不到时，由浏览器补一次探测，结果写 cookie 并刷新一次 */
  (function () {
    if (URL_MODE !== 'compat' || window.__FORCE_COMPAT) return;
    if (document.cookie.indexOf('pjax_rewrite=') !== -1) return;

    try {
      if (sessionStorage.getItem('pjax_rw_probe') === '1') return;
      sessionStorage.setItem('pjax_rw_probe', '1');
    } catch (e) {}

    fetch('/admin/login', { credentials: 'same-origin' })
      .then(function (res) {
        var type = (res.headers.get('content-type') || '').toLowerCase();
        var ok = res.ok && type.indexOf('html') !== -1;

        document.cookie = 'pjax_rewrite=' + (ok ? '1' : '0') + ';path=/;max-age=' + (ok ? 86400 : 600);

        if (ok) location.reload();
      })
      .catch(function () {
        document.cookie = 'pjax_rewrite=0;path=/;max-age=600';
      });
  })();

  function currentPath() {
    var s = new URLSearchParams(location.search).get('s');
    return s || location.pathname;
  }

  function systemDark() {
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
  }

  function applyTheme(mode) {
    var resolved = mode === 'auto' ? (systemDark() ? 'dark' : 'light') : mode;
    document.documentElement.setAttribute('data-theme', resolved);
    localStorage.setItem(THEME_KEY, mode);
    document.querySelectorAll('[data-theme-mode]').forEach(function (el) {
      el.classList.toggle('active', el.getAttribute('data-theme-mode') === mode);
    });
  }

  window.setTheme = applyTheme;
  window.toggleTheme = function () {
    var current = document.documentElement.getAttribute('data-theme');
    applyTheme(current === 'dark' ? 'light' : 'dark');
  };

  applyTheme(localStorage.getItem(THEME_KEY) || document.documentElement.getAttribute('data-theme-default') || 'auto');

  window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
    if ((localStorage.getItem(THEME_KEY) || 'auto') === 'auto') applyTheme('auto');
  });

  /* 抽屉 */
  function drawer(open) {
    var el = document.getElementById('site-drawer');
    var mask = document.getElementById('drawer-mask');
    if (!el || !mask) return;
    el.classList.toggle('open', open);
    mask.classList.toggle('open', open);
    document.body.style.overflow = open ? 'hidden' : '';
  }

  window.openDrawer = function () { drawer(true); };
  window.closeDrawer = function () { drawer(false); };

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-drawer-open]')) { e.preventDefault(); drawer(true); return; }
    if (e.target.closest('[data-drawer-close]') || e.target.id === 'drawer-mask') { drawer(false); return; }

    var themeBtn = e.target.closest('[data-theme-mode]');
    if (themeBtn) {
      e.preventDefault();
      applyTheme(themeBtn.getAttribute('data-theme-mode'));
      return;
    }

    var action = e.target.closest('[data-action]');
    if (action) {
      e.preventDefault();
      handleAction(action);
    }
  });

  function toast(message) {
    var el = document.createElement('div');
    el.textContent = message;
    el.style.cssText = 'position:fixed;left:50%;bottom:80px;transform:translateX(-50%);z-index:9999;' +
      'background:rgba(48,55,66,.92);color:#fff;font-size:13px;padding:9px 16px;border-radius:999px;' +
      'box-shadow:0 8px 24px rgba(0,0,0,.2);opacity:0;transition:.25s';
    document.body.appendChild(el);
    requestAnimationFrame(function () { el.style.opacity = '1'; });
    setTimeout(function () {
      el.style.opacity = '0';
      setTimeout(function () { el.remove(); }, 300);
    }, 1800);
  }
  window.toast = toast;

  function handleAction(el) {
    var action = el.getAttribute('data-action');
    var id = el.getAttribute('data-id');

    if (action === 'like' || action === 'favorite') {
      el.classList.add('is-bump');
      postJson('/api/' + action, { id: id }).then(function (data) {
        el.classList.remove('is-bump');
        if (!data) return;

        var active = action === 'like' ? !!data.liked : !!data.favored;
        el.classList.toggle('is-active', active);

        var label = el.querySelector('[data-label]');
        if (label) {
          label.textContent = action === 'like'
            ? (active ? '已赞' : '点赞')
            : (active ? '已收藏' : '收藏');
        }

        var countEl = el.querySelector('[data-count]');
        if (countEl && typeof data.count !== 'undefined') {
          countEl.textContent = data.count;
        }

        // 计数变化时再补一次轻微跳动
        el.classList.remove('is-bump');
        void el.offsetWidth;
        el.classList.add('is-bump');
        setTimeout(function () { el.classList.remove('is-bump'); }, 360);

        toast(data.message || '已更新');
      });
      return;
    }

    if (action === 'open-drawer') { drawer(true); return; }
    if (action === 'close-drawer') { drawer(false); return; }
  }

  function postJson(url, payload, retried) {
    return fetch(apiUrl(url), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
      },
      credentials: 'same-origin',
      body: JSON.stringify(payload || {})
    }).then(function (res) {
      if (res.status === 401) {
        toast('请先登录');
        setTimeout(function () {
          var back = currentPath();
          location.href = (URL_MODE === 'compat' ? '/index.php?s=/login&redirect=' : '/login?redirect=') + encodeURIComponent(back);
        }, 700);
        return null;
      }

      var type = (res.headers.get('content-type') || '').toLowerCase();
      if (type.indexOf('json') === -1) {
        // 返回的不是 JSON（通常是没配伪静态时的 404 HTML）
        throw new Error('not-json:' + res.status);
      }

      return res.json();
    }).catch(function () {
      // 兜底：本站没开伪静态时，自动改用 /index.php?s= 再试一次
      if (!retried && URL_MODE !== 'compat' && !window.__FORCE_COMPAT) {
        window.__FORCE_COMPAT = true;
        return postJson(url, payload, true);
      }

      toast('操作失败，请稍后重试');
      return null;
    });
  }
  window.postJson = postJson;

  /* 发布笔记：输入框自动撑高（委托，兼容 Pjax 换页） */
  function growEditor(box) {
    if (!box) return;
    box.style.height = 'auto';
    box.style.height = Math.max(62, box.scrollHeight) + 'px';
  }

  function growAllEditors() {
    document.querySelectorAll('.editor-box__input').forEach(growEditor);
  }

  document.addEventListener('input', function (e) {
    var box = e.target.closest('.editor-box__input');
    if (box) growEditor(box);
  });

  function publishNote(btn) {
    var wrap = btn.closest('.editor-box');
    var box  = (wrap || document).querySelector('.editor-box__input');

    if (!box || !box.value.trim()) {
      toast('写点什么再发布吧');
      return;
    }

    var allowEl = document.querySelector('.editor-box__allow input[name="allow_comment"]');
    var allow   = allowEl && !allowEl.checked ? 0 : 1;
    // 内联编辑模式：保存到原笔记
    if (window.__editingNoteId) {
      var editId = window.__editingNoteId;
      btn.disabled = true;
      postJson('/api/note/update', { id: editId, content: box.value.trim(), allow_comment: allow }).then(function (data) {
        btn.disabled = false;
        if (!data) return;
        if (data.code === 0) {
          window.__editingNoteId = null;
          toast('已保存');
          history.replaceState(null, '', location.pathname);
          location.reload();
        } else {
          toast(data.message || '保存失败');
        }
      });
      return;
    }

    btn.disabled = true;
    postJson('/api/note', { content: box.value.trim(), allow_comment: allow }).then(function (data) {
      btn.disabled = false;
      if (!data) return;
      if (data.code === 0) {
        box.value = '';
        toast('已发布');
        location.reload();
      } else {
        toast(data.message || '发布失败');
      }
    });
  }

  /* 发布按钮（委托） */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-action="publish-note"]');
    if (!btn) return;
    e.preventDefault();
    publishNote(btn);
  });

  /* Ctrl / Cmd + Enter 快捷发布 */
  document.addEventListener('keydown', function (e) {
    if (!(e.ctrlKey || e.metaKey) || e.key !== 'Enter') return;

    var box = e.target.closest('.editor-box__input');
    if (!box) return;

    var wrap = box.closest('.editor-box');
    var btn  = wrap ? wrap.querySelector('[data-action="publish-note"]') : null;
    if (!btn) return;

    e.preventDefault();
    publishNote(btn);
  });

  document.addEventListener('pjax:complete', growAllEditors);
  growAllEditors();

  /* 评论表单 */
  document.addEventListener('submit', function (e) {
    var form = e.target;

    if (form.id === 'comment-form') {
      e.preventDefault();
      var data = Object.fromEntries(new FormData(form).entries());
      postJson('/api/comment', data).then(function (res) {
        if (!res) return;
        if (res.code === 0) {
          toast(res.message);
          var box = form.querySelector('textarea[name="content"]');
          if (box) box.value = '';
          setTimeout(function () { location.reload(); }, 900);
        } else {
          toast(res.message || '评论失败');
        }
      });
      return;
    }

    if (form.id === 'link-form') {
      e.preventDefault();
      var payload = Object.fromEntries(new FormData(form).entries());
      postJson('/api/link-apply', payload).then(function (res) {
        if (!res) return;
        toast(res.message || '已提交');
        if (res.code === 0) form.reset();
      });
    }
  });

  /* 注册：发送邮箱验证码 */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-send-code]');
    if (!btn) return;

    var form = btn.closest('form');
    var emailInput = form ? form.querySelector('input[name="email"]') : null;
    var email = emailInput ? emailInput.value.trim() : '';

    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) {
      toast('请先填写正确的邮箱');
      return;
    }
    if (btn.dataset.cooling === '1') return;

    btn.disabled = true;
    var endpoint = btn.dataset.purpose === 'reset' ? '/api/password-code' : '/api/email-code';
    postJson(endpoint, { email: email }).then(function (data) {
      if (!data) {
        btn.disabled = false;
        return;
      }
      if (data.code === 0) {
        toast(data.message || '验证码已发送');
        countdown(btn, 60);
      } else {
        btn.disabled = false;
        toast(data.message || '发送失败');
      }
    });
  });

  function countdown(btn, seconds) {
    var left = seconds;
    var label = btn.textContent;
    btn.dataset.cooling = '1';
    btn.textContent = left + ' 秒后重发';
    var timer = setInterval(function () {
      left--;
      if (left <= 0) {
        clearInterval(timer);
        btn.textContent = label;
        btn.disabled = false;
        btn.dataset.cooling = '';
        return;
      }
      btn.textContent = left + ' 秒后重发';
    }, 1000);
  }

  /* 底部 tab 与抽屉导航高亮（Pjax 后同步） */
  function syncTabs() {
    var path = currentPath();
    document.querySelectorAll('[data-nav]').forEach(function (el) {
      var target = el.getAttribute('data-nav');
      var hit = target === '/' ? path === '/' : path.indexOf(target) === 0;
      el.classList.toggle('active', hit);
    });
  }
  syncTabs();
  document.addEventListener('pjax:complete', syncTabs);

  /* 移动端搜索：先展开输入框再输入 */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.search__btn');
    if (!btn) return;

    var form = btn.closest('form.search');
    if (!form) return;

    var input = form.querySelector('input[name=\"q\"]');
    var mobile = window.matchMedia('(max-width: 860px)').matches;

    if (mobile && !form.classList.contains('is-open')) {
      e.preventDefault();
      form.classList.add('is-open');
      if (input) input.focus();
      return;
    }
    if (input && !input.value.trim()) {
      e.preventDefault();
      form.classList.add('is-open');
      if (input) input.focus();
    }
  });

  document.addEventListener('click', function (e) {
    if (e.target.closest('.search')) return;
    document.querySelectorAll('.search.is-open').forEach(function (form) {
      form.classList.remove('is-open');
    });
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    document.querySelectorAll('.search.is-open').forEach(function (form) {
      form.classList.remove('is-open');
    });
  });
})();
/* 发布框：工具栏插入图片（事件委托，兼容 Pjax） */
(function () {
  'use strict';

  var modeMeta = document.querySelector('meta[name="url-mode"]');
  var URL_MODE = modeMeta ? modeMeta.content : 'rewrite';

  function apiUrl(path) {
    return URL_MODE === 'compat' ? '/index.php?s=' + path : path;
  }

  function token() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
  }

  function insertAtCursor(box, text) {
    var start = typeof box.selectionStart === 'number' ? box.selectionStart : box.value.length;
    var end   = typeof box.selectionEnd === 'number' ? box.selectionEnd : box.value.length;
    var value = box.value;

    box.value = value.slice(0, start) + text + value.slice(end);
    var pos = start + text.length;
    box.selectionStart = box.selectionEnd = pos;
    box.dispatchEvent(new Event('input', { bubbles: true }));
    box.focus();
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-editor-image]');
    if (!btn) return;

    e.preventDefault();

    var wrap = btn.closest('.editor-box');
    var box  = wrap ? wrap.querySelector('.editor-box__input') : null;
    if (!box) return;

    var picker = document.createElement('input');
    picker.type = 'file';
    picker.accept = 'image/*';

    picker.addEventListener('change', function () {
      var file = picker.files && picker.files[0];
      if (!file) return;

      var form = new FormData();
      form.append('file', file);

      btn.disabled = true;
      if (window.toast) window.toast('图片上传中…');

      fetch(apiUrl('/api/upload'), {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': token()
        },
        credentials: 'same-origin',
        body: form
      }).then(function (res) {
        return res.json();
      }).then(function (data) {
        btn.disabled = false;
        if (data && data.code === 0 && data.data && data.data.url) {
          insertAtCursor(box, '\n![](' + data.data.url + ')\n');
          if (window.toast) window.toast('图片已插入');
        } else {
          if (window.toast) window.toast((data && data.message) || '上传失败');
        }
      }).catch(function () {
        btn.disabled = false;
        if (window.toast) window.toast('上传失败，请重试');
      });
    });

    picker.click();
  });
})();

/* 发布框：工具栏插入话题 / 链接（事件委托） */
(function () {
  'use strict';

  function insertText(box, text, selectOffset, selectLength) {
    var start = typeof box.selectionStart === 'number' ? box.selectionStart : box.value.length;
    var end   = typeof box.selectionEnd === 'number' ? box.selectionEnd : box.value.length;
    var value = box.value;

    box.value = value.slice(0, start) + text + value.slice(end);

    var caret = start + (selectOffset || 0);
    box.selectionStart = caret;
    box.selectionEnd = caret + (selectLength || 0);

    box.dispatchEvent(new Event('input', { bubbles: true }));
    box.focus();
  }

  document.addEventListener('click', function (e) {
    var topicBtn = e.target.closest('[data-editor-topic]');
    var linkBtn  = e.target.closest('[data-editor-link]');
    if (!topicBtn && !linkBtn) return;

    e.preventDefault();

    var wrap = (topicBtn || linkBtn).closest('.editor-box');
    var box  = wrap ? wrap.querySelector('.editor-box__input') : null;
    if (!box) return;

    if (topicBtn) {
      insertText(box, '#', 1, 0);
      return;
    }

    // 链接：有选中文字就作为链接文字，否则插入占位并选中文字部分便于替换
    var start    = typeof box.selectionStart === 'number' ? box.selectionStart : box.value.length;
    var end      = typeof box.selectionEnd === 'number' ? box.selectionEnd : box.value.length;
    var selected = box.value.slice(start, end);
    var label    = selected || '链接文字';
    var text     = '[' + label + '](https://)';

    insertText(box, text, 0, 0);

    if (selected) {
      // 选中 https:// 部分，直接粘贴地址即可覆盖
      var urlStart = start + 1 + label.length + 2;
      box.selectionStart = urlStart;
      box.selectionEnd = urlStart + 8;
    } else {
      // 选中「链接文字」，方便直接输入
      var labelStart = start + 1;
      box.selectionStart = labelStart;
      box.selectionEnd = labelStart + label.length;
    }
  });
})();

/* 发布框：emoji 选择面板 */
(function () {
  'use strict';

  var EMOJIS = [
    '😀', '😁', '😂', '🤣', '😊', '😍', '🥰', '😘', '😜', '🤪',
    '😎', '🤩', '🥳', '😏', '😒', '😞', '😔', '😟', '😕', '🙁',
    '😣', '😖', '😫', '😩', '🥺', '😢', '😭', '😤', '😠', '😡',
    '🤯', '😳', '🥵', '🥶', '😱', '😨', '😰', '😥', '😓', '🤗',
    '🤔', '🤭', '🤫', '😶', '😐', '😑', '😬', '🙄', '😯', '😮',
    '😲', '🥱', '😴', '🤤', '😪', '😵', '🤐', '🤢', '🤮', '🤧',
    '😷', '🤒', '🤕', '👍', '👎', '👏', '🙏', '🤝', '💪', '👋',
    '✌️', '🤞', '🤟', '☝️', '👀', '🧠', '💡', '🔥', '✨', '⭐️',
    '🎉', '🎊', '💯', '❤️', '🧡', '💛', '💚', '💙', '💜', '🖤',
    '💔', '💕', '💞', '💓', '💗', '💖', '☕️', '🍺', '🍰', '🎂',
    '🌸', '🌿', '🌞', '🌙', '⛅️', '🌈', '❄️', '⚡️', '🍀', '🌊',
    '🐶', '🐱', '🐼', '🐰', '🦊', '🐻', '🐨', '🐯', '🦁', '🐸',
    '🐵', '🐔', '🐧', '🐦', '🦄', '🐝', '🦋', '🐬', '🐳', '🐢',
    '🍎', '🍉', '🍇', '🍓', '🍑', '🍋', '🍌', '🥑', '🍜', '🍚'
  ];

  var panel = null;
  var currentBox = null;

  function insert(box, text) {
    var start = typeof box.selectionStart === 'number' ? box.selectionStart : box.value.length;
    var end   = typeof box.selectionEnd === 'number' ? box.selectionEnd : box.value.length;
    var value = box.value;

    box.value = value.slice(0, start) + text + value.slice(end);

    var pos = start + text.length;
    box.selectionStart = box.selectionEnd = pos;

    box.dispatchEvent(new Event('input', { bubbles: true }));
    box.focus();
  }

  function close() {
    if (panel) panel.hidden = true;
  }

  function build() {
    var el = document.createElement('div');
    el.className = 'emoji-pop';
    el.hidden = true;

    EMOJIS.forEach(function (ch) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'emoji-pop__item';
      btn.textContent = ch;
      btn.setAttribute('aria-label', ch);

      btn.addEventListener('click', function (e) {
        e.preventDefault();
        if (currentBox) insert(currentBox, ch);
      });

      el.appendChild(btn);
    });

    return el;
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-editor-emoji]');
    if (!btn) return;

    e.preventDefault();

    var wrap = btn.closest('.editor-box');
    var box  = wrap ? wrap.querySelector('.editor-box__input') : null;
    if (!wrap || !box) return;

    if (!panel) panel = build();
    if (panel.parentNode !== wrap) wrap.appendChild(panel);

    currentBox = box;
    panel.hidden = !panel.hidden;

    if (!panel.hidden) {
      panel.scrollTop = 0;
      box.focus();
    }
  });

  /* 点面板外面 / 按 Esc 收起 */
  document.addEventListener('click', function (e) {
    if (!panel || panel.hidden) return;
    if (e.target.closest('.emoji-pop') || e.target.closest('[data-editor-emoji]')) return;
    close();
  }, true);

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') close();
  });
})();

/* 卡片「更多」菜单：编辑 / 删除自己的内容 */
(function () {
  'use strict';

  function closeMenus(except) {
    document.querySelectorAll('[data-card-more]').forEach(function (wrap) {
      if (wrap === except) return;
      var menu = wrap.querySelector('.card-more__menu');
      var btn  = wrap.querySelector('.note-more');
      if (menu) menu.hidden = true;
      if (btn) btn.setAttribute('aria-expanded', 'false');
    });
  }

  document.addEventListener('click', function (e) {
    // 打开 / 关闭菜单
    var trigger = e.target.closest('[data-card-more] .note-more');
    if (trigger) {
      e.preventDefault();
      var wrap = trigger.closest('[data-card-more]');
      var menu = wrap.querySelector('.card-more__menu');
      var willOpen = menu.hidden;

      closeMenus(wrap);
      menu.hidden = !willOpen;
      trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      return;
    }

    // 无编辑权限
    if (e.target.closest('[data-no-permission]')) {
      e.preventDefault();
      if (window.toast) window.toast('暂无编辑权限，请联系管理员');
      return;
    }

    // 删除
    var delBtn = e.target.closest('[data-delete-content]');
    if (delBtn) {
      e.preventDefault();
      removeContent(delBtn);
      return;
    }

    // 点空白处收起
    if (!e.target.closest('[data-card-more]')) closeMenus(null);
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeMenus(null);
  });

  document.addEventListener('pjax:complete', function () {
    closeMenus(null);
  });

  function removeContent(btn) {
    var id = btn.getAttribute('data-delete-content');
    if (!id) return;

    var run = function () {
      window.postJson('/api/content-delete', { id: id }).then(function (res) {
        if (!res) return;
        if (res.code === 0) {
          var card = btn.closest('.note-card');
          if (card) {
            card.classList.add('is-removing');
            setTimeout(function () { card.remove(); }, 220);
          }
          if (window.toast) window.toast(res.message || '已删除');
        } else if (window.toast) {
          window.toast(res.message || '删除失败');
        }
      });
    };

    if (window.uiConfirm) {
      window.uiConfirm('删除后将移入后台回收站，确定删除这条内容吗？', {
        title: '删除内容',
        danger: true,
        okText: '删除'
      }).then(function (ok) {
        if (ok) run();
      });
    } else {
      run();
    }
  }
})();

/* 笔记内联编辑：把内容填进首页发布框，不跳转 */
(function () {
  'use strict';

  function getBox() {
    return document.querySelector('.editor-box');
  }

  function getArea() {
    return document.querySelector('.editor-box__input');
  }

  function getBtn() {
    return document.querySelector('[data-action="publish-note"]');
  }

  function showCancel(show) {
    var btn = getBtn();
    if (!btn || !btn.parentNode) return;

    var bar = btn.parentNode;
    var cancel = bar.querySelector('[data-edit-cancel]');

    if (show) {
      if (!cancel) {
        cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'btn btn-sm btn-ghost';
        cancel.textContent = '取消';
        cancel.setAttribute('data-edit-cancel', '1');
        cancel.addEventListener('click', function () {
          exitEdit(true);
        });
        bar.insertBefore(cancel, btn);
      }
      cancel.hidden = false;
      cancel.style.display = '';
    } else if (cancel) {
      cancel.hidden = true;
      cancel.style.display = 'none';
    }
  }

  function exitEdit(clear) {
    window.__editingNoteId = null;

    var btn = getBtn();
    if (btn) btn.textContent = '发布';

    var wrap = getBox();
    if (wrap) wrap.classList.remove('is-editing');

    if (clear) {
      var toggle = document.querySelector('.editor-box__allow input[name="allow_comment"]');
      if (toggle) toggle.checked = true;

      var ta = getArea();
      if (ta) {
        ta.value = '';
        ta.style.height = '';
      }
    }

    showCancel(false);
  }

  function applyEdit(id, content, allowComment) {
    var ta = getArea();
    if (!ta) return;

    ta.value = content;
    ta.dispatchEvent(new Event('input', { bubbles: true }));

    window.__editingNoteId = id;

    var toggle = document.querySelector('.editor-box__allow input[name="allow_comment"]');
    if (toggle) toggle.checked = allowComment !== 0;

    var btn = getBtn();
    if (btn) btn.textContent = '保存修改';

    var wrap = getBox();
    if (wrap) wrap.classList.add('is-editing');

    showCancel(true);
    ta.focus();

    var top = ta.getBoundingClientRect().top + window.scrollY - 120;
    window.scrollTo({ top: top, behavior: 'smooth' });
  }

  function load(id) {
    window.postJson('/api/note-get', { id: id }).then(function (res) {
      if (!res) return;
      if (res.code === 0) {
        applyEdit(res.data.id, res.data.content, res.data.allow_comment);
      } else if (window.toast) {
        window.toast(res.message || '读取失败');
      }
    });
  }

  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-edit-note]');
    if (!el) return;

    e.preventDefault();

    document.querySelectorAll('.card-more__menu').forEach(function (menu) {
      menu.hidden = true;
    });

    // 不在首页（没有发布框）时，带参数跳到首页自动填入
    if (!getBox()) {
      location.href = (URL_MODE === 'compat' ? '/index.php?s=/&edit=' : '/?edit=') + encodeURIComponent(el.getAttribute('data-edit-note'));
      return;
    }

    load(el.getAttribute('data-edit-note'));
  });

  function maybeAutoEdit() {
    var id = new URLSearchParams(location.search).get('edit');
    if (!id || !getBox() || window.__editingNoteId) return;
    load(id);
  }

  document.addEventListener('pjax:complete', maybeAutoEdit);
  maybeAutoEdit();
})();

/* 评论：点击「回复」带入父级评论 */
(function () {
  'use strict';

  function getForm() {
    return document.getElementById('comment-form');
  }

  function getArea() {
    var form = getForm();
    return form ? form.querySelector('textarea[name="content"]') : null;
  }

  function setHint(show, name) {
    var hint = document.getElementById('reply-hint');
    if (hint) {
      hint.hidden = !show;
      var target = hint.querySelector('[data-reply-target]');
      if (target) target.textContent = '@' + (name || '');
    }
  }

  function resetReply(removePrefix) {
    var form = getForm();
    if (form) {
      var parent = form.querySelector('#comment-parent');
      if (parent) parent.value = '0';
    }

    setHint(false);

    if (removePrefix) {
      var box = getArea();
      if (box) {
        var matched = box.value.match(/^@[^\s]+\s/);
        if (matched) box.value = box.value.slice(matched[0].length);
      }
    }
  }

  document.addEventListener('click', function (e) {
    var replyBtn = e.target.closest('[data-reply]');
    if (replyBtn) {
      e.preventDefault();

      var form = getForm();
      if (!form) return;

      var id   = replyBtn.getAttribute('data-reply');
      var name = replyBtn.getAttribute('data-reply-name') || '';

      var parent = form.querySelector('#comment-parent');
      if (parent) parent.value = id;

      setHint(true, name);

      var box = getArea();
      if (box) {
        var prefix = '@' + name + ' ';
        if (box.value.indexOf(prefix) !== 0) {
          box.value = prefix + box.value;
        }
        box.focus();

        var top = box.getBoundingClientRect().top + window.scrollY - 140;
        window.scrollTo({ top: top, behavior: 'smooth' });
      }

      return;
    }

    if (e.target.closest('[data-reply-cancel]')) {
      e.preventDefault();
      resetReply(true);
    }
  });
})();

/* 移动端抽屉：点击任意链接后自动收起 */
(function () {
  'use strict';

  document.addEventListener('click', function (e) {
    var link = e.target.closest('#site-drawer a[href]');
    if (!link) return;

    var href = link.getAttribute('href') || '';
    if (href === '' || href === '#' || href.indexOf('javascript:') === 0) return;

    if (window.closeDrawer) window.closeDrawer();
  });
})();

/* 登录 / 注册弹窗 */
(function () {
  'use strict';

  var modal = document.getElementById('auth-modal');
  if (!modal) return;

  var loginForm = document.getElementById('auth-login-form');
  var registerForm = document.getElementById('auth-register-form');
  var resetForm = document.getElementById('auth-reset-form');

  /* 记住登录信息：勾选后把账号存在本地，下次打开自动填充 */
  var REMEMBER_KEY = 'pjax_login_account';

  if (loginForm) {
    var rememberInput = loginForm.querySelector('input[name="remember"]');
    var accountInput = loginForm.querySelector('input[name="account"]');

    try {
      var savedAccount = localStorage.getItem(REMEMBER_KEY);
      if (savedAccount && accountInput) {
        accountInput.value = savedAccount;
        if (rememberInput) rememberInput.checked = true;
      }
    } catch (err) {}

    if (accountInput) {
      loginForm.addEventListener('submit', function () {
        try {
          if (rememberInput && rememberInput.checked) {
            localStorage.setItem(REMEMBER_KEY, accountInput.value.trim());
          } else {
            localStorage.removeItem(REMEMBER_KEY);
          }
        } catch (err) {}
      });
    }
  }

  function switchTab(tab) {
    modal.querySelectorAll('.auth-tab').forEach(function (btn) {
      btn.classList.toggle('active', btn.getAttribute('data-auth-tab') === tab);
    });
    if (loginForm) loginForm.hidden = tab !== 'login';
    if (registerForm) registerForm.hidden = tab !== 'register';
    if (resetForm) resetForm.hidden = tab !== 'reset';
  }

  function openAuth(tab) {
    if (tab === 'register' && !registerForm) tab = 'login';
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    switchTab(tab || 'login');

    setTimeout(function () {
      var panel = tab === 'register' ? registerForm : loginForm;
      var first = panel ? panel.querySelector('input') : null;
      if (first) first.focus();
    }, 60);
  }

  function closeAuth() {
    modal.hidden = true;
    document.body.style.overflow = '';
  }
  window.openAuth = openAuth;
  window.closeAuth = closeAuth;
  window.__authAfterLogin = afterAuth;

  /* QQ 登录：弹窗授权，回调页 postMessage 通知父窗口 */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-qq-login]');
    if (!btn) return;

    e.preventDefault();

    var win = window.open('/qq/login?popup=1', 'qq_login', 'width=520,height=640,menubar=no,toolbar=no');
    if (!win) location.href = '/qq/login';
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-qq-bind]');
    if (!btn) return;

    e.preventDefault();

    var win = window.open('/qq/bind?popup=1', 'qq_bind', 'width=520,height=640,menubar=no,toolbar=no');
    if (!win) location.href = '/qq/bind';
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-github-login]');
    if (!btn) return;

    e.preventDefault();

    var win = window.open('/github/login?popup=1', 'github_login', 'width=520,height=680,menubar=no,toolbar=no');
    if (!win) location.href = '/github/login';
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-github-bind]');
    if (!btn) return;

    e.preventDefault();

    var win = window.open('/github/bind?popup=1', 'github_bind', 'width=520,height=680,menubar=no,toolbar=no');
    if (!win) location.href = '/github/bind';
  });

  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data) return;

    if (e.data.type === 'qq-auth-success') {
      if (window.__authAfterLogin) window.__authAfterLogin(e.data.user || {});
    } else if (e.data.type === 'qq-bind-success') {
      if (window.toast) window.toast('QQ 绑定成功');
      if (window.pjaxLoad) window.pjaxLoad(location.pathname + location.search, false);
    } else if (e.data.type === 'qq-auth-error') {
      if (window.toast) window.toast(e.data.message || 'QQ 登录失败');
    } else if (e.data.type === 'wechat-auth-success') {
      if (window.__authAfterLogin) window.__authAfterLogin(e.data.user || {});
    } else if (e.data.type === 'wechat-bind-success') {
      if (window.toast) window.toast('微信绑定成功');
      if (window.pjaxLoad) window.pjaxLoad(location.pathname + location.search, false);
    } else if (e.data.type === 'wechat-auth-error') {
      if (window.toast) window.toast(e.data.message || '微信登录失败');
    } else if (e.data.type === 'github-auth-success') {
      if (window.__authAfterLogin) window.__authAfterLogin(e.data.user || {});
    } else if (e.data.type === 'github-bind-success') {
      if (window.toast) window.toast('GitHub 绑定成功');
      if (window.pjaxLoad) window.pjaxLoad(location.pathname + location.search, false);
    } else if (e.data.type === 'github-auth-error') {
      if (window.toast) window.toast(e.data.message || 'GitHub 登录失败');
    }
  });

  document.addEventListener('click', function (e) {
    var opener = e.target.closest('[data-auth-open]');
    if (opener) {
      e.preventDefault();
      openAuth(opener.getAttribute('data-auth-open'));
      return;
    }

    var tab = e.target.closest('[data-auth-tab]');
    if (tab && modal.contains(tab)) {
      e.preventDefault();
      switchTab(tab.getAttribute('data-auth-tab'));
      return;
    }

    if (e.target.closest('[data-auth-close]')) {
      e.preventDefault();
      closeAuth();
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) closeAuth();
  });

  function submitAuth(url, form) {
    var data = Object.fromEntries(new FormData(form).entries());
    var btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;

    window.postJson(url, data).then(function (res) {
      if (btn) btn.disabled = false;
      if (!res) return;

      if (res.code === 0) {
        afterAuth(res.data || {});
      } else if (window.toast) {
        window.toast(res.message || '操作失败');
      }
    });
  }

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form.id === 'auth-login-form') {
      e.preventDefault();
      submitAuth('/api/login', form);
      return;
    }
    if (form.id === 'auth-register-form') {
      e.preventDefault();
      submitAuth('/api/register', form);
      return;
    }
    if (form.id === 'auth-reset-form') {
      e.preventDefault();
      submitReset(form);
    }
  });

  function submitReset(form) {
    var data = Object.fromEntries(new FormData(form).entries());
    var btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;

    window.postJson('/api/password-reset', data).then(function (res) {
      if (btn) btn.disabled = false;
      if (!res) return;

      if (res.code === 0) {
        if (window.toast) window.toast(res.message || '密码已重置');
        var account = loginForm ? loginForm.querySelector('input[name="account"]') : null;
        if (account) account.value = data.email || '';
        form.reset();
        switchTab('login');
      } else if (window.toast) {
        window.toast(res.message || '重置失败');
      }
    });
  }

  function afterAuth(user) {
    closeAuth();

    if (window.toast) window.toast('登录成功，欢迎 ' + (user.nickname || ''));

    updateHeader(user);
    updateDrawer();
    updateAdminFab(user);
    pjaxRefresh();
  }

  /* 登录后补上右下角「进入后台」悬浮按钮（Pjax 只换容器，不会重渲染页脚） */
  function updateAdminFab(user) {
    var fab = document.querySelector('.fab');
    if (!fab) return;

    var existing = fab.querySelector('.fab__admin');
    var allowed = !!(user && (user.can_admin === true || user.can_admin === 1));

    if (!allowed) {
      if (existing) existing.remove();
      return;
    }

    if (existing) return;

    var link = document.createElement('a');
    link.className = 'icon-btn fab__admin';
    link.href = window.apiUrl ? window.apiUrl('/admin') : '/admin';
    link.target = '_blank';
    link.rel = 'noopener';
    link.title = '进入后台';
    link.setAttribute('aria-label', '进入后台');
    link.innerHTML = '<svg class="icon icon-sm"><use href="/static/icons.svg#i-grid"/></svg>';

    fab.insertBefore(link, fab.firstChild);
  }

  function updateHeader(user) {
    var old = document.querySelector('.site-header .header-user');
    if (!old) return;

    var link = document.createElement('a');
    link.className = 'header-user header-user--avatar';
    link.href = user.url || '/me';
    link.title = (user.nickname || '') + ' · 个人中心';
    link.setAttribute('aria-label', '个人中心');

    var avatar = document.createElement('span');
    avatar.className = 'header-user__avatar';

    if (user.avatar) {
      var img = document.createElement('img');
      img.src = user.avatar;
      img.alt = user.nickname || '';
      avatar.appendChild(img);
    } else {
      avatar.textContent = user.initial || '';
    }

    link.appendChild(avatar);
    old.parentNode.replaceChild(link, old);
  }

  function updateDrawer() {
    var drawer = document.getElementById('site-drawer');
    var btn = drawer ? drawer.querySelector('.btn-block') : null;
    if (!btn) return;

    var link = document.createElement('a');
    link.className = 'btn btn-primary btn-block';
    link.href = '/me';
    link.textContent = '进入个人中心';
    btn.parentNode.replaceChild(link, btn);
  }

  function pjaxRefresh() {
    var url = new URL(location.href);
    url.searchParams.delete('auth');

    var target = url.pathname + url.search;

    // 优先用 Pjax 重新渲染当前页（不整页刷新）
    if (typeof window.pjaxLoad === 'function') {
      if (target !== location.pathname + location.search) {
        history.replaceState({ pjax: true }, '', target);
      }
      window.pjaxLoad(target, false);
      return;
    }

    location.href = target;
  }

  // 从 /login、/register 跳转过来时自动打开
  var auth = new URLSearchParams(location.search).get('auth');
  if (auth) openAuth(auth === 'register' ? 'register' : 'login');
})();

/* 登录 / 注册 / 重置弹窗：输入框内回车直接提交 */
(function () {
  'use strict';

  var modal = document.getElementById('auth-modal');
  if (!modal) return;

  modal.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || e.shiftKey || e.ctrlKey || e.metaKey || e.altKey) return;

    var target = e.target;
    if (!target || target.tagName !== 'INPUT') return;

    var form = target.closest('.auth-form');
    if (!form) return;

    e.preventDefault();

    if (typeof form.requestSubmit === 'function') {
      form.requestSubmit();
    } else {
      form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    }
  });
})();

/* 成功提示：显示 2 秒后自动淡出 */
(function () {
  'use strict';

  function autoHide() {
    document.querySelectorAll('.alert-ok').forEach(function (el) {
      if (el.getAttribute('data-autohide') === '1') return;

      el.setAttribute('data-autohide', '1');
      el.style.transition = 'opacity .3s ease, transform .3s ease';

      setTimeout(function () {
        el.style.opacity = '0';
        el.style.transform = 'translateY(-4px)';

        setTimeout(function () {
          if (el.parentNode) el.parentNode.removeChild(el);
        }, 320);
      }, 2000);
    });
  }

  autoHide();
  document.addEventListener('pjax:complete', autoHide);
})();
/* 目录锚点：点击平滑滚动，并避开吸顶导航 */
(function () {
  'use strict';

  /* 目标位置 = 头部高度 + 布局上内边距，正好和两侧侧边栏的吸顶位置对齐 */
  function headerOffset() {
    var header = document.querySelector('.site-header');
    var layout = document.querySelector('.layout');
    var h   = header ? header.offsetHeight : 64;
    var pad = layout ? (parseFloat(getComputedStyle(layout).paddingTop) || 0) : 8;
    return h + pad;
  }

  document.addEventListener('click', function (e) {
    var link = e.target.closest('.toc a[href^="#"]');
    if (!link) return;

    var id = (link.getAttribute('href') || '').slice(1);
    var target = id ? document.getElementById(id) : null;
    if (!target) return;

    e.preventDefault();

    var top = target.getBoundingClientRect().top + window.scrollY - headerOffset();
    window.scrollTo({ top: top > 0 ? top : 0, behavior: 'smooth' });

    document.querySelectorAll('.toc a').forEach(function (a) { a.classList.remove('active'); });
    link.classList.add('active');

    if (history.replaceState) {
      history.replaceState(null, '', '#' + id);
    }
  });
})();
