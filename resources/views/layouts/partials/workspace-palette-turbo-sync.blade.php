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
            syncPaletteFromFrame(nextFrame);
        });

        // Re-apply after Turbo has committed the frame. The persistent shell
        // (header/sidebar) sits outside property-main, so it must follow the
        // palette on the newly loaded page rather than a previously visited one.
        document.addEventListener('turbo:frame-load', (event) => {
            syncPaletteFromFrame(event.target);
        });

        function syncPaletteFromFrame(frame) {
            if (frame?.id !== 'property-main' || !frame.dataset.brandStyle) return;

            document.documentElement.dataset.brandPalette = frame.dataset.brandPalette || '';
            document.documentElement.setAttribute('style', frame.dataset.brandStyle);
        }

        function syncRootAttributes(nextRoot) {
            const currentRoot = document.documentElement;
            for (const attribute of ['class', 'style', 'lang', 'data-brand-palette', 'data-system-font', 'data-pwa-context', 'data-pwa-sw']) {
                if (nextRoot.hasAttribute(attribute)) currentRoot.setAttribute(attribute, nextRoot.getAttribute(attribute));
                else currentRoot.removeAttribute(attribute);
            }
        }
    })();
</script>
