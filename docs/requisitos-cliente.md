# O que precisamos da GILDA;

Tudo o que falta pedir, confirmar ou decidir com as donas para a loja nova entrar no ar.
Atualizado em 04/12/2026 (respostas das donas em 12/2026).

> **Privacidade:** o endereço de envio é a casa das donas e os e-mails são pessoais. Nenhum dos dois entra neste repositório nem aparece no site: o endereço fica só no Remetente do plugin dos Correios (etiqueta), e os e-mails só nas configurações da loja e nas contas do painel.

**Prioridade**
- 🔴 **Bloqueia o lançamento:** sem isso a loja não vende de verdade.
- 🟡 **Importante:** dá pra lançar sem, mas faz falta logo.
- 🟢 **Pode vir depois.**

> **Dica para a conversa:** quase tudo do Wix sai do **painel do Wix** (o "Dashboard" que elas usam para gerenciar a loja). Uma chamada de 30 a 40 minutos com uma delas compartilhando a tela resolve a maior parte. Os itens marcados com 🖥️ são do painel.

---

## Resumo rápido

| # | Item | Prioridade | Com quem / onde |
|---|---|---|---|
| 1 | Forma de pagamento | 🔴 (vão continuar na SumUp; falta conectar a conta) | Conta SumUp delas |
| 2 | Domínio e DNS (`mundogilda.com.br`) | 🔴 (comprado pelo Wix; falta o acesso ao Registro.br) | Registro.br, conta do titular |
| 3 | Hospedagem do site novo (escolha e pagamento) | 🔴 | Decisão delas (custo mensal) |
| 4 | Endereço completo de envio | ✅ recebido | Elas |
| 5 | Peso de cada peça (caixa de envio ✅) | 🟡 | Elas (balança) |
| 6 | Fotos dos produtos | 🔴 | Arquivos originais ou autorização |
| 7 | Textos legais (privacidade, trocas, termos) | 🔴 | Elas / contador / advogado |
| 8 | E-mail que envia as mensagens da loja | 🔴 (avisos de pedido ✅) | Elas + acesso ao DNS |
| 9 | Contrato com os Correios (se houver) | 🟡 | 🖥️ app Meu Frete com Correios |
| 10 | Nota fiscal: emitem? por qual sistema? | ✅ não emitem | Elas / contador |
| 11 | Lista de clientes e pedidos antigos | 🟡 | 🖥️ exportação do Wix |
| 12 | Meta (Facebook/Instagram): acesso e catálogo | 🟡 | Gerenciador de Negócios da Meta |
| 13 | Data da virada e cancelamento do Wix | 🟡 | Decisão delas |
| 14 | Quem vai usar o painel novo (usuários) | ✅ Clara e Giulia | Elas |
| 15 | Decisões de loja (frete grátis, parcelas, desconto no Pix...) | 🟡 | Decisão delas |
| 16 | Apps do Wix que talvez estejam em uso | 🟢 | 🖥️ Wix |
| 17 | Carrossel da home | 🟢 | Decisão delas |
| 18 | Conteúdo das páginas institucionais | 🟢 | Elas |
| 19 | Arquivos originais do Instagram (fotos, vídeos, ilustrações) | 🟡 | Elas / fotógrafo |

---

## 1. Pagamento 🔴

**O que já existe na loja nova:** só um pagamento de teste, que nunca aparece no site real.

**Perguntar / pedir**
- [x] Qual provedor está ligado hoje no Wix? **Wix Pagamentos** (resposta de 12/2026), que não funciona fora do Wix.
- [x] Elas já usam a **SumUp** e querem continuar nela (12/2026): plugin oficial instalado e configurado ("Cartão ou Pix"). Passo a passo em [pagamento-sumup.md](development/pagamento-sumup.md). O **Mercado Pago** fica instalado como reserva ([pagamento-mercado-pago.md](development/pagamento-mercado-pago.md)).
- [ ] Confirmar com a SumUp: pagamentos online e Pix liberados na conta, taxas de venda online e prazo de recebimento.
- [x] Parcelas: **até 4x sem juros** no cartão. Desconto no Pix: **5%** (12/2026). Já configurado; falta confirmar com a SumUp que as 4x ficam sem juros para a cliente.
- [ ] Conectar a conta SumUp no plugin, numa chamada com uma das donas logada na SumUp.
- [ ] Querem também **boleto**? A SumUp oferece, dependendo da conta (hoje a opção "Cartão" não mostra boleto).
- [x] **Wix Pagamentos** (visto em 04/12/2026): as vendas passaram pela conta "Gilda Alfaiataria LTDA" até 12/11/2026, com repasses em dia. Ainda há **parcelas a receber até por volta de março/2027** (vendas em 4x). A conta ligada ao site atual ("Gilda LTDA") não tem vendas e está com as transferências **em espera**.
- [ ] Clicar em **"Concluir configuração"** nas duas contas do Wix Payments, para nenhuma parcela ou venda ficar presa.
- [ ] Não fechar a conta do Wix Payments antes da última parcela. Antes de cancelar o plano do site, confirmar com o suporte do Wix que as parcelas seguem caindo.

**Por quê:** sem isso a loja não recebe dinheiro.

---

## 2. Domínio e DNS 🔴

- [x] Onde está: **comprado pelo Wix**, que é o "provedor de serviços" do domínio no Registro.br. O dono é o **titular** (CPF ou CNPJ) no Registro.br. **Renova em 22/03/2027** (a última renovação foi há mais de 60 dias, então a troca de provedor já é permitida).
- [ ] **Acesso ao Registro.br** com o login do titular. O e-mail de recuperação aparece nos dados do registrante, no Wix (Domínios → ⋯).
- [x] DNS hoje (no Wix): só o site. Registros A com os IPs do Wix e `www` → `cdn3.wixdns.net`.
- [x] E-mail no domínio: **não têm**. Nada para migrar.
- [ ] Desligar a **renovação automática** do domínio no Wix antes de 22/03/2027, depois que o acesso ao Registro.br estiver garantido.

**Plano:** o domínio fica direto no Registro.br (provedor "Nenhum", cerca de R$ 40 por ano), separado da hospedagem. **Não** usar o domínio grátis da Hostinger nem transferir para lá: o domínio voltaria a ficar preso à hospedagem. Na virada, trocar o provedor e o DNS no mesmo dia (trocar o provedor antes pode tirar o site atual do ar).

**Por quê:** pra apontar o domínio para o site novo no dia da virada, sem ficar fora do ar e sem perder e-mail.

---

## 3. Hospedagem 🔴

- [ ] Aprovar a hospedagem do site novo e quem paga (cartão/conta delas, com a gente como administrador técnico).
  - Faixa de custo para uma loja desse tamanho: **de R$ 30 a R$ 150 por mês**, dependendo do serviço. Vamos levar 2 ou 3 opções.
- [ ] Querem um ambiente de teste online (ex.: `teste.mundogilda.com.br`) para elas aprovarem antes da virada?

---

## 4. Endereço de envio 🔴

**O que já temos:** Curitiba/PR, CEP 82015-384 (tirado do rodapé do site atual).

- [x] **Rua, número, complemento e bairro** de onde saem as encomendas. Recebido. No local já está no Remetente do plugin dos Correios; em produção, `STORE_SENDER_*` no servidor ou digitado no painel do plugin. O rodapé continua mostrando só cidade e CEP.
- [ ] Confirmar se o CEP da casa é mesmo o **82015-384** (o que usamos, tirado do rodapé antigo). Ele é a origem do frete.
- [ ] Telefone e e-mail que vão como **remetente** nas etiquetas.
- [x] Razão social e CNPJ confirmados: **GILDA ALFAIATARIA LTDA, 45.822.683/0001-09** (o 45.822.638 que usávamos tinha os dígitos trocados e era inválido).

---

## 5. Peso e medidas das peças 🔴

**O que já existe:** valores provisórios por categoria. Por isso o frete calculado hoje é aproximado.

O Wix não tinha esses dados cadastrados. Precisamos de **cada peça já embalada do jeito que vai pro correio**:

| Produto | Peso (kg) | Comprimento (cm) | Largura (cm) | Altura (cm) |
|---|---|---|---|---|
| Camisa Grão | | | | |
| Camisa Casulo | | | | |
| Calça Torra | | | | |
| Calça Asas | | | | |
| Bermuda Envolto | | | | |
| Lenço Manacá | | | | |
| Lenço oitenta-e-oito | | | | |

- [x] **Caixa de envio padrão:** 30 × 22 × 13 cm, 0,564 kg (recebido em 09/12/2026, já no cálculo do frete). Falta só o peso de cada peça.
- [x] **Prazo de postagem:** 3 dias úteis (já somado ao prazo dos Correios).
- [ ] Peso e medidas: a resposta foi "bem leve". Ainda precisamos de uma peça de cada tipo pesada já embalada e da medida da embalagem.

---

## 6. Fotos dos produtos 🔴

- [ ] Enviar as **fotos originais em alta resolução** (Drive/WeTransfer), **ou**
- [ ] Autorizar a gente a importar as fotos que já estão no Wix. Já temos o script pronto; a qualidade é a mesma que aparece no site hoje.
- [ ] Fotos dos editoriais (Capítulos, Quem Cria, banner da home), se forem usadas no layout novo.

---

## 7. Textos legais 🔴

A loja precisa ter estas páginas no ar. A LGPD e o Código de Defesa do Consumidor exigem:
- [ ] **Política de privacidade** (quais dados coletam: nome, CPF, endereço, e-mail, Pixel da Meta etc.).
- [ ] **Trocas e devoluções:** prazo (mínimo legal de **7 dias** de arrependimento em compra online), quem paga o frete da troca, condições das peças.
- [ ] **Termos de uso / condições de venda.**
- [ ] **Política de frete:** prazos, áreas atendidas, o que fazer em caso de extravio.

> **Rascunhos prontos** em [docs/legal/](legal/) para elas (ou o contador/advogado) revisarem. O que depende delas está marcado com **[PREENCHER]**; o resumo está em [docs/legal/README.md](legal/README.md). O banner de cookies já existe e o Meta Pixel só dispara depois do aceite.

---

## 8. E-mails da loja 🔴

A loja manda e-mails automáticos (conta criada, pedido recebido, senha, código de rastreio).

- [ ] De qual endereço eles saem? Elas responderam com os Gmail delas. Para não cair no spam, o ideal continua sendo um endereço do domínio (`loja@mundogilda.com.br`), com o serviço de envio configurado no DNS.
- [x] Quem recebe o aviso de **"novo pedido"**: as duas (Clara e Giulia). Configurado em nova venda, pedido cancelado e pedido com falha.
- [ ] Precisamos de acesso ao DNS (item 2) para configurar um serviço de envio (ex.: Brevo ou Amazon SES), pra **não cair no spam**. Do Gmail não dá pra fazer isso de forma confiável. Como elas não têm e-mail no domínio, os registros de envio (SPF e DKIM) são criados do zero, sem risco de quebrar nada.

---

## 9. Contrato com os Correios 🟡

**O que já existe:** PAC e SEDEX com cotação real **sem contrato** (tabela de balcão). Já funciona.

**Descobrimos que:** no Wix elas usam o app **"Meu Frete com Correios"**, e hoje **ele não está calculando frete**. Testamos com CEPs de São Paulo e de Curitiba e a resposta foi "Não há opções de entrega". No checkout aparece "Entrega: Sem taxa". **Vale avisar**, porque elas podem estar enviando sem cobrar frete.

- [x] Têm contrato com os Correios (resposta: sim).
- [ ] 🖥️ Qual o plano do app Meu Frete: **Básico** (sem contrato) ou **Pro** (com contrato próprio)?
- [ ] Se têm contrato com os Correios, passar:
  - usuário do **Meu Correios** (CNPJ/login)
  - **código de acesso à API** (gerado no portal CWS dos Correios)
  - número do **cartão de postagem** e do **contrato**
- [ ] Com contrato, o frete fica mais barato e dá pra gerar **etiqueta e código de rastreio automáticos**.
- [ ] Aceitar os **termos de uso** do plugin dos Correios no painel. Isso é decisão delas: não aceitamos por elas.
- [ ] Querem também a **J&T** (o app do Wix oferece)?

---

## 10. Nota fiscal 🟡

- [x] Emitem **NF-e**? **Não.** O envio sai com a **declaração de conteúdo eletrônica (DC-e)** do plugin dos Correios (já ligada; vale quando a pré-postagem com contrato estiver ativa).
- [ ] Se usam Bling ou Tiny, dá pra integrar com a loja: os pedidos entram sozinhos e a nota sai com o CPF do cliente, que **o checkout novo já pede**.
- [ ] Se não emitem nota, o plugin dos Correios emite a **declaração de conteúdo eletrônica (DC-e)** para o envio.

---

## 11. Clientes e pedidos antigos 🟡

- [ ] 🖥️ **Exportar a lista de clientes/contatos** do Wix (CSV).
  - As **senhas não saem do Wix**. No primeiro acesso, cada cliente usa "Esqueci minha senha". Podemos mandar um e-mail convidando a criar a senha nova.
  - Só podemos mandar e-mail de marketing pra quem **aceitou receber** (LGPD). Conferir se o Wix marca isso na exportação.
- [ ] 🖥️ **Exportar os pedidos** do Wix (CSV). Serve pra:
  - o cupom **`primeiracompra`** não valer pra quem **já comprou no Wix** (hoje a loja nova só conhece compras feitas nela);
  - manter o histórico.
- [ ] 🖥️ Existem **outros cupons** ativos no Wix além de `primeiracompra`? Quais e com quais regras?
- [ ] Algum **pedido em aberto** no dia da virada (pago e ainda não enviado)? Esses terminam no Wix.

---

## 12. Meta (Facebook/Instagram) 🟡

**O que já existe:** o **Pixel** da loja nova usa o mesmo ID do site atual (`2143468076438110`), pegamos do site. Os anúncios continuam contando visitas, carrinho e compras.

- [ ] **Conversions API** (deixa a medição de vendas mais precisa): elas geram um **token** no **Gerenciador de Eventos** da Meta e mandam pra gente. Ou nos dão acesso de parceiro ao Gerenciador de Negócios.
- [ ] Usam **loja no Instagram / catálogo** (marcar produtos nas fotos)? Se sim, o catálogo hoje vem do Wix e vai precisar ser religado na loja nova.
- [ ] Usam **Google Analytics**, **Google Search Console** ou **Google Merchant Center**? Se usam, pedir acesso.

---

## 13. Virada e cancelamento do Wix 🟡

- [ ] **Data desejada** de lançamento. Melhor evitar datas de campanha (Black Friday, Natal).
- [ ] Data de **renovação do plano do Wix**, pra não pagar mais um ciclo à toa. (O domínio renova em 22/03/2027; a data do plano do site ainda falta.)
- [ ] **Desligar o Wix por volta de março/2027**, quando caem as últimas parcelas do Wix Pagamentos e vence o domínio. O site novo pode entrar no ar antes disso.
- [ ] Combinar um **congelamento**: do dia da exportação final até a virada, não cadastrar produtos nem mudar estoque no Wix (ou avisar a gente).
- [ ] Manter o Wix ativo uns dias depois, só pra consulta, antes de cancelar?

---

## 14. Quem vai usar o painel 🟡

- [x] Quem acessa o painel: **Clara Brotto** e **Giulia**. Contas criadas no local como "Dona da loja"; elas definem a senha pelo "Esqueci minha senha" (ninguém digita senha por elas). Em produção, criar de novo no dia D.
- [ ] O que cada uma faz: só pedidos e estoque, ou também editar textos, fotos e preços?
- [ ] Querem um **treinamento** (gravado) de como cadastrar produto, dar baixa em pedido e imprimir etiqueta?

---

## 15. Decisões de loja 🟡

- [x] **Frete grátis:** só em Curitiba, com entrega em mãos. Feito: para CEP de Curitiba o checkout e o simulador mostram **Entrega em mãos (Curitiba) · Grátis**, além de PAC e SEDEX. Não é "retirada" (a retirada mostraria o endereço da casa).
- [ ] **Compra sem cadastro:** está liberada (ajuda a vender mais). Concordam?
- [ ] **Avaliações de produtos:** o Wix tem o app de avaliações instalado. Usam? Querem avaliações no site novo? (hoje desligado)
- [ ] **WhatsApp:** querem botão de atendimento? Qual número? (o rodapé atual mostra 41 99100-8303)
- [ ] **Login com Google:** querem ter?
- [ ] **Estoque baixo:** com quantas peças querem receber aviso? (hoje: 1)

---

## 16. Apps do Wix que encontramos 🟢

Vimos esses apps ligados no site atual. Precisamos saber se **usam de verdade**, pra decidir se recriamos:

- [ ] **ShoutOut:** e-mail marketing antigo do Wix. Mandam newsletter? Para quantos contatos?
- [ ] **Growth Garage Dropshipping BM:** app de dropshipping. Ainda usam? Parece que sobrou instalado.
- [ ] **Wix Forms:** algum formulário de contato no site?
- [ ] **Wix Reviews:** ver item 15.

---

## 17. Carrossel da home 🟢

O pedido inicial delas foi um carrossel igual ao do janafavoreto. Ficou entre:
- [ ] **Banner grande do topo** (fotos em tela cheia trocando), e/ou
- [ ] **Faixa de avisos rolando** (ex.: "Frete grátis acima de…", "Cupom primeiracompra").

Confirmar qual (ou os dois) e mandar as **fotos e frases** de cada slide.

---

## 18. Conteúdo das páginas 🟢

O conteúdo atual (Quem Cria, Capítulos / Livro GILDA;) pode ser reaproveitado. Confirmar:
- [ ] Querem revisar ou atualizar os textos?
- [ ] Logo em arquivo vetorial (SVG ou PDF) e a borboleta 88.
- [ ] Fontes da marca (se tiverem as licenças).

---

## 19. Arquivos originais do Instagram (fotos, vídeos e ilustrações) 🟡

O Instagram delas ([@gildapontoevirgula](https://www.instagram.com/gildapontoevirgula/)) tem material ótimo pro site. Mas o Instagram reduz tudo (fotos até 1080 px, vídeos em 720 px). Algumas fotos que vieram do Wix já estão em baixa resolução, e a gente teve que trocar fotos principais por isso. Então o pedido é dos **arquivos originais**, em vez de baixar do Instagram:

**Vídeos (originais em melhor resolução, sem a música do Instagram se possível)**
- [ ] **"Ritual Brasileiro. Vista o seu próprio capítulo."** (8/nov): livro com marcador GILDA; e café. Seria usado em loop, sem som, na história do Capítulo 3.
- [ ] **"A peça que você vê. Os detalhes que fazem você querer vestir."** (27/set) e **"Camisa GRÃO; A camisa que transforma o básico em especial"** (21/set). Seriam vídeos curtos na página da Camisa Grão e da Calça Torra.
- [ ] **"Clara mostra como a Calça Torra pode ganhar novas versões"** (20/out). Seria um bloco "Como usar" na página da Calça Torra.
- [ ] **"Um novo capítulo, escrito à sua maneira. Em breve."** (22/nov). Perguntar o que é: próximo capítulo? vale-presente? Dá pra preparar a página.

**Fotos**
- [ ] **Camisa Grão em still** (a peça sozinha sobre fundo marrom, carrossel de 15/set). Seria a foto principal do produto na loja.
- [ ] Ensaio completo do **Ritual Brasileiro** em alta (as fotos do Capítulo 3 no Wix têm só 1023 px).
- [ ] Carrossel **"O café começa em flor"** (9/set) e a foto em preto e branco (13/set).
- [ ] Fotos de produto de todas as peças (frente, costas, detalhe), se existirem.

**Ilustrações**
- [ ] Os desenhos dos destaques ("elas usam", "sobre nós", calças, camisas, lenços, bermudas), **em vetor (SVG/PDF/AI) ou PNG grande com fundo transparente**. Seriam ícones das categorias no menu e nos filtros, e a ilustração das criadoras entraria na Quem Cria.

**Autorização**
- [ ] Ok para usar no site as fotos de quem aparece nos posts (modelos e a própria Clara), e o crédito do fotógrafo, se precisar.

---

## Já resolvido sem precisar delas

Pra elas saberem o que já está pronto:
- Cadastro, login e recuperação de senha de clientes.
- Checkout com CPF, CEP que preenche o endereço sozinho, número, bairro e celular.
- Os 7 produtos com cores, tamanhos e estoque copiados do Wix.
- Cupom `primeiracompra`: 10%, só na primeira compra.
- Frete PAC e SEDEX com cálculo na página do produto, no carrinho e no checkout.
- Página de rastreio de encomenda.
- E-mails automáticos da loja.
- Links antigos do Wix redirecionando para as páginas novas (Google e links compartilhados continuam funcionando).
- Pixel da Meta com o mesmo ID de hoje.
