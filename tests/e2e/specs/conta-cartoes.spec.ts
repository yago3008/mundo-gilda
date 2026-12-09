import { test, expect, type Page } from '@playwright/test';
import { AdminApi } from '../helpers/admin';
import { strongPassword, uniqueEmail } from '../helpers/env';

/**
 * Minha conta com contraste (mu-plugins/gilda-account-dashboard.php): Detalhes, Senha, Endereços e Pedidos
 * em cartões claros sobre o creme; a lista de pedidos é um cartão (e cada pedido vira cartão no celular).
 */

const stamp = Date.now().toString(36);
const customer = { username: `cliente-cartao-${stamp}`, password: strongPassword(), email: uniqueEmail('cartao') };
const created = { userId: 0, productId: 0, orderId: 0 };
const WHITE = /^rgb\(255, 25[35], (247|255)\)$/; // --gilda-white (branco do tema), não o creme do fundo

test.describe.configure({ mode: 'serial' });

test.beforeAll(async () => {
  const api = await AdminApi.login();
  try {
    created.productId = (await api.createProduct({ name: `Peça Cartão ${stamp}`, price: '120.00' })).id;
    created.userId = (await api.createUser({ ...customer, role: 'customer', firstName: 'Cora' })).id;
    created.orderId = (await api.createPaidOrder({ productId: created.productId, email: customer.email, firstName: 'Cora', customerId: created.userId })).id;
  } finally {
    await api.dispose();
  }
});

test.afterAll(async () => {
  const api = await AdminApi.login();
  try {
    if (created.orderId) await api.deleteOrder(created.orderId);
    if (created.userId) await api.deleteUser(created.userId);
    if (created.productId) await api.deleteProduct(created.productId);
    await api.cleanup([customer.email]);
  } finally {
    await api.dispose();
  }
});

async function login(page: Page) {
  await page.goto('/wp-login.php');
  await page.locator('#user_login').fill(customer.username);
  await page.locator('#user_pass').fill(customer.password);
  await page.locator('#wp-submit').click();
  await page.waitForLoadState('load');
}

test('pedidos e endereços em cartões claros (computador)', async ({ page }, testInfo) => {
  await login(page);

  await page.goto('/minha-conta/pedidos/');
  const table = page.locator('table.woocommerce-orders-table');
  await expect(table).toBeVisible();
  await expect(table).toHaveCSS('background-color', WHITE);
  await expect(table.locator('tbody tr')).toHaveCount(1);
  await page.screenshot({ path: testInfo.outputPath('pedidos.png'), fullPage: true });

  // Endereços: o formulário de endereço novo (gilda-enderecos) é o mesmo cartão.
  await page.goto('/minha-conta/enderecos/?endereco=novo');
  const form = page.locator('.woocommerce-MyAccount-content > form');
  await expect(form).toHaveCSS('background-color', WHITE);
  await expect(page.locator('button[name="save_address"]')).toBeVisible();
  await page.screenshot({ path: testInfo.outputPath('enderecos.png'), fullPage: true });

  await page.goto('/minha-conta/editar-conta/');
  await expect(page.locator('form.gilda-account-card')).toHaveCSS('background-color', WHITE);
});

test('no celular cada pedido vira um cartão', async ({ browser }, testInfo) => {
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  const page = await context.newPage();
  try {
    await login(page);
    await page.goto('/minha-conta/pedidos/');
    const row = page.locator('table.woocommerce-orders-table tbody tr').first();
    await expect(row).toHaveCSS('background-color', WHITE);
    await expect(row).toHaveCSS('display', 'block');
    await page.screenshot({ path: testInfo.outputPath('pedidos-celular.png'), fullPage: true });
  } finally {
    await context.close();
  }
});
