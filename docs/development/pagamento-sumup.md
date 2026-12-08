# Pagamento: SumUp

As donas já usam a **SumUp**, então ela é o meio de pagamento principal da loja nova, com o plugin oficial
[`sumup-payment-gateway-for-woocommerce`](https://wordpress.org/plugins/sumup-payment-gateway-for-woocommerce/)
(versão fixa no `scripts/setup.sh`). O **Mercado Pago** continua instalado como reserva
([pagamento-mercado-pago.md](pagamento-mercado-pago.md)); sem credenciais ele não aparece no checkout.

## Como fica para a cliente

Um método no checkout, **"Cartão ou Pix"**, e dentro dele a cliente escolhe (decisão das donas, 12/2026):

| Escolha | O que acontece |
|---|---|
| **Cartão de crédito ou débito** | até **4x sem juros** (tela do plugin: "Número de Parcelas"); a janela da SumUp abre só com cartão (e Google/Apple Pay, se ligados) |
| **Pix (5% de desconto)** | o total já sai com a linha "Desconto no Pix (5%)"; a janela da SumUp abre **só com Pix** |

Ao finalizar, abre a janela da SumUp por cima da página (opção "Abrir Pagamento em modal?" do plugin). Na página
da peça, abaixo do preço, aparecem o valor no Pix e as parcelas ("R$ X no Pix (5% de desconto)" e "ou 4x de R$ Y
sem juros no cartão").

### Desconto no Pix (mu-plugin `gilda-pix-desconto.php`)

No plugin da SumUp, cartão e Pix são um método só e a escolha acontece dentro da janela dela, depois que o valor já
foi definido; o plugin não sabe dar desconto só no Pix. Por isso a escolha vem antes, no nosso checkout:

- O desconto é sobre os **produtos** (depois dos cupons); o **frete não** tem desconto. Taxa: filtro `gilda_pix_discount_rate` (0.05).
- A janela da SumUp é filtrada pela escolha: **nunca** oferece cartão com o preço do Pix. Se a conta não tiver Pix,
  a janela fica sem método (por isso o teste com a conta conectada é obrigatório).
- **Rede de segurança:** quando a SumUp confirma o pagamento, o site consulta a cobrança. Se um pedido com desconto
  de Pix tiver sido pago com cartão (só mexendo no navegador), ele vai para **Em espera**, não para Processando,
  com uma nota para as donas cobrarem a diferença ou estornarem. Se não der para confirmar o método, o pedido segue
  normal com uma nota pedindo para conferir no painel da SumUp.
- O título do pagamento no pedido diz **"Pix (SumUp)"** ou **"Cartão de crédito ou débito (SumUp)"**.
- **A tela segue sozinha depois do pagamento:** o plugin deixa o QR Code do Pix na janela e não acompanha o
  pagamento, e o aviso da SumUp (webhook) entra numa fila de 60 s do WordPress. Com a janela aberta, a página
  pergunta ao site a cada 4 s (`wc-ajax=gilda_sumup_status`, com o número e a chave do pedido); o site confere a
  cobrança na SumUp (no máximo a cada 6 s por pedido, pelo mesmo caminho do aviso) e, pago, leva a cliente para
  "pedido recebido". No Pix, a janela avisa que a página segue sozinha depois do pagamento. Se a cliente já clicou
  em "Pagar" e fecha a janela, a página continua conferindo por 3 min (teste de 08/12/2026: o cartão foi aprovado em
  4x e a janela foi fechada 5 s depois, como se tivesse cancelado; o pedido estava certo como pago).
- Janela no estilo da loja e sem o "feito por SumUp" (opção `showFooter` da SumUp e CSS em `theme.css`).
- **Parcelas:** o plugin manda `showInstallments` como `"1"` (o WordPress converte `true` em `"1"`) e o script dele só
  aceita `true`/`"true"`, então o seletor de parcelas nunca aparecia no checkout clássico. O `checkout.js` corrige ao
  abrir a janela (só no cartão): `showInstallments: true` e `maxInstallments` da tela do plugin (4). Conferido em
  08/12/2026: o campo "Parcelas" aparece com 1 a 4.
- **Valor das parcelas:** o script atual da SumUp não calcula mais o valor (as opções vinham só "2 parcelas"). O
  `checkout.js` reescreve as opções com o total do pedido: "1x de R$ X (à vista)" e "Nx de R$ Y sem juros". Isso
  só é verdade com **"Repassar as taxas de cartão para pagamentos parcelados" desligado** na SumUp (Configurações →
  Pagamentos online), como está hoje: se as donas ligarem o repasse, o texto precisa mudar.
- Depois de "Pagar", enquanto a SumUp processa (a janela dela fica vazia), aparece "Processando o pagamento… não
  feche esta janela".
- Só aparece com a SumUp conectada e o "Ativar PIX?" ligado. Desligando o Pix no plugin, some a escolha e o desconto.

Os campos do cartão são da própria SumUp: o número do cartão vai direto para ela e nunca passa pelo nosso servidor.

**Sem a conta conectada, o método não aparece** (o plugin o mantém desligado e liga sozinho quando a conexão
dá certo). A semente só põe título, descrição, parcelas e Pix na primeira vez; depois, quem manda é a tela do plugin.

## O que muda em relação ao Mercado Pago

- **Estorno pelo painel da loja** (`gilda-sumup-refund.php`): o plugin oficial não estorna pelo WooCommerce (o botão
  "Reembolso" só registrava; teste de 08/12/2026). O método `sumup` foi trocado por uma classe que estende a do
  plugin e acrescenta o estorno pela API da SumUp (`POST /v1.0/merchants/{merchant_code}/payments/{transaction_id}/refunds`,
  sem corpo = total, `amount` em centavos = parcial), com a chave da conta conectada. "Reembolsar manualmente"
  continua só registrando (para quando o estorno foi feito no painel da SumUp). **Pix não tem estorno pela API**:
  no teste de 08/12/2026 a SumUp respondeu 409 ("Refund failed") com a venda paga. Por isso, para pedido de Pix o
  botão "via SumUp" não aparece (`can_refund_order`), a área de reembolso mostra como fazer, e o estorno é pelo
  app/site da SumUp, registrado depois com "Reembolsar manualmente". Estorno de cartão pela API: a testar.
- **Conexão sem chaves:** não há chave para colar. A dona clica em **Concluir configuração** no plugin, entra na SumUp
  dela e confirma. Ninguém precisa mandar senha nem chave.
- **Avaliação do plugin:** nota baixa no wordpress.org e reclamações recentes. Por isso a compra de teste abaixo é
  obrigatória antes da virada, e o Mercado Pago fica pronto como plano B.

## O que as donas fazem (uma vez)

1. Confirmar com a SumUp que a conta tem **pagamentos online** liberados (a maquininha sozinha não basta) e o **Pix**.
2. Confirmar as **taxas** de venda online (cartão à vista, parcelado e Pix) e o prazo de recebimento.
3. Confirmar que o parcelamento em 4x fica **sem juros para a cliente** (a taxa do parcelamento fica com a loja). Se a
   SumUp repassar juros para a cliente, o texto "sem juros" do site precisa mudar.
4. ~~Número de parcelas~~ e ~~desconto no Pix~~: decididos (4x sem juros, 5% no Pix).

## Conectar a conta (numa chamada, com a dona logada na SumUp)

1. **WooCommerce → Configurações → Pagamentos → SumUp** (`/wp-admin/admin.php?page=wc-settings&tab=checkout&section=sumup`).
2. **Concluir configuração**: abre a SumUp; a dona entra na conta dela e clica em **Conectar**. A SumUp gera as
   chaves sozinha e volta para o painel da loja.
3. Conferir: método ligado, título "Cartão ou Pix", **Parcelas** e **Ativar PIX?** marcados.

A conexão fica presa ao **endereço do site**. Conectada no endereço de teste (ngrok), precisa ser refeita no
domínio de produção no dia da virada.

## Testar antes de virar

A SumUp avisa o site quando um pagamento muda (webhook), então o teste precisa de um endereço público: o link
do ngrok ou o site de produção antes da virada (o `localhost` não recebe esses avisos).

- Compra com cartão: o pedido deve ir para **Processando** e o estoque baixar. Testar também em 4x e conferir que
  a janela **não** mostra Pix e mostra no máximo 4 parcelas, sem juros.
- Compra com Pix: o total tem "Desconto no Pix (5%)"; a janela mostra **só Pix**; o QR Code aparece; o pedido fica
  **Aguardando pagamento** até o Pix ser pago e depois vai sozinho para **Processando**, com a nota "Pagamento
  conferido: a SumUp registrou Pix". Se a nota disser que não deu para confirmar, ajustar a leitura do método em
  `gilda_pix_paid_method()` com o retorno real da SumUp.
- Estornar pelo painel da SumUp e marcar o pedido como reembolsado.
- Revisar o visual do widget (cartão e Pix) no celular e no computador.

Sem conta de teste (sandbox) da SumUp, o teste é com compras reais de valor baixo, estornadas em seguida.

## Roteiro da call de teste (8080 pelo túnel do ngrok)

Antes da call (quem roda o 8080):

1. Docker do projeto ligado e o túnel aberto **sempre no mesmo domínio** (o ngrok grátis dá um domínio fixo):
   `ngrok http --url=SEU-DOMINIO.ngrok-free.app 8080`. A conexão da SumUp fica presa a esse endereço; se ele
   mudar, é preciso conectar de novo.
2. O PC, o Docker e o túnel ficam ligados durante todo o teste: o Pix é confirmado por um aviso da SumUp ao site,
   às vezes minutos depois.
3. O túnel é protegido por chave (`gilda-tunnel.php`), mas deixa passar, sem a chave, só o que a SumUp chama direto:
   o aviso de pagamento (`wc-api=wc_gateway_sumup`) e a entrega/conferência das chaves na conexão
   (`/wp-json/sumup_connection/v1/connect` e `/validate`). O plugin valida os dois sozinho.
4. Peça de teste: **"Peça de teste (SumUp)"**, R$ 5, SKU `TESTE-SUMUP`, em `/product-page/teste-sumup/`.
   Visibilidade **Oculta** (fora da loja, da busca e do sitemap; só pelo link). Existe só no 8080.

Na call:

1. **Conectar:** quem é administrador abre WooCommerce → Configurações → Pagamentos → SumUp → **Concluir
   configuração**. Na tela da SumUp, **a dona digita o login dela** (controle remoto da tela, ou ela mesma no
   computador dela com uma conta de Gerente da loja criada para o teste). Login e senha da SumUp nunca por chat.
2. Conferir na tela do plugin: método ligado, **Número de Parcelas = 4**, **Ativar PIX?** marcado.
3. **Compras** pela peça de teste, com um CEP de Curitiba (entrega em mãos grátis), no celular e no computador:
   - **Pix:** total R$ 4,75 com "Desconto no Pix (5%)"; a janela mostra **só Pix**; pagar o QR Code; o pedido vai
     sozinho para **Processando** com a nota "Pagamento conferido: a SumUp registrou Pix".
   - **Cartão à vista** e **cartão em 4x:** a janela mostra só cartão (sem Pix), no máximo 4 parcelas e sem juros
     para a cliente; o pedido vai para **Processando**.
4. **Estornar** as compras pelo painel da SumUp e marcar os pedidos como **Reembolsado**: a peça de teste deve
   voltar ao estoque (`gilda-order-stock.php`). A cobrança Pix da SumUp veio sem `valid_until` no teste de 08/12/2026:
   sem validade, o pedido aguardando pagamento só é cancelado sozinho depois de 24 h (`gilda_sumup_unpaid_hours`).
5. Se alguma nota disser que "não deu para confirmar o método", guardar o número do pedido: ajusto a leitura do
   método (`gilda_pix_paid_method()` em `gilda-pix-desconto.php`) com o retorno real da SumUp.

Depois: a conta de Gerente da loja criada para o teste pode ser apagada. No dia da virada, conectar de novo no
domínio de produção.

## Ambiente local

O "Pagamento de teste (ambiente local)" continua ligado no local e nos testes ponta a ponta; ele não existe em
produção. Os testes não dependem da SumUp (sem conexão ela não aparece no checkout).
