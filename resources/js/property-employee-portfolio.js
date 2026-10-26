document.addEventListener('change', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLInputElement)) return;

    const form = target.closest('[data-property-bulk-assign]');
    if (!form) return;

    const group = target.closest('fieldset') ?? form;
    const selectAll = group.querySelector('[data-property-select-all]');
    const options = [...group.querySelectorAll('[data-property-option]')];

    if (target.matches('[data-property-select-all]')) {
        options.forEach((option) => { option.checked = target.checked; });
        return;
    }

    if (target.matches('[data-property-option]') && selectAll) {
        selectAll.checked = options.length > 0 && options.every((option) => option.checked);
    }
});
