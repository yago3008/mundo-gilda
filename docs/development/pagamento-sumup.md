# Pagamento: SumUp

As donas já usam a **SumUp**, então ela é o meio de pagamento principal da loja nova, com o plugin oficial
[`sumup-payment-gateway-for-woocommerce`](https://wordpress.org/plugins/sumup-payment-gateway-for-woocommerce/)
(versão fixa no `scripts/setup.sh`). O **Mercado Pago** continua instalado como reserva
([pagamento-mercado-pago.md](pagamento-mercado-pago.md)); sem credenciais ele não aparece no checkout.

## Como fica para a cliente

Um método só no checkout, **"Cartão ou Pix"**. Ao finalizar, abre o widget da SumUp (janela por cima da página,
opção "Abrir Pagamento em modal?" do plugin) com:

| Método | Configuração (semente em `scripts/setup-store.php` e tela do plugin) |
|---|---|
| Cartão de crédito (parcelado) ou débito | ligado; número de parcelas na tela do plugin (padrão do plugin: até 10x) |
| Pix | ligado ("Ativar PIX?"); depende de o Pix estar liberado na conta SumUp |
| Google Pay / Apple Pay | opções do plugin; dependem de cadastro extra na SumUp (não são necessárias) |

Os campos do cartão são da própria SumUp: o número do cartão vai direto para ela e nunca passa pelo nosso servidor.

**Sem a conta conectada, o método não aparece** (o plugin o mantém desligado e liga sozinho quando a conexão
dá certo). A semente só põe título, descrição, parcelas e Pix na primeira vez; depois, quem manda é a tela do plugin.

## O que muda em relação ao Mercado Pago

- **Estorno:** é feito no **painel da SumUp** (pelo app ou em me.sumup.com), não pelo pedido no WooCommerce: o
  plugin não tem estorno. Depois de estornar lá, marcar o pedido como **Reembolsado** no painel da loja.
- **Conexão sem chaves:** não há chave para colar. A dona clica em **Concluir configuração** no plugin, entra na SumUp
  dela e confirma. Ninguém precisa mandar senha nem chave.
- **Avaliação do plugin:** nota baixa no wordpress.org e reclamações recentes. Por isso a compra de teste abaixo é
  obrigatória antes da virada, e o Mercado Pago fica pronto como plano B.

## O que as donas fazem (uma vez)

1. Confirmar com a SumUp que a conta tem **pagamentos online** liberados (a maquininha sozinha não basta) e o **Pix**.
2. Confirmar as **taxas** de venda online (cartão à vista, parcelado e Pix) e o prazo de recebimento.
3. Decidir o **número máximo de parcelas**.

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

- Compra com cartão: o pedido deve ir para **Processando** e o estoque baixar. Testar também parcelado.
- Compra com Pix: o QR Code aparece no widget; o pedido fica **Aguardando pagamento** até o Pix ser pago e depois
  vai sozinho para **Processando**.
- Estornar pelo painel da SumUp e marcar o pedido como reembolsado.
- Revisar o visual do widget (cartão e Pix) no celular e no computador.

Sem conta de teste (sandbox) da SumUp, o teste é com compras reais de valor baixo, estornadas em seguida.

## Ambiente local

O "Pagamento de teste (ambiente local)" continua ligado no local e nos testes ponta a ponta; ele não existe em
produção. Os testes não dependem da SumUp (sem conexão ela não aparece no checkout).
