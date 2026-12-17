import { test, expect, type Page } from '@playwright/test';
import { AdminApi } from '../helpers/admin';
import { strongPassword, uniqueEmail } from '../helpers/env';
import { loginAsOwner } from '../helpers/painel';

/**
 * Site em manutenção (gilda-painel/manutencao.php): a dona liga em Dados da loja, a visitante vê só a
 * tela da GILDA; (HTTP 503), a dona logada continua vendo o site, e desligar devolve a loja.
 * O teste sempre desliga no fim (mesmo se falhar no meio), para não deixar a loja fechada.
 */

const stamp = Date.now().toString(36);
const owner = { username: `dona-manut-${stamp}`, password: strongPassword() };
const created = { userId: 0 };

test.describe.configure({ mode: 'serial' });

test.beforeAll(async () => {
  const api = await AdminApi.login();
  try {
    created.userId = (await api.createUser({ ...owner, email: uniqueEmail('dona'), role: 'gilda_dona', firstName: 'Gilda' })).id;
  } finally {
    await api.dispose();
  }
});

test.afterAll(async () => {
  const api = await AdminApi.login();
  try {
    if (created.userId) await api.deleteUser(created.userId);
  } finally {
    await api.dispose();
  }
});

async function setMaintenance(page: Page, on: boolean) {
  await page.goto('/wp-admin/admin.php?page=gilda-dados-da-loja');
  const box = page.locator('input[name="gilda_maintenance_on"]');
  if ((await box.isChecked()) !== on) await box.setChecked(on);
  await page.locator('button[form="gilda-maintenance-form"]').click();
  if (on) {
    // Confirmação da GILDA; antes de fechar a loja.
    const dialog = page.getByRole('alertdialog', { name: 'Ligar a manutenção?' });
    await dialog.getByRole('button', { name: 'Sim, ligar' }).click();
  }
  await page.waitForURL(new RegExp(`maintenance=${on ? 'on' : 'off'}`));
}

test('prévia da tela de manutenção para a dona (sem fechar a loja)', async ({ page }) => {
  await loginAsOwner(page, owner);
  await page.goto('/?gilda-manutencao=ver');
  await expect(page.getByRole('heading', { level: 1 })).toContainText('estamos ajustando a costura');
  await expect(page.getByText('Site em manutenção')).toBeVisible();
});

test('mensagem das donas na tela de manutenção (no lugar do texto padrão)', async ({ page }) => {
  await loginAsOwner(page, owner);
  const msg = `Férias coletivas até 10/01 (${stamp}). Pedidos feitos até 20/12 seguem saindo.`;
  const save = async (text: string) => {
    await page.goto('/wp-admin/admin.php?page=gilda-dados-da-loja');
    await expect(page.locator('input[name="gilda_maintenance_on"]')).not.toBeChecked(); // a loja continua aberta
    await page.locator('textarea[name="gilda_maintenance_msg"]').fill(text);
    await page.locator('button[form="gilda-maintenance-form"]').click();
    await page.waitForURL(/maintenance=off/);
  };
  try {
    await save(msg);
    await expect(page.locator('textarea[name="gilda_maintenance_msg"]')).toHaveValue(msg);
    await page.goto('/?gilda-manutencao=ver');
    await expect(page.locator('.m__lead')).toHaveText(msg);
  } finally {
    await save('');
  }
  await page.goto('/?gilda-manutencao=ver');
  await expect(page.locator('.m__lead')).toContainText('está passando por um ajuste');
});

test('ligada: visitante vê a tela (503) e a dona vê o site; desligada: loja de volta', async ({ page, browser }) => {
  await loginAsOwner(page, owner);
  try {
    await setMaintenance(page, true);
    await expect(page.locator('.gilda-maintenance-notice')).toBeVisible(); // aviso em todo o painel

    const visitor = await browser.newContext();
    try {
      const v = await visitor.newPage();
      const res = await v.goto('/');
      expect(res?.status()).toBe(503);
      expect(res?.headers()['retry-after']).toBe('3600');
      await expect(v.getByRole('heading', { level: 1 })).toContainText('estamos ajustando a costura');
      // O login continua abrindo (as donas precisam entrar para desligar).
      expect((await v.goto('/wp-login.php'))?.status()).toBe(200);
    } finally {
      await visitor.close();
    }

    // A dona logada vê o site normal, com o selo.
    const own = await page.goto('/');
    expect(own?.status()).toBe(200);
    await expect(page.locator('.gilda-maintenance-badge')).toBeVisible();
  } finally {
    await setMaintenance(page, false);
  }

  const visitor = await browser.newContext();
  try {
    expect((await (await visitor.newPage()).goto('/'))?.status()).toBe(200);
  } finally {
    await visitor.close();
  }
});
