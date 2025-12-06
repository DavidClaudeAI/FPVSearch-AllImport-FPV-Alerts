<?php
/**
 * Classe de gestion des tâches Cron
 *
 * Traite les alertes de manière asynchrone via WP Cron
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Cron_Handler
 *
 * Gère le traitement asynchrone des alertes après import
 */
class FPV_Alerts_Cron_Handler {

    /**
     * Initialise les hooks cron
     */
    public static function init() {
        // Traitement des imports
        add_action( 'fpv_alerts_process_import', array( __CLASS__, 'process_import' ), 10, 2 );

        // Nettoyage quotidien
        add_action( 'fpv_alerts_daily_cleanup', array( __CLASS__, 'daily_cleanup' ) );
    }

    /**
     * Traite les alertes après un import
     *
     * @param string $batch_id  ID du batch.
     * @param int    $import_id ID de l'import.
     */
    public static function process_import( $batch_id, $import_id ) {
        FPV_Alerts_Logger::info( 'Processing import batch', array(
            'batch_id'  => $batch_id,
            'import_id' => $import_id,
        ) );

        // Récupérer les produits du batch
        $products = get_transient( 'fpv_alerts_products_' . $batch_id );

        if ( empty( $products ) ) {
            FPV_Alerts_Logger::warning( 'No products found for batch', array( 'batch_id' => $batch_id ) );
            return;
        }

        $changes_detected = array();
        $product_ids_with_changes = array();
        $master_ids_with_changes = array();

        // Analyser chaque produit
        foreach ( $products as $product_id ) {
            $product_changes = array();

            // Vérifier baisse de prix
            $price_drop = FPV_Alerts_Change_Detector::check_price_drop( $product_id );
            if ( $price_drop ) {
                $product_changes['price_drop'] = $price_drop;
            }

            // Vérifier retour en stock
            $back_in_stock = FPV_Alerts_Change_Detector::check_back_in_stock( $product_id );
            if ( $back_in_stock ) {
                $product_changes['back_in_stock'] = $back_in_stock;
            }

            // Si des changements ont été détectés
            if ( ! empty( $product_changes ) ) {
                $product_info = FPV_Alerts_Change_Detector::get_product_info( $product_id );
                $product_changes['product_info'] = $product_info;

                $changes_detected[ $product_id ] = $product_changes;
                $product_ids_with_changes[] = $product_id;

                if ( ! empty( $product_info['master_product_id'] ) ) {
                    $master_ids_with_changes[] = $product_info['master_product_id'];
                }
            }
        }

        // Si aucun changement détecté, terminer
        if ( empty( $changes_detected ) ) {
            FPV_Alerts_Logger::info( 'No price/stock changes detected', array(
                'batch_id'       => $batch_id,
                'products_count' => count( $products ),
            ) );

            // Nettoyer les transients
            delete_transient( 'fpv_alerts_products_' . $batch_id );
            delete_transient( 'fpv_alerts_batch_' . $import_id );

            return;
        }

        $master_ids_with_changes = array_unique( $master_ids_with_changes );

        FPV_Alerts_Logger::info( 'Changes detected', array(
            'products_with_changes' => count( $changes_detected ),
            'master_ids'            => count( $master_ids_with_changes ),
        ) );

        // Trouver les alertes correspondantes
        $matching_alerts = FPV_Alerts_Database::find_matching_alerts(
            $product_ids_with_changes,
            $master_ids_with_changes
        );

        if ( empty( $matching_alerts ) ) {
            FPV_Alerts_Logger::info( 'No matching alerts found', array(
                'batch_id' => $batch_id,
            ) );

            // Nettoyer les transients
            delete_transient( 'fpv_alerts_products_' . $batch_id );
            delete_transient( 'fpv_alerts_batch_' . $import_id );

            return;
        }

        FPV_Alerts_Logger::info( 'Matching alerts found', array(
            'alerts_count' => count( $matching_alerts ),
        ) );

        // Envoyer les notifications groupées
        $notifications_sent = FPV_Alerts_Notification_Service::send_grouped_notifications(
            $matching_alerts,
            $changes_detected
        );

        // Log final
        FPV_Alerts_Logger::import_complete( $import_id, count( $products ), $notifications_sent );

        // Nettoyer les transients
        delete_transient( 'fpv_alerts_products_' . $batch_id );
        delete_transient( 'fpv_alerts_batch_' . $import_id );
    }

    /**
     * Nettoyage quotidien
     *
     * - Expire les alertes dont la date est dépassée
     * - Supprime les vieux logs
     */
    public static function daily_cleanup() {
        FPV_Alerts_Logger::info( 'Daily cleanup started' );

        // Expirer les alertes
        $expired_count = FPV_Alerts_Database::expire_old_alerts();
        FPV_Alerts_Logger::info( 'Expired alerts', array( 'count' => $expired_count ) );

        // Supprimer les vieux logs
        $retention_days = (int) get_option( 'fpv_alerts_log_retention_days', 30 );
        $deleted_logs = FPV_Alerts_Database::delete_old_logs( $retention_days );
        FPV_Alerts_Logger::info( 'Deleted old logs', array( 'count' => $deleted_logs ) );

        // Nettoyer les transients orphelins (> 24h)
        self::cleanup_old_transients();
    }

    /**
     * Nettoie les transients orphelins
     */
    private static function cleanup_old_transients() {
        global $wpdb;

        // Supprimer les transients fpv_alerts_* de plus de 24h
        // Utilisation de prepare() avec LIKE pour sécuriser la requête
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
    }
}
