<?php

class Woo_Smart_Search {

    const NONCE_ACTION = 'smart_search_nonce';
    const NONCE_FIELD  = 'nonce';

    /**
     * Registra el endpoint AJAX privado para buscar productos por SKU o codigo de barras.
     */
    public static function init() {
        add_action( 'wp_ajax_smart_search_admin_front', [ __CLASS__, 'ajax_search_admin_front' ] );
        add_action( 'wp_ajax_nopriv_smart_search_admin_front', '__return_false' );

    }

    /**
     * Ejecuta la busqueda exacta por SKU o identificador global sin inferir el tipo por formato.
     */
    public static function ajax_search_admin_front() {
        if ( false === check_ajax_referer( self::NONCE_ACTION, self::NONCE_FIELD, false ) ) {
            wp_send_json_error( [ 'error' => 'Nonce invalido' ] );
        }

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'error' => 'No autorizado' ] );
        }

        $term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
        if ( empty( $term ) ) {
            wp_send_json_error( [ 'error' => 'Termino vacio' ] );
        }

        $args = [
            'post_type'      => 'product',
            'posts_per_page' => 1,
            'post_status'    => 'publish',
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_query'     => [
                'relation' => 'OR',
                [
                    'key'     => '_sku',
                    'value'   => $term,
                    'compare' => '=',
                ],
                [
                    'key'     => '_global_unique_id',
                    'value'   => $term,
                    'compare' => '=',
                ],
            ],
        ];

        $query = new WP_Query( $args );

        if ( $query->have_posts() ) {
            wp_send_json( [ 'redirect' => get_permalink( $query->posts[0] ) ] );
        }

        wp_send_json( [ 'error' => 'No se encontro el producto' ] );
    }
}

Woo_Smart_Search::init();
