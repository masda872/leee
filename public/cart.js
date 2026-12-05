let cartRequest = Promise.resolve();
document.querySelectorAll('[data-cart-add]').forEach(form => {
  const button = form.querySelector('button');
  const link = document.querySelector('#cart-link');
  const status = form.querySelector('.cart-status');
  let pending = false;
  const radios = [...form.elements].filter(field => field.type === 'radio');
  const initiallyDisabled = button.disabled;
  function refresh() {
    if (!radios.length) { button.disabled = pending || initiallyDisabled; return; }
    const radio = radios.find(field => field.checked);
    button.disabled = pending || radio.dataset.ready !== '1';
    document.querySelector('#concentration').textContent = radio.dataset.concentration;
    document.querySelector('#price').textContent = radio.dataset.price + ' · ' + radio.dataset.stock + ' · Артикул ' + radio.dataset.sku;
  }
  radios.forEach(r => r.addEventListener('change', refresh));
  async function fly() {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || !Element.prototype.animate) return;
    const photo = (form.closest('article') || form.closest('.detail')).querySelector('img');
    const from = button.getBoundingClientRect();
    const to = link.getBoundingClientRect();
    const x = Math.min(innerWidth - 52, Math.max(4, to.left));
    const y = Math.max(8, to.top);
    const ghost = photo.cloneNode();
    ghost.className = 'cart-flight';
    ghost.alt = '';
    ghost.style.left = from.left + 'px';
    ghost.style.top = from.top + 'px';
    document.body.append(ghost);
    try {
      const dx = x - from.left;
      const dy = y - from.top;
      const frames = Array.from({length: 31}, (_, i) => {
        const t = i / 30;
        const lift = Math.min(88, Math.abs(dx) * .2 + 20) * 4 * t * (1 - t);
        return {
          transform: `translate(${dx*t}px, ${dy*t-lift}px) scale(${1-.72*t})`,
          opacity: Math.min(1, t*9, (1-t)*5)
        };
      });
      await ghost.animate(frames, {duration: 820, easing: 'cubic-bezier(.32,0,.2,1)'}).finished;
    } finally { ghost.remove(); }
  }
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (pending) return;
    pending = true;
    button.disabled = true;
    status.textContent = '';
    const previousRequest = cartRequest;
    let release;
    cartRequest = new Promise(resolve => { release = resolve; });
    try {
      await previousRequest;
      const response = await fetch(form.getAttribute('action'), {method:'POST', body:new FormData(form), headers:{'X-Cart-View':'count'}});
      const result = await response.json();
      if (!response.ok) {
        status.textContent = result.error;
        return;
      }
      link.querySelector('.cart-count').textContent = result.count;
      link.setAttribute('aria-label', 'Корзина, товаров: ' + result.count);
      void fly().catch(() => {});
    } catch {
      status.textContent = 'Не удалось подтвердить добавление товара.';
    } finally {
      release();
      pending = false;
      refresh();
    }
  });
  window.addEventListener('pageshow', refresh);
});
