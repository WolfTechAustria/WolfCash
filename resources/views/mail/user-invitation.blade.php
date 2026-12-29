Hallo {!! $user->name !!},

für dich wurde ein Konto bei {!! \App\Support\Branding::name() !!} angelegt.
Mit diesem Link legst du dein Passwort fest (gültig {!! $days !!} Tage):

{!! $url !!}

Danach meldest du dich mit deiner E-Mail-Adresse {!! $user->email !!} und dem Passwort an.

Ist der Link abgelaufen, bitte einen Administrator um eine neue Einladung.
