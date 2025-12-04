<?php
/**
 * Template email : Notification groupée (multi-shops)
 *
 * Variables disponibles :
 * - $user : WP_User
 * - $changes : array (liste des changements par product_id)
 * - $alerts : array (liste des alertes concernées)
 *
 * @package FPV_Alerts
 * @since 1.0.0
 */

// Sécurité : empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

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
                                Vos alertes restent actives. Vous serez notifié en cas de nouveaux changements.
                            </p>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="padding: 25px 40px; border-top: 1px solid #eee; text-align: center;">
                            <p style="margin: 0 0 10px; color: #23292D; font-size: 12px;">
                                Vous recevez cet email car vous avez créé des alertes sur <?php echo esc_html( $site_name ); ?>.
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
