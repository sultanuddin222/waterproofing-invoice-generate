(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var num = function (v) { v = String(v || '').replace(/[,\s]/g, ''); var n = parseFloat(v); return isNaN(n) ? null : n; };
  var fmt = function (n) { return (Math.round(n * 100) / 100).toLocaleString('en-US', { maximumFractionDigits: 2 }); };

  function autosize(t) { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; }
  document.addEventListener('input', function (e) { if (e.target.tagName === 'TEXTAREA') autosize(e.target); });
  $$('textarea').forEach(autosize);

  /* ---------- History list: WhatsApp button opens the share page ---------- */
  $$('[data-share]').forEach(function (b) {
    b.addEventListener('click', function () { location.href = 'view.php?id=' + b.getAttribute('data-share') + '#share'; });
  });

  /* ---------- Sections editor (documents and services) ---------- */
  var secWrap = $('#sections');
  if (secWrap) {
    var addSec = $('#addSection');
    if (addSec) addSec.addEventListener('click', function () {
      var el = $('#sectionTpl').content.firstElementChild.cloneNode(true);
      secWrap.appendChild(el);
      $('input', el).focus();
      markDirty();
    });
    secWrap.addEventListener('click', function (e) {
      var sec = e.target.closest('.sec');
      if (!sec) return;
      if (e.target.closest('[data-del-sec]')) {
        var body = $('textarea', sec).value.trim();
        if (!body || confirm('Remove this section?')) sec.remove();
      } else if (e.target.closest('[data-up]') && sec.previousElementSibling) {
        secWrap.insertBefore(sec, sec.previousElementSibling);
      } else if (e.target.closest('[data-down]') && sec.nextElementSibling) {
        secWrap.insertBefore(sec.nextElementSibling, sec);
      } else { return; }
      markDirty();
    });
  }

  function setSections(list) {
    if (!secWrap) return;
    secWrap.innerHTML = '';
    (list || []).forEach(function (s) {
      var el = $('#sectionTpl').content.firstElementChild.cloneNode(true);
      $('input', el).value = s.heading || '';
      $('select', el).value = s.style || 'bullets';
      $('textarea', el).value = s.body || '';
      secWrap.appendChild(el);
      autosize($('textarea', el));
    });
  }

  /* ---------- Document editor ---------- */
  var form = $('#docForm');
  var dirty = false;
  function markDirty() { dirty = true; }
  if (form) {
    var items = $('#items');
    var APP = window.APP || { services: {}, clients: [], currency: 'Rs' };

    form.addEventListener('input', markDirty);
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    var renumber = function () {
      $$('.item', items).forEach(function (it, i) { $('.item-no', it).textContent = 'Line ' + (i + 1); });
    };
    var syncLabels = function () {
      var r = $('#rateLabel').value || 'Rate', q = $('#qtyLabel').value || 'Qty';
      $$('[data-rate-label]').forEach(function (s) { s.textContent = r; });
      $$('[data-qty-label]').forEach(function (s) { s.textContent = q; });
    };
    var recalc = function () {
      var sub = 0;
      $$('.item', items).forEach(function (it) {
        var a = num($('[data-amount]', it).value);
        if (a !== null) sub += a;
      });
      var disc = num($('#discount').value) || 0, tax = num($('#taxPercent').value) || 0;
      var after = Math.max(0, sub - disc), total = after + after * tax / 100;
      $('#grandTotal').textContent = APP.currency + ' ' + fmt(total);
    };
    // Amount follows qty x rate unless the user typed their own amount.
    items.addEventListener('input', function (e) {
      var it = e.target.closest('.item');
      if (!it) return;
      var amt = $('[data-amount]', it);
      if (e.target.hasAttribute('data-amount')) {
        amt.dataset.manual = amt.value.trim() ? '1' : '';
      } else if (e.target.hasAttribute('data-calc') && !amt.dataset.manual) {
        var q = num($('[name="item_qty[]"]', it).value), r = num($('[name="item_rate[]"]', it).value);
        amt.value = (q !== null && r !== null) ? String(Math.round(q * r * 100) / 100) : '';
      }
      recalc();
    });
    // Existing amounts that differ from qty x rate count as typed by hand.
    $$('.item', items).forEach(function (it) {
      var q = num($('[name="item_qty[]"]', it).value), r = num($('[name="item_rate[]"]', it).value), a = $('[data-amount]', it);
      if (a.value && (q === null || r === null || Math.abs(q * r - num(a.value)) > 0.01)) a.dataset.manual = '1';
    });
    items.addEventListener('click', function (e) {
      if (!e.target.closest('[data-del-item]')) return;
      var it = e.target.closest('.item');
      if ($$('.item', items).length === 1) { $$('input,textarea', it).forEach(function (i) { i.value = ''; }); }
      else it.remove();
      renumber(); recalc(); markDirty();
    });
    var addItem = function (vals) {
      var el = $('#itemTpl').content.firstElementChild.cloneNode(true);
      items.appendChild(el);
      if (vals) {
        $('textarea', el).value = vals.desc || '';
        $('[name="item_rate[]"]', el).value = vals.rate || '';
      }
      renumber(); syncLabels();
      return el;
    };
    // Suggestions under an item's description (items used before) and unit (common units).
    var pop = document.createElement('div');
    pop.className = 'cust-results pick-results';
    pop.hidden = true;
    var popFor = null, popList = [];
    var lower = function (v) { return String(v || '').trim().replace(/\s+/g, ' ').toLowerCase(); };
    var isDesc = function (el) { return el.name === 'item_desc[]'; };
    var closePop = function () { pop.hidden = true; popFor = null; };
    var openPop = function (el, all) {
      var q = all ? '' : lower(el.value);
      if (isDesc(el)) {
        popList = q ? (APP.items || []).filter(function (i) { return lower(i.desc).indexOf(q) >= 0 && lower(i.desc) !== q; }).slice(0, 6) : [];
      } else {
        popList = (APP.units || []).filter(function (u) { return !q || u.indexOf(q) >= 0; });
        if (popList.length === 1 && popList[0] === q) popList = [];
      }
      if (!popList.length) { closePop(); return; }
      pop.textContent = '';
      popList.forEach(function (p, i) {
        var b = document.createElement('button');
        b.type = 'button';
        b.dataset.pick = i;
        b.textContent = isDesc(el) ? p.desc : p;
        if (isDesc(el) && (p.rate || p.unit)) {
          var sub = document.createElement('span');
          sub.textContent = (p.rate ? APP.currency + ' ' + fmt(num(p.rate)) : '') + (p.unit ? ' / ' + p.unit : '');
          b.appendChild(sub);
        }
        pop.appendChild(b);
      });
      popFor = el;
      el.closest('.item').appendChild(pop);
      pop.style.top = (el.offsetTop + el.offsetHeight + 4) + 'px';
      pop.classList.toggle('units', !isDesc(el));
      pop.hidden = false;
      pop.scrollTop = 0;
    };
    var pickable = function (el) { return el.matches && el.matches('[data-unit], [name="item_desc[]"]'); };
    items.addEventListener('focusin', function (e) { if (pickable(e.target)) openPop(e.target, !isDesc(e.target)); else if (!pop.contains(e.target)) closePop(); });
    items.addEventListener('input', function (e) { if (pickable(e.target)) openPop(e.target); });
    items.addEventListener('keydown', function (e) { if (e.key === 'Escape' || e.key === 'Tab') closePop(); });
    document.addEventListener('click', function (e) { if (popFor && e.target !== popFor && !pop.contains(e.target) && !(e.target.closest('label') || document).contains(popFor)) closePop(); });
    pop.addEventListener('mousedown', function (e) { e.preventDefault(); }); // keep the field focused while tapping
    pop.addEventListener('click', function (e) {
      var b = e.target.closest('[data-pick]');
      if (!b || !popFor) return;
      var p = popList[+b.dataset.pick], it = popFor.closest('.item');
      if (isDesc(popFor)) {
        popFor.value = p.desc;
        autosize(popFor);
        $('[data-unit]', it).value = p.unit || '';
        var rate = $('[name="item_rate[]"]', it);
        rate.value = p.rate || '';
        $('[data-amount]', it).dataset.manual = '';
        rate.dispatchEvent(new Event('input', { bubbles: true })); // works out the amount and total
      } else {
        popFor.value = p;
      }
      markDirty(); closePop();
    });
    // Typed a known item in full: bring its unit when none is set.
    items.addEventListener('change', function (e) {
      if (!isDesc(e.target)) return;
      var u = $('[data-unit]', e.target.closest('.item')), k = lower(e.target.value);
      var known = (APP.items || []).filter(function (i) { return lower(i.desc) === k; })[0];
      if (known && !u.value) u.value = known.unit || '';
    });

    $('#addItem').addEventListener('click', function () { $('textarea', addItem()).focus(); markDirty(); });
    ['#rateLabel', '#qtyLabel'].forEach(function (s) { $(s).addEventListener('input', syncLabels); });
    ['#discount', '#taxPercent'].forEach(function (s) { $(s).addEventListener('input', recalc); });

    // Picking a service fills title, first line and steps.
    var svcSel = $('#serviceSelect');
    var prevSvc = svcSel.value;
    svcSel.addEventListener('change', function () {
      var s = APP.services[svcSel.value];
      if (!s) { prevSvc = svcSel.value; return; }
      var hasSteps = $$('#sections textarea').some(function (t) { return t.value.trim(); });
      if (hasSteps && !confirm('Replace the title, rate and steps with this service?')) { svcSel.value = prevSvc; return; }
      prevSvc = svcSel.value;
      var type = (form.querySelector('[name=doc_type]:checked') || {}).value || 'Quotation';
      $('#docTitle').value = (s.title || '').replace(/^(Quotation|Bill|Invoice)s?\b/i, type);
      var mr = form.querySelector('[name=table_mode][value="' + (s.mode || 'full') + '"]');
      if (mr) mr.checked = true;
      $('#showTotal').checked = s.total !== 0;
      if (window.__applyMode) window.__applyMode();
      $('#rateLabel').value = s.rate_label || '';
      $('#descLabel').value = s.desc_label || '';
      $('#qtyLabel').value = s.qty_label || '';
      var first = $('.item', items);
      var qty = first ? num($('[name="item_qty[]"]', first).value) : null;
      if (first) {
        $('textarea', first).value = s.desc || '';
        $('[name="item_rate[]"]', first).value = s.rate ? String(s.rate) : '';
        $('[data-unit]', first).value = '';
        var amt = $('[data-amount]', first);
        amt.dataset.manual = '';
        amt.value = (qty !== null && s.rate) ? String(Math.round(qty * s.rate * 100) / 100) : '';
        autosize($('textarea', first));
      }
      setSections(s.sections);
      syncLabels(); recalc(); markDirty();
      var q = first && $('[name="item_qty[]"]', first);
      if (q && !q.value) q.focus();
    });

    // Changing Quotation/Bill/Invoice also changes the first word of the title.
    $$('[name=doc_type]', form).forEach(function (r) {
      r.addEventListener('change', function () {
        var t = $('#docTitle');
        t.value = t.value.replace(/^(Quotation|Bill|Invoice)s?\b/i, r.value);
      });
    });

    // Saved customers: one list per letterhead (each letterhead is its own company).
    var cSearch = $('#custSearch'), cResults = $('#custResults'), cId = $('#clientId'), cPicked = $('#custPicked');
    var currentLh = function () { var r = form.querySelector('[name=letterhead_id]:checked'); return r ? r.value : '0'; };
    var listFor = function () { return (APP.clients[currentLh()] || []); };
    var esc = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
    var showPicked = function () { cPicked.hidden = !(cId.value && cId.value !== '0'); };
    var renderResults = function () {
      var q = cSearch.value.trim().toLowerCase(), qd = q.replace(/\D+/g, '');
      var list = listFor().filter(function (c) {
        if (!q) return true;
        return (c.name || '').toLowerCase().indexOf(q) >= 0 || (c.address || '').toLowerCase().indexOf(q) >= 0
          || (qd.length >= 3 && (c.phone || '').replace(/\D+/g, '').indexOf(qd) >= 0);
      }).slice(0, 8);
      if (!list.length) {
        cResults.innerHTML = '<div class="cust-empty">' + (listFor().length ? 'No saved customer matches.' : 'No saved customers for this letterhead yet. Type the details below; they are saved when you save.') + '</div>';
      } else {
        cResults.innerHTML = list.map(function (c) {
          var sub = [c.phone, (c.address || '').split('\n')[0]].filter(Boolean).join(' · ');
          return '<button type="button" data-cid="' + c.id + '"><b>' + esc(c.name || c.phone || (c.address || '').split('\n')[0] || '(no details)') + '</b>' + (sub ? '<span>' + esc(sub) + '</span>' : '') + '</button>';
        }).join('');
      }
      cResults.hidden = false;
    };
    cSearch.addEventListener('input', renderResults);
    cSearch.addEventListener('focus', renderResults);
    document.addEventListener('click', function (e) { if (!e.target.closest('.cust-search')) cResults.hidden = true; });
    cResults.addEventListener('click', function (e) {
      var b = e.target.closest('[data-cid]');
      if (!b) return;
      var c = listFor().filter(function (x) { return String(x.id) === b.dataset.cid; })[0];
      if (!c) return;
      cId.value = c.id;
      $('#clientName').value = c.name || '';
      $('#clientPhone').value = c.phone || '';
      $('#clientAddress').value = c.address || '';
      autosize($('#clientAddress'));
      cSearch.value = '';
      cResults.hidden = true;
      showPicked(); markDirty();
    });
    $('#custNew').addEventListener('click', function () {
      cId.value = '0';
      ['#clientName', '#clientPhone', '#clientAddress'].forEach(function (s) { $(s).value = ''; });
      showPicked();
      $('#clientName').focus();
    });
    $$('[name=letterhead_id]', form).forEach(function (r) {
      r.addEventListener('change', function () {
        // A customer picked under another company becomes a new customer of this one on save.
        cId.value = '0'; showPicked(); cResults.hidden = true;
      });
    });
    showPicked();

    // Preview without saving.
    var modal = $('#previewModal');
    $('#previewBtn').addEventListener('click', function () {
      var action = form.getAttribute('action'), target = form.getAttribute('target');
      form.setAttribute('action', 'preview.php');
      form.setAttribute('target', 'previewFrame');
      var keep = dirty;
      form.submit();
      dirty = keep;
      if (action) form.setAttribute('action', action); else form.removeAttribute('action');
      if (target) form.setAttribute('target', target); else form.removeAttribute('target');
      modal.hidden = false;
      document.body.style.overflow = 'hidden';
    });
    $('[data-close]', modal).addEventListener('click', function () {
      modal.hidden = true;
      document.body.style.overflow = '';
    });

    // Table type and total switch decide which inputs are shown.
    var applyMode = function () {
      var m = (form.querySelector('[name=table_mode]:checked') || {}).value || 'full';
      form.dataset.mode = m;
      form.dataset.total = $('#showTotal').checked ? '1' : '0';
    };
    $$('[name=table_mode]', form).forEach(function (r) { r.addEventListener('change', applyMode); });
    $('#showTotal').addEventListener('change', applyMode);
    window.__applyMode = applyMode;
    applyMode();

    renumber(); syncLabels(); recalc();
  }

  /* ---------- Share page ---------- */
  var share = $('#share');
  var nativeApp = window.QuotationsApp;
  if (share && nativeApp) {
    // Inside the Android app: the app downloads the PDF and opens the phone's share menu itself.
    var abs = function (u) { return new URL(u, location.href).href; };
    $('[data-hint]', share).textContent = '“Send PDF” opens the share menu: pick WhatsApp, then the contact. “Send link” opens the client’s chat directly with a link to the PDF.';
    $('[data-act="share-file"]', share).addEventListener('click', function () {
      nativeApp.sharePdf(abs(share.dataset.pdf), share.dataset.filename, share.dataset.msg);
      var fd = new FormData();
      fd.append('_csrf', $('meta[name=csrf]').content);
      fd.append('id', share.dataset.id);
      fd.append('do', 'status');
      fd.append('status', 'sent');
      fd.append('ajax', '1');
      var sel = $('.status-form select');
      if (sel && sel.value === 'draft') { sel.value = 'sent'; fetch('action.php', { method: 'POST', body: fd }); }
    });
  } else if (share) {
    var pdfFile = null;
    var hint = $('[data-hint]', share);
    var btn = $('[data-act="share-file"]', share);
    var canShareFiles = !!(navigator.canShare && window.File);

    // Fetch the PDF ahead of time: phones only allow sharing straight after a tap.
    fetch(share.dataset.pdf, { credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error('PDF ' + r.status); return r.blob(); })
      .then(function (b) {
        pdfFile = new File([b], share.dataset.filename, { type: 'application/pdf' });
        if (!(canShareFiles && navigator.canShare({ files: [pdfFile] }))) {
          btn.lastChild.textContent = ' Download PDF and open WhatsApp';
          hint.textContent = 'This browser can’t attach files to WhatsApp directly. The PDF will download; then attach it in the chat that opens. On your phone, “Send PDF” attaches it for you.';
        }
      })
      .catch(function () { hint.textContent = 'The PDF could not be prepared. Use “Send link” instead.'; });

    var markSent = function () {
      var fd = new FormData();
      fd.append('_csrf', $('meta[name=csrf]').content);
      fd.append('id', share.dataset.id);
      fd.append('do', 'status');
      fd.append('status', 'sent');
      fd.append('ajax', '1');
      var sel = $('.status-form select');
      if (sel && sel.value === 'draft') { sel.value = 'sent'; navigator.sendBeacon ? navigator.sendBeacon('action.php', fd) : fetch('action.php', { method: 'POST', body: fd }); }
    };

    btn.addEventListener('click', function () {
      if (!pdfFile) { hint.textContent = 'Still preparing the PDF… try again in a second.'; return; }
      if (canShareFiles && navigator.canShare({ files: [pdfFile] })) {
        navigator.share({ files: [pdfFile], text: share.dataset.msg, title: share.dataset.filename })
          .then(markSent)
          .catch(function (err) {
            if (err && err.name === 'AbortError') return;
            // Some browsers refuse text together with files.
            navigator.share({ files: [pdfFile] }).then(markSent).catch(function () {});
          });
        return;
      }
      var a = document.createElement('a');
      a.href = URL.createObjectURL(pdfFile);
      a.download = share.dataset.filename;
      document.body.appendChild(a); a.click(); a.remove();
      var phone = share.dataset.phone;
      window.open('https://wa.me/' + phone + '?text=' + encodeURIComponent(share.dataset.msg), '_blank');
      markSent();
    });
    $('[data-act="share-link"]', share).addEventListener('click', markSent);
  }

  /* Resize the preview iframe on the view page to its content. */
  window.addEventListener('message', function (e) {
    var f = $('.preview iframe');
    if (f && e.data && e.data.previewHeight) f.style.height = Math.ceil(e.data.previewHeight + 4) + 'px';
  });
})();
