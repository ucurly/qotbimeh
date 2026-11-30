(() => {
	const resend = document.querySelector('[data-resend]');
	if (resend) {
		const until = Date.now() + Number(resend.dataset.resend) * 1000;
		const label = resend.textContent;
		function update() {
			const seconds = Math.max(0, Math.ceil((until - Date.now()) / 1000));
			resend.disabled = seconds > 0;
			resend.textContent = seconds ? label + ' (' + seconds.toLocaleString('fa-IR') + ')' : label;
			if (seconds) window.setTimeout(update, 1000);
		}
		update();
	}
	document.querySelectorAll('.identity-panel form').forEach(form => form.addEventListener('submit', () => {
		const button = form.querySelector('button');
		button.disabled = true;
		button.setAttribute('aria-busy', 'true');
	}));
})();
