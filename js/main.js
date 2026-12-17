(() => {
  'use strict';

  const FORM_ENDPOINT = 'api/participate.php';

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  let calm = motion.matches;

  /* ---- Préparation des animations ---- */
  $$('.title path').forEach((p, i) => p.style.setProperty('--i', i));
  $$('.step').forEach((s, i) => s.style.setProperty('--i', i));
  $$('.form .field').forEach((f, i) => f.style.setProperty('--i', i));
  // Découpage par mot uniquement : isoler une lettre casserait les liaisons arabes.
  $$('.reveal-words').forEach(el => {
    let i = 0;
    (el.children.length ? [...el.children] : [el]).forEach(line => {
      const words = line.textContent.trim().split(/\s+/);
      line.textContent = '';
      words.forEach((w, n) => {
        const s = document.createElement('span');
        s.className = 'w';
        s.style.setProperty('--i', i++);
        s.textContent = w;
        line.append(n ? ' ' : '', s);
      });
    });
  });

  const countUp = el => {
    const end = +el.textContent, t0 = performance.now() + 250, ms = 1000;
    const tick = t => {
      const p = Math.min(Math.max((t - t0) / ms, 0), 1);
      el.textContent = Math.round(end * (1 - (1 - p) ** 3));
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  };

  // Déclenche un peu avant que l'élément soit bien visible, pour que l'animation soit déjà lancée.
  const io = new IntersectionObserver(entries => entries.forEach(e => {
    if (!e.isIntersecting) return;
    io.unobserve(e.target);
    e.target.classList.add('in');
    const n = $('.n', e.target);
    if (n && !calm) countUp(n);
  }), { threshold: .15, rootMargin: '0px 0px -6% 0px' });
  $$('.reveal-words, .prizes-sub, .steps, .slot, .form, .gifts, .foot-logo').forEach(el => io.observe(el));

  /* ---- Navigation + parallaxe du hero ---- */
  const nav = $('.nav'), links = $$('a', nav), hero = $('.hero');
  const targets = links.map(a => $(a.hash));
  let queued = false;
  const onScroll = () => {
    queued = false;
    const y = scrollY;
    nav.classList.toggle('is-stuck', y > 24);
    // Parallaxe : seulement tant que le hero est à l'écran.
    if (!calm && y < hero.offsetHeight) hero.style.setProperty('--py', y.toFixed(1));
    let cur = 0;
    targets.forEach((t, i) => { if (t.getBoundingClientRect().top < innerHeight * .4) cur = i; });
    links.forEach((a, i) => {
      a.classList.toggle('is-active', i === cur);
      if (i === cur) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
    });
  };
  addEventListener('scroll', () => {
    if (!queued) { queued = true; requestAnimationFrame(onScroll); }
  }, { passive: true });
  motion.addEventListener?.('change', e => {
    calm = e.matches;
    if (calm) hero.style.removeProperty('--py'); else onScroll();
  });
  onScroll();

  /* ---- Photo ---- */
  const form = $('#form'), photo = $('#photo'), drop = $('#drop');
  const thumb = $('.thumb', drop), dropText = $('.drop-text', drop), placeholder = dropText.textContent;
  let url = null;
  const showPhoto = () => {
    const f = photo.files[0];
    if (url) URL.revokeObjectURL(url);
    url = null;
    drop.classList.toggle('has-file', !!f);
    dropText.textContent = f ? f.name : placeholder;
    thumb.hidden = !(f && f.type.startsWith('image/'));
    if (!thumb.hidden) thumb.src = url = URL.createObjectURL(f);
  };
  photo.addEventListener('change', showPhoto);
  ['dragenter', 'dragover'].forEach(t => drop.addEventListener(t, () => drop.classList.add('is-over')));
  ['dragleave', 'drop'].forEach(t => drop.addEventListener(t, () => drop.classList.remove('is-over')));

  /* ---- Validation ---- */
  // Accepte aussi les chiffres arabes (٠-٩).
  const digits = s => s.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[\s.\-()]/g, '');
  const filled = msg => el => el.value.trim() ? '' : msg;
  const rules = {
    firstName: filled('اكتبوا الاسم'),
    lastName: filled('اكتبوا اللقب'),
    address: filled('اكتبوا العنوان'),
    phone: el => /^(0|\+213|00213)[567]\d{8}$/.test(digits(el.value)) ? '' : 'اكتبوا رقم هاتف صحيح من 10 أرقام',
    age: el => { const n = digits(el.value); return /^\d{1,3}$/.test(n) && +n > 0 && +n < 120 ? '' : 'اكتبوا العمر بالأرقام'; },
    wilaya: filled('اكتبوا الولاية'),
    photo: el => !el.files[0] ? 'أضيفوا صورة المشاركة' : el.files[0].type.startsWith('image/') ? '' : 'اختاروا ملف صورة',
    agree: el => el.checked ? '' : 'يجب الموافقة على قواعد المسابقة'
  };
  const show = (id, msg) => {
    const el = form.elements[id], field = el.closest('.field'), err = $('#' + id + '-e');
    // Retire puis remet la classe pour que la secousse se rejoue à chaque envoi raté.
    field.classList.remove('bad');
    if (msg) { void field.offsetWidth; field.classList.add('bad'); }
    err.textContent = msg;
    el.setAttribute('aria-invalid', String(!!msg));
    el.setAttribute('aria-describedby', err.id);
    return !msg;
  };
  const check = id => show(id, rules[id](form.elements[id]));
  Object.keys(rules).forEach(id => {
    const el = form.elements[id];
    const recheck = () => { if (el.closest('.field').classList.contains('bad')) check(id); };
    el.addEventListener('input', recheck);
    el.addEventListener('change', recheck);
  });

  /* ---- Envoi ---- */
  // Réduit la photo à 2000px en JPEG : envoi rapide en 4G, et sans position GPS.
  const lighten = async file => {
    try {
      const img = await createImageBitmap(file);
      const k = Math.min(1, 2000 / Math.max(img.width, img.height));
      const c = document.createElement('canvas');
      c.width = Math.round(img.width * k);
      c.height = Math.round(img.height * k);
      const x = c.getContext('2d');
      x.fillStyle = '#fff';
      x.fillRect(0, 0, c.width, c.height);
      x.drawImage(img, 0, 0, c.width, c.height);
      return await new Promise(ok => c.toBlob(b => ok(b || file), 'image/jpeg', .85));
    } catch { return file; }
  };
  const status = $('#status'), btn = $('.cta');
  const say = (text, bad) => { status.textContent = text; status.classList.toggle('is-bad', !!bad); };
  form.addEventListener('submit', async e => {
    e.preventDefault();
    say('');
    const wrong = Object.keys(rules).filter(id => !check(id));
    if (wrong.length) { form.elements[wrong[0]].focus(); return; }
    btn.disabled = true;
    say('جاري الإرسال...');
    try {
      const data = new FormData(form);
      data.set('phone', digits(data.get('phone')));
      data.set('age', digits(data.get('age')));
      data.set('photo', await lighten(photo.files[0]), 'photo');
      const r = await fetch(FORM_ENDPOINT, { method: 'POST', body: data });
      const res = await r.json();
      if (!res.ok) {
        const ids = Object.keys(res.errors || {}).filter(id => rules[id]);
        ids.forEach(id => show(id, res.errors[id]));
        say(res.message || '', true);
        if (ids.length) form.elements[ids[0]].focus();
        return;
      }
      form.reset();
      showPhoto();
      say('تم تسجيل مشاركتكم. حظ موفق!');
      confetti();
    } catch {
      say('لم يتم إرسال المشاركة. تحققوا من الاتصال ثم اضغطوا على «أشارك الآن» من جديد.', true);
    } finally {
      btn.disabled = false;
    }
  });

  function confetti() {
    if (calm) return;
    const c = document.createElement('canvas'), x = c.getContext('2d');
    c.className = 'confetti';
    document.body.append(c);
    c.width = innerWidth;
    c.height = innerHeight;
    const b = btn.getBoundingClientRect();
    const colors = ['#0089ce', '#2ec4ff', '#61a60e', '#74b814', '#272a90', '#ffc60b'];
    const bits = Array.from({ length: 130 }, (_, i) => ({
      x: b.left + b.width / 2, y: b.top, vx: (Math.random() - .5) * 17, vy: -7 - Math.random() * 13,
      s: 6 + Math.random() * 8, a: Math.random() * 6, va: (Math.random() - .5) * .35, c: colors[i % colors.length]
    }));
    let f = 0;
    (function draw() {
      x.clearRect(0, 0, c.width, c.height);
      bits.forEach(p => {
        p.vy += .38; p.vx *= .99; p.x += p.vx; p.y += p.vy; p.a += p.va;
        x.save(); x.translate(p.x, p.y); x.rotate(p.a); x.fillStyle = p.c;
        x.fillRect(-p.s / 2, -p.s / 4, p.s, p.s / 2); x.restore();
      });
      if (++f < 170) requestAnimationFrame(draw); else c.remove();
    })();
  }
})();