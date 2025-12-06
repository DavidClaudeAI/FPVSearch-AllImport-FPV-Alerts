<?php
/**
 * Classe de gestion de la base de données
 *
 * Gère toutes les opérations CRUD sur les tables des alertes
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Database
 *
 * Méthodes statiques pour interagir avec les tables wp_fpv_alerts et wp_fpv_alert_logs
 */
class FPV_Alerts_Database {

    /**
     * Retourne le nom de la table des alertes
     *
     * @return string
     */
    public static function get_alerts_table() {
        global $wpdb;
        return $wpdb->prefix . 'fpv_alerts';
    }

    /**
     * Retourne le nom de la table des logs
     *
     * @return string
     */
    public static function get_logs_table() {
        global $wpdb;
        return $wpdb->prefix . 'fpv_alert_logs';
    }

    // ========================================================================
    // CRUD ALERTES
    // ========================================================================

    /**
     * Crée une nouvelle alerte
     *
     * @param array $data Données de l'alerte.
     * @return int|WP_Error ID de l'alerte créée ou erreur.
     */
    public static function create_alert( $data ) {
        global $wpdb;

        $table = self::get_alerts_table();

        // Génération du token de désinscription
        $unsubscribe_token = FPV_Alerts_Token_Manager::generate_token();

        // Préparation des données
        $insert_data = array(
            'user_id'           => absint( $data['user_id'] ),
            'user_email'        => sanitize_email( $data['user_email'] ),
            'product_id'        => isset( $data['product_id'] ) ? absint( $data['product_id'] ) : null,
            'master_product_id' => isset( $data['master_product_id'] ) ? sanitize_text_field( $data['master_product_id'] ) : null,
            'shop_id'           => isset( $data['shop_id'] ) ? sanitize_text_field( $data['shop_id'] ) : null,
            'alert_price'       => isset( $data['alert_price'] ) ? (int) $data['alert_price'] : 1,
            'alert_stock'       => isset( $data['alert_stock'] ) ? (int) $data['alert_stock'] : 1,
            'initial_price'     => isset( $data['initial_price'] ) ? floatval( $data['initial_price'] ) : null,
            'product_name'      => sanitize_text_field( $data['product_name'] ),
            'status'            => 'active',
            'unsubscribe_token' => $unsubscribe_token,
            'expires_at'        => isset( $data['expires_at'] ) && ! empty( $data['expires_at'] ) && $data['expires_at'] !== '0000-00-00 00:00:00'
                ? $data['expires_at']
                : null,
            'created_at'        => current_time( 'mysql' ),
            'updated_at'        => current_time( 'mysql' ),
        );

        $format = array( '%d', '%s', '%d', '%s', '%s', '%d', '%d', '%f', '%s', '%s', '%s', '%s', '%s', '%s' );

        // Transaction pour garantir la cohérence
        $wpdb->query( 'START TRANSACTION' );

        try {
            $result = $wpdb->insert( $table, $insert_data, $format );

            if ( false === $result ) {
                // Log l'erreur SQL en interne sans l'exposer
                FPV_Alerts_Logger::error( 'db_insert_failed', array(
                    'table' => $table,
                    'error' => $wpdb->last_error,
                ) );
                throw new Exception( 'Database insert failed' );
            }

            $alert_id = $wpdb->insert_id;

            // Log de création
            self::insert_log( $alert_id, 'created', array(
                'user_id'      => $insert_data['user_id'],
                'product_name' => $insert_data['product_name'],
            ) );

            $wpdb->query( 'COMMIT' );

            return $alert_id;

        } catch ( Exception $e ) {
            $wpdb->query( 'ROLLBACK' );

            FPV_Alerts_Logger::error( 'create_alert_failed', array(
                'error' => $e->getMessage(),
                'data'  => $data,
            ) );

            return new WP_Error( 'DB_ERROR', __( 'Erreur lors de la création de l\'alerte.', 'fpv-alerts' ) );
        }
    }

    /**
     * Met à jour une alerte existante
     *
     * @param int   $alert_id ID de l'alerte.
     * @param array $data     Données à mettre à jour.
     * @return bool|WP_Error
     */
    public static function update_alert( $alert_id, $data ) {
        global $wpdb;

        $table = self::get_alerts_table();

        // Champs autorisés à la mise à jour
        $allowed_fields = array( 'alert_price', 'alert_stock', 'expires_at', 'status', 'last_notified_at' );

        $update_data = array();
        $format = array();

        foreach ( $allowed_fields as $field ) {
            if ( isset( $data[ $field ] ) ) {
                $update_data[ $field ] = $data[ $field ];

                // Déterminer le format
                if ( in_array( $field, array( 'alert_price', 'alert_stock' ), true ) ) {
                    $format[] = '%d';
                } else {
                    $format[] = '%s';
                }
            }
        }

        if ( empty( $update_data ) ) {
            return new WP_Error( 'NO_DATA', __( 'Aucune donnée à mettre à jour.', 'fpv-alerts' ) );
        }

        $update_data['updated_at'] = current_time( 'mysql' );
        $format[] = '%s';

        $result = $wpdb->update(
            $table,
            $update_data,
            array( 'id' => $alert_id ),
            $format,
            array( '%d' )
        );

        if ( false === $result ) {
            return new WP_Error( 'DB_ERROR', __( 'Erreur lors de la mise à jour.', 'fpv-alerts' ) );
        }

        return true;
    }

    /**
     * Supprime une alerte (soft delete via statut 'cancelled')
     *
     * @param int    $alert_id ID de l'alerte.
     * @param string $reason   Raison de l'annulation.
     * @return bool|WP_Error
     */
    public static function cancel_alert( $alert_id, $reason = 'user_request' ) {
        global $wpdb;

        $table = self::get_alerts_table();

        $result = $wpdb->update(
            $table,
            array(
                'status'     => 'cancelled',
                'updated_at' => current_time( 'mysql' ),
            ),
            array( 'id' => $alert_id ),
            array( '%s', '%s' ),
            array( '%d' )
        );

        if ( false === $result ) {
            return new WP_Error( 'DB_ERROR', __( 'Erreur lors de l\'annulation.', 'fpv-alerts' ) );
        }

        // Vérifier qu'au moins une ligne a été modifiée
        if ( 0 === $result ) {
            return new WP_Error( 'NOT_MODIFIED', __( 'Alerte non trouvée ou déjà annulée.', 'fpv-alerts' ) );
        }

        // Log l'annulation
        self::insert_log( $alert_id, 'cancelled', array( 'reason' => $reason ) );

        return true;
    }

    /**
     * Récupère une alerte par son ID
     *
     * @param int $alert_id ID de l'alerte.
     * @return object|null
     */
    public static function get_alert( $alert_id ) {
        global $wpdb;

        $table = self::get_alerts_table();

        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE id = %d",
            $alert_id
        ) );
    }

    /**
     * Récupère une alerte par son token de désinscription
     *
     * @param string $token Token de désinscription.
     * @return object|null
     */
    public static function get_alert_by_token( $token ) {
        global $wpdb;

        $table = self::get_alerts_table();

        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE unsubscribe_token = %s LIMIT 1",
            $token
        ) );
    }

    /**
     * Récupère les alertes d'un utilisateur
     *
     * @param int    $user_id ID de l'utilisateur.
     * @param string $status  Statut à filtrer (optionnel).
     * @return array
     */
    public static function get_user_alerts( $user_id, $status = null ) {
        global $wpdb;

        $table = self::get_alerts_table();

        $sql = "SELECT * FROM {$table} WHERE user_id = %d";
        $params = array( $user_id );

        if ( $status ) {
            $sql .= " AND status = %s";
            $params[] = $status;
        }

        $sql .= " ORDER BY created_at DESC";

        return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
    }

    /**
     * Compte les alertes actives d'un utilisateur
     *
     * @param int $user_id ID de l'utilisateur.
     * @return int
     */
    public static function count_user_active_alerts( $user_id ) {
        global $wpdb;

        $table = self::get_alerts_table();

        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND status = 'active'",
            $user_id
        ) );
    }

    /**
     * Vérifie si l'utilisateur a déjà une alerte active sur un produit
     *
     * @param int         $user_id           ID de l'utilisateur.
     * @param int|null    $product_id        ID du produit (optionnel).
     * @param string|null $master_product_id ID master (optionnel).
     * @return object|null L'alerte existante ou null.
     */
    public static function get_user_product_alert( $user_id, $product_id = null, $master_product_id = null ) {
        global $wpdb;

        $table = self::get_alerts_table();

        if ( $product_id ) {
            return $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM {$table} WHERE user_id = %d AND product_id = %d AND status = 'active' LIMIT 1",
                $user_id,
                $product_id
            ) );
        }

        if ( $master_product_id ) {
            return $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM {$table} WHERE user_id = %d AND master_product_id = %s AND status = 'active' LIMIT 1",
                $user_id,
                $master_product_id
            ) );
        }

        return null;
    }

    /**
     * Recherche les alertes actives correspondant à des changements de produits
     *
     * @param array $product_ids        Liste des product_id modifiés.
     * @param array $master_product_ids Liste des master_product_id modifiés.
     * @return array
     */
    public static function find_matching_alerts( $product_ids, $master_product_ids ) {
        global $wpdb;

        $table = self::get_alerts_table();

        $conditions = array();
        $params = array();

        // Alertes sur product_id spécifique
        if ( ! empty( $product_ids ) ) {
            $placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
            $conditions[] = "product_id IN ({$placeholders})";
            $params = array_merge( $params, $product_ids );
        }

        // Alertes sur master_product_id (tous shops)
        if ( ! empty( $master_product_ids ) ) {
            $placeholders = implode( ',', array_fill( 0, count( $master_product_ids ), '%s' ) );
            $conditions[] = "master_product_id IN ({$placeholders})";
            $params = array_merge( $params, $master_product_ids );
        }

        if ( empty( $conditions ) ) {
            return array();
        }

        $where_conditions = implode( ' OR ', $conditions );

        $sql = "SELECT * FROM {$table}
                WHERE status = 'active'
                AND ({$where_conditions})
                AND (last_notified_at IS NULL OR last_notified_at < DATE_SUB(NOW(), INTERVAL %d HOUR))";

        $params[] = (int) get_option( 'fpv_alerts_notification_delay', 24 );

        return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
    }

    /**
     * Met à jour la date de dernière notification
     *
     * L'alerte reste en statut 'active' pour permettre des notifications futures
     * après le délai configuré (par défaut 24h).
     *
     * @param int $alert_id ID de l'alerte.
     * @return bool
     */
    public static function mark_as_notified( $alert_id ) {
        global $wpdb;

        $table = self::get_alerts_table();

        // On garde le statut 'active' pour permettre les notifications futures
        // Le délai entre notifications est géré par find_matching_alerts()
        return (bool) $wpdb->update(
            $table,
            array(
                'last_notified_at' => current_time( 'mysql' ),
                'updated_at'       => current_time( 'mysql' ),
            ),
            array( 'id' => $alert_id ),
            array( '%s', '%s' ),
            array( '%d' )
        );
    }

    /**
     * Expire les alertes dont la date d'expiration est dépassée
     *
     * @return int Nombre d'alertes expirées.
     */
    public static function expire_old_alerts() {
        global $wpdb;

        $table = self::get_alerts_table();

        $result = $wpdb->query(
            "UPDATE {$table}
             SET status = 'expired', updated_at = NOW()
             WHERE status = 'active'
             AND expires_at IS NOT NULL
             AND expires_at != '0000-00-00 00:00:00'
             AND expires_at < NOW()"
        );

        return $result;
    }

    /**
     * Annule toutes les alertes d'un utilisateur
     *
     * @param int    $user_id ID de l'utilisateur.
     * @param string $reason  Raison.
     * @return int Nombre d'alertes annulées.
     */
    public static function cancel_all_user_alerts( $user_id, $reason = 'user_deleted' ) {
        global $wpdb;

        $table = self::get_alerts_table();

        return $wpdb->query( $wpdb->prepare(
            "UPDATE {$table}
             SET status = 'cancelled', updated_at = NOW()
             WHERE user_id = %d AND status = 'active'",
            $user_id
        ) );
    }

    /**
     * Annule les alertes liées à un produit supprimé
     *
     * @param int    $product_id        ID du produit.
     * @param string $master_product_id ID master.
     * @return int Nombre d'alertes annulées.
     */
    public static function cancel_product_alerts( $product_id, $master_product_id = null ) {
        global $wpdb;

        $table = self::get_alerts_table();

        $conditions = array( "product_id = %d" );
        $params = array( $product_id );

        if ( $master_product_id ) {
            // Vérifie s'il reste d'autres produits avec ce master
            $remaining = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta}
                 WHERE meta_key = 'fpv_master_product_id'
                 AND meta_value = %s
                 AND post_id != %d",
                $master_product_id,
                $product_id
            ) );

            // Si c'est le dernier produit du groupe, annuler aussi les alertes master
            if ( 0 === (int) $remaining ) {
                $conditions[] = "master_product_id = %s";
                $params[] = $master_product_id;
            }
        }

        $where = implode( ' OR ', $conditions );

        return $wpdb->query( $wpdb->prepare(
            "UPDATE {$table}
             SET status = 'cancelled', updated_at = NOW()
             WHERE status = 'active' AND ({$where})",
            $params
        ) );
    }

    // ========================================================================
    // CRUD LOGS
    // ========================================================================

    /**
     * Insère un log
     *
     * @param int    $alert_id   ID de l'alerte.
     * @param string $event_type Type d'événement.
     * @param array  $event_data Données de l'événement.
     * @return int|false
     */
    public static function insert_log( $alert_id, $event_type, $event_data = array() ) {
        // Vérifier si le logging est activé
        if ( ! get_option( 'fpv_alerts_logging_enabled', true ) ) {
            return false;
        }

        global $wpdb;

        $table = self::get_logs_table();

        return $wpdb->insert(
            $table,
            array(
                'alert_id'   => $alert_id,
                'event_type' => $event_type,
                'event_data' => wp_json_encode( $event_data ),
                'created_at' => current_time( 'mysql' ),
            ),
            array( '%d', '%s', '%s', '%s' )
        );
    }

    /**
     * Récupère les logs d'une alerte
     *
     * @param int $alert_id ID de l'alerte.
     * @return array
     */
    public static function get_alert_logs( $alert_id ) {
        global $wpdb;

        $table = self::get_logs_table();

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE alert_id = %d ORDER BY created_at DESC",
            $alert_id
        ) );
    }

    /**
     * Supprime les vieux logs
     *
     * @param int $days Nombre de jours à conserver.
     * @return int Nombre de logs supprimés.
     */
    public static function delete_old_logs( $days = 30 ) {
        global $wpdb;

        $table = self::get_logs_table();

        return $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$table} WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $days
        ) );
    }

    // ========================================================================
    // STATISTIQUES ADMIN
    // ========================================================================

    /**
     * Récupère les statistiques globales
     *
     * @return array
     */
    public static function get_stats() {
        global $wpdb;

        $table = self::get_alerts_table();

        $stats = array();

        // Alertes par statut (requête sans paramètres externes, mais utilisons prepare pour cohérence)
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table est sécurisé via $wpdb->prefix
        $status_counts = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT status, COUNT(*) as count FROM {$table} WHERE status IN (%s, %s, %s, %s) GROUP BY status",
                'active',
                'triggered',
                'expired',
                'cancelled'
            ),
            OBJECT_K
        );

        $stats['total_active']    = isset( $status_counts['active'] ) ? (int) $status_counts['active']->count : 0;
        $stats['total_triggered'] = isset( $status_counts['triggered'] ) ? (int) $status_counts['triggered']->count : 0;
        $stats['total_expired']   = isset( $status_counts['expired'] ) ? (int) $status_counts['expired']->count : 0;
        $stats['total_cancelled'] = isset( $status_counts['cancelled'] ) ? (int) $status_counts['cancelled']->count : 0;

        // Alertes déclenchées aujourd'hui
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table est sécurisé via $wpdb->prefix
        $stats['triggered_today'] = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE status = %s
                 AND DATE(updated_at) = CURDATE()",
                'triggered'
            )
        );

        // Nombre d'utilisateurs avec alertes actives
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table est sécurisé via $wpdb->prefix
        $stats['users_with_alerts'] = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT user_id) FROM {$table} WHERE status = %s",
                'active'
            )
        );

        return $stats;
    }

    /**
     * Récupère la liste des alertes pour l'admin avec pagination
     *
     * @param array $args Arguments (status, search, orderby, order, per_page, paged).
     * @return array
     */
    public static function get_admin_alerts( $args = array() ) {
        global $wpdb;

        $table = self::get_alerts_table();

        $defaults = array(
            'status'   => '',
            'search'   => '',
            'orderby'  => 'created_at',
            'order'    => 'DESC',
            'per_page' => 20,
            'paged'    => 1,
        );

        $args = wp_parse_args( $args, $defaults );

        $where = array( '1=1' );
        $params = array();

        // Filtre par statut
        if ( ! empty( $args['status'] ) ) {
            $where[] = 'status = %s';
            $params[] = $args['status'];
        }

        // Recherche
        if ( ! empty( $args['search'] ) ) {
            $where[] = '(product_name LIKE %s OR user_email LIKE %s)';
            $search_term = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            $params[] = $search_term;
            $params[] = $search_term;
        }

        $where_clause = implode( ' AND ', $where );

        // Orderby sécurisé
        $allowed_orderby = array( 'id', 'created_at', 'updated_at', 'status', 'product_name' );
        $orderby = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
        $order = strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';

        // Pagination
        $offset = ( $args['paged'] - 1 ) * $args['per_page'];

        // Requête principale
        $sql = "SELECT * FROM {$table} WHERE {$where_clause} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
        $params[] = $args['per_page'];
        $params[] = $offset;

        $items = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

        // Total
        $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_clause}";
        $total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, array_slice( $params, 0, -2 ) ) );

        return array(
            'items' => $items,
            'total' => $total,
        );
    }
}
