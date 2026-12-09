# Antes de mandar para produção — GILDA;

O que falta para a loja nova substituir o Wix. Marque `[x]` conforme for fazendo.
O passo a passo técnico está em [deploy.md](deploy.md); o que depende das donas, em detalhe, em [requisitos-cliente.md](../requisitos-cliente.md).

## 1. Depende das donas (bloqueia o lançamento)

- [x] **Pagamento real:** o Wix Pagamentos não sai do Wix; elas continuam na **SumUp**. Conta conectada no 8080 e na Hostinger (08/12/2026), com até 4x sem juros, Pix e desconto de 5%. Falta só a dúvida do estorno de Pix (seção 2). Ver [pagamento-sumup.md](pagamento-sumup.md). Reserva: Mercado Pago ([pagamento-mercado-pago.md](pagamento-mercado-pago.md)).
- [x] **Hospedagem:** Hostinger Premium, com SSH e WP-CLI (08/12/2026). A loja está no endereço temporário da Hostinger, com a tela de manutenção ligada.
- [x] **Domínio e DNS:** transferido para a Hostinger em 09/12/2026 (provedor HSTDOMAINS no Registro.br, titular e domínio), com SSL e endereço oficial https://www.mundogilda.com.br; o Wix saiu do ar no domínio. Histórico: comprado pelo Wix, renova em 22/03/2027, sem e-mail no domínio. Falta o **acesso ao Registro.br** (titular). Plano: domínio direto no Registro.br (provedor "Nenhum"), apontado para a hospedagem. Ver [requisitos-cliente.md, item 2](../requisitos-cliente.md#2-domínio-e-dns-).
- [x] **E-mail da loja:** caixas clara@ e giulia@mundogilda.com.br na Hostinger; a loja envia por SMTP pela clara@, com SPF, DKIM e DMARC (09/12/2026). Teste chegou na caixa de entrada.
- [ ] **Textos legais:** preencher os `[PREENCHER]` de Termos de uso e de Trocas e devoluções (donas/advogado). Depois: publicar as páginas e ligar o aceite dos termos no checkout.
- [x] **Endereço de envio** recebido (é a casa delas: só no Remetente do plugin dos Correios, nunca no repositório nem no site). CEP confirmado.
- [x] **Postagem** em 3 dias úteis, já no cálculo do frete. **Entrega em mãos grátis** para CEP de Curitiba.
- [ ] **Correios:** elas têm contrato. Faltam usuário do Meu Correios, um **código de acesso à API novo** (gerar outro no CWS: o antigo foi exposto), cartão de postagem e número do contrato. E aceitar os termos do plugin dos Correios no painel (elas aceitam, não nós).
- [x] **Caixa de envio:** 30 × 22 × 13 cm, 0,564 kg (09/12/2026). Já no frete: o pacote é cotado no mínimo com o tamanho da caixa, e o peso dela entra uma vez por pedido.
- [x] **Peso de cada peça:** não vai ter peso individual (09/12/2026). Fica o peso estimado por tipo (camisa 0,35 kg, calça 0,55, bermuda 0,40, lenço 0,10) mais a caixa real (30×22×13 cm, 0,564 kg).
- [x] **Remetente da etiqueta:** CEP e telefone confirmados (09/12/2026). Digitar no plugin dos Correios, nunca no repositório.
- [ ] **Data de lançamento:** ainda sem data. O Wix já saiu do ar no domínio (09/12/2026); falta só a data para abrir a loja nova.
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
- [x] **Hostinger no ar** (endereço temporário): tema, mu-plugins, 5 plugins fixos, peças, páginas e capítulos carregados; bateria de segurança com 77 PASS (as 2 falhas são do modo staging). Atualizações por `./scripts/deploy-hostinger.sh` (só o que está commitado). Tela de manutenção ligada para visitantes (08/12/2026).
- [x] **SumUp conectada na Hostinger** (08/12/2026): Cartão ou Pix ligado, até 4x, Pix e desconto de 5%.
- [x] **Contas do painel na Hostinger:** Clara, Giulia e Yago como "Dona da loja", com senha aleatória que ninguém viu (08/12/2026). O administrador recupera a senha pelo e-mail do Yago.
- [x] Senhas das contas yago, clara e giulia geradas no servidor e mostradas só para o Yago (09/12/2026); o admin antigo foi removido e a conta yago é a administradora.
- [ ] **Compra de teste na Hostinger** com a peça de teste oculta (SKU `TESTE-SUMUP`, R$ 5). Cartão em 4x feito (pedido #185, 09/12/2026): pago na SumUp, tela "obrigada;" apareceu e o estorno pelo botão Reembolso funcionou. **Falta o Pix.**
- [ ] **Confirmação automática da SumUp:** no #185 o pedido ficou "Pendente" com o pagamento aprovado (nem a volta da cliente nem o aviso da SumUp aprovaram). Foi aprovado reenviando o aviso ao site. Log da SumUp ligado na Hostinger para achar a causa no teste do Pix; desligar no lançamento.
- [ ] hPanel: desligar as **atualizações automáticas de plugins** (as versões são fixas de propósito).
- [x] Hostinger: avisos de nova venda, pedido cancelado, pedido com falha e estoque baixo para a Clara e a Giulia (09/12/2026).
- [ ] Hostinger: remetente dos Correios digitado no plugin (endereço, CEP e telefone já confirmados).
- [x] Redirecionamentos das URLs antigas do Wix conferidos (09/12/2026). No domínio só valem depois de desligar a manutenção, que responde 503 para visitantes.
- [ ] Hostinger: **cron pelo hPanel** (as tarefas agendadas não podem depender de visitas) e conferir os backups.
- [x] Testar compra no cartão **em 4x** (feito na Hostinger, pedido #185, 09/12/2026): o seletor de parcelas não aparecia por um defeito do plugin (corrigido no `checkout.js`, 08/12/2026). Conferir com compra real que as 4x saem **sem juros** para a cliente.
- [ ] **Verificar estorno de Pix:** a SumUp recusou o estorno de Pix pela API (409, com a venda paga) e o painel web dela não mostra "Estornar" para Pix (só para cartão). Conferir no **app** da SumUp (Vendas → venda → ⋯) e confirmar com o **suporte** se existe estorno de Pix de venda online. Se não existir: definir a devolução manual (Pix da conta da loja para a cliente) e trocar o texto da janela do botão Reembolso e do guia das donas (hoje dizem "app ou site da SumUp").
- [ ] Devolver os Pix de teste (#747 e #742, R$ 4,75 cada) e registrar no painel com "Reembolsar manualmente".
- [ ] Depois do deploy: rodar `./scripts/security-check.sh https://www.mundogilda.com.br` e chegar em **0 FAIL e 0 WARN**.
- [ ] (Opcional) Ambiente de teste online para as donas aprovarem antes da virada.

## 3. Dia da virada

- [ ] Remetente dos Correios digitado no plugin (mesmo item da seção 2).
- [x] Avisos de pedido (nova venda, cancelado, com falha) para os e-mails da Clara e da Giulia (feito na Hostinger em 09/12/2026).
- [x] Contas da Clara e da Giulia como "Dona da loja", sem senha definida por nós (criadas na Hostinger em 08/12/2026; falta cada uma definir a senha, seção 2).
- [ ] WordPress da Hostinger em `production`, endereço oficial `https://www.mundogilda.com.br` e **desligar a manutenção** (Dados da loja → Site em manutenção).
- [ ] Desconectar a SumUp do 8080 (fica só a da produção) e apagar a peça de teste `TESTE-SUMUP`.
- [ ] Limpar os testes: apagar os pedidos de teste (#185 e outros feitos com a conta do Yago) e tirar o Yago da lista de Clientes das Análises, para os números começarem do zero.
- [x] `.htaccess` da Hostinger: bloco `GILDA cache` antes do bloco do WordPress deixa páginas (HTML) e API (JSON/XML) sem cache (`max-age=0`); imagens, CSS e JS continuam em cache (09/12/2026). Cópia do anterior em `~/backups/`. O bloco padrão da Hostinger tinha `ExpiresDefault "access plus 1 weeks"` e a CDN servia páginas velhas depois do deploy.
- [ ] Desligar o log da SumUp na Hostinger.

Detalhes de cada passo em [deploy.md, seção 8](deploy.md#8-virada-dia-d).

- [ ] Congelar o Wix e importar o estoque do dia, os clientes e os pedidos em aberto.
- [x] SumUp conectada na Hostinger e conferida depois da troca para https://www.mundogilda.com.br (09/12/2026).
- [ ] Fazer uma compra real de valor baixo no cartão e estornar pelo botão Reembolso do pedido (e, se definido, testar a devolução de Pix).
- [ ] Conferir que os e-mails chegam fora do spam, o frete, o cupom e o Pixel.
- [x] Domínio apontado para a Hostinger e redirecionamentos do Wix conferidos (09/12/2026; no domínio valem ao desligar a manutenção).
- [x] Registro.br: provedor HSTDOMAINS (Hostinger) no domínio e no titular, DNS da Hostinger (09/12/2026).
- [ ] Enviar o sitemap ao Search Console e manter o Wix ativo por alguns dias.
- [ ] Depois: manter a conta do Wix Payments até as últimas parcelas (por volta de março/2027), desligar a renovação automática do domínio no Wix e só então cancelar o plano do site.
