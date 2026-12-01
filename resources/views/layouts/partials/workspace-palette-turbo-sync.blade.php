<script>
    (() => {
        if (window.__workspacePaletteTurboSyncBound) return;
        window.__workspacePaletteTurboSyncBound = true;

        document.addEventListener('turbo:before-render', (event) => {
            const nextRoot = event.detail?.newBody?.ownerDocument?.documentElement;
            if (!nextRoot) return;

            const currentRoot = document.documentElement;
            for (const attribute of ['class', 'style', 'lang', 'data-brand-palette', 'data-system-font', 'data-pwa-context', 'data-pwa-sw']) {
                if (nextRoot.hasAttribute(attribute)) {
                    currentRoot.setAttribute(attribute, nextRoot.getAttribute(attribute));
                } else {
                    currentRoot.removeAttribute(attribute);
                }
            }
        });
    })();
</script>
