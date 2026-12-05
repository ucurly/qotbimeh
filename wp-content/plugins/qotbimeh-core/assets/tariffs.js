document.addEventListener('click', event => {
    const button = event.target.closest('[data-add],[data-remove]');
    if (!button) return;
    const container = button.form.querySelector('[data-rules]');
    if (button.hasAttribute('data-add') && container.children.length < 200) {
        const row = container.firstElementChild.cloneNode(true);
        row.querySelectorAll('input,select').forEach(el => {el.value = el.name.endsWith('[type]') ? 'add' : '';});
        container.append(row);
        row.querySelector('input').focus();
    } else if (button.hasAttribute('data-remove') && container.children.length > 1) {
        button.closest('fieldset').remove();
    }
    [...container.children].forEach((row,i) => {
        row.querySelector('legend').textContent = 'قاعده ' + (i+1);
        row.querySelectorAll('input,select').forEach(el => {el.name = el.name.replace(/rules\[\d+\]/,'rules['+i+']');});
    });
});
