<?php

class Woo_Smart_Search {

    public static function init() {
        // Registramos el endpoint AJAX (solo para el admin)
        add_action( 'wp_ajax_smart_search_admin_front', [ __CLASS__, 'ajax_search_admin_front' ] );
        add_action( 'wp_ajax_nopriv_smart_search_admin_front', '__return_false' ); //  bloquea visitantes

    }

    // Este método se ejecuta cuando llega la llamada AJAX
    public static function ajax_search_admin_front() {
        // solo los administradores pueden usarlo
        if ( ! current_user_can('administrator') ) {
            wp_send_json(['error' => 'No autorizado']);
        }

        // Sanitizamos el valor recibido
        $term = isset($_POST['term']) ? sanitize_text_field($_POST['term']) : '';
        if (empty($term)) wp_send_json(['error' => 'Término vacío']);

        // Preparamos la consulta WP_Query
        // Buscamos solo productos publicados
        $args = [
            'post_type'      => 'product',
            'posts_per_page' => 1,       // solo queremos un resultado exacto
            'post_status'    => 'publish',
            'meta_query'     => ['relation' => 'OR'] // buscamos por dos posibles campos
        ];

        // Si el valor es numérico, asumimos que es un código de barras (global_unique_id)
        if (ctype_digit($term)) {
            $args['meta_query'][] = [
                'key'     => '_global_unique_id',
                'value'   => $term,
                'compare' => '='
            ];
        }
        //  Si tiene letras, será un SKU
        else {
            $args['meta_query'][] = [
                'key'     => '_sku',
                'value'   => $term,
                'compare' => '='
            ];
        }

        // Ejecutamos la búsqueda
        $query = new WP_Query($args);

        // Si encontramos un producto, lo mostramos devolviendo la URL con get_permalink 
        if ( $query->have_posts() ) {
            $post = $query->posts[0];
            wp_send_json(['redirect' => get_permalink($post->ID)]);
        } else {
            wp_send_json(['error' => 'No se encontró el producto']);
        }
    }
}

//  Inicializamos la clase
Woo_Smart_Search::init();
