<?php
/**
 * Painel do WP OpenSnippets (só carrega no admin). Operação igual à do WPCode: lista com abas, busca, filtro, ações em
 * massa e chave liga/desliga; editor com tipo (HTML, CSS, JavaScript), local, prioridade, regra de endereço, modo de
 * teste, nota e versões anteriores; ferramentas para exportar, importar (arquivo nosso ou do WPCode, ou direto do
 * banco do WPCode), histórico e estado.
 *
 * Segurança: toda alteração é POST com nonce, exige manage_options + unfiltered_html, respeita CSGS_TRECHOS_TRAVADO,
 * confere a versão do trecho (ou do conjunto) para não gravar por cima de outra aba, e só parte de dados com
 * assinatura válida. Nada é executado: o código é guardado e impresso como HTML.
 */
defined('ABSPATH') || exit;

final class CSGS_Trechos_Admin {
    const PAG_LISTA = 'csgs-trechos';
    const PAG_EDITAR = 'csgs-trechos-editar';
    const PAG_FERR = 'csgs-trechos-ferramentas';
    const MAX_HISTORICO = 30;
    const MAX_ARQUIVO = 1048576;
    const MAX_SERIAL = 196608;          // opção principal (autoload) inteira, com endereços, notas e títulos
    const MAX_HIST_BYTES = 3145728;     // histórico inteiro (sem autoload)
    public static function labels_MSGS() {
        return [
        'ocupado' => ['error', CSGS_Trechos::ui('Outro usuário está salvando ou o banco não concedeu a trava. Nada foi gravado. Tente novamente.')],
        'enderecos_limite' => ['error',CSGS_Trechos::ui('Informe até 100 endereços válidos, com no máximo 200 bytes cada. Nenhuma regra foi gravada.')],
        'paginas_invalidas' => ['error',CSGS_Trechos::ui('Selecione até 30 tipos de página válidos. Nenhuma regra foi gravada.')],
        'salvo'      => ['success', CSGS_Trechos::ui('Trecho salvo.')],
        'criado'     => ['success', CSGS_Trechos::ui('Trecho criado.')],
        'ativar'     => ['success', CSGS_Trechos::ui('Trecho(s) ativado(s).')],
        'desativar'  => ['success', CSGS_Trechos::ui('Trecho(s) desativado(s).')],
        'testar'     => ['success', CSGS_Trechos::ui('Trecho(s) em teste: só administradores logados veem.')],
        'lixeira'    => ['success', CSGS_Trechos::ui('Trecho(s) movido(s) para a lixeira.')],
        'restaurar'  => ['success', CSGS_Trechos::ui('Trecho(s) restaurado(s) da lixeira (inativos).')],
        'excluir'    => ['success', CSGS_Trechos::ui('Trecho(s) excluído(s) permanentemente (continuam no histórico).')],
        'duplicar'   => ['success', CSGS_Trechos::ui('Trecho duplicado (a cópia está inativa).')],
        'versao'     => ['success', CSGS_Trechos::ui('Versão anterior restaurada.')],
        'historico'  => ['success', CSGS_Trechos::ui('Conjunto restaurado a partir do histórico.')],
        'reassinado' => ['success', CSGS_Trechos::ui('Trechos conferidos e assinados de novo.')],
        'importado'  => ['success', CSGS_Trechos::ui('Importação concluída. Os trechos importados entram INATIVOS: confira e ative.')],
        'nada'       => ['warning', CSGS_Trechos::ui('Nenhum trecho selecionado ou nenhuma ação escolhida.')],
        'invalido'   => ['error', CSGS_Trechos::ui('Não salvo: preencha o nome e o código e escolha tipo, local e status válidos.')],
        'enderecos'  => ['error', CSGS_Trechos::ui('Não salvo: a regra "só nestes endereços" ou "exceto estes endereços" precisa de pelo menos um endereço.')],
        'grande'     => ['error', CSGS_Trechos::ui('Não salvo: o código passa de 64 KB, ou a soma de todos os trechos passa de 128 KB.')],
        'limite'     => ['error', CSGS_Trechos::ui('Não salvo: limite de trechos atingido (esvazie a lixeira).')],
        'travado'    => ['error', CSGS_Trechos::ui('Painel travado (CSGS_TRECHOS_TRAVADO no wp-config): nada foi alterado.')],
        'mudou'      => ['error', CSGS_Trechos::ui('Não salvo: o trecho foi alterado em outra aba ou por outra pessoa. A página foi recarregada; refaça a alteração.')],
        'naoachado'  => ['error', CSGS_Trechos::ui('Trecho não encontrado.')],
        'histruim'   => ['error', CSGS_Trechos::ui('Essa versão do histórico não confere com a assinatura (alterada fora do painel): não foi restaurada.')],
        'sem2fa'     => ['error', CSGS_Trechos::ui('Seu usuário não tem 2FA cadastrado no autenticador: cadastre no seu perfil para alterar trechos.')],
        'codigo2fa'  => ['error', CSGS_Trechos::ui('Código 2FA errado ou ausente: nada foi alterado. (Um código certo libera por 10 minutos.)')],
        'falhou'     => ['error', CSGS_Trechos::ui('O banco recusou a gravação (tamanho?). Nada foi alterado.')],
        'arquivo'    => ['error', CSGS_Trechos::ui('Arquivo inválido: envie um .json exportado pelo WP OpenSnippets ou pelo WPCode (até 1 MB).')],
    ];
    }

    public static function iniciar() {
        add_action('admin_menu', [__CLASS__, 'menu']);
        foreach (['salvar', 'exportar', 'importar_arquivo', 'importar_wpcode', 'restaurar', 'restaurar_item', 'reassinar'] as $a) {
            add_action('admin_post_csgs_trechos_' . $a, [__CLASS__, 'acao_' . $a]);
        }
        add_action('admin_notices', [__CLASS__, 'aviso_global']);
        add_filter('plugin_action_links_' . plugin_basename(CSGS_TRECHOS_ENTRY), [__CLASS__, 'link_plugin']);
        add_filter('set_screen_option_csgs_trechos_por_pagina', static fn($s, $o, $v) => max(1, min(200, (int) $v)), 10, 3);
    }

    // ================================================================ utilidades

    public static function pode() {
        return current_user_can('manage_options') && current_user_can('unfiltered_html');
    }

    public static function travado() {
        return defined('CSGS_TRECHOS_TRAVADO') && CSGS_TRECHOS_TRAVADO;
    }

    private static function pode_alterar() {
        return self::pode() && !self::travado() && !(self::exige_2fa() && !self::guarda()::tem_2fa(get_current_user_id()));
    }

    /** Com o WP OpenSentinel presente, toda alteração pede o código 2FA (um código certo libera a sessão por 10 min). */
    private static function guarda() {
        foreach (['WOSO_Guarda'] as $provider) {
            if (class_exists($provider, false) && is_callable([$provider,'confirmar_identidade'])
                && is_callable([$provider,'identidade_confirmada']) && is_callable([$provider,'tem_2fa'])) {
                return $provider;
            }
        }
        return null;
    }

    public static function exige_2fa() {
        return self::guarda() !== null;
    }

    /** Campo do código 2FA, só quando a sessão ainda não está liberada. */
    public static function campo_2fa() {
        if (!self::exige_2fa() || self::guarda()::identidade_confirmada(get_current_user_id())) {
            return '';
        }
        return CSGS_Trechos::ui('<input type="text" name="csgs_2fa" class="csgs-2fa" inputmode="numeric" autocomplete="one-time-code" maxlength="12" size="9" placeholder="código 2FA" aria-label="Código 2FA (libera por 10 minutos)"> ');
    }

    /** Versão curta de um trecho: muda a cada alteração dele (controle de edição simultânea por trecho). */
    public static function versao_item(array $t) {
        return substr(hash('sha256', (string) CSGS_Trechos::json($t)), 0, 16);
    }

    private static function versao_global() {
        $o = get_option(CSGS_Trechos::OPCAO);
        return is_array($o) ? (string) ($o['mac'] ?? '') : '';
    }

    private static function post($k, $padrao = '') {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- nonce conferido em exigir(); cada chamador sanitiza
        return isset($_POST[$k]) ? wp_unslash($_POST[$k]) : $padrao;
    }

    /**
     * Toda ação: permissão, POST, nonce, painel destravado, 2FA (com o WP OpenSentinel) e trava de gravação. Se o 2FA
     * falhar ao salvar, o que foi digitado fica guardado 10 min (rascunho) para não se perder.
     */
    private static function exigir($acao, $pagina = self::PAG_LISTA, $campo = '_wpnonce', array $extra = [], ?array $rascunho = null) {
        if (!self::pode()) {
            wp_die(CSGS_Trechos::ui('Sem permissão.'), 403);
        }
        if (sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            wp_die(CSGS_Trechos::ui('Método inválido.'), 405);
        }
        check_admin_referer('csgs_trechos_' . $acao, $campo);
        if (self::travado()) {
            self::voltar($pagina, 'travado', $extra);
        }
        if (self::exige_2fa()) {
            $uid = get_current_user_id();
            $erro = !self::guarda()::tem_2fa($uid) ? 'sem2fa' : (self::guarda()::confirmar_identidade($uid, (string) self::post('csgs_2fa')) ? '' : 'codigo2fa');
            if ($erro) {
                if ($rascunho) {
                    set_transient('csgs_trechos_rascunho_' . $uid, $rascunho, 10 * MINUTE_IN_SECONDS);
                }
                self::voltar($pagina, $erro, $extra);
            }
        }
        // Uma gravação por vez (a outra espera até 10 s) e sempre sobre o que está no banco agora, não no cache.
        global $wpdb;
        $lock = 'csgs_trechos_' . md5(DB_NAME . ':' . $wpdb->options);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock)) !== 1) {
            self::voltar($pagina, 'ocupado', $extra);
        }
        register_shutdown_function(static function () use ($wpdb, $lock) {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        });
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete(CSGS_Trechos::OPCAO, 'options');
        wp_cache_delete(CSGS_Trechos::HISTORICO, 'options');
        CSGS_Trechos::esquecer();
    }

    private static function voltar($pagina, $msg, array $extra = []) {
        wp_safe_redirect(add_query_arg(array_merge(['page' => $pagina, 'csgs-msg' => $msg], $extra), admin_url('admin.php')));
        exit;
    }

    /** Ações só partem de dados íntegros: com assinatura inválida, primeiro conferir e reassinar. */
    private static function itens_para_alterar() {
        [$itens, $sit] = CSGS_Trechos::carregar();
        if ($sit === 'assinatura' || $sit === 'sem-chave') {
            wp_die(CSGS_Trechos::ui('Os trechos guardados não conferem com a assinatura (ou falta a chave no wp-config). Volte ao painel, confira o código e use "Conferi, assinar de novo".'), 409);
        }
        return $itens;
    }

    private static function novo_id() {
        return 't' . bin2hex(random_bytes(6)); // prefixo: id só de dígitos viraria chave inteira no PHP
    }

    private static function bytes(array $itens) {
        return array_sum(array_map(static fn($t) => strlen((string) ($t['codigo'] ?? '')), $itens));
    }

    private static function cabe(array $itens) {
        return count($itens) <= CSGS_Trechos::MAX_TRECHOS && self::bytes($itens) <= CSGS_Trechos::MAX_TOTAL
            && strlen(serialize($itens)) <= self::MAX_SERIAL; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
    }

    /**
     * Normaliza um trecho vindo do formulário, do histórico, de arquivo importado ou do banco (nunca confia na
     * origem). Retorna [trecho, ''] ou [null, código do erro].
     */
    public static function item_de(array $d, array $base = []) {
        $titulo = mb_substr(trim(sanitize_text_field((string) ($d['titulo'] ?? ''))), 0, 120);
        $codigo = str_replace("\r\n", "\n", (string) ($d['codigo'] ?? ''));
        $tipo = (string) ($d['tipo'] ?? 'html');
        $local = (string) ($d['local'] ?? '');
        $status = (string) ($d['status'] ?? (isset($d['ativo']) ? (empty($d['ativo']) ? 'inativo' : 'ativo') : 'inativo'));
        $onde = (string) ($d['onde'] ?? 'todos');
        foreach (['titulo', 'codigo', 'nota'] as $k) {
            if (isset($d[$k]) && !mb_check_encoding((string) $d[$k], 'UTF-8')) {
                return [null, 'invalido'];
            }
        }
        if ($titulo === '' || trim($codigo) === '' || !isset(CSGS_Trechos::TIPOS[$tipo]) || !isset(CSGS_Trechos::LOCAIS[$local])
            || !isset(CSGS_Trechos::STATUS[$status]) || !isset(CSGS_Trechos::ONDE[$onde])) {
            return [null, 'invalido'];
        }
        if (strlen($codigo) > CSGS_Trechos::MAX_CODIGO) {
            return [null, 'grande'];
        }
        $paginas = self::paginas_de(array_key_exists('paginas', $d) ? $d['paginas'] : []);
        if ($paginas === null) {
            return [null, 'paginas_invalidas'];
        }
        $lista = [];
        if (in_array($onde, ['so', 'exceto'], true)) {
            $end = $d['enderecos'] ?? [];
            if (!is_array($end) && !is_string($end)) {
                return [null, 'enderecos'];
            }
            foreach (is_array($end) ? $end : preg_split('/\R/', $end) as $e) {
                if (!is_string($e)) {
                    return [null, 'enderecos_limite'];
                }
                $e = trim($e);
                if ($e === '') {
                    continue;
                }
                $path = CSGS_Trechos::normalizar_caminho($e);
                if ($path === '' || strlen($path) > 200 || !mb_check_encoding($path, 'UTF-8')
                    || preg_match('/[<>]/', $path)) {
                    return [null, 'enderecos_limite'];
                }
                $lista[$path] = $path;
                if (count($lista) > CSGS_Trechos::MAX_ENDERECOS) {
                    return [null, 'enderecos_limite'];
                }
            }
            if (!$lista) {
                return [null, 'enderecos'];
            }
            $lista = array_values($lista);
        }
        $agora = gmdate('c');
        return [[
            'titulo' => $titulo,
            'tipo' => $tipo,
            'local' => $local,
            'codigo' => $codigo,
            'status' => $status,
            'lixeira' => empty($d['lixeira']) ? 0 : (int) $d['lixeira'],
            'sem_admin' => empty($d['sem_admin']) ? 0 : 1,
            'prioridade' => max(1, min(999, (string) ($d['prioridade'] ?? '') === '' ? 10 : (int) $d['prioridade'])),
            'onde' => $onde,
            'enderecos' => in_array($onde, ['so', 'exceto'], true) ? $lista : [],
            'paginas' => $paginas,
            'nota' => mb_substr(sanitize_textarea_field((string) ($d['nota'] ?? '')), 0, 500),
            'criado' => sanitize_text_field((string) ($base['criado'] ?? $d['criado'] ?? $agora)),
            'alterado' => sanitize_text_field((string) ($d['alterado'] ?? $agora)),
            'autor' => sanitize_user((string) ($d['autor'] ?? wp_get_current_user()->user_login)),
        ], ''];
    }

    /** Tipos de página válidos: os fixos e "cpt:<tipo>" (o tipo pode não existir ainda: arquivo importado de outro site). */
    private static function paginas_de($v) {
        if (!is_array($v) || !array_is_list($v)) {
            return null;
        }
        $out = [];
        foreach ($v as $p) {
            if (!is_string($p) || (!isset(CSGS_Trechos::PAGINAS[$p]) && !preg_match('/^cpt:[a-z0-9_-]{1,40}$/D', $p))) {
                return null;
            }
            $out[] = $p;
        }
        $out = array_values(array_unique($out));
        return count($out) <= 30 ? $out : null;
    }

    /** Tipos de conteúdo personalizados públicos do site (para a lista de tipos de página). */
    public static function tipos_personalizados() {
        $out = [];
        foreach (get_post_types(['public' => true, '_builtin' => false], 'objects') as $pt) {
            if (!in_array($pt->name, ['elementor_library', 'e-landing-page', 'e-floating-buttons'], true)) {
                $out['cpt:' . $pt->name] = $pt->labels->name ?? $pt->name;
            }
        }
        return $out;
    }

    /** Limpa um conjunto vindo do banco (histórico, reassinatura): descarta o que não for válido. */
    private static function limpar_itens(array $itens) {
        $out = [];
        foreach ($itens as $id => $t) {
            if (!is_string($id) || !preg_match('/^t[a-f0-9]{12}$/', $id) || !is_array($t)) {
                continue;
            }
            [$item] = self::item_de($t, $t);
            if (!$item) {
                wp_die(CSGS_Trechos::ui('Há regras inválidas. Confira a cópia antes de restaurar.'), 400);
            }
            $out[$id] = $item;
        }
        return array_slice($out, 0, CSGS_Trechos::MAX_TRECHOS, true);
    }

    /** O que um visitante recebe (para só renovar o cache de página quando isso mudar). */
    private static function publico(array $itens) {
        $p = [];
        foreach ($itens as $id => $t) {
            if (is_array($t) && ($t['status'] ?? '') === 'ativo' && empty($t['lixeira'])) {
                $p[$id] = array_diff_key($t, ['nota' => 1, 'autor' => 1, 'alterado' => 1]);
            }
        }
        ksort($p);
        return hash('sha256', (string) CSGS_Trechos::json($p));
    }

    private static function assinar_hist(array $ent) {
        $k = CSGS_Trechos::chave();
        unset($ent['mac']);
        $j = CSGS_Trechos::json($ent);
        return ($k === null || $j === null) ? '' : hash_hmac('sha256', 'hist|' . $j, $k);
    }

    private static function hist_ok($ent) {
        return is_array($ent) && is_string($ent['mac'] ?? null) && $ent['mac'] !== '' && hash_equals(self::assinar_hist($ent), $ent['mac']);
    }

    private static function historico() {
        $h = get_option(CSGS_Trechos::HISTORICO);
        return is_array($h) ? array_values(array_filter($h, 'is_array')) : [];
    }

    /** Entrada do histórico pela assinatura (não pela posição, que muda a cada gravação). */
    private static function achar_hist($mac) {
        $mac = (string) $mac;
        if ($mac === '') {
            return null;
        }
        foreach (self::historico() as $h) {
            if (is_string($h['mac'] ?? null) && hash_equals($h['mac'], $mac)) {
                return $h;
            }
        }
        return null;
    }

    private static function entrada(array $itens, $motivo) {
        $e = ['quando' => time(), 'quem' => wp_get_current_user()->user_login, 'motivo' => mb_substr((string) $motivo, 0, 200), 'itens' => $itens];
        $e['mac'] = self::assinar_hist($e);
        return $e;
    }

    /**
     * Grava o conjunto (assinado) e uma fotografia dele no histórico. O histórico guarda como ficou DEPOIS de cada
     * alteração: a entrada mais nova é a versão atual, e é para ela que se volta se o banco for adulterado.
     */
    private static function gravar(array $itens, $motivo) {
        [$antes, $sit] = CSGS_Trechos::carregar();
        $hist = self::historico();
        if (!$hist && $sit === 'ok' && $antes) {
            $hist[] = self::entrada($antes, CSGS_Trechos::ui('situação antes do histórico'));
        }
        array_unshift($hist, self::entrada($itens, $motivo));
        $hist = array_slice($hist, 0, self::MAX_HISTORICO);
        while (count($hist) > 1 && strlen(serialize($hist)) > self::MAX_HIST_BYTES) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
            array_pop($hist);
        }
        $novo = ['v' => 2, 'itens' => $itens, 'mac' => CSGS_Trechos::assinar($itens)];
        update_option(CSGS_Trechos::OPCAO, $novo, true);
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete(CSGS_Trechos::OPCAO, 'options');
        $gravado = get_option(CSGS_Trechos::OPCAO);
        if (!is_array($gravado) || ($gravado['mac'] ?? '') !== $novo['mac']) {
            self::voltar(self::PAG_LISTA, 'falhou');
        }
        update_option(CSGS_Trechos::HISTORICO, $hist, false);
        CSGS_Trechos::esquecer();
        // Renova o cache de página quando muda o que o visitante recebe, ou quando os trechos voltam ao ar.
        if (self::publico($antes) !== self::publico($itens) || $sit !== 'ok') {
            $provider = self::cache_provider();
            $requested = false;
            if ($provider) {
                try {
                    $requested = call_user_func($provider, 'csgs-trechos: ' . $motivo) !== false;
                } catch (\Throwable $error) {
                    $requested = false;
                }
            }
            do_action('wp_open_snippets/cache_refresh', $motivo, $requested);
            if ($provider && !$requested) {
                set_transient('csgs_trechos_cache_' . get_current_user_id(), 1, 120);
            }
        }
    }

    private static function cache_provider() {
        foreach ([['OpenSpeed','request_full_refresh']] as $callback) {
            if (is_callable($callback)) {
                return $callback;
            }
        }
        return null;
    }

    private static function cache_notice() {
        $flag = 'csgs_trechos_cache_' . get_current_user_id();
        if (get_transient($flag)) {
            delete_transient($flag);
            return CSGS_Trechos::ui('Não foi possível solicitar a renovação. Limpe o cache manualmente.');
        }
        if (self::cache_provider()) {
            return CSGS_Trechos::ui('Ao alterar a saída pública, o plugin solicita a renovação do cache de página.');
        }
        return CSGS_Trechos::ui('Se usar cache de página, limpe-o manualmente ou configure a integração.');

    }

    private static function msg_importacao($res) {
        set_transient('csgs_trechos_import_' . get_current_user_id(), $res, 10 * MINUTE_IN_SECONDS);
    }

    private static function avisos_codigo(array $t) {
        $a = [];
        $c = $t['codigo'];
        if (str_contains($c, '<?php') || str_contains($c, '<?=')) {
            $a[] = CSGS_Trechos::ui('O código tem "<?php": PHP não é executado aqui, vai para a página como texto.');
        }
        if ($t['tipo'] === 'js' && preg_match('/<\s*script/i', $c)) {
            $a[] = CSGS_Trechos::ui('Tipo JavaScript com a tag <script> dentro: o plugin já envolve o código em <script>. Use o tipo HTML ou tire a tag.');
        }
        if ($t['tipo'] === 'css' && preg_match('/<\s*style/i', $c)) {
            $a[] = CSGS_Trechos::ui('Tipo CSS com a tag <style> dentro: o plugin já envolve o código em <style>. Use o tipo HTML ou tire a tag.');
        }
        if ($t['tipo'] === 'html' && !str_contains($c, '<')) {
            $a[] = CSGS_Trechos::ui('Tipo HTML sem nenhuma tag: se for JavaScript ou CSS puro, escolha o tipo certo.');
        }
        if ($t['local'] === 'head' && preg_match('/<\s*(div|p|span|img|iframe|section|a)\b/i', $c)) {
            $a[] = CSGS_Trechos::ui('Há elemento visível (div, img, iframe...) no <head>: o navegador o move para o body e isso pode afetar o SEO. Use "Início do body" ou "Rodapé".');
        }
        return $a;
    }

    // ================================================================ menu e telas comuns

    public static function menu() {
        $l = add_menu_page(CSGS_Trechos::ui('Trechos'), CSGS_Trechos::ui('Trechos'), 'manage_options', self::PAG_LISTA, [__CLASS__, 'pagina_lista'], 'dashicons-editor-code', 82);
        add_submenu_page(self::PAG_LISTA, CSGS_Trechos::ui('Trechos'), CSGS_Trechos::ui('Todos os trechos'), 'manage_options', self::PAG_LISTA, [__CLASS__, 'pagina_lista']);
        $e = add_submenu_page(self::PAG_LISTA, CSGS_Trechos::ui('Adicionar trecho'), CSGS_Trechos::ui('+ Adicionar trecho'), 'manage_options', self::PAG_EDITAR, [__CLASS__, 'pagina_editar']);
        $f = add_submenu_page(self::PAG_LISTA, CSGS_Trechos::ui('Ferramentas dos trechos'), CSGS_Trechos::ui('Ferramentas'), 'manage_options', self::PAG_FERR, [__CLASS__, 'pagina_ferramentas']);
        add_action('load-' . $l, [__CLASS__, 'carregar_lista']);
        add_action('load-' . $e, [__CLASS__, 'carregar_editar']);
        add_action('load-' . $f, [__CLASS__, 'carregar_ativos']);
    }

    public static function link_plugin($links) {
        array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=' . self::PAG_LISTA)) . CSGS_Trechos::ui('">Trechos</a>'));
        return $links;
    }

    public static function carregar_ativos() {
        $url = plugins_url('assets/', CSGS_TRECHOS_ENTRY);
        wp_enqueue_style('csgs-trechos', $url . 'admin.css', [], CSGS_Trechos::VERSAO);
        wp_enqueue_script('csgs-trechos', $url . 'admin.js', [], CSGS_Trechos::VERSAO, true);
        wp_localize_script('csgs-trechos', 'csgsTrechosStrings', ['confirm' => CSGS_Trechos::ui('Excluir permanentemente %d trecho(s)? (Continuam no histórico.)')]);
    }

    /** Em todo o admin: se a assinatura falhou, os trechos (GTM etc.) estão fora do ar. */
    public static function aviso_global() {
        $pag = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!current_user_can('manage_options') || str_starts_with($pag, 'csgs-trechos')) {
            return;
        }
        [, $sit] = CSGS_Trechos::carregar();
        if ($sit === 'assinatura' || $sit === 'sem-chave') {
            echo CSGS_Trechos::ui('<div class="notice notice-error"><p><strong>Trechos fora do ar</strong> (GTM, verificação do Google etc.): ')
                . ($sit === 'assinatura' ? CSGS_Trechos::ui('a assinatura não confere (alteração fora do painel ou chave trocada).') : CSGS_Trechos::ui('falta a chave no wp-config.'))
                . ' <a href="' . esc_url(admin_url('admin.php?page=' . self::PAG_LISTA)) . CSGS_Trechos::ui('">Abrir Trechos</a></p></div>');
        }
    }

    /** Mensagens, avisos de estado e, se a assinatura falhou, a tela de conferência (retorna false: não mostrar o resto). */
    private static function topo($conferencia = true) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $msg = isset($_GET['csgs-msg']) ? sanitize_key(wp_unslash($_GET['csgs-msg'])) : '';
        if (isset(self::labels_MSGS()[$msg])) {
            echo '<div class="notice notice-' . esc_attr(self::labels_MSGS()[$msg][0]) . ' is-dismissible"><p>' . esc_html(self::labels_MSGS()[$msg][1]) . '</p></div>';
        }
        $av = get_transient('csgs_trechos_avisos_' . get_current_user_id());
        if (is_array($av) && $av) {
            delete_transient('csgs_trechos_avisos_' . get_current_user_id());
            echo CSGS_Trechos::ui('<div class="notice notice-warning"><p><strong>Confira:</strong></p><ul class="csgs-lista">');
            foreach ($av as $a) {
                echo '<li>' . esc_html($a) . '</li>';
            }
            echo '</ul></div>';
        }
        if ($msg === 'importado') {
            self::resumo_importacao();
        }
        if (self::pode() && self::exige_2fa() && !self::guarda()::tem_2fa(get_current_user_id())) {
            $provider = 'WP OpenSentinel';
            printf(CSGS_Trechos::ui('<div class="notice notice-warning"><p>Seu usuário não tem 2FA no %s: o painel é só leitura até você cadastrar (Perfil &gt; 2FA).</p></div>'), esc_html($provider));
        }
        if (!self::pode()) {
            echo CSGS_Trechos::ui('<div class="notice notice-warning"><p>Seu usuário não tem a permissão <code>unfiltered_html</code>: o painel é só leitura.</p></div>');
        } elseif (self::travado()) {
            echo CSGS_Trechos::ui('<div class="notice notice-info"><p>Painel travado por <code>CSGS_TRECHOS_TRAVADO</code> no wp-config: só leitura.</p></div>');
        }
        if (defined('CSGS_TRECHOS_DESLIGADO') && CSGS_TRECHOS_DESLIGADO) {
            echo CSGS_Trechos::ui('<div class="notice notice-warning"><p><code>CSGS_TRECHOS_DESLIGADO</code> está ligado no wp-config: <strong>nenhum trecho vai ao ar</strong>.</p></div>');
        }
        [$itens, $sit] = CSGS_Trechos::carregar();
        if ($sit === 'sem-chave') {
            echo CSGS_Trechos::ui('<div class="notice notice-error"><p>Falta a chave da assinatura no wp-config.php (<code>AUTH_KEY</code> e <code>SECURE_AUTH_SALT</code>, ou <code>CSGS_TRECHOS_CHAVE</code>): <strong>nada vai ao ar</strong>.</p></div>');
        }
        if ($sit === 'assinatura') {
            if (!$conferencia) {
                echo CSGS_Trechos::ui('<div class="notice notice-error"><p><strong>Os trechos guardados não conferem com a assinatura e NÃO estão indo ao ar.</strong> Restaure abaixo uma versão boa (assinada) ou <a href="') . esc_url(admin_url('admin.php?page=' . self::PAG_LISTA)) . CSGS_Trechos::ui('">confira e reassine</a>.</p></div>');
                return true;
            }
            self::tela_assinatura($itens);
            return false;
        }
        return true;
    }

    private static function cabecalho($titulo, $botao = true) {
        echo '<div class="wrap csgs-trechos"><h1 class="wp-heading-inline">' . esc_html($titulo) . '</h1>';
        if ($botao && self::pode_alterar()) {
            echo ' <a href="' . esc_url(admin_url('admin.php?page=' . self::PAG_EDITAR)) . CSGS_Trechos::ui('" class="page-title-action">Adicionar novo</a>');
        }
        echo '<hr class="wp-header-end">';
    }

    // ================================================================ lista

    public static function carregar_lista() {
        self::carregar_ativos();
        add_screen_option('per_page', ['label' => CSGS_Trechos::ui('Trechos por página'), 'default' => 20, 'option' => 'csgs_trechos_por_pagina']);
        require_once __DIR__ . '/class-csgs-trechos-lista.php';
        $tela = get_current_screen();
        add_filter('manage_' . $tela->id . '_columns', static fn() => CSGS_Trechos_Lista::colunas());
        add_filter('default_hidden_columns', static fn($h, $t) => $t->id === $tela->id ? array_merge((array) $h, ['nota']) : $h, 10, 2);
        if (sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
            self::tratar_lista();
        }
    }

    /** Ações da lista (linha ou em massa), num único formulário POST para a própria página. */
    private static function tratar_lista() {
        // Volta para a mesma vista (aba, busca, filtro, ordem e página) depois da ação.
        $extra = array_filter([
            'aba' => sanitize_key((string) self::post('aba')), 's' => sanitize_text_field((string) self::post('s')),
            'local' => sanitize_key((string) self::post('local_filtro')), 'orderby' => sanitize_key((string) self::post('orderby')),
            'order' => sanitize_key((string) self::post('order')), 'paged' => absint(self::post('paged_atual')) ?: '',
        ], static fn($v) => $v !== '' && $v !== 'todos');
        self::exigir('lista', self::PAG_LISTA, '_csgs_nonce', $extra); // nome próprio: o WP_List_Table põe outro _wpnonce no form
        $permitidas = ['ativar', 'desativar', 'testar', 'lixeira', 'restaurar', 'excluir', 'duplicar', 'exportar'];
        $itens = self::itens_para_alterar();
        if (self::post('linha') !== '') {
            $partes = explode('|', sanitize_text_field((string) self::post('linha')), 3);
            [$acao, $id, $vi] = array_pad($partes, 3, '');
            if (!isset($itens[$id])) {
                self::voltar(self::PAG_LISTA, 'naoachado', $extra);
            }
            if (!hash_equals(self::versao_item($itens[$id]), $vi)) {
                self::voltar(self::PAG_LISTA, 'mudou', $extra);
            }
            $ids = [$id];
        } else {
            $onde = self::post('aplicar_massa') === 'bottom' ? 'bottom' : 'top';
            $acao = sanitize_key((string) self::post('massa_' . $onde));
            $ids = array_values(array_filter(array_map('sanitize_key', (array) self::post('ids', [])), static fn($i) => isset($itens[$i])));
            if (!$acao || !$ids) {
                self::voltar(self::PAG_LISTA, 'nada', $extra);
            }
            if ($acao !== 'exportar' && !hash_equals(self::versao_global(), sanitize_text_field((string) self::post('versao')))) {
                self::voltar(self::PAG_LISTA, 'mudou', $extra);
            }
        }
        if (!in_array($acao, $permitidas, true)) {
            self::voltar(self::PAG_LISTA, 'nada', $extra);
        }
        if ($acao === 'exportar') {
            self::enviar_exportacao(array_intersect_key($itens, array_flip($ids)));
        }
        $agora = gmdate('c');
        $quem = wp_get_current_user()->user_login;
        $nomes = [];
        foreach ($ids as $id) {
            $t = $itens[$id];
            $nomes[] = $t['titulo'];
            if ($acao === 'excluir') {
                if (!empty($t['lixeira'])) {   // excluir de vez só o que já está na lixeira
                    unset($itens[$id]);
                }
                continue;
            }
            if ($acao === 'duplicar') {
                $t['titulo'] = mb_substr($t['titulo'] . CSGS_Trechos::ui(' (cópia)'), 0, 120);
                $t['status'] = 'inativo';
                $t['lixeira'] = 0;
                $t['criado'] = $t['alterado'] = $agora;
                $t['autor'] = $quem;
                $itens[self::novo_id()] = $t;
                break;   // duplica um por vez
            }
            if ($acao === 'lixeira') {
                $t['lixeira'] = time();
            } elseif ($acao === 'restaurar') {
                $t['lixeira'] = 0;
                $t['status'] = 'inativo';
            } elseif (empty($t['lixeira'])) {
                $t['status'] = ['ativar' => 'ativo', 'desativar' => 'inativo', 'testar' => 'teste'][$acao];
            }
            $t['alterado'] = $agora;
            $t['autor'] = $quem;
            $itens[$id] = $t;
        }
        if (!self::cabe($itens)) {
            self::voltar(self::PAG_LISTA, 'limite', $extra);
        }
        self::gravar($itens, CSGS_Trechos::ui($acao) . ': ' . implode(', ', array_slice($nomes, 0, 5)) . (count($nomes) > 5 ? '…' : ''));
        self::voltar(self::PAG_LISTA, $acao, $extra);
    }

    public static function pagina_lista() {
        if (!current_user_can('manage_options')) {
            wp_die(CSGS_Trechos::ui('Sem permissão.'), 403);
        }
        self::cabecalho(CSGS_Trechos::ui('Trechos'));
        if (!self::topo()) {
            echo '</div>';
            return;
        }
        [$itens] = CSGS_Trechos::carregar();
        $tabela = new CSGS_Trechos_Lista($itens, self::pode_alterar());
        $tabela->prepare_items();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- só leitura da vista atual
        $aba = isset($_GET['aba']) ? sanitize_key(wp_unslash($_GET['aba'])) : '';
        $vista = ['s' => isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '', 'local_filtro' => isset($_GET['local']) ? sanitize_key(wp_unslash($_GET['local'])) : '',
            'orderby' => isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : '', 'order' => isset($_GET['order']) ? sanitize_key(wp_unslash($_GET['order'])) : '',
            'paged_atual' => isset($_GET['paged']) ? (string) absint($_GET['paged']) : ''];
        // phpcs:enable
        $tabela->views();
        echo '<form id="csgs-filtros" method="get"><input type="hidden" name="page" value="' . esc_attr(self::PAG_LISTA) . '">';
        if ($aba) {
            echo '<input type="hidden" name="aba" value="' . esc_attr($aba) . '">';
        }
        $tabela->search_box(CSGS_Trechos::ui('Buscar trechos'), 'csgs-busca');
        echo '</form>';
        echo '<form id="csgs-lista" method="post" action="' . esc_url(admin_url('admin.php?page=' . self::PAG_LISTA)) . '">';
        wp_nonce_field('csgs_trechos_lista', '_csgs_nonce');
        echo '<input type="hidden" name="versao" value="' . esc_attr(self::versao_global()) . '"><input type="hidden" name="aba" value="' . esc_attr($aba) . '">';
        foreach ($vista as $k => $v) {
            echo '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr($v) . '">';
        }
        if (self::pode_alterar() && self::campo_2fa() !== '') {
            echo CSGS_Trechos::ui('<p class="csgs-barra-2fa"><label>Para alterar, informe o ') . self::campo_2fa() . CSGS_Trechos::ui('<span class="csgs-mini">(um código certo libera por 10 minutos)</span></label></p>'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML fixo
        }
        $tabela->display();
        echo '</form>';
        echo CSGS_Trechos::ui('<p class="csgs-mini">Menor prioridade sai primeiro. "Em teste": só administradores logados veem (bom para conferir antes de publicar). ')
            . esc_html(self::cache_notice()) . CSGS_Trechos::ui(' Apenas HTML, CSS e JavaScript.</p></div>');
    }

    // ================================================================ editor

    public static function carregar_editar() {
        self::carregar_ativos();
        if (!empty($_GET['id'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            add_filter('admin_title', static fn($t) => str_replace(CSGS_Trechos::ui('Adicionar trecho'), CSGS_Trechos::ui('Editar trecho'), (string) $t));
        }
        $cfg = [];
        foreach (['html' => 'text/html', 'css' => 'text/css', 'js' => 'application/javascript'] as $k => $mime) {
            $c = wp_enqueue_code_editor(['type' => $mime, 'codemirror' => ['lineWrapping' => true, 'indentUnit' => 2, 'tabSize' => 2]]);
            if ($c !== false) {
                $cfg[$k] = $c;
            }
        }
        if ($cfg) {
            wp_add_inline_script('csgs-trechos', 'window.csgsTrechosEditor=' . wp_json_encode($cfg) . ';', 'before');
        }
    }

    public static function pagina_editar() {
        if (!current_user_can('manage_options')) {
            wp_die(CSGS_Trechos::ui('Sem permissão.'), 403);
        }
        [$itens] = CSGS_Trechos::carregar();
        $id = isset($_GET['id']) ? sanitize_key(wp_unslash($_GET['id'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $t = $id !== '' ? ($itens[$id] ?? null) : null;
        self::cabecalho($t ? CSGS_Trechos::ui('Editar trecho') : CSGS_Trechos::ui('Adicionar trecho'), (bool) $t);
        if (!self::topo()) {
            echo '</div>';
            return;
        }
        if ($id !== '' && !$t) {
            echo CSGS_Trechos::ui('<div class="notice notice-error"><p>Trecho não encontrado.</p></div></div>');
            return;
        }
        if ($t && !empty($t['lixeira'])) {
            echo CSGS_Trechos::ui('<div class="notice notice-warning"><p>Este trecho está na lixeira. Restaure pela lista para editar.</p></div></div>');
            return;
        }
        $pode = self::pode_alterar();
        $t = $t ?: ['titulo' => '', 'tipo' => 'html', 'local' => 'head', 'codigo' => '', 'status' => 'inativo', 'sem_admin' => 0,
            'prioridade' => 10, 'onde' => 'todos', 'enderecos' => [], 'paginas' => [], 'nota' => ''];
        // Rascunho guardado quando o 2FA falhou ao salvar: nada do que foi digitado se perde.
        $ras = get_transient('csgs_trechos_rascunho_' . get_current_user_id());
        if (is_array($ras) && ($ras['id'] ?? '') === $id) {
            delete_transient('csgs_trechos_rascunho_' . get_current_user_id());
            foreach (['titulo', 'tipo', 'local', 'codigo', 'status', 'prioridade', 'onde', 'nota', 'sem_admin', 'paginas'] as $k) {
                if (isset($ras[$k])) {
                    $t[$k] = $ras[$k];
                }
            }
            $t['enderecos'] = preg_split('/\R/', (string) ($ras['enderecos'] ?? ''));
            echo CSGS_Trechos::ui('<div class="notice notice-info"><p>O que você digitou foi recuperado. Informe o código 2FA e salve de novo.</p></div>');
        }
        $grupos = [];
        foreach (CSGS_Trechos::labels_LOCAIS() as $k => [$rot, $grupo]) {
            $grupos[$grupo][$k] = $rot;
        }
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="csgs-editor" class="csgs-editor">
            <input type="hidden" name="action" value="csgs_trechos_salvar">
            <input type="hidden" name="id" value="<?php echo esc_attr($id); ?>">
            <input type="hidden" name="vi" value="<?php echo esc_attr($id ? self::versao_item($itens[$id]) : ''); ?>">
            <?php wp_nonce_field('csgs_trechos_salvar'); ?>
            <div class="csgs-editor-topo">
<?php echo CSGS_Trechos::ui('                <input type="text" name="titulo" id="csgs-titulo" class="csgs-titulo" maxlength="120" required placeholder="Nome do trecho (ex.: Google Tag Manager - head)" value="'); ?><?php echo esc_attr($t['titulo']); ?>" <?php disabled(!$pode); ?>>
                <fieldset class="csgs-status" <?php disabled(!$pode); ?>><legend class="screen-reader-text">Status</legend>
                    <?php foreach (CSGS_Trechos::labels_STATUS() as $k => $r) : ?>
                        <label class="csgs-status-<?php echo esc_attr($k); ?>"><input type="radio" name="status" value="<?php echo esc_attr($k); ?>" <?php checked($t['status'], $k); ?>> <?php echo esc_html($r); ?></label>
                    <?php endforeach; ?>
                </fieldset>
                <?php if ($pode) : ?><span class="csgs-salvar"><?php echo self::campo_2fa(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML fixo ?><button class="button button-primary button-large"><?php echo $id ? CSGS_Trechos::ui('Atualizar') : CSGS_Trechos::ui('Salvar trecho'); ?></button></span><?php endif; ?>
            </div>

            <div class="csgs-cartao">
<?php echo CSGS_Trechos::ui('                <h2>Código</h2>'); ?>
                <fieldset class="csgs-tipos" <?php disabled(!$pode); ?><?php echo CSGS_Trechos::ui('><legend>Tipo do código</legend>'); ?>
                    <?php foreach (['html' => CSGS_Trechos::ui('HTML: tags como &lt;script&gt;, &lt;meta&gt;, &lt;link&gt;, &lt;noscript&gt;'), 'css' => CSGS_Trechos::ui('CSS: só as regras (o plugin põe o &lt;style&gt;)'), 'js' => CSGS_Trechos::ui('JavaScript: só o código (o plugin põe o &lt;script&gt;)')] as $k => $r) : ?>
                        <label class="csgs-tipo-cartao"><input type="radio" name="tipo" value="<?php echo esc_attr($k); ?>" <?php checked($t['tipo'], $k); ?>>
                            <strong><?php echo esc_html(CSGS_Trechos::TIPOS[$k]); ?></strong><span><?php echo wp_kses($r, []); ?></span></label>
                    <?php endforeach; ?>
                </fieldset>
<?php echo CSGS_Trechos::ui('                <label class="screen-reader-text" for="csgs-codigo">Código</label>'); ?>
                <textarea id="csgs-codigo" name="codigo" spellcheck="false" required <?php disabled(!$pode); ?>><?php echo esc_textarea($t['codigo']); ?></textarea>
<?php echo CSGS_Trechos::ui('                <p class="csgs-mini">Até 64 KB. PHP nunca é executado (sai como texto). Atalho: Ctrl+S salva.</p>'); ?>
            </div>

            <div class="csgs-colunas">
                <div class="csgs-cartao">
<?php echo CSGS_Trechos::ui('                    <h2>Inserção</h2>'); ?>
<?php echo CSGS_Trechos::ui('                    <p><label for="csgs-local"><strong>Local</strong></label><br>'); ?>
                        <select id="csgs-local" name="local" <?php disabled(!$pode); ?>>
                            <?php foreach ($grupos as $g => $ops) : ?>
                                <optgroup label="<?php echo esc_attr($g); ?>">
                                    <?php foreach ($ops as $k => $r) : ?><option value="<?php echo esc_attr($k); ?>" <?php selected($t['local'], $k); ?>><?php echo esc_html($r); ?></option><?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select></p>
<?php echo CSGS_Trechos::ui('                    <p class="csgs-mini">GTM: o script vai no Cabeçalho e o &lt;noscript&gt; no Início do body. Meta de verificação: Cabeçalho. "Antes/Depois do conteúdo": só no post ou página aberta.</p>'); ?>
<?php echo CSGS_Trechos::ui('                    <p><label for="csgs-prioridade"><strong>Prioridade</strong></label><br>'); ?>
                        <input type="number" id="csgs-prioridade" name="prioridade" min="1" max="999" value="<?php echo (int) $t['prioridade']; ?>" <?php disabled(!$pode); ?>>
<?php echo CSGS_Trechos::ui('                        <span class="csgs-mini">menor sai primeiro</span></p>'); ?>
                    <p><label><input type="checkbox" name="sem_admin" value="1" <?php checked(!empty($t['sem_admin'])); ?> <?php disabled(!$pode); ?><?php echo CSGS_Trechos::ui('> Não carregar para administradores logados</label>'); ?>
<?php echo CSGS_Trechos::ui('                        <br><span class="csgs-mini">Evita contar as suas visitas no Analytics.</span></p>'); ?>
                </div>
                <div class="csgs-cartao">
<?php echo CSGS_Trechos::ui('                    <h2>Onde mostrar</h2>'); ?>
                    <p><select id="csgs-onde" name="onde" <?php disabled(!$pode); ?>>
                        <?php foreach (CSGS_Trechos::labels_ONDE() as $k => $r) : ?><option value="<?php echo esc_attr($k); ?>" <?php selected($t['onde'], $k); ?>><?php echo esc_html($r); ?></option><?php endforeach; ?>
                    </select></p>
<?php echo CSGS_Trechos::ui('                    <p id="csgs-enderecos-linha"><label for="csgs-enderecos"><strong>Endereços</strong> <span class="csgs-mini">(até 100, um por linha: /contato/ ou o endereço completo; termine com * para incluir as subpáginas, ex.: /blog/*)</span></label>'); ?>
                        <textarea id="csgs-enderecos" name="enderecos" rows="5" class="large-text code" <?php disabled(!$pode); ?>><?php echo esc_textarea(implode("\n", (array) $t['enderecos'])); ?></textarea></p>
                    <fieldset class="csgs-paginas" <?php disabled(!$pode); ?><?php echo CSGS_Trechos::ui('><legend><strong>Tipos de página</strong> <span class="csgs-mini">(até 30, nenhum marcado = todos; vale junto com a regra de endereço acima)</span></legend>'); ?>
                        <?php
                        $tipos_pag = CSGS_Trechos::labels_PAGINAS() + self::tipos_personalizados();
                        foreach ((array) ($t['paginas'] ?? []) as $p) {   // tipo que não existe mais (ou veio de outro site) continua visível
                            if (!isset($tipos_pag[$p])) {
                                $tipos_pag[$p] = $p . CSGS_Trechos::ui(' (não existe neste site)');
                            }
                        }
                        foreach ($tipos_pag as $k => $r) : ?>
                            <label><input type="checkbox" name="paginas[]" value="<?php echo esc_attr($k); ?>" <?php checked(in_array($k, (array) ($t['paginas'] ?? []), true)); ?>> <?php echo esc_html($r); ?></label>
                        <?php endforeach; ?>
                    </fieldset>
<?php echo CSGS_Trechos::ui('                    <p class="csgs-mini">As duas regras funcionam com o cache de página (são pela página, não pelo visitante). Regra por aparelho, país ou visitante logado não funciona com cache: use os acionadores do Google Tag Manager.</p>'); ?>
                </div>
            </div>

            <div class="csgs-cartao">
<?php echo CSGS_Trechos::ui('                <h2><label for="csgs-nota">Nota</label></h2>'); ?>
<?php echo CSGS_Trechos::ui('                <textarea id="csgs-nota" name="nota" rows="2" class="large-text" maxlength="500" placeholder="Para que serve, quem pediu, de onde veio o código..." '); ?><?php disabled(!$pode); ?>><?php echo esc_textarea($t['nota']); ?></textarea>
                <?php if ($id) : ?>
<?php echo CSGS_Trechos::ui('                    <p class="csgs-mini">Criado em '); ?><?php echo esc_html(self::data($itens[$id]['criado'])); ?><?php echo CSGS_Trechos::ui(' · atualizado em '); ?><?php echo esc_html(self::data($itens[$id]['alterado'])); ?><?php echo CSGS_Trechos::ui(' por '); ?><?php echo esc_html($itens[$id]['autor']); ?> · ID <code><?php echo esc_html($id); ?></code></p>
                <?php endif; ?>
            </div>
            <?php if ($pode) : ?><p><button class="button button-primary button-large"><?php echo $id ? CSGS_Trechos::ui('Atualizar') : CSGS_Trechos::ui('Salvar trecho'); ?></button>
                <a class="button button-large" href="<?php echo esc_url(admin_url('admin.php?page=' . self::PAG_LISTA)); ?><?php echo CSGS_Trechos::ui('">Voltar à lista</a></p>'); ?><?php endif; ?>
        </form>
        <?php
        if ($id) {
            self::versoes_do_item($id, $itens[$id], $pode);
        }
        echo '</div>';
    }

    private static function data($iso) {
        $t = $iso ? (is_int($iso) ? $iso : strtotime((string) $iso)) : false;
        return $t ? wp_date('d/m/Y H:i', $t) : '-';
    }

    /** Versões anteriores deste trecho, tiradas do histórico assinado (como as "revisões" do WPCode Pro). */
    private static function versoes_do_item($id, array $atual, $pode) {
        $vistas = [self::versao_conteudo($atual) => true];
        $linhas = [];
        foreach (self::historico() as $h) {
            $t = $h['itens'][$id] ?? null;
            if (!is_array($t) || !self::hist_ok($h)) {
                continue;
            }
            $v = self::versao_conteudo($t);
            if (isset($vistas[$v])) {
                continue;
            }
            $vistas[$v] = true;
            $linhas[] = [$h, $t];
            if (count($linhas) >= 10) {
                break;
            }
        }
        echo CSGS_Trechos::ui('<div class="csgs-cartao"><h2>Versões anteriores</h2>');
        if (!$linhas) {
            echo CSGS_Trechos::ui('<p class="csgs-mini">Nenhuma versão anterior diferente da atual no histórico (últimas ') . (int) self::MAX_HISTORICO . CSGS_Trechos::ui(' alterações).</p></div>');
            return;
        }
        echo CSGS_Trechos::ui('<table class="widefat striped"><thead><tr><th>Versão de</th><th>Quem</th><th>Como era</th><th></th></tr></thead><tbody>');
        foreach ($linhas as [$h, $t]) {
            echo '<tr><td>' . esc_html(self::data((int) $h['quando'])) . '</td><td>' . esc_html((string) $h['quem']) . '<br><span class="csgs-mini">' . esc_html((string) $h['motivo']) . '</span></td>';
            echo '<td><details><summary>' . esc_html(CSGS_Trechos::labels_STATUS()[$t['status'] ?? 'inativo'] ?? '?') . ' · ' . esc_html(CSGS_Trechos::labels_LOCAIS()[$t['local'] ?? ''][0] ?? '?') . ' · ' . esc_html(CSGS_Trechos::TIPOS[$t['tipo'] ?? ''] ?? '?') . '</summary><pre class="csgs-codigo">' . esc_html((string) ($t['codigo'] ?? '')) . '</pre></details></td><td>';
            if ($pode) {
                self::form_post('restaurar_item', ['h' => (string) $h['mac'], 'id' => $id, 'vi' => self::versao_item($atual)], CSGS_Trechos::ui('Restaurar esta versão'), 'button', CSGS_Trechos::ui('Voltar este trecho para esta versão?'));
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private static function versao_conteudo(array $t) {
        return hash('sha256', (string) CSGS_Trechos::json(array_diff_key($t, ['alterado' => 1, 'autor' => 1, 'criado' => 1])));
    }

    private static function form_post($acao, array $campos, $botao, $classe = 'button', $confirmar = '', $multipart = false) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="csgs-inline"' . ($multipart ? ' enctype="multipart/form-data"' : '') . '>';
        echo '<input type="hidden" name="action" value="csgs_trechos_' . esc_attr($acao) . '">';
        wp_nonce_field('csgs_trechos_' . $acao);
        foreach ($campos as $k => $v) {
            echo '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr($v) . '">';
        }
        if ($acao !== 'exportar') {
            echo self::campo_2fa(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML fixo
        }
        echo '<button class="' . esc_attr($classe) . '"' . ($confirmar ? ' data-confirmar="' . esc_attr($confirmar) . '"' : '') . '>' . esc_html($botao) . '</button></form> ';
    }

    public static function acao_salvar() {
        $id = sanitize_key((string) self::post('id'));
        $ras = ['id' => $id];
        foreach (['titulo', 'tipo', 'local', 'codigo', 'status', 'prioridade', 'onde', 'enderecos', 'nota', 'sem_admin', 'paginas'] as $k) {
            $v = self::post($k, $k === 'paginas' ? [] : '');
            $ras[$k] = $k === 'paginas' ? self::paginas_de($v) : (is_string($v) ? $v : '');
        }
        self::exigir('salvar', self::PAG_EDITAR, '_wpnonce', $id ? ['id' => $id] : [], isset($ras['paginas']) ? $ras : null);
        $itens = self::itens_para_alterar();
        $novo = $id === '';
        if (!$novo) {
            if (!isset($itens[$id])) {
                self::voltar(self::PAG_EDITAR, 'naoachado');
            }
            if (!hash_equals(self::versao_item($itens[$id]), sanitize_text_field((string) self::post('vi')))) {
                self::voltar(self::PAG_EDITAR, 'mudou', ['id' => $id]);
            }
        }
        $dados = [];
        foreach (['titulo', 'tipo', 'local', 'codigo', 'status', 'prioridade', 'onde', 'enderecos', 'nota', 'sem_admin', 'paginas'] as $k) {
            $dados[$k] = self::post($k, $k === 'paginas' ? [] : '');
        }
        $dados['alterado'] = gmdate('c');
        $dados['autor'] = wp_get_current_user()->user_login;
        [$item, $erro] = self::item_de($dados, $novo ? [] : $itens[$id]);
        $ret = $novo ? [] : ['id' => $id];
        if (!$item) {
            self::voltar(self::PAG_EDITAR, $erro, $ret);
        }
        $id = $novo ? self::novo_id() : $id;
        $itens[$id] = $item;
        if (!self::cabe($itens)) {
            self::voltar(self::PAG_EDITAR, count($itens) > CSGS_Trechos::MAX_TRECHOS ? 'limite' : 'grande', $ret);
        }
        self::gravar($itens, ($novo ? CSGS_Trechos::ui('criar "') : CSGS_Trechos::ui('salvar "')) . $item['titulo'] . '"');
        $av = self::avisos_codigo($item);
        if ($av) {
            set_transient('csgs_trechos_avisos_' . get_current_user_id(), $av, 10 * MINUTE_IN_SECONDS);
        }
        self::voltar(self::PAG_EDITAR, $novo ? 'criado' : 'salvo', ['id' => $id]);
    }

    public static function acao_restaurar_item() {
        $id = sanitize_key((string) self::post('id'));
        self::exigir('restaurar_item', self::PAG_EDITAR, '_wpnonce', ['id' => $id]);
        $itens = self::itens_para_alterar();
        $h = self::achar_hist(sanitize_text_field((string) self::post('h')));
        if (!$h || !isset($itens[$id]) || !is_array($h['itens'][$id] ?? null)) {
            self::voltar(self::PAG_EDITAR, 'naoachado', ['id' => $id]);
        }
        if (!hash_equals(self::versao_item($itens[$id]), sanitize_text_field((string) self::post('vi')))) {
            self::voltar(self::PAG_EDITAR, 'mudou', ['id' => $id]);
        }
        if (!self::hist_ok($h)) {
            self::voltar(self::PAG_EDITAR, 'histruim', ['id' => $id]);
        }
        $velho = $h['itens'][$id];
        $velho['alterado'] = gmdate('c');
        $velho['autor'] = wp_get_current_user()->user_login;
        $velho['lixeira'] = 0;
        [$item] = self::item_de($velho, $itens[$id]);
        if (!$item) {
            self::voltar(self::PAG_EDITAR, 'invalido', ['id' => $id]);
        }
        $itens[$id] = $item;
        if (!self::cabe($itens)) {
            self::voltar(self::PAG_EDITAR, 'grande', ['id' => $id]);
        }
        self::gravar($itens, CSGS_Trechos::ui('restaurar versão de "') . $item['titulo'] . CSGS_Trechos::ui('" de ') . self::data((int) $h['quando']));
        self::voltar(self::PAG_EDITAR, 'versao', ['id' => $id]);
    }

    // ================================================================ ferramentas

    public static function pagina_ferramentas() {
        if (!current_user_can('manage_options')) {
            wp_die(CSGS_Trechos::ui('Sem permissão.'), 403);
        }
        self::cabecalho(CSGS_Trechos::ui('Ferramentas dos trechos'), false);
        $abas = ['importar' => CSGS_Trechos::ui('Importar'), 'exportar' => CSGS_Trechos::ui('Exportar'), 'wpcode' => CSGS_Trechos::ui('Importar do WPCode'), 'historico' => CSGS_Trechos::ui('Histórico'), 'estado' => CSGS_Trechos::ui('Estado')];
        $aba = isset($_GET['aba']) ? sanitize_key(wp_unslash($_GET['aba'])) : 'importar'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $aba = isset($abas[$aba]) ? $aba : 'importar';
        // Com a assinatura quebrada, histórico e estado continuam acessíveis (é por eles que se volta a uma versão boa).
        if (!self::topo(in_array($aba, ['historico', 'estado'], true) ? false : true)) {
            echo '</div>';
            return;
        }
        echo '<nav class="nav-tab-wrapper">';
        foreach ($abas as $k => $r) {
            echo '<a class="nav-tab' . ($k === $aba ? ' nav-tab-active' : '') . '" href="' . esc_url(admin_url('admin.php?page=' . self::PAG_FERR . '&aba=' . $k)) . '">' . esc_html($r) . '</a>';
        }
        echo '</nav>';
        $pode = self::pode_alterar();
        [$itens] = CSGS_Trechos::carregar();
        echo '<div class="csgs-cartao">';
        switch ($aba) {
            case 'exportar':
                echo CSGS_Trechos::ui('<h2>Exportar trechos</h2><p>Baixa um arquivo .json com os trechos (sem a lixeira), para guardar como backup ou levar para outro site. Para exportar só alguns, marque na lista e use "Exportar" nas ações em massa.</p>');
                if (self::pode()) {
                    self::form_post('exportar', [], CSGS_Trechos::ui('Exportar todos os trechos'), 'button button-primary');
                }
                echo CSGS_Trechos::ui('<p class="csgs-mini">O arquivo contém o código dos trechos (IDs do GTM e afins). Não contém senha nem chave.</p>');
                break;
            case 'importar':
                echo CSGS_Trechos::ui('<h2>Importar arquivo</h2><p>Aceita arquivo .json exportado pelo <strong>WP OpenSnippets</strong> ou pelo <strong>WPCode</strong> (Ferramentas &gt; Exportar). Só HTML, CSS e JavaScript; PHP nunca é importado. Tudo entra <strong>inativo</strong> e repetidos são pulados.</p>');
                if ($pode) {
                    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" enctype="multipart/form-data">';
                    echo '<input type="hidden" name="action" value="csgs_trechos_importar_arquivo">';
                    wp_nonce_field('csgs_trechos_importar_arquivo');
                    echo '<input type="file" name="arquivo" accept=".json,application/json" required> ' . self::campo_2fa() . CSGS_Trechos::ui('<button class="button button-primary">Importar</button></form>'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML fixo
                }
                break;
            case 'wpcode':
                self::aba_wpcode($pode);
                break;
            case 'historico':
                self::aba_historico($pode);
                break;
            default:
                self::aba_estado($itens);
        }
        echo '</div></div>';
    }

    private static function aba_estado(array $itens) {
        [, $sit] = CSGS_Trechos::carregar();
        $validos = array_filter($itens, static fn($t) => is_array($t) && is_string($t['status'] ?? null));
        $cont = array_count_values(array_map(static fn($t) => empty($t['lixeira']) ? $t['status'] : 'lixeira', $validos));
        $linhas = [
            CSGS_Trechos::ui('Versão do plugin') => CSGS_Trechos::VERSAO,
            CSGS_Trechos::ui('Assinatura') => ['ok' => CSGS_Trechos::ui('válida'), 'vazio' => CSGS_Trechos::ui('nenhum trecho ainda'), 'sem-chave' => CSGS_Trechos::ui('SEM CHAVE: nada vai ao ar'), 'assinatura' => CSGS_Trechos::ui('NÃO CONFERE: nada vai ao ar')][$sit] ?? $sit,
            CSGS_Trechos::ui('Chave da assinatura') => defined('CSGS_TRECHOS_CHAVE') && is_string(CSGS_TRECHOS_CHAVE) && strlen(CSGS_TRECHOS_CHAVE) >= 32 ? CSGS_Trechos::ui('CSGS_TRECHOS_CHAVE (própria)') : CSGS_Trechos::ui('AUTH_KEY + SECURE_AUTH_SALT do wp-config'),
            CSGS_Trechos::ui('Trechos') => sprintf(CSGS_Trechos::ui('%d ativos, %d em teste, %d inativos, %d na lixeira (limite %d)'), $cont['ativo'] ?? 0, $cont['teste'] ?? 0, $cont['inativo'] ?? 0, $cont['lixeira'] ?? 0, CSGS_Trechos::MAX_TRECHOS),
            CSGS_Trechos::ui('Espaço usado') => size_format(self::bytes($validos)) . CSGS_Trechos::ui(' de código, de ') . size_format(CSGS_Trechos::MAX_TOTAL),
            CSGS_Trechos::ui('Confirmação 2FA') => self::exige_2fa() ? CSGS_Trechos::ui('exigida em toda alteração') : CSGS_Trechos::ui('Sem autenticação adicional no painel'),
            CSGS_Trechos::ui('Painel travado (CSGS_TRECHOS_TRAVADO)') => self::travado() ? CSGS_Trechos::ui('sim') : CSGS_Trechos::ui('não'),
            CSGS_Trechos::ui('Tudo desligado (CSGS_TRECHOS_DESLIGADO)') => defined('CSGS_TRECHOS_DESLIGADO') && CSGS_TRECHOS_DESLIGADO ? CSGS_Trechos::ui('SIM') : CSGS_Trechos::ui('não'),
            CSGS_Trechos::ui('Cache de página') => self::cache_notice(),
            'WPCode' => class_exists('WPCode', false) || defined('WPCODE_VERSION') ? CSGS_Trechos::ui('ATIVO (cuidado com trechos duplicados)') : CSGS_Trechos::ui('desativado'),
            CSGS_Trechos::ui('Alterações no histórico') => count(self::historico()) . CSGS_Trechos::ui(' (guarda as últimas ') . self::MAX_HISTORICO . ')',
        ];
        echo CSGS_Trechos::ui('<h2>Estado</h2><table class="widefat striped"><tbody>');
        foreach ($linhas as $k => $v) {
            echo '<tr><th>' . esc_html($k) . '</th><td>' . esc_html($v) . '</td></tr>';
        }
        echo CSGS_Trechos::ui('</tbody></table><p class="csgs-mini">Sem conta, sem biblioteca remota, sem telemetria: o plugin não faz nenhuma chamada para fora do servidor.</p>');
    }

    private static function aba_historico($pode) {
        [, $sit] = CSGS_Trechos::carregar();
        $hist = self::historico();
        echo CSGS_Trechos::ui('<h2>Histórico (últimas ') . (int) self::MAX_HISTORICO . CSGS_Trechos::ui(' alterações)</h2><p class="csgs-mini">Cada linha mostra como ficou o conjunto inteiro DEPOIS daquela alteração; a primeira é a versão atual. Restaurar volta tudo àquele ponto (e vira uma nova linha). Linha "não confere" foi alterada fora do painel e não pode ser restaurada.</p>');
        if (!$hist) {
            echo CSGS_Trechos::ui('<p>Sem alterações registradas.</p>');
            return;
        }
        echo CSGS_Trechos::ui('<table class="widefat striped"><thead><tr><th>Quando</th><th>Quem</th><th>Alteração</th><th>Como ficou</th><th></th></tr></thead><tbody>');
        foreach ($hist as $n => $h) {
            $its = array_filter(is_array($h['itens'] ?? null) ? $h['itens'] : [], 'is_array');
            echo '<tr><td>' . esc_html(self::data((int) ($h['quando'] ?? 0))) . '</td><td>' . esc_html((string) ($h['quem'] ?? '')) . '</td><td>' . esc_html((string) ($h['motivo'] ?? '')) . '</td><td><details><summary>'
                . count($its) . CSGS_Trechos::ui(' trecho(s), ') . count(array_filter($its, static fn($x) => ($x['status'] ?? '') === 'ativo' && empty($x['lixeira']))) . CSGS_Trechos::ui(' ativo(s)') . '</summary>';
            foreach ($its as $x) {
                echo '<p class="csgs-mini"><strong>' . esc_html((string) ($x['titulo'] ?? '')) . '</strong> (' . esc_html(CSGS_Trechos::labels_STATUS()[(string) ($x['status'] ?? '')] ?? '?') . (empty($x['lixeira']) ? '' : CSGS_Trechos::ui(', lixeira')) . ')</p><pre class="csgs-codigo">' . esc_html((string) ($x['codigo'] ?? '')) . '</pre>';
            }
            echo '</details></td><td>';
            if (!self::hist_ok($h)) {
                echo CSGS_Trechos::ui('<span class="csgs-alerta">não confere</span>');
            } elseif ($n === 0 && $sit === 'ok') {
                echo CSGS_Trechos::ui('<em>versão atual</em>');
            } elseif ($pode) {
                self::form_post('restaurar', ['h' => (string) $h['mac'], 'versao' => self::versao_global()], $n === 0 ? CSGS_Trechos::ui('Voltar a esta versão') : CSGS_Trechos::ui('Restaurar'), $n === 0 ? 'button button-primary' : 'button', CSGS_Trechos::ui('Voltar TODOS os trechos para como estavam nesta linha? Confira o código.'));
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }

    public static function acao_restaurar() {
        self::exigir('restaurar', self::PAG_FERR, '_wpnonce', ['aba' => 'historico']);
        // Sem itens_para_alterar(): voltar a uma versão assinada é justamente a saída quando o atual foi adulterado.
        if (!hash_equals(self::versao_global(), sanitize_text_field((string) self::post('versao')))) {
            self::voltar(self::PAG_FERR, 'mudou', ['aba' => 'historico']);
        }
        $h = self::achar_hist(sanitize_text_field((string) self::post('h')));
        if (!$h || !is_array($h['itens'] ?? null)) {
            self::voltar(self::PAG_FERR, 'naoachado', ['aba' => 'historico']);
        }
        if (!self::hist_ok($h)) {
            self::voltar(self::PAG_FERR, 'histruim', ['aba' => 'historico']);
        }
        self::gravar(self::limpar_itens($h['itens']), CSGS_Trechos::ui('restaurar a versão de ') . self::data((int) $h['quando']));
        self::voltar(self::PAG_FERR, 'historico', ['aba' => 'historico']);
    }

    // ---------------- exportar / importar

    private static function enviar_exportacao(array $itens) {
        $lista = [];
        foreach ($itens as $t) {
            if (!empty($t['lixeira'])) {
                continue;
            }
            $lista[] = array_intersect_key($t, array_flip(['titulo', 'tipo', 'local', 'codigo', 'status', 'sem_admin', 'prioridade', 'onde', 'enderecos', 'paginas', 'nota']));
        }
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename=csgs-trechos-' . wp_date('Y-m-d') . '.json');
        header('X-Content-Type-Options: nosniff');
        echo wp_json_encode(['formato' => 'csgs-trechos', 'versao' => 2, 'exportado' => gmdate('c'), 'trechos' => $lista], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function acao_exportar() {
        if (!self::pode()) {
            wp_die(CSGS_Trechos::ui('Sem permissão.'), 403);
        }
        check_admin_referer('csgs_trechos_exportar');
        [$itens, $sit] = CSGS_Trechos::carregar();
        if ($sit === 'assinatura') {
            wp_die(CSGS_Trechos::ui('Assinatura inválida: confira os trechos no painel antes de exportar.'), 409);
        }
        self::enviar_exportacao($itens);
    }

    /** Mapas do WPCode para os nossos tipos e locais. */
    const WPC_TIPOS = ['html' => 'html', 'text' => 'html', 'css' => 'css', 'js' => 'js'];
    const WPC_LOCAIS = ['site_wide_header' => 'head', 'site_wide_body' => 'body', 'site_wide_footer' => 'footer',
        'before_content' => 'antes_conteudo', 'after_content' => 'depois_conteudo'];

    /** Candidato a importar do WPCode (arquivo ou banco). */
    private static function candidato_wpcode($titulo, $tipo, $local, $codigo, $prio, $nota, $condicional, $auto = true) {
        $motivo = '';
        if (!isset(self::WPC_TIPOS[$tipo])) {
            $motivo = CSGS_Trechos::ui('tipo ') . ($tipo ?: '?') . CSGS_Trechos::ui(' (só HTML, CSS e JavaScript; PHP nunca)');
        } elseif (!isset(self::WPC_LOCAIS[$local])) {
            $motivo = CSGS_Trechos::ui('local ') . ($local ?: '?') . CSGS_Trechos::ui(' (aceitos: cabeçalho, body e rodapé do site, antes e depois do conteúdo)');
        } elseif (!$auto) {
            $motivo = CSGS_Trechos::ui('sem inserção automática (era usado por shortcode)');
        }
        $aviso = [];
        if ($condicional) {
            $aviso[] = CSGS_Trechos::ui('tinha regras condicionais no WPCode: aqui entra em "Todo o site", ajuste em "Onde mostrar"');
        }
        if ($tipo === 'text') {
            $aviso[] = CSGS_Trechos::ui('era do tipo texto: shortcodes e quebras automáticas não são processados aqui');
        }
        return ['titulo' => $titulo, 'tipo' => self::WPC_TIPOS[$tipo] ?? 'html', 'local' => self::WPC_LOCAIS[$local] ?? 'head',
            'codigo' => (string) $codigo, 'prioridade' => $prio === '' || $prio === null ? 10 : (int) $prio, 'nota' => (string) $nota,
            'motivo' => $motivo, 'aviso' => implode('; ', $aviso)];
    }

    /** Snippets do WPCode lidos direto do banco (funciona com o WPCode desativado; não carrega código dele). */
    private static function fontes_wpcode() {
        global $wpdb;
        $out = [];
        $posts = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s ORDER BY ID LIMIT 200", 'wpcode', 'publish'));
        update_meta_cache('post', array_map(static fn($p) => (int) $p->ID, (array) $posts)); // metas de todos numa consulta
        foreach ((array) $posts as $p) {
            $termos = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                "SELECT tt.taxonomy, t.slug FROM {$wpdb->term_relationships} tr
                 JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
                 WHERE tr.object_id = %d AND tt.taxonomy IN ('wpcode_type', 'wpcode_location')", $p->ID));
            $tipo = $loc = '';
            foreach ((array) $termos as $t) {
                if ($t->taxonomy === 'wpcode_type') {
                    $tipo = $t->slug;
                } else {
                    $loc = $t->slug;
                }
            }
            $m = static fn($k) => get_post_meta((int) $p->ID, $k, true);
            $out[] = self::candidato_wpcode(($p->post_title !== '' ? $p->post_title : CSGS_Trechos::ui('Trecho do WPCode')) . ' (#' . $p->ID . ')', $tipo, $loc,
                $p->post_content, $m('_wpcode_priority'), $m('_wpcode_note'), (bool) $m('_wpcode_conditional_logic_enabled'), (bool) $m('_wpcode_auto_insert'));
        }
        foreach (['ihaf_insert_header' => 'site_wide_header', 'ihaf_insert_body' => 'site_wide_body', 'ihaf_insert_footer' => 'site_wide_footer'] as $op => $loc) {
            $v = get_option($op);
            if (is_string($v) && trim($v) !== '') {
                $out[] = self::candidato_wpcode(CSGS_Trechos::ui('Header & Footer do WPCode: ') . self::labels_LOCAIS_ROT()[$loc], 'html', $loc, wp_unslash($v), 10, '', false);
            }
        }
        return $out;
    }

    public static function labels_LOCAIS_ROT() {
        return ['site_wide_header' => CSGS_Trechos::ui('cabeçalho'), 'site_wide_body' => 'body', 'site_wide_footer' => CSGS_Trechos::ui('rodapé')];
    }

    /** Acrescenta candidatos (sempre inativos, sem repetir código). Retorna [itens, resumo]. */
    private static function identidade(array $t) {
        $key = [];
        foreach (['codigo','tipo','local','prioridade','onde','sem_admin','enderecos','paginas'] as $campo) {
            $key[$campo] = $t[$campo] ?? (in_array($campo, ['enderecos','paginas'], true) ? [] : null);
        }
        $key['codigo'] = str_replace("\r\n", "\n", $key['codigo']);
        sort($key['enderecos'], SORT_STRING);
        sort($key['paginas'], SORT_STRING);
        return hash('sha256', CSGS_Trechos::json($key));
    }

    private static function acrescentar(array $itens, array $candidatos, $origem) {
        $existentes = [];
        foreach ($itens as $t) {
            if (empty($t['lixeira'])) {
                $existentes[self::identidade($t)] = true;
            }
        }
        $res = ['importados' => 0, 'repetidos' => 0, 'ignorados' => [], 'avisos' => []];
        foreach ($candidatos as $c) {
            if (!empty($c['motivo'])) {
                $res['ignorados'][] = $c['titulo'] . ': ' . $c['motivo'];
                continue;
            }
            $c['codigo'] = str_replace("\r\n", "\n", (string) $c['codigo']);
            $c['status'] = 'inativo';
            $c['lixeira'] = 0;
            $c['nota'] = trim(CSGS_Trechos::ui('Importado (') . $origem . CSGS_Trechos::ui(') em ') . wp_date('d/m/Y H:i') . '. ' . (string) ($c['nota'] ?? '') . (!empty($c['aviso']) ? CSGS_Trechos::ui(' Atenção: ') . $c['aviso'] . '.' : ''));
            unset($c['criado'], $c['alterado'], $c['autor']);
            [$item, $erro] = self::item_de($c);
            if (!$item) {
                $res['ignorados'][] = $c['titulo'] . ': ' . (self::labels_MSGS()[$erro][1] ?? CSGS_Trechos::ui('dados inválidos'));
                continue;
            }
            $h = self::identidade($item);
            if (isset($existentes[$h])) {
                $res['repetidos']++;
                continue;
            }
            $teste = $itens + ['t000000000000' => $item];
            if (!self::cabe($teste)) {
                $res['ignorados'][] = $c['titulo'] . CSGS_Trechos::ui(': passa do limite de tamanho ou de quantidade');
                continue;
            }
            $existentes[$h] = true;
            $itens[self::novo_id()] = $item;
            if (!empty($c['aviso'])) {
                $res['avisos'][] = $c['titulo'] . ': ' . $c['aviso'];
            }
            $res['importados']++;
        }
        return [$itens, $res];
    }

    private static function aba_wpcode($pode) {
        $fontes = self::fontes_wpcode();
        echo CSGS_Trechos::ui('<h2>Importar do WPCode</h2>');
        if (!$fontes) {
            echo CSGS_Trechos::ui('<p>Nenhum snippet publicado do WPCode encontrado no banco.</p>');
            return;
        }
        $aceitos = count(array_filter($fontes, static fn($f) => $f['motivo'] === ''));
        $ativo = class_exists('WPCode', false) || defined('WPCODE_VERSION');
        echo CSGS_Trechos::ui('<p>Encontrados no banco: <strong>') . count($fontes) . '</strong> snippet(s) publicados, <strong>' . (int) $aceitos . CSGS_Trechos::ui('</strong> importável(is) ')
            . ($ativo ? CSGS_Trechos::ui('<span class="csgs-alerta">(WPCode ainda ativo)</span>') : CSGS_Trechos::ui('<span class="csgs-ok">(WPCode desativado)</span>')) . '.</p>';
        echo CSGS_Trechos::ui('<p>Copia HTML, CSS e JavaScript de cabeçalho, body e rodapé do site e de antes/depois do conteúdo (também a tela antiga "Header &amp; Footer"). Lê direto do banco, sem carregar código do WPCode. Tudo entra <strong>inativo</strong>; repetidos são pulados; PHP nunca.</p>');
        echo CSGS_Trechos::ui('<p class="csgs-mini">Para trocar sem ficar sem GTM e sem duplicar: importar, conferir, desativar o plugin WPCode e então ativar aqui os trechos importados (pela lista, em massa).</p>');
        if ($pode) {
            self::form_post('importar_wpcode', [], CSGS_Trechos::ui('Importar do WPCode'), 'button button-primary');
        }
    }

    public static function acao_importar_wpcode() {
        self::exigir('importar_wpcode', self::PAG_FERR);
        [$itens, $res] = self::acrescentar(self::itens_para_alterar(), self::fontes_wpcode(), CSGS_Trechos::ui('WPCode, banco'));
        if ($res['importados']) {
            self::gravar($itens, CSGS_Trechos::ui('importar do WPCode (') . $res['importados'] . ')');
        }
        self::msg_importacao($res);
        self::voltar(self::PAG_LISTA, 'importado', ['aba' => 'inativo']);
    }

    public static function acao_importar_arquivo() {
        self::exigir('importar_arquivo', self::PAG_FERR);
        $itens = self::itens_para_alterar();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- nonce em exigir(); arquivo lido, nunca gravado
        $f = $_FILES['arquivo'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? 1) !== UPLOAD_ERR_OK || (int) $f['size'] > self::MAX_ARQUIVO || !is_uploaded_file((string) $f['tmp_name'])) {
            self::voltar(self::PAG_FERR, 'arquivo');
        }
        $d = json_decode((string) file_get_contents((string) $f['tmp_name']), true, 32); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $cand = [];
        if (is_array($d) && ($d['formato'] ?? '') === 'csgs-trechos' && is_array($d['trechos'] ?? null)) {
            foreach ($d['trechos'] as $t) {
                if (is_array($t)) {
                    $cand[] = ['titulo' => (string) ($t['titulo'] ?? ''), 'motivo' => '', 'aviso' => ''] + $t;
                }
            }
            $origem = CSGS_Trechos::ui('arquivo do WP OpenSnippets');
        } elseif (is_array($d) && array_is_list($d)) {
            foreach ($d as $s) {
                if (is_array($s) && isset($s['code'], $s['code_type'])) {
                    $cand[] = self::candidato_wpcode((string) ($s['title'] ?? CSGS_Trechos::ui('Trecho do WPCode')), (string) $s['code_type'], (string) ($s['location'] ?? ''),
                        (string) $s['code'], $s['priority'] ?? 10, (string) ($s['note'] ?? ''), !empty($s['use_rules']), !empty($s['auto_insert']) || !isset($s['auto_insert']));
                }
            }
            $origem = CSGS_Trechos::ui('arquivo do WPCode');
        }
        if (!$cand) {
            self::voltar(self::PAG_FERR, 'arquivo');
        }
        [$itens, $res] = self::acrescentar($itens, $cand, $origem);
        if ($res['importados']) {
            self::gravar($itens, CSGS_Trechos::ui('importar ') . $origem . ' (' . $res['importados'] . ')');
        }
        self::msg_importacao($res);
        self::voltar(self::PAG_LISTA, 'importado', ['aba' => 'inativo']);
    }

    private static function resumo_importacao() {
        $r = get_transient('csgs_trechos_import_' . get_current_user_id());
        if (!is_array($r)) {
            return;
        }
        delete_transient('csgs_trechos_import_' . get_current_user_id());
        echo CSGS_Trechos::ui('<div class="notice notice-info"><p>Importados: <strong>') . (int) $r['importados'] . CSGS_Trechos::ui('</strong> · repetidos pulados: ') . (int) $r['repetidos'] . CSGS_Trechos::ui(' · não importados: ') . count($r['ignorados']) . '</p>';
        foreach (['ignorados' => CSGS_Trechos::ui('Não importados'), 'avisos' => CSGS_Trechos::ui('Atenção')] as $k => $rot) {
            if (!empty($r[$k])) {
                echo '<p><strong>' . esc_html($rot) . ':</strong></p><ul class="csgs-lista">';
                foreach ($r[$k] as $i) {
                    echo '<li>' . esc_html($i) . '</li>';
                }
                echo '</ul>';
            }
        }
        echo '</div>';
    }

    // ---------------- assinatura

    private static function fmt($v) {
        if (is_array($v)) {
            $j = CSGS_Trechos::json($v);
            return $j === null ? CSGS_Trechos::ui('(inválido)') : $j;
        }
        return is_scalar($v) ? (string) $v : '(vazio)';
    }

    /**
     * Assinatura inválida: mostra, campo a campo, o que mudou em relação à última versão assinada, e oferece como
     * saída principal voltar a ela. "Assinar como está" fica em segundo plano, para quem conferiu tudo.
     */
    private static function tela_assinatura(array $itens) {
        $ultima = null;
        foreach (self::historico() as $h) {
            if (self::hist_ok($h)) {
                $ultima = $h;
                break;
            }
        }
        $pode = self::pode_alterar() && CSGS_Trechos::chave() !== null;
        echo CSGS_Trechos::ui('<div class="notice notice-error"><p><strong>Os trechos guardados não conferem com a assinatura e NÃO estão indo ao ar.</strong> ')
            . CSGS_Trechos::ui('Isso acontece se alguém alterou o banco fora deste painel (possível invasão) ou se a chave do wp-config (<code>AUTH_KEY</code>/<code>SECURE_AUTH_SALT</code> ou <code>CSGS_TRECHOS_CHAVE</code>) foi trocada.</p></div>');
        if ($ultima) {
            echo CSGS_Trechos::ui('<div class="csgs-cartao"><h2>Saída recomendada</h2><p>Voltar à última versão assinada, de <strong>') . esc_html(self::data((int) $ultima['quando'])) . '</strong> por ' . esc_html((string) $ultima['quem'])
                . ' ("' . esc_html((string) $ultima['motivo']) . CSGS_Trechos::ui('"). O que foi mudado fora do painel é descartado.</p>');
            if ($pode) {
                self::form_post('restaurar', ['h' => (string) $ultima['mac'], 'versao' => self::versao_global()], CSGS_Trechos::ui('Voltar à última versão assinada'), 'button button-primary button-large');
            }
            echo '</div>';
        }
        $antes = $ultima ? array_filter((array) $ultima['itens'], 'is_array') : [];
        $campos = ['titulo', 'tipo', 'local', 'status', 'lixeira', 'onde', 'enderecos', 'paginas', 'prioridade', 'sem_admin', 'codigo'];
        echo '<div class="csgs-cartao"><h2>' . ($ultima ? CSGS_Trechos::ui('O que está diferente da última versão assinada') : CSGS_Trechos::ui('Conteúdo guardado (não há versão assinada para comparar: confira tudo)')) . '</h2>';
        $iguais = 0;
        foreach (array_unique(array_merge(array_keys($antes), array_keys($itens))) as $id) {
            $a = $antes[$id] ?? null;
            $b = $itens[$id] ?? null;
            if ($a !== null && $b !== null && CSGS_Trechos::json($a) !== null && CSGS_Trechos::json($a) === CSGS_Trechos::json($b)) {
                $iguais++;
                continue;
            }
            $sit = $a === null ? CSGS_Trechos::ui('NOVO (não existia)') : ($b === null ? CSGS_Trechos::ui('REMOVIDO') : (is_array($b) ? CSGS_Trechos::ui('ALTERADO') : CSGS_Trechos::ui('INVÁLIDO')));
            $nome = is_array($b) ? ($b['titulo'] ?? '') : (is_array($a) ? ($a['titulo'] ?? '') : '');
            echo '<h3>' . esc_html($sit) . ': ' . esc_html(self::fmt($nome)) . ' <code>' . esc_html(self::fmt($id)) . CSGS_Trechos::ui('</code></h3><table class="widefat striped"><thead><tr><th>Campo</th><th>Última assinada</th><th>Guardado agora</th></tr></thead><tbody>');
            foreach ($campos as $c) {
                $va = is_array($a) ? self::fmt($a[$c] ?? '') : '';
                $vb = is_array($b) ? self::fmt($b[$c] ?? '') : self::fmt($b);
                if ($va === $vb && $a !== null) {
                    continue;
                }
                $cel = static fn($v) => $c === 'codigo' ? '<pre class="csgs-codigo csgs-codigo-inteiro">' . esc_html($v) . '</pre>' : esc_html($v);
                echo '<tr><th>' . esc_html(CSGS_Trechos::ui($c)) . '</th><td>' . $cel($va) . '</td><td class="csgs-alerta-fundo">' . $cel($vb) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado em $cel
            }
            echo '</tbody></table>';
        }
        echo '<p class="csgs-mini">' . (int) $iguais . CSGS_Trechos::ui(' trecho(s) iguais à última versão assinada (não mostrados).</p></div>');
        if ($pode) {
            echo CSGS_Trechos::ui('<div class="csgs-cartao"><h2>Assinar como está</h2><p>Só se você conferiu TODAS as diferenças acima e todas são suas (por exemplo, depois de trocar a chave do wp-config de propósito).</p>');
            self::form_post('reassinar', ['conferido' => hash('sha256', (string) CSGS_Trechos::json(self::limpar_itens($itens)))], CSGS_Trechos::ui('Conferi tudo, assinar como está'), 'button', CSGS_Trechos::ui('Confirma que conferiu todas as diferenças e que são suas?'));
            echo ' <a class="button" href="' . esc_url(admin_url('admin.php?page=' . self::PAG_FERR . '&aba=historico')) . CSGS_Trechos::ui('">Ver histórico</a></div>');
        }
    }

    public static function acao_reassinar() {
        self::exigir('reassinar');
        if (CSGS_Trechos::chave() === null) {
            wp_die(CSGS_Trechos::ui('Falta a chave da assinatura no wp-config.php.'), 500);
        }
        $o = get_option(CSGS_Trechos::OPCAO);
        $itens = is_array($o) && is_array($o['itens'] ?? null) ? self::limpar_itens($o['itens']) : [];
        if (!hash_equals(hash('sha256', (string) CSGS_Trechos::json($itens)), sanitize_text_field((string) self::post('conferido')))) {
            self::voltar(self::PAG_LISTA, 'mudou'); // mudou entre a conferência na tela e o clique
        }
        self::gravar($itens, CSGS_Trechos::ui('reassinar depois de conferir'));
        self::voltar(self::PAG_LISTA, 'reassinado');
    }
}
