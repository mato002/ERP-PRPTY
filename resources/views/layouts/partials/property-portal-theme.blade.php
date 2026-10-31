@php
    use App\Support\Property\PropertyPortalTheme;

    $propertyPortalThemeClass = PropertyPortalTheme::htmlClass();
    $propertyPortalColorScheme = PropertyPortalTheme::colorScheme();
@endphp
<meta name="color-scheme" content="{{ $propertyPortalColorScheme }}">
<script>
    (() => {
        try {
            const saved = localStorage.getItem('property-portal-theme');
            if (saved === 'light' || saved === 'dark') {
                document.documentElement.classList.toggle('dark', saved === 'dark');
                document.documentElement.style.colorScheme = saved;
            }
        } catch (_) {}

        const syncThemeButtons = () => document.querySelectorAll('[data-property-theme-toggle]').forEach((button) => {
            const dark = document.documentElement.classList.contains('dark');
            button.setAttribute('aria-label', `Switch to ${dark ? 'light' : 'dark'} theme`);
            button.setAttribute('title', `${dark ? 'Dark' : 'Light'} theme`);
            const icon = button.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-moon', !dark);
                icon.classList.toggle('fa-sun', dark);
            }
        });
        document.addEventListener('DOMContentLoaded', syncThemeButtons);
        document.addEventListener('turbo:load', syncThemeButtons);
        document.addEventListener('turbo:frame-load', syncThemeButtons);
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-property-theme-toggle]');
            if (!button) return;
            const next = document.documentElement.classList.contains('dark') ? 'light' : 'dark';
            document.documentElement.classList.toggle('dark', next === 'dark');
            document.documentElement.style.colorScheme = next;
            syncThemeButtons();
            try { localStorage.setItem('property-portal-theme', next); } catch (_) {}
        });
    })();
</script>
