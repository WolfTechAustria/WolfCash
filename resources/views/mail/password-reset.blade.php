Hallo {{ $user->name }},

für dein Konto bei {{ \App\Support\Branding::name() }} wurde ein neues Passwort angefordert.
Mit diesem Link legst du es fest (gültig {{ $minutes }} Minuten):

{{ $url }}

Hast du das nicht angefordert, ignoriere diese E-Mail – dein Passwort bleibt unverändert.
