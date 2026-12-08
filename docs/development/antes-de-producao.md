# Antes de mandar para produção — GILDA;

O que falta para a loja nova substituir o Wix. Marque `[x]` conforme for fazendo.
O passo a passo técnico está em [deploy.md](deploy.md); o que depende das donas, em detalhe, em [requisitos-cliente.md](../requisitos-cliente.md).

## 1. Depende das donas (bloqueia o lançamento)

- [ ] **Pagamento real:** o Wix Pagamentos não sai do Wix; elas vão continuar na **SumUp** (plugin instalado, "Cartão ou Pix" configurado, aparece quando a conta for conectada). Faltam confirmar pagamentos online e Pix na conta, as taxas, o número de parcelas e conectar a conta. Ver [pagamento-sumup.md](pagamento-sumup.md). Reserva: Mercado Pago ([pagamento-mercado-pago.md](pagamento-mercado-pago.md)).
- [ ] **Hospedagem** escolhida (com SSH + WP-CLI) e quem paga.
- [ ] **Domínio e DNS:** comprado pelo Wix, renova em 22/03/2027, sem e-mail no domínio. Falta o **acesso ao Registro.br** (titular). Plano: domínio direto no Registro.br (provedor "Nenhum"), apontado para a hospedagem. Ver [requisitos-cliente.md, item 2](../requisitos-cliente.md#2-domínio-e-dns-).
- [ ] **E-mail da loja:** endereço remetente e um serviço de envio (Brevo ou Amazon SES) configurado no DNS, para não cair no spam.
- [ ] **Textos legais:** preencher os `[PREENCHER]` de Termos de uso e de Trocas e devoluções (donas/advogado). Depois: publicar as páginas e ligar o aceite dos termos no checkout.
- [x] **Endereço de envio** recebido (é a casa delas: só no Remetente do plugin dos Correios, nunca no repositório nem no site). Falta confirmar o CEP (usamos 82015-384).
- [x] **Postagem** em 3 dias úteis, já no cálculo do frete. **Entrega em mãos grátis** para CEP de Curitiba.
- [ ] **Correios:** elas têm contrato. Faltam usuário do Meu Correios, código de acesso à API, cartão de postagem e número do contrato. E aceitar os termos do plugin dos Correios no painel (elas aceitam, não nós).
- [ ] **Peso e medidas** de cada peça embalada (a resposta foi "bem leve"; o frete ainda usa valores provisórios).
- [x] **Nota fiscal:** não emitem. O envio sai com a declaração de conteúdo eletrônica (DC-e), já ligada no plugin dos Correios.

## 2. Do nosso lado

- [x] Guia de deploy completo: tema `gilda` incluído (antes ele copiava só os mu-plugins), todos os passos de carga do `setup.sh` e os scripts aceitando `GILDA_DATA_DIR` / `GILDA_LEGAL_DIR` fora do Docker.
- [x] Bateria de segurança no local: **78 PASS, 0 FAIL**. O único aviso é "HTTP sem TLS", normal no local (sem HTTPS); some ao rodar contra o site real.
- [x] Testes ponta a ponta: **19 de 19** passando (cadastro, login, compra completa, frete, cupom, filtros, painel das donas).
- [x] Plugin do Mercado Pago instalado (versão fixa no `setup.sh`) e semente: cartão e Pix ligados, Checkout Pro e botão de login desligados.
- [x] Plugin da SumUp instalado (versão fixa no `setup.sh`) e semente: título "Cartão ou Pix", até 4x e Pix ligados.
- [x] Escolha Cartão (até 4x sem juros) / Pix (5% de desconto) no checkout, valor no Pix e parcelas na página da peça, e pedido com desconto de Pix pago com cartão vai para "Em espera" (`gilda-pix-desconto.php`).
- [x] SumUp conectada no 8080 (ngrok): Pix pago e confirmado sozinho (#742 e #747), desconto de 5%, janela só com o método escolhido, tela que segue para "obrigada;", visual da janela no estilo da loja e estoque devolvido ao reembolsar (08/12/2026).
- [x] **Estorno de cartão pelo painel funciona:** #793 (cartão à vista, R$ 5,00, com a verificação do banco) estornado pelo botão **Reembolso** em 08/12/2026: nota "Estorno feito na SumUp", Reembolsado, peça de volta ao estoque.
- [ ] Testar compra no cartão **em 4x**: o seletor de parcelas não aparecia por um defeito do plugin (corrigido no `checkout.js`, 08/12/2026). Conferir com compra real que as 4x saem **sem juros** para a cliente.
- [ ] **Verificar estorno de Pix:** a SumUp recusou o estorno de Pix pela API (409, com a venda paga) e o painel web dela não mostra "Estornar" para Pix (só para cartão). Conferir no **app** da SumUp (Vendas → venda → ⋯) e confirmar com o **suporte** se existe estorno de Pix de venda online. Se não existir: definir a devolução manual (Pix da conta da loja para a cliente) e trocar o texto da janela do botão Reembolso e do guia das donas (hoje dizem "app ou site da SumUp").
- [ ] Devolver os Pix de teste (#747 e #742, R$ 4,75 cada) e registrar no painel com "Reembolsar manualmente".
- [ ] Depois do deploy: rodar `./scripts/security-check.sh https://www.mundogilda.com.br` e chegar em **0 FAIL e 0 WARN**.
- [ ] (Opcional) Ambiente de teste online para as donas aprovarem antes da virada.

## 3. Dia da virada

- [ ] Remetente dos Correios: preencher `STORE_SENDER_*` no servidor (ou digitar no painel do plugin). **Nunca** num arquivo versionado.
- [ ] Avisos de pedido (nova venda, cancelado, com falha) para os e-mails da Clara e da Giulia: painel → E-mails.
- [ ] Contas da Clara e da Giulia como "Dona da loja", sem senha definida por nós; mandar o link de "Esqueci minha senha".

Detalhes de cada passo em [deploy.md, seção 8](deploy.md#8-virada-dia-d).

- [ ] Congelar o Wix e importar o estoque do dia, os clientes e os pedidos em aberto.
- [ ] Conectar a SumUp no domínio de produção (a conexão é presa ao endereço do site).
- [ ] Fazer uma compra real de valor baixo no cartão e estornar pelo botão Reembolso do pedido (e, se definido, testar a devolução de Pix).
- [ ] Conferir que os e-mails chegam fora do spam, o frete, o cupom e o Pixel.
- [ ] Baixar o TTL do DNS um dia antes, apontar o domínio e conferir os redirecionamentos das URLs antigas do Wix.
- [ ] No Registro.br, no mesmo dia: provedor de serviços → "Nenhum" e DNS apontando para a hospedagem (trocar o provedor antes pode tirar o Wix do ar).
- [ ] Enviar o sitemap ao Search Console e manter o Wix ativo por alguns dias.
- [ ] Depois: manter a conta do Wix Payments até as últimas parcelas (por volta de março/2027), desligar a renovação automática do domínio no Wix e só então cancelar o plano do site.
