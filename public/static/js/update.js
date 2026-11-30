/* 站点设置 → 系统 → 程序更新：检查更新 / 一键升级 */
(function () {
  'use strict';

  var btn   = document.querySelector('[data-update-check]');
  var panel = document.getElementById('update-panel');
  if (!btn || !panel) return;

  var lastData = null;

  function toUrl(path) {
    return window.adminUrl ? window.adminUrl(path) : path;
  }

  function csrf() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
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

  function renderSteps(steps) {
    if (!steps || !steps.length) return '';
    return '<ul class="update-changelog">' + steps.map(function (s) {
      return '<li>' + esc(s) + '</li>';
    }).join('') + '</ul>';
  }

  function render(data) {
    lastData = data;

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

    // 无论是否已是最新，都展示这一版的详细信息
    html += '<div class="update-step">' +
      '<div class="between">' +
        '<strong>' + esc(data.repo || '') + '</strong>' +
        '<span class="tiny faint">' + esc(data.released_at || '') +
          (data.size ? ' · ' + sizeText(data.size) : '') + '</span>' +
      '</div>' +
      '<div class="tiny faint" style="margin-top:6px">当前版本 v' + esc(data.current) +
        ' · 仓库最新 v' + esc(data.latest) + '</div>' +
      (items ? '<div class="tiny faint" style="margin-top:8px">更新说明</div>' +
        '<ul class="update-changelog">' + items + '</ul>' : '') +
      '</div>';

    if (data.has_update) {
      if (data.blocked) {
        html += '<div class="alert alert-warn" style="margin-top:10px">当前版本 v' + esc(data.current) +
          ' 低于允许自动升级的最低版本 v' + esc(data.min_version) + '，请手动按顺序升级。</div>';
      } else if (data.can_update) {
        html += '<div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap">' +
          '<button class="btn btn-primary btn-sm" type="button" data-update-apply>立即升级到 v' + esc(data.latest) + '</button>' +
          (data.release_url ? '<a class="btn btn-ghost btn-sm" href="' + esc(data.release_url) + '" target="_blank" rel="noopener">手动下载</a>' : '') +
          '</div>';
        html += '<div class="form-hint" style="margin-top:8px">' +
          '升级过程：下载 → 校验 SHA256 → 备份数据库与代码 → 覆盖文件 → 执行增量 SQL → 清缓存；失败会自动回滚。</div>';
      } else {
        html += '<div class="form-hint" style="margin-top:10px">' +
          '这个版本没有提供自动升级包（缺 package/sha256），请到 Releases 手动下载覆盖。</div>';
      }
    } else {
      html += '<div class="form-hint" style="margin-top:10px">更新完成后再次检查，显示「已是最新版本」即表示更新成功。</div>';
    }

    panel.innerHTML = html;
  }

  function applyUpdate() {
    if (!lastData) return;

    var target = lastData.latest;
    var message = '确定升级到 v' + target + '？\n\n'
      + '升级期间请勿关闭页面，前台会短暂不可用。\n'
      + '升级前会自动备份数据库和代码，失败会自动回滚。';

    // 统一用站内弹窗，不使用浏览器原生 confirm
    var ask = window.uiConfirm
      ? window.uiConfirm(message, {
          title: '确认升级',
          okText: '开始升级',
          cancelText: '再想想',
          danger: false
        })
      : Promise.resolve(false);

    ask.then(function (ok) {
      if (ok) runUpgrade(target);
    });
  }

  function runUpgrade(target) {
    panel.innerHTML = '<div class="alert alert-warn">正在升级到 v' + esc(target) +
      '，请稍候（下载 + 备份可能需要 1～3 分钟）…</div>' +
      '<div class="form-hint" style="margin-top:8px">期间不要刷新或关闭本页面。</div>';

    fetch(toUrl('/admin/update/apply'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrf()
      }
    }).then(function (res) {
      return res.json();
    }).then(function (res) {
      if (!res) {
        panel.innerHTML = '<div class="alert alert-warn">升级请求没有返回结果，请到站点根目录确认状态。</div>';
        return;
      }

      if (res.code === 0) {
        panel.innerHTML = '<div class="alert alert-ok">' + esc(res.message) + '，页面即将刷新…</div>' +
          renderSteps(res.data && res.data.steps);
        setTimeout(function () { location.reload(); }, 1800);
        return;
      }

      var rollback = (res.data && res.data.rollback && res.data.rollback.message) || '';
      panel.innerHTML = '<div class="alert alert-warn">' + esc(res.message) + '</div>' +
        (rollback ? '<div class="form-hint" style="margin-top:6px">' + esc(rollback) + '</div>' : '') +
        renderSteps(res.data && res.data.steps);
    }).catch(function () {
      panel.innerHTML = '<div class="alert alert-warn">请求失败。若升级已开始，请到 runtime/backup 查看备份并检查站点是否正常。</div>';
    });
  }

  btn.addEventListener('click', function () {
    btn.disabled = true;
    panel.hidden = false;
    panel.innerHTML = '<div class="form-hint">正在检查…</div>';

    // fresh=1：跳过服务端 10 分钟缓存，直连仓库拿最新版本
    var url = toUrl('/admin/update/check');
    url += (url.indexOf('?') === -1 ? '?' : '&') + 'fresh=1&_=' + Date.now();

    fetch(url, {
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

  panel.addEventListener('click', function (e) {
    if (e.target.closest('[data-update-apply]')) {
      applyUpdate();
    }
  });
})();
