<?php
/**
 * Plugin Name: FPV Alerts
 * Plugin URI: https://fpvsearch.com
 * Description: Système d'alertes prix et stock pour les produits FPV
 * Version: 1.0.0
 * Author: FPVSearch
 * Author URI: https://fpvsearch.com
 * Text Domain: fpv-alerts
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 *
 * @package FPV_Alerts
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Constantes du plugin
define( 'FPV_ALERTS_VERSION', '1.0.0' );
define( 'FPV_ALERTS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FPV_ALERTS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FPV_ALERTS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// URL du logo pour les emails
define( 'FPV_ALERTS_LOGO_URL', FPV_ALERTS_PLUGIN_URL . 'logo.png' );

/*
// Logo en base64 pour les emails (désactivé)
define( 'FPV_ALERTS_LOGO_BASE64', '...' );
*/

/**
 * Chargement des classes du plugin
 */
function fpv_alerts_load_classes() {
    // Classes de base (toujours chargées)
    require_once FPV_ALERTS_PLUGIN_DIR . 'includes/class-database.php';
    require_once FPV_ALERTS_PLUGIN_DIR . 'includes/class-logger.php';
    require_once FPV_ALERTS_PLUGIN_DIR . 'includes/class-token-manager.php';

    // Gestionnaire AJAX (frontend et admin)
    if ( wp_doing_ajax() ) {
        require_once FPV_ALERTS_PLUGIN_DIR . 'includes/class-ajax-handler.php';
        FPV_Alerts_Ajax_Handler::init();
    }

    // Détection des changements (hooks WP All Import)
    require_once FPV_ALERTS_PLUGIN_DIR . 'includes/class-change-detector.php';
    FPV_Alerts_Change_Detector::init();

    // Gestionnaire Cron
    require_once FPV_ALERTS_PLUGIN_DIR . 'includes/class-cron-handler.php';
    FPV_Alerts_Cron_Handler::init();

    // Service de notifications
    require_once FPV_ALERTS_PLUGIN_DIR . 'includes/class-notification-service.php';

    // Nettoyage (hooks suppression produit/user)
    require_once FPV_ALERTS_PLUGIN_DIR . 'includes/class-cleanup-handler.php';
    FPV_Alerts_Cleanup_Handler::init();

    // Admin (pages admin et requêtes AJAX admin)
    if ( is_admin() ) {
        require_once FPV_ALERTS_PLUGIN_DIR . 'admin/class-admin.php';
        new FPV_Alerts_Admin();
    }

    // Frontend : page de désinscription
    if ( ! is_admin() ) {
        require_once FPV_ALERTS_PLUGIN_DIR . 'public/class-unsubscribe.php';
        new FPV_Alerts_Unsubscribe();
    }
}
add_action( 'plugins_loaded', 'fpv_alerts_load_classes' );

/**
 * Activation du plugin
 */
function fpv_alerts_activate() {
    require_once FPV_ALERTS_PLUGIN_DIR . 'includes/class-activator.php';
    FPV_Alerts_Activator::activate();
}
register_activation_hook( __FILE__, 'fpv_alerts_activate' );

/**
 * Désactivation du plugin
 */
function fpv_alerts_deactivate() {
    require_once FPV_ALERTS_PLUGIN_DIR . 'includes/class-activator.php';
    FPV_Alerts_Activator::deactivate();
}
register_deactivation_hook( __FILE__, 'fpv_alerts_deactivate' );

/**
 * Enregistrement des scripts et styles pour le frontend
 */
function fpv_alerts_enqueue_scripts() {
    // Nonce pour les requêtes AJAX (disponible dans fpvAlertsData.nonce)
    wp_localize_script( 'jquery', 'fpvAlertsData', array(
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'fpv_alerts_nonce' ),
        'i18n'    => array(
            'error'        => __( 'Une erreur est survenue.', 'fpv-alerts' ),
            'success'      => __( 'Opération réussie.', 'fpv-alerts' ),
            'confirm'      => __( 'Êtes-vous sûr ?', 'fpv-alerts' ),
            'notLoggedIn'  => __( 'Vous devez être connecté pour créer une alerte.', 'fpv-alerts' ),
            'limitReached' => __( 'Vous avez atteint la limite d\'alertes.', 'fpv-alerts' ),
        ),
    ) );
}
add_action( 'wp_enqueue_scripts', 'fpv_alerts_enqueue_scripts' );

/**
 * Liens rapides dans la liste des plugins
 *
 * @param array $links Liens existants.
 * @return array
 */
function fpv_alerts_plugin_action_links( $links ) {
    $settings_link = '<a href="' . admin_url( 'admin.php?page=fpv-alerts-settings' ) . '">' . __( 'Paramètres', 'fpv-alerts' ) . '</a>';
    array_unshift( $links, $settings_link );
    return $links;
}
add_filter( 'plugin_action_links_' . FPV_ALERTS_PLUGIN_BASENAME, 'fpv_alerts_plugin_action_links' );
