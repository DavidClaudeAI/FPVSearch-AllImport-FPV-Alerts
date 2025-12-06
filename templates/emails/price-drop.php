<?php
/**
 * Template email : Baisse de prix
 *
 * Variables disponibles :
 * - $user : WP_User
 * - $alert : object (alerte)
 * - $product_info : array (product_id, product_name, product_url, product_image, shop_name)
 * - $price_drop : array (previous_price, current_price, difference, percentage)
 * - $unsubscribe_url : string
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
                                Bonne nouvelle ! Le prix du produit que vous surveillez a baissé.
                            </p>

                            <div style="background-color: #ffffff; padding: 25px; margin-bottom: 25px; border: 1px solid #eee;">
                                <table width="100%" cellpadding="0" cellspacing="0">
                                    <tr>
                                        <?php if ( ! empty( $product_info['product_image'] ) ) : ?>
                                            <td width="120" valign="top" style="padding-right: 20px;">
                                                <img src="<?php echo esc_url( $product_info['product_image'] ); ?>" alt="<?php echo esc_attr( $product_info['product_name'] ); ?>" style="width: 100px; height: 100px; object-fit: contain; border: 1px solid #eee;" />
                                            </td>
                                        <?php endif; ?>
                                        <td valign="top">
                                            <h2 style="margin: 0 0 8px; color: #23292D; font-size: 18px; font-weight: 600;">
                                                <?php echo esc_html( $product_info['product_name'] ); ?>
                                            </h2>

                                            <?php if ( ! empty( $product_info['shop_name'] ) ) : ?>
                                                <p style="margin: 0 0 15px; color: #23292D; font-size: 14px;">
                                                    <?php echo esc_html( $product_info['shop_name'] ); ?>
                                                </p>
                                            <?php endif; ?>

                                            <p style="margin: 0 0 15px; font-size: 15px;">
                                                <span style="text-decoration: line-through; color: #23292D;">
                                                    <?php echo esc_html( number_format( $price_drop['previous_price'], 2, ',', ' ' ) ); ?> €
                                                </span>
                                                <span style="color: #FF8717; font-weight: 700; font-size: 20px; margin-left: 10px;">
                                                    <?php echo esc_html( number_format( $price_drop['current_price'], 2, ',', ' ' ) ); ?> €
                                                </span>
                                                <span style="background-color: #FF541F; color: #fff; padding: 3px 8px; border-radius: 3px; font-size: 12px; font-weight: 600; margin-left: 10px;">
                                                    -<?php echo esc_html( $price_drop['percentage'] ); ?>%
                                                </span>
                                            </p>

                                            <p style="margin: 0 0 20px; color: #23292D; font-size: 14px;">
                                                Économie : <?php echo esc_html( number_format( $price_drop['difference'], 2, ',', ' ' ) ); ?> €
                                            </p>

                                            <a href="<?php echo esc_url( $product_info['product_url'] ); ?>"
                                               style="display: inline-block; background-color: #23292D; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 4px; font-size: 14px; font-weight: 500;">
                                                Voir le produit
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <p style="margin: 0; color: #23292D; font-size: 14px; line-height: 1.5;">
                                Votre alerte reste active. Vous serez notifié en cas de nouvelle baisse de prix.
                            </p>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="padding: 25px 40px; border-top: 1px solid #eee; text-align: center;">
                            <p style="margin: 0 0 10px; color: #23292D; font-size: 12px;">
                                Vous recevez cet email car vous avez créé une alerte sur <?php echo esc_html( $site_name ); ?>.
                            </p>
                            <p style="margin: 0; font-size: 12px;">
                                <a href="<?php echo esc_url( $unsubscribe_url ); ?>"
                                   style="color: #23292D; text-decoration: underline;">
                                    Se désinscrire de cette alerte
                                </a>
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
