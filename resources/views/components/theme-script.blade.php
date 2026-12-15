{{-- Aplica el tema guardado antes de pintar la página, para que el modo oscuro no parpadee en claro. --}}
<script>
    (() => {
        let stored = null;
        try { stored = localStorage.getItem('rincon-ganadero-theme'); } catch (error) {}
        const preference = ['light', 'dark', 'system'].includes(stored) ? stored : 'light';
        const dark = preference === 'dark' || (preference === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        document.documentElement.dataset.themePreference = preference;
        const themeColor = document.querySelector('meta[name="theme-color"]');
        if (dark && themeColor) themeColor.content = '#000000';
    })();
</script>
