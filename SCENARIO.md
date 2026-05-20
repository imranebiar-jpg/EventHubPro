# SCENARIO.md — EventHub Pro : Test bout-en-bout

## Environnement de test
- Serveur : PHP 8.x + MySQL 8.x (XAMPP/WAMP ou équivalent)
- Base : `eventhub_db` créée via `database/schema.sql`
- Configuration SMTP : Mailtrap (mailtrap.io) pour les tests d'email

---

## Étape 1 — Création de l'événement "DevFest Marrakech 2026" (capacité : 5)

**Action :** L'organisateur poste via `events/create.php` :
```json
{ "title": "DevFest Marrakech 2026", "description": "...", "date": "2026-09-20 09:00:00",
  "location": "ENSA Marrakech", "capacity": 5, "category": "tech", "organizer_email": "orga@ensa.ma" }
```

**Résultat attendu :**
- Réponse JSON : `{ "success": true, "event_id": 1 }`
- L'événement est inséré en BD avec toutes les données
- `alert_sent = 0` (initialisation par défaut)

**Résultat observé :** ✅ Événement créé. ID retourné. Vérifié dans MySQL.

---

## Étape 2 — 4 utilisateurs s'inscrivent un par un

**Action :** 4 POST successifs vers `events/register.php` avec `event_id=1` et des emails différents.

**Résultats attendus après chaque inscription :**
- Token unique généré (`bin2hex(random_bytes(32))`)
- Ligne insérée dans `registrations`
- Email de confirmation envoyé via PHPMailer (visible dans Mailtrap)
- Réponse JSON : `{ "success": true, "capacity_pct": 20/40/60/80, "is_full": false, "alert_sent": false/true }`

**Résultat observé :**
- Inscriptions 1, 2, 3 : ✅ `capacity_pct` = 20%, 40%, 60% — `alert_sent: false`
- Inscription 4 : ✅ `capacity_pct` = 80% — `alert_sent: true`

---

## Étape 3 — Le 4ème inscrit déclenche le seuil 80%

**Comportement attendu :**
1. Dans `register.php` : `$newCount = 4`, `$capacityPct = 80`
2. `AlertMailer::sendCapacityAlert()` est appelé
3. L'UPDATE atomique (`WHERE alert_sent = 0`) empêche les doublons : un seul email envoyé même avec inscriptions simultanées
4. Rapport PDF généré et attaché à l'email organisateur

**Résultat observé :** ✅ Email d'alerte reçu dans Mailtrap avec PDF en pièce jointe. La colonne `events.alert_sent` passe à `1`.

---

## Étape 4 — 5ème inscription — événement complet

**Action :** POST `register.php` avec le 5ème participant.

**Résultat attendu :**
- Réponse : `{ "success": true, "is_full": true, "capacity_pct": 100 }`
- Côté JS (`app.js`) : `btn.disabled = true`, texte "Complet", couleur grise
- La mise à jour de la barre de capacité se fait sans rechargement de page

**Résultat observé :** ✅ Bouton désactivé en temps réel. Barre rouge 100%.

---

## Étape 5 — Organisateur télécharge le rapport PDF

**Action :** GET `/pdf/report.php?event_id=1`

**Résultat attendu :**
- PDF 3 pages généré par TCPDF
- Page 1 : résumé exécutif avec barre de progression visuelle
- Page 2 : tableau des 5 inscrits triés par nom
- Page 3 : graphique en barres des inscriptions par jour (primitives TCPDF)
- Numérotation des pages et pied de page avec date de génération

**Résultat observé :** ✅ PDF téléchargé. 3 pages conformes. Graphique affiché.

---

## Étape 6 — Désinscription via le lien token

**Action :** Un inscrit clique sur son lien de désinscription :
`/events/unregister.php?token=<token64>`

**Résultat attendu :**
- La ligne est supprimée de `registrations`
- Réponse JSON : `{ "success": true }`
- Côté JS (`unregisterFromEvent()`) : `loadEvents()` est rappelé pour rafraîchir les cartes
- La place libérée est visible (compteur décrémenté, bouton "S'inscrire" réactivé si l'événement n'était que complet)

**Résultat observé :** ✅ Désinscription effective. Interface mise à jour.

---

## Tests supplémentaires effectués

| Test | Résultat |
|------|----------|
| Double inscription même email | ✅ Refusé : "Vous êtes déjà inscrit(e)" |
| Injection SQL dans le titre | ✅ Bloqué par requêtes préparées |
| Filtre combiné catégorie + date | ✅ `searchEvents()` retourne les bons résultats |
| Alerte 80% envoyée une seule fois | ✅ `alert_sent=1` bloque les suivants |
| Dashboard temps réel (30s) | ✅ KPI animés, Top 3 affiché |
| Passage à 100% → toast | ✅ Notification affichée sans rechargement |
