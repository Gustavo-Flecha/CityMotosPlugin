<?php

add_action('woocommerce_thankyou', 'cm_whatsapp_order_button', 20);

function cm_whatsapp_order_button($order_id)
{

        if (! $order_id) return;

        $order = wc_get_order($order_id);
        if (! $order) return;

        $nombre = $order->get_billing_first_name();
        $number = $order->get_order_number();
        $date   = wc_format_datetime($order->get_date_created(), 'd/m/Y H:i');
        $total  = html_entity_decode(strip_tags(wc_price($order->get_total())));

        $phone = get_option('cm_whatsapp_number', '5493755680466'); // Número de WhatsApp predeterminado

        $message  = "¡Hola! Envío el resumen y el comprobante de mi pedido: \n\n";
        $message .= "Pedido:*#{$number}*";
        $message .= " Fecha: {$date}";
        $message .= " Total:*{$total}*";
        $message .= " Soy {$nombre}";

        $whatsapp_url = 'https://wa.me/' . $phone . '?text=' . rawurlencode($message);

        echo   '<a href="' . esc_url($whatsapp_url) . '"
            class="cm-whatsapp-button"
            target="_blank"
            rel="noopener noreferrer">
            <img src="https://static.whatsapp.net/rsrc.php/yY/r/_mMwO8HKa4V.svg"
                    alt="WhatsApp"
                    class="cm-whatsapp-icon" />
            <h3>Enviar comprobante</h3>
            </a>';
}
