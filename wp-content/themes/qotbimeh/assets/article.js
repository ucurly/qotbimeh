const article = document.querySelector('.reading-page');
if (article) {
    const share = document.querySelector('[data-share-article]');
    if (share && (navigator.share || navigator.clipboard)) {
        share.hidden = false;
        share.addEventListener('click', async () => {
            const url = document.querySelector('link[rel=canonical]')?.href || location.href;
            try {
                if (navigator.share) await navigator.share({title: document.title, url});
                else await navigator.clipboard.writeText(url);
                if (!navigator.share) share.nextElementSibling.textContent = 'پیوند کپی شد.';
            } catch (error) {
                if (error.name !== 'AbortError') share.nextElementSibling.textContent = 'برای کپی، نشانی صفحه را انتخاب کنید.';
            }
        });
    }
    const toc = article.querySelector('[data-article-toc]');
    const headings = [...article.querySelectorAll('.prose h2,.prose h3')];
    if (toc && headings.length >= 4) {
        const list = document.createElement('ol');
        headings.forEach((heading, i) => {
            if (!heading.id) {
                let id = 'article-heading-' + i;
                while (document.getElementById(id)) id += '-section';
                heading.id = id;
            }
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = '#' + encodeURIComponent(heading.id);
            link.textContent = heading.textContent;
            item.append(link);
            list.append(item);
        });
        toc.append(list);
        toc.hidden = false;
    }
}
