function money(paise) {
  const digits = paise % 100 ? 2 : 0;
  return '₹' + (paise / 100).toLocaleString('en-IN', {minimumFractionDigits: digits, maximumFractionDigits: digits});
}

for (const button of document.querySelectorAll('[data-dialog]')) {
  button.addEventListener('click', () => document.getElementById(button.dataset.dialog).showModal());
}
for (const dialog of document.querySelectorAll('dialog')) {
  dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', event => {
    const rect = dialog.getBoundingClientRect();
    if (event.clientX < rect.left || event.clientX > rect.right ||
        event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
  });
}

const rail = document.querySelector('.rail');
if (rail && document.querySelector('.rail-tools')) {
  const prev = document.querySelector('.prev');
  const next = document.querySelector('.next');
  const refresh = () => {
    prev.disabled = rail.scrollLeft <= 1;
    next.disabled = rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 1;
    prev.hidden = next.hidden = rail.scrollWidth <= rail.clientWidth;
  };
  for (const button of [prev, next]) {
    button.addEventListener('click', () => {
      const step = rail.firstElementChild.offsetWidth + parseFloat(getComputedStyle(rail).columnGap);
      rail.scrollBy({left: button === prev ? -step : step,
        behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
    });
  }
  rail.addEventListener('scroll', refresh, {passive:true});
  new ResizeObserver(refresh).observe(rail);
  refresh();
}

const storageKey = 'vayuro:wishlist';
function readSaved() {
  try {
    const data = JSON.parse(localStorage.getItem(storageKey));
    if (Array.isArray(data)) return new Set(data);
  } catch {}
  return new Set();
}
let saved = readSaved();
function refreshSaved() {
  document.querySelector('.saved-link')?.classList.toggle('active', saved.size > 0);
  for (const b of document.querySelectorAll('[data-save]')) {
    b.setAttribute('aria-pressed', String(saved.has(b.dataset.save)));
  }
  const list = document.querySelector('[data-wishlist]');
  if (!list) return;
  for (const card of list.querySelectorAll('[data-slug]')) card.hidden = !saved.has(card.dataset.slug);
  list.querySelector('.empty').hidden = !!list.querySelector('[data-slug]:not([hidden])');
}
for (const b of document.querySelectorAll('[data-save]')) {
  b.addEventListener('click', () => {
    const slug = b.dataset.save;
    if (!saved.delete(slug)) saved.add(slug);
    try {
      localStorage.setItem(storageKey, JSON.stringify([...saved]));
    } catch {
      alert('Allow storage in this browser to save your wishlist.');
      saved = readSaved();
    }
    refreshSaved();
  });
}
window.addEventListener('storage', () => { saved = readSaved(); refreshSaved(); });
window.addEventListener('pageshow', () => { saved = readSaved(); refreshSaved(); });
refreshSaved();

function setupGallery(gallery) {
  const galleries = JSON.parse(gallery.dataset.galleries);
  const main = gallery.querySelector('[data-main-image]');
  const thumbs = gallery.querySelector('.thumbs');
  const viewer = gallery.querySelector('.viewer');
  const large = viewer.querySelector('img');
  const zoomArea = viewer.querySelector('.zoom-area');
  const zoomToggle = viewer.querySelector('.zoom-toggle');
  const controls = viewer.querySelector('.viewer-controls');
  let photos, index;

  function zoom(active, x = .5, y = .5) {
    zoomArea.classList.toggle('magnified', active);
    zoomToggle.setAttribute('aria-pressed', String(active));
    zoomToggle.textContent = active ? '1×' : '2×';
    zoomArea.scrollLeft = active ? x * large.clientWidth - zoomArea.clientWidth / 2 : 0;
    zoomArea.scrollTop = active ? y * large.clientHeight - zoomArea.clientHeight / 2 : 0;
  }
  zoomToggle.addEventListener('click', () => zoom(!zoomArea.classList.contains('magnified')));
  large.addEventListener('click', event => zoom(!zoomArea.classList.contains('magnified'),
    event.offsetX / large.clientWidth, event.offsetY / large.clientHeight));

  function show(i) {
    index = (i + photos.length) % photos.length;
    const [src, alt] = photos[index];
    main.src = src;
    main.alt = alt;
    if (viewer.open) {
      zoom(false);
      large.src = src;
      large.alt = alt;
      controls.querySelector('span').textContent = (index + 1) + ' / ' + photos.length;
    }
    [...thumbs.children].forEach((btn,n) => btn.setAttribute('aria-pressed', String(n === index)));
    const selected = thumbs.children[index];
    if (selected && thumbs.scrollWidth > thumbs.clientWidth) {
      thumbs.scrollLeft = selected.offsetLeft - (thumbs.clientWidth - selected.offsetWidth) / 2;
    }
  }
  gallery.querySelector('.enlarge').addEventListener('click', () => {
    viewer.showModal();
    show(index);
  });
  for (const button of controls.querySelectorAll('[data-change]')) {
    button.addEventListener('click', () => show(index + Number(button.dataset.change)));
  }
  gallery.addEventListener('keydown', event => {
    if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
    event.preventDefault();
    show(index + (event.key === 'ArrowRight' ? 1 : -1));
    if (thumbs.contains(event.target)) thumbs.children[index].focus({preventScroll:true});
  });
  for (const target of [main,large]) {
    let start;
    target.addEventListener('touchstart', e => {
      start = e.touches.length === 1 ? e.touches[0] : null;
    }, {passive:true});
    target.addEventListener('touchend', e => {
      if (!start || photos.length < 2 || (target === large && zoomArea.classList.contains('magnified'))) return;
      const dx = e.changedTouches[0].clientX - start.clientX;
      const dy = e.changedTouches[0].clientY - start.clientY;
      if (Math.abs(dx) > Math.max(35, Math.abs(dy)*1.5)) {
        if(e.cancelable) e.preventDefault();
        show(index + (dx < 0 ? 1 : -1));
      }
      start = null;
    }, {passive:false});
  }
  return id => {
    photos = Object.entries(galleries[id]);
    thumbs.replaceChildren();
    controls.hidden = thumbs.hidden = photos.length < 2;
    if (!thumbs.hidden) photos.forEach(([src,alt], i) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'plain';
      const thumbnail = new Image();
      thumbnail.src = src.replace(/^(\/assets\/products\/B0[A-Z0-9]{8}-[1-6])\.webp$/, '$1-sm.webp');
      thumbnail.alt = alt;
      button.append(thumbnail);
      button.addEventListener('click', () => show(i));
      thumbs.append(button);
    });
    show(0);
  };
}

const details = document.querySelector('[data-product]');
if (details) {
  const quantity = document.getElementById('qty');
  const loadGallery = setupGallery(details.querySelector('.gallery'));
  loadGallery(details.querySelector('.variantbtn[aria-pressed=true]').dataset.id);
  for (const option of details.querySelectorAll('.variantbtn')) {
    option.addEventListener('click', () => {
      const data = option.dataset;
      details.querySelector('[aria-pressed=true].variantbtn')?.setAttribute('aria-pressed','false');
      option.setAttribute('aria-pressed','true');
      details.querySelector('[name=variant_id]').value = data.id;
      details.querySelector('[data-price]').textContent = money(Number(data.price));
      details.querySelector('span[data-option]').textContent = data.option;
      details.querySelector('.selection span').textContent = data.option;
      details.querySelector('.selection strong').textContent = money(Number(data.price));
      details.querySelector('span[data-sku]').textContent = data.sku;
      details.querySelector('[data-stock]').textContent = data.avail + ' available';
      details.querySelector('[data-add]').disabled = Number(data.avail) < 1;
      quantity.max = Math.min(20, Number(data.avail));
      quantity.value = Math.min(Number(quantity.max), Math.max(1, Number(quantity.value)));
      const saving = details.querySelector('[data-saving]');
      saving.replaceChildren();
      const mrp = Number(data.mrp);
      if(mrp > Number(data.price)) {
        const original = document.createElement('s');
        original.textContent = money(mrp);
        original.setAttribute('aria-label','MRP ' + money(mrp));
        const discount = document.createElement('span');
        discount.textContent = Math.round(100 * (1 - data.price/mrp)) + '% off';
        saving.append(original,discount);
      }
      loadGallery(data.id);
      const url = new URL(location.href);
      url.searchParams.set('variant', data.id);
      history.replaceState(null, '', url);
      document.title = details.querySelector('h1').textContent + ' – ' + data.option + ' | VAYURO';
    });
  }
  for (const button of details.querySelectorAll('[data-step]')) {
    button.addEventListener('click', () => button.dataset.step === '1' ? quantity.stepUp() : quantity.stepDown());
  }
}

async function copyText(id) {
  const el = document.getElementById(id);
  if (!el) return;
  try {
    await navigator.clipboard.writeText(el.textContent.trim());
    el.classList.add('copied');
  } catch {
    window.getSelection().selectAllChildren(el);
  }
}
document.addEventListener('submit', event => {
  const form = event.target;
  if (!form.hasAttribute('data-once')) return;
  if (form.dataset.done) return event.preventDefault();
  form.dataset.done = '1';
  const submit = event.submitter;
  if (submit) submit.disabled = true;
});
window.addEventListener('pageshow', () => {
  for (const form of document.querySelectorAll('[data-once][data-done]')) {
    delete form.dataset.done;
    form.querySelectorAll('button').forEach(b => b.disabled = false);
  }
});
