import { test, expect, type Browser, type Page } from '@playwright/test';
import { AdminApi } from '../helpers/admin';
import { strongPassword, uniqueEmail } from '../helpers/env';
import { deleteMessages, searchMessages, waitForMessage } from '../helpers/mailpit';
import { loginAsOwner } from '../helpers/painel';

/**
 * Cancelamento antes do envio e devolução (direito de arrependimento), ligando Minha conta ao painel das donas
 * (mu-plugins/gilda-solicitacoes.php):
 * - a cliente pede o cancelamento de um pedido Processando; a dona aprova na fila: reembolso registrado,
 *   peça de volta ao estoque, e-mails para a cliente e para a loja;
 * - a dona recusa outro cancelamento com justificativa, e a cliente lê a justificativa no e-mail e na conta;
 * - a cliente devolve um pedido Concluído dentro do prazo (com instruções e código de postagem), a dona marca
 *   recebida e o reembolso fecha a devolução; fora do prazo o botão some.
 *
 * Os pedidos usam o "Pagamento de teste" (sem estorno automático): aprovar só registra o reembolso, nada vai
 * para a SumUp.
 */

const stamp = Date.now().toString(36);
const customer = { username: `cliente-sol-${stamp}`, password: strongPassword(), email: uniqueEmail('sol') };
const owner = { username: `dona-sol-${stamp}`, password: strongPassword() };
const created = { customerId: 0, ownerId: 0, productId: 0, orders: [] as number[] };
const STOCK = 6;

test.describe.configure({ mode: 'serial' });
test.setTimeout(180_000);

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Raw = { call: <T = any>(method: string, path: string, data?: unknown) => Promise<T> };
const raw = (api: AdminApi) => api as unknown as Raw; // chamadas REST que o helper não tem

async function withApi<T>(fn: (api: AdminApi) => Promise<T>): Promise<T> {
  const api = await AdminApi.login();
  try {
    return await fn(api);
  } finally {
    await api.dispose();
  }
}

async function stock(): Promise<number> {
  return withApi(async (api) => (await raw(api).call<{ stock_quantity: number }>('GET', `/wc/v3/products/${created.productId}`)).stock_quantity);
}

/** Pedido pago (Processando) da cliente; com `done`, marcado Concluído e com a entrega há `deliveredDaysAgo` dias. */
async function newOrder(opts: { done?: boolean; deliveredDaysAgo?: number } = {}): Promise<number> {
  return withApi(async (api) => {
    const { id } = await api.createPaidOrder({ productId: created.productId, email: customer.email, firstName: 'Bia', customerId: created.customerId });
    created.orders.push(id);
    if (opts.done) {
      const data: Record<string, unknown> = { status: 'completed' };
      if (opts.deliveredDaysAgo !== undefined) {
        // Entrega confirmada pelos Correios (a meta que o plugin dos Correios grava; horário da loja).
        const d = new Date(Date.now() - opts.deliveredDaysAgo * 86_400_000);
        const local = new Date(d.toLocaleString('en-US', { timeZone: 'America/Sao_Paulo' }));
        const pad = (n: number) => String(n).padStart(2, '0');
        const value = `${local.getFullYear()}-${pad(local.getMonth() + 1)}-${pad(local.getDate())} ${pad(local.getHours())}:${pad(local.getMinutes())}:00`;
        data.meta_data = [{ key: '_infixs_correios_automatico_email_delivered_sent', value }];
      }
      await raw(api).call('PUT', `/wc/v3/orders/${id}`, data);
    }
    return id;
  });
}

async function loginCustomer(page: Page) {
  await page.goto('/wp-login.php', { waitUntil: 'load' });
  // O wp-login foca e seleciona o campo de usuário logo depois de carregar: confere os dois campos.
  await expect(async () => {
    await page.locator('#user_login').fill(customer.username);
    await page.locator('#user_pass').fill(customer.password);
    await expect(page.locator('#user_login')).toHaveValue(customer.username, { timeout: 500 });
    await expect(page.locator('#user_pass')).toHaveValue(customer.password, { timeout: 500 });
  }).toPass({ timeout: 10_000 });
  await page.locator('#wp-submit').click();
  await page.waitForURL((u) => !u.pathname.includes('wp-login'));
}

async function asCustomer(browser: Browser) {
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  await loginCustomer(page);
  return { page, close: () => ctx.close() };
}

async function asOwner(browser: Browser) {
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  await loginAsOwner(page, owner);
  return { page, close: () => ctx.close() };
}

/** Linha do pedido na lista de Minha conta → Pedidos. */
async function orderRow(page: Page, id: number) {
  await page.goto('/minha-conta/pedidos/');
  return page.locator('table.woocommerce-orders-table tbody tr').filter({ has: page.locator(`a[href*="/${id}/"]`) }).first();
}

/** E-mail para a loja (o destinatário é o da "Nova venda"), pelo assunto. */
async function waitForStoreMail(subject: string) {
  await expect.poll(async () => (await searchMessages(`subject:"${subject}"`)).length, { message: `e-mail da loja "${subject}"`, timeout: 30_000 }).toBeGreaterThan(0);
}

test.beforeAll(async () => {
  await withApi(async (api) => {
    const product = await api.createProduct({ name: `Peça Devolução ${stamp}`, price: '150.00' });
    created.productId = product.id;
    await raw(api).call('PUT', `/wc/v3/products/${product.id}`, { manage_stock: true, stock_quantity: STOCK });
    created.customerId = (await api.createUser({ ...customer, role: 'customer', firstName: 'Bia' })).id;
    created.ownerId = (await api.createUser({ ...owner, email: uniqueEmail('dona-sol'), role: 'gilda_dona', firstName: 'Giulia' })).id;
  });
});

test.afterAll(async () => {
  await withApi(async (api) => {
    for (const id of created.orders) await api.deleteOrder(id).catch(() => undefined);
    if (created.customerId) await api.deleteUser(created.customerId);
    if (created.ownerId) await api.deleteUser(created.ownerId);
    if (created.productId) await api.deleteProduct(created.productId);
  });
  const mine = (await searchMessages(`to:"${customer.email}"`)).map((m) => m.ID);
  const store = [];
  for (const id of created.orders) store.push(...(await searchMessages(`subject:"#${id}"`)).map((m) => m.ID));
  await deleteMessages([...new Set([...mine, ...store])]);
});

test('cliente pede cancelamento de pedido Processando e a dona aprova: reembolso, estoque e e-mails', async ({ browser }, testInfo) => {
  const id = await newOrder();
  expect(await stock()).toBe(STOCK - 1);

  // Cliente: botão na lista de pedidos → formulário aberto na tela do pedido.
  const c = await asCustomer(browser);
  const row = await orderRow(c.page, id);
  await row.getByRole('link', { name: 'Pedir cancelamento' }).click();
  const form = c.page.locator('details.gilda-sol--form');
  await expect(form).toHaveAttribute('open', '');
  await form.getByLabel(/motivo/i).fill('Comprei o tamanho errado.');
  await c.page.screenshot({ path: testInfo.outputPath('cliente-cancelar.png'), fullPage: true });
  await form.getByRole('button', { name: 'Pedir cancelamento' }).click();
  await expect(c.page.locator('.gilda-sol__title')).toHaveText(/cancelamento em análise/i);
  await expect(c.page.locator('#gilda-solicitar')).toContainText('devolvemos o valor inteiro');
  await expect(c.page.locator('details.gilda-sol--form')).toHaveCount(0); // não pede de novo
  await expect((await orderRow(c.page, id)).locator('.gilda-sol-tag')).toHaveText('Cancelamento em análise');
  await c.close();

  await waitForMessage(customer.email, new RegExp(`Recebemos seu pedido de cancelamento #${id}`));
  await waitForStoreMail(`cancelamento pedido; #${id}`);

  // Dona: contador no menu, fila, aprovar.
  const o = await asOwner(browser);
  await expect(o.page.locator('#adminmenu .gilda-sol-count').first()).toBeVisible();
  await o.page.goto('/wp-admin/admin.php?page=gilda-solicitacoes');
  const item = o.page.locator(`.gilda-sol-admin__row[data-pedido="${id}"]`);
  await expect(item).toContainText('Cancelamento solicitado');
  await expect(item).toContainText('Comprei o tamanho errado.');
  await o.page.screenshot({ path: testInfo.outputPath('dona-fila.png'), fullPage: true });
  // Selo do menu: o texto é só o número (o rótulo do menu continua "Pedidos N").
  await expect(o.page.locator('#adminmenu .gilda-sol-count--menu').first()).toHaveText(/^\s*\d+\s*$/);

  // Celular (390 px): cartão empilhado, nº e etiqueta numa linha, cliente/data/motivo na largura toda.
  await o.page.setViewportSize({ width: 390, height: 844 });
  const num = item.locator('.gilda-sol-admin__num');
  const tag = item.locator('.gilda-sol-admin__tipo');
  const who = item.locator('.gilda-sol-admin__who');
  const [nb, tb, wb, rb] = await Promise.all([num.boundingBox(), tag.boundingBox(), who.boundingBox(), item.boundingBox()]);
  expect(Math.abs(nb!.y + nb!.height / 2 - (tb!.y + tb!.height / 2))).toBeLessThan(nb!.height);
  expect(wb!.y).toBeGreaterThanOrEqual(tb!.y + tb!.height - 1);
  expect(wb!.width).toBeGreaterThan(rb!.width * 0.85);
  const date = who.getByText(/Solicitado em \d{2}\/\d{2}\/\d{4}/);
  await expect(date).toBeVisible();
  const db = await date.boundingBox();
  expect(db!.y + db!.height).toBeLessThanOrEqual(rb!.y + rb!.height);
  await item.scrollIntoViewIfNeeded();
  await o.page.screenshot({ path: testInfo.outputPath('dona-fila-celular.png'), fullPage: true });
  await o.page.setViewportSize({ width: 1280, height: 800 });
  await item.getByRole('link').click();
  await expect(o.page.locator('h1')).toHaveText(new RegExp(`pedido #${id};`));
  await o.page.screenshot({ path: testInfo.outputPath('dona-cancelamento.png'), fullPage: true });
  await o.page.getByLabel('Já devolvi o dinheiro à cliente').check();
  await o.page.getByRole('button', { name: 'Aprovar cancelamento' }).click();
  await expect(o.page.getByText(/Cancelamento aprovado\. O reembolso foi registrado/)).toBeVisible();

  // Tela do pedido: caixa na lateral com a situação.
  await o.page.goto(`/wp-admin/admin.php?page=wc-orders&action=edit&id=${id}`);
  await expect(o.page.locator('#gilda-solicitacao')).toContainText('Cancelamento aprovado');
  await o.close();

  const order = await withApi((api) => api.order(id));
  expect(order.status).toBe('refunded');
  expect(await stock()).toBe(STOCK); // a peça voltou
  await waitForMessage(customer.email, new RegExp(`#${id}.*reembols|Reembolso do pedido #${id}`, 'i'));

  const c2 = await asCustomer(browser);
  await c2.page.goto((await (await orderRow(c2.page, id)).locator(`a[href*="/${id}/"]`).first().getAttribute('href'))!);
  await expect(c2.page.locator('.gilda-sol__title')).toHaveText(/cancelamento aprovado/i);
  await c2.close();
});

test('a dona recusa o cancelamento com justificativa e a cliente é avisada', async ({ browser }) => {
  const id = await newOrder();
  const reason = `O pedido já foi postado nos Correios (${stamp}).`;

  const c = await asCustomer(browser);
  await (await orderRow(c.page, id)).getByRole('link', { name: 'Pedir cancelamento' }).click();
  await c.page.locator('details.gilda-sol--form').getByRole('button', { name: 'Pedir cancelamento' }).click(); // sem motivo: é opcional
  await expect(c.page.locator('.gilda-sol__title')).toHaveText(/cancelamento em análise/i);
  await c.close();

  const o = await asOwner(browser);
  await o.page.goto(`/wp-admin/admin.php?page=gilda-solicitacoes&pedido=${id}`);
  await o.page.getByLabel(/A cliente recebe este texto/).fill(reason);
  await o.page.getByRole('button', { name: 'Recusar e avisar a cliente' }).click();
  await expect(o.page.getByText(/Recusado\. A cliente recebeu o e-mail/)).toBeVisible();
  await o.page.goto('/wp-admin/admin.php?page=gilda-solicitacoes');
  await expect(o.page.locator(`.gilda-sol-admin__list--done .gilda-sol-admin__row[data-pedido="${id}"]`)).toContainText('Cancelamento recusado');
  await o.close();

  const mail = await waitForMessage(customer.email, new RegExp(`Sobre o seu pedido #${id}`));
  expect(mail.Text).toContain(reason);
  expect((await withApi((api) => api.order(id))).status).toBe('processing'); // nada mudou no pedido

  const c2 = await asCustomer(browser);
  const row = await orderRow(c2.page, id);
  await expect(row.locator('.gilda-sol-tag')).toHaveText('Cancelamento recusado');
  await expect(row.getByRole('link', { name: 'Pedir cancelamento' })).toHaveCount(0);
  await row.locator(`a[href*="/${id}/"]`).first().click();
  await expect(c2.page.locator('.gilda-sol__answer')).toContainText(reason);
  await c2.close();
});

test('devolução dentro do prazo: instruções, código de postagem, recebida e reembolso', async ({ browser }, testInfo) => {
  const id = await newOrder({ done: true, deliveredDaysAgo: 2 });

  const c = await asCustomer(browser);
  const row = await orderRow(c.page, id);
  await expect(row.getByRole('link', { name: 'Pedir cancelamento' })).toHaveCount(0);
  await row.getByRole('link', { name: 'Devolver' }).click();
  const form = c.page.locator('details.gilda-sol--form');
  await expect(form.locator('summary')).toHaveText('Desistir da compra / devolver');
  await expect(form.locator('.gilda-sol__deadline')).toHaveText(/faltam 5 dias/);
  await expect(form.getByRole('checkbox')).toBeChecked(); // uma peça só: já vem marcada
  await form.getByLabel(/motivo/i).fill('Não serviu.');
  await c.page.screenshot({ path: testInfo.outputPath('cliente-devolver.png'), fullPage: true });
  await form.getByRole('button', { name: 'Pedir devolução' }).click();
  await expect(c.page.locator('.gilda-sol__title')).toHaveText(/devolução solicitada/i);
  await expect(c.page.locator('section.gilda-sol')).toContainText('Como enviar');
  await expect(c.page.locator('section.gilda-sol')).toContainText('frete da devolução é por nossa conta');
  await c.page.screenshot({ path: testInfo.outputPath('cliente-devolucao-pedida.png'), fullPage: true });
  await c.close();

  const first = await waitForMessage(customer.email, new RegExp(`Devolução do pedido #${id}: como enviar`));
  expect(first.Text).toContain(`Peça Devolução ${stamp}`);
  await waitForStoreMail(`devolução pedido; #${id}`);

  const o = await asOwner(browser);
  await o.page.goto('/wp-admin/admin.php?page=gilda-solicitacoes');
  await expect(o.page.locator(`.gilda-sol-admin__row[data-pedido="${id}"]`)).toContainText('Devolução solicitada');
  await o.page.goto(`/wp-admin/admin.php?page=gilda-solicitacoes&pedido=${id}`);
  await o.page.screenshot({ path: testInfo.outputPath('dona-devolucao.png'), fullPage: true });
  await o.page.getByLabel('Código de postagem').fill('AA123456789BR');
  await o.page.getByRole('button', { name: 'Mandar para a cliente' }).click();
  await expect(o.page.getByText(/instruções de devolução foram enviadas de novo/)).toBeVisible();
  await expect
    .poll(async () => (await searchMessages(`to:"${customer.email}" subject:"Devolução do pedido #${id}"`)).length, { timeout: 30_000 })
    .toBe(2);
  await o.page.getByRole('button', { name: 'Marcar como recebida' }).click();
  await expect(o.page.getByText(/Marcado como recebido/)).toBeVisible();
  await expect(o.page.getByRole('link', { name: 'Abrir o pedido para reembolsar' })).toBeVisible();
  await o.close();

  // Reembolso pelo fluxo do WooCommerce (como o botão "Reembolso" do pedido, sem chamar o meio de pagamento).
  await withApi(async (api) => {
    const order = await raw(api).call<{ total: string; line_items: { id: number; quantity: number; total: string }[] }>('GET', `/wc/v3/orders/${id}`);
    const line = order.line_items[0];
    await raw(api).call('POST', `/wc/v3/orders/${id}/refunds`, {
      amount: line.total,
      api_refund: false,
      line_items: [{ id: line.id, quantity: 1, refund_total: Number(line.total) }],
    });
  });

  const o2 = await asOwner(browser);
  await o2.page.goto('/wp-admin/admin.php?page=gilda-solicitacoes');
  await expect(o2.page.locator(`.gilda-sol-admin__row[data-pedido="${id}"]`)).toHaveCount(1);
  await expect(o2.page.locator(`.gilda-sol-admin__list--done .gilda-sol-admin__row[data-pedido="${id}"]`)).toContainText('Devolução concluída');
  await o2.close();

  const c2 = await asCustomer(browser);
  await (await orderRow(c2.page, id)).locator(`a[href*="/${id}/"]`).first().click();
  await expect(c2.page.locator('.gilda-sol__title')).toHaveText(/devolução concluída/i);
  await c2.close();
});

test('fora do prazo do arrependimento o botão de devolver some', async ({ browser }) => {
  const id = await newOrder({ done: true, deliveredDaysAgo: 10 });
  const c = await asCustomer(browser);
  const row = await orderRow(c.page, id);
  await expect(row).toBeVisible();
  await expect(row.getByRole('link', { name: 'Devolver' })).toHaveCount(0);
  await row.locator(`a[href*="/${id}/"]`).first().click();
  await expect(c.page.locator('.woocommerce-order-details, .woocommerce-customer-details').first()).toBeVisible();
  await expect(c.page.locator('details.gilda-sol--form')).toHaveCount(0);
  await c.close();
});

test('pedido com pagamento pendente: a cliente não tem botão de cancelar direto', async ({ browser }) => {
  // No cartão da SumUp o pedido fica pendente até a confirmação chegar; o "Cancelar" do WooCommerce cancelava
  // um pedido já pago sem passar pela fila. Agora todo cancelamento é pedido às donas.
  const id = await withApi(async (api) => {
    const order = await raw(api).call<{ id: number }>('POST', '/wc/v3/orders', {
      status: 'pending',
      customer_id: created.customerId,
      payment_method: 'cheque',
      billing: { first_name: 'Bia', email: customer.email },
      line_items: [{ product_id: created.productId, quantity: 1 }],
    });
    created.orders.push(order.id);
    return order.id;
  });
  const c = await asCustomer(browser);
  const row = await orderRow(c.page, id);
  await expect(row).toBeVisible();
  await expect(row.getByRole('link', { name: /^cancelar$/i })).toHaveCount(0);
  await expect(row.getByRole('link', { name: 'Pedir cancelamento' })).toHaveCount(0); // não pago: nada a estornar
  await row.locator(`a[href*="/${id}/"]`).first().click();
  await expect(c.page.locator('.woocommerce-order-details').first()).toBeVisible();
  await expect(c.page.getByRole('link', { name: /^cancelar$/i })).toHaveCount(0);
  await c.close();
});
