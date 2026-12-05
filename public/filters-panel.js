const panel = document.querySelector('.catalog-options');
if (panel) {
  const close = panel.querySelector('.filter-close');
  const summary = panel.querySelector('summary');
  const mobile = matchMedia('(max-width: 680px)');
  function dismiss() {
    panel.open = false;
    summary.focus();
  }
  close.addEventListener('click', dismiss);
  panel.addEventListener('keydown', event => {
    if (event.key === 'Escape' && panel.open) dismiss();
  });
  panel.addEventListener('toggle', () => {
    if (mobile.matches && panel.open) close.focus();
  });
}
