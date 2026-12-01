// SakayCaluya: small page behaviors. No framework. Every feature checks its element exists.
document.addEventListener('DOMContentLoaded', () => {
  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
  const stack = $('#toastStack');
  const money = (c) => '₱' + (c / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const store = {  // localStorage can throw (private mode): never let it break the page
    get: (k) => { try { return localStorage.getItem(k); } catch { return null; } },
    set: (k, v) => { try { localStorage.setItem(k, v); } catch { /* ignore */ } },
  };

  function showToast(message, type = 'success') {
    if (!stack) return;
    const icons = { success: 'check-circle-fill', error: 'exclamation-octagon-fill', info: 'info-circle-fill' };
    const el = document.createElement('div');
    el.className = `toast sc-toast sc-toast-${type}`;
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    el.dataset.bsDelay = type === 'error' ? '6000' : '2000';
    el.innerHTML = `<div class="d-flex align-items-start gap-2 p-3"><i class="bi bi-${icons[type]} toast-icon" aria-hidden="true"></i>
      <div class="flex-grow-1"></div><button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button></div>`;
    el.querySelector('.flex-grow-1').textContent = message;
    stack.appendChild(el);
    el.addEventListener('hidden.bs.toast', () => el.remove());
    bootstrap.Toast.getOrCreateInstance(el).show();
  }

  // Flash messages from the server
  $$('.sc-toast').forEach((el) => bootstrap.Toast.getOrCreateInstance(el).show());

  // Styled confirm dialog for forms with data-confirm (log out, cancel, depart...)
  const modalEl = $('#confirmModal');
  if (modalEl) {
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    const ok = $('#confirmOk', modalEl);
    let pending = null;
    document.addEventListener('submit', (ev) => {
      const form = ev.target;
      if (!form.matches('form[data-confirm]') || form.dataset.confirmed) return;
      ev.preventDefault();
      pending = form;
      $('#confirmTitle', modalEl).textContent = form.dataset.confirmTitle || 'Are you sure?';
      $('#confirmText', modalEl).textContent = form.dataset.confirm;
      ok.textContent = form.dataset.confirmOk || 'Yes, continue';
      ok.disabled = false;
      modal.show();
    });
    ok.addEventListener('click', () => {
      if (!pending) return;
      ok.disabled = true;
      pending.dataset.confirmed = '1';
      pending.requestSubmit();
    });
  }

  // Forms with data-check: catch empty or wrong fields in the browser, so a mistake does not reload the page and clear the passwords
  function setFieldError(el, msg) {
    el.classList.toggle('is-invalid', Boolean(msg));
    const box = el.closest('.field, .mb-2, .mb-3, .mb-4') || el.parentElement;
    box.querySelector('.invalid-feedback')?.remove();
    if (!msg) return;
    const div = document.createElement('div');
    div.className = 'invalid-feedback d-block';
    div.innerHTML = '<i class="bi bi-exclamation-circle" aria-hidden="true"></i> ';
    div.append(msg);
    box.append(div);
  }
  document.addEventListener('submit', (ev) => {
    const form = ev.target;
    if (!form.matches('form[data-check]')) return;
    const { password, password_confirm: again, mobile } = form.elements;
    if (password && again) again.setCustomValidity(again.value && again.value !== password.value ? 'Passwords do not match.' : '');
    if (mobile) mobile.setCustomValidity(/^(09\d{9}|639\d{9})$/.test(mobile.value.replace(/\D/g, '')) ? '' : 'Use a PH mobile number, like 0917 123 4567.');
    const fields = [...form.elements].filter((el) => el.willValidate && el.matches('input, select, textarea'));
    fields.forEach((el) => setFieldError(el, el.validity.valid ? '' : el.dataset.msg || el.validationMessage));
    const bad = fields.filter((el) => !el.validity.valid);
    if (bad.length) {
      ev.preventDefault();
      bad[0].focus();
    }
  });
  document.addEventListener('input', (ev) => {
    const el = ev.target;
    if (el.classList?.contains('is-invalid') && el.form?.matches('form[data-check]')) setFieldError(el, '');
  });

  // Keep the full Supabase code (6-10 digits); verify only after the passenger submits.
  $$('.otp-input').forEach((el) => el.addEventListener('input', () => {
    const limit = el.maxLength > 0 ? el.maxLength : 10;
    el.value = el.value.replace(/\D/g, '').slice(0, limit);
  }));

  // No double submits: disable the button after the first click
  document.addEventListener('submit', (ev) => {
    if (ev.defaultPrevented) return;
    const btn = ev.submitter || $('button[type="submit"]', ev.target);
    if (btn && ev.target.method === 'post') setTimeout(() => { btn.disabled = true; }, 0);
  });

  // Selects that reload the page (passenger count)
  $$('form[data-autosubmit] select').forEach((s) => s.addEventListener('change', () => s.form.submit()));

  // Show / hide password
  $$('[data-toggle-password]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.togglePassword);
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      btn.querySelector('.bi').className = `bi bi-${show ? 'eye-slash' : 'eye'}`;
    });
  });

  // Missing photo: show the boat mark behind it
  $$('img[data-fallback]').forEach((img) => {
    const fail = () => img.classList.add('is-missing');
    if (img.complete && img.naturalWidth === 0) fail();
    else img.addEventListener('error', fail);
  });

  // Copy booking reference
  $$('[data-copy]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(btn.dataset.copy);
        showToast(`Copied ${btn.dataset.copy}`);
      } catch {
        showToast('Could not copy. Select the reference instead.', 'error');
      }
    });
  });

  $$('[data-print]').forEach((btn) => btn.addEventListener('click', () => window.print()));

  // Clickable table rows (links inside still work)
  $$('tr[data-href]').forEach((tr) => tr.addEventListener('click', (ev) => {
    if (!ev.target.closest('a, button, form, input, select')) location.href = tr.dataset.href;
  }));

  // Countdowns (cancel window): show m:ss, then mark the box expired so its Cancel button hides
  $$('[data-countdown]').forEach((el) => {
    const end = Date.parse(el.dataset.countdown);
    const box = el.closest('[data-hold]');
    let timer;
    const tick = () => {
      const left = Math.max(0, Math.round((end - Date.now()) / 1000));
      el.textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
      if (left === 0) {
        box?.classList.add('is-expired');
        clearInterval(timer);
      }
    };
    tick();
    timer = setInterval(tick, 1000);
  });

  // QR tickets
  if (window.qrcode) {
    $$('[data-qr]').forEach((el) => {
      const qr = window.qrcode(0, 'M');
      qr.addData(el.dataset.qr);
      qr.make();
      el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
    });
  }

  // Save QR ticket as a picture: a boarding-pass style PNG drawn on a canvas
  async function ticketImage(t) {
    await document.fonts?.ready;
    const W = 1080, H = 1620;
    const c = document.createElement('canvas');
    c.width = W;
    c.height = H;
    const g = c.getContext('2d');
    const font = (weight, px) => `${weight} ${px}px "Plus Jakarta Sans", system-ui, sans-serif`;
    const box = (x, y, w, h, r) => {
      g.beginPath();
      g.moveTo(x + r, y);
      g.arcTo(x + w, y, x + w, y + h, r);
      g.arcTo(x + w, y + h, x, y + h, r);
      g.arcTo(x, y + h, x, y, r);
      g.arcTo(x, y, x + w, y, r);
      g.closePath();
    };
    const text = (s, x, y, f, color, align = 'left', max = 0) => {
      g.font = f;
      g.fillStyle = color;
      g.textAlign = align;
      let out = String(s);
      if (max && g.measureText(out).width > max) {
        while (out.length > 1 && g.measureText(out + '…').width > max) out = out.slice(0, -1);
        out += '…';
      }
      g.fillText(out, x, y);
    };

    g.fillStyle = '#eef5fd';
    g.fillRect(0, 0, W, H);
    g.save();
    g.shadowColor = 'rgba(15, 40, 110, .18)';
    g.shadowBlur = 40;
    g.shadowOffsetY = 12;
    box(60, 60, 960, 1500, 48);
    g.fillStyle = '#fff';
    g.fill();
    g.restore();

    // Blue header with the wordmark
    g.save();
    box(60, 60, 960, 1500, 48);
    g.clip();
    g.fillStyle = '#1459d9';
    g.fillRect(60, 60, 960, 190);
    g.restore();
    text('Sakay', 110, 172, font(800, 58), '#bcd4ff');
    g.font = font(800, 58);
    text('Caluya', 110 + g.measureText('Sakay').width, 172, font(800, 58), '#fff');
    text('QR TICKET', 970, 168, font(700, 26), 'rgba(255, 255, 255, .85)', 'right');

    // Trip
    text(t.depart, 110, 360, font(800, 84), '#0b2554');
    text(t.arrive, 970, 360, font(800, 84), '#0b2554', 'right');
    text(t.origin, 110, 414, font(600, 34), '#64748b', 'left', 400);
    text(t.destination, 970, 414, font(600, 34), '#64748b', 'right', 400);
    text(t.date, 110, 490, font(700, 36), '#1459d9');
    [['PASSENGERS', t.pax, 110, 200], ['TOTAL', t.total, 326, 240], ['BOAT', t.boat, 582, 388]].forEach(([label, value, x, w]) => {
      box(x, 540, w, 130, 24);
      g.fillStyle = '#f1f6fe';
      g.fill();
      text(label, x + 24, 588, font(700, 22), '#64748b');
      text(value, x + 24, 642, font(800, 34), '#0f172a', 'left', w - 48);
    });

    // Tear line
    g.fillStyle = '#eef5fd';
    [60, 1020].forEach((x) => {
      g.beginPath();
      g.arc(x, 740, 30, 0, Math.PI * 2);
      g.fill();
    });
    g.setLineDash([16, 14]);
    g.strokeStyle = '#cbd5e1';
    g.lineWidth = 4;
    g.beginPath();
    g.moveTo(110, 740);
    g.lineTo(970, 740);
    g.stroke();
    g.setLineDash([]);

    // QR, drawn module by module so it stays sharp
    const qr = window.qrcode(0, 'M');
    qr.addData(t.ref);
    qr.make();
    const n = qr.getModuleCount();
    const cell = Math.floor(540 / (n + 4));
    const qs = cell * (n + 4);
    const qx = (W - qs) / 2;
    const qy = 790;
    box(qx - 16, qy - 16, qs + 32, qs + 32, 28);
    g.fillStyle = '#fff';
    g.fill();
    g.strokeStyle = '#e2e8f0';
    g.lineWidth = 3;
    g.stroke();
    g.fillStyle = '#0b2554';
    for (let r = 0; r < n; r++) {
      for (let col = 0; col < n; col++) {
        if (qr.isDark(r, col)) g.fillRect(qx + (col + 2) * cell, qy + (r + 2) * cell, cell, cell);
      }
    }

    text(t.ref, W / 2, qy + qs + 110, font(800, 68), '#0f172a', 'center');
    text('Show this QR to the collector, then pay cash at the port.', W / 2, qy + qs + 170, font(600, 26), '#64748b', 'center', 860);
    return new Promise((resolve, reject) => c.toBlob((b) => (b ? resolve(b) : reject(new Error('No image'))), 'image/png'));
  }

  $$('[data-save-ticket]').forEach((btn) => btn.addEventListener('click', async () => {
    if (!window.qrcode) return;
    const t = JSON.parse(btn.dataset.saveTicket);
    btn.disabled = true;
    try {
      const blob = await ticketImage(t);
      const file = new File([blob], `SakayCaluya-${t.ref}.png`, { type: 'image/png' });
      const iOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
      if (iOS && navigator.canShare?.({ files: [file] })) {
        await navigator.share({ files: [file], title: `Ticket ${t.ref}` });  // the share sheet's "Save Image" puts it in Photos
      } else {
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = file.name;
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 2000);
        showToast('QR ticket saved as a picture.');
      }
    } catch (err) {
      if (err.name !== 'AbortError') showToast('Could not save the picture. Take a screenshot instead.', 'error');
    } finally {
      btn.disabled = false;
    }
  }));

  // Schedules: picking a trip fills the reservation summary
  const summary = $('[data-summary]');
  if (summary) {
    $$('[data-select-trip]').forEach((btn) => {
      btn.addEventListener('click', (ev) => {
        ev.preventDefault();
        const d = JSON.parse(btn.dataset.selectTrip);
        $$('[data-s]', summary).forEach((el) => {
          el.textContent = el.dataset.s === 'pax' ? `${d.pax} × ${d.fare}` : d[el.dataset.s];
        });
        $('[data-s-href]', summary).href = d.href;
        $('.summary-empty', summary).hidden = true;
        $('.summary-filled', summary).hidden = false;
        summary.classList.add('is-active');
        document.body.classList.add('has-summary');
        $$('.trip-card.is-selected').forEach((c) => c.classList.remove('is-selected'));
        btn.closest('.trip-card').classList.add('is-selected');
      });
    });
  }

  // Booking form: live total and the ID field only for discounted fares
  const bookForm = $('#bookForm');
  if (bookForm) {
    const fare = Number(bookForm.dataset.fare);
    const update = () => {
      let total = 0;
      $$('[data-fare-select]', bookForm).forEach((sel) => {
        const opt = sel.selectedOptions[0];
        total += Math.round(fare * (100 - Number(opt.dataset.discount)) / 100);
        const box = sel.closest('.row, .walkin-pax');
        const idField = box && (box.querySelector('[data-id-field]') || box.querySelector('[data-id-input]'));
        if (idField) idField.hidden = opt.dataset.id !== '1' && !idField.querySelector?.('.is-invalid') && !idField.classList.contains('is-invalid');
      });
      $$('[data-total], [data-total-mirror]').forEach((el) => { el.textContent = money(total); });
    };
    bookForm.addEventListener('change', update);
    update();
  }

  // Fleet filter chips
  $$('[data-filter]').forEach((chip) => chip.addEventListener('click', () => {
    $$('[data-filter]').forEach((c) => c.classList.toggle('active', c === chip));
    $$('[data-type]').forEach((card) => { card.hidden = chip.dataset.filter !== 'all' && card.dataset.type !== chip.dataset.filter; });
  }));

  // Admin rail: collapse on desktop (remembered), slide-in on phones
  const layout = $('#adminLayout');
  if (layout) {
    if (store.get('adminCollapsed') === '1') layout.classList.add('collapsed');
    $('[data-admin-collapse]')?.addEventListener('click', () => {
      layout.classList.toggle('collapsed');
      store.set('adminCollapsed', layout.classList.contains('collapsed') ? '1' : '0');
    });
    $$('[data-admin-open]').forEach((b) => b.addEventListener('click', () => layout.classList.add('open')));
    $$('[data-admin-close]').forEach((b) => b.addEventListener('click', () => layout.classList.remove('open')));
    document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') layout.classList.remove('open'); });
  }

  // Check-in: phone camera QR scan where the browser supports BarcodeDetector (Android Chrome)
  const scanForm = $('[data-scan-form]');
  if (scanForm && 'BarcodeDetector' in window && navigator.mediaDevices?.getUserMedia) {
    const startBtn = $('[data-scan-start]', scanForm);
    const video = $('[data-scan-video]', scanForm);
    const input = $('input[name="reference"]', scanForm);
    startBtn.hidden = false;
    startBtn.addEventListener('click', async () => {
      try {
        const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        video.srcObject = stream;
        video.hidden = false;
        await video.play();
        const loop = async () => {
          const codes = await detector.detect(video).catch(() => []);
          const ref = codes.map((c) => c.rawValue.trim().toUpperCase()).find((v) => /^SC-[A-Z0-9]{6}$/.test(v));
          if (ref) {
            stream.getTracks().forEach((t) => t.stop());
            input.value = ref;
            scanForm.requestSubmit();
            return;
          }
          requestAnimationFrame(loop);
        };
        loop();
      } catch {
        showToast('Camera not available. Type the reference instead.', 'error');
      }
    });
  }
});
