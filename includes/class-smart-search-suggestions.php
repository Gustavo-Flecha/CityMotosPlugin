<?php
class Woo_Smart_Search_Suggestions {

    public static function init() {
        add_action( 'wp_ajax_smart_search_suggest', [ __CLASS__, 'ajax_suggest' ] );
        add_action( 'wp_ajax_nopriv_smart_search_suggest', [ __CLASS__, 'ajax_suggest' ] );
    }

    public static function ajax_suggest() {
        global $wpdb;//wordpress database 

        $term = isset($_GET['term']) ? sanitize_text_field($_GET['term']) : '';
        if ( empty($term) ) wp_send_json([]);

        //  Usamos LIKE para coincidencias parciales
        $like = '%' . $wpdb->esc_like( $term ) . '%';

        // Buscamos productos publicados cuyo título se parezca
        $query = $wpdb->prepare("
            SELECT ID, post_title 
            FROM $wpdb->posts
            WHERE post_type = 'product'
              AND post_status = 'publish'
              AND post_title LIKE %s
            LIMIT 10
        ", $like);

        $results = $wpdb->get_results($query);

        // Mapeamos los resultados en un formato más limpio
        $suggestions = array_map(function($p){
            return [
                'id'    => $p->ID,
                'title' => $p->post_title,
                'url'   => get_permalink($p->ID)
            ];
        }, $results);

        wp_send_json($suggestions);
    }
}

Woo_Smart_Search_Suggestions::init();
