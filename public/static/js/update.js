/* 站点设置 → 系统 → 程序更新：检查更新（仓库地址写死在程序里） */
(function () {
  'use strict';

  var btn   = document.querySelector('[data-update-check]');
  var panel = document.getElementById('update-panel');
  if (!btn || !panel) return;

  function toUrl(path) {
    return window.adminUrl ? window.adminUrl(path) : path;
  }

  function esc(text) {
    return String(text == null ? '' : text)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function render(data) {
    var html = '';

    if (!data.has_update) {
      html += '<div class="alert alert-ok">已是最新版本（v' + esc(data.current) + '），无需更新。</div>';
    } else {
      html += '<div class="alert alert-warn">发现新版本：v' + esc(data.latest) +
        '（当前 v' + esc(data.current) + '）</div>';
    }

    var items = (data.changelog || []).map(function (line) {
      return '<li>' + esc(line) + '</li>';
    }).join('');

    html += '<div class="update-step">' +
      '<div class="between">' +
        '<strong>' + esc(data.repo || '') + '</strong>' +
        '<span class="tiny faint">' + esc(data.released_at || '') + '</span>' +
      '</div>' +
      (items ? '<ul class="update-changelog">' + items + '</ul>' : '') +
      (data.notes ? '<div class="form-hint" style="margin-top:6px">' + esc(data.notes) + '</div>' : '') +
      '</div>';

    if (data.has_update) {
      html += '<div class="form-hint" style="margin-top:10px">' +
        '先升级到 v' + esc(data.latest) + '，再点一次「检查更新」确认已是最新，避免跨版本出错。</div>';

      if (data.release_url) {
        html += '<div style="margin-top:10px">' +
          '<a class="btn btn-primary btn-sm" href="' + esc(data.release_url) + '" target="_blank" rel="noopener">前往下载安装包</a>' +
          '</div>';
      }
    } else {
      html += '<div class="form-hint" style="margin-top:10px">更新完成后再次检查，显示「已是最新版本」即表示更新成功。</div>';
    }

    panel.innerHTML = html;
  }

  btn.addEventListener('click', function () {
    btn.disabled = true;
    panel.hidden = false;
    panel.innerHTML = '<div class="form-hint">正在检查…</div>';

    fetch(toUrl('/admin/update/check'), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (res) {
      return res.json();
    }).then(function (res) {
      btn.disabled = false;

      if (!res || res.code !== 0) {
        panel.innerHTML = '<div class="alert alert-warn">' + esc(res && res.message || '检查失败') + '</div>';
        return;
      }

      render(res.data || {});
    }).catch(function () {
      btn.disabled = false;
      panel.innerHTML = '<div class="alert alert-warn">网络请求失败，请稍后再试</div>';
    });
  });
})();
