document.querySelectorAll('.maintenance [data-open]').forEach(trigger => {
    const dialog = document.getElementById(trigger.dataset.open);
    const form = dialog.querySelector('form');
    trigger.addEventListener('click', () => {
        trigger.focus({preventScroll: true});
        dialog.showModal();
        dialog.querySelector('.mt-body').scrollTop = 0;
        (form.querySelector('input:not([type=hidden]),select,textarea') || dialog.querySelector('[data-close]')).focus();
    });
    dialog.querySelectorAll('[data-close]').forEach(button => {
        button.addEventListener('click', () => dialog.close());
    });
    dialog.addEventListener('close', () => trigger.focus());
    form.addEventListener('submit', event => {
        if (form.hasAttribute('aria-busy')) return event.preventDefault();
        form.setAttribute('aria-busy', 'true');
        form.querySelector('[type=submit]').disabled = true;
    });
});
window.addEventListener('pageshow', event => {
    if (event.persisted) location.reload();
});
