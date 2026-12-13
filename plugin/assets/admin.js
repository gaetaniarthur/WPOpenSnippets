/* WP OpenSnippets: painel. Sem AJAX: só confirmações, editor de código e atalhos. */
(function () {
    'use strict';

    // Confirmação nos botões perigosos (excluir, restaurar...) e na ação em massa "excluir".
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-confirmar]');
        if (b && !window.confirm(b.getAttribute('data-confirmar'))) {
            e.preventDefault();
        }
    });
    var lista = document.getElementById('csgs-lista');
    if (lista) {
        // Enter no campo de página navega (GET); sem isto o navegador usaria o "Aplicar" da ação em massa.
        lista.addEventListener('keydown', function (e) {
            var campo = e.target;
            if (e.key === 'Enter' && campo && campo.name === 'paged') {
                e.preventDefault();
                var u = new URL(window.location.href);
                u.searchParams.set('paged', campo.value);
                window.location.href = u.toString();
            }
        });
        lista.addEventListener('submit', function (e) {
            var quem = e.submitter;
            if (!quem || quem.name !== 'aplicar_massa') {
                return;
            }
            var sel = lista.querySelector('[name="massa_' + quem.value + '"]');
            var marcados = lista.querySelectorAll('input[name="ids[]"]:checked').length;
            if (sel && sel.value === 'excluir' && !window.confirm(window.csgsTrechosStrings.confirm.replace('%d', String(marcados)))) {
                e.preventDefault();
            }
        });
    }

    var form = document.getElementById('csgs-editor');
    if (!form) {
        return;
    }
    var sujo = false;
    var editor = null;
    var cfg = window.csgsTrechosEditor || {};
    var area = document.getElementById('csgs-codigo');
    var tipoAtual = function () {
        var r = form.querySelector('input[name="tipo"]:checked');
        return r ? r.value : 'html';
    };

    // Editor com destaque e verificação de sintaxe (CodeMirror que já vem no WordPress).
    if (window.wp && wp.codeEditor && cfg[tipoAtual()] && !area.disabled) {
        editor = wp.codeEditor.initialize(area, cfg[tipoAtual()]).codemirror;
        // O textarea fica escondido: a validação do navegador não alcança; quem valida é o servidor.
        area.removeAttribute('required');
        editor.on('change', function () { editor.save(); sujo = true; });
        form.querySelectorAll('input[name="tipo"]').forEach(function (r) {
            r.addEventListener('change', function () {
                var c = cfg[tipoAtual()];
                if (c && c.codemirror) {
                    editor.setOption('mode', c.codemirror.mode);
                    editor.setOption('lint', c.codemirror.lint || false);
                }
            });
        });
    }

    // Regra de endereço: a caixa de endereços só aparece quando faz sentido.
    var onde = document.getElementById('csgs-onde');
    var linha = document.getElementById('csgs-enderecos-linha');
    var mostrar = function () {
        if (onde && linha) {
            linha.style.display = (onde.value === 'so' || onde.value === 'exceto') ? '' : 'none';
        }
    };
    if (onde) {
        onde.addEventListener('change', mostrar);
        mostrar();
    }

    // Aviso ao sair sem salvar; Ctrl+S (ou Cmd+S) salva.
    form.addEventListener('input', function () { sujo = true; });
    form.addEventListener('change', function () { sujo = true; });
    form.addEventListener('submit', function () {
        if (editor) {
            editor.save();
        }
        sujo = false;
    });
    window.addEventListener('beforeunload', function (e) {
        if (sujo) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) {
            e.preventDefault();
            if (editor) {
                editor.save();
            }
            if (form.reportValidity()) {
                sujo = false;
                form.requestSubmit();
            }
        }
    });
})();
