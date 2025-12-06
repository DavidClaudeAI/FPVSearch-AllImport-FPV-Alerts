<?php
/**
 * Classe de nettoyage
 *
 * Gère le nettoyage automatique lors de la suppression de produits ou utilisateurs
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Cleanup_Handler
 *
 * Hook sur la suppression de produits et utilisateurs pour nettoyer les alertes
 */
class FPV_Alerts_Cleanup_Handler {

    /**
     * Initialise les hooks de nettoyage
     */
    public static function init() {
        // Suppression de produit
        add_action( 'before_delete_post', array( __CLASS__, 'before_delete_product' ), 10, 2 );
        add_action( 'trashed_post', array( __CLASS__, 'on_product_trashed' ) );

        // Suppression d'utilisateur
        add_action( 'delete_user', array( __CLASS__, 'on_user_delete' ), 10, 2 );
    }

    /**
     * Avant la suppression définitive d'un produit
     *
     * @param int     $post_id ID du post.
     * @param WP_Post $post    Objet post.
     */
    public static function before_delete_product( $post_id, $post ) {
        // Ne traiter que les produits FPV
        if ( 'fpv_product' !== $post->post_type ) {
            return;
        }

        self::handle_product_removal( $post_id );
    }

    /**
     * Quand un produit est mis à la corbeille
     *
     * @param int $post_id ID du post.
     */
    public static function on_product_trashed( $post_id ) {
        $post = get_post( $post_id );

        if ( ! $post || 'fpv_product' !== $post->post_type ) {
            return;
        }

        // Pour la corbeille, on ne fait que logger
        // Les alertes restent actives car le produit peut être restauré
        FPV_Alerts_Logger::info( 'Product trashed', array( 'product_id' => $post_id ) );
    }

    /**
     * Gère la suppression d'un produit
     *
     * @param int $product_id ID du produit.
     */
    private static function handle_product_removal( $product_id ) {
        $master_product_id = get_post_meta( $product_id, 'fpv_master_product_id', true );

        // Annuler les alertes liées
        $cancelled = FPV_Alerts_Database::cancel_product_alerts( $product_id, $master_product_id );

        if ( $cancelled > 0 ) {
            FPV_Alerts_Logger::info( 'Alerts cancelled due to product deletion', array(
                'product_id'        => $product_id,
                'master_product_id' => $master_product_id,
                'alerts_cancelled'  => $cancelled,
            ) );

            // Notifier les utilisateurs si l'option est activée
            if ( get_option( 'fpv_alerts_notify_product_deleted', true ) ) {
                self::notify_users_product_deleted( $product_id );
            }
        }
    }

    /**
     * Notifie les utilisateurs que le produit a été supprimé
     *
     * @param int $product_id ID du produit.
     */
    private static function notify_users_product_deleted( $product_id ) {
        // Récupérer les alertes qui viennent d'être expirées
        global $wpdb;

        $table = FPV_Alerts_Database::get_alerts_table();

        $alerts = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE (product_id = %d OR master_product_id = (
                SELECT meta_value FROM {$wpdb->postmeta}
                WHERE post_id = %d AND meta_key = 'fpv_master_product_id'
                LIMIT 1
             ))
             AND status = 'cancelled'
             AND updated_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)",
            $product_id,
            $product_id
        ) );

        foreach ( $alerts as $alert ) {
            FPV_Alerts_Notification_Service::send_single_notification(
                $alert->id,
                'product_deleted',
                array(
                    'message' => sprintf(
                        'Le produit "%s" n\'est plus disponible. Votre alerte a été désactivée automatiquement.',
                        $alert->product_name
                    ),
                )
            );
        }
    }

    /**
     * Quand un utilisateur est supprimé
     *
     * @param int      $user_id  ID de l'utilisateur.
     * @param int|null $reassign ID de l'utilisateur pour réassigner le contenu.
     */
    public static function on_user_delete( $user_id, $reassign = null ) {
        // Annuler toutes les alertes de l'utilisateur
        $cancelled = FPV_Alerts_Database::cancel_all_user_alerts( $user_id, 'user_deleted' );

        FPV_Alerts_Logger::info( 'User deleted, alerts cancelled', array(
            'user_id'          => $user_id,
            'alerts_cancelled' => $cancelled,
        ) );
    }
}
