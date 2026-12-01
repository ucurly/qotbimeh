document.querySelectorAll('.work-shell form').forEach(form => form.addEventListener('submit', event => {
  if (form.querySelector('[name="intent"]')?.value === 'export') return;
  event.submitter?.setAttribute('aria-busy', 'true');
}));
