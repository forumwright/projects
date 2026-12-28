// Copying the address, sorting projects by hand or with the arrow keys, and the tab one is on in sight.
const row = (el) => el.closest('[data-pj-row]');
const list = (el) => el.closest('[data-pj-sort]');
const order = (ul) => [...ul.querySelectorAll('[data-pj-row]')].map((li) => Number(li.dataset.pjRow));
const tell = (ul) => window.Livewire?.find(ul.closest('[wire\\:id]')?.getAttribute('wire:id'))?.call('sort', order(ul));

document.addEventListener('click', async (e) => {
    const b = e.target.closest?.('[data-pj-copy]');
    if (!b) { return; }
    try { await navigator.clipboard.writeText(b.dataset.pjCopy); } catch { // not on https, or not allowed: mark it, so that it can be copied by hand
        const r = document.createRange(); r.selectNodeContents(b.parentElement.querySelector('code')); getSelection().removeAllRanges(); getSelection().addRange(r);
        return;
    }
    const words = b.querySelector('[data-pj-words]'), was = words.textContent;
    words.textContent = b.dataset.pjDone;
    setTimeout(() => { words.textContent = was; }, 1800);
});

document.addEventListener('keydown', (e) => {
    const grip = e.target.closest?.('[data-pj-grip]');
    if (!grip || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) { return; }
    e.preventDefault();
    const li = row(grip), other = e.key === 'ArrowUp' ? li.previousElementSibling : li.nextElementSibling;
    if (!other) { return; }
    e.key === 'ArrowUp' ? other.before(li) : other.after(li);
    grip.focus();
    tell(list(li))?.then(() => { // the answer puts the rows in place once more, and the focus is lost with that
        if (document.activeElement === document.body) { document.querySelector(`[data-pj-row="${li.dataset.pjRow}"] [data-pj-grip]`)?.focus(); }
    });
});

document.addEventListener('pointerdown', (e) => {
    const grip = e.target.closest?.('[data-pj-grip]');
    if (!grip || e.button > 0) { return; }
    e.preventDefault();
    grip.focus({ preventScroll: true });
    const li = row(grip), ul = list(li), before = order(ul).join();
    let from = e.clientY;
    li.classList.add('is-held');
    const move = (m) => {
        if (m.pointerId !== e.pointerId) { return; }
        const up = li.previousElementSibling, down = li.nextElementSibling;
        if (up && m.clientY < up.getBoundingClientRect().top + up.offsetHeight / 2) { from -= up.offsetHeight; up.before(li); }
        else if (down && m.clientY > down.getBoundingClientRect().top + down.offsetHeight / 2) { from += down.offsetHeight; down.after(li); }
        li.style.transform = `translateY(${m.clientY - from}px)`;
        if (m.clientY < 90) { scrollBy(0, -12); } else if (m.clientY > innerHeight - 90) { scrollBy(0, 12); }
    };
    const end = (m) => {
        if (m.pointerId !== e.pointerId) { return; }
        removeEventListener('pointermove', move); removeEventListener('pointerup', end); removeEventListener('pointercancel', end);
        li.classList.remove('is-held'); li.style.transform = '';
        if (order(ul).join() !== before) { tell(ul); }
    };
    addEventListener('pointermove', move); addEventListener('pointerup', end); addEventListener('pointercancel', end);
});

for (const nav of document.querySelectorAll('.pj-tabs')) {
    const on = nav.querySelector('[aria-current]');
    if (on) { nav.scrollLeft += on.getBoundingClientRect().left - nav.getBoundingClientRect().left - (nav.clientWidth - on.offsetWidth) / 2; }
}
