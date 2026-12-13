(() => {
    const root = document.querySelector('.kb');
    if (!root) return;

    const editor = root.querySelector('.kb-editor');
    const preview = root.querySelector('.kb-preview');
    if (editor && preview?.showModal) {
        const trigger = editor.querySelector('[data-preview]');
        trigger.hidden = false;
        trigger.addEventListener('click', () => {
            const fields = editor.elements;
            preview.querySelector('article h2').textContent = fields.title.value || 'Untitled article';
            preview.querySelector('article p').textContent = fields.summary.value;
            preview.querySelector('article div').textContent = fields.content.value;
            trigger.focus({preventScroll: true});
            preview.showModal();
            preview.querySelector('article').scrollTop = 0;
        });
        preview.querySelectorAll('button').forEach(button => {
            button.addEventListener('click', () => preview.close());
        });
        preview.addEventListener('close', () => trigger.focus());
    }

    // Validate before the shared confirmation dialog opens.
    root.addEventListener('click', event => {
        const button = event.target.closest('button[data-confirm]');
        if (!button) return;
        const form = button.form;
        const feedback = form.elements.feedback;
        if (feedback) {
            const required = ['reject', 'changes'].includes(button.value);
            feedback.setCustomValidity(required && !feedback.value.trim() ? 'Enter reviewer feedback first.' : '');
            feedback.oninput = () => feedback.setCustomValidity('');
        }
        if (form.hasAttribute('aria-busy') || (!button.formNoValidate && !form.reportValidity())) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);

    root.addEventListener('submit', event => {
        const form = event.target;
        if (form.hasAttribute('aria-busy')) {
            event.preventDefault();
            return;
        }
        // Keep the clicked button's name and value in the submitted form.
        form.setAttribute('aria-busy', 'true');
    });
    window.addEventListener('pageshow', () => {
        root.querySelectorAll('form[aria-busy]').forEach(form => form.removeAttribute('aria-busy'));
    });
})();
