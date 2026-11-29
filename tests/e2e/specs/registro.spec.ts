import fs from 'node:fs';
import path from 'node:path';
import { test, expect, type Browser, type Locator, type Page } from '@playwright/test';
import { AdminApi } from '../helpers/admin';
import { strongPassword, uniqueEmail } from '../helpers/env';
import { deleteMessagesTo } from '../helpers/mailpit';
import { buyNowByUrl, choosePaymentAndPlaceOrder, fillCheckout, readVariations, shippingOptions, waitForCheckout } from '../helpers/shop';
import { createPiece, loginAsOwner } from '../helpers/painel';

/**
 * "O que aconteceu" (Registro da loja, mu-plugin gilda-registro + gilda-painel/registro.php):
 * uma compra de verdade, a dona mudando o status e o estoque, e tudo aparecendo em português simples
 * no Registro (filtros por pedido, tipo e e-mail) e na linha do tempo do pedido. Também: o checkout que
 * não deu certo mostra o que a cliente viu, e só a dona e o administrador abrem a tela.
 */

const IMAGES = path.resolve(__dirname, '..', '..', '..', 'data', 'images');
const stamp = Date.now().toString(36);
const pieceName = `Camisa Registro ${stamp}`;
const buyer = uniqueEmail('registro');
const buyer2 = uniqueEmail('registro2');
const customer = { username: `cliente-registro-${stamp}`, password: strongPassword(), email: uniqueEmail('cliente-registro') };
const owner = { username: `dona-registro-${stamp}`, password: strongPassword() };
const REGISTRO = '/wp-admin/admin.php?page=gilda-registro';

const created = { ownerId: 0, customerId: 0, productId: 0, media: [] as number[] };
let permalink = '';
let marromP = 0;
let marromM = 0;
let orderId = 0;

test.describe.configure({ mode: 'serial' });
test.setTimeout(300_000);

test.beforeAll(async () => {
  const api = await AdminApi.login();
  try {
    const file = fs.readdirSync(IMAGES).find((f) => /\.(webp|jpe?g|png)$/i.test(f))!;
    created.media.push((await api.uploadImage(path.join(IMAGES, file))).id);
    created.ownerId = (await api.createUser({ ...owner, email: uniqueEmail('dona-registro'), role: 'gilda_dona', firstName: 'Giulia' })).id;
    created.customerId = (await api.createUser({ ...customer, role: 'customer', firstName: 'Cliente' })).id;
  } finally {
    await api.dispose();
  }
});

test.afterAll(async () => {
  const api = await AdminApi.login();
  try {
    await api.cleanup([buyer, buyer2]);
    if (created.productId) await api.deleteProduct(created.productId);
    for (const id of created.media) await api.deleteMedia(id);
    if (created.ownerId) await api.deleteUser(created.ownerId);
    if (created.customerId) await api.deleteUser(created.customerId);
  } finally {
    await api.dispose();
  }
  await deleteMessagesTo([buyer, buyer2]);
});

async function visitor(browser: Browser) {
  const context = await browser.newContext();
  return { page: await context.newPage(), close: () => context.close() };
}

/** Linhas do Registro (lista ou linha do tempo). */
function rows(scope: Page | Locator): Locator {
  return scope.locator('.gilda-log__row');
}

/** "ab***@dominio" do jeito que o Registro mostra o e-mail. */
function masked(email: string): string {
  const [local, domain] = email.split('@');
  return `${local.slice(0, 2)}***@${domain}`;
}

const esc = (s: string) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

test('compra, troca de status pela dona e estoque aparecem no Registro e na linha do tempo do pedido', async ({ page, browser }) => {
  await loginAsOwner(page, owner);
  created.productId = await createPiece(page, {
    name: pieceName,
    price: '159,90',
    category: 'Camisas',
    photos: created.media,
    colors: ['Marrom'],
    sizes: ['P', 'M'],
    stock: { 'Marrom P': 3, 'Marrom M': 1 },
  });
  const api = await AdminApi.login();
  try {
    permalink = (await api.product(created.productId)).permalink;
  } finally {
    await api.dispose();
  }

  // A cliente compra 1 Marrom P (3 → 2).
  const v = await visitor(browser);
  await v.page.goto(permalink);
  const variations = await readVariations(v.page);
  marromP = variations.find((x) => x.attributes.attribute_pa_cor === 'marrom' && x.attributes.attribute_pa_tamanho === 'p')!.variation_id;
  marromM = variations.find((x) => x.attributes.attribute_pa_cor === 'marrom' && x.attributes.attribute_pa_tamanho === 'm')!.variation_id;
  await buyNowByUrl(v.page, marromP);
  await waitForCheckout(v.page);
  await fillCheckout(v.page, buyer);
  const { pac } = await shippingOptions(v.page);
  await pac.check();
  await choosePaymentAndPlaceOrder(v.page);
  await expect(v.page).toHaveURL(/\/pedido-recebido\/\d+/, { timeout: 45_000 });
  orderId = Number(v.page.url().match(/pedido-recebido\/(\d+)/)![1]);
  await v.close();

  // Registro filtrado pelo nº do pedido: criado, status, estoque da venda e e-mails, com o e-mail mascarado.
  await page.goto(`${REGISTRO}&pedido=${orderId}`);
  await expect(page.getByRole('heading', { name: 'o que aconteceu;' })).toBeVisible();
  const list = page.locator('.gilda-log-card');
  await expect(rows(list).filter({ hasText: new RegExp(`Pedido nº ${orderId} criado pelo site: R\\$ [\\d.,]+ em .+ · ${esc(pieceName)} · Marrom · P`) })).toHaveCount(1);
  await expect(rows(list).filter({ hasText: `Estoque de ${pieceName} · Marrom · P: 3 → 2 (venda, pedido nº ${orderId})` })).toHaveCount(1);
  await expect(rows(list).filter({ hasText: new RegExp(`Pedido nº ${orderId}: de “Pagamento pendente” para “(Aguardando|Processando)”`) }).first()).toContainText('por cliente');
  await expect(rows(list).filter({ hasText: new RegExp(`E-mail “.+” enviado para ${esc(masked(buyer))} \\(pedido nº ${orderId}\\)`) }).first()).toBeVisible();
  await expect(list).not.toContainText(buyer); // e-mail completo nunca aparece

  // A dona abre o pedido pelo link do Registro e marca como "Concluído".
  await rows(list).first().getByRole('link', { name: `abrir o pedido nº ${orderId}` }).click();
  await expect(page.locator('#order_status')).toBeAttached();
  await page.evaluate(() => {
    const select = document.querySelector<HTMLSelectElement>('#order_status')!;
    select.value = 'wc-completed';
    select.dispatchEvent(new Event('change', { bubbles: true }));
    (window as unknown as { jQuery?: (el: Element) => { trigger: (e: string) => void } }).jQuery?.(select).trigger('change');
  });
  await page.locator('#woocommerce-order-actions button.save_order, button.save_order').first().click();
  await page.waitForLoadState('load');
  await expect(page.locator('#order_status')).toHaveValue('wc-completed');

  // Linha do tempo na própria tela do pedido.
  const box = page.locator('#gilda-registro-pedido');
  await expect(box).toBeVisible();
  await expect(rows(box).first()).toContainText(`Pedido nº ${orderId} criado pelo site`);
  const byOwner = rows(box).filter({ hasText: new RegExp(`Pedido nº ${orderId}: de “.+” para “Concluído”`) });
  await expect(byOwner).toHaveCount(1);
  await expect(byOwner).toContainText('por Giulia (dona)');

  // A dona muda o estoque pela tela da peça (Marrom M: 1 → 4).
  await page.goto(`/wp-admin/admin.php?page=gilda-peca&product=${created.productId}`);
  await page.getByLabel('Marrom M', { exact: true }).fill('4');
  await page.locator('#gilda-peca-publish').click();
  await expect(page.locator('.gilda-notice--ok')).toBeVisible();

  // Filtro por tipo (pela tela): Estoque.
  await page.goto(REGISTRO);
  await page.locator('#gilda-log-tipo').selectOption('estoque');
  await page.getByRole('button', { name: 'Filtrar' }).click();
  await expect(page).toHaveURL(/tipo=estoque/);
  await expect(rows(page.locator('.gilda-log-card')).filter({ hasText: `Estoque de ${pieceName} editado por Giulia (dona): Marrom · M 1 → 4.` })).toHaveCount(1);
  await expect(page.locator('.gilda-log-card .gilda-log__row:not([data-type="estoque"])')).toHaveCount(0);

  // Ação no painel: a peça criada.
  await page.goto(`${REGISTRO}&tipo=painel`);
  await expect(rows(page.locator('.gilda-log-card')).filter({ hasText: `Peça “${pieceName}” criada e publicada no site.` })).toHaveCount(1);

  // Filtro pelo e-mail completo da cliente: só as linhas dela, sempre mascaradas.
  await page.goto(REGISTRO);
  await page.locator('#gilda-log-email').fill(buyer);
  await page.getByRole('button', { name: 'Filtrar' }).click();
  const mine = rows(page.locator('.gilda-log-card'));
  await expect(mine.first()).toBeVisible();
  const count = await mine.count();
  expect(count).toBeGreaterThanOrEqual(3);
  await expect(mine.filter({ hasText: masked(buyer) })).toHaveCount(count);
  await expect(page.locator('.gilda-log-card')).not.toContainText(buyer);
});

test('checkout que não deu certo: o Registro mostra o que a cliente viu, com o carrinho', async ({ page, browser }) => {
  const v = await visitor(browser);
  await buyNowByUrl(v.page, marromM);
  await waitForCheckout(v.page);
  await fillCheckout(v.page, buyer2);
  const { pac } = await shippingOptions(v.page);
  await pac.check();

  // Enquanto ela preenchia, a última peça foi vendida em outro lugar.
  const api = await AdminApi.login();
  try {
    await api.setVariationStock(created.productId, marromM, 0);
  } finally {
    await api.dispose();
  }
  await choosePaymentAndPlaceOrder(v.page);
  const error = v.page.locator('.woocommerce-error, .woocommerce-NoticeGroup-checkout, .wc-block-components-notice-banner.is-error').filter({ visible: true }).first();
  await expect(error).toBeVisible({ timeout: 30_000 });
  await expect(v.page).not.toHaveURL(/pedido-recebido/);
  await v.close();

  await loginAsOwner(page, owner);
  await page.goto(`${REGISTRO}&tipo=checkout&email=${encodeURIComponent(buyer2)}`);
  const failure = rows(page.locator('.gilda-log-card')).first();
  await expect(failure).toContainText('Checkout não concluído. A cliente viu:');
  await expect(failure).toContainText(/estoque|unidades/i);
  await expect(failure).toContainText(`Carrinho: ${pieceName} · Marrom · M`);
  await expect(failure).toContainText(masked(buyer2));
  await expect(failure.locator('.gilda-tag')).toHaveText(/checkout/i);

  // "Só problemas" mostra a falha; a edição da peça (informativa) não.
  await page.goto(`${REGISTRO}&problemas=1`);
  await expect(rows(page.locator('.gilda-log-card')).filter({ hasText: 'Checkout não concluído' }).first()).toBeVisible();
  await expect(rows(page.locator('.gilda-log-card')).filter({ hasText: `Estoque de ${pieceName} editado` })).toHaveCount(0);
});

test('só a dona e o administrador abrem o Registro', async ({ browser }) => {
  // Sem login: vai para a tela de entrar.
  const anon = await visitor(browser);
  await anon.page.goto(REGISTRO);
  await expect(anon.page).toHaveURL(/wp-login\.php/);
  await anon.close();

  // Cliente logada: não vê.
  const c = await visitor(browser);
  await c.page.goto('/wp-login.php');
  await c.page.locator('#user_login').fill(customer.username);
  await c.page.locator('#user_pass').fill(customer.password);
  await c.page.locator('#wp-submit').click();
  await c.page.waitForLoadState('load');
  await c.page.goto(REGISTRO);
  await expect(c.page.getByRole('heading', { name: 'o que aconteceu;' })).toHaveCount(0);
  await c.close();
});
