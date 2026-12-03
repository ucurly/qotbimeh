document.addEventListener('click', event => {
    const button = event.target.closest('[data-add-line]');
    if (!button) return;
    const rows = button.form.querySelectorAll('.finance-line');
    if (rows.length >= 30) return;
    const row = rows[0].cloneNode(true);
    row.querySelectorAll('input').forEach(input => {
        input.name = input.name.replace(/\[\d+\]/, '[' + rows.length + ']');
        input.value = input.name.endsWith('[quantity]') ? '1' : input.name.endsWith('[discount]') ? '0' : '';
    });
    button.before(row);
    row.querySelector('input').focus();
    button.disabled = rows.length + 1 >= 30;
});
