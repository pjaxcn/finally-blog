/* 媒体库：上传 / 拖拽 / 粘贴 / 复制地址 / 裁剪 / 插入编辑器 */
(function () {
  'use strict';

  var meta = document.querySelector('meta[name="csrf-token"]');
  var token = meta ? meta.content : '';
  var realPath = window.adminPath ? window.adminPath() : location.pathname;
  var toUrl = window.adminUrl || function (p) { return p; };
  var isLibrary = realPath.indexOf('/admin/media') === 0;
  var endpoint = isLibrary ? toUrl('/admin/media/upload') : (window.apiUrl ? window.apiUrl('/api/upload') : '/api/upload');

  function toast(text) {
    if (window.toast) return window.toast(text);
    var el = document.createElement('div');
    el.textContent = text;
    el.style.cssText = 'position:fixed;left:50%;bottom:80px;transform:translateX(-50%);z-index:9999;' +
      'background:rgba(48,55,66,.92);color:#fff;font-size:13px;padding:9px 16px;border-radius:999px;opacity:1';
    document.body.appendChild(el);
    setTimeout(function () { el.remove(); }, 1800);
  }

  /* ---------- 上传 ---------- */
  function sizeText(bytes) {
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';

    return bytes + ' B';
  }

  function tooBig(file, reason) {
    var message = '图片太大：' + file.name + '（' + sizeText(file.size) + '）' + reason + '，请压缩后再上传。';
    if (window.uiAlert) {
      window.uiAlert(message, { title: '图片太大' });
    } else {
      toast(message);
    }
  }

  function uploadFiles(files, onDone) {
    var list = Array.prototype.slice.call(files).filter(function (f) {
      return f && f.type && f.type.indexOf('image/') === 0;
    });
    if (!list.length) {
      toast('请选择图片文件');
      return;
    }

    // 单文件大小前置检查：站点图片上限 / 服务器单文件上限
    var limit = window.__uploadLimit || {};
    for (var i = 0; i < list.length; i++) {
      var file = list[i];
      if (limit.siteBytes && file.size > limit.siteBytes) {
        tooBig(file, '超过站点设置的图片上限 ' + limit.siteText);
        return;
      }
      if (limit.bytes && file.size > limit.bytes) {
        tooBig(file, '超过服务器单文件上限 ' + limit.text);
        return;
      }
    }

    var done = 0;
    var results = [];
    list.forEach(function (file) {
      var form = new FormData();
      form.append('file', file);

      fetch(endpoint, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: form
      }).then(function (res) {
        return res.json();
      }).then(function (data) {
        if (data.code === 0) {
          results.push(data.data);
          toast(data.message || '上传成功');
        } else {
          toast(data.message || '上传失败');
        }
      }).catch(function () {
        toast('上传失败，请重试');
      }).finally(function () {
        done++;
        if (done === list.length && onDone) onDone(results);
      });
    });
  }

  /* ---------- 媒体库页面 ---------- */
  if (isLibrary) {
    var input = document.getElementById('media-file');
    var dropzone = document.getElementById('media-dropzone');

    if (input) {
      input.addEventListener('change', function () {
        if (input.files.length) uploadFiles(input.files, function () { setTimeout(function () { location.reload(); }, 600); });
      });
    }

    if (dropzone) {
      dropzone.addEventListener('click', function () { input && input.click(); });
      ['dragenter', 'dragover'].forEach(function (evt) {
        dropzone.addEventListener(evt, function (e) {
          e.preventDefault();
          dropzone.classList.add('is-over');
        });
      });
      ['dragleave', 'drop'].forEach(function (evt) {
        dropzone.addEventListener(evt, function (e) {
          e.preventDefault();
          dropzone.classList.remove('is-over');
        });
      });
      dropzone.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files.length) {
          uploadFiles(e.dataTransfer.files, function () { setTimeout(function () { location.reload(); }, 600); });
        }
      });
    }

    document.addEventListener('paste', function (e) {
      if (!e.clipboardData) return;
      var files = [];
      for (var i = 0; i < e.clipboardData.items.length; i++) {
        var item = e.clipboardData.items[i];
        if (item.type.indexOf('image/') === 0) files.push(item.getAsFile());
      }
      if (files.length) uploadFiles(files, function () { setTimeout(function () { location.reload(); }, 600); });
    });

    document.addEventListener('click', function (e) {
      var copy = e.target.closest('[data-copy]');
      if (copy) {
        var text = location.origin + copy.getAttribute('data-copy');
        if (navigator.clipboard) {
          navigator.clipboard.writeText(text).then(function () { toast('地址已复制'); });
        } else {
          var ta = document.createElement('textarea');
          ta.value = text;
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          ta.remove();
          toast('地址已复制');
        }
      }
    });

    initCrop();
  }

  /* ---------- 裁剪 ---------- */
  function initCrop() {
    var modal = document.getElementById('crop-modal');
    if (!modal) return;

    var stage = document.getElementById('crop-stage');
    var image = document.getElementById('crop-image');
    var box = document.getElementById('crop-box');
    var save = document.getElementById('crop-save');
    var aspect = 0;
    var start = null;
    var rect = null;

    function open(url) {
      modal.hidden = false;
      box.hidden = true;
      rect = null;
      aspect = 0;
      image.src = url;
      image.onload = function () { rect = null; };
    }

    function close() {
      modal.hidden = true;
    }

    document.addEventListener('click', function (e) {
      var trigger = e.target.closest('[data-crop]');
      if (trigger) {
        open(trigger.getAttribute('data-crop'));
        return;
      }
      if (e.target.closest('[data-crop-close]')) close();
    });

    document.querySelectorAll('[data-aspect]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        aspect = parseFloat(btn.getAttribute('data-aspect')) || 0;
        if (rect && aspect) {
          rect.h = rect.w / aspect;
          draw();
          saveRect();
        }
      });
    });

    function pos(e) {
      var r = image.getBoundingClientRect();
      var x = Math.min(Math.max(e.clientX - r.left, 0), r.width);
      var y = Math.min(Math.max(e.clientY - r.top, 0), r.height);
      return { x: x, y: y, w: r.width, h: r.height };
    }

    stage.addEventListener('mousedown', function (e) {
      if (e.target !== image) return;
      start = pos(e);
      rect = { x: start.x, y: start.y, w: 0, h: 0 };
      box.hidden = false;
      draw();
      e.preventDefault();
    });

    document.addEventListener('mousemove', function (e) {
      if (!start) return;
      var p = pos(e);
      var x = Math.min(start.x, p.x);
      var y = Math.min(start.y, p.y);
      var w = Math.abs(p.x - start.x);
      var h = Math.abs(p.y - start.y);
      if (aspect) h = w / aspect;
      rect = { x: x, y: y, w: w, h: h };
      draw();
    });

    document.addEventListener('mouseup', function () {
      if (!start) return;
      start = null;
      if (rect && (rect.w < 8 || rect.h < 8)) {
        rect = null;
        box.hidden = true;
      }
    });

    function draw() {
      if (!rect) return;
      var scale = image.clientWidth / image.naturalWidth;
      box.style.left = (image.offsetLeft + rect.x) + 'px';
      box.style.top = (image.offsetTop + rect.y) + 'px';
      box.style.width = rect.w + 'px';
      box.style.height = rect.h + 'px';
      box.hidden = false;
    }

    save.addEventListener('click', function () {
      if (!rect || rect.w < 8 || rect.h < 8) {
        toast('请先在图片上拖拽选择区域');
        return;
      }
      var scaleX = image.naturalWidth / image.clientWidth;
      var scaleY = image.naturalHeight / image.clientHeight;
      var cw = Math.round(rect.w * scaleX);
      var ch = Math.round(rect.h * scaleY);

      var canvas = document.createElement('canvas');
      canvas.width = cw;
      canvas.height = ch;
      var ctx = canvas.getContext('2d');
      ctx.drawImage(image, Math.round(rect.x * scaleX), Math.round(rect.y * scaleY), cw, ch, 0, 0, cw, ch);

      canvas.toBlob(function (blob) {
        if (!blob) {
          toast('裁剪失败');
          return;
        }
        var file = new File([blob], 'crop-' + Date.now() + '.jpg', { type: 'image/jpeg' });
        uploadFiles([file], function () {
          close();
          setTimeout(function () { location.reload(); }, 500);
        });
      }, 'image/jpeg', 0.9);
    });
  }

  /* ---------- 编辑器插图 / 封面 ---------- */
  var insertBtn = document.querySelector('[data-insert-image]');
  var coverBtn = document.querySelector('[data-upload-cover]');
  var area = document.querySelector('.edit-area');

  if (insertBtn) {
    var picker = document.createElement('input');
    picker.type = 'file';
    picker.accept = 'image/*';
    picker.multiple = true;
    picker.hidden = true;
    document.body.appendChild(picker);

    insertBtn.addEventListener('click', function () { picker.click(); });

    picker.addEventListener('change', function () {
      if (!picker.files.length || !area) return;
      uploadFiles(picker.files, function (results) {
        if (!results.length) return;
        var markdown = results.map(function (item) {
          return '![' + (item.name || 'image') + '](' + item.url + ')';
        }).join('\n\n');
        insertAtCursor(markdown);
      });
      picker.value = '';
    });
  }

  if (coverBtn) {
    var coverTriggers = document.querySelectorAll('[data-upload-cover]');
    var coverInput = document.getElementById('cover-input');
    var coverBox = document.getElementById('cover-picker');
    var coverRemove = document.getElementById('cover-remove');

    var coverPicker = document.createElement('input');
    coverPicker.type = 'file';
    coverPicker.accept = 'image/*';
    coverPicker.hidden = true;
    document.body.appendChild(coverPicker);

    var openPicker = function () { coverPicker.click(); };

    coverTriggers.forEach(function (el) {
      el.addEventListener('click', openPicker);
      el.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          openPicker();
        }
      });
    });

    function applyCover(url) {
      if (coverInput) coverInput.value = url || '';
      if (coverBox) {
        if (url) {
          coverBox.classList.add('has-image');
          coverBox.style.backgroundImage = 'url("' + url + '")';
        } else {
          coverBox.classList.remove('has-image');
          coverBox.style.backgroundImage = '';
        }
      }
      if (coverRemove) coverRemove.style.display = url ? '' : 'none';
    }

    coverPicker.addEventListener('change', function () {
      if (!coverPicker.files.length) return;
      uploadFiles(coverPicker.files, function (results) {
        if (!results.length) return;
        applyCover(results[0].url);
        toast('封面已设置');
      });
      coverPicker.value = '';
    });

    if (coverInput) {
      coverInput.addEventListener('change', function () {
        var value = coverInput.value.trim();
        applyCover(/^(https?:\/\/|\/)/.test(value) ? value : '');
      });
    }

    if (coverRemove) {
      coverRemove.addEventListener('click', function () {
        applyCover('');
        toast('已移除封面');
      });
    }
  }

  document.addEventListener('click', function (e) {
    var snippet = e.target.closest('[data-insert-snippet]');
    if (snippet && area) {
      insertAtCursor(snippet.getAttribute('data-insert-snippet'));
    }

    // Markdown 快捷按钮：标题 / 粗体 / 行内代码 / 列表 / 引用
    var mdBtn = e.target.closest('[data-md]');
    if (mdBtn && area) {
      e.preventDefault();

      var mdStart = area.selectionStart || 0;
      var mdEnd   = area.selectionEnd || 0;
      var mdSel   = area.value.slice(mdStart, mdEnd);
      var mdType  = mdBtn.getAttribute('data-md');
      var mdText  = '';
      var caret   = 0;
      var length  = 0;

      if (mdType === 'bold') {
        mdText = '**' + (mdSel || '粗体') + '**';
        caret  = 2;
        length = (mdSel || '粗体').length;
      } else if (mdType === 'code') {
        mdText = '`' + (mdSel || '代码') + '`';
        caret  = 1;
        length = (mdSel || '代码').length;
      } else if (mdType === 'block') {
        var code      = mdSel || '代码';
        var needBreak = mdStart > 0 && area.value.charAt(mdStart - 1) !== '\n';
        var prefix    = needBreak ? '\n' : '';

        mdText = prefix + '```\n' + code + '\n```\n';
        caret  = prefix.length + 4;
        length = code.length;
      } else if (mdType === 'mark') {
        mdText = '==' + (mdSel || '高亮') + '==';
        caret  = 2;
        length = (mdSel || '高亮').length;
      } else if (mdType === 'strike') {
        mdText = '~~' + (mdSel || '删除线') + '~~';
        caret  = 2;
        length = (mdSel || '删除线').length;
      } else {
        var block = mdType === 'h2' ? '## ' : (mdType === 'list' ? '- ' : '> ');
        var word  = mdType === 'h2' ? '标题' : (mdType === 'list' ? '列表项' : '引用');
        var needBreak = mdStart > 0 && area.value.charAt(mdStart - 1) !== '\n';

        mdText = (needBreak ? '\n' : '') + block + (mdSel || word);
        caret  = (needBreak ? 1 : 0) + block.length;
        length = (mdSel || word).length;
      }

      area.value = area.value.slice(0, mdStart) + mdText + area.value.slice(mdEnd);
      area.focus();
      area.setSelectionRange(mdStart + caret, mdStart + caret + length);
      area.dispatchEvent(new Event('input'));
      return;
    }

    // 插入链接：有选中文字作为链接文字，否则插入占位并选中
    var linkBtn = e.target.closest('[data-insert-link]');
    if (linkBtn && area) {
      e.preventDefault();

      var start    = area.selectionStart || 0;
      var end      = area.selectionEnd || 0;
      var selected = area.value.slice(start, end);
      var label    = selected || '链接文字';
      var text     = '[' + label + '](https://)';

      area.value = area.value.slice(0, start) + text + area.value.slice(end);
      area.focus();

      if (selected) {
        var urlStart = start + 1 + label.length + 2;
        area.setSelectionRange(urlStart, urlStart + 8);
      } else {
        area.setSelectionRange(start + 1, start + 1 + label.length);
      }

      area.dispatchEvent(new Event('input'));
    }
  });

  function insertAtCursor(text) {
    if (!area) return;
    var start = area.selectionStart || 0;
    var end = area.selectionEnd || 0;
    var value = area.value;
    var before = value.slice(0, start);
    var after = value.slice(end);
    var prefix = before && !/\n$/.test(before) ? '\n\n' : '';
    area.value = before + prefix + text + '\n\n' + after;
    var caret = (before + prefix + text).length;
    area.focus();
    area.setSelectionRange(caret, caret);
    area.dispatchEvent(new Event('input'));
  }
})();

