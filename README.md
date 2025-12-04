# FPV Alerts

Plugin WordPress de gestion d'alertes prix et stock pour les produits FPV, intégré avec WP All Import.

## Description

FPV Alerts permet aux utilisateurs de créer des alertes sur les produits FPV pour être notifiés par email lors de :

- **Baisse de prix** — Notification quand le prix d'un produit diminue
- **Retour en stock** — Notification quand un produit épuisé redevient disponible

Le plugin s'intègre automatiquement avec WP All Import pour détecter les changements lors des imports de produits.

## Fonctionnalités

- Alertes personnalisées par utilisateur (prix et/ou stock)
- Notifications par email groupées par utilisateur
- Intégration transparente avec WP All Import
- Interface d'administration complète (dashboard, liste des alertes, logs)
- Système de désinscription sécurisé par token
- Limite configurable d'alertes par utilisateur
- Délai configurable entre les notifications
- Nettoyage automatique des alertes expirées et des logs
- Support des alertes sur produit unique ou groupe de produits (master_product_id)

## Prérequis

- WordPress >= 5.8
- PHP >= 7.4
- WP All Import Pro (pour la détection automatique des changements)
- WP Cron actif

## Installation

1. Télécharger le plugin et le placer dans `/wp-content/plugins/FPV-Alerts/`
2. Activer le plugin via le menu "Extensions" de WordPress
3. Configurer les paramètres dans **FPV Alerts → Paramètres**

## Configuration

### Paramètres du plugin

| Option | Défaut | Description |
|--------|--------|-------------|
| Limite d'alertes par utilisateur | 50 | Nombre maximum d'alertes actives par utilisateur |
| Délai entre notifications | 24h | Délai minimum entre deux notifications pour la même alerte |
| Logging | Activé | Enregistrement des événements dans la table des logs |
| Conservation des logs | 30 jours | Durée de conservation des logs avant suppression automatique |
| Notification produit supprimé | Activé | Notifier les utilisateurs si un produit surveillé est supprimé |

### Configuration WP All Import

Pour que la détection des changements fonctionne, WP All Import doit mettre à jour les meta "previous" avant de modifier les valeurs actuelles.

#### Fonction PHP à ajouter dans WP All Import

```php
/**
 * Sauvegarde les valeurs actuelles avant mise à jour
 * À appeler dans la section "Function Editor" de WP All Import
 */
function fpv_save_previous_values( $post_id ) {
    // Sauvegarder le prix actuel comme prix précédent
    $current_price = get_post_meta( $post_id, '_fpv_price', true );
    $current_sale_price = get_post_meta( $post_id, 'fpv_sale_price', true );

    // Utiliser le sale_price si disponible, sinon le price
    $effective_price = ! empty( $current_sale_price ) ? $current_sale_price : $current_price;
    if ( $effective_price ) {
        update_post_meta( $post_id, 'fpv_previous_price', $effective_price );
    }

    // Sauvegarder la disponibilité actuelle
    $current_availability = get_post_meta( $post_id, 'fpv_availability', true );
    if ( $current_availability ) {
        update_post_meta( $post_id, 'fpv_previous_availability', $current_availability );
    }
}
```

#### Champs meta requis

| Meta | Type | Description |
|------|------|-------------|
| `_fpv_price` | float | Prix normal du produit |
| `fpv_sale_price` | float | Prix promotionnel (optionnel) |
| `fpv_availability` | string | Statut de disponibilité |
| `fpv_previous_price` | float | Prix avant l'import (calculé) |
| `fpv_previous_availability` | string | Disponibilité avant l'import (calculé) |
| `fpv_master_product_id` | string | ID pour grouper les produits identiques |
| `fpv_shop_id` | string | Identifiant du shop |
| `fpv_shop_name` | string | Nom du shop |

## Utilisation

### API AJAX Frontend

Toutes les actions AJAX nécessitent un utilisateur connecté et un nonce valide.

#### Créer une alerte

```javascript
jQuery.ajax({
    url: fpvAlertsData.ajaxUrl,
    type: 'POST',
    data: {
        action: 'fpv_alerts_create',
        nonce: fpvAlertsData.nonce,
        product_id: 123,                    // ID du produit (optionnel si master_product_id)
        master_product_id: 'SKU-123',       // ID master (optionnel si product_id)
        alert_price: true,                  // Alerter sur baisse de prix
        alert_stock: true,                  // Alerter sur retour en stock
        expires_at: '2025-12-31 23:59:59'   // Date d'expiration (optionnel)
    },
    success: function(response) {
        if (response.success) {
            console.log('Alerte créée:', response.data.alert_id);
        }
    }
});
```

#### Supprimer une alerte

```javascript
jQuery.ajax({
    url: fpvAlertsData.ajaxUrl,
    type: 'POST',
    data: {
        action: 'fpv_alerts_delete',
        nonce: fpvAlertsData.nonce,
        alert_id: 123
    }
});
```

#### Récupérer les alertes de l'utilisateur

```javascript
jQuery.ajax({
    url: fpvAlertsData.ajaxUrl,
    type: 'POST',
    data: {
        action: 'fpv_alerts_get_user_alerts',
        nonce: fpvAlertsData.nonce,
        status: 'active'  // Optionnel: active, triggered, expired, cancelled
    },
    success: function(response) {
        console.log('Alertes:', response.data.alerts);
    }
});
```

#### Vérifier si une alerte existe sur un produit

```javascript
jQuery.ajax({
    url: fpvAlertsData.ajaxUrl,
    type: 'POST',
    data: {
        action: 'fpv_alerts_get_product_alert',
        nonce: fpvAlertsData.nonce,
        product_id: 123
    },
    success: function(response) {
        if (response.data.has_alert) {
            console.log('Alerte existante:', response.data.alert);
        }
    }
});
```

### Variables JavaScript disponibles

```javascript
fpvAlertsData.ajaxUrl   // URL de l'endpoint AJAX
fpvAlertsData.nonce     // Nonce pour la sécurité CSRF
fpvAlertsData.i18n      // Traductions (error, success, confirm, notLoggedIn, limitReached)
```

## Architecture

### Flux de détection des changements

```
┌─────────────────────────────────────────────────────────────────┐
│                     WP All Import                                │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│  1. pmxi_before_xml_import                                       │
│     → Nettoyage ancien batch                                     │
│     → Création batch_id unique                                   │
│     → Stockage dans transient (4h)                               │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│  2. pmxi_saved_post (pour chaque produit)                        │
│     → Vérification post_type = fpv_product                       │
│     → Ajout immédiat dans transient produits                     │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│  3. pmxi_after_xml_import                                        │
│     → Planification cron (+30 secondes)                          │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│  4. WP Cron : fpv_alerts_process_import                          │
│     → Récupération produits du batch                             │
│     → Comparaison prix/stock actuels vs précédents               │
│     → Recherche des alertes correspondantes                      │
│     → Envoi emails groupés par utilisateur                       │
│     → Nettoyage des transients                                   │
└─────────────────────────────────────────────────────────────────┘
```

### Structure des fichiers

```
FPV-Alerts/
├── fpv-alerts.php              # Point d'entrée principal
├── uninstall.php               # Désinstallation propre
├── logo.png                    # Logo pour les emails
├── README.md                   # Documentation
├── CLAUDE.md                   # Documentation technique
│
├── admin/
│   └── class-admin.php         # Interface admin complète
│
├── includes/
│   ├── class-activator.php     # Activation/désactivation
│   ├── class-ajax-handler.php  # Endpoints AJAX frontend
│   ├── class-change-detector.php   # Hooks WP All Import
│   ├── class-cleanup-handler.php   # Nettoyage auto
│   ├── class-cron-handler.php      # Tâches cron
│   ├── class-database.php          # CRUD base de données
│   ├── class-logger.php            # Système de logs
│   ├── class-notification-service.php  # Envoi des emails
│   └── class-token-manager.php     # Tokens de désinscription
│
├── public/
│   └── class-unsubscribe.php   # Page de désinscription
│
├── templates/emails/
│   ├── back-in-stock.php       # Template retour en stock
│   ├── grouped-notification.php # Template notifications groupées
│   └── price-drop.php          # Template baisse de prix
│
└── assets/
    └── css/admin.css           # Styles admin
```

## Base de données

### Table `wp_fpv_alerts`

Table principale des alertes utilisateurs.

| Colonne | Type | Description |
|---------|------|-------------|
| `id` | bigint(20) | ID auto-increment |
| `user_id` | bigint(20) | ID utilisateur WordPress |
| `user_email` | varchar(100) | Email de l'utilisateur |
| `product_id` | bigint(20) | ID du produit (NULL si alerte master) |
| `master_product_id` | varchar(100) | ID master pour alertes multi-shops |
| `shop_id` | varchar(50) | Identifiant du shop |
| `alert_price` | tinyint(1) | Alerte baisse de prix (0/1) |
| `alert_stock` | tinyint(1) | Alerte retour en stock (0/1) |
| `initial_price` | decimal(10,2) | Prix au moment de la création |
| `product_name` | varchar(255) | Nom du produit |
| `status` | enum | 'active', 'triggered', 'expired', 'cancelled' |
| `unsubscribe_token` | varchar(64) | Token unique pour désinscription |
| `expires_at` | datetime | Date d'expiration (optionnel) |
| `last_notified_at` | datetime | Dernière notification envoyée |
| `created_at` | datetime | Date de création |
| `updated_at` | datetime | Dernière modification |

### Table `wp_fpv_alert_logs`

Historique des événements.

| Colonne | Type | Description |
|---------|------|-------------|
| `id` | bigint(20) | ID auto-increment |
| `alert_id` | bigint(20) | ID de l'alerte concernée |
| `event_type` | enum | Type d'événement |
| `event_data` | longtext | JSON avec détails |
| `created_at` | datetime | Date de l'événement |

**Types d'événements :** `created`, `triggered`, `email_sent`, `email_failed`, `expired`, `cancelled`

## Transients WordPress

| Transient | Durée | Description |
|-----------|-------|-------------|
| `fpv_alerts_batch_{import_id}` | 4h | Stocke le batch_id de l'import en cours |
| `fpv_alerts_products_{batch_id}` | 4h | Liste des product_ids capturés pendant l'import |

## Hooks Cron

| Hook | Fréquence | Description |
|------|-----------|-------------|
| `fpv_alerts_daily_cleanup` | Quotidien | Expire les alertes + supprime les vieux logs |
| `fpv_alerts_process_import` | Single event | Traite les alertes après un import WP All Import |

## Pages d'administration

- **Dashboard** — `/wp-admin/admin.php?page=fpv-alerts`
- **Liste des alertes** — `/wp-admin/admin.php?page=fpv-alerts-list`
- **Logs** — `/wp-admin/admin.php?page=fpv-alerts-logs`
- **Paramètres** — `/wp-admin/admin.php?page=fpv-alerts-settings`
- **À propos** — `/wp-admin/admin.php?page=fpv-alerts-about`

## Page publique

- **Désinscription** — `/fpv-unsubscribe/?token={token}`

## Templates d'emails

Les templates d'emails se trouvent dans `/templates/emails/` et peuvent être surchargés dans votre thème en les copiant dans `/votre-theme/fpv-alerts/emails/`.

### Variables disponibles dans les templates

```php
$alert          // Objet alerte
$product_info   // Informations du produit (name, url, image, shop_name)
$change_data    // Données du changement (type, previous_price, current_price, percentage)
$unsubscribe_url // URL de désinscription
```

## Dépannage

### Les alertes ne se déclenchent pas

1. **Vérifier que WP All Import est configuré correctement**
   - Le post type doit être `fpv_product`
   - Les meta `fpv_previous_price` et `fpv_previous_availability` doivent être mises à jour

2. **Vérifier les logs**
   - Accéder à **FPV Alerts → Logs** pour voir les événements
   - Activer le logging dans **Paramètres** si désactivé

3. **Vérifier WP Cron**
   - S'assurer que WP Cron est actif (`DISABLE_WP_CRON` ne doit pas être à `true`)
   - Utiliser WP Crontrol pour vérifier les tâches planifiées

4. **Vérifier les transients**
   - Les imports longs (30+ min) utilisent des transients de 4h
   - Un nouvel import nettoie automatiquement les anciens transients

### Les emails ne sont pas envoyés

1. Vérifier la configuration SMTP de WordPress
2. Tester avec le bouton "Tester" dans la liste des alertes
3. Vérifier les logs pour les erreurs `email_failed`

### Alertes expirées de manière inattendue

- Vérifier que `expires_at` n'est pas défini à une date passée
- La tâche cron `fpv_alerts_daily_cleanup` expire les alertes dont la date est dépassée

## Constantes

```php
FPV_ALERTS_VERSION        // Version actuelle (1.0.0)
FPV_ALERTS_PLUGIN_DIR     // Chemin absolu du plugin
FPV_ALERTS_PLUGIN_URL     // URL du plugin
FPV_ALERTS_PLUGIN_BASENAME // Basename pour hooks
FPV_ALERTS_LOGO_URL       // URL du logo pour emails
```

## Conventions de code

- WordPress Coding Standards
- Préfixe des fonctions : `fpv_alerts_`
- Préfixe des classes : `FPV_Alerts_`
- Nonce AJAX frontend : `fpv_alerts_nonce`
- Nonce AJAX admin : `fpv_alerts_admin_test`
- Text domain : `fpv-alerts`

## Sécurité

- Validation des nonces CSRF sur toutes les requêtes AJAX
- Vérification des capacités utilisateur (`manage_options` pour l'admin)
- Sanitization de toutes les entrées utilisateur
- Tokens de désinscription uniques et sécurisés (64 caractères)
- Échappement de toutes les sorties

## Changelog

### 1.0.0
- Version initiale
- Alertes prix et stock
- Intégration WP All Import
- Interface d'administration
- Notifications par email
- Système de désinscription

## Auteur

**FPVSearch** — [https://fpvsearch.com](https://fpvsearch.com)

## Licence

Ce plugin est un logiciel propriétaire. Tous droits réservés.
