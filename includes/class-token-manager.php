<?php
/**
 * Classe de gestion des tokens
 *
 * Génère et valide les tokens de désinscription sécurisés
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Token_Manager
 *
 * Gère les tokens cryptographiquement sécurisés pour la désinscription
 */
class FPV_Alerts_Token_Manager {

    /**
     * Longueur du token en bytes (produit 64 caractères hex)
     */
    const TOKEN_LENGTH = 32;

    /**
     * Génère un token cryptographiquement sécurisé
     *
     * @return string Token de 64 caractères hexadécimaux.
     */
    public static function generate_token() {
        // Utilise random_bytes pour une sécurité cryptographique
        $bytes = random_bytes( self::TOKEN_LENGTH );
        return bin2hex( $bytes );
    }

    /**
     * Valide le format d'un token
     *
     * @param string $token Token à valider.
     * @return bool
     */
    public static function validate_token_format( $token ) {
        // Le token doit être exactement 64 caractères hexadécimaux
        return (bool) preg_match( '/^[a-f0-9]{64}$/i', $token );
    }

    /**
     * Valide un token de désinscription et retourne l'alerte associée
     *
     * @param string $token Token fourni dans l'URL.
     * @return object|WP_Error Alerte ou erreur.
     */
    public static function validate_unsubscribe_token( $token ) {
        // 1. Valider le format du token
        if ( ! self::validate_token_format( $token ) ) {
            FPV_Alerts_Logger::security( 'invalid_token_format', substr( $token, 0, 8 ) . '...' );

            return new WP_Error(
                'INVALID_TOKEN',
                __( 'Lien de désinscription invalide.', 'fpv-alerts' )
            );
        }

        // 2. Rechercher l'alerte correspondante
        $alert = FPV_Alerts_Database::get_alert_by_token( $token );

        if ( ! $alert ) {
            FPV_Alerts_Logger::security( 'token_not_found', substr( $token, 0, 8 ) . '...' );

            return new WP_Error(
                'INVALID_TOKEN',
                __( 'Ce lien de désinscription n\'est plus valide.', 'fpv-alerts' )
            );
        }

        // 3. Vérifier que l'alerte n'est pas déjà annulée
        if ( 'cancelled' === $alert->status ) {
            return new WP_Error(
                'ALREADY_CANCELLED',
                __( 'Cette alerte a déjà été annulée.', 'fpv-alerts' )
            );
        }

        return $alert;
    }

    /**
     * Génère l'URL complète de désinscription
     *
     * @param string $token Token de l'alerte.
     * @return string URL de désinscription.
     */
    public static function get_unsubscribe_url( $token ) {
        return add_query_arg(
            array(
                'fpv_action' => 'unsubscribe',
                'token'      => $token,
            ),
            home_url( '/' )
        );
    }

    /**
     * Régénère le token d'une alerte (en cas de compromission)
     *
     * @param int $alert_id ID de l'alerte.
     * @return string|WP_Error Nouveau token ou erreur.
     */
    public static function regenerate_token( $alert_id ) {
        $new_token = self::generate_token();

        $result = FPV_Alerts_Database::update_alert( $alert_id, array(
            'unsubscribe_token' => $new_token,
        ) );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        FPV_Alerts_Logger::info( 'Token regenerated', array( 'alert_id' => $alert_id ) );

        return $new_token;
    }
}
