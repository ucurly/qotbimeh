// Synthetic examples for the local review page.
const rows = [
	['بیمه درمان','در حال بررسی', '۲ از ۳'],
	['بیمه خودرو','تکمیل شده', '۳ از ۳'],
	['بیمه اموال','منتظر مدرک', '۱ از ۲'],
	['بیمه مسئولیت','در حال بررسی', '۲ از ۳']
];
const find = id => document.getElementById(id);
function renderRows(page = 0) {
	const openOnly = document.querySelector('[name=scope]:checked').value === 'open';
	const matches = rows.filter(row => row[0].includes(find('filter').value.trim()) && (!openOnly || row[1] !== 'تکمیل شده'));
	find('empty').hidden = matches.length > 0;
	find('records').replaceChildren(...matches.slice(page*2,page*2+2).map(row => {
		const tr = document.createElement('tr');
		row.forEach(value => { tr.insertCell().textContent = value; });
		return tr;
	}));
	document.querySelectorAll('[data-page]').forEach(btn => {
		const i = Number(btn.dataset.page);
		btn.disabled = i*2 >= matches.length;
		if (i === page) btn.setAttribute('aria-current','page');
		else btn.removeAttribute('aria-current');
	});
}
renderRows();
document.querySelectorAll('[name=scope]').forEach(input => input.onchange = () => renderRows());
find('filter').oninput = () => renderRows();
document.querySelectorAll('[data-page]').forEach(btn => btn.onclick = () => renderRows(Number(btn.dataset.page)));
const form = find('forms').querySelector('form');
const notice = form.querySelector('.notice');
form.addEventListener('invalid', () => {
	notice.classList.add('error');
	notice.textContent = 'نام، کد شش‌رقمی و تأیید اطلاعات را بررسی کنید.';
}, true);
form.oninput = () => {
	form.querySelector('progress').value = [...form.querySelectorAll('[required]')].filter(el => el.validity.valid).length;
	notice.textContent = '';
};
form.querySelector('[type=file]').onchange = event => {
	form.querySelector('output').textContent = event.target.files[0]?.name || '';
};
let timeout;
form.onsubmit = async event => {
	event.preventDefault();
	const submit = form.querySelector('button[type=submit], button:not([type])');
	if (submit.disabled) return;
	submit.disabled = true;
	submit.setAttribute('aria-busy', 'true');
	submit.textContent = 'در حال بررسی';
	await new Promise(resolve => setTimeout(resolve, 400));
	submit.disabled = false;
	submit.removeAttribute('aria-busy');
	submit.textContent = 'ثبت نمونه';
	notice.classList.remove('error');
	notice.textContent = 'فرم نمونه تکمیل شد.';
	find('toast').textContent = 'اطلاعات نمونه تأیید شد';
	clearTimeout(timeout);
	timeout = setTimeout(() => find('toast').textContent = '', 3500);
};
