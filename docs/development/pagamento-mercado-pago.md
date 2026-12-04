# Pagamento: Mercado Pago (reserva)

> As donas decidiram continuar na **SumUp** ([pagamento-sumup.md](pagamento-sumup.md)). O Mercado Pago fica
> instalado como plano B: sem credenciais ele não aparece no checkout. Este guia vale se um dia precisarem trocar.

O Wix Pagamentos só funciona dentro do Wix; a alternativa pronta é o **Mercado Pago**, com o plugin oficial
[`woocommerce-mercadopago`](https://wordpress.org/plugins/woocommerce-mercadopago/) (versão fixa no `scripts/setup.sh`).

## Como fica para a cliente

Só o **checkout transparente**: a cliente paga dentro do site da GILDA; e **não precisa de conta no Mercado Pago**.

| Método | No checkout | Configuração (semente em `scripts/setup-store.php`) |
|---|---|---|
| Cartão de crédito ou débito | campos do cartão e parcelas na própria página | ligado; botão "Pagar com Mercado Pago" (que pede login) **desligado** |
| Pix | QR Code e "copia e cola" depois de finalizar | ligado |
| Checkout Pro ("Mercado Pago") | levaria a cliente para a página do Mercado Pago | **desligado** |

Os campos do cartão são do próprio Mercado Pago (embutidos na página): o número do cartão vai direto para eles e
nunca passa pelo nosso servidor.

**Sem credenciais, nenhum método do Mercado Pago aparece** (o plugin esconde). A semente só liga/desliga os
métodos na primeira vez; depois, quem manda é a tela do plugin.

## O que as donas fazem (uma vez)

1. Abrir conta **PJ** no Mercado Pago com o CNPJ **45.822.683/0001-09** e concluir a verificação.
2. Cadastrar uma **chave Pix** na conta do Mercado Pago (sem ela o Pix não é oferecido).
3. Decidir: parcelas (quantas, quantas sem juros, parcela mínima) e desconto no Pix.
4. Em [Suas integrações](https://www.mercadopago.com.br/developers/panel/app): **Criar aplicação** e copiar as
   credenciais de **teste** e de **produção** (*Public Key* e *Access Token* de cada uma).

## Colar as credenciais (quem tem o login de administrador)

> **Credenciais nunca vão para o repositório, para o `.env` versionado nem por chat.** Elas são coladas direto
> na tela do plugin, de preferência numa chamada com a dona logada no painel do Mercado Pago.

1. **WooCommerce → Mercado Pago** (`/wp-admin/admin.php?page=mercadopago-settings`).
2. Colar as credenciais de **teste** e as de **produção**. Deixar o plugin em **modo teste** até a compra de teste passar.
3. Conferir em **Cartão de crédito ou débito**: ligado, e o botão "Pagar com Mercado Pago" desligado. Em **Pix**:
   ligado e com o prazo do código. **Mercado Pago (Checkout Pro)**: desligado.
4. Desconto no Pix: campo de desconto do método **Pix** (em %). Parcelas sem juros: no painel do Mercado Pago
   (custos de parcelamento) e o número máximo de parcelas na tela do cartão, se a dona quiser limitar.

## Testar antes de virar

Com as credenciais de teste e o modo teste ligado:

- Comprar com um dos [cartões de teste do Mercado Pago](https://www.mercadopago.com.br/developers/pt/docs/checkout-api/integration-test/test-cards)
  (o nome do titular escolhe o resultado: aprovado, recusado…). O pedido deve ir para **Processando** e o estoque baixar.
- Gerar um Pix de teste: o QR Code aparece e o pedido fica **Aguardando pagamento** (no modo teste o Pix não se paga).
- Estornar a compra aprovada pelo pedido no painel (o plugin faz o estorno no Mercado Pago).
- Revisar o visual do formulário do cartão e da tela do Pix com os dados reais (sem credenciais o formulário não
  monta; o ajuste fino é feito nesse momento).

Depois, trocar para **produção**, fazer uma compra real de valor baixo e estornar (checklist do dia da virada).

## Ambiente local

O "Pagamento de teste (ambiente local)" continua ligado no local e nos testes ponta a ponta; ele não existe em
produção. Os testes não dependem do Mercado Pago (sem credenciais ele não aparece no checkout).
