<?php
/**
 * Classe d'activation/désactivation du plugin
 *
 * Gère la création des tables et les options par défaut
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Activator
 *
 * Crée les tables MySQL et initialise les options lors de l'activation
 */
class FPV_Alerts_Activator {

    /**
     * Version de la base de données (pour migrations futures)
     */
    const DB_VERSION = '1.0.0';

    /**
     * Activation du plugin
     *
     * Crée les tables et initialise les options par défaut
     */
    public static function activate() {
        self::create_tables();
        self::create_options();
        self::schedule_cron_events();

        // Stocke la version pour futures migrations
        update_option( 'fpv_alerts_db_version', self::DB_VERSION );

        // Flush les rewrite rules pour la page de désinscription
        flush_rewrite_rules();
    }

    /**
     * Désactivation du plugin
     *
     * Nettoie les tâches cron planifiées
     */
    public static function deactivate() {
        self::unschedule_cron_events();

        // Flush les rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Création des tables MySQL
     *
     * Utilise dbDelta pour créer ou mettre à jour les tables
     */
    private static function create_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Table des alertes
        $table_alerts = $wpdb->prefix . 'fpv_alerts';
        $sql_alerts = "CREATE TABLE {$table_alerts} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            user_email varchar(100) NOT NULL,
            product_id bigint(20) UNSIGNED DEFAULT NULL,
            master_product_id varchar(100) DEFAULT NULL,
            shop_id varchar(50) DEFAULT NULL,
            alert_price tinyint(1) NOT NULL DEFAULT 1,
            alert_stock tinyint(1) NOT NULL DEFAULT 1,
            initial_price decimal(10,2) DEFAULT NULL,
            product_name varchar(255) NOT NULL,
            status enum('active','triggered','expired','cancelled') DEFAULT 'active',
            unsubscribe_token varchar(64) NOT NULL,
            expires_at datetime DEFAULT NULL,
            last_notified_at datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY unique_token (unsubscribe_token),
            KEY idx_user (user_id),
            KEY idx_product (product_id),
            KEY idx_master (master_product_id),
            KEY idx_status (status),
            KEY idx_last_notified (last_notified_at)
        ) {$charset_collate};";

        // Table des logs
        $table_logs = $wpdb->prefix . 'fpv_alert_logs';
        $sql_logs = "CREATE TABLE {$table_logs} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            alert_id bigint(20) UNSIGNED DEFAULT NULL,
            event_type enum('created','triggered','email_sent','email_failed','expired','cancelled') NOT NULL,
            event_data longtext DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_alert (alert_id),
            KEY idx_type (event_type),
            KEY idx_created (created_at)
        ) {$charset_collate};";

        // Exécution via dbDelta
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql_alerts );
        dbDelta( $sql_logs );
    }

    /**
     * Création des options par défaut
     */
    private static function create_options() {
        // Options avec valeurs par défaut (ne pas écraser si existe)
        $default_options = array(
            'fpv_alerts_max_per_user'         => 50,    // Limite d'alertes par utilisateur
            'fpv_alerts_notification_delay'   => 24,    // Heures entre 2 notifications
            'fpv_alerts_logging_enabled'      => true,  // Activer les logs
            'fpv_alerts_log_retention_days'   => 30,    // Durée conservation logs (jours)
            'fpv_alerts_notify_product_deleted' => true, // Notifier si produit supprimé
        );

        foreach ( $default_options as $option_name => $default_value ) {
            if ( false === get_option( $option_name ) ) {
                add_option( $option_name, $default_value );
            }
        }
    }

    /**
     * Planification des tâches cron
     */
    private static function schedule_cron_events() {
        // Nettoyage quotidien des alertes expirées et des vieux logs
        if ( ! wp_next_scheduled( 'fpv_alerts_daily_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'fpv_alerts_daily_cleanup' );
        }
    }

    /**
     * Suppression des tâches cron
     */
    private static function unschedule_cron_events() {
        wp_clear_scheduled_hook( 'fpv_alerts_daily_cleanup' );
        wp_clear_scheduled_hook( 'fpv_alerts_process_import' );
    }
}
