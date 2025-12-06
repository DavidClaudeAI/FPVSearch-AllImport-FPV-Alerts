<?php
/**
 * Désinstallation du plugin FPV Alerts
 *
 * Ce fichier est exécuté lors de la suppression complète du plugin
 * Il nettoie toutes les données créées par le plugin
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : vérifier que WordPress appelle ce fichier
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

// Supprimer les tables
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fpv_alerts" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fpv_alert_logs" );

// Supprimer les options
$options_to_delete = array(
    'fpv_alerts_db_version',
    'fpv_alerts_max_per_user',
    'fpv_alerts_notification_delay',
    'fpv_alerts_logging_enabled',
    'fpv_alerts_log_retention_days',
    'fpv_alerts_notify_product_deleted',
);

foreach ( $options_to_delete as $option ) {
    delete_option( $option );
}

// Supprimer les tâches cron planifiées
wp_clear_scheduled_hook( 'fpv_alerts_daily_cleanup' );
wp_clear_scheduled_hook( 'fpv_alerts_process_import' );

// Supprimer les transients
$like_transient = $wpdb->esc_like( '_transient_fpv_alerts_' ) . '%';
$like_timeout   = $wpdb->esc_like( '_transient_timeout_fpv_alerts_' ) . '%';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options}
         WHERE option_name LIKE %s
         OR option_name LIKE %s",
        $like_transient,
        $like_timeout
    )
);

// Flush les rewrite rules
flush_rewrite_rules();
