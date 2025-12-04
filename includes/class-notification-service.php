<?php
/**
 * Classe de service de notifications
 *
 * Gère l'envoi des emails de notification groupés
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe FPV_Alerts_Notification_Service
 *
 * Regroupe et envoie les notifications par utilisateur
 */
class FPV_Alerts_Notification_Service {

    /**
     * Envoie des notifications groupées
     *
     * Regroupe les alertes par utilisateur et envoie un seul email
     * contenant tous les changements concernant un même master_product_id
     *
     * @param array $alerts           Liste des alertes à notifier.
     * @param array $changes_detected Changements détectés par product_id.
     * @return int Nombre de notifications envoyées.
     */
    public static function send_grouped_notifications( $alerts, $changes_detected ) {
        // Regrouper par utilisateur
        $grouped = self::group_by_user( $alerts, $changes_detected );

        $sent_count = 0;

        foreach ( $grouped as $user_id => $user_notifications ) {
            $result = self::send_user_notification( $user_id, $user_notifications );

            if ( $result ) {
                $sent_count++;
            }
        }

        return $sent_count;
    }

    /**
     * Regroupe les alertes par utilisateur
     *
     * @param array $alerts           Alertes.
     * @param array $changes_detected Changements.
     * @return array
     */
    private static function group_by_user( $alerts, $changes_detected ) {
        $grouped = array();

        foreach ( $alerts as $alert ) {
            $user_id = (int) $alert->user_id;

            if ( ! isset( $grouped[ $user_id ] ) ) {
                $grouped[ $user_id ] = array(
                    'alerts'  => array(),
                    'changes' => array(),
                );
            }

            // Trouver les changements correspondants à cette alerte
            $relevant_changes = array();

            if ( $alert->product_id ) {
                // Alerte sur un produit spécifique
                if ( isset( $changes_detected[ $alert->product_id ] ) ) {
                    $relevant_changes[ $alert->product_id ] = $changes_detected[ $alert->product_id ];
                }
            } elseif ( $alert->master_product_id ) {
                // Alerte sur tous les shops (master_product_id)
                foreach ( $changes_detected as $product_id => $change ) {
                    if ( isset( $change['product_info']['master_product_id'] )
                         && $change['product_info']['master_product_id'] === $alert->master_product_id ) {
                        $relevant_changes[ $product_id ] = $change;
                    }
                }
            }

            // Filtrer selon le type d'alerte configuré
            foreach ( $relevant_changes as $product_id => $change ) {
                $include = false;

                if ( $alert->alert_price && isset( $change['price_drop'] ) ) {
                    $include = true;
                }

                if ( $alert->alert_stock && isset( $change['back_in_stock'] ) ) {
                    $include = true;
                }

                if ( $include ) {
                    $grouped[ $user_id ]['alerts'][ $alert->id ] = $alert;
                    $grouped[ $user_id ]['changes'][ $product_id ] = $change;
                }
            }
        }

        // Supprimer les utilisateurs sans changements pertinents
        foreach ( $grouped as $user_id => $data ) {
            if ( empty( $data['changes'] ) ) {
                unset( $grouped[ $user_id ] );
            }
        }

        return $grouped;
    }

    /**
     * Envoie la notification à un utilisateur
     *
     * @param int   $user_id       ID de l'utilisateur.
     * @param array $notifications Données des notifications.
     * @return bool
     */
    private static function send_user_notification( $user_id, $notifications ) {
        $user = get_userdata( $user_id );

        if ( ! $user || ! is_email( $user->user_email ) ) {
            FPV_Alerts_Logger::warning( 'Invalid user email', array( 'user_id' => $user_id ) );
            return false;
        }

        // Construire le contenu de l'email
        $email_content = self::build_email_content( $user, $notifications );

        // Headers
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo( 'name' ) . ' <' . get_option( 'admin_email' ) . '>',
        );

        // Ajouter le header List-Unsubscribe si une seule alerte
        if ( count( $notifications['alerts'] ) === 1 ) {
            $alert = reset( $notifications['alerts'] );
            $unsubscribe_url = FPV_Alerts_Token_Manager::get_unsubscribe_url( $alert->unsubscribe_token );
            $headers[] = 'List-Unsubscribe: <' . $unsubscribe_url . '>';
            $headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }

        // Envoyer l'email
        $sent = wp_mail(
            $user->user_email,
            $email_content['subject'],
            $email_content['body'],
            $headers
        );

        // Logger et mettre à jour les alertes
        foreach ( $notifications['alerts'] as $alert_id => $alert ) {
            if ( $sent ) {
                FPV_Alerts_Database::mark_as_notified( $alert_id );
                FPV_Alerts_Database::insert_log( $alert_id, 'email_sent', array(
                    'user_email' => $user->user_email,
                ) );
            } else {
                FPV_Alerts_Database::insert_log( $alert_id, 'email_failed', array(
                    'user_email' => $user->user_email,
                ) );
            }

            FPV_Alerts_Logger::notification_sent( $alert_id, $user_id, 'grouped', $sent );
        }

        return $sent;
    }

    /**
     * Construit le contenu de l'email
     *
     * @param WP_User $user          Utilisateur.
     * @param array   $notifications Notifications.
     * @return array Subject et body.
     */
    private static function build_email_content( $user, $notifications ) {
        $site_name = get_bloginfo( 'name' );
        $changes = $notifications['changes'];
        $alerts = $notifications['alerts'];

        // Analyser les types de changements
        $has_price_drop = false;
        $has_back_in_stock = false;

        foreach ( $changes as $change ) {
            if ( isset( $change['price_drop'] ) ) {
                $has_price_drop = true;
            }
            if ( isset( $change['back_in_stock'] ) ) {
                $has_back_in_stock = true;
            }
        }

        // Sujet de l'email
        if ( $has_price_drop && $has_back_in_stock ) {
            $subject = sprintf( '[%s] Alerte prix et stock sur vos produits surveillés', $site_name );
        } elseif ( $has_price_drop ) {
            $subject = sprintf( '[%s] Baisse de prix détectée !', $site_name );
        } else {
            $subject = sprintf( '[%s] Retour en stock !', $site_name );
        }

        // Corps de l'email
        ob_start();
        self::render_email_template( $user, $changes, $alerts );
        $body = ob_get_clean();

        return array(
            'subject' => $subject,
            'body'    => $body,
        );
    }

    /**
     * Rend le template de l'email
     *
     * @param WP_User $user    Utilisateur.
     * @param array   $changes Changements.
     * @param array   $alerts  Alertes.
     */
    private static function render_email_template( $user, $changes, $alerts ) {
        $site_name = get_bloginfo( 'name' );
        $site_url = home_url();
        $logo_url = defined( 'FPV_ALERTS_LOGO_URL' ) ? FPV_ALERTS_LOGO_URL : '';
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
        </head>
        <body style="margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background-color: #ffffff; color: #23292D;">
            <table width="100%" cellpadding="0" cellspacing="0" style="background-color: #ffffff; padding: 30px 20px;">
                <tr>
                    <td align="center">
                        <table width="600" cellpadding="0" cellspacing="0" style="background-color: #ffffff;">
                            <!-- Header -->
                            <tr>
                                <td style="padding: 30px 40px; border-bottom: 1px solid #eee;">
                                    <?php if ( ! empty( $logo_url ) ) : ?>
                                        <img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $site_name ); ?>" style="height: 40px; width: auto;" />
                                    <?php else : ?>
                                        <h1 style="color: #23292D; margin: 0; font-size: 22px; font-weight: 600;"><?php echo esc_html( $site_name ); ?></h1>
                                    <?php endif; ?>
                                </td>
                            </tr>

                            <!-- Content -->
                            <tr>
                                <td style="padding: 40px;">
                                    <p style="margin: 0 0 25px; color: #23292D; font-size: 16px; line-height: 1.5;">
                                        Bonjour <?php echo esc_html( $user->display_name ); ?>,
                                    </p>

                                    <p style="margin: 0 0 30px; color: #23292D; font-size: 16px; line-height: 1.5;">
                                        Bonne nouvelle ! Des changements ont été détectés sur les produits que vous surveillez :
                                    </p>

                                    <?php foreach ( $changes as $product_id => $change ) : ?>
                                        <?php $product_info = $change['product_info']; ?>
                                        <div style="background-color: #ffffff; padding: 25px; margin-bottom: 20px; border: 1px solid #eee;">
                                            <table width="100%" cellpadding="0" cellspacing="0">
                                                <tr>
                                                    <?php if ( ! empty( $product_info['product_image'] ) ) : ?>
                                                        <td width="120" valign="top" style="padding-right: 20px;">
                                                            <img src="<?php echo esc_url( $product_info['product_image'] ); ?>" alt="<?php echo esc_attr( $product_info['product_name'] ); ?>" style="width: 100px; height: 100px; object-fit: contain; border: 1px solid #eee;" />
                                                        </td>
                                                    <?php endif; ?>
                                                    <td valign="top">
                                                        <h3 style="margin: 0 0 8px; color: #23292D; font-size: 18px; font-weight: 600;">
                                                            <?php echo esc_html( $product_info['product_name'] ); ?>
                                                        </h3>

                                                        <?php if ( ! empty( $product_info['shop_name'] ) ) : ?>
                                                            <p style="margin: 0 0 15px; color: #23292D; font-size: 14px;">
                                                                <?php echo esc_html( $product_info['shop_name'] ); ?>
                                                            </p>
                                                        <?php endif; ?>

                                                        <?php if ( isset( $change['price_drop'] ) ) : ?>
                                                            <p style="margin: 0 0 15px; font-size: 15px;">
                                                                <span style="text-decoration: line-through; color: #23292D;">
                                                                    <?php echo esc_html( number_format( $change['price_drop']['previous_price'], 2, ',', ' ' ) ); ?> €
                                                                </span>
                                                                <span style="color: #FF8717; font-weight: 700; font-size: 20px; margin-left: 10px;">
                                                                    <?php echo esc_html( number_format( $change['price_drop']['current_price'], 2, ',', ' ' ) ); ?> €
                                                                </span>
                                                                <span style="background-color: #FF541F; color: #fff; padding: 3px 8px; border-radius: 3px; font-size: 12px; font-weight: 600; margin-left: 10px;">
                                                                    -<?php echo esc_html( $change['price_drop']['percentage'] ); ?>%
                                                                </span>
                                                            </p>
                                                        <?php endif; ?>

                                                        <?php if ( isset( $change['back_in_stock'] ) ) : ?>
                                                            <p style="margin: 0 0 15px; color: #5ACE86; font-weight: 600; font-size: 15px;">
                                                                ✓ De nouveau en stock
                                                            </p>
                                                        <?php endif; ?>

                                                        <a href="<?php echo esc_url( $product_info['product_url'] ); ?>"
                                                           style="display: inline-block; background-color: #23292D; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 4px; font-size: 14px; font-weight: 500;">
                                                            Voir le produit
                                                        </a>
                                                    </td>
                                                </tr>
                                            </table>
                                        </div>
                                    <?php endforeach; ?>

                                    <p style="margin: 30px 0 0; color: #23292D; font-size: 14px; line-height: 1.5;">
                                        Votre alerte reste active. Vous serez notifié en cas de nouveaux changements.
                                    </p>
                                </td>
                            </tr>

                            <!-- Footer -->
                            <tr>
                                <td style="padding: 25px 40px; border-top: 1px solid #eee; text-align: center;">
                                    <p style="margin: 0 0 10px; color: #23292D; font-size: 12px;">
                                        Vous recevez cet email car vous avez créé une alerte sur <?php echo esc_html( $site_name ); ?>.
                                    </p>

                                    <?php if ( count( $alerts ) === 1 ) : ?>
                                        <?php $alert = reset( $alerts ); ?>
                                        <p style="margin: 0; font-size: 12px;">
                                            <a href="<?php echo esc_url( FPV_Alerts_Token_Manager::get_unsubscribe_url( $alert->unsubscribe_token ) ); ?>"
                                               style="color: #23292D; text-decoration: underline;">
                                                Se désinscrire de cette alerte
                                            </a>
                                        </p>
                                    <?php else : ?>
                                        <p style="margin: 0; font-size: 12px; color: #23292D;">
                                            Gérez vos alertes sur
                                            <a href="<?php echo esc_url( $site_url ); ?>" style="color: #23292D; text-decoration: underline;">
                                                <?php echo esc_html( $site_name ); ?>
                                            </a>
                                        </p>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>
        <?php
    }

    /**
     * Envoie une notification simple (hors import)
     *
     * @param int    $alert_id         ID de l'alerte.
     * @param string $notification_type Type (price_drop, back_in_stock).
     * @param array  $data             Données additionnelles.
     * @return bool
     */
    public static function send_single_notification( $alert_id, $notification_type, $data = array() ) {
        $alert = FPV_Alerts_Database::get_alert( $alert_id );

        if ( ! $alert ) {
            return false;
        }

        $user = get_userdata( $alert->user_id );

        if ( ! $user || ! is_email( $user->user_email ) ) {
            return false;
        }

        // Construire l'email simplifié
        $site_name = get_bloginfo( 'name' );

        if ( 'price_drop' === $notification_type ) {
            $subject = sprintf( '[%s] Baisse de prix : %s', $site_name, $alert->product_name );
        } else {
            $subject = sprintf( '[%s] Retour en stock : %s', $site_name, $alert->product_name );
        }

        $unsubscribe_url = FPV_Alerts_Token_Manager::get_unsubscribe_url( $alert->unsubscribe_token );

        $body = sprintf(
            'Bonjour %s,<br><br>%s<br><br><a href="%s">Se désinscrire</a>',
            esc_html( $user->display_name ),
            esc_html( $data['message'] ?? 'Votre alerte a été déclenchée.' ),
            esc_url( $unsubscribe_url )
        );

        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'List-Unsubscribe: <' . $unsubscribe_url . '>',
        );

        $sent = wp_mail( $user->user_email, $subject, $body, $headers );

        if ( $sent ) {
            FPV_Alerts_Database::mark_as_notified( $alert_id );
            FPV_Alerts_Database::insert_log( $alert_id, 'email_sent', $data );
        } else {
            FPV_Alerts_Database::insert_log( $alert_id, 'email_failed', $data );
        }

        return $sent;
    }

    /**
     * Envoie une notification de test (admin only)
     *
     * Simule une notification complète avec des données de test
     * pour valider le template, l'envoi et le lien de désinscription
     *
     * @param int $alert_id ID de l'alerte à tester.
     * @return array Résultat du test.
     */
    public static function send_test_notification( $alert_id ) {
        $alert = FPV_Alerts_Database::get_alert( $alert_id );

        if ( ! $alert ) {
            return array(
                'success' => false,
                'message' => __( 'Alerte non trouvée.', 'fpv-alerts' ),
            );
        }

        $user = get_userdata( $alert->user_id );

        if ( ! $user || ! is_email( $user->user_email ) ) {
            return array(
                'success' => false,
                'message' => __( 'Utilisateur ou email invalide.', 'fpv-alerts' ),
            );
        }

        // Récupérer les infos du produit
        $shop_name = '';
        $master_product_id = $alert->master_product_id;

        if ( $alert->product_id ) {
            $shop_name = get_post_meta( $alert->product_id, 'fpv_shop_name', true );
            if ( empty( $master_product_id ) ) {
                $master_product_id = get_post_meta( $alert->product_id, 'fpv_master_product_id', true );
            }
        }

        // Construire l'URL vers la page alerte-produit
        $product_url = FPV_Alerts_Change_Detector::build_alert_product_url(
            $alert->product_id ?: 0,
            $master_product_id
        );

        // Récupérer l'image du produit
        $product_image = '';
        if ( $alert->product_id && has_post_thumbnail( $alert->product_id ) ) {
            $image_id = get_post_thumbnail_id( $alert->product_id );
            $image_src = wp_get_attachment_image_src( $image_id, 'medium' );
            if ( $image_src ) {
                $product_image = $image_src[0];
            }
        }

        // Construire des données de test simulées
        $test_changes = array(
            $alert->product_id ?: 0 => array(
                'product_info' => array(
                    'product_id'        => $alert->product_id,
                    'product_name'      => $alert->product_name,
                    'product_url'       => $product_url,
                    'product_image'     => $product_image,
                    'shop_name'         => $shop_name ?: $alert->shop_id,
                    'master_product_id' => $master_product_id,
                ),
                'price_drop' => array(
                    'previous_price' => $alert->initial_price ?: 99.99,
                    'current_price'  => ( $alert->initial_price ?: 99.99 ) * 0.8, // -20%
                    'percentage'     => 20,
                ),
                'back_in_stock' => true,
            ),
        );

        // Préparer les notifications
        $notifications = array(
            'alerts'  => array( $alert->id => $alert ),
            'changes' => $test_changes,
        );

        // Construire le contenu de l'email
        $site_name = get_bloginfo( 'name' );
        $subject = sprintf( '[TEST] [%s] Alerte prix et stock - %s', $site_name, $alert->product_name );

        ob_start();
        self::render_test_email_template( $user, $test_changes, array( $alert->id => $alert ) );
        $body = ob_get_clean();

        // Headers
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo( 'name' ) . ' <' . get_option( 'admin_email' ) . '>',
        );

        $unsubscribe_url = FPV_Alerts_Token_Manager::get_unsubscribe_url( $alert->unsubscribe_token );
        $headers[] = 'List-Unsubscribe: <' . $unsubscribe_url . '>';
        $headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';

        // Envoyer l'email
        $sent = wp_mail( $user->user_email, $subject, $body, $headers );

        // Logger le test (sans modifier le statut de l'alerte)
        FPV_Alerts_Database::insert_log( $alert_id, $sent ? 'email_sent' : 'email_failed', array(
            'test'       => true,
            'user_email' => $user->user_email,
        ) );

        if ( $sent ) {
            return array(
                'success'         => true,
                'message'         => sprintf(
                    __( 'Email de test envoyé à %s', 'fpv-alerts' ),
                    $user->user_email
                ),
                'unsubscribe_url' => $unsubscribe_url,
            );
        } else {
            return array(
                'success' => false,
                'message' => __( 'Échec de l\'envoi de l\'email. Vérifiez la configuration SMTP.', 'fpv-alerts' ),
            );
        }
    }

    /**
     * Rend le template de l'email de test
     *
     * @param WP_User $user    Utilisateur.
     * @param array   $changes Changements simulés.
     * @param array   $alerts  Alertes.
     */
    private static function render_test_email_template( $user, $changes, $alerts ) {
        $site_name = get_bloginfo( 'name' );
        $site_url = home_url();
        $logo_url = defined( 'FPV_ALERTS_LOGO_URL' ) ? FPV_ALERTS_LOGO_URL : '';
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
        </head>
        <body style="margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background-color: #ffffff; color: #23292D;">
            <table width="100%" cellpadding="0" cellspacing="0" style="background-color: #ffffff; padding: 30px 20px;">
                <tr>
                    <td align="center">
                        <table width="600" cellpadding="0" cellspacing="0" style="background-color: #ffffff;">
                            <!-- Test Banner -->
                            <tr>
                                <td style="background-color: #FF541F; padding: 12px; text-align: center;">
                                    <strong style="color: #ffffff; font-size: 13px;">CECI EST UN EMAIL DE TEST</strong>
                                </td>
                            </tr>

                            <!-- Header -->
                            <tr>
                                <td style="padding: 30px 40px; border-bottom: 1px solid #eee;">
                                    <?php if ( ! empty( $logo_url ) ) : ?>
                                        <img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $site_name ); ?>" style="height: 40px; width: auto;" />
                                    <?php else : ?>
                                        <h1 style="color: #23292D; margin: 0; font-size: 22px; font-weight: 600;"><?php echo esc_html( $site_name ); ?></h1>
                                    <?php endif; ?>
                                </td>
                            </tr>

                            <!-- Content -->
                            <tr>
                                <td style="padding: 40px;">
                                    <p style="margin: 0 0 25px; color: #23292D; font-size: 16px; line-height: 1.5;">
                                        Bonjour <?php echo esc_html( $user->display_name ); ?>,
                                    </p>

                                    <p style="margin: 0 0 30px; color: #23292D; font-size: 16px; line-height: 1.5;">
                                        Bonne nouvelle ! Des changements ont été détectés sur les produits que vous surveillez :
                                    </p>

                                    <?php foreach ( $changes as $product_id => $change ) : ?>
                                        <?php $product_info = $change['product_info']; ?>
                                        <div style="background-color: #ffffff; padding: 25px; margin-bottom: 20px; border: 1px solid #eee;">
                                            <table width="100%" cellpadding="0" cellspacing="0">
                                                <tr>
                                                    <?php if ( ! empty( $product_info['product_image'] ) ) : ?>
                                                        <td width="120" valign="top" style="padding-right: 20px;">
                                                            <img src="<?php echo esc_url( $product_info['product_image'] ); ?>" alt="<?php echo esc_attr( $product_info['product_name'] ); ?>" style="width: 100px; height: 100px; object-fit: contain; border: 1px solid #eee;" />
                                                        </td>
                                                    <?php endif; ?>
                                                    <td valign="top">
                                                        <h3 style="margin: 0 0 8px; color: #23292D; font-size: 18px; font-weight: 600;">
                                                            <?php echo esc_html( $product_info['product_name'] ); ?>
                                                        </h3>

                                                        <?php if ( ! empty( $product_info['shop_name'] ) ) : ?>
                                                            <p style="margin: 0 0 15px; color: #23292D; font-size: 14px;">
                                                                <?php echo esc_html( $product_info['shop_name'] ); ?>
                                                            </p>
                                                        <?php endif; ?>

                                                        <?php if ( isset( $change['price_drop'] ) ) : ?>
                                                            <p style="margin: 0 0 15px; font-size: 15px;">
                                                                <span style="text-decoration: line-through; color: #23292D;">
                                                                    <?php echo esc_html( number_format( $change['price_drop']['previous_price'], 2, ',', ' ' ) ); ?> €
                                                                </span>
                                                                <span style="color: #FF8717; font-weight: 700; font-size: 20px; margin-left: 10px;">
                                                                    <?php echo esc_html( number_format( $change['price_drop']['current_price'], 2, ',', ' ' ) ); ?> €
                                                                </span>
                                                                <span style="background-color: #FF541F; color: #fff; padding: 3px 8px; border-radius: 3px; font-size: 12px; font-weight: 600; margin-left: 10px;">
                                                                    -<?php echo esc_html( $change['price_drop']['percentage'] ); ?>%
                                                                </span>
                                                            </p>
                                                        <?php endif; ?>

                                                        <?php if ( isset( $change['back_in_stock'] ) ) : ?>
                                                            <p style="margin: 0 0 15px; color: #5ACE86; font-weight: 600; font-size: 15px;">
                                                                ✓ De nouveau en stock
                                                            </p>
                                                        <?php endif; ?>

                                                        <a href="<?php echo esc_url( $product_info['product_url'] ); ?>"
                                                           style="display: inline-block; background-color: #23292D; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 4px; font-size: 14px; font-weight: 500;">
                                                            Voir le produit
                                                        </a>
                                                    </td>
                                                </tr>
                                            </table>
                                        </div>
                                    <?php endforeach; ?>

                                    <p style="margin: 30px 0 0; color: #23292D; font-size: 14px; line-height: 1.5;">
                                        Votre alerte reste active. Vous serez notifié en cas de nouveaux changements.
                                    </p>
                                </td>
                            </tr>

                            <!-- Footer -->
                            <tr>
                                <td style="padding: 25px 40px; border-top: 1px solid #eee; text-align: center;">
                                    <p style="margin: 0 0 10px; color: #23292D; font-size: 12px;">
                                        Vous recevez cet email car vous avez créé une alerte sur <?php echo esc_html( $site_name ); ?>.
                                    </p>

                                    <?php $alert = reset( $alerts ); ?>
                                    <p style="margin: 0; font-size: 12px;">
                                        <a href="<?php echo esc_url( FPV_Alerts_Token_Manager::get_unsubscribe_url( $alert->unsubscribe_token ) ); ?>"
                                           style="color: #23292D; text-decoration: underline;">
                                            Se désinscrire de cette alerte
                                        </a>
                                    </p>
                                </td>
                            </tr>

                            <!-- Test Footer -->
                            <tr>
                                <td style="background-color: #ffffff; padding: 15px 40px; text-align: center; border-top: 1px solid #eee;">
                                    <p style="margin: 0; color: #23292D; font-size: 12px;">
                                        Email de test envoyé depuis l'admin WordPress.<br>
                                        Le lien de désinscription ci-dessus est fonctionnel.
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>
        <?php
    }
}
