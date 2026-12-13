<div align="center">

[![WP OpenSnippets](banner.svg)](https://gaetaniarthur.github.io/WPOpenPlugins/pt-br/plugins/snippets/)

# WP OpenSnippets

### Adicione código ao WordPress sem editar o tema.

[![Baixar ZIP](https://img.shields.io/badge/Baixar_ZIP-v2.2.0-3454f5?style=for-the-badge)](https://github.com/gaetaniarthur/WPOpenSnippets/releases/download/v2.2.0/wp-opensnippets-2.2.0.zip)
[![WordPress](https://img.shields.io/badge/WordPress-6.5%2B-21759b?style=for-the-badge)](https://wordpress.org/)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-62699e?style=for-the-badge)
[![GPL](https://img.shields.io/badge/GPL-2.0%2B-42526a?style=for-the-badge)](LICENSE)

[English](README.md) · [Guia rápido](https://gaetaniarthur.github.io/WPOpenPlugins/pt-br/guides/test-a-snippet/) · [Testes](VALIDATION.md) · [Contribuir](CONTRIBUTING.md) · [Segurança](SECURITY.md)

</div>

Seu formulário de agendamento só precisa aparecer na página de reservas. O checkout pode ficar livre desse script. Escolha onde o trecho aparece, confira como administrador e restaure uma versão anterior se algo der errado.

| O que você precisa | Como o OpenSnippets ajuda |
|---|---|
| Adicionar um widget ou estilo | Insira HTML, CSS ou JavaScript no cabeçalho, início do corpo, rodapé ou ao redor do conteúdo. |
| Evitar scripts no checkout | Inclua ou exclua caminhos e filtre por tipo de página. |
| Testar antes de publicar | O modo de teste mostra o trecho aos administradores conectados. |
| Migrar entre sites | Exporte e importe JSON ou importe trechos compatíveis do WPCode. A importação começa inativa. |

## Primeiro trecho

Escolha HTML, selecione a posição antes do conteúdo e use o modo de teste. Restrinja o trecho a uma página que você controla.

```html
<p class="hello">As reservas abrem na segunda-feira.</p>
```

Confira se o aviso aparece para você e fica oculto na janela anônima. O plugin não executa trechos PHP.



## Instalação

Use WordPress 6.5 ou superior, PHP 8.1 ou superior, mbstring e banco com suporte a travas nomeadas. Em Plugins → Adicionar plugin → Enviar plugin, selecione o ZIP. O painel acompanha o idioma do WordPress em português ou inglês.

Restrinja a gestão a administradores de confiança. Revise o código importado antes de ativar. Faça backup antes de trocar de edição ou desinstalar. Se usa CSGS Trechos, desative-o antes de ativar o OpenSnippets. Ambos compartilham dados e assinaturas. Trocar as chaves de assinatura pode suspender os trechos até nova revisão e assinatura.

## Regras

Cada trecho aceita até 100 caminhos distintos e 30 tipos de página. Parâmetros e fragmentos não alteram o caminho. Regras inválidas e listas acima dos limites são recusadas. Trechos importados começam inativos.

## Integrações

WP OpenSpeed e WP OpenSentinel são opcionais. Com o Sentinel ativo, configure o segundo fator antes de editar. Sem provedor de cache, limpe o cache de páginas manualmente após alterações.

A ação `wp_open_snippets/cache_refresh` informa o motivo da alteração e se houve pedido de renovação ao provedor. O pedido não confirma que a renovação terminou.
