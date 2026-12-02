document.addEventListener('DOMContentLoaded', () => {
    const body = document.querySelector('.qb-channel-admin textarea[name=body]');
    if (!body) return;
    const preview = document.querySelector('[data-preview]');
    const values = JSON.parse(preview.dataset.preview);
    function render() {
        const sample = body.value.replace(/\{\{([a-z_]+)\}\}/g, (_, key) => values[key] || '…');
        const units = sample.length;
        preview.textContent = sample + ' · برآورد یونیکد: ' + (units <= 70 ? 1 : Math.ceil(units / 67)) + ' بخش';
    }
    body.addEventListener('input', render);
    document.querySelectorAll('[data-variable]').forEach(button => button.addEventListener('click', () => {
        body.setRangeText('{{' + button.dataset.variable + '}}', body.selectionStart, body.selectionEnd, 'end');
        body.focus(); render();
    }));
    render();
});
