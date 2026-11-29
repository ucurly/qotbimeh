document.querySelector('.qb-art-picker')?.addEventListener('click', event => {
	const field = event.currentTarget.closest('p').querySelector('input');
	const picker = wp.media({
		title: event.currentTarget.textContent,
		library: { type: 'image' },
		multiple: false
	});
	picker.on('select', () => {
		field.value = picker.state().get('selection').first().id;
		field.dispatchEvent(new Event('change', { bubbles: true }));
	});
	picker.open();
});
