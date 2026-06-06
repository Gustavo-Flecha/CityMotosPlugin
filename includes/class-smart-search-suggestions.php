<?php
class Woo_Smart_Search_Suggestions {

    const NONCE_ACTION = 'smart_search_nonce';
    const NONCE_FIELD  = 'nonce';
    const RESULT_LIMIT = 10;

    /**
     * Registra el endpoint AJAX privado para sugerencias por nombre de producto.
     */
    public static function init() {
        add_action( 'wp_ajax_smart_search_suggest', [ __CLASS__, 'ajax_suggest' ] );
        add_action( 'wp_ajax_nopriv_smart_search_suggest', '__return_false' );
    }

    /**
     * Devuelve sugerencias de productos buscando exclusivamente en el titulo.
     */
    public static function ajax_suggest() {
        if ( false === check_ajax_referer( self::NONCE_ACTION, self::NONCE_FIELD, false ) ) {
            wp_send_json_error( [ 'error' => 'Nonce invalido' ] );
        }

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'error' => 'No autorizado' ] );
        }

        $term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
        if ( empty( $term ) ) {
            wp_send_json( [] );
        }

        $tokens = self::normalize_title_search_tokens( $term );
        if ( empty( $tokens ) ) {
            wp_send_json( [] );
        }

        $results = self::get_title_matches( $term, $tokens );

        $suggestions = array_map(function( $p ) {
            return [
                'id'    => $p->ID,
                'title' => $p->post_title,
                'url'   => get_permalink( $p->ID ),
            ];
        }, $results );

        wp_send_json( $suggestions );
    }

    /**
     * Normaliza la busqueda por titulo en tokens reutilizables para futuras mejoras fuzzy.
     *
     * @param string $term Termino ingresado por el usuario.
     * @return array
     */
    private static function normalize_title_search_tokens( $term ) {
        $tokens = preg_split( '/\s+/', trim( $term ) );
        $tokens = array_filter( array_map( 'sanitize_text_field', $tokens ) );

        return array_values( array_unique( $tokens ) );
    }

    /**
     * Busca productos publicados cuyo titulo contenga todos los tokens, sin depender del orden.
     *
     * @param string $term   Termino original.
     * @param array  $tokens Tokens normalizados.
     * @return array
     */
    private static function get_title_matches( $term, $tokens ) {
        global $wpdb;

        $where_parts = [];
        $params      = [];

        foreach ( $tokens as $token ) {
            $where_parts[] = 'post_title LIKE %s';
            $params[]      = '%' . $wpdb->esc_like( $token ) . '%';
        }

        $phrase_like = '%' . $wpdb->esc_like( $term ) . '%';
        $params[]    = $phrase_like;
        $params[]    = self::RESULT_LIMIT;

        $sql = "
            SELECT ID, post_title
            FROM {$wpdb->posts}
            WHERE post_type = 'product'
              AND post_status = 'publish'
              AND " . implode( ' AND ', $where_parts ) . "
            ORDER BY
              CASE WHEN post_title LIKE %s THEN 0 ELSE 1 END,
              post_title ASC
            LIMIT %d
        ";

        return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
    }
}

Woo_Smart_Search_Suggestions::init();
