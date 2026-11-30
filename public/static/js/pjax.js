/*!
 * Finally 博客 · Pjax 无刷新导航
 * 特性：进度条、局部替换、标题同步、脚本重执行、前进后退、失败降级
 */
(function () {
  'use strict';

  var container = document.getElementById('pjax-container');
  if (!container) return;

  var bar = document.createElement('div');
  bar.id = 'pjax-progress';
  document.body.appendChild(bar);

  var timer = null;
  var running = false;

  function start() {
    if (running) return;
    running = true;
    clearTimeout(timer);
    bar.classList.remove('done');
    bar.style.opacity = '1';
    bar.style.width = '8%';
    setTimeout(function () { if (running) bar.style.width = '62%'; }, 120);
    document.body.classList.add('pjax-loading');
  }

  function done() {
    running = false;
    bar.style.width = '100%';
    setTimeout(function () {
      bar.classList.add('done');
      bar.style.width = '0';
      document.body.classList.remove('pjax-loading');
    }, 180);
  }

  function fail(url) {
    done();
    window.location.href = url;
  }

  function sameOrigin(url) {
    try {
      var u = new URL(url, location.href);
      return u.origin === location.origin;
    } catch (e) {
      return false;
    }
  }

  function runScripts(root) {
    root.querySelectorAll('script').forEach(function (old) {
      var script = document.createElement('script');
      for (var i = 0; i < old.attributes.length; i++) {
        script.setAttribute(old.attributes[i].name, old.attributes[i].value);
      }
      script.text = old.textContent;
      old.parentNode.replaceChild(script, old);
    });
  }

  function syncNav(path) {
    document.querySelectorAll('[data-nav]').forEach(function (el) {
      var target = el.getAttribute('data-nav');
      var hit = target === '/' ? path === '/' : path.indexOf(target) === 0;
      el.classList.toggle('active', hit);
    });
  }

  function swap(html, url, push) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    var fresh = doc.getElementById('pjax-container');
    if (!fresh) {
      fail(url);
      return;
    }

    container.innerHTML = fresh.innerHTML;
    if (doc.title) document.title = doc.title;

    // 底部导航在容器外，后台改动后靠 Pjax 同步一次最新配置
    var freshTabs = doc.querySelector('.bottom-tabs');
    var oldTabs   = document.querySelector('.bottom-tabs');
    if (freshTabs && oldTabs) {
      oldTabs.replaceWith(freshTabs);
    }

    // 容器内的 data-nav 元素需要重新同步（兼容模式真实路径在 ?s= 里）
    var pjaxUrl = new URL(url, location.href);
    syncNav(pjaxUrl.searchParams.get('s') || pjaxUrl.pathname);

    runScripts(container);

    if (push) {
      history.pushState({ pjax: true }, '', url);
    }
    window.scrollTo({ top: 0, behavior: 'instant' in window ? 'instant' : 'auto' });
    document.dispatchEvent(new CustomEvent('pjax:complete', { detail: { url: url } }));
  }

  function load(url, push) {
    start();
    var controller = new AbortController();
    var timeout = setTimeout(function () { controller.abort(); }, 12000);

    fetch(url, {
      headers: { 'X-PJAX': '1', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      signal: controller.signal
    }).then(function (res) {
      clearTimeout(timeout);
      if (!res.ok) throw new Error('HTTP ' + res.status);
      return res.text();
    }).then(function (html) {
      done();
      swap(html, url, push !== false);
    }).catch(function () {
      clearTimeout(timeout);
      fail(url);
    });
  }

  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

    var a = e.target.closest('a');
    if (!a) return;

    var href = a.getAttribute('href');
    if (!href || href.charAt(0) === '#' || href.indexOf('mailto:') === 0 || href.indexOf('tel:') === 0) return;

    var target = a.getAttribute('target');
    if (target && target !== '_self') return;
    if (a.hasAttribute('download') || a.dataset.pjax === 'off') return;
    if (!sameOrigin(href)) return;

    var url = new URL(href, location.href);
    if (url.pathname === location.pathname && url.search === location.search) {
      e.preventDefault();
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }

    e.preventDefault();
    load(url.href, true);
  });

  window.addEventListener('popstate', function () {
    load(location.href, false);
  });

  window.pjaxLoad = load;
})();
