/* 后台主题切换：使用独立存储键，与前台互不影响 */
(function () {
  'use strict';

  var KEY = 'admin_theme';
  var root = document.documentElement;

  function systemDark() {
    return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  }

  function resolve(mode) {
    if (mode === 'auto') return systemDark() ? 'dark' : 'light';
    return mode === 'dark' ? 'dark' : 'light';
  }

  function updateIcon() {
    var btn = document.querySelector('[data-theme-toggle]');
    if (!btn) return;

    var use = btn.querySelector('use');
    var dark = root.getAttribute('data-theme') === 'dark';
    if (use) {
      use.setAttribute('href', dark ? '/static/icons.svg#i-sun' : '/static/icons.svg#i-moon');
    }
    btn.setAttribute('title', dark ? '切换到浅色模式' : '切换到深色模式');
    btn.setAttribute('aria-label', dark ? '切换到浅色模式' : '切换到深色模式');
  }

  function apply(mode) {
    root.setAttribute('data-theme', resolve(mode));
    try {
      localStorage.setItem(KEY, mode);
    } catch (e) {}
    updateIcon();
  }

  window.setTheme = apply;
  window.toggleTheme = function () {
    apply(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
  };

  // 尽早应用，避免页面闪烁
  var saved = null;
  try {
    saved = localStorage.getItem(KEY);
  } catch (e) {}
  root.setAttribute('data-theme', resolve(saved || root.getAttribute('data-theme-default') || 'light'));

  document.addEventListener('DOMContentLoaded', updateIcon);

  if (window.matchMedia) {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
      if ((saved || 'auto') === 'auto' && !localStorage.getItem(KEY)) {
        root.setAttribute('data-theme', systemDark() ? 'dark' : 'light');
        updateIcon();
      }
    });
  }
})();
