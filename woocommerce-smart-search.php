<?php
/**
 * Plugin Name: WooCommerce Smart Search & Barcode Integration
 * Description: Mejora el buscador de WooCommerce para aceptar código de barras, SKU y nombre.
 * Version: 2.0
 * Author: Gustavo Emmanuel Rodriguez de Oliveira
  */

// Enganchamos una función al final del panel de administración.
// Esto asegura que el HTML y JS se carguen cuando ya terminó de renderizar todo el panel.

// Cargar archivo de clase
require_once plugin_dir_path( __FILE__ ) . 'includes/class-smart-search-sku-and-barcode.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-smart-search-suggestions.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-point-of-sale.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/whatsapp-checkout.php';

add_action('wp_enqueue_scripts', function() {
    wp_enqueue_script(
        'smart-search',
        plugins_url('assets/js/smart-search.js', __FILE__),
        ['jquery'], 
        '1.0',
        true
    );

    // Inyecta la URL de AJAX y un nonce de seguridad para los endpoints privados.
     wp_localize_script('smart-search', 'smartSearch', [
         'ajaxurl' => admin_url('admin-ajax.php'),
         'nonce'   => wp_create_nonce('smart_search_nonce'),
    ]);

    wp_enqueue_style(
        'smart-search',
        plugins_url('assets/css/smart-search.css', __FILE__),
        [],
        '1.0'
    );
});


add_action( 'wp_footer', 'wssb_frontend_barcode_search_box' );

function wssb_frontend_barcode_search_box() {
    // Mostramos el buscador en el frontend solo a usuarios que pueden gestionar WooCommerce.
    if ( ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) ) return;
    $nonce = wp_create_nonce( 'smart_search_nonce' );
    ?>
    <!-- Este div contiene el cuadro flotante donde está el input -->
    <div id="wssb-search-box" style="
        position:fixed;
        bottom:20px;
        right:20px;
        z-index:99999;
        background:rgba(255,255,255,0.75);
        backdrop-filter:blur(10px);
        padding:10px 15px;
        border-radius:10px;
        box-shadow:0 4px 15px rgba(0,0,0,0.2);
        transition:all .3s ease;
    ">
    <!-- Input donde se escanea el código de barras -->
        <input type="text" id="wssb-input" placeholder="Buscar SKU o Código de Barras"
            style="width:220px;padding:8px;border-radius:6px;border:1px solid #ccc;color:#111;font-size:14px;" />
    </div>

    <script>
    (function($){
        $(document).ready(function(){
            const input = $('#wssb-input');

            //  Escucha la tecla Enter y envía la búsqueda
            input.on('keypress', function(e){
                if(e.key === 'Enter'){
                    const term = input.val().trim();
                    if(!term) return;
                    input.val('');

                    $.ajax({
                        url: '<?php echo admin_url('admin-ajax.php'); ?>',
                        method: 'POST',
                        data: {
                            action: 'smart_search_admin_front',
                            term: term,
                            nonce: '<?php echo esc_js( $nonce ); ?>'
                        },
                        success: function(res){
                            // Si el servidor devuelve una URL, redirigimos
                            if(res.redirect){
                                window.location.href = res.redirect;
                            } else if(res.error){
                                alert(res.error);
                            } else {
                                alert('No se encontró el producto.');
                            }
                        }
                    });
                }
            });
        });
    })(jQuery);
    </script>

    
    <?php
}
