# FPV Alerts - Plugin WordPress

## Description
Systeme d'alertes prix et stock pour les produits FPV sur fpvsearch.com.
Integre avec WP All Import pour la detection automatique des changements de prix et de stock.

## Structure du projet

```
FPV-Alerts/
├── fpv-alerts.php              # Point d'entree principal (v1.0.0)
├── uninstall.php               # Desinstallation propre (supprime tables + options)
├── logo.png                    # Logo pour les emails
├── CLAUDE.md                   # Documentation du projet
├── admin/
│   └── class-admin.php         # Interface admin (dashboard, alertes, logs, settings)
├── includes/
│   ├── class-activator.php     # Activation/desactivation (creation tables, cron)
│   ├── class-ajax-handler.php  # Endpoints AJAX frontend (create, update, delete, get)
│   ├── class-change-detector.php   # Hook WP All Import (detection changements)
│   ├── class-cleanup-handler.php   # Nettoyage auto (produits/users supprimes)
│   ├── class-cron-handler.php      # Taches cron (process_import, daily_cleanup)
│   ├── class-database.php          # CRUD BDD + statistiques admin
│   ├── class-logger.php            # Systeme de logs
│   ├── class-notification-service.php  # Envoi des emails (individuels et groupes)
│   └── class-token-manager.php     # Generation/validation tokens desinscription
├── public/
│   └── class-unsubscribe.php   # Page publique de desinscription (/fpv-unsubscribe/)
├── templates/emails/
│   ├── back-in-stock.php       # Template email retour en stock
│   ├── grouped-notification.php # Template notifications groupees
│   └── price-drop.php          # Template email baisse de prix
└── assets/
    └── css/admin.css           # Styles admin
```

## Tables de base de donnees

### wp_fpv_alerts
Table principale des alertes utilisateurs.

| Colonne | Type | Description |
|---------|------|-------------|
| id | bigint(20) | ID auto-increment |
| user_id | bigint(20) | ID utilisateur WordPress |
| user_email | varchar(100) | Email de l'utilisateur |
| product_id | bigint(20) | ID du produit (peut etre NULL si alerte master) |
| master_product_id | varchar(100) | ID master pour alertes multi-shops |
| shop_id | varchar(50) | Identifiant du shop |
| alert_price | tinyint(1) | Alerte baisse de prix (0/1) |
| alert_stock | tinyint(1) | Alerte retour en stock (0/1) |
| initial_price | decimal(10,2) | Prix au moment de la creation |
| product_name | varchar(255) | Nom du produit |
| status | enum | 'active', 'triggered', 'expired', 'cancelled' |
| unsubscribe_token | varchar(64) | Token unique pour desinscription |
| expires_at | datetime | Date d'expiration (optionnel) |
| last_notified_at | datetime | Derniere notification envoyee |
| created_at | datetime | Date de creation |
| updated_at | datetime | Derniere modification |

### wp_fpv_alert_logs
Historique des evenements.

| Colonne | Type | Description |
|---------|------|-------------|
| id | bigint(20) | ID auto-increment |
| alert_id | bigint(20) | ID de l'alerte concernee |
| event_type | enum | 'created', 'triggered', 'email_sent', 'email_failed', 'expired', 'cancelled' |
| event_data | longtext | JSON avec details de l'evenement |
| created_at | datetime | Date de l'evenement |

## Options WordPress

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| fpv_alerts_max_per_user | int | 50 | Limite d'alertes actives par utilisateur |
| fpv_alerts_notification_delay | int | 24 | Heures minimum entre 2 notifications |
| fpv_alerts_logging_enabled | bool | true | Activer les logs |
| fpv_alerts_log_retention_days | int | 30 | Jours de conservation des logs |
| fpv_alerts_notify_product_deleted | bool | true | Notifier si produit supprime |
| fpv_alerts_db_version | string | 1.0.0 | Version du schema BDD |

## Actions AJAX

Toutes les actions necessitent une connexion utilisateur et un nonce valide.

| Action | Methode | Description |
|--------|---------|-------------|
| fpv_alerts_create | POST | Creer une nouvelle alerte |
| fpv_alerts_update | POST | Modifier une alerte existante |
| fpv_alerts_delete | POST | Supprimer (annuler) une alerte |
| fpv_alerts_get_user_alerts | POST | Liste des alertes de l'utilisateur |
| fpv_alerts_get_product_alert | POST | Verifier si alerte existe sur produit |
| fpv_alerts_admin_test | POST | (Admin) Envoyer email de test |

## Hooks Cron

| Hook | Frequence | Description |
|------|-----------|-------------|
| fpv_alerts_daily_cleanup | Quotidien | Expire alertes + supprime vieux logs |
| fpv_alerts_process_import | Single event | Traite les alertes apres import WP All Import |

## Custom Post Type

Le plugin utilise le CPT `fpv_product` (defini ailleurs dans le theme/autre plugin).

### Post Meta utilisees
- `fpv_master_product_id` : ID master pour grouper les produits
- `fpv_shop_id` : Identifiant du shop
- `_fpv_price` : Prix normal
- `fpv_sale_price` : Prix promo
- `fpv_stock_status` : Statut du stock

## Pages Admin

- **Dashboard** : `/wp-admin/admin.php?page=fpv-alerts`
- **Liste alertes** : `/wp-admin/admin.php?page=fpv-alerts-list`
- **Logs** : `/wp-admin/admin.php?page=fpv-alerts-logs`
- **Parametres** : `/wp-admin/admin.php?page=fpv-alerts-settings`

## Page publique

- **Desinscription** : `/fpv-unsubscribe/?token={token}`

## Conventions de code

- WordPress Coding Standards
- Prefixe des fonctions : `fpv_alerts_`
- Prefixe des classes : `FPV_Alerts_`
- Nonce AJAX frontend : `fpv_alerts_nonce`
- Nonce AJAX admin test : `fpv_alerts_admin_test`
- Text domain : `fpv-alerts`

## Constantes

```php
FPV_ALERTS_VERSION        // Version actuelle (1.0.0)
FPV_ALERTS_PLUGIN_DIR     // Chemin absolu du plugin
FPV_ALERTS_PLUGIN_URL     // URL du plugin
FPV_ALERTS_PLUGIN_BASENAME // Basename pour hooks
FPV_ALERTS_LOGO_URL       // URL du logo pour emails
```

## Flux de fonctionnement

### Creation d'alerte
1. User clique sur "Creer alerte" (frontend)
2. AJAX `fpv_alerts_create` avec product_id ou master_product_id
3. Verification nonce + user connecte + limite alertes
4. Creation en BDD avec token unique
5. Log 'created'

### Detection des changements (WP All Import)
1. Hook `pmxi_before_xml_import` : nettoie ancien batch, cree batch_id unique
2. Hook `pmxi_saved_post` capture chaque produit importe immediatement dans transient
3. Hook `pmxi_after_xml_import` planifie cron `fpv_alerts_process_import` (+30s)
4. Le cron analyse prix/stock, trouve alertes correspondantes
5. Envoi notifications groupees par utilisateur

**Note importante** : Les imports WP All Import s'executent en plusieurs requetes HTTP
separees (parfois sur 30+ minutes). Les variables statiques PHP ne persistent pas entre
les requetes, donc tous les produits sont stockes immediatement dans des transients.

## Transients utilises

| Transient | Duree | Description |
|-----------|-------|-------------|
| `fpv_alerts_batch_{import_id}` | 4h | Stocke le batch_id de l'import en cours |
| `fpv_alerts_products_{batch_id}` | 4h | Liste des product_ids captures pendant l'import |

Le nettoyage des anciens transients se fait automatiquement au debut de chaque import.

### Desinscription
1. User clique sur lien dans email
2. Page `/fpv-unsubscribe/?token={token}`
3. Validation du token
4. Passage de l'alerte en status 'cancelled'

## Environnement

- WordPress >= 5.8
- PHP >= 7.4
- Serveur : WAMP (Windows)
- Integration : WP All Import
