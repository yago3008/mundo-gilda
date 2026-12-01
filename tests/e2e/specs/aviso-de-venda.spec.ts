import { test, expect } from '@playwright/test';
import { AdminApi } from '../helpers/admin';
import { strongPassword, uniqueEmail } from '../helpers/env';
import { deleteMessagesTo, waitForMessage } from '../helpers/mailpit';
import { loginAsOwner } from '../helpers/painel';

// Venda nova: e-mail "Nova venda" (mais de um destinatário, modelo próprio) e aviso na hora no painel das donas.
test.describe.configure({ mode: 'serial' });

const stamp = Date.now().toString(36);
const owner = { username: `dona-venda-${stamp}`, password: strongPassword() };
const recipients = [uniqueEmail('venda-a'), uniqueEmail('venda-b')];
const buyer = uniqueEmail('venda-cliente');

let api: AdminApi;
let originalRecipient = '';
const created: { userId?: number; productId?: number; orderId?: number } = {};

test.beforeAll(async () => {
  api = await AdminApi.login();
  originalRecipient = await api.emailSetting('email_new_order', 'recipient');
  created.userId = (await api.createUser({ ...owner, email: uniqueEmail('dona'), role: 'gilda_dona', firstName: 'Giulia' })).id;
  created.productId = (await api.createProduct({ name: `Peça aviso de venda ${stamp}`, price: '289' })).id;
});

test.afterAll(async () => {
  await api.setEmailSetting('email_new_order', 'recipient', originalRecipient).catch(() => undefined);
  if (created.orderId) await api.deleteOrder(created.orderId).catch(() => undefined);
  await api.cleanup([buyer]);
  if (created.productId) await api.deleteProduct(created.productId).catch(() => undefined);
  if (created.userId) await api.deleteUser(created.userId).catch(() => undefined);
  await deleteMessagesTo([...recipients, buyer]);
  await api.dispose();
});

test('tela E-mails: "Nova venda" aceita mais de um e-mail, um por linha', async ({ page }) => {
  await loginAsOwner(page, owner);
  await page.goto('/wp-admin/admin.php?page=gilda-emails&email=new_order');
  const field = page.locator('#gilda-email-recipient');
  // um por linha, um com vírgula, um repetido e um inválido: ficam só os dois válidos
  await field.fill(`${recipients[0]}\n${recipients[1]}, ${recipients[0]}\nnao-e-email`);
  await page.getByRole('button', { name: 'Salvar e-mail' }).click();
  await expect(page.locator('#gilda-email-recipient')).toHaveValue(recipients.join('\n'));
  expect(await api.emailSetting('email_new_order', 'recipient')).toBe(recipients.join(', '));
});

test('venda nova: aviso na hora no painel e e-mail bonito para os dois e-mails', async ({ page }) => {
  await loginAsOwner(page, owner);
  await expect(page.locator('.gilda-sale-toasts')).toBeAttached();

  const order = await api.createPaidOrder({ productId: created.productId!, email: buyer, firstName: 'Marina' });
  created.orderId = order.id;

  // O Heartbeat roda a cada 30 s; aqui pede a próxima batida já.
  await expect(async () => {
    await page.evaluate(() => (window as unknown as { wp: { heartbeat: { connectNow(): void } } }).wp.heartbeat.connectNow());
    await expect(page.locator(`.gilda-sale-toast[data-order="${order.id}"]`)).toBeVisible({ timeout: 3_000 });
  }).toPass({ timeout: 30_000 });

  const toast = page.locator(`.gilda-sale-toast[data-order="${order.id}"]`);
  await expect(toast.locator('.gilda-sale-toast__title')).toHaveText('nova venda;');
  await expect(toast.locator('.gilda-sale-toast__line')).toContainText(`Pedido nº ${order.number}`);
  await expect(toast.locator('.gilda-sale-toast__line')).toContainText('289,00');
  await expect(toast.locator('.gilda-sale-toast__detail')).toContainText('Marina · 1 peça · pago');
  // o número de "Pedidos" no menu acompanha
  await expect(page.locator('#adminmenu .awaiting-mod').first()).toBeVisible();

  await toast.getByRole('link', { name: 'Abrir pedido' }).click();
  await expect(page).toHaveURL(new RegExp(`(id|post)=${order.id}`));

  for (const to of recipients) {
    const mail = await waitForMessage(to, new RegExp(`nova venda; #${order.number} · R\\$ ?289,00`));
    expect(mail.HTML).toContain('Abrir no painel');
    expect(mail.HTML).toContain('Para quem enviar');
    expect(mail.HTML).not.toContain('Obtenha o aplicativo');
    expect(mail.HTML).toMatch(new RegExp(`(id|post)=${order.id}`));
  }
});
