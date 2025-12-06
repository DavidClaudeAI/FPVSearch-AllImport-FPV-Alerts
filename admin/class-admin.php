<?php
/**
 * Classe d'administration
 *
 * Gère l'interface d'administration du plugin
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Admin
 *
 * Interface d'administration avec dashboard, liste des alertes et paramètres
 */
class FPV_Alerts_Admin {

    /**
     * Constructeur
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'wp_ajax_fpv_alerts_admin_test', array( $this, 'ajax_test_alert' ) );
    }

    /**
     * Action AJAX pour tester une alerte
     */
    public function ajax_test_alert() {
        // Vérifier les permissions
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Permission refusée.' ), 403 );
        }

        // Vérifier le nonce
        if ( ! check_ajax_referer( 'fpv_alerts_admin_test', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => 'Nonce invalide.' ), 403 );
        }

        $alert_id = isset( $_POST['alert_id'] ) ? absint( $_POST['alert_id'] ) : 0;

        if ( ! $alert_id ) {
            wp_send_json_error( array( 'message' => 'ID d\'alerte manquant.' ), 400 );
        }

        // Envoyer l'email de test
        $result = FPV_Alerts_Notification_Service::send_test_notification( $alert_id );

        if ( $result['success'] ) {
            wp_send_json_success( $result );
        } else {
            wp_send_json_error( $result, 500 );
        }
    }

    /**
     * Ajoute le menu d'administration
     */
    public function add_admin_menu() {
        // Menu principal
        add_menu_page(
            __( 'FPV Alerts', 'fpv-alerts' ),
            __( 'FPV Alerts', 'fpv-alerts' ),
            'manage_options',
            'fpv-alerts',
            array( $this, 'render_dashboard_page' ),
            'dashicons-bell',
            30
        );

        // Sous-menu Dashboard
        add_submenu_page(
            'fpv-alerts',
            __( 'Dashboard', 'fpv-alerts' ),
            __( 'Dashboard', 'fpv-alerts' ),
            'manage_options',
            'fpv-alerts',
            array( $this, 'render_dashboard_page' )
        );

        // Sous-menu Liste des alertes
        add_submenu_page(
            'fpv-alerts',
            __( 'Alertes', 'fpv-alerts' ),
            __( 'Alertes', 'fpv-alerts' ),
            'manage_options',
            'fpv-alerts-list',
            array( $this, 'render_alerts_page' )
        );

        // Sous-menu Logs
        add_submenu_page(
            'fpv-alerts',
            __( 'Logs', 'fpv-alerts' ),
            __( 'Logs', 'fpv-alerts' ),
            'manage_options',
            'fpv-alerts-logs',
            array( $this, 'render_logs_page' )
        );

        // Sous-menu Paramètres
        add_submenu_page(
            'fpv-alerts',
            __( 'Paramètres', 'fpv-alerts' ),
            __( 'Paramètres', 'fpv-alerts' ),
            'manage_options',
            'fpv-alerts-settings',
            array( $this, 'render_settings_page' )
        );

        // Sous-menu À propos
        add_submenu_page(
            'fpv-alerts',
            __( 'À propos', 'fpv-alerts' ),
            __( 'À propos', 'fpv-alerts' ),
            'manage_options',
            'fpv-alerts-about',
            array( $this, 'render_about_page' )
        );
    }

    /**
     * Enregistre les paramètres
     */
    public function register_settings() {
        register_setting( 'fpv_alerts_settings', 'fpv_alerts_max_per_user', array(
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'default'           => 50,
        ) );

        register_setting( 'fpv_alerts_settings', 'fpv_alerts_notification_delay', array(
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'default'           => 24,
        ) );

        register_setting( 'fpv_alerts_settings', 'fpv_alerts_logging_enabled', array(
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => true,
        ) );

        register_setting( 'fpv_alerts_settings', 'fpv_alerts_log_retention_days', array(
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'default'           => 30,
        ) );

        register_setting( 'fpv_alerts_settings', 'fpv_alerts_notify_product_deleted', array(
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => true,
        ) );
    }

    /**
     * Charge les assets admin
     *
     * @param string $hook Page actuelle.
     */
    public function enqueue_admin_assets( $hook ) {
        // Ne charger que sur nos pages
        if ( strpos( $hook, 'fpv-alerts' ) === false ) {
            return;
        }

        wp_enqueue_style(
            'fpv-alerts-admin',
            FPV_ALERTS_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            FPV_ALERTS_VERSION
        );
    }

    /**
     * Affiche la page Dashboard
     */
    public function render_dashboard_page() {
        $stats = FPV_Alerts_Database::get_stats();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'FPV Alerts - Dashboard', 'fpv-alerts' ); ?></h1>

            <div class="fpv-alerts-dashboard">
                <div class="fpv-alerts-stats-grid">
                    <div class="fpv-alerts-stat-card">
                        <span class="fpv-alerts-stat-number"><?php echo esc_html( $stats['total_active'] ); ?></span>
                        <span class="fpv-alerts-stat-label"><?php esc_html_e( 'Alertes actives', 'fpv-alerts' ); ?></span>
                    </div>

                    <div class="fpv-alerts-stat-card">
                        <span class="fpv-alerts-stat-number"><?php echo esc_html( $stats['triggered_today'] ); ?></span>
                        <span class="fpv-alerts-stat-label"><?php esc_html_e( 'Déclenchées aujourd\'hui', 'fpv-alerts' ); ?></span>
                    </div>

                    <div class="fpv-alerts-stat-card">
                        <span class="fpv-alerts-stat-number"><?php echo esc_html( $stats['users_with_alerts'] ); ?></span>
                        <span class="fpv-alerts-stat-label"><?php esc_html_e( 'Utilisateurs', 'fpv-alerts' ); ?></span>
                    </div>

                    <div class="fpv-alerts-stat-card">
                        <span class="fpv-alerts-stat-number"><?php echo esc_html( $stats['total_triggered'] ); ?></span>
                        <span class="fpv-alerts-stat-label"><?php esc_html_e( 'Total déclenchées', 'fpv-alerts' ); ?></span>
                    </div>
                </div>

                <div class="fpv-alerts-info-box">
                    <h3><?php esc_html_e( 'État du système', 'fpv-alerts' ); ?></h3>
                    <ul>
                        <li>
                            <strong><?php esc_html_e( 'Logging :', 'fpv-alerts' ); ?></strong>
                            <?php echo get_option( 'fpv_alerts_logging_enabled', true ) ? '✅ Activé' : '❌ Désactivé'; ?>
                        </li>
                        <li>
                            <strong><?php esc_html_e( 'Limite alertes/utilisateur :', 'fpv-alerts' ); ?></strong>
                            <?php echo esc_html( get_option( 'fpv_alerts_max_per_user', 50 ) ); ?>
                        </li>
                        <li>
                            <strong><?php esc_html_e( 'Délai entre notifications :', 'fpv-alerts' ); ?></strong>
                            <?php echo esc_html( get_option( 'fpv_alerts_notification_delay', 24 ) ); ?>h
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <style>
            .fpv-alerts-stats-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
                gap: 20px;
                margin: 20px 0;
            }
            .fpv-alerts-stat-card {
                background: #fff;
                border: 1px solid #ccd0d4;
                border-radius: 4px;
                padding: 20px;
                text-align: center;
            }
            .fpv-alerts-stat-number {
                display: block;
                font-size: 36px;
                font-weight: bold;
                color: #2563eb;
            }
            .fpv-alerts-stat-label {
                display: block;
                color: #646970;
                margin-top: 5px;
            }
            .fpv-alerts-info-box {
                background: #fff;
                border: 1px solid #ccd0d4;
                border-radius: 4px;
                padding: 20px;
                margin-top: 20px;
            }
            .fpv-alerts-info-box h3 {
                margin-top: 0;
            }
            .fpv-alerts-info-box ul {
                margin: 0;
            }
            .fpv-alerts-info-box li {
                margin-bottom: 10px;
            }
        </style>
        <?php
    }

    /**
     * Affiche la page Liste des alertes
     */
    public function render_alerts_page() {
        // Traitement des actions
        if ( isset( $_GET['action'] ) && 'delete' === $_GET['action'] && isset( $_GET['alert_id'] ) ) {
            if ( wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'fpv_delete_alert_' . $_GET['alert_id'] ) ) {
                FPV_Alerts_Database::cancel_alert( absint( $_GET['alert_id'] ), 'admin_delete' );
                echo '<div class="notice notice-success"><p>' . esc_html__( 'Alerte supprimée.', 'fpv-alerts' ) . '</p></div>';
            }
        }

        // Paramètres de pagination et filtres
        $paged = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
        $status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
        $search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

        $result = FPV_Alerts_Database::get_admin_alerts( array(
            'status'   => $status,
            'search'   => $search,
            'paged'    => $paged,
            'per_page' => 20,
        ) );

        $alerts = $result['items'];
        $total = $result['total'];
        $total_pages = ceil( $total / 20 );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Liste des alertes', 'fpv-alerts' ); ?></h1>

            <!-- Filtres -->
            <form method="get">
                <input type="hidden" name="page" value="fpv-alerts-list">
                <div class="tablenav top">
                    <div class="alignleft actions">
                        <select name="status">
                            <option value=""><?php esc_html_e( 'Tous les statuts', 'fpv-alerts' ); ?></option>
                            <option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'fpv-alerts' ); ?></option>
                            <option value="triggered" <?php selected( $status, 'triggered' ); ?>><?php esc_html_e( 'Déclenchée', 'fpv-alerts' ); ?></option>
                            <option value="expired" <?php selected( $status, 'expired' ); ?>><?php esc_html_e( 'Expirée', 'fpv-alerts' ); ?></option>
                            <option value="cancelled" <?php selected( $status, 'cancelled' ); ?>><?php esc_html_e( 'Annulée', 'fpv-alerts' ); ?></option>
                        </select>
                        <input type="submit" class="button" value="<?php esc_attr_e( 'Filtrer', 'fpv-alerts' ); ?>">
                    </div>
                    <div class="alignright">
                        <input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Rechercher...', 'fpv-alerts' ); ?>">
                        <input type="submit" class="button" value="<?php esc_attr_e( 'Rechercher', 'fpv-alerts' ); ?>">
                    </div>
                </div>
            </form>

            <!-- Tableau -->
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'ID', 'fpv-alerts' ); ?></th>
                        <th><?php esc_html_e( 'Utilisateur', 'fpv-alerts' ); ?></th>
                        <th><?php esc_html_e( 'Produit', 'fpv-alerts' ); ?></th>
                        <th><?php esc_html_e( 'Type', 'fpv-alerts' ); ?></th>
                        <th><?php esc_html_e( 'Statut', 'fpv-alerts' ); ?></th>
                        <th><?php esc_html_e( 'Créée le', 'fpv-alerts' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'fpv-alerts' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $alerts ) ) : ?>
                        <tr>
                            <td colspan="7"><?php esc_html_e( 'Aucune alerte trouvée.', 'fpv-alerts' ); ?></td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ( $alerts as $alert ) : ?>
                            <tr>
                                <td><?php echo esc_html( $alert->id ); ?></td>
                                <td><?php echo esc_html( $alert->user_email ); ?></td>
                                <td>
                                    <?php echo esc_html( $alert->product_name ); ?>
                                    <?php if ( $alert->shop_id ) : ?>
                                        <br><small><?php echo esc_html( $alert->shop_id ); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ( $alert->alert_price ) : ?>
                                        <span class="dashicons dashicons-chart-line" title="Prix"></span>
                                    <?php endif; ?>
                                    <?php if ( $alert->alert_stock ) : ?>
                                        <span class="dashicons dashicons-archive" title="Stock"></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="fpv-alerts-status fpv-alerts-status-<?php echo esc_attr( $alert->status ); ?>">
                                        <?php echo esc_html( ucfirst( $alert->status ) ); ?>
                                    </span>
                                </td>
                                <td><?php echo esc_html( $alert->created_at ); ?></td>
                                <td>
                                    <button type="button"
                                            class="button button-small fpv-test-alert"
                                            data-alert-id="<?php echo esc_attr( $alert->id ); ?>">
                                        <?php esc_html_e( 'Tester', 'fpv-alerts' ); ?>
                                    </button>
                                    <?php if ( 'active' === $alert->status || 'triggered' === $alert->status ) : ?>
                                        <a href="<?php echo esc_url( wp_nonce_url(
                                            add_query_arg( array(
                                                'action'   => 'delete',
                                                'alert_id' => $alert->id,
                                            ) ),
                                            'fpv_delete_alert_' . $alert->id
                                        ) ); ?>" class="button button-small" onclick="return confirm('<?php esc_attr_e( 'Confirmer ?', 'fpv-alerts' ); ?>');">
                                            <?php esc_html_e( 'Supprimer', 'fpv-alerts' ); ?>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- Pagination -->
            <?php if ( $total_pages > 1 ) : ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <?php
                        echo paginate_links( array(
                            'base'      => add_query_arg( 'paged', '%#%' ),
                            'format'    => '',
                            'current'   => $paged,
                            'total'     => $total_pages,
                            'prev_text' => '&laquo;',
                            'next_text' => '&raquo;',
                        ) );
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <style>
            .fpv-alerts-status {
                display: inline-block;
                padding: 3px 8px;
                border-radius: 3px;
                font-size: 12px;
            }
            .fpv-alerts-status-active { background: #dcfce7; color: #166534; }
            .fpv-alerts-status-triggered { background: #dbeafe; color: #1e40af; }
            .fpv-alerts-status-expired { background: #fef3c7; color: #92400e; }
            .fpv-alerts-status-cancelled { background: #fee2e2; color: #991b1b; }
            .fpv-test-alert.loading { opacity: 0.5; pointer-events: none; }
            .fpv-test-result {
                display: inline-block;
                margin-left: 5px;
                padding: 2px 6px;
                border-radius: 3px;
                font-size: 11px;
            }
            .fpv-test-result.success { background: #dcfce7; color: #166534; }
            .fpv-test-result.error { background: #fee2e2; color: #991b1b; }
        </style>

        <script>
        jQuery(document).ready(function($) {
            var nonce = '<?php echo esc_js( wp_create_nonce( 'fpv_alerts_admin_test' ) ); ?>';

            $('.fpv-test-alert').on('click', function() {
                var $btn = $(this);
                var alertId = $btn.data('alert-id');

                // Supprimer les anciens résultats
                $btn.siblings('.fpv-test-result').remove();

                // Désactiver le bouton
                $btn.addClass('loading').text('Envoi...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'fpv_alerts_admin_test',
                        nonce: nonce,
                        alert_id: alertId
                    },
                    success: function(response) {
                        $btn.removeClass('loading').text('Tester');

                        if (response.success) {
                            $btn.after('<span class="fpv-test-result success">✓ ' + response.data.message + '</span>');

                            // Afficher le lien de désinscription dans une alerte
                            if (response.data.unsubscribe_url) {
                                alert('Email envoyé !\n\nLien de désinscription :\n' + response.data.unsubscribe_url);
                            }
                        } else {
                            $btn.after('<span class="fpv-test-result error">✗ ' + (response.data.message || 'Erreur') + '</span>');
                        }

                        // Supprimer le message après 10 secondes
                        setTimeout(function() {
                            $btn.siblings('.fpv-test-result').fadeOut(function() {
                                $(this).remove();
                            });
                        }, 10000);
                    },
                    error: function(xhr) {
                        $btn.removeClass('loading').text('Tester');
                        var msg = xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : 'Erreur réseau';
                        $btn.after('<span class="fpv-test-result error">✗ ' + msg + '</span>');
                    }
                });
            });
        });
        </script>
        <?php
    }

    /**
     * Affiche la page des logs
     */
    public function render_logs_page() {
        global $wpdb;

        $table = FPV_Alerts_Database::get_logs_table();
        $paged = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
        $per_page = 50;
        $offset = ( $paged - 1 ) * $per_page;

        $logs = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $per_page,
            $offset
        ) );

        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        $total_pages = ceil( $total / $per_page );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Logs des alertes', 'fpv-alerts' ); ?></h1>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width: 50px;"><?php esc_html_e( 'ID', 'fpv-alerts' ); ?></th>
                        <th style="width: 80px;"><?php esc_html_e( 'Alerte', 'fpv-alerts' ); ?></th>
                        <th style="width: 120px;"><?php esc_html_e( 'Type', 'fpv-alerts' ); ?></th>
                        <th><?php esc_html_e( 'Données', 'fpv-alerts' ); ?></th>
                        <th style="width: 160px;"><?php esc_html_e( 'Date', 'fpv-alerts' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $logs ) ) : ?>
                        <tr>
                            <td colspan="5"><?php esc_html_e( 'Aucun log.', 'fpv-alerts' ); ?></td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ( $logs as $log ) : ?>
                            <tr>
                                <td><?php echo esc_html( $log->id ); ?></td>
                                <td><?php echo esc_html( $log->alert_id ); ?></td>
                                <td>
                                    <code><?php echo esc_html( $log->event_type ); ?></code>
                                </td>
                                <td>
                                    <small><?php echo esc_html( $log->event_data ); ?></small>
                                </td>
                                <td><?php echo esc_html( $log->created_at ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ( $total_pages > 1 ) : ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <?php
                        echo paginate_links( array(
                            'base'      => add_query_arg( 'paged', '%#%' ),
                            'format'    => '',
                            'current'   => $paged,
                            'total'     => $total_pages,
                            'prev_text' => '&laquo;',
                            'next_text' => '&raquo;',
                        ) );
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Affiche la page des paramètres
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Paramètres FPV Alerts', 'fpv-alerts' ); ?></h1>

            <?php
            // Afficher le message de confirmation après sauvegarde
            if ( isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] ) {
                ?>
                <div class="notice notice-success is-dismissible">
                    <p><strong><?php esc_html_e( 'Paramètres enregistrés avec succès.', 'fpv-alerts' ); ?></strong></p>
                </div>
                <?php
            }
            ?>

            <form method="post" action="options.php">
                <?php settings_fields( 'fpv_alerts_settings' ); ?>

                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="fpv_alerts_max_per_user">
                                <?php esc_html_e( 'Limite d\'alertes par utilisateur', 'fpv-alerts' ); ?>
                            </label>
                        </th>
                        <td>
                            <input type="number"
                                   id="fpv_alerts_max_per_user"
                                   name="fpv_alerts_max_per_user"
                                   value="<?php echo esc_attr( get_option( 'fpv_alerts_max_per_user', 50 ) ); ?>"
                                   min="1"
                                   max="1000"
                                   class="small-text">
                            <p class="description">
                                <?php esc_html_e( 'Nombre maximum d\'alertes actives qu\'un utilisateur peut créer.', 'fpv-alerts' ); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="fpv_alerts_notification_delay">
                                <?php esc_html_e( 'Délai entre notifications (heures)', 'fpv-alerts' ); ?>
                            </label>
                        </th>
                        <td>
                            <input type="number"
                                   id="fpv_alerts_notification_delay"
                                   name="fpv_alerts_notification_delay"
                                   value="<?php echo esc_attr( get_option( 'fpv_alerts_notification_delay', 24 ) ); ?>"
                                   min="1"
                                   max="168"
                                   class="small-text">
                            <p class="description">
                                <?php esc_html_e( 'Délai minimum entre deux notifications pour la même alerte.', 'fpv-alerts' ); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <?php esc_html_e( 'Logging', 'fpv-alerts' ); ?>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox"
                                       name="fpv_alerts_logging_enabled"
                                       value="1"
                                       <?php checked( get_option( 'fpv_alerts_logging_enabled', true ) ); ?>>
                                <?php esc_html_e( 'Activer les logs', 'fpv-alerts' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'Enregistre les événements dans la table des logs.', 'fpv-alerts' ); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="fpv_alerts_log_retention_days">
                                <?php esc_html_e( 'Conservation des logs (jours)', 'fpv-alerts' ); ?>
                            </label>
                        </th>
                        <td>
                            <input type="number"
                                   id="fpv_alerts_log_retention_days"
                                   name="fpv_alerts_log_retention_days"
                                   value="<?php echo esc_attr( get_option( 'fpv_alerts_log_retention_days', 30 ) ); ?>"
                                   min="1"
                                   max="365"
                                   class="small-text">
                            <p class="description">
                                <?php esc_html_e( 'Les logs plus anciens seront supprimés automatiquement.', 'fpv-alerts' ); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <?php esc_html_e( 'Notification produit supprimé', 'fpv-alerts' ); ?>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox"
                                       name="fpv_alerts_notify_product_deleted"
                                       value="1"
                                       <?php checked( get_option( 'fpv_alerts_notify_product_deleted', true ) ); ?>>
                                <?php esc_html_e( 'Notifier les utilisateurs quand un produit surveillé est supprimé', 'fpv-alerts' ); ?>
                            </label>
                        </td>
                    </tr>
                </table>

                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    /**
     * Affiche la page À propos
     */
    public function render_about_page() {
        ?>
        <div class="wrap fpv-alerts-about">
            <h1><?php esc_html_e( 'FPV Alerts - À propos', 'fpv-alerts' ); ?></h1>

            <div class="fpv-about-section">
                <h2>🎯 <?php esc_html_e( 'Objectif du plugin', 'fpv-alerts' ); ?></h2>
                <p>
                    <?php esc_html_e( 'FPV Alerts permet aux utilisateurs de créer des alertes sur les produits FPV pour être notifiés par email lors de :', 'fpv-alerts' ); ?>
                </p>
                <ul>
                    <li><strong><?php esc_html_e( 'Baisse de prix', 'fpv-alerts' ); ?></strong> — <?php esc_html_e( 'Quand le prix d\'un produit diminue par rapport à sa valeur précédente.', 'fpv-alerts' ); ?></li>
                    <li><strong><?php esc_html_e( 'Retour en stock', 'fpv-alerts' ); ?></strong> — <?php esc_html_e( 'Quand un produit épuisé redevient disponible.', 'fpv-alerts' ); ?></li>
                </ul>
            </div>

            <div class="fpv-about-section">
                <h2>⚙️ <?php esc_html_e( 'Fonctionnement technique', 'fpv-alerts' ); ?></h2>
                <p><?php esc_html_e( 'Le plugin s\'intègre avec WP All Import pour détecter automatiquement les changements :', 'fpv-alerts' ); ?></p>

                <div class="fpv-about-flow">
                    <div class="fpv-flow-step">
                        <span class="fpv-flow-number">1</span>
                        <div class="fpv-flow-content">
                            <strong><?php esc_html_e( 'Début d\'import', 'fpv-alerts' ); ?></strong>
                            <p><?php esc_html_e( 'Un batch unique est créé pour identifier cet import.', 'fpv-alerts' ); ?></p>
                        </div>
                    </div>
                    <div class="fpv-flow-step">
                        <span class="fpv-flow-number">2</span>
                        <div class="fpv-flow-content">
                            <strong><?php esc_html_e( 'Capture des produits', 'fpv-alerts' ); ?></strong>
                            <p><?php esc_html_e( 'Chaque produit FPV mis à jour est enregistré dans un transient temporaire (4h).', 'fpv-alerts' ); ?></p>
                        </div>
                    </div>
                    <div class="fpv-flow-step">
                        <span class="fpv-flow-number">3</span>
                        <div class="fpv-flow-content">
                            <strong><?php esc_html_e( 'Fin d\'import', 'fpv-alerts' ); ?></strong>
                            <p><?php esc_html_e( 'Une tâche cron est planifiée pour analyser les changements (+30 secondes).', 'fpv-alerts' ); ?></p>
                        </div>
                    </div>
                    <div class="fpv-flow-step">
                        <span class="fpv-flow-number">4</span>
                        <div class="fpv-flow-content">
                            <strong><?php esc_html_e( 'Analyse et notifications', 'fpv-alerts' ); ?></strong>
                            <p><?php esc_html_e( 'Le cron compare prix/stock, trouve les alertes correspondantes et envoie les emails groupés par utilisateur.', 'fpv-alerts' ); ?></p>
                        </div>
                    </div>
                </div>

                <div class="fpv-about-info-box">
                    <strong>💡 <?php esc_html_e( 'Bon à savoir', 'fpv-alerts' ); ?></strong>
                    <p><?php esc_html_e( 'Les imports WP All Import peuvent s\'exécuter sur plusieurs requêtes HTTP (parfois 30+ minutes). Le plugin utilise des transients WordPress pour persister les données entre les requêtes.', 'fpv-alerts' ); ?></p>
                </div>
            </div>

            <div class="fpv-about-section">
                <h2>📋 <?php esc_html_e( 'Configuration requise', 'fpv-alerts' ); ?></h2>
                <table class="fpv-about-requirements">
                    <tr>
                        <td><span class="dashicons dashicons-yes-alt"></span></td>
                        <td><strong><?php esc_html_e( 'WP All Import', 'fpv-alerts' ); ?></strong></td>
                        <td><?php esc_html_e( 'Doit être configuré pour importer les produits FPV (post type : fpv_product).', 'fpv-alerts' ); ?></td>
                    </tr>
                    <tr>
                        <td><span class="dashicons dashicons-yes-alt"></span></td>
                        <td><strong><?php esc_html_e( 'Meta prix précédent', 'fpv-alerts' ); ?></strong></td>
                        <td><?php esc_html_e( 'Le champ fpv_previous_price doit être mis à jour lors de l\'import (fonction PHP dans WP All Import).', 'fpv-alerts' ); ?></td>
                    </tr>
                    <tr>
                        <td><span class="dashicons dashicons-yes-alt"></span></td>
                        <td><strong><?php esc_html_e( 'Meta disponibilité précédente', 'fpv-alerts' ); ?></strong></td>
                        <td><?php esc_html_e( 'Le champ fpv_previous_availability doit être mis à jour pour détecter les retours en stock.', 'fpv-alerts' ); ?></td>
                    </tr>
                    <tr>
                        <td><span class="dashicons dashicons-yes-alt"></span></td>
                        <td><strong><?php esc_html_e( 'WP Cron', 'fpv-alerts' ); ?></strong></td>
                        <td><?php esc_html_e( 'Doit être actif pour le traitement asynchrone et le nettoyage automatique.', 'fpv-alerts' ); ?></td>
                    </tr>
                </table>
            </div>

            <div class="fpv-about-section">
                <h2>🚀 <?php esc_html_e( 'Guide rapide', 'fpv-alerts' ); ?></h2>
                <ol class="fpv-about-guide">
                    <li>
                        <strong><?php esc_html_e( 'Configurer l\'import WP All Import', 'fpv-alerts' ); ?></strong>
                        <p><?php esc_html_e( 'Assurez-vous que les champs prix et disponibilité sont correctement mappés, et que les meta "previous" sont mises à jour via une fonction PHP.', 'fpv-alerts' ); ?></p>
                    </li>
                    <li>
                        <strong><?php esc_html_e( 'Vérifier les paramètres du plugin', 'fpv-alerts' ); ?></strong>
                        <p>
                            <?php
                            printf(
                                esc_html__( 'Accédez à %s pour configurer la limite d\'alertes par utilisateur et le délai entre notifications.', 'fpv-alerts' ),
                                '<a href="' . esc_url( admin_url( 'admin.php?page=fpv-alerts-settings' ) ) . '">' . esc_html__( 'Paramètres', 'fpv-alerts' ) . '</a>'
                            );
                            ?>
                        </p>
                    </li>
                    <li>
                        <strong><?php esc_html_e( 'Intégrer le frontend', 'fpv-alerts' ); ?></strong>
                        <p><?php esc_html_e( 'Utilisez l\'API AJAX du plugin pour permettre aux utilisateurs connectés de créer leurs alertes (action : fpv_alerts_create).', 'fpv-alerts' ); ?></p>
                    </li>
                    <li>
                        <strong><?php esc_html_e( 'Surveiller le tableau de bord', 'fpv-alerts' ); ?></strong>
                        <p>
                            <?php
                            printf(
                                esc_html__( 'Consultez le %s pour voir les statistiques et l\'état du système.', 'fpv-alerts' ),
                                '<a href="' . esc_url( admin_url( 'admin.php?page=fpv-alerts' ) ) . '">' . esc_html__( 'Dashboard', 'fpv-alerts' ) . '</a>'
                            );
                            ?>
                        </p>
                    </li>
                </ol>
            </div>

            <div class="fpv-about-section fpv-about-meta">
                <p>
                    <strong><?php esc_html_e( 'Version :', 'fpv-alerts' ); ?></strong> <?php echo esc_html( FPV_ALERTS_VERSION ); ?><br>
                    <strong><?php esc_html_e( 'Auteur :', 'fpv-alerts' ); ?></strong> FPVSearch
                </p>
            </div>
        </div>

        <style>
            .fpv-alerts-about {
                max-width: 900px;
            }
            .fpv-about-section {
                background: #fff;
                border: 1px solid #ccd0d4;
                border-radius: 4px;
                padding: 20px 25px;
                margin: 20px 0;
            }
            .fpv-about-section h2 {
                margin-top: 0;
                padding-bottom: 10px;
                border-bottom: 1px solid #eee;
            }
            .fpv-about-section ul {
                margin-left: 20px;
            }
            .fpv-about-section ul li {
                margin-bottom: 8px;
            }
            .fpv-about-flow {
                display: flex;
                flex-direction: column;
                gap: 15px;
                margin: 20px 0;
            }
            .fpv-flow-step {
                display: flex;
                align-items: flex-start;
                gap: 15px;
            }
            .fpv-flow-number {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 32px;
                height: 32px;
                background: #2563eb;
                color: #fff;
                border-radius: 50%;
                font-weight: bold;
                flex-shrink: 0;
            }
            .fpv-flow-content {
                flex: 1;
            }
            .fpv-flow-content strong {
                display: block;
                margin-bottom: 4px;
            }
            .fpv-flow-content p {
                margin: 0;
                color: #646970;
            }
            .fpv-about-info-box {
                background: #f0f6fc;
                border-left: 4px solid #2563eb;
                padding: 15px;
                margin-top: 20px;
            }
            .fpv-about-info-box strong {
                display: block;
                margin-bottom: 5px;
            }
            .fpv-about-info-box p {
                margin: 0;
            }
            .fpv-about-requirements {
                width: 100%;
                border-collapse: collapse;
            }
            .fpv-about-requirements td {
                padding: 12px 10px;
                border-bottom: 1px solid #eee;
                vertical-align: top;
            }
            .fpv-about-requirements td:first-child {
                width: 30px;
                color: #16a34a;
            }
            .fpv-about-requirements td:nth-child(2) {
                width: 180px;
            }
            .fpv-about-guide {
                margin-left: 20px;
            }
            .fpv-about-guide li {
                margin-bottom: 20px;
            }
            .fpv-about-guide li strong {
                display: block;
                margin-bottom: 5px;
            }
            .fpv-about-guide li p {
                margin: 0;
                color: #646970;
            }
            .fpv-about-meta {
                background: #f9f9f9;
                font-size: 13px;
                color: #646970;
            }
            .fpv-about-meta p {
                margin: 0;
            }
        </style>
        <?php
    }
}
