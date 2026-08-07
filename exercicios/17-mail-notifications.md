# Exercícios — Mail & Notifications

### Fácil

**E17.1 — Mailable simples**
`WelcomeMail` com template markdown. Inclua nome do usuário e link pro dashboard.

**E17.2 — Notification database**
`NewComment` via database. Liste notificações não lidas com badge.

### Médio

**E17.3 — Queue mail**
`WelcomeMail` com `ShouldQueue`. Teste com `Mail::fake()` e `Queue::fake()`.

**E17.4 — Multi-channel notification**
`OrderShipped`: mail (detalhes) + database (resumo). Preferências de canal no model User (`notification_preferences` JSON).

### Difícil

**E17.5 — Notification service**
Event `UserAction` disparado. Listener decide canais por preferências + importância. Suporte: mail, database, Slack. Agrupamento: eventos similares em 5min → notificação sumarizada. Teste cada combinação.
