const modalDefinitions = [
    {
        trigger: '[data-statement-open="1"]',
        modal: '#tenant-statement-modal',
        frame: '#tenant-statement-frame',
        title: '#tenant-statement-modal-title',
        close: '[data-statement-close="1"]',
        person: 'tenant',
    },
    {
        trigger: '[data-landlord-statement-open="1"]',
        modal: '#landlord-statement-modal',
        frame: '#landlord-statement-frame',
        title: '#landlord-statement-modal-title',
        close: '[data-landlord-statement-close="1"]',
        person: 'landlord',
    },
];

function closeStatementPreview(definition) {
    const modal = document.querySelector(definition.modal);
    const frame = document.querySelector(definition.frame);
    if (!modal || !frame) return;

    modal.classList.add('hidden');
    modal.classList.remove('flex');
    frame.setAttribute('src', 'about:blank');
}

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) return;

    for (const definition of modalDefinitions) {
        const trigger = event.target.closest(definition.trigger);
        if (trigger) {
            const modal = document.querySelector(definition.modal);
            const frame = document.querySelector(definition.frame);
            const title = document.querySelector(definition.title);
            const url = trigger.getAttribute('data-url');
            if (!modal || !frame || !title || !url) return;

            const name = trigger.getAttribute(`data-${definition.person}`) || definition.person;
            title.textContent = `${definition.person === 'tenant' ? 'Tenant' : 'Landlord'} Statement - ${name}`;
            frame.setAttribute('src', url);
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            return;
        }

        const modal = event.target.closest(definition.modal);
        if (!modal) continue;
        if (event.target === modal || event.target.closest(definition.close)) {
            closeStatementPreview(definition);
            return;
        }
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    for (const definition of modalDefinitions) {
        const modal = document.querySelector(definition.modal);
        if (modal && !modal.classList.contains('hidden')) {
            closeStatementPreview(definition);
        }
    }
});
