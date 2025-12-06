<?php
/**
 * Classe de gestion AJAX
 *
 * Gère tous les endpoints AJAX du plugin
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Ajax_Handler
 *
 * Enregistre et gère les actions AJAX sécurisées
 */
class FPV_Alerts_Ajax_Handler {

    /**
     * Nom du nonce pour les requêtes AJAX
     */
    const NONCE_ACTION = 'fpv_alerts_nonce';

    /**
     * Initialise les hooks AJAX
     */
    public static function init() {
        // Actions pour utilisateurs connectés uniquement
        add_action( 'wp_ajax_fpv_alerts_create', array( __CLASS__, 'create_alert' ) );
        add_action( 'wp_ajax_fpv_alerts_update', array( __CLASS__, 'update_alert' ) );
        add_action( 'wp_ajax_fpv_alerts_delete', array( __CLASS__, 'delete_alert' ) );
        add_action( 'wp_ajax_fpv_alerts_get_user_alerts', array( __CLASS__, 'get_user_alerts' ) );
        add_action( 'wp_ajax_fpv_alerts_get_product_alert', array( __CLASS__, 'get_product_alert' ) );
    }

    /**
     * Valide une requête AJAX
     *
     * @return bool|WP_Error True si valide, WP_Error sinon.
     */
    private static function validate_request() {
        // Vérification nonce CSRF
        if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
            FPV_Alerts_Logger::security( 'invalid_nonce' );
            wp_send_json_error( array(
                'code'    => 'INVALID_NONCE',
                'message' => __( 'Session expirée. Veuillez rafraîchir la page.', 'fpv-alerts' ),
            ), 403 );
        }

        // Vérification utilisateur connecté
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( array(
                'code'    => 'NOT_LOGGED_IN',
                'message' => __( 'Vous devez être connecté.', 'fpv-alerts' ),
            ), 401 );
        }

        return true;
    }

    /**
     * Créer une nouvelle alerte
     *
     * Action: fpv_alerts_create
     */
    public static function create_alert() {
        self::validate_request();

        $user_id = get_current_user_id();
        $user = get_userdata( $user_id );

        // Vérifier la limite d'alertes
        $max_alerts = (int) get_option( 'fpv_alerts_max_per_user', 50 );
        $current_count = FPV_Alerts_Database::count_user_active_alerts( $user_id );

        if ( $current_count >= $max_alerts ) {
            wp_send_json_error( array(
                'code'    => 'LIMIT_REACHED',
                'message' => sprintf(
                    __( 'Vous avez atteint la limite de %d alertes actives.', 'fpv-alerts' ),
                    $max_alerts
                ),
            ), 400 );
        }

        // Récupérer et valider les paramètres
        $product_id        = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : null;
        $master_product_id = isset( $_POST['master_product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['master_product_id'] ) ) : null;
        $shop_id           = isset( $_POST['shop_id'] ) ? sanitize_text_field( wp_unslash( $_POST['shop_id'] ) ) : null;
        $alert_price       = isset( $_POST['alert_price'] ) ? (bool) $_POST['alert_price'] : true;
        $alert_stock       = isset( $_POST['alert_stock'] ) ? (bool) $_POST['alert_stock'] : true;
        $expires_at        = isset( $_POST['expires_at'] ) && ! empty( $_POST['expires_at'] )
            ? sanitize_text_field( wp_unslash( $_POST['expires_at'] ) )
            : null;

        // Au moins product_id ou master_product_id requis
        if ( ! $product_id && ! $master_product_id ) {
            wp_send_json_error( array(
                'code'    => 'MISSING_TARGET',
                'message' => __( 'Produit non spécifié.', 'fpv-alerts' ),
            ), 400 );
        }

        // Vérifier qu'il n'y a pas déjà une alerte active
        $existing = FPV_Alerts_Database::get_user_product_alert( $user_id, $product_id, $master_product_id );
        if ( $existing ) {
            wp_send_json_error( array(
                'code'    => 'ALERT_EXISTS',
                'message' => __( 'Vous avez déjà une alerte active sur ce produit.', 'fpv-alerts' ),
            ), 400 );
        }

        // Récupérer les infos du produit
        $product_name = '';
        $initial_price = null;

        if ( $product_id ) {
            $post = get_post( $product_id );
            if ( ! $post || 'fpv_product' !== $post->post_type ) {
                wp_send_json_error( array(
                    'code'    => 'PRODUCT_NOT_FOUND',
                    'message' => __( 'Produit non trouvé.', 'fpv-alerts' ),
                ), 404 );
            }

            $product_name = $post->post_title;

            // Prix effectif (sale_price si présent, sinon price)
            $sale_price = get_post_meta( $product_id, 'fpv_sale_price', true );
            $price = get_post_meta( $product_id, '_fpv_price', true );
            $initial_price = ! empty( $sale_price ) ? floatval( $sale_price ) : floatval( $price );

            // Récupérer master_product_id si non fourni
            if ( ! $master_product_id ) {
                $master_product_id = get_post_meta( $product_id, 'fpv_master_product_id', true );
            }

            // Récupérer shop_id si non fourni
            if ( ! $shop_id ) {
                $shop_id = get_post_meta( $product_id, 'fpv_shop_id', true );
            }
        } elseif ( $master_product_id ) {
            // Récupérer un produit de ce groupe pour le nom
            global $wpdb;
            $sample_product = $wpdb->get_row( $wpdb->prepare(
                "SELECT p.ID, p.post_title FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                 WHERE pm.meta_key = 'fpv_master_product_id'
                 AND pm.meta_value = %s
                 AND p.post_type = 'fpv_product'
                 AND p.post_status = 'publish'
                 LIMIT 1",
                $master_product_id
            ) );

            if ( $sample_product ) {
                $product_name = $sample_product->post_title;
            } else {
                wp_send_json_error( array(
                    'code'    => 'PRODUCT_NOT_FOUND',
                    'message' => __( 'Produit non trouvé.', 'fpv-alerts' ),
                ), 404 );
            }
        }

        // Créer l'alerte
        $alert_id = FPV_Alerts_Database::create_alert( array(
            'user_id'           => $user_id,
            'user_email'        => $user->user_email,
            'product_id'        => $product_id,
            'master_product_id' => $master_product_id,
            'shop_id'           => $shop_id,
            'alert_price'       => $alert_price,
            'alert_stock'       => $alert_stock,
            'initial_price'     => $initial_price,
            'product_name'      => $product_name,
            'expires_at'        => $expires_at,
        ) );

        if ( is_wp_error( $alert_id ) ) {
            wp_send_json_error( array(
                'code'    => $alert_id->get_error_code(),
                'message' => $alert_id->get_error_message(),
            ), 500 );
        }

        FPV_Alerts_Logger::info( 'Alert created', array(
            'alert_id' => $alert_id,
            'user_id'  => $user_id,
        ) );

        wp_send_json_success( array(
            'alert_id' => $alert_id,
            'message'  => __( 'Alerte créée avec succès !', 'fpv-alerts' ),
        ) );
    }

    /**
     * Mettre à jour une alerte
     *
     * Action: fpv_alerts_update
     */
    public static function update_alert() {
        self::validate_request();

        $user_id = get_current_user_id();
        $alert_id = isset( $_POST['alert_id'] ) ? absint( $_POST['alert_id'] ) : 0;

        if ( ! $alert_id ) {
            wp_send_json_error( array(
                'code'    => 'MISSING_ALERT_ID',
                'message' => __( 'ID d\'alerte manquant.', 'fpv-alerts' ),
            ), 400 );
        }

        // Vérifier que l'alerte appartient à l'utilisateur
        $alert = FPV_Alerts_Database::get_alert( $alert_id );

        if ( ! $alert || (int) $alert->user_id !== $user_id ) {
            wp_send_json_error( array(
                'code'    => 'NOT_FOUND',
                'message' => __( 'Alerte non trouvée.', 'fpv-alerts' ),
            ), 404 );
        }

        // Préparer les données à mettre à jour
        $update_data = array();

        if ( isset( $_POST['alert_price'] ) ) {
            $update_data['alert_price'] = (int) (bool) $_POST['alert_price'];
        }

        if ( isset( $_POST['alert_stock'] ) ) {
            $update_data['alert_stock'] = (int) (bool) $_POST['alert_stock'];
        }

        if ( isset( $_POST['expires_at'] ) ) {
            $expires_at_value = sanitize_text_field( wp_unslash( $_POST['expires_at'] ) );
            $update_data['expires_at'] = ! empty( $expires_at_value ) ? $expires_at_value : null;
        }

        if ( empty( $update_data ) ) {
            wp_send_json_error( array(
                'code'    => 'NO_DATA',
                'message' => __( 'Aucune donnée à mettre à jour.', 'fpv-alerts' ),
            ), 400 );
        }

        $result = FPV_Alerts_Database::update_alert( $alert_id, $update_data );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array(
                'code'    => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ), 500 );
        }

        // Log la mise à jour
        FPV_Alerts_Logger::info( 'Alert updated', array(
            'alert_id'    => $alert_id,
            'user_id'     => $user_id,
            'update_data' => $update_data,
        ) );

        wp_send_json_success( array(
            'message' => __( 'Alerte mise à jour.', 'fpv-alerts' ),
        ) );
    }

    /**
     * Supprimer une alerte
     *
     * Action: fpv_alerts_delete
     */
    public static function delete_alert() {
        self::validate_request();

        $user_id = get_current_user_id();
        $alert_id = isset( $_POST['alert_id'] ) ? absint( $_POST['alert_id'] ) : 0;

        if ( ! $alert_id ) {
            wp_send_json_error( array(
                'code'    => 'MISSING_ALERT_ID',
                'message' => __( 'ID d\'alerte manquant.', 'fpv-alerts' ),
            ), 400 );
        }

        // Vérifier que l'alerte appartient à l'utilisateur
        $alert = FPV_Alerts_Database::get_alert( $alert_id );

        if ( ! $alert || (int) $alert->user_id !== $user_id ) {
            wp_send_json_error( array(
                'code'    => 'NOT_FOUND',
                'message' => __( 'Alerte non trouvée.', 'fpv-alerts' ),
            ), 404 );
        }

        $result = FPV_Alerts_Database::cancel_alert( $alert_id, 'user_request' );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array(
                'code'    => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ), 500 );
        }

        // Log la suppression
        FPV_Alerts_Logger::info( 'Alert deleted', array(
            'alert_id'     => $alert_id,
            'user_id'      => $user_id,
            'product_name' => $alert->product_name,
        ) );

        wp_send_json_success( array(
            'message' => __( 'Alerte supprimée.', 'fpv-alerts' ),
        ) );
    }

    /**
     * Récupérer les alertes de l'utilisateur
     *
     * Action: fpv_alerts_get_user_alerts
     */
    public static function get_user_alerts() {
        self::validate_request();

        $user_id = get_current_user_id();
        $status = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : null;

        // Valider le statut
        $allowed_status = array( 'active', 'triggered', 'expired', 'cancelled' );
        if ( $status && ! in_array( $status, $allowed_status, true ) ) {
            $status = null;
        }

        $alerts = FPV_Alerts_Database::get_user_alerts( $user_id, $status );

        // Formater les alertes pour la réponse
        $formatted_alerts = array();
        foreach ( $alerts as $alert ) {
            $formatted_alerts[] = array(
                'id'           => (int) $alert->id,
                'product_name' => $alert->product_name,
                'product_id'   => $alert->product_id ? (int) $alert->product_id : null,
                'shop_id'      => $alert->shop_id,
                'alert_price'  => (bool) $alert->alert_price,
                'alert_stock'  => (bool) $alert->alert_stock,
                'status'       => $alert->status,
                'created_at'   => $alert->created_at,
                'expires_at'   => $alert->expires_at,
            );
        }

        wp_send_json_success( array(
            'alerts' => $formatted_alerts,
            'total'  => count( $formatted_alerts ),
        ) );
    }

    /**
     * Vérifier si l'utilisateur a une alerte sur un produit
     *
     * Action: fpv_alerts_get_product_alert
     */
    public static function get_product_alert() {
        self::validate_request();

        $user_id = get_current_user_id();
        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : null;
        $master_product_id = isset( $_POST['master_product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['master_product_id'] ) ) : null;

        if ( ! $product_id && ! $master_product_id ) {
            wp_send_json_error( array(
                'code'    => 'MISSING_TARGET',
                'message' => __( 'Produit non spécifié.', 'fpv-alerts' ),
            ), 400 );
        }

        $alert = FPV_Alerts_Database::get_user_product_alert( $user_id, $product_id, $master_product_id );

        if ( $alert ) {
            wp_send_json_success( array(
                'has_alert' => true,
                'alert'     => array(
                    'id'          => (int) $alert->id,
                    'alert_price' => (bool) $alert->alert_price,
                    'alert_stock' => (bool) $alert->alert_stock,
                    'status'      => $alert->status,
                ),
            ) );
        } else {
            wp_send_json_success( array(
                'has_alert' => false,
                'alert'     => null,
            ) );
        }
    }
}
