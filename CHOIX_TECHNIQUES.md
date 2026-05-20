# CHOIX_TECHNIQUES.md — EventHub Pro

## Partie 1 — PDO & Gestion des données

### 1.1 Table registrations
**Structure choisie :**
- `token VARCHAR(64) UNIQUE` : token de désinscription généré par `bin2hex(random_bytes(32))` (64 hex chars, cryptographiquement sûr)
- `UNIQUE KEY (event_id, email)` : empêche les doubles inscriptions au niveau de la base
- `ON DELETE CASCADE` sur `event_id` : cohérence référentielle automatique

### 1.2 Corrections de createEvent()
Trois bugs corrigés : injection SQL (concaténation → placeholders nommés), `query()` → `prepare()/execute()`, `return true` → `return lastInsertId()`.

### 1.3 Filtres dynamiques
**Stratégie choisie :** tableaux `$conditions[]` et `$bindings[]`.
Chaque filtre actif ajoute une clause SQL dans `$conditions` et la valeur correspondante dans `$bindings`. L'assemblage final via `implode(' AND ', $conditions)` garantit qu'aucune valeur utilisateur n'est jamais concaténée dans le SQL.
Le filtre `has_places` utilise HAVING (après GROUP BY) car `available_places` est une colonne calculée par COUNT.

---

## Partie 2 — Email

### 2.1 Template
M�thode `str_replace()` sur les placeholders `{{NOM}}` : simple, sans dépendance, facilement testable.

### 2.2 Anti-doublon alerte 80%
**Approche choisie : colonne `events.alert_sent` (Approche 1)**

```sql
UPDATE events SET alert_sent = 1 WHERE id = :id AND alert_sent = 0
```

L'atomicité du UPDATE MySQL avec verrou de ligne InnoDB garantit qu'un seul thread concurrent réussit à passer le flag. Si `rowCount() === 0`, l'alerte a déjà été envoyée → on ne renvoie pas.
Avantages vs alternatives :
- Plus robuste qu'un fichier lock (pas de fichier zombie si le process meurt)
- Plus simple qu'une requête SELECT sur mail_logs (une seule opération SQL)
- Rollback du flag si l'envoi PHPMailer échoue

---

## Partie 3 — PDF

### Choix bibliothèque : TCPDF
**Justification :** TCPDF offre un contrôle précis via ses primitives de dessin (`Rect`, `Line`, `SetFillColor`, `Image`). Indispensable pour :
- Le graphique en barres page 3 (sans JavaScript, sans image externe)
- Le bandeau coloré et le filigrane du ticket
- L'en-tête/pied de page répété via callbacks

Dompdf aurait nécessité de construire le graphique en CSS, avec des risques de rendu inconsistant selon la version.

### Graphique en barres (Défi technique)
Algorithme :
1. Calculer la hauteur max (`$chartH = 80mm`) et l'échelle (`$barH = count/maxCount * chartH`)
2. Grille horizontale avec labels axe Y (4 niveaux)
3. Boucle sur `$statsByDay` : `Rect()` pour chaque barre, `Cell()` pour les labels
4. Axes X et Y avec `Line()`
Aucune image externe ni JavaScript.

---

## Partie 4 — AJAX

### Debounce (400ms)
`clearTimeout` + `setTimeout` : annule le timer précédent à chaque frappe, déclenche `loadEvents()` seulement si 400ms s'écoulent sans nouvelle frappe.

### Polling dashboard (30s)
`setInterval` stocké dans `STATE.dashInterval`. En cas d'erreur, `clearInterval` + `setTimeout(startDashboard, 10000)` pour réessayer après 10s.

### Détection 100% (toast)
`STATE.prevFillPct{}` mémorise le taux précédent par ID d'événement. Si le nouveau taux ≥ 100 et l'ancien < 100 → toast sans rechargement.

### Fonctionnalité bonus : désinscription temps réel
`unregisterFromEvent(token)` : POST vers `events/unregister.php` avec le token, puis `loadEvents()` pour rafraîchir les cartes. Améliore l'UX en permettant une annulation sans quitter la page.
