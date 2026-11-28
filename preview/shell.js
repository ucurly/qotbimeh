// Review destinations and synthetic dialogue content stay outside WordPress packages.
const views = [
	['home', 'خانه', 'home'],
	['service', 'خدمات بیمه', 'services'],
	['dashboard', 'میز مشتری', 'user'],
	['library', 'کتابخانه اجزا', 'layers']
];
const icon = name => '<span aria-hidden="true" data-icon="' + name + '"></span>';
const viewLink = ([page, text, glyph]) => {
	const current = document.body.dataset.view === page ? ' aria-current="page"' : '';
	return '<a href="' + page + '.html"' + current + '>' + icon(glyph) + '<span>' + text + '</span></a>';
};
const nav = views.slice(0, 3).map(viewLink).join('');
document.querySelector('.islands').innerHTML = `
	<a class="wordmark island" href="home.html">${icon('compass')}قطبیمه</a>
	<nav class="nav-island island" aria-label="ناوبری اصلی">${viewLink(views[1])}<a href="home.html#journal">راهنمای بیمه</a></nav>
	<div class="utility"><button class="island circle" data-dialog="جستجو" aria-label="جستجو">${icon('search')}</button>
	<button class="island circle theme" aria-label="حالت تاریک"></button>
	<button class="island circle mobile-profile" data-dialog="پروفایل" data-message="نیکا · حساب مشتری نمونه" aria-label="پروفایل مشتری">${icon('user')}</button>
	<a class="account island" href="dashboard.html" aria-label="حساب مشتری">${icon('user')}<span>میز مشتری</span></a></div>`;
if (document.body.dataset.view !== 'index') document.querySelector('.endnote').innerHTML = '<a href="index.html">فهرست پیش‌نمایش‌ها</a>';
document.querySelector('[data-tools]').innerHTML = `
	<div class="dock"><nav class="dock-pill" aria-label="ناوبری موبایل">${nav}</nav>
	<button class="support-key" data-dialog="پشتیبانی" aria-label="پشتیبانی">${icon('support')}</button></div>
	<dialog aria-labelledby="dialog-title"><form method="dialog"><h2 id="dialog-title"></h2>
	<p class="dialog-copy"></p><div class="lookup" hidden><label>جستجو در پیش‌نمایش‌ها<input type="search"></label>
	<nav>${views.map(viewLink).join('')}</nav><p hidden>نتیجه‌ای پیدا نشد.</p></div>
	<button class="btn primary">بستن</button></form></dialog><output id="toast" role="status"></output>`;
const currentPage = document.body.dataset.view;
if (currentPage === 'home') document.querySelector('.wordmark').setAttribute('aria-current', 'page');
if (currentPage === 'dashboard') document.querySelector('.account').setAttribute('aria-current', 'page');
const lookup = document.querySelector('.lookup');
const search = lookup.querySelector('input');
search.addEventListener('input', () => {
	const links = Array.from(lookup.querySelectorAll('a'));
	links.forEach(a => a.hidden = !a.textContent.includes(search.value.trim()));
	lookup.querySelector('p').hidden = links.some(a => !a.hidden);
});
document.addEventListener('click', event => {
	const target = event.target.closest('[data-dialog]');
	if (!target) return;
	lookup.hidden = target.dataset.dialog !== 'جستجو';
	search.value = '';
	search.dispatchEvent(new Event('input'));
	const copy = document.querySelector('.dialog-copy');
	copy.textContent = target.dataset.message || ({
		'مشاوره':'در این طرح، کارشناس پس از دریافت درخواست برای بررسی نیازهای شما تماس می‌گیرد.',
		'پشتیبانی':'برای مشاهده پیام کارشناس و وضعیت مدارک، میز مشتری را باز کنید.'
	}[target.dataset.dialog] || 'این بخش نمونه‌ای از تعامل در قطبیمه است.');
	copy.hidden = !lookup.hidden;
	if (!lookup.hidden) search.focus();
});
document.addEventListener('keydown', event => {
	if (event.key === 'Escape') {
		const open = document.querySelector('details.drop[open]');
		if (open) { open.open = false; open.querySelector('summary').focus(); }
	}
});

const filePicker = document.querySelector('#local-file');
filePicker?.addEventListener('change', () => {
	const file = filePicker.files[0];
	document.querySelector('#file-status').textContent = file ? file.name + ' · انتخاب محلی' : 'در انتظار مدرک';
});
