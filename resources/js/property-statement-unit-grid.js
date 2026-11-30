document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-unit-grid-toggle]');
    if (!button) return;

    const section = button.closest('[data-unit-monthly-grid]');
    const panel = section?.querySelector('[data-unit-grid-panel]');
    if (!section || !panel || button.disabled) return;

    const isVisible = !panel.classList.contains('hidden');
    const retrying = isVisible && panel.dataset.loaded === 'false';
    if (isVisible && !retrying) {
        panel.classList.add('hidden');
        button.setAttribute('aria-expanded', 'false');
        button.textContent = 'Load unit grid';
        return;
    }

    if (panel.dataset.loaded === 'true') {
        panel.classList.remove('hidden');
        button.setAttribute('aria-expanded', 'true');
        button.textContent = 'Hide unit grid';
        return;
    }

    button.disabled = true;
    button.textContent = 'Loading grid…';
    button.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(button.dataset.gridUrl, {
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error(`Request failed (${response.status})`);

        panel.innerHTML = await response.text();
        panel.dataset.loaded = 'true';
        panel.classList.remove('hidden');
        button.setAttribute('aria-expanded', 'true');
        button.textContent = 'Hide unit grid';
    } catch (error) {
        panel.innerHTML = '<p class="px-4 py-3 text-sm text-rose-700" role="alert">The unit grid could not load. Please try again.</p>';
        panel.dataset.loaded = 'false';
        panel.classList.remove('hidden');
        button.setAttribute('aria-expanded', 'true');
        button.textContent = 'Retry unit grid';
    } finally {
        button.disabled = false;
        button.removeAttribute('aria-busy');
    }
});
