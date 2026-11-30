/* 统一弹窗：替代浏览器原生 confirm / alert */
(function () {
  'use strict';

  var root = null;
  var resolver = null;

  function ensure() {
    if (root) return root;

    root = document.createElement('div');
    root.className = 'ui-dialog';
    root.hidden = true;
    root.innerHTML = ''
      + '<div class="ui-dialog__mask"></div>'
      + '<div class="ui-dialog__body" role="dialog" aria-modal="true">'
      + '  <div class="ui-dialog__head">'
      + '    <span class="ui-dialog__icon"><svg class="icon icon-sm"><use href="/static/icons.svg#i-bell"/></svg></span>'
      + '    <h3 class="ui-dialog__title">操作确认</h3>'
      + '  </div>'
      + '  <div class="ui-dialog__text"></div>'
      + '  <div class="ui-dialog__foot">'
      + '    <button type="button" class="btn btn-sm btn-ghost" data-dialog-cancel>取消</button>'
      + '    <button type="button" class="btn btn-sm btn-primary" data-dialog-ok>确定</button>'
      + '  </div>'
      + '</div>';

    document.body.appendChild(root);

    root.addEventListener('click', function (e) {
      if (e.target.closest('[data-dialog-cancel]')) {
        close(false);
        return;
      }
      if (e.target.closest('[data-dialog-ok]')) {
        close(true);
      }
    });

    document.addEventListener('keydown', function (e) {
      if (root.hidden) return;
      if (e.key === 'Escape') close(false);
      if (e.key === 'Enter') close(true);
    });

    return root;
  }

  function close(result) {
    if (!root || root.hidden) return;
    root.hidden = true;
    document.body.style.overflow = '';
    var fn = resolver;
    resolver = null;
    if (fn) fn(result);
  }

  /**
   * 确认弹窗
   * @param {string} message 提示文案
   * @param {{title?:string, okText?:string, cancelText?:string, danger?:boolean}} options
   * @returns {Promise<boolean>}
   */
  function uiConfirm(message, options) {
    options = options || {};
    var el = ensure();

    el.querySelector('.ui-dialog__title').textContent = options.title || '操作确认';
    el.querySelector('.ui-dialog__text').textContent = message || '确定执行该操作吗？';

    var ok = el.querySelector('[data-dialog-ok]');
    var cancel = el.querySelector('[data-dialog-cancel].btn');
    ok.textContent = options.okText || '确定';
    cancel.textContent = options.cancelText === '' ? '' : (options.cancelText || '取消');
    cancel.hidden = options.cancelText === '';
    cancel.style.display = options.cancelText === '' ? 'none' : '';
    ok.className = 'btn btn-sm ' + (options.danger === false ? 'btn-primary' : 'btn-solid-danger');

    el.hidden = false;
    document.body.style.overflow = 'hidden';

    setTimeout(function () {
      ok.focus();
    }, 30);

    return new Promise(function (resolve) {
      resolver = resolve;
    });
  }

  /** 只有一个确定按钮的提示 */
  function uiAlert(message, options) {
    options = options || {};
    return uiConfirm(message, {
      title: options.title || '提示',
      okText: options.okText || '知道了',
      cancelText: '',
      danger: false,
    }).then(function () {
      return true;
    });
  }

  window.uiConfirm = uiConfirm;
  window.uiAlert = uiAlert;
})();
