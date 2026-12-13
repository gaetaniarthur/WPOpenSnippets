<?php
/**
 * Plugin Name: WP OpenSnippets
 * Description: Add HTML, CSS and JavaScript with placement rules, test mode and signed revisions.
 * Version: 2.2.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: WP OpenPlugins
 * License: GPL-2.0-or-later
 * Update URI: false
 * Text Domain: wp-opensnippets
 *
 * Update URI false: o WordPress nunca procura atualização deste plugin no wordpress.org, nem a de um homônimo de lá.
 *
 * Constantes opcionais no wp-config.php:
 *   CSGS_TRECHOS_TRAVADO = true    painel só leitura (nada se altera pelo admin);
 *   CSGS_TRECHOS_DESLIGADO = true  nenhum trecho vai ao ar (interruptor de emergência);
 *   CSGS_TRECHOS_CHAVE = '...'     chave própria da assinatura (32+ caracteres). Sem ela: AUTH_KEY + SECURE_AUTH_SALT.
 *                                  Trocar a chave (ou os salts) tira os trechos do ar até conferir e reassinar.
 * Rollback: desativar o plugin (os trechos param de sair na próxima página gerada; renovar o cache de página).
 *
 * Este arquivo é o único carregado nas páginas do site: lê uma opção (autoload), confere a assinatura uma vez por
 * requisição e imprime. O painel (inc/) só carrega no admin.
 */
defined('ABSPATH') || exit;

if (defined('CSGS_TRECHOS_ENTRY')) {
    return; // One runtime when switching distributions.
}

define('CSGS_TRECHOS_ENTRY', __FILE__);

final class CSGS_Trechos {
    const VERSAO = '2.2.0';
    const OPCAO = 'csgs_trechos';                  // autoload: vem junto com as demais opções, sem consulta extra
    const HISTORICO = 'csgs_trechos_historico';    // sem autoload
    const MAX_CODIGO = 65536;                      // por trecho
    const MAX_TOTAL = 131072;                      // soma de todos (inclusive lixeira): opção autoload pequena
    const MAX_TRECHOS = 60;
    const MAX_ENDERECOS = 100;
    const TIPOS = ['html' => 'HTML', 'css' => 'CSS', 'js' => 'JavaScript'];
    const STATUS = ['ativo' => 'Ativo', 'teste' => 'Em teste', 'inativo' => 'Inativo'];

    public static function labels_STATUS() {
        return array_map([self::class, 'ui'], self::STATUS);
    }
    const ONDE = [
        'todos'  => 'Todo o site',
        'inicio' => 'Só a página inicial',
        'so'     => 'Só nestes endereços',
        'exceto' => 'Todo o site, exceto estes endereços',
    ];

    public static function labels_ONDE() {
        return array_map([self::class, 'ui'], self::ONDE);
    }
    // Tipos de página (regra pela página: funciona com o cache). Nenhum marcado = todos. Também "cpt:<tipo>" para
    // cada tipo de conteúdo personalizado público (produtos, portfólio...).
    const PAGINAS = [
        'inicio'  => 'Página inicial',
        'post'    => 'Posts do blog',
        'page'    => 'Páginas',
        'arquivo' => 'Listagens (blog, categorias, tags, autores, datas)',
        'busca'   => 'Resultado de busca',
        '404'     => 'Página não encontrada (404)',
    ];

    public static function labels_PAGINAS() {
        return array_map([self::class, 'ui'], self::PAGINAS);
    }
    // local => [rótulo, grupo, gancho, prioridade]
    const LOCAIS = [
        'head'            => ['Cabeçalho (dentro do <head>)', 'Site todo', 'wp_head', 5],
        'body'            => ['Início do <body> (logo depois da abertura)', 'Site todo', 'wp_body_open', 1],
        'footer'          => ['Rodapé (antes do </body>)', 'Site todo', 'wp_footer', 20],
        'antes_conteudo'  => ['Antes do conteúdo', 'Posts e páginas', 'the_content', 999],
        'depois_conteudo' => ['Depois do conteúdo', 'Posts e páginas', 'the_content', 999],
    ];

    public static function labels_LOCAIS() {
        $labels = self::LOCAIS;
        foreach ($labels as $key => $item) {
            $labels[$key][0] = self::ui($item[0]);
            $labels[$key][1] = self::ui($item[1]);
        }
        return $labels;
    }

    private static $cache = null;

    /** Static labels only. No replacement inside submitted code, names or other user data. */
    public static function ui(string $pt): string {
        static $en;
        if (str_starts_with(determine_locale(), 'pt')) {
            return $pt;
        }
        $en ??= require __DIR__ . '/inc/en.php';
        return $en[$pt] ?? $pt;
    }

    public static function iniciar() {
        if (is_admin()) {
            require_once __DIR__ . '/inc/class-csgs-trechos-admin.php';
            CSGS_Trechos_Admin::iniciar();
            return;
        }
        if (defined('CSGS_TRECHOS_DESLIGADO') && CSGS_TRECHOS_DESLIGADO) {
            return;
        }
        add_action('wp', [__CLASS__, 'registrar']);
    }

    /** Só registra ganchos se houver trecho publicável para esta requisição (sem custo nas outras). */
    public static function registrar() {
        // Never insert snippets into XML, REST, or Elementor's editing canvas.
        $path = (string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if (preg_match('~/(?:[^/]*sitemap[^/]*[.](?:xml|xsl)|locations[.]kml)/?$~i', $path)
            || get_query_var('sitemap') || wp_is_json_request() || wp_doing_ajax()) {
            return;
        }
        if (is_feed() || is_embed() || is_robots() || is_trackback() || (defined('REST_REQUEST') && REST_REQUEST)
            || is_customize_preview() || isset($_GET['elementor-preview'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;   // prévia do editor do Elementor e do Customizer: um JS quebrado não trava o editor
        }
        [$itens, $sit] = self::carregar();
        if ($sit !== 'ok') {
            if ($sit === 'assinatura' || $sit === 'sem-chave') {
                self::avisar_log($sit);
            }
            return;
        }
        // Administrador pode ver a página sem nenhum trecho: ?sem-trechos=1 (diagnóstico; não afeta visitantes).
        if (isset($_GET['sem-trechos']) && current_user_can('manage_options')) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        $locais = [];
        foreach ($itens as $t) {
            if (self::sai_aqui($t)) {
                $locais[$t['local']] = true;
            }
        }
        foreach (['head', 'body', 'footer'] as $l) {
            if (isset($locais[$l])) {
                add_action(self::LOCAIS[$l][2], static function () use ($l) { CSGS_Trechos::imprimir($l); }, self::LOCAIS[$l][3]);
            }
        }
        if (isset($locais['body'])) {
            // Tema sem wp_body_open(): os trechos do início do body saem no começo do rodapé, para não sumirem.
            add_action('wp_footer', static function () {
                if (!did_action('wp_body_open')) {
                    CSGS_Trechos::imprimir('body');
                }
            }, 1);
        }
        if (isset($locais['antes_conteudo']) || isset($locais['depois_conteudo'])) {
            add_filter('the_content', [__CLASS__, 'conteudo'], 999);
        }
        if (current_user_can('manage_options')) {
            add_action('admin_bar_menu', [__CLASS__, 'barra'], 90);
        }
    }

    // ---------------- Dados e assinatura ----------------

    /** Chave do HMAC: só de constantes do wp-config (nunca do banco). Sem chave, nada é assinado nem impresso. */
    public static function chave() {
        if (defined('CSGS_TRECHOS_CHAVE') && is_string(CSGS_TRECHOS_CHAVE) && strlen(CSGS_TRECHOS_CHAVE) >= 32) {
            return hash('sha256', 'csgs-trechos|' . CSGS_TRECHOS_CHAVE, true);
        }
        if (!defined('AUTH_KEY') || !defined('SECURE_AUTH_SALT') || strlen(AUTH_KEY . SECURE_AUTH_SALT) < 64
            || str_contains(AUTH_KEY, 'put your unique phrase here')) {
            return null;
        }
        return hash('sha256', 'csgs-trechos|' . AUTH_KEY . '|' . SECURE_AUTH_SALT, true);
    }

    /** JSON estrito: UTF-8 inválido não é "consertado" (viraria "?" e dois conteúdos diferentes teriam a mesma assinatura). */
    public static function json($v) {
        try {
            return json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return null;
        }
    }

    public static function assinar(array $itens) {
        $k = self::chave();
        $j = self::json($itens);
        return ($k === null || $j === null) ? '' : hash_hmac('sha256', 'v2|' . $j, $k);
    }

    /** [itens, situação]: ok | vazio | sem-chave | assinatura (adulterado fora do painel ou chave trocada). */
    public static function carregar() {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $o = get_option(self::OPCAO);
        if (!is_array($o) || !isset($o['itens']) || !is_array($o['itens'])) {
            return self::$cache = [[], 'vazio'];
        }
        if (self::chave() === null) {
            return self::$cache = [$o['itens'], 'sem-chave'];
        }
        $mac = self::assinar($o['itens']);
        $ok = $mac !== '' && is_string($o['mac'] ?? null) && hash_equals($mac, $o['mac']);
        return self::$cache = [$o['itens'], $ok ? 'ok' : 'assinatura'];
    }

    public static function esquecer() {
        self::$cache = null;
    }

    // ---------------- Regras de exibição ----------------

    /** O trecho sai nesta requisição? (status, lixeira, admin, regra de endereço). */
    public static function sai_aqui(array $t) {
        if (!empty($t['lixeira']) || !isset(self::LOCAIS[$t['local'] ?? ''])) {
            return false;
        }
        $st = $t['status'] ?? 'inativo';
        if ($st === 'teste') {
            if (!current_user_can('manage_options')) {
                return false;   // modo de teste: só administrador logado vê (logado não passa pelo cache de página)
            }
        } elseif ($st !== 'ativo') {
            return false;
        } elseif (!empty($t['sem_admin']) && current_user_can('manage_options')) {
            return false;
        }
        return self::tipo_confere($t) && self::endereco_confere($t);
    }

    /** "Tipos de página": o trecho sai se a página atual for de algum dos tipos marcados (nenhum marcado = todos). */
    private static function tipo_confere(array $t) {
        $tipos = (array) ($t['paginas'] ?? []);
        if (!$tipos) {
            return true;
        }
        foreach ($tipos as $p) {
            $p = (string) $p;
            if (($p === 'inicio' && is_front_page())
                || ($p === 'post' && is_singular('post'))
                || ($p === 'page' && is_singular('page') && !is_front_page())
                || ($p === 'arquivo' && (is_archive() || (is_home() && !is_front_page())))
                || ($p === 'busca' && is_search())
                || ($p === '404' && is_404())
                || (str_starts_with($p, 'cpt:') && is_singular(substr($p, 4)))) {
                return true;
            }
        }
        return false;
    }

    private static function caminho_atual() {
        static $c = null;
        if ($c === null) {
            $uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $c = self::normalizar_caminho((string) wp_parse_url($uri, PHP_URL_PATH));
        }
        return $c;
    }

    /** "/Servicos" vira "/servicos/"; URL completa vira só o caminho; "*" no fim é preservado (prefixo). */
    public static function normalizar_caminho($p) {
        $p = trim((string) $p);
        if (preg_match('#^https?://#i', $p)) {
            if (!wp_parse_url($p, PHP_URL_HOST)) {
                return '';
            }
            $p = (string) wp_parse_url($p, PHP_URL_PATH);
        } else {
            $p = substr($p, 0, strcspn($p, '?#'));
            if ($p === '') {
                return '';
            }
        }
        $p = rawurldecode($p);
        if (str_contains(substr($p, 0, -1), '*') || preg_match('/[?#\x00-\x1f]/', $p)) {
            return '';
        }
        $curinga = str_ends_with($p, '*');
        $p = rtrim($p, '*');
        $p = '/' . ltrim($p, '/');
        $p = strtolower($p);
        if (!$curinga && !str_ends_with($p, '/') && !preg_match('#\.[a-z0-9]{2,5}$#', $p)) {
            $p .= '/';
        }
        return $p . ($curinga ? '*' : '');
    }

    private static function endereco_confere(array $t) {
        $onde = $t['onde'] ?? 'todos';
        if ($onde === 'todos') {
            return true;
        }
        if ($onde === 'inicio') {
            return is_front_page();
        }
        $atual = self::caminho_atual();
        if ($atual === '') {
            return false;
        }
        $bate = false;
        foreach ((array) ($t['enderecos'] ?? []) as $e) {
            if (str_ends_with($e, '*') ? str_starts_with($atual, substr($e, 0, -1)) : $atual === $e) {
                $bate = true;
                break;
            }
        }
        return $onde === 'so' ? $bate : !$bate;
    }

    // ---------------- Saída ----------------

    public static function codigo_final(array $t) {
        $c = (string) $t['codigo'];
        switch ($t['tipo'] ?? 'html') {
            case 'css':
                return "<style>\n" . $c . "\n</style>";
            case 'js':
                return "<script>\n" . $c . "\n</script>";
            default:
                return $c;
        }
    }

    private static function da_vez($local) {
        [$itens] = self::carregar();
        $lista = [];
        foreach ($itens as $id => $t) {
            if (($t['local'] ?? '') === $local && self::sai_aqui($t)) {
                $lista[$id] = $t;
            }
        }
        uasort($lista, static fn($a, $b) => ((int) $a['prioridade'] <=> (int) $b['prioridade']) ?: strcmp((string) $a['criado'], (string) $b['criado']));
        return $lista;
    }

    public static function imprimir($local) {
        static $feito = [];
        if (isset($feito[$local])) {
            return;   // nunca duas vezes (ex.: body pelo fallback e pelo tema)
        }
        $feito[$local] = true;
        foreach (self::da_vez($local) as $t) {
            echo "\n", self::codigo_final($t), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML de administrador com unfiltered_html, assinado
        }
    }

    /** Antes/depois do conteúdo: só no post/página principal da requisição, uma vez. */
    public static function conteudo($html) {
        static $feito = false;
        if ($feito || !is_singular() || doing_filter('get_the_excerpt') || doing_filter('wp_trim_excerpt')
            || (int) get_the_ID() !== (int) get_queried_object_id()) {
            return $html;
        }
        $feito = true;   // uma vez por página, mesmo que o tema ou o Elementor chamem the_content mais de uma vez
        $partes = ['antes_conteudo' => '', 'depois_conteudo' => ''];
        foreach (array_keys($partes) as $local) {
            foreach (self::da_vez($local) as $t) {
                $partes[$local] .= "\n" . self::codigo_final($t) . "\n";
            }
        }
        return $partes['antes_conteudo'] . $html . $partes['depois_conteudo'];
    }

    /**
     * Barra de admin no site: quais trechos saem nesta página (como o menu do WPCode na barra). A barra é montada no
     * início do body, antes do rodapé: por isso calcula a lista inteira em vez de olhar o que já foi impresso.
     */
    public static function barra($bar) {
        $lista = [];
        foreach (array_keys(self::LOCAIS) as $local) {
            if (str_ends_with($local, '_conteudo') && !is_singular()) {
                continue;
            }
            foreach (self::da_vez($local) as $id => $t) {
                $lista[$id] = $t['titulo'] . (($t['status'] ?? '') === 'teste' ? CSGS_Trechos::ui(' (em teste)') : '');
            }
        }
        $bar->add_node(['id' => 'csgs-trechos', 'title' => CSGS_Trechos::ui('Trechos: ') . count($lista), 'href' => admin_url('admin.php?page=csgs-trechos')]);
        foreach ($lista as $id => $titulo) {
            $bar->add_node(['parent' => 'csgs-trechos', 'id' => 'csgs-trechos-' . $id, 'title' => esc_html($titulo),
                'href' => admin_url('admin.php?page=csgs-trechos-editar&id=' . rawurlencode($id))]);
        }
        $bar->add_node(['parent' => 'csgs-trechos', 'id' => 'csgs-trechos-sem', 'title' => CSGS_Trechos::ui('Ver esta página sem trechos'),
            'href' => esc_url(add_query_arg('sem-trechos', '1'))]);
    }

    private static function avisar_log($sit) {
        if (!get_transient('csgs_trechos_aviso')) {
            set_transient('csgs_trechos_aviso', 1, HOUR_IN_SECONDS);
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- alerta de adulteração
            error_log('csgs-trechos: trechos NAO impressos (' . ($sit === 'assinatura'
                ? 'assinatura invalida: alteracao fora do painel ou chave do wp-config trocada'
                : 'sem chave: falta AUTH_KEY/SECURE_AUTH_SALT ou CSGS_TRECHOS_CHAVE no wp-config') . ')');
        }
    }
}

CSGS_Trechos::iniciar();
