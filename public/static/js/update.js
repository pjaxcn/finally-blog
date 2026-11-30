/* 站点设置 → 系统 → 程序更新：检查更新 */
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

  function sizeText(bytes) {
    if (!bytes) return '';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(0) + ' KB';
    return (bytes / 1024 / 1024).toFixed(1) + ' MB';
  }

  function changelogList(list) {
    if (!list || !list.length) return '';

    var items = list.map(function (line) {
      return '<li>' + esc(line) + '</li>';
    }).join('');

    return '<ul class="update-changelog">' + items + '</ul>';
  }

  /* 仓库模式：只读 version.json，给出「已最新 / 有新版本」结论 */
  function renderGithub(data) {
    var html = '';

    if (!data.has_update) {
      html += '<div class="alert alert-ok">已是最新版本（v' + esc(data.current) + '），无需更新。</div>';
    } else {
      html += '<div class="alert alert-warn">发现新版本：v' + esc(data.latest) +
        '（当前 v' + esc(data.current) + '）</div>';
    }

    html += '<div class="update-step">' +
      '<div class="between">' +
        '<strong>' + esc(data.repo || '') + '</strong>' +
        '<span class="tiny faint">' + esc(data.released_at || '') + '</span>' +
      '</div>' +
      changelogList(data.changelog) +
      (data.notes ? '<div class="form-hint" style="margin-top:6px">' + esc(data.notes) + '</div>' : '') +
      '</div>';

    if (data.has_update) {
      html += '<div class="form-hint" style="margin-top:10px">' +
        '按「小版本逐个升级」：先升级到 v' + esc(data.latest) + '，再重新点「检查更新」确认已是最新，避免跨版本出错。' +
        '</div>';

      if (data.release_url) {
        html += '<div style="margin-top:10px">' +
          '<a class="btn btn-primary btn-sm" href="' + esc(data.release_url) + '" target="_blank" rel="noopener">前往下载安装包</a>' +
          '</div>';
      }
    } else {
      html += '<div class="form-hint" style="margin-top:10px">更新完成后再点一次「检查更新」，显示「已是最新版本」即表示更新成功。</div>';
    }

    panel.innerHTML = html;
  }

  /* 清单模式：展示逐个小版本的升级路径 */
  function renderManifest(data) {
    if (!data.has_update) {
      panel.innerHTML = '<div class="alert alert-ok">已是最新版本（v' + esc(data.current) + '），无需更新。</div>';
      return;
    }

    if (!data.steps || !data.steps.length) {
      panel.innerHTML = '<div class="alert alert-warn">发现新版本 v' + esc(data.latest) +
        '，但清单里缺少从 v' + esc(data.current) + ' 起步的中间版本，暂时无法逐步升级，请联系作者手动升级。</div>';
      return;
    }

    var html = '<div class="alert alert-warn">发现新版本：v' + esc(data.latest) +
      '（当前 v' + esc(data.current) + '），需要按顺序升级 ' + data.steps.length + ' 个版本。</div>';

    html += '<div class="update-steps">';

    data.steps.forEach(function (step, index) {
      html += '<div class="update-step">' +
        '<div class="between">' +
          '<strong>第 ' + (index + 1) + ' 步 · v' + esc(step.version) + '</strong>' +
          '<span class="tiny faint">' + esc(step.released_at || '') +
            (step.size ? ' · ' + sizeText(step.size) : '') +
          '</span>' +
        '</div>' +
        changelogList(step.changelog) +
        (step.notes ? '<div class="form-hint" style="margin-top:6px">' + esc(step.notes) + '</div>' : '') +
      '</div>';
    });

    html += '</div>';
    html += '<div class="form-hint" style="margin-top:10px">自动升级尚未开放：请按上面的顺序逐个版本手动覆盖，升级前先备份数据库与文件。</div>';

    panel.innerHTML = html;
  }

  function render(data) {
    if (data.source === 'github') {
      renderGithub(data);
      return;
    }

    renderManifest(data);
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
