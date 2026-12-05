const checkout = document.querySelector('#checkout');
const checkoutButton = checkout?.querySelector('button');
let updates = Promise.resolve();
let pendingUpdates = 0;

checkout?.elements.phone.addEventListener('input', event => {
  event.target.value = event.target.value.replace(/[^0-9]/g, '');
});

document.querySelectorAll('.cart-line form').forEach(form => {
  const input = form.elements.qty;
  const line = form.closest('.cart-line');
  const status = form.querySelector('.cart-status');

  input.addEventListener('input', () => {
    input.value = input.value.replace(/[^0-9]/g, '');
  });
  input.addEventListener('change', save);
  input.addEventListener('keydown', event => {
    if (event.key !== 'Enter') return;
    event.preventDefault();
    save();
  });
  form.addEventListener('submit', event => {
    if (event.submitter?.value === 'remove') return;
    event.preventDefault();
    save();
  });

  function save() {
    if (input.disabled) return;
    const quantity = input.value;
    if (!input.checkValidity()) {
      input.value = line.querySelector('[data-line-qty]').textContent;
      status.textContent = 'Введите количество от 1 до 9999.';
      return;
    }
    if (quantity === line.querySelector('[data-line-qty]').textContent) return;
    pendingUpdates++;
    if (checkoutButton) checkoutButton.disabled = true;
    input.disabled = true;
    const data = new FormData(form);
    data.set('qty', quantity);
    data.set('action', 'set');
    updates = updates.then(async () => {
      try {
        const response = await fetch(form.getAttribute('action') || location.href, {method:'POST', body:data, headers:{'X-Cart-View':'count'}});
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        const row = result.lines[line.dataset.offer];
        line.querySelector('[data-line-qty]').textContent = row.qty;
        line.querySelector('[data-line-sum]').textContent = row.sum;
        document.querySelector('#cart-total').textContent = result.total;
        if (checkout) {
          checkout.elements.snapshot.value = result.snapshot;
          document.querySelector('#pickup-total').textContent = result.total;
          document.querySelector('#delivery-total').textContent = result.delivery_total
            ? 'С доставкой по Москве — ' + result.delivery_total + '.'
            : 'Доставка по Москве от 1 000 ₽.';
        }
        status.textContent = '';
      } catch (error) {
        input.value = line.querySelector('[data-line-qty]').textContent;
        status.textContent = error.message || 'Не удалось изменить количество.';
      } finally {
        input.disabled = false;
        pendingUpdates--;
        if (checkoutButton) checkoutButton.disabled = pendingUpdates > 0;
      }
    });
  }
});
