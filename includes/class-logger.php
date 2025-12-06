<?php
/**
 * Classe de logging
 *
 * Système de logs désactivable pour le débogage
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Logger
 *
 * Gère l'enregistrement des logs avec différents niveaux
 */
class FPV_Alerts_Logger {

    /**
     * Niveaux de log
     */
    const LEVEL_DEBUG   = 'debug';
    const LEVEL_INFO    = 'info';
    const LEVEL_WARNING = 'warning';
    const LEVEL_ERROR   = 'error';

    /**
     * Préfixe pour les logs dans error_log
     */
    const LOG_PREFIX = '[FPV_ALERTS]';

    /**
     * Vérifie si le logging est activé
     *
     * @return bool
     */
    private static function is_enabled() {
        return (bool) get_option( 'fpv_alerts_logging_enabled', true );
    }

    /**
     * Log de niveau DEBUG
     *
     * @param string $message Message à logger.
     * @param array  $context Contexte additionnel.
     */
    public static function debug( $message, $context = array() ) {
        if ( ! WP_DEBUG ) {
            return;
        }
        self::log( self::LEVEL_DEBUG, $message, $context );
    }

    /**
     * Log de niveau INFO
     *
     * @param string $message Message à logger.
     * @param array  $context Contexte additionnel.
     */
    public static function info( $message, $context = array() ) {
        self::log( self::LEVEL_INFO, $message, $context );
    }

    /**
     * Log de niveau WARNING
     *
     * @param string $message Message à logger.
     * @param array  $context Contexte additionnel.
     */
    public static function warning( $message, $context = array() ) {
        self::log( self::LEVEL_WARNING, $message, $context );
    }

    /**
     * Log de niveau ERROR
     *
     * @param string $message Message à logger.
     * @param array  $context Contexte additionnel.
     */
    public static function error( $message, $context = array() ) {
        // Les erreurs sont toujours loggées
        self::log( self::LEVEL_ERROR, $message, $context, true );
    }

    /**
     * Méthode principale de logging
     *
     * @param string $level       Niveau du log.
     * @param string $message     Message à logger.
     * @param array  $context     Contexte additionnel.
     * @param bool   $force_log   Forcer le log même si désactivé.
     */
    private static function log( $level, $message, $context = array(), $force_log = false ) {
        // Vérifier si le logging est activé (sauf si forcé)
        if ( ! $force_log && ! self::is_enabled() ) {
            return;
        }

        // Formater le message
        $formatted_message = sprintf(
            '%s [%s] %s',
            self::LOG_PREFIX,
            strtoupper( $level ),
            $message
        );

        // Ajouter le contexte si présent
        if ( ! empty( $context ) ) {
            $formatted_message .= ' | Context: ' . wp_json_encode( $context, JSON_UNESCAPED_UNICODE );
        }

        // Écrire dans error_log
        error_log( $formatted_message );
    }

    /**
     * Log un événement spécifique de sécurité
     *
     * @param string $event   Type d'événement.
     * @param string $details Détails.
     */
    public static function security( $event, $details = '' ) {
        $context = array(
            'event'   => $event,
            'details' => $details,
            'ip'      => self::get_client_ip(),
            'user_id' => get_current_user_id(),
        );

        // Les logs de sécurité sont toujours enregistrés
        self::log( self::LEVEL_WARNING, 'Security event: ' . $event, $context, true );
    }

    /**
     * Récupère l'IP du client de manière sécurisée
     *
     * @return string
     */
    private static function get_client_ip() {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

        // Valider que c'est bien une IP
        if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
            return $ip;
        }

        return 'unknown';
    }

    /**
     * Log le début d'un processus d'import
     *
     * @param int $import_id ID de l'import.
     */
    public static function import_start( $import_id ) {
        self::info( 'Import started', array( 'import_id' => $import_id ) );
    }

    /**
     * Log la fin d'un processus d'import
     *
     * @param int $import_id      ID de l'import.
     * @param int $products_count Nombre de produits traités.
     * @param int $alerts_count   Nombre d'alertes déclenchées.
     */
    public static function import_complete( $import_id, $products_count, $alerts_count ) {
        self::info( 'Import completed', array(
            'import_id'      => $import_id,
            'products_count' => $products_count,
            'alerts_count'   => $alerts_count,
        ) );
    }

    /**
     * Log l'envoi d'une notification
     *
     * @param int    $alert_id ID de l'alerte.
     * @param int    $user_id  ID de l'utilisateur.
     * @param string $type     Type de notification (price_drop, back_in_stock).
     * @param bool   $success  Succès de l'envoi.
     */
    public static function notification_sent( $alert_id, $user_id, $type, $success ) {
        $level = $success ? self::LEVEL_INFO : self::LEVEL_ERROR;
        $message = $success ? 'Notification sent' : 'Notification failed';

        self::log( $level, $message, array(
            'alert_id' => $alert_id,
            'user_id'  => $user_id,
            'type'     => $type,
        ) );
    }
}
