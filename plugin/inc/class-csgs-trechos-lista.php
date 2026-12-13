<?php
/**
 * Lista de trechos no estilo da lista do WPCode: abas (todos, ativos, em teste, inativos, lixeira), busca, filtro por
 * local, ações em massa, colunas ordenáveis e escondíveis (Opções de tela) e chave de ativar/desativar por linha.
 * Tudo num único formulário POST para a própria página (tratado em CSGS_Trechos_Admin::tratar_lista, com nonce):
 * sem formulário aninhado e sem AJAX.
 */
defined('ABSPATH') || exit;

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class CSGS_Trechos_Lista extends WP_List_Table {
    private $todos;
    private $pode;
    private $aba;

    public function __construct(array $itens, $pode) {
        parent::__construct(['singular' => 'trecho', 'plural' => 'trechos', 'ajax' => false, 'screen' => get_current_screen()]);
        $this->todos = $itens;
        $this->pode = $pode;
        $aba = isset($_GET['aba']) ? sanitize_key(wp_unslash($_GET['aba'])) : 'todos'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $this->aba = in_array($aba, ['todos', 'ativo', 'teste', 'inativo', 'lixeira'], true) ? $aba : 'todos';
    }

    public static function colunas() {
        return [
            'cb'         => '<input type="checkbox">',
            'titulo'     => CSGS_Trechos::ui('Nome'),
            'local'      => CSGS_Trechos::ui('Local'),
            'tipo'       => CSGS_Trechos::ui('Tipo'),
            'onde'       => CSGS_Trechos::ui('Onde'),
            'prioridade' => CSGS_Trechos::ui('Prioridade'),
            'alterado'   => CSGS_Trechos::ui('Atualizado'),
            'nota'       => CSGS_Trechos::ui('Nota'),
            'status'     => 'Status',
        ];
    }

    public function get_columns() {
        return self::colunas();
    }

    protected function get_sortable_columns() {
        return ['titulo' => ['titulo', false], 'local' => ['local', false], 'prioridade' => ['prioridade', false], 'alterado' => ['alterado', true]];
    }

    protected function get_default_primary_column_name() {
        return 'titulo';
    }

    private function contar($aba) {
        $n = 0;
        foreach ($this->todos as $t) {
            $n += (int) $this->na_aba($t, $aba);
        }
        return $n;
    }

    private function na_aba(array $t, $aba) {
        if ($aba === 'lixeira') {
            return !empty($t['lixeira']);
        }
        if (!empty($t['lixeira'])) {
            return false;
        }
        return $aba === 'todos' || ($t['status'] ?? '') === $aba;
    }

    protected function get_views() {
        $base = admin_url('admin.php?page=' . CSGS_Trechos_Admin::PAG_LISTA);
        $rot = ['todos' => CSGS_Trechos::ui('Todos'), 'ativo' => CSGS_Trechos::ui('Ativos'), 'teste' => CSGS_Trechos::ui('Em teste'), 'inativo' => CSGS_Trechos::ui('Inativos'), 'lixeira' => CSGS_Trechos::ui('Lixeira')];
        $out = [];
        foreach ($rot as $aba => $r) {
            $n = $this->contar($aba);
            if ($aba !== 'todos' && $n === 0) {
                continue;
            }
            $out[$aba] = sprintf('<a href="%s"%s>%s <span class="count">(%d)</span></a>',
                esc_url($aba === 'todos' ? $base : add_query_arg('aba', $aba, $base)),
                $this->aba === $aba ? ' class="current" aria-current="page"' : '', esc_html($r), $n);
        }
        return $out;
    }

    protected function get_bulk_actions() {
        if (!$this->pode) {
            return [];
        }
        if ($this->aba === 'lixeira') {
            return ['restaurar' => CSGS_Trechos::ui('Restaurar'), 'excluir' => CSGS_Trechos::ui('Excluir permanentemente')];
        }
        return ['ativar' => CSGS_Trechos::ui('Ativar'), 'testar' => CSGS_Trechos::ui('Pôr em teste'), 'desativar' => CSGS_Trechos::ui('Desativar'), 'lixeira' => CSGS_Trechos::ui('Mover para a lixeira'), 'exportar' => CSGS_Trechos::ui('Exportar')];
    }

    /** Ação em massa vem com outro nome (o "action" do WP_List_Table colidiria com o admin). */
    protected function bulk_actions($which = '') {
        $acoes = $this->get_bulk_actions();
        if (!$acoes) {
            return;
        }
        $id = $which === 'top' ? 'csgs-massa-topo' : 'csgs-massa-base';
        echo '<label for="' . esc_attr($id) . CSGS_Trechos::ui('" class="screen-reader-text">Ação em massa</label>');
        echo '<select name="massa_' . esc_attr($which) . '" id="' . esc_attr($id) . CSGS_Trechos::ui('"><option value="">Ações em massa</option>');
        foreach ($acoes as $k => $r) {
            echo '<option value="' . esc_attr($k) . '">' . esc_html($r) . '</option>';
        }
        echo '</select> <button type="submit" name="aplicar_massa" value="' . esc_attr($which) . CSGS_Trechos::ui('" class="button action">Aplicar</button>');
    }

    protected function extra_tablenav($which) {
        if ($which !== 'top') {
            return;
        }
        $local = isset($_GET['local']) ? sanitize_key(wp_unslash($_GET['local'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        echo CSGS_Trechos::ui('<div class="alignleft actions"><label class="screen-reader-text" for="csgs-filtro-local">Filtrar por local</label>');
        echo CSGS_Trechos::ui('<select name="local" id="csgs-filtro-local" form="csgs-filtros"><option value="">Todos os locais</option>');
        foreach (CSGS_Trechos::labels_LOCAIS() as $k => [$r]) {
            echo '<option value="' . esc_attr($k) . '"' . selected($local, $k, false) . '>' . esc_html($r) . '</option>';
        }
        echo CSGS_Trechos::ui('</select> <button class="button" form="csgs-filtros">Filtrar</button></div>');
    }

    public function no_items() {
        echo $this->aba === 'lixeira' ? CSGS_Trechos::ui('A lixeira está vazia.') : CSGS_Trechos::ui('Nenhum trecho encontrado.');
    }

    public function prepare_items() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- filtros de leitura
        $busca = isset($_GET['s']) ? mb_strtolower(sanitize_text_field(wp_unslash($_GET['s']))) : '';
        $local = isset($_GET['local']) ? sanitize_key(wp_unslash($_GET['local'])) : '';
        $ordem = isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : 'local';
        $dir = isset($_GET['order']) && strtolower(sanitize_key(wp_unslash($_GET['order']))) === 'desc' ? -1 : 1;
        // phpcs:enable
        $lista = [];
        foreach ($this->todos as $id => $t) {
            if (!$this->na_aba($t, $this->aba) || ($local !== '' && $t['local'] !== $local)) {
                continue;
            }
            if ($busca !== '' && !str_contains(mb_strtolower($t['titulo'] . "\n" . $t['nota'] . "\n" . $t['codigo']), $busca)) {
                continue;
            }
            $lista[] = ['id' => $id] + $t;
        }
        $chaves = array_keys(CSGS_Trechos::labels_LOCAIS());
        usort($lista, static function ($a, $b) use ($ordem, $dir, $chaves) {
            switch ($ordem) {
                case 'titulo':
                    $c = strcasecmp($a['titulo'], $b['titulo']);
                    break;
                case 'prioridade':
                    $c = (int) $a['prioridade'] <=> (int) $b['prioridade'];
                    break;
                case 'alterado':
                    $c = strcmp((string) $a['alterado'], (string) $b['alterado']);
                    break;
                default:
                    $c = [array_search($a['local'], $chaves, true), (int) $a['prioridade']] <=> [array_search($b['local'], $chaves, true), (int) $b['prioridade']];
            }
            return $c * $dir;
        });
        $por = $this->get_items_per_page('csgs_trechos_por_pagina', 20);
        $pag = $this->get_pagenum();
        $this->set_pagination_args(['total_items' => count($lista), 'per_page' => $por]);
        $this->items = array_slice($lista, ($pag - 1) * $por, $por);
        $this->_column_headers = [$this->get_columns(), get_hidden_columns($this->screen), $this->get_sortable_columns(), 'titulo'];
    }

    protected function column_cb($t) {
        return '<label class="screen-reader-text" for="csgs-sel-' . esc_attr($t['id']) . CSGS_Trechos::ui('">Selecionar ') . esc_html($t['titulo']) . '</label>'
            . '<input type="checkbox" id="csgs-sel-' . esc_attr($t['id']) . '" name="ids[]" value="' . esc_attr($t['id']) . '">';
    }

    /** Versão do trecho como guardado (sem o "id" que a lista acrescenta para exibir). */
    private static function vi(array $t) {
        unset($t['id']);
        return CSGS_Trechos_Admin::versao_item($t);
    }

    private function botao($acao, $t, $rotulo, $classe = 'button-link', $confirmar = '') {
        $v = $acao . '|' . $t['id'] . '|' . self::vi($t);
        return '<button type="submit" name="linha" value="' . esc_attr($v) . '" class="' . esc_attr($classe) . '"'
            . ($confirmar ? ' data-confirmar="' . esc_attr($confirmar) . '"' : '') . '>' . esc_html($rotulo) . '</button>';
    }

    protected function column_titulo($t) {
        $editar = admin_url('admin.php?page=' . CSGS_Trechos_Admin::PAG_EDITAR . '&id=' . rawurlencode($t['id']));
        $out = !empty($t['lixeira'])
            ? '<strong>' . esc_html($t['titulo']) . '</strong>'
            : '<strong><a class="row-title" href="' . esc_url($editar) . '">' . esc_html($t['titulo']) . '</a></strong>';
        if (!empty($t['sem_admin']) && $t['status'] === 'ativo') {
            $out .= CSGS_Trechos::ui('<br><span class="csgs-mini">Não sai para administradores logados.</span>');
        }
        if (!$this->pode) {
            return $out;
        }
        $acoes = [];
        if (!empty($t['lixeira'])) {
            $acoes['restaurar'] = $this->botao('restaurar', $t, CSGS_Trechos::ui('Restaurar'));
            $acoes['excluir'] = $this->botao('excluir', $t, CSGS_Trechos::ui('Excluir permanentemente'), 'button-link csgs-perigo', CSGS_Trechos::ui('Excluir permanentemente "') . $t['titulo'] . CSGS_Trechos::ui('"? (Continua no histórico.)'));
        } else {
            $acoes['edit'] = '<a href="' . esc_url($editar) . CSGS_Trechos::ui('">Editar</a>');
            $acoes['duplicar'] = $this->botao('duplicar', $t, CSGS_Trechos::ui('Duplicar'));
            if ($t['status'] !== 'teste') {
                $acoes['testar'] = $this->botao('testar', $t, CSGS_Trechos::ui('Pôr em teste'));
            }
            $acoes['trash'] = $this->botao('lixeira', $t, CSGS_Trechos::ui('Lixeira'), 'button-link csgs-perigo');
        }
        return $out . $this->row_actions($acoes);
    }

    public static function labels_LOCAL_CURTO() {
        return ['head' => CSGS_Trechos::ui('Cabeçalho'), 'body' => CSGS_Trechos::ui('Início do body'), 'footer' => CSGS_Trechos::ui('Rodapé'), 'antes_conteudo' => CSGS_Trechos::ui('Antes do conteúdo'), 'depois_conteudo' => CSGS_Trechos::ui('Depois do conteúdo')];
    }

    protected function column_local($t) {
        return '<span title="' . esc_attr(CSGS_Trechos::labels_LOCAIS()[$t['local']][0] ?? '') . '">' . esc_html(self::labels_LOCAL_CURTO()[$t['local']] ?? $t['local']) . '</span>';
    }

    protected function column_tipo($t) {
        return '<span class="csgs-tipo csgs-tipo-' . esc_attr($t['tipo']) . '">' . esc_html(CSGS_Trechos::TIPOS[$t['tipo']] ?? $t['tipo']) . '</span>';
    }

    protected function column_onde($t) {
        $r = esc_html(CSGS_Trechos::labels_ONDE()[$t['onde']] ?? $t['onde']);
        if (in_array($t['onde'], ['so', 'exceto'], true)) {
            $e = (array) $t['enderecos'];
            $r .= '<br><span class="csgs-mini">' . esc_html(implode(', ', array_slice($e, 0, 3)) . (count($e) > 3 ? ' +' . (count($e) - 3) : '')) . '</span>';
        }
        $p = (array) ($t['paginas'] ?? []);
        if ($p) {
            $rot = array_map(static fn($x) => CSGS_Trechos::labels_PAGINAS()[$x] ?? $x, $p);
            $r .= CSGS_Trechos::ui('<br><span class="csgs-mini">Só em: ') . esc_html(implode(', ', $rot)) . '</span>';
        }
        return $r;
    }

    protected function column_prioridade($t) {
        return (int) $t['prioridade'];
    }

    protected function column_alterado($t) {
        $ts = strtotime((string) $t['alterado']);
        return ($ts ? esc_html(wp_date('d/m/Y H:i', $ts)) : '-') . '<br><span class="csgs-mini">' . esc_html($t['autor']) . '</span>';
    }

    protected function column_nota($t) {
        return '<span class="csgs-mini">' . esc_html(wp_trim_words($t['nota'], 20)) . '</span>';
    }

    protected function column_status($t) {
        if (!empty($t['lixeira'])) {
            return CSGS_Trechos::ui('<span class="csgs-mini">Na lixeira</span>');
        }
        $ligado = $t['status'] === 'ativo';
        $rot = CSGS_Trechos::labels_STATUS()[$t['status']];
        if (!$this->pode) {
            return esc_html($rot);
        }
        $v = ($ligado ? 'desativar' : 'ativar') . '|' . $t['id'] . '|' . self::vi($t);
        $out = '<button type="submit" name="linha" value="' . esc_attr($v) . '" class="csgs-chave' . ($ligado ? ' csgs-ligada' : '') . '" role="switch" aria-checked="'
            . ($ligado ? 'true' : 'false') . '" title="' . esc_attr($ligado ? CSGS_Trechos::ui('Ativo: clique para desativar') : CSGS_Trechos::ui('Clique para ativar')) . '"><span class="screen-reader-text">'
            . esc_html($ligado ? CSGS_Trechos::ui('Desativar') : CSGS_Trechos::ui('Ativar')) . '</span></button>';
        if ($t['status'] === 'teste') {
            $out .= CSGS_Trechos::ui(' <span class="csgs-selo-teste" title="Só administradores logados veem">Em teste</span>');
        }
        return $out;
    }
}
