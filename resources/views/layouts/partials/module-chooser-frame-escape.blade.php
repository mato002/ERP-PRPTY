<script>
    (() => {
        if (window.__moduleChooserFrameEscapeBound) return;
        window.__moduleChooserFrameEscapeBound = true;

        document.addEventListener('turbo:before-fetch-response', (event) => {
            const responseUrl = event.detail?.fetchResponse?.response?.url;
            if (!responseUrl) return;

            try {
                const url = new URL(responseUrl, window.location.href);
                if (!/\/choose-module\/?$/i.test(url.pathname)) return;

                // Module selection changes the application shell, so load it
                // as a full page instead of inserting it into the old shell's frame.
                event.preventDefault();
                window.location.assign(url.href);
            } catch {
                // Leave unrelated Turbo responses to Turbo.
            }
        });
    })();
</script>
