<?php
/**
 * Classe de désinscription
 *
 * Gère la page de confirmation de désinscription
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Unsubscribe
 *
 * Affiche la page de confirmation et traite la désinscription
 */
class FPV_Alerts_Unsubscribe {

    /**
     * Constructeur
     */
    public function __construct() {
        add_action( 'init', array( $this, 'add_rewrite_rules' ) );
        add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
        add_action( 'template_redirect', array( $this, 'handle_unsubscribe' ) );
    }

    /**
     * Ajoute les règles de réécriture
     */
    public function add_rewrite_rules() {
        add_rewrite_rule(
            '^fpv-alerts/unsubscribe/?$',
            'index.php?fpv_action=unsubscribe',
            'top'
        );
    }

    /**
     * Ajoute les variables de requête
     *
     * @param array $vars Variables existantes.
     * @return array
     */
    public function add_query_vars( $vars ) {
        $vars[] = 'fpv_action';
        $vars[] = 'token';
        return $vars;
    }

    /**
     * Gère la requête de désinscription
     */
    public function handle_unsubscribe() {
        $fpv_action = get_query_var( 'fpv_action' );

        if ( 'unsubscribe' !== $fpv_action ) {
            return;
        }

        $token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';

        if ( empty( $token ) ) {
            $this->render_error_page( __( 'Lien invalide.', 'fpv-alerts' ) );
            exit;
        }

        // Valider le token
        $alert = FPV_Alerts_Token_Manager::validate_unsubscribe_token( $token );

        if ( is_wp_error( $alert ) ) {
            $this->render_error_page( $alert->get_error_message() );
            exit;
        }

        // Traitement POST : confirmation de désinscription
        if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
            $this->process_unsubscribe( $alert, $token );
            exit;
        }

        // Affichage GET : page de confirmation
        $this->render_confirmation_page( $alert, $token );
        exit;
    }

    /**
     * Traite la désinscription
     *
     * @param object $alert Alerte.
     * @param string $token Token.
     */
    private function process_unsubscribe( $alert, $token ) {
        // Vérifier le nonce
        if ( ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', 'fpv_confirm_unsubscribe_' . $token ) ) {
            $this->render_error_page( __( 'Session expirée. Veuillez réessayer.', 'fpv-alerts' ) );
            return;
        }

        // Annuler l'alerte
        $result = FPV_Alerts_Database::cancel_alert( $alert->id, 'email_unsubscribe' );

        if ( is_wp_error( $result ) ) {
            $this->render_error_page( $result->get_error_message() );
            return;
        }

        FPV_Alerts_Logger::info( 'Alert unsubscribed via email link', array(
            'alert_id' => $alert->id,
            'user_id'  => $alert->user_id,
        ) );

        $this->render_success_page( $alert );
    }

    /**
     * Affiche la page de confirmation
     *
     * @param object $alert Alerte.
     * @param string $token Token.
     */
    private function render_confirmation_page( $alert, $token ) {
        $this->render_page_header( __( 'Confirmation de désinscription', 'fpv-alerts' ) );

        // Récupérer l'image du produit
        $product_image = '';
        if ( $alert->product_id && has_post_thumbnail( $alert->product_id ) ) {
            $image_id = get_post_thumbnail_id( $alert->product_id );
            $image_src = wp_get_attachment_image_src( $image_id, 'medium' );
            if ( $image_src ) {
                $product_image = $image_src[0];
            }
        }

        // Récupérer le shop_name depuis les meta du produit
        $shop_name = '';
        if ( $alert->product_id ) {
            $shop_name = get_post_meta( $alert->product_id, 'fpv_shop_name', true );
        }
        // Fallback sur shop_id si pas de shop_name
        if ( empty( $shop_name ) && ! empty( $alert->shop_id ) ) {
            $shop_name = $alert->shop_id;
        }
        ?>
        <div class="fpv-unsubscribe-content">
            <h2><?php esc_html_e( 'Voulez-vous annuler cette alerte ?', 'fpv-alerts' ); ?></h2>

            <div class="fpv-unsubscribe-alert-info">
                <?php if ( ! empty( $product_image ) ) : ?>
                    <div style="text-align: center; margin-bottom: 15px;">
                        <img src="<?php echo esc_url( $product_image ); ?>" alt="<?php echo esc_attr( $alert->product_name ); ?>" style="max-width: 120px; max-height: 120px; object-fit: contain; border: 1px solid #eee; border-radius: 4px;" />
                    </div>
                <?php endif; ?>

                <p><strong><?php esc_html_e( 'Produit :', 'fpv-alerts' ); ?></strong> <?php echo esc_html( $alert->product_name ); ?></p>

                <?php if ( ! empty( $shop_name ) ) : ?>
                    <p><strong><?php esc_html_e( 'Boutique :', 'fpv-alerts' ); ?></strong> <?php echo esc_html( $shop_name ); ?></p>
                <?php endif; ?>

                <p><strong><?php esc_html_e( 'Type d\'alerte :', 'fpv-alerts' ); ?></strong>
                    <?php
                    $types = array();
                    if ( $alert->alert_price ) {
                        $types[] = __( 'Baisse de prix', 'fpv-alerts' );
                    }
                    if ( $alert->alert_stock ) {
                        $types[] = __( 'Retour en stock', 'fpv-alerts' );
                    }
                    echo esc_html( implode( ', ', $types ) );
                    ?>
                </p>
            </div>

            <form method="post" class="fpv-unsubscribe-form">
                <?php wp_nonce_field( 'fpv_confirm_unsubscribe_' . $token ); ?>

                <button type="submit" class="fpv-unsubscribe-button fpv-unsubscribe-confirm">
                    <?php esc_html_e( 'Oui, annuler cette alerte', 'fpv-alerts' ); ?>
                </button>

                <a href="<?php echo esc_url( home_url() ); ?>" class="fpv-unsubscribe-button fpv-unsubscribe-cancel">
                    <?php esc_html_e( 'Non, garder l\'alerte', 'fpv-alerts' ); ?>
                </a>
            </form>
        </div>
        <?php
        $this->render_page_footer();
    }

    /**
     * Affiche la page de succès
     *
     * @param object $alert Alerte.
     */
    private function render_success_page( $alert ) {
        $this->render_page_header( __( 'Alerte annulée', 'fpv-alerts' ) );
        ?>
        <div class="fpv-unsubscribe-content">
            <h2><?php esc_html_e( 'Alerte annulée avec succès !', 'fpv-alerts' ); ?></h2>

            <p><?php esc_html_e( 'Vous ne recevrez plus de notifications pour ce produit.', 'fpv-alerts' ); ?></p>

            <p><strong><?php echo esc_html( $alert->product_name ); ?></strong></p>

            <a href="<?php echo esc_url( home_url() ); ?>" class="fpv-unsubscribe-button">
                <?php esc_html_e( 'Retour au site', 'fpv-alerts' ); ?>
            </a>
        </div>
        <?php
        $this->render_page_footer();
    }

    /**
     * Affiche la page d'erreur
     *
     * @param string $message Message d'erreur.
     */
    private function render_error_page( $message ) {
        $this->render_page_header( __( 'Erreur', 'fpv-alerts' ) );
        ?>
        <div class="fpv-unsubscribe-content">
            <h2><?php esc_html_e( 'Oups !', 'fpv-alerts' ); ?></h2>

            <p><?php echo esc_html( $message ); ?></p>

            <a href="<?php echo esc_url( home_url() ); ?>" class="fpv-unsubscribe-button">
                <?php esc_html_e( 'Retour au site', 'fpv-alerts' ); ?>
            </a>
        </div>
        <?php
        $this->render_page_footer();
    }

    /**
     * Affiche l'en-tête de la page
     *
     * @param string $title Titre de la page.
     */
    private function render_page_header( $title ) {
        $site_name = get_bloginfo( 'name' );
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo( 'charset' ); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php echo esc_html( $title . ' - ' . $site_name ); ?></title>
            <style>
                * {
                    box-sizing: border-box;
                    margin: 0;
                    padding: 0;
                }
                body {
                    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
                    background-color: #f5f5f5;
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 20px;
                }
                .fpv-unsubscribe-container {
                    background: #fff;
                    border-radius: 12px;
                    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
                    max-width: 500px;
                    width: 100%;
                    overflow: hidden;
                }
                .fpv-unsubscribe-header {
                    background: #23292D;
                    color: #fff;
                    padding: 20px;
                    text-align: center;
                }
                .fpv-unsubscribe-header h1 {
                    font-size: 20px;
                    font-weight: 600;
                }
                .fpv-unsubscribe-content {
                    padding: 40px 30px;
                    text-align: center;
                }
                .fpv-unsubscribe-icon {
                    font-size: 48px;
                    margin-bottom: 20px;
                }
                .fpv-unsubscribe-content h2 {
                    color: #1e293b;
                    margin-bottom: 20px;
                    font-size: 24px;
                }
                .fpv-unsubscribe-content p {
                    color: #64748b;
                    margin-bottom: 15px;
                    line-height: 1.6;
                }
                .fpv-unsubscribe-alert-info {
                    background: #f8fafc;
                    border-radius: 8px;
                    padding: 20px;
                    margin: 20px 0;
                    text-align: left;
                }
                .fpv-unsubscribe-alert-info p {
                    margin-bottom: 8px;
                }
                .fpv-unsubscribe-form {
                    margin-top: 30px;
                }
                .fpv-unsubscribe-button {
                    display: inline-block;
                    padding: 12px 24px;
                    border-radius: 6px;
                    text-decoration: none;
                    font-weight: 500;
                    font-size: 14px;
                    cursor: pointer;
                    border: none;
                    margin: 5px;
                    transition: all 0.2s;
                }
                .fpv-unsubscribe-confirm {
                    background: #23292D;
                    color: #fff;
                    border: 1px solid #23292D;
                }
                .fpv-unsubscribe-confirm:hover {
                    background: #fff;
                    color: #23292D;
                }
                .fpv-unsubscribe-cancel {
                    background: transparent;
                    color: #23292D;
                    border: 1px solid #23292D;
                }
                .fpv-unsubscribe-cancel:hover {
                    background: #23292D;
                    color: #fff;
                }
                .fpv-unsubscribe-button:not(.fpv-unsubscribe-confirm):not(.fpv-unsubscribe-cancel) {
                    background: #23292D;
                    color: #fff;
                    border: 1px solid #23292D;
                }
                .fpv-unsubscribe-button:not(.fpv-unsubscribe-confirm):not(.fpv-unsubscribe-cancel):hover {
                    background: #fff;
                    color: #23292D;
                }
                .fpv-unsubscribe-footer {
                    background: #f8fafc;
                    padding: 15px;
                    text-align: center;
                    border-top: 1px solid #e2e8f0;
                }
                .fpv-unsubscribe-footer a {
                    color: #64748b;
                    text-decoration: none;
                    font-size: 14px;
                }
            </style>
        </head>
        <body>
            <div class="fpv-unsubscribe-container">
        <?php
    }

    /**
     * Affiche le pied de page
     */
    private function render_page_footer() {
        ?>
            </div>
        </body>
        </html>
        <?php
    }
}
