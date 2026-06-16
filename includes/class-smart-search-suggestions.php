<?php
class Woo_Smart_Search_Suggestions
{
    const NONCE_ACTION = 'smart_search_nonce';
    const NONCE_FIELD = 'nonce';
    const RESULT_LIMIT = 10;
    const FUZZY_CANDIDATE_LIMIT = 200;
    const INDEX_TRANSIENT = 'wssb_title_search_index_v1';
    const INDEX_TTL = 43200;  // 12 horas.
    const MIN_FUZZY_LENGTH = 4;

    /**
     * Registra el endpoint AJAX privado para sugerencias por nombre de producto.
     */
    public static function init()
    {
        add_action('wp_ajax_smart_search_suggest', [__CLASS__, 'ajax_suggest']);
        add_action('wp_ajax_nopriv_smart_search_suggest', [__CLASS__, 'ajax_suggest']);
        add_action('save_post_product', [__CLASS__, 'clear_title_index']);
        add_action('deleted_post', [__CLASS__, 'clear_title_index']);
        add_action('trashed_post', [__CLASS__, 'clear_title_index']);
    }

    /**
     * Devuelve sugerencias de productos buscando exclusivamente en el titulo.
     */
    public static function ajax_suggest()
    {
        if (false === check_ajax_referer(self::NONCE_ACTION, self::NONCE_FIELD, false)) {
            wp_send_json_error(['error' => 'Nonce invalido']);
        }

        $term = isset($_GET['term']) ? sanitize_text_field(wp_unslash($_GET['term'])) : '';
        if (empty($term)) {
            wp_send_json([]);
        }

        $query = self::build_search_query($term);
        if (empty($query['tokens'])) {
            wp_send_json([]);
        }

        $results = self::search_products_by_title($query);

        $suggestions = array_map(function ($product) {
            return [
                'id' => $product['id'],
                'title' => $product['title'],
                'url' => get_permalink($product['id']),
            ];
        }, $results);

        wp_send_json($suggestions);
    }

    /**
     * Limpia el indice cacheado cuando cambia el catalogo.
     */
    public static function clear_title_index()
    {
        delete_transient(self::INDEX_TRANSIENT);
    }

    /**
     * Prepara el termino de busqueda en formato original y normalizado.
     *
     * @param string $term Termino ingresado por el usuario.
     * @return array
     */
    private static function build_search_query($term)
    {
        $normalized = self::normalize_text($term);
        $tokens = self::tokenize($normalized);

        return [
            'raw' => trim($term),
            'normalized' => $normalized,
            'tokens' => $tokens,
        ];
    }

    /**
     * Normaliza texto para comparar titulos sin depender de mayusculas, acentos ni signos.
     *
     * @param string $text Texto a normalizar.
     * @return string
     */
    private static function normalize_text($text)
    {
        $text = wp_strip_all_tags($text);
        $text = remove_accents($text);
        $text = strtolower($text);

        $text = preg_replace('/ce/', 'se', $text);
        $text = preg_replace('/ci/', 'si', $text);
        $text = str_replace('z', 's', $text);

        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
        $text = preg_replace('/\s+/', ' ', $text);

        return trim($text);
    }

    /**
     * Divide el texto normalizado en tokens unicos.
     *
     * @param string $text Texto normalizado.
     * @return array
     */
    private static function tokenize($text)
    {
        $tokens = preg_split('/\s+/', trim($text));
        $tokens = array_filter(array_map('trim', $tokens));

        return array_values(array_unique($tokens));
    }

    /**
     * Ejecuta la busqueda en fases: SQL rapido, parciales normalizados y fuzzy limitado.
     *
     * @param array $query Termino de busqueda preparado.
     * @return array
     */
    private static function search_products_by_title($query)
    {
        $results = [];

        foreach (self::get_database_title_matches($query['raw'], $query['tokens']) as $product) {
            self::add_ranked_result($results, $product, 0);
        }

        if (count($results) < self::RESULT_LIMIT) {
            foreach (self::get_normalized_partial_matches($query) as $product) {
                self::add_ranked_result($results, $product, 10 + $product['score']);
            }
        }

        // Levenshtein es mas caro, por eso solo completa resultados cuando las fases baratas no alcanzan.
        if (count($results) < self::RESULT_LIMIT && self::should_run_fuzzy_search($query)) {
            foreach (self::get_fuzzy_matches($query) as $product) {
                self::add_ranked_result($results, $product, 30 + $product['score']);
            }
        }

        uasort($results, function ($a, $b) {
            if ($a['rank'] === $b['rank']) {
                return strcasecmp($a['title'], $b['title']);
            }

            return $a['rank'] <=> $b['rank'];
        });

        return array_slice(array_values($results), 0, self::RESULT_LIMIT);
    }

    /**
     * Busca coincidencias directas en SQL para aprovechar indices y limitar el trabajo PHP.
     *
     * @param string $term   Termino original.
     * @param array  $tokens Tokens normalizados.
     * @return array
     */
    private static function get_database_title_matches($term, $tokens)
    {
        global $wpdb;

        $where_parts = [];
        $params = [];

        foreach ($tokens as $token) {
            $where_parts[] = 'post_title LIKE %s';
            $params[] = '%' . $wpdb->esc_like($token) . '%';
        }

        $params[] = '%' . $wpdb->esc_like($term) . '%';
        $params[] = self::RESULT_LIMIT;

        $sql = "
            SELECT ID, post_title
            FROM {$wpdb->posts}
            WHERE post_type = 'product'
              AND post_status = 'publish'
              AND " . implode(' AND ', $where_parts) . '
            ORDER BY
              CASE WHEN post_title LIKE %s THEN 0 ELSE 1 END,
              post_title ASC
            LIMIT %d
        ';

        return array_map([__CLASS__, 'format_database_product'], $wpdb->get_results($wpdb->prepare($sql, $params)));
    }

    /**
     * Busca parciales contra titulos normalizados usando solo candidatos del indice.
     *
     * @param array $query Termino de busqueda preparado.
     * @return array
     */
    private static function get_normalized_partial_matches($query)
    {
        $matches = [];

        foreach (self::get_candidate_products($query['tokens'], self::FUZZY_CANDIDATE_LIMIT) as $product) {
            if (self::product_contains_all_tokens($product, $query['tokens'])) {
                $product['score'] = self::score_partial_match($product, $query);
                $matches[] = $product;
            }
        }

        usort($matches, [__CLASS__, 'sort_by_score_then_title']);

        return array_slice($matches, 0, self::RESULT_LIMIT);
    }

    /**
     * Busca errores tipograficos con Levenshtein sobre candidatos reducidos por n-gramas.
     *
     * @param array $query Termino de busqueda preparado.
     * @return array
     */
    private static function get_fuzzy_matches($query)
    {
        $matches = [];

        foreach (self::get_candidate_products($query['tokens'], self::FUZZY_CANDIDATE_LIMIT) as $product) {
            $distance = self::get_product_fuzzy_distance($product, $query['tokens']);
            if (null === $distance) {
                continue;
            }

            $product['score'] = $distance;
            $matches[] = $product;
        }

        usort($matches, [__CLASS__, 'sort_by_score_then_title']);

        return array_slice($matches, 0, self::RESULT_LIMIT);
    }

    /**
     * Reduce el universo de comparacion usando trigramas y prefijos de tokens.
     *
     * @param array $tokens Query tokens.
     * @param int   $limit  Maximo de candidatos.
     * @return array
     */
    private static function get_candidate_products($tokens, $limit)
    {
        $index = self::get_title_index();
        $candidate_scores = [];

        foreach ($tokens as $token) {
            foreach (self::get_token_lookup_keys($token) as $key) {
                if (empty($index['lookup'][$key])) {
                    continue;
                }

                foreach ($index['lookup'][$key] as $product_id => $weight) {
                    $candidate_scores[$product_id] = ($candidate_scores[$product_id] ?? 0) + $weight;
                }
            }
        }

        arsort($candidate_scores);
        $candidate_ids = array_slice(array_keys($candidate_scores), 0, $limit);
        $products = [];

        foreach ($candidate_ids as $product_id) {
            if (isset($index['products'][$product_id])) {
                $products[] = $index['products'][$product_id];
            }
        }

        return $products;
    }

    /**
     * Crea o recupera un indice liviano de titulos publicados.
     *
     * @return array
     */
    private static function get_title_index()
    {
        $cached = get_transient(self::INDEX_TRANSIENT);
        if (is_array($cached) && isset($cached['products'], $cached['lookup'])) {
            return $cached;
        }

        global $wpdb;

        $rows = $wpdb->get_results("
            SELECT ID, post_title
            FROM {$wpdb->posts}
            WHERE post_type = 'product'
              AND post_status = 'publish'
        ");

        $index = [
            'products' => [],
            'lookup' => [],
        ];

        foreach ($rows as $row) {
            $normalized_title = self::normalize_text($row->post_title);
            $product = [
                'id' => (int) $row->ID,
                'title' => $row->post_title,
                'normalized' => $normalized_title,
                'tokens' => self::tokenize($normalized_title),
            ];

            $index['products'][$product['id']] = $product;

            foreach (self::get_product_lookup_keys($product['tokens']) as $key => $weight) {
                if (!isset($index['lookup'][$key])) {
                    $index['lookup'][$key] = [];
                }

                $index['lookup'][$key][$product['id']] = $weight;
            }
        }

        set_transient(self::INDEX_TRANSIENT, $index, self::INDEX_TTL);

        return $index;
    }

    /**
     * Genera claves de busqueda para un producto.
     *
     * @param array $tokens Tokens del titulo.
     * @return array
     */
    private static function get_product_lookup_keys($tokens)
    {
        $keys = [];

        foreach ($tokens as $token) {
            $length = strlen($token);
            if ($length < 2) {
                continue;
            }

            $keys['p:' . substr($token, 0, 2)] = 4;

            if ($length >= 3) {
                $keys['p:' . substr($token, 0, 3)] = 6;
            }

            if ($length >= 4) {
                $keys['p:' . substr($token, 0, 4)] = 8;
            }

            if ($length >= 5) {
                $keys['p:' . substr($token, 0, 5)] = 12;
            }

            foreach (self::get_trigrams($token) as $trigram) {
                $keys['g:' . $trigram] = 2;
            }
        }

        return $keys;
    }

    /**
     * Genera claves compatibles con el indice para un token buscado.
     *
     * @param string $token Token de busqueda.
     * @return array
     */
    private static function get_token_lookup_keys($token)
    {
        $keys = [];
        $length = strlen($token);

        if ($length >= 2) {
            $keys[] = 'p:' . substr($token, 0, 2);
        }

        if ($length >= 3) {
            $keys[] = 'p:' . substr($token, 0, 3);
        }

        if ($length >= 4) {
            $keys[] = 'p:' . substr($token, 0, 4);
        }

        if ($length >= 5) {
            $keys[] = 'p:' . substr($token, 0, 5);
        }

        foreach (self::get_trigrams($token) as $trigram) {
            $keys[] = 'g:' . $trigram;
        }

        return array_values(array_unique($keys));
    }

    /**
     * Divide una palabra en trigramas para recuperar candidatos parecidos.
     *
     * @param string $token Token normalizado.
     * @return array
     */
    private static function get_trigrams($token)
    {
        $trigrams = [];
        $length = strlen($token);

        for ($i = 0; $i <= $length - 3; $i++) {
            $trigrams[] = substr($token, $i, 3);
        }

        return array_values(array_unique($trigrams));
    }

    /**
     * Valida que todos los tokens existan como parte normalizada del titulo.
     *
     * @param array $product Producto indexado.
     * @param array $tokens  Tokens de busqueda.
     * @return bool
     */
    private static function product_contains_all_tokens($product, $tokens)
    {
        foreach ($tokens as $token) {
            if (false === strpos($product['normalized'], $token)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Calcula un score simple para priorizar frase exacta, inicio de titulo y luego longitud.
     *
     * @param array $product Producto indexado.
     * @param array $query   Query preparada.
     * @return int
     */
    private static function score_partial_match($product, $query)
    {
        if ($product['normalized'] === $query['normalized']) {
            return 0;
        }

        if (0 === strpos($product['normalized'], $query['normalized'])) {
            return 1;
        }

        if (false !== strpos($product['normalized'], $query['normalized'])) {
            return 2;
        }

        return 5 + strlen($product['normalized']);
    }

    /**
     * Devuelve la distancia fuzzy total si todos los tokens tienen una coincidencia aceptable.
     *
     * @param array $product Producto indexado.
     * @param array $tokens  Tokens de busqueda.
     * @return int|null
     */
    private static function get_product_fuzzy_distance($product, $tokens)
    {
        $total_distance = 0;

        foreach ($tokens as $query_token) {
            $best_distance = null;

            foreach ($product['tokens'] as $product_token) {
                if (false !== strpos($product_token, $query_token) || false !== strpos($query_token, $product_token)) {
                    $best_distance = 0;
                    break;
                }

                $distance = levenshtein($query_token, $product_token);
                if (self::is_acceptable_distance($query_token, $product_token, $distance)) {
                    $best_distance = null === $best_distance ? $distance : min($best_distance, $distance);
                }
            }

            if (null === $best_distance) {
                return null;
            }

            $total_distance += $best_distance;
        }

        return $total_distance;
    }

    /**
     * Define umbrales conservadores para evitar coincidencias demasiado laxas.
     *
     * @param string $query_token   Token ingresado.
     * @param string $product_token Token del producto.
     * @param int    $distance      Distancia Levenshtein.
     * @return bool
     */
    private static function is_acceptable_distance($query_token, $product_token, $distance)
    {
        $shortest = min(strlen($query_token), strlen($product_token));
        if ($shortest < self::MIN_FUZZY_LENGTH) {
            return false;
        }

        $max_distance = $shortest >= 6 ? 3 : 2;

        return $distance <= $max_distance;
    }

    /**
     * Evita fuzzy en terminos muy cortos porque generan demasiado ruido.
     *
     * @param array $query Query preparada.
     * @return bool
     */
    private static function should_run_fuzzy_search($query)
    {
        foreach ($query['tokens'] as $token) {
            if (strlen($token) >= self::MIN_FUZZY_LENGTH) {
                return true;
            }
        }

        return false;
    }

    /**
     * Agrega un resultado evitando duplicados y conservando el mejor ranking.
     *
     * @param array $results Resultados acumulados.
     * @param array $product Producto encontrado.
     * @param int   $rank    Ranking calculado.
     */
    private static function add_ranked_result(&$results, $product, $rank)
    {
        $product_id = (int) $product['id'];

        if (!isset($results[$product_id]) || $rank < $results[$product_id]['rank']) {
            $product['rank'] = $rank;
            $results[$product_id] = $product;
        }
    }

    /**
     * Formatea una fila de SQL al mismo formato que usa el indice.
     *
     * @param object $row Fila SQL.
     * @return array
     */
    private static function format_database_product($row)
    {
        $normalized_title = self::normalize_text($row->post_title);

        return [
            'id' => (int) $row->ID,
            'title' => $row->post_title,
            'normalized' => $normalized_title,
            'tokens' => self::tokenize($normalized_title),
        ];
    }

    /**
     * Ordena arrays con score y titulo.
     *
     * @param array $a Primer producto.
     * @param array $b Segundo producto.
     * @return int
     */
    private static function sort_by_score_then_title($a, $b)
    {
        if ($a['score'] === $b['score']) {
            return strcasecmp($a['title'], $b['title']);
        }

        return $a['score'] <=> $b['score'];
    }
}

Woo_Smart_Search_Suggestions::init();
