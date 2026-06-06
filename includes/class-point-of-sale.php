<?php
if ( ! defined('ABSPATH') ) exit;

/**
 * Clase principal del sistema de puntos de venta (POS)
 * ----------------------------------------------------
 * Permite agregar productos a una lista de venta,
 * confirmar ventas en efectivo y ajustar el stock
 * directamente, sin pasar por el carrito de WooCommerce.
 *
 * Muestra un botón adicional “Agregar a la venta” para
 * roles con privilegios (Administrador / Gestor de tienda).
 */
class Point_of_Sale {

    const NONCE_ACTION = 'citymotos_pos_nonce';
    const NONCE_FIELD  = 'nonce';

    /** Inicializa los hooks, shortcodes y acciones AJAX */
    public static function init() {
        add_action('init', [__CLASS__, 'start_session'], 1);
        add_shortcode('venta_rapida', [__CLASS__, 'render_venta_rapida']);

        // AJAX endpoints (solo para usuarios autorizados)
        add_action('wp_ajax_agregar_a_venta', [__CLASS__, 'agregar_a_venta_callback']);
        add_action('wp_ajax_eliminar_de_venta', [__CLASS__, 'eliminar_de_venta_callback']);
        add_action('wp_ajax_confirmar_venta', [__CLASS__, 'confirmar_venta_callback']);

        // Inserta el botón “Agregar a la venta” en la ficha del producto
        add_action('woocommerce_after_add_to_cart_button', [__CLASS__, 'agregar_a_venta_button']);
        add_action('wp_ajax_actualizar_lista_venta', [__CLASS__, 'actualizar_lista_venta_callback']);

    }

    /** Inicia la sesión PHP (si no existe) y prepara la lista de venta */
    public static function start_session() {
        if (!session_id()) session_start();
        if (!isset($_SESSION['lista_venta'])) $_SESSION['lista_venta'] = [];
    }

    /** 
     * Comprueba permisos de usuario
     * ------------------------------------
     * Centraliza la lógica de privilegios:
     * Usa la capacidad nativa de WooCommerce para soportar roles personalizados.
     */
    private static function check_permissions() {
        return current_user_can( 'manage_woocommerce' );
    }

    /**
     * Valida nonce y permisos antes de ejecutar acciones AJAX del POS.
     */
    private static function verify_ajax_request() {
        if ( false === check_ajax_referer( self::NONCE_ACTION, self::NONCE_FIELD, false ) ) {
            wp_send_json_error( [ 'error' => 'Nonce invalido' ] );
        }

        if ( ! self::check_permissions() ) {
            wp_send_json_error( [ 'error' => 'No autorizado' ] );
        }
    }

    /** 
     * AJAX: Agregar producto a la lista de venta 
     */
    public static function agregar_a_venta_callback() {
        self::verify_ajax_request();

        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        $cantidad = isset( $_POST['cantidad'] ) ? max( 1, absint( $_POST['cantidad'] ) ) : 1;

        if (!$product_id) wp_send_json_error(['error' => 'Producto inválido']);
        $producto = wc_get_product($product_id);
        if (!$producto) wp_send_json_error(['error' => 'Producto no encontrado']);

        // Carga o crea la lista
        $lista = $_SESSION['lista_venta'];

        if (!isset($lista[$product_id])) {
            $lista[$product_id] = [
                'nombre' => $producto->get_name(),
                'precio' => floatval($producto->get_price()),
                'cantidad' => $cantidad,
            ];
        } else {
            $lista[$product_id]['cantidad'] += $cantidad;
        }

        $_SESSION['lista_venta'] = $lista;

        wp_send_json_success([
            'nombre' => $producto->get_name(),
            'lista'  => $lista,
        ]);
    }

    /** 
     * AJAX: Eliminar producto de la lista 
     */
    public static function eliminar_de_venta_callback() {
        self::verify_ajax_request();

        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        if (isset($_SESSION['lista_venta'][$product_id])) {
            unset($_SESSION['lista_venta'][$product_id]);
        }

        wp_send_json_success(['lista' => $_SESSION['lista_venta']]);
    }

    /** 
     * AJAX: Actualizar la tabla de productos en la lista de venta
     */
    public static function actualizar_lista_venta_callback() {
        self::verify_ajax_request();

        $lista = $_SESSION['lista_venta'] ?? [];

        foreach ($lista as $id => $item) {
            $subtotal = $item['precio'] * $item['cantidad'];
            echo "<tr data-id='" . esc_attr( $id ) . "'>
                    <td>" . esc_html( $item['nombre'] ) . "</td>
                    <td>" . esc_html( $item['cantidad'] ) . "</td>
                    <td>" . wc_price($item['precio']) . "</td>
                    <td>" . wc_price($subtotal) . "</td>
                    <td><button class='eliminar-de-venta' data-id='" . esc_attr( $id ) . "'>❌</button></td>
                </tr>";
        }
        wp_die(); // Importante para terminar correctamente la respuesta AJAX
    }


    /** 
     * AJAX: Confirmar la venta y crear pedido completado 
     */
    public static function confirmar_venta_callback() {
        self::verify_ajax_request();

        $lista = $_SESSION['lista_venta'];
        if (empty($lista)) wp_send_json_error(['error' => 'Lista vacía']);

        // Crea pedido tipo "venta rápida"
        $order = wc_create_order([
            'status' => 'completed',
            'created_via' => 'venta_rapida',
        ]);

        foreach ($lista as $id => $item) {
            $product = wc_get_product($id);
            $cantidad = intval($item['cantidad']);

            if ($product && $product->managing_stock()) {
                // Descuenta solo la cantidad vendida y evita stock negativo
                $stock_actual = $product->get_stock_quantity();
                $nuevo_stock = max(0, $stock_actual - $cantidad);
                $product->set_stock_quantity($nuevo_stock);
                $product->save();
            }

            // Agrega el producto al pedido
            $order->add_product($product, $cantidad);
        }

        $order->set_payment_method_title('Efectivo');
        $order->save();

        // Limpia lista al finalizar
        $_SESSION['lista_venta'] = [];

        wp_send_json_success([
            'mensaje' => 'Venta confirmada',
            'order_id' => $order->get_id(),
            'redirect' => $order->get_view_order_url(),
        ]);
    }

    /** 
     * Shortcode: [venta_rapida]
     * Renderiza la tabla de productos agregados para venta rápida
     */
    public static function render_venta_rapida() {
        if ( ! self::check_permissions() ) {
            return '<p>Acceso restringido.</p>';
        }

        $lista = $_SESSION['lista_venta'] ?? [];
        $nonce = wp_create_nonce( self::NONCE_ACTION );
        ob_start();
        ?>
        <div class="venta-rapida-container">
            <h2>Venta rápida</h2>

            <?php if (empty($lista)) : ?>
                <p>No hay productos en la lista.</p>
            <?php else : ?>
                <table class="tabla-venta" style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr style="background:#f0f0f0;">
                            <th>Producto</th>
                            <th>Cantidad</th>
                            <th>Precio</th>
                            <th>Subtotal</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $total = 0; foreach ($lista as $id => $item) :
                        $subtotal = $item['precio'] * $item['cantidad'];
                        $total += $subtotal;
                    ?>
                        <tr data-id="<?php echo esc_attr($id); ?>">
                            <td><?php echo esc_html($item['nombre']); ?></td>
                            <td><?php echo esc_html($item['cantidad']); ?></td>
                            <td><?php echo wc_price($item['precio']); ?></td>
                            <td><?php echo wc_price($subtotal); ?></td>
                            <td><button class="eliminar-de-venta" data-id="<?php echo esc_attr($id); ?>">❌</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <h3 style="margin-top:15px;">Total: <?php echo wc_price($total); ?></h3>
                <button id="confirmar-venta" style="margin-top:10px;">💰 Confirmar venta</button>

                <!-- Botón para actualizar la tabla sin recargar toda la página -->
                <button id="actualizar-tabla" style="margin-top:10px;margin-left:10px;">
                    🔄 Actualizar tabla
                </button>

            <?php endif; ?>
        </div>

        <script>
            // --- Interacciones AJAX del panel de punto de venta ---
            document.addEventListener('click', async (e) => {
                // Eliminar producto
                if (e.target.classList.contains('eliminar-de-venta')) {
                    const id = e.target.dataset.id;
                    const fd = new FormData();
                    fd.append('action', 'eliminar_de_venta');
                    fd.append('product_id', id);
                    fd.append('nonce', '<?php echo esc_js( $nonce ); ?>');
                    const res = await fetch('<?php echo admin_url('admin-ajax.php'); ?>', { method: 'POST', body: fd });
                    const data = await res.json();
                    if (data.success) location.reload();
                }

                // Confirmar venta
                if (e.target.id === 'confirmar-venta') {
                    const fd = new FormData();
                    fd.append('action', 'confirmar_venta');
                    fd.append('nonce', '<?php echo esc_js( $nonce ); ?>');

                    const res = await fetch('<?php echo admin_url('admin-ajax.php'); ?>', { method: 'POST', body: fd });
                    const data = await res.json();
                    if (data.success) {
                        alert('Venta completada con éxito ✅');
                        location.reload();
                    } else {
                        alert(data.error || 'Error al confirmar la venta');
                    }
                }

                // Botón para refrescar la tabla sin recargar la página completa
                if (e.target.id === 'actualizar-tabla') {
                    const fd = new FormData();
                    fd.append('action', 'actualizar_lista_venta'); // Nueva acción AJAX
                    fd.append('nonce', '<?php echo esc_js( $nonce ); ?>');

                    try {
                        const res = await fetch('<?php echo admin_url('admin-ajax.php'); ?>', { method: 'POST', body: fd });
                        const data = await res.text(); // Esperamos HTML (tbody)
                        // Reemplazamos el contenido de la tabla actual
                        document.querySelector('.tabla-venta tbody').innerHTML = data;
                    } catch (err) {
                        console.error('Error al actualizar la tabla:', err);
                        alert('No se pudo actualizar la tabla.');
                    }
                }

            });
        </script>
        <?php
        return ob_get_clean();
    }

    /** 
     * Muestra el botón "Agregar a la venta" debajo del botón de carrito
     */
    public static function agregar_a_venta_button() {
        if ( ! self::check_permissions() ) return;

        global $product;
        if ( ! $product || ! $product->is_in_stock() ) return;
        $nonce = wp_create_nonce( self::NONCE_ACTION );
        ?>

        <button type="button" 
            class="button  agregar-a-venta-btn" 
            data-product-id="<?php echo esc_attr( $product->get_id() ); ?>" 
            style="margin:2px 0;background:grey;color:white;">
            ➕ Agregar a la venta 
        </button>

        <script>
        // --- Lógica AJAX del botón "Agregar a la venta" ---
        document.addEventListener('DOMContentLoaded', () => {
            const botonVenta = document.querySelector('.agregar-a-venta-btn');
            if (!botonVenta) return;

            botonVenta.addEventListener('click', async () => {
                const productId = botonVenta.dataset.productId;
                const cantidadInput = document.querySelector('form.cart input.qty');
                const cantidad = cantidadInput ? parseInt(cantidadInput.value) || 1 : 1;

                const formData = new FormData();
                formData.append('action', 'agregar_a_venta');
                formData.append('product_id', productId);
                formData.append('cantidad', cantidad);
                formData.append('nonce', '<?php echo esc_js( $nonce ); ?>');

                botonVenta.disabled = true;
                botonVenta.textContent = 'Agregando...';

                try {
                    const res = await fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                        method: 'POST',
                        body: formData
                    });

                    const data = await res.json();
                    if (data.success) {
                        
                        botonVenta.textContent = 'Agregado ✅';
                        setTimeout(() => {
                            botonVenta.textContent = '➕ Agregar a la venta';
                            botonVenta.disabled = false;
                        }, 1000);
                    } else {
                        alert('Error: ' + (data.data?.error || 'Error desconocido'));
                        botonVenta.disabled = false;
                        botonVenta.textContent = '➕ Agregar a la venta';
                    }
                } catch (err) {
                    console.error(err);
                    alert('Error al conectar con el servidor.');
                    botonVenta.disabled = false;
                    botonVenta.textContent = '➕ Agregar a la venta';
                }
            });
        });
        </script>
        <?php
    }
}

Point_of_Sale::init();
