(() => {
	const script = document.currentScript;
	const root = document.querySelector('.qb');
	if (!root) return;
	const sprite = new URL('icons/', script.src);
	const svgNS = 'http://www.w3.org/2000/svg';

	function drawIcon(host, name) {
		const svg = document.createElementNS(svgNS, 'svg');
		const use = document.createElementNS(svgNS, 'use');
		use.setAttribute('href', new URL('solar.svg#' + name, sprite));
		svg.setAttribute('aria-hidden', 'true');
		svg.append(use);
		host.replaceChildren(svg);
	}
	// Reusable service tile. The caller supplies local artwork and Persian copy.
	if (!customElements.get('qb-service')) customElements.define('qb-service', class extends HTMLElement {
		connectedCallback() {
			if (this.firstElementChild) return;
			const tile = document.createElement('button');
			tile.type = 'button';
			tile.className = 'service';
			tile.dataset.dialog = this.getAttribute('label');
			tile.innerHTML = '<span class="art"><img alt="" loading="lazy"></span><span class="cardfoot"><span><strong></strong><small></small></span><span data-icon="left"></span></span>';
			tile.querySelector('img').src = this.getAttribute('image');
			tile.querySelector('strong').textContent = this.getAttribute('label');
			tile.querySelector('small').textContent = this.getAttribute('detail');
			drawIcon(tile.querySelector('[data-icon]'), 'left');
			this.append(tile);
		}
	});

	root.querySelectorAll('[data-icon]').forEach(el => drawIcon(el, el.dataset.icon));

	root.querySelectorAll('.prose details > summary,.site-disclosure > summary').forEach(summary => {
		const indicator = document.createElement('span');
		indicator.className = 'disclosure-icon';
		drawIcon(indicator, 'left');
		summary.append(indicator);
	});
	const theme = root.querySelector('.theme');
	function applyTheme(mode) {
		root.dataset.theme = mode;
		if (theme) {
			drawIcon(theme, mode === 'dark' ? 'sun' : 'moon');
			theme.setAttribute('aria-pressed', String(mode === 'dark'));
		}
	}
	let mode = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
	if (['light', 'dark'].includes(root.dataset.appearance)) mode = root.dataset.appearance;
	try { mode = localStorage.getItem('qotbimeh-theme') || mode; } catch {}
	applyTheme(mode);
	theme?.addEventListener('click', () => {
		applyTheme(root.dataset.theme === 'dark' ? 'light' : 'dark');
		try { localStorage.setItem('qotbimeh-theme', root.dataset.theme); } catch {}
	});

	for (const group of root.querySelectorAll('[role=tablist]')) {
		const tabs = Array.from(group.querySelectorAll('[role=tab]'));
		const activate = selected => tabs.forEach(tab => {
			const active = selected === tab;
			tab.setAttribute('aria-selected', String(active));
			tab.tabIndex = active ? 0 : -1;
			document.getElementById(tab.getAttribute('aria-controls')).hidden = !active;
		});
		tabs.forEach((tab, i) => {
			tab.addEventListener('click', () => activate(tab));
			tab.addEventListener('keydown', event => {
				const target = { ArrowLeft:(i+1)%tabs.length, ArrowRight:(i+tabs.length-1)%tabs.length, Home:0, End:tabs.length-1 }[event.key];
				if (target === undefined) return;
				event.preventDefault();
				activate(tabs[target]);
				tabs[target].focus();
			});
		});
	}
	const dialog = root.querySelector('dialog');
	root.addEventListener('click', event => {
		const modal = event.target.closest('[data-modal]');
		if (modal) {
			const target = document.getElementById(modal.dataset.modal);
			if (target instanceof HTMLDialogElement) {
				target.showModal();
				target.querySelector('input[type=search]')?.focus();
			}
			return;
		}
		const trigger = event.target.closest('[data-dialog]');
		if (trigger && dialog) {
			dialog.querySelector('h2').textContent = trigger.dataset.dialog;
			dialog.showModal();
		}
	});
	root.querySelectorAll('dialog').forEach(modal => {
		modal.addEventListener('keydown', event => {
			if (event.key === 'Escape') {
				event.preventDefault();
				modal.close();
			}
		});
		modal.addEventListener('click', event => {
			const bounds = modal.getBoundingClientRect();
			if (event.target === modal && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) {
				modal.close();
			}
		});
	});
})();
