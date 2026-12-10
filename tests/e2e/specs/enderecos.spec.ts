import { test, expect, type Locator, type Page } from '@playwright/test';
import { AdminApi } from '../helpers/admin';
import { checkoutData, strongPassword, uniqueEmail } from '../helpers/env';
import { deleteMessagesTo } from '../helpers/mailpit';
import { CUSTOMER_PASSWORD, PRODUCT_SLUG, PRODUCT_URL, buyNowByUrl, choosePaymentAndPlaceOrder, pickInStockVariation, waitForCheckout, type Variation } from '../helpers/shop';

// Checkout o mais simples possível para quem tem conta:
// - cadastro com CPF (gilda-account-fields), telefone em Detalhes da conta;
// - vários endereços de entrega com apelido (gilda-enderecos) e o seletor no checkout;
// - quem tem tudo salvo cai direto na etapa 3 "Pagamento" e só escolhe frete e pagamento.
// CEPs públicos (Av. Paulista, centro de Curitiba e do Rio); CPF de teste e números fictícios.
test.describe.configure({ mode: 'serial' });

const email = uniqueEmail('enderecos');
const password = strongPassword();
const NOME = `${checkoutData.firstName} ${checkoutData.lastName}`;
const CASA = { apelido: 'Minha casa', cep: '01310-100', numero: '1000', cidade: /s[ãa]o paulo/i, bairro: 'Bela Vista' };
const MAE = { apelido: 'Casa da minha mãe', cep: '80010-000', numero: '50', cidade: /curitiba/i, bairro: 'Centro' };
const TRABALHO = { apelido: 'Trabalho', cep: '20040-020', numero: '77', cidade: /rio de janeiro/i, bairro: 'Centro' };
// Entrega em mãos é só para Curitiba: aparece com o endereço da mãe e some com o de São Paulo.
const EM_MAOS = /entrega em m[ãa]os/i;

let api: AdminApi;
let productId: number;
let variation: Variation;
let originalStock: number | null = null;

test.beforeAll(async () => {
  api = await AdminApi.login();
  productId = (await api.productBySlug(PRODUCT_SLUG)).id;
});

test.afterAll(async () => {
  if (variation && originalStock !== null) {
    await api.setVariationStock(productId, variation.variation_id, originalStock);
  }
  await api.cleanup([email]);
  await api.dispose();
  await deleteMessagesTo([email]);
});

test.beforeEach(async ({ page }, testInfo) => {
  if (/^(cadastro|visitante)/.test(testInfo.title)) return; // cria a conta / compra sem conta
  await page.goto('/minha-conta/');
  const form = page.locator('form').filter({ has: page.getByRole('button', { name: /^(acessar|entrar|login)$/i }) });
  await form.getByRole('textbox', { name: /usu[áa]rio|e-?mail/i }).fill(email);
  await form.getByRole('textbox', { name: /^senha/i }).fill(password);
  await form.getByRole('button', { name: /^(acessar|entrar|login)$/i }).click();
  await expect(page.locator('body')).toHaveClass(/\blogged-in\b/);
});

const enderecosUrl = '/minha-conta/enderecos/';

/** Aviso do WooCommerce (o WordPress troca as aspas retas por curvas). */
function aviso(page: Page, texto: string): Locator {
  const re = texto.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/"/g, '["“”]');
  return page.getByText(new RegExp(re));
}

function cartao(page: Page, apelido: string): Locator {
  return page.locator('.gilda-endereco').filter({ has: page.getByRole('heading', { name: apelido, exact: true }) });
}

/** CEP com máscara: digitado tecla a tecla. Espera a cidade vir do preenchimento automático. */
async function digitarCep(page: Page, input: Locator, cep: string, cidade: Locator, esperado: RegExp) {
  await input.fill('');
  await input.pressSequentially(cep.replace(/\D/g, ''), { delay: 30 });
  await input.blur();
  await expect(cidade, 'cidade preenchida pelo CEP').toHaveValue(esperado, { timeout: 20_000 });
}

async function adicionarNaConta(page: Page, e: typeof CASA) {
  await page.goto(enderecosUrl);
  await page.getByRole('link', { name: 'Adicionar endereço' }).click();
  await expect(page.getByRole('heading', { name: 'Novo endereço' })).toBeVisible();
  await page.getByRole('textbox', { name: /apelido do endere[çc]o/i }).fill(e.apelido);
  await digitarCep(page, page.getByRole('textbox', { name: /^CEP/ }), e.cep, page.locator('#shipping_city'), e.cidade);
  await expect(page.locator('#shipping_address_1'), 'rua preenchida pelo CEP').not.toHaveValue('');
  await expect(page.locator('#shipping_neighborhood'), 'bairro do CEP (e não o do perfil)').toHaveValue(e.bairro);
  await page.getByRole('textbox', { name: /^N[úu]mero/ }).fill(e.numero);
  await page.getByRole('button', { name: 'Salvar endereço' }).click();
  await expect(aviso(page, `Endereço "${e.apelido}" salvo.`)).toBeVisible();
  await expect(cartao(page, e.apelido)).toContainText(e.cep);
}

/** Abre o checkout com 1 peça (sem digitar nada). */
async function irAoCheckout(page: Page) {
  await page.goto(PRODUCT_URL);
  if (!variation) {
    variation = await pickInStockVariation(page);
    originalStock = (await api.variation(productId, variation.variation_id)).stock_quantity;
    await api.setVariationStock(productId, variation.variation_id, 50);
  }
  await buyNowByUrl(page, variation.variation_id);
  await waitForCheckout(page);
}

const etapaPagamento = (page: Page) => page.getByRole('heading', { name: 'Pagamento', exact: true });
const seletor = (page: Page) => page.getByRole('group', { name: 'Entregar em' });
const opcao = (page: Page, nome: string | RegExp) => seletor(page).getByRole('radio', { name: nome });

/** Da etapa Pagamento, "Alterar" o endereço de entrega (volta para a etapa Entrega). */
async function alterarEntrega(page: Page) {
  await page.getByRole('button', { name: /alterar endere[çc]o de entrega/i }).click();
  await expect(page.getByRole('heading', { name: 'Endereço de entrega' })).toBeVisible();
}

async function continuarParaPagamento(page: Page) {
  await page.getByRole('button', { name: /^continuar para o pagamento$/i }).click();
  await expect(etapaPagamento(page)).toBeVisible();
}

async function esperarFrete(page: Page) {
  await page.waitForLoadState('networkidle').catch(() => {});
  await expect(page.locator('.blockUI.blockOverlay')).toHaveCount(0, { timeout: 30_000 });
  await expect(page.getByRole('radio', { name: /^PAC\b/ })).toBeVisible({ timeout: 30_000 });
}

function formCadastro(page: Page): Locator {
  return page.locator('form').filter({ has: page.getByRole('button', { name: /cadastr/i }) });
}

async function abrirCadastro(page: Page) {
  const tab = page.getByRole('tab', { name: /criar conta|cadastr/i });
  if ((await tab.count()) && !(await formCadastro(page).getByRole('textbox', { name: /^CPF/ }).isVisible())) await tab.click();
}

test('cadastro com CPF: valida os dígitos e guarda na conta', async ({ page }) => {
  await page.goto('/minha-conta/');
  await abrirCadastro(page);
  let form = formCadastro(page);
  await form.getByRole('textbox', { name: /^nome\b/i }).fill(NOME);
  await form.getByRole('textbox', { name: /^CPF/ }).pressSequentially('11111111111');
  await form.getByRole('textbox', { name: /e-?mail/i }).fill(email);
  await form.getByRole('textbox', { name: /^senha/i }).fill(password);
  await form.getByRole('textbox', { name: /confirmar senha/i }).fill(password);
  await form.getByRole('button', { name: /cadastr/i }).click();
  await expect(page.getByText('Confira o CPF: os números não batem.')).toBeVisible();
  await expect(page.locator('body')).not.toHaveClass(/\blogged-in\b/);

  await abrirCadastro(page);
  form = formCadastro(page);
  const cpf = form.getByRole('textbox', { name: /^CPF/ });
  await cpf.fill('');
  await cpf.pressSequentially(checkoutData.cpf.replace(/\D/g, ''));
  await expect(cpf, 'máscara do CPF').toHaveValue(checkoutData.cpf);
  await form.getByRole('textbox', { name: /^nome\b/i }).fill(NOME);
  await form.getByRole('textbox', { name: /e-?mail/i }).fill(email);
  await form.getByRole('textbox', { name: /^senha/i }).fill(password);
  await form.getByRole('textbox', { name: /confirmar senha/i }).fill(password);
  await form.getByRole('button', { name: /cadastr/i }).click();
  await expect(page.locator('body')).toHaveClass(/\blogged-in\b/);

  // Detalhes da conta: o CPF aparece; o telefone é guardado aqui.
  await page.goto('/minha-conta/editar-conta/');
  await expect(page.getByRole('textbox', { name: /^CPF/ })).toHaveValue(checkoutData.cpf);
  const tel = page.getByRole('textbox', { name: /telefone/i });
  await tel.fill('');
  await tel.pressSequentially(checkoutData.phone.replace(/\D/g, ''));
  await page.getByRole('button', { name: /salvar altera/i }).click();
  await page.waitForLoadState();
  await page.goto('/minha-conta/editar-conta/');
  await expect(page.getByRole('textbox', { name: /^CPF/ })).toHaveValue(checkoutData.cpf);
  await expect(page.getByRole('textbox', { name: /telefone/i })).toHaveValue(checkoutData.phone);
});

test('Minha conta: guarda dois endereços com apelido, troca o padrão e apaga', async ({ page }) => {
  await page.goto(enderecosUrl);
  await expect(page.getByRole('heading', { name: 'Endereços de entrega' })).toBeVisible();
  await expect(page.getByText('Você ainda não guardou nenhum endereço.')).toBeVisible();

  await adicionarNaConta(page, CASA);
  await expect(cartao(page, CASA.apelido).getByText('Padrão', { exact: true }), 'o primeiro vira o padrão').toBeVisible();
  await adicionarNaConta(page, MAE);
  await expect(cartao(page, MAE.apelido).getByText('Padrão', { exact: true })).toHaveCount(0);

  // Editar: o formulário volta preenchido.
  await cartao(page, MAE.apelido).getByRole('link', { name: /editar/i }).click();
  await expect(page.getByRole('heading', { name: 'Editar endereço' })).toBeVisible();
  await expect(page.getByRole('textbox', { name: /^N[úu]mero/ })).toHaveValue(MAE.numero);
  await expect(page.locator('#shipping_neighborhood')).toHaveValue(MAE.bairro);
  await page.getByRole('textbox', { name: /complemento/i }).fill('Casa 2');
  await page.getByRole('button', { name: 'Salvar endereço' }).click();
  await expect(aviso(page, `Endereço "${MAE.apelido}" atualizado.`)).toBeVisible();
  await expect(cartao(page, MAE.apelido)).toContainText('Casa 2');

  // Tornar padrão e voltar.
  await cartao(page, MAE.apelido).getByRole('button', { name: /tornar padr[ãa]o/i }).click();
  await expect(aviso(page, `"${MAE.apelido}" agora é o seu endereço padrão.`)).toBeVisible();
  await expect(cartao(page, MAE.apelido).getByText('Padrão', { exact: true })).toBeVisible();
  await cartao(page, CASA.apelido).getByRole('button', { name: /tornar padr[ãa]o/i }).click();
  await expect(cartao(page, CASA.apelido).getByText('Padrão', { exact: true })).toBeVisible();

  // Apagar (com confirmação).
  await adicionarNaConta(page, { ...TRABALHO, apelido: 'Provisório' });
  page.once('dialog', (dialog) => dialog.accept());
  await cartao(page, 'Provisório').getByRole('button', { name: /apagar/i }).click();
  await expect(aviso(page, 'Endereço "Provisório" apagado.')).toBeVisible();
  await expect(page.locator('.gilda-endereco')).toHaveCount(2);
});

test('checkout com tudo salvo: cai no Pagamento e finaliza sem digitar nada', async ({ page }) => {
  await irAoCheckout(page);
  await expect(etapaPagamento(page), 'conta completa vai direto para o Pagamento').toBeVisible();
  const cliente = page.locator('[data-review="cliente"]');
  await expect(cliente).toContainText(NOME);
  await expect(cliente).toContainText(checkoutData.cpf);
  await expect(page.locator('[data-review="entrega"]')).toContainText(CASA.apelido);
  await expect(page.locator('[data-review="entrega"]')).toContainText(CASA.cep);
  await esperarFrete(page);
  await expect(page.getByRole('radio', { name: EM_MAOS })).toHaveCount(0);
  await choosePaymentAndPlaceOrder(page);
  await expect(page).toHaveURL(/pedido-recebido|order-received/, { timeout: 45_000 });

  const [resumo] = await api.ordersByEmail(email);
  const pedido = (await api.order(resumo.id)) as unknown as {
    shipping: Record<string, string>;
    billing: Record<string, string>;
    meta_data: { key: string; value: string }[];
  };
  expect(pedido.billing.first_name).toBe(checkoutData.firstName);
  expect(pedido.billing.last_name).toBe(checkoutData.lastName);
  expect(pedido.shipping.postcode.replace(/\D/g, '')).toBe(CASA.cep.replace(/\D/g, ''));
  expect(pedido.meta_data.find((m) => m.key === '_billing_document')?.value, 'CPF no pedido (o painel mostra)').toBe(checkoutData.cpf);
});

test('checkout: escolher cada endereço salvo muda o frete; o pedido vai para o escolhido', async ({ page }) => {
  await irAoCheckout(page);
  await expect(etapaPagamento(page)).toBeVisible();
  await alterarEntrega(page);
  await expect(seletor(page)).toBeVisible();
  await expect(opcao(page, new RegExp(CASA.apelido)), 'o padrão vem marcado').toBeChecked();
  // Com um endereço salvo escolhido, os campos ficam escondidos (e preenchidos).
  await expect(page.getByRole('textbox', { name: /^CEP/ })).toBeHidden();
  await expect(page.locator('[name="billing_postcode"]')).toHaveValue(CASA.cep);

  await opcao(page, new RegExp(MAE.apelido)).check();
  await expect(page.locator('[name="billing_postcode"]')).toHaveValue(MAE.cep);
  await expect(page.locator('[name="billing_number"]')).toHaveValue(MAE.numero);
  await expect(page.locator('[name="billing_neighborhood"]')).toHaveValue(MAE.bairro);
  await continuarParaPagamento(page);
  await expect(page.locator('[data-review="entrega"]')).toContainText(MAE.apelido);
  await expect(page.getByRole('radio', { name: EM_MAOS }), 'frete recalculado pelo CEP de Curitiba').toBeVisible({ timeout: 30_000 });
  await esperarFrete(page);

  await alterarEntrega(page);
  await opcao(page, new RegExp(CASA.apelido)).check();
  await continuarParaPagamento(page);
  await expect(page.getByRole('radio', { name: EM_MAOS }), 'frete recalculado pelo CEP de São Paulo').toHaveCount(0, { timeout: 30_000 });
  await esperarFrete(page);

  await alterarEntrega(page);
  await opcao(page, new RegExp(MAE.apelido)).check();
  await continuarParaPagamento(page);
  await expect(page.getByRole('radio', { name: EM_MAOS })).toBeVisible({ timeout: 30_000 });
  await esperarFrete(page);
  // O rótulo do tema fica por cima do rádio do frete: marca direto e confere.
  const pac = page.getByRole('radio', { name: /^PAC\b/ });
  await pac.check({ force: true });
  await expect(pac).toBeChecked();
  await esperarFrete(page);
  await choosePaymentAndPlaceOrder(page);
  await expect(page).toHaveURL(/pedido-recebido|order-received/, { timeout: 45_000 });

  const orders = await api.ordersByEmail(email);
  const pedido = (await api.order(Math.max(...orders.map((o) => o.id)))) as unknown as { shipping: Record<string, string> };
  expect(pedido.shipping.postcode.replace(/\D/g, '')).toBe(MAE.cep.replace(/\D/g, ''));
  expect(pedido.shipping.city).toMatch(MAE.cidade);
  expect(pedido.shipping.address_2).toBe('Casa 2');

  // O presente não troca o endereço da conta: o padrão continua sendo "Minha casa".
  await page.goto(enderecosUrl);
  await expect(cartao(page, CASA.apelido).getByText('Padrão', { exact: true })).toBeVisible();
});

test('checkout: endereço novo, salvo na conta com apelido', async ({ page }) => {
  await irAoCheckout(page);
  await alterarEntrega(page);
  await opcao(page, /outro endere[çc]o/i).check();
  const cep = page.getByRole('textbox', { name: /^CEP/ });
  await expect(cep, 'campos aparecem vazios').toHaveValue('');
  await digitarCep(page, cep, TRABALHO.cep, page.locator('[name="billing_city"]'), TRABALHO.cidade);
  await page.getByRole('textbox', { name: /^N[úu]mero/ }).fill(TRABALHO.numero);

  // Salvar sem apelido não passa.
  await page.getByRole('checkbox', { name: /salvar este endere[çc]o/i }).check();
  const apelido = page.getByRole('textbox', { name: /apelido do endere[çc]o/i });
  await expect(apelido).toBeFocused();
  await continuarParaPagamento(page);
  await expect(page.locator('[data-review="entrega"]')).toContainText(TRABALHO.cep);
  await esperarFrete(page);
  await choosePaymentAndPlaceOrder(page);
  await expect(page.getByText(/d[êe] um apelido para o endere[çc]o/i).first()).toBeVisible({ timeout: 30_000 });

  // O erro leva de volta à etapa Entrega, onde está o apelido.
  await expect(apelido).toBeVisible();
  await apelido.fill(TRABALHO.apelido);
  await continuarParaPagamento(page);
  await esperarFrete(page);
  await choosePaymentAndPlaceOrder(page);
  await expect(page).toHaveURL(/pedido-recebido|order-received/, { timeout: 45_000 });

  const orders = await api.ordersByEmail(email);
  const pedido = (await api.order(Math.max(...orders.map((o) => o.id)))) as unknown as { shipping: Record<string, string> };
  expect(pedido.shipping.city).toMatch(TRABALHO.cidade);

  await page.goto(enderecosUrl);
  await expect(cartao(page, TRABALHO.apelido)).toContainText(TRABALHO.cep);
  await expect(page.locator('.gilda-endereco')).toHaveCount(3);
  await expect(cartao(page, CASA.apelido).getByText('Padrão', { exact: true })).toBeVisible();

  // Na próxima compra, o seletor já mostra o endereço novo.
  await irAoCheckout(page);
  await alterarEntrega(page);
  await expect(opcao(page, new RegExp(TRABALHO.apelido))).toBeVisible();
  await expect(opcao(page, new RegExp(CASA.apelido))).toBeChecked();
});

test('visitante: CPF com dígitos errados não passa da etapa Cliente', async ({ page }) => {
  await irAoCheckout(page);
  const cliente = page.getByRole('heading', { name: 'Informações do cliente' });
  await expect(cliente).toBeVisible();
  await page.getByRole('textbox', { name: 'Endereço de e-mail', exact: true }).fill(uniqueEmail('cpf'));
  await page.getByRole('textbox', { name: 'Nome', exact: true }).fill(checkoutData.firstName);
  await page.getByRole('textbox', { name: 'Sobrenome', exact: true }).fill(checkoutData.lastName);
  await page.getByRole('textbox', { name: /celular|telefone/i }).first().pressSequentially(checkoutData.phone.replace(/\D/g, ''));
  const cpf = page.getByRole('textbox', { name: /^CPF/ });
  await cpf.pressSequentially('11111111111');
  await page.getByRole('button', { name: /^continuar$/i }).click();
  await expect(page.getByText('Confira o CPF: os números não batem.')).toBeVisible();
  await expect(cliente, 'continua na etapa Cliente').toBeVisible();
  await expect(cpf).toBeFocused();

  await cpf.fill('');
  await cpf.pressSequentially(checkoutData.cpf.replace(/\D/g, ''));
  await expect(page.getByText('Confira o CPF: os números não batem.')).toBeHidden();
  // Sem login, a conta nasce aqui: senha e confirmação também são da etapa Cliente.
  await page.locator('#account_password').fill(CUSTOMER_PASSWORD);
  await page.locator('#account_password_confirm').fill(CUSTOMER_PASSWORD);
  await page.getByRole('button', { name: /^continuar$/i }).click();
  await expect(page.getByRole('heading', { name: 'Endereço de entrega' })).toBeVisible();
});

test('celular: na etapa Pagamento, barra fixa com total, forma de pagamento e Finalizar', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await irAoCheckout(page);
  await expect(etapaPagamento(page)).toBeVisible();
  // O aviso de cookies (primeira visita) fica por cima da barra: responde antes.
  const consent = page.locator('#gilda-consent');
  if (await consent.isVisible().catch(() => false)) await consent.locator('[data-gilda-consent="reject"]').click();
  const barra = page.locator('.gilda-checkout-paybar');
  await expect(barra).toBeVisible();
  await expect(barra).toContainText(/Total R\$/);
  // Cupom recolhido atrás de "Tem cupom?".
  await expect(page.locator('#gilda-checkout-coupon-code')).toBeHidden();
  await page.getByRole('button', { name: 'Tem cupom?' }).click();
  await expect(page.locator('#gilda-checkout-coupon-code')).toBeVisible();

  // Escolhe o pagamento de teste (lá embaixo: a barra some com o botão de verdade à vista) e volta ao topo.
  await esperarFrete(page);
  await page.getByRole('radio', { name: /pagamento de teste/i }).check();
  await page.locator('#place_order').scrollIntoViewIfNeeded();
  await expect(barra, 'com o botão de verdade à vista, a barra some').toBeHidden();
  await page.evaluate(() => window.scrollTo(0, 0));
  await expect(barra).toBeVisible();
  await expect(barra).toContainText(/pagamento de teste/i);
  await barra.getByRole('button', { name: 'Finalizar pedido' }).click();
  await expect(page).toHaveURL(/pedido-recebido|order-received/, { timeout: 45_000 });
});
