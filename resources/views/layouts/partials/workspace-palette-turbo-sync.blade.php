<script>
    (() => {
        if (window.__workspacePaletteTurboSyncBound) return;
        window.__workspacePaletteTurboSyncBound = true;

        document.addEventListener('turbo:before-render', (event) => {
            const nextRoot = event.detail?.newBody?.ownerDocument?.documentElement;
            if (!nextRoot) return;

            const currentRoot = document.documentElement;
            syncRootAttributes(nextRoot);
        });

        // Turbo frame visits keep the document and permanent shell, so a workspace
        // switch can otherwise leave the previous workspace's palette on <html>.
        document.addEventListener('turbo:before-frame-render', (event) => {
            const nextFrame = event.detail?.newFrame;
            if (nextFrame?.id === 'property-main' && nextFrame.dataset.brandStyle) {
                document.documentElement.dataset.brandPalette = nextFrame.dataset.brandPalette || '';
                document.documentElement.setAttribute('style', nextFrame.dataset.brandStyle);
            }
        });

        function syncRootAttributes(nextRoot) {
            const currentRoot = document.documentElement;
            for (const attribute of ['class', 'style', 'lang', 'data-brand-palette', 'data-system-font', 'data-pwa-context', 'data-pwa-sw']) {
                if (nextRoot.hasAttribute(attribute)) currentRoot.setAttribute(attribute, nextRoot.getAttribute(attribute));
                else currentRoot.removeAttribute(attribute);
            }
        }
    })();
</script>
