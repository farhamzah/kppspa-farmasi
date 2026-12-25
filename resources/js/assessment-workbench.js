const scoreRows = (form) => [...form.querySelectorAll('[data-criterion]')];
const firstUnanswered = (form) => scoreRows(form).find(row =>
    !row.querySelector('input:checked, [data-auto-score]'));
const firstMissingRecommendation = (form) => [...form.querySelectorAll('fieldset')].find(group =>
    group.querySelector('input[name^="recommendations["]') && !group.querySelector('input:checked'));

const updateRubric = (form) => {
    const output = form?.querySelector('[data-assessment-total]');
    if (!output || form.dataset.assessmentLocked === 'true') return;

    let answered = 0;
    const subtotals = new Map();
    const total = scoreRows(form).reduce((sum, row) => {
        const selected = row.querySelector('input:checked')?.value;
        const automatic = row.querySelector('[data-auto-score]')?.dataset.autoScore;
        if (selected || automatic) answered++;
        const points = Number(row.dataset.weight) * Number(selected ?? automatic ?? 0) / 5;
        const section = row.closest('[data-pbf-section]');
        if (section) subtotals.set(section, (subtotals.get(section) ?? 0) + points);
        return sum + points;
    }, 0);
    output.textContent = total.toFixed(2);
    subtotals.forEach((points, section) => {
        section.querySelector('[data-pbf-subtotal]').textContent = points.toFixed(2);
    });
    form.querySelectorAll('[data-pbf-count]').forEach(counter => counter.textContent = answered);
    const footerTotal = form.querySelector('[data-pbf-total]');
    if (footerTotal) footerTotal.textContent = output.textContent;
};

const showText = (element, value = '') => {
    element.textContent = value;
    element.classList.toggle('hidden', !value);
};

function enhanceWorkbench(root) {
    const drawer = root.querySelector('[data-score-workbench]');
    if (!drawer?.showModal || !window.fetch) return;

    const body = drawer.querySelector('[data-workbench-body]');
    const heading = drawer.querySelector('#score-workbench-title');
    const error = drawer.querySelector('[data-workbench-error]');
    const success = drawer.querySelector('[data-workbench-success]');
    const notice = root.querySelector('[data-workbench-notice]');
    const toolbar = drawer.querySelector('[data-workbench-toolbar]');
    const save = drawer.querySelector('[data-workbench-save]');
    const submit = drawer.querySelector('[data-workbench-submit]');
    const missing = drawer.querySelector('[data-workbench-missing]');
    const previous = drawer.querySelector('[data-workbench-prev]');
    const next = drawer.querySelector('[data-workbench-next]');
    const closeButton = drawer.querySelector('[data-workbench-close]');
    const links = () => [...root.querySelectorAll('[data-score-roster] [data-workbench-open]')];
    const rubric = () => body.querySelector('[data-assessment-form]');
    let currentId = null;
    let currentUrl = null;
    let currentVenue = null;
    let busy = false;
    let dirty = false;

    const queue = () => links().filter(link => (link.dataset.venue ?? null) === currentVenue);
    const currentIndex = () => queue().findIndex(link => link.dataset.workbenchOpen === currentId);
    const sync = () => {
        const position = currentIndex();
        heading.textContent = position < 0 ? 'Formulir Penilaian' : 'Formulir Penilaian ' + (position + 1) + ' / ' + queue().length;
        previous.disabled = busy || position < 1;
        next.disabled = busy || position < 0 || position === queue().length - 1;
        closeButton.disabled = busy;
        const hardcopyOpen = body.querySelector('[data-hardcopy-section]')?.open === true;
        body.querySelector('[data-workbench-rubric]')?.classList.toggle('hidden', hardcopyOpen);
        const form = rubric();
        const editable = !hardcopyOpen && form && form.dataset.assessmentLocked !== 'true';
        toolbar.classList.toggle('hidden', !editable);
        if (editable) {
            const rows = scoreRows(form);
            const done = rows.filter(row => row.querySelector('input:checked, [data-auto-score]')).length;
            const recommendations = done === rows.length && firstMissingRecommendation(form);
            missing.textContent = recommendations ? 'Lengkapi rekomendasi' : done + ' / ' + rows.length + ' butir';
            missing.setAttribute('aria-label', done < rows.length ? missing.textContent + '. Ke butir yang belum diisi' : missing.textContent);
            missing.disabled = busy || (done === rows.length && !recommendations);
            save.disabled = submit.disabled = busy;
        }
    };
    const mayLeave = () => !busy && (!dirty || window.confirm('Ada isian belum disimpan. Pindah tanpa menyimpan?'));
    const setBusy = (value) => {
        busy = value;
        body.inert = value;
        body.setAttribute('aria-busy', String(value));
        sync();
    };
    const htmlFragment = async (url, selector) => {
        const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok) throw new Error('Tidak dapat membuka penilaian. Periksa apakah akses masih aktif.');
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const fragment = page.querySelector(selector);
        if (!fragment) throw new Error('Halaman berubah atau sesi berakhir. Muat ulang halaman.');
        return fragment;
    };
    const loadScore = async (url, scroll = 0) => {
        const address = new URL(url, location.href);
        address.searchParams.set('panel', '1');
        const fragment = await htmlFragment(address, '[data-score-fragment]');
        body.replaceChildren(fragment);
        const form = rubric();
        if (form) {
            updateRubric(form);
            if (form.dataset.assessmentLocked !== 'true') {
                form.querySelector('[data-score-actions]').style.display = 'none';
            }
        }
        drawer.scrollTop = 0;
        body.scrollTop = scroll;
        dirty = false;
    };
    const open = async (link, message = '', hardcopyMode = false) => {
        if (!link) return;
        showText(error);
        showText(success, message);
        currentId = link.dataset.workbenchOpen;
        currentUrl = link.href;
        currentVenue = link.dataset.venue ?? null;
        dirty = false;
        body.textContent = 'Memuat formulir…';
        setBusy(true);
        if (!drawer.open) drawer.showModal();
        try {
            await loadScore(currentUrl);
        } catch (failure) {
            body.replaceChildren();
            const fallback = document.createElement('a');
            fallback.textContent = 'Buka Formulir di Halaman Penuh';
            fallback.className = 'text-sm font-semibold text-cyan-800 underline';
            fallback.href = currentUrl;
            body.appendChild(fallback);
            showText(error, failure.message);
        } finally {
            setBusy(false);
            const section = hardcopyMode ? body.querySelector('[data-hardcopy-section]') : null;
            if (section) {
                section.open = true;
                sync();
                section.querySelector('[name="raw_score"]')?.focus();
            } else {
                heading.focus({ preventScroll: true });
            }
        }
    };
    const refreshRoster = async () => {
        const current = root.querySelector('[data-score-roster]');
        const region = current.querySelector('[role="region"]');
        const position = region ? [region.scrollLeft, region.scrollTop] : null;
        const fresh = await htmlFragment(location.href, '[data-score-roster]');
        current.replaceWith(fresh);
        if (position) fresh.querySelector('[role="region"]')?.scrollTo(...position);
    };

    root.addEventListener('click', (event) => {
        const link = event.target.closest('[data-workbench-open]');
        if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (mayLeave()) void open(link);
    });
    previous.addEventListener('click', () => { if (mayLeave()) void open(queue()[currentIndex() - 1]); });
    next.addEventListener('click', () => { if (mayLeave()) void open(queue()[currentIndex() + 1]); });
    closeButton.addEventListener('click', () => { if (mayLeave()) drawer.close(); });
    drawer.addEventListener('cancel', (event) => {
        event.preventDefault();
        if (mayLeave()) drawer.close();
    });
    drawer.addEventListener('close', () => {
        dirty = false;
        links().find(link => link.dataset.workbenchOpen === currentId)?.focus({ preventScroll: true });
    });
    window.addEventListener('beforeunload', (event) => {
        if (drawer.open && dirty) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    body.addEventListener('input', () => { dirty = true; });
    body.addEventListener('change', () => { dirty = true; sync(); });
    body.addEventListener('toggle', (event) => {
        if (event.target.matches('[data-hardcopy-section]')) sync();
    }, true);
    missing.addEventListener('click', () => {
        const form = rubric();
        if (!form) return;
        const row = firstUnanswered(form) ?? firstMissingRecommendation(form);
        row?.scrollIntoView({ block: 'center' });
        row?.querySelector('input')?.focus({ preventScroll: true });
    });
    save.addEventListener('click', () => rubric()?.requestSubmit(rubric().querySelector('[data-score-save]')));
    submit.addEventListener('click', () => rubric()?.requestSubmit(rubric().querySelector('[data-score-submit]')));

    body.addEventListener('submit', async (event) => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        event.preventDefault();
        if (busy) return;
        const action = event.submitter?.getAttribute('formaction') ?? form.action;
        if (new URL(action, location.href).origin !== location.origin) return;
        const values = event.submitter ? new FormData(form, event.submitter) : new FormData(form);
        const position = currentIndex();
        const ids = queue().map(link => link.dataset.workbenchOpen);
        const ordered = [...ids.slice(position + 1), ...ids.slice(0, position)];
        const scroll = body.scrollTop;
        const student = body.querySelector('[data-score-student]')?.textContent.trim();
        showText(error);
        showText(success);
        setBusy(true);
        let saved = null;
        try {
            const response = await fetch(action, {
                method: 'POST', body: values, credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || typeof result.final !== 'boolean') {
                throw new Error(Object.values(result.errors ?? {})[0]?.[0] ?? 'Nilai belum tersimpan. Periksa akses dan coba lagi.');
            }
            saved = result;
            dirty = false;
            await refreshRoster();
            if (result.final) {
                const message = student ? 'Nilai ' + student + ' sudah dikunci.' : result.message;
                const available = links();
                const following = ordered.map(id => available.find(link => link.dataset.workbenchOpen === id))
                    .find(link => link?.dataset.pending === 'true');
                if (following) {
                    await open(following, message, form.hasAttribute('data-hardcopy-form'));
                } else {
                    drawer.close();
                    showText(notice, message);
                }
            } else {
                await loadScore(currentUrl, scroll);
                showText(success, result.message);
            }
        } catch (failure) {
            if (saved) {
                body.replaceChildren();
                showText(error, saved.message + ' Muat ulang halaman untuk melihat status terbaru.');
            } else {
                showText(error, failure.message);
            }
        } finally {
            setBusy(false);
        }
    });
}

const initialize = () => {
    document.querySelectorAll('[data-assessment-form]').forEach(updateRubric);
    document.querySelectorAll('[data-workbench]').forEach(enhanceWorkbench);
};
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
else initialize();
document.addEventListener('change', (event) => {
    const form = event.target.closest('[data-assessment-form]');
    if (form) updateRubric(form);
});
