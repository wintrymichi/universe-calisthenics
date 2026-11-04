Nuovo messaggio dal modulo di contatto del sito.

Nome: {!! $msg->name !!}
Email: {!! $msg->email !!}
@if ($msg->phone)
Telefono: {!! $msg->phone !!}
@endif
Interesse: {!! $msg->interestLabel() !!}
@if ($msg->subject)
Oggetto: {!! $msg->subject !!}
@endif

{!! $msg->message !!}

---
Per rispondere basta «Rispondi»: l'email va a {!! $msg->email !!}.
Il messaggio è anche nel pannello, in «Messaggi»: {!! $url !!}
