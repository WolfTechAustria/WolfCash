{{--
    Tag/Nacht vor dem ersten Zeichnen festlegen (gleich nach <head>).
    Cookie "wolfcash_theme" = light/dark: vom Benutzer gewählt. Fehlt es,
    folgt die Ansicht der Hell/Dunkel-Einstellung des Geräts
    (prefers-color-scheme); der Server kennt die nicht und rendert "dark".
--}}
<script>
    (function () {
        var chosen = document.cookie.match(/(?:^|;\s*)wolfcash_theme=(light|dark)(?:;|$)/);
        var dark = chosen
            ? chosen[1] === 'dark'
            : ! (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches);
        document.documentElement.classList.toggle('dark', dark);
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) {
            meta.setAttribute('content', dark ? '#17140f' : '#faf7f0');
        }
    })();
</script>
