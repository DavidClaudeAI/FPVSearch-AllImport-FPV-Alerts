<?php
/**
 * Classe de détection des changements
 *
 * Détecte les changements de prix et de stock après un import WP All Import
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Change_Detector
 *
 * Hook sur WP All Import pour détecter les changements et déclencher les alertes
 */
class FPV_Alerts_Change_Detector {

    /**
     * ID du batch en cours (utilisé dans la même requête uniquement)
     *
     * @var string
     */
    private static $batch_id = '';

    /**
     * ID de l'import en cours (utilisé dans la même requête uniquement)
     *
     * @var int
     */
    private static $import_id = 0;

    /**
     * Initialise les hooks
     */
    public static function init() {
        // Hook avant l'import : préparation du batch
        add_action( 'pmxi_before_xml_import', array( __CLASS__, 'before_import' ), 10, 1 );

        // Hook pendant l'import : capture des produits mis à jour
        add_action( 'pmxi_saved_post', array( __CLASS__, 'on_product_saved' ), 99, 3 );

        // Hook après l'import : planification du traitement asynchrone
        add_action( 'pmxi_after_xml_import', array( __CLASS__, 'after_import' ), 10, 1 );
    }

    /**
     * Avant l'import : génère un batch_id unique
     *
     * @param int $import_id ID de l'import WP All Import.
     */
    public static function before_import( $import_id ) {
        // Nettoyer l'ancien batch s'il existe (cas où un import précédent n'a pas été nettoyé)
        $old_batch_id = get_transient( 'fpv_alerts_batch_' . $import_id );
        if ( $old_batch_id ) {
            delete_transient( 'fpv_alerts_products_' . $old_batch_id );
        }

        self::$batch_id = uniqid( 'fpv_import_', true );
        self::$import_id = $import_id;

        FPV_Alerts_Logger::import_start( $import_id );

        // Stocker le batch_id pour le traitement asynchrone (4h pour les imports)
        set_transient( 'fpv_alerts_batch_' . $import_id, self::$batch_id, 4 * HOUR_IN_SECONDS );
    }

    /**
     * Récupère l'ID de l'import en cours depuis WP All Import
     *
     * @return int|false
     */
    private static function get_current_import_id() {
        // Méthode 1 : Variable statique (si même requête)
        if ( self::$import_id ) {
            return self::$import_id;
        }

        // Méthode 2 : Chercher le dernier batch actif dans les transients
        global $wpdb;
        $result = $wpdb->get_row(
            "SELECT option_name, option_value FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_fpv_alerts_batch_%'
             ORDER BY option_id DESC
             LIMIT 1"
        );

        if ( $result ) {
            // Extraire l'import_id du nom du transient
            preg_match( '/fpv_alerts_batch_(\d+)/', $result->option_name, $matches );
            if ( isset( $matches[1] ) ) {
                return (int) $matches[1];
            }
        }

        return false;
    }

    /**
     * Pendant l'import : capture chaque produit FPV
     *
     * @param int    $post_id   ID du post.
     * @param object $xml_node  Noeud XML.
     * @param bool   $is_update True si mise à jour, false si création.
     */
    public static function on_product_saved( $post_id, $xml_node, $is_update ) {
        $post = get_post( $post_id );

        // Ne traiter que les produits FPV
        if ( ! $post || 'fpv_product' !== $post->post_type ) {
            return;
        }

        // Récupérer l'import_id (persiste entre requêtes via transient)
        $import_id = self::get_current_import_id();
        if ( ! $import_id ) {
            FPV_Alerts_Logger::warning( 'No import_id found in on_product_saved', array(
                'product_id' => $post_id,
            ) );
            return;
        }

        // Récupérer le batch_id depuis le transient (persiste entre requêtes)
        $batch_id = get_transient( 'fpv_alerts_batch_' . $import_id );
        if ( ! $batch_id ) {
            FPV_Alerts_Logger::warning( 'No batch_id found in on_product_saved', array(
                'product_id' => $post_id,
                'import_id'  => $import_id,
            ) );
            return;
        }

        // Log pour debug
        FPV_Alerts_Logger::debug( 'Product captured during import', array(
            'product_id' => $post_id,
            'is_update'  => $is_update,
            'batch_id'   => $batch_id,
        ) );

        // Stocker IMMÉDIATEMENT dans le transient (pas dans variable statique)
        $transient_key = 'fpv_alerts_products_' . $batch_id;
        $existing = get_transient( $transient_key );

        if ( ! is_array( $existing ) ) {
            $existing = array();
        }

        // Ajouter le produit s'il n'est pas déjà présent
        if ( ! in_array( $post_id, $existing, true ) ) {
            $existing[] = $post_id;
            set_transient( $transient_key, $existing, 4 * HOUR_IN_SECONDS );
        }
    }

    /**
     * Après l'import : planifie le traitement asynchrone
     *
     * @param int $import_id ID de l'import.
     */
    public static function after_import( $import_id ) {
        $batch_id = get_transient( 'fpv_alerts_batch_' . $import_id );

        if ( ! $batch_id ) {
            FPV_Alerts_Logger::warning( 'No batch_id found after import', array( 'import_id' => $import_id ) );
            return;
        }

        // Vérifier qu'il y a des produits à traiter
        $products = get_transient( 'fpv_alerts_products_' . $batch_id );

        if ( empty( $products ) ) {
            FPV_Alerts_Logger::info( 'No products to check for alerts', array(
                'import_id' => $import_id,
                'batch_id'  => $batch_id,
            ) );
            return;
        }

        FPV_Alerts_Logger::info( 'Scheduling alert check', array(
            'import_id'      => $import_id,
            'batch_id'       => $batch_id,
            'products_count' => count( $products ),
        ) );

        // Planifier le traitement dans 30 secondes
        wp_schedule_single_event(
            time() + 30,
            'fpv_alerts_process_import',
            array( $batch_id, $import_id )
        );
    }

    /**
     * Compare les prix et détecte une baisse
     *
     * @param int $product_id ID du produit.
     * @return array|false Données du changement ou false.
     */
    public static function check_price_drop( $product_id ) {
        // Prix effectif actuel (sale_price si présent et > 0, sinon price)
        $sale_price = get_post_meta( $product_id, 'fpv_sale_price', true );
        $price = get_post_meta( $product_id, '_fpv_price', true );
        $current_price = ! empty( $sale_price ) && floatval( $sale_price ) > 0
            ? floatval( $sale_price )
            : floatval( $price );

        // Prix précédent
        $previous_price = floatval( get_post_meta( $product_id, 'fpv_previous_price', true ) );

        // Vérifier s'il y a une baisse de prix
        if ( $previous_price > 0 && $current_price > 0 && $current_price < $previous_price ) {
            return array(
                'type'           => 'price_drop',
                'previous_price' => $previous_price,
                'current_price'  => $current_price,
                'difference'     => $previous_price - $current_price,
                'percentage'     => round( ( 1 - ( $current_price / $previous_price ) ) * 100, 1 ),
            );
        }

        return false;
    }

    /**
     * Compare la disponibilité et détecte un retour en stock
     *
     * @param int $product_id ID du produit.
     * @return array|false Données du changement ou false.
     */
    public static function check_back_in_stock( $product_id ) {
        $current_availability = get_post_meta( $product_id, 'fpv_availability', true );
        $previous_availability = get_post_meta( $product_id, 'fpv_previous_availability', true );

        // Liste des statuts "en stock"
        $in_stock_values = array( 'En stock', 'In stock', 'Disponible', 'instock' );

        // Liste des statuts "hors stock"
        $out_of_stock_values = array( 'Épuisé', 'Rupture', 'Out of stock', 'Indisponible', 'outofstock', 'Bientôt disponible', '' );

        $is_now_in_stock = in_array( $current_availability, $in_stock_values, true );
        $was_out_of_stock = in_array( $previous_availability, $out_of_stock_values, true );

        if ( $is_now_in_stock && $was_out_of_stock ) {
            return array(
                'type'                  => 'back_in_stock',
                'previous_availability' => $previous_availability,
                'current_availability'  => $current_availability,
            );
        }

        return false;
    }

    /**
     * Récupère les informations complètes d'un produit pour les notifications
     *
     * @param int $product_id ID du produit.
     * @return array
     */
    public static function get_product_info( $product_id ) {
        $post = get_post( $product_id );
        $master_product_id = get_post_meta( $product_id, 'fpv_master_product_id', true );

        // Construire l'URL vers la page alerte-produit
        $product_url = self::build_alert_product_url( $product_id, $master_product_id );

        // Récupérer l'image du produit
        $product_image = '';
        if ( has_post_thumbnail( $product_id ) ) {
            $image_id = get_post_thumbnail_id( $product_id );
            $image_src = wp_get_attachment_image_src( $image_id, 'medium' );
            if ( $image_src ) {
                $product_image = $image_src[0];
            }
        }

        return array(
            'product_id'        => $product_id,
            'product_name'      => $post ? $post->post_title : '',
            'product_url'       => $product_url,
            'product_image'     => $product_image,
            'master_product_id' => $master_product_id,
            'shop_id'           => get_post_meta( $product_id, 'fpv_shop_id', true ),
            'shop_name'         => get_post_meta( $product_id, 'fpv_shop_name', true ),
        );
    }

    /**
     * Construit l'URL vers la page alerte-produit
     *
     * @param int    $product_id        ID du produit.
     * @param string $master_product_id Master product ID (optionnel).
     * @return string
     */
    public static function build_alert_product_url( $product_id, $master_product_id = '' ) {
        $url = home_url( '/alerte-produit/' );

        $params = array(
            'product_id' => $product_id,
        );

        // Ajouter master_product_id seulement s'il n'est pas vide
        if ( ! empty( $master_product_id ) ) {
            $params['fpv_master_product_id'] = $master_product_id;
        }

        return add_query_arg( $params, $url );
    }
}
