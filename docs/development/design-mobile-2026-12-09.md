# Design no celular e no tablet: varredura de 09/12/2026

Este levantamento saiu da varredura `tests/e2e/design/varredura.spec.ts`: 37 telas em 4 tamanhos (360, 390, 768 e 1024 px), 148 prints. Os prints foram revisados um a um, seguindo `tests/e2e/design/AGENTE.md`.

Para repetir: `cd tests/e2e; npx playwright test -c playwright.design.config.ts`. O resultado sai em `tests/e2e/design-report/`, que fica fora do git.

Gravidade: **1** quebra (não dá para usar ou ler) · **2** feio e visível · **3** detalhe.

**Situação (09/12/2026, fim do dia):**
- **Corrigidos e conferidos na varredura de 360, 768 e 1024 px:** P1, P2, P3, P4, P5, P6, P8 e P13.
  - Peças, Pedidos, Tamanhos e Novo capítulo cabem no 1024.
  - Avise-me e Cupons não rolam de lado no celular.
- **L1 era falso positivo.** A foto aparece no celular. Só o print de página inteira saía em branco, porque era tirado antes de a imagem maior terminar de carregar; a varredura agora espera as imagens.
- **L2–L16 ficaram com a sessão de testes de compra/QA mobile.**
- **Painel, ainda abertos:** P7, P9–P12 e P14–P20.

## Painel GILDA;

**Causa comum no tablet de 1024:** o menu terracota tem 280 px, mas o WordPress monta as tabelas contando com um menu de 160 px. Sobram uns 680 px para o conteúdo, e as tabelas ficam esmagadas.

| # | G | Tela · tamanhos | Problema | Origem provável | Correção sugerida |
|---|---|---|---|---|---|
| P1 | 1 | Peças · 1024 | Colunas Nome e Categoria com ~14 px: uma letra por linha, e a página fica com 14.700 px de altura | `owner.css:232,449,453` (larguras fixas) | Entre 783 e 1279 px: `table-layout:auto`, esconder data e destaque e dar `min-width:200px` ao nome |
| P2 | 1 | Tamanhos, Cores, Categorias · 1024 | Colunas verticais, "C O R", a bolinha por cima de "Editar" e "CONTAGE" cortado | `#col-left` e `#col-right` lado a lado | Entre 783 e 1279 px: `float:none; width:100%` |
| P3 | 1 | Avise-me · 360/390 | A tabela tem 710 px e a página rola de lado | `gilda-stock-alerts/admin.php:184-189` | Caixa com `overflow-x:auto` ou cartões abaixo de 600 px |
| P4 | 1 | Pedidos · 1024 | A tabela tem 1.154 px e a coluna Correios fica fora da tela | `owner.css:376-379, 395` | Entre 783 e 1279 px: esconder a data ou juntar as ações numa coluna |
| P5 | 1 | Novo capítulo · 1024 | A coluna "Publicar" sai ~50 px pela direita | `chapter-edit.css:12-16` (corte em 851 px) | Subir o corte para ~1180 px |
| P6 | 1 | Cupons · 360/390 | O botão "Escolher a promoção em destaque →" alarga a página para 431 px | `owner.css:193, 744` (nowrap) | Até 782 px: `white-space:normal; margin-left:0; max-width:100%` |
| P7 | 2 | Capítulos, Cores · 360/390/768 | Os rótulos "N°" e "C." ficam por cima do número e da bolinha | coluna antes da principal ganha `td::before` | `td.column-gilda_numero::before, td.column-gilda_swatch::before { content:none }` |
| P8 | 2 | Quase todas | `.woocommerce-layout__footer` vazio, que passa da largura e risca a tela | CSS do WooCommerce | `body.gilda-owner .woocommerce-layout__footer { display:none }` |
| P9 | 2 | Listas no celular | A seta ▾ encosta no título ou fica por cima dele | `owner.css:305` | `.column-primary { padding-right:48px }` e seta com 44×44 |
| P10 | 2 | Categorias · 390/1024 | "Envio padrão" quebra feio ("Altura" fica sozinha) | `categorias.php:122-125` | Grade de 2 colunas |
| P11 | 2 | Início · 768 | O valor quebra em 2 linhas e os cartões ficam 3+1 | `painel.css:136,139` | `nowrap`, `clamp()` e 2 colunas entre 601 e 1099 px |
| P12 | 2 | Páginas · 1024 | A etiqueta "Perguntas e respostas" cobre a autora | `painel.css:125` e `paginas.php` | Deixar quebrar a linha ou usar um rótulo curto |
| P13 | 2 | Cupons · 1024 | Palavras partidas no meio | mesma causa do P1 | Esconder Descrição e Validade |
| P14 | 2 | Novo capítulo · 360/390 | A caixa do parágrafo fica com ~125 px | `painel.css:266-271` | Até 600 px: ferramentas embaixo da caixa |
| P15 | 3 | Listas · 768 | Só o nome aparece; o resto fica atrás do ▾ | padrão do WordPress até 782 px | Mostrar 1 ou 2 colunas principais |
| P16 | 3 | Avise-me | Verde e vermelho fora da paleta; a listra das linhas quebra com o rowspan | `admin.php:101` | Cores da paleta |
| P17 | 3 | Pedidos | O filtro de cliente (select2) fica fora do padrão | `owner.css` | Estilizar `.select2-selection` |
| P18 | 3 | Vários · 390 | Quebras soltas ("COPIAR", "Quadril", o "?" sozinho) | — | Ajustar caso a caso |
| P19 | 3 | Nova peça / capítulo · 768 | A prévia "Assim fica…" fica enorme | — | Limitar a altura da prévia |
| P20 | 3 | Toque | Links das linhas com 22–31 px, "← Peças" com 23 px, checkboxes com 20–24 px | `owner.css:321,324-327,864` | Padding vertical de 8 a 12 px |

## Loja e Minha conta

Nenhuma tela da loja passa da largura.

| # | G | Tela · tamanhos | Problema | Origem provável | Correção sugerida |
|---|---|---|---|---|---|
| L1 | 1 | Página da peça · 360 | A foto principal fica em branco (as miniaturas carregam) | galeria flexslider, `theme.css:2211-2232` | Confirmar num aparelho de 360 px; ver `.flex-viewport` |
| L2 | 2 | Rastrear encomenda · todos | Campo e botão sem estilo, e a mensagem "Ainda não há eventos" aparece antes do código | shortcode do Infixs; `theme.css:3109-3116` | Estilizar a página e esconder a mensagem sem código |
| L3 | 2 | Produtos, categoria, busca · 360/1024 | "ADICIONA / R AO / CARRINH / O" | `theme.css:622` | Rótulo curto ou fonte menor, sem partir a palavra |
| L4 | 2 | Listagens · 360/390 | A faixa "VER OPÇÕES" tem 2 linhas e cobre ~1/3 da foto | `theme.css:611-626` | Uma linha, presa ao fim da foto |
| L5 | 2 | Peça · 768 | A galeria ocupa 2/3 da largura e sobra vazio | `theme.css:2211` (767 px) | Corte em 781 px |
| L6 | 2 | Início · 1024 | Categorias em 3+1 | `patterns/categories.php:22` | 2 colunas no tablet e 4 a partir de ~1100 px |
| L7 | 2 | Checkout · todos | O rádio "Cartão ou Pix" fica azul | `theme.css:1869, 3053` | `accent-color` terracota |
| L8 | 2 | Checkout · todos | "Não existem métodos de entrega" aparece antes do CEP | — | Filtro `woocommerce_no_shipping_available_html`: "Informe o CEP para ver o frete" |
| L9 | 2 | Cabeçalho · 360/390 | O ícone da conta encosta no ";" do logo | `theme.css:2055, 366-378` | Abaixo de 400 px: logo ou ícones menores |
| L10 | 3 | Rodapé · 360 | O CNPJ quebra em "0001-" / "09" | `inc/shortcodes.php:278` | `white-space:nowrap` |
| L11 | 3 | Busca · 360 | O título ocupa 4 linhas | `templates/product-search-results.html` | Fonte menor no celular |
| L12 | 3 | Início | A seção Capítulos fica em branco puro, fora da paleta | `patterns/shop-section.php:19` | Creme ou linho |
| L13 | 3 | Quem cria · 360/390 | Faixa creme de 12 px antes do rodapé | `.gilda-about__founders` | Tirar a margem |
| L14 | 3 | Capítulos · 360 | O título pequeno quebra com as linhas grudadas | `patterns/book.php` | `line-height` ~1.4 |
| L15 | 3 | Filtros | A gaveta fechada continua focável pelo teclado | `theme.css:795-808` | `visibility:hidden` fechada |
| L16 | 3 | Login | Checkbox nativo e a marca em texto | — | `accent-color` e o logo |

**Conteúdo, não código:** o banco local tem peças de teste na loja ("PEÇA DE TESTE MXGG…", "CAMISA ESTOQUE MXGG1NU3" e outras). Nas páginas, ainda aparecem textos em inglês, como "Uncategorized".

## O que a varredura ainda não cobre

- **Corrigido depois desta rodada:** a Minha conta logada (os prints tinham saído da tela de login) e Capítulos no 768 (o print estourava o tempo).
- **Painel:** o Clientes no celular ficou no esqueleto de carregamento.
- **Telas com animação de rolagem (Capítulos, Quem cria):** o print de página inteira não mostra o estado real.
- **Estados que não aparecem nos prints:** menu aberto, carrinho lateral, checkout com frete, erros de formulário, pedido confirmado, peça com fotos e variações, e tablet deitado.
